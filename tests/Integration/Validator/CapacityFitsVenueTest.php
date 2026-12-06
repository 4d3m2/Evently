<?php

namespace App\Tests\Integration\Validator;

use App\Entity\Event;
use App\Entity\TicketType;
use App\Entity\Venue;
use App\Tests\CatalogBuilder;
use App\Tests\DatabaseTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class CapacityFitsVenueTest extends DatabaseTestCase
{
    public function testATicketTypeExactlyFillingTheVenueIsAccepted(): void
    {
        $event = $this->createEvent(100);
        $ticketType = $this->addTicketType($event, 'Standard', 100);

        self::assertSame([], $this->violations($ticketType));
    }

    public function testATicketTypeLargerThanTheVenueIsRejected(): void
    {
        $event = $this->createEvent(100);

        $violations = $this->violations($this->unsavedTicketType($event, 'VIP', 101));

        self::assertSame(['Only 100 places are left in this venue (100 seats in total).'], $violations['capacity'] ?? []);
    }

    public function testPlacesAlreadyGivenToOtherTicketTypesAreNotAvailable(): void
    {
        $event = $this->createEvent(100);
        $this->addTicketType($event, 'Standard', 60);

        $tooMany = $this->violations($this->unsavedTicketType($event, 'VIP', 41));
        $justRight = $this->violations($this->unsavedTicketType($event, 'VIP', 40));

        self::assertSame(['Only 40 places are left in this venue (100 seats in total).'], $tooMany['capacity'] ?? []);
        self::assertSame([], $justRight);
    }

    public function testEditingATicketTypeDoesNotCountItsOwnPlacesTwice(): void
    {
        $event = $this->createEvent(100);
        $ticketType = $this->addTicketType($event, 'Standard', 100);

        $ticketType->setName('Renamed');

        self::assertSame([], $this->violations($ticketType));
    }

    public function testEachEventHasItsOwnAllocationEvenAtTheSameVenue(): void
    {
        $venue = CatalogBuilder::venue()->setCapacity(100);
        $first = CatalogBuilder::event($venue, 'First Event');
        $second = CatalogBuilder::event($venue, 'Second Event');
        $this->persistAll($venue, $first, $second);
        $this->addTicketType($first, 'Standard', 100);

        self::assertSame([], $this->violations($this->unsavedTicketType($second, 'Standard', 100)));
    }

    public function testAnEventCannotUseAVenueSmallerThanItsTicketTypesRequire(): void
    {
        $event = $this->createEvent(500);
        $this->addTicketType($event, 'Standard', 300);
        $small = CatalogBuilder::venue('Small Room')->setCapacity(299);
        $this->persistAll($small);

        $event->setVenue($small);
        $violations = $this->violations($event);

        self::assertSame(
            ['This venue has 299 seats, but the ticket types of this event already add up to 300.'],
            $violations['venue'] ?? [],
        );

        $small->setCapacity(300);
        self::assertSame([], $this->violations($event));
    }

    public function testAVenueCannotBeShrunkBelowWhatItsEventsAllocate(): void
    {
        $event = $this->createEvent(500);
        $this->addTicketType($event, 'Standard', 300);
        $venue = $event->getVenue();
        self::assertInstanceOf(Venue::class, $venue);

        $venue->setCapacity(299);
        self::assertSame(
            ['An event at this venue already allocates 300 places to its ticket types, which is more than this capacity.'],
            $this->violations($venue)['capacity'] ?? [],
        );

        $venue->setCapacity(300);
        self::assertSame([], $this->violations($venue));
    }

    public function testOnlyTheBusiestEventCountsWhenShrinkingAVenue(): void
    {
        $venue = CatalogBuilder::venue()->setCapacity(500);
        $first = CatalogBuilder::event($venue, 'First Event');
        $second = CatalogBuilder::event($venue, 'Second Event');
        $this->persistAll($venue, $first, $second);
        $this->addTicketType($first, 'Standard', 80);
        $this->addTicketType($second, 'Standard', 80);

        // 80 + 80 = 160 would be the wrong sum: each event has the venue to itself.
        $venue->setCapacity(100);

        self::assertSame([], $this->violations($venue));
    }

    public function testANewVenueIsAlwaysAccepted(): void
    {
        self::assertSame([], $this->violations(CatalogBuilder::venue()));
    }

    private function createEvent(int $venueCapacity, string $title = 'Security Conference'): Event
    {
        $venue = CatalogBuilder::venue()->setCapacity($venueCapacity);
        $event = CatalogBuilder::event($venue, $title);
        $this->persistAll($venue, $event);

        return $event;
    }

    private function addTicketType(Event $event, string $name, int $capacity): TicketType
    {
        $ticketType = CatalogBuilder::ticketType($event, $name)->setCapacity($capacity);
        $this->persistAll($ticketType);

        return $ticketType;
    }

    /** A ticket type for the event that is not saved and not in the event's collection yet (as in the admin form). */
    private function unsavedTicketType(Event $event, string $name, int $capacity): TicketType
    {
        return (new TicketType())
            ->setName($name)
            ->setCapacity($capacity)
            ->setPriceInCents(1000)
            ->setEvent($event);
    }

    private function persistAll(object ...$entities): void
    {
        foreach ($entities as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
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
