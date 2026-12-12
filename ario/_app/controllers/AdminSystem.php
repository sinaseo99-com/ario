<?php
declare(strict_types=1);
namespace Ario\Controllers;

use Ario\{AdminUi, Auth, Cache, DB, FormFields, Http, Text};

/** پنل: فرم‌ها (فیلدهای سفارشی)، کاربران و نقش‌ها، تاریخچهٔ تغییرات. */
final class AdminSystem extends AdminController
{
    public function route(string $first, array $seg): void
    {
        match ($first) { 'forms' => $this->forms(), 'users' => $this->users(), 'history' => $this->history(), default => $this->page('پیدا نشد', '<p>صفحه پنل پیدا نشد.</p>', 404) };
    }

    // ───────── فرم‌ها ─────────
    private function forms(): void
    {
        $this->need('forms.view');
        $canEdit = Auth::can('forms.edit') || Auth::can('settings');
        if (Http::method() === 'POST') {
            if (!$canEdit) $this->need('forms.edit');
            $this->csrf(); $act = Http::post('act'); $fk = Http::post('form');
            if (!isset(FormFields::FORMS[$fk])) $this->page('نامعتبر', '<p>فرم نامعتبر است.</p>', 400);
            $err = '';
            if ($act === 'add') {
                $label = trim(Http::post('label')); $type = isset(FormFields::TYPES[Http::post('type')]) ? Http::post('type') : 'text'; $opts = trim(Http::post('options'));
                if (mb_strlen($label) < 2 || mb_strlen($label) > 120) $err = 'برچسب فیلد را بنویسید (۲ تا ۱۲۰ نویسه).';
                elseif ($type === 'select' && count(array_filter(preg_split('/\R/u', $opts) ?: [])) < 2) $err = 'برای فهرست انتخاب، حداقل دو گزینه (هر گزینه در یک خط) لازم است.';
                elseif ((int)DB::val('SELECT COUNT(*) FROM {p}form_fields WHERE form_key = ?', [$fk]) >= 12) $err = 'حداکثر ۱۲ فیلد سفارشی برای هر فرم.';
                if ($err === '') {
                    DB::insert('form_fields', ['form_key' => $fk, 'name' => 'f' . substr(sha1($label . microtime(true) . random_bytes(4)), 0, 8), 'label' => $label, 'type' => $type, 'options' => $type === 'select' ? $opts : null, 'required' => Http::post('required') === '1' ? 1 : 0, 'enabled' => 1,
                        'position' => (int)DB::val('SELECT COALESCE(MAX(position),0)+10 FROM {p}form_fields WHERE form_key = ?', [$fk]), 'max_len' => $type === 'textarea' ? 1000 : 300]);
                    Auth::audit('form.field.add', 'form', $fk, $label); $this->flash('فیلد افزوده شد و بلافاصله در فرم عمومی دیده می‌شود.');
                }
            } elseif (preg_match('/^(del|up|down|toggle|req):(\d+)$/', $act, $m)) {
                $f = DB::one('SELECT * FROM {p}form_fields WHERE id = ? AND form_key = ?', [(int)$m[2], $fk]);
                if ($f) {
                    if ($m[1] === 'del') DB::exec('DELETE FROM {p}form_fields WHERE id = ?', [$f['id']]);
                    elseif ($m[1] === 'toggle') DB::update('form_fields', ['enabled' => $f['enabled'] ? 0 : 1], 'id = ?', [$f['id']]);
                    elseif ($m[1] === 'req') DB::update('form_fields', ['required' => $f['required'] ? 0 : 1], 'id = ?', [$f['id']]);
                    else { $dir = $m[1] === 'up' ? -1 : 1; $rows = DB::all('SELECT id FROM {p}form_fields WHERE form_key = ? ORDER BY position, id', [$fk]); $ids = array_column($rows, 'id'); $i = array_search((string)$f['id'], array_map('strval', $ids), true); $j = $i + $dir;
                        if ($i !== false && isset($ids[$j])) { [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]]; foreach ($ids as $pos => $id) DB::update('form_fields', ['position' => ($pos + 1) * 10], 'id = ?', [$id]); } }
                    Auth::audit('form.field.' . $m[1], 'form', $fk, (string)$f['label']); $this->flash('ذخیره شد.');
                }
            }
            if ($err !== '') $this->flash($err);
            Cache::bump(); Http::redirect('/admin/forms');
        }
        $h = AdminUi::scope('template', 'فیلد افزوده‌شده روی همهٔ جاهایی که این فرم نمایش داده می‌شود (مثلاً همهٔ صفحه‌های محصول) دیده می‌شود. فیلدهای ثابت (نام و موبایل و …) تغییر نمی‌کنند. اعتبارسنجی الزامی بودن در سرور انجام می‌شود.');
        foreach (FormFields::FORMS as $k => $title) {
            $h .= '<section class="box"><h2>' . e($title) . '</h2><p class="meta">فیلدهای ثابت: نام، موبایل' . ($k === 'product' ? '، توضیح نسخه/پیکربندی' : '، توضیحات') . '. پیام موفقیت و تلفن از «تنظیمات سایت» می‌آید.</p>';
            $fs = FormFields::all($k, false);
            $h .= '<form method="post">' . $this->tok() . '<input type="hidden" name="form" value="' . e($k) . '">';
            if ($fs) {
                $h .= '<table><thead><tr><th>برچسب</th><th>نوع</th><th>الزامی</th><th>وضعیت</th><th></th></tr></thead><tbody>';
                foreach ($fs as $f) $h .= '<tr><td>' . e($f['label']) . '</td><td>' . e(FormFields::TYPES[$f['type']] ?? $f['type']) . ($f['type'] === 'select' ? ' <small>(' . Text::faDigits((string)count(FormFields::options($f))) . ' گزینه)</small>' : '') . '</td><td>' . ($f['required'] ? '<span class="badge warn">الزامی</span>' : 'اختیاری') . '</td><td>' . ($f['enabled'] ? '<span class="badge ok">فعال</span>' : '<span class="badge">غیرفعال</span>') . '</td><td>'
                    . ($canEdit ? '<button class="btn ghost" name="act" value="up:' . $f['id'] . '" aria-label="بالا">↑</button><button class="btn ghost" name="act" value="down:' . $f['id'] . '" aria-label="پایین">↓</button><button class="btn ghost" name="act" value="req:' . $f['id'] . '">الزامی/اختیاری</button><button class="btn ghost" name="act" value="toggle:' . $f['id'] . '">فعال/غیرفعال</button><button class="btn ghost danger-text" name="act" value="del:' . $f['id'] . '" onclick="return confirm(\'فیلد حذف شود؟ پاسخ‌های قبلی در درخواست‌ها می‌ماند.\')">حذف</button>' : '') . '</td></tr>';
                $h .= '</tbody></table>';
            } else $h .= '<p class="meta">فیلد سفارشی ندارد.</p>';
            if ($canEdit) $h .= '<div class="grid2"><label>برچسب فیلد تازه<input name="label" maxlength="120"></label><label>نوع<select name="type">' . implode('', array_map(fn($a, $b) => '<option value="' . $a . '">' . e($b) . '</option>', array_keys(FormFields::TYPES), FormFields::TYPES)) . '</select></label><label>گزینه‌ها (برای فهرست انتخاب؛ هر گزینه یک خط)<textarea name="options" rows="2"></textarea></label><label><input type="checkbox" name="required" value="1"> الزامی باشد</label></div><button class="btn" name="act" value="add">+ افزودن فیلد</button>';
            $h .= '</form></section>';
        }
        $this->page('فرم‌ها', $h);
    }

    // ───────── کاربران و نقش‌ها ─────────
    private function users(): void
    {
        $this->need('users');
        $me = (int)Auth::user()['id'];
        if (Http::method() === 'POST') {
            $this->csrf(); $act = Http::post('act'); $err = '';
            if ($act === 'add') {
                $un = trim(Http::post('username')); $role = Http::post('role'); $pw = (string)($_POST['password'] ?? '');
                if (!preg_match('/^[A-Za-z0-9_.\-]{3,40}$/', $un)) $err = 'نام کاربری: ۳ تا ۴۰ نویسهٔ لاتین، عدد، نقطه یا خط تیره.';
                elseif (!isset(Auth::PERMS[$role])) $err = 'نقش نامعتبر است.';
                elseif (mb_strlen($pw) < 10) $err = 'گذرواژه حداقل ۱۰ نویسه باشد.';
                elseif (DB::val('SELECT id FROM {p}users WHERE username = ?', [$un])) $err = 'این نام کاربری قبلاً هست.';
                if ($err === '') { DB::insert('users', ['username' => $un, 'pass_hash' => password_hash($pw, PASSWORD_DEFAULT), 'display_name' => mb_substr(trim(Http::post('display_name')), 0, 120), 'role' => $role, 'active' => 1, 'created_at' => DB::now()]); Auth::audit('user.create', 'user', $un, $role); $this->flash('کاربر ساخته شد.'); }
            } elseif (preg_match('/^(save|pw):(\d+)$/', $act, $m)) {
                $id = (int)$m[2]; $u = DB::one('SELECT * FROM {p}users WHERE id = ?', [$id]);
                if ($u && $m[1] === 'save') {
                    $role = Http::post('role_' . $id); $active = Http::post('active_' . $id) === '1' ? 1 : 0;
                    if (!isset(Auth::PERMS[$role])) $err = 'نقش نامعتبر است.';
                    elseif ($id === $me && ($role !== 'admin' || !$active)) $err = 'نقش یا فعال‌بودن حساب خودتان را نمی‌توانید کم کنید.';
                    elseif ($u['role'] === 'admin' && ($role !== 'admin' || !$active) && (int)DB::val("SELECT COUNT(*) FROM {p}users WHERE role = 'admin' AND active = 1 AND id <> ?", [$id]) < 1) $err = 'حداقل یک مدیر فعال باید بماند.';
                    if ($err === '') { DB::update('users', ['role' => $role, 'active' => $active, 'display_name' => mb_substr(trim(Http::post('dn_' . $id)), 0, 120)], 'id = ?', [$id]); Auth::audit('user.update', 'user', (string)$id, $role . ($active ? '' : ' (غیرفعال)')); $this->flash('ذخیره شد.'); }
                } elseif ($u && $m[1] === 'pw') {
                    $pw = (string)($_POST['pw_' . $id] ?? '');
                    if (mb_strlen($pw) < 10) $err = 'گذرواژه حداقل ۱۰ نویسه باشد.'; else { DB::update('users', ['pass_hash' => password_hash($pw, PASSWORD_DEFAULT)], 'id = ?', [$id]); Auth::audit('user.password', 'user', (string)$id); $this->flash('گذرواژه تغییر کرد.'); }
                }
            }
            if ($err !== '') $this->flash($err);
            Http::redirect('/admin/users');
        }
        $h = '<h2>کاربران</h2><form method="post">' . $this->tok() . '<table><thead><tr><th>نام کاربری</th><th>نام نمایشی</th><th>نقش</th><th>فعال</th><th>گذرواژهٔ تازه</th><th></th></tr></thead><tbody>';
        foreach (DB::all('SELECT * FROM {p}users ORDER BY id') as $u) {
            $id = (int)$u['id'];
            $h .= '<tr><td dir="ltr">' . e($u['username']) . '</td><td><input name="dn_' . $id . '" value="' . e((string)$u['display_name']) . '" aria-label="نام نمایشی"></td><td><select name="role_' . $id . '" aria-label="نقش">';
            foreach (Auth::PERMS as $r => $_) $h .= '<option value="' . $r . '"' . ($u['role'] === $r ? ' selected' : '') . '>' . e(AdminUi::roleLabel($r)) . '</option>';
            $h .= '</select></td><td><input type="checkbox" name="active_' . $id . '" value="1"' . ($u['active'] ? ' checked' : '') . ' aria-label="فعال"></td><td><input type="password" name="pw_' . $id . '" autocomplete="new-password" dir="ltr" aria-label="گذرواژهٔ تازه" placeholder="حداقل ۱۰ نویسه"></td><td><button class="btn ghost" name="act" value="save:' . $id . '">ذخیره</button> <button class="btn ghost" name="act" value="pw:' . $id . '">تغییر گذرواژه</button></td></tr>';
        }
        $h .= '</tbody></table></form><h2>کاربر تازه</h2><form method="post" class="box narrow">' . $this->tok() . '<label>نام کاربری (لاتین)<input name="username" dir="ltr" required></label><label>نام نمایشی<input name="display_name"></label><label>نقش<select name="role">';
        foreach (Auth::PERMS as $r => $_) $h .= '<option value="' . $r . '">' . e(AdminUi::roleLabel($r)) . '</option>';
        $h .= '</select></label><label>گذرواژه (حداقل ۱۰ نویسه)<input type="password" name="password" autocomplete="new-password" dir="ltr" required></label><button class="btn" name="act" value="add">ساخت کاربر</button></form>';
        $caps = [['مشاهدهٔ پیشخوان و درخواست‌ها', 'inquiries.view'], ['مدیریت و ارجاع درخواست‌ها', 'inquiries'], ['محصولات و برندها (ساخت و ویرایش)', 'products'], ['مقالات و نویسندگان', 'articles'], ['ساخت و ویرایش برگه', 'pages.edit'], ['انتشار برگه', 'pages.publish'], ['کتابخانهٔ رسانه', 'media'], ['دیدگاه‌ها', 'comments'], ['ظاهر: فقط برگه/مورد', 'design.page'], ['ظاهر: قالب‌ها', 'design.template'], ['ظاهر: سراسری (لوگو و هدر)', 'design.global'], ['فرم‌ها (تعریف فیلد)', 'forms.edit'], ['کاربران', 'users'], ['تنظیمات، ریدایرکت، پشتیبان', 'settings']];
        $h .= '<h2>ماتریس نقش‌ها</h2><p class="meta">این مجوزها در سرور برای هر عملیات اعمال می‌شود؛ پنهان‌کردن منو تنها نمایش است.</p><table><thead><tr><th>قابلیت</th>';
        foreach (Auth::PERMS as $r => $_) $h .= '<th>' . e(AdminUi::roleLabel($r)) . '</th>';
        $h .= '</tr></thead><tbody>'; foreach ($caps as [$lbl, $perm]) { $h .= '<tr><td>' . e($lbl) . '</td>'; foreach (Auth::PERMS as $r => $_) $h .= '<td>' . (Auth::roleCan($r, $perm) ? '✔' : '—') . '</td>'; $h .= '</tr>'; }
        $this->page('کاربران و نقش‌ها', $h . '</tbody></table>');
    }

    // ───────── تاریخچهٔ تغییرات (گزارش رویدادهای مدیریتی) ─────────
    private function history(): void
    {
        $this->need('settings');
        $q = trim(Http::get('q')); $w = '1=1'; $par = [];
        if ($q !== '') { $w = '(a.action LIKE ? OR a.entity LIKE ? OR a.entity_id LIKE ? OR a.detail LIKE ?)'; $l = '%' . addcslashes($q, '%_\\') . '%'; $par = [$l, $l, $l, $l]; }
        $h = '<form class="filters" method="get"><input name="q" value="' . e($q) . '" placeholder="رویداد، موجودیت یا شناسه" aria-label="جست‌وجو"><button>فیلتر</button></form><table><thead><tr><th>زمان (UTC)</th><th>کاربر</th><th>رویداد</th><th>مورد</th><th>جزئیات</th></tr></thead><tbody>';
        foreach (DB::all("SELECT a.*, u.username FROM {p}audit_log a LEFT JOIN {p}users u ON u.id = a.user_id WHERE $w ORDER BY a.id DESC LIMIT 150", $par) as $r) $h .= '<tr><td dir="ltr">' . e($r['created_at']) . '</td><td>' . e((string)$r['username']) . '</td><td dir="ltr">' . e($r['action']) . '</td><td dir="ltr">' . e($r['entity'] . ' ' . $r['entity_id']) . '</td><td>' . e((string)$r['detail']) . '</td></tr>';
        $this->page('تاریخچهٔ تغییرات', '<p class="meta">تاریخچهٔ نسخهٔ محتوا (برگه‌ها) و طراحی در خود همان ویرایشگرها هم بازگردانی‌پذیر است.</p>' . $h . '</tbody></table>');
    }
}
