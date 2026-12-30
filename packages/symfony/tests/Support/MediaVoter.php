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

use Blockberg\Media\Storage\StoragePath;
use Blockberg\Media\Symfony\MediaAccess;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The voter an application writes. It remembers what it was asked and refuses what the kernel's options say.
 *
 * The log is static because the kernel of a test is rebuilt for each request.
 */
final class MediaVoter extends Voter
{
    public const ATTRIBUTE = 'MEDIA_ACCESS';

    /** @var list<array{string, string}> permission name and path, in the order asked */
    public static array $asked = [];

    /**
     * @param list<string> $deniedPermissions
     * @param list<string> $deniedFolders
     */
    public function __construct(
        private readonly array $deniedPermissions,
        private readonly array $deniedFolders,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::ATTRIBUTE && $subject instanceof MediaAccess;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        self::$asked[] = [$subject->permission->name, (string) $subject->path];

        if (!$token->getUser() instanceof UserInterface || in_array($subject->permission->name, $this->deniedPermissions, true)) {
            return false;
        }
        foreach ($this->deniedFolders as $folder) {
            if ($subject->path->isWithin(StoragePath::from($folder))) {
                return false;
            }
        }

        return true;
    }
}
