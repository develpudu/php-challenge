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
 * **Feature: urbano-express-api, Property 1: Creación y persistencia de pedidos**
 * **Validates: Requirements 1.1, 1.3, 1.5**
 */
class OrderCreationPersistenceTest extends TestCase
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

    public function testOrderCreationAndPersistence(): void
    {
        $this->forAll(
            Generator\elements(['Juan Pérez', 'María García', 'Carlos López']),
            Generator\elements(['juan@test.com', 'maria@example.org', 'carlos@demo.net']),
            Generator\oneOf(
                Generator\constant(null),
                Generator\elements(['+54911234567', '+34612345678'])
            ),
            Generator\elements(['Av. Corrientes 1234, CABA', 'Calle Mayor 123, Madrid'])
        )->then(function ($customerName, $customerEmail, $customerPhone, $deliveryAddress) {
            // Create a simple valid item array
            $items = [
                [
                    'name' => 'Producto Test',
                    'quantity' => 2,
                    'price' => 25.50,
                    'sku' => 'TEST001'
                ]
            ];

            // Create order from generated data
            $order = new Order(
                $customerName,
                $customerEmail,
                $deliveryAddress,
                $items,
                $customerPhone
            );

            // Store the original data for comparison
            $originalCustomerName = $order->getCustomerName();
            $originalCustomerEmail = $order->getCustomerEmail();
            $originalCustomerPhone = $order->getCustomerPhone();
            $originalDeliveryAddress = $order->getDeliveryAddress();
            $originalItems = $order->getItems();
            $originalTotalAmount = $order->getTotalAmount();
            $originalStatus = $order->getStatus();

            // Property: Creating and persisting an order should return the same order with an ID
            $persistedOrder = $this->repository->create($order);

            // Verify the order was assigned an ID
            $this->assertNotNull($persistedOrder->getId());
            $this->assertIsInt($persistedOrder->getId());
            $this->assertGreaterThan(0, $persistedOrder->getId());

            // Verify all original data is preserved
            $this->assertEquals($originalCustomerName, $persistedOrder->getCustomerName());
            $this->assertEquals($originalCustomerEmail, $persistedOrder->getCustomerEmail());
            $this->assertEquals($originalCustomerPhone, $persistedOrder->getCustomerPhone());
            $this->assertEquals($originalDeliveryAddress, $persistedOrder->getDeliveryAddress());
            $this->assertEquals($originalItems, $persistedOrder->getItems());
            $this->assertEquals($originalTotalAmount, $persistedOrder->getTotalAmount());
            $this->assertEquals($originalStatus, $persistedOrder->getStatus());

            // Property: The persisted order should be retrievable by its ID
            $retrievedOrder = $this->repository->findById($persistedOrder->getId());
            
            $this->assertNotNull($retrievedOrder);
            $this->assertEquals($persistedOrder->getId(), $retrievedOrder->getId());
            $this->assertEquals($persistedOrder->getCustomerName(), $retrievedOrder->getCustomerName());
            $this->assertEquals($persistedOrder->getCustomerEmail(), $retrievedOrder->getCustomerEmail());
            $this->assertEquals($persistedOrder->getCustomerPhone(), $retrievedOrder->getCustomerPhone());
            $this->assertEquals($persistedOrder->getDeliveryAddress(), $retrievedOrder->getDeliveryAddress());
            $this->assertEquals($persistedOrder->getItems(), $retrievedOrder->getItems());
            $this->assertEquals($persistedOrder->getTotalAmount(), $retrievedOrder->getTotalAmount());
            $this->assertEquals($persistedOrder->getStatus(), $retrievedOrder->getStatus());

            // Property: The order should appear in the list of all orders
            $allOrders = $this->repository->findAll();
            $orderIds = array_map(fn($o) => $o->getId(), $allOrders);
            $this->assertContains($persistedOrder->getId(), $orderIds);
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