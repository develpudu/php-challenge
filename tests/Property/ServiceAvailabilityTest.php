<?php

declare(strict_types=1);

namespace Tests\Property;

use App\App\Application;
use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * **Feature: urbano-express-api, Property 11: Disponibilidad del servicio**
 * **Validates: Requirements 5.2**
 */
class ServiceAvailabilityTest extends TestCase
{
    use TestTrait;

    private Application $application;

    protected function setUp(): void
    {
        // Set up test environment variables
        $_ENV['APP_ENV'] = 'test';
        $_ENV['APP_DEBUG'] = 'true';
        $_ENV['DB_TYPE'] = 'sqlite';
        $_ENV['DB_SQLITE_PATH'] = ':memory:';
        $_ENV['JWT_SECRET'] = 'test-secret-key';
        $_ENV['LOG_LEVEL'] = 'error'; // Reduce logging noise in tests
        
        $this->application = new Application();
    }

    protected function tearDown(): void
    {
        unset($_ENV['APP_ENV']);
        unset($_ENV['APP_DEBUG']);
        unset($_ENV['DB_TYPE']);
        unset($_ENV['DB_SQLITE_PATH']);
        unset($_ENV['JWT_SECRET']);
        unset($_ENV['LOG_LEVEL']);
    }

    public function testHealthEndpointAvailability(): void
    {
        // Property: Health endpoint should always be available and return 200
        $request = $this->createRequest('GET', '/health');
        $response = $this->application->getApp()->handle($request);

        // Property: Health endpoint should return 200 OK
        $this->assertEquals(200, $response->getStatusCode(), "Health endpoint should return 200 OK");

        // Property: Response should have JSON content type
        $this->assertEquals('application/json', $response->getHeaderLine('Content-Type'), "Health endpoint should return JSON");

        // Property: Response body should be valid JSON
        $body = (string) $response->getBody();
        $data = json_decode($body, true);
        $this->assertNotNull($data, "Health endpoint should return valid JSON");
        $this->assertEquals(JSON_ERROR_NONE, json_last_error(), "Health endpoint should return valid JSON");

        // Property: Health response should contain required fields
        $this->assertArrayHasKey('status', $data, "Health response should contain status");
        $this->assertArrayHasKey('timestamp', $data, "Health response should contain timestamp");
        $this->assertArrayHasKey('version', $data, "Health response should contain version");

        // Property: Status should indicate healthy service
        $this->assertEquals('healthy', $data['status'], "Health status should be 'healthy'");
    }

    public function testRootEndpointAvailability(): void
    {
        // Property: Root endpoint should be available and provide API information
        $request = $this->createRequest('GET', '/');
        $response = $this->application->getApp()->handle($request);

        // Property: Root endpoint should return 200 OK
        $this->assertEquals(200, $response->getStatusCode(), "Root endpoint should return 200 OK");

        // Property: Response should have JSON content type
        $this->assertEquals('application/json', $response->getHeaderLine('Content-Type'), "Root endpoint should return JSON");

        // Property: Response body should be valid JSON
        $body = (string) $response->getBody();
        $data = json_decode($body, true);
        $this->assertNotNull($data, "Root endpoint should return valid JSON");

        // Property: Root response should contain API information
        $this->assertArrayHasKey('message', $data, "Root response should contain message");
        $this->assertArrayHasKey('version', $data, "Root response should contain version");
        $this->assertStringContainsString('Urbano Express', $data['message'], "Root response should identify the API");
    }

    public function testPublicEndpointsAvailability(): void
    {
        $this->forAll(
            Generator\elements([
                ['GET', '/'],
                ['GET', '/health'],
                ['POST', '/auth/login'],
                ['OPTIONS', '/orders'], // CORS preflight
                ['OPTIONS', '/auth/login'] // CORS preflight
            ])
        )->then(function (array $requestInfo) {
            [$method, $path] = $requestInfo;

            // Property: Public endpoints should be accessible without authentication
            $request = $this->createRequest($method, $path);
            
            // Add JSON body for POST requests
            if ($method === 'POST' && $path === '/auth/login') {
                $request = $request->withHeader('Content-Type', 'application/json');
                $request->getBody()->write(json_encode(['username' => 'test', 'password' => 'test']));
            }

            $response = $this->application->getApp()->handle($request);

            // Property: Public endpoints should be accessible (not return 401 for missing auth)
            // Note: 401 for invalid credentials on /auth/login is acceptable
            if ($method === 'POST' && $path === '/auth/login') {
                // Login endpoint should not return 401 for missing auth, but may return 401 for invalid credentials
                $this->assertNotEquals(403, $response->getStatusCode(), "Login endpoint should not return 403 (forbidden)");
            } else {
                $this->assertNotEquals(401, $response->getStatusCode(), "Public endpoint $method $path should not require authentication");
            }

            // Property: Response should have appropriate content type for JSON endpoints (excluding OPTIONS)
            if ($method !== 'OPTIONS' && in_array($path, ['/', '/health', '/auth/login'])) {
                $contentType = $response->getHeaderLine('Content-Type');
                $this->assertStringContainsString('application/json', $contentType, "JSON endpoint $method $path should have JSON content type");
            }
        });
    }

    public function testProtectedEndpointsRequireAuth(): void
    {
        $this->forAll(
            Generator\elements([
                ['GET', '/orders'],
                ['POST', '/orders'],
                ['GET', '/orders/1'],
                ['PATCH', '/orders/1/status'],
                ['POST', '/auth/logout'],
                ['GET', '/auth/me']
            ])
        )->then(function (array $requestInfo) {
            [$method, $path] = $requestInfo;

            // Property: Protected endpoints should require authentication
            $request = $this->createRequest($method, $path);
            
            // Add JSON body for POST/PATCH requests
            if (in_array($method, ['POST', 'PATCH'])) {
                $request = $request->withHeader('Content-Type', 'application/json');
                if ($method === 'POST' && $path === '/orders') {
                    $request->getBody()->write(json_encode([
                        'customer_name' => 'Test',
                        'customer_email' => 'test@test.com',
                        'delivery_address' => 'Test Address',
                        'items' => [['name' => 'Test', 'quantity' => 1, 'price' => 10]]
                    ]));
                } elseif ($method === 'PATCH') {
                    $request->getBody()->write(json_encode(['status' => 'processing']));
                }
            }

            $response = $this->application->getApp()->handle($request);

            // Property: Protected endpoints should return 401 without authentication
            $this->assertEquals(401, $response->getStatusCode(), "Protected endpoint $method $path should require authentication");

            // Property: Error response should be JSON
            $this->assertEquals('application/json', $response->getHeaderLine('Content-Type'), "Error response should be JSON");

            // Property: Error response should have proper structure
            $body = (string) $response->getBody();
            $data = json_decode($body, true);
            $this->assertNotNull($data, "Error response should be valid JSON");
            $this->assertArrayHasKey('error', $data, "Error response should contain error field");
            $this->assertEquals('UNAUTHORIZED', $data['error']['code'], "Error code should be UNAUTHORIZED");
        });
    }

    public function testCorsHeadersPresent(): void
    {
        $this->forAll(
            Generator\elements([
                ['GET', '/'],
                ['GET', '/health'],
                ['OPTIONS', '/orders'],
                ['OPTIONS', '/auth/login']
            ])
        )->then(function (array $requestInfo) {
            [$method, $path] = $requestInfo;

            // Property: CORS headers should be present for cross-origin requests
            $request = $this->createRequest($method, $path)
                ->withHeader('Origin', 'https://example.com');

            $response = $this->application->getApp()->handle($request);

            // Property: CORS headers should be present
            $this->assertTrue($response->hasHeader('Access-Control-Allow-Origin'), "CORS Allow-Origin header should be present");
            
            // For OPTIONS requests, additional CORS headers should be present
            if ($method === 'OPTIONS') {
                $this->assertTrue($response->hasHeader('Access-Control-Allow-Methods'), "CORS Allow-Methods header should be present for OPTIONS");
                $this->assertTrue($response->hasHeader('Access-Control-Allow-Headers'), "CORS Allow-Headers header should be present for OPTIONS");
            }
        });
    }

    public function testNotFoundHandling(): void
    {
        $this->forAll(
            Generator\elements([
                ['GET', '/nonexistent'],
                ['POST', '/invalid/path'],
                ['PUT', '/does/not/exist'],
                ['DELETE', '/missing/endpoint']
            ])
        )->then(function (array $requestInfo) {
            [$method, $path] = $requestInfo;

            // Property: Non-existent endpoints should return 404
            $request = $this->createRequest($method, $path);
            $response = $this->application->getApp()->handle($request);

            // Property: Should return 404 Not Found
            $this->assertEquals(404, $response->getStatusCode(), "Non-existent endpoint should return 404");

            // Property: Error response should be JSON
            $this->assertEquals('application/json', $response->getHeaderLine('Content-Type'), "404 response should be JSON");

            // Property: Error response should have proper structure
            $body = (string) $response->getBody();
            $data = json_decode($body, true);
            $this->assertNotNull($data, "404 response should be valid JSON");
            $this->assertArrayHasKey('error', $data, "404 response should contain error field");
            $this->assertEquals('NOT_FOUND', $data['error']['code'], "Error code should be NOT_FOUND");
            $this->assertEquals(404, $data['error']['status'], "Error status should be 404");
        });
    }

    public function testServiceConsistency(): void
    {
        $this->forAll(
            Generator\choose(1, 5) // Number of consecutive requests
        )->then(function (int $requestCount) {
            // Property: Service should respond consistently across multiple requests
            $responses = [];
            
            for ($i = 0; $i < $requestCount; $i++) {
                $request = $this->createRequest('GET', '/health');
                $response = $this->application->getApp()->handle($request);
                $responses[] = $response;
            }

            // Property: All responses should have the same status code
            $statusCodes = array_map(fn($r) => $r->getStatusCode(), $responses);
            $this->assertEquals(1, count(array_unique($statusCodes)), "All health check responses should have same status code");

            // Property: All responses should have the same content type
            $contentTypes = array_map(fn($r) => $r->getHeaderLine('Content-Type'), $responses);
            $this->assertEquals(1, count(array_unique($contentTypes)), "All health check responses should have same content type");

            // Property: All responses should indicate healthy status
            foreach ($responses as $response) {
                $body = (string) $response->getBody();
                $data = json_decode($body, true);
                $this->assertEquals('healthy', $data['status'], "All health checks should indicate healthy status");
            }
        });
    }

    private function createRequest(string $method, string $path): \Psr\Http\Message\ServerRequestInterface
    {
        $factory = new ServerRequestFactory();
        return $factory->createServerRequest($method, $path);
    }
}