root = '/home/user/ario-cms/ario/_app/controllers/'
p = root + 'PageController.php'
s = open(p, encoding='utf-8').read()
a = s.index('    public function show(')
new = r'''    public function show(array $page, string $requestPath, string $canonicalPath): void
    {
        $block = DB::one("SELECT data FROM {p}page_blocks WHERE page_id = ? AND enabled = 1 AND type = 'html_static' ORDER BY position LIMIT 1", [$page['id']]);
        $html = (string)(json_decode((string)($block['data'] ?? ''), true)['html'] ?? '');
        if (($page['template'] ?? 'page') === 'landing') { (new LandingController())->industry($page, $canonicalPath); return; }
        $isPublished = $page['status'] === 'published';
        $preview = false;
        if (!$isPublished) { if (\Ario\Auth::user() && \Ario\Auth::can('settings') && \Ario\Http::get('preview') === '1') $preview = true; else \Ario\App::notFound(); }
        header('Content-Type: text/html; charset=utf-8');
        if ($preview) header('Cache-Control: no-store');
        echo $this->render($page, $html, $canonicalPath, $preview);
    }

    /** رندر کامل صفحه از یک HTML دلخواه (برای نمایش عمومی و پیش‌نمایش ذخیره‌نشده پنل) */
    public function render(array $page, string $html, string $canonicalPath, bool $preview = false): string
    {
        $main = Tpl::fill($html);
        $url = Text::urlFromPath($canonicalPath);
        $robots = $preview || in_array($page['page_key'], self::NOINDEX, true) ? 'noindex,follow' : 'index,follow';
        $crumbs = [['name' => 'آریو', 'url' => '/'], ['name' => $page['title'], 'url' => $url]];
        if ($preview) $main = '<div class="preview-bar" style="background:#fff4d6;color:#5a4300;padding:8px 16px;text-align:center;font-size:.9rem">پیش‌نمایش خصوصی؛ این نسخه هنوز برای عموم منتشر نشده است.</div>' . $main;
        return Layout::page(['title' => ($page['seo_title'] ?: $page['title']) . ' | ' . Settings::get('site_name'), 'description' => (string)$page['seo_description'] ?: Text::truncate(Text::plain($main), 160), 'canonical' => $url, 'robots' => $robots,
            'jsonld' => [Seo::organization(), Seo::breadcrumbs($crumbs)], 'css' => 'seven', 'js' => ['navigation', 'finish', 'page-motion', 'inquiry', 'search', 'seven']], $main);
    }
}
'''
open(p, 'w', encoding='utf-8').write(s[:a] + new)

p = root + 'AdminController.php'
s = open(p, encoding='utf-8').read()
a = s.index('    private function pageEdit(int $id): void')
b = s.index('        $this->page(\'ویرایش صفحه: \' . $pg[\'title\'], $h);\n    }', a) + len('        $this->page(\'ویرایش صفحه: \' . $pg[\'title\'], $h);\n    }')
new = r'''    /** پاک‌سازی HTML ویرایشگر: بدون اسکریپت/iframe/فرم/رویداد/javascript: */
    public static function cleanPageHtml(string $html): string
    {
        $html = preg_replace('#<(script|iframe|object|embed|form|style)\b.*?</\1>#is', '', $html) ?? $html;
        $html = preg_replace('#<(script|iframe|object|embed|form|style)\b[^>]*/?>#i', '', $html) ?? $html;
        $html = preg_replace('/\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? $html;
        $html = preg_replace('/(href|src)\s*=\s*(["\'])\s*javascript:[^"\']*\2/i', '$1=$2#$2', $html) ?? $html;
        return trim($html);
    }

    private function pageEdit(int $id): void
    {
        $pg = DB::one("SELECT * FROM {p}pages WHERE id = ? AND template = 'page'", [$id]);
        if (!$pg) $this->page('پیدا نشد', '<p>صفحه وجود ندارد.</p>', 404);
        $bid = (int)DB::val("SELECT id FROM {p}page_blocks WHERE page_id = ? AND type = 'html_static' ORDER BY position LIMIT 1", [$id]);
        $blk = $bid ? json_decode((string)DB::val('SELECT data FROM {p}page_blocks WHERE id = ?', [$bid]), true) : ['html' => ''];
        if (!DB::val('SELECT COUNT(*) FROM {p}page_revisions WHERE page_id = ?', [$id])) \Ario\Revisions::snapshot($id, 'نسخه اولیه (پیش از اولین ویرایش)');
        $canon = (string)DB::val("SELECT path_raw FROM {p}permalinks WHERE target_type = 'page' AND target_id = ? AND is_canonical = 1 LIMIT 1", [$id]);
        if (Http::method() === 'POST') {
            $this->csrf();
            $act = Http::post('act');
            if (str_starts_with($act, 'restore:')) {
                if (\Ario\Revisions::restore($id, (int)substr($act, 8))) { Auth::audit('page.restore', 'page', (string)$id, $act); $this->flash('نسخه بازیابی شد.'); } else $this->flash('نسخه پیدا نشد.');
                Http::redirect('/admin/pages/' . $id);
            }
            $html = self::cleanPageHtml((string)($_POST['html'] ?? ''));
            if ($act === 'preview') {                                    // پیش‌نمایش ذخیره‌نشده؛ هیچ چیز نوشته نمی‌شود
                $draft = array_merge($pg, ['title' => trim(Http::post('title')) ?: $pg['title'], 'seo_title' => trim(Http::post('seo_title')) ?: null, 'seo_description' => trim(Http::post('seo_description')) ?: null]);
                header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
                echo (new PageController())->render($draft, $html, $canon, true); exit;
            }
            DB::update('pages', ['title' => trim(Http::post('title')) ?: $pg['title'], 'seo_title' => trim(Http::post('seo_title')) ?: null, 'seo_description' => trim(Http::post('seo_description')) ?: null, 'status' => Http::post('status') === 'draft' ? 'draft' : 'published', 'updated_at' => DB::now()], 'id = ?', [$id]);
            if ($bid) DB::update('page_blocks', ['data' => json_encode(['html' => $html], JSON_UNESCAPED_UNICODE)], 'id = ?', [$bid]);
            \Ario\Revisions::snapshot($id, trim(Http::post('note')) ?: 'ذخیره از پنل');
            Auth::audit('page.update', 'page', (string)$id); \Ario\Cache::bump(); \Ario\Search::reindex();
            $this->flash('ذخیره شد.'); Http::redirect('/admin/pages/' . $id);
        }
        $url = Text::urlFromPath($canon);
        $h = '<form method="post" class="box" id="page-form">' . $this->tok() . '<div class="grid2"><label>عنوان<input name="title" value="' . e($pg['title']) . '"></label><label>وضعیت<select name="status"><option value="published"' . ($pg['status'] === 'published' ? ' selected' : '') . '>منتشر</option><option value="draft"' . ($pg['status'] !== 'published' ? ' selected' : '') . '>پیش‌نویس</option></select></label><label>عنوان سئو<input name="seo_title" value="' . e((string)$pg['seo_title']) . '"></label><label>توضیح متا<input name="seo_description" value="' . e((string)$pg['seo_description']) . '"></label></div>'
            . '<p class="meta">نشانی عمومی: <bdi dir="ltr">' . e($url) . '</bdi>' . ($pg['status'] === 'published' ? ' · <a target="_blank" rel="noopener" href="' . e($url) . '">مشاهده در سایت ↗</a>' : ' · <a target="_blank" rel="noopener" href="' . e($url) . '?preview=1">پیش‌نمایش خصوصی ↗</a>') . '</p>'
            . '<div class="wys" data-wys><div class="wys-bar" role="toolbar" aria-label="ابزار ویرایش"></div><div class="wys-area" contenteditable="true" role="textbox" aria-multiline="true" aria-label="متن صفحه" dir="rtl"></div><textarea dir="ltr" name="html" rows="22" hidden>' . e((string)($blk['html'] ?? '')) . '</textarea></div>'
            . '<p class="meta">توکن‌های سایت مثل <code dir="ltr">{{phone_display}}</code>، <code dir="ltr">{{address}}</code>، <code dir="ltr">{{form_service}}</code> (فرم)، <code dir="ltr">{{catalog_library}}</code> را دست نزنید؛ همان‌جا اطلاعات واقعی جایگزین می‌شود. script، iframe و فرم هنگام ذخیره حذف می‌شود.</p>'
            . '<label>یادداشت نسخه (اختیاری)<input name="note" maxlength="200"></label><button class="primary">ذخیره</button> <button class="ghost" name="act" value="preview" formtarget="_blank">پیش‌نمایش (بدون ذخیره)</button> <a href="/admin/pages">بازگشت</a></form>';
        $h .= '<h2>نسخه‌های قبلی</h2><form method="post">' . $this->tok() . '<table><thead><tr><th>نسخه</th><th>زمان (UTC)</th><th>یادداشت</th><th></th></tr></thead><tbody>';
        foreach (DB::all('SELECT * FROM {p}page_revisions WHERE page_id = ? ORDER BY version DESC LIMIT 15', [$id]) as $r) $h .= '<tr><td>' . e(Text::faDigits((string)$r['version'])) . '</td><td dir="ltr">' . e($r['created_at']) . '</td><td>' . e($r['note']) . '</td><td><button class="ghost" name="act" value="restore:' . (int)$r['version'] . '" onclick="return confirm(\'این نسخه بازیابی شود؟\')">بازیابی</button></td></tr>';
        $h .= '</tbody></table></form>';
        $this->page('ویرایش صفحه: ' . $pg['title'], $h);
    }'''
s = s[:a] + new + s[b:]
open(p, 'w', encoding='utf-8').write(s)
print('ok')
