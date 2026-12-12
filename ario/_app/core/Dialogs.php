<?php
declare(strict_types=1);
namespace Ario;

/** دیالوگ‌های مشترک: استعلام (برای کارت، فهرست و PDP) — یک قطعه، یک JS (assets/inquiry.js). */
final class Dialogs
{
    public static function inquiry(): string
    {
        $btn = e((string)Settings::get('inquiry_button'));
        return '<dialog id="inquiry-dialog" aria-labelledby="inq-title" class="choice-dialog"><form id="lead-form" method="post" action="/inquiry" novalidate>'
            . '<header><h2 id="inq-title">' . $btn . '</h2><button class="icon-dismiss" type="button" data-close aria-label="بستن" title="بستن">' . Plp::icon('close') . '</button></header>'
            . '<p class="inq-context" data-context></p>'
            . '<input type="hidden" name="product" value=""><input type="hidden" name="csrf" value="' . e(Csrf::public('inquiry')) . '"><input type="hidden" name="key" value="">'
            . '<div class="hp" aria-hidden="true"><label>وب‌سایت<input name="website" tabindex="-1" autocomplete="off"></label></div>'
            . '<label>نام و نام خانوادگی<input autocomplete="name" name="name" required maxlength="120"></label>'
            . '<label>موبایل<input autocomplete="tel" dir="ltr" inputmode="tel" name="mobile" pattern="[0۰٠][9۹٩][0-9۰-۹٠-٩]{9}" placeholder="09xxxxxxxxx" required type="tel"></label>'
            . '<label>نسخه یا پیکربندی موردنیاز (اختیاری)<textarea name="config" rows="2" maxlength="500" placeholder="مثلاً طول میز، توان موتور، گزینه‌های سفارشی"></textarea></label>'
            . FormFields::render('product')
            . '<p class="hint">کارشناسان فروش آریو پس از ثبت درخواست با شما تماس می‌گیرند.</p>'
            . '<button class="action" type="submit">ثبت درخواست</button><output aria-live="polite"></output></form></dialog>';
    }
}
