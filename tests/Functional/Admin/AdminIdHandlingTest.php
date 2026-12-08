<?php

namespace App\Tests\Functional\Admin;

use App\Tests\WebDatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Routing\RouterInterface;

/**
 * Garbage in an admin URL must give a clean 404 and never a server error.
 * Every admin route that contains an {id} is discovered automatically.
 */
class AdminIdHandlingTest extends WebDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAsAdmin();
    }

    #[DataProvider('garbageIds')]
    public function testGarbageIdsInAdminUrlsGiveA404(string $id): void
    {
        $routes = $this->routesWithAnId();
        self::assertNotEmpty($routes);

        foreach ($routes as $name => [$method, $path]) {
            $url = str_replace('{id}', $id, $path);
            $this->client->request($method, $url);

            self::assertSame(
                404,
                $this->client->getResponse()->getStatusCode(),
                "Route {$name} ({$method} {$url}) must answer 404.",
            );
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function garbageIds(): iterable
    {
        yield 'valid shape but nobody has it' => ['999999'];
        yield 'zero' => ['0'];
        yield 'just above a 32-bit integer' => ['2147483648'];
        yield 'beyond a 64-bit integer' => ['99999999999999999999'];
        yield 'text' => ['abc'];
        yield 'negative' => ['-1'];
    }

    /**
     * @return array<string, array{string, string}> route name => [HTTP method, path still containing {id}]
     */
    private function routesWithAnId(): array
    {
        $router = static::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);

        $routes = [];
        foreach ($router->getRouteCollection() as $name => $route) {
            $path = $route->getPath();
            if (str_starts_with($path, '/admin') && str_contains($path, '{id}')) {
                $routes[$name] = [$route->getMethods()[0] ?? 'GET', $path];
            }
        }

        return $routes;
    }
}
