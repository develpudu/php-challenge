<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\AuthToken;

interface AuthTokenRepositoryInterface
{
    /**
     * Store a new auth token in the database
     */
    public function store(AuthToken $token): AuthToken;

    /**
     * Find a token by its token string
     */
    public function findByToken(string $tokenString): ?AuthToken;

    /**
     * Find all tokens for a specific user
     */
    public function findByUserId(string $userId): array;

    /**
     * Delete a token by its token string
     */
    public function deleteByToken(string $tokenString): bool;

    /**
     * Delete all tokens for a specific user
     */
    public function deleteByUserId(string $userId): bool;

    /**
     * Clean up expired tokens
     */
    public function cleanupExpiredTokens(): int;

    /**
     * Check if a token exists and is valid
     */
    public function isValidToken(string $tokenString): bool;
}