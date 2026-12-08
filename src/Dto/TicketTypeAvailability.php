<?php

namespace App\Dto;

use App\Entity\TicketType;

/**
 * What a visitor may know about the places left in one ticket type.
 *
 * DISPLAY ONLY. This number can be stale a moment later; the real protection against selling
 * more places than exist is the locked transaction of the reservation engine.
 */
final readonly class TicketTypeAvailability
{
    /** Up to this many places left, the page says "Only N left". Above it, just "Available". */
    public const LOW_THRESHOLD = 10;

    public function __construct(
        public TicketType $ticketType,
        public int $taken,
    ) {
    }

    /** Never negative, even if an admin lowered the capacity below the places already taken. */
    public function remaining(): int
    {
        return max(0, $this->ticketType->getCapacity() - $this->taken);
    }

    public function isSoldOut(): bool
    {
        return 0 === $this->remaining();
    }

    public function isLow(): bool
    {
        return !$this->isSoldOut() && $this->remaining() <= self::LOW_THRESHOLD;
    }
}
