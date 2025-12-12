<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\AuthService;
use App\Services\LoggerService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Psr7\Response;
use InvalidArgumentException;
use Throwable;

class AuthController
{
    private AuthService $authService;
    private LoggerService $loggerService;

    public function __construct(AuthService $authService, LoggerService $loggerService)
    {
        $this->authService = $authService;
        $this->loggerService = $loggerService;
    }

    /**
     * User login
     * POST /auth/login
     */
    public function login(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $data = $this->getJsonBody($request);
            $correlationId = $request->getAttribute('correlation_id');
            $clientIp = $this->getClientIp($request);

            // Validate required fields
            if (!isset($data['username']) || empty(trim($data['username']))) {
                $this->loggerService->logWarning('Login attempt with missing username', [
                    'correlation_id' => $correlationId,
                    'ip' => $clientIp
                ]);

                return $this->errorResponse($response, 'MISSING_USERNAME', 'Username is required', 400);
            }

            if (!isset($data['password']) || empty(trim($data['password']))) {
                $this->loggerService->logWarning('Login attempt with missing password', [
                    'correlation_id' => $correlationId,
                    'ip' => $clientIp,
                    'username' => $data['username']
                ]);

                return $this->errorResponse($response, 'MISSING_PASSWORD', 'Password is required', 400);
            }

            $username = trim($data['username']);
            $password = trim($data['password']);

            $this->loggerService->logInfo('Login attempt', [
                'username' => $username,
                'correlation_id' => $correlationId,
                'ip' => $clientIp
            ]);

            // Attempt login
            $token = $this->authService->login($username, $password);

            if ($token === null) {
                $this->loggerService->logAuth('login', $username, false, [
                    'correlation_id' => $correlationId,
                    'ip' => $clientIp,
                    'reason' => 'invalid_credentials'
                ]);

                return $this->errorResponse($response, 'INVALID_CREDENTIALS', 'Invalid username or password', 401);
            }

            // Login successful
            $this->loggerService->logAuth('login', $username, true, [
                'correlation_id' => $correlationId,
                'ip' => $clientIp,
                'token_id' => $token->getId()
            ]);

            return $this->jsonResponse($response, [
                'success' => true,
                'data' => [
                    'token' => $token->getToken(),
                    'expires_at' => $token->getExpiresAt()->format('Y-m-d\TH:i:s\Z'),
                    'user_id' => $token->getUserId()
                ],
                'message' => 'Login successful'
            ]);

        } catch (InvalidArgumentException $e) {
            $this->loggerService->logWarning('Login failed - validation error', [
                'error' => $e->getMessage(),
                'correlation_id' => $request->getAttribute('correlation_id'),
                'ip' => $this->getClientIp($request)
            ]);

            return $this->errorResponse($response, 'VALIDATION_ERROR', $e->getMessage(), 400);

        } catch (Throwable $e) {
            $this->loggerService->logException($e, [
                'correlation_id' => $request->getAttribute('correlation_id'),
                'ip' => $this->getClientIp($request),
                'action' => 'login'
            ]);

            return $this->errorResponse($response, 'INTERNAL_ERROR', 'An error occurred during login', 500);
        }
    }

    /**
     * User logout
     * POST /auth/logout
     */
    public function logout(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $userId = $request->getAttribute('user_id');
            $tokenString = $request->getAttribute('token_string');
            $correlationId = $request->getAttribute('correlation_id');

            if (!$tokenString) {
                return $this->errorResponse($response, 'NO_TOKEN', 'No token provided for logout', 400);
            }

            $this->loggerService->logInfo('Logout attempt', [
                'user_id' => $userId,
                'correlation_id' => $correlationId
            ]);

            // Logout (invalidate token)
            $success = $this->authService->logout($tokenString);

            if ($success) {
                $this->loggerService->logAuth('logout', $userId, true, [
                    'correlation_id' => $correlationId
                ]);

                return $this->jsonResponse($response, [
                    'success' => true,
                    'message' => 'Logout successful'
                ]);
            } else {
                $this->loggerService->logAuth('logout', $userId, false, [
                    'correlation_id' => $correlationId,
                    'reason' => 'token_not_found'
                ]);

                return $this->errorResponse($response, 'TOKEN_NOT_FOUND', 'Token not found or already expired', 404);
            }

        } catch (Throwable $e) {
            $this->loggerService->logException($e, [
                'user_id' => $request->getAttribute('user_id'),
                'correlation_id' => $request->getAttribute('correlation_id'),
                'action' => 'logout'
            ]);

            return $this->errorResponse($response, 'INTERNAL_ERROR', 'An error occurred during logout', 500);
        }
    }

    /**
     * Refresh token
     * POST /auth/refresh
     */
    public function refreshToken(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $userId = $request->getAttribute('user_id');
            $tokenString = $request->getAttribute('token_string');
            $correlationId = $request->getAttribute('correlation_id');

            if (!$tokenString) {
                return $this->errorResponse($response, 'NO_TOKEN', 'No token provided for refresh', 400);
            }

            $this->loggerService->logInfo('Token refresh attempt', [
                'user_id' => $userId,
                'correlation_id' => $correlationId
            ]);

            // Refresh token
            $newToken = $this->authService->refreshToken($tokenString);

            if ($newToken === null) {
                $this->loggerService->logAuth('token_refresh', $userId, false, [
                    'correlation_id' => $correlationId,
                    'reason' => 'token_invalid_or_expired'
                ]);

                return $this->errorResponse($response, 'TOKEN_INVALID', 'Token is invalid or expired', 401);
            }

            // Refresh successful
            $this->loggerService->logAuth('token_refresh', $userId, true, [
                'correlation_id' => $correlationId,
                'new_token_id' => $newToken->getId()
            ]);

            return $this->jsonResponse($response, [
                'success' => true,
                'data' => [
                    'token' => $newToken->getToken(),
                    'expires_at' => $newToken->getExpiresAt()->format('Y-m-d\TH:i:s\Z'),
                    'user_id' => $newToken->getUserId()
                ],
                'message' => 'Token refreshed successfully'
            ]);

        } catch (Throwable $e) {
            $this->loggerService->logException($e, [
                'user_id' => $request->getAttribute('user_id'),
                'correlation_id' => $request->getAttribute('correlation_id'),
                'action' => 'refresh_token'
            ]);

            return $this->errorResponse($response, 'INTERNAL_ERROR', 'An error occurred during token refresh', 500);
        }
    }

    /**
     * Validate token (for debugging/testing)
     * GET /auth/validate
     */
    public function validateToken(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $userId = $request->getAttribute('user_id');
            $authToken = $request->getAttribute('auth_token');
            $correlationId = $request->getAttribute('correlation_id');

            $this->loggerService->logInfo('Token validation request', [
                'user_id' => $userId,
                'correlation_id' => $correlationId
            ]);

            return $this->jsonResponse($response, [
                'success' => true,
                'data' => [
                    'valid' => true,
                    'user_id' => $authToken->getUserId(),
                    'expires_at' => $authToken->getExpiresAt()->format('Y-m-d\TH:i:s\Z'),
                    'created_at' => $authToken->getCreatedAt()->format('Y-m-d\TH:i:s\Z')
                ],
                'message' => 'Token is valid'
            ]);

        } catch (Throwable $e) {
            $this->loggerService->logException($e, [
                'user_id' => $request->getAttribute('user_id'),
                'correlation_id' => $request->getAttribute('correlation_id'),
                'action' => 'validate_token'
            ]);

            return $this->errorResponse($response, 'INTERNAL_ERROR', 'An error occurred during token validation', 500);
        }
    }

    /**
     * Get current user info
     * GET /auth/me
     */
    public function getCurrentUser(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $userId = $request->getAttribute('user_id');
            $authToken = $request->getAttribute('auth_token');
            $correlationId = $request->getAttribute('correlation_id');

            $this->loggerService->logInfo('Current user info request', [
                'user_id' => $userId,
                'correlation_id' => $correlationId
            ]);

            // Get user tokens (for session management info)
            $userTokens = $this->authService->getUserTokens($userId);

            return $this->jsonResponse($response, [
                'success' => true,
                'data' => [
                    'user_id' => $userId,
                    'current_token' => [
                        'expires_at' => $authToken->getExpiresAt()->format('Y-m-d\TH:i:s\Z'),
                        'created_at' => $authToken->getCreatedAt()->format('Y-m-d\TH:i:s\Z')
                    ],
                    'active_sessions' => count($userTokens)
                ]
            ]);

        } catch (Throwable $e) {
            $this->loggerService->logException($e, [
                'user_id' => $request->getAttribute('user_id'),
                'correlation_id' => $request->getAttribute('correlation_id'),
                'action' => 'get_current_user'
            ]);

            return $this->errorResponse($response, 'INTERNAL_ERROR', 'An error occurred while fetching user info', 500);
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

    private function getClientIp(ServerRequestInterface $request): string
    {
        $serverParams = $request->getServerParams();
        
        // Check for IP from various headers (proxy-aware)
        $ipHeaders = [
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_REAL_IP',
            'HTTP_CLIENT_IP',
            'REMOTE_ADDR'
        ];

        foreach ($ipHeaders as $header) {
            if (!empty($serverParams[$header])) {
                $ip = trim(explode(',', $serverParams[$header])[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }

        return $serverParams['REMOTE_ADDR'] ?? 'unknown';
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