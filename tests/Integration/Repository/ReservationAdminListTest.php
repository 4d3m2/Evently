<?php

namespace App\Tests\Integration\Repository;

use App\Entity\Event;
use App\Entity\Reservation;
use App\Enum\ReservationStatus;
use App\Repository\ReservationRepository;
use App\Tests\CatalogBuilder;
use App\Tests\DatabaseTestCase;
use Doctrine\ORM\Tools\Pagination\Paginator;

final class ReservationAdminListTest extends DatabaseTestCase
{
    public function testWithoutFiltersEveryReservationComesBackNewestFirst(): void
    {
        $data = $this->seed();

        self::assertSame(
            [$data['third'], $data['second'], $data['first']],
            $this->references($this->repository()->paginateForAdmin(1, 10)),
        );
    }

    public function testTheEventFilterKeepsOnlyThatEventsReservations(): void
    {
        $data = $this->seed();

        $found = $this->repository()->paginateForAdmin(1, 10, $data['eventA']);

        self::assertSame([$data['third'], $data['first']], $this->references($found));
    }

    public function testTheStatusFilterSeparatesConfirmedFromCancelled(): void
    {
        $data = $this->seed();

        self::assertSame(
            [$data['second']],
            $this->references($this->repository()->paginateForAdmin(1, 10, null, ReservationStatus::Cancelled)),
        );
        self::assertSame(
            [$data['third'], $data['first']],
            $this->references($this->repository()->paginateForAdmin(1, 10, null, ReservationStatus::Confirmed)),
        );
    }

    public function testBothFiltersMustMatchAtTheSameTime(): void
    {
        $data = $this->seed();

        self::assertSame(
            [],
            $this->references($this->repository()->paginateForAdmin(1, 10, $data['eventB'], ReservationStatus::Confirmed)),
        );
        self::assertSame(
            [$data['second']],
            $this->references($this->repository()->paginateForAdmin(1, 10, $data['eventB'], ReservationStatus::Cancelled)),
        );
    }

    public function testPagesSliceTheResultButTheCountIsTheTotal(): void
    {
        $data = $this->seed();

        $pageOne = $this->repository()->paginateForAdmin(1, 2);
        $pageTwo = $this->repository()->paginateForAdmin(2, 2);

        self::assertSame([$data['third'], $data['second']], $this->references($pageOne));
        self::assertSame([$data['first']], $this->references($pageTwo));
        self::assertCount(3, $pageOne);
        self::assertCount(3, $pageTwo);
    }

    public function testThePaginatorCountFollowsTheFilter(): void
    {
        $data = $this->seed();

        self::assertCount(2, $this->repository()->paginateForAdmin(1, 1, $data['eventA']));
    }

    public function testAPageBeyondTheEndIsEmptyNotAnError(): void
    {
        $this->seed();

        $found = $this->repository()->paginateForAdmin(50, 10);

        self::assertSame([], $this->references($found));
        self::assertCount(3, $found);
    }

    public function testRelationsArriveLoadedSoTheTableCostsOneQuery(): void
    {
        $this->seed();
        // Forget everything: lazy relations would now come back as uninitialized proxies.
        $this->entityManager->clear();
        $unitOfWork = $this->entityManager->getUnitOfWork();

        foreach ($this->repository()->paginateForAdmin(1, 10) as $reservation) {
            self::assertFalse($unitOfWork->isUninitializedObject($reservation->getUser()));
            self::assertFalse($unitOfWork->isUninitializedObject($reservation->getTicketType()));
            self::assertFalse($unitOfWork->isUninitializedObject($reservation->getTicketType()->getEvent()));
        }
    }

    /**
     * Two events, two clients. Reservation order (oldest first): first, second (cancelled), third.
     *
     * @return array{eventA: Event, eventB: Event, first: string, second: string, third: string}
     */
    private function seed(): array
    {
        $alice = CatalogBuilder::user('alice@example.com');
        $bob = CatalogBuilder::user('bob@example.com');
        $venue = CatalogBuilder::venue();
        $eventA = CatalogBuilder::event($venue);
        $eventB = CatalogBuilder::event($venue);
        $ticketA = CatalogBuilder::ticketType($eventA);
        $ticketB = CatalogBuilder::ticketType($eventB);

        foreach ([$alice, $bob, $venue, $eventA, $eventB, $ticketA, $ticketB] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();

        $first = new Reservation($alice, $ticketA, 1);
        $this->entityManager->persist($first);
        $this->entityManager->flush();

        $second = new Reservation($alice, $ticketB, 2);
        $this->entityManager->persist($second);
        $this->entityManager->flush();
        $second->cancel();
        $this->entityManager->flush();

        $third = new Reservation($bob, $ticketA, 3);
        $this->entityManager->persist($third);
        $this->entityManager->flush();

        return [
            'eventA' => $eventA,
            'eventB' => $eventB,
            'first' => $first->getReference(),
            'second' => $second->getReference(),
            'third' => $third->getReference(),
        ];
    }

    /**
     * @param Paginator<Reservation> $page
     *
     * @return list<string>
     */
    private function references(Paginator $page): array
    {
        return array_map(
            static fn (Reservation $reservation): string => $reservation->getReference(),
            iterator_to_array($page, false),
        );
    }

    private function repository(): ReservationRepository
    {
        $repository = $this->entityManager->getRepository(Reservation::class);
        self::assertInstanceOf(ReservationRepository::class, $repository);

        return $repository;
    }
}
