<?php

namespace Azure\Tests\Api;

use Azure\Api\Users;
use Azure\Azure;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class UsersTest extends TestCase
{
    /**
     * Test that immutable() fetches a user by Immutable ID
     * and returns the expected user object.
     */
    public function testImmutableFetchesUserByImmutableId()
    {
        $immutableId = 'abc123-immutable-id';

        $expectedUser = [
            'objectId'          => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
            'immutableId'       => $immutableId,
            'displayName'       => 'Test User',
            'userPrincipalName' => 'testuser@example.com',
        ];

        $responseBody = json_encode([
            'value' => [$expectedUser],
        ]);

        $mockResponse = new Response(200, [], $responseBody);

        $mockClient = $this->createMock(Client::class);
        $mockClient->expects($this->once())
            ->method('request')
            ->with(
                $this->equalTo('GET'),
                $this->callback(function ($url) use ($immutableId) {
                    return strpos($url, 'users') !== false
                        && strpos($url, '$filter') !== false
                        && strpos($url, "immutableId eq '{$immutableId}'") !== false;
                }),
                $this->callback(function ($options) {
                    return isset($options['headers']['Authorization']);
                })
            )
            ->willReturn($mockResponse);

        $azure = new Azure('test-client-id', 'test-client-secret', 'test-tenant');
        $azure->client = $mockClient;
        $azure->authToken = 'Bearer mock-token';

        $users = new Users($azure);
        $result = $users->immutable($immutableId);

        // Assert the response structure
        $this->assertEquals(200, $result->code);
        $this->assertEquals('OK', $result->reason);

        // Assert the returned user matches expectations
        $this->assertNotNull($result->response);
        $this->assertCount(1, $result->response->value);

        $user = $result->response->value[0];
        $this->assertEquals($immutableId, $user->immutableId);
        $this->assertEquals('Test User', $user->displayName);
        $this->assertEquals('testuser@example.com', $user->userPrincipalName);
    }
}
