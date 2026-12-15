#!/bin/bash
# Publishes the Composer-installed pdf.js into the web root and appends Pika's
# viewer CSS overrides. Composer runs this after install and update (see
# "scripts" in composer.json); to run it by hand: composer run-script install-pdfjs
#
# The web copy is rebuilt from the vendor copy every time, so the overrides are
# appended exactly once and changes to pfdjs-viewer.css are always picked up.
set -euo pipefail

INSTALL_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SOURCE="${COMPOSER_VENDOR_DIR:-/usr/share/composer/vendor}/mozilla/pdf.js"
TARGET="${PIKA_PDFJS_DIR:-$INSTALL_DIR/../vufind/web/js/pdfjs}"
OVERRIDES="$INSTALL_DIR/pfdjs-viewer.css"

for file in "$SOURCE/build/pdf.mjs" "$SOURCE/web/viewer.html" "$SOURCE/web/viewer.css" "$OVERRIDES"; do
	if [ ! -f "$file" ]; then
		echo "pdf.js not installed: $file is missing" >&2
		exit 1
	fi
done

# Build next to the target, then swap, so a failed copy leaves the old viewer in place
STAGING="$TARGET.new"
rm -rf "$STAGING"
trap 'rm -rf "$STAGING"' EXIT
cp -r "$SOURCE" "$STAGING"
{ echo; cat "$OVERRIDES"; } >> "$STAGING/web/viewer.css"
chmod -R u=rwX,go=rX "$STAGING"
rm -rf "$TARGET"
mv "$STAGING" "$TARGET"

echo "Installed pdf.js to $(cd "$TARGET" && pwd)"
