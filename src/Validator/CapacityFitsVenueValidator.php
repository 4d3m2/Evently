<?php

namespace App\Validator;

use App\Entity\Event;
use App\Entity\TicketType;
use App\Entity\Venue;
use App\Repository\TicketTypeRepository;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

class CapacityFitsVenueValidator extends ConstraintValidator
{
    public function __construct(private readonly TicketTypeRepository $ticketTypes)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof CapacityFitsVenue) {
            throw new UnexpectedTypeException($constraint, CapacityFitsVenue::class);
        }

        if ($value instanceof TicketType) {
            $this->checkTicketType($value, $constraint);

            return;
        }
        if ($value instanceof Event) {
            $this->checkEvent($value, $constraint);

            return;
        }
        if ($value instanceof Venue) {
            $this->checkVenue($value, $constraint);

            return;
        }

        throw new UnexpectedValueException($value, 'TicketType, Event or Venue');
    }

    private function checkTicketType(TicketType $ticketType, CapacityFitsVenue $constraint): void
    {
        $event = $ticketType->getEvent();
        $venue = $event?->getVenue();
        if (null === $event || null === $venue) {
            return; // other constraints report the missing relation
        }

        $allocatedByOthers = $event->getAllocatedCapacity($ticketType);
        if ($allocatedByOthers + $ticketType->getCapacity() <= $venue->getCapacity()) {
            return;
        }

        $this->context->buildViolation($constraint->ticketTypeMessage)
            ->setParameter('{{ remaining }}', (string) max(0, $venue->getCapacity() - $allocatedByOthers))
            ->setParameter('{{ venueCapacity }}', (string) $venue->getCapacity())
            ->atPath('capacity')
            ->addViolation();
    }

    private function checkEvent(Event $event, CapacityFitsVenue $constraint): void
    {
        $venue = $event->getVenue();
        if (null === $venue) {
            return;
        }

        $allocated = $event->getAllocatedCapacity();
        if ($allocated <= $venue->getCapacity()) {
            return;
        }

        $this->context->buildViolation($constraint->eventMessage)
            ->setParameter('{{ venueCapacity }}', (string) $venue->getCapacity())
            ->setParameter('{{ allocated }}', (string) $allocated)
            ->atPath('venue')
            ->addViolation();
    }

    private function checkVenue(Venue $venue, CapacityFitsVenue $constraint): void
    {
        if (null === $venue->getId()) {
            return; // a venue that is not saved yet hosts no events
        }

        $largest = $this->ticketTypes->largestAllocationAtVenue($venue);
        if ($largest <= $venue->getCapacity()) {
            return;
        }

        $this->context->buildViolation($constraint->venueMessage)
            ->setParameter('{{ allocated }}', (string) $largest)
            ->atPath('capacity')
            ->addViolation();
    }
}
