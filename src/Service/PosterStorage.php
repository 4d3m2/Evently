<?php

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Stores and deletes event posters. Nothing the client says about a file is trusted:
 * the stored name is random and the extension comes from the file's real content.
 */
class PosterStorage
{
    /** Type detected from the file CONTENT => the only extension we ever write. */
    private const EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /** The only shape of file name this service produces, and the only one it will delete. */
    private const FILENAME_PATTERN = '/^[0-9a-f]{32}\.(jpg|png|webp)$/';

    public function __construct(
        #[Autowire('%app.poster_directory%')]
        private readonly string $directory,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return string the generated file name (never a path)
     */
    public function store(UploadedFile $file): string
    {
        // Guessed from the bytes of the file, NOT from the client's name or Content-Type header.
        $extension = self::EXTENSIONS[$file->getMimeType() ?? ''] ?? null;
        if (null === $extension) {
            throw new \InvalidArgumentException('Only JPEG, PNG and WebP images can be stored.');
        }

        if (!is_dir($this->directory) && !mkdir($this->directory, 0755, true) && !is_dir($this->directory)) {
            throw new \RuntimeException('The poster directory could not be created.');
        }

        $filename = bin2hex(random_bytes(16)).'.'.$extension;
        $file->move($this->directory, $filename);
        chmod($this->directory.'/'.$filename, 0644); // readable, never executable

        return $filename;
    }

    public function delete(?string $filename): void
    {
        if (null === $filename) {
            return;
        }

        // Defence in depth: even a corrupted database value can never point outside the directory.
        if (1 !== preg_match(self::FILENAME_PATTERN, $filename)) {
            $this->logger->warning('Refused to delete a poster with an unexpected file name.');

            return;
        }

        $path = $this->directory.'/'.$filename;
        if (is_file($path) && !unlink($path)) {
            $this->logger->warning('A poster file could not be deleted.', ['poster' => $filename]);
        }
    }
}
