<?php

declare(strict_types=1);

namespace Tests\Property;

use App\Config\Database;
use App\Controllers\OrderController;
use App\Repositories\OrderRepository;
use App\Services\LoggerService;
use App\Services\OrderService;
use Eris\Generator;
use Eris\TestTrait;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

/**
 * **Feature: urbano-express-api, Property 6: Validación de formato de ID**
 * **Validates: Requirements 3.4**
 */
class OrderIdValidationTest extends TestCase
{
    use TestTrait;

    private Database $database;
    private OrderRepository $repository;
    private OrderService $service;
    private LoggerService $loggerService;
    private OrderController $controller;

    protected function setUp(): void
    {
        // Use SQLite in memory for testing
        $_ENV['DB_TYPE'] = 'sqlite';
        $_ENV['DB_SQLITE_PATH'] = ':memory:';
        
        $this->database = new Database();
        $this->repository = new OrderRepository($this->database);
        $this->service = new OrderService($this->repository);
        $this->loggerService = new LoggerService('/tmp/test_order_id_validation.log', 'debug');
        $this->controller = new OrderController($this->service, $this->loggerService);
        
        // Create the orders table
        $this->createOrdersTable();
    }

    protected function tearDown(): void
    {
        unset($_ENV['DB_TYPE']);
        unset($_ENV['DB_SQLITE_PATH']);
        
        // Clean up log file
        if (file_exists('/tmp/test_order_id_validation.log')) {
            unlink('/tmp/test_order_id_validation.log');
        }
    }

    public function testInvalidIdFormats(): void
    {
        $this->forAll(
            Generator\elements([
                'abc',           // Letters
                '123abc',        // Mixed alphanumeric
                'abc123',        // Mixed alphanumeric
                '12.34',         // Decimal number
                '-123',          // Negative number
                '0',             // Zero
                '-1',            // Negative one
                '',              // Empty string
                ' ',             // Whitespace
                '  123  ',       // Number with whitespace (should be handled by routing)
                'null',          // String 'null'
                'undefined',     // String 'undefined'
                '1e10',          // Scientific notation
                '0x123',         // Hexadecimal
                '123.0',         // Float with .0
                '+123',          // Positive sign
                '1,234',         // Number with comma
                '123 456',       // Number with space
                '123-456',       // Number with dash
                '123_456',       // Number with underscore
                '∞',             // Infinity symbol
                'NaN',           // Not a Number
                '[]',            // Array notation
                '{}',            // Object notation
                'true',          // Boolean string
                'false'          // Boolean string
            ])
        )->then(function (string $invalidId) {
            // Property: Invalid ID formats should return 400 Bad Request
            $request = $this->createGetRequest("/orders/$invalidId");
            $request = $request->withAttribute('user_id', 'test_user');
            $request = $request->withAttribute('correlation_id', 'test_correlation');
            
            $response = new Response();
            $args = ['id' => $invalidId];

            $result = $this->controller->getOrderById($request, $response, $args);

            // Property: Response should have status 400 for invalid ID format
            $this->assertEquals(400, $result->getStatusCode(), "Invalid ID format '$invalidId' should return 400");

            // Property: Response should be valid JSON
            $body = (string) $result->getBody();
            $data = json_decode($body, true);
            $this->assertNotNull($data, "Response should be valid JSON");
            $this->assertEquals(JSON_ERROR_NONE, json_last_error(), "Response should be valid JSON");

            // Property: Response should indicate failure
            $this->assertFalse($data['success'], "Response should indicate failure");

            // Property: Response should contain error information
            $this->assertArrayHasKey('error', $data, "Response should contain error");
            $error = $data['error'];
            
            $this->assertArrayHasKey('code', $error, "Error should have code");
            $this->assertArrayHasKey('message', $error, "Error should have message");
            $this->assertArrayHasKey('status', $error, "Error should have status");

            // Property: Error should have appropriate code and status for invalid format
            $this->assertEquals('INVALID_ID_FORMAT', $error['code'], "Error code should be INVALID_ID_FORMAT");
            $this->assertEquals(400, $error['status'], "Error status should be 400");
            $this->assertStringContainsString('positive integer', strtolower($error['message']), "Error message should mention 'positive integer'");

            // Property: Response should have correct Content-Type
            $this->assertEquals('application/json', $result->getHeaderLine('Content-Type'), "Response should have JSON content type");
        });
    }

    public function testNullAndEmptyIds(): void
    {
        $this->forAll(
            Generator\elements([
                null,    // Null value (will be converted to empty string by routing)
                '',      // Empty string
                '   ',   // Only whitespace
                "\t",    // Tab character
                "\n",    // Newline character
                "\r\n"   // Carriage return + newline
            ])
        )->then(function ($emptyId) {
            // Convert null to empty string as routing would
            $idString = $emptyId === null ? '' : (string) $emptyId;
            
            // Property: Null/empty IDs should return 400
            $request = $this->createGetRequest("/orders/$idString");
            $request = $request->withAttribute('user_id', 'test_user');
            $request = $request->withAttribute('correlation_id', 'test_correlation');
            
            $response = new Response();
            $args = ['id' => $idString];

            $result = $this->controller->getOrderById($request, $response, $args);

            // Property: Empty/null IDs should return 400
            $this->assertEquals(400, $result->getStatusCode(), "Empty/null ID should return 400");

            $body = (string) $result->getBody();
            $data = json_decode($body, true);
            
            $this->assertFalse($data['success'], "Response should indicate failure");
            $this->assertEquals('INVALID_ID_FORMAT', $data['error']['code'], "Error code should be INVALID_ID_FORMAT");
        });
    }

    public function testSpecialCharacters(): void
    {
        $this->forAll(
            Generator\elements([
                '!@#$%',         // Special characters
                '123!',          // Number with special char
                '!123',          // Special char with number
                '12#34',         // Number with special char in middle
                '©123',          // Unicode character
                '123™',          // Trademark symbol
                '½',             // Fraction symbol
                '²',             // Superscript
                '₁₂₃',           // Subscript numbers
                '①②③',          // Circled numbers
                '𝟏𝟐𝟑',          // Mathematical bold digits
                '１２３',         // Full-width digits
                '۱۲۳',           // Arabic-Indic digits
                '१२३',           // Devanagari digits
                '一二三'          // Chinese numerals
            ])
        )->then(function (string $specialId) {
            // Property: IDs with special characters should return 400
            $request = $this->createGetRequest("/orders/$specialId");
            $request = $request->withAttribute('user_id', 'test_user');
            $request = $request->withAttribute('correlation_id', 'test_correlation');
            
            $response = new Response();
            $args = ['id' => $specialId];

            $result = $this->controller->getOrderById($request, $response, $args);

            // Property: Special character IDs should return 400
            $this->assertEquals(400, $result->getStatusCode(), "Special character ID '$specialId' should return 400");

            $body = (string) $result->getBody();
            $data = json_decode($body, true);
            
            $this->assertFalse($data['success'], "Response should indicate failure");
            $this->assertEquals('INVALID_ID_FORMAT', $data['error']['code'], "Error code should be INVALID_ID_FORMAT");
        });
    }

    public function testConsistentErrorFormatForInvalidIds(): void
    {
        $this->forAll(
            Generator\elements(['abc', '-1', '0', '12.34', '', 'null'])
        )->then(function (string $invalidId) {
            $request = $this->createGetRequest("/orders/$invalidId");
            $request = $request->withAttribute('user_id', 'test_user');
            $request = $request->withAttribute('correlation_id', 'test_correlation');
            
            $response = new Response();
            $args = ['id' => $invalidId];

            $result = $this->controller->getOrderById($request, $response, $args);

            $body = (string) $result->getBody();
            $data = json_decode($body, true);

            // Property: Error format should be consistent across all invalid ID responses
            $this->assertArrayHasKey('success', $data, "Response should have success field");
            $this->assertArrayHasKey('error', $data, "Response should have error field");
            
            $error = $data['error'];
            $this->assertArrayHasKey('code', $error, "Error should have code field");
            $this->assertArrayHasKey('message', $error, "Error should have message field");
            $this->assertArrayHasKey('status', $error, "Error should have status field");

            // Property: Error fields should have correct types
            $this->assertIsBool($data['success'], "Success should be boolean");
            $this->assertIsString($error['code'], "Error code should be string");
            $this->assertIsString($error['message'], "Error message should be string");
            $this->assertIsInt($error['status'], "Error status should be integer");

            // Property: Error values should be consistent for invalid format
            $this->assertFalse($data['success'], "Success should be false for invalid ID");
            $this->assertEquals('INVALID_ID_FORMAT', $error['code'], "Error code should be INVALID_ID_FORMAT");
            $this->assertEquals(400, $error['status'], "Error status should be 400");
            $this->assertNotEmpty($error['message'], "Error message should not be empty");
        });
    }

    public function testNoDataFieldInInvalidIdResponse(): void
    {
        $this->forAll(
            Generator\elements(['invalid', '-5', '0', 'abc123'])
        )->then(function (string $invalidId) {
            $request = $this->createGetRequest("/orders/$invalidId");
            $request = $request->withAttribute('user_id', 'test_user');
            $request = $request->withAttribute('correlation_id', 'test_correlation');
            
            $response = new Response();
            $args = ['id' => $invalidId];

            $result = $this->controller->getOrderById($request, $response, $args);

            $body = (string) $result->getBody();
            $data = json_decode($body, true);

            // Property: Invalid ID responses should not contain a 'data' field
            $this->assertArrayNotHasKey('data', $data, "Invalid ID response should not contain data field");

            // Property: Invalid ID responses should only contain success and error fields
            $expectedKeys = ['success', 'error'];
            $actualKeys = array_keys($data);
            sort($expectedKeys);
            sort($actualKeys);
            $this->assertEquals($expectedKeys, $actualKeys, "Invalid ID response should only contain success and error fields");
        });
    }

    public function testBoundaryValues(): void
    {
        $this->forAll(
            Generator\elements([
                '0',              // Zero (invalid - not positive)
                '-1',             // Negative one
                '2147483648',     // Larger than 32-bit int max
                '9223372036854775808', // Larger than 64-bit int max
                '999999999999999999999999999999', // Very large number
                '00001',          // Leading zeros (should be valid as it's still a positive integer)
                '1.0',            // Float representation of 1
                '1.00000000000000000000000000000', // Float with many decimals
            ])
        )->then(function (string $boundaryId) {
            $request = $this->createGetRequest("/orders/$boundaryId");
            $request = $request->withAttribute('user_id', 'test_user');
            $request = $request->withAttribute('correlation_id', 'test_correlation');
            
            $response = new Response();
            $args = ['id' => $boundaryId];

            $result = $this->controller->getOrderById($request, $response, $args);

            // Property: Most boundary values should return 400 (except valid positive integers)
            $isValidPositiveInteger = false;
            
            if (ctype_digit($boundaryId)) {
                // Check if it's a valid positive integer without overflow
                // Use filter_var to safely validate integer
                $intValue = filter_var($boundaryId, FILTER_VALIDATE_INT);
                if ($intValue !== false && $intValue > 0) {
                    $isValidPositiveInteger = true;
                }
            }
            
            if ($isValidPositiveInteger) {
                // This is a valid positive integer, should return 404 (not found) not 400
                $this->assertEquals(404, $result->getStatusCode(), "Valid positive integer '$boundaryId' should return 404 (not found)");
            } else {
                // Invalid format, should return 400
                $this->assertEquals(400, $result->getStatusCode(), "Invalid boundary value '$boundaryId' should return 400");
                
                $body = (string) $result->getBody();
                $data = json_decode($body, true);
                
                $this->assertFalse($data['success'], "Response should indicate failure");
                $this->assertEquals('INVALID_ID_FORMAT', $data['error']['code'], "Error code should be INVALID_ID_FORMAT");
            }
        });
    }

    private function createGetRequest(string $path): \Psr\Http\Message\ServerRequestInterface
    {
        $factory = new ServerRequestFactory();
        return $factory->createServerRequest('GET', $path);
    }

    private function createOrdersTable(): void
    {
        $sql = "CREATE TABLE IF NOT EXISTS orders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            customer_name VARCHAR(255) NOT NULL,
            customer_email VARCHAR(255) NOT NULL,
            customer_phone VARCHAR(20),
            delivery_address TEXT NOT NULL,
            items TEXT NOT NULL,
            total_amount DECIMAL(10,2) NOT NULL,
            status VARCHAR(50) DEFAULT 'pending',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )";

        $this->database->getConnection()->exec($sql);
    }
}