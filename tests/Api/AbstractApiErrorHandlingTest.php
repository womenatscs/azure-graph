<?php

namespace Azure\Tests\Api;

use Azure\Azure;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Exception\ConnectException;
use PHPUnit\Framework\TestCase;

class AbstractApiErrorHandlingTest extends TestCase
{
    /**
     * Create an Azure instance with a mock Guzzle client and pre-set auth token.
     *
     * @param MockHandler $mockHandler
     * @return Azure
     */
    private function createAzureWithMockClient(MockHandler $mockHandler)
    {
        $handlerStack = HandlerStack::create($mockHandler);
        $client = new Client(['handler' => $handlerStack]);

        $azure = new Azure('fake-client-id', 'fake-client-secret', 'fake-tenant.onmicrosoft.com');
        $azure->client = $client;
        $azure->authToken = 'Bearer fake-token';

        return $azure;
    }

    /**
     * Test that a 401 Unauthorized error response from the Azure API
     * is returned as a structured object instead of throwing an exception.
     */
    public function testGetReturns401ErrorResponse()
    {
        $errorBody = json_encode([
            'odata.error' => [
                'code' => 'Authentication_ExpiredToken',
                'message' => [
                    'lang' => 'en',
                    'value' => 'Your access token has expired.'
                ]
            ]
        ]);

        $mockHandler = new MockHandler([
            new Response(401, ['Content-Type' => 'application/json'], $errorBody)
        ]);

        $azure = $this->createAzureWithMockClient($mockHandler);
        $result = $azure->users()->all();

        $this->assertEquals(401, $result->code);
        $this->assertEquals('Unauthorized', $result->reason);
        $this->assertNotNull($result->response);
        $this->assertEquals('Authentication_ExpiredToken', $result->response->{'odata.error'}->code);
    }

    /**
     * Test that a 404 Not Found error for a non-existent user
     * is returned as a structured object.
     */
    public function testGetReturns404ErrorResponse()
    {
        $errorBody = json_encode([
            'odata.error' => [
                'code' => 'Request_ResourceNotFound',
                'message' => [
                    'lang' => 'en',
                    'value' => 'Resource \'nonexistent-user-id\' does not exist.'
                ]
            ]
        ]);

        $mockHandler = new MockHandler([
            new Response(404, ['Content-Type' => 'application/json'], $errorBody)
        ]);

        $azure = $this->createAzureWithMockClient($mockHandler);
        $result = $azure->users()->one('nonexistent-user-id');

        $this->assertEquals(404, $result->code);
        $this->assertEquals('Not Found', $result->reason);
        $this->assertNotNull($result->response);
        $this->assertEquals('Request_ResourceNotFound', $result->response->{'odata.error'}->code);
    }

    /**
     * Test that a 403 Forbidden error on POST is returned as a structured object.
     */
    public function testPostReturns403ErrorResponse()
    {
        $errorBody = json_encode([
            'odata.error' => [
                'code' => 'Authorization_RequestDenied',
                'message' => [
                    'lang' => 'en',
                    'value' => 'Insufficient privileges to complete the operation.'
                ]
            ]
        ]);

        $mockHandler = new MockHandler([
            new Response(403, ['Content-Type' => 'application/json'], $errorBody)
        ]);

        $azure = $this->createAzureWithMockClient($mockHandler);
        $result = $azure->users()->create(['displayName' => 'Test User']);

        $this->assertEquals(403, $result->code);
        $this->assertEquals('Forbidden', $result->reason);
        $this->assertNotNull($result->response);
        $this->assertEquals('Authorization_RequestDenied', $result->response->{'odata.error'}->code);
    }

    /**
     * Test that a 400 Bad Request error on PATCH is returned as a structured object.
     */
    public function testPatchReturns400ErrorResponse()
    {
        $errorBody = json_encode([
            'odata.error' => [
                'code' => 'Request_BadRequest',
                'message' => [
                    'lang' => 'en',
                    'value' => 'A required property is missing from the request body.'
                ]
            ]
        ]);

        $mockHandler = new MockHandler([
            new Response(400, ['Content-Type' => 'application/json'], $errorBody)
        ]);

        $azure = $this->createAzureWithMockClient($mockHandler);
        $result = $azure->users()->edit('some-user-id', ['invalidProp' => 'value']);

        $this->assertEquals(400, $result->code);
        $this->assertEquals('Bad Request', $result->reason);
        $this->assertNotNull($result->response);
        $this->assertEquals('Request_BadRequest', $result->response->{'odata.error'}->code);
    }

    /**
     * Test that a 404 error on DELETE is returned as a structured object.
     */
    public function testDeleteReturns404ErrorResponse()
    {
        $errorBody = json_encode([
            'odata.error' => [
                'code' => 'Request_ResourceNotFound',
                'message' => [
                    'lang' => 'en',
                    'value' => 'Resource \'nonexistent-user-id\' does not exist.'
                ]
            ]
        ]);

        $mockHandler = new MockHandler([
            new Response(404, ['Content-Type' => 'application/json'], $errorBody)
        ]);

        $azure = $this->createAzureWithMockClient($mockHandler);
        $result = $azure->users()->remove('nonexistent-user-id');

        $this->assertEquals(404, $result->code);
        $this->assertEquals('Not Found', $result->reason);
        $this->assertNotNull($result->response);
        $this->assertEquals('Request_ResourceNotFound', $result->response->{'odata.error'}->code);
    }

    /**
     * Test that a 500 Internal Server Error is returned as a structured object.
     */
    public function testGetReturns500ErrorResponse()
    {
        $errorBody = json_encode([
            'odata.error' => [
                'code' => 'Service_InternalServerError',
                'message' => [
                    'lang' => 'en',
                    'value' => 'Encountered an internal server error.'
                ]
            ]
        ]);

        $mockHandler = new MockHandler([
            new Response(500, ['Content-Type' => 'application/json'], $errorBody)
        ]);

        $azure = $this->createAzureWithMockClient($mockHandler);
        $result = $azure->users()->all();

        $this->assertEquals(500, $result->code);
        $this->assertEquals('Internal Server Error', $result->reason);
        $this->assertNotNull($result->response);
        $this->assertEquals('Service_InternalServerError', $result->response->{'odata.error'}->code);
    }

    /**
     * Test that a network-level exception (no HTTP response) is re-thrown
     * rather than being silently swallowed.
     */
    public function testGetRethrowsExceptionWithoutResponse()
    {
        $mockHandler = new MockHandler([
            new ConnectException(
                'Connection refused',
                new Request('GET', 'https://graph.windows.net/fake-tenant/users')
            )
        ]);

        $azure = $this->createAzureWithMockClient($mockHandler);

        $this->expectException(ConnectException::class);
        $this->expectExceptionMessage('Connection refused');
        $azure->users()->all();
    }

    /**
     * Test that a successful response still works correctly alongside error handling.
     */
    public function testGetReturnsSuccessResponse()
    {
        $successBody = json_encode([
            'value' => [
                ['displayName' => 'John Doe', 'userPrincipalName' => 'john@example.com']
            ]
        ]);

        $mockHandler = new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], $successBody)
        ]);

        $azure = $this->createAzureWithMockClient($mockHandler);
        $result = $azure->users()->all();

        $this->assertEquals(200, $result->code);
        $this->assertEquals('OK', $result->reason);
        $this->assertNotNull($result->response);
        $this->assertCount(1, $result->response->value);
        $this->assertEquals('John Doe', $result->response->value[0]->displayName);
    }
}
