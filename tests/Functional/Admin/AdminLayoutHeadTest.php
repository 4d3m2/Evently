<?php

namespace App\Tests\Functional\Admin;

use App\Tests\WebDatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The admin layout overrides the navbar only. It must still inherit the head tags of the base layout.
 */
final class AdminLayoutHeadTest extends WebDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAsAdmin();
    }

    #[DataProvider('adminPages')]
    public function testAdminPagesKeepTheFaviconAndTheDescription(string $url): void
    {
        $crawler = $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('link[rel="icon"][href="/favicon.svg"]'), "{$url}: the favicon link is missing.");
        self::assertCount(1, $crawler->filter('meta[name="description"]'), "{$url}: the meta description is missing.");
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function adminPages(): iterable
    {
        yield 'dashboard' => ['/admin'];
        yield 'clients' => ['/admin/clients'];
        yield 'venues' => ['/admin/venues'];
        yield 'events' => ['/admin/events'];
        yield 'reservations' => ['/admin/reservations'];
    }
}
