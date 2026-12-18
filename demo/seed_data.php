<?php

declare(strict_types=1);

use App\Entity\Event;
use App\Entity\Reservation;
use App\Entity\TicketType;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\EventCategory;
use Doctrine\ORM\EntityManagerInterface;

require_once __DIR__.'/lib.php';

const DEMO_RANDOM_SEED = 20261222;
const DEMO_CLIENT_COUNT = 25;
/** Accounts from this index on are deactivated, so the admin list shows both states. */
const DEMO_DEACTIVATED_FROM = 22;
/** One ticket type is sold out on purpose: the demo shows that state and the capacity rule is exercised. */
const DEMO_SOLD_OUT_SLUG = 'symfony-in-practice';
const DEMO_SOLD_OUT_TICKET = 'Team pass';

/**
 * @return list<string>
 */
function demo_first_names(): array
{
    return [
        'Demo', 'Salma', 'Youssef', 'Ines', 'Karim', 'Mariem', 'Walid', 'Rania', 'Hedi', 'Nour',
        'Sami', 'Yasmine', 'Oussama', 'Hiba', 'Firas', 'Sarra', 'Bilel', 'Emna', 'Anis', 'Lina',
        'Zied', 'Meriem', 'Fares', 'Asma', 'Khalil',
    ];
}

/**
 * @return list<string>
 */
function demo_last_names(): array
{
    return [
        'Trabelsi', 'Gharbi', 'Mansour', 'Chaabane', 'Jebali', 'Ben Salah', 'Haddad', 'Saidi', 'Mejri', 'Khelifi',
        'Bouzid', 'Dridi', 'Hamdi', 'Nasri', 'Ayari', 'Tlili', 'Zouari', 'Kacem', 'Mabrouk', 'Sassi',
        'Brahmi', 'Jlassi', 'Bouaziz', 'Karoui', 'Maaloul',
    ];
}

/**
 * The first client is the demo login. Every address is on example.com, a domain reserved for examples.
 *
 * @return list<array{email: string, name: string}>
 */
function demo_clients(): array
{
    $first = demo_first_names();
    $last = demo_last_names();
    $clients = [['email' => 'demo.client@example.com', 'name' => 'Demo Client']];

    for ($i = 1; $i < DEMO_CLIENT_COUNT; ++$i) {
        $given = $first[$i];
        $family = $last[($i * 3 + 1) % \count($last)];
        $clients[] = [
            'email' => strtolower($given).'.'.strtolower(str_replace(' ', '', $family)).'@example.com',
            'name' => $given.' '.$family,
        ];
    }

    return $clients;
}

/**
 * Favours the first (standard) ticket type, as real sales would.
 *
 * @param list<TicketType> $tickets
 */
function demo_pick_ticket(array $tickets): TicketType
{
    $roll = mt_rand(1, 100);
    $index = $roll <= 55 ? 0 : ($roll <= 85 ? 1 : 2);

    return $tickets[min($index, \count($tickets) - 1)];
}

function demo_pick_quantity(): int
{
    $roll = mt_rand(1, 100);

    return $roll <= 45 ? 1 : ($roll <= 75 ? 2 : ($roll <= 90 ? 3 : 4));
}

/**
 * The seed's own copy of the rule the real reservation service enforces: never more places than are left.
 * Returns null when the request does not fit. A cancelled reservation frees its places, so it does not count as sold.
 *
 * @param array<int, int> $sold confirmed places per ticket type, by object id
 */
function demo_reserve(EntityManagerInterface $em, User $user, TicketType $ticket, int $quantity, array &$sold, bool $cancelled): ?Reservation
{
    $id = spl_object_id($ticket);
    if ($quantity > $ticket->getCapacity() - ($sold[$id] ?? 0)) {
        return null;
    }

    $reservation = new Reservation($user, $ticket, $quantity);
    if ($cancelled) {
        $reservation->cancel();
    } else {
        $sold[$id] = ($sold[$id] ?? 0) + $quantity;
    }
    $em->persist($reservation);

    return $reservation;
}

/**
 * Fills an EMPTY database with fictional venues, events, ticket types, clients and reservations.
 * Deterministic: the same inputs always produce the same data. Everything happens in one
 * transaction. The hashes are passed in so that tests do not pay for a slow password hash.
 *
 * @return array{venues: int, events: int, published: int, ticketTypes: int, clients: int, deactivated: int, reservations: int, cancelled: int, skipped: int, tickets: int, firstEvent: string, lastEvent: string}
 */
function demo_seed(EntityManagerInterface $em, DateTimeImmutable $today, string $demoClientHash, string $randomHash): array
{
    if ($em->getRepository(Venue::class)->count([]) > 0 || $em->getRepository(Event::class)->count([]) > 0) {
        throw new RuntimeException('The database already contains venues or events. The demo seed only runs on a database without them.');
    }

    mt_srand(DEMO_RANDOM_SEED);
    $localToday = $today->setTimezone(new DateTimeZone('Africa/Tunis'))->setTime(0, 0);
    $utc = new DateTimeZone('UTC');

    return $em->wrapInTransaction(static function () use ($em, $localToday, $utc, $demoClientHash, $randomHash): array {
        $venues = [];
        foreach (demo_venues() as $key => $data) {
            $venue = (new Venue())
                ->setName($data['name'])
                ->setAddress($data['address'])
                ->setCity($data['city'])
                ->setCapacity($data['capacity'])
                ->setDescription('A fictional venue created for the demo data.');
            $em->persist($venue);
            $venues[$key] = $venue;
        }

        /** @var array<string, list<TicketType>> $ticketsBySlug */
        $ticketsBySlug = [];
        $starts = [];
        $published = 0;
        $ticketTypeCount = 0;

        foreach (demo_events() as $slug => $data) {
            $start = $localToday->modify('+'.$data['startInDays'].' days')->setTime($data['startHour'], 0)->setTimezone($utc);
            $starts[] = $start;

            $event = (new Event())
                ->setTitle($data['title'])
                ->setDescription($data['description'])
                ->setCategory(EventCategory::from($data['category']))
                ->setVenue($venues[$data['venue']])
                ->setStartAt($start)
                ->setEndAt($start->modify('+'.$data['hours'].' hours'))
                ->setPosterFilename(demo_poster_filename($slug));
            $em->persist($event);

            $ticketsBySlug[$slug] = [];
            foreach ($data['tickets'] as $definition) {
                $ticket = (new TicketType())
                    ->setName($definition['name'])
                    ->setDescription(null)
                    ->setPriceInCents($definition['price'])
                    ->setCapacity($definition['capacity']);
                $event->addTicketType($ticket);
                $em->persist($ticket);
                $ticketsBySlug[$slug][] = $ticket;
                ++$ticketTypeCount;
            }

            // publish() needs at least one ticket type, which is why it comes last.
            if ($data['published']) {
                $event->publish();
                ++$published;
            }
        }

        $users = [];
        foreach (demo_clients() as $index => $client) {
            $user = (new User())
                ->setEmail($client['email'])
                ->setFullName($client['name'])
                ->setPassword(0 === $index ? $demoClientHash : $randomHash);
            if ($index >= DEMO_DEACTIVATED_FROM) {
                $user->setActive(false);
            }
            $em->persist($user);
            $users[] = $user;
        }

        /** @var array<int, int> $sold confirmed places per ticket type, by object id */
        $sold = [];
        $reservations = 0;
        $cancelled = 0;
        $skipped = 0;
        $tickets = 0;

        // Sold-out ticket type first: fill every place, then ask for more, which must be refused.
        $soldOut = null;
        foreach ($ticketsBySlug[DEMO_SOLD_OUT_SLUG] ?? [] as $candidate) {
            if (DEMO_SOLD_OUT_TICKET === $candidate->getName()) {
                $soldOut = $candidate;
            }
        }
        if (null === $soldOut) {
            throw new LogicException('The sold-out ticket type is not in the catalog.');
        }

        $buyer = 1;
        while (($left = $soldOut->getCapacity() - ($sold[spl_object_id($soldOut)] ?? 0)) > 0) {
            $reservation = demo_reserve($em, $users[$buyer], $soldOut, min(4, $left), $sold, false);
            if (null === $reservation) {
                throw new LogicException('A reservation that fits was refused.');
            }
            ++$reservations;
            $tickets += $reservation->getQuantity();
            $buyer = $buyer % 20 + 1;
        }
        if (null === demo_reserve($em, $users[1], $soldOut, 2, $sold, false)) {
            ++$skipped;
        }

        // How many reservation attempts each popularity weight gets.
        $attemptsByWeight = [5 => 16, 4 => 10, 3 => 7, 2 => 4, 1 => 2];
        $attempt = 0;

        foreach (demo_events() as $slug => $data) {
            if (!$data['published']) {
                continue;
            }

            for ($n = 0; $n < ($attemptsByWeight[$data['weight']] ?? 0); ++$n) {
                ++$attempt;
                $ticket = demo_pick_ticket($ticketsBySlug[$slug]);
                $quantity = demo_pick_quantity();
                // Every tenth reservation belongs to the demo client, so its account page is not empty.
                $user = 0 === $attempt % 10 ? $users[0] : $users[mt_rand(0, \count($users) - 1)];
                $cancelRoll = mt_rand(1, 100);

                $reservation = demo_reserve($em, $user, $ticket, $quantity, $sold, $cancelRoll <= 12);
                if (null === $reservation) {
                    ++$skipped;
                    continue;
                }

                ++$reservations;
                if ($reservation->isCancelled()) {
                    ++$cancelled;
                } else {
                    $tickets += $quantity;
                }
            }
        }

        if ([] === $starts) {
            throw new LogicException('The demo catalog has no events.');
        }

        $em->flush();

        return [
            'venues' => \count($venues),
            'events' => \count($starts),
            'published' => $published,
            'ticketTypes' => $ticketTypeCount,
            'clients' => \count($users),
            'deactivated' => \count($users) - DEMO_DEACTIVATED_FROM,
            'reservations' => $reservations,
            'cancelled' => $cancelled,
            'skipped' => $skipped,
            'tickets' => $tickets,
            'firstEvent' => min($starts)->format('Y-m-d H:i').' UTC',
            'lastEvent' => max($starts)->format('Y-m-d H:i').' UTC',
        ];
    });
}
