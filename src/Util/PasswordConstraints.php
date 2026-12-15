<?php

namespace App\Util;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotCompromisedPassword;

/** The one definition of what a new password must satisfy: registration and password change both use it. */
final class PasswordConstraints
{
    /**
     * @return list<Constraint>
     */
    public static function forNewPassword(bool $checkBreached): array
    {
        $constraints = [
            new NotBlank(message: 'Please choose a password.'),
            new Length(
                min: 12,
                max: 4096,
                minMessage: 'Your password must be at least {{ limit }} characters long.',
            ),
        ];
        if ($checkBreached) {
            $constraints[] = new NotCompromisedPassword(skipOnError: true);
        }

        return $constraints;
    }
}
