<?php
declare(strict_types=1);
/**
 * مجلهٔ آریو: نویسندگان، موضوعات، ستون‌های مقاله (نویسنده، زمان انتشار/به‌روزرسانی، زمان مطالعه) و دیدگاه مقاله.
 * قابل تکرار است: ستون/جدول موجود دوباره ساخته نمی‌شود و داده‌ها بدون تکرار همگام می‌شوند.
 */
use Ario\{DB, Journal};
return static function (): void {
    $p = DB::$prefix;
    $has = static fn(string $t, string $c): bool => (int)DB::val('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', [$p . $t, $c]) > 0;
    DB::exec("CREATE TABLE IF NOT EXISTS {p}authors (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        slug VARCHAR(80) NOT NULL,
        wp_id INT UNSIGNED DEFAULT NULL,
        name VARCHAR(160) NOT NULL,
        kind VARCHAR(14) NOT NULL DEFAULT 'person',
        bio TEXT DEFAULT NULL,
        photo VARCHAR(300) DEFAULT NULL,
        link_url VARCHAR(500) DEFAULT NULL,
        link_label VARCHAR(120) DEFAULT NULL,
        created_at DATETIME NOT NULL,
        UNIQUE KEY uq_author_slug (slug),
        UNIQUE KEY uq_author_wp (wp_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    DB::exec("CREATE TABLE IF NOT EXISTS {p}topics (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        slug VARCHAR(80) NOT NULL,
        name VARCHAR(160) NOT NULL,
        sort_order INT NOT NULL DEFAULT 0,
        UNIQUE KEY uq_topic_slug (slug)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    DB::exec("CREATE TABLE IF NOT EXISTS {p}article_topics (
        article_id INT UNSIGNED NOT NULL,
        topic_id INT UNSIGNED NOT NULL,
        PRIMARY KEY (article_id, topic_id),
        KEY ix_at_topic (topic_id, article_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    DB::exec("CREATE TABLE IF NOT EXISTS {p}newsletter (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        email_hash CHAR(40) NOT NULL,
        email VARCHAR(190) NOT NULL,
        status VARCHAR(10) NOT NULL DEFAULT 'pending',
        ip_hash CHAR(40) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL,
        UNIQUE KEY uq_nl_email (email_hash)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    foreach ([
        'author_wp_id' => 'INT UNSIGNED DEFAULT NULL', 'author_id' => 'INT UNSIGNED DEFAULT NULL', 'published_at' => 'DATETIME DEFAULT NULL',
        'modified_source' => 'VARCHAR(30) DEFAULT NULL', 'reading_min' => 'SMALLINT UNSIGNED DEFAULT NULL',
    ] as $col => $def) if (!$has('articles', $col)) DB::exec("ALTER TABLE {p}articles ADD COLUMN $col $def");
    $idx = (int)DB::val("SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = 'ix_article_feed'", [$p . 'articles']);
    if (!$idx) DB::exec('ALTER TABLE {p}articles ADD KEY ix_article_feed (status, published_at, legacy_id)');
    // دیدگاه‌های ثبت‌شده در خود سایت شناسهٔ وردپرسی ندارند (NULL)، اما درون‌ریزی دوباره همچنان با legacy_id تکراری نمی‌سازد
    DB::exec('ALTER TABLE {p}comments MODIFY legacy_id INT UNSIGNED DEFAULT NULL');
    if (!$has('comments', 'ip_hash')) DB::exec("ALTER TABLE {p}comments ADD COLUMN ip_hash CHAR(40) NOT NULL DEFAULT ''");
    if (!$has('comments', 'origin')) DB::exec("ALTER TABLE {p}comments ADD COLUMN origin VARCHAR(8) NOT NULL DEFAULT 'import'");
    Journal::seedAuthorsTopics();
    Journal::syncAll();
    \Ario\Cache::bump();
};
