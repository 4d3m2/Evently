<?php

namespace App\Tests\Functional\Admin;

use App\Entity\Event;
use App\Entity\Reservation;
use App\Entity\TicketType;
use App\Entity\User;
use App\Enum\ReservationStatus;
use App\Tests\CatalogBuilder;
use App\Tests\WebDatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

final class ReservationListTest extends WebDatabaseTestCase
{
    public function testTheListShowsEveryReservationNewestFirst(): void
    {
        $this->loginAsAdmin();
        ['ticketA' => $ticketA, 'ticketB' => $ticketB] = $this->persistTwoEvents();
        $alice = $this->createUser('alice@example.com');
        $first = $this->reserve($alice, $ticketA);
        $second = $this->reserve($alice, $ticketB);
        $third = $this->reserve($this->createUser('bob@example.com'), $ticketA);

        $crawler = $this->client->request('GET', '/admin/reservations');

        self::assertResponseIsSuccessful();
        self::assertSame(
            [$third->getFormattedReference(), $second->getFormattedReference(), $first->getFormattedReference()],
            $this->references($crawler),
        );
    }

    public function testTheEventFilterKeepsOnlyThatEvent(): void
    {
        $this->loginAsAdmin();
        ['eventA' => $eventA, 'ticketA' => $ticketA, 'ticketB' => $ticketB] = $this->persistTwoEvents();
        $alice = $this->createUser('alice@example.com');
        $first = $this->reserve($alice, $ticketA);
        $this->reserve($alice, $ticketB);

        $crawler = $this->client->request('GET', '/admin/reservations?event='.$eventA->getId());

        self::assertResponseIsSuccessful();
        self::assertSame([$first->getFormattedReference()], $this->references($crawler));
    }

    public function testTheStatusFilterKeepsOnlyThatStatus(): void
    {
        $this->loginAsAdmin();
        ['ticketA' => $ticketA] = $this->persistTwoEvents();
        $alice = $this->createUser('alice@example.com');
        $this->reserve($alice, $ticketA);
        $cancelled = $this->reserve($alice, $ticketA, 1, true);

        $crawler = $this->client->request('GET', '/admin/reservations?status='.ReservationStatus::Cancelled->value);

        self::assertResponseIsSuccessful();
        self::assertSame([$cancelled->getFormattedReference()], $this->references($crawler));
    }

    public function testBothFiltersApplyAtTheSameTime(): void
    {
        $this->loginAsAdmin();
        ['eventA' => $eventA, 'ticketA' => $ticketA, 'ticketB' => $ticketB] = $this->persistTwoEvents();
        $alice = $this->createUser('alice@example.com');
        $this->reserve($alice, $ticketA);
        $wanted = $this->reserve($alice, $ticketA, 1, true);
        $this->reserve($alice, $ticketB, 1, true);

        $crawler = $this->client->request(
            'GET',
            '/admin/reservations?event='.$eventA->getId().'&status='.ReservationStatus::Cancelled->value,
        );

        self::assertSame([$wanted->getFormattedReference()], $this->references($crawler));
    }

    public function testPagingKeepsTheFilter(): void
    {
        $this->loginAsAdmin();
        ['eventA' => $eventA, 'ticketA' => $ticketA, 'ticketB' => $ticketB] = $this->persistTwoEvents();
        $alice = $this->createUser('alice@example.com');
        for ($number = 0; $number < 16; ++$number) {
            $this->reserve($alice, $ticketA);
        }
        $this->reserve($alice, $ticketB);

        $firstPage = $this->client->request('GET', '/admin/reservations?event='.$eventA->getId());
        self::assertCount(15, $this->references($firstPage));
        self::assertSelectorExists('a.page-link[href*="event='.$eventA->getId().'"]');

        $secondPage = $this->client->request('GET', '/admin/reservations?event='.$eventA->getId().'&page=2');
        self::assertCount(1, $this->references($secondPage)); // 16 for this event: the other event's one is not counted
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidFilters(): iterable
    {
        yield 'event is text' => ['event=abc'];
        yield 'event does not exist' => ['event=999999'];
        yield 'event is zero' => ['event=0'];
        yield 'event overflows an integer' => ['event=99999999999999999999'];
        yield 'event is an array' => ['event%5B%5D=1'];
        yield 'status is unknown' => ['status=hacked'];
        yield 'status is an array' => ['status%5B%5D=confirmed'];
        yield 'status is an injection attempt' => ['status=confirmed%27%20OR%20%271%27%3D%271'];
    }

    #[DataProvider('invalidFilters')]
    public function testInvalidFiltersAreIgnoredWithANoticeAndNeverBreakThePage(string $query): void
    {
        $this->loginAsAdmin();
        ['ticketA' => $ticketA] = $this->persistTwoEvents();
        $alice = $this->createUser('alice@example.com');
        $this->reserve($alice, $ticketA);
        $this->reserve($alice, $ticketA);

        $crawler = $this->client->request('GET', '/admin/reservations?'.$query);

        self::assertResponseStatusCodeSame(200);
        self::assertCount(2, $this->references($crawler));
        self::assertSelectorTextContains('[role="alert"]', 'ignored');
    }

    public function testEmptyFilterFieldsMeanNoFilter(): void
    {
        $this->loginAsAdmin();
        ['ticketA' => $ticketA] = $this->persistTwoEvents();
        $alice = $this->createUser('alice@example.com');
        $this->reserve($alice, $ticketA);
        $this->reserve($alice, $ticketA, 1, true);

        $crawler = $this->client->request('GET', '/admin/reservations?event=&status=&page=');

        self::assertResponseIsSuccessful();
        self::assertCount(2, $this->references($crawler));
        self::assertSelectorNotExists('[role="alert"]');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function garbagePages(): iterable
    {
        yield 'text' => ['page=abc'];
        yield 'negative' => ['page=-5'];
        yield 'zero' => ['page=0'];
        yield 'beyond any real page' => ['page=99999999999'];
        yield 'array' => ['page%5B%5D=1'];
    }

    #[DataProvider('garbagePages')]
    public function testAGarbagePageNumberStillShowsAPage(string $query): void
    {
        $this->loginAsAdmin();
        ['ticketA' => $ticketA] = $this->persistTwoEvents();
        $alice = $this->createUser('alice@example.com');
        $this->reserve($alice, $ticketA);
        $this->reserve($alice, $ticketA);

        $crawler = $this->client->request('GET', '/admin/reservations?'.$query);

        self::assertResponseStatusCodeSame(200);
        self::assertCount(2, $this->references($crawler));
    }

    public function testClientNamesAreEscaped(): void
    {
        $this->loginAsAdmin();
        ['ticketA' => $ticketA] = $this->persistTwoEvents();
        $this->reserve($this->createUser('x@example.com', [], true, '<script>alert(1)</script>'), $ticketA);

        $this->client->request('GET', '/admin/reservations');
        $html = (string) $this->client->getResponse()->getContent();

        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function testTheRouteRejectsPostRequests(): void
    {
        $this->loginAsAdmin();

        $this->client->request('POST', '/admin/reservations');

        self::assertResponseStatusCodeSame(405);
    }

    public function testAnonymousVisitorsAreSentToTheLoginPage(): void
    {
        $this->client->request('GET', '/admin/reservations');

        self::assertResponseRedirects();
        self::assertStringEndsWith('/login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testAnOrdinaryUserIsRefused(): void
    {
        $this->client->loginUser($this->createUser('alice@example.com'));

        $this->client->request('GET', '/admin/reservations');

        self::assertResponseStatusCodeSame(403);
    }

    /**
     * @return array{eventA: Event, eventB: Event, ticketA: TicketType, ticketB: TicketType}
     */
    private function persistTwoEvents(): array
    {
        $venue = CatalogBuilder::venue();
        $eventA = CatalogBuilder::event($venue);
        $eventB = CatalogBuilder::event($venue);
        $ticketA = CatalogBuilder::ticketType($eventA);
        $ticketB = CatalogBuilder::ticketType($eventB);

        foreach ([$venue, $eventA, $eventB, $ticketA, $ticketB] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();

        return ['eventA' => $eventA, 'eventB' => $eventB, 'ticketA' => $ticketA, 'ticketB' => $ticketB];
    }

    private function reserve(User $user, TicketType $ticketType, int $quantity = 1, bool $cancelled = false): Reservation
    {
        $reservation = new Reservation($user, $ticketType, $quantity);
        $this->entityManager->persist($reservation);
        $this->entityManager->flush();

        if ($cancelled) {
            $reservation->cancel();
            $this->entityManager->flush();
        }

        return $reservation;
    }

    /**
     * @return list<string> the formatted reference of every row of the table
     */
    private function references(Crawler $crawler): array
    {
        return $crawler->filter('tbody tr')->each(
            static fn (Crawler $row): string => $row->filter('th')->text(),
        );
    }
}
