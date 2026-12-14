<?php

namespace App\Tests\Functional\Admin;

use App\Entity\Reservation;
use App\Entity\TicketType;
use App\Entity\User;
use App\Tests\CatalogBuilder;
use App\Tests\WebDatabaseTestCase;
use Symfony\Component\DomCrawler\Crawler;

final class DashboardTest extends WebDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAsAdmin();
    }

    public function testTheFiguresMatchTheData(): void
    {
        $alice = $this->createUser('alice@example.com');
        $ticket = $this->persistTicket('Cyber Summit', true);
        $this->book($alice, $ticket, 3);
        $this->book($alice, $ticket, 2, true);

        $crawler = $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSame('2', $this->stat($crawler, 'accounts')); // alice + the logged-in administrator
        self::assertSame('1', $this->stat($crawler, 'published-events'));
        self::assertSame('1', $this->stat($crawler, 'confirmed-reservations'));
        self::assertSame('1', $this->stat($crawler, 'cancelled-reservations'));
        self::assertSame('3', $this->stat($crawler, 'tickets-sold'));
    }

    public function testDraftEventsAreNotCountedAsPublished(): void
    {
        $this->persistTicket('Live', true);
        $this->persistTicket('Draft');

        $crawler = $this->client->request('GET', '/admin');

        self::assertSame('1', $this->stat($crawler, 'published-events'));
    }

    public function testThePopularEventsTableIsRankedAndCountsConfirmedTicketsOnly(): void
    {
        $alice = $this->createUser('alice@example.com');
        $alpha = $this->persistTicket('Alpha', true);
        $beta = $this->persistTicket('Beta', true);
        $this->book($alice, $alpha, 5);
        $this->book($alice, $beta, 4);
        $this->book($alice, $beta, 6, true);

        $crawler = $this->client->request('GET', '/admin');

        $rows = $crawler->filter('tbody tr')->each(static fn (Crawler $row): array => [
            $row->filter('th')->text(),
            $row->filter('td')->eq(0)->text(),
        ]);
        self::assertSame([['Alpha', '5'], ['Beta', '4']], $rows);
    }

    public function testWithoutBookingsTheDashboardShowsZerosAndAFriendlyMessage(): void
    {
        $crawler = $this->client->request('GET', '/admin');

        self::assertResponseIsSuccessful();
        self::assertSame('1', $this->stat($crawler, 'accounts'));
        self::assertSame('0', $this->stat($crawler, 'tickets-sold'));
        self::assertSelectorTextContains('main', 'No bookings yet');
        self::assertSelectorNotExists('tbody');
    }

    public function testEventTitlesAreEscaped(): void
    {
        $payload = '<script>alert(1)</script>';
        $this->book($this->createUser('alice@example.com'), $this->persistTicket($payload, true), 1);

        $this->client->request('GET', '/admin');
        $html = (string) $this->client->getResponse()->getContent();

        self::assertStringNotContainsString($payload, $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function testTheDashboardRejectsPost(): void
    {
        $this->client->request('POST', '/admin');

        self::assertResponseStatusCodeSame(405);
    }

    private function stat(Crawler $crawler, string $key): string
    {
        return $crawler->filter('[data-stat="'.$key.'"]')->text();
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
}
