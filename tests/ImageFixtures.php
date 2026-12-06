<?php

namespace App\Tests;

/**
 * Tiny image files for upload tests, built from bytes so no image library is needed.
 */
final class ImageFixtures
{
    public static function png(int $width = 1, int $height = 1): string
    {
        $chunk = static fn (string $type, string $data): string => pack('N', \strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $pixels = str_repeat("\x00".str_repeat("\xff\x00\x00", $width), $height); // filter byte + RGB pixels per row

        return "\x89PNG\r\n\x1a\n"
            .$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
            .$chunk('IDAT', (string) gzcompress($pixels))
            .$chunk('IEND', '');
    }

    /** A 1x1 JPEG skeleton: start marker, JFIF header, frame header (dimensions), end marker. */
    public static function jpeg(): string
    {
        return "\xFF\xD8"
            ."\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00"
            ."\xFF\xC0\x00\x0B\x08\x00\x01\x00\x01\x01\x01\x11\x00"
            ."\xFF\xD9";
    }

    /** A 1x1 lossless WebP skeleton: RIFF container with a VP8L header chunk. */
    public static function webp(): string
    {
        // VP8L signature byte, then width-1 and height-1 as 14-bit fields (both 0 => 1x1 pixels),
        // padded with zero bytes: PHP's size reader needs at least 18 bytes after the RIFF header.
        // The image data itself is not valid, which is fine: only the header is read.
        $payload = "\x2F\x00\x00\x00\x00".str_repeat("\x00", 11);

        return 'RIFF'.pack('V', 4 + 8 + \strlen($payload)).'WEBP'
            .'VP8L'.pack('V', \strlen($payload)).$payload;
    }
}
