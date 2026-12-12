<?php

namespace App\Tests\Unit\Service;

use App\Enum\ReservationRejection;
use App\Exception\ReservationRejectedException;
use App\Repository\ReservationRepository;
use App\Service\ReservationService;
use App\Tests\CatalogBuilder;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReservationServiceQuantityTest extends TestCase
{
    /**
     * @return iterable<string, array{int}>
     */
    public static function invalidQuantities(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-1];
        yield 'large negative' => [-5];
        yield 'one over the maximum' => [11];
        yield 'absurdly large' => [9999];
        yield 'PHP_INT_MAX' => [\PHP_INT_MAX];
        yield 'PHP_INT_MIN' => [\PHP_INT_MIN];
    }

    #[DataProvider('invalidQuantities')]
    public function testInvalidQuantityIsRejectedBeforeTheDatabaseIsTouched(int $quantity): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('persist');
        $entityManager->expects(self::never())->method('flush');

        $repository = $this->createMock(ReservationRepository::class);
        $repository->expects(self::never())->method('confirmedQuantityForTicketType');

        $service = new ReservationService($entityManager, $repository);
        $ticketType = CatalogBuilder::ticketType(CatalogBuilder::event(CatalogBuilder::venue()));

        try {
            $service->reserve(CatalogBuilder::user(), $ticketType, $quantity);
        } catch (ReservationRejectedException $exception) {
            self::assertSame(ReservationRejection::InvalidQuantity, $exception->reason);

            return;
        }

        self::fail('A quantity of '.$quantity.' should have been rejected.');
    }
}
