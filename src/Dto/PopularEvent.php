<?php

namespace App\Dto;

/** One row of the "most booked events" ranking. Display only. */
final readonly class PopularEvent
{
    public function __construct(
        public int $eventId,
        public string $title,
        public int $ticketsSold,
        public int $reservations,
    ) {
    }
}
