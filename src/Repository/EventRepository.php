<?php

namespace App\Repository;

use App\Dto\EventFilter;
use App\Entity\Event;
use App\Enum\EventStatus;
use App\Util\LikeEscaper;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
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
     * @return list<Event> the next published events, soonest first
     */
    public function findUpcomingPublished(\DateTimeImmutable $now, int $limit): array
    {
        return $this->visibleToVisitors($now)
            ->addSelect('v')
            ->orderBy('e.startAt', 'ASC')
            ->addOrderBy('e.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * One page of the public event list, narrowed by the visitor's (already validated) filters.
     *
     * Every value reaches the database through setParameter(). The only thing that is not a
     * parameter is the sort direction, and it comes from the EventSort enum, never from the request.
     *
     * @return Paginator<Event>
     */
    public function paginatePublic(EventFilter $filter, \DateTimeImmutable $now, int $page, int $perPage): Paginator
    {
        $builder = $this->visibleToVisitors($now)->addSelect('v');
        $utc = new \DateTimeZone('UTC');

        $text = null === $filter->q ? '' : mb_strtolower(trim($filter->q));
        if ('' !== $text) {
            $builder
                ->andWhere(\sprintf(
                    "(LOWER(e.title) LIKE :term ESCAPE '%1\$s' OR LOWER(e.description) LIKE :term ESCAPE '%1\$s')",
                    LikeEscaper::ESCAPE_CHARACTER,
                ))
                ->setParameter('term', '%'.LikeEscaper::escape($text).'%');
        }

        $category = $filter->category;
        if (null !== $category) {
            $builder->andWhere('e.category = :category')->setParameter('category', $category->value);
        }

        $city = $filter->city;
        if (null !== $city && '' !== $city) {
            $builder->andWhere('v.city = :city')->setParameter('city', $city);
        }

        // Dates are stored in UTC and Doctrine does not convert them, so we convert here.
        $from = $filter->from;
        if (null !== $from) {
            $builder->andWhere('e.startAt >= :from')
                ->setParameter('from', $from->setTimezone($utc), Types::DATETIME_IMMUTABLE);
        }

        $to = $filter->to;
        if (null !== $to) {
            // "to" is a day, and the whole day counts: events strictly before the next midnight.
            $builder->andWhere('e.startAt < :until')
                ->setParameter('until', $to->modify('+1 day')->setTimezone($utc), Types::DATETIME_IMMUTABLE);
        }

        $direction = $filter->effectiveSort()->direction();
        $query = $builder
            ->orderBy('e.startAt', $direction)
            ->addOrderBy('e.id', $direction)
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage)
            ->getQuery();

        return new Paginator($query, false);
    }

    /**
     * Cities that currently have at least one event visitors can see (for the city filter).
     *
     * @return list<string>
     */
    public function findCitiesWithUpcomingEvents(\DateTimeImmutable $now): array
    {
        $cities = $this->visibleToVisitors($now)
            ->select('DISTINCT v.city')
            ->orderBy('v.city', 'ASC')
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_map(static fn (mixed $city): string => (string) $city, $cities));
    }

    /**
     * One event with its venue and its ticket types, loaded by a single query.
     *
     * It applies NO visibility rule on purpose: the caller decides who may see a draft.
     */
    public function findOneWithDetails(int $id): ?Event
    {
        return $this->createQueryBuilder('e')
            ->addSelect('v', 't')
            ->join('e.venue', 'v')
            ->leftJoin('e.ticketTypes', 't')
            ->where('e.id = :id')
            ->setParameter('id', $id)
            ->orderBy('t.priceInCents', 'ASC')
            ->addOrderBy('t.name', 'ASC')
            ->addOrderBy('t.id', 'ASC')
            ->getQuery()
            ->getOneOrNullResult();
    }

    /** Events with the Published status (past ones included): a plain COUNT, nothing is loaded. */
    public function countPublished(): int
    {
        return (int) $this->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->where('e.status = :status')
            ->setParameter('status', EventStatus::Published->value)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * THE public visibility rule: visitors only see events that are published and have not
     * started yet. Every public query starts from here, so the rule lives in one place.
     *
     * $now is a parameter (and not read from the clock here) so that tests can fix the time,
     * and it must be in UTC because that is how dates are stored.
     */
    private function visibleToVisitors(\DateTimeImmutable $now): QueryBuilder
    {
        return $this->createQueryBuilder('e')
            ->join('e.venue', 'v')
            ->where('e.status = :status')
            ->andWhere('e.startAt > :now')
            ->setParameter('status', EventStatus::Published->value)
            ->setParameter('now', $now, Types::DATETIME_IMMUTABLE);
    }
}
