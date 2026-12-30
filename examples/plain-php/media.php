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

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/session.php';

use Blockberg\Media\Config;
use Blockberg\Media\MediaLibrary;

// Works in any folder of the web server: /uploads, /my-project/uploads …
$here = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');

(new MediaLibrary(new Config(
    folder: __DIR__ . '/uploads',
    url: $here . '/uploads',
    access: fn (): bool => isSignedIn(),
)))->run();
