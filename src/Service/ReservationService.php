<?php

namespace App\Service;

use App\Entity\Reservation;
use App\Entity\TicketType;
use App\Entity\User;
use App\Enum\ReservationRejection;
use App\Exception\ReservationRejectedException;
use App\Repository\ReservationRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The only place where a reservation is created. Controllers must not build Reservation objects.
 *
 * The capacity check and the insert run in ONE transaction, while holding a write lock on the
 * ticket type row. Concurrent reservations for the same ticket type queue up behind that lock,
 * so each one counts the places taken by those before it.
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
        // Checks that need no lock: they depend only on the request and on the event.
        if ($quantity < 1 || $quantity > Reservation::MAX_QUANTITY) {
            throw new ReservationRejectedException(ReservationRejection::InvalidQuantity);
        }

        $event = $ticketType->getEvent() ?? throw new \LogicException('A ticket type must belong to an event.');

        if (!$event->isOpenForReservations($now)) {
            throw new ReservationRejectedException(ReservationRejection::EventClosed);
        }

        // The closure RETURNS a rejection instead of throwing it: an exception inside
        // wrapInTransaction() would close the EntityManager.
        $outcome = $this->entityManager->wrapInTransaction(function () use ($user, $ticketType, $quantity): Reservation|ReservationRejection {
            // SELECT ... FOR UPDATE: wait for any concurrent reservation of this ticket type,
            // and reload the entity so that capacity is the committed value, not a stale copy.
            $this->entityManager->refresh($ticketType, LockMode::PESSIMISTIC_WRITE);

            $remaining = $ticketType->getCapacity() - $this->reservations->confirmedQuantityForTicketType($ticketType);

            if ($quantity > $remaining) {
                return ReservationRejection::NotEnoughPlaces;
            }

            $reservation = new Reservation($user, $ticketType, $quantity);
            $this->entityManager->persist($reservation);

            return $reservation; // wrapInTransaction() flushes, then commits, which releases the lock
        });

        if ($outcome instanceof ReservationRejection) {
            throw new ReservationRejectedException($outcome);
        }

        return $outcome;
    }

    /**
     * Cancels a confirmed reservation of an event that has not started. WHO may cancel is the
     * voter's job; this method only enforces WHEN. No lock is needed: cancelling only frees places.
     *
     * @throws ReservationRejectedException
     */
    public function cancel(Reservation $reservation, ?\DateTimeImmutable $now = null): void
    {
        if ($reservation->isCancelled()) {
            throw new ReservationRejectedException(ReservationRejection::AlreadyCancelled);
        }

        $event = $reservation->getTicketType()->getEvent() ?? throw new \LogicException('A ticket type must belong to an event.');

        if ($event->hasStarted($now)) {
            throw new ReservationRejectedException(ReservationRejection::TooLateToCancel);
        }

        $reservation->cancel($now);
        $this->entityManager->flush();
    }
}
