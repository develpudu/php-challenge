<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Services\AuthService;
use App\Services\LoggerService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Response;

class AuthMiddleware implements MiddlewareInterface
{
    private AuthService $authService;
    private LoggerService $loggerService;
    private array $publicRoutes;

    public function __construct(AuthService $authService, LoggerService $loggerService, array $publicRoutes = [])
    {
        $this->authService = $authService;
        $this->loggerService = $loggerService;
        $this->publicRoutes = array_merge([
            '/auth/login',
            '/health',
            '/'
        ], $publicRoutes);
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $path = $request->getUri()->getPath();
        $method = $request->getMethod();

        // Check if route is public (no authentication required)
        if ($this->isPublicRoute($path, $method)) {
            return $handler->handle($request);
        }

        // Extract token from Authorization header
        $token = $this->extractTokenFromRequest($request);

        if ($token === null) {
            $this->loggerService->logWarning('Authentication failed: No token provided', [
                'path' => $path,
                'method' => $method,
                'ip' => $this->getClientIp($request)
            ]);

            return $this->createUnauthorizedResponse('Authentication required. Please provide a valid token.');
        }

        // Validate token
        $authToken = $this->authService->validateToken($token);

        if ($authToken === null) {
            $this->loggerService->logWarning('Authentication failed: Invalid or expired token', [
                'path' => $path,
                'method' => $method,
                'token_prefix' => substr($token, 0, 10) . '...',
                'ip' => $this->getClientIp($request)
            ]);

            return $this->createForbiddenResponse('Invalid or expired token. Please login again.');
        }

        // Token is valid, add user information to request attributes
        $request = $request
            ->withAttribute('user_id', $authToken->getUserId())
            ->withAttribute('auth_token', $authToken)
            ->withAttribute('token_string', $token);

        $this->loggerService->logDebug('Authentication successful', [
            'user_id' => $authToken->getUserId(),
            'path' => $path,
            'method' => $method
        ]);

        return $handler->handle($request);
    }

    private function extractTokenFromRequest(ServerRequestInterface $request): ?string
    {
        // Check Authorization header (Bearer token)
        $authHeader = $request->getHeaderLine('Authorization');
        if (!empty($authHeader)) {
            if (preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
                return trim($matches[1]);
            }
        }

        // Check X-API-Token header (alternative)
        $apiTokenHeader = $request->getHeaderLine('X-API-Token');
        if (!empty($apiTokenHeader)) {
            return trim($apiTokenHeader);
        }

        // Check query parameter (not recommended for production, but useful for testing)
        $queryParams = $request->getQueryParams();
        if (isset($queryParams['token']) && !empty($queryParams['token'])) {
            return trim($queryParams['token']);
        }

        return null;
    }

    private function isPublicRoute(string $path, string $method): bool
    {
        // Exact match
        if (in_array($path, $this->publicRoutes, true)) {
            return true;
        }

        // Pattern matching for dynamic routes
        foreach ($this->publicRoutes as $publicRoute) {
            // Convert route pattern to regex
            $pattern = str_replace(['*', '/'], ['.*', '\/'], $publicRoute);
            if (preg_match('/^' . $pattern . '$/', $path)) {
                return true;
            }
        }

        // Special cases
        if ($method === 'OPTIONS') {
            return true; // Allow CORS preflight requests
        }

        return false;
    }

    private function createUnauthorizedResponse(string $message): ResponseInterface
    {
        $response = new Response();
        $response->getBody()->write(json_encode([
            'error' => [
                'code' => 'UNAUTHORIZED',
                'message' => $message,
                'status' => 401
            ]
        ]));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(401);
    }

    private function createForbiddenResponse(string $message): ResponseInterface
    {
        $response = new Response();
        $response->getBody()->write(json_encode([
            'error' => [
                'code' => 'FORBIDDEN',
                'message' => $message,
                'status' => 403
            ]
        ]));

        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus(403);
    }

    private function getClientIp(ServerRequestInterface $request): string
    {
        $serverParams = $request->getServerParams();
        
        // Check for IP from various headers (proxy-aware)
        $ipHeaders = [
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_REAL_IP',
            'HTTP_CLIENT_IP',
            'REMOTE_ADDR'
        ];

        foreach ($ipHeaders as $header) {
            if (!empty($serverParams[$header])) {
                $ip = trim(explode(',', $serverParams[$header])[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }

        return $serverParams['REMOTE_ADDR'] ?? 'unknown';
    }

    /**
     * Add a public route that doesn't require authentication
     */
    public function addPublicRoute(string $route): void
    {
        if (!in_array($route, $this->publicRoutes, true)) {
            $this->publicRoutes[] = $route;
        }
    }

    /**
     * Remove a public route
     */
    public function removePublicRoute(string $route): void
    {
        $key = array_search($route, $this->publicRoutes, true);
        if ($key !== false) {
            unset($this->publicRoutes[$key]);
            $this->publicRoutes = array_values($this->publicRoutes);
        }
    }

    /**
     * Get all public routes
     */
    public function getPublicRoutes(): array
    {
        return $this->publicRoutes;
    }
}