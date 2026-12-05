#!/usr/bin/env bash
# آزمون محلی نسخهٔ /sina/: ساخت ZIP ← نصب تازه زیر /sina/ (Apache محلی) ← بستهٔ مهاجرت از SQL ساختگی ← قرار دادن بسته در پوشهٔ خصوصی.
# پیش‌نیاز: /tmp/wc.csv /tmp/posts.csv /tmp/pages.csv (خصوصی؛ هرگز در Git نیست)
set -euo pipefail
cd "$(dirname "$0")/.."
SUB=sina ./tools/deploy-test.sh | tail -1
BASE=http://127.0.0.1:8081/sina node tests/e2e-install.js > /tmp/s1.txt 2>&1 || { cat /tmp/s1.txt; exit 1; }
rm -rf /tmp/fixture && python3 tests/make_wp_dump.py /tmp/wc.csv /tmp/posts.csv /tmp/pages.csv /tmp/fixture | tail -1
python3 -I tools/mac/ario-pack.py /tmp/fixture/wp.sql --out /tmp/fixture/out | tail -6
chmod -R a+rX /tmp/fixture
echo "setup ok"
