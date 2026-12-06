<?php

namespace App\Tests\Functional\Admin;

use App\Entity\Event;
use App\Entity\Reservation;
use App\Entity\TicketType;
use App\Entity\Venue;
use App\Enum\EventCategory;
use App\Enum\EventStatus;
use App\Tests\CatalogBuilder;
use App\Tests\WebDatabaseTestCase;
use Symfony\Component\DomCrawler\Crawler;

class EventCrudTest extends WebDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAsAdmin();
    }

    public function testTheListShowsTheLatestEventsFirst(): void
    {
        $venue = $this->createVenue();
        $this->createEvent($venue, 'Earlier Event', '+10 days');
        $this->createEvent($venue, 'Later Event', '+20 days');

        $crawler = $this->client->request('GET', '/admin/events');

        self::assertResponseIsSuccessful();
        self::assertSame(['Later Event', 'Earlier Event'], $this->firstColumn($crawler));
    }

    public function testTheListShowsEachEventsStatus(): void
    {
        $venue = $this->createVenue();
        $live = $this->createEvent($venue, 'Live Event');
        $this->addTicketType($live);
        $live->publish();
        $this->createEvent($venue, 'Hidden Event');
        $this->entityManager->flush();

        $this->client->request('GET', '/admin/events');

        self::assertSelectorTextContains('tbody', 'Published');
        self::assertSelectorTextContains('tbody', 'Draft');
    }

    public function testEventTitlesAreEscapedInTheList(): void
    {
        $this->createEvent($this->createVenue(), '<script>alert(1)</script>');

        $this->client->request('GET', '/admin/events');
        $html = (string) $this->client->getResponse()->getContent();

        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function testAnAdminCanCreateAnEventAndItStartsAsADraft(): void
    {
        $venue = $this->createVenue('Grand Auditorium');

        $crawler = $this->client->request('GET', '/admin/events/new');
        $this->client->submit($crawler->selectButton('Save')->form($this->validValues($venue)));

        self::assertResponseRedirects('/admin/events');
        $event = $this->entityManager->getRepository(Event::class)->findOneBy(['title' => 'Cyber Summit']);
        self::assertInstanceOf(Event::class, $event);
        self::assertSame(EventStatus::Draft, $event->getStatus());
        self::assertSame(EventCategory::Workshop, $event->getCategory());
        self::assertSame('Grand Auditorium', $event->getVenue()?->getName());
        self::assertNull($event->getPosterFilename());

        $startAt = $event->getStartAt();
        self::assertNotNull($startAt);
        self::assertSame('2031-05-01 10:00', $startAt->format('Y-m-d H:i'));
        self::assertSame('UTC', $startAt->getTimezone()->getName());
    }

    public function testAnEventCannotEndBeforeItStarts(): void
    {
        $venue = $this->createVenue();

        $crawler = $this->client->request('GET', '/admin/events/new');
        $this->client->submit($crawler->selectButton('Save')->form($this->validValues($venue, [
            'event[endAt]' => '2031-04-30T10:00',
        ])));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'must end after it starts');
        self::assertSame(0, $this->entityManager->getRepository(Event::class)->count([]));
    }

    public function testABlankTitleAndAMissingVenueAreRejected(): void
    {
        $venue = $this->createVenue();

        $crawler = $this->client->request('GET', '/admin/events/new');
        $this->client->submit($crawler->selectButton('Save')->form($this->validValues($venue, [
            'event[title]' => '',
            'event[venue]' => '',
        ])));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'should not be blank');
        self::assertSelectorTextContains('body', 'should not be null');
        self::assertSame(0, $this->entityManager->getRepository(Event::class)->count([]));
    }

    public function testCreatingAnEventWithoutACsrfTokenIsRejected(): void
    {
        $values = $this->rawFormValues($this->createVenue());
        unset($values['event']['_token']);

        $this->client->request('POST', '/admin/events/new', $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'CSRF token is invalid');
        self::assertSame(0, $this->entityManager->getRepository(Event::class)->count([]));
    }

    public function testExtraFieldsCannotPublishAnEventOrSetAPoster(): void
    {
        $values = $this->rawFormValues($this->createVenue());
        $values['event']['status'] = 'published';
        $values['event']['posterFilename'] = 'evil.php';

        $this->client->request('POST', '/admin/events/new', $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->entityManager->getRepository(Event::class)->count([]));
    }

    public function testACategoryOutsideTheEnumIsRejected(): void
    {
        $values = $this->rawFormValues($this->createVenue());
        $values['event']['category'] = 'hacker-meetup';

        $this->client->request('POST', '/admin/events/new', $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->entityManager->getRepository(Event::class)->count([]));
    }

    public function testAnEmptyCategoryIsRejectedAndDoesNotCrash(): void
    {
        $values = $this->rawFormValues($this->createVenue());
        $values['event']['category'] = '';

        $this->client->request('POST', '/admin/events/new', $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'should not be null');
        self::assertSame(0, $this->entityManager->getRepository(Event::class)->count([]));
    }

    public function testAnAdminCanEditAnEvent(): void
    {
        $id = $this->createEvent($this->createVenue(), 'Old Title')->getId();

        $crawler = $this->client->request('GET', "/admin/events/{$id}/edit");
        $this->client->submit($crawler->selectButton('Save')->form(['event[title]' => 'Renamed Event']));

        self::assertResponseRedirects('/admin/events');
        $this->entityManager->clear();
        self::assertSame('Renamed Event', $this->entityManager->find(Event::class, $id)?->getTitle());
    }

    public function testEditingAnEventThatDoesNotExistGivesA404(): void
    {
        $this->client->request('GET', '/admin/events/999999/edit');

        self::assertResponseStatusCodeSame(404);
    }

    public function testAnAdminCanPublishAndThenUnpublishAnEvent(): void
    {
        $event = $this->createEvent($this->createVenue());
        $id = $event->getId();
        $this->addTicketType($event);
        $this->entityManager->clear(); // the request must load everything from the database

        $crawler = $this->client->request('GET', "/admin/events/{$id}/edit");
        $this->client->submit($crawler->selectButton('Publish')->form());
        self::assertResponseRedirects("/admin/events/{$id}/edit");
        $this->entityManager->clear();
        self::assertTrue($this->entityManager->find(Event::class, $id)?->isPublished());

        $crawler = $this->client->followRedirect();
        $this->client->submit($crawler->selectButton('Unpublish')->form());
        self::assertResponseRedirects("/admin/events/{$id}/edit");
        $this->entityManager->clear();
        self::assertFalse($this->entityManager->find(Event::class, $id)?->isPublished());
    }

    public function testPublishingWithoutACsrfTokenIsRejectedAndNothingChanges(): void
    {
        $id = $this->createEvent($this->createVenue())->getId();

        $this->client->request('POST', "/admin/events/{$id}/publish");

        self::assertResponseStatusCodeSame(403);
        $this->entityManager->clear();
        self::assertFalse($this->entityManager->find(Event::class, $id)?->isPublished());
    }

    public function testPublishingWithAForgedCsrfTokenIsRejected(): void
    {
        $id = $this->createEvent($this->createVenue())->getId();

        $this->client->request('POST', "/admin/events/{$id}/publish", ['_token' => 'forged-token']);

        self::assertResponseStatusCodeSame(403);
        $this->entityManager->clear();
        self::assertFalse($this->entityManager->find(Event::class, $id)?->isPublished());
    }

    public function testPublishingThroughAGetRequestIsNotAllowed(): void
    {
        $id = $this->createEvent($this->createVenue())->getId();

        $this->client->request('GET', "/admin/events/{$id}/publish");

        self::assertResponseStatusCodeSame(405);
        $this->entityManager->clear();
        self::assertFalse($this->entityManager->find(Event::class, $id)?->isPublished());
    }

    public function testDeletingAnEventAlsoDeletesItsTicketTypes(): void
    {
        $event = $this->createEvent($this->createVenue());
        $ticketType = CatalogBuilder::ticketType($event);
        $this->entityManager->persist($ticketType);
        $this->entityManager->flush();
        $eventId = $event->getId();
        $ticketTypeId = $ticketType->getId();

        $crawler = $this->client->request('GET', "/admin/events/{$eventId}/edit");
        $this->client->submit($crawler->selectButton('Delete')->form());

        self::assertResponseRedirects('/admin/events');
        $this->entityManager->clear();
        self::assertNull($this->entityManager->find(Event::class, $eventId));
        self::assertNull($this->entityManager->find(TicketType::class, $ticketTypeId));
    }

    public function testDeletingWithoutACsrfTokenIsRejectedAndNothingIsDeleted(): void
    {
        $id = $this->createEvent($this->createVenue())->getId();

        $this->client->request('POST', "/admin/events/{$id}/delete");

        self::assertResponseStatusCodeSame(403);
        $this->entityManager->clear();
        self::assertNotNull($this->entityManager->find(Event::class, $id));
    }

    public function testAnEventWithReservationsCannotBeDeletedAndAFriendlyMessageIsShown(): void
    {
        $event = $this->createEvent($this->createVenue());
        $ticketType = CatalogBuilder::ticketType($event);
        $buyer = CatalogBuilder::user('buyer@example.com');
        $this->entityManager->persist($ticketType);
        $this->entityManager->persist($buyer);
        $this->entityManager->persist(new Reservation($buyer, $ticketType, 2));
        $this->entityManager->flush();
        $id = $event->getId();

        $crawler = $this->client->request('GET', "/admin/events/{$id}/edit");
        $this->client->submit($crawler->selectButton('Delete')->form());
        self::assertResponseRedirects("/admin/events/{$id}/edit");
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'cannot be deleted');
        $this->entityManager->clear();
        self::assertNotNull($this->entityManager->find(Event::class, $id));
    }

    public function testPublishingFailsIfTheLastTicketTypeDisappearedAfterThePageWasLoaded(): void
    {
        $event = $this->createEvent($this->createVenue());
        $ticketTypeId = $this->addTicketType($event)->getId();
        $id = $event->getId();
        $this->entityManager->clear();

        $crawler = $this->client->request('GET', "/admin/events/{$id}/edit");
        $form = $crawler->selectButton('Publish')->form();

        // Someone else deletes the ticket type between loading the page and clicking Publish.
        $this->entityManager->getConnection()->executeStatement('DELETE FROM ticket_type WHERE id = ?', [$ticketTypeId]);
        $this->entityManager->clear();

        $this->client->submit($form);
        self::assertResponseRedirects("/admin/events/{$id}/edit");
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'at least one ticket type');
        $this->entityManager->clear();
        self::assertFalse($this->entityManager->find(Event::class, $id)?->isPublished());
    }

    public function testAnEventCannotMoveToAVenueTooSmallForItsTicketTypes(): void
    {
        $bigVenue = $this->createVenue('Big Hall');
        $smallVenue = $this->createVenue('Small Room');
        $smallVenue->setCapacity(200);
        $event = $this->createEvent($bigVenue);
        $this->addTicketType($event, 300);
        $id = $event->getId();
        $bigVenueId = $bigVenue->getId();
        $smallVenueId = $smallVenue->getId();
        $this->entityManager->clear();

        $crawler = $this->client->request('GET', "/admin/events/{$id}/edit");
        $this->client->submit($crawler->selectButton('Save')->form(['event[venue]' => (string) $smallVenueId]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'already add up to 300');
        $this->entityManager->clear();
        self::assertSame($bigVenueId, $this->entityManager->find(Event::class, $id)?->getVenue()?->getId());
    }

    private function createVenue(string $name = 'Main Hall'): Venue
    {
        $venue = CatalogBuilder::venue($name);
        $this->entityManager->persist($venue);
        $this->entityManager->flush();

        return $venue;
    }

    private function createEvent(Venue $venue, string $title = 'Security Conference', string $starts = '+30 days'): Event
    {
        $start = new \DateTimeImmutable($starts, new \DateTimeZone('UTC'));
        $event = CatalogBuilder::event($venue, $title)
            ->setStartAt($start)
            ->setEndAt($start->modify('+2 hours'));
        $this->entityManager->persist($event);
        $this->entityManager->flush();

        return $event;
    }

    private function addTicketType(Event $event, int $capacity = 100): TicketType
    {
        $ticketType = CatalogBuilder::ticketType($event)->setCapacity($capacity);
        $this->entityManager->persist($ticketType);
        $this->entityManager->flush();

        return $ticketType;
    }

    /**
     * @param array<string, string> $overrides
     *
     * @return array<string, string>
     */
    private function validValues(Venue $venue, array $overrides = []): array
    {
        return array_merge([
            'event[title]' => 'Cyber Summit',
            'event[description]' => 'Two days of talks and workshops.',
            'event[category]' => 'workshop',
            'event[venue]' => (string) $venue->getId(),
            'event[startAt]' => '2031-05-01T10:00',
            'event[endAt]' => '2031-05-01T18:00',
        ], $overrides);
    }

    /**
     * What a browser would POST for a valid form (including the real CSRF token), as an array
     * we can tamper with before sending it.
     *
     * @return array<mixed>
     */
    private function rawFormValues(Venue $venue): array
    {
        $crawler = $this->client->request('GET', '/admin/events/new');

        return $crawler->selectButton('Save')->form($this->validValues($venue))->getPhpValues();
    }

    /**
     * @return list<string> the text of the first cell of every table row
     */
    private function firstColumn(Crawler $crawler): array
    {
        return $crawler->filter('tbody tr td:first-child')->each(
            static fn (Crawler $cell): string => $cell->text(),
        );
    }
}
