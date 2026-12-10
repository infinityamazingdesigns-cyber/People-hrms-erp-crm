#!/bin/sh
# Build the upload package: dist/<slug>-<version>.zip from the last commit (tests and dev notes left out by
# .gitattributes export-ignore). Never contains config.php, data/ or uploads/ — they are not in Git.
set -e
cd "$(dirname "$0")/.."
SLUG=$(php -r '$p = require "config/product.php"; echo $p["slug"];')
VER=$(php -r 'preg_match("/WN_VERSION = .([0-9.]+)/", file_get_contents("lib/bootstrap.php"), $m); echo $m[1];')
REV=$(git rev-parse --short HEAD)
mkdir -p dist
git archive --format=zip --prefix="$SLUG/" -o "dist/$SLUG-$VER-$REV.zip" HEAD
echo "dist/$SLUG-$VER-$REV.zip"
