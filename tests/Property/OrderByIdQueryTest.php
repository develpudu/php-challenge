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
 * **Feature: urbano-express-api, Property 4: Consulta por ID existente**
 * **Validates: Requirements 3.1, 3.3**
 */
class OrderByIdQueryTest extends TestCase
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
        $this->loggerService = new LoggerService('/tmp/test_order_controller.log', 'debug');
        $this->controller = new OrderController($this->service, $this->loggerService);
        
        // Create the orders table
        $this->createOrdersTable();
    }

    protected function tearDown(): void
    {
        unset($_ENV['DB_TYPE']);
        unset($_ENV['DB_SQLITE_PATH']);
        
        // Clean up log file
        if (file_exists('/tmp/test_order_controller.log')) {
            unlink('/tmp/test_order_controller.log');
        }
    }

    public function testOrderByIdQuery(): void
    {
        $this->forAll(
            Generator\choose(1, 10) // Number of orders to create
        )->then(function (int $numberOfOrders) {
            // Clear any existing data
            $this->database->getConnection()->exec('DELETE FROM orders');

            // Create orders and store their IDs
            $createdOrderIds = [];
            for ($i = 0; $i < $numberOfOrders; $i++) {
                $order = new Order(
                    "Customer $i",
                    "customer$i@test.com",
                    "Address $i",
                    [
                        [
                            'name' => "Product $i",
                            'quantity' => $i + 1,
                            'price' => ($i + 1) * 10.0
                        ]
                    ]
                );
                
                $createdOrder = $this->repository->create($order);
                $createdOrderIds[] = $createdOrder->getId();
            }

            // Property: For any existing order ID, the controller should return the order with status 200
            foreach ($createdOrderIds as $orderId) {
                $request = $this->createGetRequest("/orders/$orderId");
                $request = $request->withAttribute('user_id', 'test_user');
                $request = $request->withAttribute('correlation_id', 'test_correlation');
                
                $response = new Response();
                $args = ['id' => (string) $orderId];

                $result = $this->controller->getOrderById($request, $response, $args);

                // Property: Response should have status 200
                $this->assertEquals(200, $result->getStatusCode(), "Existing order should return status 200");

                // Property: Response should be valid JSON
                $body = (string) $result->getBody();
                $data = json_decode($body, true);
                $this->assertNotNull($data, "Response should be valid JSON");
                $this->assertEquals(JSON_ERROR_NONE, json_last_error(), "Response should be valid JSON");

                // Property: Response should have success=true
                $this->assertTrue($data['success'], "Response should indicate success");

                // Property: Response should contain order data
                $this->assertArrayHasKey('data', $data, "Response should contain data");
                $orderData = $data['data'];

                // Property: Returned order should have the requested ID
                $this->assertEquals($orderId, $orderData['id'], "Returned order should have correct ID");

                // Property: Returned order should have all required fields
                $requiredFields = ['id', 'customer_name', 'customer_email', 'delivery_address', 'items', 'total_amount', 'status', 'created_at', 'updated_at'];
                foreach ($requiredFields as $field) {
                    $this->assertArrayHasKey($field, $orderData, "Order should have field: $field");
                }

                // Property: Order data should match what was stored
                // Find the index of this order in our created orders
                $orderIndex = array_search($orderId, $createdOrderIds);
                $this->assertEquals("Customer $orderIndex", $orderData['customer_name'], "Customer name should match");
                $this->assertEquals("customer$orderIndex@test.com", $orderData['customer_email'], "Customer email should match");
                $this->assertIsArray($orderData['items'], "Items should be an array");
                $this->assertNotEmpty($orderData['items'], "Items should not be empty");
                $this->assertTrue(is_float($orderData['total_amount']) || is_int($orderData['total_amount']), "Total amount should be numeric");
                $this->assertGreaterThan(0, $orderData['total_amount'], "Total amount should be positive");
            }
        });
    }

    public function testValidIdFormats(): void
    {
        // Create a test order first
        $order = new Order(
            "Test Customer",
            "test@example.com",
            "Test Address",
            [['name' => 'Test Product', 'quantity' => 1, 'price' => 10.0]]
        );
        $createdOrder = $this->repository->create($order);
        $validId = $createdOrder->getId();

        $this->forAll(
            Generator\elements([
                (string) $validId,
                "  $validId  ", // With whitespace (should be handled by routing)
                sprintf('%d', $validId) // Formatted as integer
            ])
        )->then(function (string $idString) use ($validId) {
            $trimmedId = trim($idString);
            
            // Skip if not a valid digit string after trimming
            if (!ctype_digit($trimmedId)) {
                return;
            }

            $request = $this->createGetRequest("/orders/$trimmedId");
            $request = $request->withAttribute('user_id', 'test_user');
            $request = $request->withAttribute('correlation_id', 'test_correlation');
            
            $response = new Response();
            $args = ['id' => $trimmedId];

            $result = $this->controller->getOrderById($request, $response, $args);

            // Property: Valid ID formats should return 200 for existing orders
            $this->assertEquals(200, $result->getStatusCode(), "Valid ID format should return 200");

            $body = (string) $result->getBody();
            $data = json_decode($body, true);
            
            $this->assertTrue($data['success'], "Valid ID should return success");
            $this->assertEquals($validId, $data['data']['id'], "Should return correct order");
        });
    }

    public function testResponseContentType(): void
    {
        // Create a test order
        $order = new Order(
            "Test Customer",
            "test@example.com",
            "Test Address",
            [['name' => 'Test Product', 'quantity' => 1, 'price' => 10.0]]
        );
        $createdOrder = $this->repository->create($order);
        $orderId = $createdOrder->getId();

        $request = $this->createGetRequest("/orders/$orderId");
        $request = $request->withAttribute('user_id', 'test_user');
        $request = $request->withAttribute('correlation_id', 'test_correlation');
        
        $response = new Response();
        $args = ['id' => (string) $orderId];

        $result = $this->controller->getOrderById($request, $response, $args);

        // Property: Response should have correct Content-Type header
        $this->assertEquals('application/json', $result->getHeaderLine('Content-Type'), "Response should have JSON content type");

        // Property: Response body should be valid JSON
        $body = (string) $result->getBody();
        $this->assertJson($body, "Response body should be valid JSON");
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