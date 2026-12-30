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

use PHPUnit\Framework\TestCase as PhpUnitTestCase;

abstract class TestCase extends PhpUnitTestCase
{
    private ?YiiApp $app = null;

    protected function tearDown(): void
    {
        $this->app?->close();
        $this->app = null;
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed>|\Closure(YiiApp): array<string, mixed> $definitions
     * @param ?\Closure(string, array<string, mixed>, int|string|\Stringable|null): bool $rule
     */
    protected function app(array $params = ['permission' => 'media'], array|\Closure $definitions = [], ?\Closure $rule = null): YiiApp
    {
        $this->app?->close();

        return $this->app = new YiiApp($params, $definitions, $rule);
    }
}
