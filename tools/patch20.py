root = '/home/user/ario-cms/ario/_app/controllers/'
p = root + 'AdminController.php'
s = open(p, encoding='utf-8').read()
s = s.replace("case 'showcase': case 'catalog-docs':", "case 'showcase': case 'catalog-docs': case 'menus':")
s = s.replace("'catalog-docs' => ['کتابخانه کاتالوگ', 'blocks'],", "'catalog-docs' => ['کتابخانه کاتالوگ', 'blocks'], 'menus' => ['منو و فوتر', 'blocks'],")
open(p, 'w', encoding='utf-8').write(s)
p = root + 'AdminExtra.php'
s = open(p, encoding='utf-8').read()
s = s.replace("            'catalog-docs' => $this->catalogDocs($seg),", "            'catalog-docs' => $this->catalogDocs($seg),\n            'menus' => $this->menus(),")
add = r'''
    // ───────── منو و فوتر ─────────
    private function menus(): void
    {
        $this->need('blocks');
        $m = isset(\Ario\Nav::MENUS[Http::get('m')]) ? Http::get('m') : 'header';
        \Ario\Nav::seedIfEmpty();
        if (Http::method() === 'POST') {
            $this->csrf();
            if (Http::post('reset') === '1') {
                DB::exec('DELETE FROM {p}menu_items WHERE menu = ?', [$m]);
                foreach (json_decode((string)file_get_contents(ARIO_APP . '/seed/menu-items.json'), true) ?: [] as $i) if ($i['menu'] === $m) DB::insert('menu_items', $i + ['visible' => 1]);
                Auth::audit('menu.reset', 'menu_items', $m); Cache::bump(); $this->flash('منو به نسخه اولیه طرح برگشت.'); Http::redirect('/admin/menus?m=' . $m);
            }
            $errs = []; $clean = fn(string $v, int $n) => mb_substr(trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $v) ?? ''), 0, $n);
            $rows = [];
            foreach ((array)($_POST['r'] ?? []) as $id => $r) $rows[(int)$id] = (array)$r;
            foreach ((array)($_POST['n'] ?? []) as $k => $r) if (trim((string)($r['title'] ?? '')) !== '') $rows['n' . $k] = (array)$r;
            foreach ($rows as $id => $r) {
                if (!empty($r['del'])) { if (is_int($id)) DB::exec('DELETE FROM {p}menu_items WHERE id = ? AND menu = ?', [$id, $m]); continue; }
                $d = ['menu' => $m, 'section' => $clean((string)($r['section'] ?? ''), 120), 'subgroup' => $clean((string)($r['subgroup'] ?? ''), 120), 'kind' => ($r['kind'] ?? '') === 'feature' ? 'feature' : 'link',
                    'title' => $clean((string)($r['title'] ?? ''), 200), 'url' => $clean((string)($r['url'] ?? ''), 1000), 'badge' => $clean((string)($r['badge'] ?? ''), 40), 'image' => $clean((string)($r['image'] ?? ''), 500),
                    'position' => (int)($r['position'] ?? 0), 'visible' => !empty($r['visible']) ? 1 : 0];
                if ($d['title'] === '' || !\Ario\Nav::safeUrl($d['url'])) { $errs[] = 'ردیف «' . $d['title'] . '» رد شد: عنوان و نشانی معتبر (https، مسیر /، tel، mailto) لازم است.'; continue; }
                if ($d['image'] !== '' && !preg_match('#^(/|https://)#', $d['image'])) { $errs[] = 'تصویر «' . $d['title'] . '» باید مسیر یا https باشد.'; $d['image'] = ''; }
                if (is_int($id)) DB::update('menu_items', $d, 'id = ? AND menu = ?', [$id, $m]); else DB::insert('menu_items', $d);
            }
            Auth::audit('menu.save', 'menu_items', $m); Cache::bump();
            $this->flash($errs ? 'ذخیره شد؛ ' . implode(' ', $errs) : 'منو ذخیره شد و روی سایت اعمال شد.'); Http::redirect('/admin/menus?m=' . $m);
        }
        $h = '<p class="tabs">'; foreach (\Ario\Nav::MENUS as $k => $l) $h .= '<a' . ($k === $m ? ' aria-current="page"' : '') . ' href="/admin/menus?m=' . $k . '">' . e($l) . '</a> ';
        $h .= '</p><form method="post" class="box">' . $this->tok() . '<p>«بخش» همان عنوان منوی بازشونده یا ستون فوتر است و «گروه» عنوان ستون داخل منوی بزرگ؛ ردیف‌ها با «ترتیب» (عدد کوچک‌تر اول) چیده می‌شوند. «کارت تصویری» ردیف پایانی منوی بزرگ است و تصویر می‌گیرد. نشان (badge) کنار عنوان نمایش داده می‌شود. اطلاعات تماس را از «تنظیمات» عوض کنید؛ توکن‌هایی مثل <code dir="ltr">{{phone_tel}}</code> در نشانی مجازند.</p>'
            . '<table><thead><tr><th>بخش</th>' . ($m === 'header' ? '<th>گروه</th><th>نوع</th>' : '') . '<th>عنوان</th><th>نشانی</th><th>نشان</th>' . ($m === 'header' ? '<th>تصویر</th>' : '') . '<th>ترتیب</th><th>نمایش</th><th>حذف</th></tr></thead><tbody>';
        $row = function (string $pre, array $i) use ($m): string {
            $in = fn($k, $w = '', $dir = '') => '<td><input name="' . $pre . '[' . $k . ']" value="' . e((string)($i[$k] ?? '')) . '"' . ($w ? ' style="width:' . $w . '"' : '') . ($dir ? ' dir="ltr"' : '') . '></td>';
            return '<tr>' . $in('section', '9rem') . ($m === 'header' ? $in('subgroup', '8rem') . '<td><select name="' . $pre . '[kind]"><option value="link"' . (($i['kind'] ?? 'link') === 'link' ? ' selected' : '') . '>پیوند</option><option value="feature"' . (($i['kind'] ?? '') === 'feature' ? ' selected' : '') . '>کارت تصویری</option></select></td>' : '')
                . $in('title', '12rem') . $in('url', '16rem', 'ltr') . $in('badge', '5rem') . ($m === 'header' ? $in('image', '10rem', 'ltr') : '') . '<td><input type="number" name="' . $pre . '[position]" value="' . (int)($i['position'] ?? 0) . '" style="width:5rem"></td>'
                . '<td><input type="checkbox" name="' . $pre . '[visible]" value="1"' . (($i['visible'] ?? 1) ? ' checked' : '') . '></td><td>' . (isset($i['id']) ? '<input type="checkbox" name="' . $pre . '[del]" value="1">' : '') . '</td></tr>';
        };
        foreach (\Ario\Nav::items($m, false) as $i) $h .= $row('r[' . $i['id'] . ']', $i);
        $maxPos = (int)DB::val('SELECT COALESCE(MAX(position),0) FROM {p}menu_items WHERE menu = ?', [$m]);
        for ($k = 0; $k < 3; $k++) $h .= $row('n[' . $k . ']', ['position' => $maxPos + 10 * ($k + 1), 'visible' => 1]);
        $h .= '</tbody></table><button class="primary">ذخیره و اعمال</button> <button class="danger" name="reset" value="1" onclick="return confirm(\'همه ردیف‌های این منو به نسخه اولیه طرح برگردد؟\')">بازگشت به نسخه طرح</button></form>';
        $this->page('منو و فوتر', $h);
    }
'''
i = s.rindex('}')
s = s[:i] + add + '}\n'
open(p, 'w', encoding='utf-8').write(s)
