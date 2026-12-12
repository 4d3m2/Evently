<?php

namespace App\Tests\Functional;

use App\Tests\WebDatabaseTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * Every public page without parameters must answer an anonymous visitor without a server error.
 * Routes added in later steps are covered automatically.
 */
class PublicRoutesSmokeTest extends WebDatabaseTestCase
{
    public function testNoPublicGetRouteCausesAServerError(): void
    {
        $router = static::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);

        $checked = [];
        foreach ($router->getRouteCollection() as $name => $route) {
            $path = $route->getPath();
            $methods = $route->getMethods();

            if (str_starts_with($path, '/admin') || str_starts_with($path, '/_') || str_contains($path, '{')) {
                continue;
            }
            if ([] !== $methods && !\in_array('GET', $methods, true)) {
                continue;
            }

            $this->client->request('GET', $path);
            self::assertLessThan(500, $this->client->getResponse()->getStatusCode(), "Route {$name} (GET {$path}) must not cause a server error.");
            $checked[] = $path;
        }

        self::assertContains('/', $checked);
        self::assertContains('/events', $checked);
        self::assertContains('/login', $checked);
        self::assertContains('/register', $checked);
    }
}
