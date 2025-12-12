<?php

declare(strict_types=1);

namespace App\App;

use App\Config\Database;
use App\Controllers\AuthController;
use App\Controllers\OrderController;
use App\Middleware\AuthMiddleware;
use App\Middleware\CorsMiddleware;
use App\Middleware\LoggingMiddleware;
use App\Repositories\AuthTokenRepository;
use App\Repositories\OrderRepository;
use App\Services\AuthService;
use App\Services\LoggerService;
use App\Services\OrderService;
use DI\Container;
use DI\ContainerBuilder;

class AppContainer
{
    public static function build(): Container
    {
        $containerBuilder = new ContainerBuilder();
        
        $containerBuilder->addDefinitions([
            // Database
            Database::class => function () {
                return new Database();
            },

            // Repositories
            \App\Repositories\OrderRepositoryInterface::class => function (Container $c) {
                return new OrderRepository($c->get(Database::class));
            },

            OrderRepository::class => function (Container $c) {
                return new OrderRepository($c->get(Database::class));
            },

            \App\Repositories\AuthTokenRepositoryInterface::class => function (Container $c) {
                return new AuthTokenRepository($c->get(Database::class));
            },

            AuthTokenRepository::class => function (Container $c) {
                return new AuthTokenRepository($c->get(Database::class));
            },

            // Services
            LoggerService::class => function () {
                return new LoggerService();
            },

            OrderService::class => function (Container $c) {
                return new OrderService($c->get(\App\Repositories\OrderRepositoryInterface::class));
            },

            AuthService::class => function (Container $c) {
                return new AuthService($c->get(\App\Repositories\AuthTokenRepositoryInterface::class));
            },

            // Controllers
            OrderController::class => function (Container $c) {
                return new OrderController(
                    $c->get(OrderService::class),
                    $c->get(LoggerService::class)
                );
            },

            AuthController::class => function (Container $c) {
                return new AuthController(
                    $c->get(AuthService::class),
                    $c->get(LoggerService::class)
                );
            },

            // Middleware
            LoggingMiddleware::class => function (Container $c) {
                return new LoggingMiddleware($c->get(LoggerService::class));
            },

            AuthMiddleware::class => function (Container $c) {
                return new AuthMiddleware(
                    $c->get(AuthService::class),
                    $c->get(LoggerService::class)
                );
            },

            CorsMiddleware::class => function () {
                return new CorsMiddleware([
                    'origins' => explode(',', $_ENV['CORS_ORIGINS'] ?? '*'),
                    'methods' => ['GET', 'POST', 'PUT', 'DELETE', 'OPTIONS', 'PATCH'],
                    'headers' => [
                        'Content-Type',
                        'Authorization',
                        'X-API-Token',
                        'X-Requested-With',
                        'Accept',
                        'Origin'
                    ],
                    'credentials' => ($_ENV['CORS_CREDENTIALS'] ?? 'false') === 'true',
                    'max_age' => (int) ($_ENV['CORS_MAX_AGE'] ?? 86400)
                ]);
            }
        ]);

        return $containerBuilder->build();
    }
}