<?php

namespace App\Tests\Unit\Util;

use App\Util\CsrfInput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class CsrfInputTest extends TestCase
{
    /**
     * @param array<string, mixed> $post
     */
    #[DataProvider('payloads')]
    public function testTheTokenIsAStringOrEmpty(array $post, string $expected): void
    {
        self::assertSame($expected, CsrfInput::token(Request::create('/', 'POST', $post)));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function payloads(): iterable
    {
        yield 'a string' => [['_token' => 'abc'], 'abc'];
        yield 'missing' => [[], ''];
        yield 'empty string' => [['_token' => ''], ''];
        yield 'an array' => [['_token' => ['x']], ''];
        yield 'a nested array' => [['_token' => [['x']]], ''];
    }
}
