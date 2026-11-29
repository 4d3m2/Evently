<?php

namespace App\Tests\Functional\Security;

use App\Tests\WebDatabaseTestCase;

class LoginTest extends WebDatabaseTestCase
{
    public function testLoginPageContainsACsrfToken(): void
    {
        $crawler = $this->client->request('GET', '/login');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('input[name="_csrf_token"]'));
        self::assertNotEmpty($crawler->filter('input[name="_csrf_token"]')->attr('value'));
    }

    public function testValidCredentialsLogTheUserIn(): void
    {
        $this->createUser('alice@example.com');

        $this->submitLoginForm('alice@example.com', self::PASSWORD);

        self::assertResponseRedirects();
        self::assertTrue($this->isAuthenticated());
    }

    public function testWrongPasswordShowsAGenericErrorAndDoesNotLogIn(): void
    {
        $this->createUser('alice@example.com');

        $this->submitLoginForm('alice@example.com', 'wrong-password');
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'Invalid credentials.');
        self::assertFalse($this->isAuthenticated());
    }

    public function testUnknownEmailAndWrongPasswordGiveTheSameMessage(): void
    {
        $this->createUser('alice@example.com');

        $this->submitLoginForm('alice@example.com', 'wrong-password');
        $wrongPasswordMessage = $this->client->followRedirect()->filter('[role="alert"]')->text();

        $this->submitLoginForm('nobody@example.com', 'wrong-password');
        $unknownEmailMessage = $this->client->followRedirect()->filter('[role="alert"]')->text();

        self::assertSame($wrongPasswordMessage, $unknownEmailMessage);
    }

    public function testLoginWithoutCsrfTokenIsRejected(): void
    {
        $this->createUser('alice@example.com');

        // Correct credentials, but sent without the token (what a forged cross-site form would do).
        $this->client->request('POST', '/login', [
            '_username' => 'alice@example.com',
            '_password' => self::PASSWORD,
        ]);
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'Invalid CSRF token.');
        self::assertFalse($this->isAuthenticated());
    }

    public function testDisabledAccountCannotLogInEvenWithTheRightPassword(): void
    {
        $this->createUser('bob@example.com', [], false);

        $this->submitLoginForm('bob@example.com', self::PASSWORD);
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'disabled');
        self::assertFalse($this->isAuthenticated());
    }

    public function testRepeatedFailedLoginsAreThrottled(): void
    {
        $this->createUser('alice@example.com');

        $messages = [];
        $throttledAtAttempt = null;
        for ($attempt = 1; $attempt <= 8; ++$attempt) {
            $this->submitLoginForm('alice@example.com', 'wrong-password');
            $message = $this->client->followRedirect()->filter('[role="alert"]')->text('(no alert shown)');
            $messages[] = "#{$attempt}: {$message}";

            if (str_contains($message, 'Too many failed login attempts')) {
                $throttledAtAttempt = $attempt;
                break;
            }
        }

        self::assertNotNull($throttledAtAttempt, "The login was never throttled. Messages seen:\n".implode("\n", $messages));
        self::assertGreaterThan(1, $throttledAtAttempt, 'The very first attempt must not be throttled.');

        // While throttled, even the correct password is refused.
        $this->submitLoginForm('alice@example.com', self::PASSWORD);
        $this->client->followRedirect();
        self::assertFalse($this->isAuthenticated());
    }
}
