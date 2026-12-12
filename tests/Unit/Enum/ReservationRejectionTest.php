<?php

namespace App\Tests\Unit\Enum;

use App\Enum\ReservationRejection;
use App\Exception\ReservationRejectedException;
use PHPUnit\Framework\TestCase;

final class ReservationRejectionTest extends TestCase
{
    public function testEveryReasonHasAVisitorMessage(): void
    {
        foreach (ReservationRejection::cases() as $reason) {
            self::assertNotSame('', $reason->message());
        }
    }

    public function testExceptionCarriesItsReasonAndMessage(): void
    {
        $exception = new ReservationRejectedException(ReservationRejection::NotEnoughPlaces);

        self::assertSame(ReservationRejection::NotEnoughPlaces, $exception->reason);
        self::assertSame(ReservationRejection::NotEnoughPlaces->message(), $exception->getMessage());
    }

    public function testClosedMessageDoesNotSayWhyTheEventIsClosed(): void
    {
        $message = strtolower(ReservationRejection::EventClosed->message());

        self::assertStringNotContainsString('draft', $message);
        self::assertStringNotContainsString('started', $message);
    }
}
