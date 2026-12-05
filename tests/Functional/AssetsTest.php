<?php

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class AssetsTest extends WebTestCase
{
    public function testThePageLoadsBootstrapFromItsOwnServerOnly(): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('bootstrap', (string) $client->getResponse()->getContent());
        self::assertCount(
            0,
            $crawler->filter('link[href^="http"], script[src^="http"]'),
            'The page must not load scripts or styles from other origins.',
        );
    }
}
