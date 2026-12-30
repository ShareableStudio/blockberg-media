<?php

/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @license   MIT (see LICENSE)
 */

declare(strict_types=1);

namespace Blockberg\Media\Exception;

/** The user may not do this. */
final class AccessDeniedException extends MediaException
{
    public function errorCode(): string
    {
        return 'access_denied';
    }
}
