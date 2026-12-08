<?php

namespace App\Tests\Unit\Util;

use App\Util\PageNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

class PageNumberTest extends TestCase
{
    /**
     * @param array<string, mixed> $query
     */
    #[DataProvider('cases')]
    public function testThePageNumberIsAlwaysAUsableInteger(array $query, int $expected): void
    {
        self::assertSame($expected, PageNumber::fromRequest(new Request($query)));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int}>
     */
    public static function cases(): iterable
    {
        yield 'no parameter' => [[], 1];
        yield 'a normal page' => [['page' => '3'], 3];
        yield 'the first page' => [['page' => '1'], 1];
        yield 'zero' => [['page' => '0'], 1];
        yield 'negative' => [['page' => '-5'], 1];
        yield 'text' => [['page' => 'abc'], 1];
        yield 'empty' => [['page' => ''], 1];
        yield 'a decimal number' => [['page' => '2.5'], 1];
        yield 'an array' => [['page' => ['1']], 1];
        yield 'leading zeros' => [['page' => '0007'], 7];
        yield 'only zeros' => [['page' => '0000'], 1];
        yield 'the maximum' => [['page' => '100000'], PageNumber::MAX];
        yield 'above the maximum' => [['page' => '100001'], PageNumber::MAX];
        yield 'too big for an integer' => [['page' => '99999999999999999999'], PageNumber::MAX];
        yield 'the largest integer' => [['page' => '9223372036854775807'], PageNumber::MAX];
        yield 'huge with leading zeros' => [['page' => '000000000000000000001'], 1];
    }
}
