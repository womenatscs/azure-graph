<?php

namespace Azure\Tests\Api;

use Azure\Azure;
use Azure\Api\Users;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Middleware;

class UsersImmutableTest extends \PHPUnit\Framework\TestCase
{
    /**
     * Create an Azure instance with a mocked Guzzle client.
     *
     * The first response in the queue is consumed by _getAuthToken(),
     * so callers must prepend a token response before API responses.
     *
     * @param  array $responses   Ordered Guzzle Response objects
     * @param  array &$history    Container that captures request history
     * @return Azure
     */
    private function buildAzureWithMockClient(array $responses, array &$history = [])
    {
        $mock = new MockHandler($responses);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        $client = new Client(['handler' => $stack]);

        $azure = new Azure('fake-client-id', 'fake-client-secret', 'fake-tenant');
        $azure->client = $client;
        $azure->authToken = 'Bearer fake-token';

        return $azure;
    }

    /**
     * Test that immutable() returns the correct user object for a known Immutable ID.
     */
    public function testImmutableReturnsUserByImmutableId()
    {
        $immutableId = 'abc123-immutable-id';

        $userPayload = (object) [
            'value' => [
                (object) [
                    'objectId'        => 'aaaa-bbbb-cccc-dddd',
                    'immutableId'     => $immutableId,
                    'displayName'     => 'Jane Doe',
                    'userPrincipalName' => 'jane.doe@example.com',
                ],
            ],
        ];

        $history = [];
        $azure = $this->buildAzureWithMockClient([
            new Response(200, ['Content-Type' => 'application/json'], json_encode($userPayload)),
        ], $history);

        $users  = new Users($azure);
        $result = $users->immutable($immutableId);

        // Verify response structure
        $this->assertEquals(200, $result->code);
        $this->assertEquals('OK', $result->reason);
        $this->assertNotNull($result->response);
        $this->assertCount(1, $result->response->value);

        // Verify the returned user matches the expected immutableId
        $user = $result->response->value[0];
        $this->assertEquals($immutableId, $user->immutableId);
        $this->assertEquals('Jane Doe', $user->displayName);

        // Verify the correct filter query was sent
        $request = $history[0]['request'];
        $this->assertEquals('GET', $request->getMethod());
        $uri = (string) $request->getUri();
        $this->assertStringContainsString('immutableId', $uri);
        $this->assertStringContainsString($immutableId, $uri);
        $this->assertStringContainsString('$filter=', $uri);
    }

    /**
     * Test that immutable() returns an empty result set for an unknown Immutable ID.
     */
    public function testImmutableReturnsEmptyForUnknownId()
    {
        $userPayload = (object) [
            'value' => [],
        ];

        $azure = $this->buildAzureWithMockClient([
            new Response(200, ['Content-Type' => 'application/json'], json_encode($userPayload)),
        ]);

        $users  = new Users($azure);
        $result = $users->immutable('nonexistent-id');

        $this->assertEquals(200, $result->code);
        $this->assertCount(0, $result->response->value);
    }

    /**
     * Test that immutable() gracefully handles an HTTP 401 Unauthorized error.
     */
    public function testImmutableHandles401Unauthorized()
    {
        $errorBody = json_encode((object) [
            'odata.error' => (object) [
                'code'    => 'Authentication_ExpiredToken',
                'message' => (object) [
                    'value' => 'Your access token has expired.',
                ],
            ],
        ]);

        $azure = $this->buildAzureWithMockClient([
            new Response(401, ['Content-Type' => 'application/json'], $errorBody),
        ]);

        $users  = new Users($azure);
        $result = $users->immutable('some-id');

        $this->assertEquals(401, $result->code);
        $this->assertEquals('Unauthorized', $result->reason);
    }

    /**
     * Test that immutable() gracefully handles an HTTP 400 Bad Request error.
     */
    public function testImmutableHandles400BadRequest()
    {
        $errorBody = json_encode((object) [
            'odata.error' => (object) [
                'code'    => 'Request_BadRequest',
                'message' => (object) [
                    'value' => 'Invalid filter clause.',
                ],
            ],
        ]);

        $azure = $this->buildAzureWithMockClient([
            new Response(400, ['Content-Type' => 'application/json'], $errorBody),
        ]);

        $users  = new Users($azure);
        $result = $users->immutable('malformed<<id');

        $this->assertEquals(400, $result->code);
        $this->assertEquals('Bad Request', $result->reason);
    }

    /**
     * Test that immutable() gracefully handles an HTTP 500 Internal Server Error.
     */
    public function testImmutableHandles500ServerError()
    {
        $errorBody = json_encode((object) [
            'odata.error' => (object) [
                'code'    => 'Service_InternalServerError',
                'message' => (object) [
                    'value' => 'An internal server error occurred.',
                ],
            ],
        ]);

        $azure = $this->buildAzureWithMockClient([
            new Response(500, ['Content-Type' => 'application/json'], $errorBody),
        ]);

        $users  = new Users($azure);
        $result = $users->immutable('some-id');

        $this->assertEquals(500, $result->code);
        $this->assertEquals('Internal Server Error', $result->reason);
    }
}
