<?php

namespace App\Tests\Functional\Reservation;

use App\Entity\Event;
use App\Entity\Reservation;
use App\Entity\TicketType;
use App\Enum\ReservationStatus;
use App\Tests\CatalogBuilder;
use App\Tests\WebDatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

final class ReserveTicketsTest extends WebDatabaseTestCase
{
    // ---- What each kind of visitor sees ----

    public function testAnonymousVisitorsSeeALoginLinkInsteadOfTheForm(): void
    {
        $this->open($this->createEvent());

        self::assertSelectorNotExists('#reserve form');
        self::assertSelectorTextContains('#reserve', 'Log in');
    }

    public function testALoggedInUserSeesTheFormWithTheAvailableTicketTypes(): void
    {
        $event = $this->createEvent();
        $this->loginAsAlice();

        $this->open($event);

        self::assertSelectorExists('#reserve form[method="post"][action="/events/'.$event->getId().'/reserve"]');
        self::assertSelectorExists('#reserve input[name="_token"]');
        self::assertSelectorExists('#reserve select[name="ticket_type"] option');
        self::assertSelectorExists('#reserve input[name="quantity"][min="1"][max="'.Reservation::MAX_QUANTITY.'"]');
    }

    public function testTheReserveFormCarriesTheDoubleSubmitGuard(): void
    {
        $event = $this->createEvent();
        $this->loginAsAlice();

        $this->open($event);

        self::assertSelectorExists('#reserve form[data-prevent-double-submit]');
    }

    public function testNoFormWhenEverythingIsSoldOut(): void
    {
        $event = $this->createEvent(capacity: 1);
        $buyer = CatalogBuilder::user('buyer@example.com');
        $this->entityManager->persist($buyer);
        $this->entityManager->persist(new Reservation($buyer, $this->standard($event), 1));
        $this->entityManager->flush();
        $this->loginAsAlice();

        $this->open($event);

        self::assertSelectorNotExists('#reserve form');
        self::assertSelectorTextContains('#reserve', 'sold out');
    }

    public function testNoFormOnceTheEventHasStarted(): void
    {
        $event = $this->createEvent(starts: '-1 day');
        $this->loginAsAlice();

        $this->open($event);

        self::assertSelectorNotExists('#reserve');
    }

    public function testTicketTypeNamesInTheFormAreEscaped(): void
    {
        $payload = '<script>alert(1)</script>';
        $event = $this->createEvent();
        $this->standard($event)->setName($payload);
        $this->entityManager->flush();
        $this->loginAsAlice();

        $crawler = $this->open($event);

        self::assertStringNotContainsString('<script>alert(1)</script>', (string) $this->client->getResponse()->getContent());
        self::assertStringContainsString($payload, $crawler->filter('#reserve option')->text());
    }

    // ---- Reserving ----

    public function testReservingCreatesAConfirmedReservationAndShowsItsReference(): void
    {
        $event = $this->createEvent();
        $this->loginAsAlice();
        $token = $this->token($event);

        $this->post($event, $token, ['quantity' => '3']);

        self::assertResponseRedirects('/events/'.$event->getId());
        $reservation = $this->onlyReservation();
        self::assertSame(3, $reservation->getQuantity());
        self::assertSame(ReservationStatus::Confirmed, $reservation->getStatus());
        self::assertSame('alice@example.com', $reservation->getUser()->getEmail());

        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Reservation confirmed');
        self::assertSelectorTextContains('body', $reservation->getFormattedReference());
    }

    public function testForgedExtraFieldsAreIgnored(): void
    {
        $event = $this->createEvent();
        $this->loginAsAlice();
        $token = $this->token($event);

        $this->post($event, $token, [
            'status' => 'cancelled',
            'unitPriceInCents' => '1',
            'unit_price_in_cents' => '1',
            'user' => '999999',
            'reference' => 'AAAAAAAAAAAAAAAA',
        ]);

        $reservation = $this->onlyReservation();
        self::assertSame(ReservationStatus::Confirmed, $reservation->getStatus());
        self::assertSame(2500, $reservation->getUnitPriceInCents());
        self::assertSame('alice@example.com', $reservation->getUser()->getEmail());
        self::assertNotSame('AAAAAAAAAAAAAAAA', $reservation->getReference());
    }

    public function testAReservationBeyondTheRemainingCapacityIsRejectedWithAMessage(): void
    {
        $event = $this->createEvent(capacity: 1);
        $this->loginAsAlice();
        $token = $this->token($event);
        $this->post($event, $token, ['quantity' => '1']);

        $this->post($event, $token, ['quantity' => '1']); // the form is gone once sold out, but the token still works

        self::assertResponseRedirects('/events/'.$event->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Not enough places');
        self::assertSame(1, $this->countReservations());
    }

    public function testAnEventThatStartsWhileTheFormIsOpenIsRejected(): void
    {
        $event = $this->createEvent();
        $this->loginAsAlice();
        $token = $this->token($event);

        $fresh = $this->entityManager->find(Event::class, $event->getId());
        self::assertInstanceOf(Event::class, $fresh);
        $fresh->setStartAt(new \DateTimeImmutable('-1 hour', new \DateTimeZone('UTC')));
        $this->entityManager->flush();

        $this->post($event, $token);

        self::assertResponseRedirects('/events/'.$event->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Reservations are not available');
        self::assertSame(0, $this->countReservations());
    }

    // ---- Refusals ----

    public function testAnonymousPostsAreSentToTheLoginPage(): void
    {
        $event = $this->createEvent();

        $this->post($event, null);

        self::assertResponseRedirects();
        self::assertStringContainsString('/login', (string) $this->client->getResponse()->headers->get('Location'));
        self::assertSame(0, $this->countReservations());
    }

    public function testAMissingCsrfTokenIsForbidden(): void
    {
        $event = $this->createEvent();
        $this->loginAsAlice();

        $this->post($event, null);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->countReservations());
    }

    public function testATokenIssuedForAnotherEventIsForbidden(): void
    {
        $eventA = $this->createEvent('Event A');
        $eventB = $this->createEvent('Event B');
        $this->loginAsAlice();
        $tokenForB = $this->token($eventB);

        $this->post($eventA, $tokenForB);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->countReservations());
    }

    public function testATicketTypeOfAnotherEventIsRefused(): void
    {
        $eventA = $this->createEvent('Event A');
        $eventB = $this->createEvent('Event B');
        $this->loginAsAlice();
        $token = $this->token($eventA);

        $this->post($eventA, $token, ['ticket_type' => (string) $this->standard($eventB)->getId()]);

        self::assertResponseRedirects('/events/'.$eventA->getId());
        self::assertSame(0, $this->countReservations());
    }

    public function testADraftEventIsA404EvenWithoutAValidToken(): void
    {
        $draft = $this->createEvent(published: false);
        $this->loginAsAlice();

        $this->post($draft, 'any-token');

        self::assertResponseStatusCodeSame(404);
        self::assertSame(0, $this->countReservations());
    }

    public function testAnUnknownEventIsA404(): void
    {
        $this->loginAsAlice();

        $this->client->request('POST', '/events/999999/reserve', ['_token' => 'x']);

        self::assertResponseStatusCodeSame(404);
    }

    public function testTheReserveRouteRejectsGet(): void
    {
        $event = $this->createEvent();
        $this->loginAsAlice();

        $this->client->request('GET', '/events/'.$event->getId().'/reserve');

        self::assertResponseStatusCodeSame(405);
    }

    /**
     * @param array<string, mixed> $fields a null value removes the field from the request
     */
    #[DataProvider('tamperedFields')]
    public function testTamperedInputIsRefusedWithoutCreatingAnything(array $fields): void
    {
        $event = $this->createEvent();
        $this->loginAsAlice();
        $token = $this->token($event);

        $this->post($event, $token, $fields);

        self::assertResponseRedirects('/events/'.$event->getId());
        self::assertSame(0, $this->countReservations());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function tamperedFields(): iterable
    {
        yield 'quantity zero' => [['quantity' => '0']];
        yield 'quantity negative' => [['quantity' => '-3']];
        yield 'quantity one over the maximum' => [['quantity' => '11']];
        yield 'quantity absurdly large' => [['quantity' => '9999']];
        yield 'quantity text' => [['quantity' => 'abc']];
        yield 'quantity empty' => [['quantity' => '']];
        yield 'quantity decimal' => [['quantity' => '1.5']];
        yield 'quantity beyond 64 bits' => [['quantity' => '99999999999999999999']];
        yield 'quantity as an array' => [['quantity' => ['1']]];
        yield 'quantity missing' => [['quantity' => null]];
        yield 'ticket type text' => [['ticket_type' => 'abc']];
        yield 'ticket type empty' => [['ticket_type' => '']];
        yield 'ticket type zero' => [['ticket_type' => '0']];
        yield 'ticket type negative' => [['ticket_type' => '-1']];
        yield 'ticket type nobody has' => [['ticket_type' => '999999']];
        yield 'ticket type beyond 64 bits' => [['ticket_type' => '99999999999999999999']];
        yield 'ticket type as an array' => [['ticket_type' => ['1']]];
        yield 'ticket type missing' => [['ticket_type' => null]];
    }

    // ---- Helpers ----

    private function createEvent(string $title = 'Cyber Summit', string $starts = '+30 days', bool $published = true, int $capacity = 100): Event
    {
        $venue = CatalogBuilder::venue();
        $start = new \DateTimeImmutable($starts, new \DateTimeZone('UTC'));
        $event = CatalogBuilder::event($venue, $title)->setStartAt($start)->setEndAt($start->modify('+2 hours'));
        $ticketType = CatalogBuilder::ticketType($event)->setCapacity($capacity);
        if ($published) {
            $event->publish();
        }

        $this->entityManager->persist($venue);
        $this->entityManager->persist($event);
        $this->entityManager->persist($ticketType);
        $this->entityManager->flush();

        return $event;
    }

    private function standard(Event $event): TicketType
    {
        $ticketType = $event->getTicketTypes()->first();
        self::assertInstanceOf(TicketType::class, $ticketType);

        return $ticketType;
    }

    private function loginAsAlice(): void
    {
        $this->client->loginUser($this->createUser('alice@example.com'));
    }

    /** Opens the detail page after emptying Doctrine's memory, so the page really reads the database. */
    private function open(Event $event): Crawler
    {
        $id = $event->getId();
        $this->entityManager->clear();

        return $this->client->request('GET', '/events/'.$id);
    }

    /** The real flow: the token comes from the rendered form, not from a back door. */
    private function token(Event $event): string
    {
        $token = $this->open($event)->filter('#reserve input[name="_token"]')->attr('value');
        self::assertIsString($token);

        return $token;
    }

    /**
     * @param array<string, mixed> $fields overrides the defaults; a null value removes the field
     */
    private function post(Event $event, ?string $token, array $fields = []): void
    {
        $data = array_replace([
            'ticket_type' => (string) $this->standard($event)->getId(),
            'quantity' => '2',
        ], $fields);
        if (null !== $token) {
            $data['_token'] = $token;
        }

        $id = $event->getId();
        $this->entityManager->clear();
        $this->client->request('POST', '/events/'.$id.'/reserve', array_filter($data, static fn (mixed $value): bool => null !== $value));
    }

    private function countReservations(): int
    {
        return (int) $this->entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM reservation');
    }

    private function onlyReservation(): Reservation
    {
        $reservation = $this->entityManager->getRepository(Reservation::class)->findOneBy([]);
        self::assertInstanceOf(Reservation::class, $reservation);
        self::assertSame(1, $this->countReservations());

        return $reservation;
    }
}
