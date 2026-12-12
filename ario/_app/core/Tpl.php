<?php
declare(strict_types=1);
namespace Ario;

/** قالب‌های HTML تولیدشده از طراحی (توکن {{name}}) و قالب‌های PHP پنل. */
final class Tpl
{
    /** توکن‌های تنظیمات (منبع واحد اطلاعات تماس)؛ مقدارها برای درج در HTML escape شده‌اند */
    public static function tokens(): array
    {
        $s = Settings::all();
        $tel = fn(string $k) => e(preg_replace('/[^0-9+]/', '', (string)$s[$k]));
        $url = fn(string $k) => e(preg_match('#^(https?://|/)#', (string)$s[$k]) ? (string)$s[$k] : '#');
        $rows = '';
        foreach ([1, 2] as $i) if (trim((string)$s["hours_{$i}_label"]) !== '' && trim((string)$s["hours_$i"]) !== '') $rows .= '<div><dt>' . e($s["hours_{$i}_label"]) . '</dt><dd>' . e($s["hours_$i"]) . '</dd></div>';
        return [
            'phone_tel' => $tel('phone_tel'), 'phone_display' => e($s['phone_display']), 'address' => e($s['address']), 'about' => e($s['about']),
            'phone2_tel' => $tel('phone2_tel'), 'phone2_display' => e($s['phone2_display']), 'email' => e($s['email']),
            'whatsapp_url' => $url('whatsapp_url'), 'tour_url' => $url('tour_url'), 'hours_rows' => $rows,
            'social_aparat' => $url('social_aparat'), 'social_linkedin' => $url('social_linkedin'), 'social_youtube' => $url('social_youtube'),
            'social_telegram' => $url('social_telegram'), 'social_instagram' => $url('social_instagram'),
            'metal_cta_tel' => $tel('metal_cta_tel'), 'metal_cta_label' => e($s['metal_cta_label']),
        ] + Design::siteTokens();
    }

    public static function generated(string $name, array $extra = []): string
    {
        $html = (string)file_get_contents(ARIO_APP . '/templates/generated/' . $name);
        $tokens = self::tokens() + $extra;
        if (str_contains($html, '{{nav_main}}')) $tokens['nav_main'] = Nav::header();
        if (str_contains($html, '{{nav_utility}}')) $tokens['nav_utility'] = Nav::utility();
        if (str_contains($html, '{{footer_cols}}')) $tokens['footer_cols'] = Nav::footerCols();
        $rep = fn(string $t) => preg_replace_callback('/\{\{([a-z0-9_]+)\}\}/', fn($m) => $tokens[$m[1]] ?? $m[0], $t) ?? $t;
        return Links::localize($rep($rep($html)));      // دور دوم: توکن‌های تماس داخل نشانی‌ها و عنوان آیتم‌های منو
    }

    /** جایگزینی توکن‌های تنظیمات و فرم‌ها در یک رشته HTML (صفحه‌های CMS) */
    public static function fill(string $html): string
    {
        $t = self::tokens();
        $t['service_form'] = self::serviceForm();       // فرم قدیمی (سازگاری)
        $t['form_service'] = self::sevenForm('service');
        $t['form_consult'] = self::sevenForm('consult');
        $t['form_agency'] = self::sevenForm('agency');
        if (str_contains($html, '{{catalog_library}}')) $t['catalog_library'] = Library::render();
        return Links::localize(preg_replace_callback('/\{\{([a-z0-9_]+)\}\}/', fn($m) => $t[$m[1]] ?? $m[0], $html) ?? $html);
    }

    private static function field(string $name, string $label, string $control): string { return '<label>' . e($label) . $control . '</label>'; }
    private static function sel(string $name, array $opts, bool $req = true): string
    {
        $h = '<select name="' . $name . '"' . ($req ? ' required' : '') . '><option value="">انتخاب کنید</option>';
        foreach ($opts as $o) $h .= '<option>' . e($o) . '</option>';
        return $h . '</select>';
    }
    public const SERVICE_TYPES = ['سرویس و نگهداری', 'تعمیر و اورهال', 'اسپیندل موتور'];
    public const CONSULT_SUBJECTS = ['انتخاب دستگاه', 'هماهنگی بازدید از شوروم', 'اطلاعات فروش'];
    public const AGENCY_FIELDS = ['چوب', 'فلز', 'چوب و فلز'];

    /** فرم‌های واقعی صفحه‌های طرح تازه: خدمات، مشاوره، عاملیت (ثبت در همان صندوق استعلام) */
    public static function sevenForm(string $type): string
    {
        $h = '<form class="live-form" method="post" action="/service-request" data-live-form="' . $type . '" novalidate><input type="hidden" name="csrf" value="' . e(Csrf::public('service')) . '"><input type="hidden" name="key" value=""><input type="hidden" name="type" value="' . $type . '">'
            . '<div class="hp" aria-hidden="true"><label>وب‌سایت<input name="website" tabindex="-1" autocomplete="off"></label></div>'
            . self::field('name', 'نام و نام خانوادگی', '<input name="name" required maxlength="120" autocomplete="name" type="text">')
            . self::field('mobile', 'شماره موبایل', '<input autocomplete="tel" dir="ltr" inputmode="tel" name="mobile" pattern="[0۰٠][9۹٩][0-9۰-۹٠-٩]{9}" required type="tel">');
        if ($type === 'service') {
            $h .= self::field('service', 'نوع خدمت', self::sel('service', self::SERVICE_TYPES)) . self::field('model', 'برند و مدل دستگاه', '<input name="model" required maxlength="160" type="text">');
            $ok = 'کارشناسان خدمات آریو پس از ثبت با شما تماس می‌گیرند.'; $btn = 'ثبت درخواست خدمات';
        } elseif ($type === 'consult') {
            $h .= self::field('industry', 'صنعت', '<select name="industry" required><option value="">انتخاب کنید</option><option value="wood">چوب</option><option value="metal">فلز</option></select>') . self::field('subject', 'موضوع مشاوره', self::sel('subject', self::CONSULT_SUBJECTS));
            $ok = 'درخواست شما به واحد فروش همان صنعت ارجاع می‌شود.'; $btn = 'ثبت درخواست مشاوره';
        } else {
            $h .= self::field('company', 'نام مجموعه', '<input name="company" required maxlength="160" type="text">') . self::field('city', 'شهر فعالیت', '<input name="city" required maxlength="80" type="text">')
                . self::field('field', 'حوزه فعالیت', self::sel('field', self::AGENCY_FIELDS)) . self::field('site', 'وب‌سایت مجموعه (اختیاری)', '<input name="site" type="url" dir="ltr" maxlength="200">');
            $ok = 'واحد فروش آریو پس از بررسی با شما تماس می‌گیرد.'; $btn = 'ثبت درخواست عاملیت';
        }
        $h .= FormFields::render($type);
        return $h . self::field('message', 'توضیحات تکمیلی (اختیاری)', '<textarea name="message" rows="3" maxlength="1000"></textarea>')
            . '<div class="seven-submit"><button type="submit">' . $btn . '</button><small>' . e($ok) . '</small></div><output role="status" aria-live="polite"></output></form>';
    }

    /** فرم واقعی درخواست بررسی فنی/خدمات (قالب قدیمی) */
    public static function serviceForm(): string
    {
        return self::sevenForm('service');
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
            . '<label>' . e($label) . '<textarea name="issue" required rows="3" maxlength="1000"></textarea></label>' . FormFields::render('consult')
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
