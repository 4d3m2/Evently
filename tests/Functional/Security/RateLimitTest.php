<?php

namespace App\Tests\Functional\Security;

use App\Tests\WebDatabaseTestCase;

final class RateLimitTest extends WebDatabaseTestCase
{
    public function testTheEleventhRegistrationAttemptFromOneAddressIsRefused(): void
    {
        $this->useUpRegistrationAttempts();

        $this->client->request('POST', '/register');

        self::assertResponseStatusCodeSame(429);
        self::assertMatchesRegularExpression('/^[1-9]\d*$/', (string) $this->client->getResponse()->headers->get('Retry-After'));
    }

    public function testOpeningTheRegistrationFormIsNotCounted(): void
    {
        for ($attempt = 1; $attempt <= 15; ++$attempt) {
            $this->client->request('GET', '/register');
            self::assertResponseIsSuccessful();
        }

        $this->client->request('POST', '/register');

        self::assertResponseStatusCodeSame(200);
    }

    public function testAnotherAddressIsNotAffected(): void
    {
        $this->useUpRegistrationAttempts();
        $this->client->request('POST', '/register');
        self::assertResponseStatusCodeSame(429);

        $this->client->setServerParameter('REMOTE_ADDR', \sprintf('10.%d.%d.%d', random_int(0, 255), random_int(0, 255), random_int(1, 254)));
        $this->client->request('POST', '/register');

        self::assertNotSame(429, $this->client->getResponse()->getStatusCode());
    }

    public function testTheTwentyFirstReservationAttemptOfOneUserIsRefused(): void
    {
        $this->client->loginUser($this->createUser('alice@example.com'));
        $this->useUpReservationAttempts();

        $this->client->request('POST', '/events/999999/reserve');

        self::assertResponseStatusCodeSame(429);
        self::assertMatchesRegularExpression('/^[1-9]\d*$/', (string) $this->client->getResponse()->headers->get('Retry-After'));
    }

    public function testAnotherUserIsNotAffected(): void
    {
        $bob = $this->createUser('bob@example.com');
        $this->client->loginUser($this->createUser('alice@example.com'));
        $this->useUpReservationAttempts();
        $this->client->request('POST', '/events/999999/reserve');
        self::assertResponseStatusCodeSame(429);

        $this->client->loginUser($bob);
        $this->client->request('POST', '/events/999999/reserve');

        self::assertResponseStatusCodeSame(404);
    }

    /** An empty POST is a counted attempt: the form is not submitted, so the page simply renders again. */
    private function useUpRegistrationAttempts(): void
    {
        for ($attempt = 1; $attempt <= 10; ++$attempt) {
            $this->client->request('POST', '/register');
            self::assertNotSame(429, $this->client->getResponse()->getStatusCode(), 'Refused too early at attempt '.$attempt);
        }
    }

    /** The event does not exist: a counted attempt that ends in a plain 404. */
    private function useUpReservationAttempts(): void
    {
        for ($attempt = 1; $attempt <= 20; ++$attempt) {
            $this->client->request('POST', '/events/999999/reserve');
            self::assertResponseStatusCodeSame(404, 'Attempt '.$attempt);
        }
    }
}
