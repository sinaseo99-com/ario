#!/usr/bin/env bash
# آزمون‌های فاز قبل روی محیط ایزوله و تکرارپذیر: Apache :8083 + پایگاه ario_iso (هیچ ربطی به نصب /sina/ آزمایشی یا ario_test ندارد).
# هر مرحله از ZIP تازه و دیتابیس خالی شروع می‌شود؛ داده فقط از CSVهای خصوصی منبع (در Git نیستند) می‌آید.
cd "$(dirname "$0")/.."; export NODE_PATH=$(npm root -g)
DR=/var/www/ario-iso; export TDB=ario_iso DB_NAME=ario_iso DOCROOT=$DR BASE=http://127.0.0.1:8083 HOST=http://127.0.0.1:8083
VER=$(grep -oP "ARIO_VERSION = '\K[^']+" ario/_app/bootstrap.php); ZIP="$PWD/dist/ario-cms-$VER.zip"
fresh() { rm -rf "$DR"; mkdir -p "$DR$1"; unzip -q "$ZIP" -d "$DR$1"; chown -R www-data:www-data "$DR"; mysql -e "DROP DATABASE IF EXISTS ario_iso; CREATE DATABASE ario_iso CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL ON ario_iso.* TO 'ario'@'localhost'"; }
O=${OUT:-/tmp/legacy}; mkdir -p $O
echo "== A) نصب ریشه از ZIP + e2e-flow/extra/plp/admin2"; fresh ""
node tests/e2e-install.js > $O/install.txt 2>&1; for t in e2e-flow e2e-extra e2e-plp e2e-admin2; do timeout 900 node tests/$t.js > $O/$t.txt 2>&1; echo "$t: $(grep -c '^PASS' $O/$t.txt) PASS, $(grep -cE '^FAIL|CRASH' $O/$t.txt) FAIL"; done
echo "== A2) آزمون‌های جدید روی همان نصب ریشهٔ دارای داده (۲۷۰ محصول)"; export DB=ario_iso
for t in e2e-scroll e2e-infinite e2e-schema e2e-reviews e2e-picker e2e-forms e2e-journal e2e-admin3 e2e-workspace e2e-workspace2 e2e-workspace3 security-audit; do timeout 900 node tests/$t.js > $O/$t.txt 2>&1; echo "$t: $(grep -cE '^(PASS|  OK)' $O/$t.txt) OK, $(grep -cE '^(FAIL|  FAIL|CRASH)' $O/$t.txt) FAIL"; done
echo "== B) نصب زیر /sina/ + e2e-sina (بستهٔ مهاجرت)"; fresh "/sina"
BASE=$HOST/sina node tests/e2e-install.js > $O/install-sina.txt 2>&1
cp -r /tmp/fixture/out/. "$DR/ario-private-sina/" 2>/dev/null; mkdir -p "$DR/ario-private-sina/incoming"; chown -R www-data:www-data "$DR"
timeout 900 node tests/e2e-sina.js > $O/e2e-sina.txt 2>&1; echo "e2e-sina: $(grep -c '^PASS' $O/e2e-sina.txt) PASS, $(grep -cE '^FAIL|CRASH' $O/e2e-sina.txt) FAIL"
echo LEGACYDONE
