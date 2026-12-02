<?php
declare(strict_types=1);
namespace Ario;

/** محتوای غنی محصول (بلوک‌ها، اسناد، پرسش‌ها) از seed قابل‌ویرایش؛ هر بخش جدا و با منبع. ویرایش دستی (admin_locked) رونویسی نمی‌شود. */
final class Rich
{
    public static function applyFile(int $productId, string $file, bool $force = false): bool
    {
        $d = json_decode((string)file_get_contents($file), true);
        if (!is_array($d)) return false;
        $p = DB::one('SELECT admin_locked, summary FROM {p}products WHERE id = ?', [$productId]);
        if (!$p || ((int)$p['admin_locked'] === 1 && !$force)) return false;
        DB::tx(function () use ($productId, $d) {
            if (!empty($d['summary'])) DB::update('products', ['summary' => $d['summary'], 'updated_at' => DB::now()], 'id = ?', [$productId]);
            if (!empty($d['h1'])) $d['blocks']['headline'] = ['text' => $d['h1']];
            $order = ['headline', 'factbar', 'keytiles', 'views', 'longcopy', 'options', 'spec_groups', 'config_table', 'fit_guide', 'catalog_notes'];
            DB::exec('DELETE FROM {p}product_blocks WHERE product_id = ?', [$productId]);
            foreach ($d['blocks'] ?? [] as $type => $data) DB::insert('product_blocks', ['product_id' => $productId, 'position' => (int)array_search($type, $order, true) * 10, 'type' => $type, 'enabled' => 1, 'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'schema_version' => 1]);
            DB::exec('DELETE FROM {p}product_documents WHERE product_id = ?', [$productId]);
            foreach ($d['documents'] ?? [] as $i => $x) {
                if (!preg_match('#^https://#', (string)$x['url'])) continue;
                DB::insert('product_documents', ['product_id' => $productId, 'kind' => $x['kind'], 'title' => $x['title'] ?? '', 'url' => $x['url'], 'thumb_url' => $x['thumb_url'] ?? null,
                    'source_name' => $x['source_name'] ?? '', 'source_url' => $x['source_url'] ?? null, 'lang' => $x['lang'] ?? 'fa', 'position' => $i, 'status' => 'published', 'created_at' => DB::now()]);
            }
            DB::exec('DELETE FROM {p}product_faqs WHERE product_id = ?', [$productId]);
            foreach ($d['faqs'] ?? [] as $i => $f) DB::insert('product_faqs', ['product_id' => $productId, 'kind' => 'guide', 'question' => $f['question'], 'answer' => $f['answer'], 'position' => $i, 'status' => 'published', 'created_at' => DB::now()]);
        });
        return true;
    }

    public static function defaultFaqs(): void
    {
        if ((int)DB::val('SELECT COUNT(*) FROM {p}product_faqs WHERE product_id IS NULL') > 0) return;
        $rows = [
            ['استعلام برای کدام محصول ثبت می‌شود؟', 'فرم همین صفحه مربوط به همین محصول است. مشخصات موردنیاز یا تجهیزات همراه را در توضیحات استعلام بنویسید.'],
            ['وضعیت تحویل و خدمات را چطور بررسی کنم؟', 'هنگام استعلام، موجودی، زمان تحویل و خدمات قابل ارائه برای همین محصول را از تیم فروش بخواهید.'],
        ];
        foreach ($rows as $i => [$q, $a]) DB::insert('product_faqs', ['product_id' => null, 'kind' => 'guide', 'question' => $q, 'answer' => $a, 'position' => $i, 'status' => 'published', 'created_at' => DB::now()]);
    }
}
