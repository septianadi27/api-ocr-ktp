<?php

namespace App;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;
use Slim\Psr7\Response as SlimResponse;

class Auth implements MiddlewareInterface
{
    public function process(Request $request, RequestHandler $handler): Response
    {
        $path = $request->getUri()->getPath();
        // Allow public access to the admin HTML page
        if ($path === '/admin' && $request->getMethod() === 'GET') {
            return $handler->handle($request);
        }

        $apiKey = $request->getHeaderLine('X-API-Key');
        $masterToken = $_ENV['API_MASTER_TOKEN'] ?? '';

        // Check if it's the master token
        if (!empty($apiKey) && $apiKey === $masterToken) {
            $request = $request->withAttribute('auth_type', 'master');
            return $handler->handle($request);
        }

        // Check if it's a client token
        if (!empty($apiKey)) {
            $client = Utils::resolveClientToken($apiKey);
            if ($client !== null) {
                // Client tokens can ONLY access /ocr/* endpoints
                if (strpos($path, '/ocr/') === 0) {
                    // Check monthly quota
                    $usedQuota = Utils::getClientUsedQuota($client['name']);
                    if ($usedQuota >= $client['monthly_quota']) {
                        $response = new SlimResponse();
                        $response->getBody()->write(json_encode([
                            'status' => 'error',
                            'message' => 'Monthly quota exceeded. Please contact administrator.'
                        ]));
                        return $response
                            ->withHeader('Content-Type', 'application/json')
                            ->withStatus(429);
                    }

                    $request = $request->withAttribute('auth_type', 'client');
                    $request = $request->withAttribute('client_token', $apiKey);
                    $request = $request->withAttribute('client_info', $client);
                    return $handler->handle($request);
                } else {
                    // Client trying to access admin — deny
                    $response = new SlimResponse();
                    $response->getBody()->write(json_encode([
                        'status' => 'error',
                        'message' => 'Forbidden. Client tokens cannot access admin endpoints.'
                    ]));
                    return $response
                        ->withHeader('Content-Type', 'application/json')
                        ->withStatus(403);
                }
            }
        }

        $response = new SlimResponse();
        $response->getBody()->write(json_encode([
            'status' => 'error',
            'message' => 'Unauthorized. Invalid or missing X-API-Key header.'
        ]));
        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(401);
    }
}

