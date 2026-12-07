<?php

namespace App\Tests\Unit\Entity;

use App\Entity\User;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\User\InMemoryUser;

class UserTest extends TestCase
{
    public function testNewUserIsActiveAndCreatedInUtc(): void
    {
        $user = new User();

        self::assertTrue($user->isActive());
        self::assertSame('UTC', $user->getCreatedAt()->getTimezone()->getName());
    }

    public function testEveryUserHasRoleUserEvenWithNoStoredRoles(): void
    {
        $user = new User();

        self::assertSame(['ROLE_USER'], $user->getRoles());
    }

    public function testAdminRoleIsKeptAndRoleUserIsNotDuplicated(): void
    {
        $user = (new User())->setRoles(['ROLE_ADMIN', 'ROLE_USER']);

        self::assertSame(['ROLE_ADMIN', 'ROLE_USER'], $user->getRoles());
    }

    public function testEmailIsTrimmedAndLowercased(): void
    {
        $user = (new User())->setEmail('  Alice@Example.COM ');

        self::assertSame('alice@example.com', $user->getEmail());
    }

    public function testUserIdentifierIsTheEmail(): void
    {
        $user = (new User())->setEmail('alice@example.com');

        self::assertSame('alice@example.com', $user->getUserIdentifier());
    }

    public function testSerializationDoesNotLeakThePasswordHash(): void
    {
        $hash = '$2y$13$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ012';
        $user = (new User())->setEmail('alice@example.com')->setPassword($hash);

        $serialized = serialize($user);

        self::assertStringNotContainsString($hash, $serialized);
    }

    public function testASessionCopyOfTheUserIsEqualToTheReloadedUser(): void
    {
        $sessionCopy = unserialize(serialize($this->userWithPasswordHash('hash-one')));

        self::assertInstanceOf(User::class, $sessionCopy);
        self::assertTrue($sessionCopy->isEqualTo($this->userWithPasswordHash('hash-one')));
    }

    public function testASessionCopyIsNotEqualToADeactivatedAccount(): void
    {
        $sessionCopy = unserialize(serialize($this->userWithPasswordHash('hash-one')));

        self::assertInstanceOf(User::class, $sessionCopy);
        self::assertFalse($sessionCopy->isEqualTo($this->userWithPasswordHash('hash-one')->setActive(false)));
    }

    public function testASessionCopyIsNotEqualWhenThePasswordChanged(): void
    {
        $sessionCopy = unserialize(serialize($this->userWithPasswordHash('hash-one')));

        self::assertInstanceOf(User::class, $sessionCopy);
        self::assertFalse($sessionCopy->isEqualTo($this->userWithPasswordHash('hash-two')));
    }

    public function testASessionCopyIsNotEqualWhenTheRolesChanged(): void
    {
        $sessionCopy = unserialize(serialize($this->userWithPasswordHash('hash-one')->setRoles(['ROLE_ADMIN'])));

        self::assertInstanceOf(User::class, $sessionCopy);
        self::assertFalse($sessionCopy->isEqualTo($this->userWithPasswordHash('hash-one')));
    }

    public function testASessionCopyIsNotEqualToAnotherEmailAddress(): void
    {
        $sessionCopy = unserialize(serialize($this->userWithPasswordHash('hash-one')));

        self::assertInstanceOf(User::class, $sessionCopy);
        self::assertFalse($sessionCopy->isEqualTo($this->userWithPasswordHash('hash-one', 'bob@example.com')));
    }

    public function testAUserOfAnotherClassIsNeverEqual(): void
    {
        self::assertFalse($this->userWithPasswordHash('hash-one')->isEqualTo(new InMemoryUser('alice@example.com', null)));
    }

    private function userWithPasswordHash(string $hash, string $email = 'alice@example.com'): User
    {
        return (new User())->setEmail($email)->setFullName('Alice Martin')->setPassword($hash);
    }
}
