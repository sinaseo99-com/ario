<?php
declare(strict_types=1);
namespace Ario;

/** جست‌وجوی سمت سرور روی نمایه search_docs (محصول منتشرشده/قابل‌مشاهده، برند، دسته، مقاله منتشرشده، صفحه عمومی). پیش‌نویس هرگز وارد نمایه نمی‌شود. */
final class Search
{
    /** نرمال‌سازی فقط برای جست‌وجو: ی/ک، ارقام، نیم‌فاصله، فاصله، خط‌تیره، اعراب؛ URLها هرگز با این تغییر نمی‌کنند */
    public static function norm(string $s): string
    {
        $s = Text::latinDigits($s);
        $s = mb_strtolower($s);
        $s = str_replace(['ي', 'ك', 'ۀ', 'ة', 'أ', 'إ', 'ٱ'], ['ی', 'ک', 'ه', 'ه', 'ا', 'ا', 'ا'], $s);
        $s = preg_replace('/[\p{Mn}\x{200c}\x{200d}\x{200f}\x{200e}\s_\-\.\/\(\)\[\]:،,؛«»"\'ـ]+/u', '', $s) ?? $s;
        return $s;
    }

    public static function reindex(): int
    {
        DB::exec('DELETE FROM {p}search_docs');
        $n = 0;
        $ins = function (string $type, int $id, string $title, string $body, string $url, string $snippet, ?string $img) use (&$n) {
            DB::exec('INSERT INTO {p}search_docs (doc_type, entity_id, title, title_norm, body_norm, url, snippet, image_url) VALUES (?,?,?,?,?,?,?,?)',
                [$type, $id, mb_substr($title, 0, 400), mb_substr(self::norm($title), 0, 500), self::norm($body), mb_substr($url, 0, 1000), mb_substr($snippet, 0, 400), $img]);
            $n++;
        };
        foreach (DB::all('SELECT p.*, b.name_fa bn, b.name_latin bl, c.name cn, c.display_name cd FROM {p}products p LEFT JOIN {p}brands b ON b.id = p.brand_id LEFT JOIN {p}product_category pc ON pc.product_id = p.id AND pc.is_primary = 1 LEFT JOIN {p}categories c ON c.id = pc.category_id WHERE ' . Catalog::LIST_WHERE) as $p) {
            $attrs = DB::all('SELECT name, raw_value FROM {p}product_attributes WHERE product_id = ? AND is_visible = 1', [$p['id']]);
            $body = $p['title'] . ' ' . $p['model'] . ' ' . $p['sku'] . ' ' . $p['bn'] . ' ' . $p['bl'] . ' ' . ($p['cd'] ?: $p['cn']) . ' ' . Text::plain((string)$p['summary']);
            foreach ($attrs as $a) $body .= ' ' . $a['name'] . ' ' . $a['raw_value'];
            $url = Catalog::productUrl((int)$p['id']) ?? '';
            if ($url === '') continue;
            $img = Catalog::mediaUrl(Catalog::cardImage((int)$p['id']));
            $ins('product', (int)$p['id'], $p['title'], $body, $url, Text::truncate(Text::plain((string)($p['summary'] ?: $p['body_html'])), 160), $img);
        }
        foreach (DB::all('SELECT * FROM {p}brands WHERE kind = \'brand\'') as $b) if ($b['filter_value']) $ins('brand', (int)$b['id'], 'محصولات ' . $b['name_fa'], $b['name_fa'] . ' ' . $b['name_latin'], '/product/?filter_brand=' . rawurlencode($b['filter_value']), 'برند ' . $b['name_fa'], Catalog::brand((int)$b['id'])['logo_url'] ?? null);
        foreach (DB::all('SELECT * FROM {p}categories WHERE public_path IS NOT NULL') as $c) $ins('category', (int)$c['id'], (string)($c['display_name'] ?: $c['name']), $c['name'] . ' ' . $c['display_name'], '/' . trim($c['public_path'], '/') . '/', 'دسته محصول', null);
        foreach (DB::all("SELECT a.*, pl.path_raw FROM {p}articles a JOIN {p}permalinks pl ON pl.target_type = 'article' AND pl.target_id = a.id AND pl.is_canonical = 1 WHERE a.status = 'published'") as $a)
            $ins('article', (int)$a['id'], $a['title'], $a['title'] . ' ' . $a['category_names'] . ' ' . $a['tag_names'] . ' ' . Text::plain((string)$a['body_html']), Text::urlFromPath($a['path_raw']), Text::truncate(Text::plain((string)($a['excerpt'] ?: $a['body_html'])), 160), $a['image_url']);
        foreach (DB::all("SELECT pg.*, pl.path_raw FROM {p}pages pg JOIN {p}permalinks pl ON pl.target_type = 'page' AND pl.target_id = pg.id AND pl.is_canonical = 1 WHERE pg.status = 'published' AND pg.template = 'page' AND pg.page_key NOT IN ('cart','checkout','account','account-security','proforma')") as $pg) {
            $html = (string)DB::val('SELECT data FROM {p}page_blocks WHERE page_id = ? ORDER BY position LIMIT 1', [$pg['id']]);
            $ins('page', (int)$pg['id'], $pg['title'], $pg['title'] . ' ' . Text::plain((string)(json_decode($html, true)['html'] ?? '')), Text::urlFromPath($pg['path_raw']), '', null);
        }
        return $n;
    }

    /** @return list<array<string,mixed>> */
    public static function query(string $q, string $type = '', int $limit = 60): array
    {
        $n = self::norm($q);
        if ($n === '') return [];
        $w = ' WHERE (title_norm LIKE ? OR body_norm LIKE ?)'; $par = ['%' . self::esc($n) . '%', '%' . self::esc($n) . '%'];
        if ($type !== '') { $w .= ' AND doc_type = ?'; $par[] = $type; }
        $rows = DB::all('SELECT doc_type, entity_id, title, title_norm, url, snippet, image_url FROM {p}search_docs' . $w . ' LIMIT 400', $par);
        foreach ($rows as &$r) {
            $r['rank'] = $r['title_norm'] === $n ? 4 : (str_starts_with($r['title_norm'], $n) ? 3 : (str_contains($r['title_norm'], $n) ? 2 : 1));
            if ($r['doc_type'] === 'product') $r['rank'] += 0.5;
        }
        unset($r);
        usort($rows, fn($a, $b) => $b['rank'] <=> $a['rank'] ?: strcmp($a['title'], $b['title']));
        return array_slice($rows, 0, $limit);
    }
    private static function esc(string $s): string { return addcslashes($s, '%_\\'); }
}
