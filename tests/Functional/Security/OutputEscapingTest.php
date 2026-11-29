<?php

namespace App\Tests\Functional\Security;

use App\Tests\WebDatabaseTestCase;

class OutputEscapingTest extends WebDatabaseTestCase
{
    public function testStoredScriptTagInANameIsEscapedWhenRendered(): void
    {
        $payload = '<script>alert(1)</script>';
        $this->client->loginUser($this->createUser('xss@example.com', [], true, $payload));

        $this->client->request('GET', '/profile');
        $html = (string) $this->client->getResponse()->getContent();

        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString($payload, $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }
}
