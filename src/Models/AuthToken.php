<?php

declare(strict_types=1);

namespace App\Models;

use DateTime;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\SignatureInvalidException;
use InvalidArgumentException;
use JsonSerializable;

class AuthToken implements JsonSerializable
{
    private ?int $id;
    private string $token;
    private string $userId;
    private DateTime $expiresAt;
    private DateTime $createdAt;

    private const DEFAULT_EXPIRATION_HOURS = 1;
    private const ALGORITHM = 'HS256';

    public function __construct(
        string $userId,
        ?string $token = null,
        ?DateTime $expiresAt = null,
        ?int $id = null,
        ?DateTime $createdAt = null
    ) {
        $this->setUserId($userId);
        $this->id = $id;
        $this->createdAt = $createdAt ?? new DateTime();
        
        if ($token === null) {
            $this->expiresAt = $expiresAt ?? $this->calculateDefaultExpiration();
            $this->token = $this->generateToken();
        } else {
            $this->token = $token;
            $this->expiresAt = $expiresAt ?? $this->calculateDefaultExpiration();
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(int $id): void
    {
        $this->id = $id;
    }

    public function getToken(): string
    {
        return $this->token;
    }

    public function getUserId(): string
    {
        return $this->userId;
    }

    public function setUserId(string $userId): void
    {
        if (empty(trim($userId))) {
            throw new InvalidArgumentException('User ID cannot be empty');
        }
        if (strlen($userId) > 100) {
            throw new InvalidArgumentException('User ID cannot exceed 100 characters');
        }
        $this->userId = trim($userId);
    }

    public function getExpiresAt(): DateTime
    {
        return $this->expiresAt;
    }

    public function getCreatedAt(): DateTime
    {
        return $this->createdAt;
    }

    public function isExpired(): bool
    {
        return new DateTime() > $this->expiresAt;
    }

    public function isValid(): bool
    {
        return !$this->isExpired();
    }

    public function renewToken(?DateTime $newExpiresAt = null): void
    {
        $this->expiresAt = $newExpiresAt ?? $this->calculateDefaultExpiration();
        $this->token = $this->generateToken();
    }

    public static function generateTokenForUser(string $userId, ?DateTime $expiresAt = null): self
    {
        return new self($userId, null, $expiresAt);
    }

    public static function validateTokenString(string $tokenString, string $secretKey): ?array
    {
        try {
            $decoded = JWT::decode($tokenString, new Key($secretKey, self::ALGORITHM));
            return (array) $decoded;
        } catch (ExpiredException $e) {
            return null; // Token expired
        } catch (SignatureInvalidException $e) {
            return null; // Invalid signature
        } catch (\Exception $e) {
            return null; // Other JWT errors
        }
    }

    public static function fromTokenString(string $tokenString, string $secretKey): ?self
    {
        $payload = self::validateTokenString($tokenString, $secretKey);
        
        if ($payload === null) {
            return null;
        }

        if (!isset($payload['user_id'], $payload['exp'], $payload['iat'])) {
            return null;
        }

        $expiresAt = new DateTime();
        $expiresAt->setTimestamp($payload['exp']);
        
        $createdAt = new DateTime();
        $createdAt->setTimestamp($payload['iat']);

        return new self(
            $payload['user_id'],
            $tokenString,
            $expiresAt,
            null,
            $createdAt
        );
    }

    private function generateToken(): string
    {
        $payload = [
            'user_id' => $this->userId,
            'iat' => $this->createdAt->getTimestamp(),
            'exp' => $this->expiresAt->getTimestamp(),
            'jti' => uniqid('', true) // Unique token ID
        ];

        $secretKey = $this->getSecretKey();
        return JWT::encode($payload, $secretKey, self::ALGORITHM);
    }

    private function calculateDefaultExpiration(): DateTime
    {
        $expiration = new DateTime();
        $expiration->modify('+' . self::DEFAULT_EXPIRATION_HOURS . ' hours');
        return $expiration;
    }

    private function getSecretKey(): string
    {
        $secretKey = $_ENV['JWT_SECRET'] ?? 'default-secret-key-change-in-production';
        
        if ($secretKey === 'default-secret-key-change-in-production') {
            error_log('WARNING: Using default JWT secret key. Change JWT_SECRET environment variable in production.');
        }
        
        return $secretKey;
    }

    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'token' => $this->token,
            'user_id' => $this->userId,
            'expires_at' => $this->expiresAt->format('Y-m-d\TH:i:s\Z'),
            'created_at' => $this->createdAt->format('Y-m-d\TH:i:s\Z'),
            'is_valid' => $this->isValid()
        ];
    }

    public static function fromArray(array $data): self
    {
        return new self(
            $data['user_id'],
            $data['token'] ?? null,
            isset($data['expires_at']) ? new DateTime($data['expires_at']) : null,
            $data['id'] ?? null,
            isset($data['created_at']) ? new DateTime($data['created_at']) : null
        );
    }
}