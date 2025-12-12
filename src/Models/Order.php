<?php

declare(strict_types=1);

namespace App\Models;

use DateTime;
use JsonSerializable;
use InvalidArgumentException;

class Order implements JsonSerializable
{
    private ?int $id;
    private string $customerName;
    private string $customerEmail;
    private ?string $customerPhone;
    private string $deliveryAddress;
    private array $items;
    private float $totalAmount;
    private string $status;
    private DateTime $createdAt;
    private DateTime $updatedAt;

    private const VALID_STATUSES = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];

    public function __construct(
        string $customerName,
        string $customerEmail,
        string $deliveryAddress,
        array $items,
        ?string $customerPhone = null,
        ?int $id = null,
        ?string $status = 'pending',
        ?DateTime $createdAt = null,
        ?DateTime $updatedAt = null
    ) {
        $this->setCustomerName($customerName);
        $this->setCustomerEmail($customerEmail);
        $this->setDeliveryAddress($deliveryAddress);
        $this->setItems($items);
        $this->setCustomerPhone($customerPhone);
        $this->setStatus($status ?? 'pending');
        
        $this->id = $id;
        $this->createdAt = $createdAt ?? new DateTime();
        $this->updatedAt = $updatedAt ?? new DateTime();
        
        $this->calculateTotalAmount();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(int $id): void
    {
        $this->id = $id;
    }

    public function getCustomerName(): string
    {
        return $this->customerName;
    }

    public function setCustomerName(string $customerName): void
    {
        if (empty(trim($customerName))) {
            throw new InvalidArgumentException('Customer name cannot be empty');
        }
        if (strlen($customerName) > 255) {
            throw new InvalidArgumentException('Customer name cannot exceed 255 characters');
        }
        $this->customerName = trim($customerName);
    }

    public function getCustomerEmail(): string
    {
        return $this->customerEmail;
    }

    public function setCustomerEmail(string $customerEmail): void
    {
        if (strlen($customerEmail) > 255) {
            throw new InvalidArgumentException('Customer email cannot exceed 255 characters');
        }
        if (!filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Invalid email format');
        }
        $this->customerEmail = $customerEmail;
    }

    public function getCustomerPhone(): ?string
    {
        return $this->customerPhone;
    }

    public function setCustomerPhone(?string $customerPhone): void
    {
        if ($customerPhone !== null) {
            $customerPhone = trim($customerPhone);
            if (empty($customerPhone)) {
                $customerPhone = null;
            } elseif (strlen($customerPhone) > 20) {
                throw new InvalidArgumentException('Customer phone cannot exceed 20 characters');
            }
        }
        $this->customerPhone = $customerPhone;
    }

    public function getDeliveryAddress(): string
    {
        return $this->deliveryAddress;
    }

    public function setDeliveryAddress(string $deliveryAddress): void
    {
        if (empty(trim($deliveryAddress))) {
            throw new InvalidArgumentException('Delivery address cannot be empty');
        }
        $this->deliveryAddress = trim($deliveryAddress);
    }

    public function getItems(): array
    {
        return $this->items;
    }

    public function setItems(array $items): void
    {
        if (empty($items)) {
            throw new InvalidArgumentException('Order must contain at least one item');
        }

        foreach ($items as $item) {
            $this->validateItem($item);
        }

        $this->items = $items;
        $this->calculateTotalAmount();
    }

    public function getTotalAmount(): float
    {
        return $this->totalAmount;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): void
    {
        if (!in_array($status, self::VALID_STATUSES, true)) {
            throw new InvalidArgumentException('Invalid status. Valid statuses: ' . implode(', ', self::VALID_STATUSES));
        }
        $this->status = $status;
        $this->updatedAt = new DateTime();
    }

    public function getCreatedAt(): DateTime
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): DateTime
    {
        return $this->updatedAt;
    }

    public function updateTimestamp(): void
    {
        $this->updatedAt = new DateTime();
    }

    private function validateItem(array $item): void
    {
        $requiredFields = ['name', 'quantity', 'price'];
        
        foreach ($requiredFields as $field) {
            if (!array_key_exists($field, $item)) {
                throw new InvalidArgumentException("Item missing required field: {$field}");
            }
        }

        if (empty(trim($item['name']))) {
            throw new InvalidArgumentException('Item name cannot be empty');
        }

        if (!is_numeric($item['quantity']) || $item['quantity'] <= 0) {
            throw new InvalidArgumentException('Item quantity must be a positive number');
        }

        if (!is_numeric($item['price']) || $item['price'] < 0) {
            throw new InvalidArgumentException('Item price must be a non-negative number');
        }

        if (isset($item['sku']) && !is_string($item['sku'])) {
            throw new InvalidArgumentException('Item SKU must be a string');
        }
    }

    private function calculateTotalAmount(): void
    {
        $total = 0.0;
        
        foreach ($this->items as $item) {
            $total += (float)$item['price'] * (float)$item['quantity'];
        }
        
        $this->totalAmount = round($total, 2);
    }

    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'customer_name' => $this->customerName,
            'customer_email' => $this->customerEmail,
            'customer_phone' => $this->customerPhone,
            'delivery_address' => $this->deliveryAddress,
            'items' => $this->items,
            'total_amount' => $this->totalAmount,
            'status' => $this->status,
            'created_at' => $this->createdAt->format('Y-m-d\TH:i:s\Z'),
            'updated_at' => $this->updatedAt->format('Y-m-d\TH:i:s\Z')
        ];
    }

    public static function fromArray(array $data): self
    {
        return new self(
            $data['customer_name'],
            $data['customer_email'],
            $data['delivery_address'],
            $data['items'],
            $data['customer_phone'] ?? null,
            $data['id'] ?? null,
            $data['status'] ?? 'pending',
            isset($data['created_at']) ? new DateTime($data['created_at']) : null,
            isset($data['updated_at']) ? new DateTime($data['updated_at']) : null
        );
    }
}