<?php

require __DIR__ . '/../vendor/autoload.php';

use App\Auth;
use App\Cors;
use App\OCRProcessor;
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
$app->add(new Cors());

// ponytail: Rate limiting removed for Vercel deployment — no persistent
// filesystem state available, so per-IP counters cannot survive across
// invocations. Reuse the existing IP header from the request.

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

    // Read Input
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

    // Size Validation (10MB)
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

    // Blur Detection (for images)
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

    // ponytail: Cache check/save removed (fitur cache diabaikan untuk deployment Vercel).

    // OCR Process
    try {
        $aiResult = OCRProcessor::process($base64, $mimeType, $jenis_dokumen, 0, '');

        // Validation and Sanitization
        $sanitizedData = Validator::sanitize($aiResult, $jenis_dokumen);

        $finalResponse = [
            'status' => 'success',
            'data' => $sanitizedData
        ];

        $jsonOutput = json_encode($finalResponse, JSON_PRETTY_PRINT);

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

// ================================================================
// ADMIN PAGE (simplified — only API Tester menu)
// ================================================================

$app->get('/admin', function (Request $request, Response $response, $args) {
    $html = file_get_contents(__DIR__ . '/admin.html');
    $response->getBody()->write($html);
    return $response->withHeader('Content-Type', 'text/html');
});

$app->run();
