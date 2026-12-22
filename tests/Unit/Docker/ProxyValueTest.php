<?php

namespace App\Tests\Unit\Docker;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once \dirname(__DIR__, 3).'/.docker/prod/check-proxies.php';

/**
 * The entrypoint refuses to start with a bad SYMFONY_TRUSTED_PROXIES value, because Symfony would
 * silently ignore it. These cases pin what is accepted and what is refused, including both sides
 * of the narrowest range allowed.
 */
class ProxyValueTest extends TestCase
{
    /**
     * @return \Generator<string, array{string}>
     */
    public static function acceptedValues(): \Generator
    {
        foreach ([
            'private_ranges',
            '10.0.0.0/8',
            '172.16.0.0/12',
            '192.168.1.1',
            '10.1.2.3/32',
            '172.18.0.0/16,10.0.0.0/8',
            '::1',
            'fd00::/8',
            '2001:db8::/32',
            '127.0.0.0/8,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16,173.245.48.0/20,172.64.0.0/13,2400:cb00::/32,2a06:98c0::/29',
        ] as $value) {
            yield $value => [$value];
        }
    }

    /**
     * @return \Generator<string, array{string}>
     */
    public static function refusedValues(): \Generator
    {
        foreach ([
            '',
            'none',
            'REMOTE_ADDR',
            'not-an-address',
            '0.0.0.0/0',
            '::/0',
            '10.0.0.0/7',
            '10.0.0.0/33',
            '2001:db8::/129',
            '10.0.0.0/abc',
            '10.0.0.0/',
            '10.0.0.0/-1',
            '10.0.0.0/8/8',
            '999.1.1.1',
            '10.0.0.1, 10.0.0.2',
            '10.0.0.1,',
            'private_ranges,10.0.0.1',
        ] as $value) {
            yield '' === $value ? '(empty)' : $value => [$value];
        }
    }

    #[DataProvider('acceptedValues')]
    public function testAcceptsAValueSymfonyUnderstands(string $value): void
    {
        self::assertNull(\evently_proxy_value_error($value));
    }

    #[DataProvider('refusedValues')]
    public function testRefusesEverythingElse(string $value): void
    {
        self::assertNotNull(\evently_proxy_value_error($value), "'$value' must be refused");
    }

    public function testTheReasonNamesTheOffendingItem(): void
    {
        $reason = \evently_proxy_value_error('10.0.0.1,not-an-address');

        self::assertNotNull($reason);
        self::assertStringContainsString('not-an-address', $reason);
    }
}
