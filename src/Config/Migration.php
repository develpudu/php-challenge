<?php

declare(strict_types=1);

namespace App\Config;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Database migration manager
 * Handles schema creation for both MySQL and SQLite
 */
class Migration
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Run all migrations
     */
    public function migrate(): bool
    {
        try {
            $this->createOrdersTable();
            $this->createAuthTokensTable();
            $this->createSQLiteIndexes();
            return true;
        } catch (PDOException $e) {
            throw new RuntimeException("Migration failed: " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Create orders table
     */
    private function createOrdersTable(): void
    {
        $sql = Database::isMySQL() ? $this->getMySQLOrdersTableSQL() : $this->getSQLiteOrdersTableSQL();
        
        $this->pdo->exec($sql);
    }

    /**
     * Create auth_tokens table
     */
    private function createAuthTokensTable(): void
    {
        $sql = Database::isMySQL() ? $this->getMySQLAuthTokensTableSQL() : $this->getSQLiteAuthTokensTableSQL();
        
        $this->pdo->exec($sql);
    }

    /**
     * Get MySQL orders table SQL
     */
    private function getMySQLOrdersTableSQL(): string
    {
        return "
            CREATE TABLE IF NOT EXISTS orders (
                id INT PRIMARY KEY AUTO_INCREMENT,
                customer_name VARCHAR(255) NOT NULL,
                customer_email VARCHAR(255) NOT NULL,
                customer_phone VARCHAR(20),
                delivery_address TEXT NOT NULL,
                items JSON NOT NULL,
                total_amount DECIMAL(10,2) NOT NULL,
                status ENUM('pending', 'processing', 'shipped', 'delivered', 'cancelled') DEFAULT 'pending',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_status (status),
                INDEX idx_customer_email (customer_email),
                INDEX idx_created_at (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ";
    }

    /**
     * Get SQLite orders table SQL
     */
    private function getSQLiteOrdersTableSQL(): string
    {
        return "
            CREATE TABLE IF NOT EXISTS orders (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                customer_name TEXT NOT NULL,
                customer_email TEXT NOT NULL,
                customer_phone TEXT,
                delivery_address TEXT NOT NULL,
                items TEXT NOT NULL,
                total_amount REAL NOT NULL,
                status TEXT DEFAULT 'pending' CHECK (status IN ('pending', 'processing', 'shipped', 'delivered', 'cancelled')),
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );
        ";
    }

    /**
     * Get MySQL auth_tokens table SQL
     */
    private function getMySQLAuthTokensTableSQL(): string
    {
        return "
            CREATE TABLE IF NOT EXISTS auth_tokens (
                id INT PRIMARY KEY AUTO_INCREMENT,
                token VARCHAR(255) UNIQUE NOT NULL,
                user_id VARCHAR(100) NOT NULL,
                expires_at TIMESTAMP NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_token (token),
                INDEX idx_user_id (user_id),
                INDEX idx_expires_at (expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
        ";
    }

    /**
     * Get SQLite auth_tokens table SQL
     */
    private function getSQLiteAuthTokensTableSQL(): string
    {
        return "
            CREATE TABLE IF NOT EXISTS auth_tokens (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                token TEXT UNIQUE NOT NULL,
                user_id TEXT NOT NULL,
                expires_at DATETIME NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );
        ";
    }

    /**
     * Create SQLite indexes (separate from table creation)
     */
    private function createSQLiteIndexes(): void
    {
        if (Database::isSQLite()) {
            $indexes = [
                "CREATE INDEX IF NOT EXISTS idx_orders_status ON orders(status);",
                "CREATE INDEX IF NOT EXISTS idx_orders_customer_email ON orders(customer_email);",
                "CREATE INDEX IF NOT EXISTS idx_orders_created_at ON orders(created_at);",
                "CREATE INDEX IF NOT EXISTS idx_auth_tokens_token ON auth_tokens(token);",
                "CREATE INDEX IF NOT EXISTS idx_auth_tokens_user_id ON auth_tokens(user_id);",
                "CREATE INDEX IF NOT EXISTS idx_auth_tokens_expires_at ON auth_tokens(expires_at);"
            ];

            foreach ($indexes as $sql) {
                $this->pdo->exec($sql);
            }
        }
    }

    /**
     * Drop all tables (for testing purposes)
     */
    public function dropTables(): void
    {
        $this->pdo->exec("DROP TABLE IF EXISTS auth_tokens");
        $this->pdo->exec("DROP TABLE IF EXISTS orders");
    }

    /**
     * Check if tables exist
     */
    public function tablesExist(): bool
    {
        try {
            $result = $this->pdo->query("SELECT 1 FROM orders LIMIT 1");
            $result = $this->pdo->query("SELECT 1 FROM auth_tokens LIMIT 1");
            return true;
        } catch (PDOException $e) {
            return false;
        }
    }

    /**
     * Get table schema information
     */
    public function getTableInfo(string $tableName): array
    {
        if (Database::isMySQL()) {
            $stmt = $this->pdo->prepare("DESCRIBE {$tableName}");
        } else {
            $stmt = $this->pdo->prepare("PRAGMA table_info({$tableName})");
        }
        
        $stmt->execute();
        return $stmt->fetchAll();
    }
}