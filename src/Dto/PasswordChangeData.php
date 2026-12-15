<?php

namespace App\Dto;

use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * What the password form submits. Nullable on purpose: an empty or tampered field must reach the
 * validator and be reported, not crash a typed property.
 */
class PasswordChangeData
{
    #[Assert\NotBlank(message: 'Please enter your current password.')]
    #[UserPassword(message: 'Your current password is not correct.')]
    public ?string $currentPassword = null;

    /** The strength rules are on the form field (App\Util\PasswordConstraints). */
    public ?string $newPassword = null;

    #[Assert\Callback]
    public function validateNewPasswordDiffers(ExecutionContextInterface $context): void
    {
        if (null !== $this->newPassword && $this->newPassword === $this->currentPassword) {
            $context->buildViolation('Your new password must be different from the current one.')
                ->atPath('newPassword')
                ->addViolation();
        }
    }
}
