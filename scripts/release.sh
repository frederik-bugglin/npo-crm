#!/bin/sh
# Builds the release package: a zip that runs on shared hosting without Composer, Node or a shell.
# Usage: scripts/release.sh [version]   (default: content of app/VERSION)
# Needs composer (COMPOSER_BIN), npm and zip. Builds from the committed state (git HEAD), not the working tree.
set -e

ROOT=$(cd "$(dirname "$0")/.." && pwd)
VERSION=${1:-$(cat "$ROOT/app/VERSION")}
# COMPOSER would be read by Composer itself as the name of composer.json, hence COMPOSER_BIN.
COMPOSER_BIN=${COMPOSER_BIN:-composer}
BUILD="$ROOT/build/npo-crm"
ZIP="$ROOT/build/npo-crm-$VERSION.zip"

rm -rf "$ROOT/build"
mkdir -p "$BUILD"
git -C "$ROOT" archive HEAD app | tar -x -C "$ROOT/build"
mv "$ROOT/build/app/"* "$ROOT/build/app/".[!.]* "$BUILD/" 2>/dev/null || true
rmdir "$ROOT/build/app"
printf '%s\n' "$VERSION" > "$BUILD/VERSION"

cd "$BUILD"
"$COMPOSER_BIN" install --no-dev --optimize-autoloader --no-interaction --prefer-dist
npm ci --no-audit --no-fund
npm run build

# Only what the server needs.
rm -rf node_modules tests .github .editorconfig .prettierrc .prettierignore eslint.config.js tsconfig.json \
  components.json phpunit.xml vite.config.js package.json package-lock.json resources/js resources/css
find storage -type f ! -name .gitignore -delete

cd "$ROOT/build"
zip -qr "$ZIP" npo-crm
echo "$ZIP"
