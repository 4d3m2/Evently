<?php

namespace App\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * For the rare test that must COMMIT real rows, because other processes have to see them.
 * Everything it creates carries the marker "race-" and is deleted before and after each test.
 *
 * Do not use it for ordinary tests: DatabaseTestCase (rolled-back transaction) is faster and safer.
 */
abstract class CommittedDataTestCase extends KernelTestCase
{
    protected const MARKER = 'race-';

    protected EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel();

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $this->entityManager = $entityManager;

        $database = $this->entityManager->getConnection()->fetchOne('SELECT current_database()');
        self::assertIsString($database);
        self::assertStringEndsWith('_test', $database, 'Refusing to COMMIT test data into a database that is not a test database.');

        $this->purge(); // leftovers of a crashed run would break the tests that count rows
    }

    protected function tearDown(): void
    {
        try {
            $this->purge();
        } finally {
            parent::tearDown();
        }
    }

    /** Children first: reservations block the deletion of ticket types and users (RESTRICT). */
    private function purge(): void
    {
        $connection = $this->entityManager->getConnection();
        $like = self::MARKER.'%';

        $connection->executeStatement(
            'DELETE FROM reservation WHERE ticket_type_id IN (
                SELECT t.id FROM ticket_type t JOIN event e ON e.id = t.event_id JOIN venue v ON v.id = e.venue_id WHERE v.name LIKE ?)',
            [$like],
        );
        $connection->executeStatement(
            'DELETE FROM ticket_type WHERE event_id IN (
                SELECT e.id FROM event e JOIN venue v ON v.id = e.venue_id WHERE v.name LIKE ?)',
            [$like],
        );
        $connection->executeStatement('DELETE FROM event WHERE venue_id IN (SELECT id FROM venue WHERE name LIKE ?)', [$like]);
        $connection->executeStatement('DELETE FROM venue WHERE name LIKE ?', [$like]);
        $connection->executeStatement('DELETE FROM app_user WHERE email LIKE ?', [$like]);
    }
}
