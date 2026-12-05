<?php
declare(strict_types=1);
/** ابزار توسعه: بازسازی بلوک‌های خانه و چهار صفحهٔ ورود از seed (فقط روی نصب آزمون). php tools/dev-reseed.php /var/www/ario-test/sina */
define('ARIO_ROOT', $argv[1]);
require ARIO_ROOT . '/_app/bootstrap.php';
use Ario\{DB, Seed, Cache};
DB::pdo();
foreach (['wood', 'metal', 'brand-felder', 'category-dorkan'] as $k) {
    $id = DB::val("SELECT id FROM {p}pages WHERE page_key = ? AND locale = 'fa'", [$k]);
    if ($id) { DB::exec('DELETE FROM {p}page_blocks WHERE page_id = ?', [$id]); DB::exec("DELETE FROM {p}permalinks WHERE target_type = 'page' AND target_id = ?", [$id]); DB::exec('DELETE FROM {p}page_revisions WHERE page_id = ?', [$id]); DB::exec('DELETE FROM {p}pages WHERE id = ?', [$id]); }
}
foreach (json_decode((string)file_get_contents(ARIO_APP . '/seed/pages.json'), true) as $pg) {
    $id = DB::val("SELECT id FROM {p}pages WHERE page_key = ? AND locale = 'fa'", [$pg['key']]);
    if ($id) DB::exec("DELETE FROM {p}page_blocks WHERE page_id = ? AND block_key = 'content'", [(int)$id]);
}
echo 'pages: ', Seed::pages(), "\n";
Seed::homePage(); echo 'landings: ', Seed::landings(), "\n"; Cache::bump();
