<?php

namespace App\Exception;

use App\Enum\ReservationRejection;

final class ReservationRejectedException extends \DomainException
{
    public function __construct(public readonly ReservationRejection $reason)
    {
        parent::__construct($reason->message());
    }
}
