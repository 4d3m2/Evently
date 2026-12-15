<?php

namespace App\Tests\Integration\Repository;

use App\Dto\PopularEvent;
use App\Entity\Event;
use App\Entity\Reservation;
use App\Entity\TicketType;
use App\Entity\User;
use App\Repository\EventRepository;
use App\Repository\ReservationRepository;
use App\Tests\CatalogBuilder;
use App\Tests\DatabaseTestCase;

final class DashboardStatisticsTest extends DatabaseTestCase
{
    public function testWithNothingBookedEveryFigureIsZeroNotNull(): void
    {
        $totals = $this->reservations()->totals();

        self::assertSame(0, $totals->confirmed);
        self::assertSame(0, $totals->cancelled);
        self::assertSame(0, $totals->ticketsSold);
        self::assertSame([], $this->reservations()->mostBookedEvents(5));
    }

    public function testTotalsCountConfirmedAndCancelledSeparatelyAndTicketsOnlyWhenConfirmed(): void
    {
        $this->seed();

        $totals = $this->reservations()->totals();

        self::assertSame(3, $totals->confirmed);
        self::assertSame(2, $totals->cancelled);
        self::assertSame(9, $totals->ticketsSold); // 2 + 3 + 4: the cancelled 6 and 5 do not count
    }

    public function testMostBookedEventsAreRankedByConfirmedTicketsAndSkipCancelledOnlyEvents(): void
    {
        $this->seed();

        self::assertSame(
            [['Alpha', 5, 2], ['Beta', 4, 1]],
            $this->rows($this->reservations()->mostBookedEvents(5)),
        );
    }

    public function testTheLimitKeepsOnlyTheBestEvents(): void
    {
        $this->seed();

        self::assertSame([['Alpha', 5, 2]], $this->rows($this->reservations()->mostBookedEvents(1)));
    }

    public function testATieIsBrokenByTheOlderEvent(): void
    {
        $alice = $this->persistUser('alice@example.com');
        $first = $this->persistTicket('Tie First');
        $second = $this->persistTicket('Tie Second');
        $this->book($alice, $second, 3);
        $this->book($alice, $first, 3);

        self::assertSame(
            [['Tie First', 3, 1], ['Tie Second', 3, 1]],
            $this->rows($this->reservations()->mostBookedEvents(5)),
        );
    }

    public function testOnlyPublishedEventsAreCounted(): void
    {
        $this->persistTicket('Live', true);
        $draft = $this->persistTicket('Draft');
        self::assertInstanceOf(Event::class, $draft->getEvent());
        self::assertFalse($draft->getEvent()->isPublished());

        $events = $this->entityManager->getRepository(Event::class);
        self::assertInstanceOf(EventRepository::class, $events);

        self::assertSame(1, $events->countPublished());
    }

    /** Alpha: 2 + 3 confirmed. Beta: 4 confirmed, 6 cancelled. Gamma: 5 cancelled only. */
    private function seed(): void
    {
        $alice = $this->persistUser('alice@example.com');
        $bob = $this->persistUser('bob@example.com');
        $alpha = $this->persistTicket('Alpha');
        $beta = $this->persistTicket('Beta');
        $gamma = $this->persistTicket('Gamma');

        $this->book($alice, $alpha, 2);
        $this->book($bob, $alpha, 3);
        $this->book($alice, $beta, 4);
        $this->book($alice, $beta, 6, true);
        $this->book($bob, $gamma, 5, true);
    }

    private function persistUser(string $email): User
    {
        $user = CatalogBuilder::user($email);
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    private function persistTicket(string $title, bool $published = false): TicketType
    {
        $venue = CatalogBuilder::venue();
        $event = CatalogBuilder::event($venue, $title);
        $ticketType = CatalogBuilder::ticketType($event);
        if ($published) {
            $event->publish();
        }

        foreach ([$venue, $event, $ticketType] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();

        return $ticketType;
    }

    private function book(User $user, TicketType $ticketType, int $quantity, bool $cancelled = false): void
    {
        $reservation = new Reservation($user, $ticketType, $quantity);
        $this->entityManager->persist($reservation);
        $this->entityManager->flush();

        if ($cancelled) {
            $reservation->cancel();
            $this->entityManager->flush();
        }
    }

    /**
     * @param list<PopularEvent> $ranking
     *
     * @return list<array{string, int, int}>
     */
    private function rows(array $ranking): array
    {
        return array_map(
            static fn (PopularEvent $row): array => [$row->title, $row->ticketsSold, $row->reservations],
            $ranking,
        );
    }

    private function reservations(): ReservationRepository
    {
        $repository = $this->entityManager->getRepository(Reservation::class);
        self::assertInstanceOf(ReservationRepository::class, $repository);

        return $repository;
    }
}
