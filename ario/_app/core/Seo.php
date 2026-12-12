<?php
declare(strict_types=1);
namespace Ario;

final class Seo
{
    /** URL مطلق از مسیر نسبی سایت */
    public static function abs(string $path): string
    {
        return preg_match('#^https?://#', $path) ? $path : Http::baseUrl() . $path;
    }

    /** نشانی مطلق تصویر برای متاتگ/اسکیما: فایل کپی‌شدهٔ uploads روی همین نصب → آدرس مطلق همین نصب؛ وگرنه آدرس اصلی (هرگز مسیر نسبی) */
    public static function mediaAbs(string $u): string
    {
        if (preg_match('#^https?://(?:www\.)?([^/]+)(/wp-content/uploads/[^?\#]*)#i', $u, $m) && in_array(strtolower($m[1]), array_merge(['ario.co'], Base::hosts() ?: []), true) && is_file(ARIO_ROOT . rawurldecode($m[2]))) return Http::baseUrl() . $m[2];
        return self::abs($u);
    }

    /** canonical ذخیره‌شده از منبع؛ اگر به دامنهٔ خود سایت اشاره کند، به مسیر نسبی (با مسیر پایهٔ فعلی) تبدیل می‌شود */
    public static function canon(?string $stored, string $default): string
    {
        $stored = trim((string)$stored);
        if ($stored === '') return $default;
        if (preg_match('#^https?://([^/]+)(/.*)?$#i', $stored, $m)) {
            $own = array_merge(Base::hosts() ?: [], ['ario.co', 'www.ario.co'], [strtolower((string)parse_url(Http::baseUrl(), PHP_URL_HOST))]);
            return in_array(strtolower($m[1]), $own, true) ? ($m[2] ?? '/') : $stored;
        }
        return $stored[0] === '/' ? $stored : $default;
    }

    public static function organization(): array
    {
        $s = Settings::all();
        return [
            '@context' => 'https://schema.org', '@type' => 'Organization',
            'name' => $s['site_name'], 'url' => Http::baseUrl() . '/',
            'logo' => self::abs('/assets/media/ario.png'),
            'telephone' => '+98' . ltrim(preg_replace('/\D/', '', (string)$s['phone_tel']), '0'),
            'address' => ['@type' => 'PostalAddress', 'streetAddress' => $s['address'], 'addressCountry' => 'IR'],
            'sameAs' => array_values(array_filter(array_map(fn($k) => preg_match('#^https?://#', (string)$s[$k]) ? (string)$s[$k] : null, ['social_aparat', 'social_linkedin', 'social_youtube', 'social_telegram', 'social_instagram']))),
        ];
    }
    public static function website(): array
    {
        return ['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => Settings::get('site_name'), 'url' => Http::baseUrl() . '/', 'inLanguage' => 'fa-IR'];
    }

    /** @param array<int,array{name:string,url:?string}> $crumbs */
    public static function breadcrumbs(array $crumbs): array
    {
        $items = []; $i = 1;
        foreach ($crumbs as $c) {
            if ($c['url'] === null) continue;           // فقط حلقه‌های با URL پایدار وارد اسکیما می‌شوند
            $items[] = ['@type' => 'ListItem', 'position' => $i++, 'name' => $c['name'], 'item' => self::abs($c['url'])];
        }
        return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $items];
    }

    /** Product بدون Offer/قیمت/امتیاز؛ فقط از داده واقعی همان رکورد */
    public static function product(array $p, ?array $brand, ?string $image, string $url, array $attrs = []): array
    {
        $d = ['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $p['title'], 'url' => $url, 'inLanguage' => 'fa-IR'];
        $desc = Text::plain((string)($p['summary'] ?: $p['body_html']));
        if ($desc !== '') $d['description'] = Text::truncate($desc, 300);
        if ($image) $d['image'] = $image;
        if ($brand) $d['brand'] = ['@type' => 'Brand', 'name' => $brand['name_latin'] ?: $brand['name_fa']];
        if ($p['model'] !== '') $d['model'] = $p['model'];
        if (!empty($p['sku'])) $d['sku'] = $p['sku'];
        $props = [];
        foreach ($attrs as $a) { $n = trim((string)($a['name'] ?? $a['label'] ?? '')); $v = trim((string)($a['raw_value'] ?? $a['value'] ?? '')); if ($n !== '' && $v !== '') $props[] = ['@type' => 'PropertyValue', 'name' => $n, 'value' => $v]; }
        if ($props) $d['additionalProperty'] = $props;
        return $d;
    }

    /** یک @graph یکپارچه: Organization و WebSite با @id پایدار + گره صفحه (نوع بر اساس صفحه) + مسیر ناوبری؛ بدون هیچ داده شخصی */
    public static function graph(string $type, string $name, string $url, string $desc, array $crumbs = [], array $extra = [], bool $site = true): array
    {
        $base = Http::baseUrl(); $org = self::organization(); $web = self::website(); unset($org['@context'], $web['@context']);
        $org['@id'] = $base . '/#organization'; $web['@id'] = $base . '/#website'; $web['publisher'] = ['@id' => $org['@id']];
        $page = ['@type' => $type, '@id' => $url . '#webpage', 'url' => $url, 'name' => $name, 'inLanguage' => 'fa-IR', 'isPartOf' => ['@id' => $web['@id']]];
        if ($desc !== '') $page['description'] = Text::truncate(Text::plain($desc), 300);
        $nodes = [$org, $web, $page + $extra];
        if ($crumbs) { $bc = self::breadcrumbs($crumbs); unset($bc['@context']); $bc['@id'] = $url . '#breadcrumb'; $nodes[2]['breadcrumb'] = ['@id' => $bc['@id']]; $nodes[] = $bc; }
        return ['@context' => 'https://schema.org', '@graph' => $nodes];
    }

    public static function ldScript(array ...$graphs): string
    {
        $out = '';
        foreach ($graphs as $g) $out .= '<script type="application/ld+json">' . json_encode($g, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';
        return $out;
    }
}
