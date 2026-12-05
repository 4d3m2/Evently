<?php

namespace App\Repository;

use App\Entity\Venue;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Venue>
 */
class VenueRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Venue::class);
    }

    /**
     * One page of venues, ordered by name (id breaks ties so that pages are stable).
     *
     * @return Paginator<Venue>
     */
    public function paginate(int $page, int $perPage): Paginator
    {
        $query = $this->createQueryBuilder('v')
            ->orderBy('v.name', 'ASC')
            ->addOrderBy('v.id', 'ASC')
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage)
            ->getQuery();

        return new Paginator($query);
    }
}
