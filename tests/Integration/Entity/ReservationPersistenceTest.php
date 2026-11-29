<?php

namespace App\Tests\Integration\Entity;

use App\Entity\Event;
use App\Entity\Reservation;
use App\Entity\TicketType;
use App\Entity\User;
use App\Enum\ReservationStatus;
use App\Tests\CatalogBuilder;
use App\Tests\DatabaseTestCase;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

class ReservationPersistenceTest extends DatabaseTestCase
{
    public function testAReservationCanBePersistedAndReloadedWithItsRelations(): void
    {
        [$user, , $ticketType] = $this->createCatalogWithUser();
        $reservation = CatalogBuilder::reservation($user, $ticketType, 3);
        $this->persistAll($reservation);
        $reference = $reservation->getReference();
        $this->entityManager->clear();

        $reloaded = $this->entityManager->getRepository(Reservation::class)->findOneBy(['reference' => $reference]);

        self::assertInstanceOf(Reservation::class, $reloaded);
        self::assertSame(3, $reloaded->getQuantity());
        self::assertSame(2500, $reloaded->getUnitPriceInCents());
        self::assertSame(7500, $reloaded->getTotalPriceInCents());
        self::assertSame('alice@example.com', $reloaded->getUser()->getEmail());
        self::assertSame('Standard', $reloaded->getTicketType()->getName());
        self::assertSame($reference, $reloaded->getReference(), 'Loading from the database must not regenerate the reference.');
    }

    public function testStatusIsStoredAsAPlainStringAndChangesOnCancellation(): void
    {
        [$user, , $ticketType] = $this->createCatalogWithUser();
        $reservation = CatalogBuilder::reservation($user, $ticketType);
        $this->persistAll($reservation);

        self::assertSame('confirmed', $this->storedStatus());

        $reservation->cancel();
        $this->entityManager->flush();

        self::assertSame(ReservationStatus::Cancelled->value, $this->storedStatus());
    }

    public function testTheDatabaseRejectsADuplicateReference(): void
    {
        [$user, , $ticketType] = $this->createCatalogWithUser();
        $first = CatalogBuilder::reservation($user, $ticketType);
        $this->persistAll($first);

        // The constructor always generates a fresh random reference, so to simulate the
        // (practically impossible) collision we copy the first one using reflection.
        $second = CatalogBuilder::reservation($user, $ticketType);
        (new \ReflectionProperty(Reservation::class, 'reference'))->setValue($second, $first->getReference());
        $this->entityManager->persist($second);

        $this->expectException(UniqueConstraintViolationException::class);
        $this->entityManager->flush();
    }

    public function testATicketTypeWithReservationsCannotBeDeleted(): void
    {
        [$user, , $ticketType] = $this->createCatalogWithUser();
        $this->persistAll(CatalogBuilder::reservation($user, $ticketType));

        $this->entityManager->remove($ticketType);

        $this->expectException(ForeignKeyConstraintViolationException::class);
        $this->entityManager->flush();
    }

    public function testAnEventWithReservationsCannotBeDeleted(): void
    {
        [$user, $event, $ticketType] = $this->createCatalogWithUser();
        $this->persistAll(CatalogBuilder::reservation($user, $ticketType));

        // Deleting the event cascades to its ticket types, which the reservation then blocks.
        $this->entityManager->remove($event);

        $this->expectException(ForeignKeyConstraintViolationException::class);
        $this->entityManager->flush();
    }

    public function testAUserWithReservationsCannotBeDeleted(): void
    {
        [$user, , $ticketType] = $this->createCatalogWithUser();
        $this->persistAll(CatalogBuilder::reservation($user, $ticketType));

        $this->entityManager->remove($user);

        $this->expectException(ForeignKeyConstraintViolationException::class);
        $this->entityManager->flush();
    }

    /**
     * @return array{User, Event, TicketType}
     */
    private function createCatalogWithUser(): array
    {
        $user = CatalogBuilder::user();
        $venue = CatalogBuilder::venue();
        $event = CatalogBuilder::event($venue);
        $ticketType = CatalogBuilder::ticketType($event);
        $this->persistAll($user, $venue, $event, $ticketType);

        return [$user, $event, $ticketType];
    }

    private function storedStatus(): mixed
    {
        return $this->entityManager->getConnection()->fetchOne('SELECT status FROM reservation');
    }

    private function persistAll(object ...$entities): void
    {
        foreach ($entities as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
    }
}
