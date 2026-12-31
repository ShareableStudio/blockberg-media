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

namespace Blockberg\Media\Symfony\Tests\Support;

use Blockberg\Media\Floe\Answer;
use Blockberg\Media\Floe\BeforeDelete;
use Blockberg\Media\Floe\BeforeUpload;
use Blockberg\Media\Floe\Line;
use Blockberg\Media\Storage\StoragePath;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/** A floe that asks and refuses, and knows who is signed in, as a service of an application can. */
final class KeepsUsedFiles implements BeforeDelete, BeforeUpload
{
    public function __construct(private readonly TokenStorageInterface $tokens)
    {
    }

    public function beforeDelete(array $items): ?Answer
    {
        foreach ($items as $item) {
            if (str_starts_with($item->path->name(), 'used')) {
                return Answer::ask($this->tokens->getToken()?->getUserIdentifier() . ', trang này đang dùng nó:', [new Line('Trang chủ', '/pages/1')], 'Vẫn xoá');
            }
            if (str_starts_with($item->path->name(), 'logo')) {
                return Answer::refuse('Không xoá được logo.');
            }
        }

        return null;
    }

    public function beforeUpload(StoragePath $file, string $mime, int $size): ?Answer
    {
        return $mime === 'image/png' ? null : Answer::refuse('Chỉ nhận ảnh PNG.');
    }
}
