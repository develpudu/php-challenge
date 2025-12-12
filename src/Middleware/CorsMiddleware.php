<?php

declare(strict_types=1);

namespace App\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Psr7\Response;

class CorsMiddleware implements MiddlewareInterface
{
    private array $allowedOrigins;
    private array $allowedMethods;
    private array $allowedHeaders;
    private array $exposedHeaders;
    private bool $allowCredentials;
    private int $maxAge;

    public function __construct(array $options = [])
    {
        $this->allowedOrigins = $options['origins'] ?? ['*'];
        $this->allowedMethods = $options['methods'] ?? ['GET', 'POST', 'PUT', 'DELETE', 'OPTIONS', 'PATCH'];
        $this->allowedHeaders = $options['headers'] ?? [
            'Content-Type',
            'Authorization',
            'X-API-Token',
            'X-Requested-With',
            'Accept',
            'Origin'
        ];
        $this->exposedHeaders = $options['exposed_headers'] ?? [];
        $this->allowCredentials = $options['credentials'] ?? false;
        $this->maxAge = $options['max_age'] ?? 86400; // 24 hours
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $origin = $request->getHeaderLine('Origin');
        $method = $request->getMethod();

        // Handle preflight OPTIONS request
        if ($method === 'OPTIONS') {
            return $this->handlePreflightRequest($request, $origin);
        }

        // Process the actual request
        $response = $handler->handle($request);

        // Add CORS headers to the response
        return $this->addCorsHeaders($response, $origin);
    }

    private function handlePreflightRequest(ServerRequestInterface $request, string $origin): ResponseInterface
    {
        $response = new Response();

        // Check if origin is allowed
        if (!$this->isOriginAllowed($origin)) {
            return $response->withStatus(403);
        }

        // Get requested method and headers
        $requestedMethod = $request->getHeaderLine('Access-Control-Request-Method');
        $requestedHeaders = $request->getHeaderLine('Access-Control-Request-Headers');

        // Validate requested method
        if (!empty($requestedMethod) && !in_array($requestedMethod, $this->allowedMethods, true)) {
            return $response->withStatus(405);
        }

        // Validate requested headers
        if (!empty($requestedHeaders)) {
            $requestedHeadersList = array_map('trim', explode(',', $requestedHeaders));
            foreach ($requestedHeadersList as $header) {
                if (!$this->isHeaderAllowed($header)) {
                    return $response->withStatus(400);
                }
            }
        }

        // Add preflight headers
        $response = $this->addCorsHeaders($response, $origin);
        
        // Add preflight-specific headers
        $response = $response
            ->withHeader('Access-Control-Allow-Methods', implode(', ', $this->allowedMethods))
            ->withHeader('Access-Control-Allow-Headers', implode(', ', $this->allowedHeaders))
            ->withHeader('Access-Control-Max-Age', (string) $this->maxAge);

        return $response->withStatus(200);
    }

    private function addCorsHeaders(ResponseInterface $response, string $origin): ResponseInterface
    {
        // Set allowed origin
        if ($this->isOriginAllowed($origin)) {
            if (in_array('*', $this->allowedOrigins, true) && !$this->allowCredentials) {
                $response = $response->withHeader('Access-Control-Allow-Origin', '*');
            } else {
                $response = $response->withHeader('Access-Control-Allow-Origin', $origin);
            }
        }

        // Set credentials header
        if ($this->allowCredentials) {
            $response = $response->withHeader('Access-Control-Allow-Credentials', 'true');
        }

        // Set exposed headers
        if (!empty($this->exposedHeaders)) {
            $response = $response->withHeader('Access-Control-Expose-Headers', implode(', ', $this->exposedHeaders));
        }

        // Add Vary header for proper caching
        $varyHeaders = ['Origin'];
        if ($response->hasHeader('Vary')) {
            $existingVary = $response->getHeaderLine('Vary');
            $varyHeaders = array_merge(
                array_map('trim', explode(',', $existingVary)),
                $varyHeaders
            );
        }
        $response = $response->withHeader('Vary', implode(', ', array_unique($varyHeaders)));

        return $response;
    }

    private function isOriginAllowed(string $origin): bool
    {
        if (empty($origin)) {
            return true; // Allow requests without origin (e.g., same-origin, mobile apps)
        }

        // Check for wildcard
        if (in_array('*', $this->allowedOrigins, true)) {
            return true;
        }

        // Check exact match
        if (in_array($origin, $this->allowedOrigins, true)) {
            return true;
        }

        // Check pattern matching
        foreach ($this->allowedOrigins as $allowedOrigin) {
            if ($this->matchesOriginPattern($origin, $allowedOrigin)) {
                return true;
            }
        }

        return false;
    }

    private function matchesOriginPattern(string $origin, string $pattern): bool
    {
        // Convert pattern to regex
        $regex = str_replace(['*', '.'], ['.*', '\.'], $pattern);
        $regex = '/^' . $regex . '$/i';
        
        return preg_match($regex, $origin) === 1;
    }

    private function isHeaderAllowed(string $header): bool
    {
        $header = strtolower(trim($header));
        
        // Check against allowed headers (case-insensitive)
        foreach ($this->allowedHeaders as $allowedHeader) {
            if (strtolower($allowedHeader) === $header) {
                return true;
            }
        }

        // Allow simple headers by default
        $simpleHeaders = [
            'accept',
            'accept-language',
            'content-language',
            'content-type'
        ];

        return in_array($header, $simpleHeaders, true);
    }

    /**
     * Add an allowed origin
     */
    public function addAllowedOrigin(string $origin): void
    {
        if (!in_array($origin, $this->allowedOrigins, true)) {
            $this->allowedOrigins[] = $origin;
        }
    }

    /**
     * Remove an allowed origin
     */
    public function removeAllowedOrigin(string $origin): void
    {
        $key = array_search($origin, $this->allowedOrigins, true);
        if ($key !== false) {
            unset($this->allowedOrigins[$key]);
            $this->allowedOrigins = array_values($this->allowedOrigins);
        }
    }

    /**
     * Add an allowed method
     */
    public function addAllowedMethod(string $method): void
    {
        $method = strtoupper($method);
        if (!in_array($method, $this->allowedMethods, true)) {
            $this->allowedMethods[] = $method;
        }
    }

    /**
     * Add an allowed header
     */
    public function addAllowedHeader(string $header): void
    {
        if (!in_array($header, $this->allowedHeaders, true)) {
            $this->allowedHeaders[] = $header;
        }
    }

    /**
     * Add an exposed header
     */
    public function addExposedHeader(string $header): void
    {
        if (!in_array($header, $this->exposedHeaders, true)) {
            $this->exposedHeaders[] = $header;
        }
    }

    /**
     * Set whether to allow credentials
     */
    public function setAllowCredentials(bool $allow): void
    {
        $this->allowCredentials = $allow;
    }

    /**
     * Set the max age for preflight cache
     */
    public function setMaxAge(int $maxAge): void
    {
        $this->maxAge = $maxAge;
    }

    /**
     * Get allowed origins
     */
    public function getAllowedOrigins(): array
    {
        return $this->allowedOrigins;
    }

    /**
     * Get allowed methods
     */
    public function getAllowedMethods(): array
    {
        return $this->allowedMethods;
    }

    /**
     * Get allowed headers
     */
    public function getAllowedHeaders(): array
    {
        return $this->allowedHeaders;
    }

    /**
     * Check if credentials are allowed
     */
    public function areCredentialsAllowed(): bool
    {
        return $this->allowCredentials;
    }
}