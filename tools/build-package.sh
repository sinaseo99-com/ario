#!/usr/bin/env bash
# ساخت ZIP نصب‌پذیر. روی هاست هیچ ابزار ساختی لازم نیست؛ همه دارایی‌ها آماده‌اند.
set -euo pipefail
cd "$(dirname "$0")/.."
VER=$(grep -oP "ARIO_VERSION = '\K[^']+" ario/_app/bootstrap.php)
OUT="dist/ario-cms-${VER}.zip"
STAGE=$(mktemp -d)
mkdir -p dist
rsync -a --exclude '_storage/config.php' --exclude '_storage/install.lock' --exclude '_storage/sessions/*' --exclude '_storage/logs/*' \
      --exclude '_storage/cache/*' --exclude '_storage/backups/*' --exclude '_storage/imports/*' --exclude 'uploads/*' --exclude 'wp-content/uploads/*' \
      --include 'uploads/.htaccess' --include 'uploads/index.html' ario/ "$STAGE/"
mkdir -p "$STAGE/uploads" "$STAGE/wp-content/uploads"; cp ario/uploads/.htaccess ario/uploads/index.html "$STAGE/uploads/"; cp ario/wp-content/uploads/.htaccess ario/wp-content/uploads/index.html "$STAGE/wp-content/uploads/"
for d in sessions logs cache backups; do mkdir -p "$STAGE/_storage/$d"; : > "$STAGE/_storage/$d/.gitkeep"; done
cp docs/INSTALL-fa.txt "$STAGE/INSTALL-fa.txt"
mkdir -p "$STAGE/docs-fa"; cp docs/admin/INSTALL-UPGRADE-fa.md docs/admin/WORK-TABLE-fa.md docs/admin/MANAGER-GUIDE-fa.md "$STAGE/docs-fa/"
# مجوز فایل‌ها: هاست اشتراکی Apache باید فایل‌های ایستا را بخواند (۶۴۴ و پوشه ۷۵۵)؛ وگرنه CSS/JS/تصویر ۴۰۳ می‌دهد
find "$STAGE" -type d -exec chmod 755 {} +; find "$STAGE" -type f -exec chmod 644 {} +
find "$STAGE" -type f -name '*.php' -exec php -l {} \; | grep -v '^No syntax errors' || true
(cd "$STAGE" && find . -type f ! -path './_app/SHA256SUMS' -print0 | sort -z | xargs -0 sha256sum > _app/SHA256SUMS)
rm -f "$OUT"; (cd "$STAGE" && zip -q -r -X "$OLDPWD/$OUT" .)
echo "ساخته شد: $OUT ($(du -h "$OUT" | cut -f1)) · $(unzip -l "$OUT" | tail -1)"
rm -rf "$STAGE"
