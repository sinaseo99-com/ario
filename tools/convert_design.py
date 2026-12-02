#!/usr/bin/env python3
"""
ابزار توسعه (فقط در محیط توسعه اجرا می‌شود، نه روی هاست).
HTML مرجع طراحی را به قالب‌های مشترک و بلوک‌های خانه تبدیل می‌کند.

  python3 -I tools/convert_design.py /path/to/design

خروجی: ario/_app/templates/generated/*.html و ario/_app/seed/home-showcase.json
قواعد:
 - پیوندهای دارای data-original-href به مقصد اصلی بازگردانده می‌شوند (نام فایل HTML هرگز URL عمومی نیست).
 - مسیرهای media/ و editions/ به /assets/ می‌روند.
 - شماره تلفن، نشانی و متن معرفی با توکن جایگزین می‌شوند تا از پنل قابل ویرایش باشند.
"""
import json, re, sys, urllib.parse
from pathlib import Path

DESIGN = Path(sys.argv[1])
ROOT = Path(__file__).resolve().parent.parent / "ario" / "_app"
OUT = ROOT / "templates" / "generated"
SEED = ROOT / "seed"
OUT.mkdir(parents=True, exist_ok=True)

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
    # ورودی‌های صنعت به صفحه‌های ورود اختصاصی می‌روند (نه لنگر خانه)
    html = html.replace('href="#metal"', 'href="/metal/"').replace('href="#wood"', 'href="/wood/"')
    # توکن‌های قابل ویرایش از پنل
    html = html.replace('href="tel:02191009124">تماس با مشاور فلز ←', 'href="tel:{{metal_cta_tel}}">{{metal_cta_label}}')
    html = html.replace("tel:02191009124", "tel:{{phone_tel}}")
    html = html.replace("۰۲۱ ۹۱۰۰ ۹۱۲۴", "{{phone_display}}")
    html = html.replace("تهران، احمدآباد مستوفی، میدان پارسا، شهرک بهسازی، صنایع چوب ایران، سالن 16B", "{{address}}")
    html = re.sub(r"گروه صنعتی آریو \(شرکت آریو چوب\) مفتخر است[^<]*", "{{about}}", html)
    return html


def between(s, start_pat, end_pat, flags=re.S):
    m = re.search(start_pat + r".*?" + end_pat, s, flags)
    return m.group(0) if m else None


def write(name, text):
    (OUT / name).write_text(text, encoding="utf-8")
    print("  %-28s %7d bytes" % (name, len(text.encode())))


idx = (DESIGN / "index.html").read_text(encoding="utf-8")
prod = (DESIGN / "product.html").read_text(encoding="utf-8")

utility = between(idx, r'<div class="utility">', r"</div></div>")
header = between(idx, r"<header>", r"</header>")
footer = between(prod, r"<footer>", r"</footer>")
menu_dlg = between(idx, r'<dialog id="menu">', r"</dialog>")
cred_dlg = between(idx, r'<dialog[^>]*id="credential"[^>]*>', r"</dialog>")
main = between(idx, r"<main>", r"</main>")

# مقایسه هدر خانه و محصول بعد از نرمال‌سازی
ph = norm(between(prod, r"<header>", r"</header>"))
print("هدر خانه == هدر محصول (پس از نرمال‌سازی):", norm(header) == ph)
if norm(header) != ph:
    a, b = norm(header), ph
    i = next((k for k in range(min(len(a), len(b))) if a[k] != b[k]), None)
    print("  اولین تفاوت در:", i, "\n  خانه :", a[i - 60:i + 120], "\n  محصول:", b[i - 60:i + 120])

print("نوشتن قالب‌های مشترک:")
write("utility.html", norm(utility))
write("header.html", norm(header))
write("footer.html", norm(footer))
write("menu_dialog.html", norm(menu_dlg))
write("credential_dialog.html", norm(cred_dlg))
# اسکریپت درون‌خطی منو (filterMenu/openMenu)
inline = re.search(r"<script>(const box=.*?)</script>", idx, re.S)
write("inline_menu.js.html", "<script>%s</script>" % inline.group(1))

# تقسیم main به سکشن‌های سطح بالا
inner = main[len("<main>"):-len("</main>")]
sections = []
pos = 0
for m in re.finditer(r"<section\b[^>]*>", inner):
    sections.append(m.start())
sections.append(len(inner))
blocks = []
for n in range(len(sections) - 1):
    chunk = inner[sections[n]:sections[n + 1]]
    idm = re.match(r'<section(?:[^>]*?\sid="([^"]+)")?', chunk)
    cls = re.match(r'<section[^>]*?class="([^"]+)"', chunk)
    key = (idm.group(1) if idm and idm.group(1) else (cls.group(1).split()[0] if cls else "section%d" % n))
    if key == "stage":
        key = "hero"
    blocks.append((key, chunk))

# بلوک ویترین محصولات: بخش کارت‌ها پویا می‌شود
seed_cards = []
manifest = []
for key, chunk in blocks:
    if key == "products":
        head = chunk[: chunk.index('<div class="products">')]
        arts = re.findall(r'<article class="product".*?</article>', chunk, re.S)
        for a in arts:
            fam = re.search(r'data-family="([^"]+)"', a).group(1)
            pack = re.search(r'<a class="packshot"[^>]*>.*?</a>', a, re.S).group(0)
            href = re.search(r'data-original-href="([^"]+)"', pack) or re.search(r'href="([^"]+)"', pack)
            name = re.search(r'<img alt="([^"]*)"', pack).group(1)
            src = re.search(r'data-source="media/([^"]+)"', pack).group(1)
            logo = re.search(r'<div class="pdata">(<a[^>]*>)?<img alt="([^"]*)"[^>]*src="media/([^"]+)"', a)
            seed_cards.append({
                "path": urllib.parse.unquote(urllib.parse.urlparse(href.group(1)).path).strip("/"),
                "name": name, "family": fam, "image": "media/" + src,
                "brand_alt": logo.group(2) if logo else None,
                "brand_logo": ("media/" + logo.group(3)) if logo else None,
            })
        # طرح: ۴ کارت اول در شبکه، بقیه داخل «مشاهده سایر دستگاه‌ها» (details)
        tpl = norm(head) + '<div class="products">{{cards_first}}</div>{{more}}</section>'
        tpl = re.sub(r"۱۶ دستگاه", "{{count_label}}", tpl)
        write("home_products.html", tpl)
        manifest.append({"key": key, "type": "product_showcase", "file": "home_products.html"})
    else:
        fn = "home_%s.html" % re.sub(r"[^a-z0-9]+", "_", key.lower())
        write(fn, norm(chunk))
        manifest.append({"key": key, "type": "html_static", "file": fn})

SEED.mkdir(parents=True, exist_ok=True)
(SEED / "home-blocks.json").write_text(json.dumps(manifest, ensure_ascii=False, indent=1), encoding="utf-8")
(SEED / "home-showcase.json").write_text(json.dumps(seed_cards, ensure_ascii=False, indent=1), encoding="utf-8")
print("بلوک‌های خانه:", [b["key"] for b in manifest])
print("کارت‌های ویترین طراحی:", len(seed_cards))
