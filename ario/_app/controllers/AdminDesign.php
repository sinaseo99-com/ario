<?php
declare(strict_types=1);
namespace Ario\Controllers;

use Ario\{AdminUi, Auth, Cache, Catalog, DB, Design, Http, Landing, Text};

/** ویرایشگر سایت: سراسری / قالب / مورد؛ بنر، لوگو و هدر، بخش‌ها؛ پیش‌نویس، پیش‌نمایش واکنش‌گرا، انتشار و بازگردانی. */
final class AdminDesign extends AdminController
{
    public function route(array $seg): void
    {
        $this->need('design.page');
        $kind = $seg[1] ?? '';
        if ($kind === '') { $this->index(); return; }
        if ($kind === 'resolve') { $this->resolve(); return; }
        if ($kind === 'global') { $this->need('design.global'); $this->editor('global', '', 'سراسری سایت'); return; }
        if ($kind === 'tpl' && isset($seg[2]) && isset(Design::TEMPLATES[$seg[2]])) { $this->need('design.template'); $this->editor('template', $seg[2], 'قالب: ' . Design::TEMPLATES[$seg[2]]); return; }
        if ($kind === 'rec' && isset($seg[2]) && preg_match('/^(page|product|article|category|brand|topic|author):([A-Za-z0-9\-]+)$/', $seg[2], $m)) {
            if (in_array($m[1], ['page', 'article', 'product', 'category', 'brand', 'topic', 'author'], true) && !$this->recExists($m[1], $m[2])) $this->page('پیدا نشد', '<p>این مورد وجود ندارد.</p>', 404);
            $this->editor('record', $seg[2], 'این ' . ['page' => 'برگه', 'product' => 'محصول', 'article' => 'مقاله', 'category' => 'دسته', 'brand' => 'برند', 'topic' => 'موضوع مجله', 'author' => 'نویسنده'][$m[1]] . ': ' . $this->recTitle($m[1], $m[2])); return;
        }
        $this->page('پیدا نشد', '<p>صفحه ویرایشگر پیدا نشد.</p>', 404);
    }

    private function recExists(string $type, string $id): bool
    {
        return match ($type) {
            'page' => (bool)DB::val('SELECT id FROM {p}pages WHERE id = ?', [(int)$id]), 'product' => (bool)DB::val('SELECT id FROM {p}products WHERE id = ?', [(int)$id]),
            'article' => (bool)DB::val('SELECT id FROM {p}articles WHERE id = ?', [(int)$id]), 'category' => (bool)DB::val('SELECT id FROM {p}categories WHERE id = ?', [(int)$id]),
            'brand' => (bool)DB::val('SELECT id FROM {p}brands WHERE id = ?', [(int)$id]), 'topic' => (bool)DB::val('SELECT id FROM {p}topics WHERE slug = ?', [$id]), 'author' => (bool)DB::val('SELECT id FROM {p}authors WHERE slug = ?', [$id]), default => false,
        };
    }
    private function recTitle(string $type, string $id): string
    {
        return (string)match ($type) {
            'page' => DB::val('SELECT title FROM {p}pages WHERE id = ?', [(int)$id]), 'product' => DB::val('SELECT title FROM {p}products WHERE id = ?', [(int)$id]), 'article' => DB::val('SELECT title FROM {p}articles WHERE id = ?', [(int)$id]),
            'category' => DB::val('SELECT COALESCE(NULLIF(display_name,\'\'), name) FROM {p}categories WHERE id = ?', [(int)$id]), 'brand' => DB::val('SELECT name_fa FROM {p}brands WHERE id = ?', [(int)$id]),
            'topic' => DB::val('SELECT name FROM {p}topics WHERE slug = ?', [$id]), 'author' => DB::val('SELECT name FROM {p}authors WHERE slug = ?', [$id]), default => $id,
        };
    }
    private function previewUrl(string $scope, string $target): string
    {
        $path = '/';
        if ($scope === 'template') {
            $path = match ($target) {
                'product' => Catalog::productUrl((int)DB::val("SELECT id FROM {p}products WHERE status='published' AND deleted_at IS NULL AND catalog_visibility='visible' ORDER BY id DESC LIMIT 1")) ?? '/',
                'category' => '/product/', 'landing' => '/wood/', 'page' => $this->pageUrl((int)DB::val("SELECT id FROM {p}pages WHERE page_key = 'about'")), 'journal' => '/blog/', 'journal-topic' => '/cat/wood-industry-training/', 'journal-author' => '/author/ario/',
                'journal-search' => '/blog/search/', 'article' => $this->articleUrl((int)DB::val("SELECT id FROM {p}articles WHERE status='published' ORDER BY id DESC LIMIT 1")), 'search' => '/?s=felder', default => '/',
            };
        } elseif ($scope === 'record') {
            [$t, $id] = explode(':', $target, 2);
            $path = match ($t) { 'page' => $this->pageUrl((int)$id), 'product' => Catalog::productUrl((int)$id) ?? '/', 'article' => $this->articleUrl((int)$id), 'topic' => '/cat/' . $id . '/', 'author' => '/author/' . $id . '/',
                'category' => ($p = DB::val('SELECT public_path FROM {p}categories WHERE id = ?', [(int)$id])) ? Text::urlFromPath((string)$p) : '/product/', 'brand' => (($b = DB::one('SELECT * FROM {p}brands WHERE id = ?', [(int)$id])) ? (Catalog::brandUrl($b) ?: '/') : '/'), default => '/' };
        }
        return $path . (str_contains($path, '?') ? '&' : '?') . 'ario_preview=draft&ario_edit=1';
    }
    private function pageUrl(int $id): string { $p = DB::val("SELECT path_raw FROM {p}permalinks WHERE target_type = 'page' AND target_id = ? AND is_canonical = 1 LIMIT 1", [$id]); return $p ? Text::urlFromPath((string)$p) : '/'; }
    private function articleUrl(int $id): string { $p = DB::val("SELECT path_raw FROM {p}permalinks WHERE target_type = 'article' AND target_id = ? AND is_canonical = 1 LIMIT 1", [$id]); return $p ? Text::urlFromPath((string)$p) : '/blog/'; }

    private function rowState(string $scope, string $t): array
    {
        $b = Design::row($scope, $t, 'banner', 'live'); $sec = Design::row($scope, $t, 'sections', 'live');
        $dr = Design::row($scope, $t, 'banner', 'draft') || Design::row($scope, $t, 'sections', 'draft');
        return [(int)($b['data']['enabled'] ?? 0), count($sec['data']['items'] ?? []), (bool)$dr];
    }
    private function idRow(string $title, string $href, string $sub): string
    {
        return '<a class="record" href="' . e($href) . '"><span class="record-initial" aria-hidden="true">' . e(mb_substr(trim($title) !== '' ? trim($title) : '؟', 0, 1)) . '</span><span><b>' . e($title) . '</b><small>' . e($sub) . '</small></span></a>';
    }
    private function index(): void
    {
        $h = '<p class="meta lead">هر تغییر ابتدا «پیش‌نویس طراحی» است و فقط در پیش‌نمایش پنل دیده می‌شود؛ با «انتشار» به سایت می‌رود و نسخهٔ قبلی برای بازگردانی می‌ماند.</p>';
        if (Auth::can('design.global')) {
            AdminUi::$actions = '<a class="btn primary" href="/admin/design/global">ویرایش سراسری سایت</a>';
            $h .= '<section class="panel desk-list"><div class="list-heading"><h2>سراسری سایت</h2></div>' . AdminUi::scope('global', 'لوگو، دکمهٔ هدر، نوار تماس و بنر سراسری روی همهٔ صفحه‌ها اثر می‌گذارند.')
                . '<div class="tablewrap"><table class="inventory"><thead><tr><th>مورد</th><th>اثر</th><th>وضعیت</th></tr></thead><tbody><tr><td class="idcell">' . $this->idRow('هویت و هدر، بنر سراسری', '/admin/design/global', 'لوگو، دکمهٔ هدر، نوار بالایی') . '</td><td data-label="اثر">' . e(Design::impact('global', '')) . '</td><td data-label="وضعیت">'
                . (Design::row('global', '', 'site', 'draft') || Design::row('global', '', 'banner', 'draft') ? AdminUi::badge('پیش‌نویس دارد', 'warn') : AdminUi::badge('منتشرشده', 'ok')) . '</td></tr></tbody></table></div></section>';
        }
        if (Auth::can('design.template')) {
            $h .= '<section class="panel desk-list"><div class="list-heading"><h2>قالب‌ها</h2><span class="count">' . Text::faDigits((string)count(Design::TEMPLATES)) . ' قالب</span></div>' . AdminUi::scope('template', 'تغییر یک قالب روی همهٔ صفحه‌های آن نوع اثر می‌گذارد (مثلاً همهٔ تک‌محصول‌ها).')
                . '<div class="tablewrap"><table class="inventory"><thead><tr><th>قالب</th><th>اثر</th><th>بنر</th><th>بخش‌ها</th><th>پیش‌نویس</th></tr></thead><tbody>';
            foreach (Design::TEMPLATES as $k => $lbl) {
                [$en, $n, $dr] = $this->rowState('template', $k);
                $h .= '<tr><td class="idcell">' . $this->idRow($lbl, '/admin/design/tpl/' . $k, 'قالب مشترک') . '</td><td data-label="اثر">' . e(Design::impact('template', $k)) . '</td><td data-label="بنر">' . ($en ? AdminUi::badge('فعال', 'ok') : AdminUi::badge('بدون بنر', 'mute')) . '</td><td data-label="بخش‌ها">' . Text::faDigits((string)$n) . '</td><td data-label="پیش‌نویس">' . ($dr ? AdminUi::badge('دارد', 'warn') : '—') . '</td></tr>';
            }
            $h .= '</tbody></table></div></section>';
        }
        $pages = DB::all("SELECT id, title FROM {p}pages WHERE template = 'page' AND status IN ('published','draft') ORDER BY id");
        $h .= '<section class="panel desk-list"><div class="list-heading"><h2>برگه‌ها (اثر فقط روی همان برگه)</h2><span class="count">' . Text::faDigits((string)count($pages)) . ' برگه</span></div>' . AdminUi::scope('record', 'بنر یا بخش اضافه‌شده به یک برگه، فقط همان برگه را تغییر می‌دهد.');
        if (!$pages) $h .= '<div class="empty">برگه‌ای برای ویرایش طراحی وجود ندارد.</div>';
        else {
            $h .= '<div class="tablewrap"><table class="inventory"><thead><tr><th>برگه</th><th>بنر</th><th>بخش‌ها</th><th>پیش‌نویس</th></tr></thead><tbody>';
            foreach ($pages as $p) {
                $t = 'page:' . $p['id']; [$en, $n, $dr] = $this->rowState('record', $t);
                $h .= '<tr><td class="idcell">' . $this->idRow((string)$p['title'], '/admin/design/rec/' . $t, 'فقط همین برگه') . '</td><td data-label="بنر">' . ($en ? AdminUi::badge('فعال', 'ok') : AdminUi::badge('بدون بنر', 'mute')) . '</td><td data-label="بخش‌ها">' . Text::faDigits((string)$n) . '</td><td data-label="پیش‌نویس">' . ($dr ? AdminUi::badge('دارد', 'warn') : '—') . '</td></tr>';
            }
            $h .= '</tbody></table></div>';
        }
        $this->page('ویرایشگر سایت', $h . '</section>');
    }

    private function bannerFromPost(): array
    {
        $o = Design::BANNER_DEFAULTS;
        $o['enabled'] = Http::post('b_enabled') === '1' ? 1 : 0; $o['pos'] = Http::post('b_pos') === 'before_footer' ? 'before_footer' : 'top';
        $o['title'] = mb_substr(trim(Http::post('b_title')), 0, 160); $o['text'] = mb_substr(trim(Http::post('b_text')), 0, 400);
        $o['cta_label'] = mb_substr(trim(Http::post('b_cta_label')), 0, 50); $o['cta_url'] = Landing::cleanUrl(Http::post('b_cta_url'));
        $o['media'] = max(0, (int)Http::post('b_media')); $o['theme'] = in_array(Http::post('b_theme'), ['blue', 'cream', 'dark'], true) ? Http::post('b_theme') : 'blue';
        $o['hide_mobile'] = Http::post('b_hide_mobile') === '1' ? 1 : 0; $o['hide_desktop'] = Http::post('b_hide_desktop') === '1' ? 1 : 0;
        return $o;
    }
    private function siteFromPost(): array
    {
        $w = (int)Http::post('s_logo_w');
        return ['logo_media' => max(0, (int)Http::post('s_logo_media')), 'logo_w' => ($w >= 40 && $w <= 320) ? $w : 0, 'cta_label' => mb_substr(trim(Http::post('s_cta_label')) ?: 'مشاوره خرید', 0, 40), 'show_utility' => Http::post('s_show_utility') === '1' ? 1 : 0];
    }
    private function sectionsFromPost(): array
    {
        $items = []; foreach ((array)($_POST['s'] ?? []) as $in) if (is_array($in)) $items[] = Design::sanitizeSection($in);
        return $items;
    }

    private function editor(string $scope, string $target, string $label): void
    {
        $tabs = $scope === 'global' ? ['site' => 'هویت و هدر', 'banner' => 'بنر سراسری'] : ['banner' => 'بنر', 'sections' => 'بخش‌های صفحه‌ساز'];
        $tab = Http::get('tab', array_key_first($tabs)); if (!isset($tabs[$tab])) $tab = array_key_first($tabs);
        $base = '/admin/design/' . ($scope === 'global' ? 'global' : ($scope === 'template' ? 'tpl/' . $target : 'rec/' . $target));
        $kind = $tab;
        if (Http::method() === 'POST') {
            $this->csrf(); $act = Http::post('act');
            $v = (int)Http::post('v'); $cur = Design::row($scope, $target, $kind, 'live');
            if ($act !== 'save' && $act !== 'publish' && !str_starts_with($act, 'restore:') && $act !== 'discard' && !preg_match('/^(add|up|down|dup|del|hide)(:|$)/', $act)) $act = 'save';
            if ($v !== (int)($cur['version'] ?? 0) && in_array($act, ['publish'], true)) { $this->flash('این بخش همزمان توسط کاربر دیگری منتشر شده است؛ صفحه را تازه کنید و دوباره منتشر کنید (چیزی تغییر نکرد).'); Http::redirect($base . '?tab=' . $tab); }
            if (str_starts_with($act, 'restore:')) { if (Design::restore($scope, $target, $kind, (int)substr($act, 8))) { Auth::audit('design.restore', $scope . ':' . $target, $kind, $act); $this->flash('نسخهٔ قبلی بازگردانده و منتشر شد.'); } Http::redirect($base . '?tab=' . $tab); }
            if ($act === 'discard') { Design::discardDraft($scope, $target, $kind); $this->flash('پیش‌نویس حذف شد؛ نسخهٔ منتشرشده معتبر است.'); Http::redirect($base . '?tab=' . $tab); }
            $data = $kind === 'site' ? $this->siteFromPost() : ($kind === 'banner' ? $this->bannerFromPost() : ['items' => $this->sectionsFromPost()]);
            if ($kind === 'sections') {
                $items = $data['items']; [$op, $arg] = array_pad(explode(':', $act, 2), 2, '');
                $i = (int)$arg;
                if ($op === 'add') $items[] = Design::sanitizeSection(['type' => Http::post('new_type'), 'title' => 'عنوان بخش']);
                elseif ($op === 'up' && isset($items[$i]) && $i > 0) [$items[$i - 1], $items[$i]] = [$items[$i], $items[$i - 1]];
                elseif ($op === 'down' && isset($items[$i + 1])) [$items[$i + 1], $items[$i]] = [$items[$i], $items[$i + 1]];
                elseif ($op === 'dup' && isset($items[$i])) { $c = $items[$i]; $c['id'] = substr(bin2hex(random_bytes(6)), 0, 10); array_splice($items, $i + 1, 0, [$c]); }
                elseif ($op === 'del' && isset($items[$i])) array_splice($items, $i, 1);
                elseif ($op === 'hide' && isset($items[$i])) $items[$i]['hidden'] = $items[$i]['hidden'] ? 0 : 1;
                $data = ['items' => $items];
            }
            Design::saveDraft($scope, $target, $kind, $data); Auth::audit('design.draft', $scope . ':' . $target, $kind);
            if ($act === 'publish') { $ver = Design::publish($scope, $target, $kind, null, trim(Http::post('note'))); Auth::audit('design.publish', $scope . ':' . $target, $kind, 'v' . $ver); $this->flash('منتشر شد (نسخهٔ ' . Text::faDigits((string)$ver) . '). ' . Design::impact($scope, $target) . ' به‌روز شد.'); }
            else $this->flash('پیش‌نویس طراحی ذخیره شد؛ فقط در پیش‌نمایش دیده می‌شود.');
            Http::redirect($base . '?tab=' . $tab . (preg_match('/^(add|up|down|dup|del|hide)/', $act) ? '#sections' : ''));
        }
        $live = Design::row($scope, $target, $kind, 'live'); $draft = Design::row($scope, $target, $kind, 'draft');
        $data = ($draft['data'] ?? $live['data'] ?? []);
        $h = AdminUi::scope($scope === 'global' ? 'global' : ($scope === 'template' ? 'template' : 'record'), Design::impact($scope, $target) . '. ' . $label . '.');
        $h .= '<div class="split design-ed ws-design" data-base="' . e($base) . '" data-tab="' . e($tab) . '" data-can-global="' . (Auth::can('design.global') ? 1 : 0) . '" data-can-template="' . (Auth::can('design.template') ? 1 : 0) . '"><form method="post" class="design-main" data-guard>' . $this->tok() . '<input type="hidden" name="v" value="' . (int)($live['version'] ?? 0) . '">';
        $h .= '<div class="panel flush"><nav class="workspace-tabs" aria-label="بخش‌های ویرایشگر">';
        foreach ($tabs as $k => $lb) $h .= '<a href="' . $base . '?tab=' . $k . '"' . ($k === $tab ? ' aria-current="page" class="active"' : '') . '>' . e($lb) . '</a>';
        $h .= '</nav><div class="tabpane"><div class="state-line">' . ($draft ? AdminUi::badge('پیش‌نویس ذخیره‌نشده در سایت', 'warn') . '<span class="meta">آخرین ذخیره: <bdi dir="ltr">' . e($draft['updated_at']) . '</bdi> UTC</span>' : AdminUi::badge('نسخهٔ منتشرشده نمایش داده می‌شود', 'ok') . '<span class="meta">هنوز پیش‌نویسی ندارید.</span>') . '</div>';
        if ($kind === 'site') $h .= $this->siteForm($data); elseif ($kind === 'banner') $h .= $this->bannerForm($data); else $h .= $this->sectionsForm($data);
        $h .= '<label>یادداشت نسخه (اختیاری)<input name="note" maxlength="200"></label></div>'
            . '<div class="savebar"><button class="btn primary" name="act" value="publish">انتشار در سایت</button><button class="btn" name="act" value="save">ذخیرهٔ پیش‌نویس</button>' . ($draft ? '<button class="btn ghost" name="act" value="discard" onclick="return confirm(\'پیش‌نویس حذف شود؟\')">رها کردن پیش‌نویس</button>' : '') . '<span class="dirty-note" data-dirty hidden>تغییر ذخیره‌نشده دارید.</span></div></div>';
        $vs = Design::versions($scope, $target, $kind);
        $h .= '<section class="panel desk-list"><div class="list-heading"><h2>نسخه‌های منتشرشده</h2><span class="count">' . Text::faDigits((string)count($vs)) . ' نسخه</span></div>';
        if (!$vs) $h .= '<div class="empty">هنوز نسخه‌ای منتشر نشده است؛ پس از اولین انتشار اینجا فهرست می‌شود و می‌توانید به نسخهٔ قبلی برگردید.</div>';
        else {
            $h .= '<div class="tablewrap"><table class="inventory"><thead><tr><th>نسخه</th><th>زمان (UTC)</th><th>یادداشت</th><th>اقدام</th></tr></thead><tbody>';
            foreach ($vs as $r) $h .= '<tr><td data-label="نسخه"><b>' . Text::faDigits((string)$r['version']) . '</b></td><td data-label="زمان"><bdi dir="ltr">' . e($r['created_at']) . '</bdi></td><td data-label="یادداشت">' . ($r['note'] !== '' ? e($r['note']) : '—') . '</td><td data-label="اقدام"><button class="btn ghost" name="act" value="restore:' . (int)$r['version'] . '" onclick="return confirm(\'این نسخه بازگردانده و منتشر شود؟\')">بازگردانی</button></td></tr>';
            $h .= '</tbody></table></div>';
        }
        $pv = $this->previewUrl($scope, $target);
        $h .= '</section></form><aside class="panel preview side-card" aria-label="پیش‌نمایش"><h2>پیش‌نمایش زنده</h2><div class="seg" role="group" aria-label="اندازهٔ پیش‌نمایش"><button type="button" class="btn ghost" data-device="390">موبایل</button><button type="button" class="btn ghost" data-device="768">تبلت</button><button type="button" class="btn ghost" data-device="100%">دسکتاپ</button></div>' . $this->outline($scope, $target, $data, $tab) . '<div id="pick-notice" class="scope-note" role="status" aria-live="polite">روی هدر، بنر، بخش، کارت یا فوتر در پیش‌نمایش کلیک کنید تا کنترل مربوط و دامنهٔ اثر آن اینجا نشان داده شود.</div>'
            . '<p class="meta">پیش‌نمایش با همان نمایشگر سایت ساخته می‌شود و پیش‌نویس را نشان می‌دهد (پس از «ذخیرهٔ پیش‌نویس» تازه کنید).</p><iframe title="پیش‌نمایش سایت" data-preview class="preview-frame" src="' . e($pv) . '" loading="lazy"></iframe><p><a target="_blank" rel="noopener" href="' . e($pv) . '">باز کردن پیش‌نمایش در تب جدید ↗</a></p></aside></div>';
        $this->page('ویرایشگر سایت — ' . $label, $h);
    }

    private function siteForm(array $d): string
    {
        $d += Design::SITE_DEFAULTS; $ac = new AdminContent();
        return '<fieldset class="group"><legend>لوگو</legend>' . $ac->mediaField('s_logo_media', (int)$d['logo_media'] ?: null, 'لوگوی مشترک (هدر همهٔ صفحه‌ها)') . '<label>عرض لوگو (پیکسل، ۴۰ تا ۳۲۰؛ خالی = پیش‌فرض)<input name="s_logo_w" type="number" min="40" max="320" value="' . ((int)$d['logo_w'] ?: '') . '"></label></fieldset>'
            . '<fieldset class="group"><legend>هدر</legend><label>متن دکمهٔ هدر<input name="s_cta_label" maxlength="40" value="' . e((string)$d['cta_label']) . '"></label><label class="chk"><input type="checkbox" name="s_show_utility" value="1"' . ((int)$d['show_utility'] ? ' checked' : '') . '> نمایش نوار بالایی (تماس و پیوندها)</label></fieldset>'
            . '<p class="meta">شمارهٔ تماس، نشانی و شبکه‌های اجتماعی از «تنظیمات سایت» تغییر می‌کنند و همان‌جا هم در هدر/فوتر/فرم‌ها اعمال می‌شوند.</p>';
    }
    private function bannerForm(array $d): string
    {
        $d += Design::BANNER_DEFAULTS; $ac = new AdminContent();
        $sel = fn(string $n, array $o, string $cur) => '<select name="' . $n . '">' . implode('', array_map(fn($k, $v) => '<option value="' . $k . '"' . ($cur === (string)$k ? ' selected' : '') . '>' . e($v) . '</option>', array_keys($o), $o)) . '</select>';
        return '<fieldset class="group"><legend>نمایش بنر</legend><label class="chk"><input type="checkbox" name="b_enabled" value="1"' . ((int)$d['enabled'] ? ' checked' : '') . '> بنر فعال باشد</label><div class="fields"><label>جای نمایش' . $sel('b_pos', ['top' => 'زیر هدر', 'before_footer' => 'بالای فوتر'], (string)$d['pos']) . '</label><label>پوسته' . $sel('b_theme', ['blue' => 'آبی', 'cream' => 'کرم', 'dark' => 'سرمه‌ای'], (string)$d['theme']) . '</label></div>'
            . '<label class="chk"><input type="checkbox" name="b_hide_mobile" value="1"' . ((int)$d['hide_mobile'] ? ' checked' : '') . '> در موبایل پنهان</label><label class="chk"><input type="checkbox" name="b_hide_desktop" value="1"' . ((int)$d['hide_desktop'] ? ' checked' : '') . '> در دسکتاپ پنهان</label></fieldset>'
            . '<fieldset class="group"><legend>محتوا</legend><label>عنوان<input name="b_title" maxlength="160" value="' . e((string)$d['title']) . '"></label><label>متن کوتاه<textarea name="b_text" rows="2" maxlength="400">' . e((string)$d['text']) . '</textarea></label><div class="fields"><label>متن دکمه<input name="b_cta_label" value="' . e((string)$d['cta_label']) . '"></label><label>پیوند دکمه<input name="b_cta_url" dir="ltr" value="' . e((string)$d['cta_url']) . '"></label></div></fieldset>'
            . '<fieldset class="group"><legend>تصویر</legend>' . $ac->mediaField('b_media', (int)$d['media'] ?: null, 'تصویر (اختیاری)') . '</fieldset>';
    }
    /** فهرست ساختار صفحه؛ هر مورد با دامنهٔ اثرش. کلیک روی آن همان انتخابِ پیش‌نمایش را انجام می‌دهد. */
    private function outline(string $scope, string $target, array $data, string $tab): string
    {
        $chip = ['global' => 'سراسری', 'template' => 'قالب', 'record' => 'همین مورد'];
        $it = fn(array $info, string $label, string $sc) => '<li><button type="button" class="btn ghost" data-pick=\'' . e(json_encode($info, JSON_UNESCAPED_UNICODE)) . '\'>' . e($label) . ' <small class="chip chip-' . $sc . '">' . $chip[$sc] . '</small></button></li>';
        $h = '<nav class="outline" aria-label="فهرست ساختار صفحه"><b>ساختار صفحه</b><ol>';
        $h .= $it(['kind' => 'header'], 'هدر و نوار بالا', 'global') . $it(['kind' => 'banner', 'scope' => 'global'], 'بنر سراسری', 'global');
        if ($scope !== 'global') $h .= $it(['kind' => 'banner', 'scope' => $scope], $scope === 'template' ? 'بنر این قالب' : 'بنر همین مورد', $scope);
        if ($scope !== 'global') foreach (array_values((array)($tab === 'sections' ? ($data['items'] ?? []) : (Design::row($scope, $target, 'sections', 'draft')['data']['items'] ?? Design::row($scope, $target, 'sections', 'live')['data']['items'] ?? []))) as $i => $sec)
            $h .= $it(['kind' => 'section', 'scope' => $scope, 'id' => (string)($sec['id'] ?? '')], Text::faDigits((string)($i + 1)) . '. ' . (Design::SECTION_TYPES[$sec['type'] ?? ''] ?? 'بخش') . (($sec['title'] ?? '') !== '' ? ': ' . mb_substr((string)$sec['title'], 0, 24) : ''), $scope);
        $h .= $it(['kind' => 'footer'], 'فوتر', 'global');
        return $h . '</ol></nav>';
    }
    /** نشانی عمومی کارت ← رکورد قابل ویرایش (برای کلیک روی کارت در پیش‌نمایش) */
    private function resolve(): void
    {
        $u = (string)Http::get('u'); $path = parse_url($u, PHP_URL_PATH) ?: '/'; $path = \Ario\Base::strip($path);
        $row = DB::one('SELECT target_type, target_id FROM {p}permalinks WHERE path_hash = ? LIMIT 1', [Text::pathHash(trim(rawurldecode($path), '/'))]);
        $out = ['ok' => false];
        if ($row && $row['target_type'] === 'product') $out = ['ok' => true, 'label' => 'کارت محصول: ' . (string)DB::val('SELECT title FROM {p}products WHERE id = ?', [(int)$row['target_id']]), 'edit' => '/admin/products/' . (int)$row['target_id'], 'design' => '/admin/design/rec/product:' . (int)$row['target_id'] . '?tab=banner', 'scope' => 'record'];
        elseif ($row && $row['target_type'] === 'article') $out = ['ok' => true, 'label' => 'کارت مقاله', 'edit' => '/admin/articles/' . (int)$row['target_id'], 'design' => '/admin/design/rec/article:' . (int)$row['target_id'] . '?tab=banner', 'scope' => 'record'];
        Http::json($out);
    }

    private function sectionsForm(array $d): string
    {
        $items = array_values((array)($d['items'] ?? [])); $ac = new AdminContent(); $focus = (string)Http::get('focus', '');
        $h = '<div class="sec-head"><b>بخش‌های صفحه (' . Text::faDigits((string)count($items)) . ')</b>' . (count($items) > 1 ? '<button type="button" class="btn ghost" data-sec-all>باز / بستن همه</button>' : '') . '</div><div id="sections" class="sec-list">';
        $opts = fn(string $n, array $o, string $cur) => '<select name="' . $n . '">' . implode('', array_map(fn($k, $v) => '<option value="' . $k . '"' . ($cur === (string)$k ? ' selected' : '') . '>' . e($v) . '</option>', array_keys($o), $o)) . '</select>';
        if (!$items) $h .= '<div class="empty">هنوز بخشی اضافه نشده است. نوع بخش را انتخاب و «افزودن بخش» را بزنید.</div>';
        foreach ($items as $i => $s) {
            $s = Design::sanitizeSection($s); $n = "s[$i]"; $open = count($items) <= 3 || $focus === $s['id'] || $i === 0;
            $h .= '<div class="sec"><details class="mi"' . ($open ? ' open' : '') . '><summary><span class="num">' . Text::faDigits((string)($i + 1)) . '</span><span class="stitle"><b>' . e($s['title'] !== '' ? $s['title'] : 'بدون عنوان') . '</b><small>' . e(Design::SECTION_TYPES[$s['type']]) . '</small></span>' . ($s['hidden'] ? AdminUi::badge('پنهان', 'mute') : AdminUi::badge('نمایان', 'ok')) . '</summary>'
                . '<input type="hidden" name="' . $n . '[id]" value="' . e($s['id']) . '"><input type="hidden" name="' . $n . '[type]" value="' . e($s['type']) . '">'
                . '<div class="sec-body"><div class="tbar" role="group" aria-label="عملیات بخش ' . Text::faDigits((string)($i + 1)) . '"><button class="btn ghost" name="act" value="up:' . $i . '" aria-label="انتقال به بالا">↑</button><button class="btn ghost" name="act" value="down:' . $i . '" aria-label="انتقال به پایین">↓</button><button class="btn ghost" name="act" value="dup:' . $i . '">تکثیر</button><button class="btn ghost" name="act" value="hide:' . $i . '">' . ($s['hidden'] ? 'نمایش' : 'پنهان') . '</button><button class="btn ghost danger-text" name="act" value="del:' . $i . '" onclick="return confirm(\'این بخش حذف شود؟\')">حذف</button></div>'
                . '<label>عنوان<input name="' . $n . '[title]" value="' . e($s['title']) . '"></label>';
            if (in_array($s['type'], ['hero', 'cta', 'image', 'text'], true)) $h .= '<label>متن<textarea name="' . $n . '[text]" rows="2">' . e($s['text']) . '</textarea></label>';
            if ($s['type'] === 'text') $h .= '<label>متن غنی (HTML امن)<textarea name="' . $n . '[html]" rows="5" dir="auto">' . e($s['html']) . '</textarea></label>';
            if (in_array($s['type'], ['hero', 'cta', 'image'], true)) $h .= '<div class="grid2"><label>متن دکمه<input name="' . $n . '[cta_label]" value="' . e($s['cta_label']) . '"></label><label>پیوند دکمه<input name="' . $n . '[cta_url]" dir="ltr" value="' . e($s['cta_url']) . '"></label></div>';
            if (in_array($s['type'], ['hero', 'image'], true)) $h .= $ac->mediaField($n . '[media]', (int)$s['media'] ?: null, 'تصویر');
            if ($s['type'] === 'products') $h .= '<div class="grid2"><label>منبع' . $opts($n . '[source]', ['manual' => 'انتخاب دستی (شناسه‌ها)', 'brand' => 'محصولات یک برند', 'showcase' => 'ویترین صفحهٔ اصلی'], $s['source']) . '</label><label>نامک برند<input name="' . $n . '[brand_slug]" dir="ltr" value="' . e($s['brand_slug']) . '"></label><label>شناسهٔ محصولات (با کاما، به ترتیب دلخواه)<input name="' . $n . '[manual_ids]" dir="ltr" value="' . e($s['manual_ids']) . '"></label><label>تعداد<input type="number" min="1" max="12" name="' . $n . '[limit]" value="' . (int)$s['limit'] . '"></label></div><p class="meta">محصولات از دادهٔ زنده خوانده می‌شوند؛ تغییر برند، عنوان یا تصویر محصول خودکار اینجا هم می‌آید.</p>';
            if ($s['type'] === 'articles') { $tp = ['' => '— انتخاب موضوع —'] + array_map(fn($t) => $t['name'], \Ario\Journal::topics()); $h .= '<div class="grid2"><label>منبع' . $opts($n . '[source]', ['latest' => 'تازه‌ترین مقالات', 'topic' => 'مقالات یک موضوع', 'manual' => 'انتخاب دستی (شناسه‌ها)'], $s['source']) . '</label><label>موضوع' . $opts($n . '[topic]', $tp, $s['topic']) . '</label><label>شناسهٔ مقاله‌ها<input name="' . $n . '[manual_ids]" dir="ltr" value="' . e($s['manual_ids']) . '"></label><label>تعداد<input type="number" min="1" max="12" name="' . $n . '[limit]" value="' . (int)$s['limit'] . '"></label></div>'; }
            if ($s['type'] === 'faq') { $faq = $s['faq'] ?: []; $faq[] = ['q' => '', 'a' => '']; foreach ($faq as $j => $f) $h .= '<div class="grid2"><label>پرسش ' . Text::faDigits((string)($j + 1)) . '<input name="' . $n . '[faq][' . $j . '][q]" value="' . e($f['q']) . '"></label><label>پاسخ<input name="' . $n . '[faq][' . $j . '][a]" value="' . e($f['a']) . '"></label></div>'; $h .= '<p class="meta">پرسش‌ها هنگام انتشار برای کاربر دیده می‌شوند و فقط همین‌ها در اسکیمای FAQPage می‌آیند.</p>'; }
            $h .= '<details class="sub"><summary>ظاهر و نمایش واکنش‌گرا</summary><div class="grid2"><label>پوسته' . $opts($n . '[theme]', ['cream' => 'کرم', 'white' => 'سفید', 'blue' => 'آبی', 'dark' => 'سرمه‌ای'], $s['theme']) . '</label><label>تراز' . $opts($n . '[align]', ['right' => 'راست', 'center' => 'وسط', 'left' => 'چپ'], $s['align']) . '</label><label>عرض' . $opts($n . '[width]', ['narrow' => 'باریک', 'normal' => 'معمولی', 'wide' => 'تمام‌عرض'], $s['width']) . '</label><label>فاصلهٔ داخلی' . $opts($n . '[pad]', ['sm' => 'کم', 'md' => 'متوسط', 'lg' => 'زیاد'], $s['pad']) . '</label><label>گوشه‌ها' . $opts($n . '[radius]', ['none' => 'تیز', 'md' => 'متوسط', 'lg' => 'گرد'], $s['radius']) . '</label></div><label><input type="checkbox" name="' . $n . '[hide_mobile]" value="1"' . ($s['hide_mobile'] ? ' checked' : '') . '> پنهان در موبایل</label> <label><input type="checkbox" name="' . $n . '[hide_desktop]" value="1"' . ($s['hide_desktop'] ? ' checked' : '') . '> پنهان در دسکتاپ</label>' . ($s['hidden'] ? '<input type="hidden" name="' . $n . '[hidden]" value="1">' : '') . '</details></div></details></div>';
        }
        $h .= '</div><div class="addfield"><select name="new_type" aria-label="نوع بخش تازه">';
        foreach (Design::SECTION_TYPES as $k => $v) $h .= '<option value="' . $k . '">' . e($v) . '</option>';
        return $h . '</select><button class="btn" name="act" value="add">+ افزودن بخش</button></div>';
    }
}
