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

namespace Blockberg\Media\Tests\Support;

use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use Nyholm\Psr7\UploadedFile;

/** Requests as the web server would hand them to MediaLibrary::handle(). */
final class Requests
{
    public static function get(string $route, array $query = []): ServerRequest
    {
        return (new ServerRequest('GET', '/media.php'))->withQueryParams(['r' => $route] + $query);
    }

    /** A form post. A null token sends none. */
    public static function post(string $route, array $fields = [], ?string $token = ArrayCsrf::TOKEN): ServerRequest
    {
        $request = (new ServerRequest('POST', '/media.php', self::headers($token)))
            ->withQueryParams(['r' => $route])
            ->withParsedBody($fields);

        return $request;
    }

    public static function json(string $route, mixed $body, ?string $token = ArrayCsrf::TOKEN): ServerRequest
    {
        return self::rawJson($route, json_encode($body, JSON_THROW_ON_ERROR), $token);
    }

    public static function rawJson(string $route, string $body, ?string $token = ArrayCsrf::TOKEN): ServerRequest
    {
        return (new ServerRequest('POST', '/media.php', self::headers($token) + ['Content-Type' => 'application/json'], $body))
            ->withQueryParams(['r' => $route]);
    }

    public static function upload(string $folder, string $name, string $bytes, ?string $token = ArrayCsrf::TOKEN): ServerRequest
    {
        $file = new UploadedFile(Stream::create($bytes), strlen($bytes), UPLOAD_ERR_OK, $name);

        return self::post('upload', ['folder' => $folder], $token)->withUploadedFiles(['file' => $file]);
    }

    /**
     * A request that is complete and valid for the route, against the tree of MediaTestCase::seedStandard().
     * Without it a route fails on its input, which says nothing about permission.
     */
    public static function valid(string $route, ?string $token = ArrayCsrf::TOKEN): ServerRequest
    {
        return match ($route) {
            'config' => self::get($route),
            'items' => self::get($route, ['folder' => '']),
            'folders' => self::get($route, ['folder' => '']),
            'thumbnail' => self::get($route, ['path' => 'cat.png', 'size' => '160']),
            'download' => self::get($route, ['path' => 'cat.png']),
            'upload' => self::upload('', 'new.png', Images::png(6, 6), $token),
            'upload-url' => self::post($route, ['folder' => '', 'url' => 'http://example.com/a.png'], $token),
            'folder/create' => self::post($route, ['folder' => '', 'name' => 'fresh'], $token),
            'rename' => self::post($route, ['path' => 'cat.png', 'name' => 'dog.png'], $token),
            'move' => self::post($route, ['paths' => ['cat.png'], 'target' => 'sub'], $token),
            'copy' => self::post($route, ['paths' => ['cat.png'], 'target' => 'sub'], $token),
            'delete' => self::post($route, ['paths' => ['cat.png']], $token),
            'details' => self::post($route, ['path' => 'cat.png', 'alt' => 'A cat', 'caption' => ''], $token),
            'image/edit' => self::post($route, ['path' => 'cat.png', 'rotate' => '90'], $token),
            default => throw new \LogicException('Requests::valid() needs a request for the route ' . $route),
        };
    }

    private static function headers(?string $token): array
    {
        return $token === null ? [] : ['X-CSRF-Token' => $token];
    }
}
