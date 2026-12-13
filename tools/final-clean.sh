#!/usr/bin/env bash
# آزمون نهایی از روی خود ZIP: نصب تمیز ← پذیرش ← بکاپ ← انتخاب با کلیک ← دیدگاه محصول ← تصویرها
cd "$(dirname "$0")/.."; export NODE_PATH=$(npm root -g)
VER=$(grep -oP "ARIO_VERSION = '\K[^']+" ario/_app/bootstrap.php); ZIP=dist/ario-cms-$VER.zip; O=docs/admin/test-output; mkdir -p $O; rm -f $O/*.txt
{ echo "ZIP: $ZIP"; ls -l $ZIP | awk '{print "حجم (بایت): "$5}'; sha256sum $ZIP; git rev-parse --short HEAD; } > $O/00-build.txt
mysql -e "DROP DATABASE IF EXISTS ario_clean; CREATE DATABASE ario_clean CHARACTER SET utf8mb4; GRANT ALL ON ario_clean.* TO 'ario'@'localhost'"
rm -rf /var/www/ario-test2; mkdir -p /var/www/ario-test2/sina; unzip -q $ZIP -d /var/www/ario-test2/sina; chown -R www-data:www-data /var/www/ario-test2
export BASE=http://127.0.0.1:8082/sina DB=ario_clean DB_NAME=ario_clean
sleep 6  # opcache: پس از جایگزینی فایل‌ها
node tests/e2e-install.js > $O/01-install-from-zip.txt 2>&1
node tests/e2e-admin3.js > $O/02-acceptance-from-zip.txt 2>&1
node tests/e2e-backup.js > $O/03-backup-restore-from-zip.txt 2>&1
node tests/e2e-picker.js > $O/04-click-to-select-from-zip.txt 2>&1
node tests/e2e-reviews.js > $O/05-product-reviews-from-zip.txt 2>&1
node tests/e2e-workspace.js > $O/06-workspace-from-zip.txt 2>&1
TDB=ario_clean PREFIX=after OUT=$O/shots node tests/shots-workspace.js > $O/07-route-sweep.txt 2>&1
for f in $O/0[1-6]*.txt; do echo "$(basename $f): $(grep -cE '^(PASS|  OK)' $f) OK / $(grep -cE '^(FAIL|  FAIL|CRASH)' $f) FAIL — $(tail -n1 $f | cut -c1-80)"; done
echo CLEANDONE
