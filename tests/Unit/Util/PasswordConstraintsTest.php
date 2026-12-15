<?php

namespace App\Tests\Unit\Util;

use App\Util\PasswordConstraints;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\NotCompromisedPassword;

final class PasswordConstraintsTest extends TestCase
{
    public function testAPasswordIsRequiredAndAtLeastTwelveCharacters(): void
    {
        $constraints = PasswordConstraints::forNewPassword(false);

        self::assertCount(2, $constraints);
        self::assertInstanceOf(NotBlank::class, $constraints[0]);
        self::assertInstanceOf(Length::class, $constraints[1]);
        self::assertSame(12, $constraints[1]->min);
    }

    public function testTheBreachedPasswordCheckIsAddedOnlyWhenEnabled(): void
    {
        $constraints = PasswordConstraints::forNewPassword(true);

        self::assertCount(3, $constraints);
        self::assertInstanceOf(NotCompromisedPassword::class, $constraints[2]);
    }
}
