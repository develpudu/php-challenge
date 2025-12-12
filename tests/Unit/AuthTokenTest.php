<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\AuthToken;
use DateTime;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class AuthTokenTest extends TestCase
{
    private string $testUserId;
    private string $testSecretKey;

    protected function setUp(): void
    {
        $this->testUserId = 'test_user_123';
        $this->testSecretKey = 'test-secret-key-for-jwt';
        $_ENV['JWT_SECRET'] = $this->testSecretKey;
    }

    protected function tearDown(): void
    {
        unset($_ENV['JWT_SECRET']);
    }

    public function testTokenCreationWithUserId(): void
    {
        $token = new AuthToken($this->testUserId);

        $this->assertEquals($this->testUserId, $token->getUserId());
        $this->assertIsString($token->getToken());
        $this->assertNotEmpty($token->getToken());
        $this->assertInstanceOf(DateTime::class, $token->getExpiresAt());
        $this->assertInstanceOf(DateTime::class, $token->getCreatedAt());
        $this->assertNull($token->getId());
        $this->assertTrue($token->isValid());
        $this->assertFalse($token->isExpired());
    }

    public function testTokenCreationWithCustomExpiration(): void
    {
        $customExpiration = new DateTime('+2 hours');
        $token = new AuthToken($this->testUserId, null, $customExpiration);

        $this->assertEquals($customExpiration->getTimestamp(), $token->getExpiresAt()->getTimestamp());
    }

    public function testTokenCreationWithExistingToken(): void
    {
        $existingToken = 'existing.jwt.token';
        $expiration = new DateTime('+1 hour');
        
        $token = new AuthToken($this->testUserId, $existingToken, $expiration);

        $this->assertEquals($existingToken, $token->getToken());
        $this->assertEquals($expiration->getTimestamp(), $token->getExpiresAt()->getTimestamp());
    }

    public function testInvalidUserId(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('User ID cannot be empty');

        new AuthToken('');
    }

    public function testUserIdTooLong(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('User ID cannot exceed 100 characters');

        new AuthToken(str_repeat('a', 101));
    }

    public function testTokenExpiration(): void
    {
        $pastExpiration = new DateTime('-1 hour');
        $token = new AuthToken($this->testUserId, null, $pastExpiration);

        $this->assertTrue($token->isExpired());
        $this->assertFalse($token->isValid());
    }

    public function testTokenRenewal(): void
    {
        $token = new AuthToken($this->testUserId);
        $originalToken = $token->getToken();
        $originalExpiration = $token->getExpiresAt();

        // Wait a moment to ensure different token generation
        usleep(1000);

        $token->renewToken();

        $this->assertNotEquals($originalToken, $token->getToken());
        $this->assertGreaterThan($originalExpiration, $token->getExpiresAt());
        $this->assertTrue($token->isValid());
    }

    public function testTokenRenewalWithCustomExpiration(): void
    {
        $token = new AuthToken($this->testUserId);
        $customExpiration = new DateTime('+3 hours');

        $token->renewToken($customExpiration);

        $this->assertEquals($customExpiration->getTimestamp(), $token->getExpiresAt()->getTimestamp());
    }

    public function testGenerateTokenForUser(): void
    {
        $token = AuthToken::generateTokenForUser($this->testUserId);

        $this->assertEquals($this->testUserId, $token->getUserId());
        $this->assertIsString($token->getToken());
        $this->assertTrue($token->isValid());
    }

    public function testValidateTokenString(): void
    {
        $token = new AuthToken($this->testUserId);
        $tokenString = $token->getToken();

        $payload = AuthToken::validateTokenString($tokenString, $this->testSecretKey);

        $this->assertIsArray($payload);
        $this->assertEquals($this->testUserId, $payload['user_id']);
        $this->assertArrayHasKey('iat', $payload);
        $this->assertArrayHasKey('exp', $payload);
        $this->assertArrayHasKey('jti', $payload);
    }

    public function testValidateInvalidTokenString(): void
    {
        $invalidToken = 'invalid.jwt.token';

        $payload = AuthToken::validateTokenString($invalidToken, $this->testSecretKey);

        $this->assertNull($payload);
    }

    public function testValidateExpiredTokenString(): void
    {
        $pastExpiration = new DateTime('-1 hour');
        $expiredToken = new AuthToken($this->testUserId, null, $pastExpiration);
        $tokenString = $expiredToken->getToken();

        $payload = AuthToken::validateTokenString($tokenString, $this->testSecretKey);

        $this->assertNull($payload);
    }

    public function testValidateTokenWithWrongSecret(): void
    {
        $token = new AuthToken($this->testUserId);
        $tokenString = $token->getToken();
        $wrongSecret = 'wrong-secret-key';

        $payload = AuthToken::validateTokenString($tokenString, $wrongSecret);

        $this->assertNull($payload);
    }

    public function testFromTokenString(): void
    {
        $originalToken = new AuthToken($this->testUserId);
        $tokenString = $originalToken->getToken();

        $reconstructedToken = AuthToken::fromTokenString($tokenString, $this->testSecretKey);

        $this->assertInstanceOf(AuthToken::class, $reconstructedToken);
        $this->assertEquals($this->testUserId, $reconstructedToken->getUserId());
        $this->assertEquals($tokenString, $reconstructedToken->getToken());
        $this->assertEquals(
            $originalToken->getExpiresAt()->getTimestamp(),
            $reconstructedToken->getExpiresAt()->getTimestamp()
        );
    }

    public function testFromInvalidTokenString(): void
    {
        $invalidToken = 'invalid.jwt.token';

        $token = AuthToken::fromTokenString($invalidToken, $this->testSecretKey);

        $this->assertNull($token);
    }

    public function testJsonSerialization(): void
    {
        $token = new AuthToken($this->testUserId);
        $token->setId(1);

        $json = $token->jsonSerialize();

        $this->assertEquals(1, $json['id']);
        $this->assertEquals($token->getToken(), $json['token']);
        $this->assertEquals($this->testUserId, $json['user_id']);
        $this->assertIsString($json['expires_at']);
        $this->assertIsString($json['created_at']);
        $this->assertTrue($json['is_valid']);
    }

    public function testFromArray(): void
    {
        $data = [
            'id' => 1,
            'user_id' => $this->testUserId,
            'token' => 'test.jwt.token',
            'expires_at' => '2024-12-13T10:30:00Z',
            'created_at' => '2024-12-12T10:30:00Z'
        ];

        $token = AuthToken::fromArray($data);

        $this->assertEquals(1, $token->getId());
        $this->assertEquals($this->testUserId, $token->getUserId());
        $this->assertEquals('test.jwt.token', $token->getToken());
        $this->assertEquals('2024-12-13T10:30:00Z', $token->getExpiresAt()->format('Y-m-d\TH:i:s\Z'));
        $this->assertEquals('2024-12-12T10:30:00Z', $token->getCreatedAt()->format('Y-m-d\TH:i:s\Z'));
    }

    public function testSetId(): void
    {
        $token = new AuthToken($this->testUserId);
        $this->assertNull($token->getId());

        $token->setId(42);
        $this->assertEquals(42, $token->getId());
    }

    public function testDefaultExpirationIsOneHour(): void
    {
        $beforeCreation = new DateTime();
        $token = new AuthToken($this->testUserId);
        $afterCreation = new DateTime();

        $expectedMinExpiration = clone $beforeCreation;
        $expectedMinExpiration->modify('+1 hour');
        
        $expectedMaxExpiration = clone $afterCreation;
        $expectedMaxExpiration->modify('+1 hour');

        $this->assertGreaterThanOrEqual($expectedMinExpiration, $token->getExpiresAt());
        $this->assertLessThanOrEqual($expectedMaxExpiration, $token->getExpiresAt());
    }

    public function testTokenContainsExpectedPayload(): void
    {
        $token = new AuthToken($this->testUserId);
        $payload = AuthToken::validateTokenString($token->getToken(), $this->testSecretKey);

        $this->assertEquals($this->testUserId, $payload['user_id']);
        $this->assertEquals($token->getCreatedAt()->getTimestamp(), $payload['iat']);
        $this->assertEquals($token->getExpiresAt()->getTimestamp(), $payload['exp']);
        $this->assertArrayHasKey('jti', $payload); // Unique token ID
        $this->assertIsString($payload['jti']);
    }
}