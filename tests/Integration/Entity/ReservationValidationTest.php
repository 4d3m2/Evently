<?php

namespace App\Tests\Integration\Entity;

use App\Entity\Reservation;
use App\Tests\CatalogBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class ReservationValidationTest extends KernelTestCase
{
    #[DataProvider('validQuantities')]
    public function testQuantitiesFromOneToTenAreAccepted(int $quantity): void
    {
        self::assertCount(0, $this->validate($this->reservationWithQuantity($quantity)));
    }

    #[DataProvider('invalidQuantities')]
    public function testQuantitiesOutsideOneToTenAreRejected(int $quantity): void
    {
        $violations = $this->validate($this->reservationWithQuantity($quantity));

        self::assertCount(1, $violations);
        self::assertSame('quantity', $violations[0]?->getPropertyPath());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function validQuantities(): iterable
    {
        yield 'minimum' => [1];
        yield 'middle' => [5];
        yield 'maximum' => [Reservation::MAX_QUANTITY];
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidQuantities(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-3];
        yield 'one above the maximum' => [Reservation::MAX_QUANTITY + 1];
        yield 'absurdly large' => [100_000];
    }

    private function reservationWithQuantity(int $quantity): Reservation
    {
        $ticketType = CatalogBuilder::ticketType(CatalogBuilder::event(CatalogBuilder::venue()));

        return CatalogBuilder::reservation(CatalogBuilder::user(), $ticketType, $quantity);
    }

    /**
     * @return \Symfony\Component\Validator\ConstraintViolationListInterface
     */
    private function validate(object $subject)
    {
        self::bootKernel();
        $validator = self::getContainer()->get(ValidatorInterface::class);
        self::assertInstanceOf(ValidatorInterface::class, $validator);

        return $validator->validate($subject);
    }
}
