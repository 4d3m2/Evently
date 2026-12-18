<?php

namespace App\Tests\Integration\Demo;

use App\Entity\Event;
use App\Entity\Reservation;
use App\Entity\TicketType;
use App\Entity\Venue;
use App\Repository\ReservationRepository;
use App\Tests\DatabaseTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

require_once \dirname(__DIR__, 3).'/demo/seed_data.php';

/**
 * Integration test (kernel and a real database, no HTTP): the demo seed produces data that obeys
 * the same rules as data entered through the application. Everything is rolled back afterwards.
 */
class DemoSeedTest extends DatabaseTestCase
{
    private const SEED_DAY = '2026-12-22 10:00:00';
    private const DEMO_DAY = '2027-01-12 09:00:00';

    protected function setUp(): void
    {
        parent::setUp();

        $existing = $this->entityManager->getRepository(Venue::class)->count([])
            + $this->entityManager->getRepository(Event::class)->count([]);
        self::assertSame(0, $existing, 'The test database already contains venues or events, so the seed guard would refuse for the wrong reason.');
    }

    /**
     * @return array{venues: int, events: int, published: int, ticketTypes: int, clients: int, deactivated: int, reservations: int, cancelled: int, skipped: int, tickets: int, firstEvent: string, lastEvent: string}
     */
    private function seed(): array
    {
        return \demo_seed($this->entityManager, new \DateTimeImmutable(self::SEED_DAY, new \DateTimeZone('UTC')), 'demo-client-hash', 'random-hash');
    }

    private function reservations(): ReservationRepository
    {
        $repository = $this->entityManager->getRepository(Reservation::class);
        self::assertInstanceOf(ReservationRepository::class, $repository);

        return $repository;
    }

    public function testTheSeedCreatesWhatTheCatalogDescribes(): void
    {
        $summary = $this->seed();
        $events = \demo_events();

        self::assertSame(\count(\demo_venues()), $summary['venues']);
        self::assertSame(\count($events), $summary['events']);
        self::assertSame(\count(array_filter($events, static fn (array $event): bool => $event['published'])), $summary['published']);
        self::assertSame(array_sum(array_map(static fn (array $event): int => \count($event['tickets']), $events)), $summary['ticketTypes']);
        self::assertSame(DEMO_CLIENT_COUNT, $summary['clients']);
        self::assertSame(DEMO_CLIENT_COUNT - DEMO_DEACTIVATED_FROM, $summary['deactivated']);
        self::assertGreaterThan(0, $summary['cancelled']);
        self::assertGreaterThan($summary['cancelled'], $summary['reservations']);
    }

    public function testNoTicketTypeIsOversoldAndOneIsSoldOut(): void
    {
        $this->seed();
        $reservations = $this->reservations();

        $soldOut = 0;
        foreach ($this->entityManager->getRepository(TicketType::class)->findAll() as $ticketType) {
            $confirmed = $reservations->confirmedQuantityForTicketType($ticketType);
            self::assertLessThanOrEqual($ticketType->getCapacity(), $confirmed, \sprintf('"%s" is oversold', $ticketType->getName()));

            if ($confirmed === $ticketType->getCapacity()) {
                ++$soldOut;
                self::assertSame(DEMO_SOLD_OUT_TICKET, $ticketType->getName());
            }
        }

        self::assertSame(1, $soldOut, 'Exactly one ticket type must be sold out');
    }

    public function testTheCapacityRuleRefusedAtLeastOneRequest(): void
    {
        // The over-ask on the sold-out ticket type is always refused, so this is never zero.
        self::assertGreaterThanOrEqual(1, $this->seed()['skipped']);
    }

    public function testDraftsHaveNoReservations(): void
    {
        $this->seed();
        $reservations = $this->reservations();

        $drafts = 0;
        foreach ($this->entityManager->getRepository(Event::class)->findAll() as $event) {
            if (!$event->isPublished()) {
                ++$drafts;
                self::assertSame(0, $reservations->countForEvent($event), $event->getTitle());
            }
        }

        self::assertGreaterThan(0, $drafts);
    }

    public function testEverythingPassesTheRealValidation(): void
    {
        $this->seed();
        $validator = self::getContainer()->get('validator');
        self::assertInstanceOf(ValidatorInterface::class, $validator);

        $objects = [
            ...$this->entityManager->getRepository(Venue::class)->findAll(),
            ...$this->entityManager->getRepository(Event::class)->findAll(),
            ...$this->entityManager->getRepository(TicketType::class)->findAll(),
        ];
        self::assertNotSame([], $objects);

        foreach ($objects as $object) {
            self::assertCount(0, $validator->validate($object), $object::class.' failed validation');
        }
    }

    public function testEveryEventIsStillOpenOnTheDemoDay(): void
    {
        $this->seed();
        $demoDay = new \DateTimeImmutable(self::DEMO_DAY, new \DateTimeZone('UTC'));

        foreach ($this->entityManager->getRepository(Event::class)->findAll() as $event) {
            self::assertFalse($event->hasStarted($demoDay), $event->getTitle());
            self::assertSame($event->isPublished(), $event->isOpenForReservations($demoDay), $event->getTitle());
        }
    }

    public function testPostersMatchTheGeneratedFiles(): void
    {
        $this->seed();

        $expected = array_map(\demo_poster_filename(...), array_keys(\demo_events()));
        $actual = array_map(
            static fn (Event $event): ?string => $event->getPosterFilename(),
            $this->entityManager->getRepository(Event::class)->findAll(),
        );
        sort($expected);
        sort($actual);

        self::assertSame($expected, $actual);
    }

    public function testASecondRunIsRefused(): void
    {
        $this->seed();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('already contains');
        $this->seed();
    }
}
