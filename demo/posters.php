<?php

declare(strict_types=1);

/**
 * Writes one PNG poster per demo event. Usage: php demo/posters.php <output-directory>
 * Runs during the image build. The seed script stores the same file names on the events.
 */

require_once __DIR__.'/lib.php';

$directory = $argv[1] ?? '';
if ('' === $directory) {
    fwrite(\STDERR, "Usage: php demo/posters.php <output-directory>\n");
    exit(1);
}

if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
    fwrite(\STDERR, "Cannot create $directory\n");
    exit(1);
}

$colours = demo_category_colours();
$written = 0;
foreach (demo_events() as $slug => $event) {
    [$from, $to] = $colours[$event['category']];
    $seed = (int) hexdec(substr(md5($slug), 0, 6));
    $path = $directory.'/'.demo_poster_filename($slug);

    if (false === file_put_contents($path, demo_png(DEMO_POSTER_WIDTH, DEMO_POSTER_HEIGHT, $from, $to, $seed))) {
        fwrite(\STDERR, "Cannot write $path\n");
        exit(1);
    }
    chmod($path, 0644);
    ++$written;
}

echo "$written posters written to $directory\n";
