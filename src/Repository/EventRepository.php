<?php

namespace App\Repository;

use App\Entity\Event;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Event>
 */
class EventRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Event::class);
    }

    /**
     * One page of events for the admin list, latest start first.
     *
     * The venue is loaded in the same query (fetch join). Without addSelect('v') the list
     * would run one extra query per row to load each venue: the "N+1 problem".
     *
     * @return Paginator<Event>
     */
    public function paginateForAdmin(int $page, int $perPage): Paginator
    {
        $query = $this->createQueryBuilder('e')
            ->addSelect('v')
            ->join('e.venue', 'v')
            ->orderBy('e.startAt', 'DESC')
            ->addOrderBy('e.id', 'DESC')
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage)
            ->getQuery();

        // false: the join is many-to-one, so there is no duplicated-row problem to work around.
        return new Paginator($query, false);
    }
}
