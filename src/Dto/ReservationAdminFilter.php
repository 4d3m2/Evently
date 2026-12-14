<?php

namespace App\Dto;

use App\Entity\Event;
use App\Enum\ReservationStatus;

/**
 * The filters of the admin reservation list, as submitted. Both are optional: null means "all".
 */
class ReservationAdminFilter
{
    public ?Event $event = null;

    public ?ReservationStatus $status = null;
}
