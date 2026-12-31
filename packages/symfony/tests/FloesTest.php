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

namespace Blockberg\Media\Symfony\Tests;

use Blockberg\Media\Symfony\Tests\Support\Pictures;
use Blockberg\Media\Symfony\Tests\Support\TestCase;

final class FloesTest extends TestCase
{
    private function uploadNamed(array $floes, string $name = 'cat.png'): string
    {
        $client = $this->client(['floes' => $floes]);
        $this->login($client);

        $this->sendUpload($client, $name, Pictures::png(), ['folder' => ''], $this->token($client));

        self::assertResponseIsSuccessful();

        return $this->json($client)['name'];
    }

    public function testWithoutFloesNamesStayAsSent(): void
    {
        self::assertSame('Ảnh Đẹp.png', $this->uploadNamed([], 'Ảnh Đẹp.PNG'));
    }

    public function testAnAutoconfiguredServiceIsFound(): void
    {
        self::assertSame('cat-a.png', $this->uploadNamed([['-a', null, true]]));
    }

    public function testAFolderAndARenameGoThroughTheServiceToo(): void
    {
        $client = $this->client(['floes' => [['-a', null, true]]]);
        $this->login($client);
        $this->putFile('old.png', Pictures::png());

        $this->sendJson($client, 'folder/create', ['folder' => '', 'name' => 'docs'], $this->token($client));
        self::assertResponseIsSuccessful();
        $this->sendJson($client, 'rename', ['path' => 'old.png', 'name' => 'new.png'], $this->token($client));
        self::assertResponseIsSuccessful();

        self::assertDirectoryExists($this->media() . '/docs-a');
        self::assertFileExists($this->media() . '/new-a.png');
    }

    public function testAServiceThatIsNotAutoconfiguredAndHasNoTagIsNotUsed(): void
    {
        self::assertSame('cat.png', $this->uploadNamed([['-a', null, false]]));
    }

    public function testATaggedServiceIsFoundWithoutAutoconfiguration(): void
    {
        self::assertSame('cat-a.png', $this->uploadNamed([['-a', 0, false]]));
    }

    public function testServicesWithoutPriorityRunInTheOrderTheyWereDefined(): void
    {
        self::assertSame('cat-a-b.png', $this->uploadNamed([['-a', null, true], ['-b', null, true]]));
    }

    public function testAHigherPriorityRunsFirst(): void
    {
        self::assertSame('cat-high-low.png', $this->uploadNamed([['-low', -5, true], ['-high', 10, true]]));
    }

    public function testThePriorityOfTheTagBeatsTheOrderOfDefinition(): void
    {
        self::assertSame('cat-b-a-c.png', $this->uploadNamed([['-a', 0, true], ['-b', 5, true], ['-c', -1, true]]));
    }

    public function testAServiceWithoutPriorityRunsBetweenTheOnesWithPositiveAndNegative(): void
    {
        self::assertSame('cat-p-n-m.png', $this->uploadNamed([['-n', null, true], ['-m', -1, true], ['-p', 1, true]]));
    }

    public function testResizeImagesGetsItsSizeFromTheServicesOfTheApplication(): void
    {
        $client = $this->client(['resize' => [40, 30]]);
        $this->login($client);

        $this->sendUpload($client, 'cat.png', Pictures::png(800, 400), ['folder' => ''], $this->token($client));

        self::assertResponseIsSuccessful();
        self::assertSame([40, 20], [$this->json($client)['width'], $this->json($client)['height']]);
        self::assertSame([40, 20], array_slice((array) getimagesize($this->media() . '/cat.png'), 0, 2));
    }
}
