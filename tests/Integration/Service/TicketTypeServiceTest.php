<?php

namespace App\Tests\Integration\Service;

use App\Entity\Event;
use App\Entity\Reservation;
use App\Entity\TicketType;
use App\Entity\User;
use App\Exception\CapacityBelowSoldException;
use App\Service\TicketTypeService;
use App\Tests\CatalogBuilder;
use App\Tests\DatabaseTestCase;

final class TicketTypeServiceTest extends DatabaseTestCase
{
    public function testCapacityCanBeLoweredDownToExactlyTheReservedPlaces(): void
    {
        [$user, , $ticketType] = $this->catalog();
        $this->reserve($user, $ticketType, 30);

        $ticketType->setCapacity(30);
        $this->service()->saveEdited($ticketType);

        self::assertSame(30, $this->storedCapacity($ticketType));
    }

    public function testCapacityBelowTheReservedPlacesIsRefusedAndNothingIsSaved(): void
    {
        [$user, , $ticketType] = $this->catalog();
        $this->reserve($user, $ticketType, 30);

        $ticketType->setCapacity(29)->setName('Renamed');

        try {
            $this->service()->saveEdited($ticketType);
            self::fail('A capacity below the reserved places must be refused.');
        } catch (CapacityBelowSoldException $exception) {
            self::assertSame(30, $exception->sold);
        }

        self::assertSame(100, $this->storedCapacity($ticketType));
        self::assertSame('Standard', $this->entityManager->getConnection()->fetchOne('SELECT name FROM ticket_type WHERE id = ?', [$ticketType->getId()]), 'A refused edit must not save the other fields either.');
    }

    public function testCancelledReservationsDoNotBlockALowerCapacity(): void
    {
        [$user, , $ticketType] = $this->catalog();
        foreach ($this->reserve($user, $ticketType, 30) as $reservation) {
            $reservation->cancel();
        }
        $this->entityManager->flush();

        $ticketType->setCapacity(5);
        $this->service()->saveEdited($ticketType);

        self::assertSame(5, $this->storedCapacity($ticketType));
    }

    public function testReservationsOfAnotherTicketTypeDoNotCount(): void
    {
        [$user, $event, $standard] = $this->catalog();
        $vip = CatalogBuilder::ticketType($event, 'VIP');
        $this->entityManager->persist($vip);
        $this->entityManager->flush();
        $this->reserve($user, $vip, 30);

        $standard->setCapacity(1);
        $this->service()->saveEdited($standard);

        self::assertSame(1, $this->storedCapacity($standard));
    }

    public function testRaisingTheCapacityIsAlwaysAllowed(): void
    {
        [$user, , $ticketType] = $this->catalog();
        $this->reserve($user, $ticketType, 30);

        $ticketType->setCapacity(400);
        $this->service()->saveEdited($ticketType);

        self::assertSame(400, $this->storedCapacity($ticketType));
    }

    /**
     * @return array{User, Event, TicketType} the ticket type has 100 places
     */
    private function catalog(): array
    {
        $user = CatalogBuilder::user();
        $venue = CatalogBuilder::venue();
        $event = CatalogBuilder::event($venue);
        $ticketType = CatalogBuilder::ticketType($event);

        foreach ([$user, $venue, $event, $ticketType] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();

        return [$user, $event, $ticketType];
    }

    /**
     * @return list<Reservation>
     */
    private function reserve(User $user, TicketType $ticketType, int $places): array
    {
        $reservations = [];
        while ($places > 0) {
            $quantity = min(Reservation::MAX_QUANTITY, $places);
            $reservations[] = $reservation = new Reservation($user, $ticketType, $quantity);
            $this->entityManager->persist($reservation);
            $places -= $quantity;
        }
        $this->entityManager->flush();

        return $reservations;
    }

    private function storedCapacity(TicketType $ticketType): int
    {
        return (int) $this->entityManager->getConnection()->fetchOne('SELECT capacity FROM ticket_type WHERE id = ?', [$ticketType->getId()]);
    }

    private function service(): TicketTypeService
    {
        $service = self::getContainer()->get('test.ticket_type_service');
        self::assertInstanceOf(TicketTypeService::class, $service);

        return $service;
    }
}
