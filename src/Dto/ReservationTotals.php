<?php

namespace App\Dto;

/** All-time reservation figures. "Tickets sold" counts the quantity of CONFIRMED reservations only. */
final readonly class ReservationTotals
{
    public function __construct(
        public int $confirmed,
        public int $cancelled,
        public int $ticketsSold,
    ) {
    }
}
