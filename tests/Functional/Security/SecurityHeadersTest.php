<?php

namespace App\Tests\Functional\Security;

use App\Tests\WebDatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

final class SecurityHeadersTest extends WebDatabaseTestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function everyKindOfResponse(): iterable
    {
        yield 'a page' => ['/'];
        yield 'the login page' => ['/login'];
        yield 'a 404' => ['/this-page-does-not-exist'];
        yield 'a redirect to login' => ['/admin'];
        yield 'a garbage id' => ['/events/abc'];
    }

    #[DataProvider('everyKindOfResponse')]
    public function testEveryResponseCarriesTheSecurityHeaders(string $path): void
    {
        $this->client->request('GET', $path);
        $headers = $this->client->getResponse()->headers;

        self::assertSame('nosniff', $headers->get('X-Content-Type-Options'));
        self::assertSame('DENY', $headers->get('X-Frame-Options'));
        self::assertSame('strict-origin-when-cross-origin', $headers->get('Referrer-Policy'));
        self::assertSame('same-origin', $headers->get('Cross-Origin-Opener-Policy'));
        self::assertSame('same-origin', $headers->get('Cross-Origin-Resource-Policy'));
        self::assertStringContainsString('camera=()', (string) $headers->get('Permissions-Policy'));
        self::assertStringContainsString("frame-ancestors 'none'", (string) $headers->get('Content-Security-Policy'));
    }

    public function testThePolicyAllowsNoUnsafeInlineCode(): void
    {
        $this->client->request('GET', '/');
        $policy = (string) $this->client->getResponse()->headers->get('Content-Security-Policy');

        self::assertStringNotContainsString('unsafe-inline', $policy);
        self::assertStringNotContainsString('unsafe-eval', $policy);
        self::assertMatchesRegularExpression("/script-src 'self' 'nonce-[^']+'/", $policy);
    }

    public function testEveryInlineScriptCarriesTheNonceOfTheResponse(): void
    {
        $crawler = $this->client->request('GET', '/');
        $nonce = $this->nonce();

        $inline = $crawler->filter('script:not([src])');
        self::assertGreaterThan(0, $inline->count(), 'The page has no inline script: this test would check nothing.');
        $nonces = $inline->each(static fn (Crawler $script): ?string => $script->attr('nonce'));

        self::assertSame(array_fill(0, \count($nonces), $nonce), $nonces);
    }

    public function testTheNonceChangesWithEveryResponse(): void
    {
        $this->client->request('GET', '/');
        $first = $this->nonce();
        $this->client->request('GET', '/');
        $second = $this->nonce();

        self::assertNotSame($first, $second);
        self::assertGreaterThanOrEqual(22, \strlen($first)); // 16 random bytes in base64
    }

    public function testNoScriptIsLoadedFromAnotherHost(): void
    {
        $crawler = $this->client->request('GET', '/');

        $sources = $crawler->filter('script[src]')->each(static fn (Crawler $script): ?string => $script->attr('src'));
        foreach ($sources as $source) {
            self::assertIsString($source);
            self::assertStringStartsNotWith('http', $source);
            self::assertStringStartsNotWith('//', $source);
        }
        self::assertStringNotContainsString('es-module-shims', (string) $this->client->getResponse()->getContent());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pagesThatMustWorkUnderTheStrictPolicy(): iterable
    {
        yield 'home' => ['/'];
        yield 'event list' => ['/events'];
        yield 'login' => ['/login'];
        yield 'register' => ['/register'];
        yield 'admin dashboard' => ['/admin'];
        yield 'admin clients' => ['/admin/clients'];
        yield 'admin reservations' => ['/admin/reservations'];
    }

    /** What the policy would silently block in a browser: inline styles, inline handlers, javascript: links. */
    #[DataProvider('pagesThatMustWorkUnderTheStrictPolicy')]
    public function testPagesUseNoInlineStylesOrHandlers(string $path): void
    {
        if (str_starts_with($path, '/admin')) {
            $this->loginAsAdmin();
        }

        $this->client->request('GET', $path);
        self::assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();

        self::assertDoesNotMatchRegularExpression('/<[^>]+\sstyle\s*=/i', $html, 'Inline style attribute on '.$path);
        self::assertDoesNotMatchRegularExpression('/<[^>]+\son[a-z]+\s*=/i', $html, 'Inline event handler on '.$path);
        self::assertStringNotContainsString('javascript:', $html);
    }

    private function nonce(): string
    {
        $policy = (string) $this->client->getResponse()->headers->get('Content-Security-Policy');

        if (1 !== preg_match("/'nonce-([^']+)'/", $policy, $matches)) {
            self::fail('The Content-Security-Policy header contains no nonce.');
        }

        return $matches[1];
    }
}
