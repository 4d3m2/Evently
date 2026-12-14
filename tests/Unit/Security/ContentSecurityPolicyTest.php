<?php

namespace App\Tests\Unit\Security;

use App\Security\ContentSecurityPolicy;
use PHPUnit\Framework\TestCase;

final class ContentSecurityPolicyTest extends TestCase
{
    public function testTheNonceIsAllowedForScriptsAndNowhereElse(): void
    {
        $policy = ContentSecurityPolicy::build('abc123');

        self::assertStringContainsString("script-src 'self' 'nonce-abc123'", $policy);
        self::assertSame(1, substr_count($policy, 'nonce-'));
    }

    public function testWithoutANonceNoInlineScriptCanRun(): void
    {
        self::assertStringNotContainsString('nonce-', ContentSecurityPolicy::build(null));
    }

    public function testNothingUnsafeIsEverAllowed(): void
    {
        $policy = ContentSecurityPolicy::build('abc123');

        self::assertStringNotContainsString('unsafe-inline', $policy);
        self::assertStringNotContainsString('unsafe-eval', $policy);
        self::assertStringNotContainsString('http:', $policy);
        self::assertDoesNotMatchRegularExpression('/(^|\s)\*(\s|;|$)/', $policy, 'No wildcard source.');
    }

    public function testPluginsBaseTagsFormsAndFramingAreLockedDown(): void
    {
        $policy = ContentSecurityPolicy::build('abc123');

        foreach (["object-src 'none'", "base-uri 'self'", "form-action 'self'", "frame-ancestors 'none'", "default-src 'self'"] as $directive) {
            self::assertStringContainsString($directive, $policy);
        }
    }
}
