<?php

namespace App\Tests\Integration\Security;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class PasswordHashingTest extends KernelTestCase
{
    private const PLAIN = 'S3cure-Passw0rd!x';

    public function testPasswordIsStoredAsAHashThatVerifiesOnlyTheRightPassword(): void
    {
        $hasher = $this->getHasher();
        $user = new User();

        $hash = $hasher->hashPassword($user, self::PLAIN);
        $user->setPassword($hash);

        self::assertNotSame(self::PLAIN, $hash);
        self::assertStringNotContainsString(self::PLAIN, $hash);
        self::assertTrue($hasher->isPasswordValid($user, self::PLAIN));
        self::assertFalse($hasher->isPasswordValid($user, 'wrong-password'));
    }

    public function testTheSamePasswordProducesDifferentHashesBecauseOfTheSalt(): void
    {
        $hasher = $this->getHasher();
        $user = new User();

        self::assertNotSame(
            $hasher->hashPassword($user, self::PLAIN),
            $hasher->hashPassword($user, self::PLAIN),
        );
    }

    private function getHasher(): UserPasswordHasherInterface
    {
        self::bootKernel();
        $hasher = self::getContainer()->get('test.password_hasher');
        self::assertInstanceOf(UserPasswordHasherInterface::class, $hasher);

        return $hasher;
    }
}
