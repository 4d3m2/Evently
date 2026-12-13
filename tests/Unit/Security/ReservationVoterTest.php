<?php

namespace App\Tests\Unit\Security;

use App\Entity\Reservation;
use App\Entity\User;
use App\Security\ReservationVoter;
use App\Tests\CatalogBuilder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class ReservationVoterTest extends TestCase
{
    public function testTheOwnerMayCancel(): void
    {
        $alice = self::savedUser('alice@example.com', 1);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($alice, self::reservationOf($alice)));
    }

    public function testAnotherUserMayNot(): void
    {
        $alice = self::savedUser('alice@example.com', 1);
        $bob = self::savedUser('bob@example.com', 2);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($bob, self::reservationOf($alice)));
    }

    public function testAnAnonymousTokenIsDenied(): void
    {
        $token = $this->createStub(TokenInterface::class);
        $token->method('getUser')->willReturn(null);

        $result = (new ReservationVoter())->vote($token, self::reservationOf(self::savedUser('alice@example.com', 1)), [ReservationVoter::CANCEL]);

        self::assertSame(VoterInterface::ACCESS_DENIED, $result);
    }

    public function testAUserWithoutAnIdIsDeniedEvenWhenTheObjectsMatch(): void
    {
        $unsaved = CatalogBuilder::user('ghost@example.com'); // id is null: fail closed

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($unsaved, self::reservationOf($unsaved)));
    }

    public function testAnUnknownAttributeAbstains(): void
    {
        $alice = self::savedUser('alice@example.com', 1);
        $token = new UsernamePasswordToken($alice, 'main', $alice->getRoles());

        $result = (new ReservationVoter())->vote($token, self::reservationOf($alice), ['SOMETHING_ELSE']);

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $result);
    }

    public function testAnotherKindOfSubjectAbstains(): void
    {
        $alice = self::savedUser('alice@example.com', 1);
        $token = new UsernamePasswordToken($alice, 'main', $alice->getRoles());

        $result = (new ReservationVoter())->vote($token, new \stdClass(), [ReservationVoter::CANCEL]);

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $result);
    }

    private function vote(User $user, Reservation $reservation): int
    {
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());

        return (new ReservationVoter())->vote($token, $reservation, [ReservationVoter::CANCEL]);
    }

    private static function savedUser(string $email, int $id): User
    {
        $user = CatalogBuilder::user($email);
        (new \ReflectionProperty(User::class, 'id'))->setValue($user, $id);

        return $user;
    }

    private static function reservationOf(User $owner): Reservation
    {
        return CatalogBuilder::reservation($owner, CatalogBuilder::ticketType(CatalogBuilder::event(CatalogBuilder::venue())));
    }
}
