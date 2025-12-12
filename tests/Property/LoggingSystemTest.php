<?php

declare(strict_types=1);

namespace Tests\Property;

use App\Services\LoggerService;
use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * **Feature: urbano-express-api, Property 9: Sistema de logging integral**
 * **Validates: Requirements 7.1, 7.2, 7.3, 7.4**
 */
class LoggingSystemTest extends TestCase
{
    use TestTrait;

    private LoggerService $loggerService;
    private string $testLogPath;

    protected function setUp(): void
    {
        // Create temporary log file for testing
        $this->testLogPath = sys_get_temp_dir() . '/test_urbano_express_' . uniqid() . '.log';
        
        // Ensure log directory exists
        $logDir = dirname($this->testLogPath);
        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
        }

        $this->loggerService = new LoggerService($this->testLogPath, 'debug');
    }

    protected function tearDown(): void
    {
        // Clean up test log file
        if (file_exists($this->testLogPath)) {
            unlink($this->testLogPath);
        }
    }

    public function testLoggingWithTimestampAndFormat(): void
    {
        $this->forAll(
            Generator\elements(['info', 'error', 'warning', 'debug', 'critical']),
            Generator\elements(['Test message 1', 'Error occurred', 'Warning issued', 'Debug info', 'Critical failure'])
        )->then(function ($level, $message) {
            // Clear log file
            file_put_contents($this->testLogPath, '');

            // Property: All log entries should have timestamp and consistent format
            switch ($level) {
                case 'info':
                    $this->loggerService->logInfo($message);
                    break;
                case 'error':
                    $this->loggerService->logError($message);
                    break;
                case 'warning':
                    $this->loggerService->logWarning($message);
                    break;
                case 'debug':
                    $this->loggerService->logDebug($message);
                    break;
                case 'critical':
                    $this->loggerService->logCritical($message);
                    break;
            }

            // Property: Log file should contain the message
            $logContent = file_get_contents($this->testLogPath);
            $this->assertStringContainsString($message, $logContent, 'Log should contain the message');

            // Property: Log entry should have timestamp format
            $this->assertMatchesRegularExpression(
                '/\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\]/',
                $logContent,
                'Log should contain timestamp in correct format'
            );

            // Property: Log entry should have level information
            $this->assertStringContainsString(strtoupper($level), $logContent, 'Log should contain level information');

            // Property: Log entry should have channel name
            $this->assertStringContainsString('urbano-express-api', $logContent, 'Log should contain channel name');
        });
    }

    public function testRequestLogging(): void
    {
        $this->forAll(
            Generator\elements(['GET', 'POST', 'PUT', 'DELETE']),
            Generator\elements(['/orders', '/auth/login', '/orders/123', '/health']),
            Generator\elements(['Mozilla/5.0', 'PostmanRuntime/7.28.0', 'curl/7.68.0'])
        )->then(function ($method, $path, $userAgent) {
            // Clear log file
            file_put_contents($this->testLogPath, '');

            // Create mock request
            $request = $this->createMockRequest($method, $path, $userAgent);
            $correlationId = $this->loggerService->generateCorrelationId();

            // Property: Request logging should capture all relevant information
            $this->loggerService->logRequest($request, $correlationId);

            $logContent = file_get_contents($this->testLogPath);

            // Property: Log should contain HTTP method and path
            $this->assertStringContainsString($method, $logContent, 'Log should contain HTTP method');
            $this->assertStringContainsString($path, $logContent, 'Log should contain request path');

            // Property: Log should contain correlation ID for request tracking
            $this->assertStringContainsString($correlationId, $logContent, 'Log should contain correlation ID');

            // Property: Log should contain user agent information
            $this->assertStringContainsString($userAgent, $logContent, 'Log should contain user agent');
        });
    }

    public function testResponseLogging(): void
    {
        $this->forAll(
            Generator\elements([200, 201, 400, 401, 404, 500, 503]),
            Generator\elements(['req_123', 'req_456', 'req_789'])
        )->then(function ($statusCode, $correlationId) {
            // Clear log file
            file_put_contents($this->testLogPath, '');

            // Property: Response logging should use appropriate log level based on status code
            $this->loggerService->logResponse($statusCode, $correlationId);

            $logContent = file_get_contents($this->testLogPath);

            // Property: Log should contain status code
            $this->assertStringContainsString((string) $statusCode, $logContent, 'Log should contain status code');

            // Property: Log should contain correlation ID for request tracking
            $this->assertStringContainsString($correlationId, $logContent, 'Log should contain correlation ID');

            // Property: Log level should match status code severity
            if ($statusCode >= 500) {
                $this->assertStringContainsString('ERROR', $logContent, '5xx status codes should log as ERROR');
            } elseif ($statusCode >= 400) {
                $this->assertStringContainsString('WARNING', $logContent, '4xx status codes should log as WARNING');
            } else {
                $this->assertStringContainsString('INFO', $logContent, '2xx/3xx status codes should log as INFO');
            }
        });
    }

    public function testAuthenticationLogging(): void
    {
        $this->forAll(
            Generator\elements(['login', 'logout', 'token_refresh', 'password_change']),
            Generator\elements(['admin', 'user', 'testuser']),
            Generator\bool()
        )->then(function ($event, $username, $success) {
            // Clear log file
            file_put_contents($this->testLogPath, '');

            // Property: Authentication events should be logged with appropriate details
            $this->loggerService->logAuth($event, $username, $success);

            $logContent = file_get_contents($this->testLogPath);

            // Property: Log should contain event type
            $this->assertStringContainsString($event, $logContent, 'Log should contain auth event type');

            // Property: Log should contain username
            $this->assertStringContainsString($username, $logContent, 'Log should contain username');

            // Property: Log should indicate success/failure
            $expectedResult = $success ? 'SUCCESS' : 'FAILURE';
            $this->assertStringContainsString($expectedResult, $logContent, 'Log should indicate success/failure');

            // Property: Failed auth attempts should be logged as warnings
            if (!$success) {
                $this->assertStringContainsString('WARNING', $logContent, 'Failed auth should log as WARNING');
            } else {
                $this->assertStringContainsString('INFO', $logContent, 'Successful auth should log as INFO');
            }
        });
    }

    public function testExceptionLogging(): void
    {
        $this->forAll(
            Generator\elements(['InvalidArgumentException', 'RuntimeException', 'LogicException']),
            Generator\elements(['Invalid input provided', 'Database connection failed', 'Logic error occurred'])
        )->then(function ($exceptionClass, $message) {
            // Clear log file
            file_put_contents($this->testLogPath, '');

            // Create exception
            $exception = new $exceptionClass($message);

            // Property: Exception logging should capture comprehensive error information
            $this->loggerService->logException($exception);

            $logContent = file_get_contents($this->testLogPath);

            // Property: Log should contain exception class
            $this->assertStringContainsString($exceptionClass, $logContent, 'Log should contain exception class');

            // Property: Log should contain exception message
            $this->assertStringContainsString($message, $logContent, 'Log should contain exception message');

            // Property: Log should contain file and line information
            $this->assertStringContainsString(__FILE__, $logContent, 'Log should contain file information');
            $this->assertMatchesRegularExpression('/line.*\d+/', $logContent, 'Log should contain line number');

            // Property: Exception should be logged as ERROR level
            $this->assertStringContainsString('ERROR', $logContent, 'Exceptions should log as ERROR');
        });
    }

    public function testLogLevelFiltering(): void
    {
        $this->forAll(
            Generator\elements(['debug', 'info', 'warning', 'error'])
        )->then(function ($configuredLevel) {
            // Create logger with specific level
            $testLogPath = sys_get_temp_dir() . '/test_level_' . uniqid() . '.log';
            $logger = new LoggerService($testLogPath, $configuredLevel);

            // Clear log file
            file_put_contents($testLogPath, '');

            // Property: Logger should respect configured log level
            $this->assertEquals($configuredLevel, $logger->getLogLevel(), 'Logger should return configured level');

            // Test all levels
            $logger->logDebug('Debug message');
            $logger->logInfo('Info message');
            $logger->logWarning('Warning message');
            $logger->logError('Error message');

            $logContent = file_get_contents($testLogPath);

            // Property: Only messages at or above configured level should be logged
            $levels = ['debug' => 0, 'info' => 1, 'warning' => 2, 'error' => 3];
            $configuredLevelValue = $levels[$configuredLevel];

            if ($configuredLevelValue <= 0) {
                $this->assertStringContainsString('Debug message', $logContent, 'Debug should be logged when level is debug');
            }
            if ($configuredLevelValue <= 1) {
                $this->assertStringContainsString('Info message', $logContent, 'Info should be logged when level is info or below');
            }
            if ($configuredLevelValue <= 2) {
                $this->assertStringContainsString('Warning message', $logContent, 'Warning should be logged when level is warning or below');
            }
            // Error should always be logged
            $this->assertStringContainsString('Error message', $logContent, 'Error should always be logged');

            // Clean up
            unlink($testLogPath);
        });
    }

    public function testCorrelationIdGeneration(): void
    {
        $this->forAll(
            Generator\choose(1, 10) // Number of correlation IDs to generate
        )->then(function ($count) {
            $correlationIds = [];

            // Property: Generated correlation IDs should be unique
            for ($i = 0; $i < $count; $i++) {
                $correlationId = $this->loggerService->generateCorrelationId();
                
                // Property: Correlation ID should have expected format
                $this->assertStringStartsWith('req_', $correlationId, 'Correlation ID should start with req_');
                $this->assertGreaterThan(10, strlen($correlationId), 'Correlation ID should be sufficiently long');
                
                // Property: Each correlation ID should be unique
                $this->assertNotContains($correlationId, $correlationIds, 'Correlation IDs should be unique');
                
                $correlationIds[] = $correlationId;
            }
        });
    }

    public function testContextEnrichment(): void
    {
        // Clear log file
        file_put_contents($this->testLogPath, '');

        $customContext = ['user_id' => 123, 'action' => 'create_order'];

        // Property: Log entries should include enriched context information
        $this->loggerService->logInfo('Test message with context', $customContext);

        $logContent = file_get_contents($this->testLogPath);

        // Property: Log should contain custom context
        $this->assertStringContainsString('user_id', $logContent, 'Log should contain custom context');
        $this->assertStringContainsString('123', $logContent, 'Log should contain context values');
        $this->assertStringContainsString('create_order', $logContent, 'Log should contain context values');

        // Property: Log should contain enriched context (timestamp, memory, process_id)
        $this->assertStringContainsString('timestamp', $logContent, 'Log should contain timestamp in context');
        $this->assertStringContainsString('memory_usage', $logContent, 'Log should contain memory usage');
        $this->assertStringContainsString('process_id', $logContent, 'Log should contain process ID');
    }

    private function createMockRequest(string $method, string $path, string $userAgent): ServerRequestInterface
    {
        $factory = new ServerRequestFactory();
        $request = $factory->createServerRequest($method, $path);
        
        return $request
            ->withHeader('User-Agent', $userAgent)
            ->withHeader('X-Forwarded-For', '192.168.1.100');
    }
}