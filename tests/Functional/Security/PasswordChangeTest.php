<?php

namespace App\Tests\Functional\Security;

use App\Entity\User;
use App\Tests\WebDatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class PasswordChangeTest extends WebDatabaseTestCase
{
    private const NEW_PASSWORD = 'A-brand-new-passphrase-42';

    public function testAnonymousVisitorsAreSentToTheLoginPage(): void
    {
        $this->client->request('GET', '/profile/password');
        self::assertResponseRedirects();
        self::assertStringEndsWith('/login', (string) $this->client->getResponse()->headers->get('Location'));

        $this->client->request('POST', '/profile/password');
        self::assertResponseRedirects();
        self::assertStringEndsWith('/login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testTheFormIsShownAndLinkedFromTheProfile(): void
    {
        $this->client->loginUser($this->createUser('alice@example.com'));

        $this->client->request('GET', '/profile');
        self::assertSelectorExists('main a[href="/profile/password"]');

        $this->client->request('GET', '/profile/password');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('button:contains("Change password")');
    }

    public function testChangingThePasswordStoresANewHashAndEndsTheSession(): void
    {
        $user = $this->createUser('alice@example.com');
        $id = (int) $user->getId();
        $oldHash = $user->getPassword();
        $this->client->loginUser($user);

        $this->submitTheForm(self::PASSWORD, self::NEW_PASSWORD, self::NEW_PASSWORD);

        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'password has been changed');
        $stored = $this->reload($id);
        self::assertNotSame($oldHash, $stored->getPassword());
        self::assertStringNotContainsString(self::NEW_PASSWORD, $stored->getPassword());
        self::assertFalse($this->isAuthenticated());
    }

    public function testTheNewPasswordLogsInAndTheOldOneDoesNot(): void
    {
        $this->client->loginUser($this->createUser('alice@example.com'));
        $this->submitTheForm(self::PASSWORD, self::NEW_PASSWORD, self::NEW_PASSWORD);

        $this->submitLoginForm('alice@example.com', self::PASSWORD);
        self::assertFalse($this->isAuthenticated());

        $this->submitLoginForm('alice@example.com', self::NEW_PASSWORD);
        self::assertTrue($this->isAuthenticated());
    }

    public function testAWrongCurrentPasswordChangesNothingAndKeepsTheSession(): void
    {
        $user = $this->createUser('alice@example.com');
        $id = (int) $user->getId();
        $oldHash = $user->getPassword();
        $this->client->loginUser($user);

        $this->submitTheForm('not-my-password-123', self::NEW_PASSWORD, self::NEW_PASSWORD);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'not correct');
        self::assertSame($oldHash, $this->reload($id)->getPassword());
        self::assertTrue($this->isAuthenticated());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidSubmissions(): iterable
    {
        $new = self::NEW_PASSWORD;

        yield 'new password too short' => [['currentPassword' => self::PASSWORD, 'newPassword' => ['first' => 'Short1!', 'second' => 'Short1!']]];
        yield 'new password equals the current one' => [['currentPassword' => self::PASSWORD, 'newPassword' => ['first' => self::PASSWORD, 'second' => self::PASSWORD]]];
        yield 'repeat does not match' => [['currentPassword' => self::PASSWORD, 'newPassword' => ['first' => $new, 'second' => $new.'x']]];
        yield 'new password empty' => [['currentPassword' => self::PASSWORD, 'newPassword' => ['first' => '', 'second' => '']]];
        yield 'current password empty' => [['currentPassword' => '', 'newPassword' => ['first' => $new, 'second' => $new]]];
        yield 'eleven characters, one short' => [['currentPassword' => self::PASSWORD, 'newPassword' => ['first' => 'Elevenchar1', 'second' => 'Elevenchar1']]];
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('invalidSubmissions')]
    public function testInvalidSubmissionsAreRefusedAndChangeNothing(array $payload): void
    {
        $user = $this->createUser('alice@example.com');
        $id = (int) $user->getId();
        $oldHash = $user->getPassword();
        $this->client->loginUser($user);

        $this->postPayload($payload);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($oldHash, $this->reload($id)->getPassword());
        self::assertTrue($this->isAuthenticated());
    }

    public function testAMissingCsrfTokenChangesNothing(): void
    {
        $user = $this->createUser('alice@example.com');
        $id = (int) $user->getId();
        $oldHash = $user->getPassword();
        $this->client->loginUser($user);

        $this->postPayload(self::validPayload(), false);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($oldHash, $this->reload($id)->getPassword());
    }

    public function testExtraFieldsAreRefusedEvenWithEverythingElseValid(): void
    {
        $user = $this->createUser('alice@example.com');
        $id = (int) $user->getId();
        $oldHash = $user->getPassword();
        $this->client->loginUser($user);

        $this->postPayload(self::validPayload() + ['roles' => ['ROLE_ADMIN']]);

        self::assertResponseStatusCodeSame(422);
        $stored = $this->reload($id);
        self::assertSame($oldHash, $stored->getPassword());
        self::assertSame(['ROLE_USER'], $stored->getRoles());
    }

    public function testAnArrayInsteadOfTextIsAFormErrorNotAServerError(): void
    {
        $this->client->loginUser($this->createUser('alice@example.com'));

        $this->postPayload(['currentPassword' => ['x'], 'newPassword' => ['first' => ['y'], 'second' => ['y']]]);

        self::assertResponseStatusCodeSame(422);
    }

    public function testTheSixthAttemptWithinTheWindowIsRefused(): void
    {
        $this->client->loginUser($this->createUser('alice@example.com'));

        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $this->client->request('POST', '/profile/password');
            self::assertNotSame(429, $this->client->getResponse()->getStatusCode(), 'Refused too early at attempt '.$attempt);
        }

        $this->client->request('POST', '/profile/password');

        self::assertResponseStatusCodeSame(429);
        self::assertMatchesRegularExpression('/^[1-9]\d*$/', (string) $this->client->getResponse()->headers->get('Retry-After'));
    }

    public function testOpeningTheFormIsNotCounted(): void
    {
        $this->client->loginUser($this->createUser('alice@example.com'));

        for ($attempt = 1; $attempt <= 10; ++$attempt) {
            $this->client->request('GET', '/profile/password');
            self::assertResponseIsSuccessful();
        }

        $this->client->request('POST', '/profile/password');
        self::assertNotSame(429, $this->client->getResponse()->getStatusCode());
    }

    /** The real flow: the form comes from the page, with its own CSRF token. */
    private function submitTheForm(string $current, string $first, string $second): void
    {
        $crawler = $this->client->request('GET', '/profile/password');
        $form = $crawler->selectButton('Change password')->form();
        $form->setValues([
            'password_change[currentPassword]' => $current,
            'password_change[newPassword][first]' => $first,
            'password_change[newPassword][second]' => $second,
        ]);
        $this->client->submit($form);
    }

    /**
     * A hand-made request, for values a browser form would not send.
     *
     * @param array<string, mixed> $payload
     */
    private function postPayload(array $payload, bool $withToken = true): void
    {
        if ($withToken) {
            $token = $this->client->request('GET', '/profile/password')
                ->filter('input[name="password_change[_token]"]')
                ->attr('value');
            self::assertIsString($token);
            $payload['_token'] = $token;
        }

        $this->client->request('POST', '/profile/password', ['password_change' => $payload]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function validPayload(): array
    {
        return ['currentPassword' => self::PASSWORD, 'newPassword' => ['first' => self::NEW_PASSWORD, 'second' => self::NEW_PASSWORD]];
    }

    private function reload(int $id): User
    {
        $this->entityManager->clear();
        $user = $this->entityManager->find(User::class, $id);
        self::assertInstanceOf(User::class, $user);

        return $user;
    }
}
