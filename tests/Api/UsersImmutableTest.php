<?php

namespace Azure\Tests\Api;

use Azure\Azure;
use Azure\Api\Users;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class UsersImmutableTest extends TestCase
{
    /**
     * Test that immutable() fetches a user by Immutable ID and returns
     * the correct user information.
     */
    public function testImmutableReturnsUserByImmutableId()
    {
        $immutableId = 'abc123-immutable-id';

        $expectedUser = (object)[
            'objectId'        => 'aaaabbbb-1111-2222-3333-ccccddddeeee',
            'immutableId'     => $immutableId,
            'displayName'     => 'Jane Doe',
            'userPrincipalName' => 'jane.doe@example.com',
            'mail'            => 'jane.doe@example.com',
        ];

        $responseBody = json_encode([
            'value' => [$expectedUser],
        ]);

        // Set up a mock Guzzle handler that returns a canned 200 response
        $mock = new MockHandler([
            // First request: token retrieval
            new Response(200, [], json_encode([
                'token_type'   => 'Bearer',
                'access_token' => 'fake-access-token',
            ])),
            // Second request: the actual users?$filter=... call
            new Response(200, [], $responseBody),
        ]);

        $historyContainer = [];
        $history = Middleware::history($historyContainer);

        $stack = HandlerStack::create($mock);
        $stack->push($history);

        $client = new Client(['handler' => $stack]);

        // Create Azure instance and inject the mock client
        $azure = new Azure('fake-client-id', 'fake-client-secret', 'fake-tenant.onmicrosoft.com');
        $azure->client = $client;

        $users = new Users($azure);
        $result = $users->immutable($immutableId);

        // Verify the response structure
        $this->assertEquals(200, $result->code);
        $this->assertEquals('OK', $result->reason);

        // Verify the returned user data
        $this->assertCount(1, $result->response->value);

        $user = $result->response->value[0];
        $this->assertEquals($immutableId, $user->immutableId);
        $this->assertEquals('Jane Doe', $user->displayName);
        $this->assertEquals('jane.doe@example.com', $user->userPrincipalName);
        $this->assertEquals('aaaabbbb-1111-2222-3333-ccccddddeeee', $user->objectId);

        // Verify the request was made with the correct $filter query parameter
        $this->assertCount(2, $historyContainer);
        $apiRequest = $historyContainer[1]['request'];
        $uri = (string) $apiRequest->getUri();

        $this->assertStringContainsString('/users', $uri);
        $this->assertStringContainsString('$filter=', $uri);
        $this->assertStringContainsString("immutableId", $uri);
        $this->assertStringContainsString($immutableId, $uri);
    }

    /**
     * Test that immutable() returns an empty result set when no user
     * matches the given Immutable ID.
     */
    public function testImmutableReturnsEmptyWhenUserNotFound()
    {
        $responseBody = json_encode([
            'value' => [],
        ]);

        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'token_type'   => 'Bearer',
                'access_token' => 'fake-access-token',
            ])),
            new Response(200, [], $responseBody),
        ]);

        $stack = HandlerStack::create($mock);
        $client = new Client(['handler' => $stack]);

        $azure = new Azure('fake-client-id', 'fake-client-secret', 'fake-tenant.onmicrosoft.com');
        $azure->client = $client;

        $users = new Users($azure);
        $result = $users->immutable('nonexistent-immutable-id');

        $this->assertEquals(200, $result->code);
        $this->assertCount(0, $result->response->value);
    }

    /**
     * Test that immutable() correctly propagates an error response
     * from the API.
     */
    public function testImmutableHandlesApiError()
    {
        $errorBody = json_encode([
            'odata.error' => [
                'code'    => 'Request_BadRequest',
                'message' => [
                    'value' => 'Invalid filter clause',
                ],
            ],
        ]);

        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'token_type'   => 'Bearer',
                'access_token' => 'fake-access-token',
            ])),
            new Response(400, [], $errorBody),
        ]);

        $stack = HandlerStack::create($mock);
        $client = new Client(['handler' => $stack]);

        $azure = new Azure('fake-client-id', 'fake-client-secret', 'fake-tenant.onmicrosoft.com');
        $azure->client = $client;

        $users = new Users($azure);
        $result = $users->immutable('bad-id');

        $this->assertEquals(400, $result->code);
        $this->assertEquals('Bad Request', $result->reason);
    }
}
