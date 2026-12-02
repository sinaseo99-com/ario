<?php
declare(strict_types=1);
namespace Ario;

/** کتابخانه کاتالوگ: سندها از جدول catalog_docs خوانده می‌شوند و از پنل مدیریت می‌شوند (فایل بارگذاری‌شده یا نشانی خارجی). */
final class Library
{
    public const TONES = ['tool' => 'ابزار (سبز)', 'machine' => 'ماشین‌آلات (آبی)', 'glue' => 'چسب (کهربایی)'];
    private const MAX_PDF = 40 * 1024 * 1024;

    /** @return list<array<string,mixed>> */
    public static function docs(bool $onlyPublished = true): array
    {
        return DB::all('SELECT * FROM {p}catalog_docs' . ($onlyPublished ? " WHERE status = 'published'" : '') . ' ORDER BY position, id');
    }

    /** نشانی عمومی فایل: مسیر بارگذاری‌شده نسبی است و نشانی خارجی دست‌نخورده می‌ماند */
    public static function href(array $d): string
    {
        $u = (string)$d['file_url'];
        return $d['file_kind'] === 'upload' ? '/' . ltrim($u, '/') : $u;
    }

    public static function render(): string
    {
        $docs = self::docs();
        $brands = array_values(array_unique(array_filter(array_column($docs, 'brand'))));
        $fams = array_values(array_unique(array_filter(array_column($docs, 'family'))));
        $opt = fn(array $a) => implode('', array_map(fn($v) => '<option>' . e($v) . '</option>', $a));
        $h = '<section class="seven-filters"><label>نام کاتالوگ<input id="doc-query" placeholder="مثلاً لایکو" type="search" autocomplete="off"></label>'
            . '<label>برند<select id="doc-brand"><option value="">همه</option>' . $opt($brands) . '</select></label>'
            . '<label>خانواده محصول<select id="doc-family"><option value="">همه</option>' . $opt($fams) . '</select></label></section><p id="doc-count" role="status" aria-live="polite"></p><div class="seven-docs">';
        foreach ($docs as $d) {
            $href = e(self::href($d)); $tone = isset(self::TONES[$d['tone']]) ? $d['tone'] : 'machine';
            $cover = trim((string)$d['cover_image']);
            $h .= '<article class="seven-doc ' . $tone . '" data-brand="' . e($d['brand']) . '" data-family="' . e($d['family']) . '"><div class="cover"><span>' . e($d['cover_label'] ?: $d['title']) . '</span><strong>' . e($d['family']) . '</strong><bdi>PDF</bdi>'
                . ($cover !== '' ? '<img alt="" loading="lazy" src="' . e($cover) . '">' : '') . '</div><h2>' . e($d['title']) . '</h2><p>' . e(trim($d['brand'] . ' · ' . $d['family'], ' ·')) . '</p>'
                . '<button type="button" data-pdf="' . $href . '">پیش‌نمایش سند</button> <a href="' . $href . '" rel="noopener" target="_blank">باز کردن PDF ↗</a></article>';
        }
        $h .= '</div><p class="doc-empty" id="doc-empty" hidden>کاتالوگی با این انتخاب پیدا نشد. فیلترها را پاک کنید یا نام کوتاه‌تری بنویسید.</p><button hidden id="clear-doc" type="button">پاک کردن فیلترها</button>'
            . '<dialog id="doc-view"><header><h2></h2><button aria-label="بستن" type="button">×</button></header><iframe title="پیش‌نمایش کاتالوگ"></iframe>'
            . '<p class="doc-fallback">اگر پیش‌نمایش در مرورگر شما نمایش داده نشد، فایل اصلی را باز کنید.</p><a rel="noopener" target="_blank">باز کردن فایل اصلی ↗</a></dialog>';
        return $h;
    }

    /** ذخیره PDF بارگذاری‌شده؛ نام تصادفی، بررسی امضای %PDF و نوع MIME. مسیر نسبی به ریشه وب را برمی‌گرداند. */
    public static function savePdf(array $f): array
    {
        if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new \RuntimeException('بارگذاری فایل ناموفق بود (خطای ' . (int)($f['error'] ?? -1) . ').');
        if (!is_uploaded_file($f['tmp_name'])) throw new \RuntimeException('فایل آپلودشده معتبر نیست.');
        if ($f['size'] > self::MAX_PDF) throw new \RuntimeException('حجم PDF بیش از ۴۰ مگابایت است.');
        $head = (string)file_get_contents($f['tmp_name'], false, null, 0, 1024);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        if (!str_contains($head, '%PDF-') || $mime !== 'application/pdf') throw new \RuntimeException('فقط فایل PDF معتبر پذیرفته می‌شود.');
        if (preg_match('/<\?php|<\?=/i', (string)file_get_contents($f['tmp_name']))) throw new \RuntimeException('فایل شامل محتوای نامجاز است.');
        $dir = ARIO_ROOT . '/uploads/catalog';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) throw new \RuntimeException('پوشه بارگذاری قابل نوشتن نیست.');
        $name = bin2hex(random_bytes(10)) . '.pdf';
        if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) throw new \RuntimeException('ذخیره فایل ممکن نشد.');
        return ['path' => 'uploads/catalog/' . $name, 'size' => (int)$f['size']];
    }
}
