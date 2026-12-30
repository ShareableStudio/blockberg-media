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

// The password of this example. While it is empty nobody can sign in, so a forgotten copy on a server stays closed.
// Choose a long one: whoever guesses it can change every file. Your own project has its own sign-in: then media.php is the only file you need.
return [
    'password' => getenv('BLOCKBERG_MEDIA_PASSWORD') ?: '',
];
