<?php

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * The places given to an event's ticket types may not add up to more than its venue holds.
 *
 * Class-level constraint used on TicketType, Event and Venue: the three places where this
 * rule can be broken (adding a ticket type, changing the venue, shrinking the venue).
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
class CapacityFitsVenue extends Constraint
{
    public string $ticketTypeMessage = 'Only {{ remaining }} places are left in this venue ({{ venueCapacity }} seats in total).';
    public string $eventMessage = 'This venue has {{ venueCapacity }} seats, but the ticket types of this event already add up to {{ allocated }}.';
    public string $venueMessage = 'An event at this venue already allocates {{ allocated }} places to its ticket types, which is more than this capacity.';

    public function getTargets(): string|array
    {
        return self::CLASS_CONSTRAINT;
    }
}
