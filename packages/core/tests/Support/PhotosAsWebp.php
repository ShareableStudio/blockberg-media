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
use Blockberg\Media\Image\ImageEdit;

/** The example of docs/floes.md: photos are stored as WebP. */
final class PhotosAsWebp implements ChangesUploads
{
    public function changeUpload(Upload $upload, ?ImageDriver $images): ?ChangedUpload
    {
        if ($upload->mime !== 'image/jpeg' || $images?->supports('image/webp') !== true) {
            return null;
        }

        $target = tempnam(sys_get_temp_dir(), 'webp');
        try {
            $images->edit($upload->path, $upload->mime, $target, 'image/webp', new ImageEdit());

            return new ChangedUpload(file_get_contents($target), pathinfo($upload->name, PATHINFO_FILENAME) . '.webp');
        } finally {
            unlink($target);
        }
    }
}
