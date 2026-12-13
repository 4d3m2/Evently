<?php

namespace App\Tests\Functional\Admin;

use App\Entity\Reservation;
use App\Entity\TicketType;
use App\Tests\CatalogBuilder;
use App\Tests\WebDatabaseTestCase;
use Symfony\Component\DomCrawler\Crawler;

final class TicketTypeCapacityFloorTest extends WebDatabaseTestCase
{
    public function testCapacityBelowTheReservedPlacesIsRefusedWithAMessage(): void
    {
        $ticketType = $this->ticketTypeWithReservations(30);
        $this->loginAsAdmin();

        $this->submitCapacity($ticketType, '29');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', '30 places are already reserved');
        self::assertSame(100, $this->storedCapacity($ticketType));
    }

    public function testCapacityEqualToTheReservedPlacesIsAccepted(): void
    {
        $ticketType = $this->ticketTypeWithReservations(30);
        $this->loginAsAdmin();

        $this->submitCapacity($ticketType, '30');

        self::assertResponseRedirects();
        self::assertSame(30, $this->storedCapacity($ticketType));
    }

    public function testCancelledReservationsDoNotBlockALowerCapacity(): void
    {
        $ticketType = $this->ticketTypeWithReservations(30, cancelled: true);
        $this->loginAsAdmin();

        $this->submitCapacity($ticketType, '5');

        self::assertResponseRedirects();
        self::assertSame(5, $this->storedCapacity($ticketType));
    }

    private function ticketTypeWithReservations(int $places, bool $cancelled = false): TicketType
    {
        $buyer = $this->createUser('buyer@example.com');
        $venue = CatalogBuilder::venue();
        $event = CatalogBuilder::event($venue);
        $ticketType = CatalogBuilder::ticketType($event); // 100 places
        $event->publish();

        foreach ([$venue, $event, $ticketType] as $entity) {
            $this->entityManager->persist($entity);
        }

        while ($places > 0) {
            $quantity = min(Reservation::MAX_QUANTITY, $places);
            $reservation = new Reservation($buyer, $ticketType, $quantity);
            if ($cancelled) {
                $reservation->cancel();
            }
            $this->entityManager->persist($reservation);
            $places -= $quantity;
        }
        $this->entityManager->flush();

        return $ticketType;
    }

    /** Opens the real edit page, changes only the capacity field and submits the real form. */
    private function submitCapacity(TicketType $ticketType, string $capacity): void
    {
        $id = $ticketType->getId();
        $this->entityManager->clear();

        $crawler = $this->client->request('GET', '/admin/ticket-types/'.$id.'/edit');
        self::assertResponseIsSuccessful();

        $field = $crawler->filter('input[name$="[capacity]"]');
        self::assertCount(1, $field);
        $name = $field->attr('name');
        self::assertIsString($name);

        $form = $crawler->filter('form')
            ->reduce(static fn (Crawler $candidate): bool => $candidate->filter('input[name$="[capacity]"]')->count() > 0)
            ->form();

        $this->client->submit($form, [$name => $capacity]);
    }

    private function storedCapacity(TicketType $ticketType): int
    {
        return (int) $this->entityManager->getConnection()->fetchOne('SELECT capacity FROM ticket_type WHERE id = ?', [$ticketType->getId()]);
    }
}
