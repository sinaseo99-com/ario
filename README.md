# آریو — CMS اختصاصی

PHP 8.1+ و MySQL/MariaDB، رندر سمت سرور، بدون Composer/Node روی هاست. گزارش‌ها: `docs/`.

```
ario/            درخت قابل استقرار (محتوای public_html)
  _app/          هسته، کنترلرها، قالب‌ها، مهاجرت‌ها (001، 002)، seed  (با .htaccess بسته)
  _storage/      config، نشست، لاگ، کش، import (با .htaccess بسته)
  assets/        CSS/JS/فونت/تصاویر طراحی (آماده؛ بدون ساخت روی هاست)
  install/       نصب‌کننده گرافیکی
tools/           ابزار توسعه (روی هاست نمی‌رود): تبدیل طراحی/صفحه‌ها، استخراج K945S، ساخت ZIP، استقرار و اجرای آزمون
tests/           آزمون‌های Playwright: نصب، مسیر کامل، تکمیلی/امنیت، PLP/PDP/جست‌وجو/مقایسه، پنل غنی، اسکرین‌شات
docs/            راهنمای نصب، گزارش‌های مرحله، گزارش مهاجرت، نتایج آزمون
```

- ساخت ZIP: `./tools/build-package.sh` → `dist/ario-cms-<نسخه>.zip`
- آزمون کامل محلی (Apache+MariaDB لازم است): `./tools/run-all-tests.sh`
- بازتولید قالب‌ها از طرح: `python3 tools/convert_design.py <design>` و `python3 tools/convert_pages.py <design> <pages.csv>`
- فایل‌های خصوصی منبع (CSV خام، RAR، بکاپ) هرگز در Git نیستند.
