<?php

namespace App\Enum;

enum EventCategory: string
{
    case Conference = 'conference';
    case Workshop = 'workshop';
    case Seminar = 'seminar';
    case Training = 'training';
    case University = 'university';
    case Cybersecurity = 'cybersecurity';

    public function label(): string
    {
        return match ($this) {
            self::Conference => 'Conference',
            self::Workshop => 'Workshop',
            self::Seminar => 'Seminar',
            self::Training => 'Training session',
            self::University => 'University event',
            self::Cybersecurity => 'Cybersecurity',
        };
    }
}
