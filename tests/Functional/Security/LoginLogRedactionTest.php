<?php

namespace App\Tests\Functional\Security;

use App\Tests\WebDatabaseTestCase;

/**
 * What a visitor types into the login form, and the account that signs in, must not end up in the
 * logs. In production the logs go to a platform that keeps them. Symfony logs the typed name when a
 * user is not found (a mistyped password lands there too) and the user's email after a login.
 *
 * Each test first proves that the request reached the logging code (the expected line exists), so a
 * pass cannot come from the request failing for another reason.
 */
class LoginLogRedactionTest extends WebDatabaseTestCase
{
    public function testAnUnknownLoginNameAndTheTypedPasswordAreNotLogged(): void
    {
        $marker = $this->marker();
        $offset = $this->logSize();

        $this->submitLoginForm("$marker-unknown@example.com", "wrong-$marker-pw");

        $log = $this->logSince($offset);
        self::assertStringContainsString('Authenticator failed', $log, 'The request never reached the login failure path.');
        self::assertStringNotContainsString($marker, $log);
    }

    public function testAWrongPasswordForAKnownAccountLogsNeitherEmailNorPassword(): void
    {
        $marker = $this->marker();
        $this->createUser("$marker-known@example.com");
        $offset = $this->logSize();

        $this->submitLoginForm("$marker-known@example.com", "wrong-$marker-pw");

        $log = $this->logSince($offset);
        self::assertStringContainsString('Authenticator failed', $log, 'The request never reached the login failure path.');
        self::assertStringNotContainsString($marker, $log);
    }

    public function testASuccessfulLoginDoesNotLogTheEmailAddress(): void
    {
        $marker = $this->marker();
        $this->createUser("$marker-ok@example.com");
        $offset = $this->logSize();

        $this->submitLoginForm("$marker-ok@example.com", self::PASSWORD);

        self::assertResponseRedirects();
        $log = $this->logSince($offset);
        self::assertStringContainsString('Authenticator successful', $log, 'The request never reached the login success path.');
        self::assertStringNotContainsString($marker, $log);
        self::assertStringNotContainsString(self::PASSWORD, $log);
    }

    public function testASuccessfulLoginStillRecordsWhoSignedIn(): void
    {
        $user = $this->createUser($this->marker().'-id@example.com');
        $offset = $this->logSize();

        $this->submitLoginForm($user->getEmail(), self::PASSWORD);

        $log = $this->logSince($offset);
        // The audit value stays: the user id, the same identifier every other audit line uses.
        self::assertMatchesRegularExpression('/Authenticator successful.*"user_id":\s*'.$user->getId().'\b/', $log);
    }

    private function marker(): string
    {
        return 'zz'.bin2hex(random_bytes(6));
    }

    private function logFile(): string
    {
        return $this->client->getKernel()->getLogDir().'/test.log';
    }

    private function logSize(): int
    {
        clearstatcache(true, $this->logFile());

        return is_file($this->logFile()) ? (int) filesize($this->logFile()) : 0;
    }

    /**
     * Only the bytes written since $offset. The log file keeps growing across test runs and can be
     * very large, so it is never read whole.
     */
    private function logSince(int $offset): string
    {
        clearstatcache(true, $this->logFile());
        if (!is_file($this->logFile())) {
            return '';
        }

        $content = file_get_contents($this->logFile(), false, null, $offset);

        return false === $content ? '' : $content;
    }
}
