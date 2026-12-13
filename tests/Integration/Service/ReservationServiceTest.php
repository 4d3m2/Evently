<?php

namespace App\Tests\Integration\Service;

use App\Entity\Event;
use App\Entity\Reservation;
use App\Entity\TicketType;
use App\Entity\User;
use App\Enum\ReservationRejection;
use App\Enum\ReservationStatus;
use App\Exception\ReservationRejectedException;
use App\Service\ReservationService;
use App\Tests\CatalogBuilder;
use App\Tests\DatabaseTestCase;

final class ReservationServiceTest extends DatabaseTestCase
{
    public function testReservingCreatesAConfirmedReservationWithAPriceSnapshot(): void
    {
        [$user, , $ticketType] = $this->createBookableTicketType(100);

        $reservation = $this->service()->reserve($user, $ticketType, 3);
        $reference = $reservation->getReference();
        $this->entityManager->clear();

        $stored = $this->entityManager->getRepository(Reservation::class)->findOneBy(['reference' => $reference]);

        self::assertInstanceOf(Reservation::class, $stored);
        self::assertSame(3, $stored->getQuantity());
        self::assertSame(ReservationStatus::Confirmed, $stored->getStatus());
        self::assertSame(2500, $stored->getUnitPriceInCents());
        self::assertSame(7500, $stored->getTotalPriceInCents());
    }

    public function testTheLastPlacesCanBeReservedThenTheTicketTypeIsSoldOut(): void
    {
        [$user, , $ticketType] = $this->createBookableTicketType(5);

        $this->service()->reserve($user, $ticketType, 3);
        $last = $this->service()->reserve($user, $ticketType, 2);

        self::assertSame(2, $last->getQuantity());
        $this->assertRejected(ReservationRejection::NotEnoughPlaces, fn () => $this->service()->reserve($user, $ticketType, 1));
    }

    public function testOnePlaceOverTheRemainingCapacityIsRejected(): void
    {
        [$user, , $ticketType] = $this->createBookableTicketType(5);
        $this->service()->reserve($user, $ticketType, 3);

        $this->assertRejected(ReservationRejection::NotEnoughPlaces, fn () => $this->service()->reserve($user, $ticketType, 3));
    }

    public function testACancelledReservationFreesItsPlaces(): void
    {
        [$user, , $ticketType] = $this->createBookableTicketType(5);
        $first = $this->service()->reserve($user, $ticketType, 5);
        $first->cancel();
        $this->entityManager->flush();

        $second = $this->service()->reserve($user, $ticketType, 5);

        self::assertSame(5, $second->getQuantity());
    }

    public function testPlacesTakenInAnotherTicketTypeDoNotCount(): void
    {
        [$user, $event, $standard] = $this->createBookableTicketType(5);
        $vip = CatalogBuilder::ticketType($event, 'VIP')->setCapacity(5);
        $this->entityManager->persist($vip);
        $this->entityManager->flush();
        $this->service()->reserve($user, $standard, 5);

        $reservation = $this->service()->reserve($user, $vip, 5);

        self::assertSame(5, $reservation->getQuantity());
    }

    public function testADraftEventCannotBeReserved(): void
    {
        [$user, , $ticketType] = $this->createBookableTicketType(5, published: false);

        $this->assertRejected(ReservationRejection::EventClosed, fn () => $this->service()->reserve($user, $ticketType, 1));
    }

    public function testAnEventThatHasStartedCannotBeReserved(): void
    {
        [$user, , $ticketType] = $this->createBookableTicketType(5);
        $afterStart = new \DateTimeImmutable('+31 days', new \DateTimeZone('UTC')); // the builder starts the event in 30 days

        $this->assertRejected(ReservationRejection::EventClosed, fn () => $this->service()->reserve($user, $ticketType, 1, $afterStart));
    }

    public function testARejectedReservationLeavesNothingInTheDatabase(): void
    {
        [$user, , $ticketType] = $this->createBookableTicketType(2, published: false);

        $this->assertRejected(ReservationRejection::EventClosed, fn () => $this->service()->reserve($user, $ticketType, 1));

        self::assertSame(0, (int) $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM reservation'));
    }

    public function testTheEntityManagerStaysUsableAfterARejection(): void
    {
        [$user, , $ticketType] = $this->createBookableTicketType(1);
        $this->service()->reserve($user, $ticketType, 1);

        $this->assertRejected(ReservationRejection::NotEnoughPlaces, fn () => $this->service()->reserve($user, $ticketType, 1));

        self::assertTrue($this->entityManager->isOpen(), 'A normal rejection must not close the EntityManager.');
    }

    public function testCapacityIsReadFreshFromTheDatabaseUnderTheLock(): void
    {
        [$user, , $ticketType] = $this->createBookableTicketType(5);
        // Another process (an admin) lowers the capacity after we loaded the entity: our copy now says 5, the row says 1.
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE ticket_type SET capacity = 1 WHERE id = ?',
            [$ticketType->getId()],
        );

        $this->assertRejected(ReservationRejection::NotEnoughPlaces, fn () => $this->service()->reserve($user, $ticketType, 2));
    }

    public function testCancellingFreesThePlacesAndStoresTheCancellation(): void
    {
        [$user, , $ticketType] = $this->createBookableTicketType(5);
        $reservation = $this->service()->reserve($user, $ticketType, 5);

        $this->service()->cancel($reservation);
        $again = $this->service()->reserve($user, $ticketType, 5); // possible only if the places came back

        self::assertSame(5, $again->getQuantity());
        $reference = $reservation->getReference();
        $this->entityManager->clear();
        $stored = $this->entityManager->getRepository(Reservation::class)->findOneBy(['reference' => $reference]);
        self::assertInstanceOf(Reservation::class, $stored);
        self::assertSame(ReservationStatus::Cancelled, $stored->getStatus());
        self::assertNotNull($stored->getCancelledAt());
    }

    public function testCancellingTwiceIsRejected(): void
    {
        [$user, , $ticketType] = $this->createBookableTicketType(5);
        $reservation = $this->service()->reserve($user, $ticketType, 1);
        $this->service()->cancel($reservation);

        $this->assertRejected(ReservationRejection::AlreadyCancelled, fn () => $this->service()->cancel($reservation));
    }

    public function testCancellingAfterTheEventStartedIsRejectedAndChangesNothing(): void
    {
        [$user, , $ticketType] = $this->createBookableTicketType(5);
        $reservation = $this->service()->reserve($user, $ticketType, 1);
        $afterStart = new \DateTimeImmutable('+31 days', new \DateTimeZone('UTC')); // the builder starts the event in 30 days

        $this->assertRejected(ReservationRejection::TooLateToCancel, fn () => $this->service()->cancel($reservation, $afterStart));

        self::assertSame('confirmed', $this->entityManager->getConnection()->fetchOne('SELECT status FROM reservation'));
    }

    public function testCancellingOneReservationLeavesTheOthersConfirmed(): void
    {
        [$user, , $ticketType] = $this->createBookableTicketType(10);
        $first = $this->service()->reserve($user, $ticketType, 2);
        $this->service()->reserve($user, $ticketType, 3);

        $this->service()->cancel($first);

        self::assertSame(1, (int) $this->entityManager->getConnection()->fetchOne("SELECT COUNT(*) FROM reservation WHERE status = 'confirmed'"));
    }

    /**
     * @return array{User, Event, TicketType}
     */
    private function createBookableTicketType(int $capacity, bool $published = true): array
    {
        $user = CatalogBuilder::user();
        $venue = CatalogBuilder::venue();
        $event = CatalogBuilder::event($venue);
        $ticketType = CatalogBuilder::ticketType($event)->setCapacity($capacity);

        if ($published) {
            $event->publish();
        }

        foreach ([$user, $venue, $event, $ticketType] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();

        return [$user, $event, $ticketType];
    }

    private function service(): ReservationService
    {
        $service = self::getContainer()->get('test.reservation_service');
        self::assertInstanceOf(ReservationService::class, $service);

        return $service;
    }

    private function assertRejected(ReservationRejection $expected, callable $action): void
    {
        try {
            $action();
        } catch (ReservationRejectedException $exception) {
            self::assertSame($expected, $exception->reason);

            return;
        }

        self::fail('The reservation should have been rejected.');
    }
}
