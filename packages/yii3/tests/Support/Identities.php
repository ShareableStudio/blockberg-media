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

namespace Blockberg\Media\Yii3\Tests\Support;

use Yiisoft\Auth\IdentityInterface;
use Yiisoft\Auth\IdentityRepositoryInterface;

/** Users known by their id, as the application's user table would give them. */
final class Identities implements IdentityRepositoryInterface
{
    public function findIdentity(string $id): ?IdentityInterface
    {
        return new class ($id) implements IdentityInterface {
            public function __construct(private readonly string $id)
            {
            }

            public function getId(): ?string
            {
                return $this->id;
            }
        };
    }
}
