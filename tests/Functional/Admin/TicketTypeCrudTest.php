<?php

namespace App\Tests\Functional\Admin;

use App\Entity\Event;
use App\Entity\Reservation;
use App\Entity\TicketType;
use App\Tests\CatalogBuilder;
use App\Tests\WebDatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class TicketTypeCrudTest extends WebDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAsAdmin();
    }

    public function testTheEventPageListsItsTicketTypesWithTheAllocatedCapacity(): void
    {
        $event = $this->createEvent(500);
        $this->addTicketType($event, 'Standard', 100, 2500);
        $this->addTicketType($event, 'Student', 50, 0);
        $id = $event->getId();
        $this->entityManager->clear();

        $this->client->request('GET', "/admin/events/{$id}/edit");

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('table', 'Standard');
        self::assertSelectorTextContains('table', '25.00');
        self::assertSelectorTextContains('table', 'Free');
        self::assertSelectorTextContains('body', '150 of 500 venue places allocated');
    }

    public function testTicketTypeNamesAreEscapedOnTheEventPage(): void
    {
        $event = $this->createEvent(500);
        $this->addTicketType($event, '<b>VIP</b>', 10, 1000);
        $id = $event->getId();
        $this->entityManager->clear();

        $this->client->request('GET', "/admin/events/{$id}/edit");
        $html = (string) $this->client->getResponse()->getContent();

        self::assertStringNotContainsString('<b>VIP</b>', $html);
        self::assertStringContainsString('&lt;b&gt;VIP&lt;/b&gt;', $html);
    }

    public function testAnAdminCanAddATicketType(): void
    {
        $id = $this->createEvent(500)->getId();

        $crawler = $this->client->request('GET', "/admin/events/{$id}/ticket-types/new");
        $this->client->submit($crawler->selectButton('Save')->form($this->validValues()));

        self::assertResponseRedirects("/admin/events/{$id}/edit");
        $ticketType = $this->entityManager->getRepository(TicketType::class)->findOneBy(['name' => 'VIP']);
        self::assertInstanceOf(TicketType::class, $ticketType);
        self::assertSame(4990, $ticketType->getPriceInCents());
        self::assertSame(50, $ticketType->getCapacity());
        self::assertSame($id, $ticketType->getEvent()?->getId());
        self::assertNull($ticketType->getDescription());
    }

    #[DataProvider('prices')]
    public function testPricesAreConvertedToCentsExactly(string $typed, int $expectedCents): void
    {
        $id = $this->createEvent(500)->getId();

        $crawler = $this->client->request('GET', "/admin/events/{$id}/ticket-types/new");
        $this->client->submit($crawler->selectButton('Save')->form($this->validValues(['ticket_type[priceInCents]' => $typed])));

        self::assertResponseRedirects("/admin/events/{$id}/edit");
        $ticketType = $this->entityManager->getRepository(TicketType::class)->findOneBy(['name' => 'VIP']);
        self::assertSame($expectedCents, $ticketType?->getPriceInCents());
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function prices(): iterable
    {
        yield 'two decimals' => ['49.90', 4990];
        yield 'the classic floating point trap' => ['19.99', 1999];
        yield 'another floating point trap' => ['0.29', 29];
        yield 'one decimal' => ['1.1', 110];
        yield 'a whole number' => ['25', 2500];
        yield 'free' => ['0', 0];
    }

    #[DataProvider('invalidPrices')]
    public function testInvalidPricesAreRejectedWithoutCrashing(string $typed): void
    {
        $id = $this->createEvent(500)->getId();

        $crawler = $this->client->request('GET', "/admin/events/{$id}/ticket-types/new");
        $this->client->submit($crawler->selectButton('Save')->form($this->validValues(['ticket_type[priceInCents]' => $typed])));

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->entityManager->getRepository(TicketType::class)->count([]));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidPrices(): iterable
    {
        yield 'empty' => [''];
        yield 'negative' => ['-5'];
        yield 'above the maximum' => ['1000000.01'];
        yield 'not a number' => ['abc'];
    }

    #[DataProvider('invalidCapacities')]
    public function testInvalidCapacitiesAreRejectedWithoutCrashing(string $typed): void
    {
        $id = $this->createEvent(500)->getId();

        $crawler = $this->client->request('GET', "/admin/events/{$id}/ticket-types/new");
        $this->client->submit($crawler->selectButton('Save')->form($this->validValues(['ticket_type[capacity]' => $typed])));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'should be between');
        self::assertSame(0, $this->entityManager->getRepository(TicketType::class)->count([]));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidCapacities(): iterable
    {
        yield 'empty' => [''];
        yield 'zero' => ['0'];
        yield 'negative' => ['-1'];
        yield 'above the maximum' => ['1000001'];
    }

    public function testACapacityLargerThanTheVenueIsRejected(): void
    {
        $id = $this->createEvent(100)->getId();

        $crawler = $this->client->request('GET', "/admin/events/{$id}/ticket-types/new");
        $this->client->submit($crawler->selectButton('Save')->form($this->validValues(['ticket_type[capacity]' => '101'])));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Only 100 places are left');
        self::assertSame(0, $this->entityManager->getRepository(TicketType::class)->count([]));
    }

    public function testPlacesTakenByOtherTicketTypesAreNotAvailableButTheRestIs(): void
    {
        $event = $this->createEvent(100);
        $this->addTicketType($event, 'Standard', 60, 2500);
        $id = $event->getId();
        $this->entityManager->clear();

        $crawler = $this->client->request('GET', "/admin/events/{$id}/ticket-types/new");
        $this->client->submit($crawler->selectButton('Save')->form($this->validValues(['ticket_type[capacity]' => '41'])));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Only 40 places are left');

        $crawler = $this->client->request('GET', "/admin/events/{$id}/ticket-types/new");
        $this->client->submit($crawler->selectButton('Save')->form($this->validValues(['ticket_type[capacity]' => '40'])));
        self::assertResponseRedirects("/admin/events/{$id}/edit");
    }

    public function testEditingATicketTypeDoesNotCountItsOwnPlacesTwice(): void
    {
        $event = $this->createEvent(100);
        $ticketTypeId = $this->addTicketType($event, 'Standard', 100, 2500)->getId();
        $eventId = $event->getId();
        $this->entityManager->clear();

        $crawler = $this->client->request('GET', "/admin/ticket-types/{$ticketTypeId}/edit");
        $this->client->submit($crawler->selectButton('Save')->form(['ticket_type[name]' => 'Renamed']));

        self::assertResponseRedirects("/admin/events/{$eventId}/edit");
    }

    public function testADuplicateNameWithinTheEventIsRejected(): void
    {
        $event = $this->createEvent(500);
        $this->addTicketType($event, 'VIP', 10, 1000);
        $id = $event->getId();
        $this->entityManager->clear();

        $crawler = $this->client->request('GET', "/admin/events/{$id}/ticket-types/new");
        $this->client->submit($crawler->selectButton('Save')->form($this->validValues(['ticket_type[name]' => 'VIP'])));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'already has a ticket type with that name');
        self::assertSame(1, $this->entityManager->getRepository(TicketType::class)->count([]));
    }

    public function testAddingATicketTypeWithoutACsrfTokenIsRejected(): void
    {
        $id = $this->createEvent(500)->getId();
        $crawler = $this->client->request('GET', "/admin/events/{$id}/ticket-types/new");
        $values = $crawler->selectButton('Save')->form($this->validValues())->getPhpValues();
        unset($values['ticket_type']['_token']);

        $this->client->request('POST', "/admin/events/{$id}/ticket-types/new", $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'CSRF token is invalid');
        self::assertSame(0, $this->entityManager->getRepository(TicketType::class)->count([]));
    }

    public function testAnExtraFieldCannotMoveATicketTypeToAnotherEvent(): void
    {
        $id = $this->createEvent(500)->getId();
        $otherId = $this->createEvent(500, 'Other Event')->getId();
        $crawler = $this->client->request('GET', "/admin/events/{$id}/ticket-types/new");
        $values = $crawler->selectButton('Save')->form($this->validValues())->getPhpValues();
        $values['ticket_type']['event'] = (string) $otherId;

        $this->client->request('POST', "/admin/events/{$id}/ticket-types/new", $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->entityManager->getRepository(TicketType::class)->count([]));
    }

    public function testAnAdminCanEditATicketType(): void
    {
        $event = $this->createEvent(500);
        $ticketTypeId = $this->addTicketType($event, 'Standard', 100, 2500)->getId();
        $eventId = $event->getId();
        $this->entityManager->clear();

        $crawler = $this->client->request('GET', "/admin/ticket-types/{$ticketTypeId}/edit");
        $this->client->submit($crawler->selectButton('Save')->form([
            'ticket_type[name]' => 'Early bird',
            'ticket_type[priceInCents]' => '19.99',
        ]));

        self::assertResponseRedirects("/admin/events/{$eventId}/edit");
        $this->entityManager->clear();
        $ticketType = $this->entityManager->find(TicketType::class, $ticketTypeId);
        self::assertInstanceOf(TicketType::class, $ticketType);
        self::assertSame('Early bird', $ticketType->getName());
        self::assertSame(1999, $ticketType->getPriceInCents());
    }

    public function testEditingATicketTypeThatDoesNotExistGivesA404(): void
    {
        $this->client->request('GET', '/admin/ticket-types/999999/edit');

        self::assertResponseStatusCodeSame(404);
    }

    public function testAddingATicketTypeToAnEventThatDoesNotExistGivesA404(): void
    {
        $this->client->request('GET', '/admin/events/999999/ticket-types/new');

        self::assertResponseStatusCodeSame(404);
    }

    public function testAnAdminCanDeleteATicketType(): void
    {
        $event = $this->createEvent(500);
        $ticketTypeId = $this->addTicketType($event, 'Standard', 100, 2500)->getId();
        $eventId = $event->getId();
        $this->entityManager->clear();

        $crawler = $this->client->request('GET', "/admin/ticket-types/{$ticketTypeId}/edit");
        $this->client->submit($crawler->selectButton('Delete')->form());

        self::assertResponseRedirects("/admin/events/{$eventId}/edit");
        $this->entityManager->clear();
        self::assertNull($this->entityManager->find(TicketType::class, $ticketTypeId));
    }

    public function testDeletingWithoutACsrfTokenIsRejectedAndNothingIsDeleted(): void
    {
        $ticketTypeId = $this->addTicketType($this->createEvent(500), 'Standard', 100, 2500)->getId();

        $this->client->request('POST', "/admin/ticket-types/{$ticketTypeId}/delete");

        self::assertResponseStatusCodeSame(403);
        $this->entityManager->clear();
        self::assertNotNull($this->entityManager->find(TicketType::class, $ticketTypeId));
    }

    public function testTheDeleteRouteRejectsGetRequests(): void
    {
        $ticketTypeId = $this->addTicketType($this->createEvent(500), 'Standard', 100, 2500)->getId();

        $this->client->request('GET', "/admin/ticket-types/{$ticketTypeId}/delete");

        self::assertResponseStatusCodeSame(405);
        $this->entityManager->clear();
        self::assertNotNull($this->entityManager->find(TicketType::class, $ticketTypeId));
    }

    public function testATicketTypeWithReservationsCannotBeDeleted(): void
    {
        $event = $this->createEvent(500);
        $ticketType = $this->addTicketType($event, 'Standard', 100, 2500);
        $buyer = CatalogBuilder::user('buyer@example.com');
        $this->entityManager->persist($buyer);
        $this->entityManager->persist(new Reservation($buyer, $ticketType, 2));
        $this->entityManager->flush();
        $ticketTypeId = $ticketType->getId();
        $eventId = $event->getId();
        $this->entityManager->clear();

        $crawler = $this->client->request('GET', "/admin/ticket-types/{$ticketTypeId}/edit");
        $this->client->submit($crawler->selectButton('Delete')->form());
        self::assertResponseRedirects("/admin/events/{$eventId}/edit");
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'has reservations');
        $this->entityManager->clear();
        self::assertNotNull($this->entityManager->find(TicketType::class, $ticketTypeId));
    }

    public function testTheLastTicketTypeOfAPublishedEventCannotBeDeleted(): void
    {
        $event = $this->createEvent(500);
        $ticketTypeId = $this->addTicketType($event, 'Standard', 100, 2500)->getId();
        $event->publish();
        $this->entityManager->flush();
        $eventId = $event->getId();
        $this->entityManager->clear();

        $crawler = $this->client->request('GET', "/admin/ticket-types/{$ticketTypeId}/edit");
        $this->client->submit($crawler->selectButton('Delete')->form());
        self::assertResponseRedirects("/admin/events/{$eventId}/edit");
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'at least one ticket type');
        $this->entityManager->clear();
        self::assertNotNull($this->entityManager->find(TicketType::class, $ticketTypeId));
    }

    public function testAnotherTicketTypeOfAPublishedEventCanBeDeleted(): void
    {
        $event = $this->createEvent(500);
        $firstId = $this->addTicketType($event, 'Standard', 100, 2500)->getId();
        $this->addTicketType($event, 'VIP', 20, 9900);
        $event->publish();
        $this->entityManager->flush();
        $this->entityManager->clear();

        $crawler = $this->client->request('GET', "/admin/ticket-types/{$firstId}/edit");
        $this->client->submit($crawler->selectButton('Delete')->form());

        self::assertResponseRedirects();
        $this->entityManager->clear();
        self::assertNull($this->entityManager->find(TicketType::class, $firstId));
    }

    private function createEvent(int $venueCapacity, string $title = 'Security Conference'): Event
    {
        $venue = CatalogBuilder::venue()->setCapacity($venueCapacity);
        $event = CatalogBuilder::event($venue, $title);
        $this->entityManager->persist($venue);
        $this->entityManager->persist($event);
        $this->entityManager->flush();

        return $event;
    }

    private function addTicketType(Event $event, string $name, int $capacity, int $priceInCents): TicketType
    {
        $ticketType = CatalogBuilder::ticketType($event, $name)
            ->setCapacity($capacity)
            ->setPriceInCents($priceInCents);
        $this->entityManager->persist($ticketType);
        $this->entityManager->flush();

        return $ticketType;
    }

    /**
     * @param array<string, string> $overrides
     *
     * @return array<string, string>
     */
    private function validValues(array $overrides = []): array
    {
        return array_merge([
            'ticket_type[name]' => 'VIP',
            'ticket_type[description]' => '',
            'ticket_type[priceInCents]' => '49.90',
            'ticket_type[capacity]' => '50',
        ], $overrides);
    }
}
