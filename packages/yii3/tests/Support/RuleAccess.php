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

use Yiisoft\Access\AccessCheckerInterface;

/**
 * The permission check of the application, in memory. The rule decides; every question is kept.
 *
 * A guest has no id and is never allowed anything.
 */
final class RuleAccess implements AccessCheckerInterface
{
    /** @var list<array{permission: string, parameters: array<string, mixed>, user: int|string|\Stringable|null}> */
    public array $asked = [];

    /** @param \Closure(string, array<string, mixed>, int|string|\Stringable|null): bool $rule */
    public function __construct(
        private \Closure $rule,
    ) {
    }

    public function userHasPermission(int|string|\Stringable|null $userId, string $permissionName, array $parameters = []): bool
    {
        $this->asked[] = ['permission' => $permissionName, 'parameters' => $parameters, 'user' => $userId];

        return $userId !== null && ($this->rule)($permissionName, $parameters, $userId);
    }
}
