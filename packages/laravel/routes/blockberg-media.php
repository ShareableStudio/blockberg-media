<?php

/**
 * This file is part of Blockberg Media.
 *
 * @copyright 2026 Shareable.Studio
 * @author    Yang <yang@shareable.studio>
 * @license   MIT (see LICENSE)
 */

declare(strict_types=1);

use Blockberg\Media\Laravel\MediaController;
use Illuminate\Support\Facades\Route;

Route::match(['GET', 'POST'], config('blockberg-media.path'), MediaController::class)
    ->middleware(config('blockberg-media.middleware'))
    ->name('blockberg-media');
