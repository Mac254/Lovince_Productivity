#!/usr/bin/env bash
set -euo pipefail

[ "$(id -u)" -eq 0 ] || { echo "Run with sudo: sudo bash $0" >&2; exit 1; }

rm -f /etc/apt/sources.list.d/sury-php.list /etc/apt/preferences.d/sury-php /usr/share/keyrings/sury-php.gpg

apt-get update
apt-get install -y --no-install-recommends \
    build-essential autoconf bison re2c pkg-config \
    libxml2-dev libsqlite3-dev libcurl4-openssl-dev libssl-dev libonig-dev libicu-dev \
    libzip-dev libpng-dev libjpeg-dev libwebp-dev libfreetype-dev libpq-dev \
    libreadline-dev libsodium-dev libxslt1-dev libffi-dev zlib1g-dev

echo "Build packages ready. Claude can now build PHP 8.6 in your home folder."
