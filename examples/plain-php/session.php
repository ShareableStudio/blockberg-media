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

// Behind a proxy that ends HTTPS, PHP doesn't see it: write 'secure' => true.
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => ($_SERVER['HTTPS'] ?? 'off') !== 'off']);
session_start();

function isSignedIn(): bool
{
    return ($_SESSION['example_signed_in'] ?? false) === true;
}

function signIn(string $password): bool
{
    $expected = (require __DIR__ . '/config.php')['password'];

    // One guess a second for each address: while one waits, more from there are refused at once. A provider gives an
    // IPv6 user a whole network, so its first half counts. The name can't be guessed, and there are at most 256 files.
    $address = (string) @inet_pton($_SERVER['REMOTE_ADDR'] ?? '');
    $network = strlen($address) === 16 ? substr($address, 0, 8) : $address;
    $name = substr(hash_hmac('sha256', $network, $expected . __DIR__), 0, 2) . '-' . substr(hash_hmac('sha256', 'lock', $expected . __DIR__), 0, 16);
    $lock = @fopen(sys_get_temp_dir() . '/blockberg-media-' . $name . '.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
        return false;
    }

    if ($expected === '' || !hash_equals($expected, $password)) {
        sleep(1);

        return false;
    }

    session_regenerate_id(true);
    $_SESSION['example_signed_in'] = true;

    return true;
}
