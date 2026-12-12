<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Event;
use App\Tests\CatalogBuilder;
use PHPUnit\Framework\TestCase;

final class EventReservationWindowTest extends TestCase
{
    private const START = '2030-06-01 10:00:00';

    private function publishedEvent(): Event
    {
        $utc = new \DateTimeZone('UTC');
        $event = CatalogBuilder::event(CatalogBuilder::venue())
            ->setStartAt(new \DateTimeImmutable(self::START, $utc))
            ->setEndAt(new \DateTimeImmutable('2030-06-01 18:00:00', $utc));
        CatalogBuilder::ticketType($event);

        return $event->publish();
    }

    private function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable($time, new \DateTimeZone('UTC'));
    }

    public function testDraftEventIsClosed(): void
    {
        $draft = CatalogBuilder::event(CatalogBuilder::venue());

        self::assertFalse($draft->isOpenForReservations());
    }

    public function testPublishedFutureEventIsOpen(): void
    {
        self::assertTrue($this->publishedEvent()->isOpenForReservations($this->at('2030-05-01 09:00:00')));
    }

    public function testStillOpenOneSecondBeforeStart(): void
    {
        self::assertTrue($this->publishedEvent()->isOpenForReservations($this->at('2030-06-01 09:59:59')));
    }

    public function testClosedExactlyAtStartTime(): void
    {
        self::assertFalse($this->publishedEvent()->isOpenForReservations($this->at(self::START)));
    }

    public function testClosedAfterStart(): void
    {
        self::assertFalse($this->publishedEvent()->isOpenForReservations($this->at('2030-06-02 00:00:00')));
    }

    public function testClosedAgainWhenUnpublished(): void
    {
        $event = $this->publishedEvent()->unpublish();

        self::assertFalse($event->isOpenForReservations($this->at('2030-05-01 09:00:00')));
    }
}
