<?php

require_once __DIR__ . '/vendor/autoload.php';

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;

class UsersImmutableIdTest extends PHPUnit_Framework_TestCase
{
    /**
     * Test that the immutable() method returns the correct user
     * when looking up by Immutable ID.
     */
    public function testImmutableReturnsCorrectUser()
    {
        $immutableId = 'abc123-immutable-id';

        $expectedUser = [
            'objectId'          => 'user-object-id-1234',
            'displayName'       => 'Test User',
            'immutableId'       => $immutableId,
            'userPrincipalName' => 'testuser@example.com',
        ];

        // Mock API response containing the expected user
        $apiResponse = json_encode([
            'value' => [$expectedUser],
        ]);

        $mock = new MockHandler([
            // Auth token request
            new Response(200, [], json_encode([
                'token_type'   => 'Bearer',
                'access_token' => 'mock-access-token',
            ])),
            // GET users?$filter=immutableId eq '...'
            new Response(200, [], $apiResponse),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        // Create Azure instance and inject the mock Guzzle client
        $azure = new \Azure\Azure(
            'test-client-id',
            'test-client-secret',
            'test-tenant.onmicrosoft.com'
        );
        $azure->client = $client;

        // Call the immutable() method on the Users API
        $result = $azure->users()->immutable($immutableId);

        // Assert HTTP 200 response
        $this->assertEquals(200, $result->code);
        $this->assertEquals('OK', $result->reason);

        // Assert the response contains the correct user
        $this->assertNotEmpty($result->response->value);
        $this->assertCount(1, $result->response->value);

        $returnedUser = $result->response->value[0];
        $this->assertEquals($immutableId, $returnedUser->immutableId);
        $this->assertEquals('Test User', $returnedUser->displayName);
        $this->assertEquals('user-object-id-1234', $returnedUser->objectId);
        $this->assertEquals('testuser@example.com', $returnedUser->userPrincipalName);
    }
}
