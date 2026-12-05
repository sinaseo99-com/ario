<?php
declare(strict_types=1);
namespace Ario;

/**
 * مهاجرت مرحله‌ای از «بسته خصوصی» (ساخته‌شده روی مک با tools/mac/ario-pack.py) به CMS.
 *  - هر مرحله فایل NDJSON خودش را با مکان بایت (cursor_pos) می‌خواند؛ پس از هر قطعه موفق مکان ذخیره می‌شود.
 *  - قطع‌شدن و ادامه، و اجرای دوباره از صفر، رکورد یا رابطهٔ تکراری نمی‌سازد (کلید: شناسهٔ منبع).
 *  - بسته و گزارش‌ها در پوشهٔ خصوصی (config: private_dir) بیرون از ریشهٔ وب می‌مانند.
 */
final class Migration
{
    public const FORMAT = 'ario-migration/1';
    public const STEPS = [
        'verify' => 'بازکردن و بررسی بسته',
        'products' => 'محصولات',
        'variations' => 'تنوع‌های محصول',
        'articles' => 'نوشته‌ها',
        'pages' => 'برگه‌ها',
        'comments' => 'دیدگاه‌ها',
        'redirects' => 'ریدایرکت‌ها',
        'terms' => 'دسته‌ها، برندها و برچسب‌ها',
        'files' => 'کپی رسانه و PDF',
        'finalize' => 'نمایه جست‌وجو و بررسی پیوندها',
    ];
    private const FILE = ['products' => 'products.ndjson', 'variations' => 'products.ndjson', 'articles' => 'articles.ndjson', 'pages' => 'pages.ndjson', 'comments' => 'comments.ndjson',
        'redirects' => 'redirects.ndjson', 'terms' => 'terms.ndjson', 'files' => 'media.ndjson'];
    private const EXT_OK = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf'];

    // ───────── مسیرها
    public static function dir(): string
    {
        $d = (string)Config::get('private_dir', '');
        if ($d === '' || !is_dir($d)) $d = ARIO_STORAGE . '/migration';
        return rtrim($d, '/');
    }
    public static function incoming(): string { return self::ensure(self::dir() . '/incoming'); }
    public static function pkg(): string { return self::dir() . '/package'; }
    public static function reports(): string { return self::ensure(self::dir() . '/reports'); }
    private static function ensure(string $d): string
    {
        if (!is_dir($d)) @mkdir($d, 0750, true);
        if (!is_file(self::dir() . '/.htaccess')) @file_put_contents(self::dir() . '/.htaccess', "Require all denied\n");
        return $d;
    }
    public static function insideWebRoot(): bool
    {
        $root = rtrim(str_replace('\\', '/', (string)(realpath(ARIO_ROOT) ?: ARIO_ROOT)), '/') . '/';
        $d = rtrim(str_replace('\\', '/', (string)(realpath(self::dir()) ?: self::dir())), '/') . '/';
        return str_starts_with($d, $root);
    }
    public static function manifest(): ?array
    {
        $f = self::pkg() . '/manifest.json';
        $m = is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
        return is_array($m) ? $m : null;
    }
    public static function mediaSource(): string
    {
        $v = trim((string)Settings::get('media_source', ''));
        return rtrim($v !== '' ? $v : (string)Config::get('media_source', ''), '/');
    }

    // ───────── وضعیت مرحله‌ها
    public static function steps(): array
    {
        $rows = array_column(DB::all('SELECT * FROM {p}migration_steps'), null, 'step');
        $out = [];
        foreach (self::STEPS as $k => $label) $out[$k] = ($rows[$k] ?? ['step' => $k, 'state' => 'pending', 'cursor_pos' => 0, 'total' => 0, 'done_count' => 0, 'message' => '']) + ['label' => $label];
        return $out;
    }
    private static function setStep(string $step, array $f): void
    {
        $f['updated_at'] = DB::now();
        if (DB::val('SELECT step FROM {p}migration_steps WHERE step = ?', [$step])) DB::update('migration_steps', $f, 'step = ?', [$step]);
        else DB::insert('migration_steps', ['step' => $step, 'started_at' => DB::now()] + $f);
    }
    public static function reset(string $step): void
    {
        if (!isset(self::STEPS[$step])) throw new \InvalidArgumentException('مرحله نامعتبر');
        self::setStep($step, ['state' => 'pending', 'cursor_pos' => 0, 'done_count' => 0, 'message' => '']);
    }
    public static function item(string $step, string $legacy, string $action, string $type = '', ?int $id = null, string $msg = ''): void
    {
        DB::exec('INSERT INTO {p}migration_items (step, legacy_id, action, entity_type, entity_id, message, updated_at) VALUES (?,?,?,?,?,?,?)
                  ON DUPLICATE KEY UPDATE action = VALUES(action), entity_type = VALUES(entity_type), entity_id = VALUES(entity_id), message = VALUES(message), updated_at = VALUES(updated_at)',
            [$step, mb_substr($legacy, 0, 60), $action, $type, $id, mb_substr($msg, 0, 480), DB::now()]);
    }
    private static function flag(string $type, string $id, string $code, string $detail): void
    {
        DB::exec('INSERT INTO {p}review_flags (entity_type, entity_id, code, detail, created_at) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE detail = VALUES(detail)', [$type, $id, $code, mb_substr($detail, 0, 480), DB::now()]);
    }

    // ───────── اجرای یک قطعه از یک مرحله
    /** @return array{step:string,state:string,done_count:int,total:int,message:string} */
    public static function run(string $step, int $budgetMs = 5000): array
    {
        if (!isset(self::STEPS[$step])) throw new \InvalidArgumentException('مرحله نامعتبر');
        @set_time_limit(60);
        try {
            match ($step) {
                'verify' => self::verify(),
                'finalize' => self::finalize(),
                default => self::stream($step, $budgetMs),
            };
        } catch (\Throwable $e) {
            self::setStep($step, ['state' => 'failed', 'message' => mb_substr($e->getMessage(), 0, 480)]);
        }
        $r = DB::one('SELECT * FROM {p}migration_steps WHERE step = ?', [$step]);
        return ['step' => $step, 'state' => $r['state'], 'done_count' => (int)$r['done_count'], 'total' => (int)$r['total'], 'message' => (string)$r['message']];
    }

    // ───────── بازکردن و تأیید بسته
    public static function verify(): void
    {
        $zip = self::latestZip();
        if (!$zip) throw new \RuntimeException('فایل بسته در پوشهٔ ورودی پیدا نشد: ' . self::incoming());
        if (!class_exists(\ZipArchive::class)) throw new \RuntimeException('افزونهٔ zip فعال نیست.');
        self::setStep('verify', ['state' => 'running', 'message' => 'در حال بازکردن ' . basename($zip)]);
        $za = new \ZipArchive();
        if ($za->open($zip) !== true) throw new \RuntimeException('فایل ZIP باز نشد (ناقص یا خراب).');
        $tmp = self::dir() . '/package.tmp';
        self::rrmdir($tmp); @mkdir($tmp, 0750, true);
        $allowed = ['manifest.json', 'products.ndjson', 'articles.ndjson', 'pages.ndjson', 'comments.ndjson', 'redirects.ndjson', 'terms.ndjson', 'media.ndjson', 'report.json'];
        for ($i = 0; $i < $za->numFiles; $i++) {
            $n = (string)$za->getNameIndex($i);
            $base = basename($n);
            if (str_ends_with($n, '/')) continue;
            if (!in_array($base, $allowed, true) || str_contains($n, '..')) { $za->close(); throw new \RuntimeException('فایل ناشناخته در بسته: ' . $n); }
            $in = $za->getStream($n); $out = fopen($tmp . '/' . $base, 'wb');
            if (!$in || !$out) throw new \RuntimeException('خواندن ' . $n . ' ممکن نیست');
            stream_copy_to_stream($in, $out); fclose($in); fclose($out);
        }
        $za->close();
        $m = json_decode((string)@file_get_contents($tmp . '/manifest.json'), true);
        if (!is_array($m) || ($m['format'] ?? '') !== self::FORMAT) throw new \RuntimeException('قالب بسته با این نسخهٔ CMS سازگار نیست (انتظار: ' . self::FORMAT . ').');
        foreach (($m['files'] ?? []) as $name => $info) {
            $f = $tmp . '/' . basename((string)$name);
            if (!is_file($f)) throw new \RuntimeException('فایل ' . $name . ' در بسته نیست.');
            if (hash_file('sha256', $f) !== ($info['sha256'] ?? '')) throw new \RuntimeException('اثر انگشت ' . $name . ' با manifest نمی‌خواند؛ بسته را دوباره بسازید/آپلود کنید.');
        }
        self::rrmdir(self::pkg());
        rename($tmp, self::pkg());
        $rows = 0; foreach (($m['files'] ?? []) as $info) $rows += (int)($info['rows'] ?? 0);
        // بسته جدید ← مراحل داده از صفر (اما رکوردهای قبلی با شناسهٔ منبع به‌روز می‌شوند، نه تکرار)
        $newSha = hash_file('sha256', $zip);
        if (Settings::get('migration_pkg_sha') !== $newSha) foreach (array_keys(self::STEPS) as $s) if ($s !== 'verify') self::reset($s);
        Settings::set('migration_pkg_sha', $newSha);
        self::setStep('verify', ['state' => 'done', 'total' => $rows, 'done_count' => $rows, 'message' => 'بسته تأیید شد: ' . ($m['counts']['summary'] ?? $rows . ' ردیف')]);
    }
    public static function latestZip(): ?string
    {
        $z = glob(self::incoming() . '/*.zip') ?: [];
        usort($z, fn($a, $b) => filemtime($b) <=> filemtime($a));
        return $z[0] ?? null;
    }
    private static function rrmdir(string $d): void
    {
        if (!is_dir($d)) return;
        foreach (scandir($d) ?: [] as $x) if ($x !== '.' && $x !== '..') { $p = $d . '/' . $x; is_dir($p) ? self::rrmdir($p) : @unlink($p); }
        @rmdir($d);
    }

    // ───────── حلقهٔ مشترک خواندن NDJSON
    private static function stream(string $step, int $budgetMs): void
    {
        $m = self::manifest();
        if (!$m) throw new \RuntimeException('ابتدا مرحلهٔ «بازکردن و بررسی بسته» را اجرا کنید.');
        $name = self::FILE[$step];
        $file = self::pkg() . '/' . $name;
        $total = (int)($m['files'][$name]['rows'] ?? 0);
        $st = DB::one('SELECT * FROM {p}migration_steps WHERE step = ?', [$step]);
        if ($st && $st['state'] === 'done') return;
        if ($step === 'files') self::filesPreflight($st);
        $cursor = $st ? (int)$st['cursor_pos'] : 0; $done = $st ? (int)$st['done_count'] : 0;
        self::setStep($step, ['state' => 'running', 'total' => $total, 'message' => '']);
        if (!is_file($file)) { self::setStep($step, ['state' => 'done', 'total' => 0, 'message' => 'فایلی در بسته نیست']); return; }
        $fh = fopen($file, 'rb'); fseek($fh, $cursor);
        $t0 = microtime(true); $sinceSave = 0; $eof = true;
        $handler = 'h' . ucfirst($step);
        while (($line = fgets($fh)) !== false) {
            $pos = ftell($fh);
            $line = trim($line);
            if ($line !== '') {
                $rec = json_decode($line, true);
                if (!is_array($rec)) self::item($step, 'line@' . $cursor, 'failed', '', null, 'خط JSON نامعتبر');
                else {
                    try { self::$handler($rec); }
                    catch (\Throwable $e) { self::item($step, self::legacyOf($step, $rec), 'failed', '', null, $e->getMessage()); }
                }
                $done++; $sinceSave++;
            }
            $cursor = $pos;
            if ($sinceSave >= 20) { self::setStep($step, ['cursor_pos' => $cursor, 'done_count' => $done]); $sinceSave = 0; }
            if ((microtime(true) - $t0) * 1000 > $budgetMs) { $eof = false; break; }
        }
        if ($eof === false && fgets($fh) === false) $eof = true;
        fclose($fh);
        if ($eof) {
            self::setStep($step, ['state' => 'done', 'cursor_pos' => $cursor, 'done_count' => $done, 'message' => '']);
            self::afterStep($step);
        } else self::setStep($step, ['state' => 'running', 'cursor_pos' => $cursor, 'done_count' => $done]);
    }
    private static function legacyOf(string $step, array $rec): string
    {
        return (string)($rec['row']['شناسه'] ?? $rec['row']['ID'] ?? $rec['id'] ?? $rec['term_id'] ?? $rec['rel'] ?? $rec['from'] ?? '?');
    }
    private static function afterStep(string $step): void
    {
        if ($step === 'products') {
            (new Importer())->resolveCategoryPaths();
            $rp = DB::val('SELECT id FROM {p}products WHERE legacy_id = 41802 AND admin_locked = 0');
            if ($rp && !DB::val('SELECT COUNT(*) FROM {p}product_blocks WHERE product_id = ?', [$rp])) Rich::applyFile((int)$rp, ARIO_APP . '/seed/product-41802-rich.json');
            Rich::defaultFaqs(); Seed::landings(); Search::reindex(); Cache::bump();
        }
        if (in_array($step, ['articles', 'pages', 'comments', 'terms'], true)) Cache::bump();
    }

    // ───────── مرحله‌ها
    private static function hProducts(array $rec): void
    {
        static $imp = null; $imp ??= new Importer();
        $r = $rec['row']; $meta = $rec['meta'] ?? [];
        $lid = (string)($r['شناسه'] ?? '');
        if (($r['نوع'] ?? '') === 'variation') { self::item('products', $lid, 'skipped', 'product', null, 'تنوع جداگانه؛ در مرحلهٔ تنوع‌ها'); return; }
        [$act, $pid, $msg] = $imp->importRecord($r);
        if ($pid) {
            $set = [];
            $locked = (int)DB::val('SELECT admin_locked FROM {p}products WHERE id = ?', [$pid]);
            if (!$locked) {
                $set['tag_names'] = mb_substr(implode('، ', (array)($meta['tags'] ?? [])), 0, 500) ?: null;
                $set['seo_canonical'] = ($meta['canonical'] ?? '') !== '' ? mb_substr((string)$meta['canonical'], 0, 1000) : null;
                if (($meta['seo_description'] ?? '') !== '') $set['seo_description'] = mb_substr((string)$meta['seo_description'], 0, 500);
                if (($meta['seo_title'] ?? '') !== '') $set['seo_title'] = mb_substr((string)$meta['seo_title'], 0, 255);
                if (!empty($meta['date']) && !str_starts_with((string)$meta['date'], '0000')) $set['source_date'] = $meta['date'];
                DB::update('products', $set, 'id = ?', [$pid]);
            }
            if (!empty($meta['uri_derived'])) self::flag('product', $lid, 'uri_derived', 'Custom URI در منبع نبود؛ مسیر از ساختار پیوند یکتا ساخته شد');
            if (!empty($meta['password'])) self::flag('product', $lid, 'password_protected', 'محصول در وردپرس رمزدار بود؛ پیش‌نویس منتقل شد');
        }
        $final = $act === 'skipped_locked' ? 'skipped' : $act;
        $review = ($r['منتشر شده'] ?? '') === '-1' ? ' · خصوصی در منبع ← پیش‌نویس' : '';
        self::item('products', $lid, $final, 'product', $pid, trim($msg . $review));
    }

    private static function hVariations(array $rec): void
    {
        $lid = (string)($rec['row']['شناسه'] ?? '');
        $vars = $rec['variations'] ?? [];
        if (!$vars) return;
        $pid = (int)DB::val('SELECT id FROM {p}products WHERE legacy_id = ?', [(int)$lid]);
        if (!$pid) { foreach ($vars as $v) self::item('variations', (string)$v['id'], 'failed', 'variation', null, 'محصول مادر ' . $lid . ' در CMS نیست'); return; }
        foreach ($vars as $i => $v) {
            $data = ['product_id' => $pid, 'sku' => ($v['sku'] ?? '') !== '' ? mb_substr((string)$v['sku'], 0, 100) : null, 'status' => ($v['status'] ?? '') === 'publish' ? 'published' : 'draft',
                'attrs' => json_encode($v['attrs'] ?? [], JSON_UNESCAPED_UNICODE), 'image_url' => ($v['image'] ?? '') !== '' ? mb_substr((string)$v['image'], 0, 1000) : null, 'position' => (int)($v['order'] ?? $i)];
            $ex = DB::val('SELECT id FROM {p}product_variations WHERE legacy_id = ?', [(int)$v['id']]);
            if ($ex) { DB::update('product_variations', $data, 'id = ?', [$ex]); $act = 'updated'; }
            else { $ex = DB::insert('product_variations', $data + ['legacy_id' => (int)$v['id']]); $act = 'created'; }
            self::item('variations', (string)$v['id'], $act, 'variation', (int)$ex);
        }
    }

    private static function hArticles(array $rec): void
    {
        static $imp = null; $imp ??= new ArticleImporter();
        $r = $rec['row']; $meta = $rec['meta'] ?? [];
        $lid = (string)($r['ID'] ?? '');
        [$act, $id, $msg] = $imp->importRecord($r);
        if ($id) {
            DB::update('articles', ['seo_canonical' => ($meta['canonical'] ?? '') !== '' ? mb_substr((string)$meta['canonical'], 0, 1000) : null,
                'seo_title' => ($meta['seo_title'] ?? '') !== '' ? mb_substr((string)$meta['seo_title'], 0, 255) : null,
                'seo_description' => ($meta['seo_description'] ?? '') !== '' ? mb_substr((string)$meta['seo_description'], 0, 500) : null], 'id = ?', [$id]);
            if (!empty($meta['uri_derived'])) self::flag('article', $lid, 'uri_derived', 'Custom URI در منبع نبود؛ مسیر از ساختار پیوند یکتا ساخته شد');
        }
        $src = (string)($r['Status'] ?? '');
        self::item('articles', $lid, $act, 'article', $id, trim($msg . ($src !== 'publish' ? ' · وضعیت منبع: ' . $src : '')));
    }

    private static function hPages(array $rec): void
    {
        $r = $rec['row']; $meta = $rec['meta'] ?? [];
        $lid = (string)($r['ID'] ?? ''); $title = trim((string)($r['Title'] ?? '')); $uri = trim((string)($r['Custom URI'] ?? ''));
        $status = ($r['Status'] ?? '') === 'publish' ? 'published' : 'draft';
        $html = Sanitizer::clean(str_replace('\n', "\n", (string)($r['Content'] ?? '')));
        $design = DB::one("SELECT id, page_key, title FROM {p}pages WHERE source_legacy_id = ? AND locale = 'fa' LIMIT 1", [$lid]);
        if (!empty($meta['system']) && !$design) { self::item('pages', $lid, 'skipped', 'page', null, 'صفحهٔ سیستمی ووکامرس (' . $meta['system'] . ') بدون معادل در طرح'); return; }
        if ($design) {
            // یک صفحهٔ نهایی: طرح Refined Plus + داده واقعی؛ متن قدیمی برای بازبینی نگه داشته می‌شود، نه جایگزین قالب
            self::legacy('page', (int)$lid, $title, (string)($r['Status'] ?? ''), $uri, 'design_page_kept', $html, (int)$design['id']);
            $note = '';
            if ($uri !== '') {
                $h = Text::pathHash($uri); $pl = DB::one('SELECT target_type, target_id FROM {p}permalinks WHERE path_hash = ?', [$h]);
                if (!$pl) { DB::insert('permalinks', ['path_hash' => $h, 'path_key' => Text::pathKey($uri), 'path_raw' => $uri, 'target_type' => 'page', 'target_id' => (int)$design['id'], 'is_canonical' => 0, 'created_at' => DB::now()]); $note = 'مسیر منبع به‌عنوان نام دیگر ثبت شد'; }
                elseif ($pl['target_type'] !== 'page' || (int)$pl['target_id'] !== (int)$design['id']) { self::flag('page', $lid, 'path_conflict', 'مسیر ' . $uri . ' برای موجودیت دیگری ثبت است'); $note = 'تعارض مسیر'; }
            }
            if (($meta['canonical'] ?? '') !== '') DB::update('pages', ['seo_canonical' => mb_substr((string)$meta['canonical'], 0, 1000)], 'id = ?', [$design['id']]);
            self::item('pages', $lid, 'matched', 'page', (int)$design['id'], 'با صفحهٔ طرح «' . $design['title'] . '» یکی شد؛ متن قدیمی در «محتوای قدیمی» ذخیره شد' . ($note ? ' · ' . $note : ''));
            return;
        }
        if ($title === '' || $uri === '') throw new \RuntimeException('عنوان یا مسیر خالی');
        $key = 'wp-' . $lid;
        $ex = DB::one("SELECT id FROM {p}pages WHERE page_key = ? AND locale = 'fa'", [$key]);
        $data = ['title' => mb_substr($title, 0, 255), 'seo_title' => ($meta['seo_title'] ?? '') !== '' ? mb_substr((string)$meta['seo_title'], 0, 255) : null, 'seo_description' => ($meta['seo_description'] ?? '') !== '' ? mb_substr((string)$meta['seo_description'], 0, 500) : null,
            'status' => $status, 'template' => 'page', 'source_legacy_id' => $lid, 'seo_canonical' => ($meta['canonical'] ?? '') !== '' ? mb_substr((string)$meta['canonical'], 0, 1000) : null, 'updated_at' => DB::now()];
        $act = 'created';
        if ($ex) { $id = (int)$ex['id']; DB::update('pages', $data, 'id = ?', [$id]); $act = 'updated'; }
        else $id = DB::insert('pages', $data + ['page_key' => $key, 'locale' => 'fa']);
        $block = DB::val("SELECT id FROM {p}page_blocks WHERE page_id = ? AND block_key = 'content'", [$id]);
        $bd = json_encode(['html' => '<section class="page-legacy">' . $html . '</section>'], JSON_UNESCAPED_UNICODE);
        if ($block) DB::update('page_blocks', ['data' => $bd], 'id = ?', [$block]);
        else DB::insert('page_blocks', ['page_id' => $id, 'position' => 0, 'block_key' => 'content', 'type' => 'html_static', 'label' => 'محتوای صفحه', 'enabled' => 1, 'data' => $bd, 'schema_version' => 1]);
        $h = Text::pathHash($uri); $pl = DB::one('SELECT target_type, target_id FROM {p}permalinks WHERE path_hash = ?', [$h]);
        if (!$pl) DB::insert('permalinks', ['path_hash' => $h, 'path_key' => Text::pathKey($uri), 'path_raw' => $uri, 'target_type' => 'page', 'target_id' => $id, 'is_canonical' => 1, 'created_at' => DB::now()]);
        elseif ($pl['target_type'] !== 'page' || (int)$pl['target_id'] !== $id) throw new \RuntimeException('تعارض مسیر: ' . $uri);
        self::legacy('page', (int)$lid, $title, (string)($r['Status'] ?? ''), $uri, 'imported_unplaced', $html, $id);
        self::flag('page', $lid, 'legacy_page_unplaced', 'برگه در طرح منتخب معادل ندارد؛ با HTML قدیمی منتقل شد. جانمایی در قالب Refined Plus نیاز به بازبینی دارد.');
        if (!DB::val('SELECT id FROM {p}page_revisions WHERE page_id = ?', [$id])) Revisions::snapshot($id, 'ورود از وردپرس');
        self::item('pages', $lid, $act, 'page', $id, 'برای بازبینی: ' . ($status === 'published' ? 'منتشرشده' : 'پیش‌نویس'));
    }
    private static function legacy(string $type, int $lid, string $title, string $status, string $path, string $reason, string $html, ?int $pageId): void
    {
        DB::exec('INSERT INTO {p}legacy_content (entity_type, legacy_id, title, status, path_raw, reason, html, target_page_id, created_at) VALUES (?,?,?,?,?,?,?,?,?)
                  ON DUPLICATE KEY UPDATE title = VALUES(title), status = VALUES(status), path_raw = VALUES(path_raw), reason = VALUES(reason), html = VALUES(html), target_page_id = VALUES(target_page_id)',
            [$type, $lid, mb_substr($title, 0, 400), $status, $path ?: null, $reason, $html, $pageId, DB::now()]);
    }

    private static function hComments(array $rec): void
    {
        $lid = (string)$rec['id'];
        $type = match ($rec['post_type'] ?? '') { 'product' => 'product', 'post' => 'article', 'page' => 'page', default => '' };
        if ($type === '') { self::item('comments', $lid, 'skipped', 'comment', null, 'نوع محتوای ' . ($rec['post_type'] ?? '?') . ' پشتیبانی نمی‌شود'); return; }
        $tid = (int)match ($type) {
            'product' => DB::val('SELECT id FROM {p}products WHERE legacy_id = ?', [(int)$rec['post']]),
            'article' => DB::val('SELECT id FROM {p}articles WHERE legacy_id = ?', [(int)$rec['post']]),
            default => DB::val('SELECT id FROM {p}pages WHERE source_legacy_id = ?', [(string)$rec['post']]),
        };
        if (!$tid) { self::item('comments', $lid, 'failed', 'comment', null, 'محتوای مقصد (' . $type . ' ' . $rec['post'] . ') در CMS نیست'); return; }
        $approved = (string)($rec['approved'] ?? '0');
        $data = ['target_type' => $type, 'target_id' => $tid, 'parent_legacy_id' => (int)($rec['parent'] ?? 0), 'author_name' => mb_substr((string)($rec['author'] ?? ''), 0, 160),
            'body' => Sanitizer::clean((string)($rec['content'] ?? '')), 'rating' => isset($rec['rating']) && $rec['rating'] !== null ? (int)$rec['rating'] : null,
            'status' => $approved === '1' ? 'approved' : 'hold', 'source_date' => (string)($rec['date'] ?? '')];
        $ex = DB::val('SELECT id FROM {p}comments WHERE legacy_id = ?', [(int)$rec['id']]);
        if ($ex) { DB::update('comments', $data, 'id = ?', [$ex]); $act = 'updated'; }
        else { $ex = DB::insert('comments', $data + ['legacy_id' => (int)$rec['id'], 'created_at' => DB::now()]); $act = 'created'; }
        self::item('comments', $lid, $act, 'comment', (int)$ex, $approved === '1' ? '' : 'در انتظار تأیید (نمایش داده نمی‌شود)');
    }

    private static function hRedirects(array $rec): void
    {
        $id = (string)($rec['source'] ?? 'r') . ':' . substr(sha1(json_encode($rec)), 0, 12);
        $from = (string)($rec['from'] ?? ''); $to = (string)($rec['to'] ?? ''); $code = (int)($rec['code'] ?? 301);
        if (!empty($rec['regex'])) { self::item('redirects', $id, 'review', 'redirect', null, 'قاعدهٔ regex؛ خودکار منتقل نشد: ' . $from); return; }
        if (!in_array($code, [301, 302, 307, 308], true)) { self::item('redirects', $id, 'review', 'redirect', null, 'کد ' . $code . ' پشتیبانی نمی‌شود: ' . $from); return; }
        $from = '/' . trim(rawurldecode((string)(parse_url($from, PHP_URL_PATH) ?? $from)), '/') . '/';
        $hosts = Base::hosts() ?: ['ario.co', 'www.ario.co'];
        if (preg_match('#^https?://([^/]+)(/.*)?$#i', $to, $m)) { if (in_array(strtolower($m[1]), $hosts, true)) $to = $m[2] ?? '/'; }
        if ($to === '' || ($from === '//' || $from === '/')) { self::item('redirects', $id, 'review', 'redirect', null, 'مبدأ یا مقصد خالی'); return; }
        $h = Text::pathHash($from);
        if (DB::val('SELECT id FROM {p}permalinks WHERE path_hash = ?', [$h]) || Text::pathKey($from) === '') { self::item('redirects', $id, 'review', 'redirect', null, 'مبدأ همان مسیر یک صفحهٔ زندهٔ CMS است؛ منتقل نشد: ' . $from); return; }
        $ex = DB::val('SELECT id FROM {p}redirects WHERE from_hash = ?', [$h]);
        $data = ['from_path' => mb_substr($from, 0, 700), 'to_path' => mb_substr($to, 0, 700), 'code' => $code, 'enabled' => 1, 'note' => 'مهاجرت: ' . ($rec['source'] ?? '')];
        if ($ex) { DB::update('redirects', $data, 'id = ?', [$ex]); $act = 'updated'; } else { $ex = DB::insert('redirects', $data + ['from_hash' => $h, 'created_at' => DB::now()]); $act = 'created'; }
        self::item('redirects', $id, $act, 'redirect', (int)$ex);
    }

    private static function hTerms(array $rec): void
    {
        $lid = ($rec['taxonomy'] ?? '?') . ':' . ($rec['term_id'] ?? '?'); $tax = (string)($rec['taxonomy'] ?? '');
        if ($tax === 'product_cat') {
            $cat = DB::one('SELECT id FROM {p}categories WHERE path_hash = ?', [sha1((string)$rec['path_names'])]);
            if (!$cat) { self::item('terms', $lid, 'noted', 'category', null, 'دستهٔ بدون محصول در CMS (' . $rec['path_names'] . ')؛ فقط در گزارش'); return; }
            $base = trim((string)(self::manifest()['category_base'] ?? 'category'), '/');
            $path = ($base !== '' ? $base . '/' : '') . trim((string)$rec['path_slugs'], '/');
            $other = DB::val('SELECT id FROM {p}categories WHERE public_path = ? AND id <> ?', [$path, $cat['id']]);
            if ($other) { self::item('terms', $lid, 'review', 'category', (int)$cat['id'], 'مسیر ' . $path . ' برای دستهٔ دیگری ثبت است'); return; }
            DB::update('categories', ['public_path' => $path, 'path_status' => 'source_terms'], 'id = ?', [$cat['id']]);
            // آدرس قدیمی دسته (بدون پیشوند /category/، مثل /woodmain/panel-dividing-saw/) → ۳۰۱ به آدرس تازه
            $old = '/' . trim((string)$rec['path_slugs'], '/') . '/';
            if ($old !== '//' && trim($old, '/') !== $path) {
                $oh = Text::pathHash($old);
                if (!DB::val('SELECT id FROM {p}permalinks WHERE path_hash = ?', [$oh])) {
                    $d = ['from_path' => mb_substr($old, 0, 700), 'to_path' => '/' . $path . '/', 'code' => 301, 'enabled' => 1, 'note' => 'مهاجرت: آدرس قدیمی دسته'];
                    $rx = DB::val('SELECT id FROM {p}redirects WHERE from_hash = ?', [$oh]);
                    if ($rx) DB::update('redirects', $d, 'id = ?', [$rx]); else DB::insert('redirects', $d + ['from_hash' => $oh, 'created_at' => DB::now()]);
                }
            }
            self::item('terms', $lid, 'updated', 'category', (int)$cat['id'], $path);
            return;
        }
        if ($tax === 'pwb-brand' || $tax === 'product_brand') {
            $n = mb_strtolower(trim((string)$rec['name']));
            $b = DB::one('SELECT id FROM {p}brands WHERE LOWER(name_fa) = ? OR LOWER(name_latin) = ? OR slug = ?', [$n, $n, (string)$rec['slug']]);
            if ($b) self::item('terms', $lid, 'matched', 'brand', (int)$b['id'], (string)$rec['name']);
            else { self::item('terms', $lid, 'review', 'brand', null, 'برند «' . $rec['name'] . '» در فهرست برندهای CMS نیست'); self::flag('brand', (string)$rec['term_id'], 'brand_term_unmapped', 'برند «' . $rec['name'] . '» از وردپرس معادل ندارد'); }
            return;
        }
        self::item('terms', $lid, 'noted', 'term', null, $tax . ': ' . $rec['name'] . ' (' . (int)($rec['count'] ?? 0) . ')');
    }

    // ───────── کپی رسانه
    private static function filesPreflight(?array $st): void
    {
        if ($st && (int)$st['cursor_pos'] > 0) return;
        $src = self::mediaSource();
        if ($src === '') throw new \RuntimeException('پوشهٔ منبع رسانه تنظیم نشده است (تنظیمات مهاجرت ← مسیر wp-content/uploads).');
        if (!is_dir($src) || !is_readable($src)) throw new \RuntimeException('پوشهٔ منبع رسانه خوانده نمی‌شود: ' . $src . ' — راه جایگزین: بکاپ خصوصی uploads را در همین سرور باز کنید (راهنما).');
        $dest = MediaImporter::legacyDir(); if (!is_dir($dest)) @mkdir($dest, 0755, true);
        $need = 0; $fh = fopen(self::pkg() . '/media.ndjson', 'rb');
        while ($fh && ($l = fgets($fh)) !== false) { $r = json_decode($l, true); $f = $src . '/' . ($r['rel'] ?? '#'); if (is_file($f) && !is_file($dest . '/' . $r['rel'])) $need += (int)filesize($f); }
        if ($fh) fclose($fh);
        $free = (int)@disk_free_space($dest);
        if ($free > 0 && $need * 1.05 > $free) throw new \RuntimeException('فضای آزاد کافی نیست: نیاز ' . round($need / 1048576) . ' مگابایت، آزاد ' . round($free / 1048576) . ' مگابایت.');
    }
    private static function hFiles(array $rec): void
    {
        $rel = (string)($rec['rel'] ?? '');
        $hash = sha1($rel);
        $set = function (string $state, ?int $bytes, string $msg) use ($rel, $hash) {
            DB::exec('INSERT INTO {p}migration_files (rel_path, rel_hash, state, bytes, message, updated_at) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE state = VALUES(state), bytes = VALUES(bytes), message = VALUES(message), updated_at = VALUES(updated_at)',
                [mb_substr($rel, 0, 700), $hash, $state, $bytes, mb_substr($msg, 0, 300), DB::now()]);
            self::item('files', $hash, match ($state) { 'copied', 'downloaded' => 'created', 'existing' => 'unchanged', 'missing', 'unreadable' => 'review', default => 'skipped' }, 'file', null, $state . ($msg !== '' ? ' · ' . $msg : ''));
        };
        if ($rel === '' || str_contains($rel, '..') || $rel[0] === '/' || str_contains($rel, "\0")) { $set('rejected', null, 'مسیر نامعتبر'); return; }
        if (!in_array(strtolower(pathinfo($rel, PATHINFO_EXTENSION)), self::EXT_OK, true)) { $set('rejected', null, 'پسوند مجاز نیست'); return; }
        $src = self::mediaSource() . '/' . $rel; $dst = MediaImporter::legacyDir() . '/' . $rel;
        if (is_file($dst) && is_file($src) && filesize($dst) === filesize($src)) { $set('existing', (int)filesize($dst), ''); return; }
        if (!is_file($src)) { $set('missing', null, 'در منبع پیدا نشد'); return; }
        if (!is_readable($src)) { $set('unreadable', null, 'خواندن ممکن نبود'); return; }
        if (!is_dir(dirname($dst)) && !@mkdir(dirname($dst), 0755, true)) { $set('unreadable', null, 'پوشهٔ مقصد ساخته نشد'); return; }
        $tmp = $dst . '.part';
        if (!@copy($src, $tmp) || filesize($tmp) !== filesize($src)) { @unlink($tmp); $set('unreadable', null, 'کپی کامل نشد'); return; }
        rename($tmp, $dst); @chmod($dst, 0644);
        $set('copied', (int)filesize($dst), '');
    }
    /** فایل‌های ناموجود را فقط از آدرس اصلی می‌گیرد (دستی، پس از کپی محلی) */
    public static function remoteChunk(int $limit = 6): array
    {
        $rows = DB::all("SELECT * FROM {p}migration_files WHERE state IN ('missing','unreadable','failed_remote') ORDER BY id LIMIT " . (int)$limit);
        $c = [];
        foreach ($rows as $f) {
            $rel = $f['rel_path'];
            try {
                $base = rtrim((string)Settings::get('media_remote_base', 'https://ario.co/wp-content/uploads'), '/');
                $u = parse_url($base); if (!in_array(strtolower((string)($u['host'] ?? '')), MediaImporter::hosts(), true)) throw new \RuntimeException('میزبان مجاز نیست');
                $body = self::fetchRemote($base . '/' . implode('/', array_map('rawurlencode', explode('/', $rel))));
                $dst = MediaImporter::legacyDir() . '/' . $rel;
                if (!is_dir(dirname($dst))) @mkdir(dirname($dst), 0755, true);
                $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
                if ($ext === 'pdf' ? !str_starts_with($body, '%PDF-') : !@getimagesizefromstring($body)) throw new \RuntimeException('نوع فایل دریافتی معتبر نیست');
                if (preg_match('/<\?(php|=)/i', substr($body, 0, 65536))) throw new \RuntimeException('فایل شامل کد اجرایی است');
                file_put_contents($dst, $body); @chmod($dst, 0644);
                DB::update('migration_files', ['state' => 'downloaded', 'bytes' => strlen($body), 'message' => 'از آدرس اصلی', 'updated_at' => DB::now()], 'id = ?', [$f['id']]);
                $c['downloaded'] = ($c['downloaded'] ?? 0) + 1;
            } catch (\Throwable $e) {
                DB::update('migration_files', ['state' => 'failed_remote', 'message' => mb_substr($e->getMessage(), 0, 280), 'updated_at' => DB::now()], 'id = ?', [$f['id']]);
                $c['failed'] = ($c['failed'] ?? 0) + 1;
            }
        }
        $left = (int)DB::val("SELECT COUNT(*) FROM {p}migration_files WHERE state IN ('missing','unreadable')");
        if (!$rows || $left === 0) self::linkMedia();
        return ['counts' => $c, 'remaining' => $left, 'done' => $left === 0 || !$rows];
    }
    private static function fetchRemote(string $url): string
    {
        $ctx = stream_context_create(['http' => ['timeout' => 20, 'follow_location' => 0, 'ignore_errors' => true, 'header' => "User-Agent: AriaCMS-migration\r\n"]]);
        $b = @file_get_contents($url, false, $ctx);
        if ($b === false || !str_contains((string)($http_response_header[0] ?? ''), '200')) throw new \RuntimeException('دریافت ناموفق: ' . ($http_response_header[0] ?? 'بدون پاسخ'));
        if (strlen($b) > 40 * 1048576) throw new \RuntimeException('فایل بزرگ‌تر از ۴۰ مگابایت');
        return $b;
    }
    /** ردیف‌های رسانهٔ محصول را به فایل محلی وصل می‌کند (مسیر دقیقاً همان مسیر منبع؛ هیچ جایگزینی بین مدل‌ها نیست) */
    public static function linkMedia(): int
    {
        $n = 0;
        foreach (DB::all("SELECT id, source_url FROM {p}media WHERE path IS NULL AND source_url IS NOT NULL") as $m) {
            $u = parse_url((string)$m['source_url']); $p = rawurldecode((string)($u['path'] ?? ''));
            if (!preg_match('#/wp-content/uploads/(.+)$#', $p, $mm)) continue;
            $f = MediaImporter::legacyDir() . '/' . $mm[1];
            if (!is_file($f) || str_contains($mm[1], '..')) continue;
            $info = @getimagesize($f);
            DB::update('media', ['path' => $mm[1], 'storage' => 'legacy', 'mime' => $info['mime'] ?? null, 'width' => $info[0] ?? null, 'height' => $info[1] ?? null, 'sha256' => hash_file('sha256', $f)], 'id = ?', [$m['id']]);
            $n++;
        }
        if ($n) Cache::bump();
        return $n;
    }

    // ───────── پایان: نمایه، پیوندها، گزارش
    private static function finalize(): void
    {
        self::setStep('finalize', ['state' => 'running', 'message' => 'نمایه جست‌وجو']);
        self::linkMedia();
        Seed::landings();
        Search::reindex(); Cache::bump();
        $bad = self::auditLinks();
        $rep = self::report();
        $f = self::reports() . '/migration-report-' . gmdate('Ymd-His') . '.json';
        file_put_contents($f, json_encode($rep, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        self::setStep('finalize', ['state' => 'done', 'total' => 1, 'done_count' => 1, 'message' => 'پیوندهای داخلی نامعتبر: ' . $bad . ' · گزارش: ' . basename($f)]);
    }
    /** پیوندهای داخل متن‌های منتقل‌شده که در CMS مقصد ندارند */
    public static function auditLinks(): int
    {
        DB::exec("DELETE FROM {p}migration_items WHERE step = 'links'");
        $known = [];
        foreach (DB::all('SELECT path_key FROM {p}permalinks') as $r) $known[$r['path_key']] = true;
        foreach (DB::all('SELECT public_path FROM {p}categories WHERE public_path IS NOT NULL') as $r) $known[Text::pathKey($r['public_path'])] = true;
        foreach (DB::all('SELECT from_path FROM {p}redirects WHERE enabled = 1') as $r) $known[Text::pathKey($r['from_path'])] = true;
        foreach (['', 'product', 'blog', 'all-posts', 'search', 'compare', 'inquiry', 'brand/felder', 'sitemap.xml'] as $k) $known[Text::pathKey($k)] = true;
        $hosts = Base::hosts() ?: ['ario.co', 'www.ario.co'];
        $bad = []; $seen = [];
        $scan = function (string $type, string $id, ?string $html) use (&$bad, &$seen, $known, $hosts) {
            if (!$html || !preg_match_all('#href="([^"\#]+)"#', $html, $m)) return;
            foreach ($m[1] as $u) {
                $u = html_entity_decode($u);
                if (preg_match('#^https?://([^/]+)(/[^?]*)?#i', $u, $x)) { if (!in_array(strtolower($x[1]), $hosts, true)) continue; $path = $x[2] ?? '/'; }
                elseif ($u !== '' && $u[0] === '/' && !str_starts_with($u, '//')) $path = (string)strtok($u, '?');
                else continue;
                $path = rawurldecode($path);
                if (preg_match('#^/(wp-content|assets|admin|cron)/#', $path)) {
                    if (str_starts_with($path, '/wp-content/') && !is_file(ARIO_ROOT . $path)) { $k = 'file ' . $path; if (!isset($seen[$k])) { $seen[$k] = 1; $bad[] = [$type . ':' . $id, $path, 'فایل محلی موجود نیست']; } }
                    continue;
                }
                if (isset($known[Text::pathKey($path)])) continue;
                $k = $path; if (isset($seen[$k])) continue; $seen[$k] = 1;
                $bad[] = [$type . ':' . $id, $path, 'مقصد در CMS نیست'];
            }
        };
        foreach (DB::all("SELECT id, body_html FROM {p}products WHERE legacy_id IS NOT NULL AND status = 'published'") as $r) $scan('product', (string)$r['id'], $r['body_html']);
        foreach (DB::all("SELECT id, body_html FROM {p}articles WHERE status = 'published'") as $r) $scan('article', (string)$r['id'], $r['body_html']);
        foreach (DB::all("SELECT pg.id, pb.data FROM {p}pages pg JOIN {p}page_blocks pb ON pb.page_id = pg.id AND pb.block_key = 'content' WHERE pg.source_legacy_id IS NOT NULL AND pg.status = 'published'") as $r) $scan('page', (string)$r['id'], (string)(json_decode($r['data'], true)['html'] ?? ''));
        foreach (array_slice($bad, 0, 500) as $i => [$from, $path, $why]) self::item('links', $from . '#' . $i, 'review', 'link', null, $path . ' — ' . $why);
        return count($bad);
    }

    // ───────── گزارش تطبیق
    public static function report(): array
    {
        $m = self::manifest() ?? [];
        $counts = $m['counts'] ?? [];
        $by = [];
        foreach (DB::all('SELECT step, action, COUNT(*) c FROM {p}migration_items GROUP BY step, action') as $r) $by[$r['step']][$r['action']] = (int)$r['c'];
        $act = fn(string $s, string ...$a) => array_sum(array_map(fn($x) => $by[$s][$x] ?? 0, $a));
        $rows = [];
        $add = function (string $key, string $label, int $source, string $step, array $db) use (&$rows, $by, $act) {
            $a = $by[$step] ?? [];
            $rows[] = ['key' => $key, 'label' => $label, 'source' => $source, 'migrated' => $act($step, 'created', 'updated', 'unchanged'), 'matched' => $act($step, 'matched'),
                'review' => $act($step, 'review', 'noted'), 'skipped' => $act($step, 'skipped'), 'failed' => $act($step, 'failed'), 'actions' => $a, 'db' => $db,
                'gap' => $source - array_sum($a)];
        };
        $c = fn(string $q) => (int)DB::val($q);
        $add('products', 'محصولات (ووکامرس)', (int)($counts['products'] ?? 0), 'products', [
            'کل در CMS' => $c('SELECT COUNT(*) FROM {p}products WHERE legacy_id IS NOT NULL'), 'منتشرشده' => $c("SELECT COUNT(*) FROM {p}products WHERE legacy_id IS NOT NULL AND status = 'published'"),
            'پیش‌نویس/خصوصی' => $c("SELECT COUNT(*) FROM {p}products WHERE legacy_id IS NOT NULL AND status <> 'published'"), 'منبع خصوصی(-1)' => $c("SELECT COUNT(*) FROM {p}products WHERE source_status = '-1'")]);
        $add('variations', 'تنوع‌های محصول', (int)($counts['variations'] ?? 0), 'variations', ['در CMS' => $c('SELECT COUNT(*) FROM {p}product_variations')]);
        $add('articles', 'نوشته‌ها', (int)($counts['articles'] ?? 0), 'articles', ['کل در CMS' => $c('SELECT COUNT(*) FROM {p}articles'), 'منتشرشده' => $c("SELECT COUNT(*) FROM {p}articles WHERE status = 'published'")]);
        $add('pages', 'برگه‌ها', (int)($counts['pages'] ?? 0), 'pages', ['کل صفحه‌های CMS' => $c('SELECT COUNT(*) FROM {p}pages'), 'محتوای قدیمی ذخیره‌شده' => $c('SELECT COUNT(*) FROM {p}legacy_content')]);
        $add('comments', 'دیدگاه‌ها', (int)($counts['comments'] ?? 0), 'comments', ['تأییدشده' => $c("SELECT COUNT(*) FROM {p}comments WHERE status = 'approved'"), 'در انتظار' => $c("SELECT COUNT(*) FROM {p}comments WHERE status = 'hold'")]);
        $add('redirects', 'ریدایرکت‌ها', (int)($counts['redirects'] ?? 0), 'redirects', ['در CMS' => $c('SELECT COUNT(*) FROM {p}redirects')]);
        $add('terms', 'ترم‌ها (دسته/برند/برچسب)', (int)($counts['terms'] ?? 0), 'terms', ['دستهٔ دارای مسیر منبع' => $c("SELECT COUNT(*) FROM {p}categories WHERE path_status = 'source_terms'")]);
        $add('files', 'فایل‌های رسانه/PDF', (int)($counts['media'] ?? 0), 'files', array_column(DB::all('SELECT state, COUNT(*) c FROM {p}migration_files GROUP BY state'), 'c', 'state'));
        $skipped = $counts['skipped_source'] ?? [];
        return ['generated_at' => gmdate('c'), 'cms_version' => ARIO_VERSION, 'package' => ['tool' => $m['tool'] ?? null, 'created_at' => $m['created_at'] ?? null, 'prefix' => $m['source']['prefix'] ?? null, 'summary' => $counts['summary'] ?? null],
            'entities' => $rows, 'not_migrated_by_design' => $skipped, 'unmapped_meta_keys' => $m['unmapped_meta_keys'] ?? [], 'tool_failures' => $m['failures'] ?? [],
            'review_flags' => (int)DB::val('SELECT COUNT(*) FROM {p}review_flags WHERE resolved = 0'), 'link_audit' => (int)DB::val("SELECT COUNT(*) FROM {p}migration_items WHERE step = 'links'")];
    }
}
