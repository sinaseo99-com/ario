root = '/home/user/ario-cms/ario/_app/controllers/'
p = root + 'AdminController.php'
s = open(p, encoding='utf-8').read()
s = s.replace("case 'media-import': case 'enrichment':", "case 'media-import': case 'enrichment': case 'showcase':")
s = s.replace("'enrichment' => ['غنی‌سازی از سازنده', 'products'],", "'enrichment' => ['غنی‌سازی از سازنده', 'products'], 'showcase' => ['ترتیب ویترین خانه', 'blocks'],")
open(p, 'w', encoding='utf-8').write(s)
p = root + 'AdminExtra.php'
s = open(p, encoding='utf-8').read()
s = s.replace("            'enrichment' => $this->enrichment($seg),", "            'enrichment' => $this->enrichment($seg),\n            'showcase' => $this->showcase(),")
add = r'''
    // ───────── ترتیب ویترین خانه ─────────
    private function showcase(): void
    {
        $this->need('blocks');
        if (Http::method() === 'POST') {
            $this->csrf();
            foreach ((array)($_POST['ord'] ?? []) as $pid => $o) DB::update('products', ['home_order' => (int)$o, 'home_showcase' => isset($_POST['on'][$pid]) ? 1 : 0, 'home_family' => in_array($_POST['fam'][$pid] ?? '', ['edge', 'cut', 'cnc', 'other'], true) ? $_POST['fam'][$pid] : null], 'id = ?', [(int)$pid]);
            $add = (int)Http::post('add'); if ($add && DB::val("SELECT id FROM {p}products WHERE id = ? AND status = 'published'", [$add])) DB::update('products', ['home_showcase' => 1, 'home_order' => 999], 'id = ?', [$add]);
            Auth::audit('showcase.update', 'products'); Cache::bump(); $this->flash('ترتیب ویترین ذخیره شد.'); Http::redirect('/admin/showcase');
        }
        $h = '<form method="post" class="box">' . $this->tok() . '<p>عدد کوچک‌تر زودتر نمایش داده می‌شود. فقط محصول منتشرشده و قابل‌مشاهده در ویترین می‌آید؛ ۴ کارت اول در شبکه و بقیه در «مشاهده سایر دستگاه‌ها».</p><table><thead><tr><th>محصول</th><th>ترتیب</th><th>گروه فیلتر</th><th>نمایش</th></tr></thead><tbody>';
        foreach (DB::all('SELECT id, title, home_order, home_family, status FROM {p}products WHERE home_showcase = 1 AND deleted_at IS NULL ORDER BY home_order, id') as $r) {
            $h .= '<tr><td>' . e($r['title']) . ($r['status'] !== 'published' ? ' <em>(پیش‌نویس؛ نمایش داده نمی‌شود)</em>' : '') . '</td><td><input type="number" name="ord[' . $r['id'] . ']" value="' . (int)$r['home_order'] . '" style="width:6rem"></td><td><select name="fam[' . $r['id'] . ']">';
            foreach (['' => '—', 'edge' => 'لبه‌چسبانی', 'cut' => 'برش و دورکن', 'cnc' => 'سی‌ان‌سی', 'other' => 'سایر'] as $k => $l) $h .= '<option value="' . $k . '"' . ((string)$r['home_family'] === (string)$k ? ' selected' : '') . '>' . $l . '</option>';
            $h .= '</select></td><td><input type="checkbox" name="on[' . $r['id'] . ']" value="1" checked></td></tr>';
        }
        $h .= '</tbody></table><label>افزودن محصول با شناسه داخلی<input type="number" name="add" style="width:10rem"></label><button class="primary">ذخیره</button></form>';
        $this->page('ترتیب ویترین خانه', $h);
    }
'''
i = s.rindex('}')
s = s[:i] + add + '}\n'
open(p, 'w', encoding='utf-8').write(s)
print('ok')
