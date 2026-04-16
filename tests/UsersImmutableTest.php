<?php

use Azure\Azure;
use Azure\Api\Users;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Middleware;

class UsersImmutableTest extends PHPUnit_Framework_TestCase
{
    /**
     * Test that the immutable() method calls the correct endpoint
     * with the proper $filter query string and returns the expected user.
     */
    public function testImmutableReturnsCorrectUser()
    {
        $knownImmutableId = 'abc123-immutable-id-456';

        $expectedUser = (object)[
            'odata.metadata' => 'https://graph.windows.net/test-tenant.onmicrosoft.com/$metadata#directoryObjects/Microsoft.DirectoryServices.User',
            'value' => [
                (object)[
                    'objectId'       => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
                    'immutableId'    => $knownImmutableId,
                    'displayName'    => 'Test User',
                    'userPrincipalName' => 'testuser@test-tenant.onmicrosoft.com',
                    'mail'           => 'testuser@test-tenant.onmicrosoft.com',
                ]
            ]
        ];

        // Track the requests made by Guzzle
        $history = [];
        $historyMiddleware = Middleware::history($history);

        // Set up the mock handler with a canned response
        $mock = new MockHandler([
            // Auth token response
            new Response(200, [], json_encode((object)[
                'token_type'   => 'Bearer',
                'access_token' => 'fake-access-token'
            ])),
            // Users filter response
            new Response(200, [], json_encode($expectedUser)),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $handlerStack->push($historyMiddleware);

        $mockClient = new Client(['handler' => $handlerStack]);

        // Create the Azure instance and inject the mock client
        $azure = new Azure('fake-client-id', 'fake-client-secret', 'test-tenant.onmicrosoft.com');
        $azure->client = $mockClient;

        // Call the immutable() method
        $users = new Users($azure);
        $result = $users->immutable($knownImmutableId);

        // Verify the response status code
        $this->assertEquals(200, $result->code);

        // Verify the response contains the expected user data
        $this->assertNotNull($result->response);
        $this->assertCount(1, $result->response->value);
        $this->assertEquals($knownImmutableId, $result->response->value[0]->immutableId);
        $this->assertEquals('Test User', $result->response->value[0]->displayName);
        $this->assertEquals(
            'testuser@test-tenant.onmicrosoft.com',
            $result->response->value[0]->userPrincipalName
        );

        // Verify the correct API request was made (second request, after auth)
        $this->assertCount(2, $history);
        $apiRequest = $history[1]['request'];

        $this->assertEquals('GET', $apiRequest->getMethod());

        // Verify the URL contains the users endpoint and the immutableId filter
        $requestUri = (string) $apiRequest->getUri();
        $this->assertContains('/users', $requestUri);
        $this->assertContains('$filter=', $requestUri);
        $this->assertContains('immutableId', $requestUri);
        $this->assertContains($knownImmutableId, $requestUri);

        // Verify the Authorization header is present
        $this->assertEquals(
            'Bearer fake-access-token',
            $apiRequest->getHeaderLine('Authorization')
        );
    }
}
