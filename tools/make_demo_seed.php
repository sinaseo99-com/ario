<?php
declare(strict_types=1);
/** ابزار توسعه: seed عمومی محصول 41802 را از CSV می‌سازد (فقط داده عمومی محصول؛ بدون هیچ فیلد شخصی). php tools/make_demo_seed.php path/to/wc.csv */
define('ARIO_ROOT', dirname(__DIR__) . '/ario');
require ARIO_ROOT . '/_app/bootstrap.php';
use Ario\{Importer, Sanitizer};
$rows = Importer::readCsv($argv[1]);
foreach ($rows as $r) if ($r['شناسه'] === '41802') {
    $attrs = [];
    $labels = ['حداکثر ارتفاع برش' => 'ارتفاع برش', 'قدرت موتور' => 'قدرت موتور'];
    for ($i = 1; $i <= 22; $i++) if (trim($r["نام $i صفت"]) !== '') { $n = trim($r["نام $i صفت"]); $attrs[] = ['name' => $n, 'value' => trim($r["مقدار(های) $i صفت"]), 'label' => $labels[$n] ?? null]; }
    $out = [
        'legacy_id' => 41802, 'title' => $r['نام'], 'model' => 'K945S',
        'summary' => 'دورکن با میز کشویی X-Roll برای برش صفحات چوبی. ارتفاع و زاویه تیغه به‌صورت برقی تنظیم می‌شوند.',
        'body_html' => Sanitizer::clean(str_replace('\\n', "\n", $r['توضیحات'])), 'path' => $r['Custom URI'], 'attributes' => $attrs,
        'category' => ['root' => 'ماشین آلات صنایع چوب', 'name' => 'خرید و قیمت دستگاه برش ام دی اف (دورکن چوب)',
            'name_path' => 'ماشین آلات صنایع چوب > خرید و قیمت دستگاه برش ام دی اف (دورکن چوب)', 'display' => 'دورکن چوب', 'public_path' => 'category/woodmain/sliding-table-saw'],
    ];
    file_put_contents(ARIO_ROOT . '/_app/seed/product-41802.json', json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    echo "ok: ", strlen($out['body_html']), " بایت متن، ", count($attrs), " ویژگی\n"; exit;
}
fwrite(STDERR, "رکورد 41802 یافت نشد\n"); exit(1);
