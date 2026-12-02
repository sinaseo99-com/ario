<?php
declare(strict_types=1);
namespace Ario;

/**
 * دفتر ثبت URL از منابع مرحله صفر. هیچ محتوایی نمی‌سازد و ریدایرکتی تولید نمی‌کند؛
 * فقط مقدار خام Permalink و Custom URI، وضعیت، تاریخ منبع و پرچم‌های بازبینی را نگه می‌دارد.
 * (ایمیل نویسنده و هر داده شخصی عمداً خوانده نمی‌شود.)
 */
final class Registry
{
    /** @return array<string,int> */
    public static function importWpCsv(string $file, string $sourceType): array
    {
        $rows = Importer::readCsv($file);
        $c = ['rows' => 0, 'same_path' => 0, 'different_path' => 0, 'n/a' => 0, 'date_1970' => 0, 'new' => 0, 'existing' => 0];
        foreach ($rows as $r) {
            $id = (string)($r['ID'] ?? '');
            $perm = (string)($r['Permalink'] ?? '');
            $uri = (string)($r['Custom URI'] ?? '');
            [$cmp, $note] = self::compare($perm, $uri);
            $date = (string)($r['Date'] ?? '');
            $flags = [];
            if (str_starts_with($date, '1970-')) { $flags[] = 'تاریخ منبع ۱۹۷۰ (مقدار حفظ شد؛ نیاز به بازبینی)'; $c['date_1970']++; }
            if ($note) $flags[] = $note;
            $kind = $sourceType === 'wp_page' ? (in_array($r['Template'] ?? '', ['cart', 'checkout', 'my-account', 'product'], true) ? 'woocommerce:' . $r['Template'] : 'page') : 'post';
            $hash = sha1($sourceType . '|' . $id . '|' . $perm);
            $exists = DB::val('SELECT id FROM {p}url_registry WHERE entry_hash = ?', [$hash]);
            DB::exec('INSERT INTO {p}url_registry (source_type, legacy_id, entry_hash, kind, title, path_raw, path_alt_raw, comparison, source_status, source_date, live_status, decision, notes, created_at)
                      VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)
                      ON DUPLICATE KEY UPDATE title = VALUES(title), path_alt_raw = VALUES(path_alt_raw), comparison = VALUES(comparison), source_status = VALUES(source_status), source_date = VALUES(source_date), notes = VALUES(notes)',
                [$sourceType, $id, $hash, $kind, mb_substr((string)($r['Title'] ?? ''), 0, 300), $perm, $uri !== '' ? $uri : null, $cmp, $r['Status'] ?? null, $date, 'unchecked', 'keep_existing', mb_substr(implode(' | ', $flags), 0, 500), DB::now()]);
            $c['rows']++; $c[$cmp] = ($c[$cmp] ?? 0) + 1; $c[$exists ? 'existing' : 'new']++;
            if (str_starts_with($date, '1970-')) DB::exec('INSERT INTO {p}review_flags (entity_type, entity_id, code, detail, created_at) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE detail = VALUES(detail)', [$sourceType, $id, 'date_1970', 'تاریخ منبع: ' . $date, DB::now()]);
            if ($cmp === 'different_path') DB::exec('INSERT INTO {p}review_flags (entity_type, entity_id, code, detail, created_at) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE detail = VALUES(detail)', [$sourceType, $id, 'permalink_vs_custom_uri', $note ?: 'Permalink ≠ Custom URI', DB::now()]);
        }
        return $c;
    }

    /** @return array{0:string,1:string} */
    public static function compare(string $permalink, string $customUri): array
    {
        if (trim($customUri) === '') return ['n/a', ''];
        $path = (string)(parse_url($permalink, PHP_URL_PATH) ?? '');
        $a = Text::nfc(trim(rawurldecode($path), '/'));
        $b = Text::nfc(trim(rawurldecode($customUri), '/'));
        if ($a === $b) return ['same_path', ''];
        if (preg_match('/[?&](p|page_id)=\d+/', $permalink)) return ['different_path', 'Permalink زیبا ندارد (?p=/?page_id=)؛ معمولاً پیش‌نویس'];
        $z = fn($s) => str_replace("\u{200c}", '', $s);
        if ($z($a) === $z($b)) return ['different_path', 'تفاوت فقط در نیم‌فاصله (ZWNJ)'];
        if (mb_strtolower($a) === mb_strtolower($b)) return ['different_path', 'تفاوت فقط در بزرگی/کوچکی حروف'];
        $strip = fn($s) => preg_replace('/[\p{Mn}\x{200c}،,.؛:!؟?«»"\'‌]+/u', '', $s) ?? $s;
        if ($strip($a) === $strip($b)) return ['different_path', 'تفاوت فقط در نشانه‌گذاری/اعراب/نیم‌فاصله'];
        return ['different_path', 'تفاوت محتوایی در مسیر'];
    }

    /** پیوندهای استخراج‌شده از HTML ذخیره‌شده خانه سایت فعلی (شاهد، نه تأیید پاسخ سرور) */
    public static function importHomepageLinks(string $file): array
    {
        $c = ['rows' => 0, 'new' => 0, 'double_slash' => 0];
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $url = trim($line);
            if (!preg_match('#^https?://(www\.)?ario\.co#i', $url)) continue;
            $path = (string)(parse_url($url, PHP_URL_PATH) ?? '/');
            $q = parse_url($url, PHP_URL_QUERY);
            $kind = match (true) {
                str_contains($url, '#') => 'anchor',
                $path === '' || $path === '/' => 'home',
                (bool)preg_match('#^/product/*$#', $path) && $q && str_contains((string)$q, 'filter_brand') => 'brand_filter',
                (bool)preg_match('#^/product/*$#', $path) => 'product_archive',
                str_starts_with($path, '/category/') => 'product_category',
                str_starts_with($path, '/product-tag/') => 'product_tag',
                str_starts_with($path, '/cat/') => 'blog_category',
                str_starts_with($path, '/author/') => 'author',
                (bool)preg_match('#^/\d{4}/\d{2}/#', $path) => 'date_archive',
                strcasecmp(trim($path, '/'), 'tour') === 0 => 'tour',
                in_array(trim($path, '/'), ['cart', 'checkout', 'my-account'], true) => 'woocommerce',
                (bool)preg_match('#^/(woodmain|kleiberit-adhesive-wood|leuco-wood-tools)/#', rawurldecode($path)) => 'product_or_category',
                default => 'other',
            };
            $notes = [];
            if (str_contains($path, '//')) { $notes[] = 'اسلش دوتایی در مسیر (لینک موجود در خانه)'; $c['double_slash']++; }
            if (strcmp(trim($path, '/'), 'Tour') === 0) $notes[] = 'T بزرگ (حروف اصلی حفظ شد)';
            if (in_array(trim($path, '/'), ['cart', 'checkout', 'my-account'], true) && !str_ends_with($path, '/')) $notes[] = 'بدون اسلش پایانی در لینک خانه';
            $full = $url;
            $hash = sha1('homepage_link||' . $full);
            $exists = DB::val('SELECT id FROM {p}url_registry WHERE entry_hash = ?', [$hash]);
            DB::exec('INSERT IGNORE INTO {p}url_registry (source_type, legacy_id, entry_hash, kind, title, path_raw, comparison, live_status, decision, notes, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                ['homepage_link', '', $hash, $kind, '', mb_substr($full, 0, 1000), 'n/a', 'unchecked', 'keep_existing', implode(' | ', $notes), DB::now()]);
            $c['rows']++; if (!$exists) $c['new']++;
        }
        return $c;
    }
}
