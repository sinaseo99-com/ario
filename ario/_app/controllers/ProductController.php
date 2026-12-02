<?php
declare(strict_types=1);
namespace Ario\Controllers;

use Ario\{Catalog, Csrf, Layout, Links, Seo, Settings, Text, Units, Http};

final class ProductController
{
    public function show(array $p, string $requestPath): void
    {
        $isPublic = $p['status'] === 'published';
        // پیش‌نویس هرگز عمومی نیست؛ مدیر وارد‌شده با پیش‌نمایش خصوصی می‌بیند
        $preview = false;
        if (!$isPublic) {
            if (\Ario\Auth::user() && \Ario\Auth::can('products') && Http::get('preview') === '1') $preview = true;
            else \Ario\App::notFound();
        }
        $id = (int)$p['id'];
        $url = Text::urlFromPath($p['_path_raw']);
        $brand = Catalog::brand($p['brand_id'] ? (int)$p['brand_id'] : null);
        $mainImg = Catalog::mainImage($id);
        $mainUrl = Catalog::mediaUrl($mainImg);
        $gallery = Catalog::gallery($id);
        $attrs = Catalog::attributes($id);
        $cat = Catalog::primaryCategory($id);

        $crumbs = [['name' => 'آریو', 'url' => '/'], ['name' => $p['industry'] === 'metal' ? 'صنعت فلز' : 'صنعت چوب', 'url' => null, 'href' => '/#' . ($p['industry'] === 'metal' ? 'metal' : 'wood')]];
        if ($cat) $crumbs[] = ['name' => $cat['display_name'] ?: $cat['name'], 'url' => $cat['public_path'] ? '/' . trim($cat['public_path'], '/') . '/' : null];
        [$left, $latin] = self::splitTitle($p['title']);
        $crumbs[] = ['name' => $latin ?: $p['title'], 'url' => $url];

        $isDraft = !$isPublic;
        $robots = ($isDraft || $p['catalog_visibility'] === 'hidden') ? 'noindex,follow' : 'index,follow';
        $desc = Text::truncate(Text::plain((string)($p['seo_description'] ?: $p['summary'] ?: $p['body_html'])), 160);
        $main = Tpl_product($p, $left, $latin, $brand, $mainImg, $mainUrl, $gallery, $attrs, $crumbs, $url, $preview);
        header('Content-Type: text/html; charset=utf-8');
        if ($isDraft) header('X-Robots-Tag: noindex');
        echo Layout::page([
            'title' => ($p['seo_title'] ?: $p['title']) . ' | ' . Settings::get('site_name'),
            'description' => $desc, 'canonical' => $url, 'robots' => $robots, 'og_type' => 'product', 'og_image' => $mainUrl,
            'jsonld' => [Seo::organization(), Seo::breadcrumbs($crumbs), Seo::product($p, $brand, $mainUrl ? Seo::abs($mainUrl) : null, Seo::abs($url))],
            'css' => ['design', 'studio', 'collection', 'editorial', 'finish', 'modern', 'catalog', 'ario'],
            'js' => ['navigation', 'finish', 'inquiry'],
        ], $main);
    }

    /** «دستگاه دورکن Felder K945S» → ['دستگاه دورکن', 'Felder K945S'] */
    public static function splitTitle(string $t): array
    {
        if (preg_match('/^(.*?)\s*([A-Za-z][A-Za-z0-9\-\s\/\.]*)$/u', trim($t), $m) && trim($m[1]) !== '') return [trim($m[1]), trim($m[2])];
        return [trim($t), ''];
    }
}

/** رندر main صفحه محصول با همان ساختار HTML طراحی */
function Tpl_product(array $p, string $left, string $latin, ?array $brand, ?array $img, ?string $imgUrl, array $gallery, array $attrs, array $crumbs, string $url, bool $preview): string
{
    $id = (int)$p['id'];
    $h = '<main class="catalogpage">';
    if ($preview) $h .= '<p class="ario-preview" role="status">پیش‌نمایش خصوصی — این محصول پیش‌نویس است و برای بازدیدکنندگان دیده نمی‌شود.</p>';
    // بردکرامب
    $h .= '<nav aria-label="مسیر صفحه" class="crumb">';
    $n = count($crumbs);
    foreach ($crumbs as $i => $c) {
        $last = $i === $n - 1;
        $href = $c['url'] ?? ($c['href'] ?? null);
        $h .= $last ? '<span aria-current="page">' . e($c['name']) . '</span>' : ($href ? '<a href="' . e($href) . '">' . e($c['name']) . '</a>' : e($c['name']));
        if (!$last) $h .= ' <i>‹</i> ';
    }
    $h .= '</nav><div class="detail"><div class="detailcopy">';
    if ($brand) {
        $bu = Catalog::brandUrl($brand);
        $mark = $brand['logo_url'] ? '<img alt="' . e($brand['name_fa']) . '" class="brandmark" src="' . e($brand['logo_url']) . '">' : '<span class="brandname">' . e($brand['name_fa']) . '</span>';
        $h .= $bu ? '<a href="' . e($bu) . '">' . $mark . '</a>' : $mark;
    }
    $h .= '<h1>' . ($latin !== '' ? e($left) . '<br><bdi>' . e($latin) . '</bdi>' : e($left)) . '</h1>';
    if ($p['summary']) $h .= '<p>' . e($p['summary']) . '</p>';
    // شاخص‌ها
    $metrics = '';
    foreach ($attrs as $a) {
        if (!(int)$a['is_highlight']) continue;
        if ($a['unit'] && $a['num_min'] !== null) {
            $lo = (float)$a['num_min']; $hi = (float)$a['num_max'];
            $fmt = fn(float $v) => Text::faDigits(rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.'));
            $val = $lo === $hi ? $fmt($lo) : $fmt($lo) . '–' . $fmt($hi);
            $metrics .= '<div><strong>' . e($val) . '</strong> ' . e(Units::label($a['unit'])) . ' ' . e($a['short_label'] ?: $a['name']) . '</div>';
        } else {
            $metrics .= '<div><strong>' . e($a['raw_value']) . '</strong> ' . e($a['short_label'] ?: $a['name']) . '</div>';
        }
    }
    if ($metrics !== '') $h .= '<div class="metrics">' . $metrics . '</div>';
    $h .= '<button class="action" id="inquire" type="button">' . e((string)Settings::get('inquiry_button')) . '</button>';
    $h .= '<noscript><a class="action" href="/inquiry/?p=' . $id . '">' . e((string)Settings::get('inquiry_button')) . '</a></noscript></div>';
    if ($imgUrl) {
        $h .= '<a aria-label="دیدن تصویر اصلی ' . e($p['title']) . '" class="detailphoto" href="' . e($imgUrl) . '"><img alt="' . e($img['alt'] ?: $p['title']) . '" src="' . e($imgUrl) . '"'
            . ($img['width'] ? ' width="' . (int)$img['width'] . '" height="' . (int)$img['height'] . '"' : '') . '><span>نمایش تصویر کامل ↗</span></a>';
    } else {
        $h .= '<div class="detailphoto noimage" role="img" aria-label="تصویر این دستگاه هنوز بارگذاری نشده"><span>تصویر دستگاه به‌زودی</span></div>';
    }
    $h .= '</div>';
    if ($gallery) {
        $h .= '<ul class="ario-gallery" aria-label="گالری تصاویر">';
        foreach ($gallery as $g) $h .= '<li><a href="' . e((string)Catalog::mediaUrl($g)) . '"><img alt="' . e($g['alt'] ?: $p['title']) . '" loading="lazy" src="' . e((string)Catalog::mediaUrl($g)) . '"></a></li>';
        $h .= '</ul>';
    }
    // مشخصات + امکانات
    $h .= '<section class="reading"><div><h2>مشخصات فنی</h2>';
    if ($attrs) {
        $h .= '<dl>';
        foreach ($attrs as $a) $h .= '<div><dt>' . e($a['name']) . '</dt><dd>' . e($a['raw_value']) . '</dd></div>';
        $h .= '</dl>';
    } else $h .= '<p>مشخصات فنی این دستگاه هنوز ثبت نشده است. برای دریافت اطلاعات، استعلام ثبت کنید.</p>';
    $h .= '</div><div>';
    if ($p['body_html']) $h .= '<h2>معرفی و امکانات دستگاه</h2>' . Links::localize((string)$p['body_html']);
    if ($brand && ($bu = Catalog::brandUrl($brand))) $h .= '<a href="' . e($bu) . '">سایر دستگاه‌های ' . e($brand['name_fa']) . ' ←</a>';
    $h .= '</div></section>';
    if ($p['video_url'] && preg_match('#^https://www\.aparat\.com/video/video/embed/videohash/[A-Za-z0-9]+/vt/frame$#', $p['video_url'])) {
        $h .= '<section class="reading ario-video"><div><h2>ویدئوی دستگاه</h2><div class="ario-embed"><iframe loading="lazy" allowfullscreen title="ویدئوی ' . e($p['title']) . '" src="' . e($p['video_url']) . '"></iframe></div></div></section>';
    }
    // فرم استعلام (فقط نام و موبایل)
    $btn = e((string)Settings::get('inquiry_button'));
    $h .= '<dialog id="lead"><form id="lead-form" method="post" action="/inquiry" novalidate><div class="line"><h2>' . $btn . '</h2><button class="dismiss" type="button">بستن ×</button></div>'
        . '<p>' . e($p['title']) . ($brand ? ' · برند ' . e($brand['name_fa']) : '') . '</p>'
        . '<input type="hidden" name="product" value="' . $id . '"><input type="hidden" name="csrf" value="' . e(Csrf::public('inquiry')) . '"><input type="hidden" name="key" value="' . bin2hex(random_bytes(16)) . '">'
        . '<div class="hp" aria-hidden="true"><label>وب‌سایت<input name="website" tabindex="-1" autocomplete="off"></label></div>'
        . '<label>نام و نام خانوادگی<input autocomplete="name" name="name" required maxlength="120"></label>'
        . '<label>موبایل<input autocomplete="tel" dir="ltr" inputmode="tel" name="mobile" pattern="[0۰٠][9۹٩][0-9۰-۹٠-٩]{9}" placeholder="09xxxxxxxxx" required type="tel"></label>'
        . '<p class="hint">کارشناسان فروش آریو پس از ثبت درخواست با شما تماس می‌گیرند.</p>'
        . '<button class="action" type="submit">ثبت درخواست</button><output aria-live="polite"></output></form></dialog>';
    return $h . '</main>';
}
