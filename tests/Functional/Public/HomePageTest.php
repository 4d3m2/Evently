<?php

namespace App\Tests\Functional\Public;

use App\Entity\Event;
use App\Entity\Venue;
use App\Tests\CatalogBuilder;
use App\Tests\WebDatabaseTestCase;
use Symfony\Component\DomCrawler\Crawler;

class HomePageTest extends WebDatabaseTestCase
{
    public function testAnonymousVisitorsCanSeeTheHomepage(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('meta[name="viewport"]');
    }

    public function testTheHomepageShowsAnEmptyMessageWhenThereAreNoEvents(): void
    {
        $this->client->request('GET', '/');

        self::assertSelectorTextContains('main', 'No upcoming events yet');
        self::assertSelectorNotExists('article');
    }

    public function testAPublishedUpcomingEventIsShownWithItsDetails(): void
    {
        $venue = CatalogBuilder::venue('Grand Auditorium')->setCity('Lyon');
        $this->createEvent('Cyber Summit', venue: $venue);

        $crawler = $this->client->request('GET', '/');

        self::assertCount(1, $crawler->filter('article'));
        self::assertSelectorTextContains('article', 'Cyber Summit');
        self::assertSelectorTextContains('article', 'Cybersecurity');
        self::assertSelectorTextContains('article', 'Grand Auditorium, Lyon');
    }

    public function testDraftEventsAreNotShownToVisitors(): void
    {
        $this->createEvent('Secret Draft', published: false);

        $this->client->request('GET', '/');

        self::assertStringNotContainsString('Secret Draft', (string) $this->client->getResponse()->getContent());
    }

    public function testEventsThatAlreadyStartedAreNotShown(): void
    {
        $this->createEvent('Yesterday Event', '-1 day');

        $this->client->request('GET', '/');

        self::assertStringNotContainsString('Yesterday Event', (string) $this->client->getResponse()->getContent());
    }

    public function testAtMostSixEventsAreShownSoonestFirst(): void
    {
        for ($day = 8; $day >= 1; --$day) {
            $this->createEvent("Event day {$day}", "+{$day} days");
        }

        $crawler = $this->client->request('GET', '/');

        self::assertSame(
            ['Event day 1', 'Event day 2', 'Event day 3', 'Event day 4', 'Event day 5', 'Event day 6'],
            $this->cardTitles($crawler),
        );
    }

    public function testEventTitlesAreEscaped(): void
    {
        $this->createEvent('<script>alert(1)</script>');

        $this->client->request('GET', '/');
        $html = (string) $this->client->getResponse()->getContent();

        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function testThePosterIsShownWhenTheEventHasOne(): void
    {
        $poster = str_repeat('a', 32).'.png';
        $this->createEvent('Poster Event', poster: $poster);

        $this->client->request('GET', '/');

        self::assertSelectorExists('article img[src="/uploads/posters/'.$poster.'"]');
        self::assertSelectorNotExists('article:contains("No poster")');
    }

    public function testAPlaceholderIsShownWhenTheEventHasNoPoster(): void
    {
        $this->createEvent('Plain Event');

        $this->client->request('GET', '/');

        self::assertSelectorNotExists('article img');
        self::assertSelectorTextContains('article', 'No poster');
    }

    public function testLoggedInUsersSeeTheSameEvents(): void
    {
        $this->createEvent('Cyber Summit');
        $this->client->loginUser($this->createUser('alice@example.com'));

        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSame(['Cyber Summit'], $this->cardTitles($crawler));
    }

    private function createEvent(
        string $title,
        string $starts = '+30 days',
        bool $published = true,
        ?string $poster = null,
        ?Venue $venue = null,
    ): Event {
        $venue ??= CatalogBuilder::venue();
        $startAt = new \DateTimeImmutable($starts, new \DateTimeZone('UTC'));
        $event = CatalogBuilder::event($venue, $title)
            ->setStartAt($startAt)
            ->setEndAt($startAt->modify('+2 hours'))
            ->setPosterFilename($poster);
        $ticketType = CatalogBuilder::ticketType($event);
        if ($published) {
            $event->publish();
        }

        $this->entityManager->persist($venue);
        $this->entityManager->persist($event);
        $this->entityManager->persist($ticketType);
        $this->entityManager->flush();

        return $event;
    }

    /**
     * @return list<string>
     */
    private function cardTitles(Crawler $crawler): array
    {
        return $crawler->filter('article h3')->each(
            static fn (Crawler $title): string => $title->text(),
        );
    }
}
