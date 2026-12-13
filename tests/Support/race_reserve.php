<?php

/*
 * One buyer, run as a separate process by ReservationRaceTest.
 * Usage: php race_reserve.php <userId> <ticketTypeId> <quantity> <delayMs>
 *
 * It writes to the database, so it refuses to run outside the test environment.
 */

use App\Entity\TicketType;
use App\Entity\User;
use App\Exception\ReservationRejectedException;
use App\Kernel;
use App\Service\ReservationService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Events;
use Doctrine\Persistence\ManagerRegistry;

require __DIR__.'/../../vendor/autoload.php';
require __DIR__.'/../bootstrap.php';

function race_abort(string $message): never
{
    fwrite(\STDERR, $message."\n");
    exit(2);
}

if ('test' !== ($_SERVER['APP_ENV'] ?? null)) {
    race_abort('Refusing to run outside the test environment.');
}

$userId = (int) ($_SERVER['argv'][1] ?? 0);
$ticketTypeId = (int) ($_SERVER['argv'][2] ?? 0);
$quantity = (int) ($_SERVER['argv'][3] ?? 0);
$delayMs = (int) ($_SERVER['argv'][4] ?? 0);

$kernel = new Kernel('test', false);
$kernel->boot();
$registry = $kernel->getContainer()->get('doctrine');
$service = $kernel->getContainer()->get('test.reservation_service');
$entityManager = $registry instanceof ManagerRegistry ? $registry->getManager() : null;

if (!$entityManager instanceof EntityManagerInterface || !$service instanceof ReservationService) {
    race_abort('The container does not provide the expected services.');
}

$database = $entityManager->getConnection()->fetchOne('SELECT current_database()');
if (!\is_string($database) || !str_ends_with($database, '_test')) {
    race_abort('Refusing to run against a database that is not a test database.');
}

$user = $entityManager->find(User::class, $userId);
$ticketType = $entityManager->find(TicketType::class, $ticketTypeId);
if (!$user instanceof User || !$ticketType instanceof TicketType) {
    race_abort('Unknown user or ticket type.');
}

if ($delayMs > 0) {
    // Fires after the capacity check and before the commit: it widens the window in which a
    // missing lock would let several buyers pass the check. With the lock it only adds waiting.
    $entityManager->getEventManager()->addEventListener(Events::prePersist, new class($delayMs) {
        public function __construct(private readonly int $delayMs)
        {
        }

        public function prePersist(): void
        {
            usleep($this->delayMs * 1000);
        }
    });
}

// Barrier: tell the parent we are ready, then wait for its signal so that every buyer starts together.
echo "READY\n";
fflush(\STDOUT);
fgets(\STDIN);

try {
    $service->reserve($user, $ticketType, $quantity);
    $result = ['outcome' => 'reserved'];
} catch (ReservationRejectedException $exception) {
    $result = ['outcome' => 'rejected', 'reason' => $exception->reason->value];
} catch (Throwable $throwable) {
    $result = ['outcome' => 'error', 'detail' => $throwable::class.': '.$throwable->getMessage()];
}

echo json_encode($result, \JSON_THROW_ON_ERROR), "\n";
