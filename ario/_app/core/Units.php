<?php
declare(strict_types=1);
namespace Ario;

/**
 * تبدیل مقدار متنی مشخصه فنی به عدد + واحد برای فیلتر عددی.
 * مقدار خام هرگز تغییر نمی‌کند؛ اگر الگو قطعی نبود، چیزی حدس زده نمی‌شود (null).
 */
final class Units
{
    /** symbol => [regex, dimension, factor به واحد پایه، برچسب فارسی] */
    public const TABLE = [
        'kW'    => ['/(?:کیلو\s*وات(?:ی)?|\bkw\b)/iu', 'power', 1000.0, 'کیلووات'],
        'hp'    => ['/(?:اسب\s*بخار|\bhp\b)/iu', 'power', 745.699872, 'اسب بخار'],
        'mm'    => ['/(?:میل[یو]\s*متر|\bmm\b)/iu', 'length', 0.001, 'میلی‌متر'],
        'cm'    => ['/(?:سانتی\s*متر|\bcm\b)/iu', 'length', 0.01, 'سانتی‌متر'],
        'kg'    => ['/(?:کیلو\s*گرم|\bkg\b)/iu', 'mass', 1.0, 'کیلوگرم'],
        'rpm'   => ['/(?:دور\s*در\s*دقیقه|\brpm\b)/iu', 'rotation', 1.0, 'دور در دقیقه'],
        'm/min' => ['/متر\s*بر\s*دقیقه/iu', 'speed', 1 / 60, 'متر بر دقیقه'],
        'bar'   => ['/\bbar\b|بار\b/iu', 'pressure', 100000.0, 'بار'],
    ];

    /** @return array{min:float,max:float,unit:string,base_min:float,base_max:float,dimension:string}|null */
    public static function parse(string $raw): ?array
    {
        $s = Text::latinDigits($raw);
        $s = str_replace(["\u{200c}", '٫', '٬', ','], [' ', '.', '', ''], $s);
        if (preg_match('/[×xX*]/u', preg_replace('/[a-z]{2,}/i', '', $s) ?? $s) && preg_match('/\d\s*[×x*]\s*\d/u', $s)) return null; // ابعاد «الف×ب×ج»
        if (preg_match('/(?:طول|عرض|ارتفاع|عمق)\s*:/u', $s)) return null;   // ابعاد برچسب‌دار
        $found = [];
        foreach (self::TABLE as $sym => [$re]) if (preg_match($re, $s)) $found[$sym] = true;
        if (count($found) !== 1) return null;              // بدون واحد یا چند واحد: حدس نمی‌زنیم
        $unit = array_key_first($found);
        [, $dim, $factor] = self::TABLE[$unit];
        $numeric = preg_replace(self::TABLE[$unit][0], ' ', $s) ?? $s;
        if (!preg_match_all('/(?<![\d.])\d+(?:\.\d+)?/', $numeric, $m)) return null;
        $nums = array_map('floatval', $m[0]);
        if (count($nums) > 4) return null;
        $min = min($nums); $max = max($nums);
        return ['min' => $min, 'max' => $max, 'unit' => $unit, 'base_min' => $min * $factor, 'base_max' => $max * $factor, 'dimension' => $dim];
    }
    public static function label(string $unit): string { return self::TABLE[$unit][3] ?? $unit; }
}
