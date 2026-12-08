<?php

namespace App\Tests\Functional\Admin;

use App\Entity\Venue;
use App\Tests\CatalogBuilder;
use App\Tests\WebDatabaseTestCase;
use Symfony\Component\DomCrawler\Crawler;

class VenueCrudTest extends WebDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAsAdmin();
    }

    public function testTheListShowsVenuesOrderedByName(): void
    {
        $this->createVenue('Zeta Hall');
        $this->createVenue('Alpha Hall');

        $crawler = $this->client->request('GET', '/admin/venues');

        self::assertResponseIsSuccessful();
        self::assertSame(['Alpha Hall', 'Zeta Hall'], $this->firstColumn($crawler));
    }

    public function testTheListIsPaginatedByTen(): void
    {
        for ($number = 1; $number <= 12; ++$number) {
            $this->entityManager->persist(CatalogBuilder::venue(\sprintf('Venue %02d', $number)));
        }
        $this->entityManager->flush();

        $firstPage = $this->firstColumn($this->client->request('GET', '/admin/venues'));
        $secondPage = $this->firstColumn($this->client->request('GET', '/admin/venues?page=2'));

        self::assertCount(10, $firstPage);
        self::assertSame(['Venue 11', 'Venue 12'], $secondPage);
    }

    public function testVenueNamesAreEscapedInTheList(): void
    {
        $this->createVenue('<img src=x onerror=alert(1)>');

        $this->client->request('GET', '/admin/venues');
        $html = (string) $this->client->getResponse()->getContent();

        self::assertStringNotContainsString('<img src=x', $html);
        self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
    }

    public function testAnAdminCanCreateAVenue(): void
    {
        $crawler = $this->client->request('GET', '/admin/venues/new');
        $form = $crawler->selectButton('Save')->form([
            'venue[name]' => 'Grand Auditorium',
            'venue[address]' => '10 Main Street',
            'venue[city]' => 'Lyon',
            'venue[capacity]' => '800',
            'venue[description]' => '',
        ]);

        $this->client->submit($form);

        self::assertResponseRedirects('/admin/venues');
        $venue = $this->entityManager->getRepository(Venue::class)->findOneBy(['name' => 'Grand Auditorium']);
        self::assertInstanceOf(Venue::class, $venue);
        self::assertSame(800, $venue->getCapacity());
        self::assertNull($venue->getDescription());
    }

    public function testCreatingAVenueWithInvalidDataIsRejected(): void
    {
        $crawler = $this->client->request('GET', '/admin/venues/new');
        $form = $crawler->selectButton('Save')->form([
            'venue[name]' => '',
            'venue[address]' => '10 Main Street',
            'venue[city]' => 'Lyon',
            'venue[capacity]' => '0',
        ]);

        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'should not be blank');
        self::assertSame(0, $this->entityManager->getRepository(Venue::class)->count([]));
    }

    public function testCreatingAVenueWithoutACsrfTokenIsRejected(): void
    {
        $crawler = $this->client->request('GET', '/admin/venues/new');
        $values = $crawler->selectButton('Save')->form([
            'venue[name]' => 'Grand Auditorium',
            'venue[address]' => '10 Main Street',
            'venue[city]' => 'Lyon',
            'venue[capacity]' => '800',
        ])->getPhpValues();
        unset($values['venue']['_token']);

        $this->client->request('POST', '/admin/venues/new', $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'CSRF token is invalid');
        self::assertSame(0, $this->entityManager->getRepository(Venue::class)->count([]));
    }

    public function testAnAdminCanEditAVenue(): void
    {
        $id = $this->createVenue('Old Name')->getId();

        $crawler = $this->client->request('GET', "/admin/venues/{$id}/edit");
        $this->client->submit($crawler->selectButton('Save')->form(['venue[name]' => 'New Name']));

        self::assertResponseRedirects('/admin/venues');
        $this->entityManager->clear();
        self::assertSame('New Name', $this->entityManager->find(Venue::class, $id)?->getName());
    }

    public function testEditingAVenueThatDoesNotExistGivesA404(): void
    {
        $this->client->request('GET', '/admin/venues/999999/edit');

        self::assertResponseStatusCodeSame(404);
    }

    public function testAnAdminCanDeleteAVenueWithTheFormToken(): void
    {
        $id = $this->createVenue()->getId();

        $crawler = $this->client->request('GET', "/admin/venues/{$id}/edit");
        $this->client->submit($crawler->selectButton('Delete')->form());

        self::assertResponseRedirects('/admin/venues');
        $this->entityManager->clear();
        self::assertNull($this->entityManager->find(Venue::class, $id));
    }

    public function testDeletingWithoutACsrfTokenIsRejectedAndNothingIsDeleted(): void
    {
        $id = $this->createVenue()->getId();

        $this->client->request('POST', "/admin/venues/{$id}/delete");

        self::assertResponseStatusCodeSame(403);
        $this->entityManager->clear();
        self::assertNotNull($this->entityManager->find(Venue::class, $id));
    }

    public function testDeletingWithAForgedCsrfTokenIsRejected(): void
    {
        $id = $this->createVenue()->getId();

        $this->client->request('POST', "/admin/venues/{$id}/delete", ['_token' => 'forged-token']);

        self::assertResponseStatusCodeSame(403);
        $this->entityManager->clear();
        self::assertNotNull($this->entityManager->find(Venue::class, $id));
    }

    public function testTheDeleteRouteRejectsGetRequests(): void
    {
        $id = $this->createVenue()->getId();

        $this->client->request('GET', "/admin/venues/{$id}/delete");

        self::assertResponseStatusCodeSame(405);
        $this->entityManager->clear();
        self::assertNotNull($this->entityManager->find(Venue::class, $id));
    }

    public function testAVenueThatHostsEventsCannotBeDeletedAndAFriendlyMessageIsShown(): void
    {
        $venue = CatalogBuilder::venue();
        $this->entityManager->persist($venue);
        $this->entityManager->persist(CatalogBuilder::event($venue));
        $this->entityManager->flush();
        $id = $venue->getId();

        $crawler = $this->client->request('GET', "/admin/venues/{$id}/edit");
        $this->client->submit($crawler->selectButton('Delete')->form());
        self::assertResponseRedirects("/admin/venues/{$id}/edit");
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'cannot be deleted');
        $this->entityManager->clear();
        self::assertNotNull($this->entityManager->find(Venue::class, $id));
    }

    public function testAbsurdPageNumbersNeverCauseAnError(): void
    {
        foreach (['abc', '-1', '99999999999999999999', '9223372036854775807'] as $page) {
            $this->client->request('GET', '/admin/venues?page='.$page);

            self::assertResponseIsSuccessful("page={$page} must not cause an error.");
        }
    }

    private function createVenue(string $name = 'Main Hall'): Venue
    {
        $venue = CatalogBuilder::venue($name);
        $this->entityManager->persist($venue);
        $this->entityManager->flush();

        return $venue;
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
