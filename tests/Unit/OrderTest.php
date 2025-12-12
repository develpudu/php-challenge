<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Order;
use DateTime;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class OrderTest extends TestCase
{
    private array $validOrderData;

    protected function setUp(): void
    {
        $this->validOrderData = [
            'customer_name' => 'Juan Pérez',
            'customer_email' => 'juan@email.com',
            'customer_phone' => '+54911234567',
            'delivery_address' => 'Av. Corrientes 1234, CABA',
            'items' => [
                [
                    'name' => 'Producto 1',
                    'quantity' => 2,
                    'price' => 25.50,
                    'sku' => 'PROD001'
                ],
                [
                    'name' => 'Producto 2',
                    'quantity' => 1,
                    'price' => 15.00
                ]
            ]
        ];
    }

    public function testOrderCreationWithValidData(): void
    {
        $order = new Order(
            $this->validOrderData['customer_name'],
            $this->validOrderData['customer_email'],
            $this->validOrderData['delivery_address'],
            $this->validOrderData['items'],
            $this->validOrderData['customer_phone']
        );

        $this->assertEquals($this->validOrderData['customer_name'], $order->getCustomerName());
        $this->assertEquals($this->validOrderData['customer_email'], $order->getCustomerEmail());
        $this->assertEquals($this->validOrderData['customer_phone'], $order->getCustomerPhone());
        $this->assertEquals($this->validOrderData['delivery_address'], $order->getDeliveryAddress());
        $this->assertEquals($this->validOrderData['items'], $order->getItems());
        $this->assertEquals(66.00, $order->getTotalAmount()); // (2 * 25.50) + (1 * 15.00)
        $this->assertEquals('pending', $order->getStatus());
        $this->assertNull($order->getId());
        $this->assertInstanceOf(DateTime::class, $order->getCreatedAt());
        $this->assertInstanceOf(DateTime::class, $order->getUpdatedAt());
    }

    public function testOrderCreationWithoutPhone(): void
    {
        $order = new Order(
            $this->validOrderData['customer_name'],
            $this->validOrderData['customer_email'],
            $this->validOrderData['delivery_address'],
            $this->validOrderData['items']
        );

        $this->assertNull($order->getCustomerPhone());
    }

    public function testInvalidCustomerName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Customer name cannot be empty');

        new Order(
            '',
            $this->validOrderData['customer_email'],
            $this->validOrderData['delivery_address'],
            $this->validOrderData['items']
        );
    }

    public function testCustomerNameTooLong(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Customer name cannot exceed 255 characters');

        new Order(
            str_repeat('a', 256),
            $this->validOrderData['customer_email'],
            $this->validOrderData['delivery_address'],
            $this->validOrderData['items']
        );
    }

    public function testInvalidEmail(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid email format');

        new Order(
            $this->validOrderData['customer_name'],
            'invalid-email',
            $this->validOrderData['delivery_address'],
            $this->validOrderData['items']
        );
    }

    public function testEmailTooLong(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Customer email cannot exceed 255 characters');

        new Order(
            $this->validOrderData['customer_name'],
            str_repeat('a', 250) . '@test.com',
            $this->validOrderData['delivery_address'],
            $this->validOrderData['items']
        );
    }

    public function testPhoneTooLong(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Customer phone cannot exceed 20 characters');

        new Order(
            $this->validOrderData['customer_name'],
            $this->validOrderData['customer_email'],
            $this->validOrderData['delivery_address'],
            $this->validOrderData['items'],
            str_repeat('1', 21)
        );
    }

    public function testEmptyDeliveryAddress(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Delivery address cannot be empty');

        new Order(
            $this->validOrderData['customer_name'],
            $this->validOrderData['customer_email'],
            '',
            $this->validOrderData['items']
        );
    }

    public function testEmptyItems(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Order must contain at least one item');

        new Order(
            $this->validOrderData['customer_name'],
            $this->validOrderData['customer_email'],
            $this->validOrderData['delivery_address'],
            []
        );
    }

    public function testItemMissingName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Item missing required field: name');

        $invalidItems = [
            [
                'quantity' => 1,
                'price' => 10.00
            ]
        ];

        new Order(
            $this->validOrderData['customer_name'],
            $this->validOrderData['customer_email'],
            $this->validOrderData['delivery_address'],
            $invalidItems
        );
    }

    public function testItemInvalidQuantity(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Item quantity must be a positive number');

        $invalidItems = [
            [
                'name' => 'Test Product',
                'quantity' => 0,
                'price' => 10.00
            ]
        ];

        new Order(
            $this->validOrderData['customer_name'],
            $this->validOrderData['customer_email'],
            $this->validOrderData['delivery_address'],
            $invalidItems
        );
    }

    public function testItemNegativePrice(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Item price must be a non-negative number');

        $invalidItems = [
            [
                'name' => 'Test Product',
                'quantity' => 1,
                'price' => -5.00
            ]
        ];

        new Order(
            $this->validOrderData['customer_name'],
            $this->validOrderData['customer_email'],
            $this->validOrderData['delivery_address'],
            $invalidItems
        );
    }

    public function testStatusValidation(): void
    {
        $order = new Order(
            $this->validOrderData['customer_name'],
            $this->validOrderData['customer_email'],
            $this->validOrderData['delivery_address'],
            $this->validOrderData['items']
        );

        $order->setStatus('processing');
        $this->assertEquals('processing', $order->getStatus());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid status');
        $order->setStatus('invalid_status');
    }

    public function testJsonSerialization(): void
    {
        $order = new Order(
            $this->validOrderData['customer_name'],
            $this->validOrderData['customer_email'],
            $this->validOrderData['delivery_address'],
            $this->validOrderData['items'],
            $this->validOrderData['customer_phone']
        );
        $order->setId(1);

        $json = $order->jsonSerialize();

        $this->assertEquals(1, $json['id']);
        $this->assertEquals($this->validOrderData['customer_name'], $json['customer_name']);
        $this->assertEquals($this->validOrderData['customer_email'], $json['customer_email']);
        $this->assertEquals($this->validOrderData['customer_phone'], $json['customer_phone']);
        $this->assertEquals($this->validOrderData['delivery_address'], $json['delivery_address']);
        $this->assertEquals($this->validOrderData['items'], $json['items']);
        $this->assertEquals(66.00, $json['total_amount']);
        $this->assertEquals('pending', $json['status']);
        $this->assertIsString($json['created_at']);
        $this->assertIsString($json['updated_at']);
    }

    public function testFromArray(): void
    {
        $data = [
            'id' => 1,
            'customer_name' => $this->validOrderData['customer_name'],
            'customer_email' => $this->validOrderData['customer_email'],
            'customer_phone' => $this->validOrderData['customer_phone'],
            'delivery_address' => $this->validOrderData['delivery_address'],
            'items' => $this->validOrderData['items'],
            'status' => 'processing',
            'created_at' => '2024-12-12T10:30:00Z',
            'updated_at' => '2024-12-12T10:30:00Z'
        ];

        $order = Order::fromArray($data);

        $this->assertEquals(1, $order->getId());
        $this->assertEquals($data['customer_name'], $order->getCustomerName());
        $this->assertEquals($data['customer_email'], $order->getCustomerEmail());
        $this->assertEquals($data['customer_phone'], $order->getCustomerPhone());
        $this->assertEquals($data['delivery_address'], $order->getDeliveryAddress());
        $this->assertEquals($data['items'], $order->getItems());
        $this->assertEquals('processing', $order->getStatus());
        $this->assertEquals(66.00, $order->getTotalAmount());
    }

    public function testTotalAmountCalculation(): void
    {
        $items = [
            ['name' => 'Item 1', 'quantity' => 3, 'price' => 10.50],
            ['name' => 'Item 2', 'quantity' => 2, 'price' => 25.75]
        ];

        $order = new Order(
            $this->validOrderData['customer_name'],
            $this->validOrderData['customer_email'],
            $this->validOrderData['delivery_address'],
            $items
        );

        // (3 * 10.50) + (2 * 25.75) = 31.50 + 51.50 = 83.00
        $this->assertEquals(83.00, $order->getTotalAmount());
    }

    public function testUpdateTimestamp(): void
    {
        $order = new Order(
            $this->validOrderData['customer_name'],
            $this->validOrderData['customer_email'],
            $this->validOrderData['delivery_address'],
            $this->validOrderData['items']
        );

        $originalUpdatedAt = $order->getUpdatedAt();
        
        // Wait a moment to ensure timestamp difference
        usleep(1000);
        
        $order->updateTimestamp();
        
        $this->assertGreaterThan($originalUpdatedAt, $order->getUpdatedAt());
    }
}