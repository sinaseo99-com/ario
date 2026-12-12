<?php
declare(strict_types=1);
namespace Ario\Controllers;

use Ario\{Auth, Cache, Catalog, DB, Http, Text};

/** پنل: مدیریت دیدگاه و پرسش محصول (تأیید، رد، پاسخ) و دیدگاه مقالات، با نمایش اثر عمومی. */
final class AdminReviews extends AdminController
{
    public function route(): void
    {
        $this->need('comments');
        if (Http::method() === 'POST') { $this->save(); return; }
        $st = in_array(Http::get('st'), ['pending', 'published', 'rejected'], true) ? Http::get('st') : '';
        $kind = in_array(Http::get('kind'), ['review', 'question'], true) ? Http::get('kind') : '';
        $pid = (int)Http::get('product');
        $w = '1=1'; $par = [];
        if ($st !== '') { $w .= ' AND f.status = ?'; $par[] = $st; }
        if ($kind !== '') { $w .= ' AND f.kind = ?'; $par[] = $kind; }
        if ($pid > 0) { $w .= ' AND f.product_id = ?'; $par[] = $pid; }
        $cnt = ['pending' => 0, 'published' => 0, 'rejected' => 0];
        foreach (DB::all('SELECT status, COUNT(*) n FROM {p}feedback GROUP BY status') as $r) $cnt[$r['status']] = (int)$r['n'];
        $h = '<nav class="tabs" aria-label="وضعیت">';
        foreach ([['' , 'همه'], ['pending', 'در انتظار (' . Text::faDigits((string)$cnt['pending']) . ')'], ['published', 'منتشر (' . Text::faDigits((string)$cnt['published']) . ')'], ['rejected', 'ردشده (' . Text::faDigits((string)$cnt['rejected']) . ')']] as [$k, $l])
            $h .= '<a href="/admin/feedback?st=' . $k . ($kind ? '&kind=' . $kind : '') . ($pid ? '&product=' . $pid : '') . '"' . ($st === $k ? ' aria-current="page"' : '') . '>' . e($l) . '</a>';
        $h .= '</nav><form class="filters" method="get"><input type="hidden" name="st" value="' . e($st) . '"><select name="kind" aria-label="نوع"><option value="">دیدگاه و پرسش</option><option value="review"' . ($kind === 'review' ? ' selected' : '') . '>فقط دیدگاه</option><option value="question"' . ($kind === 'question' ? ' selected' : '') . '>فقط پرسش</option></select>'
            . '<input name="product" type="number" min="1" placeholder="شناسهٔ محصول" value="' . ($pid ?: '') . '" aria-label="شناسهٔ محصول"><button>فیلتر</button></form>';
        $rows = DB::all("SELECT f.*, p.title FROM {p}feedback f JOIN {p}products p ON p.id = f.product_id WHERE $w ORDER BY (f.status = 'pending') DESC, f.id DESC LIMIT 100", $par);
        $h .= '<table><thead><tr><th>محصول و اثر عمومی</th><th>متن</th><th>اقدام</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $s = DB::one("SELECT COUNT(*) n, AVG(rating) avg FROM {p}feedback WHERE product_id = ? AND kind = 'review' AND status = 'published' AND rating IS NOT NULL", [(int)$r['product_id']]);
            $pc = (int)DB::val("SELECT COUNT(*) FROM {p}feedback WHERE product_id = ? AND kind = 'review' AND status = 'published'", [(int)$r['product_id']]);
            $url = Catalog::productUrl((int)$r['product_id']);
            $h .= '<tr><td><a href="/admin/products/' . (int)$r['product_id'] . '">' . e($r['title']) . '</a>' . ($url ? ' · <a target="_blank" rel="noopener" href="' . e($url) . '">صفحهٔ عمومی ↗</a>' : '') . '<br><small>اکنون عمومی: ' . Text::faDigits((string)$pc) . ' دیدگاه' . ((int)$s['n'] ? ' · میانگین امتیاز ' . Text::faDigits((string)round((float)$s['avg'], 1)) : '') . '</small></td>'
                . '<td>' . ($r['kind'] === 'review' ? 'دیدگاه' : 'پرسش') . ($r['rating'] ? ' · امتیاز ' . (int)$r['rating'] : '') . '<br>' . e($r['name'] ? $r['name'] . ': ' : '') . e($r['body']) . '<br><small dir="ltr">' . e($r['created_at']) . '</small></td>'
                . '<td><form method="post">' . $this->tok() . '<input type="hidden" name="id" value="' . (int)$r['id'] . '"><textarea name="answer" rows="2" placeholder="پاسخ مدیر (نمایش عمومی)">' . e((string)$r['answer']) . '</textarea>'
                . '<div class="tbar"><span class="chip">' . ['pending' => 'در انتظار', 'published' => 'منتشر', 'rejected' => 'رد'][$r['status']] . '</span><button class="btn" name="act" value="published">تأیید و انتشار</button><button class="btn ghost" name="act" value="rejected">رد</button><button class="btn ghost" name="act" value="pending">بازگشت به انتظار</button></div></form></td></tr>';
        }
        $h .= '</tbody></table>' . ($rows ? '' : '<p>موردی با این فیلتر نیست. فقط موارد «منتشر» در صفحهٔ محصول و شمارش/میانگین امتیاز می‌آیند.</p>');
        $h .= $this->articleComments();
        $this->page('دیدگاه و پرسش‌ها', $h);
    }

    private function articleComments(): string
    {
        $ac = DB::all("SELECT c.*, a.title FROM {p}comments c JOIN {p}articles a ON a.id = c.target_id WHERE c.target_type = 'article' AND c.origin = 'site' ORDER BY (c.status = 'hold') DESC, c.id DESC LIMIT 100");
        $t = '<h2>دیدگاه مقاله‌های مجله</h2><table><thead><tr><th>مقاله</th><th>دیدگاه</th><th>وضعیت و اقدام</th></tr></thead><tbody>';
        foreach ($ac as $r) {
            $t .= '<tr><td>' . e($r['title']) . '</td><td>' . e($r['author_name'] ? $r['author_name'] . ': ' : '') . e($r['body']) . ($r['rating'] ? ' · امتیاز ' . (int)$r['rating'] : '') . '</td><td><form method="post">' . $this->tok() . '<input type="hidden" name="kind" value="article"><input type="hidden" name="id" value="' . (int)$r['id'] . '"><select name="act" aria-label="وضعیت">';
            foreach (['hold' => 'در انتظار بازبینی', 'approved' => 'منتشر', 'rejected' => 'رد'] as $k => $l) $t .= '<option value="' . $k . '"' . ($r['status'] === $k ? ' selected' : '') . '>' . $l . '</option>';
            $t .= '</select> <button class="ghost">ثبت</button></form></td></tr>';
        }
        return $t . '</tbody></table>' . ($ac ? '' : '<p>دیدگاهی برای مقاله‌ها ثبت نشده است.</p>');
    }

    private function save(): void
    {
        $this->csrf(); $id = (int)Http::post('id'); $act = Http::post('act');
        if (Http::post('kind') === 'article') {
            if (in_array($act, ['approved', 'rejected', 'hold'], true)) DB::update('comments', ['status' => $act], "id = ? AND target_type = 'article'", [$id]);
            Auth::audit('comment.' . $act, 'comment', (string)$id); Cache::bump(); $this->flash('ذخیره شد.'); Http::redirect('/admin/feedback');
        }
        if (in_array($act, ['published', 'rejected', 'pending'], true) && DB::val('SELECT id FROM {p}feedback WHERE id = ?', [$id])) {
            $ans = trim(Http::post('answer'));
            DB::update('feedback', ['status' => $act, 'answer' => $ans !== '' ? mb_substr($ans, 0, 3000) : null, 'answered_at' => $ans !== '' ? DB::now() : null], 'id = ?', [$id]);
            Auth::audit('feedback.' . $act, 'feedback', (string)$id); Cache::bump();
            $this->flash($act === 'published' ? 'منتشر شد؛ در صفحهٔ محصول و میانگین امتیاز اعمال شد.' : ($act === 'rejected' ? 'رد شد؛ از صفحهٔ عمومی و میانگین حذف شد.' : 'به انتظار بازگشت؛ از صفحهٔ عمومی خارج شد.'));
        }
        Http::redirect('/admin/feedback' . (Http::get('st') !== '' ? '?st=' . rawurlencode(Http::get('st')) : ''));
    }
}
