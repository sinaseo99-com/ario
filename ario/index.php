<?php
/** نقطه ورود وب. تنها فایل PHP عمومی (به‌جز install/). */
declare(strict_types=1);
define('ARIO_ROOT', __DIR__);
require ARIO_ROOT . '/_app/bootstrap.php';
\Ario\App::run();
