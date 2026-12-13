<?php

namespace App\Enum;

/** Why a reservation was refused. Every case is a normal outcome, not a bug. */
enum ReservationRejection: string
{
    case InvalidQuantity = 'invalid_quantity';
    case EventClosed = 'event_closed';
    case NotEnoughPlaces = 'not_enough_places';
    case AlreadyCancelled = 'already_cancelled';
    case TooLateToCancel = 'too_late_to_cancel';

    /**
     * Safe to show to a visitor. Deliberately vague: "closed" covers drafts, started and
     * unpublished events alike, so this message cannot be used to probe for hidden events.
     */
    public function message(): string
    {
        return match ($this) {
            self::InvalidQuantity => sprintf('Please choose between 1 and %d tickets.', \App\Entity\Reservation::MAX_QUANTITY),
            self::EventClosed => 'Reservations are not available for this event.',
            self::NotEnoughPlaces => 'Not enough places are left for that quantity.',
            self::AlreadyCancelled => 'This reservation is already cancelled.',
            self::TooLateToCancel => 'This event has already started, so the reservation can no longer be cancelled.',
        };
    }
}
