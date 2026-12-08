<?php

namespace App\Tests\Unit\Util;

use App\Util\LikeEscaper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LikeEscaperTest extends TestCase
{
    #[DataProvider('cases')]
    public function testSpecialCharactersAreEscaped(string $input, string $expected): void
    {
        self::assertSame($expected, LikeEscaper::escape($input));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function cases(): iterable
    {
        yield 'plain text is unchanged' => ['summit', 'summit'];
        yield 'empty string' => ['', ''];
        yield 'percent sign' => ['100%', '100!%'];
        yield 'underscore' => ['a_b', 'a!_b'];
        yield 'the escape character itself' => ['wow!', 'wow!!'];
        yield 'everything together' => ['%_!', '!%!_!!'];
        yield 'two wildcards in a row' => ['%%', '!%!%'];
        yield 'a backslash is not special here' => ['C:\temp', 'C:\temp'];
        yield 'a SQL injection attempt is only text' => ["' OR 1=1 --", "' OR 1=1 --"];
    }
}
