<?php

namespace App\Tests\Functional\Admin;

use App\Entity\User;
use App\Tests\WebDatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Crawler;

class ClientManagementTest extends WebDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAsAdmin();
    }

    public function testTheListShowsTheNewestAccountsFirst(): void
    {
        $this->createUser('alice@example.com');
        $this->createUser('bob@example.com');

        $crawler = $this->client->request('GET', '/admin/clients');

        self::assertResponseIsSuccessful();
        self::assertSame(['bob@example.com', 'alice@example.com', 'admin@example.com'], $this->emails($crawler));
    }

    public function testTheListIsPaginatedByTen(): void
    {
        for ($number = 1; $number <= 12; ++$number) {
            $this->createUser(\sprintf('user%02d@example.com', $number));
        }

        $firstPage = $this->emails($this->client->request('GET', '/admin/clients'));
        $secondPage = $this->emails($this->client->request('GET', '/admin/clients?page=2'));

        self::assertCount(10, $firstPage);
        self::assertCount(3, $secondPage); // 12 clients + the administrator = 13 accounts
    }

    public function testNamesAreEscapedInTheList(): void
    {
        $this->createUser('x@example.com', [], true, '<script>alert(1)</script>');

        $this->client->request('GET', '/admin/clients');
        $html = (string) $this->client->getResponse()->getContent();

        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function testOnlyClientAccountsHaveActionButtons(): void
    {
        $this->createUser('alice@example.com');
        $this->createUser('boss@example.com', ['ROLE_ADMIN']);

        $crawler = $this->client->request('GET', '/admin/clients');

        self::assertCount(1, $crawler->filter('form[action$="/deactivate"]'));
        self::assertSelectorTextContains('tbody', 'Managed from the console');
    }

    public function testAnAdminCanDeactivateAndThenReactivateAnAccount(): void
    {
        $id = $this->createUser('alice@example.com')->getId();
        self::assertNotNull($id);

        $this->submitAction($id, 'deactivate');
        self::assertResponseRedirects('/admin/clients');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[role="status"]', 'deactivated');
        self::assertFalse($this->reloadUser($id)->isActive());

        $this->submitAction($id, 'activate');
        self::assertResponseRedirects('/admin/clients');
        self::assertTrue($this->reloadUser($id)->isActive());
    }

    public function testDeactivatingWithoutACsrfTokenIsRejectedAndNothingChanges(): void
    {
        $id = $this->createUser('alice@example.com')->getId();

        $this->client->request('POST', "/admin/clients/{$id}/deactivate");

        self::assertResponseStatusCodeSame(403);
        self::assertTrue($this->reloadUser((int) $id)->isActive());
    }

    public function testDeactivatingWithAForgedCsrfTokenIsRejected(): void
    {
        $id = $this->createUser('alice@example.com')->getId();

        $this->client->request('POST', "/admin/clients/{$id}/deactivate", ['_token' => 'forged-token']);

        self::assertResponseStatusCodeSame(403);
        self::assertTrue($this->reloadUser((int) $id)->isActive());
    }

    public function testReactivatingWithoutACsrfTokenIsRejectedAndNothingChanges(): void
    {
        $id = $this->createUser('alice@example.com', [], false)->getId();

        $this->client->request('POST', "/admin/clients/{$id}/activate");

        self::assertResponseStatusCodeSame(403);
        self::assertFalse($this->reloadUser((int) $id)->isActive());
    }

    #[DataProvider('clientActions')]
    public function testAnArrayInsteadOfACsrfTokenIsRefusedAndNothingChanges(string $action, bool $startsActive): void
    {
        $id = $this->createUser('alice@example.com', [], $startsActive)->getId();

        $this->client->request('POST', "/admin/clients/{$id}/{$action}", ['_token' => ['x']]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame($startsActive, $this->reloadUser((int) $id)->isActive());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function clientActions(): iterable
    {
        yield 'deactivate an active account' => ['deactivate', true];
        yield 'activate an inactive account' => ['activate', false];
    }

    public function testTheActionRoutesRejectGetRequests(): void
    {
        $id = $this->createUser('alice@example.com')->getId();

        $this->client->request('GET', "/admin/clients/{$id}/deactivate");
        self::assertResponseStatusCodeSame(405);

        $this->client->request('GET', "/admin/clients/{$id}/activate");
        self::assertResponseStatusCodeSame(405);
        self::assertTrue($this->reloadUser((int) $id)->isActive());
    }

    public function testAnAdministratorCannotBeDeactivatedEvenWithAValidToken(): void
    {
        $id = $this->createUser('target@example.com')->getId();
        self::assertNotNull($id);
        $crawler = $this->client->request('GET', '/admin/clients');
        $form = $crawler->filter('form[action="/admin/clients/'.$id.'/deactivate"] button')->form();

        // The target is promoted between loading the page and clicking: the token is valid, the rule must still hold.
        $this->reloadUser($id)->setRoles(['ROLE_ADMIN']);
        $this->entityManager->flush();

        $this->client->submit($form);
        self::assertResponseRedirects('/admin/clients');
        $this->client->followRedirect();

        self::assertSelectorTextContains('[role="alert"]', 'cannot be deactivated');
        self::assertTrue($this->reloadUser($id)->isActive());
    }

    public function testAnOrdinaryUserCannotDeactivateAnyone(): void
    {
        $targetId = $this->createUser('bob@example.com')->getId();
        $this->client->loginUser($this->createUser('alice@example.com'));

        $this->client->request('POST', "/admin/clients/{$targetId}/deactivate");

        self::assertResponseStatusCodeSame(403);
        self::assertTrue($this->reloadUser((int) $targetId)->isActive());
    }

    public function testAnActionOnAnAccountThatDoesNotExistGivesA404(): void
    {
        $this->client->request('POST', '/admin/clients/999999/deactivate');

        self::assertResponseStatusCodeSame(404);
    }

    private function submitAction(int $id, string $action): void
    {
        $crawler = $this->client->request('GET', '/admin/clients');
        $this->client->submit($crawler->filter('form[action="/admin/clients/'.$id.'/'.$action.'"] button')->form());
    }

    private function reloadUser(int $id): User
    {
        $this->entityManager->clear();
        $user = $this->entityManager->find(User::class, $id);
        self::assertInstanceOf(User::class, $user);

        return $user;
    }

    /**
     * @return list<string> the email address of every row of the table
     */
    private function emails(Crawler $crawler): array
    {
        return $crawler->filter('tbody tr')->each(
            static fn (Crawler $row): string => $row->filter('td')->eq(1)->text(),
        );
    }
}
