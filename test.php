<?php

require_once __DIR__ . '/vendor/autoload.php';

use Azure\Azure;
use Azure\Api\Users;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;

class UsersImmutableIdTest extends PHPUnit_Framework_TestCase
{
    /**
     * Test that the immutable() method fetches a user by Immutable ID
     * and returns the correct user data.
     */
    public function testImmutableIdReturnsCorrectUser()
    {
        $immutableId = 'abc123-immutable-id';

        $expectedUser = (object)[
            'objectId'       => 'aaaabbbb-1111-2222-3333-ccccddddeeee',
            'immutableId'    => $immutableId,
            'displayName'    => 'Test User',
            'userPrincipalName' => 'testuser@example.onmicrosoft.com',
            'mail'           => 'testuser@example.com',
        ];

        $responseBody = json_encode([
            'value' => [$expectedUser],
        ]);

        // Create a mock Guzzle handler that returns a canned 200 response
        $mock = new MockHandler([
            // First request: auth token fetch
            new Response(200, [], json_encode([
                'token_type'   => 'Bearer',
                'access_token' => 'mock-access-token',
            ])),
            // Second request: the actual immutableId lookup
            new Response(200, [], $responseBody),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $mockClient   = new Client(['handler' => $handlerStack]);

        // Build the Azure instance and swap in the mock HTTP client
        $azure = new Azure('fake-client-id', 'fake-client-secret', 'fake-tenant');
        $azure->client = $mockClient;

        // Call the immutable() method under test
        $result = $azure->users()->immutable($immutableId);

        // Verify response status
        $this->assertEquals(200, $result->code);
        $this->assertEquals('OK', $result->reason);

        // Verify the returned user data
        $users = $result->response->value;
        $this->assertCount(1, $users);

        $user = $users[0];
        $this->assertEquals($immutableId, $user->immutableId);
        $this->assertEquals('aaaabbbb-1111-2222-3333-ccccddddeeee', $user->objectId);
        $this->assertEquals('Test User', $user->displayName);
        $this->assertEquals('testuser@example.onmicrosoft.com', $user->userPrincipalName);
        $this->assertEquals('testuser@example.com', $user->mail);
    }

    /**
     * Test that immutable() builds the correct $filter query parameter
     * so that Azure AD receives "immutableId eq '<id>'".
     */
    public function testImmutableIdSendsCorrectFilterQuery()
    {
        $immutableId = 'xyz789-immutable-id';

        $history = [];

        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'token_type'   => 'Bearer',
                'access_token' => 'mock-access-token',
            ])),
            new Response(200, [], json_encode(['value' => []])),
        ]);

        $handlerStack = HandlerStack::create($mock);

        // Add history middleware to capture the outgoing request
        $historyMiddleware = GuzzleHttp\Middleware::history($history);
        $handlerStack->push($historyMiddleware);

        $mockClient = new Client(['handler' => $handlerStack]);

        $azure = new Azure('fake-client-id', 'fake-client-secret', 'fake-tenant');
        $azure->client = $mockClient;

        $azure->users()->immutable($immutableId);

        // The second request (index 1) is the immutableId lookup
        $this->assertCount(2, $history);
        $request = $history[1]['request'];

        $query = urldecode($request->getUri()->getQuery());
        $this->assertContains("\$filter=immutableId eq '{$immutableId}'", $query);
    }
}
