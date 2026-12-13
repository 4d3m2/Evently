<?php

namespace App\Tests\Concurrency;

use App\Tests\CatalogBuilder;
use App\Tests\CommittedDataTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

/**
 * Several real PHP processes, each with its own database connection, race for the same places.
 * Only the lock in ReservationService stops them from selling more places than exist.
 */
final class ReservationRaceTest extends CommittedDataTestCase
{
    /**
     * @return iterable<string, array{int, int, int, int}> capacity, buyers, quantity each, expected winners
     */
    public static function scenarios(): iterable
    {
        yield 'the last place, 8 buyers' => [1, 8, 1, 1];
        yield 'five places, 12 buyers' => [5, 12, 1, 5];
        yield 'ten places, 6 buyers wanting 3 each' => [10, 6, 3, 3];
    }

    #[DataProvider('scenarios')]
    public function testNeverSellsMoreThanTheCapacity(int $capacity, int $buyers, int $quantity, int $expectedWinners): void
    {
        [$ticketTypeId, $userIds] = $this->createCatalog($capacity, $buyers);

        $labels = $this->raceFor($ticketTypeId, $userIds, $quantity);
        $counts = array_count_values($labels);
        $summary = 'Outcomes: '.json_encode($counts, \JSON_THROW_ON_ERROR);

        self::assertSame($expectedWinners, $counts['reserved'] ?? 0, $summary);
        self::assertSame($buyers - $expectedWinners, $counts['rejected:not_enough_places'] ?? 0, $summary);

        // The database has the last word, not what the processes claim.
        $connection = $this->entityManager->getConnection();
        $sold = (int) $connection->fetchOne(
            "SELECT COALESCE(SUM(quantity), 0) FROM reservation WHERE ticket_type_id = ? AND status = 'confirmed'",
            [$ticketTypeId],
        );
        $rows = (int) $connection->fetchOne('SELECT COUNT(*) FROM reservation WHERE ticket_type_id = ?', [$ticketTypeId]);

        self::assertLessThanOrEqual($capacity, $sold, 'OVERSOLD: more places sold than exist. '.$summary);
        self::assertSame($expectedWinners * $quantity, $sold, $summary);
        self::assertSame($expectedWinners, $rows, $summary);
    }

    /**
     * Committed to the database (autocommit), so that other processes can see it.
     *
     * @return array{int, list<int>} ticket type id, one user id per buyer
     */
    private function createCatalog(int $capacity, int $buyers): array
    {
        $token = self::MARKER.bin2hex(random_bytes(4));
        $venue = CatalogBuilder::venue($token);
        $event = CatalogBuilder::event($venue, 'Race event');
        $ticketType = CatalogBuilder::ticketType($event)->setCapacity($capacity);
        $event->publish();

        foreach ([$venue, $event, $ticketType] as $entity) {
            $this->entityManager->persist($entity);
        }

        $users = [];
        for ($i = 1; $i <= $buyers; ++$i) {
            $users[] = $user = CatalogBuilder::user($token.'-'.$i.'@example.test');
            $this->entityManager->persist($user);
        }
        $this->entityManager->flush();

        $ticketTypeId = $ticketType->getId();
        self::assertNotNull($ticketTypeId);

        $userIds = [];
        foreach ($users as $user) {
            $id = $user->getId();
            self::assertNotNull($id);
            $userIds[] = $id;
        }

        return [$ticketTypeId, $userIds];
    }

    /**
     * @param list<int> $userIds
     *
     * @return list<string> one label per buyer: "reserved", "rejected:<reason>" or "error"
     */
    private function raceFor(int $ticketTypeId, array $userIds, int $quantity): array
    {
        $script = \dirname(__DIR__).'/Support/race_reserve.php';
        $root = \dirname(__DIR__, 2);

        $processes = [];
        $inputs = [];

        try {
            foreach ($userIds as $userId) {
                $input = new InputStream();
                $process = new Process(
                    [\PHP_BINARY, $script, (string) $userId, (string) $ticketTypeId, (string) $quantity, '150'],
                    $root,
                    ['APP_ENV' => 'test', 'APP_DEBUG' => '0'],
                );
                $process->setInput($input);
                $process->setTimeout(60);
                $process->start();
                $processes[] = $process;
                $inputs[] = $input;
            }

            $this->waitUntilAllAreReady($processes);

            // The starting gun: every buyer is booted and blocked, now they all go at once.
            foreach ($inputs as $input) {
                $input->write("GO\n");
                $input->close();
            }

            // InputStream only queues the data: it reaches a child's stdin when that process is
            // polled. Poll ALL of them in a loop, so that no buyer waits for another one to finish.
            do {
                $stillRunning = false;
                foreach ($processes as $process) {
                    $stillRunning = $process->isRunning() || $stillRunning;
                }
                usleep(1000);
            } while ($stillRunning);

            $labels = [];
            foreach ($processes as $process) {
                $labels[] = $this->labelOf($process);
            }

            return $labels;
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(0);
                }
            }
        }
    }

    /**
     * @param list<Process> $processes
     */
    private function waitUntilAllAreReady(array $processes): void
    {
        $deadline = microtime(true) + 30;

        foreach ($processes as $process) {
            while (!str_contains($process->getOutput(), "READY\n")) {
                if (!$process->isRunning()) {
                    self::fail('A buyer process stopped before it was ready: '.$process->getOutput().$process->getErrorOutput());
                }
                if (microtime(true) > $deadline) {
                    self::fail('Timed out while waiting for the buyer processes to boot.');
                }
                usleep(10_000);
            }
        }
    }

    private function labelOf(Process $process): string
    {
        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());

        $lines = array_values(array_filter(
            array_map('trim', explode("\n", $process->getOutput())),
            static fn (string $line): bool => '' !== $line,
        ));
        $last = array_pop($lines);
        self::assertIsString($last);

        $data = json_decode($last, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data, 'Unexpected output: '.$last);
        $outcome = $data['outcome'] ?? null;
        self::assertIsString($outcome, 'Unexpected output: '.$last);

        if ('rejected' === $outcome && \is_string($data['reason'] ?? null)) {
            return 'rejected:'.$data['reason'];
        }

        return 'error' === $outcome ? 'error: '.(\is_string($data['detail'] ?? null) ? $data['detail'] : '?') : $outcome;
    }
}
