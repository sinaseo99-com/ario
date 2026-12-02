<?php
declare(strict_types=1);
/** ابزار توسعه: ورود سریع داده به نصب آزمون بدون UI (همان کلاس‌های پنل). php tools/dev-import.php /var/www/ario-test products.csv [posts.csv] [pages.csv] */
define('ARIO_ROOT', $argv[1]);
require ARIO_ROOT . '/_app/bootstrap.php';
use Ario\{DB, Importer, ArticleImporter, Registry};
DB::pdo();
$loop = function (string $source, string $file, callable $chunk) {
    $run = Importer::startRun($source, $file, 'real', null);
    do { $r = $chunk($run, $file); } while (!$r['done']);
    echo $source, ' → ', DB::val('SELECT summary FROM {p}import_runs WHERE id = ?', [$run]), "\n";
};
$loop('wc_products', $argv[2], fn($run, $f) => (new Importer())->runChunk($run, $f, 100));
if (!empty($argv[3])) $loop('wp_posts_content', $argv[3], fn($run, $f) => (new ArticleImporter())->runChunk($run, $f, 100));
if (!empty($argv[4])) { echo json_encode(Registry::importWpCsv($argv[4], 'wp_page')), "\n"; }
if (!empty($argv[3])) { echo json_encode(Registry::importWpCsv($argv[3], 'wp_post')), "\n"; }
