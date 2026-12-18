<?php

namespace App\Tests\Unit\Demo;

use PHPUnit\Framework\TestCase;

require_once \dirname(__DIR__, 3).'/demo/seed_data.php';

class DemoClientsTest extends TestCase
{
    public function testThereAreEnoughUniqueClientsOnTheReservedDomain(): void
    {
        $clients = \demo_clients();

        self::assertCount(DEMO_CLIENT_COUNT, $clients);
        self::assertSame('demo.client@example.com', $clients[0]['email']);

        $emails = array_column($clients, 'email');
        self::assertSame($emails, array_values(array_unique($emails)), 'Two demo clients share an email address');

        foreach ($clients as $client) {
            self::assertMatchesRegularExpression('/^[a-z.]+@example\.com$/', $client['email']);
            self::assertLessThanOrEqual(180, \strlen($client['email']));
            self::assertLessThanOrEqual(100, mb_strlen($client['name']));
        }
    }

    public function testSomeClientsAreDeactivatedButTheDemoClientIsNot(): void
    {
        self::assertGreaterThan(0, DEMO_DEACTIVATED_FROM);
        self::assertLessThan(DEMO_CLIENT_COUNT, DEMO_DEACTIVATED_FROM);
    }
}
