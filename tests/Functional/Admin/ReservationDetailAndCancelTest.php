<?php

namespace App\Tests\Functional\Admin;

use App\Entity\Event;
use App\Entity\Reservation;
use App\Entity\User;
use App\Enum\ReservationStatus;
use App\Tests\CatalogBuilder;
use App\Tests\WebDatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ReservationDetailAndCancelTest extends WebDatabaseTestCase
{
    // ---- The detail page ----

    public function testTheDetailPageShowsEverythingAboutTheReservation(): void
    {
        $this->loginAsAdmin();
        $reservation = $this->reserve($this->createUser('alice@example.com', [], true, 'Alice Martin'), 2, 'Cyber Summit');

        $this->client->request('GET', $this->showUrl($reservation));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', $reservation->getFormattedReference());
        foreach (['Alice Martin', 'alice@example.com', 'Cyber Summit', '2 × Standard', '25.00 EUR', '50.00 EUR', 'Confirmed'] as $expected) {
            self::assertSelectorTextContains('dl', $expected);
        }
    }

    public function testTheListLinksToTheDetailPage(): void
    {
        $this->loginAsAdmin();
        $reservation = $this->reserve($this->createUser('alice@example.com'));

        $this->client->request('GET', '/admin/reservations');

        self::assertSelectorExists('tbody a[href="'.$this->showUrl($reservation).'"]');
    }

    public function testAStartedEventOffersNoCancelButton(): void
    {
        $this->loginAsAdmin();
        $reservation = $this->reserve($this->createUser('alice@example.com'), 1, 'Yesterday Event', '-1 day');

        $this->client->request('GET', $this->showUrl($reservation));

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'already started');
        self::assertSelectorNotExists('form[action$="/cancel"]');
    }

    public function testACancelledReservationOffersNoCancelButton(): void
    {
        $this->loginAsAdmin();
        $reservation = $this->reserve($this->createUser('alice@example.com'));
        $reservation->cancel();
        $this->entityManager->flush();

        $this->client->request('GET', $this->showUrl($reservation));

        self::assertSelectorTextContains('dl', 'Cancelled');
        self::assertSelectorNotExists('form[action$="/cancel"]');
    }

    public function testNamesAreEscapedOnTheDetailPage(): void
    {
        $this->loginAsAdmin();
        $payload = '<script>alert(1)</script>';
        $reservation = $this->reserve($this->createUser('x@example.com', [], true, $payload), 1, $payload);

        $this->client->request('GET', $this->showUrl($reservation));
        $html = (string) $this->client->getResponse()->getContent();

        self::assertStringNotContainsString($payload, $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    // ---- Cancelling ----

    public function testAnAdminCanCancelAReservationAndThePlacesAreFreed(): void
    {
        $this->loginAsAdmin();
        $reservation = $this->reserve($this->createUser('alice@example.com'), 4);
        $token = $this->tokenFrom($this->showUrl($reservation), $this->cancelUrl($reservation));

        $this->postCancel($reservation, $token);

        self::assertResponseRedirects($this->showUrl($reservation));
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'cancelled');
        $stored = $this->reload($reservation);
        self::assertSame(ReservationStatus::Cancelled, $stored->getStatus());
        self::assertNotNull($stored->getCancelledAt());
        self::assertSame(0, (int) $this->entityManager->getConnection()->fetchOne("SELECT COUNT(*) FROM reservation WHERE status = 'confirmed'"));
    }

    public function testCancellingOneReservationLeavesTheOthersAlone(): void
    {
        $this->loginAsAdmin();
        $alice = $this->createUser('alice@example.com');
        $target = $this->reserve($alice, 1, 'Event One');
        $other = $this->reserve($alice, 1, 'Event Two');
        $token = $this->tokenFrom($this->showUrl($target), $this->cancelUrl($target));

        $this->postCancel($target, $token);

        self::assertSame(ReservationStatus::Cancelled, $this->reload($target)->getStatus());
        self::assertSame(ReservationStatus::Confirmed, $this->reload($other)->getStatus());
    }

    public function testCancellingTwiceShowsAnErrorAndKeepsTheFirstCancellationTime(): void
    {
        $this->loginAsAdmin();
        $reservation = $this->reserve($this->createUser('alice@example.com'));
        $token = $this->tokenFrom($this->showUrl($reservation), $this->cancelUrl($reservation));
        $this->postCancel($reservation, $token);
        $firstTime = $this->reload($reservation)->getCancelledAt();

        $this->postCancel($reservation, $token);

        self::assertResponseRedirects($this->showUrl($reservation));
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'already cancelled');
        self::assertEquals($firstTime, $this->reload($reservation)->getCancelledAt());
    }

    public function testCancellingAfterTheEventStartedIsRefusedForAdministratorsToo(): void
    {
        $this->loginAsAdmin();
        $reservation = $this->reserve($this->createUser('alice@example.com'));
        $token = $this->tokenFrom($this->showUrl($reservation), $this->cancelUrl($reservation));
        $this->makeEventStart($reservation);

        $this->postCancel($reservation, $token);

        self::assertResponseRedirects($this->showUrl($reservation));
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="alert"]', 'already started');
        self::assertSame(ReservationStatus::Confirmed, $this->reload($reservation)->getStatus());
    }

    // ---- CSRF ----

    public function testAMissingCsrfTokenIsForbidden(): void
    {
        $this->loginAsAdmin();
        $reservation = $this->reserve($this->createUser('alice@example.com'));

        $this->postCancel($reservation, null);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(ReservationStatus::Confirmed, $this->reload($reservation)->getStatus());
    }

    public function testATokenIssuedForAnotherReservationIsForbidden(): void
    {
        $this->loginAsAdmin();
        $alice = $this->createUser('alice@example.com');
        $one = $this->reserve($alice, 1, 'Event One');
        $two = $this->reserve($alice, 1, 'Event Two');
        $tokenForOne = $this->tokenFrom($this->showUrl($one), $this->cancelUrl($one));

        $this->postCancel($two, $tokenForOne);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(ReservationStatus::Confirmed, $this->reload($two)->getStatus());
    }

    public function testTheClientCancelTokenDoesNotWorkOnTheAdminRoute(): void
    {
        $admin = $this->loginAsAdmin();
        $own = $this->reserve($admin, 1, 'Admin Event');
        $clientToken = $this->tokenFrom('/reservations', '/reservations/'.$own->getReference().'/cancel');

        $this->postCancel($own, $clientToken);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(ReservationStatus::Confirmed, $this->reload($own)->getStatus());
    }

    // ---- Who may use these routes ----

    public function testAnonymousVisitorsAreSentToTheLoginPage(): void
    {
        $reservation = $this->reserve($this->createUser('alice@example.com'));

        $this->client->request('GET', $this->showUrl($reservation));
        self::assertResponseRedirects();
        self::assertStringEndsWith('/login', (string) $this->client->getResponse()->headers->get('Location'));

        $this->postCancel($reservation, null);
        self::assertResponseRedirects();
        self::assertSame(ReservationStatus::Confirmed, $this->reload($reservation)->getStatus());
    }

    public function testAnOrdinaryUserCannotOpenTheDetailPage(): void
    {
        $alice = $this->createUser('alice@example.com');
        $reservation = $this->reserve($alice);
        $this->client->loginUser($alice);

        $this->client->request('GET', $this->showUrl($reservation));

        self::assertResponseStatusCodeSame(403);
    }

    public function testAnOrdinaryUserCannotCancelThroughTheAdminRoute(): void
    {
        $alice = $this->createUser('alice@example.com');
        $reservation = $this->reserve($alice);
        $this->client->loginUser($alice);
        $herToken = $this->tokenFrom('/reservations', '/reservations/'.$reservation->getReference().'/cancel');

        $this->postCancel($reservation, $herToken);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(ReservationStatus::Confirmed, $this->reload($reservation)->getStatus());
    }

    public function testAnOrdinaryUserGetsA403EvenForAReferenceThatDoesNotExist(): void
    {
        $this->client->loginUser($this->createUser('alice@example.com'));

        $this->client->request('GET', '/admin/reservations/0123456789ABCDEF');
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', '/admin/reservations/0123456789ABCDEF/cancel', ['_token' => 'x']);
        self::assertResponseStatusCodeSame(403);
    }

    // ---- Tampered URLs ----

    public function testTheCancelRouteRejectsGet(): void
    {
        $this->loginAsAdmin();
        $reservation = $this->reserve($this->createUser('alice@example.com'));

        $this->client->request('GET', $this->cancelUrl($reservation));

        self::assertResponseStatusCodeSame(405);
        self::assertSame(ReservationStatus::Confirmed, $this->reload($reservation)->getStatus());
    }

    public function testAWellFormedButUnknownReferenceIsA404(): void
    {
        $this->loginAsAdmin();

        $this->client->request('GET', '/admin/reservations/0123456789ABCDEF');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('POST', '/admin/reservations/0123456789ABCDEF/cancel', ['_token' => 'x']);
        self::assertResponseStatusCodeSame(404);
    }

    #[DataProvider('malformedReferences')]
    public function testMalformedReferencesAreA404(string $reference): void
    {
        $this->loginAsAdmin();

        $this->client->request('GET', '/admin/reservations/'.$reference);
        self::assertResponseStatusCodeSame(404);

        $this->client->request('POST', '/admin/reservations/'.$reference.'/cancel', ['_token' => 'x']);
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

    private function showUrl(Reservation $reservation): string
    {
        return '/admin/reservations/'.$reservation->getReference();
    }

    private function cancelUrl(Reservation $reservation): string
    {
        return $this->showUrl($reservation).'/cancel';
    }

    /** The real flow: the token comes from the rendered form of a real page. */
    private function tokenFrom(string $page, string $formAction): string
    {
        $this->entityManager->clear();
        $token = $this->client->request('GET', $page)
            ->filter('form[action="'.$formAction.'"] input[name="_token"]')
            ->attr('value');
        self::assertIsString($token);

        return $token;
    }

    private function postCancel(Reservation $reservation, ?string $token): void
    {
        $url = $this->cancelUrl($reservation);
        $this->entityManager->clear();
        $this->client->request('POST', $url, null === $token ? [] : ['_token' => $token]);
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
