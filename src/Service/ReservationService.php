<?php

namespace App\Service;

use App\Entity\Reservation;
use App\Entity\TicketType;
use App\Entity\User;
use App\Enum\ReservationRejection;
use App\Exception\ReservationRejectedException;
use App\Repository\ReservationRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The only place where a reservation is created. Controllers must not build Reservation objects.
 *
 * KNOWN LIMITATION (until Step 5.2): check-then-act. Two simultaneous calls can both see the
 * last place as free and both succeed. The locked transaction fixes this.
 */
final readonly class ReservationService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ReservationRepository $reservations,
    ) {
    }

    /**
     * @throws ReservationRejectedException when the request breaks a business rule
     */
    public function reserve(User $user, TicketType $ticketType, int $quantity, ?\DateTimeImmutable $now = null): Reservation
    {
        if ($quantity < 1 || $quantity > Reservation::MAX_QUANTITY) {
            throw new ReservationRejectedException(ReservationRejection::InvalidQuantity);
        }

        $event = $ticketType->getEvent() ?? throw new \LogicException('A ticket type must belong to an event.');

        if (!$event->isOpenForReservations($now)) {
            throw new ReservationRejectedException(ReservationRejection::EventClosed);
        }

        $remaining = $ticketType->getCapacity() - $this->reservations->confirmedQuantityForTicketType($ticketType);

        if ($quantity > $remaining) {
            throw new ReservationRejectedException(ReservationRejection::NotEnoughPlaces);
        }

        $reservation = new Reservation($user, $ticketType, $quantity);
        $this->entityManager->persist($reservation);
        $this->entityManager->flush();

        return $reservation;
    }
}
