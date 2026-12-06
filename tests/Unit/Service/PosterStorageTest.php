<?php

namespace App\Tests\Unit\Service;

use App\Service\PosterStorage;
use App\Tests\ImageFixtures;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class PosterStorageTest extends TestCase
{
    private string $workDirectory;
    private string $posterDirectory;
    private PosterStorage $storage;

    protected function setUp(): void
    {
        $this->workDirectory = sys_get_temp_dir().'/evently-storage-'.bin2hex(random_bytes(6));
        mkdir($this->workDirectory, 0700, true);
        $this->posterDirectory = $this->workDirectory.'/posters';
        $this->storage = new PosterStorage($this->posterDirectory, new NullLogger());
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->workDirectory);
    }

    public function testAStoredFileGetsARandomNameAndAnExtensionFromItsContent(): void
    {
        // The client claims JPEG, the bytes are PNG: the content wins.
        $filename = $this->storage->store($this->upload('holiday.jpeg', ImageFixtures::png()));

        self::assertMatchesRegularExpression('/^[0-9a-f]{32}\.png$/', $filename);
        self::assertFileExists($this->posterDirectory.'/'.$filename);
    }

    public function testAClientFileNameClaimingToBePhpIsNeverUsed(): void
    {
        $filename = $this->storage->store($this->upload('shell.php', ImageFixtures::png()));

        self::assertStringEndsWith('.png', $filename);
        self::assertSame([$filename], $this->storedFiles());
    }

    public function testTwoUploadsOfTheSameFileGetDifferentNames(): void
    {
        $first = $this->storage->store($this->upload('a.png', ImageFixtures::png()));
        $second = $this->storage->store($this->upload('a.png', ImageFixtures::png()));

        self::assertNotSame($first, $second);
    }

    public function testStoredFilesAreReadableButNeverExecutable(): void
    {
        $filename = $this->storage->store($this->upload('a.png', ImageFixtures::png()));

        self::assertSame('0644', substr(\sprintf('%o', (int) fileperms($this->posterDirectory.'/'.$filename)), -4));
    }

    public function testAFileThatIsNotAnAllowedImageIsRefusedAndNothingIsWritten(): void
    {
        try {
            $this->storage->store($this->upload('avatar.png', '<?php system($_GET["c"]); ?>'));
            self::fail('A PHP script must never be stored.');
        } catch (\InvalidArgumentException) {
            self::assertSame([], $this->storedFiles());
        }
    }

    public function testADeletedPosterIsRemovedFromTheDisk(): void
    {
        $filename = $this->storage->store($this->upload('a.png', ImageFixtures::png()));

        $this->storage->delete($filename);

        self::assertSame([], $this->storedFiles());
    }

    public function testDeletingNullOrAnUnknownFileDoesNothing(): void
    {
        $this->storage->delete(null);
        $this->storage->delete('0123456789abcdef0123456789abcdef.png');

        self::assertSame([], $this->storedFiles());
    }

    public function testNamesThatAreNotOurRandomNamesAreNeverDeleted(): void
    {
        mkdir($this->posterDirectory, 0755, true);
        $outside = $this->workDirectory.'/secret.png';
        file_put_contents($outside, 'important');

        $this->storage->delete('../secret.png');
        $this->storage->delete('../../etc/passwd');
        $this->storage->delete('shell.php');

        self::assertFileExists($outside);
    }

    private function upload(string $clientName, string $content): UploadedFile
    {
        $path = $this->workDirectory.'/'.$clientName;
        file_put_contents($path, $content);

        return new UploadedFile($path, $clientName, null, null, true);
    }

    /**
     * @return list<string>
     */
    private function storedFiles(): array
    {
        $files = glob($this->posterDirectory.'/*');

        return false === $files ? [] : array_map('basename', $files);
    }
}
