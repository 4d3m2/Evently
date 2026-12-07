<?php

namespace App\Tests\Functional\Security;

use App\Tests\WebDatabaseTestCase;

/**
 * How long does a login session stay valid after the account changes?
 *
 * Symfony stores the user in the session. On every request it reloads the user from the
 * database and compares it with the stored copy: if they differ, the session is dropped.
 */
class SessionInvalidationTest extends WebDatabaseTestCase
{
    public function testTheSessionOfAnUnchangedAccountKeepsWorking(): void
    {
        $this->client->loginUser($this->createUser('alice@example.com'));

        self::assertTrue($this->isAuthenticated());
        self::assertTrue($this->isAuthenticated());
    }

    public function testASessionStopsWorkingOnceTheAccountIsDeactivated(): void
    {
        $user = $this->createUser('alice@example.com');
        $this->client->loginUser($user);
        self::assertTrue($this->isAuthenticated(), 'The session must work before the account is deactivated.');

        $user->setActive(false);
        $this->entityManager->flush();

        self::assertFalse($this->isAuthenticated(), 'A deactivated account must lose its existing session.');
    }

    public function testASessionStopsWorkingOnceThePasswordIsChanged(): void
    {
        $user = $this->createUser('alice@example.com');
        $this->client->loginUser($user);
        self::assertTrue($this->isAuthenticated(), 'The session must work before the password changes.');

        $user->setPassword('a-different-password-hash');
        $this->entityManager->flush();

        self::assertFalse($this->isAuthenticated(), 'A password change must end existing sessions.');
    }

    public function testADemotedAdministratorLosesAdminAccessAtOnce(): void
    {
        $admin = $this->createUser('admin@example.com', ['ROLE_ADMIN']);
        $this->client->loginUser($admin);
        $this->client->request('GET', '/admin');
        self::assertResponseIsSuccessful();

        $admin->setRoles([]);
        $this->entityManager->flush();

        $this->client->request('GET', '/admin');
        self::assertFalse($this->client->getResponse()->isSuccessful(), 'A demoted administrator must not keep admin access.');
    }

    public function testAnUnrelatedChangeToTheAccountDoesNotEndTheSession(): void
    {
        $user = $this->createUser('alice@example.com');
        $this->client->loginUser($user);
        self::assertTrue($this->isAuthenticated());

        $user->setFullName('Alice Renamed');
        $this->entityManager->flush();

        self::assertTrue($this->isAuthenticated());
    }
}
