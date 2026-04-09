<?php

namespace Azure\Tests\Api;

use Azure\Azure;
use Azure\Api\Users;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

class UsersImmutableIdTest extends TestCase
{
    /**
     * Test that looking up a user by Immutable ID returns the correct user information
     */
    public function testImmutableReturnsCorrectUser()
    {
        $immutableId = 'abc123-immutable-id-456';

        $expectedUser = (object)[
            'objectId'          => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
            'immutableId'       => $immutableId,
            'displayName'       => 'Jane Doe',
            'userPrincipalName' => 'jane.doe@example.com',
            'mail'              => 'jane.doe@example.com',
        ];

        $responseBody = json_encode([
            'value' => [$expectedUser],
        ]);

        $mockResponse = new Response(200, ['Content-Type' => 'application/json'], $responseBody);

        $mockClient = $this->createMock(Client::class);

        $mockClient->method('request')
            ->willReturn($mockResponse);

        $azure = new Azure('test-client-id', 'test-client-secret', 'test-tenant.onmicrosoft.com');
        $azure->client = $mockClient;
        $azure->authToken = 'Bearer mock-token';

        $users = new Users($azure);
        $result = $users->immutable($immutableId);

        $this->assertEquals(200, $result->code);
        $this->assertEquals('OK', $result->reason);
        $this->assertNotNull($result->response);
        $this->assertCount(1, $result->response->value);

        $returnedUser = $result->response->value[0];
        $this->assertEquals($immutableId, $returnedUser->immutableId);
        $this->assertEquals('Jane Doe', $returnedUser->displayName);
        $this->assertEquals('jane.doe@example.com', $returnedUser->userPrincipalName);
        $this->assertEquals('aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee', $returnedUser->objectId);
    }

    /**
     * Test that the immutable method passes the correct filter query parameter
     */
    public function testImmutableUsesCorrectFilterQuery()
    {
        $immutableId = 'xyz789-immutable-id-012';

        $responseBody = json_encode([
            'value' => [],
        ]);

        $mockResponse = new Response(200, ['Content-Type' => 'application/json'], $responseBody);

        $azure = new Azure('test-client-id', 'test-client-secret', 'test-tenant.onmicrosoft.com');
        $azure->authToken = 'Bearer mock-token';

        $expectedUrl = $azure->_buildUrl("", "users", ['$filter' => "immutableId eq '{$immutableId}'"]);

        $mockClient = $this->createMock(Client::class);

        $mockClient->expects($this->once())
            ->method('request')
            ->with(
                $this->equalTo('GET'),
                $this->equalTo($expectedUrl),
                $this->arrayHasKey('headers')
            )
            ->willReturn($mockResponse);

        $azure->client = $mockClient;

        $users = new Users($azure);
        $result = $users->immutable($immutableId);

        $this->assertEquals(200, $result->code);
    }

    /**
     * Test that looking up a non-existent Immutable ID returns an empty result set
     */
    public function testImmutableReturnsEmptyForUnknownId()
    {
        $immutableId = 'nonexistent-immutable-id';

        $responseBody = json_encode([
            'value' => [],
        ]);

        $mockResponse = new Response(200, ['Content-Type' => 'application/json'], $responseBody);

        $mockClient = $this->createMock(Client::class);

        $mockClient->method('request')
            ->willReturn($mockResponse);

        $azure = new Azure('test-client-id', 'test-client-secret', 'test-tenant.onmicrosoft.com');
        $azure->client = $mockClient;
        $azure->authToken = 'Bearer mock-token';

        $users = new Users($azure);
        $result = $users->immutable($immutableId);

        $this->assertEquals(200, $result->code);
        $this->assertCount(0, $result->response->value);
    }
}
