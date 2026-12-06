<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Reservation;
use App\Entity\TicketType;
use App\Entity\User;
use App\Enum\ReservationStatus;
use PHPUnit\Framework\TestCase;

class ReservationTest extends TestCase
{
    public function testNewReservationIsConfirmedAndNotCancelled(): void
    {
        $reservation = $this->reservation();

        self::assertSame(ReservationStatus::Confirmed, $reservation->getStatus());
        self::assertFalse($reservation->isCancelled());
        self::assertNull($reservation->getCancelledAt());
    }

    public function testThePriceIsSnapshottedFromTheTicketType(): void
    {
        $ticketType = (new TicketType())->setPriceInCents(2500);
        $reservation = new Reservation(new User(), $ticketType, 2);

        $ticketType->setPriceInCents(9900);

        self::assertSame(2500, $reservation->getUnitPriceInCents());
    }

    public function testTheTotalIsQuantityTimesTheUnitPrice(): void
    {
        $reservation = $this->reservation(quantity: 3, priceInCents: 2500);

        self::assertSame(7500, $reservation->getTotalPriceInCents());
    }

    public function testTheReferenceIs16UppercaseHexCharacters(): void
    {
        self::assertMatchesRegularExpression('/^[0-9A-F]{16}$/', $this->reservation()->getReference());
    }

    public function testTwoReservationsGetDifferentReferences(): void
    {
        self::assertNotSame($this->reservation()->getReference(), $this->reservation()->getReference());
    }

    public function testTheFormattedReferenceIsGroupedByFour(): void
    {
        self::assertMatchesRegularExpression('/^[0-9A-F]{4}(-[0-9A-F]{4}){3}$/', $this->reservation()->getFormattedReference());
    }

    public function testCancellingMarksTheReservationAndRecordsWhen(): void
    {
        $now = new \DateTimeImmutable('2030-01-01 10:00:00', new \DateTimeZone('UTC'));
        $reservation = $this->reservation();

        $reservation->cancel($now);

        self::assertTrue($reservation->isCancelled());
        self::assertSame(ReservationStatus::Cancelled, $reservation->getStatus());
        self::assertEquals($now, $reservation->getCancelledAt());
    }

    public function testACancelledReservationCannotBeCancelledAgain(): void
    {
        $reservation = $this->reservation()->cancel();

        $this->expectException(\LogicException::class);
        $reservation->cancel();
    }

    public function testAReservationCannotBeMadeForATicketTypeThatHasNoPrice(): void
    {
        $this->expectException(\LogicException::class);

        new Reservation(new User(), new TicketType(), 1);
    }

    private function reservation(int $quantity = 2, int $priceInCents = 2500): Reservation
    {
        return new Reservation(new User(), (new TicketType())->setPriceInCents($priceInCents), $quantity);
    }
}
