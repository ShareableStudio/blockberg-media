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

namespace Blockberg\Media\Tests\Http;

use Blockberg\Media\Event\ImageEdited;
use Blockberg\Media\Event\ItemDeleted;
use Blockberg\Media\Event\ItemMoved;
use Blockberg\Media\Floe\Answer;
use Blockberg\Media\Floe\Line;
use Blockberg\Media\Tests\Support\AsksBefore;
use Blockberg\Media\Tests\Support\EventRecorder;
use Blockberg\Media\Tests\Support\Images;
use Blockberg\Media\Tests\Support\MediaTestCase;
use Blockberg\Media\Tests\Support\NamesWith;
use Blockberg\Media\Tests\Support\Requests;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;

/** The floes that are asked before something is deleted, renamed, moved or edited. */
final class BeforeHooksTest extends MediaTestCase
{
    private EventRecorder $events;

    protected function setUp(): void
    {
        parent::setUp();
        $this->events = new EventRecorder();
        $this->seedStandard();
        $this->put('dog.png', Images::png(6, 6));
        $this->put('album/one.png', Images::png());
        // Details on the disk, so that a change of them would be seen.
        $this->send(Requests::post('details', ['path' => 'cat.png', 'alt' => 'A cat', 'caption' => 'Sleeping']));
    }

    private function useFloes(AsksBefore|NamesWith ...$floes): void
    {
        $this->useLibrary(['floes' => $floes, 'events' => $this->events]);
    }

    /** What Requests::valid() asks for on this route, with other fields or more of them. */
    private function change(string $route, array $fields = []): ResponseInterface
    {
        $request = Requests::valid($route);

        return $this->send($request->withParsedBody($fields + (array) $request->getParsedBody()));
    }

    /** Each change with what the floe is told, the event that follows, and the fields that differ from the valid request. */
    public static function changes(): iterable
    {
        yield 'delete' => ['delete', ['delete', ['cat.png']], ItemDeleted::class, []];
        yield 'rename' => ['rename', ['rename', 'cat.png', 'bird.png'], ItemMoved::class, ['name' => 'bird.png']];
        yield 'move' => ['move', ['move', ['cat.png'], 'sub'], ItemMoved::class, []];
        yield 'edit' => ['image/edit', ['edit', 'cat.png'], ImageEdited::class, []];
    }

    // ---- null, a question, a refusal

    #[DataProvider('changes')]
    public function testGoesOnWhenTheFloeHasNothingToSay(string $route, array $asked, string $event, array $fields): void
    {
        $floe = new AsksBefore();
        $this->useFloes($floe);
        $before = $this->snapshot();

        $response = $this->change($route, $fields);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame([$asked], $floe->asked);
        self::assertNotSame($before, $this->snapshot());
        self::assertCount(1, $this->events->of($event));
    }

    #[DataProvider('changes')]
    public function testAQuestionIsAnsweredWith409AndNothingChanges(string $route, array $asked, string $event, array $fields): void
    {
        $floe = new AsksBefore(Answer::ask('Trang này đang dùng <b>nó</b>:', [new Line('Trang chủ', '/pages/1'), 'Giới thiệu'], 'Vẫn làm'));
        $this->useFloes($floe);
        $before = $this->snapshot();

        $response = $this->change($route, $fields);

        self::assertSame(409, $response->getStatusCode());
        self::assertSame([
            'error' => 'This has to be confirmed first.',
            'code' => 'needs_confirmation',
            'questions' => [[
                'text' => 'Trang này đang dùng <b>nó</b>:',
                'lines' => [['text' => 'Trang chủ', 'url' => '/pages/1'], ['text' => 'Giới thiệu', 'url' => null]],
                'button' => 'Vẫn làm',
            ]],
        ], $this->decode($response));
        self::assertSame([$asked], $floe->asked);
        self::assertSame($before, $this->snapshot());
        self::assertSame([], $this->events->events);
    }

    #[DataProvider('changes')]
    public function testGoesOnAfterTheUserConfirmedAndAsksTheFloeAgain(string $route, array $asked, string $event, array $fields): void
    {
        $floe = new AsksBefore(Answer::ask('Sure?'));
        $this->useFloes($floe);
        $before = $this->snapshot();
        $this->assertError($this->change($route, $fields), 409, 'needs_confirmation');

        $response = $this->change($route, $fields + ['confirmed' => '1']);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame([$asked, $asked], $floe->asked);
        self::assertNotSame($before, $this->snapshot());
        self::assertCount(1, $this->events->of($event));
    }

    #[DataProvider('changes')]
    public function testARefusalGivesTheTextOfTheFloeAndNothingChanges(string $route, array $asked, string $event, array $fields): void
    {
        $this->useFloes(new AsksBefore(Answer::refuse('Trang chủ cần tệp này.')));
        $before = $this->snapshot();

        $response = $this->change($route, $fields);

        self::assertSame(409, $response->getStatusCode());
        self::assertSame(['error' => 'Trang chủ cần tệp này.', 'code' => 'refused'], $this->decode($response));
        self::assertSame($before, $this->snapshot());
        self::assertSame([], $this->events->events);
    }

    #[DataProvider('changes')]
    public function testARefusalStandsAlsoWhenConfirmed(string $route, array $asked, string $event, array $fields): void
    {
        $this->useFloes(new AsksBefore(Answer::refuse('No.')));
        $before = $this->snapshot();

        $response = $this->change($route, $fields + ['confirmed' => '1']);

        $this->assertError($response, 409, 'refused');
        self::assertSame($before, $this->snapshot());
        self::assertSame([], $this->events->events);
    }

    // ---- confirmed

    public static function notConfirmed(): iterable
    {
        foreach (self::changes() as $name => [$route, , , $fields]) {
            foreach (['zero' => '0', 'false' => 'false', 'nothing' => ''] as $label => $value) {
                yield $name . ' with ' . $label => [$route, $fields + ['confirmed' => $value]];
            }
        }
    }

    #[DataProvider('notConfirmed')]
    public function testAsksWhenConfirmedIsFalse(string $route, array $fields): void
    {
        $this->useFloes(new AsksBefore(Answer::ask('Sure?')));
        $before = $this->snapshot();

        $this->assertError($this->change($route, $fields), 409, 'needs_confirmation');
        self::assertSame($before, $this->snapshot());
    }

    public static function invalidConfirmed(): iterable
    {
        foreach (self::changes() as $name => [$route, , , $fields]) {
            foreach (['a word' => 'maybe', 'a number' => '2', 'a list' => ['1'], 'an empty list' => []] as $label => $value) {
                yield $name . ' with ' . $label => [$route, $fields + ['confirmed' => $value]];
            }
        }
    }

    #[DataProvider('invalidConfirmed')]
    public function testAnInvalidConfirmedIs422AndNothingIsAskedOrChanged(string $route, array $fields): void
    {
        $floe = new AsksBefore(Answer::ask('Sure?'));
        $this->useFloes($floe);
        $before = $this->snapshot();

        $this->assertError($this->change($route, $fields), 422, 'invalid_input');
        self::assertSame([], $floe->asked);
        self::assertSame($before, $this->snapshot());
    }

    public function testTakesConfirmedFromJson(): void
    {
        $this->useFloes(new AsksBefore(Answer::ask('Sure?')));

        $asked = $this->send(Requests::json('delete', ['paths' => ['cat.png'], 'confirmed' => false]));
        $confirmed = $this->send(Requests::json('delete', ['paths' => ['cat.png'], 'confirmed' => true]));

        $this->assertError($asked, 409, 'needs_confirmation');
        self::assertSame(200, $confirmed->getStatusCode());
        self::assertFileDoesNotExist($this->root . '/cat.png');
    }

    // ---- several floes

    public function testAsksEveryFloeAndShowsTheQuestionsInTheirOrder(): void
    {
        $floes = [new AsksBefore(Answer::ask('First?', [], 'One')), new AsksBefore(), new AsksBefore(Answer::ask('Second?', ['x']))];
        $this->useFloes(...$floes);

        $questions = $this->decode($this->change('delete'))['questions'];

        self::assertSame([
            ['text' => 'First?', 'lines' => [], 'button' => 'One'],
            ['text' => 'Second?', 'lines' => [['text' => 'x', 'url' => null]], 'button' => null],
        ], $questions);
        foreach ($floes as $floe) {
            self::assertCount(1, $floe->asked);
        }
    }

    public function testTheFirstRefusalWinsOverQuestionsAndLaterRefusals(): void
    {
        $floes = [
            new AsksBefore(Answer::ask('Sure?')),
            new AsksBefore(Answer::refuse('The first no.')),
            new AsksBefore(Answer::refuse('The second no.')),
            new AsksBefore(Answer::ask('Really?')),
        ];
        $this->useFloes(...$floes);
        $before = $this->snapshot();

        $response = $this->change('delete');

        self::assertSame(['error' => 'The first no.', 'code' => 'refused'], $this->decode($response));
        self::assertSame($before, $this->snapshot());
        foreach ($floes as $floe) {
            self::assertCount(1, $floe->asked, 'All are asked, also after a refusal.');
        }
    }

    public function testConfirmingAnswersTheQuestionsOfAllFloes(): void
    {
        $this->useFloes(new AsksBefore(Answer::ask('First?')), new AsksBefore(Answer::ask('Second?')));

        self::assertSame(200, $this->change('delete', ['confirmed' => '1'])->getStatusCode());
        self::assertFileDoesNotExist($this->root . '/cat.png');
    }

    // ---- what the floe is told

    public function testDeletingManyItemsIsOneCallWithAllThatWasChosen(): void
    {
        $floe = new AsksBefore();
        $this->useFloes($floe);

        $this->send(Requests::post('delete', ['paths' => ['cat.png', 'album', 'album/one.png', 'dog.png']]));

        self::assertSame([['delete', ['cat.png', 'album', 'dog.png']]], $floe->asked, 'What is in a chosen folder is not listed.');
        self::assertSame([false, true, false], array_column($floe->items, 'isFolder'));
        self::assertCount(3, $this->events->of(ItemDeleted::class));
    }

    public function testMovingManyItemsIsOneCallWithAllThatWasChosen(): void
    {
        $floe = new AsksBefore();
        $this->useFloes($floe);

        $this->send(Requests::post('move', ['paths' => ['cat.png', 'album', 'dog.png'], 'target' => 'sub']));

        self::assertSame([['move', ['cat.png', 'album', 'dog.png'], 'sub']], $floe->asked);
        self::assertSame([false, true, false], array_column($floe->items, 'isFolder'));
        self::assertFileExists($this->root . '/sub/album/one.png');
    }

    public function testAQuestionAboutManyItemsKeepsAllOfThem(): void
    {
        $this->useFloes(new AsksBefore(Answer::ask('Sure?')));
        $before = $this->snapshot();

        $this->assertError($this->send(Requests::post('delete', ['paths' => ['cat.png', 'album', 'dog.png']])), 409, 'needs_confirmation');
        $this->assertError($this->send(Requests::post('move', ['paths' => ['cat.png', 'album'], 'target' => 'sub'])), 409, 'needs_confirmation');

        self::assertSame($before, $this->snapshot());
    }

    public function testTellsTheSizeAndTheTimeOfTheItem(): void
    {
        $floe = new AsksBefore(Answer::refuse('No.'));
        $this->useFloes($floe);
        touch($this->root . '/cat.png', 1_700_000_000);

        $this->change('delete');

        self::assertSame([filesize($this->root . '/cat.png'), 1_700_000_000], [$floe->items[0]->size, $floe->items[0]->modified]);
    }

    public function testMovingToTheMainFolderTellsAnEmptyPath(): void
    {
        $floe = new AsksBefore();
        $this->useFloes($floe);

        $this->send(Requests::post('move', ['paths' => ['album/one.png'], 'target' => '']));

        self::assertSame([['move', ['album/one.png'], '']], $floe->asked);
    }

    public function testRenamingTellsTheNameThatTheOtherFloesWrote(): void
    {
        $floe = new AsksBefore();
        $this->useFloes($floe, new NamesWith(static fn (string $name): string => 'dated-' . $name));

        $this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => 'new.png']));

        self::assertSame([['rename', 'cat.png', 'dated-new.png']], $floe->asked);
    }

    public function testRenamingAFolderIsAskedToo(): void
    {
        $floe = new AsksBefore(Answer::ask('Sure?'));
        $this->useFloes($floe);

        $this->assertError($this->send(Requests::post('rename', ['path' => 'album', 'name' => 'photos'])), 409, 'needs_confirmation');

        self::assertSame([['rename', 'album', 'photos']], $floe->asked);
        self::assertTrue($floe->items[0]->isFolder);
        self::assertFileExists($this->root . '/album/one.png');
    }

    public static function otherCases(): iterable
    {
        yield 'file' => ['cat.png', 'Cat.png'];
        yield 'folder' => ['album', 'Album'];
    }

    #[DataProvider('otherCases')]
    public function testChangingOnlyTheCaseOfANameIsAskedAndThenWorks(string $path, string $name): void
    {
        $floe = new AsksBefore(Answer::ask('Sure?'));
        $this->useFloes($floe);
        $fields = ['path' => $path, 'name' => $name];

        $this->assertError($this->send(Requests::post('rename', $fields)), 409, 'needs_confirmation');
        self::assertContains($path, scandir($this->root));
        $response = $this->send(Requests::post('rename', $fields + ['confirmed' => '1']));

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame([['rename', $path, $name], ['rename', $path, $name]], $floe->asked);
        self::assertContains($name, scandir($this->root));
        self::assertNotContains($path, scandir($this->root));
    }

    // ---- when nobody is asked

    public static function notAsked(): iterable
    {
        yield 'deleting what is missing' => ['delete', ['paths' => ['missing.png']], 404, 'not_found'];
        yield 'deleting when one of them is missing' => ['delete', ['paths' => ['cat.png', 'missing.png']], 404, 'not_found'];
        yield 'deleting a file of another type' => ['delete', ['paths' => ['notes.xyz']], 404, 'not_found'];
        yield 'renaming what is missing' => ['rename', ['path' => 'missing.png', 'name' => 'new.png'], 404, 'not_found'];
        yield 'renaming to a script' => ['rename', ['path' => 'cat.png', 'name' => 'cat.php'], 415, 'file_type'];
        yield 'renaming to another type' => ['rename', ['path' => 'cat.png', 'name' => 'cat.jpg'], 415, 'file_type'];
        yield 'renaming to a name that is taken' => ['rename', ['path' => 'cat.png', 'name' => 'dog.png'], 409, 'conflict'];
        yield 'renaming to a name that is taken, confirmed' => ['rename', ['path' => 'cat.png', 'name' => 'dog.png', 'confirmed' => '1'], 409, 'conflict'];
        yield 'renaming a folder to a name that is taken' => ['rename', ['path' => 'album', 'name' => 'taken'], 409, 'conflict'];
        yield 'renaming a folder to a script' => ['rename', ['path' => 'album', 'name' => 'album.php'], 415, 'file_type'];
        yield 'moving what is missing' => ['move', ['paths' => ['missing.png'], 'target' => 'sub'], 404, 'not_found'];
        yield 'moving a file of another type' => ['move', ['paths' => ['notes.xyz'], 'target' => 'sub'], 404, 'not_found'];
        yield 'moving onto a file' => ['move', ['paths' => ['cat.png'], 'target' => 'taken'], 409, 'conflict'];
        yield 'moving when the last one is taken' => ['move', ['paths' => ['dog.png', 'cat.png'], 'target' => 'taken'], 409, 'conflict'];
        yield 'moving two with the same name' => ['move', ['paths' => ['cat.png', 'taken/cat.png'], 'target' => 'sub'], 409, 'conflict'];
        yield 'moving a folder into itself' => ['move', ['paths' => ['album'], 'target' => 'album'], 422, 'invalid_path'];
        yield 'editing what is missing' => ['image/edit', ['path' => 'missing.png', 'rotate' => '90'], 404, 'not_found'];
        yield 'editing what is no picture' => ['image/edit', ['path' => 'broken.png', 'rotate' => '90'], 422, 'image'];
        yield 'editing without a change' => ['image/edit', ['path' => 'cat.png'], 422, 'invalid_input'];
    }

    #[DataProvider('notAsked')]
    public function testAsksNobodyAboutWhatCannotBeDone(string $route, array $fields, int $status, string $code): void
    {
        $this->put('notes.xyz', 'x');
        $this->put('taken/cat.png', Images::png());
        $this->put('broken.png', 'not a picture');
        $floe = new AsksBefore(Answer::refuse('No.'));
        $this->useFloes($floe);
        $before = $this->snapshot();

        $this->assertError($this->send(Requests::post($route, $fields)), $status, $code);
        self::assertSame([], $floe->asked);
        self::assertSame($before, $this->snapshot());
    }

    public function testARenameThatKeepsTheNameAsksNobody(): void
    {
        $floe = new AsksBefore(Answer::refuse('No.'));
        $this->useFloes($floe);

        self::assertSame(200, $this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => 'cat.png']))->getStatusCode());
        self::assertSame(200, $this->send(Requests::post('rename', ['path' => 'album', 'name' => 'album']))->getStatusCode());
        self::assertSame([], $floe->asked);
    }

    public function testARenameThatKeepsTheNameAfterTheOtherFloesAsksNobody(): void
    {
        $floe = new AsksBefore(Answer::refuse('No.'));
        $this->useFloes($floe, new NamesWith(static fn (string $name): string => strtolower($name)));

        self::assertSame(200, $this->send(Requests::post('rename', ['path' => 'cat.png', 'name' => 'CAT.png']))->getStatusCode());
        self::assertSame([], $floe->asked);
    }

    public function testAnEditThatIsSavedAsACopyAsksNobody(): void
    {
        $floe = new AsksBefore(Answer::refuse('No.'));
        $this->useFloes($floe);

        $response = $this->change('image/edit', ['asCopy' => '1']);

        self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        self::assertSame('cat-2.png', $this->decode($response)['id']);
        self::assertSame([], $floe->asked);
    }

    public static function changesWithoutAHook(): iterable
    {
        yield 'copy' => ['copy'];
        yield 'folder/create' => ['folder/create'];
        yield 'details' => ['details'];
    }

    #[DataProvider('changesWithoutAHook')]
    public function testOtherChangesAskNobody(string $route): void
    {
        $floe = new AsksBefore(Answer::refuse('No.'));
        $this->useFloes($floe);

        self::assertSame(200, $this->change($route)->getStatusCode());
        self::assertSame([], $floe->asked);
    }
}
