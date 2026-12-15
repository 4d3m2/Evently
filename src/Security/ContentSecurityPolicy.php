<?php

namespace App\Security;

/**
 * The one Content-Security-Policy of the application, built from a per-response nonce.
 * No 'unsafe-inline', no 'unsafe-eval' and no wildcard: scripts come from our own origin,
 * or carry the nonce of THIS response.
 */
final class ContentSecurityPolicy
{
    public static function build(?string $nonce): string
    {
        $scripts = ["'self'"];
        if (null !== $nonce) {
            $scripts[] = "'nonce-".$nonce."'";
        }

        return implode('; ', [
            "default-src 'self'",
            'script-src '.implode(' ', $scripts),
            "style-src 'self'",
            // data: is needed by Bootstrap's own CSS (the navbar toggler icon is an inline SVG).
            "img-src 'self' data:",
            "font-src 'self'",
            "connect-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }
}
