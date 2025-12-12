<?php

declare(strict_types=1);

namespace App\Config;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Database connection factory
 * Supports both MySQL and SQLite based on environment configuration
 */
class Database
{
    private static ?PDO $connection = null;
    private static array $config = [];

    /**
     * Initialize database configuration
     */
    public static function initialize(): void
    {
        self::$config = [
            'type' => $_ENV['DB_TYPE'] ?? 'sqlite',
            'host' => $_ENV['DB_HOST'] ?? 'localhost',
            'port' => $_ENV['DB_PORT'] ?? '3306',
            'name' => $_ENV['DB_NAME'] ?? 'urbano_express',
            'user' => $_ENV['DB_USER'] ?? 'root',
            'pass' => $_ENV['DB_PASS'] ?? '',
            'sqlite_path' => $_ENV['DB_SQLITE_PATH'] ?? './data/database.sqlite',
        ];
    }

    /**
     * Get database connection using factory pattern
     */
    public static function getConnection(): PDO
    {
        if (self::$connection === null) {
            self::$connection = self::createConnection();
        }

        return self::$connection;
    }

    /**
     * Create new database connection based on configuration
     */
    private static function createConnection(): PDO
    {
        if (empty(self::$config)) {
            self::initialize();
        }

        try {
            $pdo = match (self::$config['type']) {
                'mysql' => self::createMySQLConnection(),
                'sqlite' => self::createSQLiteConnection(),
                default => throw new RuntimeException("Unsupported database type: " . self::$config['type'])
            };

            // Set common PDO attributes
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);

            return $pdo;
        } catch (PDOException $e) {
            throw new RuntimeException(
                "Database connection failed: " . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }
    }

    /**
     * Create MySQL connection
     */
    private static function createMySQLConnection(): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            self::$config['host'],
            self::$config['port'],
            self::$config['name']
        );

        return new PDO(
            $dsn,
            self::$config['user'],
            self::$config['pass'],
            [
                PDO::ATTR_PERSISTENT => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"
            ]
        );
    }

    /**
     * Create SQLite connection
     */
    private static function createSQLiteConnection(): PDO
    {
        $path = self::$config['sqlite_path'];
        
        // Create directory if it doesn't exist (except for :memory:)
        if ($path !== ':memory:') {
            $dir = dirname($path);
            if (!is_dir($dir)) {
                if (!mkdir($dir, 0755, true)) {
                    throw new RuntimeException("Failed to create directory: $dir");
                }
            }
        }

        $dsn = "sqlite:$path";
        
        return new PDO($dsn, null, null, [
            PDO::ATTR_PERSISTENT => false
        ]);
    }

    /**
     * Test database connection
     */
    public static function testConnection(): bool
    {
        try {
            $pdo = self::getConnection();
            $pdo->query('SELECT 1');
            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Close database connection
     */
    public static function closeConnection(): void
    {
        self::$connection = null;
    }

    /**
     * Get current database type
     */
    public static function getDatabaseType(): string
    {
        if (empty(self::$config)) {
            self::initialize();
        }
        
        return self::$config['type'];
    }

    /**
     * Check if using SQLite
     */
    public static function isSQLite(): bool
    {
        return self::getDatabaseType() === 'sqlite';
    }

    /**
     * Check if using MySQL
     */
    public static function isMySQL(): bool
    {
        return self::getDatabaseType() === 'mysql';
    }
}