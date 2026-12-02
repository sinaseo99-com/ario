root = '/home/user/ario-cms/ario/_app/'
def edit(path, fn):
    s = open(root + path, encoding='utf-8').read()
    s2 = fn(s)
    assert s2 != s, path
    open(root + path, 'w', encoding='utf-8').write(s2)

# ── folio: توکن‌های تنظیمات در CTA
edit('core/Landing.php', lambda s: s.replace(
"""        if ($d['cta_label'] && $d['cta_url']) $h .= '<a href="' . e(Tpl::fill(str_replace('{{phone_tel}}', 'tel:' . preg_replace('/[^0-9+]/', '', (string)Settings::get('phone_tel')), $d['cta_url']))) . '">' . e($d['cta_label']) . '</a>';""",
"""        if ($d['cta_label'] && $d['cta_url']) $h .= '<a href="' . Tpl::fill(e($d['cta_url'])) . '">' . Tpl::fill(e($d['cta_label'])) . '</a>';"""))
edit('core/Landing.php', lambda s: s.replace(
"""($c['link_url'] ? '<a href="' . e(Tpl::fill(str_replace('{{phone_tel}}', 'tel:' . preg_replace('/[^0-9+]/', '', (string)Settings::get('phone_tel')), $c['link_url']))) . '">' . e($c['link_label'] ?: $c['link_url']) . '</a>' : '')""",
"""($c['link_url'] ? '<a href="' . Tpl::fill(e($c['link_url'])) . '">' . Tpl::fill(e($c['link_label'] ?: $c['link_url'])) . '</a>' : '')"""))

# ── Seed::landings
edit('core/Seed.php', lambda s: s.replace("""    /**
     * محصول نمونه""", """    /** صفحه‌های ورود صنعت/برند/دسته از seed. idempotent؛ صفحه‌ای که قبلاً هست (و شاید ویرایش شده) بازنویسی نمی‌شود. */
    public static function landings(): int
    {
        $n = 0;
        foreach (json_decode((string)file_get_contents(ARIO_APP . '/seed/landings.json'), true) ?: [] as $key => $L) {
            if (DB::val("SELECT id FROM {p}pages WHERE page_key = ? AND locale = 'fa'", [$key])) continue;
            $ownerType = $L['owner_type'] ?? null; $ownerId = null;
            if ($ownerType === 'brand') $ownerId = DB::val('SELECT id FROM {p}brands WHERE slug = ?', [$L['owner']]);
            if ($ownerType === 'category') $ownerId = DB::val('SELECT id FROM {p}categories WHERE public_path = ?', [$L['owner_path']]);
            if ($ownerType && !$ownerId) continue;                          // مالک هنوز ساخته نشده؛ بعد از import دوباره اجرا می‌شود
            $pid = DB::insert('pages', ['page_key' => $key, 'locale' => 'fa', 'template' => 'landing', 'industry' => $L['industry'] ?? 'wood', 'owner_type' => $ownerType, 'owner_id' => $ownerId ?: null,
                'title' => $L['title'], 'seo_title' => $L['seo_title'] ?? null, 'seo_description' => $L['seo_description'] ?? null, 'status' => 'published', 'updated_at' => DB::now()]);
            foreach ($L['blocks'] as $i => $b) DB::insert('page_blocks', ['page_id' => $pid, 'position' => ($i + 1) * 10, 'block_key' => $b['type'] . '-' . ($i + 1), 'type' => $b['type'], 'label' => Landing::SCHEMA[$b['type']][0], 'enabled' => 1,
                'data' => json_encode($b['data'], JSON_UNESCAPED_UNICODE), 'schema_version' => 1]);
            if (!empty($L['path'])) DB::insert('permalinks', ['path_hash' => Text::pathHash($L['path']), 'path_key' => Text::pathKey($L['path']), 'path_raw' => $L['path'], 'target_type' => 'page', 'target_id' => $pid, 'is_canonical' => 1, 'created_at' => DB::now()]);
            Revisions::snapshot($pid, 'نسخه اولیه از طرح');
            $n++;
        }
        return $n;
    }

    /**
     * محصول نمونه""", 1))

# ── Importer: بعد از import دسته‌ها/برندها دوباره landings
edit('core/Importer.php', lambda s: s.replace("Rich::defaultFaqs(); Search::reindex(); Cache::bump();", "Rich::defaultFaqs(); Seed::landings(); Search::reindex(); Cache::bump();"))
edit('core/Installer.php', lambda s: s.replace("            if ($in['demo']) { $n = Seed::demoProduct();", "            Seed::landings();\n            if ($in['demo']) { $n = Seed::demoProduct(); Seed::landings();"))

# ── مسیرها
edit('controllers/PageController.php', lambda s: s.replace("""        $isPublished = $page['status'] === 'published';""", """        if (($page['template'] ?? 'page') === 'landing') { (new LandingController())->industry($page, $canonicalPath); return; }
        $isPublished = $page['status'] === 'published';"""))
edit('controllers/ListingController.php', lambda s: s.replace("""            $ids = array_column(DB::all('SELECT id FROM {p}brands WHERE id = ? OR parent_id = ?', [$brand['id'], $brand['id']]), 'id');
            $scope =""", """            if ($brand['kind'] === 'brand' && !isset($_GET['__plain'])) { (new LandingController())->brand($brand); return; }   // صفحه اختصاصی برند؛ همان URL فیلتر قدیم
            $ids = array_column(DB::all('SELECT id FROM {p}brands WHERE id = ? OR parent_id = ?', [$brand['id'], $brand['id']]), 'id');
            $scope =""", 1))
edit('controllers/ListingController.php', lambda s: s.replace("""    public function category(array $cat): void
    {""", """    public function category(array $cat): void
    {
        (new LandingController())->category($cat); return;""", 1))
edit('core/App.php', lambda s: s.replace("""        if ($link = null) {}""", "") if False else s.replace("""        $link = DB::one('SELECT target_type""", """        if (preg_match('#^brand/([a-z0-9\\-]+)$#', $key, $bm) && ($br = DB::one("SELECT * FROM {p}brands WHERE slug = ? AND kind = 'brand' AND filter_value IS NULL", [$bm[1]]))) { (new C\\LandingController())->brand($br); return; }
        $link = DB::one('SELECT target_type""", 1))

# ── Links: صفحه‌های ورود شناخته‌شده
edit('core/Links.php', lambda s: s.replace("""            self::$known[Text::pathKey('blog')] = true;""", """            self::$known[Text::pathKey('blog')] = true;""") if False else s.replace("pg.status = 'published'\") as $r) self::$known[$r['path_key']] = true;", "pg.status IN ('published','scheduled')\") as $r) self::$known[$r['path_key']] = true;"))
print('ok')
