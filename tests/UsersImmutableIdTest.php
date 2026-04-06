<?php

use Azure\Azure;
use Azure\Api\Users;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Middleware;

class UsersImmutableIdTest extends \PHPUnit\Framework\TestCase
{
    /**
     * Test that the immutable() method sends a GET request with the correct
     * $filter query parameter and returns the matching user.
     */
    public function testImmutableReturnsCorrectUser()
    {
        $immutableId = 'abc123-immutable-id';

        $expectedUser = (object)[
            'objectId'    => 'aaaa-bbbb-cccc-dddd',
            'displayName' => 'Jane Doe',
            'immutableId' => $immutableId,
            'mail'        => 'jane.doe@example.com',
        ];

        $apiResponseBody = json_encode([
            'value' => [$expectedUser],
        ]);

        // Set up a mock Guzzle handler that returns a canned 200 response
        $history = [];
        $mock = new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], $apiResponseBody),
        ]);
        $handlerStack = HandlerStack::create($mock);
        $handlerStack->push(Middleware::history($history));

        $mockClient = new Client(['handler' => $handlerStack]);

        // Build the Azure instance and swap in the mock client
        $azure = new Azure('fake-client-id', 'fake-client-secret', 'fake-tenant');
        $azure->client = $mockClient;
        // Pre-set the auth token so the SDK does not attempt a real OAuth call
        $azure->authToken = 'Bearer fake-token';

        $users = new Users($azure);
        $result = $users->immutable($immutableId);

        // The response wrapper should indicate HTTP 200
        $this->assertEquals(200, $result->code);
        $this->assertEquals('OK', $result->reason);

        // The decoded response body should contain the expected user
        $this->assertCount(1, $result->response->value);

        $returnedUser = $result->response->value[0];
        $this->assertEquals($expectedUser->objectId, $returnedUser->objectId);
        $this->assertEquals($expectedUser->displayName, $returnedUser->displayName);
        $this->assertEquals($immutableId, $returnedUser->immutableId);

        // Verify the outgoing request used the correct filter
        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertEquals('GET', $request->getMethod());

        $requestUri = urldecode((string) $request->getUri());
        $this->assertStringContainsString("immutableId eq '{$immutableId}'", $requestUri);
        $this->assertStringContainsString('users', $requestUri);
    }

    /**
     * Test that immutable() returns an empty value array when no user matches.
     */
    public function testImmutableReturnsEmptyWhenNoMatch()
    {
        $apiResponseBody = json_encode([
            'value' => [],
        ]);

        $mock = new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], $apiResponseBody),
        ]);
        $handlerStack = HandlerStack::create($mock);
        $mockClient = new Client(['handler' => $handlerStack]);

        $azure = new Azure('fake-client-id', 'fake-client-secret', 'fake-tenant');
        $azure->client = $mockClient;
        $azure->authToken = 'Bearer fake-token';

        $users = new Users($azure);
        $result = $users->immutable('nonexistent-immutable-id');

        $this->assertEquals(200, $result->code);
        $this->assertCount(0, $result->response->value);
    }

    /**
     * Test that immutable() correctly propagates an error response.
     */
    public function testImmutablePropagatesErrorResponse()
    {
        $errorBody = json_encode([
            'odata.error' => [
                'code'    => 'Request_BadRequest',
                'message' => ['value' => 'Invalid filter clause'],
            ],
        ]);

        $mock = new MockHandler([
            new Response(400, ['Content-Type' => 'application/json'], $errorBody),
        ]);
        $handlerStack = HandlerStack::create($mock);
        $mockClient = new Client(['handler' => $handlerStack]);

        $azure = new Azure('fake-client-id', 'fake-client-secret', 'fake-tenant');
        $azure->client = $mockClient;
        $azure->authToken = 'Bearer fake-token';

        $users = new Users($azure);
        $result = $users->immutable('bad-id');

        $this->assertEquals(400, $result->code);
        $this->assertEquals('Bad Request', $result->reason);
    }
}
