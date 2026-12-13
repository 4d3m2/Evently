<?php

namespace App\Security;

use App\Entity\Reservation;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Decides WHO may act on a reservation: only its owner.
 * Fails closed: no user, or a user without an id, is denied.
 *
 * @extends Voter<string, mixed>
 */
final class ReservationVoter extends Voter
{
    public const CANCEL = 'RESERVATION_CANCEL';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::CANCEL === $attribute && $subject instanceof Reservation;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User || null === $user->getId() || !$subject instanceof Reservation) {
            return false;
        }

        return $subject->getUser()->getId() === $user->getId();
    }
}
