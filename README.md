# آریو — CMS اختصاصی (مرحله اول: مسیر عمودی فروش)

PHP 8.1+ و MySQL/MariaDB، رندر سمت سرور، بدون Composer/Node روی هاست. جزئیات: `docs/phase1-report-fa.md`.

```
ario/            درخت قابل استقرار (محتوای public_html)
  _app/          هسته، کنترلرها، قالب‌ها، مهاجرت‌ها، seed  (با .htaccess بسته)
  _storage/      config، نشست، لاگ، import (با .htaccess بسته)
  assets/        CSS/JS/فونت/تصاویر طراحی (آماده؛ بدون ساخت روی هاست)
  install/       نصب‌کننده گرافیکی
tools/           ابزار توسعه (روی هاست نمی‌رود): تبدیل طراحی، ساخت ZIP، استقرار آزمون
tests/           آزمون‌های Playwright (نصب، مسیر کامل، تکمیلی، اسکرین‌شات)
docs/            راهنمای نصب و گزارش مرحله
```

ساخت ZIP: `./tools/build-package.sh` → `dist/ario-cms-<نسخه>.zip`
آزمون محلی: `./tools/deploy-test.sh && node tests/e2e-install.js && node tests/e2e-flow.js && node tests/e2e-extra.js`
(نیازمند Apache+MariaDB محلی و فایل‌های خصوصی منبع در مسیر SRC؛ این فایل‌ها هرگز در Git نیستند.)
