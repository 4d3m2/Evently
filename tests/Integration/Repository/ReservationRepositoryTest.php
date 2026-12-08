<?php

namespace App\Tests\Integration\Repository;

use App\Entity\Event;
use App\Entity\Reservation;
use App\Entity\TicketType;
use App\Entity\User;
use App\Repository\ReservationRepository;
use App\Tests\CatalogBuilder;
use App\Tests\DatabaseTestCase;

class ReservationRepositoryTest extends DatabaseTestCase
{
    public function testConfirmedQuantitiesAreSummedPerTicketType(): void
    {
        [$event, $standard, $vip] = $this->createEventWithTwoTicketTypes();
        $buyer = $this->createBuyer();
        $this->reserve($buyer, $standard, 2);
        $this->reserve($buyer, $standard, 3);
        $this->reserve($buyer, $vip, 4);

        $taken = $this->repository()->confirmedQuantityByTicketType($event);

        self::assertSame(5, $taken[(int) $standard->getId()] ?? null);
        self::assertSame(4, $taken[(int) $vip->getId()] ?? null);
    }

    public function testCancelledReservationsDoNotCount(): void
    {
        [$event, $standard] = $this->createEventWithTwoTicketTypes();
        $buyer = $this->createBuyer();
        $this->reserve($buyer, $standard, 2);
        $cancelled = $this->reserve($buyer, $standard, 3);

        $cancelled->cancel();
        $this->entityManager->flush();

        self::assertSame(2, $this->repository()->confirmedQuantityByTicketType($event)[(int) $standard->getId()] ?? null);
    }

    public function testATicketTypeNobodyReservedIsAbsent(): void
    {
        [$event, $standard, $vip] = $this->createEventWithTwoTicketTypes();
        $this->reserve($this->createBuyer(), $standard, 1);

        $taken = $this->repository()->confirmedQuantityByTicketType($event);

        self::assertArrayNotHasKey((int) $vip->getId(), $taken);
    }

    public function testAnEventWithoutReservationsGivesAnEmptyResult(): void
    {
        [$event] = $this->createEventWithTwoTicketTypes();

        self::assertSame([], $this->repository()->confirmedQuantityByTicketType($event));
    }

    public function testReservationsOfAnotherEventAreIgnored(): void
    {
        [$event, $standard] = $this->createEventWithTwoTicketTypes();
        [, $otherStandard] = $this->createEventWithTwoTicketTypes();
        $buyer = $this->createBuyer();
        $this->reserve($buyer, $standard, 2);
        $this->reserve($buyer, $otherStandard, 7);

        $taken = $this->repository()->confirmedQuantityByTicketType($event);

        self::assertSame([(int) $standard->getId() => 2], $taken);
    }

    public function testCountForEventCountsConfirmedAndCancelledReservations(): void
    {
        [$event, $standard] = $this->createEventWithTwoTicketTypes();
        $buyer = $this->createBuyer();
        $this->reserve($buyer, $standard, 1);
        $this->reserve($buyer, $standard, 1)->cancel();
        $this->entityManager->flush();

        self::assertSame(2, $this->repository()->countForEvent($event));
    }

    /**
     * @return array{Event, TicketType, TicketType}
     */
    private function createEventWithTwoTicketTypes(): array
    {
        $venue = CatalogBuilder::venue();
        $event = CatalogBuilder::event($venue);
        $standard = CatalogBuilder::ticketType($event, 'Standard');
        $vip = CatalogBuilder::ticketType($event, 'VIP');
        foreach ([$venue, $event, $standard, $vip] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();

        return [$event, $standard, $vip];
    }

    private function createBuyer(): User
    {
        $buyer = CatalogBuilder::user('buyer-'.bin2hex(random_bytes(4)).'@example.com');
        $this->entityManager->persist($buyer);
        $this->entityManager->flush();

        return $buyer;
    }

    private function reserve(User $buyer, TicketType $ticketType, int $quantity): Reservation
    {
        $reservation = new Reservation($buyer, $ticketType, $quantity);
        $this->entityManager->persist($reservation);
        $this->entityManager->flush();

        return $reservation;
    }

    private function repository(): ReservationRepository
    {
        $repository = $this->entityManager->getRepository(Reservation::class);
        self::assertInstanceOf(ReservationRepository::class, $repository);

        return $repository;
    }
}
