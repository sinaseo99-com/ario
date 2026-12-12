<?php
declare(strict_types=1);
/**
 * پنل مدیریت v2: ستون‌های مقالهٔ ساخته‌شده از پنل (نامک، سئو، تصویر شاخص)، رسانه (توضیح)، لایهٔ طراحی (design_items/design_versions)،
 * فیلدهای سفارشی فرم‌ها، ارجاع درخواست‌ها، برگه‌های بایگانی‌شده. قابل تکرار است.
 */
use Ario\DB;
return static function (): void {
    $p = DB::$prefix;
    $has = static fn(string $t, string $c): bool => (int)DB::val('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', [$p . $t, $c]) > 0;
    $add = static function (string $t, string $c, string $def) use ($has): void { if (!$has($t, $c)) DB::exec("ALTER TABLE {p}$t ADD COLUMN $c $def"); };
    // مقاله: legacy_id تهی‌پذیر (مقالهٔ تازه از پنل شناسهٔ وردپرس ندارد)
    DB::exec('ALTER TABLE {p}articles MODIFY legacy_id INT UNSIGNED NULL');
    foreach ([['seo_title', 'VARCHAR(255) NULL'], ['seo_description', 'VARCHAR(500) NULL'], ['og_image', 'VARCHAR(500) NULL'], ['robots', 'VARCHAR(20) NULL'], ['hero_media_id', 'INT UNSIGNED NULL'],
        ['related_product_ids', 'VARCHAR(200) NULL'], ['related_article_ids', 'VARCHAR(200) NULL'], ['deleted_at', 'DATETIME NULL'], ['updated_by', 'INT UNSIGNED NULL'], ['admin_locked', 'TINYINT(1) NOT NULL DEFAULT 0'], ['version', 'INT UNSIGNED NOT NULL DEFAULT 1']] as [$c, $d]) $add('articles', $c, $d);
    foreach ([['description', 'VARCHAR(500) NOT NULL DEFAULT \'\''], ['title', 'VARCHAR(255) NOT NULL DEFAULT \'\'']] as [$c, $d]) $add('media', $c, $d);
    foreach ([['deleted_at', 'DATETIME NULL'], ['version', 'INT UNSIGNED NOT NULL DEFAULT 1'], ['menu_label', 'VARCHAR(120) NULL']] as [$c, $d]) $add('pages', $c, $d);
    foreach ([['assigned_to', 'INT UNSIGNED NULL'], ['form_key', 'VARCHAR(30) NULL']] as [$c, $d]) $add('leads', $c, $d);
    $add('authors', 'photo_media_id', 'INT UNSIGNED NULL');
    $add('topics', 'description', 'VARCHAR(500) NULL');
    $add('users', 'email', 'VARCHAR(160) NULL');
    DB::exec("CREATE TABLE IF NOT EXISTS {p}design_items (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        scope VARCHAR(10) NOT NULL,              -- global | template | record
        target VARCHAR(80) NOT NULL DEFAULT '',  -- '' | product | category | brand | article | page:12 ...
        kind VARCHAR(16) NOT NULL,               -- site | banner | sections
        state VARCHAR(8) NOT NULL DEFAULT 'live',-- live | draft
        data LONGTEXT NULL,
        version INT UNSIGNED NOT NULL DEFAULT 1,
        updated_by INT UNSIGNED NULL,
        updated_at DATETIME NOT NULL,
        UNIQUE KEY uq_design (scope, target, kind, state)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    DB::exec("CREATE TABLE IF NOT EXISTS {p}design_versions (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        scope VARCHAR(10) NOT NULL, target VARCHAR(80) NOT NULL DEFAULT '', kind VARCHAR(16) NOT NULL,
        version INT UNSIGNED NOT NULL, data LONGTEXT NULL, note VARCHAR(200) NOT NULL DEFAULT '',
        user_id INT UNSIGNED NULL, created_at DATETIME NOT NULL,
        KEY ix_dv (scope, target, kind, version)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    DB::exec("CREATE TABLE IF NOT EXISTS {p}form_fields (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        form_key VARCHAR(30) NOT NULL,           -- product | service | consult | agency
        name VARCHAR(40) NOT NULL,
        label VARCHAR(160) NOT NULL,
        type VARCHAR(12) NOT NULL DEFAULT 'text',-- text | textarea | select | tel | number | checkbox
        options VARCHAR(1000) NULL,              -- گزینه‌ها با خط جدید
        required TINYINT(1) NOT NULL DEFAULT 0,
        enabled TINYINT(1) NOT NULL DEFAULT 1,
        position INT NOT NULL DEFAULT 0,
        max_len INT UNSIGNED NOT NULL DEFAULT 300,
        UNIQUE KEY uq_ff (form_key, name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
