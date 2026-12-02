import re
K945S = "https://ario.co/woodmain/sliding-table-saw/%D8%AF%D8%B3%D8%AA%DA%AF%D8%A7%D9%87-%D8%AF%D9%88%D8%B1%DA%A9%D9%86-felder-k945s/"
FALLBACK = {  # فقط وقتی data-original-href نبود
    "index.html": "/",
    "product.html": K945S,
    "category.html": "https://ario.co/category/woodmain/sliding-table-saw/",
    "brand.html": "https://ario.co/product/?filter_brand=felder",
    "wood.html": "/wood/",
    "metal.html": "/metal/",
    # صفحه‌های محتوایی: مسیر واقعی سایت (Custom URI رکورد وردپرس با همان شناسه)؛ نام فایل HTML هرگز URL عمومی نیست
    "products.html": "/product/",
    "search.html": "/search",
    "agency.html": "/agency/",
    "about.html": "/درباره-گروه-صنعتی-آریو-ماشین/",
    "contact.html": "/ارتباط-با-ما/",
    "service.html": "/تعمیر-سرویس-نگهداری-ماشین-آلات-چوب/",
    "history.html": "/history/",
    "cookies.html": "/سیاست-استفاده-از-فایلهای-کوکی/",
    "terms.html": "/شرایط-و-ضوابط/",
    "catalog-library.html": "/catalog/",
    "brochure.html": "/xcatalog/",
    "cart.html": "/cart/",
    "checkout.html": "/checkout/",
    "account.html": "/my-account/",
    "account-security.html": "/account-security/",
    "proforma.html": "/پیش-فاکتور-سبد-خرید/",
}
_HTML_HREF = re.compile(r'^([a-z0-9-]+\.html)(\?[^#]*)?(#.*)?$')

A_TAG = re.compile(r"<a\b[^>]*>", re.S)


def fix_anchor(m):
    tag = m.group(0)
    orig = re.search(r'\sdata-original-href="([^"]*)"', tag)
    href = re.search(r'\shref="([^"]*)"', tag)
    if orig:
        tag = re.sub(r'\sdata-original-href="[^"]*"', "", tag)
        if href:
            tag = tag.replace(href.group(0), ' href="%s"' % orig.group(1), 1)
    elif href:
        m2 = _HTML_HREF.match(href.group(1))
        if m2 and m2.group(1) in FALLBACK:
            base = FALLBACK[m2.group(1)]
            if m2.group(1) == "products.html" and m2.group(2): base += "?" + m2.group(2)[1:].replace("brand=", "filter_brand=", 1) if m2.group(2).startswith("?brand=") else ""
            tag = tag.replace(href.group(0), ' href="%s"' % (base + (m2.group(3) or "")), 1)
    return tag.replace(' class=""', "")


def norm(html):
    html = A_TAG.sub(fix_anchor, html)
    html = re.sub(r'((?:src|href|data-source|poster)=")(media/|editions/)', r"\1/assets/\2", html)
    html = re.sub(r'(srcset=")(media/)', r"\1/assets/\2", html)
    html = html.replace("url(media/", "url(/assets/media/")
    # اطلاعات تماس: منبع واحد در تنظیمات پنل
    for pat, tok in [(r'https://www\.aparat\.com/ariowood', '{{social_aparat}}'), (r'https://www\.aparat\.com/Ariowood', '{{social_aparat}}'),
                     (r'https://www\.linkedin\.com/company/ario-machine-jam-industrial-group', '{{social_linkedin}}'),
                     (r'https://www\.youtube\.com/channel/UCRNPlmDo4CQ2fvZulJ9f-NA', '{{social_youtube}}'), (r'https://t\.me/ariochoob', '{{social_telegram}}'),
                     (r'https://www\.instagram\.com/ariowood/', '{{social_instagram}}'), (r'https://ario\.co/Tour/', '{{tour_url}}'), (r'https://wa\.me/989129363842', '{{whatsapp_url}}')]:
        html = re.sub('href="' + pat + '"', 'href="' + tok + '"', html)
    html = re.sub(r'href="(?:tel:\+9?8?0?2157486000|tel:\+982157486000)"', 'href="tel:{{phone2_tel}}"', html)
    html = re.sub(r'href="(?:mailto:|http://)marketing@ario\.co"', 'href="mailto:{{email}}"', html)
    html = html.replace("۰۲۱ ۵۷۴۸ ۶۰۰۰", "{{phone2_display}}").replace(">marketing@ario.co<", ">{{email}}<")
    html = html.replace('href="#metal"', 'href="/metal/"').replace('href="#wood"', 'href="/wood/"')
    # توکن‌های قابل ویرایش از پنل
    html = html.replace('href="tel:02191009124">تماس با مشاور فلز ←', 'href="tel:{{metal_cta_tel}}">{{metal_cta_label}}')
    html = html.replace("tel:02191009124", "tel:{{phone_tel}}")
    html = html.replace("۰۲۱ ۹۱۰۰ ۹۱۲۴", "{{phone_display}}")
    html = html.replace("تهران، احمدآباد مستوفی، میدان پارسا، شهرک بهسازی، صنایع چوب ایران، سالن 16B", "{{address}}")
    html = re.sub(r"گروه صنعتی آریو \(شرکت آریو چوب\) مفتخر است[^<]*", "{{about}}", html)
    return html


