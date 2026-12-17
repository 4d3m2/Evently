<?php

namespace App\Util;

use Symfony\Component\HttpFoundation\Request;

/**
 * The submitted CSRF token as a string. Anything else (missing, an array, a nested array) is
 * "no token", so the caller's own check answers 403 and never a framework 400.
 */
final class CsrfInput
{
    public static function token(Request $request): string
    {
        $value = $request->getPayload()->all()['_token'] ?? null;

        return \is_string($value) ? $value : '';
    }
}
