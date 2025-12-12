<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Services\LoggerService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

class LoggingMiddleware implements MiddlewareInterface
{
    private LoggerService $loggerService;
    private bool $logRequestBody;
    private bool $logResponseBody;
    private array $sensitiveHeaders;

    public function __construct(
        LoggerService $loggerService,
        bool $logRequestBody = false,
        bool $logResponseBody = false,
        array $sensitiveHeaders = []
    ) {
        $this->loggerService = $loggerService;
        $this->logRequestBody = $logRequestBody;
        $this->logResponseBody = $logResponseBody;
        $this->sensitiveHeaders = array_merge([
            'authorization',
            'x-api-token',
            'cookie',
            'set-cookie'
        ], array_map('strtolower', $sensitiveHeaders));
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $startTime = microtime(true);
        $correlationId = $this->loggerService->generateCorrelationId();
        
        // Add correlation ID to request attributes
        $request = $request->withAttribute('correlation_id', $correlationId);

        // Log incoming request
        $this->logIncomingRequest($request, $correlationId);

        try {
            // Process the request
            $response = $handler->handle($request);
            
            // Log successful response
            $this->logResponse($request, $response, $correlationId, $startTime);
            
            return $response;
        } catch (Throwable $exception) {
            // Log exception
            $this->logException($request, $exception, $correlationId, $startTime);
            
            // Re-throw the exception to be handled by error handlers
            throw $exception;
        }
    }

    private function logIncomingRequest(ServerRequestInterface $request, string $correlationId): void
    {
        $context = [
            'correlation_id' => $correlationId,
            'method' => $request->getMethod(),
            'uri' => (string) $request->getUri(),
            'path' => $request->getUri()->getPath(),
            'query_params' => $request->getQueryParams(),
            'headers' => $this->sanitizeHeaders($request->getHeaders()),
            'user_agent' => $request->getHeaderLine('User-Agent'),
            'ip_address' => $this->getClientIp($request),
            'content_type' => $request->getHeaderLine('Content-Type'),
            'content_length' => $request->getHeaderLine('Content-Length')
        ];

        // Add request body if enabled and appropriate
        if ($this->logRequestBody && $this->shouldLogBody($request)) {
            $body = (string) $request->getBody();
            $request->getBody()->rewind(); // Reset stream position
            
            // Limit body size for logging
            if (strlen($body) > 1000) {
                $context['request_body'] = substr($body, 0, 1000) . '... (truncated)';
            } else {
                $context['request_body'] = $body;
            }
        }

        // Add user information if available
        if ($request->getAttribute('user_id')) {
            $context['user_id'] = $request->getAttribute('user_id');
        }

        $message = sprintf(
            'Incoming Request: %s %s',
            $request->getMethod(),
            $request->getUri()->getPath()
        );

        $this->loggerService->logInfo($message, $context);
    }

    private function logResponse(
        ServerRequestInterface $request,
        ResponseInterface $response,
        string $correlationId,
        float $startTime
    ): void {
        $responseTime = round((microtime(true) - $startTime) * 1000, 2); // milliseconds
        
        $context = [
            'correlation_id' => $correlationId,
            'status_code' => $response->getStatusCode(),
            'response_time_ms' => $responseTime,
            'content_type' => $response->getHeaderLine('Content-Type'),
            'content_length' => $response->getHeaderLine('Content-Length'),
            'headers' => $this->sanitizeHeaders($response->getHeaders())
        ];

        // Add response body if enabled and appropriate
        if ($this->logResponseBody && $this->shouldLogResponseBody($response)) {
            $body = (string) $response->getBody();
            
            // Limit body size for logging
            if (strlen($body) > 1000) {
                $context['response_body'] = substr($body, 0, 1000) . '... (truncated)';
            } else {
                $context['response_body'] = $body;
            }
        }

        // Add user information if available
        if ($request->getAttribute('user_id')) {
            $context['user_id'] = $request->getAttribute('user_id');
        }

        $message = sprintf(
            'Response: %d for %s %s (%s ms)',
            $response->getStatusCode(),
            $request->getMethod(),
            $request->getUri()->getPath(),
            $responseTime
        );

        // Log at appropriate level based on status code
        $statusCode = $response->getStatusCode();
        if ($statusCode >= 500) {
            $this->loggerService->logError($message, $context);
        } elseif ($statusCode >= 400) {
            $this->loggerService->logWarning($message, $context);
        } else {
            $this->loggerService->logInfo($message, $context);
        }
    }

    private function logException(
        ServerRequestInterface $request,
        Throwable $exception,
        string $correlationId,
        float $startTime
    ): void {
        $responseTime = round((microtime(true) - $startTime) * 1000, 2);
        
        $context = [
            'correlation_id' => $correlationId,
            'response_time_ms' => $responseTime,
            'exception_class' => get_class($exception),
            'exception_message' => $exception->getMessage(),
            'exception_code' => $exception->getCode(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'stack_trace' => $exception->getTraceAsString(),
            'request_method' => $request->getMethod(),
            'request_path' => $request->getUri()->getPath()
        ];

        // Add user information if available
        if ($request->getAttribute('user_id')) {
            $context['user_id'] = $request->getAttribute('user_id');
        }

        $message = sprintf(
            'Request Exception: %s in %s %s - %s',
            get_class($exception),
            $request->getMethod(),
            $request->getUri()->getPath(),
            $exception->getMessage()
        );

        $this->loggerService->logError($message, $context);
    }

    private function sanitizeHeaders(array $headers): array
    {
        $sanitized = [];
        
        foreach ($headers as $name => $values) {
            $lowerName = strtolower($name);
            
            if (in_array($lowerName, $this->sensitiveHeaders, true)) {
                $sanitized[$name] = ['[REDACTED]'];
            } else {
                $sanitized[$name] = $values;
            }
        }
        
        return $sanitized;
    }

    private function shouldLogBody(ServerRequestInterface $request): bool
    {
        $contentType = $request->getHeaderLine('Content-Type');
        
        // Only log text-based content types
        $textTypes = [
            'application/json',
            'application/xml',
            'text/',
            'application/x-www-form-urlencoded'
        ];
        
        foreach ($textTypes as $type) {
            if (strpos($contentType, $type) !== false) {
                return true;
            }
        }
        
        return false;
    }

    private function shouldLogResponseBody(ResponseInterface $response): bool
    {
        $contentType = $response->getHeaderLine('Content-Type');
        
        // Only log JSON responses for APIs
        return strpos($contentType, 'application/json') !== false;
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
     * Enable or disable request body logging
     */
    public function setLogRequestBody(bool $enabled): void
    {
        $this->logRequestBody = $enabled;
    }

    /**
     * Enable or disable response body logging
     */
    public function setLogResponseBody(bool $enabled): void
    {
        $this->logResponseBody = $enabled;
    }

    /**
     * Add a sensitive header to be redacted in logs
     */
    public function addSensitiveHeader(string $header): void
    {
        $lowerHeader = strtolower($header);
        if (!in_array($lowerHeader, $this->sensitiveHeaders, true)) {
            $this->sensitiveHeaders[] = $lowerHeader;
        }
    }

    /**
     * Get correlation ID from request
     */
    public static function getCorrelationId(ServerRequestInterface $request): ?string
    {
        return $request->getAttribute('correlation_id');
    }
}