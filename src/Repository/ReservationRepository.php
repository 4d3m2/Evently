<?php

namespace App\Repository;

use App\Entity\Event;
use App\Entity\Reservation;
use App\Entity\TicketType;
use App\Enum\ReservationStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Reservation>
 */
class ReservationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Reservation::class);
    }

    /**
     * Number of reservations (confirmed or cancelled) made for any ticket type of the event.
     *
     * An aggregate query: the database counts, and PHP never loads the rows. The event is
     * passed with setParameter(), which sends it as a bound value and never as part of the SQL text.
     */
    public function countForEvent(Event $event): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->join('r.ticketType', 't')
            ->where('t.event = :event')
            ->setParameter('event', $event)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Places already taken in each ticket type of the event: the sum of the CONFIRMED reservations.
     * Cancelled reservations do not count. A ticket type nobody reserved is simply absent: read it as 0.
     *
     * One query for all ticket types (GROUP BY), not one per ticket type.
     * DISPLAY ONLY: the real overbooking protection comes in the reservation engine.
     *
     * @return array<int, int> ticket type id => places taken
     */
    public function confirmedQuantityByTicketType(Event $event): array
    {
        $rows = $this->createQueryBuilder('r')
            ->select('t.id AS ticketTypeId', 'SUM(r.quantity) AS taken')
            ->join('r.ticketType', 't')
            ->where('t.event = :event')
            ->andWhere('r.status = :status')
            ->setParameter('event', $event)
            ->setParameter('status', ReservationStatus::Confirmed->value)
            ->groupBy('t.id')
            ->getQuery()
            ->getArrayResult();

        $taken = [];
        foreach ($rows as $row) {
            $taken[(int) $row['ticketTypeId']] = (int) $row['taken'];
        }

        return $taken;
    }

    /**
     * Places taken in ONE ticket type: the sum of its CONFIRMED reservations (0 if there are none).
     * COALESCE turns the NULL that SUM() returns on an empty set into 0.
     */
    public function confirmedQuantityForTicketType(TicketType $ticketType): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COALESCE(SUM(r.quantity), 0)')
            ->where('r.ticketType = :ticketType')
            ->andWhere('r.status = :status')
            ->setParameter('ticketType', $ticketType)
            ->setParameter('status', ReservationStatus::Confirmed->value)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
