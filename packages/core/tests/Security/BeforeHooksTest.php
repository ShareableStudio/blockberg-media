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

use Blockberg\Media\Access\Permission;
use Blockberg\Media\Exception\AccessDeniedException;
use Blockberg\Media\Exception\FloeException;
use Blockberg\Media\Exception\InvalidInputException;
use Blockberg\Media\Exception\RefusedException;
use Blockberg\Media\Floe\Answer;
use Blockberg\Media\Floe\Line;
use Blockberg\Media\MediaLibrary;
use Blockberg\Media\Tests\Support\ArrayCsrf;
use Blockberg\Media\Tests\Support\AsksBefore;
use Blockberg\Media\Tests\Support\EventRecorder;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ServerRequestInterface;

/** A floe tells about pages of the application: nobody hears that before the token and the permission were checked. */
final class BeforeHooksTest extends MediaTestCase
{
    private const SECRET = 'The secret page uses it.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedStandard();
        $this->put('docs/data.sql', 'x');
    }

    private static function confirmed(ServerRequestInterface $request): ServerRequestInterface
    {
        return $request->withParsedBody(['confirmed' => '1'] + (array) $request->getParsedBody());
    }

    /** Each route with a hook, and each permission it needs. */
    public static function needs(): iterable
    {
        yield 'delete' => ['delete', Permission::Delete];
        yield 'rename' => ['rename', Permission::Rename];
        yield 'rename without view' => ['rename', Permission::View];
        yield 'move' => ['move', Permission::Move];
        yield 'move without view' => ['move', Permission::View];
        yield 'edit' => ['image/edit', Permission::EditImage];
        yield 'upload' => ['upload', Permission::Upload];
        yield 'upload from an address' => ['upload-url', Permission::Upload];
    }

    #[DataProvider('needs')]
    public function testAsksNoFloeWithoutThePermission(string $route, Permission $permission): void
    {
        $floe = new AsksBefore(Answer::refuse(self::SECRET));
        $this->useLibrary(['floes' => [$floe], 'allowUrl' => true, 'access' => static fn (Permission $asked): bool => $asked !== $permission]);
        $before = $this->snapshot();

        foreach ([Requests::valid($route), self::confirmed(Requests::valid($route))] as $request) {
            $response = $this->send($request);

            $this->assertError($response, 403, 'access_denied');
            self::assertStringNotContainsString(self::SECRET, (string) $response->getBody());
        }
        self::assertSame([], $floe->asked);
        self::assertSame($before, $this->snapshot());
    }

    public static function routes(): iterable
    {
        foreach (['delete', 'rename', 'move', 'image/edit', 'upload', 'upload-url'] as $route) {
            yield $route => [$route];
        }
    }

    #[DataProvider('routes')]
    public function testAsksNoFloeWithoutTheRightToken(string $route): void
    {
        $floe = new AsksBefore(Answer::refuse(self::SECRET));
        $this->useLibrary(['floes' => [$floe], 'allowUrl' => true]);
        $before = $this->snapshot();

        foreach ([null, 'a-wrong-token'] as $token) {
            $response = $this->send(self::confirmed(Requests::valid($route, $token)));

            $this->assertError($response, 403, 'csrf');
            self::assertStringNotContainsString(self::SECRET, (string) $response->getBody());
        }
        self::assertSame([], $floe->asked);
        self::assertSame($before, $this->snapshot());
    }

    public function testAsksNoFloeWhenOneOfTheChosenItemsIsNotAllowed(): void
    {
        $this->put('locked/a.png', 'x');
        $floe = new AsksBefore(Answer::refuse(self::SECRET));
        $this->useLibrary(['floes' => [$floe], 'access' => self::denying(Permission::Delete, 'locked')]);

        $this->assertError($this->send(Requests::post('delete', ['paths' => ['cat.png', 'locked/a.png']])), 403, 'access_denied');

        self::assertSame([], $floe->asked);
    }

    public function testDoesNotTellThatAFolderHasHiddenFilesWithoutThePermission(): void
    {
        $this->useLibrary(['access' => self::denying(Permission::Delete, 'docs')]);

        $response = $this->send(Requests::post('delete', ['paths' => ['docs']]));

        $this->assertError($response, 403, 'access_denied');
        self::assertSame(['error', 'code'], array_keys($this->decode($response)));
        self::assertFileExists($this->root . '/docs/data.sql');
    }

    // ---- a link that carries confirmed in the address must not answer for the user

    public static function changes(): iterable
    {
        foreach (['delete', 'rename', 'move', 'image/edit'] as $route) {
            yield $route => [$route];
        }
    }

    #[DataProvider('changes')]
    public function testConfirmedInTheAddressIsIgnored(string $route): void
    {
        $this->useLibrary(['floes' => [new AsksBefore(Answer::ask('Sure?'))]]);
        $before = $this->snapshot();
        $form = Requests::valid($route);
        $json = Requests::json($route, $form->getParsedBody());

        foreach (['a form' => $form, 'JSON' => $json] as $label => $request) {
            foreach (['1', 'true', 'maybe'] as $value) {
                $response = $this->send($request->withQueryParams(['r' => $route, 'confirmed' => $value]));

                self::assertSame('needs_confirmation', $this->decode($response)['code'], $label . ' with ' . $value);
            }
        }
        self::assertSame($before, $this->snapshot());
    }

    public function testConfirmedInTheAddressDoesNotDeleteHiddenFiles(): void
    {
        $this->useLibrary();

        $response = $this->send(Requests::post('delete', ['paths' => ['docs']])->withQueryParams(['r' => 'delete', 'confirmed' => '1']));

        $this->assertError($response, 409, 'needs_confirmation');
        self::assertFileExists($this->root . '/docs/data.sql');
    }

    public function testFalseInTheBodyIsNotOverruledByTheAddress(): void
    {
        $this->useLibrary(['floes' => [new AsksBefore(Answer::ask('Sure?'))]]);
        $request = Requests::json('delete', ['paths' => ['cat.png'], 'confirmed' => false]);

        $this->assertError($this->send($request->withQueryParams(['r' => 'delete', 'confirmed' => '1'])), 409, 'needs_confirmation');

        self::assertFileExists($this->root . '/cat.png');
    }

    // ---- a floe that fails: when a check can't be made, refuse

    public static function hooks(): iterable
    {
        foreach (['delete', 'rename', 'move', 'image/edit', 'upload'] as $route) {
            yield $route => [$route];
        }
    }

    #[DataProvider('hooks')]
    public function testAFloeThatThrowsStopsTheChangeAlsoWhenConfirmed(string $route): void
    {
        $events = new EventRecorder();
        $failure = new \RuntimeException('The database is gone.');
        $this->useLibrary(['events' => $events, 'floes' => [new AsksBefore(), new AsksBefore(static fn () => throw $failure)]]);
        $before = $this->snapshot();

        foreach ([Requests::valid($route), self::confirmed(Requests::valid($route))] as $request) {
            $caught = null;
            try {
                $this->send($request);
            } catch (\RuntimeException $error) {
                $caught = $error;
            }
            self::assertSame($failure, $caught, 'A framework gets the error as it is.');
        }
        self::assertSame($before, $this->snapshot());
        self::assertSame([], $events->events);
    }

    /** What the library answers with a 4xx when it throws it itself. From a floe it is a mistake, and its text is not for the user. */
    public static function errorsOfTheLibrary(): iterable
    {
        foreach (self::hooks() as $route => $_) {
            yield $route . ', invalid input' => [$route, new InvalidInputException(self::SECRET)];
            yield $route . ', access denied' => [$route, new AccessDeniedException(self::SECRET)];
            yield $route . ', refused' => [$route, new RefusedException(self::SECRET)];
        }
    }

    #[DataProvider('errorsOfTheLibrary')]
    public function testAnErrorOfTheLibraryThrownByAFloeIsAFloeException(string $route, \Throwable $thrown): void
    {
        $this->useLibrary(['floes' => [new AsksBefore(static fn () => throw $thrown)]]);
        $before = $this->snapshot();

        try {
            $response = $this->send(Requests::valid($route));
            self::fail('It was answered with ' . $response->getStatusCode() . ': ' . $response->getBody());
        } catch (FloeException $error) {
            self::assertSame($thrown, $error->getPrevious(), 'The log says what it was.');
        }
        self::assertSame($before, $this->snapshot());
    }

    public static function failures(): iterable
    {
        yield 'an error of the application' => [static fn (): ?Answer => throw new \RuntimeException(self::SECRET)];
        yield 'a type error' => [static fn (): ?Answer => throw new \TypeError(self::SECRET)];
        yield 'an error of the library' => [static fn (): ?Answer => throw new InvalidInputException(self::SECRET)];
        yield 'a bad address of a line' => [static fn (): ?Answer => Answer::ask(self::SECRET, [new Line('x', 'javascript:alert(1)')])];
    }

    #[DataProvider('failures')]
    public function testRunAnswers500WithoutTheMessageAndLogsIt(\Closure $failure): void
    {
        $library = new MediaLibrary($this->config(['floes' => [new AsksBefore($failure)]]));
        $before = $this->snapshot();

        [$output, $status, $log] = $this->runWith($library, 'delete', ['paths' => ['cat.png'], 'confirmed' => '1']);

        self::assertSame(500, $status);
        self::assertSame(
            ['error' => 'Something went wrong. The error log of the server says what.', 'code' => 'server'],
            json_decode($output, true),
        );
        self::assertStringContainsString('Blockberg Media: ', $log);
        self::assertStringContainsString('AsksBefore', $log, 'The log says which floe.');
        self::assertSame($before, $this->snapshot());
    }

    /**
     * What run() sends for a POST of plain PHP.
     *
     * @return array{string, int|bool, string} the body, the status and the error log
     */
    private function runWith(MediaLibrary $library, string $route, array $fields): array
    {
        // Not in the folder that the snapshot looks at.
        $log = (string) tempnam(sys_get_temp_dir(), 'bbm-log-');
        $logBefore = ini_set('error_log', $log);
        $saved = [$_SERVER, $_GET, $_POST, $_FILES, $_COOKIE];
        $_SERVER = [
            'REQUEST_METHOD' => 'POST',
            'REQUEST_URI' => '/media.php?r=' . rawurlencode($route),
            'SERVER_NAME' => 'localhost',
            'SERVER_PORT' => 80,
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
        ];
        $_GET = ['r' => $route];
        $_POST = $fields + ['_token' => ArrayCsrf::TOKEN];
        $_FILES = $_COOKIE = [];

        ob_start();
        try {
            @$library->run();
        } finally {
            $output = (string) ob_get_clean();
            [$_SERVER, $_GET, $_POST, $_FILES, $_COOKIE] = $saved;
            ini_set('error_log', $logBefore === false ? '' : $logBefore);
            $logged = (string) file_get_contents($log);
            unlink($log);
        }

        return [$output, http_response_code(), $logged];
    }
}
