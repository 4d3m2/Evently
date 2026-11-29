<?php

namespace App\Tests\Integration\Command;

use App\Entity\User;
use App\Tests\DatabaseTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class CreateAdminCommandTest extends DatabaseTestCase
{
    private const PASSWORD = 'correct-horse-battery-staple';

    public function testCreatesAnAdministratorWithAHashedPassword(): void
    {
        $tester = $this->runCommand(['email' => 'Admin@Example.com', 'full-name' => 'Site Admin'], [self::PASSWORD, self::PASSWORD]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        $admin = $this->findUser('admin@example.com');
        self::assertContains('ROLE_ADMIN', $admin->getRoles());
        self::assertNotSame(self::PASSWORD, $admin->getPassword());
    }

    public function testMismatchedPasswordConfirmationCreatesNothing(): void
    {
        $tester = $this->runCommand(['email' => 'admin@example.com', 'full-name' => 'Site Admin'], [self::PASSWORD, 'another-long-password-1']);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertNull($this->entityManager->getRepository(User::class)->findOneBy(['email' => 'admin@example.com']));
    }

    public function testRefusesToRunWithoutAnInteractiveTerminal(): void
    {
        $tester = $this->runCommand(['email' => 'admin@example.com', 'full-name' => 'Site Admin'], [], ['interactive' => false]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('interactively', $tester->getDisplay());
        self::assertNull($this->entityManager->getRepository(User::class)->findOneBy(['email' => 'admin@example.com']));
    }

    public function testRefusesAnEmailThatIsAlreadyRegistered(): void
    {
        $existing = (new User())->setEmail('admin@example.com')->setFullName('Existing')->setPassword('not-a-real-hash');
        $this->entityManager->persist($existing);
        $this->entityManager->flush();

        $tester = $this->runCommand(['email' => 'admin@example.com', 'full-name' => 'Site Admin'], [self::PASSWORD, self::PASSWORD]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertSame(1, $this->entityManager->getRepository(User::class)->count(['email' => 'admin@example.com']));
    }

    /**
     * @param array<string, string> $arguments
     * @param list<string>          $inputs    answers to the interactive questions, in order
     * @param array<string, mixed>  $options
     */
    private function runCommand(array $arguments, array $inputs = [], array $options = []): CommandTester
    {
        self::assertNotNull(self::$kernel);
        $application = new Application(self::$kernel);
        $tester = new CommandTester($application->find('app:create-admin'));
        $tester->setInputs($inputs);
        $tester->execute($arguments, $options);

        return $tester;
    }

    private function findUser(string $email): User
    {
        $user = $this->entityManager->getRepository(User::class)->findOneBy(['email' => $email]);
        self::assertInstanceOf(User::class, $user);

        return $user;
    }
}
