<?php

namespace App\Tests\Functional\Security;

use App\Tests\WebDatabaseTestCase;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouterInterface;

/**
 * Discovers every route under /admin and checks it is closed to anonymous visitors and to
 * ordinary users. Admin pages added in later steps are covered automatically.
 */
class AdminRoutesAccessTest extends WebDatabaseTestCase
{
    /** A value that satisfies each placeholder's requirement. The guard re-checks this on every run. */
    private const SAMPLE_VALUES = [
        'id' => '1',
        'reference' => '0123456789ABCDEF',
    ];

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

            // Access control runs before the controller, so a made-up value is enough, but it must
            // MATCH the route: a URL that matches nothing gets a 404 from the router and proves nothing.
            $routes[$name] = [$route->getMethods()[0] ?? 'GET', $this->fillPlaceholders($name, $route)];
        }

        return $routes;
    }

    private function fillPlaceholders(string $name, Route $route): string
    {
        return (string) preg_replace_callback('/\{([^}]+)\}/', static function (array $match) use ($name, $route): string {
            $placeholder = $match[1];
            $sample = self::SAMPLE_VALUES[$placeholder] ?? null;
            self::assertNotNull($sample, \sprintf('Route %s has a placeholder {%s} the guard cannot fill: add a sample value.', $name, $placeholder));

            $requirement = $route->getRequirement($placeholder);
            if (null !== $requirement) {
                self::assertMatchesRegularExpression(
                    '#^(?:'.$requirement.')$#',
                    $sample,
                    \sprintf('The sample for {%s} does not satisfy the requirement of route %s.', $placeholder, $name),
                );
            }

            return $sample;
        }, $route->getPath());
    }
}
