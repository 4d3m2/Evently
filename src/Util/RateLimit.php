<?php

namespace App\Util;

use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/** Counts one attempt for the key and refuses with HTTP 429 and a Retry-After header once the limit is used up. */
final class RateLimit
{
    public static function consumeOrFail(RateLimiterFactory $factory, string $key): void
    {
        $limit = $factory->create($key)->consume();

        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException(max(1, $limit->getRetryAfter()->getTimestamp() - time()));
        }
    }
}
