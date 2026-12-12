<?php
declare(strict_types=1);
namespace Ario\Controllers;

use Ario\{Catalog, Csrf, Felder, DB, Dialogs, Http, Layout, Links, Plp, Seo, Settings, Text, Units, Cache};

/**
 * PDP: یک قالب داده‌محور برای همه محصول‌ها. هر بخش فقط وقتی نمایش داده می‌شود که داده‌اش در CMS باشد:
 * گالری، ویدئو، کاتالوگ، مشخصات گروه‌بندی‌شده، گزینه‌ها، پرسش‌ها، دیدگاه‌های منتشرشده، محصولات مشابه/مرتبط/لوازم.
 * قیمت، ستاره، تعداد دیدگاه، موجودی یا وعده خدمات ساختگی هرگز تولید نمی‌شود.
 */
final class ProductController
{
    public function show(array $p, string $requestPath): void
    {
        \Ario\Design::ctx('product', 'product:' . (int)$p['id']);
        $isPublic = $p['status'] === 'published';
        $preview = false;
        if (!$isPublic) {
            if (\Ario\Auth::user() && \Ario\Auth::can('products') && Http::get('preview') === '1') $preview = true;
            else \Ario\App::notFound();
        }
        $d = self::load($p);
        $url = Text::urlFromPath($p['_path_raw']);
        $robots = (!$isPublic || $p['catalog_visibility'] === 'hidden') ? 'noindex,follow' : 'index,follow';
        $desc = Text::truncate(Text::plain((string)($p['seo_description'] ?: $p['summary'] ?: $p['body_html'])), 160);
        $main = self::template($d, $url, $preview);
        header('Content-Type: text/html; charset=utf-8');
        if (!$isPublic) header('X-Robots-Tag: noindex');
        $ld = [Seo::organization(), Seo::breadcrumbs($d['crumbs']), self::productLd($d, $url)];
        if ($faq = self::faqLd($d)) $ld[] = $faq;
        echo Layout::page([
            'title' => ($p['seo_title'] ?: $p['title']) . ' | ' . Settings::get('site_name'), 'description' => $desc, 'canonical' => Seo::canon($p['seo_canonical'] ?? null, $url), 'robots' => $robots,
            'og_type' => 'product', 'og_image' => $d['mainUrl'], 'jsonld' => $ld, 'css' => 'pdp',
            'js' => ['navigation', 'finish', 'page-motion', 'model-rails', 'ario-pdp', 'pdp-plus', 'inquiry', 'search'],
        ], $main);
    }

    /** @return array<string,mixed> */
    public static function load(array $p): array
    {
        $id = (int)$p['id'];
        $brand = Catalog::brand($p['brand_id'] ? (int)$p['brand_id'] : null);
        $main = Catalog::mainImage($id);
        $blocks = [];
        foreach (DB::all('SELECT type, data FROM {p}product_blocks WHERE product_id = ? AND enabled = 1 ORDER BY position', [$id]) as $b) $blocks[$b['type']] = json_decode($b['data'], true) ?: [];
        $docs = DB::all("SELECT * FROM {p}product_documents WHERE product_id = ? AND status = 'published' ORDER BY position, id", [$id]);
        $cat = Catalog::primaryCategory($id);
        [$left, $latin] = self::splitTitle($p['title']);
        $crumbs = [['name' => 'آریو', 'url' => '/'], ['name' => $p['industry'] === 'metal' ? 'صنعت فلز' : 'صنعت چوب', 'url' => $p['industry'] === 'metal' ? '/metal/' : '/wood/']];
        if ($cat) $crumbs[] = ['name' => Plp::familyLabel($cat), 'url' => $cat['public_path'] ? '/' . trim($cat['public_path'], '/') . '/' : null];
        $crumbs[] = ['name' => $latin ?: $p['title'], 'url' => Text::urlFromPath($p['_path_raw'])];
        $feedback = DB::all("SELECT * FROM {p}feedback WHERE product_id = ? AND status = 'published' ORDER BY created_at DESC", [$id]);
        return ['p' => $p, 'id' => $id, 'brand' => $brand, 'main' => $main, 'mainUrl' => Catalog::mediaUrl($main), 'gallery' => Catalog::gallery($id), 'attrs' => Catalog::attributes($id),
            'blocks' => $blocks, 'docs' => $docs, 'cat' => $cat, 'left' => $left, 'latin' => $latin, 'crumbs' => $crumbs,
            'faqs' => DB::all("SELECT * FROM {p}product_faqs WHERE product_id = ? AND status = 'published' ORDER BY position, id", [$id]),
            'guide' => DB::all("SELECT * FROM {p}product_faqs WHERE product_id IS NULL AND kind = 'guide' AND status = 'published' ORDER BY position, id"),
            'reviews' => array_values(array_filter($feedback, fn($f) => $f['kind'] === 'review')), 'questions' => array_values(array_filter($feedback, fn($f) => $f['kind'] === 'question')),
            'similar' => self::similar($p, $cat), 'related' => self::relations($id, 'related'), 'accessories' => self::relations($id, 'accessory'),
            'state' => self::state($id)];
    }

    private static function state(int $id): ?string
    {
        $v = DB::val("SELECT raw_value FROM {p}product_attributes WHERE product_id = ? AND name = 'وضعیت' LIMIT 1", [$id]);
        return in_array($v, ['نو', 'کارکرده'], true) ? $v : null;
    }
    private static function similar(array $p, ?array $cat): array
    {
        if (!$cat) return [];
        $rows = Cache::remember('similar-' . $p['id'], 3600, fn() => DB::all('SELECT p.id FROM {p}products p JOIN {p}product_category pc ON pc.product_id = p.id AND pc.category_id = ? WHERE ' . Catalog::LIST_WHERE . ' AND p.id <> ? ORDER BY (p.brand_id <=> ?) DESC, p.id DESC LIMIT 12', [$cat['id'], $p['id'], $p['brand_id']]));
        $idx = Plp::index();
        return array_values(array_filter(array_map(fn($r) => $idx[(int)$r['id']] ?? null, $rows)));
    }
    private static function relations(int $id, string $type): array
    {
        $idx = Plp::index();
        $out = [];
        foreach (DB::all('SELECT related_id FROM {p}product_relations WHERE product_id = ? AND type = ? ORDER BY position', [$id, $type]) as $r) if (isset($idx[(int)$r['related_id']])) $out[] = $idx[(int)$r['related_id']];
        return $out;
    }

    /** «دستگاه دورکن Felder K945S» → ['دستگاه دورکن', 'Felder K945S'] */
    public static function splitTitle(string $t): array
    {
        if (preg_match('/^(.*?)\s*([A-Za-z][A-Za-z0-9\-\s\/\.]*)$/u', trim($t), $m) && trim($m[1]) !== '') return [trim($m[1]), trim($m[2])];
        return [trim($t), ''];
    }

    /** پیوند ویدئو → آدرس embed مجاز (فقط YouTube/آپارات) */
    public static function embed(string $url, bool $autoplay = false): ?string
    {
        if (preg_match('#^https://(?:www\.)?youtube\.com/watch\?v=([A-Za-z0-9_\-]{6,15})#', $url, $m) || preg_match('#^https://youtu\.be/([A-Za-z0-9_\-]{6,15})#', $url, $m)) return 'https://www.youtube-nocookie.com/embed/' . $m[1] . ($autoplay ? '?autoplay=1' : '');
        if (preg_match('#^https://www\.aparat\.com/v/([A-Za-z0-9]+)#', $url, $m) || preg_match('#^https://www\.aparat\.com/video/video/embed/videohash/([A-Za-z0-9]+)/vt/frame#', $url, $m)) return 'https://www.aparat.com/video/video/embed/videohash/' . $m[1] . '/vt/frame' . ($autoplay ? '?autoplay=1' : '');
        return null;
    }

    private static function productLd(array $d, string $url): array
    {
        $ld = Seo::product($d['p'], $d['brand'], $d['mainUrl'] ? Seo::abs($d['mainUrl']) : null, Seo::abs($url), $d['attrs'] ?? []);
        // امتیاز/نظر فقط از دیدگاه‌های واقعی منتشرشده همین کالا
        $rated = array_values(array_filter($d['reviews'], fn($r) => $r['rating'] !== null));
        if ($rated) {
            $avg = array_sum(array_column($rated, 'rating')) / count($rated);
            $ld['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => round($avg, 1), 'reviewCount' => count($rated), 'bestRating' => 5, 'worstRating' => 1];
        }
        if ($d['reviews']) $ld['review'] = array_map(fn($r) => array_filter(['@type' => 'Review', 'author' => ['@type' => 'Person', 'name' => $r['name'] ?: 'کاربر'], 'reviewBody' => $r['body'], 'datePublished' => substr($r['created_at'], 0, 10),
            'reviewRating' => $r['rating'] !== null ? ['@type' => 'Rating', 'ratingValue' => (int)$r['rating'], 'bestRating' => 5] : null]), $d['reviews']);
        return $ld;
    }
    private static function faqLd(array $d): ?array
    {
        $items = [];
        foreach (array_merge($d['faqs'], array_map(fn($q) => ['question' => $q['body'], 'answer' => $q['answer']], array_filter($d['questions'], fn($q) => !empty($q['answer'])))) as $f)
            $items[] = ['@type' => 'Question', 'name' => $f['question'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f['answer']]];
        return $items ? ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $items] : null;
    }

    // ───────────────────────── قالب ─────────────────────────

    public static function template(array $d, string $url, bool $preview): string
    {
        $p = $d['p']; $id = $d['id']; $brand = $d['brand']; $B = $d['blocks'];
        $btn = e((string)Settings::get('inquiry_button'));
        $inq = 'data-inquire data-product="' . $id . '" data-title="' . e($p['title']) . '" data-brand="' . e($brand['name_fa'] ?? '') . '"';
        $h = '<main class="catalogpage pdp" data-product="' . $id . '">';
        if ($preview) $h .= '<p class="ario-preview" role="status">پیش‌نمایش خصوصی — این محصول پیش‌نویس است و برای بازدیدکنندگان دیده نمی‌شود.</p>';
        // بردکرامب
        $h .= '<nav aria-label="مسیر صفحه" class="crumb">';
        $n = count($d['crumbs']);
        foreach ($d['crumbs'] as $i => $c) {
            $href = $c['url'] ?? ($c['href'] ?? null);
            $h .= $i === $n - 1 ? '<span aria-current="page">' . e($c['name']) . '</span>' : ($href ? '<a href="' . e($href) . '">' . e($c['name']) . '</a>' : e($c['name'])) . ' <i>‹</i> ';
        }
        $h .= '</nav>';

        // ── اولین نما: خرید + گالری
        $h .= '<div class="pdp-top"><div class="pdp-buy">';
        if ($brand) {
            $bu = Catalog::brandUrl($brand);
            $inner = ($brand['logo_url'] ? '<img alt="' . e($brand['name_latin'] ?: $brand['name_fa']) . '" src="' . e($brand['logo_url']) . '">' : '') . ($bu ? 'دستگاه‌های ' . e($brand['name_fa']) . ' ←' : e($brand['name_fa']));
            $h .= $bu ? '<a class="pdp-brand" href="' . e($bu) . '">' . $inner . '</a>' : '<span class="pdp-brand">' . $inner . '</span>';
        }
        $hl = $B['headline'] ?? null;
        if ($hl && !empty($hl['text'])) { [$hl1, $hl2] = self::splitTitle($hl['text']); $h .= '<h1>' . ($hl2 !== '' ? e($hl1) . '<br><bdi>' . e($hl2) . '</bdi>' : e($hl1)) . '</h1>'; }
        else $h .= '<h1>' . ($d['latin'] !== '' ? e($d['left']) . '<br><bdi>' . e($d['latin']) . '</bdi>' : e($d['left'])) . '</h1>';
        if ($d['state']) $h .= '<p class="state-badge"><span>' . e($d['state'] === 'نو' ? 'نو' : 'کارکرده') . '</span></p>';
        if ($p['summary']) $h .= '<p>' . e($p['summary']) . '</p>';
        if (!empty($B['keytiles']['items'])) {
            $h .= '<details class="fold"><summary>ویژگی‌های بیشتر</summary><div class="keytiles">';
            foreach ($B['keytiles']['items'] as $t) $h .= '<div><small>' . e($t['label']) . '</small><b>' . e($t['value']) . '</b></div>';
            $h .= '</div></details>';
        } else {
            $tiles = array_slice(array_values(array_filter($d['attrs'], fn($a) => !in_array($a['name'], ['برند', 'وضعیت'], true))), 0, 4);
            if ($tiles) { $h .= '<div class="keytiles">'; foreach ($tiles as $t) $h .= '<div><small>' . e($t['name']) . '</small><b>' . e(Plp::digits($t['raw_value'])) . '</b></div>'; $h .= '</div>'; }
        }
        $h .= '<p class="supply-note"><span class="sn-ico">' . Plp::icon('shield') . '</span><span>وضعیت عرضه و زمان تحویل با استعلام همین مدل تأیید می‌شود.</span></p>';
        $h .= '<button class="action cta-big" id="inquire" type="button" ' . $inq . '><span class="cta-ico">' . Plp::icon('quote') . '</span><span class="cta-label">' . $btn . '</span> <span aria-hidden="true" class="cta-arrow">←</span></button></div>';
        $h .= self::gallery($d) . '</div>';

        // ── نوار ظرفیت
        if (!empty($B['factbar']['items'])) {
            $h .= '<section aria-label="ظرفیت دستگاه" class="factbar">';
            $byName = []; foreach ($d['attrs'] as $a) $byName[$a['name']] = $a;
            foreach ($B['factbar']['items'] as $f) {
                $val = $f['value']; $unit = $f['unit'] ?? '';
                $a = isset($f['attr']) ? ($byName[$f['attr']] ?? null) : null;
                if ($a && $a['unit'] && $a['num_min'] !== null) {                 // مقدار از خود مشخصه رکورد می‌آید
                    $fmt = fn(float $v) => Text::faDigits(rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.'));
                    $val = (float)$a['num_min'] === (float)$a['num_max'] ? $fmt((float)$a['num_min']) : $fmt((float)$a['num_min']) . '–' . $fmt((float)$a['num_max']); $unit = Units::label($a['unit']);
                } elseif (isset($f['attr']) && !$a) continue;                       // مشخصه حذف شده؛ ادعای بی‌پشتوانه نشان داده نمی‌شود
                $h .= '<div><small>' . e($f['label']) . '</small><b>' . e($val) . '</b> <em>' . e($unit) . '</em></div>';
            }
            $h .= '</section>';
        } else {
            $m = '';
            foreach ($d['attrs'] as $a) if ((int)$a['is_highlight'] && $a['unit'] && $a['num_min'] !== null) {
                $fmt = fn(float $v) => Text::faDigits(rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.'));
                $v = (float)$a['num_min'] === (float)$a['num_max'] ? $fmt((float)$a['num_min']) : $fmt((float)$a['num_min']) . '–' . $fmt((float)$a['num_max']);
                $m .= '<div><small>' . e($a['short_label'] ?: $a['name']) . '</small><b>' . e($v) . '</b> <em>' . e(Units::label($a['unit'])) . '</em></div>';
            }
            if ($m) $h .= '<section aria-label="ظرفیت دستگاه" class="factbar">' . $m . '</section>';
        }

        // ── بخش‌ها (همه پشت‌سرهم؛ نوار بخش‌ها چسبنده)
        $secs = [];
        $secs[] = ['overview', 'توضیحات کالا', self::overview($d, Felder::forProduct($d))];
        $secs[] = ['specs', 'مشخصات فنی', self::specs($d)];
        $fx = Felder::forProduct($d); $fxIco = [];
        if ($fx) foreach (Felder::sections($d, $fx) as [$fid, $flbl, $fico, $fhtml]) { $secs[] = [$fid, $flbl, $fhtml]; $fxIco[$fid] = $fico; }
        $videos = array_values(array_filter($d['docs'], fn($x) => $x['kind'] === 'video' && self::embed($x['url'])));
        if ($videos) $secs[] = ['video', 'ویدئوی محصول', self::videoSection($videos)];
        $cat = self::catalogue($d); if ($cat !== '') $secs[] = ['catalogue', 'کاتالوگ', $cat];
        $ico = $fxIco + ['overview' => 'doc', 'specs' => 'specs', 'video' => 'play', 'catalogue' => 'catalog', 'reviews' => 'star', 'qa' => 'help'];
        $h .= '<div class="detail-reading pdp-tabs" data-pdp-tabs><nav aria-label="بخش‌های این دستگاه" class="pdp-nav" data-pdp-nav role="tablist">';
        foreach ($secs as [$sid, $lbl]) $h .= '<a href="#' . $sid . '" role="tab" aria-controls="' . $sid . '">' . Plp::icon($ico[$sid] ?? 'doc') . '<span>' . e($lbl) . '</span></a>';
        $h .= '</nav><div class="pdp-panels">';
        foreach ($secs as [$sid, , $html]) $h .= $html;
        $h .= '</div></div>';

        // ── مرتبط‌ها (خارج از محدوده چسبندگی نوار)
        if ($d['similar']) $h .= self::rail('similar', 'مدل‌های مشابه', $d['similar'], $d['cat'] && $d['cat']['public_path'] ? '/' . trim($d['cat']['public_path'], '/') . '/' : '/product/');
        $h .= '<div class="pdp-after">' . self::qa($d) . self::reviews($d) . '</div>';
        if ($d['related']) $h .= self::rail('related', 'محصولات مرتبط', $d['related'], null);
        if ($d['accessories']) $h .= self::rail('accessories', 'لوازم سازگار', $d['accessories'], null);
        $h .= '<button class="action quote-mobile" type="button" hidden ' . $inq . '>' . $btn . '</button>';
        // دیالوگ بزرگ‌نمایی
        if ($d['mainUrl']) $h .= '<dialog aria-label="تصویر کامل" id="pdp-zoom"><form method="dialog"><bdi>' . e($d['latin'] ?: $p['title']) . '</bdi><button aria-label="بستن" autofocus class="icon-dismiss" title="بستن">' . Plp::icon('close') . '</button></form><img alt="' . e($d['main']['alt'] ?: $p['title']) . '" src="' . e($d['mainUrl']) . '" data-zoom-img></dialog>';
        $h .= Dialogs::inquiry();
        return $h . '</main>';
    }

    private static function gallery(array $d): string
    {
        $p = $d['p'];
        $imgs = [];                                   // [url, alt, full]
        if ($d['mainUrl']) $imgs[] = [$d['mainUrl'], $d['main']['alt'] ?: $p['title']];
        foreach ($d['gallery'] as $g) $imgs[] = [Catalog::mediaUrl($g), $g['alt'] ?: $p['title']];
        $videos = array_values(array_filter($d['docs'], fn($x) => $x['kind'] === 'video' && self::embed($x['url'])));
        $views = $d['blocks']['views']['items'] ?? [];
        $h = '<div class="pdp-gallery">';
        if ($imgs) {
            $h .= '<button aria-label="باز کردن تصویر کامل ' . e($p['title']) . '" class="stage-machine" type="button" data-stage><span class="machine-window"><img alt="' . e($imgs[0][1]) . '" src="' . e($imgs[0][0]) . '" data-stage-img></span><span aria-hidden="true" class="zoomicon">' . Plp::icon('compare') . '</span></button>';
        } else {
            $h .= '<div class="stage-machine noimage" role="img" aria-label="تصویر این دستگاه هنوز بارگذاری نشده"><span>تصویر دستگاه به‌زودی</span></div>';
        }
        if ($videos) {
            $v = $videos[0];
            $h .= '<div hidden id="hero-video" data-stage-video><div class="player" data-embed="' . e((string)self::embed($v['url'], true)) . '" data-title="' . e($v['title'] ?: $p['title']) . '"></div>' . ($v['source_url'] ? '<a class="media-credit" rel="noopener" target="_blank" href="' . e($v['source_url']) . '">مشاهده در منبع ↗</a>' : '') . '</div>';
        }
        $tiles = count($imgs) + ($videos ? 1 : 0) + count($views);
        if ($tiles > 1) {
            $h .= '<div aria-label="نمایش عکس دستگاه" class="pdp-views" role="group">';
            foreach ($imgs as $i => [$u, $alt]) $h .= '<button aria-pressed="' . ($i === 0 ? 'true' : 'false') . '" type="button" data-view-src="' . e($u) . '" data-view-alt="' . e($alt) . '"><span class="thumbview"><img alt="" loading="lazy" src="' . e($u) . '" onerror="this.remove()"></span>' . ($i === 0 ? 'نمای کامل' : 'تصویر ' . Text::faDigits((string)($i + 1))) . '</button>';
            if ($videos) $h .= '<button aria-pressed="false" data-video type="button">▶ ویدئوی محصول</button>';
            if ($views && $imgs) {
                $h .= '<details class="viewfold"><summary>نماهای نزدیک دستگاه</summary><div>';
                foreach ($views as $vw) if ($vw['label'] !== 'نمای کامل') $h .= '<button aria-pressed="false" style="--origin:' . e($vw['origin']) . ';--zoom:' . e((string)$vw['zoom']) . '" type="button" data-view-src="' . e($imgs[0][0]) . '" data-view-origin="' . e($vw['origin']) . '" data-view-zoom="' . e((string)$vw['zoom']) . '"><span class="thumbview"><img alt="" src="' . e($imgs[0][0]) . '"></span>' . e($vw['label']) . '</button>';
                $h .= '</div></details>';
            }
            $h .= '</div>';
        }
        return $h . '</div>';
    }

    private static function head(string $icon, string $title, string $sub = ''): string
    {
        return '<div class="sec-head"><span class="sec-ico">' . Plp::icon($icon) . '</span><div><h2>' . e($title) . '</h2>' . ($sub !== '' ? '<p>' . e($sub) . '</p>' : '') . '</div></div>';
    }

    private static function overview(array $d, ?array $fx = null): string
    {
        $p = $d['p']; $B = $d['blocks'];
        $h = '<section class="info-panel" id="overview">' . self::head('doc', 'معرفی ' . ($d['latin'] ? $d['left'] . ' ' . $d['latin'] : $p['title']));
        $long = '';
        if (!empty($B['longcopy'])) {
            $lc = $B['longcopy'];
            if (!empty($lc['lead'])) $h .= '<p class="lead">' . e($lc['lead']) . '</p>';
            foreach ($lc['sections'] ?? [] as $s) { $long .= '<h3>' . e($s['heading']) . '</h3>'; foreach ($s['paragraphs'] as $pp) $long .= '<p>' . e($pp) . '</p>'; }
        } elseif ($p['body_html']) {
            $long = Links::localize((string)$p['body_html']);
        } elseif ($p['summary']) {
            $h .= '<p class="lead">' . e($p['summary']) . '</p>';
        } else {
            $h .= '<p>توضیحات این محصول هنوز ثبت نشده است. برای دریافت اطلاعات، استعلام ثبت کنید.</p>';
        }
        if ($long !== '') {
            $h .= '<div class="readmore" data-readmore data-expanded="false"><div class="readmore-window"><div id="product-long-copy" class="readmore-body">' . $long . '</div></div>'
                . '<div class="readmore-rule" hidden><button aria-controls="product-long-copy" aria-expanded="false" type="button"><span>مشاهده بیشتر</span>' . Plp::icon('chev') . '</button></div></div>';
        }
        if ($fx) $h .= Felder::overviewExtra($fx);
        foreach ($d['docs'] as $x) if ($x['kind'] === 'link' && preg_match('#^https://#', $x['url'])) {
            $t = trim(preg_replace('/\s*[↗↖⇗]+\s*$/u', '', (string)($x['title'] ?: 'منبع')));
            $h .= '<a class="source src-card" rel="noopener" target="_blank" href="' . e($x['url']) . '"><span class="src-ico">' . Plp::icon('link') . '</span><span class="src-txt"><small>منبع و مرجع رسمی</small><b>' . e($t) . '</b></span><span class="src-go">' . Plp::icon('ext') . '</span></a>';
        }
        if (!empty($B['options']['items'])) {
            $h .= '<details class="fold opt-fold"><summary><span class="fold-ico">' . Plp::icon('gear') . '</span>تجهیزات و گزینه‌های سفارش<span class="fold-chev">' . Plp::icon('chev') . '</span></summary><section id="features"><h2>' . e($B['options']['title'] ?? 'گزینه‌های پیکربندی') . '</h2><div class="pdp-options">';
            foreach ($B['options']['items'] as $o) $h .= '<article><h3>' . e($o['title']) . '</h3><p>' . e($o['text']) . '</p></article>';
            $h .= '</div></section></details>';
        }
        $h .= '<p class="pub-links sec-actions"><a href="/تعمیر-سرویس-نگهداری-ماشین-آلات-چوب/">' . Plp::icon('tool') . 'خدمات و نگهداری دستگاه</a> <a href="/ارتباط-با-ما/">' . Plp::icon('phone') . 'تماس با تیم فروش آریو</a></p>';
        return $h . '</section>';
    }

    private static function specs(array $d): string
    {
        $B = $d['blocks'];
        $h = '<section class="sheet info-panel" id="specs">' . self::head('specs', 'مشخصات فنی' . ($d['latin'] ? ' ' . $d['latin'] : ''), (string)($B['spec_groups']['intro'] ?? '')) . '<div class="spec-data">';
        if (!$d['attrs'] && empty($B['spec_groups'])) {
            // مشخصات فنی ثبت نشده: جدول از اطلاعات خود سایت و عرضه ساخته می‌شود (ادعای فنی ساخته نمی‌شود)
            $facts = Plp::fallbackFacts([], (string)($d['brand']['name_fa'] ?? ''), $d['cat'] ? Plp::familyLabel($d['cat']) : '', (string)($d['state'] ?? ''), 6);
            $h .= '<div class="spec-group"><h3>اطلاعات کلی مدل</h3><dl>';
            foreach ($facts as [$k, $v]) $h .= '<div><dt>' . e($k) . '</dt><dd>' . e($v) . '</dd></div>';
            return $h . '</dl></div><p class="spec-note">مشخصات فنی کامل این مدل با استعلام از تیم فروش آریو ارسال می‌شود.</p></div></section>';
        }
        if (!empty($B['spec_groups']['groups'])) {
            $byName = []; foreach ($d['attrs'] as $a) $byName[$a['name']] = $a;
            foreach ($B['spec_groups']['groups'] as $g) {
                $h .= '<div class="spec-group"><h3>' . e($g['title']) . '</h3><dl>';
                foreach ($g['items'] as $it) {
                    $val = $it['value'];
                    if (isset($it['attr'])) { if (!isset($byName[$it['attr']])) continue; $val = Plp::digits($byName[$it['attr']]['raw_value']); }   // مقدار از مشخصه رکورد
                    $h .= '<div><dt>' . e($it['name']) . '</dt><dd>' . e($val) . '</dd></div>';
                }
                $h .= '</dl></div>';
            }
        } else {
            $groups = [];
            foreach ($d['attrs'] as $a) $groups[(string)($a['group_name'] ?: '')][] = $a;
            foreach ($groups as $gn => $items) {
                $h .= '<div class="spec-group">' . ($gn !== '' ? '<h3>' . e($gn) . '</h3>' : '') . '<dl>';
                foreach ($items as $a) $h .= '<div><dt>' . e($a['name']) . '</dt><dd>' . e(Plp::digits($a['raw_value'])) . '</dd></div>';
                $h .= '</dl></div>';
            }
        }
        if (!empty($B['config_table']['rows'])) {
            $t = $B['config_table'];
            $h .= '<div class="config-compare"><table><caption>' . e($t['caption'] ?? 'گزینه‌های پیکربندی') . '</caption><thead><tr>';
            foreach ($t['head'] as $c) $h .= '<th scope="col">' . e($c) . '</th>';
            $h .= '</tr></thead><tbody>';
            foreach ($t['rows'] as $r) { $h .= '<tr>'; foreach ($r as $i => $c) $h .= $i === 0 ? '<th scope="row">' . e($c) . '</th>' : '<td>' . e($c) . '</td>'; $h .= '</tr>'; }
            $h .= '</tbody></table></div>';
        }
        if (!empty($B['fit_guide']['sections'])) {
            $h .= '<div class="fit-guide">';
            foreach ($B['fit_guide']['sections'] as $s) $h .= '<div><h3>' . e($s['heading']) . '</h3><p>' . e($s['text']) . '</p></div>';
            $h .= '</div>';
        }
        return $h . '</div></section>';
    }

    private static function videoSection(array $videos): string
    {
        $h = '<section class="info-panel" id="video">' . self::head('play', 'ویدئوی محصول');
        foreach ($videos as $v) {
            $h .= '<div class="player" data-embed="' . e((string)self::embed($v['url'], true)) . '" data-title="' . e($v['title']) . '">'
                . ($v['thumb_url'] ? '<button class="watch" type="button"><img alt="" loading="lazy" src="' . e($v['thumb_url']) . '" onerror="this.remove()"><strong>▶ پخش ' . e($v['title'] ?: 'ویدئو') . '</strong></button>' : '<button class="watch" type="button"><strong>▶ پخش ' . e($v['title'] ?: 'ویدئو') . '</strong></button>') . '</div>'
                . ($v['source_url'] ? '<a class="media-credit" rel="noopener" target="_blank" href="' . e($v['source_url']) . '">مشاهده در ' . e($v['source_name'] ?: 'منبع') . ' ↗</a>' : '');
        }
        return $h . '</section>';
    }

    private static function catalogue(array $d): string
    {
        $pdfs = array_values(array_filter($d['docs'], fn($x) => $x['kind'] === 'pdf' && preg_match('#^https://#', $x['url'])));
        $notes = $d['blocks']['catalog_notes'] ?? null;
        if (!$pdfs && !$notes) return '';
        $p = $d['p']; $brand = $d['brand'];
        $h = '<section class="info-panel cat-hero" id="catalogue">' . self::head('catalog', (string)($notes['title'] ?? 'کاتالوگ ' . $p['title']), (string)($notes['subtitle'] ?? ''));
        $h .= '<div class="cat-grid"><div class="cat-visual" aria-hidden="true"><div class="book"><i class="pages"></i><i class="pages p2"></i><div class="cover">'
            . ($brand && !empty($brand['logo_url']) ? '<span class="cv-logo"><img alt="" src="' . e($brand['logo_url']) . '"></span>' : '<span class="cv-logo cv-text">' . e((string)($brand['name_fa'] ?? 'آریو')) . '</span>')
            . ($d['mainUrl'] ? '<img class="cv-photo" alt="" loading="lazy" src="' . e($d['mainUrl']) . '" onerror="this.remove()">' : '')
            . '<b class="cv-title">' . e($d['latin'] !== '' ? $d['latin'] : $p['title']) . '</b><small>CATALOG</small><em class="sheen"></em></div></div><span class="orb o1"></span><span class="orb o2"></span></div>';
        $h .= '<div class="cat-body">';
        if (!empty($notes['items'])) {
            $h .= '<dl class="catalog-notes">';
            foreach ($notes['items'] as $i) $h .= '<div><dt><span class="tick">' . Plp::icon('check') . '</span>' . e($i['term']) . '</dt><dd>' . e($i['text']) . '</dd></div>';
            $h .= '</dl>';
        }
        $h .= '<div class="dl-list">';
        foreach ($pdfs as $x) {
            $lang = $x['lang'] !== 'fa' ? ' <small class="chip">زبان اصلی: ' . e(strtoupper($x['lang'])) . '</small>' : ' <small class="chip">فارسی</small>';
            $h .= '<a class="action dl-card" rel="noopener" target="_blank" href="' . e($x['url']) . '"><span class="dl-ico">' . Plp::icon('pdf') . '</span><span class="dl-txt"><b>' . e($x['title'] ?: 'دانلود کاتالوگ') . '</b>' . $lang . '</span><span class="dl-go">' . Plp::icon('download') . '</span></a>';
        }
        if (!$pdfs) $h .= '<button class="action dl-card" type="button" data-inquire data-product="' . (int)$d['id'] . '" data-title="' . e($p['title']) . '" data-brand="' . e((string)($brand['name_fa'] ?? '')) . '"><span class="dl-ico">' . Plp::icon('quote') . '</span><span class="dl-txt"><b>درخواست کاتالوگ کامل از تیم فروش</b></span><span class="dl-go">' . Plp::icon('send') . '</span></button>';
        return $h . '</div></div></div></section>';
    }

    private static function stars(float $v): string
    {
        $h = '<span class="starline" role="img" aria-label="امتیاز ' . e(Text::faDigits((string)round($v, 1))) . ' از ۵">';
        for ($i = 1; $i <= 5; $i++) $h .= '<span class="' . ($v >= $i - 0.25 ? 'on' : '') . '">' . Plp::icon('star') . '</span>';
        return $h . '</span>';
    }

    private static function reviews(array $d): string
    {
        $rated = array_values(array_filter($d['reviews'], fn($r) => $r['rating'] !== null));
        $avg = $rated ? array_sum(array_column($rated, 'rating')) / count($rated) : 0.0;
        $h = '<section class="info-panel" id="reviews">' . self::head('star', 'نقد و نظرات کاربران', $d['reviews'] ? Text::faDigits((string)count($d['reviews'])) . ' دیدگاه تأییدشده' : 'اولین دیدگاه را شما ثبت کنید');
        $h .= '<div class="rv-wrap"><aside class="rv-sum">';
        if ($rated) $h .= '<p class="rating-summary"><b>' . e(Text::faDigits((string)round($avg, 1))) . '</b><span>از ۵</span></p>' . self::stars($avg) . '<small>' . e(Text::faDigits((string)count($rated))) . ' امتیاز</small>';
        else $h .= '<p class="rating-summary"><b>—</b></p>' . self::stars(0) . '<small>هنوز امتیازی ثبت نشده</small>';
        $h .= '</aside><div class="rv-list">';
        if ($d['reviews']) {
            $h .= '<ul class="feedback-list">';
            foreach ($d['reviews'] as $r) {
                $nm = trim((string)($r['name'] ?: 'کاربر'));
                $h .= '<li><span class="av">' . e(mb_substr($nm, 0, 1)) . '</span><div><b>' . e($nm) . '</b>' . ($r['rating'] !== null ? ' ' . self::stars((float)$r['rating']) : '') . '<p>' . e($r['body']) . '</p></div></li>';
            }
            $h .= '</ul>';
        } else $h .= '<div class="rv-empty">' . Plp::icon('quote') . '<p>هنوز دیدگاه تأییدشده‌ای برای این مدل ثبت نشده است.</p></div>';
        $h .= '</div></div>';
        return $h . self::feedbackForm($d, 'review', 'دیدگاهتان را بنویسید', 'دیدگاه شما *') . '</section>';
    }
    private static function qa(array $d): string
    {
        $h = '<section class="info-panel" id="qa">' . self::head('help', 'پرسش و پاسخ محصول', 'پاسخ پرسش‌های رایج و پرسش‌های کاربران');
        if ($d['faqs'] || $d['guide']) {
            $h .= '<div class="qa-block"><h3>راهنمای آریو</h3><p>پاسخ پرسش‌های رایج هنگام انتخاب این دستگاه</p>';
            $first = true;
            foreach (array_merge($d['faqs'], $d['guide']) as $f) { $h .= '<details' . ($first ? ' open' : '') . '><summary>' . e($f['question']) . '</summary><p>' . e($f['answer']) . '</p></details>'; $first = false; }
            $h .= '</div>';
        }
        $answered = array_filter($d['questions'], fn($q) => true);
        if ($answered) {
            $h .= '<div class="qa-block"><h3>پرسش‌های کاربران</h3>';
            foreach ($answered as $q) $h .= '<details><summary>' . e($q['body']) . '</summary>' . ($q['answer'] ? '<p>' . e($q['answer']) . '</p>' : '<p><em>هنوز پاسخی ثبت نشده است.</em></p>') . '</details>';
            $h .= '</div>';
        }
        return $h . self::feedbackForm($d, 'question', 'پرسش خود را بپرسید', 'پرسش شما *') . '</section>';
    }
    private static function feedbackForm(array $d, string $kind, string $title, string $label): string
    {
        $rate = '';
        if ($kind === 'review') {
            $rate = '<fieldset class="rate"><legend>امتیاز شما (اختیاری)</legend><div class="rate-in">';
            foreach ([5, 4, 3, 2, 1] as $n) $rate .= '<input type="radio" name="rating" id="rt' . $n . '" value="' . $n . '"><label for="rt' . $n . '" title="' . e(Text::faDigits((string)$n)) . ' از ۵">' . Plp::icon('star') . '<span class="sr">' . e(Text::faDigits((string)$n)) . ' از ۵</span></label>';
            $rate .= '</div></fieldset>';
        }
        return '<div class="feedback fb-card"><h3 class="fb-title">' . e($title) . '</h3><form method="post" action="/feedback" data-feedback><input type="hidden" name="product" value="' . (int)$d['id'] . '"><input type="hidden" name="kind" value="' . $kind . '"><input type="hidden" name="csrf" value="' . e(Csrf::public('feedback')) . '">'
            . '<p class="fb-note">متن شما پیش از انتشار بازبینی می‌شود. بخش‌های موردنیاز با <b>*</b> علامت‌گذاری شده‌اند.</p>'
            . '<div class="hp" aria-hidden="true"><label>وب‌سایت<input name="website" tabindex="-1" autocomplete="off"></label></div>'
            . '<label class="fb-body">' . e($label) . '<textarea name="body" minlength="5" maxlength="2000" required rows="6"></textarea></label>'
            . '<div class="fb-row"><label>نام (اختیاری)<input name="name" maxlength="120" autocomplete="name"></label>' . $rate . '</div>'
            . '<div class="fb-send"><button type="submit">' . Plp::icon('send') . ($kind === 'review' ? 'ارسال دیدگاه' : 'ارسال پرسش') . '</button><output aria-live="polite"></output></div></form></div>';
    }

    private static function rail(string $id, string $title, array $items, ?string $more): string
    {
        $h = '<section class="pdp-related" id="' . e($id) . '"><div class="line"><h2>' . e($title) . '</h2>' . ($more ? '<a href="' . e($more) . '">مشاهده همه ←</a>' : '') . '</div><div class="units">';
        foreach ($items as $p) $h .= Plp::card($p);
        return $h . '</div></section>';
    }
}
