<?php
declare(strict_types=1);
namespace Ario;

/** قالب‌های HTML تولیدشده از طراحی (توکن {{name}}) و قالب‌های PHP پنل. */
final class Tpl
{
    public static function generated(string $name, array $extra = []): string
    {
        $file = ARIO_APP . '/templates/generated/' . $name;
        $html = (string)file_get_contents($file);
        $s = Settings::all();
        $tokens = [
            'phone_tel' => e(preg_replace('/[^0-9+]/', '', (string)$s['phone_tel'])),
            'phone_display' => e($s['phone_display']),
            'address' => e($s['address']),
            'about' => e($s['about']),
            'metal_cta_tel' => e(preg_replace('/[^0-9+]/', '', (string)$s['metal_cta_tel'])),
            'metal_cta_label' => e($s['metal_cta_label']),
        ] + $extra;
        $out = preg_replace_callback('/\{\{([a-z_]+)\}\}/', fn($m) => $tokens[$m[1]] ?? $m[0], $html) ?? $html;
        return Links::localize($out);
    }

    /** قالب PHP پنل/صفحات؛ متغیرها به‌صورت محلی در دسترس‌اند */
    public static function php(string $name, array $vars = []): string
    {
        extract($vars, EXTR_SKIP);
        ob_start();
        require ARIO_APP . '/templates/' . $name . '.php';
        return (string)ob_get_clean();
    }
}
