#!/usr/bin/env bash
# اجرای کامل آزمون‌ها روی نصب تازه (Apache+MariaDB محلی). خروجی هر مجموعه در /tmp/t*.txt
cd "$(dirname "$0")/.."
export ZIP="$PWD/dist/ario-cms-0.1.0-phase1.zip" ARIO_UPDATE_KEY="${ARIO_UPDATE_KEY:-/home/user/ario-keys/update-secret.b64}"
./tools/deploy-test.sh | tail -1
node tests/e2e-install.js > /tmp/t1.txt 2>&1
node tests/e2e-flow.js    > /tmp/t2.txt 2>&1
node tests/e2e-extra.js   > /tmp/t3.txt 2>&1
node tests/e2e-plp.js     > /tmp/t4.txt 2>&1
node tests/e2e-admin2.js  > /tmp/t5.txt 2>&1
node tests/e2e-landings.js > /tmp/t6.txt 2>&1
node tests/e2e-r4.js      > /tmp/t8.txt 2>&1
node tests/shots-landings.js > /tmp/shots4.txt 2>&1
node tests/e2e-ops.js     > /tmp/t7.txt 2>&1
echo finished
for f in /tmp/t1.txt /tmp/t2.txt /tmp/t3.txt /tmp/t4.txt /tmp/t5.txt /tmp/t6.txt /tmp/t7.txt /tmp/t8.txt; do echo "== $f: $(grep -c '^PASS' $f) pass"; grep -E "^FAIL|CRASH" $f; done
