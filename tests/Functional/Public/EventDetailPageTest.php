<?php

namespace App\Tests\Functional\Public;

use App\Entity\Event;
use App\Entity\Reservation;
use App\Entity\TicketType;
use App\Entity\Venue;
use App\Tests\CatalogBuilder;
use App\Tests\WebDatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

class EventDetailPageTest extends WebDatabaseTestCase
{
    public function testAPublishedEventShowsItsDetails(): void
    {
        $venue = CatalogBuilder::venue('Grand Auditorium')->setAddress('10 Main Street')->setCity('Lyon');
        $event = $this->createEvent('Cyber Summit', venue: $venue);

        $this->open($event);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Cyber Summit');
        self::assertSelectorTextContains('main', 'Cybersecurity');
        self::assertSelectorTextContains('main', 'A day of talks and workshops.');
        self::assertSelectorTextContains('main', 'Grand Auditorium');
        self::assertSelectorTextContains('main', '10 Main Street, Lyon');
        self::assertSelectorTextContains('#tickets', 'Standard');
        self::assertSelectorTextContains('#tickets', '25.00 EUR');
        self::assertSelectorNotExists('.alert');
    }

    public function testASingleDayEventShowsTheDateOnceAndTheTimeRange(): void
    {
        $event = $this->createEvent(starts: '2040-06-10 09:00:00', duration: '+2 hours');

        $this->open($event);

        self::assertSelectorTextContains('main', '10 June 2040, 09:00');
        self::assertSelectorTextContains('main', '11:00 UTC');
    }

    public function testAMultiDayEventShowsBothDates(): void
    {
        $event = $this->createEvent(starts: '2040-06-10 09:00:00', duration: '+2 days');

        $this->open($event);

        self::assertSelectorTextContains('main', '10 June 2040, 09:00');
        self::assertSelectorTextContains('main', '12 June 2040, 09:00');
    }

    public function testFreeTicketsAreLabelledFreeAndTicketTypesAreOrderedByPrice(): void
    {
        $event = $this->createEvent();
        $this->addTicketType($event, 'VIP', 9900);
        $this->addTicketType($event, 'Student', 0);

        $crawler = $this->open($event);

        self::assertSame(['Student', 'Standard', 'VIP'], $crawler->filter('#tickets li strong')->each(
            static fn (Crawler $name): string => $name->text(),
        ));
        self::assertSelectorTextContains('#tickets', 'Free');
        self::assertSelectorTextContains('#tickets', '99.00 EUR');
    }

    public function testThePosterIsShownWhenTheEventHasOne(): void
    {
        $event = $this->createEvent();
        $poster = str_repeat('b', 32).'.png';
        $event->setPosterFilename($poster);
        $this->entityManager->flush();

        $this->open($event);

        self::assertSelectorExists('main img[src="/uploads/posters/'.$poster.'"]');
    }

    public function testNoPosterMeansNoImage(): void
    {
        $this->open($this->createEvent());

        self::assertSelectorNotExists('main img');
    }

    public function testPlentyOfPlacesJustSaysAvailableWithoutRevealingTheStock(): void
    {
        $event = $this->createEvent();
        $this->takePlaces($this->standard($event), 50);

        $crawler = $this->open($event);

        $tickets = $crawler->filter('#tickets')->text();
        self::assertStringContainsString('Available', $tickets);
        self::assertStringNotContainsString('left', $tickets);
        self::assertStringNotContainsString('50', $tickets);
    }

    public function testAFewPlacesLeftAreAnnounced(): void
    {
        $event = $this->createEvent();
        $this->takePlaces($this->standard($event), 95);

        $this->open($event);

        self::assertSelectorTextContains('#tickets', 'Only 5 left');
    }

    public function testASoldOutTicketTypeSaysSoldOut(): void
    {
        $event = $this->createEvent();
        $this->takePlaces($this->standard($event), 100);

        $this->open($event);

        self::assertSelectorTextContains('#tickets', 'Sold out');
    }

    public function testCancelledReservationsGivePlacesBack(): void
    {
        $event = $this->createEvent();
        foreach ($this->takePlaces($this->standard($event), 100) as $reservation) {
            $reservation->cancel();
        }
        $this->entityManager->flush();

        $crawler = $this->open($event);

        self::assertStringContainsString('Available', $crawler->filter('#tickets')->text());
        self::assertStringNotContainsString('Sold out', $crawler->filter('#tickets')->text());
    }

    public function testAnEventThatAlreadyStartedIsStillShownWithANotice(): void
    {
        $event = $this->createEvent('Yesterday Event', '-1 day');

        $this->open($event);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert', 'already started');
    }

    public function testADraftIsAPlain404ForAnonymousVisitorsAndRevealsNothing(): void
    {
        $event = $this->createEvent('Secret Draft', published: false);

        $this->open($event);

        $content = (string) $this->client->getResponse()->getContent();

        $position = strpos($content, 'Secret Draft');

        if (false !== $position) {
            file_put_contents(
                '/tmp/evently-title-leak.txt',
                substr($content, max(0, $position - 500), 1500)
            );
        }

        self::assertResponseStatusCodeSame(404);
        self::assertStringNotContainsString('Secret Draft', $content);
    }

    public function testADraftIsAlsoA404ForLoggedInOrdinaryUsers(): void
    {
        $event = $this->createEvent('Secret Draft', published: false);
        $this->client->loginUser($this->createUser('alice@example.com'));

        $this->open($event);

        self::assertResponseStatusCodeSame(404);
    }

    public function testADraftAndAnUnknownEventAnswerTheSame(): void
    {
        $draft = $this->createEvent('Secret Draft', published: false);

        $this->open($draft);
        $draftStatus = $this->client->getResponse()->getStatusCode();

        $this->client->request('GET', '/events/999999');

        self::assertSame($draftStatus, $this->client->getResponse()->getStatusCode());
        self::assertSame(404, $draftStatus);
    }

    public function testAnAdministratorCanPreviewADraftWithABanner(): void
    {
        $event = $this->createEvent('Secret Draft', published: false);
        $this->loginAsAdmin();

        $this->open($event);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.alert', 'Draft preview');
    }

    public function testAnAdministratorSeesNoBannerOnAPublishedEvent(): void
    {
        $event = $this->createEvent();
        $this->loginAsAdmin();

        $this->open($event);

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.alert');
    }

    #[DataProvider('garbageIds')]
    public function testGarbageIdsGiveA404(string $id): void
    {
        $this->client->request('GET', '/events/'.$id);

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function garbageIds(): iterable
    {
        yield 'valid shape but nobody has it' => ['999999'];
        yield 'zero' => ['0'];
        yield 'just above a 32-bit integer' => ['2147483648'];
        yield 'beyond a 64-bit integer' => ['99999999999999999999'];
        yield 'text' => ['abc'];
        yield 'negative' => ['-1'];
        yield 'a decimal number' => ['1.5'];
        yield 'an SQL fragment' => ['1%27%20OR%20%271%27%3D%271'];
    }

    public function testTheDetailRouteRejectsOtherMethods(): void
    {
        $event = $this->createEvent();
        $id = $event->getId();

        $this->client->request('POST', '/events/'.$id);

        self::assertResponseStatusCodeSame(405);
    }

    public function testEveryUserControlledFieldIsEscaped(): void
    {
        $payload = '<script>alert(1)</script>';
        $venue = CatalogBuilder::venue($payload)->setAddress($payload)->setCity($payload)->setDescription("Venue line\n".$payload);
        $event = $this->createEvent($payload, venue: $venue);
        $event->setDescription("First line\n".$payload);
        $ticketType = $this->standard($event);
        $ticketType->setName($payload)->setDescription($payload);
        $this->entityManager->flush();

        $this->open($event);
        $html = (string) $this->client->getResponse()->getContent();

        self::assertStringNotContainsString($payload, $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        self::assertStringContainsString('<br', $html, 'Line breaks in the description must still be shown.');
    }

    public function testTheHomepageAndTheListLinkToTheDetailPage(): void
    {
        $event = $this->createEvent('Cyber Summit');
        $id = $event->getId();
        $this->entityManager->clear();

        $home = $this->client->request('GET', '/');
        self::assertCount(1, $home->filter('article a[href="/events/'.$id.'"]'));

        $list = $this->client->request('GET', '/events');
        self::assertCount(1, $list->filter('article a[href="/events/'.$id.'"]'));
    }

    private function createEvent(
        string $title = 'Cyber Summit',
        string $starts = '+30 days',
        bool $published = true,
        string $duration = '+2 hours',
        ?Venue $venue = null,
    ): Event {
        $venue ??= CatalogBuilder::venue();
        $start = new \DateTimeImmutable($starts, new \DateTimeZone('UTC'));
        $event = CatalogBuilder::event($venue, $title)
            ->setStartAt($start)
            ->setEndAt($start->modify($duration));
        $ticketType = CatalogBuilder::ticketType($event); // "Standard", 25.00, 100 places
        if ($published) {
            $event->publish();
        }

        $this->entityManager->persist($venue);
        $this->entityManager->persist($event);
        $this->entityManager->persist($ticketType);
        $this->entityManager->flush();

        return $event;
    }

    private function addTicketType(Event $event, string $name, int $priceInCents): TicketType
    {
        $ticketType = CatalogBuilder::ticketType($event, $name)->setPriceInCents($priceInCents)->setCapacity(50);
        $this->entityManager->persist($ticketType);
        $this->entityManager->flush();

        return $ticketType;
    }

    private function standard(Event $event): TicketType
    {
        $ticketType = $event->getTicketTypes()->first();
        self::assertInstanceOf(TicketType::class, $ticketType);

        return $ticketType;
    }

    /**
     * Reserves the places with as many reservations as the maximum quantity requires.
     *
     * @return list<Reservation>
     */
    private function takePlaces(TicketType $ticketType, int $places): array
    {
        $buyer = CatalogBuilder::user('buyer-'.bin2hex(random_bytes(4)).'@example.com');
        $this->entityManager->persist($buyer);

        $reservations = [];
        while ($places > 0) {
            $quantity = min(Reservation::MAX_QUANTITY, $places);
            $reservation = new Reservation($buyer, $ticketType, $quantity);
            $this->entityManager->persist($reservation);
            $reservations[] = $reservation;
            $places -= $quantity;
        }
        $this->entityManager->flush();

        return $reservations;
    }

    /** Opens the page after emptying Doctrine's memory, so that the page really reads the database. */
    private function open(Event $event): Crawler
    {
        $id = $event->getId();
        $this->entityManager->clear();

        return $this->client->request('GET', '/events/'.$id);
    }
}
