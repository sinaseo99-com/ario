<?php
declare(strict_types=1);
namespace Ario;

/** فیلدهای سفارشی فرم‌ها (افزوده بر فیلدهای ثابت نام/موبایل…): تعریف در پنل، نمایش در فرم عمومی، اعتبارسنجی سمت سرور، ذخیره در extra درخواست. */
final class FormFields
{
    public const FORMS = ['product' => 'استعلام محصول', 'service' => 'خدمات فنی', 'consult' => 'تماس و مشاوره', 'agency' => 'عاملیت فروش'];
    public const TYPES = ['text' => 'متن کوتاه', 'textarea' => 'متن بلند', 'select' => 'فهرست انتخاب', 'tel' => 'شماره تلفن', 'number' => 'عدد', 'checkbox' => 'تیک (بله/خیر)'];

    public static function all(string $form, bool $onlyEnabled = true): array
    {
        try { return DB::all('SELECT * FROM {p}form_fields WHERE form_key = ?' . ($onlyEnabled ? ' AND enabled = 1' : '') . ' ORDER BY position, id', [$form]); } catch (\Throwable) { return []; }
    }
    public static function options(array $f): array { return array_values(array_filter(array_map('trim', preg_split('/\R/u', (string)$f['options']) ?: []), fn($x) => $x !== '')); }

    /** HTML فیلدهای سفارشی؛ نام input = cf_<name> تا با JS فرم‌ها (aria-invalid) سازگار باشد */
    public static function render(string $form): string
    {
        $h = '';
        foreach (self::all($form) as $f) {
            $n = 'cf_' . $f['name']; $req = (int)$f['required'] === 1; $lbl = e($f['label']) . ($req ? '' : ' (اختیاری)');
            $ctl = match ($f['type']) {
                'textarea' => '<textarea name="' . $n . '" rows="3" maxlength="' . (int)$f['max_len'] . '"' . ($req ? ' required' : '') . '></textarea>',
                'select' => '<select name="' . $n . '"' . ($req ? ' required' : '') . '><option value="">انتخاب کنید</option>' . implode('', array_map(fn($o) => '<option>' . e($o) . '</option>', self::options($f))) . '</select>',
                'tel' => '<input name="' . $n . '" type="tel" dir="ltr" inputmode="tel" maxlength="20"' . ($req ? ' required' : '') . '>',
                'number' => '<input name="' . $n . '" type="text" dir="ltr" inputmode="numeric" maxlength="20"' . ($req ? ' required' : '') . '>',
                'checkbox' => '<input name="' . $n . '" type="checkbox" value="1"' . ($req ? ' required' : '') . '>',
                default => '<input name="' . $n . '" type="text" maxlength="' . (int)$f['max_len'] . '"' . ($req ? ' required' : '') . '>',
            };
            $h .= $f['type'] === 'checkbox' ? '<label class="cf cf-check">' . $ctl . ' ' . e($f['label']) . '</label>' : '<label class="cf">' . $lbl . $ctl . '</label>';
        }
        return $h;
    }

    /** @return array{0:list<array{label:string,value:string}>,1:array<string,string>} پاسخ‌های پاک‌شده و خطاها (کلید = نام input) */
    public static function validate(string $form, array $post): array
    {
        $out = []; $err = [];
        foreach (self::all($form) as $f) {
            $n = 'cf_' . $f['name'];
            $v = isset($post[$n]) && is_string($post[$n]) ? trim(preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]+/u', ' ', $post[$n]) ?? '') : '';
            $v = mb_substr($v, 0, (int)$f['max_len']);
            if ($f['type'] === 'checkbox') $v = $v === '1' ? 'بله' : '';
            if ($v === '') { if ((int)$f['required'] === 1) $err[$n] = '«' . $f['label'] . '» الزامی است.'; continue; }
            if ($f['type'] === 'select' && !in_array($v, self::options($f), true)) { $err[$n] = 'گزینهٔ «' . $f['label'] . '» معتبر نیست.'; continue; }
            if ($f['type'] === 'tel' && !preg_match('/^[0-9۰-۹+\- ]{5,20}$/u', $v)) { $err[$n] = 'شمارهٔ «' . $f['label'] . '» معتبر نیست.'; continue; }
            if ($f['type'] === 'number' && !preg_match('/^[0-9۰-۹]{1,15}$/u', $v)) { $err[$n] = '«' . $f['label'] . '» باید عدد باشد.'; continue; }
            $out[] = ['label' => $f['label'], 'value' => Text::latinDigits($v) === $v || $f['type'] !== 'number' ? $v : Text::latinDigits($v)];
        }
        return [$out, $err];
    }
}
