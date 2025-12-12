<?php

declare(strict_types=1);

namespace Tests\Property;

use App\Config\Database;
use App\Repositories\OrderRepository;
use App\Services\OrderService;
use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use InvalidArgumentException;

/**
 * **Feature: urbano-express-api, Property 3: Validación de entrada**
 * **Validates: Requirements 1.2, 1.4**
 */
class OrderValidationTest extends TestCase
{
    use TestTrait;

    private Database $database;
    private OrderRepository $repository;
    private OrderService $service;

    protected function setUp(): void
    {
        // Use SQLite in memory for testing
        $_ENV['DB_TYPE'] = 'sqlite';
        $_ENV['DB_SQLITE_PATH'] = ':memory:';
        
        $this->database = new Database();
        $this->repository = new OrderRepository($this->database);
        $this->service = new OrderService($this->repository);
        
        // Create the orders table
        $this->createOrdersTable();
    }

    protected function tearDown(): void
    {
        unset($_ENV['DB_TYPE']);
        unset($_ENV['DB_SQLITE_PATH']);
    }

    public function testValidOrderDataValidation(): void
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
            $validOrderData = [
                'customer_name' => $customerName,
                'customer_email' => $customerEmail,
                'customer_phone' => $customerPhone,
                'delivery_address' => $deliveryAddress,
                'items' => [
                    [
                        'name' => 'Producto Test',
                        'quantity' => 2,
                        'price' => 25.50,
                        'sku' => 'TEST001'
                    ]
                ]
            ];

            // Property: Valid order data should pass validation
            $validation = $this->service->validateOrderData($validOrderData);
            $this->assertTrue($validation->isValid(), 'Valid order data should pass validation');
            $this->assertEmpty($validation->getErrors(), 'Valid order data should have no validation errors');

            // Property: Valid order data should create order successfully
            $order = $this->service->createOrder($validOrderData);
            $this->assertNotNull($order->getId(), 'Created order should have an ID');
            $this->assertEquals($customerName, $order->getCustomerName());
            $this->assertEquals($customerEmail, $order->getCustomerEmail());
            $this->assertEquals($customerPhone, $order->getCustomerPhone());
            $this->assertEquals($deliveryAddress, $order->getDeliveryAddress());
        });
    }

    public function testInvalidOrderDataValidation(): void
    {
        // Test missing customer name
        $this->forAll(
            Generator\elements(['', '   ', null])
        )->then(function ($invalidName) {
            $invalidData = [
                'customer_name' => $invalidName,
                'customer_email' => 'test@example.com',
                'delivery_address' => 'Test Address',
                'items' => [
                    ['name' => 'Product', 'quantity' => 1, 'price' => 10.0]
                ]
            ];

            // Property: Invalid customer name should fail validation
            $validation = $this->service->validateOrderData($invalidData);
            $this->assertFalse($validation->isValid(), 'Invalid customer name should fail validation');
            $this->assertArrayHasKey('customer_name', $validation->getErrors());

            // Property: Invalid data should throw exception when creating order
            $this->expectException(InvalidArgumentException::class);
            $this->service->createOrder($invalidData);
        });
    }

    public function testInvalidEmailValidation(): void
    {
        $this->forAll(
            Generator\elements(['invalid-email', 'test@', '@example.com', 'test.example.com', ''])
        )->then(function ($invalidEmail) {
            $invalidData = [
                'customer_name' => 'Test Customer',
                'customer_email' => $invalidEmail,
                'delivery_address' => 'Test Address',
                'items' => [
                    ['name' => 'Product', 'quantity' => 1, 'price' => 10.0]
                ]
            ];

            // Property: Invalid email should fail validation
            $validation = $this->service->validateOrderData($invalidData);
            $this->assertFalse($validation->isValid(), 'Invalid email should fail validation');
            $this->assertArrayHasKey('customer_email', $validation->getErrors());
        });
    }

    public function testInvalidItemsValidation(): void
    {
        // Test empty items array
        $emptyItemsData = [
            'customer_name' => 'Test Customer',
            'customer_email' => 'test@example.com',
            'delivery_address' => 'Test Address',
            'items' => []
        ];

        $validation = $this->service->validateOrderData($emptyItemsData);
        $this->assertFalse($validation->isValid(), 'Empty items should fail validation');
        $this->assertArrayHasKey('items', $validation->getErrors());

        // Test invalid item data
        $this->forAll(
            Generator\oneOf(
                Generator\constant([['name' => '', 'quantity' => 1, 'price' => 10.0]]), // Empty name
                Generator\constant([['name' => 'Product', 'quantity' => 0, 'price' => 10.0]]), // Zero quantity
                Generator\constant([['name' => 'Product', 'quantity' => -1, 'price' => 10.0]]), // Negative quantity
                Generator\constant([['name' => 'Product', 'quantity' => 1, 'price' => -5.0]]), // Negative price
                Generator\constant([['quantity' => 1, 'price' => 10.0]]), // Missing name
                Generator\constant([['name' => 'Product', 'price' => 10.0]]), // Missing quantity
                Generator\constant([['name' => 'Product', 'quantity' => 1]]) // Missing price
            )
        )->then(function ($invalidItems) {
            $invalidData = [
                'customer_name' => 'Test Customer',
                'customer_email' => 'test@example.com',
                'delivery_address' => 'Test Address',
                'items' => $invalidItems
            ];

            // Property: Invalid items should fail validation
            $validation = $this->service->validateOrderData($invalidData);
            $this->assertFalse($validation->isValid(), 'Invalid items should fail validation');
            $this->assertArrayHasKey('items', $validation->getErrors());
        });
    }

    public function testTotalCalculation(): void
    {
        $this->forAll(
            Generator\choose(1, 5), // Number of items
            Generator\choose(1, 10), // Quantity range
            Generator\elements([5.0, 10.5, 15.25, 20.0, 25.75]) // Price options
        )->then(function ($numItems, $baseQuantity, $basePrice) {
            $items = [];
            $expectedTotal = 0.0;

            for ($i = 0; $i < $numItems; $i++) {
                $quantity = $baseQuantity + $i;
                $price = $basePrice + ($i * 2.5);
                
                $items[] = [
                    'name' => "Product $i",
                    'quantity' => $quantity,
                    'price' => $price
                ];
                
                $expectedTotal += $quantity * $price;
            }

            // Property: Total calculation should be accurate
            $calculatedTotal = $this->service->calculateTotal($items);
            $this->assertEquals(round($expectedTotal, 2), $calculatedTotal, 'Total calculation should be accurate');

            // Property: Order creation should use correct total
            $orderData = [
                'customer_name' => 'Test Customer',
                'customer_email' => 'test@example.com',
                'delivery_address' => 'Test Address',
                'items' => $items
            ];

            $order = $this->service->createOrder($orderData);
            $this->assertEquals($calculatedTotal, $order->getTotalAmount(), 'Order should have correct total amount');
        });
    }

    public function testFieldLengthValidation(): void
    {
        // Test customer name length
        $longName = str_repeat('a', 256);
        $longNameData = [
            'customer_name' => $longName,
            'customer_email' => 'test@example.com',
            'delivery_address' => 'Test Address',
            'items' => [['name' => 'Product', 'quantity' => 1, 'price' => 10.0]]
        ];

        $validation = $this->service->validateOrderData($longNameData);
        $this->assertFalse($validation->isValid(), 'Long customer name should fail validation');
        $this->assertArrayHasKey('customer_name', $validation->getErrors());

        // Test email length
        $longEmail = str_repeat('a', 250) . '@test.com';
        $longEmailData = [
            'customer_name' => 'Test Customer',
            'customer_email' => $longEmail,
            'delivery_address' => 'Test Address',
            'items' => [['name' => 'Product', 'quantity' => 1, 'price' => 10.0]]
        ];

        $validation = $this->service->validateOrderData($longEmailData);
        $this->assertFalse($validation->isValid(), 'Long email should fail validation');
        $this->assertArrayHasKey('customer_email', $validation->getErrors());

        // Test phone length
        $longPhone = str_repeat('1', 21);
        $longPhoneData = [
            'customer_name' => 'Test Customer',
            'customer_email' => 'test@example.com',
            'customer_phone' => $longPhone,
            'delivery_address' => 'Test Address',
            'items' => [['name' => 'Product', 'quantity' => 1, 'price' => 10.0]]
        ];

        $validation = $this->service->validateOrderData($longPhoneData);
        $this->assertFalse($validation->isValid(), 'Long phone should fail validation');
        $this->assertArrayHasKey('customer_phone', $validation->getErrors());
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