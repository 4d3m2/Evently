<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * The only thing a user can change about themselves. The profile form works on this object and
 * never on the logged-in User, so a rejected submission cannot leave bad data in the object that
 * the rest of the page (the navbar) displays, and nothing else (roles, email, status) can be bound.
 */
class ProfileData
{
    #[Assert\NotBlank]
    #[Assert\Length(min: 2, max: 100)]
    public string $fullName = '';
}
