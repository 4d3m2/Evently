<?php

namespace App\Tests\Functional\Admin;

use App\Entity\Event;
use App\Entity\TicketType;
use App\Entity\Venue;
use App\Tests\CatalogBuilder;
use App\Tests\WebDatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A tampered form can send an array where the CSRF token should be. Every destructive admin
 * route must treat it as "no token": 403, and the row stays.
 */
final class AdminDeleteTokenTest extends WebDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAsAdmin();
    }

    #[DataProvider('targets')]
    public function testAnArrayInsteadOfACsrfTokenIsRefusedAndNothingIsDeleted(string $kind): void
    {
        $venue = CatalogBuilder::venue();
        $event = CatalogBuilder::event($venue);
        $ticketType = CatalogBuilder::ticketType($event);
        foreach ([$venue, $event, $ticketType] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();

        [$url, $class, $id] = match ($kind) {
            'venue' => ['/admin/venues/'.$venue->getId().'/delete', Venue::class, $venue->getId()],
            'event' => ['/admin/events/'.$event->getId().'/delete', Event::class, $event->getId()],
            default => ['/admin/ticket-types/'.$ticketType->getId().'/delete', TicketType::class, $ticketType->getId()],
        };
        $this->entityManager->clear();

        $this->client->request('POST', $url, ['_token' => ['x']]);

        self::assertResponseStatusCodeSame(403);
        self::assertNotNull($this->entityManager->find($class, $id), "{$kind}: the row must still exist.");
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function targets(): iterable
    {
        yield 'venue' => ['venue'];
        yield 'event' => ['event'];
        yield 'ticket type' => ['ticket type'];
    }
}
