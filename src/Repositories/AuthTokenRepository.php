<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Models\AuthToken;
use App\Config\Database;
use PDO;
use PDOException;
use RuntimeException;
use DateTime;

class AuthTokenRepository implements AuthTokenRepositoryInterface
{
    private PDO $pdo;

    public function __construct(Database $database)
    {
        $this->pdo = $database->getConnection();
    }

    public function store(AuthToken $token): AuthToken
    {
        $sql = "INSERT INTO auth_tokens (
            token, 
            user_id, 
            expires_at, 
            created_at
        ) VALUES (?, ?, ?, ?)";

        try {
            $stmt = $this->pdo->prepare($sql);
            
            $createdAt = $token->getCreatedAt()->format('Y-m-d H:i:s');
            $expiresAt = $token->getExpiresAt()->format('Y-m-d H:i:s');

            $stmt->execute([
                $token->getToken(),
                $token->getUserId(),
                $expiresAt,
                $createdAt
            ]);

            $tokenId = (int) $this->pdo->lastInsertId();
            $token->setId($tokenId);

            return $token;
        } catch (PDOException $e) {
            throw new RuntimeException('Failed to store auth token: ' . $e->getMessage(), 0, $e);
        }
    }

    public function findByToken(string $tokenString): ?AuthToken
    {
        $sql = "SELECT * FROM auth_tokens WHERE token = ?";

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([$tokenString]);
            
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($row === false) {
                return null;
            }
            
            return $this->mapRowToAuthToken($row);
        } catch (PDOException $e) {
            throw new RuntimeException('Failed to fetch auth token: ' . $e->getMessage(), 0, $e);
        }
    }

    public function findByUserId(string $userId): array
    {
        $sql = "SELECT * FROM auth_tokens WHERE user_id = ? ORDER BY created_at DESC";

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([$userId]);
            
            $tokens = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $tokens[] = $this->mapRowToAuthToken($row);
            }
            
            return $tokens;
        } catch (PDOException $e) {
            throw new RuntimeException('Failed to fetch auth tokens by user ID: ' . $e->getMessage(), 0, $e);
        }
    }

    public function deleteByToken(string $tokenString): bool
    {
        $sql = "DELETE FROM auth_tokens WHERE token = ?";

        try {
            $stmt = $this->pdo->prepare($sql);
            $result = $stmt->execute([$tokenString]);
            
            return $result && $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            throw new RuntimeException('Failed to delete auth token: ' . $e->getMessage(), 0, $e);
        }
    }

    public function deleteByUserId(string $userId): bool
    {
        $sql = "DELETE FROM auth_tokens WHERE user_id = ?";

        try {
            $stmt = $this->pdo->prepare($sql);
            $result = $stmt->execute([$userId]);
            
            return $result && $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            throw new RuntimeException('Failed to delete auth tokens by user ID: ' . $e->getMessage(), 0, $e);
        }
    }

    public function cleanupExpiredTokens(): int
    {
        $sql = "DELETE FROM auth_tokens WHERE expires_at < ?";

        try {
            $stmt = $this->pdo->prepare($sql);
            $now = (new DateTime())->format('Y-m-d H:i:s');
            $stmt->execute([$now]);
            
            return $stmt->rowCount();
        } catch (PDOException $e) {
            throw new RuntimeException('Failed to cleanup expired tokens: ' . $e->getMessage(), 0, $e);
        }
    }

    public function isValidToken(string $tokenString): bool
    {
        $sql = "SELECT COUNT(*) FROM auth_tokens WHERE token = ? AND expires_at > ?";

        try {
            $stmt = $this->pdo->prepare($sql);
            $now = (new DateTime())->format('Y-m-d H:i:s');
            $stmt->execute([$tokenString, $now]);
            
            return (int) $stmt->fetchColumn() > 0;
        } catch (PDOException $e) {
            throw new RuntimeException('Failed to validate token: ' . $e->getMessage(), 0, $e);
        }
    }

    private function mapRowToAuthToken(array $row): AuthToken
    {
        return AuthToken::fromArray([
            'id' => (int) $row['id'],
            'token' => $row['token'],
            'user_id' => $row['user_id'],
            'expires_at' => $row['expires_at'],
            'created_at' => $row['created_at']
        ]);
    }
}