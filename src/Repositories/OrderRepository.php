<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Order;
use App\Config\Database;
use PDO;
use PDOException;
use RuntimeException;

class OrderRepository implements OrderRepositoryInterface
{
    private PDO $pdo;

    public function __construct(Database $database)
    {
        $this->pdo = $database->getConnection();
    }

    public function create(Order $order): Order
    {
        $sql = "INSERT INTO orders (
            customer_name, 
            customer_email, 
            customer_phone, 
            delivery_address, 
            items, 
            total_amount, 
            status, 
            created_at, 
            updated_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";

        try {
            $stmt = $this->pdo->prepare($sql);
            
            $createdAt = $order->getCreatedAt()->format('Y-m-d H:i:s');
            $updatedAt = $order->getUpdatedAt()->format('Y-m-d H:i:s');
            $itemsJson = json_encode($order->getItems());

            $stmt->execute([
                $order->getCustomerName(),
                $order->getCustomerEmail(),
                $order->getCustomerPhone(),
                $order->getDeliveryAddress(),
                $itemsJson,
                $order->getTotalAmount(),
                $order->getStatus(),
                $createdAt,
                $updatedAt
            ]);

            $orderId = (int) $this->pdo->lastInsertId();
            $order->setId($orderId);

            return $order;
        } catch (PDOException $e) {
            throw new RuntimeException('Failed to create order: ' . $e->getMessage(), 0, $e);
        }
    }

    public function findAll(?int $limit = null, ?int $offset = null): array
    {
        $sql = "SELECT * FROM orders ORDER BY created_at DESC";
        
        if ($limit !== null) {
            $sql .= " LIMIT " . (int) $limit;
            
            if ($offset !== null) {
                $sql .= " OFFSET " . (int) $offset;
            }
        }

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute();
            
            $orders = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $orders[] = $this->mapRowToOrder($row);
            }
            
            return $orders;
        } catch (PDOException $e) {
            throw new RuntimeException('Failed to fetch orders: ' . $e->getMessage(), 0, $e);
        }
    }

    public function findById(int $id): ?Order
    {
        $sql = "SELECT * FROM orders WHERE id = ?";

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([$id]);
            
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($row === false) {
                return null;
            }
            
            return $this->mapRowToOrder($row);
        } catch (PDOException $e) {
            throw new RuntimeException('Failed to fetch order: ' . $e->getMessage(), 0, $e);
        }
    }

    public function update(Order $order): bool
    {
        if ($order->getId() === null) {
            throw new RuntimeException('Cannot update order without ID');
        }

        $sql = "UPDATE orders SET 
            customer_name = ?, 
            customer_email = ?, 
            customer_phone = ?, 
            delivery_address = ?, 
            items = ?, 
            total_amount = ?, 
            status = ?, 
            updated_at = ?
        WHERE id = ?";

        try {
            $stmt = $this->pdo->prepare($sql);
            
            $order->updateTimestamp();
            $updatedAt = $order->getUpdatedAt()->format('Y-m-d H:i:s');
            $itemsJson = json_encode($order->getItems());

            $result = $stmt->execute([
                $order->getCustomerName(),
                $order->getCustomerEmail(),
                $order->getCustomerPhone(),
                $order->getDeliveryAddress(),
                $itemsJson,
                $order->getTotalAmount(),
                $order->getStatus(),
                $updatedAt,
                $order->getId()
            ]);

            return $result && $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            throw new RuntimeException('Failed to update order: ' . $e->getMessage(), 0, $e);
        }
    }

    public function delete(int $id): bool
    {
        $sql = "DELETE FROM orders WHERE id = ?";

        try {
            $stmt = $this->pdo->prepare($sql);
            $result = $stmt->execute([$id]);
            
            return $result && $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            throw new RuntimeException('Failed to delete order: ' . $e->getMessage(), 0, $e);
        }
    }

    public function count(): int
    {
        $sql = "SELECT COUNT(*) FROM orders";

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute();
            
            return (int) $stmt->fetchColumn();
        } catch (PDOException $e) {
            throw new RuntimeException('Failed to count orders: ' . $e->getMessage(), 0, $e);
        }
    }

    public function findByStatus(string $status, ?int $limit = null, ?int $offset = null): array
    {
        $sql = "SELECT * FROM orders WHERE status = ? ORDER BY created_at DESC";
        
        if ($limit !== null) {
            $sql .= " LIMIT " . (int) $limit;
            
            if ($offset !== null) {
                $sql .= " OFFSET " . (int) $offset;
            }
        }

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([$status]);
            
            $orders = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $orders[] = $this->mapRowToOrder($row);
            }
            
            return $orders;
        } catch (PDOException $e) {
            throw new RuntimeException('Failed to fetch orders by status: ' . $e->getMessage(), 0, $e);
        }
    }

    private function mapRowToOrder(array $row): Order
    {
        $items = json_decode($row['items'], true);
        
        if ($items === null) {
            throw new RuntimeException('Invalid JSON in items field for order ID: ' . $row['id']);
        }

        return Order::fromArray([
            'id' => (int) $row['id'],
            'customer_name' => $row['customer_name'],
            'customer_email' => $row['customer_email'],
            'customer_phone' => $row['customer_phone'],
            'delivery_address' => $row['delivery_address'],
            'items' => $items,
            'status' => $row['status'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at']
        ]);
    }
}