<?php

namespace App\Tests\Integration\Repository;

use App\Entity\Event;
use App\Repository\EventRepository;
use App\Tests\CatalogBuilder;
use App\Tests\DatabaseTestCase;
use Doctrine\ORM\PersistentCollection;

class EventRepositoryDetailsTest extends DatabaseTestCase
{
    public function testTheEventIsLoadedWithItsVenueAndTicketTypesInOneQuery(): void
    {
        $id = $this->createEvent([['Standard', 2500]]);
        $this->entityManager->clear();

        $event = $this->repository()->findOneWithDetails($id);

        self::assertInstanceOf(Event::class, $event);
        $venue = $event->getVenue();
        self::assertNotNull($venue);
        // Placeholders that are not loaded yet would cost one more query each (the N+1 problem).
        self::assertFalse($this->entityManager->getUnitOfWork()->isUninitializedObject($venue));
        $ticketTypes = $event->getTicketTypes();
        self::assertInstanceOf(PersistentCollection::class, $ticketTypes);
        self::assertTrue($ticketTypes->isInitialized());
    }

    public function testTicketTypesAreOrderedByPriceThenByName(): void
    {
        $id = $this->createEvent([['VIP', 9900], ['Standard', 2500], ['Student', 0], ['Early', 2500]]);
        $this->entityManager->clear();

        $event = $this->repository()->findOneWithDetails($id);

        self::assertInstanceOf(Event::class, $event);
        self::assertSame(
            ['Student', 'Early', 'Standard', 'VIP'],
            array_map(static fn ($ticketType): string => $ticketType->getName(), $event->getTicketTypes()->toArray()),
        );
    }

    public function testAnEventWithoutTicketTypesIsStillFound(): void
    {
        $id = $this->createEvent([]);
        $this->entityManager->clear();

        $event = $this->repository()->findOneWithDetails($id);

        self::assertInstanceOf(Event::class, $event);
        self::assertCount(0, $event->getTicketTypes());
    }

    public function testAnUnknownIdGivesNull(): void
    {
        self::assertNull($this->repository()->findOneWithDetails(999_999_999));
    }

    public function testADraftIsReturnedBecauseTheCallerDecidesWhoMaySeeIt(): void
    {
        $id = $this->createEvent([['Standard', 2500]]);
        $this->entityManager->clear();

        $event = $this->repository()->findOneWithDetails($id);

        self::assertInstanceOf(Event::class, $event);
        self::assertFalse($event->isPublished());
    }

    /**
     * @param list<array{string, int}> $ticketTypes [name, price in cents]
     */
    private function createEvent(array $ticketTypes): int
    {
        $venue = CatalogBuilder::venue();
        $event = CatalogBuilder::event($venue);
        $this->entityManager->persist($venue);
        $this->entityManager->persist($event);
        foreach ($ticketTypes as [$name, $price]) {
            $this->entityManager->persist(CatalogBuilder::ticketType($event, $name)->setPriceInCents($price));
        }
        $this->entityManager->flush();

        $id = $event->getId();
        self::assertNotNull($id);

        return $id;
    }

    private function repository(): EventRepository
    {
        $repository = $this->entityManager->getRepository(Event::class);
        self::assertInstanceOf(EventRepository::class, $repository);

        return $repository;
    }
}
