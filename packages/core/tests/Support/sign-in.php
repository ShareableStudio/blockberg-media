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

/*
 * Runs signIn() of examples/plain-php/session.php once, as one visitor, and says what happened:
 *
 *   php sign-in.php PASSWORD      the address of the visitor is in the variable BBM_REMOTE_ADDR, if there is one
 *
 * The folder for the locks is TMPDIR and the password of the example is BLOCKBERG_MEDIA_PASSWORD, as for the example.
 */

$address = getenv('BBM_REMOTE_ADDR');
if ($address !== false) {
    $_SERVER['REMOTE_ADDR'] = $address;
}

require dirname(__DIR__, 4) . '/examples/plain-php/session.php';

echo signIn((string) ($argv[1] ?? '')) ? 'yes' : 'no', ' ', isSignedIn() ? 'in' : 'out';
