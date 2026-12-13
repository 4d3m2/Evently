<?php

namespace App\Tests\Integration\Repository;

use App\Entity\Reservation;
use App\Entity\TicketType;
use App\Repository\ReservationRepository;
use App\Tests\CatalogBuilder;
use App\Tests\DatabaseTestCase;

final class ReservationHistoryTest extends DatabaseTestCase
{
    public function testHistoryHoldsOnlyTheUsersOwnReservationsNewestFirstCancelledIncluded(): void
    {
        $alice = CatalogBuilder::user('alice@example.com');
        $bob = CatalogBuilder::user('bob@example.com');
        $ticketType = $this->persistCatalog($alice, $bob);

        $first = new Reservation($alice, $ticketType, 1);
        $this->entityManager->persist($first);
        $this->entityManager->flush();
        $second = new Reservation($alice, $ticketType, 2);
        $this->entityManager->persist($second);
        $this->entityManager->flush();
        $second->cancel();
        $this->entityManager->persist(new Reservation($bob, $ticketType, 3));
        $this->entityManager->flush();

        $found = $this->repository()->findForUser($alice);

        self::assertSame(
            [$second->getReference(), $first->getReference()],
            array_map(static fn (Reservation $reservation): string => $reservation->getReference(), $found),
        );
    }

    public function testCountsAreScopedToTheUser(): void
    {
        $alice = CatalogBuilder::user('alice@example.com');
        $bob = CatalogBuilder::user('bob@example.com');
        $carol = CatalogBuilder::user('carol@example.com');
        $ticketType = $this->persistCatalog($alice, $bob, $carol);
        $this->entityManager->persist(new Reservation($alice, $ticketType, 1));
        $this->entityManager->persist(new Reservation($alice, $ticketType, 1));
        $this->entityManager->persist(new Reservation($bob, $ticketType, 1));
        $this->entityManager->flush();

        self::assertSame(2, $this->repository()->countForUser($alice));
        self::assertSame(1, $this->repository()->countForUser($bob));
        self::assertSame(0, $this->repository()->countForUser($carol));
    }

    public function testAUserWithoutReservationsGetsAnEmptyList(): void
    {
        $alice = CatalogBuilder::user('alice@example.com');
        $this->persistCatalog($alice);

        self::assertSame([], $this->repository()->findForUser($alice));
    }

    private function persistCatalog(object ...$users): TicketType
    {
        $venue = CatalogBuilder::venue();
        $event = CatalogBuilder::event($venue);
        $ticketType = CatalogBuilder::ticketType($event);

        foreach ([...$users, $venue, $event, $ticketType] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();

        return $ticketType;
    }

    private function repository(): ReservationRepository
    {
        $repository = $this->entityManager->getRepository(Reservation::class);
        self::assertInstanceOf(ReservationRepository::class, $repository);

        return $repository;
    }
}
