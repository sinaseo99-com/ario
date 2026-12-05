#!/usr/bin/env bash
# بازنصب تازه روی محیط آزمون محلی (Apache :8081 + MariaDB). فقط برای توسعه.
set -euo pipefail
cd "$(dirname "$0")/.."
./tools/build-package.sh >/dev/null
SUB="${SUB:-}"; T=/var/www/ario-test${SUB:+/$SUB}
rm -rf /var/www/ario-test && mkdir -p "$T" && unzip -q "dist/ario-cms-$(grep -oP "ARIO_VERSION = .\K[^']+" ario/_app/bootstrap.php).zip" -d "$T" && chown -R www-data:www-data /var/www/ario-test
mysql -e "DROP DATABASE IF EXISTS ario_test; CREATE DATABASE ario_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
echo "deployed"
