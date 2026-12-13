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
        $c = [
            'key' => 'pages', 'url' => '/admin/pages', 'noun' => 'برگه', 'title' => 'فهرست برگه‌ها', 'placeholder' => 'جست‌وجوی عنوان',
            'from' => '{p}pages pg', 'select' => "pg.id, pg.title, pg.status, pg.updated_at, (SELECT path_raw FROM {p}permalinks WHERE target_type = 'page' AND target_id = pg.id AND is_canonical = 1 LIMIT 1) path",
            'where' => ["pg.template = 'page'"] + (Http::get('status') === '' ? [1 => "pg.status IN ('published','draft')"] : []), 'search' => ['pg.title'], 'tiebreak' => 'pg.id', 'sort' => ['id', 'desc'], 'identity' => 'title',
            'filters' => ['status' => ['وضعیت', ['published' => 'منتشر', 'draft' => 'پیش‌نویس', 'archived' => 'بایگانی'], 'pg.status = ?']],
            'columns' => [
                'title' => ['label' => 'برگه', 'sort' => 'pg.title', 'cell' => fn($r) => \Ario\AdminUi::identity((string)$r['title'], '/admin/pages/' . $r['id'], Text::urlFromPath((string)$r['path']))],
                'status' => ['label' => 'وضعیت', 'sort' => 'pg.status', 'default' => true, 'cell' => fn($r) => \Ario\AdminUi::badge(['published' => 'منتشر', 'draft' => 'پیش‌نویس', 'archived' => 'بایگانی'][$r['status']] ?? $r['status'], ['published' => 'ok', 'draft' => 'warn', 'archived' => 'mute'][$r['status']] ?? '')],
                'updated' => ['label' => 'آخرین تغییر', 'sort' => 'pg.updated_at', 'default' => true, 'cell' => fn($r) => '<bdi dir="ltr">' . e(substr((string)$r['updated_at'], 0, 10)) . '</bdi>'],
                'design' => ['label' => 'طراحی', 'default' => true, 'cell' => fn($r) => Auth::can('design.page') ? '<a href="/admin/design/rec/page:' . $r['id'] . '">بنر و بخش‌ها</a>' : '—'],
            ],
            'menu' => fn($r) => array_values(array_filter([['ویرایش', '/admin/pages/' . $r['id']], $r['path'] ? ['مشاهدهٔ صفحه', Text::urlFromPath((string)$r['path']), true] : null])),
            'empty' => 'هنوز برگه‌ای ثبت نشده است.',
        ];
        if (Auth::can('pages.create')) \Ario\AdminUi::$actions = '<a class="btn primary" href="/admin/pages/new">+ برگهٔ تازه</a>';
        $this->page('برگه‌ها', \Ario\AdminList::render($c));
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
        $main = $this->wsGroup('مشخصات برگه', '<label class="wide">عنوان<input name="title" required maxlength="255" value="' . e(Http::post('title')) . '"></label><label class="wide">نامک (نشانی؛ خالی = از عنوان)<input name="slug" dir="ltr" value="' . e(Http::post('slug')) . '"></label>');
        $this->page('برگهٔ تازه', ($err ? '<p class="flash err" role="alert">' . e($err) . '</p>' : '') . $this->wsForm($main, 'ساخت برگه', '<p class="meta">برگه ابتدا پیش‌نویس است و فقط برای مدیر قابل پیش‌نمایش. پس از ساخت، محتوا، سئو و انتشار را در ویرایشگر برگه تنظیم می‌کنید.</p>', 'ساخت برگه', '/admin/pages', ''));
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
