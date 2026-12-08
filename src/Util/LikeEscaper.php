<?php

namespace App\Util;

/**
 * Makes user text safe to put inside a LIKE pattern.
 *
 * A bound parameter already prevents SQL injection, but "%" and "_" are still wildcards inside
 * a LIKE pattern. Without escaping them, a search for "%" would match everything.
 */
final class LikeEscaper
{
    /** Must be used in the query as: LIKE :pattern ESCAPE '!' */
    public const ESCAPE_CHARACTER = '!';

    public static function escape(string $value): string
    {
        // strtr() replaces in a single pass, so an escape character is never escaped twice.
        return strtr($value, [
            self::ESCAPE_CHARACTER => self::ESCAPE_CHARACTER.self::ESCAPE_CHARACTER,
            '%' => self::ESCAPE_CHARACTER.'%',
            '_' => self::ESCAPE_CHARACTER.'_',
        ]);
    }
}
