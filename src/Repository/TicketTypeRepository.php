<?php

namespace App\Repository;

use App\Entity\TicketType;
use App\Entity\Venue;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TicketType>
 */
class TicketTypeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TicketType::class);
    }

    /**
     * The biggest number of places that any single event at this venue gives to its ticket types.
     *
     * An aggregate with GROUP BY: one SUM per event, computed by the database. We take the
     * maximum (not the total) because each event has the venue to itself on its own date.
     */
    public function largestAllocationAtVenue(Venue $venue): int
    {
        $totals = $this->createQueryBuilder('t')
            ->select('SUM(t.capacity)')
            ->join('t.event', 'e')
            ->where('e.venue = :venue')
            ->setParameter('venue', $venue)
            ->groupBy('e.id')
            ->getQuery()
            ->getSingleColumnResult();

        if ([] === $totals) {
            return 0;
        }

        return (int) max(array_map(static fn (mixed $total): int => (int) $total, $totals));
    }
}
