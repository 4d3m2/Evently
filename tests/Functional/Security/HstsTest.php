<?php

namespace App\Tests\Functional\Security;

use App\Tests\WebDatabaseTestCase;

/**
 * Strict-Transport-Security tells a browser to use HTTPS for this host from now on. It only makes sense
 * on an HTTPS response, so it is sent only when Symfony considers the request secure. Behind a proxy that
 * is decided by the trusted proxy setting, never by a header a visitor can send.
 */
final class HstsTest extends WebDatabaseTestCase
{
    private const HSTS = 'Strict-Transport-Security';

    public function testAnHttpsPageTellsBrowsersToKeepUsingHttps(): void
    {
        $this->client->request('GET', '/', [], [], ['HTTPS' => 'on']);

        self::assertResponseIsSuccessful();
        // Exact value: no includeSubDomains and no preload, because the host is not ours to commit for.
        self::assertSame('max-age=86400', $this->client->getResponse()->headers->get(self::HSTS));
    }

    public function testAnHttpsErrorPageCarriesItToo(): void
    {
        $this->client->request('GET', '/this-page-does-not-exist', [], [], ['HTTPS' => 'on']);

        self::assertResponseStatusCodeSame(404);
        self::assertSame('max-age=86400', $this->client->getResponse()->headers->get(self::HSTS));
    }

    public function testAPlainHttpResponseDoesNotCarryIt(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertFalse($this->client->getResponse()->headers->has(self::HSTS));
    }

    public function testAVisitorCannotSwitchItOnWithAForwardedProtocolHeader(): void
    {
        // The test peer is not a trusted proxy, so this header must be ignored.
        $this->client->request('GET', '/', [], [], ['HTTP_X_FORWARDED_PROTO' => 'https']);

        // Premise check: without it, a pass could simply mean the request was treated as secure.
        self::assertFalse($this->client->getRequest()->isSecure(), 'The test peer is trusted, so this test checks nothing.');
        self::assertFalse($this->client->getResponse()->headers->has(self::HSTS));
    }
}
