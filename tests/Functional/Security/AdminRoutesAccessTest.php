<?php

namespace App\Tests\Functional\Security;

use App\Tests\WebDatabaseTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * Discovers every route under /admin and checks it is closed to anonymous visitors and to
 * ordinary users. Admin pages added in later steps are covered automatically.
 */
class AdminRoutesAccessTest extends WebDatabaseTestCase
{
    public function testAtLeastOneAdminRouteIsDiscovered(): void
    {
        // Guards against this whole class silently checking nothing.
        self::assertNotEmpty($this->adminRoutes());
    }

    public function testEveryAdminRouteRedirectsAnonymousVisitorsToLogin(): void
    {
        foreach ($this->adminRoutes() as $name => [$method, $path]) {
            $this->client->request($method, $path);
            $response = $this->client->getResponse();

            self::assertTrue($response->isRedirect(), "Route {$name} ({$method} {$path}) is not redirecting anonymous visitors.");
            self::assertStringEndsWith('/login', (string) $response->headers->get('Location'), "Route {$name} redirects somewhere other than the login page.");
        }
    }

    public function testEveryAdminRouteIsForbiddenForOrdinaryUsers(): void
    {
        $this->client->loginUser($this->createUser('alice@example.com'));

        foreach ($this->adminRoutes() as $name => [$method, $path]) {
            $this->client->request($method, $path);

            self::assertSame(
                403,
                $this->client->getResponse()->getStatusCode(),
                "Route {$name} ({$method} {$path}) is not forbidden for ROLE_USER.",
            );
        }
    }

    /**
     * @return array<string, array{string, string}> route name => [HTTP method, URL with parameters filled in]
     */
    private function adminRoutes(): array
    {
        $router = static::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);

        $routes = [];
        foreach ($router->getRouteCollection() as $name => $route) {
            $path = $route->getPath();
            if (!str_starts_with($path, '/admin')) {
                continue;
            }

            // Access control runs before the controller, so a made-up id is enough.
            $routes[$name] = [$route->getMethods()[0] ?? 'GET', (string) preg_replace('/\{[^}]+\}/', '1', $path)];
        }

        return $routes;
    }
}
