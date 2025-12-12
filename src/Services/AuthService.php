<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuthToken;
use App\Repositories\AuthTokenRepositoryInterface;
use DateTime;
use InvalidArgumentException;

class AuthService
{
    private AuthTokenRepositoryInterface $tokenRepository;
    private array $validCredentials;

    public function __construct(AuthTokenRepositoryInterface $tokenRepository)
    {
        $this->tokenRepository = $tokenRepository;
        
        // Simple hardcoded credentials for demo purposes
        // In production, this would come from a user repository/database
        $this->validCredentials = [
            'admin' => 'password123',
            'user' => 'userpass',
            'demo' => 'demo123'
        ];
    }

    /**
     * Authenticate user and generate JWT token
     */
    public function login(string $username, string $password): ?AuthToken
    {
        if (!$this->validateCredentials($username, $password)) {
            return null;
        }

        // Clean up any existing tokens for this user (optional - single session)
        $this->tokenRepository->deleteByUserId($username);

        // Generate new token
        $token = AuthToken::generateTokenForUser($username);
        
        // Store token in repository
        return $this->tokenRepository->store($token);
    }

    /**
     * Validate and decode JWT token
     */
    public function validateToken(string $tokenString): ?AuthToken
    {
        // First check if token exists in repository and is not expired
        if (!$this->tokenRepository->isValidToken($tokenString)) {
            return null;
        }

        // Get token from repository
        $token = $this->tokenRepository->findByToken($tokenString);
        
        if ($token === null) {
            return null;
        }

        // Double-check expiration
        if ($token->isExpired()) {
            // Clean up expired token
            $this->tokenRepository->deleteByToken($tokenString);
            return null;
        }

        return $token;
    }

    /**
     * Get user information from token
     */
    public function getUserFromToken(string $tokenString): ?string
    {
        $token = $this->validateToken($tokenString);
        
        if ($token === null) {
            return null;
        }
        
        return $token->getUserId();
    }

    /**
     * Logout user by invalidating token
     */
    public function logout(string $tokenString): bool
    {
        return $this->tokenRepository->deleteByToken($tokenString);
    }

    /**
     * Logout all sessions for a user
     */
    public function logoutAllSessions(string $userId): bool
    {
        return $this->tokenRepository->deleteByUserId($userId);
    }

    /**
     * Refresh token (extend expiration)
     */
    public function refreshToken(string $tokenString): ?AuthToken
    {
        $token = $this->tokenRepository->findByToken($tokenString);
        
        if ($token === null || $token->isExpired()) {
            return null;
        }

        // Delete old token
        $this->tokenRepository->deleteByToken($tokenString);
        
        // Create new token with extended expiration
        $newToken = AuthToken::generateTokenForUser($token->getUserId());
        
        return $this->tokenRepository->store($newToken);
    }

    /**
     * Clean up expired tokens
     */
    public function cleanupExpiredTokens(): int
    {
        return $this->tokenRepository->cleanupExpiredTokens();
    }

    /**
     * Check if user exists
     */
    public function userExists(string $username): bool
    {
        return array_key_exists($username, $this->validCredentials);
    }

    /**
     * Get all active tokens for a user
     */
    public function getUserTokens(string $userId): array
    {
        $tokens = $this->tokenRepository->findByUserId($userId);
        
        // Filter out expired tokens
        return array_filter($tokens, function (AuthToken $token) {
            return !$token->isExpired();
        });
    }

    /**
     * Validate user credentials
     */
    private function validateCredentials(string $username, string $password): bool
    {
        if (empty(trim($username)) || empty(trim($password))) {
            return false;
        }

        return isset($this->validCredentials[$username]) && 
               $this->validCredentials[$username] === $password;
    }

    /**
     * Add new user credentials (for testing/demo purposes)
     */
    public function addUser(string $username, string $password): void
    {
        if (empty(trim($username)) || empty(trim($password))) {
            throw new InvalidArgumentException('Username and password cannot be empty');
        }

        if (strlen($username) > 100) {
            throw new InvalidArgumentException('Username cannot exceed 100 characters');
        }

        $this->validCredentials[$username] = $password;
    }

    /**
     * Remove user credentials
     */
    public function removeUser(string $username): bool
    {
        if (!isset($this->validCredentials[$username])) {
            return false;
        }

        unset($this->validCredentials[$username]);
        
        // Also remove all tokens for this user
        $this->tokenRepository->deleteByUserId($username);
        
        return true;
    }

    /**
     * Change user password
     */
    public function changePassword(string $username, string $oldPassword, string $newPassword): bool
    {
        if (!$this->validateCredentials($username, $oldPassword)) {
            return false;
        }

        if (empty(trim($newPassword))) {
            throw new InvalidArgumentException('New password cannot be empty');
        }

        $this->validCredentials[$username] = $newPassword;
        
        // Invalidate all existing tokens for security
        $this->tokenRepository->deleteByUserId($username);
        
        return true;
    }
}