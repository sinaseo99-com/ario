<?php
declare(strict_types=1);
namespace Ario;

/**
 * جزء مشترک فهرست‌های پنل: جست‌وجو، فیلتر، مرتب‌سازی پایدار، صفحه‌بندی سمت سرور، انتخاب ستون/تراکم/اندازهٔ صفحه برای هر کاربر،
 * اقدام گروهی با شمار دقیق و بررسی مجوز، منوی اقدام ردیف، کارت‌شدن در موبایل. فقط یک صفحه از دیتابیس خوانده می‌شود.
 *
 * پیکربندی ($c): key, url, noun, title, from, select, where[], params[], search[], search_id, filters[name=>[label, options[], sql(?)]],
 * columns[id=>[label, sort(sql|null), default(bool), cell(callable row→html)]], identity (id ستون هویت), sort[col,dir], bulk[action=>[label, perm]], menu(callable row→[[label,href]]), empty.
 */
final class AdminList
{
    public const SIZES = [20, 50, 100];

    private static function ensure(): void
    {
        static $done = false; if ($done) return; $done = true;
        try { DB::exec("CREATE TABLE IF NOT EXISTS {p}admin_prefs (user_id INT UNSIGNED NOT NULL, list_key VARCHAR(40) NOT NULL, data TEXT NOT NULL, updated_at DATETIME NOT NULL, PRIMARY KEY (user_id, list_key)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"); } catch (\Throwable) {}
    }

    /** @return array{cols:?list<string>,dense:bool,size:int} */
    public static function prefs(string $key): array
    {
        $out = ['cols' => null, 'dense' => false, 'size' => 20];
        $u = Auth::user(); if (!$u) return $out;
        self::ensure();
        try {
            $j = DB::val('SELECT data FROM {p}admin_prefs WHERE user_id = ? AND list_key = ?', [(int)$u['id'], $key]);
            $d = $j ? json_decode((string)$j, true) : null;
            if (is_array($d)) {
                if (isset($d['cols']) && is_array($d['cols'])) $out['cols'] = array_values(array_map('strval', $d['cols']));
                $out['dense'] = !empty($d['dense']);
                if (in_array((int)($d['size'] ?? 0), self::SIZES, true)) $out['size'] = (int)$d['size'];
            }
        } catch (\Throwable) {}
        return $out;
    }

    public static function savePrefs(string $key, array $cols, bool $dense, int $size): void
    {
        $u = Auth::user(); if (!$u) return;
        self::ensure();
        if (!in_array($size, self::SIZES, true)) $size = 20;
        $j = json_encode(['cols' => array_values($cols), 'dense' => $dense, 'size' => $size], JSON_UNESCAPED_UNICODE);
        DB::exec('INSERT INTO {p}admin_prefs (user_id, list_key, data, updated_at) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE data = VALUES(data), updated_at = VALUES(updated_at)', [(int)$u['id'], $key, $j, DB::now()]);
    }

    /** نشانی بازگشت به فهرست با فیلتر و صفحهٔ قبلی */
    public static function back(string $key, string $url): string { return $url . '?back=1'; }

    private static function qs(array $a): string
    {
        $a = array_filter($a, static fn($v) => $v !== '' && $v !== null);
        return $a ? '?' . http_build_query($a) : '';
    }

    /** پردازش اقدام گروهی. $apply(action, ids): تعداد تغییرکرده را برمی‌گرداند. */
    public static function bulk(array $c, callable $apply): void
    {
        if (!Csrf::verifySession(Http::post('_csrf'))) { Auth::start(); $_SESSION['flash'] = 'نشست منقضی شد؛ دوباره تلاش کنید.'; Http::redirect($c['url']); }
        $act = Http::post('bulk'); $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])), fn($i) => $i > 0)));
        Auth::start();
        if ($act === '__undo') {                                              // واگرد آخرین اقدام گروهی (۱۵ دقیقه، یک مرحله)
            $u = $_SESSION['adm_undo'][$c['key']] ?? null;
            if (!$u || time() - $u['at'] > 900 || !isset($c['undo']) || !Auth::can((string)$u['perm'])) { $_SESSION['flash'] = 'واگردی در دسترس نیست (مهلت ۱۵ دقیقه گذشته یا مجوز ندارید).'; Http::redirect($c['url']); }
            $n = (int)DB::tx(fn() => ($c['undo']['restore'])($u['snap'])); unset($_SESSION['adm_undo'][$c['key']]);
            Auth::audit('bulk.undo.' . $c['key'], $c['key'], '', (string)$n);
            $_SESSION['flash'] = Text::faDigits((string)$n) . ' ' . $c['noun'] . ' به حالت پیش از «' . $u['label'] . '» برگشت.'; Http::redirect($c['url'] . self::qs(['back' => 1]));
        }
        $def = $c['bulk'][$act] ?? null;
        if (!$def || !Auth::can((string)$def[1])) { $_SESSION['flash'] = 'این اقدام برای نقش شما مجاز نیست.'; Http::redirect($c['url']); }
        if (!$ids) { $_SESSION['flash'] = 'هیچ موردی انتخاب نشده بود؛ چیزی تغییر نکرد.'; Http::redirect($c['url'] . self::qs(['back' => 1])); }
        $snap = isset($c['undo']) ? ($c['undo']['snap'])($act, $ids) : null;
        $n = (int)DB::tx(fn() => $apply($act, $ids));
        if ($snap !== null) $_SESSION['adm_undo'][$c['key']] = ['snap' => $snap, 'at' => time(), 'label' => $def[0], 'n' => $n, 'perm' => $def[1]]; 
        Auth::audit('bulk.' . $c['key'], $c['key'], implode(',', array_slice($ids, 0, 20)), $act . ' · ' . $n);
        $_SESSION['flash'] = Text::faDigits((string)$n) . ' ' . $c['noun'] . ' با اقدام «' . $def[0] . '» تغییر کرد.';
        Http::redirect($c['url'] . self::qs(['back' => 1]));
    }

    public static function render(array $c): string
    {
        $key = $c['key']; $url = $c['url']; $cols = $c['columns'];
        Auth::start();
        // بازگشت از ویرایش: فیلتر و صفحهٔ آخرین بازدید
        if (isset($_GET['back']) && !isset($_GET['q']) && !isset($_GET['page']) && !isset($_GET['sort'])) {
            $saved = $_SESSION['adm_lq'][$key] ?? '';
            if ($saved !== '') Http::redirect($url . '?' . $saved);
        }
        $pf = self::prefs($key);
        $visible = array_values(array_filter($pf['cols'] ?? array_keys(array_filter($cols, fn($x) => $x['default'] ?? false)), fn($k) => isset($cols[$k])));
        if (!$visible) $visible = array_keys(array_filter($cols, fn($x) => $x['default'] ?? false));
        $idCol = $c['identity']; $visible = array_values(array_diff($visible, [$idCol]));
        $size = $pf['size'];
        $q = trim(Http::get('q')); $page = max(1, (int)Http::get('page', '1'));
        $sortKey = Http::get('sort'); $dir = Http::get('dir') === 'asc' ? 'asc' : (Http::get('dir') === 'desc' ? 'desc' : '');
        if (!isset($cols[$sortKey]) || empty($cols[$sortKey]['sort'])) { [$sortKey, $dir] = [$c['sort'][0], $c['sort'][1]]; } elseif ($dir === '') $dir = 'asc';
        $w = $c['where'] ?? ['1=1']; $par = $c['params'] ?? [];
        if ($q !== '') {
            $ors = []; $like = '%' . addcslashes($q, '%_\\') . '%';
            foreach ($c['search'] as $col) { $ors[] = "$col LIKE ?"; $par[] = $like; }
            if (!empty($c['search_id']) && ctype_digit(Text::latinDigits($q))) { $ors[] = $c['search_id'] . ' = ?'; $par[] = (int)Text::latinDigits($q); }
            $w[] = '(' . implode(' OR ', $ors) . ')';
        }
        $active = [];
        foreach (($c['filters'] ?? []) as $name => $f) {
            $v = Http::get($name); if ($v === '' || !isset($f[1][$v])) continue;
            $active[$name] = $v;
            if (is_callable($f[2])) { [$fs, $fp] = ($f[2])($v); $w[] = $fs; foreach ($fp as $x) $par[] = $x; }
            else { $w[] = $f[2]; if (substr_count($f[2], '?') === 1) $par[] = $v; }
        }
        $where = implode(' AND ', $w);
        $total = (int)DB::val('SELECT COUNT(*) FROM ' . $c['from'] . ' WHERE ' . $where, $par);
        $pages = max(1, (int)ceil($total / $size)); if ($page > $pages) $page = $pages;
        $order = ($cols[$sortKey]['sort'] ?? $c['tiebreak']) . ' ' . ($dir === 'asc' ? 'ASC' : 'DESC') . ', ' . $c['tiebreak'] . ' DESC';
        $rows = DB::all('SELECT ' . $c['select'] . ' FROM ' . $c['from'] . ' WHERE ' . $where . ' ORDER BY ' . $order . ' LIMIT ' . $size . ' OFFSET ' . (($page - 1) * $size), $par);
        $state = ['q' => $q, 'sort' => $sortKey === $c['sort'][0] && $dir === $c['sort'][1] ? '' : $sortKey, 'dir' => $sortKey === $c['sort'][0] && $dir === $c['sort'][1] ? '' : $dir] + $active;
        $keep = http_build_query(array_filter($state + ['page' => $page > 1 ? $page : ''], fn($v) => $v !== '' && $v !== null));
        $_SESSION['adm_lq'][$key] = $keep;

        $undoBar = '';
        $u = $_SESSION['adm_undo'][$key] ?? null;
        if ($u && isset($c['undo']) && time() - $u['at'] <= 900 && Auth::can((string)$u['perm'])) $undoBar = '<form method="post" action="' . e($url) . '" class="undo-bar" role="status"><input type="hidden" name="_csrf" value="' . e(Csrf::session()) . '"><input type="hidden" name="bulk" value="__undo"><span>اقدام «' . e($u['label']) . '» روی ' . Text::faDigits((string)$u['n']) . ' ' . e($c['noun']) . ' انجام شد.</span> <button class="btn">واگرد</button></form>';
        $bulkOn = !empty($c['bulk']) && array_filter($c['bulk'], fn($b) => Auth::can((string)$b[1]));
        $h = $undoBar . '<section class="panel desk-list" aria-labelledby="lh-' . e($key) . '"><div class="list-heading"><h2 id="lh-' . e($key) . '">' . e($c['title']) . '</h2><span class="count" aria-label="تعداد نتیجه">' . Text::faDigits((string)$total) . '</span>';
        $h .= self::prefsForm($c, $cols, $visible, $pf) . '</div>';
        // ابزار فیلتر
        $h .= '<form class="list-controls" method="get" action="' . e($url) . '" role="search"><label class="searchbox"><span class="sr">جست‌وجو</span>' . AdminUi::icon('search') . '<input type="search" name="q" value="' . e($q) . '" placeholder="' . e($c['placeholder'] ?? 'جست‌وجو…') . '" autocomplete="off"></label>';
        foreach (($c['filters'] ?? []) as $name => $f) {
            $h .= '<label><span>' . e($f[0]) . '</span><select name="' . e($name) . '"><option value="">همه</option>';
            foreach ($f[1] as $v => $l) $h .= '<option value="' . e((string)$v) . '"' . (($active[$name] ?? '') === (string)$v ? ' selected' : '') . '>' . e((string)$l) . '</option>';
            $h .= '</select></label>';
        }
        if ($state['sort'] !== '') $h .= '<input type="hidden" name="sort" value="' . e($state['sort']) . '"><input type="hidden" name="dir" value="' . e($state['dir']) . '">';
        $h .= '<button class="btn primary" type="submit">اعمال</button>' . ($q !== '' || $active ? '<a class="btn ghost" href="' . e($url) . '">پاک‌کردن فیلتر</a>' : '') . '</form>';

        $formOpen = $bulkOn ? '<form method="post" action="' . e($url . ($keep !== '' ? '?' . $keep : '')) . '" data-bulk>' . '<input type="hidden" name="_csrf" value="' . e(Csrf::session()) . '">' : '';
        $h .= $formOpen;
        if ($bulkOn) {
            $h .= '<div class="selection" data-selbar hidden><b data-selcount>۰</b> <span>' . e($c['noun']) . ' از همین صفحه انتخاب شده</span><select name="bulk" aria-label="اقدام گروهی"><option value="">اقدام گروهی…</option>';
            foreach ($c['bulk'] as $a => $b) if (Auth::can((string)$b[1])) $h .= '<option value="' . e($a) . '">' . e($b[0]) . '</option>';
            $h .= '</select><button class="btn" type="submit" name="go" value="1">اجرا</button></div>';
        }
        if (!$rows) {
            $h .= '<div class="empty"><p><b>' . e($q !== '' || $active ? 'نتیجه‌ای با این فیلتر پیدا نشد.' : ($c['empty'] ?? 'هنوز موردی ثبت نشده است.')) . '</b></p>' . ($q !== '' || $active ? '<a class="btn" href="' . e($url) . '">پاک‌کردن فیلتر</a>' : '') . '</div>';
        } else {
            $h .= '<div class="tablewrap"><table class="inventory' . ($pf['dense'] ? ' dense' : '') . '"><thead><tr>';
            if ($bulkOn) $h .= '<th class="tick"><input type="checkbox" data-selall aria-label="انتخاب همهٔ ردیف‌های این صفحه"></th>';
            foreach (array_merge([$idCol], $visible) as $k) {
                $col = $cols[$k]; $th = e($col['label']);
                if (!empty($col['sort'])) {
                    $nd = ($sortKey === $k && $dir === 'asc') ? 'desc' : 'asc';
                    $th = '<a href="' . e($url . self::qs(['q' => $q, 'sort' => $k, 'dir' => $nd] + $active)) . '">' . $th . ($sortKey === $k ? ($dir === 'asc' ? ' ↑' : ' ↓') : '') . '</a>';
                }
                $h .= '<th scope="col"' . ($sortKey === $k ? ' aria-sort="' . ($dir === 'asc' ? 'ascending' : 'descending') . '"' : '') . '>' . $th . '</th>';
            }
            $h .= '<th class="rowaction"><span class="sr">اقدام</span></th></tr></thead><tbody>';
            foreach ($rows as $r) {
                $rid = (int)($r['id'] ?? 0);
                $h .= '<tr>' . ($bulkOn ? '<td class="tick"><input type="checkbox" name="ids[]" value="' . $rid . '" data-sel aria-label="انتخاب این ردیف"></td>' : '');
                foreach (array_merge([$idCol], $visible) as $k) $h .= '<td' . ($k === $idCol ? ' class="idcell"' : ' data-label="' . e($cols[$k]['label']) . '"') . '>' . ($cols[$k]['cell'])($r) . '</td>';
                $h .= '<td class="rowaction">' . self::menu($c, $r) . '</td></tr>';
            }
            $h .= '</tbody></table></div>';
        }
        $h .= ($formOpen ? '</form>' : '');
        $from = $total ? ($page - 1) * $size + 1 : 0; $to = min($total, $page * $size);
        $h .= '<div class="list-foot"><span>نمایش ' . Text::faDigits((string)$from) . ' تا ' . Text::faDigits((string)$to) . ' از ' . Text::faDigits((string)$total) . ' ' . e($c['noun']) . '</span>' . self::pager($url, $state, $page, $pages) . '</div></section>';
        return $h;
    }

    private static function menu(array $c, array $r): string
    {
        $items = isset($c['menu']) ? ($c['menu'])($r) : [];
        if (!$items) return '';
        $h = '<details class="rowmenu"><summary aria-label="اقدام‌های این ردیف" aria-haspopup="menu">' . '<span aria-hidden="true">⋯</span></summary><div class="menu-pop" role="menu">';
        foreach ($items as $it) $h .= '<a role="menuitem" href="' . e($it[0] === '' ? '#' : $it[1]) . '"' . (!empty($it[2]) ? ' target="_blank" rel="noopener"' : '') . '>' . e($it[0]) . '</a>';
        return $h . '</div></details>';
    }

    private static function pager(string $url, array $state, int $page, int $pages): string
    {
        if ($pages <= 1) return '<span></span>';
        $lnk = fn(int $p, string $t, string $cls = '') => '<a class="pg ' . $cls . '" href="' . e($url . self::qs($state + ['page' => $p > 1 ? $p : ''])) . '"' . ($cls === 'cur' ? ' aria-current="page"' : '') . '>' . $t . '</a>';
        $h = '<nav class="pager" aria-label="صفحه‌بندی">';
        if ($page > 1) $h .= $lnk($page - 1, '→ قبلی');
        $set = array_unique(array_filter([1, $page - 1, $page, $page + 1, $pages], fn($p) => $p >= 1 && $p <= $pages)); sort($set); $last = 0;
        foreach ($set as $p) { if ($p - $last > 1) $h .= '<span class="gap">…</span>'; $h .= $lnk($p, Text::faDigits((string)$p), $p === $page ? 'cur' : ''); $last = $p; }
        if ($page < $pages) $h .= $lnk($page + 1, 'بعدی ←');
        return $h . '</nav>';
    }

    private static function prefsForm(array $c, array $cols, array $visible, array $pf): string
    {
        $h = '<details class="colset"><summary class="btn ghost">ستون‌ها و نمایش</summary><form method="post" action="/admin/prefs" class="pop-form"><input type="hidden" name="_csrf" value="' . e(Csrf::session()) . '"><input type="hidden" name="key" value="' . e($c['key']) . '"><input type="hidden" name="back" value="' . e($c['url']) . '">';
        $h .= '<fieldset><legend>ستون‌های قابل نمایش</legend>';
        foreach ($cols as $k => $col) { if ($k === $c['identity']) continue; $h .= '<label class="chk"><input type="checkbox" name="cols[]" value="' . e($k) . '"' . (in_array($k, $visible, true) ? ' checked' : '') . '> ' . e($col['label']) . '</label>'; }
        $h .= '</fieldset><label>تراکم<select name="dense"><option value="0"' . (!$pf['dense'] ? ' selected' : '') . '>معمولی</option><option value="1"' . ($pf['dense'] ? ' selected' : '') . '>فشرده</option></select></label>';
        $h .= '<label>تعداد در هر صفحه<select name="size">';
        foreach (self::SIZES as $s) $h .= '<option value="' . $s . '"' . ($pf['size'] === $s ? ' selected' : '') . '>' . Text::faDigits((string)$s) . '</option>';
        return $h . '</select></label><button class="btn primary">ذخیره برای من</button></form></details>';
    }

    /** POST /admin/prefs */
    public static function prefsPost(): never
    {
        if (!Csrf::verifySession(Http::post('_csrf'))) Http::redirect('/admin');
        $key = preg_replace('/[^a-z0-9_-]/', '', Http::post('key')) ?: '';
        $back = Http::post('back'); if (!preg_match('#^/admin(/[a-z0-9-]*)?$#', $back)) $back = '/admin';
        if ($key !== '') self::savePrefs($key, array_map('strval', (array)($_POST['cols'] ?? [])), Http::post('dense') === '1', (int)Http::post('size', '20'));
        Auth::start(); $_SESSION['flash'] = 'ترجیح نمایش شما ذخیره شد.';
        Http::redirect($back . '?back=1');
    }
}
