<?php

namespace App\Tests\Functional\Public;

use App\Tests\CatalogBuilder;
use App\Tests\WebDatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Structural basics that every page must keep: a language, a viewport, one h1, a main landmark,
 * a skip link, text alternatives for images and a label for every form control.
 */
class PageStructureTest extends WebDatabaseTestCase
{
    #[DataProvider('publicPages')]
    public function testEveryPublicPageHasTheBasicStructure(string $url): void
    {
        $this->assertBasicStructure($this->client->request('GET', $url), $url);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function publicPages(): iterable
    {
        yield 'home' => ['/'];
        yield 'event list' => ['/events'];
        yield 'login' => ['/login'];
        yield 'registration' => ['/register'];
    }

    public function testTheEventDetailPageHasTheBasicStructure(): void
    {
        $venue = CatalogBuilder::venue();
        $event = CatalogBuilder::event($venue);
        $event->setPosterFilename(str_repeat('c', 32).'.png');
        $ticketType = CatalogBuilder::ticketType($event);
        $event->publish();
        foreach ([$venue, $event, $ticketType] as $entity) {
            $this->entityManager->persist($entity);
        }
        $this->entityManager->flush();
        $id = $event->getId();
        $this->entityManager->clear();

        $crawler = $this->client->request('GET', '/events/'.$id);

        $this->assertBasicStructure($crawler, '/events/'.$id);
        self::assertSelectorExists('main img[alt]');
    }

    public function testTheProfilePageHasTheBasicStructure(): void
    {
        $this->client->loginUser($this->createUser('alice@example.com'));

        $this->assertBasicStructure($this->client->request('GET', '/profile'), '/profile');
    }

    #[DataProvider('pagesWithForms')]
    public function testEveryFormControlHasALabel(string $url): void
    {
        $crawler = $this->client->request('GET', $url);

        $this->assertEveryControlHasALabel($crawler, $url);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pagesWithForms(): iterable
    {
        yield 'event list (search form)' => ['/events'];
        yield 'login' => ['/login'];
        yield 'registration' => ['/register'];
    }

    public function testTheProfileFormControlsHaveLabels(): void
    {
        $this->client->loginUser($this->createUser('alice@example.com'));

        $this->assertEveryControlHasALabel($this->client->request('GET', '/profile'), '/profile');
    }

    public function testThePasswordFieldsTellBrowsersWhichKindOfPasswordTheyAre(): void
    {
        $login = $this->client->request('GET', '/login');
        self::assertCount(1, $login->filter('input[name="_password"][autocomplete="current-password"]'));
        self::assertCount(1, $login->filter('input[name="_username"][autocomplete="email"]'));

        $register = $this->client->request('GET', '/register');
        self::assertCount(2, $register->filter('input[type="password"][autocomplete="new-password"]'));
    }

    private function assertBasicStructure(Crawler $crawler, string $url): void
    {
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('html[lang="en"]'), "{$url}: the page must declare its language.");
        self::assertCount(1, $crawler->filter('meta[name="viewport"]'), "{$url}: the page must declare a viewport.");
        self::assertCount(1, $crawler->filter('h1'), "{$url}: the page must have exactly one h1.");
        self::assertCount(1, $crawler->filter('main#main'), "{$url}: the page must have one main landmark.");
        self::assertCount(1, $crawler->filter('a.visually-hidden-focusable[href="#main"]'), "{$url}: the skip link is missing.");
        self::assertCount(0, $crawler->filter('img:not([alt])'), "{$url}: every image needs an alt attribute.");
        self::assertCount(1, $crawler->filter('link[rel="icon"][href="/favicon.svg"][type="image/svg+xml"]'), "{$url}: the favicon link is missing.");

        $descriptions = $crawler->filter('meta[name="description"]');
        self::assertCount(1, $descriptions, "{$url}: the page must have exactly one meta description.");
        $description = trim((string) $descriptions->attr('content'));
        self::assertNotSame('', $description, "{$url}: the meta description is empty.");
        self::assertLessThanOrEqual(160, mb_strlen($description), "{$url}: the meta description is longer than search engines show.");
    }

    private function assertEveryControlHasALabel(Crawler $crawler, string $url): void
    {
        $ids = $crawler->filter('main input:not([type="hidden"]), main select, main textarea')->each(
            static fn (Crawler $control): ?string => $control->attr('id'),
        );
        self::assertNotEmpty($ids, "{$url}: no form controls were found.");

        foreach ($ids as $id) {
            self::assertNotNull($id, "{$url}: a form control has no id.");
            self::assertNotSame('', $id, "{$url}: a form control has an empty id.");
            self::assertCount(1, $crawler->filter('label[for="'.$id.'"]'), "{$url}: the control #{$id} has no label.");
        }
    }
}
