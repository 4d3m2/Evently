<?php

namespace App\Tests\Integration\Entity;

use App\Entity\Event;
use App\Entity\TicketType;
use App\Enum\EventCategory;
use App\Enum\EventStatus;
use App\Tests\CatalogBuilder;
use App\Tests\DatabaseTestCase;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

class CatalogPersistenceTest extends DatabaseTestCase
{
    public function testTheWholeCatalogHierarchyCanBePersistedAndReloaded(): void
    {
        $venue = CatalogBuilder::venue('Main Hall');
        $event = CatalogBuilder::event($venue);
        $this->persistAll($venue, $event, CatalogBuilder::ticketType($event, 'Standard'), CatalogBuilder::ticketType($event, 'VIP'));
        $startAt = $event->getStartAt();
        self::assertNotNull($startAt);
        $this->entityManager->clear();

        $reloaded = $this->entityManager->getRepository(Event::class)->findOneBy(['title' => 'Security Conference']);

        self::assertInstanceOf(Event::class, $reloaded);
        self::assertSame('Main Hall', $reloaded->getVenue()?->getName());
        self::assertCount(2, $reloaded->getTicketTypes());
        self::assertSame(EventStatus::Draft, $reloaded->getStatus());
        self::assertSame(EventCategory::Cybersecurity, $reloaded->getCategory());
        self::assertSame($startAt->format('Y-m-d H:i:s'), $reloaded->getStartAt()?->format('Y-m-d H:i:s'));
    }

    public function testStatusAndCategoryAreStoredAsPlainStrings(): void
    {
        $venue = CatalogBuilder::venue();
        $event = CatalogBuilder::event($venue);
        $this->persistAll($venue, $event, CatalogBuilder::ticketType($event));

        $event->publish();
        $this->entityManager->flush();
        $row = $this->entityManager->getConnection()->fetchAssociative('SELECT status, category FROM event');

        self::assertSame(['status' => 'published', 'category' => 'cybersecurity'], $row);
    }

    public function testAVenueThatHostsEventsCannotBeDeleted(): void
    {
        $venue = CatalogBuilder::venue();
        $this->persistAll($venue, CatalogBuilder::event($venue));

        $this->entityManager->remove($venue);

        $this->expectException(ForeignKeyConstraintViolationException::class);
        $this->entityManager->flush();
    }

    public function testDeletingAnEventAlsoDeletesItsTicketTypes(): void
    {
        $venue = CatalogBuilder::venue();
        $event = CatalogBuilder::event($venue);
        $ticketType = CatalogBuilder::ticketType($event);
        $this->persistAll($venue, $event, $ticketType);
        $ticketTypeId = $ticketType->getId();

        $this->entityManager->remove($event);
        $this->entityManager->flush();
        $this->entityManager->clear();

        self::assertNull($this->entityManager->find(TicketType::class, $ticketTypeId));
    }

    public function testTicketTypeNamesMustBeUniquePerEventInTheDatabase(): void
    {
        $venue = CatalogBuilder::venue();
        $event = CatalogBuilder::event($venue);
        $this->persistAll($venue, $event, CatalogBuilder::ticketType($event, 'VIP'));

        $this->entityManager->persist(CatalogBuilder::ticketType($event, 'VIP'));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->entityManager->flush();
    }

    public function testTheSameTicketTypeNameIsAllowedInDifferentEvents(): void
    {
        $venue = CatalogBuilder::venue();
        $first = CatalogBuilder::event($venue, 'First Event');
        $second = CatalogBuilder::event($venue, 'Second Event');

        $this->persistAll(
            $venue,
            $first,
            $second,
            CatalogBuilder::ticketType($first, 'Standard'),
            CatalogBuilder::ticketType($second, 'Standard'),
        );

        self::assertSame(2, $this->entityManager->getRepository(TicketType::class)->count(['name' => 'Standard']));
    }

    private function persistAll(object ...$entities): void
    {
        foreach ($entities as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
    }
}
