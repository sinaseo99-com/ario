import re
K945S = "https://ario.co/woodmain/sliding-table-saw/%D8%AF%D8%B3%D8%AA%DA%AF%D8%A7%D9%87-%D8%AF%D9%88%D8%B1%DA%A9%D9%86-felder-k945s/"
FALLBACK = {  # فقط وقتی data-original-href نبود
    "index.html": "/",
    "product.html": K945S,
    "category.html": "https://ario.co/category/woodmain/sliding-table-saw/",
    "brand.html": "https://ario.co/product/?filter_brand=felder",
    "wood.html": "/#wood",
    "metal.html": "/#metal",
}

A_TAG = re.compile(r"<a\b[^>]*>", re.S)


def fix_anchor(m):
    tag = m.group(0)
    orig = re.search(r'\sdata-original-href="([^"]*)"', tag)
    href = re.search(r'\shref="([^"]*)"', tag)
    if orig:
        tag = re.sub(r'\sdata-original-href="[^"]*"', "", tag)
        if href:
            tag = tag.replace(href.group(0), ' href="%s"' % orig.group(1), 1)
    elif href and href.group(1) in FALLBACK:
        tag = tag.replace(href.group(0), ' href="%s"' % FALLBACK[href.group(1)], 1)
    return tag.replace(' class=""', "")


def norm(html):
    html = A_TAG.sub(fix_anchor, html)
    html = re.sub(r'((?:src|href|data-source|poster)=")(media/|editions/)', r"\1/assets/\2", html)
    html = re.sub(r'(srcset=")(media/)', r"\1/assets/\2", html)
    html = html.replace("url(media/", "url(/assets/media/")
    # توکن‌های قابل ویرایش از پنل
    html = html.replace('href="tel:02191009124">تماس با مشاور فلز ←', 'href="tel:{{metal_cta_tel}}">{{metal_cta_label}}')
    html = html.replace("tel:02191009124", "tel:{{phone_tel}}")
    html = html.replace("۰۲۱ ۹۱۰۰ ۹۱۲۴", "{{phone_display}}")
    html = html.replace("تهران، احمدآباد مستوفی، میدان پارسا، شهرک بهسازی، صنایع چوب ایران، سالن 16B", "{{address}}")
    html = re.sub(r"گروه صنعتی آریو \(شرکت آریو چوب\) مفتخر است[^<]*", "{{about}}", html)
    return html


