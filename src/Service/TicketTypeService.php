<?php

namespace App\Service;

use App\Entity\TicketType;
use App\Exception\CapacityBelowSoldException;
use App\Repository\ReservationRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Saves an edited ticket type without ever setting the capacity below the confirmed places.
 *
 * It takes the SAME row lock as ReservationService, so a reservation and a capacity change cannot
 * interleave: whichever comes second waits and then sees the first one's committed result.
 */
final readonly class TicketTypeService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ReservationRepository $reservations,
    ) {
    }

    /**
     * The entity is already managed and carries the edited values (the form bound them).
     *
     * @throws CapacityBelowSoldException nothing is saved in that case
     */
    public function saveEdited(TicketType $ticketType): void
    {
        $connection = $this->entityManager->getConnection();
        $sold = 0;
        $tooLow = false;

        $connection->beginTransaction();
        try {
            // Lock only: lock() does not reload, so the edited values stay on the entity.
            $this->entityManager->lock($ticketType, LockMode::PESSIMISTIC_WRITE);

            $sold = $this->reservations->confirmedQuantityForTicketType($ticketType);
            $tooLow = $ticketType->getCapacity() < $sold;

            if (!$tooLow) {
                $this->entityManager->flush();
            }

            // Also on rejection: nothing was written, and committing releases the lock.
            $connection->commit();
        } catch (\Throwable $throwable) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            throw $throwable;
        }

        if ($tooLow) {
            throw new CapacityBelowSoldException($sold);
        }
    }
}
