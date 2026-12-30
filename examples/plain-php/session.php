<?php

/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @license   MIT (see LICENSE)
 */

declare(strict_types=1);

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => ($_SERVER['HTTPS'] ?? 'off') !== 'off']);
session_start();

function isSignedIn(): bool
{
    return ($_SESSION['example_signed_in'] ?? false) === true;
}

function signIn(string $password): bool
{
    $expected = (require __DIR__ . '/config.php')['password'];
    if ($expected === '' || !hash_equals($expected, $password)) {
        // Makes guessing slow.
        sleep(1);

        return false;
    }

    session_regenerate_id(true);
    $_SESSION['example_signed_in'] = true;

    return true;
}
