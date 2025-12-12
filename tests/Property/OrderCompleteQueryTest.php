<?php

declare(strict_types=1);

namespace Tests\Property;

use App\Config\Database;
use App\Models\Order;
use App\Repositories\OrderRepository;
use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;

/**
 * **Feature: urbano-express-api, Property 2: Consulta completa de pedidos**
 * **Validates: Requirements 2.1, 2.3, 2.4**
 */
class OrderCompleteQueryTest extends TestCase
{
    use TestTrait;

    private Database $database;
    private OrderRepository $repository;

    protected function setUp(): void
    {
        // Use SQLite in memory for testing
        $_ENV['DB_TYPE'] = 'sqlite';
        $_ENV['DB_SQLITE_PATH'] = ':memory:';
        
        $this->database = new Database();
        $this->repository = new OrderRepository($this->database);
        
        // Create the orders table
        $this->createOrdersTable();
    }

    protected function tearDown(): void
    {
        unset($_ENV['DB_TYPE']);
        unset($_ENV['DB_SQLITE_PATH']);
    }

    public function testCompleteOrderQuery(): void
    {
        $this->forAll(
            Generator\choose(0, 10) // Number of orders to create
        )->then(function (int $numberOfOrders) {
            // Clear any existing data
            $this->database->getConnection()->exec('DELETE FROM orders');

            // Create the specified number of orders
            $createdOrders = [];
            for ($i = 0; $i < $numberOfOrders; $i++) {
                $order = new Order(
                    "Customer $i",
                    "customer$i@test.com",
                    "Address $i",
                    [
                        [
                            'name' => "Product $i",
                            'quantity' => $i + 1,
                            'price' => ($i + 1) * 10.0,
                            'sku' => "SKU00$i"
                        ]
                    ]
                );
                
                $createdOrders[] = $this->repository->create($order);
            }

            // Property: Querying all orders should return exactly the number of orders created
            $allOrders = $this->repository->findAll();
            $this->assertCount($numberOfOrders, $allOrders);

            // Property: Each returned order should contain all relevant fields
            foreach ($allOrders as $order) {
                $this->assertNotNull($order->getId());
                $this->assertIsInt($order->getId());
                $this->assertIsString($order->getCustomerName());
                $this->assertNotEmpty($order->getCustomerName());
                $this->assertIsString($order->getCustomerEmail());
                $this->assertNotEmpty($order->getCustomerEmail());
                $this->assertIsString($order->getDeliveryAddress());
                $this->assertNotEmpty($order->getDeliveryAddress());
                $this->assertIsArray($order->getItems());
                $this->assertNotEmpty($order->getItems());
                $this->assertIsFloat($order->getTotalAmount());
                $this->assertGreaterThan(0, $order->getTotalAmount());
                $this->assertIsString($order->getStatus());
                $this->assertNotEmpty($order->getStatus());
                $this->assertInstanceOf(\DateTime::class, $order->getCreatedAt());
                $this->assertInstanceOf(\DateTime::class, $order->getUpdatedAt());
            }

            // Property: The returned data should be valid JSON serializable
            foreach ($allOrders as $order) {
                $jsonData = $order->jsonSerialize();
                $this->assertIsArray($jsonData);
                
                // Verify JSON encoding works without errors
                $jsonString = json_encode($jsonData);
                $this->assertNotFalse($jsonString);
                $this->assertEquals(JSON_ERROR_NONE, json_last_error());
                
                // Verify all required fields are present in JSON
                $this->assertArrayHasKey('id', $jsonData);
                $this->assertArrayHasKey('customer_name', $jsonData);
                $this->assertArrayHasKey('customer_email', $jsonData);
                $this->assertArrayHasKey('delivery_address', $jsonData);
                $this->assertArrayHasKey('items', $jsonData);
                $this->assertArrayHasKey('total_amount', $jsonData);
                $this->assertArrayHasKey('status', $jsonData);
                $this->assertArrayHasKey('created_at', $jsonData);
                $this->assertArrayHasKey('updated_at', $jsonData);
            }

            // Property: When no orders exist, should return empty array (not null)
            if ($numberOfOrders === 0) {
                $this->assertIsArray($allOrders);
                $this->assertEmpty($allOrders);
            }

            // Property: Orders should be returned in descending order by creation date
            if ($numberOfOrders > 1) {
                for ($i = 0; $i < count($allOrders) - 1; $i++) {
                    // For descending order, earlier items should have later or equal timestamps
                    $this->assertGreaterThanOrEqual(
                        $allOrders[$i + 1]->getCreatedAt()->getTimestamp(),
                        $allOrders[$i]->getCreatedAt()->getTimestamp(),
                        'Orders should be sorted by created_at in descending order'
                    );
                }
            }

            // Property: The count method should return the same number as findAll
            $count = $this->repository->count();
            $this->assertEquals($numberOfOrders, $count);
            $this->assertEquals(count($allOrders), $count);
        });
    }

    public function testOrderQueryWithPagination(): void
    {
        $this->forAll(
            Generator\choose(5, 15), // Total number of orders
            Generator\choose(1, 5),  // Limit
            Generator\choose(0, 10)  // Offset
        )->then(function (int $totalOrders, int $limit, int $offset) {
            // Clear any existing data
            $this->database->getConnection()->exec('DELETE FROM orders');

            // Create orders
            for ($i = 0; $i < $totalOrders; $i++) {
                $order = new Order(
                    "Customer $i",
                    "customer$i@test.com",
                    "Address $i",
                    [
                        [
                            'name' => "Product $i",
                            'quantity' => 1,
                            'price' => 10.0
                        ]
                    ]
                );
                
                $this->repository->create($order);
            }

            // Property: Paginated query should respect limit and offset
            $paginatedOrders = $this->repository->findAll($limit, $offset);
            
            // Calculate expected count - if offset is beyond total, should return 0
            $expectedCount = 0;
            if ($offset < $totalOrders) {
                $remainingOrders = $totalOrders - $offset;
                $expectedCount = min($limit, $remainingOrders);
            }
            
            $this->assertCount($expectedCount, $paginatedOrders);
            
            // Property: Each paginated result should still contain all required fields
            foreach ($paginatedOrders as $order) {
                $this->assertNotNull($order->getId());
                $this->assertIsString($order->getCustomerName());
                $this->assertIsString($order->getCustomerEmail());
                $this->assertIsArray($order->getItems());
                $this->assertIsFloat($order->getTotalAmount());
            }
        });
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