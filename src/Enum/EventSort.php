<?php

namespace App\Enum;

/**
 * The only sort orders a visitor can choose. The SQL direction comes from this enum and never
 * from request text, because SQL keywords cannot be passed as bound parameters.
 */
enum EventSort: string
{
    case SoonestFirst = 'soonest';
    case LatestFirst = 'latest';

    public function label(): string
    {
        return match ($this) {
            self::SoonestFirst => 'Soonest first',
            self::LatestFirst => 'Latest first',
        };
    }

    /**
     * @return 'ASC'|'DESC'
     */
    public function direction(): string
    {
        return match ($this) {
            self::SoonestFirst => 'ASC',
            self::LatestFirst => 'DESC',
        };
    }
}
