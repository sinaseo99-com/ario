<?php
declare(strict_types=1);
/** به‌روزرسانی محتوای طرح تازه روی نصب موجود: بلوک‌های خانه، بلوک‌های اطلس چهار صفحهٔ ورود، و متن صفحه‌های شرکتی که ویرایش دستی نشده‌اند. */
use Ario\{DB, Seed, Cache};
return static function (): void {
    $old = json_decode('{"about": "987af743044da1ef79b8ee32eae9da42c82c9f06", "contact": "d239002948beea6ad665a9b2cf97affeeec24437", "service": "ec46267528c626d8bfbe2b3665803f617dd7ec2f", "history": "77d157b1b53b8a9b341e26db15ae2af8f2a13178", "cookies": "04b662cabdc20d23c59f02a2e8d912bc0145389b", "terms": "e9efc04f09f09c219b62cc3e31615fc37a207cd7", "catalog-library": "6a5f3154c85a2a33b3f4dc69686a6f3ed4588d3a", "brochure": "ff96cd1492647c547246666314b80b5e4f8bbae1", "cart": "ac130b14a4948df80f040ecd9ff9d27e7ca95f7a", "checkout": "8d4bd84290535b82b8d450a83205638eb8d2459d", "account": "8746c9dba554ac98bd4c5180fd4c80ef17d9126a", "account-security": "7da0a9e668348906398c88081ec28ca0701a9401", "proforma": "1583eb0bf595f2abed4e5711d8e426de27139021", "offers": "f463f595197f7ff1388db7e68cab7465f16b9e73", "exhibition": "57ed0d9719fc17b4e38ee48afcfca1bcae85c4bd", "instagram-campaign": "1e9bca4e971f7664024914a2cad8976ddeb8a7af", "company-card-47033": "3fc2b9c405300eee3e0d91d9c3a1099ca8dbd68f", "company-card-47085": "fbd7c8ac27d76365f257f2400e0fb39f83ddc32a", "company-card-47093": "02a0312618696042ecdb8fd6b38abec8dd7208aa", "company-card-47099": "89086ce25bb2a1275dde1da5d152e0fe92a17fdd", "agency": "bf9a25b27dad2af6477896efcd8c6d0a21633a21"}', true);
    Seed::homePage();
    Seed::syncLandings();
    Seed::syncPages($old);
    Cache::bump();
};
