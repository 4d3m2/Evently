<?php

namespace App\Tests\Functional\Security;

use App\Tests\WebDatabaseTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * A browser blocks a data: script under our CSP, and PHPUnit never runs a browser. So we check the
 * sources instead: no application script may import a stylesheet (AssetMapper turns that import
 * into a data: module), and the styles must come from plain links.
 */
final class ImportMapCspTest extends WebDatabaseTestCase
{
    public function testOnlyUnusedStylesheetEntriesAreDataUrls(): void
    {
        $crawler = $this->client->request('GET', '/');

        $map = json_decode($crawler->filter('script[type="importmap"]')->text(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($map);
        $imports = $map['imports'] ?? null;
        self::assertIsArray($imports);
        self::assertNotEmpty($imports, 'The import map is empty: this test would check nothing.');

        foreach ($imports as $name => $url) {
            self::assertIsString($url);
            if (str_starts_with($url, 'data:')) {
                self::assertStringEndsWith('.css', (string) $name, 'The import map entry "'.$name.'" is a data: URL that is not a stylesheet.');
            }
        }
    }

    public function testNoApplicationScriptImportsAStylesheet(): void
    {
        $projectDir = static::getContainer()->getParameter('kernel.project_dir');
        self::assertIsString($projectDir);

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($projectDir.'/assets', \FilesystemIterator::SKIP_DOTS));
        $checked = 0;
        foreach ($files as $file) {
            \assert($file instanceof \SplFileInfo);
            if ('js' !== $file->getExtension() || str_contains($file->getPathname(), '/assets/vendor/')) {
                continue;
            }
            ++$checked;
            self::assertDoesNotMatchRegularExpression(
                '/\bimport\b[^;\n]*[\'"][^\'"]+\.css[\'"]/',
                (string) file_get_contents($file->getPathname()),
                $file->getPathname().' imports a stylesheet: AssetMapper would load it as a data: module, which the CSP blocks.',
            );
        }
        self::assertGreaterThan(0, $checked, 'No application script was found: this test would check nothing.');
    }

    public function testEachStylesheetIsLinkedExactlyOnce(): void
    {
        $crawler = $this->client->request('GET', '/');

        $links = $crawler->filter('link[rel="stylesheet"]')->each(
            static fn (Crawler $link): string => (string) $link->attr('href'),
        );

        self::assertCount(1, preg_grep('#^/assets/vendor/bootstrap/dist/css/bootstrap\.min-[^/]+\.css$#', $links) ?: []);
        self::assertCount(1, preg_grep('#^/assets/styles/app-[^/]+\.css$#', $links) ?: []);
    }
}
