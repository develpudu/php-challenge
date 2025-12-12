<?php

declare(strict_types=1);

namespace App\Services;

use Monolog\Logger;
use Monolog\Handler\StreamHandler;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Formatter\LineFormatter;
use Psr\Http\Message\ServerRequestInterface;
use DateTime;

class LoggerService
{
    private Logger $logger;
    private string $logPath;
    private string $logLevel;

    public function __construct(?string $logPath = null, ?string $logLevel = null)
    {
        $this->logPath = $logPath ?? ($_ENV['LOG_PATH'] ?? './logs/app.log');
        $this->logLevel = $logLevel ?? ($_ENV['LOG_LEVEL'] ?? 'info');
        
        $this->initializeLogger();
    }

    /**
     * Log informational message
     */
    public function logInfo(string $message, array $context = []): void
    {
        $this->logger->info($message, $this->enrichContext($context));
    }

    /**
     * Log error message
     */
    public function logError(string $message, array $context = []): void
    {
        $this->logger->error($message, $this->enrichContext($context));
    }

    /**
     * Log warning message
     */
    public function logWarning(string $message, array $context = []): void
    {
        $this->logger->warning($message, $this->enrichContext($context));
    }

    /**
     * Log debug message
     */
    public function logDebug(string $message, array $context = []): void
    {
        $this->logger->debug($message, $this->enrichContext($context));
    }

    /**
     * Log critical message
     */
    public function logCritical(string $message, array $context = []): void
    {
        $this->logger->critical($message, $this->enrichContext($context));
    }

    /**
     * Log HTTP request
     */
    public function logRequest(ServerRequestInterface $request, ?string $correlationId = null): void
    {
        $context = [
            'method' => $request->getMethod(),
            'uri' => (string) $request->getUri(),
            'user_agent' => $request->getHeaderLine('User-Agent'),
            'ip_address' => $this->getClientIp($request),
            'correlation_id' => $correlationId ?? $this->generateCorrelationId()
        ];

        $message = sprintf(
            'HTTP Request: %s %s',
            $request->getMethod(),
            $request->getUri()->getPath()
        );

        $this->logInfo($message, $context);
    }

    /**
     * Log HTTP response
     */
    public function logResponse(int $statusCode, ?string $correlationId = null, array $additionalContext = []): void
    {
        $context = array_merge([
            'status_code' => $statusCode,
            'correlation_id' => $correlationId,
            'response_time_ms' => $this->calculateResponseTime()
        ], $additionalContext);

        $level = $this->getLogLevelForStatusCode($statusCode);
        $message = sprintf('HTTP Response: %d', $statusCode);

        switch ($level) {
            case 'error':
                $this->logError($message, $context);
                break;
            case 'warning':
                $this->logWarning($message, $context);
                break;
            default:
                $this->logInfo($message, $context);
        }
    }

    /**
     * Log authentication events
     */
    public function logAuth(string $event, string $username, bool $success, array $additionalContext = []): void
    {
        $context = array_merge([
            'event' => $event,
            'username' => $username,
            'success' => $success,
            'timestamp' => (new DateTime())->format('Y-m-d H:i:s')
        ], $additionalContext);

        $message = sprintf(
            'Auth %s: %s for user %s',
            $success ? 'SUCCESS' : 'FAILURE',
            $event,
            $username
        );

        if ($success) {
            $this->logInfo($message, $context);
        } else {
            $this->logWarning($message, $context);
        }
    }

    /**
     * Log database operations
     */
    public function logDatabase(string $operation, string $table, bool $success, ?int $affectedRows = null, array $additionalContext = []): void
    {
        $context = array_merge([
            'operation' => $operation,
            'table' => $table,
            'success' => $success,
            'affected_rows' => $affectedRows
        ], $additionalContext);

        $message = sprintf(
            'Database %s: %s on table %s',
            $success ? 'SUCCESS' : 'FAILURE',
            strtoupper($operation),
            $table
        );

        if ($success) {
            $this->logDebug($message, $context);
        } else {
            $this->logError($message, $context);
        }
    }

    /**
     * Log application errors with stack trace
     */
    public function logException(\Throwable $exception, array $additionalContext = []): void
    {
        $context = array_merge([
            'exception_class' => get_class($exception),
            'exception_message' => $exception->getMessage(),
            'exception_code' => $exception->getCode(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'stack_trace' => $exception->getTraceAsString()
        ], $additionalContext);

        $message = sprintf(
            'Exception: %s in %s:%d',
            $exception->getMessage(),
            basename($exception->getFile()),
            $exception->getLine()
        );

        $this->logError($message, $context);
    }

    /**
     * Generate unique correlation ID for request tracking
     */
    public function generateCorrelationId(): string
    {
        return uniqid('req_', true);
    }

    /**
     * Get current log level
     */
    public function getLogLevel(): string
    {
        return $this->logLevel;
    }

    /**
     * Get log file path
     */
    public function getLogPath(): string
    {
        return $this->logPath;
    }

    /**
     * Check if logging is enabled for a specific level
     */
    public function isLoggingEnabled(string $level): bool
    {
        $levels = ['debug' => 0, 'info' => 1, 'warning' => 2, 'error' => 3, 'critical' => 4];
        $currentLevel = $levels[$this->logLevel] ?? 1;
        $checkLevel = $levels[$level] ?? 1;
        
        return $checkLevel >= $currentLevel;
    }

    private function initializeLogger(): void
    {
        $this->logger = new Logger('urbano-express-api');
        
        // Ensure log directory exists
        $logDir = dirname($this->logPath);
        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
        }

        // Configure handler - always use StreamHandler for simplicity in tests
        $handler = new StreamHandler($this->logPath, $this->getMonologLevel());

        // Set custom formatter
        $formatter = new LineFormatter(
            "[%datetime%] %channel%.%level_name%: %message% %context%\n",
            'Y-m-d H:i:s',
            true,
            true
        );
        
        $handler->setFormatter($formatter);
        $this->logger->pushHandler($handler);
    }

    private function enrichContext(array $context): array
    {
        return array_merge($context, [
            'timestamp' => (new DateTime())->format('Y-m-d H:i:s'),
            'memory_usage' => memory_get_usage(true),
            'process_id' => getmypid()
        ]);
    }

    private function getMonologLevel(): int
    {
        $levels = [
            'debug' => Logger::DEBUG,
            'info' => Logger::INFO,
            'warning' => Logger::WARNING,
            'error' => Logger::ERROR,
            'critical' => Logger::CRITICAL
        ];

        return $levels[$this->logLevel] ?? Logger::INFO;
    }

    private function shouldUseRotatingHandler(): bool
    {
        return ($_ENV['LOG_ROTATION'] ?? 'true') === 'true';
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
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return $ip;
                }
            }
        }

        return $serverParams['REMOTE_ADDR'] ?? 'unknown';
    }

    private function getLogLevelForStatusCode(int $statusCode): string
    {
        if ($statusCode >= 500) {
            return 'error';
        } elseif ($statusCode >= 400) {
            return 'warning';
        } else {
            return 'info';
        }
    }

    private function calculateResponseTime(): ?float
    {
        // This would typically be calculated from request start time
        // For now, return null as we don't have request timing context
        return null;
    }
}