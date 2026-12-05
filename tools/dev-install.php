<?php
/** ابزار توسعه: نصب بدون UI روی یک درخت سایت (برای سایت دوم آزمون انتقال). php tools/dev-install.php /var/www/ario-test2 dbname user pass prefix */
define('ARIO_ROOT', $argv[1]); require ARIO_ROOT . '/_app/bootstrap.php';
$log = Ario\Installer::install(['db_host' => 'localhost', 'db_name' => $argv[2], 'db_user' => $argv[3], 'db_pass' => $argv[4], 'db_prefix' => $argv[5], 'admin_user' => 'admin', 'admin_pass' => 'Adm1n-Secret-77', 'admin_name' => 'مدیر', 'site_name' => 'آریو دوم', 'demo' => true]);
Ario\Installer::ensureHtaccess();
echo implode("\n", $log), "\n";
