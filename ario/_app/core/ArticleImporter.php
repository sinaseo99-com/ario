<?php
declare(strict_types=1);
namespace Ario;

/**
 * ورود نوشته‌ها از CSV وردپرس (محتوا، تصویر شاخص، دسته/برچسب، نام نمایشی نویسنده).
 *  - ایمیل/نام کاربری نویسنده هرگز خوانده یا ذخیره نمی‌شود.
 *  - Custom URI مسیر اصلی (canonical) است؛ اگر Permalink فرق دارد، به‌عنوان نام دیگر ثبت می‌شود (همان محتوا، بدون ریدایرکت؛ تصمیم نهایی پس از تطبیق با سایت زنده).
 *  - تاریخ ۱۹۷۰ حفظ می‌شود ولی در صفحه عمومی نمایش داده نمی‌شود و برای بازبینی علامت می‌خورد.
 */
final class ArticleImporter
{
    public function runChunk(int $runId, string $csv, int $limit = 60): array
    {
        $run = DB::one('SELECT * FROM {p}import_runs WHERE id = ?', [$runId]);
        $rows = Importer::readCsv($csv);
        if ((int)$run['total_rows'] === 0) DB::update('import_runs', ['total_rows' => count($rows), 'state' => 'running'], 'id = ?', [$runId]);
        $dry = $run['mode'] === 'dry'; $start = (int)$run['cursor_pos']; $end = min(count($rows), $start + $limit); $counts = [];
        for ($i = $start; $i < $end; $i++) {
            $r = $rows[$i]; $lid = (string)($r['ID'] ?? '');
            try { [$act, $eid, $msg] = $this->row($r, $dry); } catch (\Throwable $e) { $act = 'error'; $eid = null; $msg = mb_substr($e->getMessage(), 0, 480); }
            DB::insert('import_rows', ['run_id' => $runId, 'legacy_id' => $lid, 'action' => $act, 'entity_id' => $eid, 'message' => $msg]);
            $counts[$act] = ($counts[$act] ?? 0) + 1;
        }
        $done = $end >= count($rows);
        DB::update('import_runs', ['cursor_pos' => $end, 'state' => $done ? 'done' : 'running', 'finished_at' => $done ? DB::now() : null], 'id = ?', [$runId]);
        if ($done) {
            $sum = DB::all('SELECT action, COUNT(*) c FROM {p}import_rows WHERE run_id = ? GROUP BY action', [$runId]);
            DB::update('import_runs', ['summary' => json_encode(array_column($sum, 'c', 'action'), JSON_UNESCAPED_UNICODE)], 'id = ?', [$runId]);
            if (!$dry) { Search::reindex(); Cache::bump(); }
        }
        return ['processed' => $end - $start, 'done' => $done, 'counts' => $counts];
    }

    /** ورود یک رکورد آمادهٔ بسته مهاجرت (ساختار ردیف CSV نوشته‌های وردپرس) */
    public function importRecord(array $r): array { return $this->row($r, false); }

    private function row(array $r, bool $dry): array
    {
        $legacy = (int)($r['ID'] ?? 0);
        $uri = trim((string)($r['Custom URI'] ?? ''));
        $title = trim((string)($r['Title'] ?? ''));
        if ($legacy <= 0 || $title === '') throw new \RuntimeException('شناسه یا عنوان خالی');
        if ($uri === '') throw new \RuntimeException('Custom URI خالی؛ مسیر قابل حفظ نیست');
        $status = ($r['Status'] ?? '') === 'publish' ? 'published' : 'draft';
        $raw = str_replace('\n', "\n", (string)($r['Content'] ?? ''));
        $videos = [];
        if (preg_match_all('#<iframe[^>]+src="(https://www\.aparat\.com/video/video/embed/videohash/[A-Za-z0-9]+/vt/frame)[^"]*"#', $raw, $m)) $videos = array_values(array_unique($m[1]));
        $body = Sanitizer::clean($raw);
        $date = (string)($r['Date'] ?? '');
        $imgs = array_values(array_filter(array_map('trim', explode('|', (string)($r['Image URL'] ?? '')))));
        $cats = str_replace('|', '، ', (string)($r['دسته‌ها'] ?? ''));
        $isVideo = str_contains($cats, 'ویدئو') || str_contains($cats, 'ویدیو') || $videos ? 1 : 0;
        $author = trim(trim((string)($r['Author First Name'] ?? '')) . ' ' . trim((string)($r['Author Last Name'] ?? '')));
        $data = ['title' => mb_substr($title, 0, 400), 'excerpt' => trim((string)($r['Excerpt'] ?? '')) ?: null, 'body_html' => $body ?: null, 'status' => $status, 'source_status' => $r['Status'] ?? null,
            'source_date' => $date, 'date_flag' => str_starts_with($date, '1970-') ? 'date_1970' : null, 'category_names' => mb_substr($cats, 0, 500), 'tag_names' => mb_substr(str_replace('|', '، ', (string)($r['برچسب‌ها'] ?? '')), 0, 500),
            'author_name' => $author !== '' ? mb_substr($author, 0, 120) : null, 'image_url' => $imgs[0] ?? null, 'image_alt' => mb_substr(trim((string)($r['Image Alt Text'] ?? '')), 0, 1000) ?: null,
            'video_urls' => $videos ? json_encode($videos) : null, 'is_video' => $isVideo, 'updated_at' => DB::now(),
            'author_wp_id' => ((int)($r['Author ID'] ?? 0)) ?: null, 'modified_source' => mb_substr(trim((string)($r['Post Modified Date'] ?? $r['Modified Date'] ?? '')), 0, 30) ?: null];
        $existing = DB::one('SELECT id FROM {p}articles WHERE legacy_id = ?', [$legacy]);
        if ($existing && (int)DB::val('SELECT admin_locked FROM {p}articles WHERE id = ?', [$existing['id']]) === 1) return ['unchanged', (int)$existing['id'], 'ویرایش‌شده در پنل؛ ورود مجدد آن را رونویسی نمی‌کند'];
        if ($dry) return [$existing ? 'updated' : 'created', $existing ? (int)$existing['id'] : null, 'dry-run'];
        return DB::tx(function () use ($existing, $legacy, $data, $uri, $r) {
            if ($existing) { $id = (int)$existing['id']; DB::update('articles', $data, 'id = ?', [$id]); $act = 'updated'; }
            else { $id = DB::insert('articles', $data + ['legacy_id' => $legacy, 'created_at' => DB::now()]); $act = 'created'; }
            $this->path($uri, $id, true);
            Journal::syncArticle($id);
            $perm = (string)(parse_url((string)($r['Permalink'] ?? ''), PHP_URL_PATH) ?? '');
            if ($perm !== '' && !preg_match('/[?&]p=/', (string)($r['Permalink'] ?? '')) && Text::pathKey($perm) !== Text::pathKey($uri)) $this->path(trim(rawurldecode($perm), '/'), $id, false);
            if ($data['date_flag']) DB::exec('INSERT INTO {p}review_flags (entity_type, entity_id, code, detail, created_at) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE detail = VALUES(detail)', ['article', (string)$legacy, 'date_1970', 'تاریخ منبع: ' . $data['source_date'], DB::now()]);
            return [$act, $id, ''];
        });
    }
    private function path(string $raw, int $articleId, bool $canonical): void
    {
        $hash = Text::pathHash($raw);
        $pl = DB::one('SELECT id, target_type, target_id FROM {p}permalinks WHERE path_hash = ?', [$hash]);
        if ($pl && !($pl['target_type'] === 'article' && (int)$pl['target_id'] === $articleId)) throw new \RuntimeException('تعارض مسیر: ' . $raw . ' برای موجودیت دیگری ثبت شده');
        if (!$pl) DB::insert('permalinks', ['path_hash' => $hash, 'path_key' => Text::pathKey($raw), 'path_raw' => $raw, 'target_type' => 'article', 'target_id' => $articleId, 'is_canonical' => $canonical ? 1 : 0, 'created_at' => DB::now()]);
    }
}
