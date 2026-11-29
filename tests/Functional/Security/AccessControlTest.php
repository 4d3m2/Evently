<?php

namespace App\Tests\Functional\Security;

use App\Tests\WebDatabaseTestCase;

class AccessControlTest extends WebDatabaseTestCase
{
    public function testAnonymousVisitorIsRedirectedToLoginFromProfile(): void
    {
        $this->client->request('GET', '/profile');

        self::assertResponseRedirects();
        self::assertStringEndsWith('/login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testAnonymousVisitorIsRedirectedToLoginFromAdmin(): void
    {
        $this->client->request('GET', '/admin');

        self::assertResponseRedirects();
        self::assertStringEndsWith('/login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testNormalUserIsForbiddenFromAdmin(): void
    {
        $this->client->loginUser($this->createUser('alice@example.com'));

        $this->client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminCanOpenTheAdminArea(): void
    {
        $this->client->loginUser($this->createUser('admin@example.com', ['ROLE_ADMIN']));

        $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
    }

    public function testLogoutWithoutCsrfTokenDoesNotEndTheSession(): void
    {
        $this->client->loginUser($this->createUser('alice@example.com'));

        $this->client->request('GET', '/logout');

        self::assertTrue($this->isAuthenticated());
    }

    public function testLogoutLinkWithItsCsrfTokenEndsTheSession(): void
    {
        $this->client->loginUser($this->createUser('alice@example.com'));
        $crawler = $this->client->request('GET', '/profile');

        $this->client->click($crawler->selectLink('Log out')->link());

        self::assertFalse($this->isAuthenticated());
    }
}
