<?php
declare(strict_types=1);
namespace Ario;

/**
 * ورود محصولات از خروجی CSV ووکامرس.
 *  - تکرارپذیر: کلید legacy_id؛ ورود مجدد رکورد دوم نمی‌سازد.
 *  - dry-run: همه تصمیم‌ها محاسبه و ثبت می‌شود، چیزی در محتوا نوشته نمی‌شود.
 *  - رکوردی که مدیر در پنل ویرایش کرده (admin_locked) رونویسی نمی‌شود.
 *  - وضعیت اصلی (1 / -1) در source_status می‌ماند؛ -1 → پیش‌نویس.
 */
final class Importer
{
    private const COL = [
        'id' => 'شناسه', 'type' => 'نوع', 'sku' => 'شناسه محصول', 'name' => 'نام', 'published' => 'منتشر شده',
        'visibility' => 'قابل مشاهده در کاتالوگ', 'short' => 'توضیح کوتاه', 'desc' => 'توضیحات', 'cats' => 'دسته‌ها',
        'images' => 'تصاویر', 'uri' => 'Custom URI',
    ];
    private array $brandByAttr = [];
    private array $showcase = [];
    private array $overrides = [];
    private array $evidenceCats = [];

    public function __construct()
    {
        $this->overrides = json_decode((string)file_get_contents(ARIO_APP . '/seed/design-overrides.json'), true) ?: [];
        $this->evidenceCats = json_decode((string)file_get_contents(ARIO_APP . '/seed/evidence-category-paths.json'), true) ?: [];
        foreach (json_decode((string)file_get_contents(ARIO_APP . '/seed/home-showcase.json'), true) ?: [] as $c) $this->showcase[Text::pathKey($c['path'])] = $c;
    }

    /** برندها را از seed می‌سازد (idempotent) و نگاشت «مقدار ویژگی برند → id» را برمی‌گرداند. */
    public function seedBrands(): void
    {
        $seed = json_decode((string)file_get_contents(ARIO_APP . '/seed/brands.json'), true) ?: [];
        $cards = json_decode((string)file_get_contents(ARIO_APP . '/seed/home-showcase.json'), true) ?: [];
        $logoByAlt = [];
        foreach ($cards as $c) if (!empty($c['brand_alt']) && !empty($c['brand_logo'])) $logoByAlt[$c['brand_alt']] = $c['brand_logo'];
        $ids = [];
        foreach ($seed as $b) {
            $row = DB::one('SELECT id, logo_media_id FROM {p}brands WHERE slug = ?', [$b['slug']]);
            $logoId = $row['logo_media_id'] ?? null;
            if (!$logoId && $b['logo_alt'] && isset($logoByAlt[$b['logo_alt']])) $logoId = $this->assetMedia($logoByAlt[$b['logo_alt']], $b['name_fa']);
            $data = ['name_fa' => $b['name_fa'], 'name_latin' => $b['name_latin'], 'kind' => $b['kind'], 'filter_value' => $b['filter_value'],
                'logo_media_id' => $logoId, 'note' => $b['note'] ?: null, 'updated_at' => DB::now()];
            if ($row) { DB::update('brands', $data, 'id = ?', [$row['id']]); $ids[$b['slug']] = (int)$row['id']; }
            else $ids[$b['slug']] = DB::insert('brands', $data + ['slug' => $b['slug'], 'created_at' => DB::now()]);
        }
        foreach ($seed as $b) if ($b['parent']) DB::update('brands', ['parent_id' => $ids[$b['parent']]], 'id = ?', [$ids[$b['slug']]]);
        foreach ($seed as $b) foreach ($b['attr_values'] as $v) $this->brandByAttr[mb_strtolower($v)] = $ids[$b['slug']];
    }

    private function loadBrandMap(): void
    {
        if ($this->brandByAttr) return;
        $this->seedBrands();
    }

    /** رسانه‌ای که فایلش داخل assets طراحی هست */
    public function assetMedia(string $relPath, string $alt = ''): int
    {
        $hash = sha1('assets:' . $relPath);
        $id = DB::val('SELECT id FROM {p}media WHERE source_hash = ?', [$hash]);
        if ($id) return (int)$id;
        $file = ARIO_ROOT . '/assets/' . $relPath;
        $info = is_file($file) ? @getimagesize($file) : false;
        return DB::insert('media', ['path' => $relPath, 'storage' => 'assets', 'mime' => $info['mime'] ?? null, 'width' => $info[0] ?? null, 'height' => $info[1] ?? null,
            'alt' => $alt, 'sha256' => is_file($file) ? hash_file('sha256', $file) : null, 'source_url' => null, 'source_hash' => $hash, 'created_at' => DB::now()]);
    }
    private function remoteMedia(string $url, string $alt): int
    {
        $hash = sha1('src:' . $url);
        $id = DB::val('SELECT id FROM {p}media WHERE source_hash = ?', [$hash]);
        if ($id) return (int)$id;
        return DB::insert('media', ['path' => null, 'storage' => 'uploads', 'alt' => $alt, 'source_url' => mb_substr($url, 0, 1000), 'source_hash' => $hash, 'created_at' => DB::now()]);
    }

    /** @return list<array<string,string>> */
    /** نگاشت ستون‌های ذخیره‌شده توسط کاربر (run-N.map.json کنار فایل): سرستون فایل ← نام ستون استاندارد؛ مقدار خالی = نادیده */
    public static function applyMap(string $file, array $head): array
    {
        $mf = preg_replace('/\.csv$/', '.map.json', $file);
        if (!$mf || $mf === $file || !is_file($mf)) return $head;
        $map = json_decode((string)file_get_contents($mf), true); if (!is_array($map)) return $head;
        $out = []; $used = [];
        foreach ($head as $i => $h) {
            $h = trim((string)$h); $to = array_key_exists($h, $map) ? (string)$map[$h] : $h;
            $name = $to === '' ? '__ignored_' . $i : $to; if (isset($used[$name])) $name = '__dup_' . $i; $used[$name] = 1; $out[] = $name;
        }
        return $out;
    }

    public static function readCsv(string $file): array
    {
        $fh = fopen($file, 'rb');
        if (!$fh) throw new \RuntimeException('فایل خوانده نشد');
        $bom = fread($fh, 3); if ($bom !== "\xEF\xBB\xBF") rewind($fh);
        $head = fgetcsv($fh, 0, ',', '"', '');
        if (!$head) throw new \RuntimeException('سرستون CSV خالی است');
        $head = self::applyMap($file, $head);
        $rows = [];
        while (($r = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            if ($r === [null]) continue;
            $r = array_pad($r, count($head), '');
            $rows[] = array_combine($head, array_slice($r, 0, count($head)));
        }
        fclose($fh);
        return $rows;
    }

    /**
     * یک بازه از ردیف‌ها را پردازش می‌کند (برای ادامه‌پذیری و محدودیت زمان هاست).
     * @return array{processed:int,done:bool,counts:array<string,int>}
     */
    public function runChunk(int $runId, string $csvFile, int $limit = 40): array
    {
        $run = DB::one('SELECT * FROM {p}import_runs WHERE id = ?', [$runId]);
        if (!$run) throw new \RuntimeException('اجرای import یافت نشد');
        $rows = self::readCsv($csvFile);
        if ((int)$run['total_rows'] === 0) DB::update('import_runs', ['total_rows' => count($rows), 'state' => 'running'], 'id = ?', [$runId]);
        $only = $run['only_ids'] ? array_filter(array_map('trim', explode(',', $run['only_ids']))) : [];
        $dry = $run['mode'] === 'dry';
        $this->loadBrandMap();
        $counts = [];
        $start = (int)$run['cursor_pos'];
        $end = min(count($rows), $start + $limit);
        for ($i = $start; $i < $end; $i++) {
            $r = $rows[$i];
            $lid = (string)($r[self::COL['id']] ?? '');
            try {
                if ($only && !in_array($lid, $only, true)) { $act = 'filtered'; $eid = null; $msg = ''; }
                else [$act, $eid, $msg] = $this->importRow($r, $dry);
            } catch (\Throwable $e) { $act = 'error'; $eid = null; $msg = mb_substr($e->getMessage(), 0, 480); }
            DB::insert('import_rows', ['run_id' => $runId, 'legacy_id' => $lid, 'action' => $act, 'entity_id' => $eid, 'message' => $msg]);
            $counts[$act] = ($counts[$act] ?? 0) + 1;
        }
        $done = $end >= count($rows);
        DB::update('import_runs', ['cursor_pos' => $end, 'state' => $done ? 'done' : 'running', 'finished_at' => $done ? DB::now() : null], 'id = ?', [$runId]);
        if ($done) {
            if (!$dry) {
                $this->resolveCategoryPaths();
                $rp = DB::val('SELECT id FROM {p}products WHERE legacy_id = 41802 AND admin_locked = 0');
                if ($rp && !DB::val('SELECT COUNT(*) FROM {p}product_blocks WHERE product_id = ?', [$rp])) Rich::applyFile((int)$rp, ARIO_APP . '/seed/product-41802-rich.json');
                Rich::defaultFaqs(); Seed::landings(); Search::reindex(); Cache::bump();
            }
            $sum = DB::all('SELECT action, COUNT(*) c FROM {p}import_rows WHERE run_id = ? GROUP BY action', [$runId]);
            DB::update('import_runs', ['summary' => json_encode(array_column($sum, 'c', 'action'), JSON_UNESCAPED_UNICODE)], 'id = ?', [$runId]);
        }
        return ['processed' => $end - $start, 'done' => $done, 'counts' => $counts];
    }

    public static function startRun(string $source, string $file, string $mode, ?string $onlyIds, ?int $userId = null): int
    {
        return DB::insert('import_runs', ['source' => $source, 'file_name' => basename($file), 'file_sha1' => is_file($file) ? sha1_file($file) : null,
            'mode' => $mode, 'only_ids' => $onlyIds ?: null, 'state' => 'pending', 'user_id' => $userId, 'started_at' => DB::now()]);
    }

    /** ورود یک رکورد آمادهٔ بسته مهاجرت (همان ساختار ردیف CSV ووکامرس). @return array{0:string,1:?int,2:string} */
    public function importRecord(array $r): array { $this->loadBrandMap(); return $this->importRow($r, false); }

    /** @return array{0:string,1:?int,2:string} [action, product_id, message] */
    private function importRow(array $r, bool $dry): array
    {
        $legacy = (int)($r[self::COL['id']] ?? 0);
        if ($legacy <= 0) throw new \RuntimeException('شناسه نامعتبر');
        $uri = trim((string)($r[self::COL['uri']] ?? ''));
        if ($uri === '') throw new \RuntimeException('Custom URI خالی است؛ بدون مسیر نمی‌توان URL را حفظ کرد');
        $title = trim((string)$r[self::COL['name']]);
        $flags = [];
        if ($title === '') { $title = 'محصول بدون عنوان (شناسه ' . $legacy . ')'; $flags[] = ['missing_title', 'نام در منبع خالی است']; }

        $attrs = $this->parseAttributes($r);
        $brandRaw = '';
        foreach ($attrs as $a) if ($a['name'] === 'برند') { $brandRaw = $a['raw']; break; }
        $brandId = $brandRaw !== '' ? ($this->brandByAttr[mb_strtolower($brandRaw)] ?? null) : null;
        if ($brandRaw !== '' && !$brandId) $flags[] = ['brand_unmapped', 'برند «' . $brandRaw . '» در فهرست برندها نیست'];
        if ($conflict = $this->brandTitleConflict($title, $brandRaw)) $flags[] = ['brand_title_conflict', $conflict];

        $pub = trim((string)$r[self::COL['published']]);
        $status = $pub === '1' ? 'published' : 'draft';
        $visibility = trim((string)$r[self::COL['visibility']]) === 'hidden' ? 'hidden' : 'visible';
        // خروجی ووکامرس «\n» را به‌صورت نویسه‌های لفظی (بک‌اسلش + n) نگه داشته؛ به خط جدید واقعی تبدیل می‌شود
        $short = str_replace('\\n', "\n", (string)$r[self::COL['short']]);
        $descRaw = str_replace('\\n', "\n", (string)$r[self::COL['desc']]);
        $body = Sanitizer::clean($descRaw !== '' ? $descRaw : $short);
        $summary = Text::truncate(Text::plain($short !== '' ? $short : $descRaw), 280);
        $video = null;
        if (preg_match('#<iframe[^>]+src="(https://www\.aparat\.com/video/video/embed/videohash/[A-Za-z0-9]+/vt/frame)[^"]*"#', $descRaw, $m)) $video = $m[1];
        $cats = $this->splitCategories((string)$r[self::COL['cats']]);
        $kind = $this->kindFor($cats, $attrs);
        $override = $this->overrides[(string)$legacy] ?? null;
        $card = $this->showcase[Text::pathKey($uri)] ?? null;
        if ($override['summary'] ?? null) $summary = $override['summary'];
        $model = $override['model'] ?? $this->guessModel($title);

        $fingerprint = sha1(json_encode([$title, $pub, $visibility, $short, $descRaw, $cats, $attrs, $uri, $r[self::COL['images']], $r[self::COL['sku']], $brandId, $override, $card], JSON_UNESCAPED_UNICODE));
        $existing = DB::one('SELECT id, admin_locked, source_hash FROM {p}products WHERE legacy_id = ?', [$legacy]);
        if ($existing && (int)$existing['admin_locked'] === 1) return ['skipped_locked', (int)$existing['id'], 'ویرایش‌شده در پنل؛ رونویسی نشد'];
        if ($existing && $existing['source_hash'] === $fingerprint) return ['unchanged', (int)$existing['id'], ''];
        if ($dry) return [$existing ? 'updated' : 'created', $existing ? (int)$existing['id'] : null, 'dry-run'];

        return DB::tx(function () use ($existing, $legacy, $title, $model, $kind, $brandId, $status, $pub, $visibility, $summary, $body, $video, $r, $uri, $cats, $attrs, $fingerprint, $flags, $override, $card) {
            $data = ['title' => $title, 'model' => $model, 'kind' => $kind, 'industry' => 'wood', 'brand_id' => $brandId, 'status' => $status, 'source_status' => $pub,
                'source_hash' => $fingerprint, 'catalog_visibility' => $visibility, 'summary' => $summary ?: null, 'body_html' => $body ?: null, 'video_url' => $video,
                'sku' => trim((string)$r[self::COL['sku']]) ?: null, 'home_showcase' => ($override['home_showcase'] ?? false) || $card ? 1 : 0,
                'home_family' => $card['family'] ?? null, 'updated_at' => DB::now()];
            if ($existing) { $pid = (int)$existing['id']; DB::update('products', $data, 'id = ?', [$pid]); $action = 'updated'; }
            else {
                $data += ['legacy_id' => $legacy, 'created_at' => DB::now(), 'published_at' => $status === 'published' ? DB::now() : null];
                $pid = DB::insert('products', $data); $action = 'created';
            }
            if ($card) DB::update('products', ['home_order' => $this->showcaseOrder($card)], 'id = ?', [$pid]);
            // مسیر دائمی: مقدار خام Custom URI
            $hash = Text::pathHash($uri);
            $pl = DB::one('SELECT id, target_id FROM {p}permalinks WHERE path_hash = ?', [$hash]);
            if ($pl && (int)$pl['target_id'] !== $pid) throw new \RuntimeException('تعارض مسیر: ' . $uri . ' برای محصول دیگری ثبت شده');
            if (!$pl) DB::insert('permalinks', ['path_hash' => $hash, 'path_key' => Text::pathKey($uri), 'path_raw' => $uri, 'target_type' => 'product', 'target_id' => $pid, 'is_canonical' => 1, 'created_at' => DB::now()]);
            // ویژگی‌ها
            DB::exec('DELETE FROM {p}product_attributes WHERE product_id = ?', [$pid]);
            foreach ($attrs as $pos => $a) {
                $num = Units::parse($a['raw']);
                $label = $override['highlights'][$a['name']] ?? null;
                DB::insert('product_attributes', ['product_id' => $pid, 'position' => $pos, 'name' => $a['name'], 'short_label' => $label, 'raw_value' => $a['raw'],
                    'is_visible' => $a['visible'] ? 1 : 0, 'is_highlight' => $label ? 1 : 0,
                    'num_min' => $num['min'] ?? null, 'num_max' => $num['max'] ?? null, 'unit' => $num['unit'] ?? null,
                    'base_min' => $num['base_min'] ?? null, 'base_max' => $num['base_max'] ?? null, 'dimension' => $num['dimension'] ?? null]);
            }
            // دسته‌ها
            DB::exec('DELETE FROM {p}product_category WHERE product_id = ?', [$pid]);
            foreach ($cats as $i => $path) DB::exec('INSERT IGNORE INTO {p}product_category (product_id, category_id, is_primary) VALUES (?,?,?)', [$pid, $this->categoryId($path, $uri, $override, $i === 0), $i === 0 ? 1 : 0]);
            // رسانه
            DB::exec('DELETE FROM {p}product_media WHERE product_id = ?', [$pid]);
            $pos = 0;
            $remote = array_values(array_filter(array_map('trim', explode(',', (string)$r[self::COL['images']]))));
            if ($override['main_image'] ?? null) {
                DB::exec('INSERT IGNORE INTO {p}product_media (product_id, media_id, role, position) VALUES (?,?,?,?)', [$pid, $this->assetMedia($override['main_image']['path'], $override['main_image']['alt']), 'main', 0]);
            }
            foreach ($remote as $i => $url) {
                $mid = $this->remoteMedia($url, $title);
                $role = ($i === 0 && !($override['main_image'] ?? null)) ? 'main' : 'gallery';
                DB::exec('INSERT IGNORE INTO {p}product_media (product_id, media_id, role, position) VALUES (?,?,?,?)', [$pid, $mid, $role, $pos++]);
            }
            $cardImg = $override['card_image'] ?? ($card ? ['path' => $card['image'], 'alt' => $card['name']] : null);
            if ($cardImg) DB::exec('INSERT IGNORE INTO {p}product_media (product_id, media_id, role, position) VALUES (?,?,?,?)', [$pid, $this->assetMedia($cardImg['path'], $cardImg['alt']), 'card', 0]);
            // دفتر URL + پرچم‌ها
            DB::exec('INSERT INTO {p}url_registry (source_type, legacy_id, entry_hash, kind, title, path_raw, comparison, source_status, live_status, decision, notes, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)
                      ON DUPLICATE KEY UPDATE title = VALUES(title), source_status = VALUES(source_status)',
                ['wc_product', (string)$legacy, sha1('wc_product|' . $legacy . '|' . $uri), 'product', mb_substr($title, 0, 300), $uri, 'n/a', $pub, 'unchecked', 'keep_existing', 'Custom URI ستون محصول', DB::now()]);
            foreach ($flags as [$code, $detail]) DB::exec('INSERT INTO {p}review_flags (entity_type, entity_id, code, detail, created_at) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE detail = VALUES(detail)', ['product', (string)$legacy, $code, $detail, DB::now()]);
            return [$action, $pid, ''];
        });
    }

    private function showcaseOrder(array $card): int
    {
        $i = 0;
        foreach ($this->showcase as $c) { if ($c['path'] === $card['path']) return $i; $i++; }
        return 999;
    }

    /** @return list<array{name:string,raw:string,visible:bool}> */
    private function parseAttributes(array $r): array
    {
        $out = [];
        for ($i = 1; $i <= 22; $i++) {
            $n = trim((string)($r["نام $i صفت"] ?? ''));
            if ($n === '') continue;
            $out[] = ['name' => $n, 'raw' => trim((string)($r["مقدار(های) $i صفت"] ?? '')), 'visible' => trim((string)($r["نمایان بودن $i صفت"] ?? '1')) !== '0'];
        }
        return $out;
    }
    /** @return list<string> */
    private function splitCategories(string $s): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $s)), fn($x) => $x !== ''));
    }
    private function kindFor(array $cats, array $attrs): string
    {
        $top = $cats ? trim(explode('>', $cats[0])[0]) : '';
        foreach ($attrs as $a) if ($a['name'] === 'وضعیت' && $a['raw'] === 'کارکرده') return 'used';
        return match (true) {
            str_starts_with($top, 'ماشین آلات کارکرده') => 'used',
            str_starts_with($top, 'قطعات') => 'part',
            str_starts_with($top, 'ابزار') => 'tool',
            str_starts_with($top, 'چسب') => 'adhesive',
            default => 'machine',
        };
    }
    private function guessModel(string $title): string
    {
        return preg_match('/([A-Za-z][A-Za-z0-9\-\s\/\.]*[0-9][A-Za-z0-9\-\/\.]*)\s*$/u', $title, $m) ? trim($m[1]) : '';
    }
    private function brandTitleConflict(string $title, string $brandAttr): ?string
    {
        $t = mb_strtolower($title);
        $titleHammer = str_contains($t, 'hammer') || str_contains($t, 'همر');
        $titleFelder = (str_contains($t, 'felder') || str_contains($t, 'فلدر')) && !$titleHammer;
        $a = mb_strtolower($brandAttr);
        if ($titleHammer && ($a === 'فلدر' || $a === 'felder')) return 'عنوان Hammer ولی ویژگی برند «فلدر»؛ برای تطبیق مدل بازبینی شود';
        if ($titleFelder && ($a === 'hammer' || $a === 'همر')) return 'عنوان Felder ولی ویژگی برند «Hammer»؛ برای تطبیق مدل بازبینی شود';
        return null;
    }

    private function categoryId(string $path, string $uri, ?array $override, bool $primary): int  // $uri/$override برای سازگاری امضا
    {
        $parts = array_map('trim', explode('>', $path));
        $parentId = null; $acc = [];
        foreach ($parts as $i => $name) {
            $acc[] = $name;
            $full = implode(' > ', $acc);
            $h = sha1($full);
            $id = DB::val('SELECT id FROM {p}categories WHERE path_hash = ?', [$h]);
            if (!$id) {
                $id = DB::insert('categories', ['parent_id' => $parentId, 'name' => $name, 'name_path' => $full, 'path_hash' => $h, 'created_at' => DB::now()]);
            }
            $parentId = (int)$id;
        }
        return $parentId;
    }

    /**
     * مسیر عمومی دسته فقط وقتی نگاشت یکتا و قابل دفاع باشد (استنتاج، نه تأیید زنده):
     *  - دسته اصلیِ دست‌کم ۳ محصول منتشرشده دارد؛
     *  - ≥ ۸۰٪ آن‌ها پیشوند «woodmain/<slug>» یکسان دارند و slug در پیوندهای صفحه اصلی دیده شده؛
     *  - ≥ ۶۰٪ محصولاتِ آن پیشوند در همین دسته‌اند (دسته دیگری مدعی همان پیشوند نیست).
     * در غیر این صورت public_path خالی می‌ماند (path_status = unverified) تا با خروجی ترم‌ها/سایت زنده تعیین شود.
     */
    public function resolveCategoryPaths(): array
    {
        $evidence = $this->evidenceCats;
        DB::exec("UPDATE {p}categories SET public_path = NULL, path_status = 'unverified' WHERE path_status NOT IN ('live_verified', 'source_terms')");
        $rows = DB::all("SELECT pc.category_id cid, pl.path_raw FROM {p}product_category pc JOIN {p}products p ON p.id = pc.product_id AND p.status = 'published' JOIN {p}permalinks pl ON pl.target_id = p.id AND pl.target_type = 'product' WHERE pc.is_primary = 1");
        $byCat = []; $byPrefix = [];
        foreach ($rows as $r) {
            $seg = explode('/', trim($r['path_raw'], '/'));
            $prefix = count($seg) >= 3 ? $seg[0] . '/' . $seg[1] : '(other)';
            $byCat[$r['cid']][$prefix] = ($byCat[$r['cid']][$prefix] ?? 0) + 1;
            $byPrefix[$prefix][$r['cid']] = ($byPrefix[$prefix][$r['cid']] ?? 0) + 1;
        }
        $assigned = [];
        foreach ($byCat as $cid => $prefixes) {
            $total = array_sum($prefixes); arsort($prefixes); $prefix = array_key_first($prefixes);
            if ($total < 3 || !in_array($prefix, $evidence, true) || $prefixes[$prefix] / $total < 0.8) continue;
            $inPrefix = array_sum($byPrefix[$prefix]);
            if (($byPrefix[$prefix][$cid] ?? 0) / $inPrefix < 0.6) continue;
            DB::exec("UPDATE {p}categories SET public_path = ?, path_status = 'inferred_from_product_uri' WHERE id = ?", ['category/' . $prefix, $cid]);
            $assigned[$cid] = $prefix;
        }
        DB::exec("UPDATE {p}categories SET display_name = ? WHERE public_path = 'category/woodmain/sliding-table-saw' AND display_name IS NULL", ['دورکن چوب']);
        return $assigned;
    }
}
