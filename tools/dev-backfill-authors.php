<?php
declare(strict_types=1);
/** ابزار توسعه (در ZIP نیست): نویسنده و تاریخ ویرایش را از CSV منبع روی نصب آزمون بازمی‌نویسد. php tools/dev-backfill-authors.php /var/www/ario-test/sina /tmp/posts.csv */
define('ARIO_ROOT', $argv[1]);
require ARIO_ROOT . '/_app/bootstrap.php';
use Ario\{DB, Journal, Cache, Search};
DB::pdo();
$fh = fopen($argv[2], 'r'); $hdr = fgetcsv($fh, 0, ',', '"', ''); if (str_starts_with($hdr[0], "\xEF\xBB\xBF")) $hdr[0] = substr($hdr[0], 3);
$n = 0;
while (($r = fgetcsv($fh, 0, ',', '"', '')) !== false) {
    $r = array_combine($hdr, array_pad($r, count($hdr), ''));
    $n += DB::exec('UPDATE {p}articles SET author_wp_id = ?, modified_source = ? WHERE legacy_id = ?', [(int)$r['Author ID'] ?: null, trim($r['Post Modified Date']) ?: null, (int)$r['ID']]);
}
Journal::syncAll(); Search::reindex(); Cache::bump();
echo "updated $n rows\n";
