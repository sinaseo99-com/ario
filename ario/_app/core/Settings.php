<?php
declare(strict_types=1);
namespace Ario;

final class Settings
{
    private static ?array $cache = null;
    public const DEFAULTS = [
        'site_name' => 'گروه صنعتی آریو',
        'phone_tel' => '02191009124',
        'phone_display' => '۰۲۱ ۹۱۰۰ ۹۱۲۴',
        'address' => 'تهران، احمدآباد مستوفی، میدان پارسا، شهرک بهسازی، صنایع چوب ایران، سالن 16B',
        'about' => 'گروه صنعتی آریو (شرکت آریو چوب) مفتخر است با سال ها تجربه در زمینه ماشین آلات صنعت چوب و فلز، خدمات ارزنده و متمایزی را به تمامی صاحبان کسب و کار و علاقه مندان در زمینه ماشین آلات صنعت چوب و فلز ارائه می دهد.',
        'metal_cta_label' => 'تماس با مشاور فلز ←',
        'metal_cta_tel' => '02191009124',
        // منبع واحد اطلاعات تماس: صفحه تماس، فوتر، فرم‌ها و صفحه ۴۰۴ همه از همین‌جا می‌خوانند
        'phone2_tel' => '+982157486000',
        'phone2_display' => '۰۲۱ ۵۷۴۸ ۶۰۰۰',
        'email' => 'marketing@ario.co',
        'whatsapp_url' => 'https://wa.me/989129363842',
        'tour_url' => 'https://ario.co/Tour/',
        'hours_1_label' => 'شنبه تا چهارشنبه',
        'hours_1' => '۸:۳۰ تا ۱۷',
        'hours_2_label' => 'پنج‌شنبه',
        'hours_2' => '۸:۳۰ تا ۱۳',
        'social_aparat' => 'https://www.aparat.com/ariowood',
        'social_linkedin' => 'https://www.linkedin.com/company/ario-machine-jam-industrial-group',
        'social_youtube' => 'https://www.youtube.com/channel/UCRNPlmDo4CQ2fvZulJ9f-NA',
        'social_telegram' => 'https://t.me/ariochoob',
        'social_instagram' => 'https://www.instagram.com/ariowood/',
        'inquiry_button' => 'استعلام قیمت',
        'inquiry_ok_message' => 'درخواست شما ثبت شد. کارشناسان فروش آریو به‌زودی با شما تماس می‌گیرند.',
        'robots_index' => '0',       // 0 = noindex (پیش‌نمایش)، 1 = قابل ایندکس
        'base_url' => '',
        'plp_per_page' => '10',
        'default_og_image' => '/assets/media/wood-detail.webp',
    ];

    private static function load(): array
    {
        if (self::$cache === null) {
            self::$cache = [];
            try { foreach (DB::all('SELECT k, v FROM {p}settings') as $r) self::$cache[$r['k']] = $r['v']; }
            catch (\Throwable) { /* پیش از نصب */ }
        }
        return self::$cache;
    }
    public static function get(string $k, ?string $default = null): ?string
    {
        $all = self::load();
        return $all[$k] ?? self::DEFAULTS[$k] ?? $default;
    }
    public static function set(string $k, string $v): void
    {
        DB::exec('INSERT INTO {p}settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $v]);
        self::$cache = null;
    }
    public static function all(): array { return array_merge(self::DEFAULTS, self::load()); }
}
