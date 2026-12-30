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

use Blockberg\Media\Config;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/** What an application writes to give each user a folder of their own. */
final class UserFolderConfig
{
    public static function create(TokenStorageInterface $tokens, string $base): Config
    {
        $user = $tokens->getToken()?->getUserIdentifier() ?? 'nobody';

        return new Config(
            folder: $base . '/' . $user,
            url: '/files/' . $user,
            access: static fn (): bool => $tokens->getToken()?->getUser() !== null,
            csrf: new FixedCsrf(),
        );
    }
}
