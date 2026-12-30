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

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/** A page of the application that hands out the token of the framework, as one with a form would. */
final class TokenController
{
    public function __construct(
        private readonly CsrfTokenManagerInterface $tokens,
    ) {
    }

    public function __invoke(): Response
    {
        return new Response($this->tokens->getToken('blockberg_media')->getValue());
    }
}
