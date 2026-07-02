<?php

namespace App;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;

class Cors implements MiddlewareInterface
{
    public function process(Request $request, RequestHandler $handler): Response
    {
        $response = $handler->handle($request);

        $allowedOrigins = $_ENV['ALLOWED_CORS_ORIGINS'] ?? '*';
        $origin = $request->getHeaderLine('Origin');

        // Simple wildcard support or specific origins
        if ($allowedOrigins === '*') {
            $response = $response->withHeader('Access-Control-Allow-Origin', '*');
        } else {
            $originsArray = array_map('trim', explode(',', $allowedOrigins));
            if (in_array($origin, $originsArray)) {
                $response = $response->withHeader('Access-Control-Allow-Origin', $origin);
            }
        }

        return $response
            ->withHeader('Access-Control-Allow-Headers', 'X-Requested-With, Content-Type, Accept, Origin, Authorization, X-API-Key')
            ->withHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, PATCH, OPTIONS')
            ->withHeader('Access-Control-Allow-Credentials', 'true');
    }
}
