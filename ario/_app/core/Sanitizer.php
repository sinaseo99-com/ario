<?php
declare(strict_types=1);
namespace Ario;

/**
 * پاک‌سازی HTML غنی با فهرست سفید. style/class/id/رویدادها حذف می‌شوند؛
 * iframe/script/form حذف می‌شوند (ویدئو از فیلد جدا و فهرست‌سفید میزبان می‌آید).
 */
final class Sanitizer
{
    private const TAGS = [
        'p' => [], 'br' => [], 'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 'ul' => [], 'ol' => [], 'li' => [],
        'h2' => [], 'h3' => [], 'h4' => [], 'blockquote' => [], 'hr' => [], 'span' => [], 'div' => [],
        'a' => ['href', 'title', 'target', 'rel'], 'img' => ['src', 'alt', 'width', 'height', 'loading'],
        'table' => [], 'thead' => [], 'tbody' => [], 'tr' => [], 'th' => ['colspan', 'rowspan'], 'td' => ['colspan', 'rowspan'],
    ];
    private const DROP_WITH_CONTENT = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'noscript', 'template', 'svg', 'math', 'video', 'audio', 'button', 'select', 'textarea'];

    public static function clean(string $html): string
    {
        $html = trim($html);
        if ($html === '') return '';
        $html = preg_replace('/\[\/?[a-z_]+[^\]]*\]/i', '', $html) ?? $html;     // شورت‌کدهای باقی‌مانده وردپرس
        $prev = libxml_use_internal_errors(true);
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="ario-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $root = $doc->getElementById('ario-root');
        if (!$root) return e(Text::plain($html));
        self::walk($root);
        $out = '';
        foreach (iterator_to_array($root->childNodes) as $c) $out .= $doc->saveHTML($c);
        $out = preg_replace("/(?:[ \t\x{00a0}]*\n){2,}/u", "\n\n", $out) ?? $out;   // خطوط خالی پشت‌سرهم → یک خط خالی
        $out = str_replace(["\n\n", "\n"], ['<br><br>', '<br>'], $out);            // خط جدید متن ساده → <br>
        $out = preg_replace('#(?:<br\s*/?>\s*){3,}#i', '<br><br>', $out) ?? $out;
        $out = preg_replace('#^(?:\s*<br\s*/?>)+|(?:<br\s*/?>\s*)+$#i', '', $out) ?? $out;
        $out = preg_replace('#<(p|div|span)>(\s|&nbsp;|\x{00a0})*</\1>#u', '', $out) ?? $out;
        return trim(preg_replace("/(\r?\n){3,}/", "\n\n", $out) ?? $out);
    }

    private static function walk(\DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof \DOMComment) { $node->removeChild($child); continue; }
            if (!$child instanceof \DOMElement) continue;
            $tag = strtolower($child->tagName);
            if (in_array($tag, self::DROP_WITH_CONTENT, true)) { $node->removeChild($child); continue; }
            if (!isset(self::TAGS[$tag])) {          // برچسب ناشناس: محتوا می‌ماند، پوشش حذف می‌شود
                self::walk($child);
                while ($child->firstChild) $node->insertBefore($child->firstChild, $child);
                $node->removeChild($child);
                continue;
            }
            foreach (iterator_to_array($child->attributes) as $attr) {
                $name = strtolower($attr->name);
                if (!in_array($name, self::TAGS[$tag], true)) { $child->removeAttribute($attr->name); continue; }
                if (in_array($name, ['href', 'src'], true) && !self::safeUrl($attr->value, $name === 'src')) $child->removeAttribute($attr->name);
            }
            if ($tag === 'a' && $child->hasAttribute('href')) {
                $child->setAttribute('rel', 'noopener');
                if ($child->getAttribute('target') && $child->getAttribute('target') !== '_blank') $child->removeAttribute('target');
            }
            if ($tag === 'img') { $child->setAttribute('loading', 'lazy'); if (!$child->hasAttribute('alt')) $child->setAttribute('alt', ''); }
            self::walk($child);
        }
    }
    private static function safeUrl(string $u, bool $isImg): bool
    {
        $u = trim(preg_replace('/[\x00-\x20\x{200b}-\x{200f}]+/u', '', $u) ?? '');
        if ($u === '') return false;
        if (preg_match('#^(https?:)?//#i', $u) || str_starts_with($u, '/') || str_starts_with($u, '#')) return true;
        if (!$isImg && preg_match('#^(mailto|tel):#i', $u)) return true;
        return !preg_match('#^[a-z][a-z0-9+.\-]*:#i', $u);   // مسیر نسبی بله، scheme غیرمجاز نه (javascript:, data:)
    }
}
