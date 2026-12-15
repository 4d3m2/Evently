<?php

namespace App\Repository;

use App\Dto\PopularEvent;
use App\Dto\ReservationTotals;
use App\Entity\Event;
use App\Entity\Reservation;
use App\Entity\TicketType;
use App\Entity\User;
use App\Enum\ReservationStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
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

    /** History is capped: this page has no pagination yet. */
    private const HISTORY_LIMIT = 100;

    /**
     * The user's own reservations, newest first (id breaks ties: dates have 1-second precision).
     * Event and ticket type are fetch-joined, so the page costs ONE query instead of two per row.
     *
     * @return list<Reservation>
     */
    public function findForUser(User $user): array
    {
        /** @var list<Reservation> $result */
        $result = $this->createQueryBuilder('r')
            ->addSelect('t', 'e')
            ->join('r.ticketType', 't')
            ->join('t.event', 'e')
            ->where('r.user = :user')
            ->setParameter('user', $user)
            ->orderBy('r.createdAt', 'DESC')
            ->addOrderBy('r.id', 'DESC')
            ->setMaxResults(self::HISTORY_LIMIT)
            ->getQuery()
            ->getResult();

        return $result;
    }

    public function countForUser(User $user): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * One page of ALL reservations for the admin, newest first, optionally filtered.
     *
     * User, ticket type and event are fetch-joined: the table costs one query, not three per row.
     * Every join is many-to-one, so the Paginator does not need its collection-aware mode (false).
     * Filter values are bound parameters, and the status is an enum case, never raw text.
     *
     * @return Paginator<Reservation>
     */
    public function paginateForAdmin(int $page, int $perPage, ?Event $event = null, ?ReservationStatus $status = null): Paginator
    {
        $builder = $this->createQueryBuilder('r')
            ->addSelect('u', 't', 'e')
            ->join('r.user', 'u')
            ->join('r.ticketType', 't')
            ->join('t.event', 'e')
            ->orderBy('r.createdAt', 'DESC')
            ->addOrderBy('r.id', 'DESC')
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage);

        if (null !== $event) {
            $builder->andWhere('t.event = :event')->setParameter('event', $event);
        }

        if (null !== $status) {
            $builder->andWhere('r.status = :status')->setParameter('status', $status->value);
        }

        return new Paginator($builder->getQuery(), false);
    }

    /**
     * All-time figures in ONE query (conditional aggregation). An aggregate without GROUP BY always
     * returns exactly one row, and COALESCE turns the NULL of an empty table into 0.
     */
    public function totals(): ReservationTotals
    {
        $row = $this->createQueryBuilder('r')
            ->select(
                'COALESCE(SUM(CASE WHEN r.status = :confirmed THEN 1 ELSE 0 END), 0) AS confirmed',
                'COALESCE(SUM(CASE WHEN r.status = :cancelled THEN 1 ELSE 0 END), 0) AS cancelled',
                'COALESCE(SUM(CASE WHEN r.status = :confirmed THEN r.quantity ELSE 0 END), 0) AS tickets',
            )
            ->setParameter('confirmed', ReservationStatus::Confirmed->value)
            ->setParameter('cancelled', ReservationStatus::Cancelled->value)
            ->getQuery()
            ->getArrayResult()[0] ?? [];

        return new ReservationTotals(
            (int) ($row['confirmed'] ?? 0),
            (int) ($row['cancelled'] ?? 0),
            (int) ($row['tickets'] ?? 0),
        );
    }

    /**
     * The events with the most CONFIRMED tickets, best first (the older event wins a tie).
     * An event with no confirmed reservation is absent: the join starts from reservations.
     *
     * @return list<PopularEvent>
     */
    public function mostBookedEvents(int $limit): array
    {
        $rows = $this->createQueryBuilder('r')
            ->select('e.id AS eventId', 'e.title AS title', 'SUM(r.quantity) AS ticketsSold', 'COUNT(r.id) AS reservationCount')
            ->join('r.ticketType', 't')
            ->join('t.event', 'e')
            ->where('r.status = :status')
            ->setParameter('status', ReservationStatus::Confirmed->value)
            ->groupBy('e.id')
            ->addGroupBy('e.title')
            ->orderBy('ticketsSold', 'DESC')
            ->addOrderBy('e.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getArrayResult();

        $ranking = [];
        foreach ($rows as $row) {
            $ranking[] = new PopularEvent(
                (int) $row['eventId'],
                (string) $row['title'],
                (int) $row['ticketsSold'],
                (int) $row['reservationCount'],
            );
        }

        return $ranking;
    }
}
