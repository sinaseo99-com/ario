<?php
declare(strict_types=1);
namespace Ario\Controllers;

use Ario\{Catalog, Csrf, DB, Http, Layout, Settings, Text};

final class InquiryController
{
    private const WINDOW_DEDUPE = 600;     // ثانیه: همان موبایل + همان محصول
    private const RATE_MAX = 8;            // درخواست در هر پنجره ۱۰ دقیقه‌ای برای هر IP

    public function submit(): void
    {
        $json = str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
        $fail = function (string $msg, int $code = 422, array $fields = []) use ($json) {
            if ($json) Http::json(['ok' => false, 'message' => $msg, 'fields' => $fields], $code);
            $this->renderForm((int)Http::post('product'), $msg, $fields, $code);
        };

        if (!Csrf::verifyPublic('inquiry', Http::post('csrf'))) $fail('اعتبار فرم تمام شده است. صفحه را تازه کنید و دوباره بفرستید.', 400);
        if (Http::post('website') !== '') {   // honeypot: ربات؛ ظاهراً موفق، چیزی ذخیره نمی‌شود
            if ($json) Http::json(['ok' => true, 'duplicate' => false, 'message' => Settings::get('inquiry_ok_message')]);
            Http::redirect('/inquiry/thanks');
        }
        if (!$this->rateOk()) $fail('تعداد درخواست‌ها از این شبکه زیاد است. چند دقیقه بعد دوباره تلاش کنید.', 429);

        $name = trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', Http::post('name')) ?? '');
        $name = preg_replace('/\s+/u', ' ', $name) ?? $name;
        $mobile = Text::mobile(Http::post('mobile'));
        $errors = [];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) $errors['name'] = 'نام را بنویسید (۲ تا ۱۲۰ نویسه).';
        if ($mobile === null) $errors['mobile'] = 'شماره موبایل معتبر نیست (نمونه: 09123456789).';
        $product = DB::one("SELECT p.* FROM {p}products p WHERE p.id = ? AND p.status = 'published' AND p.deleted_at IS NULL", [(int)Http::post('product')]);
        if (!$product) $errors['product'] = 'این محصول برای استعلام در دسترس نیست.';
        [$custom, $cerr] = \Ario\FormFields::validate('product', $_POST); $errors += $cerr;
        if ($errors) $fail('لطفاً موارد مشخص‌شده را اصلاح کنید.', 422, $errors);

        $config = trim(preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]+/u', ' ', Http::post('config')) ?? '');
        $config = mb_substr($config, 0, 500);
        $keyIn = preg_match('/^[A-Za-z0-9\-]{8,64}$/', Http::post('key')) ? Http::post('key') : bin2hex(random_bytes(16));
        $idem = hash('sha256', $keyIn . '|' . $product['id']);
        $existing = DB::one('SELECT public_id FROM {p}leads WHERE idempotency_key = ?', [$idem])
            ?? DB::one('SELECT public_id FROM {p}leads WHERE mobile = ? AND product_id = ? AND created_at > ? ORDER BY id DESC LIMIT 1', [$mobile, $product['id'], gmdate('Y-m-d H:i:s', time() - self::WINDOW_DEDUPE)]);
        if ($existing) $this->ok($json, $existing['public_id'], true);

        $brand = Catalog::brand($product['brand_id'] ? (int)$product['brand_id'] : null);
        $public = Text::ulid();
        $srcUrl = Text::urlFromPath((string)DB::val("SELECT path_raw FROM {p}permalinks WHERE target_type = 'product' AND target_id = ? LIMIT 1", [$product['id']]));
        try {
            DB::tx(function () use ($public, $idem, $product, $brand, $name, $mobile, $srcUrl, $config, $custom) {
                $lid = DB::insert('leads', ['public_id' => $public, 'idempotency_key' => $idem, 'form_type' => 'product', 'industry' => $product['industry'] ?: 'wood', 'product_id' => $product['id'],
                    'product_title' => $product['title'], 'product_model' => $product['model'], 'brand_name' => $brand['name_fa'] ?? '',
                    'config_note' => $config !== '' ? $config : null, 'extra' => $custom ? json_encode(['custom' => $custom], JSON_UNESCAPED_UNICODE) : null, 'form_key' => 'product', 'name' => $name, 'mobile' => $mobile, 'source_url' => mb_substr($srcUrl, 0, 700), 'ip_hash' => Http::ipHash(), 'status' => 'new', 'created_at' => DB::now(), 'updated_at' => DB::now()]);
                DB::insert('lead_events', ['lead_id' => $lid, 'type' => 'created', 'detail' => 'ثبت از صفحه محصول', 'created_at' => DB::now()]);
            });
        } catch (\PDOException $e) {            // رقابت دو درخواست همزمان با یک کلید
            if ($e->getCode() === '23000') {
                $again = DB::one('SELECT public_id FROM {p}leads WHERE idempotency_key = ?', [$idem]);
                if ($again) $this->ok($json, $again['public_id'], true);
            }
            throw $e;
        }
        $this->ok($json, $public, false);
    }

    /** فرم‌های صفحه‌های خدمات، مشاوره و عاملیت: همان صندوق لید با form_type = service | consult | agency */
    public function service(): void
    {
        $json = str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
        $fail = function (string $m, int $c = 422, array $f = []) use ($json) {
            if ($json) Http::json(['ok' => false, 'message' => $m, 'fields' => $f], $c);
            http_response_code($c); header('Content-Type: text/html; charset=utf-8');
            echo Layout::page(['title' => 'ثبت نشد | آریو', 'robots' => 'noindex,nofollow', 'css' => 'publication'], '<main class="publication seven"><header class="seven-hero"><div><h1>درخواست ثبت نشد</h1><p>' . e($m) . '</p><nav class="seven-links"><a class="seven-link" href="javascript:history.back()">بازگشت و اصلاح فرم</a></nav></div></header></main>');
            exit;
        };
        if (!Csrf::verifyPublic('service', Http::post('csrf'))) $fail('اعتبار فرم تمام شده است. صفحه را تازه کنید.', 400);
        if (Http::post('website') !== '') { if ($json) Http::json(['ok' => true, 'duplicate' => false, 'message' => Settings::get('inquiry_ok_message')]); Http::redirect('/inquiry/thanks'); }
        if (!$this->rateOk()) $fail('تعداد درخواست‌ها از این شبکه زیاد است. چند دقیقه بعد دوباره تلاش کنید.', 429);
        $clean = fn(string $v, int $n) => mb_substr(trim(preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]+/u', ' ', $v) ?? ''), 0, $n);
        $type = in_array(Http::post('type'), ['consult', 'agency'], true) ? Http::post('type') : 'service';
        $name = $clean(Http::post('name'), 120); $mobile = Text::mobile(Http::post('mobile'));
        $msg = $clean(Http::post('message') !== '' ? Http::post('message') : Http::post('issue'), 1000);
        $model = $clean(Http::post('model'), 160); $subtype = ''; $extra = []; $industry = Http::post('industry') === 'metal' ? 'metal' : 'wood';
        $errors = [];
        if (mb_strlen($name) < 2) $errors['name'] = 'نام را بنویسید.';
        if ($mobile === null) $errors['mobile'] = 'شماره موبایل معتبر نیست (نمونه: 09123456789).';
        if ($type === 'service') {
            $subtype = Http::post('service');
            if ($subtype === '') $subtype = 'سایر';                                // فرم قدیمی بدون نوع خدمت
            elseif (!in_array($subtype, \Ario\Tpl::SERVICE_TYPES, true)) $errors['service'] = 'نوع خدمت را از فهرست انتخاب کنید.';
            if ($model === '') $errors['model'] = 'برند و مدل دستگاه را بنویسید.';
        } elseif ($type === 'consult') {
            $subtype = Http::post('subject');
            if ($subtype !== '' && !in_array($subtype, \Ario\Tpl::CONSULT_SUBJECTS, true)) $errors['subject'] = 'موضوع را از فهرست انتخاب کنید.';
            if ($subtype === '' && mb_strlen($msg) < 3) $errors['subject'] = 'موضوع مشاوره یا توضیح را مشخص کنید.';
            if (Http::post('industry') !== '' && !in_array(Http::post('industry'), ['wood', 'metal'], true)) $errors['industry'] = 'صنعت را انتخاب کنید.';
        } else {
            $field = Http::post('field'); $company = $clean(Http::post('company'), 160); $city = $clean(Http::post('city'), 80); $site = $clean(Http::post('site'), 200);
            if (!in_array($field, \Ario\Tpl::AGENCY_FIELDS, true)) $errors['field'] = 'حوزه فعالیت را انتخاب کنید.';
            if (mb_strlen($company) < 2) $errors['company'] = 'نام مجموعه را بنویسید.';
            if (mb_strlen($city) < 2) $errors['city'] = 'شهر فعالیت را بنویسید.';
            if ($site !== '' && !preg_match('#^https?://[^\s]+$#i', $site)) $errors['site'] = 'نشانی وب‌سایت معتبر نیست.';
            $subtype = $field; $industry = $field === 'فلز' ? 'metal' : 'wood'; $model = $company;
            $extra = ['company' => $company, 'city' => $city, 'field' => $field, 'website' => $site];
        }
        [$custom, $cerr] = \Ario\FormFields::validate($type, $_POST); $errors += $cerr;
        if ($custom) $extra['custom'] = $custom;
        if ($errors) $fail('لطفاً موارد مشخص‌شده را اصلاح کنید.', 422, $errors);
        $keyIn = preg_match('/^[A-Za-z0-9\-]{8,64}$/', Http::post('key')) ? Http::post('key') : bin2hex(random_bytes(16));
        $idem = hash('sha256', $keyIn . '|' . $type);
        $since = gmdate('Y-m-d H:i:s', time() - self::WINDOW_DEDUPE);
        $ex = DB::one('SELECT public_id FROM {p}leads WHERE idempotency_key = ?', [$idem])
            ?? DB::one('SELECT public_id FROM {p}leads WHERE form_type = ? AND mobile = ? AND subtype = ? AND product_model = ? AND industry = ? AND created_at > ? LIMIT 1', [$type, $mobile, $subtype, $model, $industry, $since]);
        if ($ex) $this->ok($json, $ex['public_id'], true);
        $titles = ['service' => 'درخواست خدمات: ' . $subtype, 'consult' => 'مشاوره ' . ($industry === 'metal' ? 'صنعت فلز' : 'صنعت چوب') . ($subtype !== '' ? ': ' . $subtype : ''), 'agency' => 'درخواست عاملیت فروش'];
        $detail = ['service' => 'ثبت از فرم خدمات', 'consult' => 'ثبت از فرم مشاوره', 'agency' => 'ثبت از فرم عاملیت فروش'];
        $public = Text::ulid();
        try {
            DB::tx(function () use ($public, $idem, $name, $mobile, $model, $msg, $type, $industry, $subtype, $extra, $titles, $detail) {
                $lid = DB::insert('leads', ['public_id' => $public, 'idempotency_key' => $idem, 'form_type' => $type, 'subtype' => $subtype, 'industry' => $industry, 'product_id' => null, 'product_title' => $titles[$type], 'product_model' => $model, 'brand_name' => '',
                    'config_note' => $msg !== '' ? $msg : null, 'extra' => $extra ? json_encode($extra, JSON_UNESCAPED_UNICODE) : null, 'form_key' => $type, 'name' => $name, 'mobile' => $mobile,
                    'source_url' => mb_substr((string)parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH), 0, 700) ?: '/', 'ip_hash' => Http::ipHash(), 'status' => 'new', 'created_at' => DB::now(), 'updated_at' => DB::now()]);
                DB::insert('lead_events', ['lead_id' => $lid, 'type' => 'created', 'detail' => $detail[$type], 'created_at' => DB::now()]);
            });
        } catch (\PDOException $e) { if ($e->getCode() === '23000' && ($a = DB::one('SELECT public_id FROM {p}leads WHERE idempotency_key = ?', [$idem]))) $this->ok($json, $a['public_id'], true); throw $e; }
        $this->ok($json, $public, false);
    }

    private function ok(bool $json, string $publicId, bool $dup): never
    {
        $ref = substr($publicId, -8);
        $msg = (string)Settings::get('inquiry_ok_message');
        if ($json) Http::json(['ok' => true, 'duplicate' => $dup, 'message' => $msg, 'ref' => $ref]);
        Http::redirect('/inquiry/thanks?ref=' . rawurlencode($ref));
    }

    private function rateOk(): bool
    {
        $bucket = 'inq:' . Http::ipHash();
        $win = intdiv(time(), 600) * 600;
        DB::exec('INSERT INTO {p}rate_limits (bucket, window_start, hits) VALUES (?,?,1) ON DUPLICATE KEY UPDATE hits = hits + 1', [$bucket, $win]);
        $hits = (int)DB::val('SELECT hits FROM {p}rate_limits WHERE bucket = ? AND window_start = ?', [$bucket, $win]);
        if (random_int(1, 50) === 1) DB::exec('DELETE FROM {p}rate_limits WHERE window_start < ?', [time() - 86400]);
        return $hits <= self::RATE_MAX;
    }

    /** صفحه جایگزین بدون JavaScript */
    public function form(): void { $this->renderForm((int)Http::get('p'), '', [], 200); }

    private function renderForm(int $productId, string $message, array $fields, int $code): never
    {
        $p = DB::one("SELECT id, title FROM {p}products WHERE id = ? AND status = 'published' AND deleted_at IS NULL", [$productId]);
        if (!$p) \Ario\App::notFound();
        http_response_code($code);
        header('Content-Type: text/html; charset=utf-8');
        $f = fn($k) => isset($fields[$k]) ? '<small class="err">' . e($fields[$k]) . '</small>' : '';
        $main = '<main class="catalogpage"><div class="detail"><div class="detailcopy"><h1>' . e((string)Settings::get('inquiry_button')) . '</h1><p>' . e($p['title']) . '</p>'
            . ($message ? '<p class="err" role="alert">' . e($message) . '</p>' : '')
            . '<form method="post" action="/inquiry" class="plainform"><input type="hidden" name="product" value="' . (int)$p['id'] . '"><input type="hidden" name="csrf" value="' . e(Csrf::public('inquiry')) . '"><input type="hidden" name="key" value="' . bin2hex(random_bytes(16)) . '">'
            . '<div class="hp" aria-hidden="true"><label>وب‌سایت<input name="website" tabindex="-1" autocomplete="off"></label></div>'
            . '<label>نام و نام خانوادگی<input name="name" required maxlength="120" autocomplete="name" value="' . e(Http::post('name')) . '"></label>' . $f('name')
            . '<label>موبایل<input name="mobile" dir="ltr" inputmode="tel" required autocomplete="tel" placeholder="09xxxxxxxxx" value="' . e(Http::post('mobile')) . '"></label>' . $f('mobile')
            . '<button class="action" type="submit">ثبت درخواست</button></form></div></div></main>';
        echo Layout::page(['title' => 'استعلام قیمت | آریو', 'robots' => 'noindex,nofollow', 'css' => 'plp'], $main);
        exit;
    }

    public function thanks(): void
    {
        header('Content-Type: text/html; charset=utf-8');
        $ref = preg_match('/^[A-Z0-9]{8}$/', Http::get('ref')) ? Http::get('ref') : '';
        $main = '<main class="catalogpage"><div class="detail"><div class="detailcopy"><h1>درخواست شما ثبت شد</h1><p>' . e((string)Settings::get('inquiry_ok_message')) . '</p>'
            . ($ref ? '<p>کد پیگیری: <bdi dir="ltr">' . e($ref) . '</bdi></p>' : '') . '<a class="action" href="/">بازگشت به خانه</a></div></div></main>';
        echo Layout::page(['title' => 'درخواست ثبت شد | آریو', 'robots' => 'noindex,nofollow', 'css' => 'plp'], $main);
    }
}
