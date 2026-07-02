<?php

require __DIR__ . '/../vendor/autoload.php';

use App\Auth;
use App\Cors;
use App\OCRProcessor;
use App\RateLimit;
use App\Utils;
use App\Validator;
use Dotenv\Dotenv;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Factory\AppFactory;

// Load environment variables
$dotenv = Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->safeLoad();

// Extend execution time for long-running AI requests
set_time_limit(120);

// Set zona waktu ke Indonesia (WIB)
date_default_timezone_set('Asia/Jakarta');

$app = AppFactory::create();

// Add routing middleware
$app->addRoutingMiddleware();
$app->addErrorMiddleware(true, true, true);

// Add custom middlewares (LIFO order: last added is executed first, but it depends on implementation. 
// Standard Slim execution is outside-in. Last added = Outer layer.)
$app->add(new Auth());
$app->add(new RateLimit());
$app->add(new Cors());

$app->post('/ocr/{jenis_dokumen}', function (Request $request, Response $response, $args) {
    $jenis_dokumen = strtoupper($args['jenis_dokumen'] ?? 'KTP');
    $validDocs = ['KTP', 'NPWP', 'SIM', 'KK', 'PASSPORT', 'AUTO'];
    
    if (!in_array($jenis_dokumen, $validDocs)) {
        $response->getBody()->write(json_encode([
            'status' => 'error',
            'message' => "Unsupported jenis_dokumen. Supported: " . implode(', ', $validDocs)
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }

    // 1. Self Cleaning (Run probabilistically or directly)
    Utils::cleanCache(__DIR__ . '/../cache', 7);
    Utils::cleanLogs(__DIR__ . '/../logs', 30);

    // 2. Read Input
    $body = json_decode($request->getBody()->getContents(), true);
    if (!$body || !isset($body['dokumen_base64']) || !isset($body['mime_type'])) {
        $response->getBody()->write(json_encode([
            'status' => 'error',
            'message' => 'Invalid JSON body. Requires dokumen_base64 and mime_type.'
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }

    $base64 = $body['dokumen_base64'];
    $mimeType = $body['mime_type'];

    // 3. Size Validation (10MB)
    // base64 size = (strlen / 4) * 3
    $approxSizeBytes = (strlen($base64) / 4) * 3;
    if ($approxSizeBytes > 10 * 1024 * 1024) {
        $response->getBody()->write(json_encode([
            'status' => 'error',
            'message' => 'Payload Too Large. Max 10MB.'
        ]));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(413);
    }

    // PDF Validation
    if ($mimeType === 'application/pdf') {
        $decoded = base64_decode($base64);
        $pageCount = preg_match_all("/\/Page\W/", $decoded, $matches);
        if ($pageCount > 1) {
            $response->getBody()->write(json_encode([
                'status' => 'error',
                'message' => 'Unprocessable Entity. PDF must be exactly 1 page.'
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(422);
        }
    }

    // 4. Blur Detection (for images)
    if (strpos($mimeType, 'image/') === 0) {
        $blurTolerance = (int)($_ENV['BLUR_TOLERANCE'] ?? 100);
        if ($blurTolerance > 0 && Utils::isImageBlurry($base64, $blurTolerance)) {
            $response->getBody()->write(json_encode([
                'status' => 'error',
                'message' => 'Unprocessable Entity. Kualitas gambar terlalu buruk atau buram (blur).'
            ]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(422);
        }
    }

    // 5. Cache Check
    $hash = md5($base64 . $jenis_dokumen);
    $cacheFile = __DIR__ . '/../cache/' . $hash . '.json';
    if (file_exists($cacheFile)) {
        $cachedData = file_get_contents($cacheFile);
        $response->getBody()->write($cachedData);
        return $response->withHeader('Content-Type', 'application/json');
    }

    // 6. OCR Process
    try {
        $aiResult = OCRProcessor::process($base64, $mimeType, $jenis_dokumen);
        
        // 7. Validation and Sanitization
        $sanitizedData = Validator::sanitize($aiResult, $jenis_dokumen);

        $finalResponse = [
            'status' => 'success',
            'data' => $sanitizedData
        ];

        $jsonOutput = json_encode($finalResponse, JSON_PRETTY_PRINT);
        
        // Save to cache
        file_put_contents($cacheFile, $jsonOutput);

        $response->getBody()->write($jsonOutput);
        return $response->withHeader('Content-Type', 'application/json');

    } catch (\Exception $e) {
        $response->getBody()->write(json_encode([
            'status' => 'error',
            'message' => $e->getMessage()
        ]));
        $status = $e->getCode() >= 400 ? $e->getCode() : 500;
        return $response->withHeader('Content-Type', 'application/json')->withStatus($status);
    }
});

// For preflight CORS
$app->options('/{routes:.+}', function ($request, $response, $args) {
    return $response;
});

// ADMIN ROUTES
$app->get('/admin', function (Request $request, Response $response, $args) {
    $html = file_get_contents(__DIR__ . '/admin.html');
    $response->getBody()->write($html);
    return $response->withHeader('Content-Type', 'text/html');
});

$app->get('/api/admin/stats', function (Request $request, Response $response, $args) {
    $stats = Utils::getStats(__DIR__ . '/../cache', __DIR__ . '/../logs');
    $env = Utils::getEnv(__DIR__ . '/../.env');
    // Hide full master token for security
    $env['API_MASTER_TOKEN'] = '***';
    
    $response->getBody()->write(json_encode([
        'status' => 'success',
        'stats' => $stats,
        'config' => $env
    ]));
    return $response->withHeader('Content-Type', 'application/json');
});

$app->post('/api/admin/config', function (Request $request, Response $response, $args) {
    $body = json_decode($request->getBody()->getContents(), true);
    $key = $body['key'] ?? '';
    $value = $body['value'] ?? '';
    
    if (empty($key)) {
        $response->getBody()->write(json_encode(['status' => 'error', 'message' => 'Key is required']));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }
    
    $success = Utils::updateEnv(__DIR__ . '/../.env', $key, $value);
    
    // Reload dotenv
    $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../');
    $dotenv->safeLoad();

    $response->getBody()->write(json_encode(['status' => $success ? 'success' : 'error']));
    return $response->withHeader('Content-Type', 'application/json');
});

$app->post('/api/admin/clean', function (Request $request, Response $response, $args) {
    Utils::cleanCache(__DIR__ . '/../cache', 0); // force clean all cache
    Utils::cleanLogs(__DIR__ . '/../logs', 0);
    
    // reset ratelimit.json
    @unlink(__DIR__ . '/../logs/ratelimit.json');
    
    $response->getBody()->write(json_encode(['status' => 'success']));
    return $response->withHeader('Content-Type', 'application/json');
});

$app->get('/api/admin/files', function (Request $request, Response $response, $args) {
    $cacheFiles = Utils::listFiles(__DIR__ . '/../cache');
    $logFiles = Utils::listFiles(__DIR__ . '/../logs');
    
    $response->getBody()->write(json_encode([
        'status' => 'success',
        'cache' => $cacheFiles,
        'logs' => $logFiles
    ]));
    return $response->withHeader('Content-Type', 'application/json');
});

$app->get('/api/admin/files/{type}/{filename}', function (Request $request, Response $response, $args) {
    $type = $args['type'];
    $filename = basename($args['filename']);
    
    $dir = $type === 'cache' ? __DIR__ . '/../cache' : __DIR__ . '/../logs';
    $filePath = $dir . '/' . $filename;
    
    if (file_exists($filePath)) {
        $content = file_get_contents($filePath);
        $response->getBody()->write($content);
        return $response->withHeader('Content-Type', 'application/json');
    }
    
    $response->getBody()->write(json_encode(['status' => 'error', 'message' => 'File not found']));
    return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
});

$app->delete('/api/admin/files/{type}/{filename}', function (Request $request, Response $response, $args) {
    $type = $args['type'];
    $filename = basename($args['filename']);
    
    $dir = $type === 'cache' ? __DIR__ . '/../cache' : __DIR__ . '/../logs';
    $filePath = $dir . '/' . $filename;
    
    if (file_exists($filePath)) {
        @unlink($filePath);
        $response->getBody()->write(json_encode(['status' => 'success']));
        return $response->withHeader('Content-Type', 'application/json');
    }
    
    $response->getBody()->write(json_encode(['status' => 'error', 'message' => 'File not found']));
    return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
});

$app->delete('/api/admin/ratelimit/{ip}', function (Request $request, Response $response, $args) {
    $ip = $args['ip'];
    $file = __DIR__ . '/../logs/ratelimit.json';
    if (file_exists($file)) {
        $fp = fopen($file, 'c+');
        if (flock($fp, LOCK_EX)) {
            $data = json_decode(file_get_contents($file), true) ?: [];
            if (isset($data[$ip])) {
                unset($data[$ip]);
                ftruncate($fp, 0);
                rewind($fp);
                fwrite($fp, json_encode($data));
            }
            flock($fp, LOCK_UN);
        }
        fclose($fp);
    }
    $response->getBody()->write(json_encode(['status' => 'success']));
    return $response->withHeader('Content-Type', 'application/json');
});

$app->delete('/api/admin/cooldown/{key}', function (Request $request, Response $response, $args) {
    $key = $args['key'];
    $file = __DIR__ . '/../logs/cooldown_keys.log';
    if (file_exists($file)) {
        $fp = fopen($file, 'c+');
        if (flock($fp, LOCK_EX)) {
            $data = json_decode(file_get_contents($file), true) ?: [];
            if (isset($data[$key])) {
                unset($data[$key]);
                ftruncate($fp, 0);
                rewind($fp);
                fwrite($fp, json_encode($data));
            }
            flock($fp, LOCK_UN);
        }
        fclose($fp);
    }
    $response->getBody()->write(json_encode(['status' => 'success']));
    return $response->withHeader('Content-Type', 'application/json');
});

$app->run();
