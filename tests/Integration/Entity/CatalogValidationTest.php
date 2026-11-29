<?php

namespace App\Tests\Integration\Entity;

use App\Tests\CatalogBuilder;
use App\Tests\DatabaseTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class CatalogValidationTest extends DatabaseTestCase
{
    private const UTC = 'UTC';

    public function testValidVenueHasNoViolations(): void
    {
        self::assertSame([], $this->violations(CatalogBuilder::venue()));
    }

    public function testBlankNameAndNonPositiveCapacityAreRejectedForAVenue(): void
    {
        $venue = CatalogBuilder::venue()->setName('   ')->setCapacity(0);

        $violations = $this->violations($venue);

        self::assertArrayHasKey('name', $violations);
        self::assertArrayHasKey('capacity', $violations);
    }

    public function testAVenueCapacityAboveTheUpperBoundIsRejected(): void
    {
        $violations = $this->violations(CatalogBuilder::venue()->setCapacity(1_000_001));

        self::assertArrayHasKey('capacity', $violations);
    }

    public function testValidEventHasNoViolations(): void
    {
        self::assertSame([], $this->violations(CatalogBuilder::event(CatalogBuilder::venue())));
    }

    public function testATitleThatIsTooShortIsRejected(): void
    {
        $event = CatalogBuilder::event(CatalogBuilder::venue())->setTitle('ab');

        self::assertArrayHasKey('title', $this->violations($event));
    }

    public function testAnEventCannotEndBeforeItStarts(): void
    {
        $event = CatalogBuilder::event(CatalogBuilder::venue())
            ->setEndAt(new \DateTimeImmutable('-1 day', new \DateTimeZone(self::UTC)));

        $violations = $this->violations($event);

        self::assertArrayHasKey('endAt', $violations);
        self::assertSame(['The event must end after it starts.'], $violations['endAt']);
    }

    public function testAnEventWithoutVenueOrDatesIsRejected(): void
    {
        $event = CatalogBuilder::event(CatalogBuilder::venue())
            ->setVenue(null)
            ->setStartAt(null)
            ->setEndAt(null);

        $violations = $this->violations($event);

        self::assertArrayHasKey('venue', $violations);
        self::assertArrayHasKey('startAt', $violations);
        self::assertArrayHasKey('endAt', $violations);
    }

    public function testValidTicketTypeHasNoViolations(): void
    {
        $event = CatalogBuilder::event(CatalogBuilder::venue());

        self::assertSame([], $this->violations(CatalogBuilder::ticketType($event)));
    }

    public function testFreeTicketsAreAllowed(): void
    {
        $ticketType = CatalogBuilder::ticketType(CatalogBuilder::event(CatalogBuilder::venue()))->setPriceInCents(0);

        self::assertSame([], $this->violations($ticketType));
    }

    public function testANegativePriceIsRejected(): void
    {
        $ticketType = CatalogBuilder::ticketType(CatalogBuilder::event(CatalogBuilder::venue()))->setPriceInCents(-1);

        self::assertArrayHasKey('priceInCents', $this->violations($ticketType));
    }

    public function testAZeroCapacityIsRejected(): void
    {
        $ticketType = CatalogBuilder::ticketType(CatalogBuilder::event(CatalogBuilder::venue()))->setCapacity(0);

        self::assertArrayHasKey('capacity', $this->violations($ticketType));
    }

    public function testATicketTypeWithoutAnEventIsRejected(): void
    {
        $ticketType = CatalogBuilder::ticketType(CatalogBuilder::event(CatalogBuilder::venue()))->setEvent(null);

        self::assertArrayHasKey('event', $this->violations($ticketType));
    }

    public function testADuplicateTicketTypeNameWithinTheSameEventIsReported(): void
    {
        $venue = CatalogBuilder::venue();
        $event = CatalogBuilder::event($venue);
        $this->entityManager->persist($venue);
        $this->entityManager->persist($event);
        $this->entityManager->persist(CatalogBuilder::ticketType($event, 'VIP'));
        $this->entityManager->flush();

        $violations = $this->violations(CatalogBuilder::ticketType($event, 'VIP'));

        self::assertSame(['This event already has a ticket type with that name.'], $violations['name'] ?? []);
    }

    /**
     * @return array<string, list<string>> messages grouped by the property they are about
     */
    private function violations(object $subject): array
    {
        $validator = self::getContainer()->get(ValidatorInterface::class);
        self::assertInstanceOf(ValidatorInterface::class, $validator);

        $result = [];
        foreach ($validator->validate($subject) as $violation) {
            $result[$violation->getPropertyPath()][] = (string) $violation->getMessage();
        }

        return $result;
    }
}
