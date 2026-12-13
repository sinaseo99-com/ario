#!/usr/bin/env bash
# آزمون ارتقا روی کپی: نصب نسخهٔ قبلی ← داده و فایل ← پشتیبان ← Extract نسخهٔ جدید روی آن ← بررسی حفظ داده ← بازگشت از پشتیبان
cd "$(dirname "$0")/.."; export NODE_PATH=$(npm root -g)
OLD=${OLD:-dist/ario-cms-0.4.1-sina.zip}; NEW=${NEW:-dist/ario-cms-0.5.0-sina.zip}
DR=/var/www/ario-test2/sina; export BASE=http://127.0.0.1:8082/sina DB_NAME=ario_up; DB=ario_up; O=${OUT:-/tmp/upgrade}; mkdir -p $O; : > $O/report.txt
ok() { if [ "$2" = "$3" ]; then echo "PASS $1 ($2)" | tee -a $O/report.txt; else echo "FAIL $1 (قبل=$2 بعد=$3)" | tee -a $O/report.txt; fi; }
q() { mysql "$DB" -N -e "$1"; }
mysql -e "DROP DATABASE IF EXISTS $DB; CREATE DATABASE $DB CHARACTER SET utf8mb4; GRANT ALL ON $DB.* TO 'ario'@'localhost'"
rm -rf /var/www/ario-test2; mkdir -p $DR; unzip -q $OLD -d $DR; chown -R www-data:www-data /var/www/ario-test2
node tests/e2e-install.js > $O/install-old.txt 2>&1; echo "نصب نسخهٔ قبلی: $(grep -c ^PASS $O/install-old.txt) PASS"
echo "نسخهٔ نصب‌شده قبلی: $(grep -oP "ARIO_VERSION = '\K[^']+" $DR/_app/bootstrap.php)" | tee -a $O/report.txt
# داده‌های ثبت‌شده: تنظیم، مقاله، رسانهٔ بارگذاری‌شده، درخواست مشتری
q "update ario_settings set v='نام پیش از ارتقا' where k='site_name'"
q "insert into ario_articles (legacy_id,title,excerpt,body_html,status,source_date,created_at,updated_at) values (990001,'مقالهٔ پیش از ارتقا','خلاصه','<p>متن مقاله پیش از ارتقا</p>','published','2026-01-01',now(),now())" 2>&1 | head -2
AID=$(q "select id from ario_articles where legacy_id=990001"); [ -n "$AID" ] && q "insert into ario_permalinks (path_hash,path_key,path_raw,target_type,target_id,is_canonical,created_at) values (sha1('pre-upgrade-article'),'pre-upgrade-article','pre-upgrade-article','article',$AID,1,now())"
mkdir -p $DR/uploads/2026/12; head -c 4000 /tmp/img-red.png > $DR/uploads/2026/12/pre-upgrade.png; cat /tmp/img-red.png > $DR/uploads/2026/12/pre-upgrade.png; chown -R www-data:www-data $DR/uploads
node -e "
const {chromium}=require('playwright');(async()=>{const b=await chromium.launch();const c=await b.newContext();const B='$BASE';
const pid=require('child_process').execSync(\"mysql $DB -N -e 'select id from ario_products limit 1'\").toString().trim();
const path=require('child_process').execSync(\"mysql $DB --default-character-set=utf8mb4 -N -e \\\"select path_raw from ario_permalinks where target_type='product' limit 1\\\"\").toString().trim();
const h=await (await c.request.get(B+'/'+path.split('/').map(encodeURIComponent).join('/')+'/')).text();const csrf=h.split('id=\"lead-form\"')[1].match(/name=\"csrf\" value=\"([^\"]+)\"/)[1];
const r=await c.request.post(B+'/inquiry',{headers:{Accept:'application/json'},form:{product:pid,csrf,name:'مشتری پیش از ارتقا',mobile:'09127776655',website:'',key:'k-upg-123456'}});console.log('lead',r.status());await b.close()})()"
cp $DR/_storage/config.php $O/config.before; H_CFG=$(sha256sum $DR/_storage/config.php | cut -c1-16); H_UP=$(sha256sum $DR/uploads/2026/12/pre-upgrade.png | cut -c1-16)
C_P=$(q "select count(*) from ario_products"); C_A=$(q "select count(*) from ario_articles"); C_L=$(q "select count(*) from ario_leads"); C_U=$(q "select count(*) from ario_users"); C_S=$(q "select v from ario_settings where k='site_name'")
echo "قبل از ارتقا: محصول=$C_P مقاله=$C_A درخواست=$C_L کاربر=$C_U" | tee -a $O/report.txt
# پشتیبان دستی (همان‌چه راهنما می‌گوید): پوشهٔ سایت + دیتابیس
rm -rf /tmp/up-backup; mkdir /tmp/up-backup; cp -a $DR /tmp/up-backup/files; mysqldump --default-character-set=utf8mb4 $DB > /tmp/up-backup/db.sql
# ارتقا: Extract نسخهٔ جدید روی همان پوشه با Overwrite
unzip -oq $NEW -d $DR; chown -R www-data:www-data $DR; sleep 4   # opcache: چند ثانیه تا دیدن فایل‌های تازه
echo "نسخهٔ فایل‌ها پس از Extract: $(grep -oP "ARIO_VERSION = '\K[^']+" $DR/_app/bootstrap.php)" | tee -a $O/report.txt
ok "صفحهٔ اصلی بعد از ارتقا ۲۰۰" 200 $(curl -s -o /dev/null -w "%{http_code}" $BASE/)
ok "ورود پنل ۲۰۰" 200 $(curl -s -o /dev/null -w "%{http_code}" $BASE/admin/login)
ok "مایگریشن 009 ثبت شد" 1 $(q "select count(*) from ario_schema_migrations where version='009_admin'")
ok "مایگریشن 010 (ترجیحات فهرست) ثبت شد" 1 $(q "select count(*) from ario_schema_migrations where version='010_admin_workspace'")
ok "جدول admin_prefs ساخته شد" 1 $(q "select count(*) from information_schema.tables where table_schema='$DB' and table_name='ario_admin_prefs'")
ok "دارایی‌های فضای کار پنل در سرور" 200 $(curl -s -o /dev/null -w "%{http_code}" $BASE/assets/admin-ws.css)
ok "فایل پیکربندی (اتصال دیتابیس) دست‌نخورده" $H_CFG $(sha256sum $DR/_storage/config.php | cut -c1-16)
ok "فایل بارگذاری‌شده در uploads حفظ شد" $H_UP $(sha256sum $DR/uploads/2026/12/pre-upgrade.png | cut -c1-16)
ok "تعداد محصولات" $C_P $(q "select count(*) from ario_products")
ok "تعداد مقالات" $C_A $(q "select count(*) from ario_articles")
ok "درخواست‌های ثبت‌شده" $C_L $(q "select count(*) from ario_leads")
ok "کاربران" $C_U $(q "select count(*) from ario_users")
ok "تنظیمات (نام سایت)" "$C_S" "$(q "select v from ario_settings where k='site_name'")"
ok "مقالهٔ پیش از ارتقا در سایت" 200 $(curl -s -o /dev/null -w "%{http_code}" $BASE/pre-upgrade-article/)
ok "تصویر بارگذاری‌شده از وب" 200 $(curl -s -o /dev/null -w "%{http_code}" $BASE/uploads/2026/12/pre-upgrade.png)
ok "نصب‌کننده همچنان قفل است" 403 $(curl -s -o /dev/null -w "%{http_code}" $BASE/install/)
ok "پیکربندی از وب بسته است" 403 $(curl -s -o /dev/null -w "%{http_code}" $BASE/_storage/config.php)
# آزمون پذیرش نسخهٔ جدید روی سایت ارتقایافته
DB=$DB node tests/e2e-admin3.js > $O/acceptance-after-upgrade.txt 2>&1; echo "پذیرش پس از ارتقا: $(tail -1 $O/acceptance-after-upgrade.txt)" | tee -a $O/report.txt
# بازگشت: فایل‌ها و دیتابیس از پشتیبان
mysql -e "DROP DATABASE $DB; CREATE DATABASE $DB CHARACTER SET utf8mb4"; mysql --default-character-set=utf8mb4 $DB < /tmp/up-backup/db.sql
rm -rf $DR; cp -a /tmp/up-backup/files $DR; chown -R www-data:www-data $DR; sleep 4
ok "بازگشت: نسخهٔ فایل‌ها" "$(grep -oP "ARIO_VERSION = '\K[^']+" $DR/_app/bootstrap.php)" "$(unzip -p $OLD _app/bootstrap.php | grep -oP "ARIO_VERSION = '\K[^']+")"
ok "بازگشت: صفحهٔ اصلی ۲۰۰" 200 $(curl -s -o /dev/null -w "%{http_code}" $BASE/)
ok "بازگشت: محصولات" $C_P $(q "select count(*) from ario_products")
ok "بازگشت: مقالات" $C_A $(q "select count(*) from ario_articles")
ok "بازگشت: درخواست‌ها" $C_L $(q "select count(*) from ario_leads")
ok "بازگشت: بدون مایگریشن 010" 0 $(q "select count(*) from ario_schema_migrations where version='010_admin_workspace'")
echo UPGRADEDONE
