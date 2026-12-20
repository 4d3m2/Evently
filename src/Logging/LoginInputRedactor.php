<?php

namespace App\Logging;

use App\Entity\User;
use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

/**
 * Keeps what visitors type, and who signs in, out of the logs. Symfony logs the typed login name inside
 * the exception message when a user is not found (people sometimes type their password there), and the
 * user's email inside the token after a successful login. The logs go to a platform that keeps them.
 *
 * Only the security channel is touched, and only these two things. Other records, audit lines
 * included, are returned unchanged.
 */
#[AsMonologProcessor(channel: 'security')]
final class LoginInputRedactor
{
    public function __invoke(LogRecord $record): LogRecord
    {
        $context = $record->context;
        $changed = false;

        $exception = $context['exception'] ?? null;
        if ($exception instanceof AuthenticationException) {
            // The class says what went wrong (unknown user, bad credentials, disabled account).
            $context['exception'] = ['class' => $exception::class];
            $changed = true;
        }

        $token = $context['token'] ?? null;
        if ($token instanceof TokenInterface) {
            $user = $token->getUser();
            $context['token'] = [
                'class' => $token::class,
                'user_id' => $user instanceof User ? $user->getId() : null,
            ];
            $changed = true;
        }

        return $changed ? $record->with(context: $context) : $record;
    }
}
