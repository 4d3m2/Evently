<?php

namespace App\Tests\Integration\Repository;

use App\Dto\EventFilter;
use App\Entity\Event;
use App\Enum\EventCategory;
use App\Enum\EventSort;
use App\Repository\EventRepository;
use App\Tests\CatalogBuilder;
use App\Tests\DatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class EventRepositoryFilterTest extends DatabaseTestCase
{
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        parent::setUp();
        $this->now = new \DateTimeImmutable('2031-01-01 12:00:00', new \DateTimeZone('UTC'));
    }

    public function testWithoutFiltersOnlyPublishedUpcomingEventsAreReturned(): void
    {
        $this->createEvent('Visible');
        $this->createEvent('Draft', published: false);
        $this->createEvent('Past', '2030-12-01 10:00:00');

        self::assertSame(['Visible'], $this->titles($this->filter()));
    }

    public function testTheKeywordMatchesTheTitleCaseInsensitively(): void
    {
        $this->createEvent('Cyber Summit');
        $this->createEvent('Cooking Class');

        self::assertSame(['Cyber Summit'], $this->titles($this->filter(q: 'CYBER')));
    }

    public function testTheKeywordAlsoMatchesTheDescription(): void
    {
        $this->createEvent('First Event', description: 'Learn about penetration testing.');
        $this->createEvent('Second Event', description: 'Learn to cook.');

        self::assertSame(['First Event'], $this->titles($this->filter(q: 'penetration')));
    }

    public function testASearchForPercentOnlyMatchesAPercentSign(): void
    {
        $this->createEvent('100% Secure');
        $this->createEvent('Anything Else');

        self::assertSame(['100% Secure'], $this->titles($this->filter(q: '%')));
    }

    public function testASearchForUnderscoreOnlyMatchesAnUnderscore(): void
    {
        $this->createEvent('A_B Summit');
        $this->createEvent('AxB Summit');

        self::assertSame(['A_B Summit'], $this->titles($this->filter(q: 'a_b')));
    }

    public function testABackslashIsSearchedLiterally(): void
    {
        $this->createEvent('C:\temp tips');
        $this->createEvent('Other Event');

        self::assertSame(['C:\temp tips'], $this->titles($this->filter(q: '\temp')));
    }

    public function testASearchForTheEscapeCharacterWorks(): void
    {
        $this->createEvent('Wow! Summit');
        $this->createEvent('Quiet Summit');

        self::assertSame(['Wow! Summit'], $this->titles($this->filter(q: 'wow!')));
    }

    #[DataProvider('injectionPayloads')]
    public function testInjectionPayloadsAreOnlyTextAndChangeNothing(string $payload): void
    {
        $this->createEvent('Cyber Summit');

        self::assertSame([], $this->titles($this->filter(q: $payload)));
        self::assertSame(1, $this->repository()->count([]), 'The events table must be untouched.');
        self::assertSame(['Cyber Summit'], $this->titles($this->filter()), 'The normal list must still work.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function injectionPayloads(): iterable
    {
        yield 'classic tautology' => ["' OR '1'='1"];
        yield 'drop table' => ["'; DROP TABLE event; --"];
        yield 'comment out the rest' => ["%' OR 1=1 --"];
        yield 'double quotes' => ['" OR ""="'];
        yield 'union select' => ["' UNION SELECT password FROM app_user --"];
        yield 'escape character in front of a quote' => ["!' OR 1=1 --"];
    }

    public function testTheCategoryFilter(): void
    {
        $this->createEvent('A Workshop', category: EventCategory::Workshop);
        $this->createEvent('A Conference', category: EventCategory::Conference);

        self::assertSame(['A Workshop'], $this->titles($this->filter(category: EventCategory::Workshop)));
    }

    public function testTheCityFilterIsAnExactMatch(): void
    {
        $this->createEvent('In Paris', city: 'Paris');
        $this->createEvent('In Parisot', city: 'Parisot');

        self::assertSame(['In Paris'], $this->titles($this->filter(city: 'Paris')));
    }

    public function testTheFromDateIncludesTheWholeFirstDay(): void
    {
        $this->createEvent('Just before', '2031-01-09 23:59:59');
        $this->createEvent('Midnight', '2031-01-10 00:00:00');

        $from = new \DateTimeImmutable('2031-01-10 00:00:00', new \DateTimeZone('UTC'));

        self::assertSame(['Midnight'], $this->titles($this->filter(from: $from)));
    }

    public function testTheToDateIncludesTheWholeLastDay(): void
    {
        $this->createEvent('Late that day', '2031-01-10 23:30:00');
        $this->createEvent('Next day midnight', '2031-01-11 00:00:00');

        $to = new \DateTimeImmutable('2031-01-10 00:00:00', new \DateTimeZone('UTC'));

        self::assertSame(['Late that day'], $this->titles($this->filter(to: $to)));
    }

    public function testDatesGivenInAnotherTimeZoneAreConvertedToUtc(): void
    {
        $this->createEvent('Inside', '2031-01-09 23:30:00'); // UTC
        $this->createEvent('Outside', '2031-01-09 22:30:00'); // UTC

        // Midnight on 10 January in Paris (UTC+1 in winter) is 23:00 on 9 January in UTC.
        $from = new \DateTimeImmutable('2031-01-10 00:00:00', new \DateTimeZone('Europe/Paris'));

        self::assertSame(['Inside'], $this->titles($this->filter(from: $from)));
    }

    public function testSoonestFirstIsTheDefaultAndLatestFirstReversesIt(): void
    {
        $this->createEvent('Middle', '2031-03-01 10:00:00');
        $this->createEvent('Last', '2031-04-01 10:00:00');
        $this->createEvent('First', '2031-02-01 10:00:00');

        self::assertSame(['First', 'Middle', 'Last'], $this->titles($this->filter()));
        self::assertSame(['Last', 'Middle', 'First'], $this->titles($this->filter(sort: EventSort::LatestFirst)));
    }

    public function testFiltersAreCombinedWithAnd(): void
    {
        $this->createEvent('Cyber Workshop Paris', city: 'Paris', category: EventCategory::Workshop);
        $this->createEvent('Cyber Workshop Lyon', city: 'Lyon', category: EventCategory::Workshop);
        $this->createEvent('Cyber Conference Paris', city: 'Paris', category: EventCategory::Conference);
        $this->createEvent('Cooking Workshop Paris', city: 'Paris', category: EventCategory::Workshop);

        $filter = $this->filter(q: 'cyber', category: EventCategory::Workshop, city: 'Paris');

        self::assertSame(['Cyber Workshop Paris'], $this->titles($filter));
    }

    public function testFiltersNeverRevealDraftOrPastEvents(): void
    {
        $this->createEvent('Secret Draft', published: false);
        $this->createEvent('Old Secret', '2030-06-01 10:00:00');
        $this->createEvent('Public Secret');

        self::assertSame(['Public Secret'], $this->titles($this->filter(q: 'secret')));
    }

    public function testPaginationReturnsTheRequestedPageAndTheTotal(): void
    {
        for ($number = 1; $number <= 12; ++$number) {
            $this->createEvent(\sprintf('Event %02d', $number), \sprintf('2031-02-%02d 10:00:00', $number));
        }

        $thirdPage = $this->repository()->paginatePublic($this->filter(), $this->now, 3, 5);

        self::assertCount(12, $thirdPage);
        self::assertSame(['Event 11', 'Event 12'], $this->titlesOf($thirdPage));
    }

    public function testThePublicListLoadsVenuesInTheSameQuery(): void
    {
        $this->createEvent('Future Event');
        $this->entityManager->clear();

        $events = iterator_to_array($this->repository()->paginatePublic($this->filter(), $this->now, 1, 10), false);

        self::assertCount(1, $events);
        $venue = $events[0]->getVenue();
        self::assertNotNull($venue);
        self::assertFalse($this->entityManager->getUnitOfWork()->isUninitializedObject($venue));
    }

    public function testTheCitiesListContainsOnlyCitiesWithVisibleEvents(): void
    {
        $this->createEvent('Paris A', city: 'Paris');
        $this->createEvent('Paris B', city: 'Paris');
        $this->createEvent('Lyon A', city: 'Lyon');
        $this->createEvent('Nice Draft', city: 'Nice', published: false);
        $this->createEvent('Metz Past', '2030-06-01 10:00:00', city: 'Metz');

        self::assertSame(['Lyon', 'Paris'], $this->repository()->findCitiesWithUpcomingEvents($this->now));
    }

    private function createEvent(
        string $title,
        string $startsAt = '2031-02-01 10:00:00',
        string $city = 'Paris',
        EventCategory $category = EventCategory::Conference,
        string $description = 'A day of talks.',
        bool $published = true,
    ): Event {
        $start = new \DateTimeImmutable($startsAt, new \DateTimeZone('UTC'));
        $venue = CatalogBuilder::venue()->setCity($city);
        $event = CatalogBuilder::event($venue, $title)
            ->setStartAt($start)
            ->setEndAt($start->modify('+2 hours'))
            ->setCategory($category)
            ->setDescription($description);
        $ticketType = CatalogBuilder::ticketType($event);
        if ($published) {
            $event->publish(); // allowed because the event has a ticket type
        }

        $this->entityManager->persist($venue);
        $this->entityManager->persist($event);
        $this->entityManager->persist($ticketType);
        $this->entityManager->flush();

        return $event;
    }

    private function filter(
        ?string $q = null,
        ?EventCategory $category = null,
        ?string $city = null,
        ?\DateTimeImmutable $from = null,
        ?\DateTimeImmutable $to = null,
        ?EventSort $sort = null,
    ): EventFilter {
        $filter = new EventFilter();
        $filter->q = $q;
        $filter->category = $category;
        $filter->city = $city;
        $filter->from = $from;
        $filter->to = $to;
        $filter->sort = $sort;

        return $filter;
    }

    /**
     * @return list<string>
     */
    private function titles(EventFilter $filter): array
    {
        return $this->titlesOf($this->repository()->paginatePublic($filter, $this->now, 1, 50));
    }

    /**
     * @param iterable<Event> $events
     *
     * @return list<string>
     */
    private function titlesOf(iterable $events): array
    {
        $titles = [];
        foreach ($events as $event) {
            $titles[] = $event->getTitle();
        }

        return $titles;
    }

    private function repository(): EventRepository
    {
        $repository = $this->entityManager->getRepository(Event::class);
        self::assertInstanceOf(EventRepository::class, $repository);

        return $repository;
    }
}
