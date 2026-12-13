<?php

namespace App\Exception;

/** The requested capacity is lower than the places already reserved. */
final class CapacityBelowSoldException extends \DomainException
{
    public function __construct(public readonly int $sold)
    {
        parent::__construct(sprintf('%d places are already reserved: the capacity cannot be lower than that.', $sold));
    }
}
