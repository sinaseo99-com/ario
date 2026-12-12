<?php
declare(strict_types=1);
namespace Ario\Controllers;

use Ario\{AdminUi, Auth, Cache, DB, Http, Nav, Pathing, Search, Text};

/** برگه‌ها: فهرست، ساخت (نشانی زنده زیر /sina/)، پیش‌نویس/انتشار/بایگانی/بازیابی، تغییر نامک با ریدایرکت، افزودن به منو. */
final class AdminPages extends AdminController
{
    private const SYSTEM = ['home', 'cart', 'checkout', 'account', 'account-security', 'proforma'];

    public function route(array $seg): void
    {
        $id = isset($seg[1]) && ctype_digit($seg[1]) ? (int)$seg[1] : 0;
        if (($seg[1] ?? '') === 'new') { $this->need('pages.create'); $this->create(); return; }
        if ($id && ($seg[2] ?? '') !== '') { $this->action($id, $seg[2]); return; }
        if ($id) { $this->pageEdit($id); return; }
        $st = Http::get('status', 'live'); $q = trim(Http::get('q'));
        $w = "pg.template = 'page'"; $par = [];
        $w .= $st === 'archived' ? " AND pg.status = 'archived'" : ($st === 'draft' ? " AND pg.status = 'draft'" : " AND pg.status IN ('published','draft')");
        if ($q !== '') { $w .= ' AND pg.title LIKE ?'; $par[] = '%' . addcslashes($q, '%_\\') . '%'; }
        $h = '<div class="tbar">' . (Auth::can('pages.create') ? '<a class="btn" href="/admin/pages/new">+ برگهٔ تازه</a>' : '') . '<form class="filters grow" method="get"><input name="q" value="' . e($q) . '" placeholder="جست‌وجوی عنوان" aria-label="جست‌وجو"><select name="status" aria-label="وضعیت"><option value="live">فعال</option><option value="draft"' . ($st === 'draft' ? ' selected' : '') . '>فقط پیش‌نویس</option><option value="archived"' . ($st === 'archived' ? ' selected' : '') . '>بایگانی‌شده</option></select><button>فیلتر</button></form></div>';
        $h .= '<table><thead><tr><th>عنوان</th><th>نشانی</th><th>وضعیت</th><th>طراحی</th></tr></thead><tbody>';
        foreach (DB::all("SELECT pg.*, (SELECT path_raw FROM {p}permalinks WHERE target_type = 'page' AND target_id = pg.id AND is_canonical = 1 LIMIT 1) path FROM {p}pages pg WHERE $w ORDER BY pg.id DESC LIMIT 200", $par) as $r)
            $h .= '<tr><td><a href="/admin/pages/' . $r['id'] . '">' . e($r['title']) . '</a></td><td dir="ltr">' . e(Text::urlFromPath((string)$r['path'])) . '</td><td>' . ['published' => '<span class="badge ok">منتشر</span>', 'draft' => '<span class="badge warn">پیش‌نویس</span>', 'archived' => '<span class="badge no">بایگانی</span>'][$r['status']] . '</td><td>' . (Auth::can('design.page') ? '<a href="/admin/design/rec/page:' . $r['id'] . '">بنر و بخش‌ها</a>' : '') . '</td></tr>';
        $this->page('برگه‌ها', $h . '</tbody></table>');
    }

    private function create(): void
    {
        $err = '';
        if (Http::method() === 'POST') {
            $this->csrf();
            $title = trim(Http::post('title')); $slug = Pathing::slugify(Http::post('slug') !== '' ? Http::post('slug') : $title);
            if (mb_strlen($title) < 2) $err = 'عنوان برگه را بنویسید.';
            elseif (($m = Pathing::check($slug)) !== null) $err = $m;
            if ($err === '') {
                $id = 0;
                DB::tx(function () use (&$id, $title, $slug) {
                    $id = DB::insert('pages', ['page_key' => 'p-' . substr(bin2hex(random_bytes(6)), 0, 10), 'template' => 'page', 'locale' => 'fa', 'title' => mb_substr($title, 0, 255), 'status' => 'draft', 'updated_at' => DB::now()]);
                    DB::insert('page_blocks', ['page_id' => $id, 'position' => 0, 'block_key' => 'main', 'type' => 'html_static', 'label' => 'متن صفحه', 'enabled' => 1, 'data' => json_encode(['html' => '<main class="publication seven"><header class="seven-hero"><div><h1>' . e($title) . '</h1></div></header><section class="seven-body"><p>متن این برگه را از پنل بنویسید.</p></section></main>'], JSON_UNESCAPED_UNICODE), 'schema_version' => 1]);
                    Pathing::create('page', $id, $slug);
                });
                \Ario\Revisions::snapshot($id, 'ساخت برگه');
                Auth::audit('page.create', 'page', (string)$id, $slug); Cache::bump();
                $this->flash('برگه ساخته شد (پیش‌نویس). پس از انتشار در نشانی ' . Text::urlFromPath($slug) . ' زنده می‌شود.'); Http::redirect('/admin/pages/' . $id);
            }
        }
        $this->page('برگهٔ تازه', ($err ? '<p class="flash err" role="alert">' . e($err) . '</p>' : '') . '<form method="post" class="box narrow">' . $this->tok() . '<label>عنوان<input name="title" required maxlength="255" value="' . e(Http::post('title')) . '"></label><label>نامک (نشانی؛ خالی = از عنوان)<input name="slug" dir="ltr" value="' . e(Http::post('slug')) . '"></label><p class="meta">برگه ابتدا پیش‌نویس است و فقط برای مدیر قابل پیش‌نمایش.</p><button class="btn">ساخت برگه</button></form>');
    }

    private function action(int $id, string $act): void
    {
        $pg = DB::one("SELECT * FROM {p}pages WHERE id = ? AND template = 'page'", [$id]);
        if (!$pg || Http::method() !== 'POST') Http::redirect('/admin/pages/' . $id);
        $this->csrf();
        $sys = in_array($pg['page_key'], self::SYSTEM, true);
        $back = '/admin/pages/' . $id;
        if ($act === 'slug') {
            $this->need('pages.publish');
            $slug = Pathing::slugify(Http::post('slug'));
            if ($sys) { $this->flash('نشانی این برگه به منطق سایت وابسته است و تغییر نمی‌کند.'); Http::redirect($back); }
            try { Pathing::move('page', $id, $slug, $pg['status'] === 'published'); Auth::audit('page.slug', 'page', (string)$id, $slug); Search::reindex(); $this->flash('نشانی تغییر کرد' . ($pg['status'] === 'published' ? '؛ نشانی قدیمی با ۳۰۱ به جدید می‌رود.' : '.')); }
            catch (\RuntimeException $e) { $this->flash($e->getMessage()); }
        } elseif ($act === 'archive' || $act === 'restore') {
            $this->need('pages.publish');
            if ($sys) { $this->flash('این برگه بایگانی نمی‌شود.'); Http::redirect($back); }
            DB::update('pages', ['status' => $act === 'archive' ? 'archived' : 'draft', 'updated_at' => DB::now()], 'id = ?', [$id]);
            \Ario\Revisions::snapshot($id, $act === 'archive' ? 'بایگانی' : 'بازیابی از بایگانی (به‌صورت پیش‌نویس)'); Cache::bump(); Search::reindex(); Auth::audit('page.' . $act, 'page', (string)$id);
            $this->flash($act === 'archive' ? 'برگه بایگانی شد و از سایت خارج است؛ از فهرست «بایگانی‌شده» قابل بازیابی است.' : 'برگه به‌عنوان پیش‌نویس بازیابی شد.');
        } elseif ($act === 'menu') {
            $this->need('settings');
            $menu = Http::post('menu'); $sec = trim(Http::post('section')); $sub = trim(Http::post('subgroup')); $title = trim(Http::post('mtitle')) ?: $pg['title'];
            $path = Pathing::canonical('page', $id);
            if (!isset(Nav::MENUS[$menu]) || $sec === '' || $path === null) $this->flash('منو و بخش را مشخص کنید.');
            else {
                $url = Text::urlFromPath($path);
                if (DB::val('SELECT id FROM {p}menu_items WHERE menu = ? AND url = ? AND section = ?', [$menu, $url, $sec])) $this->flash('این برگه قبلاً در همین بخش منو هست.');
                else { DB::insert('menu_items', ['menu' => $menu, 'section' => mb_substr($sec, 0, 120), 'subgroup' => mb_substr($sub, 0, 120), 'kind' => 'link', 'title' => mb_substr($title, 0, 200), 'url' => $url, 'badge' => '', 'image' => '', 'position' => (int)DB::val('SELECT COALESCE(MAX(position),0)+10 FROM {p}menu_items WHERE menu = ?', [$menu]), 'visible' => 1]); Cache::bump(); Auth::audit('page.menu', 'page', (string)$id, $menu . '/' . $sec); $this->flash('برگه به منو افزوده شد (در همهٔ صفحه‌های سایت دیده می‌شود، اگر منتشر باشد).'); }
            }
        }
        Http::redirect($back);
    }

    protected function pageExtras(int $id, array $pg): string
    {
        $sys = in_array($pg['page_key'], self::SYSTEM, true);
        $canon = (string)Pathing::canonical('page', $id);
        $h = '<div class="split"><div>';
        if (!$sys && Auth::can('pages.publish')) $h .= '<form method="post" action="/admin/pages/' . $id . '/slug" class="box">' . $this->tok() . '<h2>نشانی (نامک)</h2><label>نشانی فعلی: ' . e(Text::urlFromPath($canon)) . '<input name="slug" dir="ltr" value="' . e($canon) . '"></label><p class="meta">با تغییر، نشانی قدیمی (اگر منتشر بوده) با ۳۰۱ به جدید هدایت می‌شود؛ حلقه و تعارض بررسی می‌شود.</p><button class="btn ghost">تغییر نشانی</button></form>';
        if (Auth::can('settings')) {
            $secs = array_column(DB::all("SELECT DISTINCT menu, section FROM {p}menu_items ORDER BY menu, section"), null);
            $h .= '<form method="post" action="/admin/pages/' . $id . '/menu" class="box">' . $this->tok() . '<h2>افزودن به منو</h2><div class="grid2"><label>منو<select name="menu">' . implode('', array_map(fn($k, $v) => '<option value="' . $k . '">' . e($v) . '</option>', array_keys(Nav::MENUS), Nav::MENUS)) . '</select></label><label>بخش (مثلاً «سایت»)<input name="section" list="menu-sections" required></label><label>زیرگروه (اختیاری)<input name="subgroup"></label><label>عنوان در منو<input name="mtitle" value="' . e($pg['title']) . '"></label></div><datalist id="menu-sections">' . implode('', array_map(fn($s) => '<option value="' . e($s['section']) . '">', $secs)) . '</datalist><button class="btn ghost">افزودن به منو</button></form>';
        }
        $h .= '</div><div>';
        if (Auth::can('design.page')) $h .= '<div class="box"><h2>بنر و بخش‌های صفحه‌ساز</h2><p class="meta">فقط روی همین برگه اثر دارد.</p><a class="btn" href="/admin/design/rec/page:' . $id . '?tab=sections">باز کردن ویرایشگر سایت برای این برگه</a></div>';
        if (!$sys && Auth::can('pages.publish')) $h .= '<form method="post" action="/admin/pages/' . $id . '/' . ($pg['status'] === 'archived' ? 'restore' : 'archive') . '" class="box">' . $this->tok() . '<h2>' . ($pg['status'] === 'archived' ? 'بازیابی' : 'بایگانی') . '</h2><button class="btn ghost danger-text" onclick="return confirm(\'ادامه می‌دهید؟\')">' . ($pg['status'] === 'archived' ? 'بازیابی به‌صورت پیش‌نویس' : 'بایگانی برگه (حذف از سایت)') . '</button></form>';
        return $h . '</div></div>';
    }
}
