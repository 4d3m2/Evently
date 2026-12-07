<?php

namespace App\Repository;

use App\Entity\Event;
use App\Enum\EventStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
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

    /**
     * THE public visibility rule: visitors only see events that are published and have not
     * started yet. Every public page must use this rule, so it lives in one place.
     *
     * $now is a parameter (and not read from the clock here) so that tests can fix the time,
     * and it must be in UTC because that is how dates are stored.
     *
     * @return list<Event> soonest first
     */
    public function findUpcomingPublished(\DateTimeImmutable $now, int $limit): array
    {
        return $this->createQueryBuilder('e')
            ->addSelect('v')
            ->join('e.venue', 'v')
            ->where('e.status = :status')
            ->andWhere('e.startAt > :now')
            ->setParameter('status', EventStatus::Published->value)
            ->setParameter('now', $now, Types::DATETIME_IMMUTABLE)
            ->orderBy('e.startAt', 'ASC')
            ->addOrderBy('e.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
