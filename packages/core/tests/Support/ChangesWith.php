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

use Blockberg\Media\Floe\ChangedUpload;
use Blockberg\Media\Floe\ChangesUploads;
use Blockberg\Media\Floe\Upload;
use Blockberg\Media\Image\ImageDriver;

/** A floe that changes uploads with a function, and remembers what it was given. */
final class ChangesWith implements ChangesUploads
{
    /** @var list<array{name: string, mime: string, content: string}> */
    public array $given = [];

    /**
     * @param \Closure(Upload, ?ImageDriver): ?ChangedUpload $change
     */
    public function __construct(private readonly \Closure $change)
    {
    }

    /** One that always gives back the same. */
    public static function always(string $content, ?string $name = null): self
    {
        return new self(static fn (): ChangedUpload => new ChangedUpload($content, $name));
    }

    /** One that writes into the temporary file, which it must not, and says that nothing changed. */
    public static function secretly(string $content): self
    {
        return new self(static function (Upload $upload) use ($content): ?ChangedUpload {
            file_put_contents($upload->path, $content);

            return null;
        });
    }

    public function changeUpload(Upload $upload, ?ImageDriver $images): ?ChangedUpload
    {
        $this->given[] = ['name' => $upload->name, 'mime' => $upload->mime, 'content' => (string) file_get_contents($upload->path)];

        return ($this->change)($upload, $images);
    }
}
