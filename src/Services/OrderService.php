<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Order;
use App\Repositories\OrderRepositoryInterface;
use InvalidArgumentException;

class OrderService
{
    private OrderRepositoryInterface $orderRepository;

    public function __construct(OrderRepositoryInterface $orderRepository)
    {
        $this->orderRepository = $orderRepository;
    }

    /**
     * Validate order data before creating an order
     */
    public function validateOrderData(array $data): ValidationResult
    {
        $errors = [];

        // Validate customer_name
        if (!isset($data['customer_name']) || empty(trim($data['customer_name']))) {
            $errors['customer_name'] = ['Customer name is required'];
        } elseif (strlen(trim($data['customer_name'])) > 255) {
            $errors['customer_name'] = ['Customer name cannot exceed 255 characters'];
        }

        // Validate customer_email
        if (!isset($data['customer_email']) || empty(trim($data['customer_email']))) {
            $errors['customer_email'] = ['Customer email is required'];
        } elseif (strlen($data['customer_email']) > 255) {
            $errors['customer_email'] = ['Customer email cannot exceed 255 characters'];
        } elseif (!filter_var($data['customer_email'], FILTER_VALIDATE_EMAIL)) {
            $errors['customer_email'] = ['Invalid email format'];
        }

        // Validate customer_phone (optional)
        if (isset($data['customer_phone']) && !empty($data['customer_phone'])) {
            if (strlen($data['customer_phone']) > 20) {
                $errors['customer_phone'] = ['Customer phone cannot exceed 20 characters'];
            }
        }

        // Validate delivery_address
        if (!isset($data['delivery_address']) || empty(trim($data['delivery_address']))) {
            $errors['delivery_address'] = ['Delivery address is required'];
        }

        // Validate items
        if (!isset($data['items']) || !is_array($data['items']) || empty($data['items'])) {
            $errors['items'] = ['At least one item is required'];
        } else {
            $itemErrors = $this->validateItems($data['items']);
            if (!empty($itemErrors)) {
                $errors['items'] = $itemErrors;
            }
        }

        return new ValidationResult(empty($errors), $errors);
    }

    /**
     * Create a new order with validation and automatic total calculation
     */
    public function createOrder(array $data): Order
    {
        $validation = $this->validateOrderData($data);
        
        if (!$validation->isValid()) {
            throw new InvalidArgumentException('Invalid order data: ' . json_encode($validation->getErrors()));
        }

        // Transform and clean data
        $transformedData = $this->transformOrderData($data);

        // Create order instance
        $order = new Order(
            $transformedData['customer_name'],
            $transformedData['customer_email'],
            $transformedData['delivery_address'],
            $transformedData['items'],
            $transformedData['customer_phone']
        );

        // Persist to database
        return $this->orderRepository->create($order);
    }

    /**
     * Calculate total amount for items
     */
    public function calculateTotal(array $items): float
    {
        $total = 0.0;
        
        foreach ($items as $item) {
            if (!isset($item['quantity'], $item['price'])) {
                throw new InvalidArgumentException('Item must have quantity and price');
            }
            
            $quantity = (float) $item['quantity'];
            $price = (float) $item['price'];
            
            if ($quantity <= 0) {
                throw new InvalidArgumentException('Item quantity must be positive');
            }
            
            if ($price < 0) {
                throw new InvalidArgumentException('Item price cannot be negative');
            }
            
            $total += $quantity * $price;
        }
        
        return round($total, 2);
    }

    /**
     * Get all orders with optional pagination
     */
    public function getAllOrders(?int $limit = null, ?int $offset = null): array
    {
        return $this->orderRepository->findAll($limit, $offset);
    }

    /**
     * Get order by ID
     */
    public function getOrderById(int $id): ?Order
    {
        return $this->orderRepository->findById($id);
    }

    /**
     * Get orders by status
     */
    public function getOrdersByStatus(string $status, ?int $limit = null, ?int $offset = null): array
    {
        return $this->orderRepository->findByStatus($status, $limit, $offset);
    }

    /**
     * Update order status
     */
    public function updateOrderStatus(int $id, string $status): bool
    {
        $order = $this->orderRepository->findById($id);
        
        if ($order === null) {
            return false;
        }
        
        $order->setStatus($status);
        return $this->orderRepository->update($order);
    }

    /**
     * Get total count of orders
     */
    public function getOrderCount(): int
    {
        return $this->orderRepository->count();
    }

    private function validateItems(array $items): array
    {
        $errors = [];
        
        foreach ($items as $index => $item) {
            $itemErrors = [];
            
            // Validate name
            if (!isset($item['name']) || empty(trim($item['name']))) {
                $itemErrors[] = 'Item name is required';
            }
            
            // Validate quantity
            if (!isset($item['quantity'])) {
                $itemErrors[] = 'Item quantity is required';
            } elseif (!is_numeric($item['quantity']) || $item['quantity'] <= 0) {
                $itemErrors[] = 'Item quantity must be a positive number';
            }
            
            // Validate price
            if (!isset($item['price'])) {
                $itemErrors[] = 'Item price is required';
            } elseif (!is_numeric($item['price']) || $item['price'] < 0) {
                $itemErrors[] = 'Item price must be a non-negative number';
            }
            
            // Validate SKU (optional)
            if (isset($item['sku']) && !is_string($item['sku'])) {
                $itemErrors[] = 'Item SKU must be a string';
            }
            
            if (!empty($itemErrors)) {
                $errors["item_$index"] = $itemErrors;
            }
        }
        
        return $errors;
    }

    private function transformOrderData(array $data): array
    {
        return [
            'customer_name' => trim($data['customer_name']),
            'customer_email' => trim($data['customer_email']),
            'customer_phone' => isset($data['customer_phone']) && !empty(trim($data['customer_phone'])) 
                ? trim($data['customer_phone']) 
                : null,
            'delivery_address' => trim($data['delivery_address']),
            'items' => $this->transformItems($data['items'])
        ];
    }

    private function transformItems(array $items): array
    {
        $transformedItems = [];
        
        foreach ($items as $item) {
            $transformedItem = [
                'name' => trim($item['name']),
                'quantity' => (int) $item['quantity'],
                'price' => round((float) $item['price'], 2)
            ];
            
            if (isset($item['sku']) && !empty(trim($item['sku']))) {
                $transformedItem['sku'] = trim($item['sku']);
            }
            
            $transformedItems[] = $transformedItem;
        }
        
        return $transformedItems;
    }
}

class ValidationResult
{
    private bool $valid;
    private array $errors;

    public function __construct(bool $valid, array $errors = [])
    {
        $this->valid = $valid;
        $this->errors = $errors;
    }

    public function isValid(): bool
    {
        return $this->valid;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }
}