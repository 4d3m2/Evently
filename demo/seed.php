<?php

declare(strict_types=1);

/**
 * One-off demo data. Run it from the project root, against the database named in DATABASE_URL:
 *   docker compose exec -e DATABASE_URL='postgresql://...' php php demo/seed.php
 * Without DATABASE_URL it uses the development database from .env (which the guard refuses if it has data).
 * It is NOT part of the production image and creates no administrator: use app:create-admin for that.
 */

use App\Kernel;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Dotenv\Dotenv;

require_once \dirname(__DIR__).'/vendor/autoload.php';
require_once __DIR__.'/seed_data.php';

function demo_ask(string $question, bool $hidden = false): string
{
    fwrite(\STDOUT, $question);
    if ($hidden) {
        shell_exec('stty -echo 2>/dev/null');
    }
    $line = fgets(\STDIN);
    if ($hidden) {
        shell_exec('stty echo 2>/dev/null');
        fwrite(\STDOUT, "\n");
    }

    return false === $line ? '' : trim($line);
}

function demo_main(): int
{
    (new Dotenv())->bootEnv(\dirname(__DIR__).'/.env');
    $environment = $_SERVER['APP_ENV'] ?? 'dev';

    $kernel = new Kernel(\is_string($environment) ? $environment : 'dev', false);
    $kernel->boot();

    $registry = $kernel->getContainer()->get('doctrine');
    if (!$registry instanceof ManagerRegistry) {
        fwrite(\STDERR, "The Doctrine registry is not available.\n");

        return 1;
    }
    $em = $registry->getManager();
    if (!$em instanceof EntityManagerInterface) {
        fwrite(\STDERR, "The entity manager is not available.\n");

        return 1;
    }

    $params = $em->getConnection()->getParams();
    $host = \is_string($params['host'] ?? null) ? $params['host'] : '(unknown host)';
    $database = \is_string($params['dbname'] ?? null) ? $params['dbname'] : '(unknown database)';

    fwrite(\STDOUT, "Demo seed.\nHost:     $host\nDatabase: $database\n\n");
    if ($database !== demo_ask("Type the database name to continue ($database): ")) {
        fwrite(\STDERR, "Not confirmed. Nothing was written.\n");

        return 1;
    }

    $password = demo_ask('Password for demo.client@example.com (at least 12 characters, empty = no demo login): ', true);
    if ('' !== $password && mb_strlen($password) < 12) {
        fwrite(\STDERR, "The password must be at least 12 characters long. Nothing was written.\n");

        return 1;
    }

    $options = ['cost' => 13];
    $randomHash = password_hash(bin2hex(random_bytes(32)), \PASSWORD_BCRYPT, $options);
    $demoHash = '' === $password ? $randomHash : password_hash($password, \PASSWORD_BCRYPT, $options);

    try {
        $summary = demo_seed($em, new DateTimeImmutable('now', new DateTimeZone('UTC')), $demoHash, $randomHash);
    } catch (RuntimeException $exception) {
        fwrite(\STDERR, $exception->getMessage()."\nNothing was written.\n");

        return 1;
    }

    fwrite(\STDOUT, "\nDone:\n");
    foreach ($summary as $label => $value) {
        fwrite(\STDOUT, \sprintf("  %-12s %s\n", $label, $value));
    }
    fwrite(\STDOUT, "\nPoster files are not created here. They come from demo/posters.php.\n");
    if ('' === $password) {
        fwrite(\STDOUT, "No demo login: every account has a random password nobody knows.\n");
    }

    return 0;
}

exit(demo_main());
