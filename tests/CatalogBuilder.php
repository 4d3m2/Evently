<?php

namespace App\Tests;

use App\Entity\Event;
use App\Entity\TicketType;
use App\Entity\Venue;
use App\Enum\EventCategory;

/**
 * Builds valid catalog objects, so each test only changes the one thing it is about.
 */
final class CatalogBuilder
{
    public static function venue(string $name = 'Main Hall'): Venue
    {
        return (new Venue())
            ->setName($name)
            ->setAddress('1 Example Street')
            ->setCity('Paris')
            ->setCapacity(500);
    }

    public static function event(Venue $venue, string $title = 'Security Conference'): Event
    {
        $utc = new \DateTimeZone('UTC');

        return (new Event())
            ->setTitle($title)
            ->setDescription('A day of talks and workshops.')
            ->setCategory(EventCategory::Cybersecurity)
            ->setStartAt(new \DateTimeImmutable('+30 days', $utc))
            ->setEndAt(new \DateTimeImmutable('+30 days +8 hours', $utc))
            ->setVenue($venue);
    }

    public static function ticketType(Event $event, string $name = 'Standard'): TicketType
    {
        $ticketType = (new TicketType())
            ->setName($name)
            ->setPriceInCents(2500)
            ->setCapacity(100);
        $event->addTicketType($ticketType);

        return $ticketType;
    }
}
