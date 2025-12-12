<?php

declare(strict_types=1);

use App\App\Application;
use Dotenv\Dotenv;

// Load Composer autoloader
require_once __DIR__ . '/../vendor/autoload.php';

// Load environment variables
$dotenv = Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->safeLoad();

// Set default timezone
date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'UTC');

// Create and run application
try {
    $application = new Application();
    $application->run();
} catch (Throwable $e) {
    // Log the error if possible
    error_log('Application startup error: ' . $e->getMessage());
    
    // Return a generic error response
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode([
        'success' => false,
        'error' => [
            'code' => 'INTERNAL_ERROR',
            'message' => 'An internal server error occurred',
            'status' => 500
        ]
    ]);
}