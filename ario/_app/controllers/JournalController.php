<?php
declare(strict_types=1);
namespace Ario\Controllers;

use Ario\{App, Csrf, DB, Http, Journal, Layout, Links, Search, Seo, Settings, Text};

/** صفحه‌های مجلهٔ آریو: خانه، موضوع، نویسنده، جست‌وجو، مقاله، ثبت دیدگاه و خبرنامه. */
final class JournalController
{
    private function name(): string { return (string)Settings::get('site_name'); }

    private function out(array $meta, string $main, string $kind = 'listing'): void
    {
        header('Content-Type: text/html; charset=utf-8');
        echo Layout::page($meta + ['css' => 'journal', 'body_class' => 'v1 zjournal', 'js' => ['navigation', 'finish', 'page-motion', 'search', 'journal']], $main);
    }
    private function crumbHtml(array $trail): string
    {
        $h = '<nav aria-label="مسیر صفحه" class="mag-crumb">'; $last = count($trail) - 1;
        foreach ($trail as $i => [$label, $url]) {
            if ($i) $h .= '<span aria-hidden="true">/</span>';
            $h .= $i === $last || $url === null ? '<span aria-current="page">' . e($label) . '</span>' : '<a href="' . e($url) . '">' . e($label) . '</a>';
        }
        return $h . '</nav>';
    }
    /** نشانی صفحه‌بندی: ۱ ← بدون /page/ */
    private function crumbs(array $trail): array
    {
        return array_map(fn($t) => ['name' => $t[0], 'url' => $t[1]], $trail);
    }

    // ───────────── خانهٔ مجله ─────────────
    public function home(int $page, bool $alias = false): void
    {
        \Ario\Design::ctx('journal');
        $total = Journal::count();
        $pages = Journal::homePages($total);
        if ($page < 1 || $page > $pages) App::notFound();
        [$limit, $offset] = Journal::homeSlice($page);
        $rows = Journal::rows('', [], $limit, $offset);
        $first = $offset + 1;
        $canonical = Journal::homeUrl($page);
        $abs = Seo::abs($canonical);
        $h = '<main class="magazine" data-channel="all" data-page="' . $page . '">' . $this->crumbHtml($page > 1 ? [['آریو', '/'], ['مجله آریو', Journal::BASE], ['صفحه ' . Text::faDigits((string)$page), null]] : [['آریو', '/'], ['مجله آریو', null]]);
        $h .= '<div class="edition-mast"><div class="edition-title"><h1 class="zsite-title">مجله آریو' . ($page > 1 ? '<span class="visually-hidden"> — صفحه ' . e(Text::faDigits((string)$page)) . '</span>' : '') . '</h1></div>' . Journal::searchForm() . '</div>';
        $ogImage = null;
        if ($page === 1) {
            $lead = Journal::featured();
            if ($lead) {
                $ogImage = $lead['image_url'];
                $au = $lead['author_id'] ? DB::val('SELECT name FROM {p}authors WHERE id = ?', [$lead['author_id']]) : null;
                $h .= '<section class="zhome"><div class="zlead">' . ($lead['image_url'] ? '<img alt="" fetchpriority="high" decoding="async" width="960" height="540" src="' . e($lead['image_url']) . '">' : '') . '<a href="' . e($lead['url']) . '"><small>' . Journal::icon('history') . Journal::meta($lead) . '</small><h2>' . e($lead['title']) . '</h2>';
                $ex = Text::truncate(Text::plain((string)($lead['excerpt'] ?: $lead['body_head'])), 190);
                if ($ex !== '') $h .= '<p>' . e($ex) . '</p>';
                if ($au) $h .= '<b>' . Journal::icon('document') . e((string)$au) . '</b>';
                $h .= '</a></div><div class="zstack">' . $this->newsletterBox() . '<a class="zlearn" href="' . e(Journal::topicUrl('wood-industry-training')) . '">' . Journal::icon('layers') . '<h2>آموزش صنعت چوب</h2><p>از انتخاب ابزار تا شناخت دستگاه و کار با قطعه</p><b>شروع یادگیری</b></a></div></section>';
            }
            foreach (Journal::HOME_ROWS as $slug) {
                [$w, $p] = Journal::whereTopic($slug);
                $t = Journal::topicBySlug($slug);
                $h .= Journal::tiles($t['name'], Journal::rows($w, $p, 4), Journal::topicUrl($slug));
            }
            $dis = Journal::mostDiscussed(4);
            if ($dis) $h .= Journal::tiles('پربحث‌ترین مقالات آریو', $dis, null);
        }
        $h .= '<section class="mag-feed" id="archive"><div class="mag-toolbar"><div><h2>' . ($page === 1 ? 'دیگر مقالات' : 'آرشیو مقالات') . '</h2><small class="mag-count">' . e(Text::faDigits((string)$total)) . ' نوشته</small></div></div><div class="mag-list">';
        foreach ($rows as $r) $h .= Journal::card($r);
        $h .= '</div>' . Journal::pager($page, $pages, fn($n) => Journal::homeUrl($n) . '#archive') . '</section>';
        if ($page === 1) {
            $h .= '<section class="mag-routes"><h2>مسیرهای یادگیری</h2><div class="mag-paths">'
                . '<a href="' . Journal::topicUrl('buying-guide') . '">' . Journal::icon('document', '') . '<b>پیش از خرید</b><span>انتخاب دستگاه متناسب با فضای کارگاه</span></a>'
                . '<a href="' . Journal::topicUrl('wood-industry-training') . '">' . Journal::icon('service', '') . '<b>در کارگاه</b><span>آموزش استفاده از دستگاه و ابزار</span></a>'
                . '<a href="' . Journal::topicUrl('review-wood-industry') . '">' . Journal::icon('compare', '') . '<b>هنگام مقایسه</b><span>بررسی تفاوت مدل‌ها و کاربردها</span></a></div></section>';
        }
        $h .= '<section class="mag-notes"><h2>از مطالعه تا انتخاب دستگاه</h2><div class="mag-actions"><a class="mag-pill" href="' . e(Journal::pageUrl('catalog-library') ?? '/product/') . '">' . Journal::icon('book', '') . 'کتابخانه کاتالوگ</a><a class="mag-pill" href="' . e(Journal::pageUrl('wood') ?? '/product/') . '">' . Journal::icon('grid', '') . 'بررسی ماشین‌آلات چوب</a><a class="mag-pill" href="' . e(Journal::pageUrl('contact') ?? '/') . '">' . Journal::icon('phone', '') . 'پرسش از کارشناس</a></div></section>';
        $h .= Journal::nav(null) . '</main>';

        $desc = $page === 1
            ? 'مجله آریو: آموزش کار با ماشین‌آلات چوب، بررسی دستگاه‌ها، راهنمای خرید و اخبار نمایشگاه‌های صنعت چوب؛ ' . Text::faDigits((string)$total) . ' مقاله از گروه صنعتی آریو.'
            : 'صفحه ' . Text::faDigits((string)$page) . ' از ' . Text::faDigits((string)$pages) . ' آرشیو مقالات مجله آریو؛ مقاله‌های شمارهٔ ' . Text::faDigits((string)$first) . ' تا ' . Text::faDigits((string)($first + count($rows) - 1)) . '.';
        $title = ($page === 1 ? 'مجله آریو | آموزش و راهنمای خرید ماشین‌آلات چوب' : 'آرشیو مقالات مجله آریو، صفحه ' . Text::faDigits((string)$page)) . ' | ' . $this->name();
        $extra = ['isPartOf' => ['@id' => Http::baseUrl() . '/#website'], 'mainEntity' => ['@id' => $abs . '#itemlist'], 'about' => ['@id' => Seo::abs(Journal::BASE) . '#blog']];
        $g = Journal::graph('CollectionPage', $page === 1 ? 'مجله آریو' : 'آرشیو مقالات مجله آریو، صفحه ' . Text::faDigits((string)$page), $abs, $desc,
            $this->crumbs($page > 1 ? [['آریو', '/'], ['مجله آریو', Journal::BASE], ['صفحه ' . Text::faDigits((string)$page), $canonical]] : [['آریو', '/'], ['مجله آریو', Journal::BASE]]),
            $extra, [Journal::itemList($abs, $rows, $first, 'مقالات مجله آریو' . ($page > 1 ? '، صفحه ' . Text::faDigits((string)$page) : ''))]);
        $this->out(['title' => $title, 'description' => $desc, 'canonical' => $alias ? Journal::BASE : $canonical, 'og_image' => $ogImage, 'jsonld' => [$g]], $h);
    }

    private function newsletterBox(): string
    {
        $ok = Http::get('newsletter');
        $msg = $ok === 'ok' ? '<p class="form-note" role="status">درخواست شما ثبت شد. مجله‌ی تازه به این نشانی ایمیل می‌شود.</p>' : ($ok === 'bad' ? '<p class="form-note" role="alert">نشانی ایمیل معتبر نیست؛ دوباره تلاش کنید.</p>' : '');
        return '<section class="zletter" id="newsletter"><h2>' . Journal::icon('message') . 'خبرنامه آریو</h2><p>برای دریافت تازه‌های مجله، ایمیل خود را بنویسید.</p>' . $msg
            . '<form method="post" action="/blog/newsletter/" class="zletter-form"><input type="hidden" name="_t" value="' . e(Csrf::public('newsletter')) . '"><input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="hp" aria-hidden="true">'
            . '<label class="visually-hidden" for="nl-email">ایمیل شما</label><input id="nl-email" type="email" name="email" dir="ltr" required maxlength="190" autocomplete="email" placeholder="name@example.com"><button type="submit">عضویت در خبرنامه</button></form></section>';
    }

    public function newsletter(): void
    {
        $back = '/blog/';
        if (!Csrf::verifyPublic('newsletter', Http::post('_t')) || Http::post('website') !== '') Http::redirect($back . '?newsletter=bad#newsletter', 303);
        $this->rate('nl', 5);
        $email = mb_strtolower(trim(Http::post('email')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) Http::redirect($back . '?newsletter=bad#newsletter', 303);
        $hash = sha1($email);
        if (!DB::val('SELECT id FROM {p}newsletter WHERE email_hash = ?', [$hash])) DB::insert('newsletter', ['email_hash' => $hash, 'email' => $email, 'status' => 'pending', 'ip_hash' => Http::ipHash(), 'created_at' => DB::now()]);
        Http::redirect($back . '?newsletter=ok#newsletter', 303);
    }

    private function rate(string $key, int $max): void
    {
        $bucket = $key . ':' . Http::ipHash(); $win = intdiv(time(), 600) * 600;
        DB::exec('INSERT INTO {p}rate_limits (bucket, window_start, hits) VALUES (?,?,1) ON DUPLICATE KEY UPDATE hits = hits + 1', [$bucket, $win]);
        if ((int)DB::val('SELECT hits FROM {p}rate_limits WHERE bucket = ? AND window_start = ?', [$bucket, $win]) > $max) { http_response_code(429); header('Content-Type: text/plain; charset=utf-8'); exit('تعداد ارسال‌ها از این شبکه زیاد است؛ کمی بعد دوباره تلاش کنید.'); }
    }

    // ───────────── صفحهٔ موضوع ─────────────
    public function topic(string $slug, int $page): void
    {
        \Ario\Design::ctx('journal-topic', 'topic:' . $slug);
        $t = Journal::topicBySlug($slug);
        if (!$t) App::notFound();
        [$w, $p] = Journal::whereTopic($slug);
        $total = Journal::count($w, $p);
        $pages = max(1, (int)ceil($total / Journal::PER_PAGE));
        if ($page < 1 || $page > $pages) App::notFound();
        $rows = Journal::rows($w, $p, Journal::PER_PAGE, ($page - 1) * Journal::PER_PAGE);
        $canonical = Journal::topicUrl($slug, $page); $abs = Seo::abs($canonical);
        $newest = Journal::rows($w . " AND a.image_url IS NOT NULL AND a.image_url <> ''", $p, 1)[0] ?? null;
        $cnt = Text::faDigits((string)$total);
        $trail = [['آریو', '/'], ['مجله آریو', Journal::BASE], [$t['name'], $page > 1 ? Journal::topicUrl($slug) : null]];
        if ($page > 1) $trail[] = ['صفحه ' . Text::faDigits((string)$page), null];
        $h = '<main class="magazine" data-channel="' . e($slug) . '" data-page="' . $page . '">' . $this->crumbHtml($trail);
        if ($page === 1) {
            $h .= '<div class="edition-mast category-cover"><div class="category-copy"><div class="edition-title"><h1>' . e($t['name']) . '</h1><a class="category-count" href="#archive">مشاهدهٔ ' . e($cnt) . ' نوشته</a></div>' . Journal::searchForm('', $slug, 'jq-cat') . '</div>'
                . ($newest ? '<img alt="" class="category-photo" decoding="async" fetchpriority="high" width="640" height="360" src="' . e($newest['image_url']) . '">' : '') . '</div>';
            foreach (Journal::ROWS[$slug] ?? [] as [$title, $q]) {
                if ($q === null) { $r = $rows ? array_slice(Journal::rows($w, $p, 4), 0, 4) : []; $h .= Journal::tiles($title, $r, '#archive'); continue; }
                $n = Search::norm($q);
                $r = Journal::rows($w . " AND a.id IN (SELECT entity_id FROM {p}search_docs WHERE doc_type = 'article' AND title_norm LIKE ?)", array_merge($p, ['%' . addcslashes($n, '%_\\') . '%']), 4);
                $h .= Journal::tiles($title, $r, Journal::BASE . 'search/?' . http_build_query(['q' => $q, 'topic' => $slug]));
            }
        } else {
            $h .= '<div class="edition-mast"><div class="edition-title"><h1>' . e($t['name']) . '<span class="visually-hidden"> — صفحه ' . e(Text::faDigits((string)$page)) . '</span></h1></div>' . Journal::searchForm('', $slug, 'jq-cat') . '</div>';
        }
        $h .= '<section class="mag-feed" id="archive"><div class="mag-toolbar"><div><h2>' . ($page === 1 ? 'همهٔ مقاله‌های این موضوع' : 'مقاله‌های ' . e($t['name'])) . '</h2><small class="mag-count">' . e($cnt) . ' نوشته</small></div></div><div class="mag-list">';
        foreach ($rows as $r) $h .= Journal::card($r);
        $h .= '</div>' . Journal::pager($page, $pages, fn($n) => Journal::topicUrl($slug, $n) . '#archive') . '</section>' . Journal::nav($slug) . '</main>';
        $desc = $page === 1
            ? $t['name'] . ' در مجله آریو: ' . $cnt . ' مقاله دربارهٔ ' . ($slug === 'video' ? 'ویدئوهای آموزشی و معرفی دستگاه‌های' : 'ماشین‌آلات و ابزار') . ' صنعت چوب، از گروه صنعتی آریو.'
            : 'صفحه ' . Text::faDigits((string)$page) . ' از ' . Text::faDigits((string)$pages) . ' مقاله‌های ' . $t['name'] . ' در مجله آریو.';
        $title = $t['name'] . ($page > 1 ? '، صفحه ' . Text::faDigits((string)$page) : '') . ' | مجله آریو | ' . $this->name();
        $first = ($page - 1) * Journal::PER_PAGE + 1;
        $g = Journal::graph('CollectionPage', $t['name'] . ($page > 1 ? '، صفحه ' . Text::faDigits((string)$page) : ''), $abs, $desc, $this->crumbs(array_map(fn($x) => [$x[0], $x[1] ?? $canonical], $trail)),
            ['isPartOf' => ['@id' => Http::baseUrl() . '/#website'], 'about' => ['@type' => 'Thing', 'name' => $t['name']], 'mainEntity' => ['@id' => $abs . '#itemlist']],
            [Journal::itemList($abs, $rows, $first, $t['name'] . ($page > 1 ? '، صفحه ' . Text::faDigits((string)$page) : ''))]);
        $this->out(['title' => $title, 'description' => $desc, 'canonical' => $canonical, 'og_image' => $newest['image_url'] ?? null, 'jsonld' => [$g]], $h);
    }

    // ───────────── نویسنده ─────────────
    public function author(string $slug): void
    {
        \Ario\Design::ctx('journal-author', 'author:' . $slug);
        $au = Journal::authorBySlug($slug);
        if (!$au) App::notFound();
        $all = Journal::rows('a.author_id = ?', [(int)$au['id']], 1000);
        $total = count($all);
        $by = [];
        foreach ($all as $r) foreach ($r['topics'] as $t) $by[$t['slug']][] = $r;
        $ordered = [];
        foreach (Journal::topics() as $s => $t) if (isset($by[$s])) $ordered[$s] = $by[$s];
        $canonical = Journal::authorUrl($slug); $abs = Seo::abs($canonical);
        $trail = [['مجله آریو', Journal::BASE], [$au['name'], null]];
        $initials = implode('‌', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/u', $au['name']) ?: [], 0, 2)));
        $h = '<main class="magazine discovery">' . $this->crumbHtml($trail) . '<header class="profile-cover">'
            . ($au['photo'] ? '<img alt="' . e($au['name']) . '" class="profile-picture" width="320" height="240" src="' . e($au['photo']) . '">' : '<div aria-hidden="true" class="profile-initials">' . e($initials) . '</div>')
            . '<div><h1>' . e($au['name']) . '</h1>' . ($au['bio'] ? '<p>' . e($au['bio']) . '</p>' : '') . '<div class="profile-facts"><span>' . e(Text::faDigits((string)$total)) . ' مقاله</span><span>' . e(Text::faDigits((string)count($ordered))) . ' دسته</span>'
            . ($au['link_url'] ? '<a class="profile-social" href="' . e($au['link_url']) . '" rel="noopener" target="_blank"><b aria-hidden="true" lang="en">in</b>' . e($au['link_label'] ?: 'لینکدین') . '</a>' : '') . '</div></div></header>';
        if (count($ordered) > 1) {
            $h .= '<nav aria-label="دسته‌های نوشته‌های نویسنده" class="mag-topics">';
            foreach ($ordered as $s => $rs) $h .= '<a href="#by-' . e($s) . '">' . e(Journal::topicBySlug($s)['name']) . '</a>';
            $h .= '</nav>';
        }
        foreach ($ordered as $s => $rs) {
            $n = count($rs); $name = Journal::topicBySlug($s)['name'];
            $h .= '<section class="mag-feed author-shelf" id="by-' . e($s) . '"><div class="mag-toolbar"><h2>' . e($name) . '</h2><small>' . e(Text::faDigits((string)$n)) . ' مقاله</small></div><div class="mag-list">';
            foreach (array_slice($rs, 0, 3) as $r) $h .= Journal::card($r);
            $h .= '</div>';
            if ($n > 3) { $h .= '<details><summary>مشاهدهٔ ' . e(Text::faDigits((string)($n - 3))) . ' مقالهٔ دیگر</summary><div class="mag-list">'; foreach (array_slice($rs, 3) as $r) $h .= Journal::card($r); $h .= '</div></details>'; }
            $h .= '</section>';
        }
        if (!$ordered) $h .= '<section class="mag-feed"><p class="empty-note">هنوز مقاله‌ای برای این نویسنده منتشر نشده است.</p></section>';
        $h .= '</main>';
        $desc = ($au['bio'] ? Text::truncate((string)$au['bio'], 130) . ' ' : '') . Text::faDigits((string)$total) . ' مقاله در مجله آریو.';
        $isOrg = $au['kind'] === 'organization';
        $an = Journal::authorNode($au);
        $g = Journal::graph('ProfilePage', $au['name'] . ' | نویسندهٔ مجله آریو', $abs, $desc, $this->crumbs([['آریو', '/'], ['مجله آریو', Journal::BASE], [$au['name'], $canonical]]),
            ['isPartOf' => ['@id' => Http::baseUrl() . '/#website'], 'mainEntity' => ['@id' => $an['@id']]], [$an]);
        $this->out(['title' => $au['name'] . ' | نویسنده مجله آریو | ' . $this->name(), 'description' => $desc, 'canonical' => $canonical, 'og_image' => $au['photo'] ?: ($all[0]['image_url'] ?? null), 'jsonld' => [$g]], $h);
    }

    // ───────────── جست‌وجو ─────────────
    public function search(): void
    {
        \Ario\Design::ctx('journal-search');
        $q = trim(Http::get('q')); $topic = Http::get('topic');
        if ($topic !== '' && !Journal::topicBySlug($topic)) $topic = '';
        $page = max(1, (int)Http::get('page', '1'));
        $q = mb_substr($q, 0, 120);
        $res = $q !== '' ? Journal::search($q, $topic, $page) : ['total' => 0, 'rows' => [], 'pages' => 0];
        if ($q !== '' && $res['total'] > 0 && $page > $res['pages']) App::notFound();
        $qs = fn(int $n) => '/blog/search/?' . http_build_query(array_filter(['q' => $q, 'topic' => $topic, 'page' => $n > 1 ? $n : null], fn($v) => $v !== null && $v !== ''));
        $h = '<main class="magazine discovery">' . $this->crumbHtml([['آریو', '/'], ['مجله آریو', Journal::BASE], ['جست‌وجوی مقالات', null]])
            . '<section class="search-cover" aria-labelledby="journal-search-title"><h1 id="journal-search-title">جست‌وجو در مجله آریو</h1><form action="/blog/search/" method="get" role="search"><label class="query-field"><svg aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><circle cx="10.5" cy="10.5" r="6.8"></circle><path d="m16 16 5 5"></path></svg>'
            . '<input aria-label="جست‌وجو در عنوان و متن مقالات" name="q" placeholder="نام دستگاه، مدل یا عبارت موردنظر…" type="search" enterkeyhint="search" value="' . e($q) . '"></label>'
            . '<label class="topic-field"><img alt="" src="/assets/media/action-layers.svg" width="18" height="18"><select aria-label="موضوع مقاله" name="topic"><option value="">همهٔ موضوعات</option>';
        foreach (Journal::topics() as $s => $t) $h .= '<option value="' . e($s) . '"' . ($s === $topic ? ' selected' : '') . '>' . e($t['name']) . '</option>';
        $h .= '</select></label><button type="submit">جست‌وجو</button></form></section><section class="mag-feed" id="results"><div class="mag-toolbar"><h2>' . ($q === '' ? 'تازه‌ترین مقالات' : 'نتیجهٔ جست‌وجو') . '</h2>';
        if ($q === '') {
            $latest = Journal::rows($topic ? Journal::whereTopic($topic)[0] : '', $topic ? Journal::whereTopic($topic)[1] : [], 6);
            $h .= '<span class="mag-count" role="status">' . e(Text::faDigits((string)($topic ? Journal::count(...Journal::whereTopic($topic)) : Journal::count('', [])))) . ' مقاله</span></div><div class="mag-list">';
            foreach ($latest as $r) $h .= Journal::card($r);
            $h .= '</div>';
            $rows = $latest; $first = 1; $total = 0;
        } else {
            $rows = $res['rows']; $total = $res['total']; $first = ($page - 1) * Journal::PER_PAGE + 1;
            $h .= '<span class="mag-count" role="status">' . ($total ? e(Text::faDigits((string)$total)) . ' نتیجه برای «' . e($q) . '»' . ($topic ? ' در ' . e(Journal::topicBySlug($topic)['name']) : '') : 'مقاله‌ای با «' . e($q) . '» پیدا نشد.') . '</span></div>';
            if ($rows) { $h .= '<div class="mag-list">'; foreach ($rows as $r) $h .= Journal::card($r); $h .= '</div>' . Journal::pager($page, $res['pages'], fn($n) => $qs($n) . '#results', 'صفحات نتایج'); }
            else $h .= '<div class="mag-empty"><p>عبارت را کوتاه‌تر یا با املای دیگر بنویسید، یا موضوع را روی «همهٔ موضوعات» بگذارید.</p><a class="mag-pill" href="' . Journal::BASE . '">بازگشت به مجله</a></div>';
        }
        $h .= '</section></main>';
        $title = ($q !== '' ? 'جست‌وجوی «' . $q . '»' . ($page > 1 ? '، صفحه ' . Text::faDigits((string)$page) : '') : 'جست‌وجوی مقالات') . ' | مجله آریو | ' . $this->name();
        $desc = $q !== '' ? 'نتیجه جست‌وجوی «' . $q . '» در مقاله‌های مجله آریو.' : 'جست‌وجو در عنوان و متن مقاله‌های مجله آریو با فیلتر موضوع.';
        $url = Seo::abs($q === '' && $topic === '' ? '/blog/search/' : $qs($page));
        $g = Journal::graph('SearchResultsPage', $q !== '' ? 'جست‌وجوی «' . $q . '»' : 'جست‌وجوی مقالات', $url, $desc, $this->crumbs([['آریو', '/'], ['مجله آریو', Journal::BASE], ['جست‌وجوی مقالات', '/blog/search/']]),
            ['isPartOf' => ['@id' => Http::baseUrl() . '/#website'], 'mainEntity' => ['@id' => $url . '#itemlist']], $q !== '' && $rows ? [Journal::itemList($url, $rows, $first, 'نتایج جست‌وجو')] : [], false);
        if ($q === '' || !$rows) { foreach ($g['@graph'] as &$n) if (($n['@type'] ?? '') === 'SearchResultsPage') unset($n['mainEntity']); unset($n); }
        $this->out(['title' => $title, 'description' => $desc, 'canonical' => '/blog/search/', 'robots' => 'noindex,follow', 'jsonld' => [$g]], $h);
    }

    // ───────────── ثبت دیدگاه ─────────────
    public function comment(): void
    {
        $json = str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
        $a = DB::one("SELECT a.id, pl.path_raw FROM {p}articles a JOIN {p}permalinks pl ON pl.target_type = 'article' AND pl.target_id = a.id AND pl.is_canonical = 1 WHERE a.id = ? AND a.status = 'published'", [(int)Http::post('article')]);
        $fail = function (string $msg, int $code) use ($json, $a) {
            if ($json) Http::json(['ok' => false, 'message' => $msg], $code);
            $to = $a ? Text::urlFromPath((string)$a['path_raw']) : Journal::BASE;
            Http::redirect($to . '?comment=error&msg=' . rawurlencode($msg) . '#discussion', 303);
        };
        if (!$a) { http_response_code(404); Http::text('مقاله پیدا نشد.', 'text/plain', 404); }
        if (!Csrf::verifyPublic('comment', Http::post('_t'))) $fail('اعتبار فرم تمام شده است. صفحه را تازه کنید و دوباره بفرستید.', 400);
        $okMsg = 'دیدگاه شما ثبت شد و پس از تأیید مدیر منتشر می‌شود.';
        if (Http::post('website') !== '') { if ($json) Http::json(['ok' => true, 'message' => $okMsg]); Http::redirect(Text::urlFromPath((string)$a['path_raw']) . '?comment=sent#discussion', 303); }
        $bucket = 'cm:' . Http::ipHash(); $win = intdiv(time(), 600) * 600;
        DB::exec('INSERT INTO {p}rate_limits (bucket, window_start, hits) VALUES (?,?,1) ON DUPLICATE KEY UPDATE hits = hits + 1', [$bucket, $win]);
        if ((int)DB::val('SELECT hits FROM {p}rate_limits WHERE bucket = ? AND window_start = ?', [$bucket, $win]) > 4) $fail('تعداد ارسال‌ها از این شبکه زیاد است؛ کمی بعد دوباره تلاش کنید.', 429);
        $body = trim(preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]+/u', ' ', Http::post('comment')) ?? '');
        $name = mb_substr(trim(strip_tags(Http::post('name'))), 0, 80);
        $rating = (int)Http::post('rating'); $rating = $rating >= 1 && $rating <= 5 ? $rating : null;
        if (mb_strlen($body) < 5 || mb_strlen($body) > 2000) $fail('متن دیدگاه را بنویسید (۵ تا ۲۰۰۰ نویسه).', 422);
        if (preg_match('#https?://|www\.#iu', $body)) $fail('ارسال نشانی وب‌سایت در دیدگاه ممکن نیست.', 422);
        $dup = DB::val("SELECT id FROM {p}comments WHERE target_type = 'article' AND target_id = ? AND body = ? AND created_at > ?", [$a['id'], $body, gmdate('Y-m-d H:i:s', time() - 3600)]);
        if (!$dup) DB::insert('comments', ['target_type' => 'article', 'target_id' => (int)$a['id'], 'parent_legacy_id' => 0, 'author_name' => $name, 'body' => $body, 'rating' => $rating, 'status' => 'hold', 'source_date' => null, 'created_at' => DB::now(), 'ip_hash' => Http::ipHash(), 'origin' => 'site']);
        if ($json) Http::json(['ok' => true, 'message' => $okMsg]);
        Http::redirect(Text::urlFromPath((string)$a['path_raw']) . '?comment=sent#discussion', 303);
    }

    // ───────────── صفحهٔ مقاله ─────────────
    public function article(array $a, string $canonicalPath, bool $preview = false): void
    {
        if ($a['status'] !== 'published' && !$preview) App::notFound();
        \Ario\Design::ctx('article', 'article:' . (int)$a['id']);
        $row = Journal::shape($a + ['path_raw' => $canonicalPath]);
        $url = Text::urlFromPath($canonicalPath); $abs = Seo::abs($url);
        $au = $a['author_id'] ? Journal::authorBySlug((string)DB::val('SELECT slug FROM {p}authors WHERE id = ?', [$a['author_id']])) : null;
        $topic = $row['topic'];
        // متن + فهرست مطالب (id پایدار برای h2)
        $body = preg_replace('#<a\b[^>]*href="_wp_link_placeholder"[^>]*>(.*?)</a>#us', '$1', (string)$a['body_html']) ?? (string)$a['body_html'];   // پیوند نیمه‌کارهٔ ویرایشگر وردپرس در منبع
        $body = Links::localize($body); $toc = []; $n = 0;
        $body = preg_replace_callback('#<h2([^>]*)>(.*?)</h2>#us', function ($m) use (&$toc, &$n) {
            $t = trim(Text::plain($m[2])); if ($t === '') return $m[0];
            $attrs = $m[1]; $id = 'part-' . $n++;
            if (preg_match('/\sid="([^"]+)"/', $attrs, $im)) $id = $im[1]; else $attrs .= ' id="' . $id . '"';
            $toc[] = [$id, $t];
            return '<h2' . $attrs . '>' . $m[2] . '</h2>';
        }, $body) ?? $body;
        $rel = Journal::related($a);
        $modIso = Journal::iso($a['modified_source']);
        $pubIso = $row['date_iso'];
        $showMod = $modIso && $pubIso && substr($modIso, 0, 10) !== substr($pubIso, 0, 10);
        $summary = Text::truncate(trim(Text::plain((string)($a['excerpt'] ?: ''))), 260);
        if ($summary === '') $summary = Text::truncate(trim(Text::plain($body)), 260);
        $comments = Journal::comments((int)$a['id']);
        $rated = array_values(array_filter(array_column($comments, 'rating'), fn($x) => $x));

        $trail = [['آریو', '/'], ['مجله آریو', Journal::BASE]];
        if ($topic) $trail[] = [$topic['name'], Journal::topicUrl($topic['slug'])];
        $trail[] = [$a['title'], null];
        $h = '<main class="publication journal-story story-layout">' . $this->crumbHtml($trail) . '<div aria-hidden="true" class="mag-progress"></div><h1 class="ztitle">' . e($a['title']) . '</h1><div class="story-grid"><aside class="story-rail" aria-label="ابزار و پیشنهادهای مقاله">';
        $h .= '<section class="zw"><h2>' . Journal::icon('link') . 'اشتراک مقاله</h2><div class="zshare"><a rel="noopener" target="_blank" href="https://t.me/share/url?url=' . rawurlencode($abs) . '&amp;text=' . rawurlencode($a['title']) . '">تلگرام</a><a rel="noopener" target="_blank" href="https://www.linkedin.com/sharing/share-offsite/?url=' . rawurlencode($abs) . '">لینکدین</a><button data-copy="' . e($abs) . '" type="button">کپی لینک</button></div></section>';
        if ($topic) $h .= '<a class="mag-pill" href="' . e(Journal::topicUrl($topic['slug'])) . '">' . Journal::icon('book', '') . 'همه نوشته‌های این موضوع</a>';
        if (count($toc) > 1) { $h .= '<details class="contents" open><summary>فهرست مطالب</summary><nav class="pub-links" aria-label="فهرست مطالب مقاله">'; foreach ($toc as [$id, $t]) $h .= '<a href="#' . e($id) . '">' . e($t) . '</a>'; $h .= '</nav></details>'; }
        $rail = function (array $r, bool $disc = false): string {
            return '<a class="rail-entry rail-story" href="' . e($r['url'] . ($disc ? '#discussion' : '')) . '">' . ($r['image_url'] ? '<img alt="" class="rail-thumb" decoding="async" height="42" loading="lazy" src="' . e($r['image_url']) . '" width="52">' : '') . '<span class="rail-label">' . e($r['title']) . ($disc ? ' <small>' . e(Text::faDigits((string)$r['ccount'])) . ' دیدگاه</small>' : '') . '</span></a>';
        };
        if ($rel['articles']) { $h .= '<section class="mag-side"><h2>' . Journal::icon('book', '') . 'مقالات مرتبط</h2>'; foreach ($rel['articles'] as $r) $h .= $rail($r); $h .= '</section>'; }
        $dis = array_values(array_filter(Journal::mostDiscussed(5), fn($r) => (int)$r['id'] !== (int)$a['id']));
        if ($dis) { $h .= '<section class="zw"><h2>' . Journal::icon('message') . 'پربحث‌ترین نوشته‌ها</h2>'; foreach ($dis as $r) $h .= $rail($r, true); $h .= '</section>'; }
        $new = array_slice(array_values(array_filter(Journal::rows('', [], 5), fn($r) => (int)$r['id'] !== (int)$a['id'])), 0, 4);
        if ($new) { $h .= '<section class="zw"><h2>' . Journal::icon('document') . 'جدیدترین مقالات</h2>'; foreach ($new as $r) $h .= $rail($r); $h .= '</section>'; }
        if ($rel['products']) {
            $h .= '<section class="mag-side last-products"><h2>' . Journal::icon('grid', '') . 'محصولات مرتبط</h2>';
            foreach ($rel['products'] as $p) $h .= '<a class="rail-entry rail-model" href="' . e($p['url']) . '">' . ($p['image'] ? '<img alt="" class="rail-thumb" decoding="async" height="104" loading="lazy" src="' . e($p['image']) . '" width="180">' : '') . '<span class="rail-label"><span>' . e($p['title']) . '</span>' . ($p['category'] ? '<small>' . e($p['category']) . '</small>' : '') . '</span></a>';
            $h .= '</section>';
        }
        $h .= '<a class="journal-catalog-banner" href="' . e(Journal::pageUrl('catalog-library') ?? '/product/') . '"><img alt="" decoding="async" loading="lazy" width="640" height="360" src="/assets/media/wood-detail.webp"><span><strong>کاتالوگ ماشین‌آلات</strong><small>' . Journal::icon('book', '') . 'مشاهدهٔ کتابخانه کاتالوگ</small></span></a></aside>';

        $h .= '<div class="zcolumn"><div class="pub-intro"><div><p>' . ($topic ? '<a class="mag-kicker" href="' . e(Journal::topicUrl($topic['slug'])) . '" style="color:inherit">' . e($topic['name']) . '</a> · ' : '') . e(Text::faDigits((string)$a['reading_min'])) . ' دقیقه مطالعه</p><div class="mag-byline">';
        $byName = $au ? $au['name'] : $this->name();
        $h .= '<span>' . Journal::icon('message', '') . '<b>نویسنده</b>' . ($au ? '<a href="' . e(Journal::authorUrl($au['slug'])) . '">' . e($au['name']) . '</a>' : e($byName)) . '</span>';
        if ($pubIso) $h .= '<span>' . Journal::icon('document', '') . '<b>انتشار</b> <time datetime="' . e($pubIso) . '">' . e($row['date_fa']) . '</time></span>';
        if ($showMod) $h .= '<span>' . Journal::icon('history', '') . '<b>به‌روزرسانی</b> <time datetime="' . e($modIso) . '">' . e(Journal::jalali($modIso)) . '</time></span>';
        $h .= '</div>';
        if ($summary !== '') $h .= '<section aria-label="خلاصه مقاله" class="story-summary"><strong>خلاصه مقاله</strong><p class="zdeck">' . e($summary) . '</p></section>';
        $h .= '</div>' . ($a['image_url'] ? '<img alt="' . e($a['image_alt'] ?: $a['title']) . '" fetchpriority="high" decoding="async" width="1200" height="675" src="' . e($a['image_url']) . '">' : '') . '</div>';
        $videos = [];
        foreach (json_decode((string)$a['video_urls'], true) ?: [] as $v) if (preg_match('#^https://www\.aparat\.com/video/video/embed/videohash/[A-Za-z0-9]+/vt/frame$#', $v)) { $videos[] = $v; $h .= '<div class="ario-embed"><iframe loading="lazy" allowfullscreen title="' . e($a['title']) . '" src="' . e($v) . '"></iframe></div>'; }
        $h .= '<article class="reader-body">' . $body . '</article></div></div>';

        $h .= '<aside class="mag-notes"><h2>برای کارگاه خود انتخاب می‌کنید؟</h2><p>مشخصات دستگاه‌ها را کنار هم ببینید یا درباره کاربرد مورد نظرتان با آریو صحبت کنید.</p><div class="mag-actions"><a class="mag-pill" href="/product/">' . Journal::icon('grid', '') . 'فهرست دستگاه‌ها</a><a class="mag-pill" href="' . e(Journal::pageUrl('contact') ?? '/') . '">' . Journal::icon('phone', '') . 'مشاوره با آریو</a></div></aside>';
        $h .= '<div class="zauthor">' . Journal::icon('document') . '<div><small>نویسنده مقاله</small><strong>' . ($au ? '<a href="' . e(Journal::authorUrl($au['slug'])) . '">' . e($au['name']) . '</a>' : e($byName)) . '</strong></div></div>';
        $more = [];
        if ($topic) { [$tw, $tp] = Journal::whereTopic($topic['slug']); $more = Journal::rows($tw . ' AND a.id <> ?', array_merge($tp, [(int)$a['id']]), 4); }
        if ($more) { $h .= '<section class="mag-more"><h2>دیگر مقالات مجله</h2><div class="mag-list">'; foreach ($more as $r) $h .= Journal::card($r); $h .= '</div><a class="mag-pill" href="' . Journal::BASE . '">' . Journal::icon('book', '') . 'همه نوشته‌ها</a></section>'; }
        $h .= $this->discussion($a, $comments, $rated);
        $h .= '</main>';

        // اسکیما
        $article = ['@type' => 'BlogPosting', '@id' => $abs . '#article', 'headline' => Text::truncate((string)$a['title'], 110), 'description' => Journal::description((string)($a['seo_description'] ?: $summary)), 'url' => $abs, 'inLanguage' => 'fa-IR',
            'mainEntityOfPage' => ['@id' => $abs . '#webpage'], 'isPartOf' => ['@id' => Seo::abs(Journal::BASE) . '#blog'], 'publisher' => ['@id' => Http::baseUrl() . '/#organization']];
        if ($pubIso) $article['datePublished'] = $pubIso;
        if ($modIso) $article['dateModified'] = $modIso;
        if ($a['image_url']) $article['image'] = [Seo::mediaAbs((string)$a['image_url'])];
        if ($topic) $article['articleSection'] = array_column($row['topics'], 'name');
        $nodes = [];
        if ($au) { $an = Journal::authorNode($au); $article['author'] = ['@type' => $an['@type'], '@id' => $an['@id'], 'name' => $an['name'], 'url' => $an['url']]; $nodes[] = $an; }
        else $article['author'] = ['@type' => 'Organization', '@id' => Http::baseUrl() . '/#organization', 'name' => $this->name()];
        if ($comments) { $article['commentCount'] = count($comments); foreach ($comments as $c) $article['comment'][] = array_filter(['@type' => 'Comment', 'text' => $c['body'], 'author' => ['@type' => 'Person', 'name' => $c['author_name'] ?: 'مهمان'], 'dateCreated' => Journal::iso((string)($c['source_date'] ?: $c['created_at']))]); }
        $nodes[] = $article;
        if ($videos && $a['image_url'] && $pubIso) $nodes[] = ['@type' => 'VideoObject', '@id' => $abs . '#video', 'name' => $a['title'], 'description' => Journal::description((string)($summary ?: $a['title'])), 'thumbnailUrl' => [Seo::mediaAbs((string)$a['image_url'])], 'uploadDate' => $pubIso, 'embedUrl' => $videos[0], 'inLanguage' => 'fa-IR', 'isPartOf' => ['@id' => $abs . '#webpage']];
        $desc = Journal::description((string)($a['seo_description'] ?: $summary));
        $extra = ['mainEntity' => ['@id' => $abs . '#article']];
        if ($a['image_url']) $extra['primaryImageOfPage'] = ['@type' => 'ImageObject', 'url' => Seo::mediaAbs((string)$a['image_url'])];
        $g = Journal::graph('WebPage', $a['title'], $abs, $desc, $this->crumbs(array_map(fn($x) => [$x[0], $x[1] ?? $url], $trail)), $extra, $nodes);
        $thin = mb_strlen(trim(Text::plain($body))) < 40;   // بدنهٔ خالی در منبع: صفحهٔ بی‌محتوا ایندکس نمی‌شود
        $robots = ($a['status'] === 'published' && Http::get('comment') === '' && !$thin && ($a['robots'] ?? '') !== 'noindex' && !$preview) ? 'index,follow' : 'noindex,follow';
        if ($preview) { header('Cache-Control: no-store'); }
        $this->out(['title' => ($a['seo_title'] ?: $a['title']) . ' | ' . $this->name(), 'description' => $desc, 'canonical' => Seo::canon($a['seo_canonical'] ?? null, $url), 'robots' => $robots, 'og_type' => 'article', 'og_image' => $a['image_url'], 'jsonld' => [$g]], $h);
    }

    private function discussion(array $a, array $comments, array $rated): string
    {
        $state = Http::get('comment'); $msg = '';
        if ($state === 'sent') $msg = '<p class="form-note ok" role="status">دیدگاه شما ثبت شد و پس از تأیید مدیر منتشر می‌شود.</p>';
        elseif ($state === 'error') $msg = '<p class="form-note err" role="alert">' . e(mb_substr(Http::get('msg'), 0, 160) ?: 'ثبت دیدگاه انجام نشد.') . '</p>';
        $avg = $rated ? round(array_sum($rated) / count($rated), 1) : null;
        $h = '<section aria-labelledby="discussion-heading" class="zdiscussion" id="discussion"><div class="comment-heading"><span aria-hidden="true">' . Journal::icon('message', '') . '</span><div><h2 id="discussion-heading">نقد و نظرات خوانندگان</h2><p>' . ($comments ? e(Text::faDigits((string)count($comments))) . ' دیدگاه منتشرشده' : 'اولین دیدگاه را درباره این مقاله بنویسید') . '</p></div></div>';
        $h .= '<div class="comment-overview"><div class="comment-score"><b>' . ($avg !== null ? e(Text::faDigits((string)$avg)) : '—') . '</b><small>' . ($rated ? 'میانگین ' . e(Text::faDigits((string)count($rated))) . ' امتیاز' : 'هنوز امتیازی ثبت نشده') . '</small></div><div>';
        if ($comments) {
            $by = []; foreach ($comments as $c) $by[(int)$c['parent_legacy_id']][] = $c;
            $render = function (int $parent) use (&$render, $by): string {
                $o = '<ul class="comment-list">';
                foreach ($by[$parent] ?? [] as $c) {
                    $when = Journal::iso((string)($c['source_date'] ?: $c['created_at']));
                    $o .= '<li class="comment-item"><div class="comment-meta"><b>' . e($c['author_name'] ?: 'مهمان') . '</b>' . ($when ? ' <time datetime="' . e($when) . '">' . e(Journal::jalali($when)) . '</time>' : '')
                        . ($c['rating'] ? ' <span class="comment-rate"><span aria-hidden="true">' . str_repeat('★', (int)$c['rating']) . str_repeat('☆', 5 - (int)$c['rating']) . '</span><span class="visually-hidden">امتیاز ' . e(Text::faDigits((string)$c['rating'])) . ' از ۵</span></span>' : '') . '</div><p>' . nl2br(e($c['body'])) . '</p>';
                    if ($c['legacy_id'] && !empty($by[(int)$c['legacy_id']])) $o .= $render((int)$c['legacy_id']);
                    $o .= '</li>';
                }
                return $o . '</ul>';
            };
            $h .= $render(0);
        } else $h .= '<div class="comment-empty"><p>هنوز دیدگاهی برای این مقاله منتشر نشده است.</p></div>';
        $h .= '</div></div>' . $msg . '<form class="reader-feedback" method="post" action="/blog/comment/" data-comment-form><h3>دیدگاهتان را بنویسید</h3>'
            . '<input type="hidden" name="article" value="' . (int)$a['id'] . '"><input type="hidden" name="_t" value="' . e(Csrf::public('comment')) . '"><input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="hp" aria-hidden="true">'
            . '<label>دیدگاه شما *<textarea minlength="5" maxlength="2000" name="comment" required rows="5"></textarea></label><div class="comment-fields"><label>نام شما (اختیاری)<input autocomplete="given-name" maxlength="80" name="name" type="text"></label>'
            . '<fieldset><legend>امتیاز شما (اختیاری)</legend><div class="rating-choices">';
        for ($i = 1; $i <= 5; $i++) $h .= '<label><input aria-label="' . e(Text::faDigits((string)$i)) . ' از ۵" name="rating" type="radio" value="' . $i . '"><span aria-hidden="true">★</span></label>';
        $h .= '</div></fieldset></div><small>دیدگاه پس از بررسی مدیر منتشر می‌شود؛ ایمیل یا شمارهٔ تماس لازم نیست و ثبت نمی‌شود.</small><button type="submit">ارسال دیدگاه</button><div aria-live="polite" data-comment-status></div></form></section>';
        return $h;
    }
}
