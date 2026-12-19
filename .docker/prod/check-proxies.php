<?php

declare(strict_types=1);

/**
 * Checks SYMFONY_TRUSTED_PROXIES before the container starts. Symfony silently ignores a malformed value
 * (observed), which would leave the site with no trusted proxy: behind a TLS-terminating proxy the session
 * cookie would lose its Secure flag and every visitor would share one IP address for the rate limiters.
 *
 * Usage: php check-proxies.php "<value>". Exit status 0 = valid, 1 = refused (the reason goes to stderr).
 */

/** Ranges wider than this trust too many peers. */
const EVENTLY_MIN_PROXY_PREFIX = 8;

/**
 * Returns why the value is refused, or null when it is acceptable.
 *
 * Accepted: "private_ranges", or a comma-separated list of IPv4 and IPv6 addresses and CIDR ranges.
 * Spaces are refused: only what Symfony is known to parse is accepted.
 */
function evently_proxy_value_error(string $value): ?string
{
    if ('private_ranges' === $value) {
        return null;
    }
    if ('REMOTE_ADDR' === $value) {
        return 'REMOTE_ADDR would trust every peer, so anyone who reaches the container could forge X-Forwarded-For';
    }

    foreach (explode(',', $value) as $item) {
        $parts = explode('/', $item);
        $address = $parts[0];

        $isIpv4 = false !== filter_var($address, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV4);
        $isIpv6 = false !== filter_var($address, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV6);
        if (\count($parts) > 2 || (!$isIpv4 && !$isIpv6)) {
            return \sprintf('"%s" is not an IP address or a CIDR range', $item);
        }

        if (2 === \count($parts)) {
            $maximum = $isIpv4 ? 32 : 128;
            if (1 !== preg_match('/^\d{1,3}$/', $parts[1]) || (int) $parts[1] > $maximum || (int) $parts[1] < EVENTLY_MIN_PROXY_PREFIX) {
                return \sprintf('"%s": the prefix must be a number from /%d to /%d (wider ranges trust too many peers)', $item, EVENTLY_MIN_PROXY_PREFIX, $maximum);
            }
        }
    }

    return null;
}

// Runs only when started directly (not when a test includes the file).
if (isset($argv[0]) && realpath($argv[0]) === __FILE__) {
    $error = evently_proxy_value_error($argv[1] ?? '');
    if (null !== $error) {
        fwrite(\STDERR, "evently: SYMFONY_TRUSTED_PROXIES is not valid: $error\n");
        exit(1);
    }
}
