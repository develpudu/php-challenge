<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\Order;

interface OrderRepositoryInterface
{
    /**
     * Create a new order in the database
     */
    public function create(Order $order): Order;

    /**
     * Find all orders with optional pagination
     */
    public function findAll(?int $limit = null, ?int $offset = null): array;

    /**
     * Find an order by its ID
     */
    public function findById(int $id): ?Order;

    /**
     * Update an existing order
     */
    public function update(Order $order): bool;

    /**
     * Delete an order by ID
     */
    public function delete(int $id): bool;

    /**
     * Count total number of orders
     */
    public function count(): int;

    /**
     * Find orders by status
     */
    public function findByStatus(string $status, ?int $limit = null, ?int $offset = null): array;
}