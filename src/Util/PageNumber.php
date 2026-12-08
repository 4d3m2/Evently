<?php

namespace App\Util;

use Symfony\Component\HttpFoundation\Request;

/**
 * Reads the "page" query parameter without ever failing.
 *
 * Request::getInt() throws an HTTP 400 for text and for numbers that do not fit an integer, and a
 * huge page number would overflow the row offset. Garbage in the URL must never break a list: it
 * means page 1, and an absurdly large number means "the last page" (the controller clamps it).
 */
final class PageNumber
{
    /** Far above any real number of pages, far below anything that could overflow an integer offset. */
    public const MAX = 100_000;

    public static function fromRequest(Request $request, string $parameter = 'page'): int
    {
        // all() returns the raw values, whatever their shape (?page[]=1 gives an array).
        $raw = $request->query->all()[$parameter] ?? null;
        if (!\is_string($raw) || 1 !== preg_match('/^[0-9]+$/', $raw)) {
            return 1;
        }

        $digits = ltrim($raw, '0');
        if ('' === $digits) {
            return 1;
        }

        // 7 digits or more is always above MAX, and keeps (int) from ever overflowing.
        return \strlen($digits) > 6 ? self::MAX : max(1, min(self::MAX, (int) $digits));
    }
}
