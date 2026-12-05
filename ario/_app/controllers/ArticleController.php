<?php
declare(strict_types=1);
namespace Ario\Controllers;

use Ario\{DB, Layout, Links, Seo, Settings, Text, Http};

final class ArticleController
{
    public function show(array $a, string $canonicalPath, bool $preview = false): void
    {
        (new JournalController())->article($a, $canonicalPath, $preview);
    }
}
