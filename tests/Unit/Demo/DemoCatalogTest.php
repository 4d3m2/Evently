<?php

namespace App\Tests\Unit\Demo;

use App\Enum\EventCategory;
use PHPUnit\Framework\TestCase;

require_once \dirname(__DIR__, 3).'/demo/lib.php';

/**
 * The demo catalog is plain data, but a mistake in it would only show up when the seed runs
 * against a real database. These tests catch it earlier and keep the posters inside the same
 * file-name rules as real uploads.
 */
class DemoCatalogTest extends TestCase
{
    public function testEveryEventUsesAnExistingVenueAndCategory(): void
    {
        $venues = \demo_venues();

        foreach (\demo_events() as $slug => $event) {
            self::assertArrayHasKey($event['venue'], $venues, "$slug uses an unknown venue");
            self::assertNotNull(EventCategory::tryFrom($event['category']), "$slug uses an unknown category");
        }
    }

    public function testTicketTypesFitTheirVenue(): void
    {
        $venues = \demo_venues();

        foreach (\demo_events() as $slug => $event) {
            self::assertNotSame([], $event['tickets'], "$slug has no ticket type");

            $allocated = 0;
            $names = [];
            foreach ($event['tickets'] as $ticket) {
                self::assertGreaterThan(0, $ticket['price'], "$slug has a free or negative price");
                self::assertGreaterThan(0, $ticket['capacity'], "$slug has an empty ticket type");
                self::assertNotSame('', $ticket['name']);
                self::assertLessThanOrEqual(60, mb_strlen($ticket['name']), "$slug has a ticket name over 60 characters");
                $names[] = $ticket['name'];
                $allocated += $ticket['capacity'];
            }

            self::assertSame($names, array_values(array_unique($names)), "$slug repeats a ticket name");
            // The same rule as the CapacityFitsVenue validator, which the seed bypasses.
            self::assertLessThanOrEqual($venues[$event['venue']]['capacity'], $allocated, "$slug allocates more places than its venue holds");
        }
    }

    public function testTextsRespectTheEntityLimits(): void
    {
        foreach (\demo_venues() as $key => $venue) {
            self::assertGreaterThan(0, $venue['capacity'], $key);
            self::assertLessThanOrEqual(120, mb_strlen($venue['name']), $key);
            self::assertLessThanOrEqual(255, mb_strlen($venue['address']), $key);
            self::assertLessThanOrEqual(100, mb_strlen($venue['city']), $key);
        }

        foreach (\demo_events() as $slug => $event) {
            self::assertGreaterThanOrEqual(3, mb_strlen($event['title']), $slug);
            self::assertLessThanOrEqual(150, mb_strlen($event['title']), $slug);
            self::assertNotSame('', $event['description'], $slug);
            self::assertLessThanOrEqual(10000, mb_strlen($event['description']), $slug);
        }
    }

    public function testDatesLeaveTheDemoDayOpen(): void
    {
        foreach (\demo_events() as $slug => $event) {
            // The seed may run on 22 December and the demo is on 12 January: 21 days. Nothing may start sooner.
            self::assertGreaterThanOrEqual(30, $event['startInDays'], $slug);
            self::assertGreaterThanOrEqual(1, $event['hours'], $slug);
            self::assertLessThanOrEqual(24, $event['startHour'] + $event['hours'], "$slug runs past midnight");
        }
    }

    public function testDraftsAreNotBookedAndPublishedEventsAre(): void
    {
        $published = 0;
        $drafts = 0;

        foreach (\demo_events() as $slug => $event) {
            if ($event['published']) {
                ++$published;
                self::assertGreaterThan(0, $event['weight'], "$slug is published but would never be booked");
            } else {
                ++$drafts;
                self::assertSame(0, $event['weight'], "$slug is a draft and must not be booked");
            }
        }

        self::assertGreaterThanOrEqual(10, $published);
        self::assertGreaterThanOrEqual(1, $drafts);
    }

    public function testPosterNamesMatchTheUploadRules(): void
    {
        $seen = [];

        foreach (array_keys(\demo_events()) as $slug) {
            $name = \demo_poster_filename($slug);
            // The same shape as PosterStorage::FILENAME_PATTERN and the Nginx /uploads/ rule.
            self::assertMatchesRegularExpression('/^[0-9a-f]{32}\.(jpg|png|webp)$/', $name, $slug);
            self::assertArrayNotHasKey($name, $seen, "$slug shares a poster name with $seen[$name]");
            $seen[$name] = $slug;
        }
    }

    public function testEveryCategoryHasPosterColours(): void
    {
        $categories = array_map(static fn (EventCategory $category): string => $category->value, EventCategory::cases());
        $coloured = array_keys(\demo_category_colours());
        sort($categories);
        sort($coloured);

        self::assertSame($categories, $coloured);
    }

    public function testThePosterIsAValidDeterministicPng(): void
    {
        [$from, $to] = \demo_category_colours()['conference'];
        $png = \demo_png(DEMO_POSTER_WIDTH, DEMO_POSTER_HEIGHT, $from, $to, 123456);

        $info = getimagesizefromstring($png);
        if (false === $info) {
            self::fail('The generated poster is not a readable image.');
        }
        self::assertSame(DEMO_POSTER_WIDTH, $info[0]);
        self::assertSame(DEMO_POSTER_HEIGHT, $info[1]);
        self::assertSame('image/png', $info['mime']);

        // Every row is one filter byte plus three bytes per pixel: the data must be exactly that long.
        self::assertSame(DEMO_POSTER_HEIGHT * (1 + DEMO_POSTER_WIDTH * 3), \strlen(self::decodePixelData($png)));
        self::assertSame($png, \demo_png(DEMO_POSTER_WIDTH, DEMO_POSTER_HEIGHT, $from, $to, 123456));
    }

    /** Checks the PNG structure chunk by chunk (no image library needed) and returns the raw pixel rows. */
    private static function decodePixelData(string $png): string
    {
        self::assertSame("\x89PNG\r\n\x1a\n", substr($png, 0, 8));

        $offset = 8;
        $total = \strlen($png);
        $types = [];
        $compressed = '';

        while ($offset < $total) {
            $length = unpack('Nsize', substr($png, $offset, 4));
            if (false === $length) {
                self::fail('A chunk length could not be read.');
            }
            $size = (int) $length['size'];
            $type = substr($png, $offset + 4, 4);
            $data = substr($png, $offset + 8, $size);

            $checksum = unpack('Ncrc', substr($png, $offset + 8 + $size, 4));
            if (false === $checksum) {
                self::fail('A chunk checksum could not be read.');
            }
            self::assertSame(crc32($type.$data), (int) $checksum['crc'], "Bad checksum in the $type chunk");

            $types[] = $type;
            if ('IDAT' === $type) {
                $compressed .= $data;
            }
            $offset += 12 + $size;
        }

        self::assertSame(['IHDR', 'IDAT', 'IEND'], $types);

        $pixels = gzuncompress($compressed);
        if (false === $pixels) {
            self::fail('The pixel data does not decompress.');
        }

        return $pixels;
    }
}
