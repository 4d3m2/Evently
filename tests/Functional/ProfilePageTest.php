<?php

namespace App\Tests\Functional;

use App\Entity\User;
use App\Tests\WebDatabaseTestCase;

class ProfilePageTest extends WebDatabaseTestCase
{
    public function testTheProfileShowsTheAccountDetailsAndAnEditableName(): void
    {
        $this->client->loginUser($this->createUser('alice@example.com', fullName: 'Alice Martin'));

        $crawler = $this->client->request('GET', '/profile');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'My profile');
        self::assertSelectorTextContains('main', 'alice@example.com');
        self::assertSelectorTextContains('main', 'Member since');
        self::assertSelectorTextContains('main', 'You have no reservations yet');
        self::assertSame('Alice Martin', $crawler->filter('input[name="profile[fullName]"]')->attr('value'));
        self::assertSelectorNotExists('input[name="profile[email]"]');
        self::assertSelectorNotExists('main a[href="/admin"]');
    }

    public function testAdministratorsSeeALinkToTheAdministrationOnTheirProfile(): void
    {
        $this->loginAsAdmin();

        $this->client->request('GET', '/profile');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('main a[href="/admin"]');
        self::assertSelectorTextContains('main', 'Administrator');
    }

    public function testAUserCanChangeTheirName(): void
    {
        $id = $this->loginAs('alice@example.com', 'Alice Martin');

        $crawler = $this->client->request('GET', '/profile');
        $this->client->submit($crawler->selectButton('Save changes')->form(['profile[fullName]' => 'Alice Renamed']));

        self::assertResponseRedirects('/profile');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'updated');
        self::assertSelectorTextContains('nav', 'Alice Renamed');
        self::assertSame('Alice Renamed', $this->reloadUser($id)->getFullName());
        self::assertTrue($this->isAuthenticated(), 'Changing the name must not end the session.');
    }

    public function testABlankNameIsRejectedAndTheSavedNameIsKeptEverywhere(): void
    {
        $id = $this->loginAs('alice@example.com', 'Alice Martin');

        $crawler = $this->client->request('GET', '/profile');
        $this->client->submit($crawler->selectButton('Save changes')->form(['profile[fullName]' => '']));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'should not be blank');
        // The page is rendered from the real account, not from the rejected input.
        self::assertSelectorTextContains('nav', 'Alice Martin');
        self::assertSame('Alice Martin', $this->reloadUser($id)->getFullName());
    }

    public function testANameThatIsTooLongIsRejected(): void
    {
        $id = $this->loginAs('alice@example.com', 'Alice Martin');

        $crawler = $this->client->request('GET', '/profile');
        $this->client->submit($crawler->selectButton('Save changes')->form(['profile[fullName]' => str_repeat('a', 101)]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'too long');
        self::assertSame('Alice Martin', $this->reloadUser($id)->getFullName());
    }

    public function testANameWithHtmlIsStoredAsTypedAndEscapedWhenShown(): void
    {
        $payload = '<script>alert(1)</script>';
        $id = $this->loginAs('alice@example.com', 'Alice Martin');

        $crawler = $this->client->request('GET', '/profile');
        $this->client->submit($crawler->selectButton('Save changes')->form(['profile[fullName]' => $payload]));
        $this->client->followRedirect();
        $html = (string) $this->client->getResponse()->getContent();

        self::assertSame($payload, $this->reloadUser($id)->getFullName(), 'Input is kept as typed: escaping is the job of the output.');
        self::assertStringNotContainsString($payload, $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function testASubmissionWithoutACsrfTokenIsRejected(): void
    {
        $id = $this->loginAs('alice@example.com', 'Alice Martin');
        $crawler = $this->client->request('GET', '/profile');
        $values = $crawler->selectButton('Save changes')->form()->getPhpValues();
        unset($values['profile']['_token']);
        $values['profile']['fullName'] = 'Mallory';

        $this->client->request('POST', '/profile', $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'CSRF token is invalid');
        self::assertSame('Alice Martin', $this->reloadUser($id)->getFullName());
    }

    public function testExtraFieldsCannotPromoteOrChangeTheAccount(): void
    {
        $id = $this->loginAs('alice@example.com', 'Alice Martin');
        $crawler = $this->client->request('GET', '/profile');
        $values = $crawler->selectButton('Save changes')->form()->getPhpValues();
        $values['profile']['fullName'] = 'Mallory';
        $values['profile']['roles'] = ['ROLE_ADMIN'];
        $values['profile']['email'] = 'evil@example.com';
        $values['profile']['isActive'] = '0';
        $values['profile']['password'] = 'hacked';

        $this->client->request('POST', '/profile', $values);

        self::assertResponseStatusCodeSame(422);
        $user = $this->reloadUser($id);
        self::assertSame('Alice Martin', $user->getFullName());
        self::assertSame('alice@example.com', $user->getEmail());
        self::assertSame(['ROLE_USER'], $user->getRoles());
        self::assertTrue($user->isActive());
        self::assertNotSame('hacked', $user->getPassword());
    }

    public function testTheProfileRouteRejectsOtherMethods(): void
    {
        $this->loginAs('alice@example.com', 'Alice Martin');

        $this->client->request('PUT', '/profile');

        self::assertResponseStatusCodeSame(405);
    }

    public function testLoggedInUsersAreSentHomeFromTheLoginAndRegistrationPages(): void
    {
        $this->loginAs('alice@example.com', 'Alice Martin');

        $this->client->request('GET', '/login');
        self::assertResponseRedirects('/');

        $this->client->request('GET', '/register');
        self::assertResponseRedirects('/');
    }

    private function loginAs(string $email, string $fullName): int
    {
        $user = $this->createUser($email, fullName: $fullName);
        $this->client->loginUser($user);
        $id = $user->getId();
        self::assertNotNull($id);

        return $id;
    }

    private function reloadUser(int $id): User
    {
        $this->entityManager->clear();
        $user = $this->entityManager->find(User::class, $id);
        self::assertInstanceOf(User::class, $user);

        return $user;
    }
}
