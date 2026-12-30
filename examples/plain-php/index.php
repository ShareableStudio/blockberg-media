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

require __DIR__ . '/session.php';

$isWrong = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['leave'])) {
        $_SESSION = [];
        session_destroy();
    } else {
        $password = $_POST['password'] ?? '';
        $isWrong = !signIn(is_string($password) ? $password : '');
    }
    if (!$isWrong) {
        header('Location: index.php');

        return;
    }
}
$isConfigured = (require __DIR__ . '/config.php')['password'] !== '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Blockberg Media: example</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<h1>Blockberg Media</h1>
<?php if (!$isConfigured): ?>
    <p>Open <code>config.php</code>, write a password, and load this page again.</p>
<?php elseif (!isSignedIn()): ?>
    <form method="post">
        <label>Password <input type="password" name="password" required autofocus></label>
        <?php if ($isWrong): ?><p role="alert">That is not the password.</p><?php endif ?>
        <button>Sign in</button>
    </form>
<?php else: ?>
    <h2>A field in a form</h2>
    <label>Cover <input id="cover" name="cover" placeholder="Choose a picture"></label>
    <button type="button" data-blockberg-media="#cover, #preview" data-types="image">Choose</button>
    <p><img id="preview" alt=""></p>

    <h2>More</h2>
    <ul>
        <li><a href="media.php?r=app">The library on its own page</a></li>
        <li><a href="tinymce.php">In TinyMCE</a></li>
    </ul>
    <form method="post"><button name="leave" value="1">Sign out</button></form>

    <script src="media.php?r=picker.js"></script>
<?php endif ?>
</body>
</html>
