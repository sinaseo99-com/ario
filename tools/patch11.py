root = '/home/user/ario-cms/ario/_app/'
p = root + 'controllers/InquiryController.php'
s = open(p, encoding='utf-8').read()
# محصول: صنعت
s = s.replace("'form_type' => 'product', 'product_id' => $product['id'],", "'form_type' => 'product', 'industry' => $product['industry'] ?: 'wood', 'product_id' => $product['id'],")
# خدمات/مشاوره
s = s.replace("""        $errors = [];
        if (mb_strlen($name) < 2) $errors['name'] = 'نام را بنویسید.';
        if ($mobile === null) $errors['mobile'] = 'شماره موبایل معتبر نیست (نمونه: 09123456789).';
        if ($model === '') $errors['model'] = 'مدل دستگاه را بنویسید.';""", """        $type = Http::post('type') === 'consult' ? 'consult' : 'service';
        $industry = Http::post('industry') === 'metal' ? 'metal' : 'wood';
        $errors = [];
        if (mb_strlen($name) < 2) $errors['name'] = 'نام را بنویسید.';
        if ($mobile === null) $errors['mobile'] = 'شماره موبایل معتبر نیست (نمونه: 09123456789).';
        if ($type === 'service' && $model === '') $errors['model'] = 'مدل دستگاه را بنویسید.';""")
s = s.replace("$idem = hash('sha256', $keyIn . '|service');", "$idem = hash('sha256', $keyIn . '|' . $type);")
s = s.replace("""AND form_type = 'service' AND mobile = ? AND product_model = ?""", """AND form_type = ? AND mobile = ? AND product_model = ? AND industry = ?""")
s = s.replace("[$mobile, $model, gmdate('Y-m-d H:i:s', time() - self::WINDOW_DEDUPE)]);\n        if ($ex)", "[$type, $mobile, $model, $industry, gmdate('Y-m-d H:i:s', time() - self::WINDOW_DEDUPE)]);\n        if ($ex)")
s = s.replace("WHERE idempotency_key = ?', [$idem]) ?? DB::one(\"SELECT public_id FROM {p}leads WHERE form_type = 'service' AND", "WHERE idempotency_key = ?', [$idem]) ?? DB::one(\"SELECT public_id FROM {p}leads WHERE form_type = ? AND") if False else s
s = s.replace("DB::tx(function () use ($public, $idem, $name, $mobile, $model, $issue) {", "DB::tx(function () use ($public, $idem, $name, $mobile, $model, $issue, $type, $industry) {")
s = s.replace("'form_type' => 'service', 'product_id' => null, 'product_title' => 'درخواست خدمات',", "'form_type' => $type, 'industry' => $industry, 'product_id' => null, 'product_title' => $type === 'consult' ? ($industry === 'metal' ? 'مشاوره صنعت فلز' : 'مشاوره صنعت چوب') : 'درخواست خدمات',")
s = s.replace("'detail' => 'ثبت از فرم خدمات'", "'detail' => $type === 'consult' ? 'ثبت از فرم مشاوره صنعت' : 'ثبت از فرم خدمات'")
s = s.replace("'source_url' => '/service', 'ip_hash'", "'source_url' => mb_substr((string)parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH), 0, 700) ?: '/service', 'ip_hash'")
open(p, 'w', encoding='utf-8').write(s)
print('service-form dedupe query ok:', "form_type = ? AND mobile = ?" in s)
