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

        if (empty($apiKey) || $apiKey !== $masterToken) {
            $response = new SlimResponse();
            $response->getBody()->write(json_encode([
                'status' => 'error',
                'message' => 'Unauthorized. Invalid or missing X-API-Key header.'
            ]));
            return $response
                ->withHeader('Content-Type', 'application/json')
                ->withStatus(401);
        }

        return $handler->handle($request);
    }
}
