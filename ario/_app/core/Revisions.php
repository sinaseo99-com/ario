<?php
declare(strict_types=1);
namespace Ario;

/** تاریخچه نسخه صفحه‌های CMS: هر ذخیره یک snapshot (متا + همه بلوک‌ها)؛ بازیابی نسخه قبلی از پنل. */
final class Revisions
{
    private const KEEP = 60;

    public static function snapshot(int $pageId, string $note = '', ?int $userId = null): int
    {
        $page = DB::one('SELECT title, seo_title, seo_description, og_image, robots, status, publish_at FROM {p}pages WHERE id = ?', [$pageId]);
        if (!$page) return 0;
        $blocks = DB::all('SELECT block_key, type, label, enabled, position, data, schema_version FROM {p}page_blocks WHERE page_id = ? ORDER BY position, id', [$pageId]);
        $v = (int)DB::val('SELECT COALESCE(MAX(version), 0) + 1 FROM {p}page_revisions WHERE page_id = ?', [$pageId]);
        DB::insert('page_revisions', ['page_id' => $pageId, 'version' => $v, 'snapshot' => json_encode(['page' => $page, 'blocks' => $blocks], JSON_UNESCAPED_UNICODE), 'note' => mb_substr($note, 0, 200), 'user_id' => $userId ?? (Auth::user()['id'] ?? null), 'created_at' => DB::now()]);
        DB::exec('DELETE FROM {p}page_revisions WHERE page_id = ? AND version <= ?', [$pageId, $v - self::KEEP]);
        return $v;
    }

    public static function restore(int $pageId, int $version): bool
    {
        $r = DB::one('SELECT snapshot FROM {p}page_revisions WHERE page_id = ? AND version = ?', [$pageId, $version]);
        $s = $r ? json_decode($r['snapshot'], true) : null;
        if (!is_array($s)) return false;
        DB::tx(function () use ($pageId, $s) {
            DB::update('pages', ['title' => $s['page']['title'], 'seo_title' => $s['page']['seo_title'], 'seo_description' => $s['page']['seo_description'], 'og_image' => $s['page']['og_image'], 'robots' => $s['page']['robots'], 'updated_at' => DB::now()], 'id = ?', [$pageId]);
            DB::exec('DELETE FROM {p}page_blocks WHERE page_id = ?', [$pageId]);
            foreach ($s['blocks'] as $b) DB::insert('page_blocks', ['page_id' => $pageId, 'position' => $b['position'], 'block_key' => $b['block_key'], 'type' => $b['type'], 'label' => $b['label'], 'enabled' => $b['enabled'], 'data' => $b['data'], 'schema_version' => $b['schema_version']]);
        });
        Cache::bump(); Search::reindex();
        self::snapshot($pageId, 'بازیابی نسخه ' . $version);
        return true;
    }
}
