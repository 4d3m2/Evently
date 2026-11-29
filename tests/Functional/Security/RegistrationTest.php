<?php

namespace App\Tests\Functional\Security;

use App\Entity\User;
use App\Tests\WebDatabaseTestCase;
use Symfony\Component\DomCrawler\Crawler;

class RegistrationTest extends WebDatabaseTestCase
{
    private const VALID_PASSWORD = 'correct-horse-battery-staple';

    public function testRegistrationPageShowsTheFormWithACsrfToken(): void
    {
        $crawler = $this->client->request('GET', '/register');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('input[name="registration_form[_token]"]'));
    }

    public function testSuccessfulRegistrationCreatesAnOrdinaryUserWithAHashedPassword(): void
    {
        $this->submitRegistration();

        self::assertResponseRedirects();
        self::assertStringEndsWith('/login', (string) $this->client->getResponse()->headers->get('Location'));

        $user = $this->findUser('alice@example.com');
        self::assertNotSame(self::VALID_PASSWORD, $user->getPassword());
        self::assertSame(['ROLE_USER'], $user->getRoles());
        self::assertTrue($user->isActive());
    }

    public function testRegisteredUserCanLogInRightAway(): void
    {
        $this->submitRegistration();

        $this->submitLoginForm('alice@example.com', self::VALID_PASSWORD);

        self::assertTrue($this->isAuthenticated());
    }

    public function testEmailAlreadyInUseIsRejectedCaseInsensitively(): void
    {
        $this->createUser('alice@example.com');

        $this->submitRegistration(['registration_form[email]' => 'ALICE@example.com']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'already registered');
        self::assertSame(1, $this->countUsers('alice@example.com'));
    }

    public function testTooShortPasswordIsRejected(): void
    {
        $this->submitRegistration([
            'registration_form[plainPassword][first]' => 'short',
            'registration_form[plainPassword][second]' => 'short',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'at least 12 characters');
        self::assertSame(0, $this->countUsers('alice@example.com'));
    }

    public function testMismatchedPasswordsAreRejected(): void
    {
        $this->submitRegistration([
            'registration_form[plainPassword][second]' => 'a-completely-different-password',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'must match');
        self::assertSame(0, $this->countUsers('alice@example.com'));
    }

    public function testSubmissionWithoutCsrfTokenIsRejected(): void
    {
        $values = $this->validFormValues();
        unset($values['registration_form']['_token']);

        $this->client->request('POST', '/register', $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'CSRF token is invalid');
        self::assertSame(0, $this->countUsers('alice@example.com'));
    }

    public function testExtraFieldsCannotBeUsedToGrantRolesOrChangeStatus(): void
    {
        $values = $this->validFormValues();
        $values['registration_form']['roles'] = ['ROLE_ADMIN'];
        $values['registration_form']['isActive'] = '0';

        $this->client->request('POST', '/register', $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->countUsers('alice@example.com'));
    }

    /**
     * @param array<string, string> $overrides
     */
    private function submitRegistration(array $overrides = []): Crawler
    {
        $crawler = $this->client->request('GET', '/register');
        $form = $crawler->selectButton('Create account')->form(array_merge([
            'registration_form[fullName]' => 'Alice Martin',
            'registration_form[email]' => 'alice@example.com',
            'registration_form[plainPassword][first]' => self::VALID_PASSWORD,
            'registration_form[plainPassword][second]' => self::VALID_PASSWORD,
        ], $overrides));

        return $this->client->submit($form);
    }

    /**
     * The values a browser would send for a valid form, including the real CSRF token.
     *
     * @return array<mixed>
     */
    private function validFormValues(): array
    {
        $crawler = $this->client->request('GET', '/register');
        $form = $crawler->selectButton('Create account')->form([
            'registration_form[fullName]' => 'Alice Martin',
            'registration_form[email]' => 'alice@example.com',
            'registration_form[plainPassword][first]' => self::VALID_PASSWORD,
            'registration_form[plainPassword][second]' => self::VALID_PASSWORD,
        ]);

        return $form->getPhpValues();
    }

    private function findUser(string $email): User
    {
        $user = $this->entityManager->getRepository(User::class)->findOneBy(['email' => $email]);
        self::assertInstanceOf(User::class, $user);

        return $user;
    }

    private function countUsers(string $email): int
    {
        return $this->entityManager->getRepository(User::class)->count(['email' => $email]);
    }
}
