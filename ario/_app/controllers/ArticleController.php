<?php
declare(strict_types=1);
namespace Ario\Controllers;

use Ario\{DB, Layout, Links, Seo, Settings, Text, Http};

final class ArticleController
{
    public function show(array $a, string $canonicalPath, bool $preview = false): void
    {
        if ($a['status'] !== 'published' && !$preview) \Ario\App::notFound();
        $url = Text::urlFromPath($canonicalPath);
        $body = Links::localize((string)$a['body_html']);
        // فهرست مطالب از h2 (id می‌گیرند)
        $toc = []; $n = 0;
        $body = preg_replace_callback('#<h2([^>]*)>(.*?)</h2>#us', function ($m) use (&$toc, &$n) { $id = 'part-' . $n++; $toc[] = [$id, Text::plain($m[2])]; return '<h2 id="' . $id . '"' . $m[1] . '>' . $m[2] . '</h2>'; }, $body) ?? $body;
        $cat = trim(explode('،', (string)$a['category_names'])[0]);
        $h = '<main class="publication journal-story"><nav aria-label="مسیر صفحه" class="crumb"><a href="/">آریو</a> ‹ <span aria-current="page">' . e($a['title']) . '</span></nav>';
        $h .= '<div class="pub-intro"><div>' . ($cat !== '' ? '<p>' . e($cat) . '</p>' : '') . '<h1>' . e($a['title']) . '</h1>'
            . ($a['date_flag'] === null && $a['source_date'] ? '<p class="meta"><time datetime="' . e(substr((string)$a['source_date'], 0, 10)) . '">' . e(Text::faDigits(substr((string)$a['source_date'], 0, 10))) . '</time></p>' : '') . '</div>'
            . ($a['image_url'] ? '<img alt="' . e($a['image_alt'] ?: $a['title']) . '" loading="lazy" src="' . e($a['image_url']) . '">' : '') . '</div>';
        if (count($toc) > 1) { $h .= '<details class="contents"><summary>فهرست مطالب</summary><nav class="pub-links">'; foreach ($toc as [$id, $t]) $h .= '<a href="#' . $id . '">' . e($t) . '</a>'; $h .= '</nav></details>'; }
        foreach (json_decode((string)$a['video_urls'], true) ?: [] as $v) if (preg_match('#^https://www\.aparat\.com/video/video/embed/videohash/[A-Za-z0-9]+/vt/frame$#', $v)) $h .= '<div class="ario-embed"><iframe loading="lazy" allowfullscreen title="' . e($a['title']) . '" src="' . e($v) . '"></iframe></div>';
        $h .= '<article class="reader-body">' . $body . '</article></main>';
        header('Content-Type: text/html; charset=utf-8');
        $ld = ['@context' => 'https://schema.org', '@type' => 'BlogPosting', 'headline' => $a['title'], 'inLanguage' => 'fa-IR', 'mainEntityOfPage' => Seo::abs($url)];
        if ($a['image_url']) $ld['image'] = $a['image_url'];
        if ($a['date_flag'] === null && $a['source_date']) $ld['datePublished'] = substr((string)$a['source_date'], 0, 10);
        $ld['publisher'] = ['@type' => 'Organization', 'name' => Settings::get('site_name')];
        echo Layout::page(['title' => ($a['seo_title'] ?: $a['title']) . ' | ' . Settings::get('site_name'), 'description' => ($a['seo_description'] ?: Text::truncate(Text::plain((string)($a['excerpt'] ?: $a['body_html'])), 160)), 'canonical' => Seo::canon($a['seo_canonical'] ?? null, $url),
            'robots' => $a['status'] === 'published' ? 'index,follow' : 'noindex,nofollow', 'og_type' => 'article', 'og_image' => $a['image_url'], 'jsonld' => [Seo::organization(), $ld], 'css' => 'publication', 'js' => ['navigation', 'finish', 'page-motion', 'search']], $h);
    }

    /** فهرست موقت /blog/ و /all-posts/: صفحه بلاگ از طرح/منو کنار گذاشته شده؛ مسیر زنده نه حذف می‌شود نه ریدایرکت (تصمیم در گزارش مهاجرت) */
    public function archive(): void
    {
        $pageNo = max(1, (int)Http::get('page', '1')); $per = 20;
        $total = (int)DB::val("SELECT COUNT(*) FROM {p}articles WHERE status = 'published'");
        $rows = DB::all("SELECT a.*, pl.path_raw FROM {p}articles a JOIN {p}permalinks pl ON pl.target_type = 'article' AND pl.target_id = a.id AND pl.is_canonical = 1 WHERE a.status = 'published' ORDER BY (a.date_flag IS NULL) DESC, a.source_date DESC LIMIT $per OFFSET " . (($pageNo - 1) * $per));
        $h = '<main class="publication"><nav aria-label="مسیر صفحه" class="crumb"><a href="/">آریو</a> ‹ <span aria-current="page">مقالات</span></nav><h1>مقالات آریو</h1><div class="discover-list">';
        foreach ($rows as $r) $h .= '<a class="discover-hit" href="' . e(Text::urlFromPath($r['path_raw'])) . '">' . ($r['image_url'] ? '<img alt="" loading="lazy" src="' . e($r['image_url']) . '">' : '<span class="noimg"></span>') . '<span><small>' . e(explode('،', (string)$r['category_names'])[0]) . '</small><b>' . e($r['title']) . '</b></span></a>';
        $h .= '</div><nav class="list-pages">';
        for ($i = 1; $i <= (int)ceil($total / $per); $i++) $h .= $i === $pageNo ? '<span class="pg" aria-current="page">' . Text::faDigits((string)$i) . '</span>' : '<a class="pg" href="/blog/?page=' . $i . '">' . Text::faDigits((string)$i) . '</a>';
        $h .= '</nav></main>';
        header('Content-Type: text/html; charset=utf-8');
        echo Layout::page(['title' => 'مقالات | ' . Settings::get('site_name'), 'robots' => 'noindex,follow', 'canonical' => '/blog/', 'css' => 'publication'], $h);
    }
}
