<?php

declare(strict_types=1);

namespace Tests\Property;

use App\Config\Database;
use App\Controllers\OrderController;
use App\Models\Order;
use App\Repositories\OrderRepository;
use App\Services\LoggerService;
use App\Services\OrderService;
use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

/**
 * **Feature: urbano-express-api, Property 5: Manejo de recursos no encontrados**
 * **Validates: Requirements 3.2**
 */
class OrderNotFoundTest extends TestCase
{
    use TestTrait;

    private Database $database;
    private OrderRepository $repository;
    private OrderService $service;
    private LoggerService $loggerService;
    private OrderController $controller;

    protected function setUp(): void
    {
        // Use SQLite in memory for testing
        $_ENV['DB_TYPE'] = 'sqlite';
        $_ENV['DB_SQLITE_PATH'] = ':memory:';
        
        $this->database = new Database();
        $this->repository = new OrderRepository($this->database);
        $this->service = new OrderService($this->repository);
        $this->loggerService = new LoggerService('/tmp/test_order_not_found.log', 'debug');
        $this->controller = new OrderController($this->service, $this->loggerService);
        
        // Create the orders table
        $this->createOrdersTable();
    }

    protected function tearDown(): void
    {
        unset($_ENV['DB_TYPE']);
        unset($_ENV['DB_SQLITE_PATH']);
        
        // Clean up log file
        if (file_exists('/tmp/test_order_not_found.log')) {
            unlink('/tmp/test_order_not_found.log');
        }
    }

    public function testNonExistentOrderIds(): void
    {
        $this->forAll(
            Generator\choose(1, 5), // Number of existing orders
            Generator\choose(100, 999) // Non-existent ID range
        )->then(function (int $existingOrders, int $nonExistentId) {
            // Clear any existing data
            $this->database->getConnection()->exec('DELETE FROM orders');

            // Create some existing orders
            $existingIds = [];
            for ($i = 0; $i < $existingOrders; $i++) {
                $order = new Order(
                    "Customer $i",
                    "customer$i@test.com",
                    "Address $i",
                    [['name' => "Product $i", 'quantity' => 1, 'price' => 10.0]]
                );
                
                $createdOrder = $this->repository->create($order);
                $existingIds[] = $createdOrder->getId();
            }

            // Ensure the non-existent ID doesn't conflict with existing ones
            while (in_array($nonExistentId, $existingIds)) {
                $nonExistentId++;
            }

            // Property: Requesting a non-existent order ID should return 404
            $request = $this->createGetRequest("/orders/$nonExistentId");
            $request = $request->withAttribute('user_id', 'test_user');
            $request = $request->withAttribute('correlation_id', 'test_correlation');
            
            $response = new Response();
            $args = ['id' => (string) $nonExistentId];

            $result = $this->controller->getOrderById($request, $response, $args);

            // Property: Response should have status 404
            $this->assertEquals(404, $result->getStatusCode(), "Non-existent order should return 404");

            // Property: Response should be valid JSON
            $body = (string) $result->getBody();
            $data = json_decode($body, true);
            $this->assertNotNull($data, "Response should be valid JSON");
            $this->assertEquals(JSON_ERROR_NONE, json_last_error(), "Response should be valid JSON");

            // Property: Response should indicate failure
            $this->assertFalse($data['success'], "Response should indicate failure");

            // Property: Response should contain error information
            $this->assertArrayHasKey('error', $data, "Response should contain error");
            $error = $data['error'];
            
            $this->assertArrayHasKey('code', $error, "Error should have code");
            $this->assertArrayHasKey('message', $error, "Error should have message");
            $this->assertArrayHasKey('status', $error, "Error should have status");

            // Property: Error should have appropriate code and status
            $this->assertEquals('ORDER_NOT_FOUND', $error['code'], "Error code should be ORDER_NOT_FOUND");
            $this->assertEquals(404, $error['status'], "Error status should be 404");
            $this->assertStringContainsString('not found', strtolower($error['message']), "Error message should mention 'not found'");

            // Property: Response should have correct Content-Type
            $this->assertEquals('application/json', $result->getHeaderLine('Content-Type'), "Response should have JSON content type");
        });
    }

    public function testEmptyDatabase(): void
    {
        // Clear database
        $this->database->getConnection()->exec('DELETE FROM orders');

        $this->forAll(
            Generator\choose(1, 100) // Any positive ID
        )->then(function (int $orderId) {
            // Property: Any ID should return 404 when database is empty
            $request = $this->createGetRequest("/orders/$orderId");
            $request = $request->withAttribute('user_id', 'test_user');
            $request = $request->withAttribute('correlation_id', 'test_correlation');
            
            $response = new Response();
            $args = ['id' => (string) $orderId];

            $result = $this->controller->getOrderById($request, $response, $args);

            // Property: Should return 404 for any ID when database is empty
            $this->assertEquals(404, $result->getStatusCode(), "Any ID should return 404 when database is empty");

            $body = (string) $result->getBody();
            $data = json_decode($body, true);
            
            $this->assertFalse($data['success'], "Response should indicate failure");
            $this->assertEquals('ORDER_NOT_FOUND', $data['error']['code'], "Error code should be ORDER_NOT_FOUND");
        });
    }

    public function testLargeNonExistentIds(): void
    {
        // Create a few orders
        for ($i = 0; $i < 3; $i++) {
            $order = new Order(
                "Customer $i",
                "customer$i@test.com",
                "Address $i",
                [['name' => "Product $i", 'quantity' => 1, 'price' => 10.0]]
            );
            $this->repository->create($order);
        }

        $this->forAll(
            Generator\choose(1000000, 9999999) // Very large IDs
        )->then(function (int $largeId) {
            // Property: Very large non-existent IDs should also return 404
            $request = $this->createGetRequest("/orders/$largeId");
            $request = $request->withAttribute('user_id', 'test_user');
            $request = $request->withAttribute('correlation_id', 'test_correlation');
            
            $response = new Response();
            $args = ['id' => (string) $largeId];

            $result = $this->controller->getOrderById($request, $response, $args);

            // Property: Large non-existent IDs should return 404
            $this->assertEquals(404, $result->getStatusCode(), "Large non-existent ID should return 404");

            $body = (string) $result->getBody();
            $data = json_decode($body, true);
            
            $this->assertFalse($data['success'], "Response should indicate failure");
            $this->assertEquals('ORDER_NOT_FOUND', $data['error']['code'], "Error code should be ORDER_NOT_FOUND");
        });
    }

    public function testConsistentErrorFormat(): void
    {
        $this->forAll(
            Generator\choose(50, 150) // Range of non-existent IDs
        )->then(function (int $nonExistentId) {
            $request = $this->createGetRequest("/orders/$nonExistentId");
            $request = $request->withAttribute('user_id', 'test_user');
            $request = $request->withAttribute('correlation_id', 'test_correlation');
            
            $response = new Response();
            $args = ['id' => (string) $nonExistentId];

            $result = $this->controller->getOrderById($request, $response, $args);

            $body = (string) $result->getBody();
            $data = json_decode($body, true);

            // Property: Error format should be consistent across all 404 responses
            $this->assertArrayHasKey('success', $data, "Response should have success field");
            $this->assertArrayHasKey('error', $data, "Response should have error field");
            
            $error = $data['error'];
            $this->assertArrayHasKey('code', $error, "Error should have code field");
            $this->assertArrayHasKey('message', $error, "Error should have message field");
            $this->assertArrayHasKey('status', $error, "Error should have status field");

            // Property: Error fields should have correct types
            $this->assertIsBool($data['success'], "Success should be boolean");
            $this->assertIsString($error['code'], "Error code should be string");
            $this->assertIsString($error['message'], "Error message should be string");
            $this->assertIsInt($error['status'], "Error status should be integer");

            // Property: Error values should be consistent
            $this->assertFalse($data['success'], "Success should be false for 404");
            $this->assertEquals('ORDER_NOT_FOUND', $error['code'], "Error code should be ORDER_NOT_FOUND");
            $this->assertEquals(404, $error['status'], "Error status should be 404");
            $this->assertNotEmpty($error['message'], "Error message should not be empty");
        });
    }

    public function testNoDataFieldIn404Response(): void
    {
        $this->forAll(
            Generator\choose(200, 300) // Non-existent ID range
        )->then(function (int $nonExistentId) {
            $request = $this->createGetRequest("/orders/$nonExistentId");
            $request = $request->withAttribute('user_id', 'test_user');
            $request = $request->withAttribute('correlation_id', 'test_correlation');
            
            $response = new Response();
            $args = ['id' => (string) $nonExistentId];

            $result = $this->controller->getOrderById($request, $response, $args);

            $body = (string) $result->getBody();
            $data = json_decode($body, true);

            // Property: 404 responses should not contain a 'data' field
            $this->assertArrayNotHasKey('data', $data, "404 response should not contain data field");

            // Property: 404 responses should only contain success and error fields
            $expectedKeys = ['success', 'error'];
            $actualKeys = array_keys($data);
            sort($expectedKeys);
            sort($actualKeys);
            $this->assertEquals($expectedKeys, $actualKeys, "404 response should only contain success and error fields");
        });
    }

    private function createGetRequest(string $path): \Psr\Http\Message\ServerRequestInterface
    {
        $factory = new ServerRequestFactory();
        return $factory->createServerRequest('GET', $path);
    }

    private function createOrdersTable(): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS orders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            customer_name VARCHAR(255) NOT NULL,
            customer_email VARCHAR(255) NOT NULL,
            customer_phone VARCHAR(20),
            delivery_address TEXT NOT NULL,
            items TEXT NOT NULL,
            total_amount DECIMAL(10,2) NOT NULL,
            status VARCHAR(50) DEFAULT 'pending',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )";

        $this->database->getConnection()->exec($sql);
    }
}