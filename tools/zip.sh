#!/bin/sh

# This file is part of Blockberg Media.
#
# @copyright 2026 Shareable.Studio
# @author    Yang <yang@shareable.studio>
# @link      https://blockberg.dev
# @license   MIT (see LICENSE)

# Packs the plain PHP example with its libraries, ready to unpack into htdocs. Run by `make zip`, and with the
# version by the release workflow.
set -eu

target=runtime/zip/blockberg-media
rm -rf runtime/zip runtime/blockberg-media.zip
mkdir -p "$target"

for file in README.md composer.json config.php index.php media.php session.php style.css tinymce.php; do
	cp "examples/plain-php/$file" "$target/"
done
cp LICENSE "$target/"

# Real copies instead of links to packages/.
sed -i 's#"../../packages/core"#"../../../packages/core"#' "$target/composer.json"
COMPOSER_MIRROR_PATH_REPOS=1 composer update --working-dir="$target" --no-dev --no-interaction --no-progress --quiet --optimize-autoloader

# Later updates come from Packagist.
php -r '$f = $argv[1]; $c = json_decode(file_get_contents($f), true); unset($c["repositories"]);
	if ($argv[2] !== "") { $c["require"]["blockberg/media"] = "^" . substr($argv[2], 1) . (str_contains($argv[2], "-") ? "@alpha" : ""); }
	file_put_contents($f, json_encode($c, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");' "$target/composer.json" "${1:-}"
rm "$target/composer.lock"

# The libraries are for PHP to read, not for visitors.
printf '<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n' > "$target/vendor/.htaccess"

(cd runtime/zip && php -r '
	$zip = new ZipArchive();
	$zip->open("../blockberg-media.zip", ZipArchive::CREATE | ZipArchive::OVERWRITE);
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("blockberg-media", FilesystemIterator::SKIP_DOTS)) as $file) {
		$zip->addFile((string) $file, (string) $file);
	}
	echo $zip->numFiles, " files\n";
	$zip->close();
')
