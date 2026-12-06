<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Event;
use App\Entity\TicketType;
use App\Enum\EventStatus;
use PHPUnit\Framework\TestCase;

class EventTest extends TestCase
{
    public function testNewEventIsADraftWithoutPoster(): void
    {
        $event = new Event();

        self::assertSame(EventStatus::Draft, $event->getStatus());
        self::assertFalse($event->isPublished());
        self::assertNull($event->getPosterFilename());
    }

    public function testAnEventWithTicketTypesCanBePublishedAndUnpublished(): void
    {
        $event = (new Event())->addTicketType(new TicketType());

        $event->publish();
        self::assertTrue($event->isPublished());

        $event->unpublish();
        self::assertFalse($event->isPublished());
    }

    public function testAnEventWithoutTicketTypesCannotBePublished(): void
    {
        $event = new Event();

        $this->expectException(\LogicException::class);
        $event->publish();
    }

    public function testAnEventCanBePublishedOnlyWhenItHasTicketTypes(): void
    {
        $event = new Event();
        self::assertFalse($event->canBePublished());

        $event->addTicketType(new TicketType());
        self::assertTrue($event->canBePublished());
    }

    public function testAllocatedCapacitySumsTheTicketTypesAndCanIgnoreOne(): void
    {
        $event = new Event();
        $middle = (new TicketType())->setCapacity(20);
        $event->addTicketType((new TicketType())->setCapacity(10))
            ->addTicketType($middle)
            ->addTicketType((new TicketType())->setCapacity(30));

        self::assertSame(60, $event->getAllocatedCapacity());
        self::assertSame(40, $event->getAllocatedCapacity($middle));
    }

    public function testCreatedAtIsInUtc(): void
    {
        self::assertSame('UTC', (new Event())->getCreatedAt()->getTimezone()->getName());
    }

    public function testEventHasNotStartedBeforeItsStartTime(): void
    {
        $utc = new \DateTimeZone('UTC');
        $event = (new Event())->setStartAt(new \DateTimeImmutable('2030-01-01 12:00:00', $utc));

        self::assertFalse($event->hasStarted(new \DateTimeImmutable('2030-01-01 11:59:59', $utc)));
    }

    public function testEventHasStartedFromItsStartTimeOnwards(): void
    {
        $utc = new \DateTimeZone('UTC');
        $event = (new Event())->setStartAt(new \DateTimeImmutable('2030-01-01 12:00:00', $utc));

        self::assertTrue($event->hasStarted(new \DateTimeImmutable('2030-01-01 12:00:00', $utc)));
        self::assertTrue($event->hasStarted(new \DateTimeImmutable('2030-01-02 09:00:00', $utc)));
    }

    public function testAddingATicketTypeLinksBothSidesAndIgnoresDuplicates(): void
    {
        $event = new Event();
        $ticketType = new TicketType();

        $event->addTicketType($ticketType)->addTicketType($ticketType);

        self::assertCount(1, $event->getTicketTypes());
        self::assertSame($event, $ticketType->getEvent());
    }
}
