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

    /** جایگزینی توکن‌های تنظیمات در یک رشته HTML (صفحه‌های CMS) */
    public static function fill(string $html): string
    {
        $s = Settings::all();
        $t = ['phone_tel' => e(preg_replace('/[^0-9+]/', '', (string)$s['phone_tel'])), 'phone_display' => e($s['phone_display']), 'address' => e($s['address']), 'about' => e($s['about']),
            'metal_cta_tel' => e(preg_replace('/[^0-9+]/', '', (string)$s['metal_cta_tel'])), 'metal_cta_label' => e($s['metal_cta_label'])];
        $t['service_form'] = self::serviceForm();
        return Links::localize(preg_replace_callback('/\{\{([a-z_]+)\}\}/', fn($m) => $t[$m[1]] ?? $m[0], $html) ?? $html);
    }

    /** فرم واقعی درخواست بررسی فنی/خدمات (جایگزین فرم نمایشی طرح) */
    public static function serviceForm(): string
    {
        return '<form class="service-request" method="post" action="/service-request" data-service-form novalidate><input type="hidden" name="csrf" value="' . e(Csrf::public('service')) . '"><input type="hidden" name="key" value="">'
            . '<div class="hp" aria-hidden="true"><label>وب‌سایت<input name="website" tabindex="-1" autocomplete="off"></label></div>'
            . '<label>نام و نام خانوادگی<input autocomplete="name" name="name" required maxlength="120"></label>'
            . '<label>موبایل<input autocomplete="tel" dir="ltr" inputmode="tel" name="mobile" pattern="[0۰٠][9۹٩][0-9۰-۹٠-٩]{9}" required type="tel"></label>'
            . '<label>مدل دستگاه<input name="model" required maxlength="160"></label>'
            . '<label>شرح ایراد یا سرویس موردنیاز<textarea name="issue" required rows="3" maxlength="1000"></textarea></label>'
            . '<button class="action" type="submit">ثبت درخواست</button><small>کارشناسان خدمات آریو پس از ثبت با شما تماس می‌گیرند.</small><output aria-live="polite"></output></form>';
    }

    /** فرم مشاوره صنعت (ثبت واقعی با برچسب صنعت) */
    public static function consultForm(string $industry, string $noteLabel = ''): string
    {
        $industry = $industry === 'metal' ? 'metal' : 'wood';
        $label = $noteLabel !== '' ? $noteLabel : ($industry === 'metal' ? 'جنس و ضخامت ورق، ابعاد قطعه و کاربرد موردنظر' : 'نوع کار و دستگاه موردنظر');
        return '<form class="service-request" method="post" action="/service-request" data-service-form novalidate><input type="hidden" name="csrf" value="' . e(Csrf::public('service')) . '"><input type="hidden" name="key" value=""><input type="hidden" name="type" value="consult"><input type="hidden" name="industry" value="' . $industry . '">'
            . '<div class="hp" aria-hidden="true"><label>وب‌سایت<input name="website" tabindex="-1" autocomplete="off"></label></div>'
            . '<label>نام و نام خانوادگی<input autocomplete="name" name="name" required maxlength="120"></label>'
            . '<label>موبایل<input autocomplete="tel" dir="ltr" inputmode="tel" name="mobile" pattern="[0۰٠][9۹٩][0-9۰-۹٠-٩]{9}" required type="tel"></label>'
            . '<label>' . e($label) . '<textarea name="issue" required rows="3" maxlength="1000"></textarea></label>'
            . '<button class="action" type="submit">ثبت درخواست مشاوره</button><small>کارشناسان آریو پس از ثبت با شما تماس می‌گیرند.</small><output aria-live="polite"></output></form>';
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
