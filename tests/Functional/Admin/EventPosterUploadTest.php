<?php

namespace App\Tests\Functional\Admin;

use App\Entity\Event;
use App\Tests\CatalogBuilder;
use App\Tests\ImageFixtures;
use App\Tests\WebDatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class EventPosterUploadTest extends WebDatabaseTestCase
{
    private const REJECTION = 'Only JPEG, PNG and WebP images are allowed.';

    /** @var list<string> */
    private array $temporaryDirectories = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAsAdmin();
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove([...$this->temporaryDirectories, $this->posterDirectory()]);
        parent::tearDown();
    }

    public function testAnAdminCanUploadAPngPosterAndItIsStoredUnderARandomName(): void
    {
        $id = $this->createEventId();
        $png = ImageFixtures::png();

        $this->submitEditForm($id, $this->tempFile('my-poster.png', $png));

        self::assertResponseRedirects('/admin/events');
        $stored = $this->storedFiles();
        self::assertCount(1, $stored);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}\.png$/', $stored[0]);
        self::assertSame($png, file_get_contents($this->posterDirectory().'/'.$stored[0]));
        self::assertSame($stored[0], $this->reloadEvent($id)->getPosterFilename());
    }

    #[DataProvider('allowedImages')]
    public function testJpegPngAndWebpPostersAreAccepted(string $clientName, string $content, string $expectedExtension): void
    {
        $id = $this->createEventId();

        $this->submitEditForm($id, $this->tempFile($clientName, $content));

        self::assertResponseRedirects('/admin/events');
        $stored = $this->storedFiles();
        self::assertCount(1, $stored);
        self::assertStringEndsWith('.'.$expectedExtension, $stored[0]);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function allowedImages(): iterable
    {
        yield 'jpeg' => ['photo.jpeg', ImageFixtures::jpeg(), 'jpg'];
        yield 'png' => ['photo.png', ImageFixtures::png(), 'png'];
        yield 'webp' => ['photo.webp', ImageFixtures::webp(), 'webp'];
    }

    public function testAPosterCanBeUploadedWhenCreatingAnEvent(): void
    {
        $venue = CatalogBuilder::venue();
        $this->entityManager->persist($venue);
        $this->entityManager->flush();

        $crawler = $this->client->request('GET', '/admin/events/new');
        $form = $crawler->selectButton('Save')->form([
            'event[title]' => 'Poster Party',
            'event[description]' => 'An event with a poster.',
            'event[category]' => 'workshop',
            'event[venue]' => (string) $venue->getId(),
            'event[startAt]' => '2031-05-01T10:00',
            'event[endAt]' => '2031-05-01T18:00',
        ]);
        $this->attachPoster($form, $this->tempFile('party.png', ImageFixtures::png()));
        $this->client->submit($form);

        self::assertResponseRedirects('/admin/events');
        $stored = $this->storedFiles();
        self::assertCount(1, $stored);
        $event = $this->entityManager->getRepository(Event::class)->findOneBy(['title' => 'Poster Party']);
        self::assertInstanceOf(Event::class, $event);
        self::assertSame($stored[0], $event->getPosterFilename());
    }

    #[DataProvider('forbiddenFiles')]
    public function testFilesThatAreNotAllowedImagesAreRejectedAndNothingIsStored(string $clientName, string $content): void
    {
        $id = $this->createEventId();

        $this->submitEditForm($id, $this->tempFile($clientName, $content));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', self::REJECTION);
        self::assertSame([], $this->storedFiles());
        self::assertNull($this->reloadEvent($id)->getPosterFilename());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function forbiddenFiles(): iterable
    {
        $script = '<?php system($_GET["c"]); ?>';

        yield 'php script' => ['shell.php', $script];
        yield 'php script disguised as a png' => ['avatar.png', $script];
        yield 'php script with a double extension' => ['avatar.php.png', $script];
        yield 'html page disguised as a png' => ['poster.png', '<html><script>alert(1)</script></html>'];
        yield 'svg containing a script' => ['logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'];
        yield 'svg disguised as a png' => ['logo.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'];
        yield 'plain text' => ['notes.txt', 'just some text'];
    }

    public function testAPosterOverTwoMegabytesIsRejected(): void
    {
        $id = $this->createEventId();
        // A valid PNG followed by padding: it is the size, not the content, that is wrong.
        $content = ImageFixtures::png().str_repeat('A', 2_100_000);

        $this->submitEditForm($id, $this->tempFile('big.png', $content));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'too large');
        self::assertSame([], $this->storedFiles());
    }

    public function testAPosterJustUnderTheLimitIsAccepted(): void
    {
        $id = $this->createEventId();
        $content = ImageFixtures::png().str_repeat('A', 1_900_000);

        $this->submitEditForm($id, $this->tempFile('large.png', $content));

        self::assertResponseRedirects('/admin/events');
        self::assertCount(1, $this->storedFiles());
    }

    public function testAnImageWithAbsurdDimensionsIsRejected(): void
    {
        $id = $this->createEventId();

        $this->submitEditForm($id, $this->tempFile('wide.png', ImageFixtures::png(6001, 1)));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'too big');
        self::assertSame([], $this->storedFiles());
    }

    public function testARealPngWithAPhpFileNameIsStoredWithAnExtensionDerivedFromItsContent(): void
    {
        $id = $this->createEventId();

        $this->submitEditForm($id, $this->tempFile('evil.php', ImageFixtures::png()));

        self::assertResponseRedirects('/admin/events');
        $stored = $this->storedFiles();
        self::assertCount(1, $stored);
        self::assertStringEndsWith('.png', $stored[0]);
        self::assertStringNotContainsString('php', $stored[0]);
    }

    /**
     * Documents a known limitation: a file that really is an image but has code appended passes
     * the content check. It is stored as a harmless .png, and Nginx (manual check) never executes it.
     */
    public function testAPngWithPhpCodeAppendedIsStoredAsAPlainPngFile(): void
    {
        $id = $this->createEventId();
        $content = ImageFixtures::png().'<?php system($_GET["c"]); ?>';

        $this->submitEditForm($id, $this->tempFile('polyglot.png', $content));

        self::assertResponseRedirects('/admin/events');
        $stored = $this->storedFiles();
        self::assertCount(1, $stored);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}\.png$/', $stored[0]);
    }

    public function testNothingIsStoredWhenAnotherFieldOfTheFormIsInvalid(): void
    {
        $id = $this->createEventId();

        $this->submitEditForm($id, $this->tempFile('poster.png', ImageFixtures::png()), ['event[title]' => '']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->storedFiles());
    }

    public function testReplacingAPosterDeletesTheOldFile(): void
    {
        $id = $this->createEventId();
        $this->submitEditForm($id, $this->tempFile('first.png', ImageFixtures::png()));
        $first = $this->storedFiles()[0];

        $this->submitEditForm($id, $this->tempFile('second.png', ImageFixtures::png(2, 2)));

        $stored = $this->storedFiles();
        self::assertCount(1, $stored);
        self::assertNotSame($first, $stored[0]);
        self::assertSame($stored[0], $this->reloadEvent($id)->getPosterFilename());
    }

    public function testTheRemoveOptionDeletesThePosterFileAndClearsTheEvent(): void
    {
        $id = $this->createEventId();
        $this->submitEditForm($id, $this->tempFile('first.png', ImageFixtures::png()));
        self::assertCount(1, $this->storedFiles());

        $this->submitEditForm($id, null, [], true);

        self::assertResponseRedirects('/admin/events');
        self::assertSame([], $this->storedFiles());
        self::assertNull($this->reloadEvent($id)->getPosterFilename());
    }

    public function testSavingWithoutANewFileKeepsTheExistingPoster(): void
    {
        $id = $this->createEventId();
        $this->submitEditForm($id, $this->tempFile('first.png', ImageFixtures::png()));
        $stored = $this->storedFiles();

        $this->submitEditForm($id, null, ['event[title]' => 'Renamed Event']);

        self::assertResponseRedirects('/admin/events');
        self::assertSame($stored, $this->storedFiles());
        $event = $this->reloadEvent($id);
        self::assertSame('Renamed Event', $event->getTitle());
        self::assertSame($stored[0], $event->getPosterFilename());
    }

    public function testDeletingAnEventDeletesItsPosterFile(): void
    {
        $id = $this->createEventId();
        $this->submitEditForm($id, $this->tempFile('first.png', ImageFixtures::png()));
        self::assertCount(1, $this->storedFiles());

        $crawler = $this->client->request('GET', "/admin/events/{$id}/edit");
        $this->client->submit($crawler->selectButton('Delete')->form());

        self::assertResponseRedirects('/admin/events');
        self::assertSame([], $this->storedFiles());
    }

    public function testTheEditPageShowsTheCurrentPoster(): void
    {
        $id = $this->createEventId();
        $this->submitEditForm($id, $this->tempFile('first.png', ImageFixtures::png()));
        $stored = $this->storedFiles()[0];

        $this->client->request('GET', "/admin/events/{$id}/edit");

        self::assertSelectorExists('img[src="/uploads/posters/'.$stored.'"]');
        self::assertSelectorExists('input[name="event[removePoster]"]');
    }

    public function testAnUploadWithoutACsrfTokenIsRejectedAndNothingIsStored(): void
    {
        $id = $this->createEventId();
        $crawler = $this->client->request('GET', "/admin/events/{$id}/edit");
        $values = $crawler->selectButton('Save')->form()->getPhpValues();
        unset($values['event']['_token']);
        $upload = new UploadedFile($this->tempFile('poster.png', ImageFixtures::png()), 'poster.png', 'image/png', null, true);

        $this->client->request('POST', "/admin/events/{$id}/edit", $values, ['event' => ['poster' => $upload]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'CSRF token is invalid');
        self::assertSame([], $this->storedFiles());
        self::assertNull($this->reloadEvent($id)->getPosterFilename());
    }

    public function testAnOrdinaryUserCannotUploadAnything(): void
    {
        $id = $this->createEventId();
        $this->client->loginUser($this->createUser('alice@example.com'));
        $upload = new UploadedFile($this->tempFile('poster.png', ImageFixtures::png()), 'poster.png', 'image/png', null, true);

        $this->client->request('POST', "/admin/events/{$id}/edit", [], ['event' => ['poster' => $upload]]);

        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->storedFiles());
    }

    private function createEventId(): int
    {
        $venue = CatalogBuilder::venue();
        $event = CatalogBuilder::event($venue);
        $this->entityManager->persist($venue);
        $this->entityManager->persist($event);
        $this->entityManager->flush();
        $id = $event->getId();
        self::assertNotNull($id);
        $this->entityManager->clear(); // requests must load everything from the database

        return $id;
    }

    private function reloadEvent(int $id): Event
    {
        $this->entityManager->clear();
        $event = $this->entityManager->find(Event::class, $id);
        self::assertInstanceOf(Event::class, $event);

        return $event;
    }

    /**
     * @param array<string, string> $values
     */
    private function submitEditForm(int $eventId, ?string $posterPath = null, array $values = [], bool $removePoster = false): void
    {
        $crawler = $this->client->request('GET', "/admin/events/{$eventId}/edit");
        $form = $crawler->selectButton('Save')->form($values);

        if (null !== $posterPath) {
            $this->attachPoster($form, $posterPath);
        }
        if ($removePoster) {
            $checkbox = $form->get('event[removePoster]');
            self::assertInstanceOf(ChoiceFormField::class, $checkbox);
            $checkbox->tick();
        }

        $this->client->submit($form);
    }

    private function attachPoster(Form $form, string $path): void
    {
        $field = $form->get('event[poster]');
        self::assertInstanceOf(FileFormField::class, $field);
        $field->upload($path);
    }

    /** Creates a file with exactly the (client-side) name we want, in its own temporary directory. */
    private function tempFile(string $name, string $content): string
    {
        $directory = sys_get_temp_dir().'/evently-test-'.bin2hex(random_bytes(6));
        mkdir($directory, 0700, true);
        $this->temporaryDirectories[] = $directory;

        $path = $directory.'/'.$name;
        file_put_contents($path, $content);

        return $path;
    }

    private function posterDirectory(): string
    {
        $directory = static::getContainer()->getParameter('app.poster_directory');
        self::assertIsString($directory);

        return $directory;
    }

    /**
     * @return list<string> file names currently in the (test) poster directory
     */
    private function storedFiles(): array
    {
        $files = glob($this->posterDirectory().'/*');

        return false === $files ? [] : array_map('basename', $files);
    }
}
