root = '/home/user/ario-cms/ario/'
def edit(path, fn):
    s = open(root + path, encoding='utf-8').read()
    s2 = fn(s)
    assert s2 != s, path
    open(root + path, 'w', encoding='utf-8').write(s2)

# ── Tpl: توکن فرم خدمات
def f(s):
    return s.replace("""        return Links::localize(preg_replace_callback('/\\{\\{([a-z_]+)\\}\\}/', fn($m) => $t[$m[1]] ?? $m[0], $html) ?? $html);
    }

    /** قالب PHP""", """        $t['service_form'] = self::serviceForm();
        return Links::localize(preg_replace_callback('/\\{\\{([a-z_]+)\\}\\}/', fn($m) => $t[$m[1]] ?? $m[0], $html) ?? $html);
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

    /** قالب PHP""", 1)
edit('_app/core/Tpl.php', f)

# ── Seed: فرم نمایشی صفحه خدمات → توکن
edit('_app/core/Seed.php', lambda s: s.replace("""            if (!DB::val('SELECT id FROM {p}page_blocks WHERE page_id = ?', [$id]))
                DB::insert('page_blocks', [""", """            if ($pg['key'] === 'service') $pg['html'] = preg_replace('#<form class="service-request">.*?</form>#s', '{{service_form}}', $pg['html']) ?? $pg['html'];
            if (!DB::val('SELECT id FROM {p}page_blocks WHERE page_id = ?', [$id]))
                DB::insert('page_blocks', ["""))

# ── کنترلر: درخواست خدمات
def g(s):
    return s.replace("""    private function ok(bool $json, string $publicId, bool $dup): never""", """    /** درخواست بررسی فنی/خدمات: همان لید با form_type=service؛ بدون محصول */
    public function service(): void
    {
        $fail = fn(string $m, int $c = 422, array $f = []) => Http::json(['ok' => false, 'message' => $m, 'fields' => $f], $c);
        if (!Csrf::verifyPublic('service', Http::post('csrf'))) $fail('اعتبار فرم تمام شده است. صفحه را تازه کنید.', 400);
        if (Http::post('website') !== '') Http::json(['ok' => true, 'duplicate' => false, 'message' => Settings::get('inquiry_ok_message')]);
        if (!$this->rateOk()) $fail('تعداد درخواست‌ها از این شبکه زیاد است. چند دقیقه بعد دوباره تلاش کنید.', 429);
        $clean = fn(string $v, int $n) => mb_substr(trim(preg_replace('/[\\x00-\\x08\\x0b\\x0c\\x0e-\\x1f\\x7f]+/u', ' ', $v) ?? ''), 0, $n);
        $name = $clean(Http::post('name'), 120); $mobile = Text::mobile(Http::post('mobile')); $model = $clean(Http::post('model'), 160); $issue = $clean(Http::post('issue'), 1000);
        $errors = [];
        if (mb_strlen($name) < 2) $errors['name'] = 'نام را بنویسید.';
        if ($mobile === null) $errors['mobile'] = 'شماره موبایل معتبر نیست (نمونه: 09123456789).';
        if ($model === '') $errors['model'] = 'مدل دستگاه را بنویسید.';
        if (mb_strlen($issue) < 3) $errors['issue'] = 'شرح ایراد یا سرویس را بنویسید.';
        if ($errors) $fail('لطفاً موارد مشخص‌شده را اصلاح کنید.', 422, $errors);
        $keyIn = preg_match('/^[A-Za-z0-9\\-]{8,64}$/', Http::post('key')) ? Http::post('key') : bin2hex(random_bytes(16));
        $idem = hash('sha256', $keyIn . '|service');
        $ex = DB::one('SELECT public_id FROM {p}leads WHERE idempotency_key = ?', [$idem]) ?? DB::one("SELECT public_id FROM {p}leads WHERE form_type = 'service' AND mobile = ? AND product_model = ? AND created_at > ? LIMIT 1", [$mobile, $model, gmdate('Y-m-d H:i:s', time() - self::WINDOW_DEDUPE)]);
        if ($ex) $this->ok(true, $ex['public_id'], true);
        $public = Text::ulid();
        try {
            DB::tx(function () use ($public, $idem, $name, $mobile, $model, $issue) {
                $lid = DB::insert('leads', ['public_id' => $public, 'idempotency_key' => $idem, 'form_type' => 'service', 'product_id' => null, 'product_title' => 'درخواست خدمات', 'product_model' => $model, 'brand_name' => '',
                    'config_note' => $issue, 'name' => $name, 'mobile' => $mobile, 'source_url' => '/service', 'ip_hash' => Http::ipHash(), 'status' => 'new', 'created_at' => DB::now(), 'updated_at' => DB::now()]);
                DB::insert('lead_events', ['lead_id' => $lid, 'type' => 'created', 'detail' => 'ثبت از فرم خدمات', 'created_at' => DB::now()]);
            });
        } catch (\\PDOException $e) { if ($e->getCode() === '23000' && ($a = DB::one('SELECT public_id FROM {p}leads WHERE idempotency_key = ?', [$idem]))) $this->ok(true, $a['public_id'], true); throw $e; }
        $this->ok(true, $public, false);
    }

    private function ok(bool $json, string $publicId, bool $dup): never""", 1)
edit('_app/controllers/InquiryController.php', g)

edit('_app/core/App.php', lambda s: s.replace("            case 'compare':", "            case 'service-request': $method === 'POST' ? (new C\\InquiryController())->service() : self::notFound(); return;\n            case 'compare':", 1))

# صفحه‌ها: JS فرم
edit('_app/controllers/PageController.php', lambda s: s.replace("'css' => 'publication'], $main);", "'css' => 'publication', 'js' => ['navigation', 'finish', 'page-motion', 'inquiry', 'search']], $main);"))
edit('_app/controllers/ArticleController.php', lambda s: s.replace("'css' => 'publication'], $h);\n    }\n\n    /**", "'css' => 'publication', 'js' => ['navigation', 'finish', 'page-motion', 'search']], $h);\n    }\n\n    /**", 1))

# inquiry.js: فرم خدمات
s = open(root + 'assets/inquiry.js', encoding='utf-8').read()
s = s.replace("(() => {\n  const dialog = document.getElementById('inquiry-dialog'); if (!dialog) return;", """/* فرم خدمات (صفحه تعمیر و نگهداری) */
(() => {
  const f = document.querySelector('[data-service-form]'); if (!f) return;
  const out = f.querySelector('output'), btn = f.querySelector('button[type=submit]'); f.key.value = (crypto.randomUUID ? crypto.randomUUID().replace(/-/g, '') : Math.random().toString(16).slice(2) + Date.now().toString(16));
  const fa = s => s.replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d)).replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)); let busy = false;
  f.addEventListener('submit', async e => {
    e.preventDefault(); if (busy) return; f.querySelectorAll('[aria-invalid]').forEach(i => i.removeAttribute('aria-invalid'));
    if (!/^(?:\\+?98|0)?9\\d{9}$/.test(fa(f.mobile.value.trim()).replace(/[\\s\\-]/g, ''))) { f.mobile.setAttribute('aria-invalid', 'true'); out.className = 'bad'; out.textContent = 'شماره موبایل معتبر نیست (نمونه: 09123456789).'; f.mobile.focus(); return; }
    busy = true; btn.disabled = true; out.className = ''; out.textContent = 'در حال ثبت…';
    try { const r = await fetch(f.action, { method: 'POST', headers: { Accept: 'application/json' }, body: new FormData(f), credentials: 'same-origin' }); const d = await r.json().catch(() => ({}));
      if (r.ok && d.ok) { out.className = 'ok'; out.textContent = d.message + (d.ref ? ' کد پیگیری: ' + d.ref : ''); f.querySelectorAll('input:not([type=hidden]),textarea,button').forEach(i => i.disabled = true); }
      else { out.className = 'bad'; out.textContent = d.message || 'ثبت انجام نشد.'; for (const k of Object.keys(d.fields || {})) f.querySelector('[name=' + k + ']')?.setAttribute('aria-invalid', 'true'); btn.disabled = false; }
    } catch { out.className = 'bad'; out.textContent = 'اتصال برقرار نشد. دوباره بزنید؛ درخواست تکراری ثبت نمی‌شود.'; btn.disabled = false; } finally { busy = false; }
  });
})();

(() => {
  const dialog = document.getElementById('inquiry-dialog'); if (!dialog) return;""", 1)
open(root + 'assets/inquiry.js', 'w', encoding='utf-8').write(s)

print('ok')
