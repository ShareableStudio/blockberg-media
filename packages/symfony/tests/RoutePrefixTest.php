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

use Blockberg\Media\Symfony\Tests\Support\TestCase;

final class RoutePrefixTest extends TestCase
{
    public function testTheAssetAddressesWorkWhenTheRouteIsImportedWithAPrefix(): void
    {
        $client = $this->client(['prefix' => '/admin']);
        $this->login($client);

        $client->request('GET', '/admin/blockberg-media', ['r' => 'app']);

        self::assertResponseIsSuccessful();
        self::assertSame(2, preg_match_all('/(?:href|src)="(\?r=asset&amp;[^"]+)"/', (string) $client->getResponse()->getContent(), $found));
        foreach ($found[1] as $address) {
            parse_str(html_entity_decode(substr($address, 1)), $query);
            $client->request('GET', '/admin/blockberg-media', $query);
            self::assertResponseIsSuccessful();
        }
        self::assertSame(file_get_contents(__DIR__ . '/../../core/dist/app.js'), $this->body($client));
    }
}
