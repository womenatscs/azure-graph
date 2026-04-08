<?php

use Azure\Azure;
use Azure\Api\Users;
use Azure\Api\Applications;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\ConnectException;

/**
 * Test that the API returns error responses from Azure as structured objects
 * instead of throwing exceptions. This validates the error-handling behavior
 * introduced in commit cf87da0.
 */
class ErrorHandlingTest extends \PHPUnit\Framework\TestCase
{
    /**
     * Helper: create an Azure instance with a mock Guzzle client.
     *
     * @param  array $responses  Queue of Response/Exception objects for MockHandler
     * @return Azure\Azure
     */
    private function createAzureWithMockClient(array $responses)
    {
        $mock = new MockHandler($responses);
        $handlerStack = HandlerStack::create($mock);
        $mockClient = new Client(['handler' => $handlerStack]);

        $azure = new Azure('fake-client-id', 'fake-client-secret', 'fake-tenant');
        $azure->client = $mockClient;
        // Pre-set the auth token so the SDK does not attempt a real OAuth call
        $azure->authToken = 'Bearer fake-token';

        return $azure;
    }

    /**
     * Test that a GET request returning a 404 error from Azure is returned
     * as a response object rather than throwing an exception.
     */
    public function testGetReturns404ErrorAsResponseObject()
    {
        $errorBody = json_encode([
            'odata.error' => [
                'code'    => 'Request_ResourceNotFound',
                'message' => [
                    'lang'  => 'en',
                    'value' => 'Resource not found for the segment \'users\'.',
                ],
            ],
        ]);

        $azure = $this->createAzureWithMockClient([
            new Response(404, ['Content-Type' => 'application/json'], $errorBody),
        ]);

        $users = new Users($azure);
        $result = $users->one('nonexistent-user-id');

        $this->assertIsObject($result);
        $this->assertEquals(404, $result->code);
        $this->assertEquals('Not Found', $result->reason);
        $this->assertObjectHasProperty('response', $result);
        $this->assertEquals('Request_ResourceNotFound', $result->response->{'odata.error'}->code);
    }

    /**
     * Test that a POST request returning a 400 error from Azure is returned
     * as a response object rather than throwing an exception.
     */
    public function testPostReturns400ErrorAsResponseObject()
    {
        $errorBody = json_encode([
            'odata.error' => [
                'code'    => 'Request_BadRequest',
                'message' => [
                    'lang'  => 'en',
                    'value' => 'A required property is missing.',
                ],
            ],
        ]);

        $azure = $this->createAzureWithMockClient([
            new Response(400, ['Content-Type' => 'application/json'], $errorBody),
        ]);

        $users = new Users($azure);
        $result = $users->create(['incomplete' => 'data']);

        $this->assertIsObject($result);
        $this->assertEquals(400, $result->code);
        $this->assertEquals('Bad Request', $result->reason);
        $this->assertEquals('Request_BadRequest', $result->response->{'odata.error'}->code);
    }

    /**
     * Test that a PATCH request returning a 403 error from Azure is returned
     * as a response object rather than throwing an exception.
     */
    public function testPatchReturns403ErrorAsResponseObject()
    {
        $errorBody = json_encode([
            'odata.error' => [
                'code'    => 'Authorization_RequestDenied',
                'message' => [
                    'lang'  => 'en',
                    'value' => 'Insufficient privileges to complete the operation.',
                ],
            ],
        ]);

        $azure = $this->createAzureWithMockClient([
            new Response(403, ['Content-Type' => 'application/json'], $errorBody),
        ]);

        $users = new Users($azure);
        $result = $users->edit('some-user-id', ['displayName' => 'Updated Name']);

        $this->assertIsObject($result);
        $this->assertEquals(403, $result->code);
        $this->assertEquals('Forbidden', $result->reason);
        $this->assertEquals('Authorization_RequestDenied', $result->response->{'odata.error'}->code);
    }

    /**
     * Test that a DELETE request returning a 404 error from Azure is returned
     * as a response object rather than throwing an exception.
     */
    public function testDeleteReturns404ErrorAsResponseObject()
    {
        $errorBody = json_encode([
            'odata.error' => [
                'code'    => 'Request_ResourceNotFound',
                'message' => [
                    'lang'  => 'en',
                    'value' => 'Resource not found.',
                ],
            ],
        ]);

        $azure = $this->createAzureWithMockClient([
            new Response(404, ['Content-Type' => 'application/json'], $errorBody),
        ]);

        $apps = new Applications($azure);
        $result = $apps->remove('nonexistent-app-id');

        $this->assertIsObject($result);
        $this->assertEquals(404, $result->code);
        $this->assertEquals('Not Found', $result->reason);
        $this->assertEquals('Request_ResourceNotFound', $result->response->{'odata.error'}->code);
    }

    /**
     * Test that a 500 Internal Server Error from Azure is returned
     * as a response object rather than throwing an exception.
     */
    public function testServerErrorReturnedAsResponseObject()
    {
        $errorBody = json_encode([
            'odata.error' => [
                'code'    => 'Service_InternalServerError',
                'message' => [
                    'lang'  => 'en',
                    'value' => 'An internal server error occurred.',
                ],
            ],
        ]);

        $azure = $this->createAzureWithMockClient([
            new Response(500, ['Content-Type' => 'application/json'], $errorBody),
        ]);

        $users = new Users($azure);
        $result = $users->all();

        $this->assertIsObject($result);
        $this->assertEquals(500, $result->code);
        $this->assertEquals('Internal Server Error', $result->reason);
        $this->assertEquals('Service_InternalServerError', $result->response->{'odata.error'}->code);
    }

    /**
     * Test that the structured response object always contains
     * code, reason, and response properties.
     */
    public function testErrorResponseHasStandardStructure()
    {
        $errorBody = json_encode([
            'odata.error' => [
                'code'    => 'Request_BadRequest',
                'message' => [
                    'lang'  => 'en',
                    'value' => 'Invalid request.',
                ],
            ],
        ]);

        $azure = $this->createAzureWithMockClient([
            new Response(400, ['Content-Type' => 'application/json'], $errorBody),
        ]);

        $users = new Users($azure);
        $result = $users->one('bad-id');

        // Verify the standard response structure
        $this->assertObjectHasProperty('code', $result);
        $this->assertObjectHasProperty('reason', $result);
        $this->assertObjectHasProperty('response', $result);

        // Verify the Azure error detail is accessible in the response body
        $this->assertNotNull($result->response);
        $this->assertObjectHasProperty('odata.error', $result->response);
        $this->assertEquals('Invalid request.', $result->response->{'odata.error'}->message->value);
    }

    /**
     * Test that a network-level failure (no HTTP response) still throws
     * an exception, since there is no Azure error to return.
     */
    public function testConnectionExceptionIsStillThrown()
    {
        $this->expectException(\GuzzleHttp\Exception\ConnectException::class);

        $azure = $this->createAzureWithMockClient([
            new ConnectException(
                'Connection refused',
                new Request('GET', 'https://graph.windows.net/fake-tenant/users')
            ),
        ]);

        $users = new Users($azure);
        $users->all();
    }

    /**
     * Test that a successful response (200) still works correctly alongside
     * the error handling, confirming no regression.
     */
    public function testSuccessfulResponseStillWorks()
    {
        $successBody = json_encode([
            'value' => [
                ['objectId' => 'user-1', 'displayName' => 'Alice'],
                ['objectId' => 'user-2', 'displayName' => 'Bob'],
            ],
        ]);

        $azure = $this->createAzureWithMockClient([
            new Response(200, ['Content-Type' => 'application/json'], $successBody),
        ]);

        $users = new Users($azure);
        $result = $users->all();

        $this->assertIsObject($result);
        $this->assertEquals(200, $result->code);
        $this->assertEquals('OK', $result->reason);
        $this->assertCount(2, $result->response->value);
    }
}
