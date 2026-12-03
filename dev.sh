#!/usr/bin/env bash
set -e
cd "$(dirname "$0")"
while [[ $# -gt 0 ]]; do
 case "$1" in --port) PORT="$2"; shift 2;; *) shift;; esac
done
if command -v php >/dev/null; then
 exec php -S "0.0.0.0:${PORT:-3000}" -t public public/router.php
fi
export LD_LIBRARY_PATH=/tmp/php-runtime/root/usr/lib/x86_64-linux-gnu
exec /tmp/php-runtime/root/usr/bin/php8.4 -n -d extension=/tmp/php-runtime/root/usr/lib/php/20240924/pdo.so -d extension=/tmp/php-runtime/root/usr/lib/php/20240924/pdo_sqlite.so -S "0.0.0.0:${PORT:-3000}" -t public public/router.php
