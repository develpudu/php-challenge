#!/usr/bin/env php
<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use App\Config\Database;
use App\Config\Migration;

// Load environment variables
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
$dotenv->load();

try {
    echo "Starting database migration...\n";
    
    // Initialize database
    Database::initialize();
    $pdo = Database::getConnection();
    
    echo "Connected to " . Database::getDatabaseType() . " database\n";
    
    // Run migration
    $migration = new Migration($pdo);
    
    if ($migration->migrate()) {
        echo "✅ Migration completed successfully!\n";
        
        // Verify tables were created
        if ($migration->tablesExist()) {
            echo "✅ All tables created and verified\n";
        } else {
            echo "❌ Tables verification failed\n";
            exit(1);
        }
    } else {
        echo "❌ Migration failed\n";
        exit(1);
    }
    
} catch (Exception $e) {
    echo "❌ Migration error: " . $e->getMessage() . "\n";
    exit(1);
}

echo "Migration process completed.\n";