<?php

namespace App\Tests;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Base class for functional tests (real HTTP requests through the whole stack)
 * that need users in the test database. Each test runs in a rolled-back transaction.
 */
abstract class WebDatabaseTestCase extends WebTestCase
{
    protected const PASSWORD = 'S3cure-Passw0rd!x';

    protected KernelBrowser $client;
    protected EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        parent::setUp();

        // A random client IP per test: login throttling counts attempts per IP, so tests
        // (and repeated test runs) must not share counters.
        $this->client = static::createClient($this->kernelOptions(), [
            'REMOTE_ADDR' => \sprintf('10.%d.%d.%d', random_int(0, 255), random_int(0, 255), random_int(1, 254)),
        ]);
        // Keep one kernel (and one database connection) for all requests of a test.
        // Otherwise the test transaction would be invisible to the application.
        $this->client->disableReboot();

        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $this->entityManager = $entityManager;
        $this->entityManager->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $connection = $this->entityManager->getConnection();
        if ($connection->isTransactionActive()) {
            $connection->rollBack();
        }

        parent::tearDown();
    }

    /**
     * @param list<string> $roles
     */
    protected function createUser(string $email, array $roles = [], bool $active = true, string $fullName = 'Test User'): User
    {
        $hasher = static::getContainer()->get('test.password_hasher');
        self::assertInstanceOf(UserPasswordHasherInterface::class, $hasher);

        $user = (new User())
            ->setEmail($email)
            ->setFullName($fullName)
            ->setRoles($roles)
            ->setActive($active);
        $user->setPassword($hasher->hashPassword($user, self::PASSWORD));

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    protected function loginAsAdmin(): User
    {
        $admin = $this->createUser('admin@example.com', ['ROLE_ADMIN']);
        $this->client->loginUser($admin);

        return $admin;
    }

    /** Fills in and submits the real login form (including its hidden CSRF token). */
    protected function submitLoginForm(string $email, string $password): void
    {
        $crawler = $this->client->request('GET', '/login');
        $form = $crawler->selectButton('Log in')->form([
            '_username' => $email,
            '_password' => $password,
        ]);
        $this->client->submit($form);
    }

    /** True if the current session can open a page that requires ROLE_USER. */
    protected function isAuthenticated(): bool
    {
        $this->client->request('GET', '/profile');

        return $this->client->getResponse()->isSuccessful();
    }

    /**
     * Options for the test kernel. A test class can override this, for example to run without
     * debug mode, as production does.
     *
     * @return array<string, mixed>
     */
    protected function kernelOptions(): array
    {
        return [];
    }
}
