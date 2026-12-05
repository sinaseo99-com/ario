<?php
declare(strict_types=1);
namespace Ario\Controllers;

use Ario\{Http, Plp};

final class CompareController
{
    /** جدول مقایسه ۲–۳ محصول (HTML جزئی، فقط محصولات عمومی) */
    public function table(): void
    {
        $ids = array_map('intval', explode(',', Http::get('ids')));
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        echo Plp::compareTable($ids);
    }
}
