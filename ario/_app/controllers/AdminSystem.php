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
                $h .= '<ol class="field-rows" aria-label="فیلدهای سفارشی ' . e($title) . '">'; $n = 0;
                foreach ($fs as $f) { $n++;
                    $h .= '<li class="field-row' . ($f['enabled'] ? '' : ' off') . '"><span class="num" aria-hidden="true">' . Text::faDigits((string)$n) . '</span><span class="fr-main"><b>' . e($f['label']) . '</b><small>' . e(FormFields::TYPES[$f['type']] ?? $f['type']) . ($f['type'] === 'select' ? ' · ' . Text::faDigits((string)count(FormFields::options($f))) . ' گزینه' : '') . '</small></span><span class="fr-state">' . ($f['required'] ? AdminUi::badge('الزامی', 'warn') : AdminUi::badge('اختیاری', 'mute')) . ' ' . ($f['enabled'] ? AdminUi::badge('فعال', 'ok') : AdminUi::badge('غیرفعال', 'mute')) . '</span>'
                        . ($canEdit ? '<span class="grp"><button class="btn ghost" name="act" value="up:' . $f['id'] . '" aria-label="انتقال «' . e($f['label']) . '» به بالا">↑</button><button class="btn ghost" name="act" value="down:' . $f['id'] . '" aria-label="انتقال «' . e($f['label']) . '» به پایین">↓</button><button class="btn ghost" name="act" value="req:' . $f['id'] . '">' . ($f['required'] ? 'اختیاری شود' : 'الزامی شود') . '</button><button class="btn ghost" name="act" value="toggle:' . $f['id'] . '">' . ($f['enabled'] ? 'غیرفعال شود' : 'فعال شود') . '</button><button class="btn danger" name="act" value="del:' . $f['id'] . '" onclick="return confirm(\'فیلد «' . e(addslashes($f['label'])) . '» حذف شود؟ پاسخ‌های قبلی در درخواست‌ها می‌ماند.\')">حذف</button></span>' : '') . '</li>'; }
                $h .= '</ol>';
            } else $h .= '<p class="meta">فیلد سفارشی ندارد.</p>';
            if ($canEdit) $h .= '<fieldset class="addfield"><legend>افزودن فیلد تازه</legend><div class="grid2"><label>برچسب فیلد تازه<input name="label" maxlength="120"></label><label>نوع<select name="type">' . implode('', array_map(fn($a, $b) => '<option value="' . $a . '">' . e($b) . '</option>', array_keys(FormFields::TYPES), FormFields::TYPES)) . '</select></label><label>گزینه‌ها (برای فهرست انتخاب؛ هر گزینه یک خط)<textarea name="options" rows="2"></textarea></label><label class="chk"><input type="checkbox" name="required" value="1"> الزامی باشد</label></div><button class="btn primary" name="act" value="add">+ افزودن فیلد</button></fieldset>';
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
        $h = '<form method="post" class="panel desk-list" data-guard>' . $this->tok() . '<div class="list-heading"><h2>کاربران</h2><span class="count">' . Text::faDigits((string)(int)DB::val('SELECT COUNT(*) FROM {p}users')) . '</span></div><ol class="mi-list">';
        foreach (DB::all('SELECT * FROM {p}users ORDER BY id') as $u) {
            $id = (int)$u['id']; $nm = (string)($u['display_name'] ?: $u['username']);
            $h .= '<li style="display:contents"><details class="mi"><summary><span class="record-initial" aria-hidden="true">' . e(mb_substr($nm, 0, 1)) . '</span><b>' . e($nm) . '</b> <small><bdi dir="ltr">' . e($u['username']) . '</bdi></small> ' . AdminUi::badge(AdminUi::roleLabel((string)$u['role']), '') . ' ' . ($u['active'] ? AdminUi::badge('فعال', 'ok') : AdminUi::badge('غیرفعال', 'no')) . ($id === $me ? ' ' . AdminUi::badge('شما', 'mute') : '') . '</summary><div class="fields">'
                . '<label>نام نمایشی<input name="dn_' . $id . '" value="' . e((string)$u['display_name']) . '"></label><label>نقش<select name="role_' . $id . '">';
            foreach (Auth::PERMS as $r => $_) $h .= '<option value="' . $r . '"' . ($u['role'] === $r ? ' selected' : '') . '>' . e(AdminUi::roleLabel($r)) . '</option>';
            $h .= '</select></label><label class="chk"><input type="checkbox" name="active_' . $id . '" value="1"' . ($u['active'] ? ' checked' : '') . '> حساب فعال است</label>'
                . '<label>گذرواژهٔ تازه<input type="password" name="pw_' . $id . '" autocomplete="new-password" dir="ltr" placeholder="حداقل ۱۰ نویسه"></label>'
                . '<p><button class="btn primary" name="act" value="save:' . $id . '">ذخیرهٔ نقش و وضعیت</button> <button class="btn" name="act" value="pw:' . $id . '" onclick="return confirm(\'گذرواژهٔ این کاربر تغییر کند؟\')">تغییر گذرواژه</button></p></div></details></li>';
        }
        $h .= '</ol></form><section class="panel side-card" style="margin-bottom:16px"><h2>کاربر تازه</h2><form method="post" class="fields">' . $this->tok() . '<label>نام کاربری (لاتین)<input name="username" dir="ltr" required></label><label>نام نمایشی<input name="display_name"></label><label>نقش<select name="role">';
        foreach (Auth::PERMS as $r => $_) $h .= '<option value="' . $r . '">' . e(AdminUi::roleLabel($r)) . '</option>';
        $h .= '</select></label><label>گذرواژه (حداقل ۱۰ نویسه)<input type="password" name="password" autocomplete="new-password" dir="ltr" required></label><p><button class="btn primary" name="act" value="add">ساخت کاربر</button></p></form></section>';
        $caps = [['مشاهدهٔ پیشخوان و درخواست‌ها', 'inquiries.view'], ['مدیریت و ارجاع درخواست‌ها', 'inquiries'], ['محصولات و برندها (ساخت و ویرایش)', 'products'], ['مقالات و نویسندگان', 'articles'], ['ساخت و ویرایش برگه', 'pages.edit'], ['انتشار برگه', 'pages.publish'], ['کتابخانهٔ رسانه', 'media'], ['دیدگاه‌ها', 'comments'], ['ظاهر: فقط برگه/مورد', 'design.page'], ['ظاهر: قالب‌ها', 'design.template'], ['ظاهر: سراسری (لوگو و هدر)', 'design.global'], ['فرم‌ها (تعریف فیلد)', 'forms.edit'], ['کاربران', 'users'], ['تنظیمات، ریدایرکت، پشتیبان', 'settings']];
        $h .= '<h2>ماتریس نقش‌ها</h2><p class="meta">این مجوزها در سرور برای هر عملیات اعمال می‌شود؛ پنهان‌کردن منو تنها نمایش است.</p><table><thead><tr><th>قابلیت</th>';
        foreach (Auth::PERMS as $r => $_) $h .= '<th>' . e(AdminUi::roleLabel($r)) . '</th>';
        $h .= '</tr></thead><tbody>'; foreach ($caps as [$lbl, $perm]) { $h .= '<tr><td>' . e($lbl) . '</td>'; foreach (Auth::PERMS as $r => $_) $h .= '<td>' . (Auth::roleCan($r, $perm) ? '<span aria-label="دارد">✔</span>' : '<span aria-label="ندارد">—</span>') . '</td>'; $h .= '</tr>'; }
        $this->page('کاربران و نقش‌ها', $h . '</tbody></table>');
    }

    // ───────── تاریخچهٔ تغییرات (گزارش رویدادهای مدیریتی) ─────────
    private function history(): void
    {
        $this->need('settings');
        $acts = []; foreach (DB::all('SELECT DISTINCT SUBSTRING_INDEX(action, \'.\', 1) a FROM {p}audit_log ORDER BY a LIMIT 40') as $x) if ($x['a'] !== '') $acts[$x['a']] = $x['a'];
        $c = [
            'key' => 'history', 'url' => '/admin/history', 'noun' => 'رویداد', 'title' => 'گزارش رویدادهای مدیریتی', 'placeholder' => 'رویداد، موجودیت یا شناسه',
            'from' => '{p}audit_log a LEFT JOIN {p}users u ON u.id = a.user_id', 'select' => 'a.id, a.action, a.entity, a.entity_id, a.detail, a.created_at, u.username',
            'where' => ['1=1'], 'search' => ['a.action', 'a.entity', 'a.entity_id', 'a.detail'], 'tiebreak' => 'a.id', 'sort' => ['time', 'desc'], 'identity' => 'action',
            'filters' => ['group' => ['گروه رویداد', $acts, fn($v) => ['a.action LIKE ?', [addcslashes($v, '%_\\') . '%']]]],
            'columns' => [
                'action' => ['label' => 'رویداد', 'sort' => 'a.action', 'cell' => fn($r) => '<b><bdi dir="ltr">' . e($r['action']) . '</bdi></b>'],
                'user' => ['label' => 'کاربر', 'sort' => 'u.username', 'default' => true, 'cell' => fn($r) => e((string)$r['username'] ?: '—')],
                'entity' => ['label' => 'مورد', 'sort' => 'a.entity', 'default' => true, 'cell' => fn($r) => '<bdi dir="ltr">' . e($r['entity'] . ' ' . $r['entity_id']) . '</bdi>'],
                'detail' => ['label' => 'جزئیات', 'default' => true, 'cell' => fn($r) => e((string)$r['detail'])],
                'time' => ['label' => 'زمان (UTC)', 'sort' => 'a.id', 'default' => true, 'cell' => fn($r) => '<bdi dir="ltr">' . e($r['created_at']) . '</bdi>'],
            ],
            'empty' => 'هنوز رویدادی ثبت نشده است.',
        ];
        $this->page('تاریخچهٔ تغییرات', '<p class="meta">تاریخچهٔ نسخهٔ محتوا (برگه‌ها) و طراحی در خود همان ویرایشگرها هم بازگردانی‌پذیر است.</p>' . \Ario\AdminList::render($c));
    }
}
