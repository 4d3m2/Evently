<?php

namespace App\Tests\Functional\Reservation;

use App\Entity\Event;
use App\Entity\Reservation;
use App\Entity\User;
use App\Enum\ReservationStatus;
use App\Tests\CatalogBuilder;
use App\Tests\WebDatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

final class MyReservationsTest extends WebDatabaseTestCase
{
    // ---- The page ----

    public function testAnonymousVisitorsAreSentToTheLoginPage(): void
    {
        $this->client->request('GET', '/reservations');

        self::assertResponseRedirects();
        self::assertStringContainsString('/login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testAnEmptyHistoryHasAFriendlyMessage(): void
    {
        $this->client->loginUser($this->createUser('alice@example.com'));

        $this->openList();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'You have no reservations yet');
    }

    public function testAReservationShowsItsDetails(): void
    {
        $alice = $this->createUser('alice@example.com');
        $reservation = $this->reserve($alice, 3, 'Cyber Summit');
        $this->client->loginUser($alice);

        $this->openList();

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', $reservation->getFormattedReference());
        self::assertSelectorTextContains('table', 'Cyber Summit');
        self::assertSelectorTextContains('table', '3 × Standard');
        self::assertSelectorTextContains('table', '75.00 EUR');
        self::assertSelectorTextContains('table', 'Confirmed');
    }

    public function testTheListShowsOnlyMyReservations(): void
    {
        $alice = $this->createUser('alice@example.com');
        $bob = $this->createUser('bob@example.com');
        $mine = $this->reserve($alice, 1, 'Alice Event');
        $his = $this->reserve($bob, 1, 'Bob Secret Event');
        $this->client->loginUser($alice);

        $this->openList();
        $html = (string) $this->client->getResponse()->getContent();

        self::assertStringContainsString($mine->getFormattedReference(), $html);
        self::assertStringNotContainsString($his->getFormattedReference(), $html);
        self::assertStringNotContainsString('Bob Secret Event', $html);
    }

    public function testACancelledReservationShowsItsStatusAndNoCancelButton(): void
    {
        $alice = $this->createUser('alice@example.com');
        $reservation = $this->reserve($alice);
        $reservation->cancel();
        $this->entityManager->flush();
        $this->client->loginUser($alice);

        $this->openList();

        self::assertSelectorTextContains('table', 'Cancelled');
        self::assertSelectorNotExists('form[action$="/cancel"]');
    }

    public function testNoCancelButtonOnceTheEventHasStarted(): void
    {
        $alice = $this->createUser('alice@example.com');
        $this->reserve($alice, 1, 'Yesterday Event', '-1 day');
        $this->client->loginUser($alice);

        $this->openList();

        self::assertSelectorTextContains('table', 'Confirmed');
        self::assertSelectorNotExists('form[action$="/cancel"]');
    }

    public function testTheCancelFormAsksForConfirmation(): void
    {
        $alice = $this->createUser('alice@example.com');
        $reservation = $this->reserve($alice);
        $this->client->loginUser($alice);

        $this->openList();

        self::assertSelectorExists('form[action="/reservations/'.$reservation->getReference().'/cancel"][data-confirm]');
    }

    public function testEventAndTicketNamesAreEscaped(): void
    {
        $payload = '<script>alert(1)</script>';
        $alice = $this->createUser('alice@example.com');
        $reservation = $this->reserve($alice, 1, $payload);
        $reservation->getTicketType()->setName($payload);
        $this->entityManager->flush();
        $this->client->loginUser($alice);

        $this->openList();
        $html = (string) $this->client->getResponse()->getContent();

        self::assertStringNotContainsString($payload, $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function testTheProfileCountsReservationsAndLinksToThem(): void
    {
        $alice = $this->createUser('alice@example.com');
        $this->reserve($alice);
        $this->client->loginUser($alice);

        $this->client->request('GET', '/profile');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'You have made 1 reservation');
        self::assertSelectorExists('main a[href="/reservations"]');
    }

    // ---- Cancelling ----

    public function testCancellingSetsTheStatusAndFreesThePlaces(): void
    {
        $alice = $this->createUser('alice@example.com');
        $reservation = $this->reserve($alice, 4);
        $this->client->loginUser($alice);
        $token = $this->cancelToken($reservation);

        $this->postCancel($reservation, $token);

        self::assertResponseRedirects('/reservations');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'cancelled');
        $stored = $this->reload($reservation);
        self::assertSame(ReservationStatus::Cancelled, $stored->getStatus());
        self::assertNotNull($stored->getCancelledAt());
        self::assertSame(0, (int) $this->entityManager->getConnection()->fetchOne("SELECT COUNT(*) FROM reservation WHERE status = 'confirmed'"));
    }

    public function testCancellingTwiceShowsAnErrorAndKeepsTheFirstCancellationTime(): void
    {
        $alice = $this->createUser('alice@example.com');
        $reservation = $this->reserve($alice);
        $this->client->loginUser($alice);
        $token = $this->cancelToken($reservation);
        $this->postCancel($reservation, $token);
        $firstTime = $this->reload($reservation)->getCancelledAt();

        $this->postCancel($reservation, $token);

        self::assertResponseRedirects('/reservations');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'already cancelled');
        self::assertEquals($firstTime, $this->reload($reservation)->getCancelledAt());
    }

    public function testCancellingAfterTheEventStartedIsRefused(): void
    {
        $alice = $this->createUser('alice@example.com');
        $reservation = $this->reserve($alice);
        $this->client->loginUser($alice);
        $token = $this->cancelToken($reservation);
        $this->makeEventStart($reservation);

        $this->postCancel($reservation, $token);

        self::assertResponseRedirects('/reservations');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'already started');
        self::assertSame(ReservationStatus::Confirmed, $this->reload($reservation)->getStatus());
    }

    // ---- Refusals ----

    public function testAMissingCsrfTokenIsForbidden(): void
    {
        $alice = $this->createUser('alice@example.com');
        $reservation = $this->reserve($alice);
        $this->client->loginUser($alice);

        $this->postCancel($reservation, null);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(ReservationStatus::Confirmed, $this->reload($reservation)->getStatus());
    }

    public function testATokenIssuedForAnotherReservationIsForbidden(): void
    {
        $alice = $this->createUser('alice@example.com');
        $one = $this->reserve($alice, 1, 'Event One');
        $two = $this->reserve($alice, 1, 'Event Two');
        $this->client->loginUser($alice);
        $tokenForOne = $this->cancelToken($one);

        $this->postCancel($two, $tokenForOne);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(ReservationStatus::Confirmed, $this->reload($two)->getStatus());
    }

    /**
     * IDOR: Alice owns a reservation, so she holds a VALID token for it, and aims it at Bob's reference.
     * Both the voter and the CSRF check answer 403 here, so this test proves the outcome (403 and
     * nothing changed); ReservationVoterTest pins down which check refuses.
     */
    public function testAnotherUsersReservationCannotBeCancelled(): void
    {
        $alice = $this->createUser('alice@example.com');
        $bob = $this->createUser('bob@example.com');
        $hers = $this->reserve($alice, 1, 'Alice Event');
        $his = $this->reserve($bob, 1, 'Bob Event');
        $this->client->loginUser($alice);
        $herToken = $this->cancelToken($hers);

        $this->postCancel($his, $herToken);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(ReservationStatus::Confirmed, $this->reload($his)->getStatus());
    }

    public function testAnAdministratorCannotCancelSomeoneElsesReservationThroughThisRoute(): void
    {
        $admin = $this->createUser('admin@example.com', roles: ['ROLE_ADMIN']);
        $bob = $this->createUser('bob@example.com');
        $adminOwn = $this->reserve($admin, 1, 'Admin Event');
        $his = $this->reserve($bob, 1, 'Bob Event');
        $this->client->loginUser($admin);
        $adminToken = $this->cancelToken($adminOwn);

        $this->postCancel($his, $adminToken);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(ReservationStatus::Confirmed, $this->reload($his)->getStatus());
    }

    public function testAnonymousCancelRequestsAreSentToTheLoginPage(): void
    {
        $bob = $this->createUser('bob@example.com');
        $reservation = $this->reserve($bob);

        $this->postCancel($reservation, null);

        self::assertResponseRedirects();
        self::assertStringContainsString('/login', (string) $this->client->getResponse()->headers->get('Location'));
        self::assertSame(ReservationStatus::Confirmed, $this->reload($reservation)->getStatus());
    }

    public function testTheCancelRouteRejectsGet(): void
    {
        $alice = $this->createUser('alice@example.com');
        $reservation = $this->reserve($alice);
        $this->client->loginUser($alice);

        $this->client->request('GET', '/reservations/'.$reservation->getReference().'/cancel');

        self::assertResponseStatusCodeSame(405);
        self::assertSame(ReservationStatus::Confirmed, $this->reload($reservation)->getStatus());
    }

    public function testAWellFormedButUnknownReferenceIsA404(): void
    {
        $this->client->loginUser($this->createUser('alice@example.com'));

        $this->client->request('POST', '/reservations/0123456789ABCDEF/cancel', ['_token' => 'x']);

        self::assertResponseStatusCodeSame(404);
    }

    #[DataProvider('malformedReferences')]
    public function testMalformedReferencesAreA404(string $reference): void
    {
        $this->client->loginUser($this->createUser('alice@example.com'));

        $this->client->request('POST', '/reservations/'.$reference.'/cancel', ['_token' => 'x']);

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedReferences(): iterable
    {
        yield 'lowercase' => ['0123456789abcdef'];
        yield 'too short' => ['ABC'];
        yield 'too long' => ['0123456789ABCDEF0'];
        yield 'not hexadecimal' => ['ZZZZZZZZZZZZZZZZ'];
        yield 'an SQL fragment' => ['1%27%20OR%20%271%27%3D%271'];
    }

    // ---- Helpers ----

    private function reserve(User $user, int $quantity = 2, string $title = 'Cyber Summit', string $starts = '+30 days'): Reservation
    {
        $venue = CatalogBuilder::venue();
        $start = new \DateTimeImmutable($starts, new \DateTimeZone('UTC'));
        $event = CatalogBuilder::event($venue, $title)->setStartAt($start)->setEndAt($start->modify('+2 hours'));
        $ticketType = CatalogBuilder::ticketType($event); // "Standard", 25.00, 100 places
        $event->publish();
        $reservation = new Reservation($user, $ticketType, $quantity);

        foreach ([$venue, $event, $ticketType, $reservation] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();

        return $reservation;
    }

    private function openList(): Crawler
    {
        $this->entityManager->clear();

        return $this->client->request('GET', '/reservations');
    }

    /** The real flow: the token comes from the rendered cancel form. */
    private function cancelToken(Reservation $reservation): string
    {
        $selector = 'form[action="/reservations/'.$reservation->getReference().'/cancel"] input[name="_token"]';
        $token = $this->openList()->filter($selector)->attr('value');
        self::assertIsString($token);

        return $token;
    }

    private function postCancel(Reservation $reservation, ?string $token): void
    {
        $reference = $reservation->getReference();
        $this->entityManager->clear();
        $this->client->request('POST', '/reservations/'.$reference.'/cancel', null === $token ? [] : ['_token' => $token]);
    }

    private function reload(Reservation $reservation): Reservation
    {
        $reference = $reservation->getReference();
        $this->entityManager->clear();
        $stored = $this->entityManager->getRepository(Reservation::class)->findOneBy(['reference' => $reference]);
        self::assertInstanceOf(Reservation::class, $stored);

        return $stored;
    }

    private function makeEventStart(Reservation $reservation): void
    {
        $eventId = $reservation->getTicketType()->getEvent()?->getId();
        $this->entityManager->clear();
        $event = $this->entityManager->find(Event::class, $eventId);
        self::assertInstanceOf(Event::class, $event);
        $event->setStartAt(new \DateTimeImmutable('-1 hour', new \DateTimeZone('UTC')));
        $this->entityManager->flush();
    }
}
