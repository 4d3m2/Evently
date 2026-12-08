<?php

namespace App\Tests\Unit\Dto;

use App\Dto\TicketTypeAvailability;
use App\Entity\TicketType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TicketTypeAvailabilityTest extends TestCase
{
    #[DataProvider('cases')]
    public function testTheRemainingPlacesAndTheDisplayStatus(int $capacity, int $taken, int $remaining, bool $soldOut, bool $low): void
    {
        $availability = new TicketTypeAvailability((new TicketType())->setCapacity($capacity), $taken);

        self::assertSame($remaining, $availability->remaining());
        self::assertSame($soldOut, $availability->isSoldOut());
        self::assertSame($low, $availability->isLow());
    }

    /**
     * @return iterable<string, array{int, int, int, bool, bool}>
     */
    public static function cases(): iterable
    {
        yield 'nothing taken' => [100, 0, 100, false, false];
        yield 'plenty left' => [100, 50, 50, false, false];
        yield 'one above the threshold' => [100, 89, 11, false, false];
        yield 'exactly at the threshold' => [100, 90, 10, false, true];
        yield 'one place left' => [100, 99, 1, false, true];
        yield 'sold out exactly' => [100, 100, 0, true, false];
        yield 'capacity lowered below what is taken' => [100, 120, 0, true, false];
    }
}
