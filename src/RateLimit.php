<?php

namespace App;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use Slim\Psr7\Response as SlimResponse;

class RateLimit implements MiddlewareInterface
{
    public function process(Request $request, RequestHandler $handler): Response
    {
        $path = $request->getUri()->getPath();
        
        // Bypass rate limit ONLY for admin navigation/endpoints
        if (strpos($path, '/api/admin') === 0) {
            return $handler->handle($request);
        }

        $ip = $request->getServerParams()['REMOTE_ADDR'] ?? 'unknown';
        
        $safeIp = preg_replace('/[^a-zA-Z0-9\.]/', '_', $ip);
        $minute = date('Y-m-d_H-i');
        $limit = (int)($_ENV['RATE_LIMIT_PER_MINUTE'] ?? 60);

        $logFile = __DIR__ . "/../logs/ratelimit.json";
        $count = 1;

        $fp = fopen($logFile, 'c+');
        if (flock($fp, LOCK_EX)) {
            $content = stream_get_contents($fp);
            $data = $content ? (json_decode($content, true) ?? []) : [];

            // Garbage collection for old minutes to keep JSON tiny
            foreach ($data as $ipKey => $ipData) {
                if (($ipData['minute'] ?? '') !== $minute) {
                    unset($data[$ipKey]);
                }
            }

            $count = ($data[$safeIp]['minute'] ?? '') === $minute ? ($data[$safeIp]['count'] ?? 0) + 1 : 1;
            
            if ($count <= $limit) {
                $data[$safeIp] = ['minute' => $minute, 'count' => $count];
                ftruncate($fp, 0);
                rewind($fp);
                fwrite($fp, json_encode($data));
            }
            
            flock($fp, LOCK_UN);
        }
        fclose($fp);

        if ($count > $limit) {
            $response = new SlimResponse();
            $response->getBody()->write(json_encode([
                'status' => 'error',
                'message' => 'Too Many Requests'
            ]));
            return $response
                ->withHeader('Content-Type', 'application/json')
                ->withStatus(429);
        }

        return $handler->handle($request);
    }
}
