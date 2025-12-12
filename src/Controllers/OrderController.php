<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\OrderService;
use App\Services\LoggerService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Psr7\Response;
use InvalidArgumentException;
use Throwable;

class OrderController
{
    private OrderService $orderService;
    private LoggerService $loggerService;

    public function __construct(OrderService $orderService, LoggerService $loggerService)
    {
        $this->orderService = $orderService;
        $this->loggerService = $loggerService;
    }

    /**
     * Create a new order
     * POST /orders
     */
    public function createOrder(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $data = $this->getJsonBody($request);
            $userId = $request->getAttribute('user_id');
            $correlationId = $request->getAttribute('correlation_id');

            $this->loggerService->logInfo('Creating new order', [
                'user_id' => $userId,
                'correlation_id' => $correlationId,
                'data_keys' => array_keys($data)
            ]);

            // Create order using service
            $order = $this->orderService->createOrder($data);

            $this->loggerService->logInfo('Order created successfully', [
                'order_id' => $order->getId(),
                'user_id' => $userId,
                'correlation_id' => $correlationId,
                'total_amount' => $order->getTotalAmount()
            ]);

            return $this->jsonResponse($response, [
                'success' => true,
                'data' => $order->jsonSerialize(),
                'message' => 'Order created successfully'
            ], 201);

        } catch (InvalidArgumentException $e) {
            $this->loggerService->logWarning('Order creation failed - validation error', [
                'error' => $e->getMessage(),
                'user_id' => $request->getAttribute('user_id'),
                'correlation_id' => $request->getAttribute('correlation_id')
            ]);

            return $this->errorResponse($response, 'VALIDATION_ERROR', $e->getMessage(), 400);

        } catch (Throwable $e) {
            $this->loggerService->logException($e, [
                'user_id' => $request->getAttribute('user_id'),
                'correlation_id' => $request->getAttribute('correlation_id'),
                'action' => 'create_order'
            ]);

            return $this->errorResponse($response, 'INTERNAL_ERROR', 'An error occurred while creating the order', 500);
        }
    }

    /**
     * Get all orders with optional pagination
     * GET /orders
     */
    public function getAllOrders(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $queryParams = $request->getQueryParams();
            $userId = $request->getAttribute('user_id');
            $correlationId = $request->getAttribute('correlation_id');

            // Parse pagination parameters
            $limit = isset($queryParams['limit']) ? (int) $queryParams['limit'] : null;
            $offset = isset($queryParams['offset']) ? (int) $queryParams['offset'] : null;
            $status = $queryParams['status'] ?? null;

            // Validate pagination parameters
            if ($limit !== null && ($limit < 1 || $limit > 100)) {
                return $this->errorResponse($response, 'INVALID_PARAMETER', 'Limit must be between 1 and 100', 400);
            }

            if ($offset !== null && $offset < 0) {
                return $this->errorResponse($response, 'INVALID_PARAMETER', 'Offset must be non-negative', 400);
            }

            $this->loggerService->logInfo('Fetching orders', [
                'user_id' => $userId,
                'correlation_id' => $correlationId,
                'limit' => $limit,
                'offset' => $offset,
                'status' => $status
            ]);

            // Get orders
            if ($status !== null) {
                $orders = $this->orderService->getOrdersByStatus($status, $limit, $offset);
            } else {
                $orders = $this->orderService->getAllOrders($limit, $offset);
            }

            // Get total count for pagination metadata
            $totalCount = $this->orderService->getOrderCount();

            // Serialize orders
            $ordersData = array_map(fn($order) => $order->jsonSerialize(), $orders);

            $responseData = [
                'success' => true,
                'data' => [
                    'orders' => $ordersData,
                    'pagination' => [
                        'total' => $totalCount,
                        'limit' => $limit,
                        'offset' => $offset,
                        'count' => count($ordersData)
                    ]
                ]
            ];

            $this->loggerService->logInfo('Orders fetched successfully', [
                'user_id' => $userId,
                'correlation_id' => $correlationId,
                'count' => count($ordersData),
                'total' => $totalCount
            ]);

            return $this->jsonResponse($response, $responseData);

        } catch (Throwable $e) {
            $this->loggerService->logException($e, [
                'user_id' => $request->getAttribute('user_id'),
                'correlation_id' => $request->getAttribute('correlation_id'),
                'action' => 'get_all_orders'
            ]);

            return $this->errorResponse($response, 'INTERNAL_ERROR', 'An error occurred while fetching orders', 500);
        }
    }

    /**
     * Get order by ID
     * GET /orders/{id}
     */
    public function getOrderById(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        try {
            $orderId = $args['id'] ?? null;
            $userId = $request->getAttribute('user_id');
            $correlationId = $request->getAttribute('correlation_id');

            // Validate ID format
            if (!$this->isValidId($orderId)) {
                return $this->errorResponse($response, 'INVALID_ID_FORMAT', 'Order ID must be a positive integer', 400);
            }

            $orderIdInt = (int) $orderId;

            $this->loggerService->logInfo('Fetching order by ID', [
                'order_id' => $orderIdInt,
                'user_id' => $userId,
                'correlation_id' => $correlationId
            ]);

            // Get order
            $order = $this->orderService->getOrderById($orderIdInt);

            if ($order === null) {
                $this->loggerService->logInfo('Order not found', [
                    'order_id' => $orderIdInt,
                    'user_id' => $userId,
                    'correlation_id' => $correlationId
                ]);

                return $this->errorResponse($response, 'ORDER_NOT_FOUND', 'Order not found', 404);
            }

            $this->loggerService->logInfo('Order fetched successfully', [
                'order_id' => $orderIdInt,
                'user_id' => $userId,
                'correlation_id' => $correlationId
            ]);

            return $this->jsonResponse($response, [
                'success' => true,
                'data' => $order->jsonSerialize()
            ]);

        } catch (Throwable $e) {
            $this->loggerService->logException($e, [
                'order_id' => $args['id'] ?? null,
                'user_id' => $request->getAttribute('user_id'),
                'correlation_id' => $request->getAttribute('correlation_id'),
                'action' => 'get_order_by_id'
            ]);

            return $this->errorResponse($response, 'INTERNAL_ERROR', 'An error occurred while fetching the order', 500);
        }
    }

    /**
     * Update order status
     * PATCH /orders/{id}/status
     */
    public function updateOrderStatus(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        try {
            $orderId = $args['id'] ?? null;
            $data = $this->getJsonBody($request);
            $userId = $request->getAttribute('user_id');
            $correlationId = $request->getAttribute('correlation_id');

            // Validate ID format
            if (!$this->isValidId($orderId)) {
                return $this->errorResponse($response, 'INVALID_ID_FORMAT', 'Order ID must be a positive integer', 400);
            }

            $orderIdInt = (int) $orderId;

            // Validate status
            if (!isset($data['status']) || empty(trim($data['status']))) {
                return $this->errorResponse($response, 'MISSING_STATUS', 'Status is required', 400);
            }

            $newStatus = trim($data['status']);
            $validStatuses = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];
            
            if (!in_array($newStatus, $validStatuses, true)) {
                return $this->errorResponse($response, 'INVALID_STATUS', 'Invalid status. Valid statuses: ' . implode(', ', $validStatuses), 400);
            }

            $this->loggerService->logInfo('Updating order status', [
                'order_id' => $orderIdInt,
                'new_status' => $newStatus,
                'user_id' => $userId,
                'correlation_id' => $correlationId
            ]);

            // Update order status
            $success = $this->orderService->updateOrderStatus($orderIdInt, $newStatus);

            if (!$success) {
                return $this->errorResponse($response, 'ORDER_NOT_FOUND', 'Order not found', 404);
            }

            // Get updated order
            $updatedOrder = $this->orderService->getOrderById($orderIdInt);

            $this->loggerService->logInfo('Order status updated successfully', [
                'order_id' => $orderIdInt,
                'new_status' => $newStatus,
                'user_id' => $userId,
                'correlation_id' => $correlationId
            ]);

            return $this->jsonResponse($response, [
                'success' => true,
                'data' => $updatedOrder->jsonSerialize(),
                'message' => 'Order status updated successfully'
            ]);

        } catch (Throwable $e) {
            $this->loggerService->logException($e, [
                'order_id' => $args['id'] ?? null,
                'user_id' => $request->getAttribute('user_id'),
                'correlation_id' => $request->getAttribute('correlation_id'),
                'action' => 'update_order_status'
            ]);

            return $this->errorResponse($response, 'INTERNAL_ERROR', 'An error occurred while updating the order', 500);
        }
    }

    private function getJsonBody(ServerRequestInterface $request): array
    {
        $body = (string) $request->getBody();
        
        if (empty($body)) {
            throw new InvalidArgumentException('Request body is required');
        }

        $data = json_decode($body, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new InvalidArgumentException('Invalid JSON in request body: ' . json_last_error_msg());
        }

        if (!is_array($data)) {
            throw new InvalidArgumentException('Request body must be a JSON object');
        }

        return $data;
    }

    private function isValidId(?string $id): bool
    {
        if ($id === null || $id === '') {
            return false;
        }

        if (!ctype_digit($id)) {
            return false;
        }

        // Use filter_var to safely validate integer without overflow
        $intId = filter_var($id, FILTER_VALIDATE_INT);
        return $intId !== false && $intId > 0;
    }

    private function jsonResponse(ResponseInterface $response, array $data, int $statusCode = 200): ResponseInterface
    {
        $response->getBody()->write(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        
        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withStatus($statusCode);
    }

    private function errorResponse(ResponseInterface $response, string $code, string $message, int $statusCode): ResponseInterface
    {
        $errorData = [
            'success' => false,
            'error' => [
                'code' => $code,
                'message' => $message,
                'status' => $statusCode
            ]
        ];

        return $this->jsonResponse($response, $errorData, $statusCode);
    }
}