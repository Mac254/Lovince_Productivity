#!/usr/bin/env bash
set -euo pipefail

REQUESTED="${1:-8.6}"
SRC="$HOME/.local/src/php"
REPO="$(cd "$(dirname "$0")/.." && pwd)"

[ "$(id -u)" -ne 0 ] || { echo "Run as yourself, not root. Install the build packages first with: sudo bash scripts/upgrade-php.sh" >&2; exit 1; }

release="$(curl -fsS "https://www.php.net/releases/index.php?json&version=$REQUESTED" | python3 -c '
import json, sys
data = json.load(sys.stdin)
source = next((s for s in data.get("source", []) if s["filename"].endswith(".tar.xz")), None)
print(data["version"], source["sha256"]) if source else print("")
')"
if [ -z "$release" ]; then
    newest="$(curl -fsS "https://www.php.net/releases/index.php?json" | python3 -c 'import json,sys; print(json.load(sys.stdin)["8"]["version"])')"
    echo "PHP $REQUESTED is not released yet. The newest release is $newest." >&2
    exit 1
fi
read -r VERSION expected <<<"$release"
SERIES="$(cut -d. -f1,2 <<<"$VERSION")"
PREFIX="$HOME/.local/php/$SERIES"

if [ -x "$PREFIX/bin/php" ] && [ "$("$PREFIX/bin/php" -r 'echo PHP_VERSION;')" = "$VERSION" ]; then
    echo "PHP $VERSION is already installed and is the newest $SERIES release. Nothing to do."
    exit 0
fi
echo "Building PHP $VERSION"

mkdir -p "$SRC" && cd "$SRC"
[ -f "php-$VERSION.tar.xz" ] || curl -fsSL -o "php-$VERSION.tar.xz" "https://www.php.net/distributions/php-$VERSION.tar.xz"
echo "$expected  php-$VERSION.tar.xz" | sha256sum -c -

rm -rf "php-$VERSION" && tar -xJf "php-$VERSION.tar.xz" && cd "php-$VERSION"
./configure --prefix="$PREFIX" --with-config-file-path="$PREFIX/etc" --with-config-file-scan-dir="$PREFIX/etc/conf.d" \
    --disable-cgi --with-openssl --with-zlib --with-curl --enable-mbstring --enable-intl --enable-bcmath \
    --enable-calendar --enable-exif --enable-ftp --with-gettext --enable-gd --with-jpeg --with-webp --with-freetype \
    --with-zip --with-sodium --with-readline --with-xsl --with-ffi --enable-pcntl --enable-sockets --enable-shmop \
    --enable-sysvmsg --enable-sysvsem --enable-sysvshm --with-pdo-sqlite --with-sqlite3 \
    --with-pdo-mysql=mysqlnd --with-mysqli=mysqlnd --with-pgsql --with-pdo-pgsql
make -j"$(nproc)"
make install

mkdir -p "$PREFIX/etc/conf.d" "$HOME/.local/bin"
cp php.ini-production "$PREFIX/etc/php.ini"
cat >"$PREFIX/etc/conf.d/lovince.ini" <<'INI'
expose_php = Off
memory_limit = 1G
max_execution_time = 60
upload_max_filesize = 20M
post_max_size = 24M
date.timezone = UTC
opcache.enable = 1
opcache.enable_cli = 0
opcache.memory_consumption = 128
opcache.validate_timestamps = 1
realpath_cache_size = 4096K
INI

for binary in php php-config phpize; do ln -sfn "$PREFIX/bin/$binary" "$HOME/.local/bin/$binary"; done
if [ -x /usr/bin/composer ]; then
    printf '#!/bin/sh\nexec "$HOME/.local/bin/php" /usr/bin/composer "$@"\n' >"$HOME/.local/bin/composer"
    chmod +x "$HOME/.local/bin/composer"
fi
"$HOME/.local/bin/php" -v | head -1
echo "Now run: cd $REPO && pnpm app:update"
