<?php

declare(strict_types=1);

namespace App\App;

use App\Middleware\AuthMiddleware;
use App\Middleware\CorsMiddleware;
use App\Middleware\LoggingMiddleware;
use DI\Container;
use Slim\Factory\AppFactory;
use Slim\App;
use Slim\Exception\HttpNotFoundException;
use Slim\Psr7\Request;
use Slim\Psr7\Response;

class Application
{
    private App $app;
    private Container $container;

    public function __construct()
    {
        // Build container
        $this->container = AppContainer::build();
        
        // Create Slim app with container
        AppFactory::setContainer($this->container);
        $this->app = AppFactory::create();
        
        // Configure app
        $this->configureMiddleware();
        $this->configureRoutes();
        $this->configureErrorHandling();
    }

    public function getApp(): App
    {
        return $this->app;
    }

    public function run(): void
    {
        $this->app->run();
    }

    private function configureMiddleware(): void
    {
        // Add error middleware
        $this->app->addErrorMiddleware(
            ($_ENV['APP_DEBUG'] ?? 'false') === 'true',
            true,
            true
        );

        // Add routing middleware
        $this->app->addRoutingMiddleware();

        // Add body parsing middleware
        $this->app->addBodyParsingMiddleware();

        // Add CORS middleware (first to handle preflight requests)
        $this->app->add($this->container->get(CorsMiddleware::class));

        // Add logging middleware
        $this->app->add($this->container->get(LoggingMiddleware::class));

        // Note: AuthMiddleware is added per route group, not globally
    }

    private function configureRoutes(): void
    {
        // Health check endpoint (public)
        $this->app->get('/health', function (Request $request, Response $response) {
            $data = [
                'status' => 'healthy',
                'timestamp' => date('Y-m-d\TH:i:s\Z'),
                'version' => '1.0.0',
                'environment' => $_ENV['APP_ENV'] ?? 'production'
            ];
            
            $response->getBody()->write(json_encode($data));
            return $response->withHeader('Content-Type', 'application/json');
        });

        // Frontend routes (serve HTML)
        $this->app->get('/', function (Request $request, Response $response) {
            // Check if request accepts HTML (browser) or JSON (API client)
            $acceptHeader = $request->getHeaderLine('Accept');
            
            if (strpos($acceptHeader, 'text/html') !== false || strpos($acceptHeader, '*/*') !== false) {
                // Serve frontend HTML
                $htmlContent = file_get_contents(__DIR__ . '/../../public/views/layout.html');
                $response->getBody()->write($htmlContent);
                return $response->withHeader('Content-Type', 'text/html');
            } else {
                // Serve API info as JSON
                $data = [
                    'message' => 'Urbano Express API',
                    'version' => '1.0.0',
                    'documentation' => '/docs',
                    'health' => '/health'
                ];
                
                $response->getBody()->write(json_encode($data));
                return $response->withHeader('Content-Type', 'application/json');
            }
        });

        // Frontend app route (for SPA routing)
        $this->app->get('/app[/{path:.*}]', function (Request $request, Response $response) {
            $htmlContent = file_get_contents(__DIR__ . '/../../public/views/layout.html');
            $response->getBody()->write($htmlContent);
            return $response->withHeader('Content-Type', 'text/html');
        });

        // Authentication routes (public)
        $authController = $this->container->get(\App\Controllers\AuthController::class);
        $this->app->group('/auth', function ($group) use ($authController) {
            $group->post('/login', [$authController, 'login']);
        });

        // Protected authentication routes
        $this->app->group('/auth', function ($group) use ($authController) {
            $group->post('/logout', [$authController, 'logout']);
            $group->post('/refresh', [$authController, 'refreshToken']);
            $group->get('/validate', [$authController, 'validateToken']);
            $group->get('/me', [$authController, 'getCurrentUser']);
        })->add($this->container->get(AuthMiddleware::class));

        // Orders routes (protected)
        $orderController = $this->container->get(\App\Controllers\OrderController::class);
        $this->app->group('/orders', function ($group) use ($orderController) {
            $group->post('', [$orderController, 'createOrder']);
            $group->get('', [$orderController, 'getAllOrders']);
            $group->get('/{id}', [$orderController, 'getOrderById']);
            $group->patch('/{id}/status', [$orderController, 'updateOrderStatus']);
        })->add($this->container->get(AuthMiddleware::class));
    }

    private function configureErrorHandling(): void
    {
        // Custom 404 handler
        $this->app->map(['GET', 'POST', 'PUT', 'DELETE', 'PATCH'], '/{routes:.+}', 
            function (Request $request, Response $response) {
                $data = [
                    'success' => false,
                    'error' => [
                        'code' => 'NOT_FOUND',
                        'message' => 'The requested resource was not found',
                        'status' => 404
                    ]
                ];
                
                $response->getBody()->write(json_encode($data));
                return $response
                    ->withHeader('Content-Type', 'application/json')
                    ->withStatus(404);
            }
        );
    }
}