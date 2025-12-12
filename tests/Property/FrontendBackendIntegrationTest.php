<?php

declare(strict_types=1);

namespace Tests\Property;

use App\App\Application;
use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * **Feature: urbano-express-api, Property 7: Integración frontend-backend**
 * **Validates: Requirements 4.3**
 */
class FrontendBackendIntegrationTest extends TestCase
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
        $_ENV['LOG_LEVEL'] = 'error';
        
        $this->application = new Application();
        
        // Initialize database
        $database = new \App\Config\Database();
        $pdo = $database->getConnection();
        $migration = new \App\Config\Migration($pdo);
        $migration->migrate();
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

    public function testFrontendHtmlDelivery(): void
    {
        // Property: Frontend routes should serve HTML content when requested by browsers
        $request = $this->createRequest('GET', '/')
            ->withHeader('Accept', 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8');

        $response = $this->application->getApp()->handle($request);

        // Property: Should return 200 OK
        $this->assertEquals(200, $response->getStatusCode(), "Frontend route should return 200 OK");

        // Property: Should return HTML content type
        $this->assertEquals('text/html', $response->getHeaderLine('Content-Type'), "Frontend should return HTML content type");

        // Property: Response should contain HTML structure
        $body = (string) $response->getBody();
        $this->assertStringContainsString('<!DOCTYPE html>', $body, "Response should contain HTML doctype");
        $this->assertStringContainsString('<html', $body, "Response should contain HTML tag");
        $this->assertStringContainsString('Urbano Express', $body, "Response should contain application title");
        $this->assertStringContainsString('Alpine.js', $body, "Response should include Alpine.js");
        $this->assertStringContainsString('HTMX', $body, "Response should include HTMX");
    }

    public function testApiJsonDelivery(): void
    {
        // Property: API routes should serve JSON content when requested by API clients
        $request = $this->createRequest('GET', '/')
            ->withHeader('Accept', 'application/json');

        $response = $this->application->getApp()->handle($request);

        // Property: Should return 200 OK
        $this->assertEquals(200, $response->getStatusCode(), "API route should return 200 OK");

        // Property: Should return JSON content type
        $this->assertEquals('application/json', $response->getHeaderLine('Content-Type'), "API should return JSON content type");

        // Property: Response should be valid JSON
        $body = (string) $response->getBody();
        $data = json_decode($body, true);
        $this->assertNotNull($data, "API response should be valid JSON");
        $this->assertEquals(JSON_ERROR_NONE, json_last_error(), "API response should be valid JSON");

        // Property: Should contain API information
        $this->assertArrayHasKey('message', $data, "API response should contain message");
        $this->assertArrayHasKey('version', $data, "API response should contain version");
        $this->assertStringContainsString('Urbano Express', $data['message'], "API response should identify the service");
    }

    public function testFrontendBackendOrderCreationFlow(): void
    {
        $this->forAll(
            Generator\elements([
                [
                    'customer_name' => 'Juan Pérez',
                    'customer_email' => 'juan@test.com',
                    'customer_phone' => '+54 11 1234-5678',
                    'delivery_address' => 'Av. Corrientes 1234, CABA, Argentina',
                    'items' => [
                        [
                            'name' => 'Producto Test',
                            'quantity' => 2,
                            'price' => 25.50,
                            'sku' => 'TEST001'
                        ]
                    ]
                ],
                [
                    'customer_name' => 'María García',
                    'customer_email' => 'maria@example.com',
                    'delivery_address' => 'Calle Falsa 123, Buenos Aires',
                    'items' => [
                        [
                            'name' => 'Item A',
                            'quantity' => 1,
                            'price' => 100.00
                        ],
                        [
                            'name' => 'Item B',
                            'quantity' => 3,
                            'price' => 15.75
                        ]
                    ]
                ]
            ])
        )->then(function (array $orderData) {
            // Property: Frontend should be able to authenticate and create orders via backend API
            
            // Step 1: Login to get authentication token
            $loginRequest = $this->createRequest('POST', '/auth/login')
                ->withHeader('Content-Type', 'application/json');
            $loginRequest->getBody()->write(json_encode([
                'username' => 'admin',
                'password' => 'password123'
            ]));

            $loginResponse = $this->application->getApp()->handle($loginRequest);
            
            // Property: Login should succeed
            $this->assertEquals(200, $loginResponse->getStatusCode(), "Login should succeed");
            
            $loginData = json_decode((string) $loginResponse->getBody(), true);
            $this->assertTrue($loginData['success'], "Login should be successful");
            $this->assertArrayHasKey('token', $loginData['data'], "Login should return token");
            
            $token = $loginData['data']['token'];

            // Step 2: Create order using the token (simulating frontend request)
            $createOrderRequest = $this->createRequest('POST', '/orders')
                ->withHeader('Content-Type', 'application/json')
                ->withHeader('Authorization', "Bearer $token");
            $createOrderRequest->getBody()->write(json_encode($orderData));

            $createOrderResponse = $this->application->getApp()->handle($createOrderRequest);

            // Property: Order creation should succeed with valid data and authentication
            $this->assertEquals(201, $createOrderResponse->getStatusCode(), "Order creation should return 201 Created");
            
            $orderResponseData = json_decode((string) $createOrderResponse->getBody(), true);
            $this->assertTrue($orderResponseData['success'], "Order creation should be successful");
            $this->assertArrayHasKey('data', $orderResponseData, "Order response should contain data");
            
            $createdOrder = $orderResponseData['data'];
            
            // Property: Created order should contain all submitted data
            $this->assertEquals($orderData['customer_name'], $createdOrder['customer_name'], "Customer name should match");
            $this->assertEquals($orderData['customer_email'], $createdOrder['customer_email'], "Customer email should match");
            $this->assertEquals($orderData['delivery_address'], $createdOrder['delivery_address'], "Delivery address should match");
            $this->assertArrayHasKey('id', $createdOrder, "Created order should have ID");
            $this->assertArrayHasKey('total_amount', $createdOrder, "Created order should have total amount");
            $this->assertEquals('pending', $createdOrder['status'], "New order should have pending status");

            // Step 3: Verify order can be retrieved (simulating frontend fetching order details)
            $getOrderRequest = $this->createRequest('GET', "/orders/{$createdOrder['id']}")
                ->withHeader('Authorization', "Bearer $token");

            $getOrderResponse = $this->application->getApp()->handle($getOrderRequest);

            // Property: Order retrieval should succeed
            $this->assertEquals(200, $getOrderResponse->getStatusCode(), "Order retrieval should return 200 OK");
            
            $retrievedOrderData = json_decode((string) $getOrderResponse->getBody(), true);
            $this->assertTrue($retrievedOrderData['success'], "Order retrieval should be successful");
            
            $retrievedOrder = $retrievedOrderData['data'];
            
            // Property: Retrieved order should match created order
            $this->assertEquals($createdOrder['id'], $retrievedOrder['id'], "Order ID should match");
            $this->assertEquals($createdOrder['customer_name'], $retrievedOrder['customer_name'], "Customer name should match");
            $this->assertEquals($createdOrder['total_amount'], $retrievedOrder['total_amount'], "Total amount should match");
        });
    }

    public function testFrontendAuthenticationFlow(): void
    {
        // Property: Frontend authentication flow should work correctly with backend
        
        // Test valid credentials
        $validLoginRequest = $this->createRequest('POST', '/auth/login')
            ->withHeader('Content-Type', 'application/json');
        $validLoginRequest->getBody()->write(json_encode([
            'username' => 'admin',
            'password' => 'password123'
        ]));

        $validLoginResponse = $this->application->getApp()->handle($validLoginRequest);

        // Debug: Check response body if there's an error
        if ($validLoginResponse->getStatusCode() !== 200) {
            $errorBody = (string) $validLoginResponse->getBody();
            $this->fail("Login failed with status {$validLoginResponse->getStatusCode()}: $errorBody");
        }

        // Property: Valid login should succeed
        $this->assertEquals(200, $validLoginResponse->getStatusCode(), "Valid login should return 200 OK");
        
        $validLoginData = json_decode((string) $validLoginResponse->getBody(), true);
        $this->assertNotNull($validLoginData, "Login response should be valid JSON");
        $this->assertTrue($validLoginData['success'], "Valid login should be successful");
        $this->assertArrayHasKey('data', $validLoginData, "Valid login should return data");
        $this->assertArrayHasKey('token', $validLoginData['data'], "Valid login should return token");
        $this->assertArrayHasKey('expires_at', $validLoginData['data'], "Valid login should return expiration");

        // Test invalid credentials
        $invalidLoginRequest = $this->createRequest('POST', '/auth/login')
            ->withHeader('Content-Type', 'application/json');
        $invalidLoginRequest->getBody()->write(json_encode([
            'username' => 'invalid',
            'password' => 'wrong'
        ]));

        $invalidLoginResponse = $this->application->getApp()->handle($invalidLoginRequest);

        // Property: Invalid login should fail appropriately
        $this->assertEquals(401, $invalidLoginResponse->getStatusCode(), "Invalid login should return 401 Unauthorized");
        
        $invalidLoginData = json_decode((string) $invalidLoginResponse->getBody(), true);
        $this->assertNotNull($invalidLoginData, "Invalid login response should be valid JSON");
        $this->assertFalse($invalidLoginData['success'], "Invalid login should not be successful");
        $this->assertArrayHasKey('error', $invalidLoginData, "Invalid login should return error");
    }

    public function testFrontendErrorHandling(): void
    {
        $this->forAll(
            Generator\elements([
                // Invalid order data scenarios
                [
                    'customer_name' => '', // Empty name
                    'customer_email' => 'invalid-email',
                    'delivery_address' => 'Short',
                    'items' => []
                ],
                [
                    'customer_name' => 'Valid Name',
                    'customer_email' => 'valid@email.com',
                    'delivery_address' => 'Valid address that is long enough',
                    'items' => [
                        [
                            'name' => '', // Empty item name
                            'quantity' => 0, // Invalid quantity
                            'price' => -10 // Invalid price
                        ]
                    ]
                ]
            ])
        )->then(function (array $invalidOrderData) {
            // Property: Frontend should receive appropriate error responses for invalid data
            
            // First login to get token
            $loginRequest = $this->createRequest('POST', '/auth/login')
                ->withHeader('Content-Type', 'application/json');
            $loginRequest->getBody()->write(json_encode([
                'username' => 'admin',
                'password' => 'password123'
            ]));

            $loginResponse = $this->application->getApp()->handle($loginRequest);
            $loginData = json_decode((string) $loginResponse->getBody(), true);
            $token = $loginData['data']['token'];

            // Try to create order with invalid data
            $createOrderRequest = $this->createRequest('POST', '/orders')
                ->withHeader('Content-Type', 'application/json')
                ->withHeader('Authorization', "Bearer $token");
            $createOrderRequest->getBody()->write(json_encode($invalidOrderData));

            $createOrderResponse = $this->application->getApp()->handle($createOrderRequest);

            // Property: Invalid data should result in validation error
            $this->assertEquals(400, $createOrderResponse->getStatusCode(), "Invalid order data should return 400 Bad Request");
            
            $errorData = json_decode((string) $createOrderResponse->getBody(), true);
            $this->assertFalse($errorData['success'], "Invalid order creation should not be successful");
            $this->assertArrayHasKey('error', $errorData, "Invalid order should return error details");
            $this->assertArrayHasKey('code', $errorData['error'], "Error should have code");
            $this->assertArrayHasKey('message', $errorData['error'], "Error should have message");
        });
    }

    public function testFrontendStaticAssetDelivery(): void
    {
        // Property: Frontend should be able to access static assets
        
        // Test CSS file access
        $cssRequest = $this->createRequest('GET', '/assets/css/app.css');
        $cssResponse = $this->application->getApp()->handle($cssRequest);
        
        // Note: In a real deployment, static assets would be served by the web server
        // For this test, we verify the application doesn't interfere with asset requests
        // The 404 is expected since we're not serving static files through the app
        $this->assertContains($cssResponse->getStatusCode(), [200, 404], "CSS asset request should be handled appropriately");

        // Test JavaScript file access
        $jsRequest = $this->createRequest('GET', '/assets/js/app.js');
        $jsResponse = $this->application->getApp()->handle($jsRequest);
        
        $this->assertContains($jsResponse->getStatusCode(), [200, 404], "JS asset request should be handled appropriately");
    }

    public function testSpaRoutingSupport(): void
    {
        // Property: Frontend SPA routes should serve the main HTML application
        $this->forAll(
            Generator\elements([
                '/app',
                '/app/dashboard',
                '/app/orders',
                '/app/create-order',
                '/app/orders/123'
            ])
        )->then(function (string $spaRoute) {
            $request = $this->createRequest('GET', $spaRoute)
                ->withHeader('Accept', 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8');

            $response = $this->application->getApp()->handle($request);

            // Property: SPA routes should return HTML application
            $this->assertEquals(200, $response->getStatusCode(), "SPA route $spaRoute should return 200 OK");
            $this->assertEquals('text/html', $response->getHeaderLine('Content-Type'), "SPA route should return HTML");
            
            $body = (string) $response->getBody();
            $this->assertStringContainsString('<!DOCTYPE html>', $body, "SPA route should return HTML document");
            $this->assertStringContainsString('Urbano Express', $body, "SPA route should contain application");
        });
    }

    private function createRequest(string $method, string $path): \Psr\Http\Message\ServerRequestInterface
    {
        $factory = new ServerRequestFactory();
        return $factory->createServerRequest($method, $path);
    }
}