<?php

namespace App\Tests\Functional\Public;

use App\Entity\Event;
use App\Enum\EventCategory;
use App\Tests\CatalogBuilder;
use App\Tests\WebDatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

class EventListingTest extends WebDatabaseTestCase
{
    public function testAnonymousVisitorsCanSeeTheListAndTheNavbarLinksToIt(): void
    {
        $crawler = $this->client->request('GET', '/events');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('nav a[href="/events"]'));
    }

    public function testAMessageIsShownWhenNothingMatches(): void
    {
        $this->client->request('GET', '/events');

        self::assertSelectorTextContains('main', '0 events found');
        self::assertSelectorTextContains('main', 'No events match your search');
    }

    public function testOnlyPublishedUpcomingEventsAreListed(): void
    {
        $this->createEvent('Visible Event');
        $this->createEvent('Secret Draft', published: false);
        $this->createEvent('Old Event', '-2 days');

        $crawler = $this->client->request('GET', '/events');

        self::assertSame(['Visible Event'], $this->cardTitles($crawler));
        self::assertSelectorTextContains('main', '1 event found');
    }

    public function testDraftsNeverLeakThroughASearch(): void
    {
        $this->createEvent('Secret Draft', published: false);

        $crawler = $this->client->request('GET', '/events?q=secret');

        self::assertSame([], $this->cardTitles($crawler));
    }

    public function testTheKeywordFilterWorksThroughTheUrl(): void
    {
        $this->createEvent('Cyber Summit');
        $this->createEvent('Cooking Class');

        $crawler = $this->client->request('GET', '/events?q=cyber');

        self::assertSame(['Cyber Summit'], $this->cardTitles($crawler));
    }

    public function testTheCategoryAndCityFiltersWorkTogether(): void
    {
        $this->createEvent('Paris Workshop', city: 'Paris', category: EventCategory::Workshop);
        $this->createEvent('Lyon Workshop', city: 'Lyon', category: EventCategory::Workshop);
        $this->createEvent('Paris Conference', city: 'Paris', category: EventCategory::Conference);

        $crawler = $this->client->request('GET', '/events?category=workshop&city=Paris');

        self::assertSame(['Paris Workshop'], $this->cardTitles($crawler));
    }

    public function testTheDateFiltersWorkThroughTheUrl(): void
    {
        $this->createEvent('Mid June', '2040-06-10 12:00:00');
        $this->createEvent('Late June', '2040-06-20 12:00:00');

        self::assertSame(['Late June'], $this->cardTitles($this->client->request('GET', '/events?from=2040-06-15')));
        self::assertSame(['Mid June'], $this->cardTitles($this->client->request('GET', '/events?to=2040-06-10')));
    }

    public function testAnEndDateBeforeTheStartDateIsReportedAndIgnored(): void
    {
        $this->createEvent('Mid June', '2040-06-10 12:00:00');

        $crawler = $this->client->request('GET', '/events?from=2040-06-20&to=2040-06-10');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role="alert"]', 'were not valid');
        self::assertSelectorTextContains('main', 'must not be before the start date');
        self::assertSame(['Mid June'], $this->cardTitles($crawler));
    }

    public function testLatestFirstReversesTheOrder(): void
    {
        $this->createEvent('First', '+10 days');
        $this->createEvent('Second', '+20 days');

        self::assertSame(['First', 'Second'], $this->cardTitles($this->client->request('GET', '/events')));
        self::assertSame(['Second', 'First'], $this->cardTitles($this->client->request('GET', '/events?sort=latest')));
    }

    public function testTheSearchFormWorksLikeABrowserWouldUseIt(): void
    {
        $this->createEvent('Cyber Workshop', category: EventCategory::Workshop);
        $this->createEvent('Cyber Conference', category: EventCategory::Conference);
        $this->createEvent('Cooking Workshop', category: EventCategory::Workshop);

        $crawler = $this->client->request('GET', '/events');
        $form = $crawler->selectButton('Search')->form(['q' => 'cyber', 'category' => 'workshop']);
        $crawler = $this->client->submit($form);

        self::assertResponseIsSuccessful();
        self::assertSame(['Cyber Workshop'], $this->cardTitles($crawler));
        self::assertSame('cyber', $crawler->filter('input[name="q"]')->attr('value'), 'The form must keep what was typed.');
    }

    #[DataProvider('forgedOptions')]
    public function testForgedOptionsAreReportedAndIgnoredWithoutAnError(string $url): void
    {
        $this->createEvent('Visible Event');

        $crawler = $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role="alert"]', 'were not valid');
        self::assertSame(['Visible Event'], $this->cardTitles($crawler));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function forgedOptions(): iterable
    {
        yield 'unknown category' => ['/events?category=hacker-meetup'];
        yield 'a city that has no events' => ['/events?city=Atlantis'];
        yield 'a sort order that is not allowed' => ['/events?sort=title%3B+DROP+TABLE+event'];
        yield 'an SQL keyword as sort' => ['/events?sort=DESC'];
        yield 'a city made of SQL' => ['/events?city=%27+OR+1%3D1+--'];
        yield 'a text that is too long' => ['/events?q=aaaaaaaaaa'.str_repeat('bbbbbbbbbb', 10)];
        yield 'an invalid date' => ['/events?from=not-a-date'];
    }

    public function testInputOfTheWrongShapeNeverCausesAServerError(): void
    {
        foreach (['/events?q[]=x', '/events?category[]=x', '/events?city[a]=b', '/events?from[]=1', '/events?page[]=1'] as $url) {
            $this->client->request('GET', $url);

            self::assertLessThan(500, $this->client->getResponse()->getStatusCode(), "{$url} must not cause a server error.");
        }
    }

    public function testSqlInjectionAttemptsReturnNothingAndDamageNothing(): void
    {
        $this->createEvent('Cyber Summit');

        $crawler = $this->client->request('GET', '/events?q='.rawurlencode("' OR '1'='1"));
        self::assertResponseIsSuccessful();
        self::assertSame([], $this->cardTitles($crawler));

        $this->client->request('GET', '/events?q='.rawurlencode("'; DROP TABLE event; --"));
        self::assertResponseIsSuccessful();

        self::assertSame(1, $this->entityManager->getRepository(Event::class)->count([]));
    }

    public function testASearchForPercentIsNotAWildcard(): void
    {
        $this->createEvent('100% Secure');
        $this->createEvent('Anything Else');

        $crawler = $this->client->request('GET', '/events?q=%25');

        self::assertSame(['100% Secure'], $this->cardTitles($crawler));
    }

    public function testTheSearchTextIsEscapedWhenItIsShownAgain(): void
    {
        $payload = '<script>alert(1)</script>';

        $this->client->request('GET', '/events?q='.rawurlencode($payload));
        $html = (string) $this->client->getResponse()->getContent();

        self::assertStringNotContainsString($payload, $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function testNineEventsAreShownPerPageAndThePageLinksKeepTheFilters(): void
    {
        for ($number = 1; $number <= 10; ++$number) {
            $this->createEvent(\sprintf('Workshop %02d', $number), \sprintf('+%d days', $number), category: EventCategory::Workshop);
        }
        $this->createEvent('A Conference', category: EventCategory::Conference);

        $crawler = $this->client->request('GET', '/events?category=workshop');
        self::assertCount(9, $crawler->filter('article'));
        self::assertSelectorTextContains('main', '10 events found');

        $nextUrl = $crawler->selectLink('Next')->link()->getUri();
        self::assertStringContainsString('category=workshop', $nextUrl);
        self::assertStringContainsString('page=2', $nextUrl);

        $secondPage = $this->client->request('GET', $nextUrl);
        self::assertSame(['Workshop 10'], $this->cardTitles($secondPage));
    }

    public function testAPageBeyondTheLastOneShowsTheLastPage(): void
    {
        $this->createEvent('Only Event');

        $crawler = $this->client->request('GET', '/events?page=99');

        self::assertResponseIsSuccessful();
        self::assertSame(['Only Event'], $this->cardTitles($crawler));
    }

    public function testAbsurdPageNumbersNeverCauseAServerError(): void
    {
        $this->createEvent('Only Event');

        foreach (['0', '-5', 'abc', '99999999999999999999', '9223372036854775807'] as $page) {
            $crawler = $this->client->request('GET', '/events?page='.$page);

            self::assertResponseIsSuccessful("page={$page} must not cause an error.");
            self::assertSame(['Only Event'], $this->cardTitles($crawler));
        }
    }

    public function testEventTitlesAreEscapedInTheList(): void
    {
        $this->createEvent('<script>alert(1)</script>');

        $this->client->request('GET', '/events');
        $html = (string) $this->client->getResponse()->getContent();

        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    private function createEvent(
        string $title,
        string $starts = '+30 days',
        string $city = 'Paris',
        EventCategory $category = EventCategory::Cybersecurity,
        bool $published = true,
    ): Event {
        $start = new \DateTimeImmutable($starts, new \DateTimeZone('UTC'));
        $venue = CatalogBuilder::venue()->setCity($city);
        $event = CatalogBuilder::event($venue, $title)
            ->setStartAt($start)
            ->setEndAt($start->modify('+2 hours'))
            ->setCategory($category);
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
