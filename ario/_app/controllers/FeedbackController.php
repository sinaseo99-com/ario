<?php
declare(strict_types=1);
namespace Ario\Controllers;

use Ario\{Csrf, DB, Http, Text};

/** دیدگاه/پرسش کاربر: ذخیره با وضعیت pending؛ فقط پس از بازبینی مدیر در صفحه، امتیاز و خلاصه دیدگاه حساب می‌شود. */
final class FeedbackController
{
    public function submit(): void
    {
        $json = str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
        $out = function (bool $ok, string $msg, int $code = 200) use ($json) {
            if ($json) Http::json(['ok' => $ok, 'message' => $msg], $code);
            Http::text($msg, 'text/plain', $code);
        };
        if (!Csrf::verifyPublic('feedback', Http::post('csrf'))) $out(false, 'اعتبار فرم تمام شده است. صفحه را تازه کنید.', 400);
        if (Http::post('website') !== '') $out(true, 'متن شما دریافت شد و پس از بازبینی منتشر می‌شود.');
        $bucket = 'fb:' . Http::ipHash(); $win = intdiv(time(), 600) * 600;
        DB::exec('INSERT INTO {p}rate_limits (bucket, window_start, hits) VALUES (?,?,1) ON DUPLICATE KEY UPDATE hits = hits + 1', [$bucket, $win]);
        if ((int)DB::val('SELECT hits FROM {p}rate_limits WHERE bucket = ? AND window_start = ?', [$bucket, $win]) > 4) $out(false, 'تعداد ارسال‌ها از این شبکه زیاد است؛ کمی بعد دوباره تلاش کنید.', 429);
        $kind = Http::post('kind') === 'question' ? 'question' : 'review';
        $body = trim(preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]+/u', ' ', Http::post('body')) ?? '');
        $name = mb_substr(trim(strip_tags(Http::post('name'))), 0, 120);
        $rating = (int)Http::post('rating'); $rating = ($kind === 'review' && $rating >= 1 && $rating <= 5) ? $rating : null;
        if (mb_strlen($body) < 5 || mb_strlen($body) > 2000) $out(false, 'متن را بنویسید (۵ تا ۲۰۰۰ نویسه).', 422);
        $p = DB::one("SELECT id FROM {p}products WHERE id = ? AND status = 'published' AND deleted_at IS NULL", [(int)Http::post('product')]);
        if (!$p) $out(false, 'این محصول در دسترس نیست.', 422);
        if (DB::val('SELECT id FROM {p}feedback WHERE product_id = ? AND kind = ? AND body = ? AND created_at > ?', [$p['id'], $kind, $body, gmdate('Y-m-d H:i:s', time() - 3600)])) $out(true, 'این متن قبلاً دریافت شده و در انتظار بازبینی است.');
        DB::insert('feedback', ['product_id' => $p['id'], 'kind' => $kind, 'name' => $name, 'body' => $body, 'rating' => $rating, 'status' => 'pending', 'ip_hash' => Http::ipHash(), 'created_at' => DB::now()]);
        $out(true, 'متن شما دریافت شد و پس از بازبینی منتشر می‌شود.');
    }
}
