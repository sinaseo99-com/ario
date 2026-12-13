<?php
declare(strict_types=1);
/** پنل 0.5: ترجیحات فهرست‌ها (ستون‌ها، تراکم، اندازهٔ صفحه) برای هر کاربر و هر بخش. قابل تکرار است. */
use Ario\DB;
return static function (): void {
    DB::exec("CREATE TABLE IF NOT EXISTS {p}admin_prefs (
        user_id INT UNSIGNED NOT NULL,
        list_key VARCHAR(40) NOT NULL,
        data TEXT NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (user_id, list_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
