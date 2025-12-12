<?php

declare(strict_types=1);

namespace Tests\Property;

use App\Config\Database;
use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use PDO;

/**
 * Property-based tests for database configuration
 * **Feature: urbano-express-api, Property 10: Configuración flexible de base de datos**
 */
class DatabaseConfigurationTest extends TestCase
{
    use TestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        // Reset database connection for each test
        Database::closeConnection();
    }

    protected function tearDown(): void
    {
        Database::closeConnection();
        parent::tearDown();
    }

    /**
     * **Property 10: Configuración flexible de base de datos**
     * **Validates: Requirements 5.3, 5.4**
     * 
     * For any database configuration (MySQL or SQLite), the system should 
     * connect automatically and function correctly with the specified database
     */
    public function testDatabaseConfigurationFlexibility(): void
    {
        $this->forAll(
            Generator\elements(['mysql', 'sqlite'])
        )->then(function (string $dbType): void {
            // Set up environment for the database type
            $this->setupEnvironmentForDatabaseType($dbType);
            
            // Initialize database configuration
            Database::initialize();
            
            // Verify the database type is correctly detected
            $this->assertEquals($dbType, Database::getDatabaseType());
            
            // For SQLite (which we can test without external dependencies)
            if ($dbType === 'sqlite') {
                // Test that connection can be established
                $connection = Database::getConnection();
                $this->assertInstanceOf(PDO::class, $connection);
                
                // Test that basic operations work
                $result = $connection->query('SELECT 1 as test');
                $this->assertNotFalse($result);
                
                $row = $result->fetch();
                $this->assertEquals(['test' => 1], $row);
                
                // Test connection test method
                $this->assertTrue(Database::testConnection());
            }
            
            // For MySQL, we only test configuration parsing (no actual connection)
            if ($dbType === 'mysql') {
                $this->assertTrue(Database::isMySQL());
                $this->assertFalse(Database::isSQLite());
            }
            
            if ($dbType === 'sqlite') {
                $this->assertTrue(Database::isSQLite());
                $this->assertFalse(Database::isMySQL());
            }
        });
    }

    /**
     * Test that SQLite connections work with different file paths
     */
    public function testSQLitePathFlexibility(): void
    {
        $this->forAll(
            Generator\elements([':memory:', './data/test.sqlite', '/tmp/test.sqlite'])
        )->then(function (string $sqlitePath): void {
            // Skip file system paths in CI/testing environments that might not have write access
            if ($sqlitePath !== ':memory:' && !is_writable(dirname($sqlitePath))) {
                $this->markTestSkipped("Path not writable: " . dirname($sqlitePath));
            }
            
            $_ENV['DB_TYPE'] = 'sqlite';
            $_ENV['DB_SQLITE_PATH'] = $sqlitePath;
            
            Database::initialize();
            
            $connection = Database::getConnection();
            $this->assertInstanceOf(PDO::class, $connection);
            
            // Test basic functionality
            $result = $connection->query('SELECT 1 as test');
            $this->assertNotFalse($result);
        });
    }

    /**
     * Test database connection attributes are properly set
     */
    public function testConnectionAttributesAreProperlySet(): void
    {
        $_ENV['DB_TYPE'] = 'sqlite';
        $_ENV['DB_SQLITE_PATH'] = ':memory:';
        
        Database::initialize();
        $connection = Database::getConnection();
        
        // Verify PDO attributes are set correctly
        $this->assertEquals(PDO::ERRMODE_EXCEPTION, $connection->getAttribute(PDO::ATTR_ERRMODE));
        $this->assertEquals(PDO::FETCH_ASSOC, $connection->getAttribute(PDO::ATTR_DEFAULT_FETCH_MODE));
        
        // Only test ATTR_EMULATE_PREPARES for MySQL as SQLite doesn't support it
        if (Database::isMySQL()) {
            $this->assertFalse($connection->getAttribute(PDO::ATTR_EMULATE_PREPARES));
        }
    }

    /**
     * Setup environment variables for different database types
     */
    private function setupEnvironmentForDatabaseType(string $dbType): void
    {
        switch ($dbType) {
            case 'mysql':
                $_ENV['DB_TYPE'] = 'mysql';
                $_ENV['DB_HOST'] = 'localhost';
                $_ENV['DB_PORT'] = '3306';
                $_ENV['DB_NAME'] = 'test_db';
                $_ENV['DB_USER'] = 'test_user';
                $_ENV['DB_PASS'] = 'test_pass';
                break;
                
            case 'sqlite':
                $_ENV['DB_TYPE'] = 'sqlite';
                $_ENV['DB_SQLITE_PATH'] = ':memory:';
                break;
        }
    }
}