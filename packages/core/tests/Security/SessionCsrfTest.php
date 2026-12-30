<?php

/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @link      https://blockberg.dev
 * @license   MIT (see LICENSE)
 */

declare(strict_types=1);

namespace Blockberg\Media\Tests\Security;

use Blockberg\Media\Exception\ConfigException;
use Blockberg\Media\Security\SessionCsrf;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class SessionCsrfTest extends TestCase
{
    private function startSession(): void
    {
        ini_set('session.use_cookies', '0');
        ini_set('session.cache_limiter', '');
        session_id('bbmtest' . bin2hex(random_bytes(8)));
        session_start();
    }

    public function testNeedsAnActiveSession(): void
    {
        $csrf = new SessionCsrf();

        try {
            $csrf->token();
            self::fail('A token was made without a session.');
        } catch (ConfigException) {
            $this->addToAssertionCount(1);
        }
        $this->expectException(ConfigException::class);

        $csrf->check('anything');
    }

    #[RunInSeparateProcess]
    public function testTheTokenStaysTheSameInASession(): void
    {
        $this->startSession();
        $csrf = new SessionCsrf();

        $first = $csrf->token();

        self::assertSame(64, strlen($first));
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $first);
        self::assertSame($first, $csrf->token());
        self::assertSame($first, (new SessionCsrf())->token());
    }

    #[RunInSeparateProcess]
    public function testAcceptsTheRightTokenAndRefusesOthers(): void
    {
        $this->startSession();
        $csrf = new SessionCsrf();
        $token = $csrf->token();

        self::assertTrue($csrf->check($token));
        self::assertFalse($csrf->check(''));
        self::assertFalse($csrf->check('wrong'));
        self::assertFalse($csrf->check(strtoupper($token)));
        self::assertFalse($csrf->check($token . 'x'));
        self::assertFalse($csrf->check(substr($token, 1)));
    }

    #[RunInSeparateProcess]
    public function testRefusesEverythingBeforeATokenWasEverIssued(): void
    {
        $this->startSession();

        self::assertFalse((new SessionCsrf())->check(''));
        self::assertFalse((new SessionCsrf())->check('anything'));
    }

    #[RunInSeparateProcess]
    public function testReplacesATokenThatIsNotText(): void
    {
        $this->startSession();
        $_SESSION['blockberg_media_csrf'] = ['not text'];
        $csrf = new SessionCsrf();

        self::assertFalse($csrf->check('x'));
        self::assertSame(64, strlen($csrf->token()));
    }
}
