<?php
declare(strict_types=1);
namespace Ario;

final class Text
{
    private const FA = ['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'];
    private const AR = ['٠','١','٢','٣','٤','٥','٦','٧','٨','٩'];

    /** ارقام فارسی و عربی → لاتین */
    public static function latinDigits(string $s): string
    {
        return str_replace(self::AR, range(0, 9), str_replace(self::FA, range(0, 9), $s));
    }
    /** ارقام لاتین → فارسی (برای نمایش) */
    public static function faDigits(string $s): string
    {
        return strtr($s, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹', '.' => '٫']);
    }
    public static function nfc(string $s): string
    {
        return class_exists('Normalizer') ? (\Normalizer::normalize($s, \Normalizer::FORM_C) ?: $s) : $s;
    }
    /** ی/ک عربی → فارسی؛ فقط برای جست‌وجو، هرگز برای URL */
    public static function searchNorm(string $s): string
    {
        return mb_strtolower(str_replace(["\u{200c}", 'ي', 'ك', 'ە'], [' ', 'ی', 'ک', 'ه'], self::latinDigits($s)));
    }

    /**
     * موبایل ایران → «09XXXXXXXXX» یا null.
     * می‌پذیرد: ارقام فارسی/عربی/لاتین، +98، 0098، 98، بدون صفر، فاصله و خط‌تیره.
     */
    public static function mobile(string $raw): ?string
    {
        $s = self::latinDigits(trim($raw));
        $s = preg_replace('/[\s\-\(\)\x{200c}\x{200f}\x{200e}\x{066c}\.]+/u', '', $s) ?? '';
        if (preg_match('/^(?:\+98|0098|98)(9\d{9})$/', $s, $m)) return '0' . $m[1];
        if (preg_match('/^0(9\d{9})$/', $s, $m)) return '0' . $m[1];
        if (preg_match('/^(9\d{9})$/', $s, $m)) return '0' . $m[1];
        return null;
    }
    public static function maskMobile(string $m): string
    {
        return strlen($m) === 11 ? substr($m, 0, 4) . '***' . substr($m, 7) : '***';
    }

    /** مسیر درخواست/منبع → کلید یکتا برای تطبیق (URL اصلی هرگز تغییر نمی‌کند، فقط کلید جست‌وجو) */
    public static function pathKey(string $path): string
    {
        $p = self::nfc(trim(rawurldecode($path), '/'));
        return mb_strtolower($p);
    }
    public static function pathHash(string $path): string { return sha1(self::pathKey($path)); }

    /** مسیر خام (دکودشده) → URL درصدکدشده با اسلش پایانی */
    public static function urlFromPath(string $raw): string
    {
        $raw = trim($raw, '/');
        if ($raw === '') return '/';
        return '/' . implode('/', array_map('rawurlencode', explode('/', $raw))) . '/';
    }

    public static function truncate(string $s, int $len): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', $s) ?? '');
        return mb_strlen($s) <= $len ? $s : rtrim(mb_substr($s, 0, $len - 1)) . '…';
    }
    public static function plain(string $html): string
    {
        $t = html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '<br/>', '</li>'], ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace('/\s+/u', ' ', $t) ?? '');
    }
    public static function ulid(): string
    {
        $alphabet = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
        $t = (int)(microtime(true) * 1000); $out = '';
        for ($i = 0; $i < 10; $i++) { $out = $alphabet[$t % 32] . $out; $t = intdiv($t, 32); }
        $r = random_bytes(16);
        for ($i = 0; $i < 16; $i++) $out .= $alphabet[ord($r[$i]) % 32];
        return $out;
    }
}
