<?php
declare(strict_types=1);
namespace Ario\Controllers;

use Ario\{Http, Layout, Pages, Plp, Search, Settings, Text};

final class SearchController
{
    private const TYPES = ['product' => 'محصول', 'brand' => 'برند', 'category' => 'دسته', 'article' => 'مقاله', 'page' => 'صفحه'];

    public function page(): void
    {
        \Ario\Design::ctx('search');
        $q = trim(Http::get('s', Http::get('q')));
        $type = array_key_exists(Http::get('type'), self::TYPES) ? Http::get('type') : '';
        $all = $q !== '' ? Search::query($q, '') : [];
        $counts = array_count_values(array_column($all, 'doc_type'));
        $rows = $type ? array_values(array_filter($all, fn($r) => $r['doc_type'] === $type)) : $all;
        $limit = max(24, (int)Http::get('limit', '24')); $shown = array_slice($rows, 0, $limit);
        $h = '<main class="publication seven" data-page="search">' . Pages::crumb('جست‌وجو در آریو')
            . '<header class="seven-hero photo"><div><h1>' . ($q !== '' ? 'نتیجهٔ جست‌وجو' : 'دنبال چه می‌گردید؟') . '</h1><p>مدل دستگاه، نام برند یا موضوع موردنظرتان را بنویسید.</p></div><img alt="جزئیات دورکن فلدر" src="/assets/media/k945s-detail.webp"></header>'
            . '<section aria-label="نتایج جست‌وجو" id="search-page" class="discover"><form class="discover-form" method="get" action="/" role="search"><span class="glass" aria-hidden="true"></span><input type="search" name="s" value="' . e($q) . '" autocomplete="off" placeholder="نام محصول، کد مدل یا موضوع مقاله" aria-label="جست‌وجو در آریو"' . ($q === '' ? ' autofocus' : '') . '><button class="search-go">جست‌وجو</button></form>';
        if ($q !== '') {
            $h .= '<div class="discover-tabs">';
            $h .= '<a href="' . e('/?' . http_build_query(['s' => $q])) . '" aria-pressed="' . ($type === '' ? 'true' : 'false') . '">همه ' . e(Text::faDigits((string)count($all))) . '</a>';
            foreach (self::TYPES as $k => $lbl) if (!empty($counts[$k])) $h .= '<a href="' . e('/?' . http_build_query(['s' => $q, 'type' => $k])) . '" aria-pressed="' . ($type === $k ? 'true' : 'false') . '">' . e($lbl . ' ' . Text::faDigits((string)$counts[$k])) . '</a>';
            $h .= '</div>';
            $h .= '<p class="discover-status" role="status">' . ($rows ? e(Text::faDigits((string)count($rows))) . ' نتیجه' : 'نتیجه‌ای پیدا نشد. نام کوتاه‌تر یا کد مدل را امتحان کنید.') . '</p>';
            $h .= '<div class="discover-list">';
            foreach ($shown as $r) {
                $h .= '<a class="discover-hit" href="' . e($r['url']) . '">' . ($r['image_url'] ? '<img alt="" loading="lazy" src="' . e($r['image_url']) . '">' : '<span class="noimg" aria-hidden="true"></span>')
                    . '<span><small>' . e(self::TYPES[$r['doc_type']] ?? '') . '</small><b>' . e($r['title']) . '</b>' . ($r['snippet'] !== '' ? '<em>' . e($r['snippet']) . '</em>' : '') . '</span></a>';
            }
            $h .= '</div>';
            if (count($rows) > $limit) $h .= '<div class="discover-tail"><a class="action" href="' . e('/?' . http_build_query(['s' => $q, 'type' => $type, 'limit' => $limit + 24])) . '">نمایش نتایج بیشتر</a></div>';
            if (!$rows) $h .= '<p class="empty"><a href="/">پاک کردن جست‌وجو</a> · <a href="/product/">مشاهده همه محصولات ←</a> · <a href="tel:' . e(preg_replace('/[^0-9+]/', '', (string)Settings::get('phone_tel'))) . '">مشاوره با آریو</a></p>';
        } else {
            $h .= '<p class="discover-status">نام محصول، کد مدل (مثل K945S یا K 945 S)، برند یا موضوع مقاله را بنویسید.</p>';
        }
        $h .= '</section>' . Pages::strip('مرور بر اساس صنعت', Pages::industryItems()) . '</main>';
        header('Content-Type: text/html; charset=utf-8');
        echo Layout::page(['title' => ($q !== '' ? 'جست‌وجوی «' . $q . '» | ' : 'جست‌وجو در آریو | ') . Settings::get('site_name'), 'robots' => 'noindex,follow', 'css' => 'seven', 'js' => ['navigation', 'finish', 'page-motion', 'search', 'seven']], $h);
    }

    /** پیشنهاد زنده برای منوی جست‌وجو */
    public function suggest(): void
    {
        $q = trim(Http::get('q'));
        $rows = $q === '' ? [] : array_slice(Search::query($q), 0, 8);
        Http::json(['q' => $q, 'items' => array_map(fn($r) => ['type' => self::TYPES[$r['doc_type']] ?? '', 'title' => $r['title'], 'url' => $r['url']], $rows)]);
    }
}
