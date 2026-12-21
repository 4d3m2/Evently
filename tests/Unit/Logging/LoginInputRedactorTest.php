<?php

namespace App\Tests\Unit\Logging;

use App\Entity\User;
use App\Logging\LoginInputRedactor;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;

class LoginInputRedactorTest extends TestCase
{
    /**
     * @param array<string, mixed> $context
     */
    private function record(string $message, array $context): LogRecord
    {
        return new LogRecord(new \DateTimeImmutable(), 'security', Level::Info, $message, $context);
    }

    public function testAnAuthenticationExceptionKeepsOnlyItsClass(): void
    {
        $exception = new UserNotFoundException('User "typed-secret@example.com" not found.');

        $result = (new LoginInputRedactor())($this->record('Authenticator failed.', ['exception' => $exception, 'authenticator' => 'Form']));

        self::assertSame(['class' => UserNotFoundException::class], $result->context['exception']);
        self::assertSame('Form', $result->context['authenticator']);
        self::assertStringNotContainsString('typed-secret', json_encode($result->context, \JSON_THROW_ON_ERROR));
    }

    public function testATokenKeepsItsClassButNotTheEmail(): void
    {
        $user = (new User())->setEmail('someone@example.com');
        $token = new UsernamePasswordToken($user, 'main', ['ROLE_USER']);

        $result = (new LoginInputRedactor())($this->record('Authenticator successful!', ['token' => $token]));

        self::assertSame(['class' => UsernamePasswordToken::class, 'user_id' => null], $result->context['token']);
        self::assertStringNotContainsString('someone@example.com', json_encode($result->context, \JSON_THROW_ON_ERROR));
    }

    public function testAuditRecordsAreReturnedUnchanged(): void
    {
        $record = $this->record('User registered', ['user_id' => 27]);

        self::assertSame($record, (new LoginInputRedactor())($record));
    }

    public function testOtherExceptionsKeepTheirDetails(): void
    {
        $record = $this->record('Something broke', ['exception' => new \RuntimeException('disk full')]);

        self::assertSame($record, (new LoginInputRedactor())($record));
    }
}
