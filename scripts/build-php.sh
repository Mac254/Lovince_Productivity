#!/usr/bin/env bash
set -euo pipefail

VERSION="${1:-8.6.1}"
SERIES="${VERSION%.*}"
PREFIX="$HOME/.local/php/$SERIES"
SRC="$HOME/.local/src/php"
REPO="$(cd "$(dirname "$0")/.." && pwd)"

[ "$(id -u)" -ne 0 ] || { echo "Run as yourself, not root. Install the build packages first with: sudo bash scripts/upgrade-php.sh" >&2; exit 1; }

mkdir -p "$SRC" && cd "$SRC"
expected="$(curl -fsS "https://www.php.net/releases/index.php?json&version=$VERSION" |
    python3 -c 'import json,sys; print(next(s["sha256"] for s in json.load(sys.stdin)["source"] if s["filename"].endswith(".tar.xz")))')"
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
"$HOME/.local/bin/php" -v | head -1
echo "Now run: cd $REPO && pnpm app:update"
