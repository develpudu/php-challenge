<?php

declare(strict_types=1);

namespace Tests\Property;

use App\Config\Database;
use App\Repositories\AuthTokenRepository;
use App\Services\AuthService;
use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;

/**
 * **Feature: urbano-express-api, Property 8: Sistema de autenticación integral**
 * **Validates: Requirements 6.1, 6.2, 6.3, 6.4**
 */
class AuthSystemTest extends TestCase
{
    use TestTrait;

    private Database $database;
    private AuthTokenRepository $repository;
    private AuthService $service;

    protected function setUp(): void
    {
        // Use SQLite in memory for testing
        $_ENV['DB_TYPE'] = 'sqlite';
        $_ENV['DB_SQLITE_PATH'] = ':memory:';
        $_ENV['JWT_SECRET'] = 'test-secret-key-for-auth-testing';
        
        $this->database = new Database();
        $this->repository = new AuthTokenRepository($this->database);
        $this->service = new AuthService($this->repository);
        
        // Create the auth_tokens table
        $this->createAuthTokensTable();
    }

    protected function tearDown(): void
    {
        unset($_ENV['DB_TYPE']);
        unset($_ENV['DB_SQLITE_PATH']);
        unset($_ENV['JWT_SECRET']);
    }

    public function testValidCredentialsAuthentication(): void
    {
        $this->forAll(
            Generator\elements(['admin', 'user', 'demo']),
            Generator\elements(['password123', 'userpass', 'demo123'])
        )->then(function ($username, $password) {
            // Skip invalid combinations
            $validCombinations = [
                'admin' => 'password123',
                'user' => 'userpass',
                'demo' => 'demo123'
            ];
            
            if (!isset($validCombinations[$username]) || $validCombinations[$username] !== $password) {
                return;
            }

            // Property: Valid credentials should generate a token
            $token = $this->service->login($username, $password);
            $this->assertNotNull($token, 'Valid credentials should generate a token');
            $this->assertEquals($username, $token->getUserId());
            $this->assertFalse($token->isExpired(), 'New token should not be expired');
            $this->assertNotNull($token->getId(), 'Token should be stored with an ID');

            // Property: Generated token should be valid for authentication
            $validatedToken = $this->service->validateToken($token->getToken());
            $this->assertNotNull($validatedToken, 'Generated token should be valid');
            $this->assertEquals($username, $validatedToken->getUserId());

            // Property: Token should allow user identification
            $userFromToken = $this->service->getUserFromToken($token->getToken());
            $this->assertEquals($username, $userFromToken, 'Token should correctly identify user');
        });
    }

    public function testInvalidCredentialsAuthentication(): void
    {
        $this->forAll(
            Generator\elements(['invalid_user', 'wrong_admin', 'fake_user']),
            Generator\elements(['wrong_password', 'invalid123', 'fake_pass'])
        )->then(function ($username, $password) {
            // Property: Invalid credentials should not generate a token
            $token = $this->service->login($username, $password);
            $this->assertNull($token, 'Invalid credentials should not generate a token');
        });
    }

    public function testTokenValidationAndExpiration(): void
    {
        // First create a valid token
        $token = $this->service->login('admin', 'password123');
        $this->assertNotNull($token);

        $tokenString = $token->getToken();

        // Property: Valid token should pass validation
        $this->assertTrue($this->repository->isValidToken($tokenString), 'Valid token should pass repository validation');
        
        $validatedToken = $this->service->validateToken($tokenString);
        $this->assertNotNull($validatedToken, 'Valid token should pass service validation');
        $this->assertEquals('admin', $validatedToken->getUserId());

        // Property: Invalid token strings should fail validation
        $this->forAll(
            Generator\elements(['invalid.token.string', 'fake-jwt-token', 'not-a-token', ''])
        )->then(function ($invalidToken) {
            $this->assertFalse($this->repository->isValidToken($invalidToken), 'Invalid token should fail repository validation');
            $this->assertNull($this->service->validateToken($invalidToken), 'Invalid token should fail service validation');
            $this->assertNull($this->service->getUserFromToken($invalidToken), 'Invalid token should not return user');
        });
    }

    public function testTokenLogout(): void
    {
        $this->forAll(
            Generator\elements(['admin', 'user', 'demo'])
        )->then(function ($username) {
            $validPasswords = [
                'admin' => 'password123',
                'user' => 'userpass',
                'demo' => 'demo123'
            ];

            // Create a token
            $token = $this->service->login($username, $validPasswords[$username]);
            $this->assertNotNull($token);
            
            $tokenString = $token->getToken();

            // Property: Token should be valid before logout
            $this->assertNotNull($this->service->validateToken($tokenString), 'Token should be valid before logout');

            // Property: Logout should invalidate the token
            $logoutResult = $this->service->logout($tokenString);
            $this->assertTrue($logoutResult, 'Logout should return true for valid token');

            // Property: Token should be invalid after logout
            $this->assertNull($this->service->validateToken($tokenString), 'Token should be invalid after logout');
            $this->assertNull($this->service->getUserFromToken($tokenString), 'Token should not return user after logout');
        });
    }

    public function testTokenRefresh(): void
    {
        // Create initial token
        $originalToken = $this->service->login('admin', 'password123');
        $this->assertNotNull($originalToken);
        
        $originalTokenString = $originalToken->getToken();

        // Property: Token refresh should create new valid token
        $refreshedToken = $this->service->refreshToken($originalTokenString);
        $this->assertNotNull($refreshedToken, 'Token refresh should create new token');
        $this->assertEquals('admin', $refreshedToken->getUserId(), 'Refreshed token should have same user');
        $this->assertNotEquals($originalTokenString, $refreshedToken->getToken(), 'Refreshed token should be different');

        // Property: Original token should be invalidated after refresh
        $this->assertNull($this->service->validateToken($originalTokenString), 'Original token should be invalid after refresh');

        // Property: New token should be valid
        $this->assertNotNull($this->service->validateToken($refreshedToken->getToken()), 'Refreshed token should be valid');
    }

    public function testMultipleSessionManagement(): void
    {
        $this->forAll(
            Generator\choose(1, 3) // Number of login attempts
        )->then(function ($numLogins) {
            $username = 'admin';
            $password = 'password123';
            
            $tokens = [];

            // Create multiple tokens (simulating multiple logins)
            for ($i = 0; $i < $numLogins; $i++) {
                $token = $this->service->login($username, $password);
                $this->assertNotNull($token);
                $tokens[] = $token;
            }

            // Property: Only the last token should be valid (single session mode)
            // Since our service deletes existing tokens on login
            $validTokenCount = 0;
            foreach ($tokens as $token) {
                if ($this->service->validateToken($token->getToken()) !== null) {
                    $validTokenCount++;
                }
            }
            
            $this->assertEquals(1, $validTokenCount, 'Only one token should be valid in single session mode');

            // Property: Logout all sessions should invalidate all tokens
            $this->service->logoutAllSessions($username);
            
            foreach ($tokens as $token) {
                $this->assertNull($this->service->validateToken($token->getToken()), 'All tokens should be invalid after logout all sessions');
            }
        });
    }

    public function testUserManagement(): void
    {
        $this->forAll(
            Generator\elements(['testuser1', 'testuser2', 'newuser']),
            Generator\elements(['testpass123', 'newpassword', 'securepass'])
        )->then(function ($username, $password) {
            // Property: New user should be addable
            $this->service->addUser($username, $password);
            $this->assertTrue($this->service->userExists($username), 'Added user should exist');

            // Property: New user should be able to login
            $token = $this->service->login($username, $password);
            $this->assertNotNull($token, 'New user should be able to login');
            $this->assertEquals($username, $token->getUserId());

            // Property: User removal should work
            $this->assertTrue($this->service->removeUser($username), 'User removal should return true');
            $this->assertFalse($this->service->userExists($username), 'Removed user should not exist');

            // Property: Removed user should not be able to login
            $token = $this->service->login($username, $password);
            $this->assertNull($token, 'Removed user should not be able to login');
        });
    }

    public function testPasswordChange(): void
    {
        $username = 'admin';
        $oldPassword = 'password123';
        $newPassword = 'newSecurePassword456';

        // Create initial token
        $originalToken = $this->service->login($username, $oldPassword);
        $this->assertNotNull($originalToken);

        // Property: Password change with correct old password should succeed
        $changeResult = $this->service->changePassword($username, $oldPassword, $newPassword);
        $this->assertTrue($changeResult, 'Password change with correct old password should succeed');

        // Property: Original token should be invalidated after password change
        $this->assertNull($this->service->validateToken($originalToken->getToken()), 'Original token should be invalid after password change');

        // Property: Old password should no longer work
        $this->assertNull($this->service->login($username, $oldPassword), 'Old password should no longer work');

        // Property: New password should work
        $newToken = $this->service->login($username, $newPassword);
        $this->assertNotNull($newToken, 'New password should work');
        $this->assertEquals($username, $newToken->getUserId());
    }

    private function createAuthTokensTable(): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS auth_tokens (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            token VARCHAR(255) UNIQUE NOT NULL,
            user_id VARCHAR(100) NOT NULL,
            expires_at TIMESTAMP NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )";

        $this->database->getConnection()->exec($sql);
    }
}