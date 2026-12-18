<?php

declare(strict_types=1);

/**
 * Demo data shared by the poster generator and the seed script. Plain functions with no framework,
 * so it can run during the image build. Everything here is fictional.
 */
const DEMO_POSTER_WIDTH = 480;
const DEMO_POSTER_HEIGHT = 270;

/** 32 hex characters plus .png: the only shape that PosterStorage and the Nginx upload rule accept. */
function demo_poster_filename(string $slug): string
{
    return md5('evently-demo-poster-'.$slug).'.png';
}

/**
 * @return array<string, array{name: string, address: string, city: string, capacity: int}>
 */
function demo_venues(): array
{
    return [
        'medina' => ['name' => 'Medina Conference Hall', 'address' => '12 Example Street', 'city' => 'Tunis', 'capacity' => 400],
        'lac' => ['name' => 'Lac Innovation Centre', 'address' => '8 Sample Avenue', 'city' => 'Tunis', 'capacity' => 250],
        'harbour' => ['name' => 'Harbour Auditorium', 'address' => '3 Corniche Road', 'city' => 'Sousse', 'capacity' => 600],
        'campus' => ['name' => 'Tech Campus Amphitheatre', 'address' => '45 University Way', 'city' => 'Sfax', 'capacity' => 300],
        'seaside' => ['name' => 'Seaside Hall', 'address' => '21 Beach Boulevard', 'city' => 'Bizerte', 'capacity' => 150],
        'garden' => ['name' => 'Garden Pavilion', 'address' => '6 Jasmine Lane', 'city' => 'Hammamet', 'capacity' => 120],
    ];
}

/**
 * startInDays counts from the day the seed runs. The first one is 30 so that every event is
 * still open for reservations on the demo day. Prices are in cents.
 *
 * @return array<string, array{title: string, category: string, venue: string, startInDays: int, startHour: int, hours: int, published: bool, weight: int, description: string, tickets: list<array{name: string, price: int, capacity: int}>}>
 */
function demo_events(): array
{
    return [
        'secure-coding-day' => [
            'title' => 'Secure Coding Day', 'category' => 'cybersecurity', 'venue' => 'medina',
            'startInDays' => 30, 'startHour' => 8, 'hours' => 8, 'published' => true, 'weight' => 5,
            'description' => 'A full day on the mistakes behind most web vulnerabilities, with live demonstrations of injection, XSS and broken access control, and how to prevent each one.',
            'tickets' => [
                ['name' => 'Standard', 'price' => 4500, 'capacity' => 200],
                ['name' => 'Student', 'price' => 2000, 'capacity' => 120],
                ['name' => 'Supporter', 'price' => 9000, 'capacity' => 40],
            ],
        ],
        'web-app-pentest-workshop' => [
            'title' => 'Web Application Pentest Workshop', 'category' => 'workshop', 'venue' => 'campus',
            'startInDays' => 37, 'startHour' => 8, 'hours' => 6, 'published' => true, 'weight' => 4,
            'description' => 'A hands-on workshop against a deliberately vulnerable application. Bring a laptop: you will find the flaws yourself and then fix them.',
            'tickets' => [
                ['name' => 'Standard', 'price' => 6000, 'capacity' => 80],
                ['name' => 'Student', 'price' => 3000, 'capacity' => 60],
            ],
        ],
        'symfony-in-practice' => [
            'title' => 'Symfony in Practice Conference', 'category' => 'conference', 'venue' => 'lac',
            'startInDays' => 45, 'startHour' => 9, 'hours' => 8, 'published' => true, 'weight' => 4,
            'description' => 'Talks from developers who ship Symfony applications: architecture, testing, deployment and the lessons that only show up in production.',
            'tickets' => [
                ['name' => 'Standard', 'price' => 5000, 'capacity' => 150],
                ['name' => 'Student', 'price' => 2500, 'capacity' => 60],
                ['name' => 'Team pass', 'price' => 18000, 'capacity' => 20],
            ],
        ],
        'cloud-devops-seminar' => [
            'title' => 'Cloud and DevOps Seminar', 'category' => 'seminar', 'venue' => 'harbour',
            'startInDays' => 52, 'startHour' => 13, 'hours' => 3, 'published' => true, 'weight' => 3,
            'description' => 'An afternoon introduction to containers, pipelines and infrastructure as code, aimed at developers who have never run their own servers.',
            'tickets' => [
                ['name' => 'Standard', 'price' => 1500, 'capacity' => 300],
                ['name' => 'Student', 'price' => 800, 'capacity' => 200],
            ],
        ],
        'docker-for-developers' => [
            'title' => 'Docker for Developers Training', 'category' => 'training', 'venue' => 'campus',
            'startInDays' => 60, 'startHour' => 8, 'hours' => 7, 'published' => true, 'weight' => 3,
            'description' => 'A one-day training: images, multi-stage builds, Compose and a first deployment pipeline, with exercises after every section.',
            'tickets' => [
                ['name' => 'Standard', 'price' => 7000, 'capacity' => 60],
                ['name' => 'Student', 'price' => 3500, 'capacity' => 40],
            ],
        ],
        'university-career-day' => [
            'title' => 'University Career Day', 'category' => 'university', 'venue' => 'harbour',
            'startInDays' => 67, 'startHour' => 8, 'hours' => 9, 'published' => true, 'weight' => 2,
            'description' => 'Meet employers, join short interviews and get feedback on your CV. Open to final-year students and recent graduates.',
            'tickets' => [
                ['name' => 'Visitor', 'price' => 500, 'capacity' => 400],
                ['name' => 'Company stand', 'price' => 15000, 'capacity' => 30],
            ],
        ],
        'ai-and-ethics-seminar' => [
            'title' => 'AI and Ethics Seminar', 'category' => 'seminar', 'venue' => 'medina',
            'startInDays' => 75, 'startHour' => 14, 'hours' => 3, 'published' => true, 'weight' => 2,
            'description' => 'Where automated decisions go wrong and who is responsible. Short talks followed by an open discussion with the audience.',
            'tickets' => [
                ['name' => 'Standard', 'price' => 1500, 'capacity' => 200],
                ['name' => 'Student', 'price' => 800, 'capacity' => 150],
            ],
        ],
        'capture-the-flag-night' => [
            'title' => 'Capture the Flag Night', 'category' => 'cybersecurity', 'venue' => 'lac',
            'startInDays' => 82, 'startHour' => 17, 'hours' => 6, 'published' => true, 'weight' => 2,
            'description' => 'An evening of security puzzles for beginners and experienced players. Play alone or bring a team of four.',
            'tickets' => [
                ['name' => 'Individual', 'price' => 1000, 'capacity' => 120],
                ['name' => 'Team of four', 'price' => 3500, 'capacity' => 30],
            ],
        ],
        'data-science-workshop' => [
            'title' => 'Data Science Hands-on Workshop', 'category' => 'workshop', 'venue' => 'seaside',
            'startInDays' => 90, 'startHour' => 9, 'hours' => 6, 'published' => true, 'weight' => 1,
            'description' => 'Clean a messy dataset, build a first model and learn how to tell whether its results mean anything.',
            'tickets' => [
                ['name' => 'Standard', 'price' => 4000, 'capacity' => 70],
                ['name' => 'Student', 'price' => 2000, 'capacity' => 50],
            ],
        ],
        'student-startup-pitch' => [
            'title' => 'Student Startup Pitch Day', 'category' => 'university', 'venue' => 'garden',
            'startInDays' => 97, 'startHour' => 10, 'hours' => 5, 'published' => true, 'weight' => 1,
            'description' => 'Student teams present their projects to a panel of mentors. The audience votes for its favourite.',
            'tickets' => [
                ['name' => 'Audience', 'price' => 1000, 'capacity' => 80],
                ['name' => 'Mentor', 'price' => 2500, 'capacity' => 20],
            ],
        ],
        'linux-administration' => [
            'title' => 'Linux Administration Training', 'category' => 'training', 'venue' => 'seaside',
            'startInDays' => 105, 'startHour' => 8, 'hours' => 8, 'published' => true, 'weight' => 1,
            'description' => 'Users, permissions, services, logs and backups: the daily work of keeping a Linux server healthy.',
            'tickets' => [
                ['name' => 'Standard', 'price' => 5500, 'capacity' => 60],
                ['name' => 'Student', 'price' => 2800, 'capacity' => 40],
            ],
        ],
        'privacy-and-data-protection' => [
            'title' => 'Privacy and Data Protection Conference', 'category' => 'conference', 'venue' => 'harbour',
            'startInDays' => 112, 'startHour' => 9, 'hours' => 8, 'published' => true, 'weight' => 1,
            'description' => 'How organisations collect, store and protect personal data, with speakers from engineering, law and security teams.',
            'tickets' => [
                ['name' => 'Standard', 'price' => 6500, 'capacity' => 350],
                ['name' => 'Student', 'price' => 3000, 'capacity' => 150],
            ],
        ],
        'incident-response-bootcamp' => [
            'title' => 'Incident Response Bootcamp', 'category' => 'cybersecurity', 'venue' => 'garden',
            'startInDays' => 120, 'startHour' => 8, 'hours' => 8, 'published' => false, 'weight' => 0,
            'description' => 'Draft: a practical day on detecting, containing and reporting a security incident. Dates and speakers are not final.',
            'tickets' => [
                ['name' => 'Standard', 'price' => 8000, 'capacity' => 60],
                ['name' => 'Student', 'price' => 4000, 'capacity' => 40],
            ],
        ],
        'open-source-contribution-day' => [
            'title' => 'Open Source Contribution Day', 'category' => 'workshop', 'venue' => 'campus',
            'startInDays' => 128, 'startHour' => 10, 'hours' => 6, 'published' => false, 'weight' => 0,
            'description' => 'Draft: pick an open source project, find a first issue and send your first patch with help from maintainers.',
            'tickets' => [
                ['name' => 'Standard', 'price' => 1000, 'capacity' => 100],
                ['name' => 'Contributor', 'price' => 500, 'capacity' => 100],
            ],
        ],
    ];
}

/**
 * One colour pair per category (gradient start and end, RGB).
 *
 * @return array<string, array{0: array{0: int, 1: int, 2: int}, 1: array{0: int, 1: int, 2: int}}>
 */
function demo_category_colours(): array
{
    return [
        'conference' => [[30, 64, 175], [96, 165, 250]],
        'workshop' => [[194, 65, 12], [251, 191, 36]],
        'seminar' => [[15, 118, 110], [94, 234, 212]],
        'training' => [[21, 128, 61], [190, 242, 100]],
        'university' => [[107, 33, 168], [240, 171, 252]],
        'cybersecurity' => [[127, 29, 29], [248, 113, 113]],
    ];
}

/**
 * A diagonal gradient with a lighter circle, as a PNG built from raw bytes (no image library).
 * The seed decides where the circle sits, so each poster looks a little different.
 *
 * @param array{0: int, 1: int, 2: int} $from
 * @param array{0: int, 1: int, 2: int} $to
 */
function demo_png(int $width, int $height, array $from, array $to, int $seed): string
{
    $cx = (int) ($width * (0.2 + 0.6 * (($seed & 0xFF) / 255)));
    $cy = (int) ($height * (0.2 + 0.6 * ((($seed >> 8) & 0xFF) / 255)));
    $radius = (int) ($height * (0.25 + 0.2 * ((($seed >> 16) & 0xFF) / 255)));

    $rows = '';
    for ($y = 0; $y < $height; ++$y) {
        $rows .= "\x00"; // PNG filter type "none" for this row
        for ($x = 0; $x < $width; ++$x) {
            $position = ($x / $width + $y / $height) / 2;
            $inCircle = (($x - $cx) ** 2 + ($y - $cy) ** 2) <= $radius ** 2;
            for ($channel = 0; $channel < 3; ++$channel) {
                $value = $from[$channel] + ($to[$channel] - $from[$channel]) * $position;
                if ($inCircle) {
                    $value = $value * 0.75 + 255 * 0.25;
                }
                $rows .= \chr((int) round(min(255.0, max(0.0, $value))));
            }
        }
    }

    $chunk = static fn (string $type, string $data): string => pack('N', \strlen($data)).$type.$data.pack('N', crc32($type.$data));

    return "\x89PNG\r\n\x1a\n"
        .$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
        .$chunk('IDAT', (string) gzcompress($rows, 9))
        .$chunk('IEND', '');
}
