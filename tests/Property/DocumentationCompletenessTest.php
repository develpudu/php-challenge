<?php

declare(strict_types=1);

namespace Tests\Property;

use App\App\Application;
use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use Symfony\Component\Yaml\Yaml;

/**
 * **Feature: urbano-express-api, Property 12: Completitud de documentación**
 * **Validates: Requirements 8.2, 8.3**
 */
class DocumentationCompletenessTest extends TestCase
{
    use TestTrait;

    private Application $application;
    private array $openApiSpec;

    protected function setUp(): void
    {
        // Set up test environment variables
        $_ENV['APP_ENV'] = 'test';
        $_ENV['APP_DEBUG'] = 'true';
        $_ENV['DB_TYPE'] = 'sqlite';
        $_ENV['DB_SQLITE_PATH'] = ':memory:';
        $_ENV['JWT_SECRET'] = 'test-secret-key';
        $_ENV['LOG_LEVEL'] = 'error';
        
        $this->application = new Application();
        
        // Initialize database
        $database = new \App\Config\Database();
        $pdo = $database->getConnection();
        $migration = new \App\Config\Migration($pdo);
        $migration->migrate();

        // Load OpenAPI specification
        $this->loadOpenApiSpec();
    }

    protected function tearDown(): void
    {
        unset($_ENV['APP_ENV']);
        unset($_ENV['APP_DEBUG']);
        unset($_ENV['DB_TYPE']);
        unset($_ENV['DB_SQLITE_PATH']);
        unset($_ENV['JWT_SECRET']);
        unset($_ENV['LOG_LEVEL']);
    }

    private function loadOpenApiSpec(): void
    {
        $specPath = __DIR__ . '/../../docs/api/openapi.yaml';
        
        if (!file_exists($specPath)) {
            $this->fail("OpenAPI specification file not found at: $specPath");
        }

        try {
            $this->openApiSpec = Yaml::parseFile($specPath);
        } catch (\Exception $e) {
            $this->fail("Failed to parse OpenAPI specification: " . $e->getMessage());
        }
    }

    public function testOpenApiSpecificationStructure(): void
    {
        // Property: OpenAPI specification should have required structure
        $this->assertArrayHasKey('openapi', $this->openApiSpec, "OpenAPI spec should have 'openapi' version");
        $this->assertArrayHasKey('info', $this->openApiSpec, "OpenAPI spec should have 'info' section");
        $this->assertArrayHasKey('paths', $this->openApiSpec, "OpenAPI spec should have 'paths' section");
        $this->assertArrayHasKey('components', $this->openApiSpec, "OpenAPI spec should have 'components' section");

        // Property: Info section should be complete
        $info = $this->openApiSpec['info'];
        $this->assertArrayHasKey('title', $info, "Info should have title");
        $this->assertArrayHasKey('description', $info, "Info should have description");
        $this->assertArrayHasKey('version', $info, "Info should have version");
        $this->assertArrayHasKey('contact', $info, "Info should have contact information");

        // Property: Components should include schemas and responses
        $components = $this->openApiSpec['components'];
        $this->assertArrayHasKey('schemas', $components, "Components should have schemas");
        $this->assertArrayHasKey('responses', $components, "Components should have responses");
        $this->assertArrayHasKey('securitySchemes', $components, "Components should have security schemes");
    }

    public function testAllEndpointsDocumented(): void
    {
        // Property: All API endpoints should be documented in OpenAPI spec
        $documentedPaths = array_keys($this->openApiSpec['paths']);
        
        $expectedEndpoints = [
            '/',
            '/health',
            '/auth/login',
            '/auth/logout',
            '/orders',
            '/orders/{id}',
            '/orders/{id}/status'
        ];

        foreach ($expectedEndpoints as $endpoint) {
            $this->assertContains($endpoint, $documentedPaths, "Endpoint '$endpoint' should be documented");
        }

        // Property: Each documented path should have proper HTTP methods
        $this->forAll(
            Generator\elements($documentedPaths)
        )->then(function (string $path) {
            $pathSpec = $this->openApiSpec['paths'][$path];
            
            // Property: Each path should have at least one HTTP method
            $httpMethods = array_intersect(array_keys($pathSpec), ['get', 'post', 'put', 'patch', 'delete', 'options']);
            $this->assertNotEmpty($httpMethods, "Path '$path' should have at least one HTTP method");

            // Property: Each method should have required documentation
            foreach ($httpMethods as $method) {
                $methodSpec = $pathSpec[$method];
                
                $this->assertArrayHasKey('summary', $methodSpec, "Method '$method' on '$path' should have summary");
                $this->assertArrayHasKey('description', $methodSpec, "Method '$method' on '$path' should have description");
                $this->assertArrayHasKey('tags', $methodSpec, "Method '$method' on '$path' should have tags");
                $this->assertArrayHasKey('responses', $methodSpec, "Method '$method' on '$path' should have responses");

                // Property: Responses should include success and error cases
                $responses = $methodSpec['responses'];
                $this->assertNotEmpty($responses, "Method '$method' on '$path' should have at least one response");
                
                // Check for success response (2xx)
                $successResponses = array_filter(array_keys($responses), fn($code) => str_starts_with((string)$code, '2'));
                $this->assertNotEmpty($successResponses, "Method '$method' on '$path' should have at least one success response");
            }
        });
    }

    public function testProtectedEndpointsHaveSecurity(): void
    {
        // Property: Protected endpoints should have security requirements documented
        $protectedPaths = [
            '/auth/logout',
            '/orders',
            '/orders/{id}',
            '/orders/{id}/status'
        ];

        foreach ($protectedPaths as $path) {
            $this->assertArrayHasKey($path, $this->openApiSpec['paths'], "Protected path '$path' should be documented");
            
            $pathSpec = $this->openApiSpec['paths'][$path];
            $httpMethods = array_intersect(array_keys($pathSpec), ['get', 'post', 'put', 'patch', 'delete']);
            
            foreach ($httpMethods as $method) {
                $methodSpec = $pathSpec[$method];
                
                // Property: Protected endpoints should have security requirements
                $this->assertArrayHasKey('security', $methodSpec, "Protected method '$method' on '$path' should have security requirements");
                
                $security = $methodSpec['security'];
                $this->assertNotEmpty($security, "Security requirements should not be empty for '$method' on '$path'");
                
                // Property: Should use bearerAuth security scheme
                $hasBearerAuth = false;
                foreach ($security as $securityRequirement) {
                    if (isset($securityRequirement['bearerAuth'])) {
                        $hasBearerAuth = true;
                        break;
                    }
                }
                $this->assertTrue($hasBearerAuth, "Protected method '$method' on '$path' should use bearerAuth");
            }
        }
    }

    public function testRequestBodiesHaveSchemas(): void
    {
        // Property: Endpoints with request bodies should have proper schemas
        $endpointsWithBodies = [
            '/auth/login' => ['post'],
            '/orders' => ['post'],
            '/orders/{id}/status' => ['patch']
        ];

        foreach ($endpointsWithBodies as $path => $methods) {
            foreach ($methods as $method) {
                $methodSpec = $this->openApiSpec['paths'][$path][$method];
                
                // Property: Should have requestBody
                $this->assertArrayHasKey('requestBody', $methodSpec, "Method '$method' on '$path' should have requestBody");
                
                $requestBody = $methodSpec['requestBody'];
                $this->assertArrayHasKey('required', $requestBody, "RequestBody should specify if it's required");
                $this->assertArrayHasKey('content', $requestBody, "RequestBody should have content");
                
                // Property: Should have application/json content type
                $content = $requestBody['content'];
                $this->assertArrayHasKey('application/json', $content, "RequestBody should support application/json");
                
                $jsonContent = $content['application/json'];
                $this->assertArrayHasKey('schema', $jsonContent, "JSON content should have schema");
                
                // Property: Schema should be properly defined
                $schema = $jsonContent['schema'];
                $this->assertTrue(
                    isset($schema['type']) || isset($schema['$ref']),
                    "Schema should have 'type' or '\$ref' property"
                );
            }
        }
    }

    public function testResponseSchemasAreComplete(): void
    {
        $this->forAll(
            Generator\elements([
                ['/', 'get', '200'],
                ['/health', 'get', '200'],
                ['/auth/login', 'post', '200'],
                ['/orders', 'get', '200'],
                ['/orders', 'post', '201'],
                ['/orders/{id}', 'get', '200'],
                ['/orders/{id}/status', 'patch', '200']
            ])
        )->then(function (array $endpointInfo) {
            [$path, $method, $statusCode] = $endpointInfo;
            
            // Property: Response should have proper schema documentation
            $methodSpec = $this->openApiSpec['paths'][$path][$method];
            $responses = $methodSpec['responses'];
            
            if (isset($responses[$statusCode])) {
                $response = $responses[$statusCode];
                
                $this->assertArrayHasKey('description', $response, "Response $statusCode should have description");
                
                if (isset($response['content'])) {
                    $content = $response['content'];
                    
                    if (isset($content['application/json'])) {
                        $jsonContent = $content['application/json'];
                        $this->assertArrayHasKey('schema', $jsonContent, "JSON response should have schema");
                        
                        $schema = $jsonContent['schema'];
                        $this->assertTrue(
                            isset($schema['type']) || isset($schema['$ref']),
                            "Response schema should have 'type' or '\$ref' property"
                        );
                    }
                }
            }
        });
    }

    public function testErrorResponsesAreDocumented(): void
    {
        // Property: All endpoints should document common error responses
        $commonErrorCodes = ['400', '401', '500'];
        
        $this->forAll(
            Generator\elements(array_keys($this->openApiSpec['paths']))
        )->then(function (string $path) use ($commonErrorCodes) {
            $pathSpec = $this->openApiSpec['paths'][$path];
            $httpMethods = array_intersect(array_keys($pathSpec), ['get', 'post', 'put', 'patch', 'delete']);
            
            foreach ($httpMethods as $method) {
                $methodSpec = $pathSpec[$method];
                $responses = $methodSpec['responses'];
                
                // Property: Should have at least one error response documented
                $errorResponses = array_filter(array_keys($responses), fn($code) => !str_starts_with((string)$code, '2'));
                $this->assertNotEmpty($errorResponses, "Method '$method' on '$path' should document error responses");
                
                // Property: Protected endpoints should document 401 responses
                if (isset($methodSpec['security'])) {
                    $this->assertArrayHasKey('401', $responses, "Protected method '$method' on '$path' should document 401 response");
                }
            }
        });
    }

    public function testExamplesAreProvided(): void
    {
        // Property: Request and response schemas should include examples
        $endpointsWithExamples = [
            '/auth/login' => ['post'],
            '/orders' => ['post']
        ];

        foreach ($endpointsWithExamples as $path => $methods) {
            foreach ($methods as $method) {
                $methodSpec = $this->openApiSpec['paths'][$path][$method];
                
                // Property: RequestBody should have examples
                if (isset($methodSpec['requestBody']['content']['application/json'])) {
                    $jsonContent = $methodSpec['requestBody']['content']['application/json'];
                    
                    $this->assertTrue(
                        isset($jsonContent['examples']) || isset($jsonContent['example']),
                        "RequestBody for '$method' on '$path' should have examples"
                    );
                }
            }
        }
    }

    public function testSchemaValidation(): void
    {
        // Property: All referenced schemas should exist in components
        $this->forAll(
            Generator\elements(array_keys($this->openApiSpec['components']['schemas']))
        )->then(function (string $schemaName) {
            $schema = $this->openApiSpec['components']['schemas'][$schemaName];
            
            // Property: Schema should have proper structure
            $this->assertArrayHasKey('type', $schema, "Schema '$schemaName' should have type");
            
            if ($schema['type'] === 'object') {
                $this->assertArrayHasKey('properties', $schema, "Object schema '$schemaName' should have properties");
                
                // Property: Properties should be properly defined
                foreach ($schema['properties'] as $propertyName => $property) {
                    $this->assertTrue(
                        isset($property['type']) || isset($property['$ref']),
                        "Property '$propertyName' in schema '$schemaName' should have type or \$ref"
                    );
                }
            }
        });
    }

    public function testDocumentationConsistencyWithImplementation(): void
    {
        // Property: Documented endpoints should be accessible in the application
        $documentedEndpoints = [
            ['GET', '/'],
            ['GET', '/health'],
            ['POST', '/auth/login']
        ];

        foreach ($documentedEndpoints as [$method, $path]) {
            $request = $this->createRequest($method, $path);
            
            if ($method === 'POST' && $path === '/auth/login') {
                $request = $request->withHeader('Content-Type', 'application/json');
                $request->getBody()->write(json_encode(['username' => 'admin', 'password' => 'password123']));
            }
            
            $response = $this->application->getApp()->handle($request);
            
            // Property: Documented endpoints should not return 404
            $this->assertNotEquals(404, $response->getStatusCode(), "Documented endpoint '$method $path' should exist in implementation");
            
            // Property: Response should match documented content type
            if (in_array($path, ['/', '/health']) || ($method === 'POST' && $path === '/auth/login')) {
                $contentType = $response->getHeaderLine('Content-Type');
                $this->assertStringContainsString('application/json', $contentType, "Response should be JSON as documented");
            }
        }
    }

    private function createRequest(string $method, string $path): \Psr\Http\Message\ServerRequestInterface
    {
        $factory = new ServerRequestFactory();
        return $factory->createServerRequest($method, $path);
    }
}