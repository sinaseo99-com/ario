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

import importlib.util
_spec = importlib.util.spec_from_file_location("cdlib", Path(__file__).parent / "convert_design_lib.py"); _lib = importlib.util.module_from_spec(_spec); _spec.loader.exec_module(_lib)
norm = _lib.norm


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
footer = between(idx, r"<footer>", r"</footer>")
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

# منوی اصلی، نوار بالا و ستون‌های فوتر → داده قابل ویرایش در پنل (seed/menu-items.json)؛ در قالب‌ها فقط توکن می‌ماند
from bs4 import BeautifulSoup
_items = []
def _add(menu, section, sub, kind, title, url, image="", badge=""):
    _items.append({"menu": menu, "section": section, "subgroup": sub, "kind": kind, "title": title, "url": url, "image": image, "badge": badge, "position": (len(_items) + 1) * 10})
def _text(t): return re.sub(r"\s+", " ", t.get_text(" ", strip=True))
hn, ut, ft = norm(header), norm(utility), norm(footer)
hs = BeautifulSoup(hn, "lxml")
for d in hs.find("nav").find_all("details", recursive=False):
    sec = _text(d.find("summary"))
    for g in d.select(".mega > .nav-group"):
        for a in g.find_all("a"): _add("header", sec, _text(g.find("h3")), "link", _text(a), a["href"])
    f = d.select_one(".mega > a.nav-feature")
    if f: _add("header", sec, "", "feature", _text(f), f["href"], image=(f.find("img") or {}).get("src", ""))
header_t = re.sub(r'(<nav aria-label="ناوبری اصلی">).*?(</nav>)', r"\1{{nav_main}}\2", hn, flags=re.S)
for a in BeautifulSoup(ut, "lxml").find_all("a"): _add("utility", "", "", "link", _text(a), a["href"])
utility_t = '<div class="utility"><div>{{nav_utility}}</div></div>'
fs = BeautifulSoup(ft, "lxml")
cols = [c for c in fs.select(".footgrid > div") if "footer-social" not in (c.get("class") or [])]
for c in cols:
    for a in c.find_all("a"): _add("footer", _text(c.find("h3")), "", "link", _text(a), a["href"])
a0 = ft.index('<div class="footgrid">') + len('<div class="footgrid">'); a1 = ft.index('<div class="footer-social">')
footer_t = ft[:a0] + "{{footer_cols}}" + ft[a1:]
(SEED).mkdir(parents=True, exist_ok=True)
(SEED / "menu-items.json").write_text(json.dumps(_items, ensure_ascii=False, indent=1), encoding="utf-8")
print("آیتم‌های منو:", len(_items), "| ستون‌های فوتر:", len(cols))

print("نوشتن قالب‌های مشترک:")
write("utility.html", utility_t)
write("header.html", header_t)
write("footer.html", footer_t)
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
    seen_keys = globals().setdefault("_seen_keys", {})
    seen_keys[key] = seen_keys.get(key, 0) + 1
    if seen_keys[key] > 1:
        key = "%s-%d" % (key, seen_keys[key])       # کلید یکتا برای بخش‌های هم‌کلاس (مثلا چند پنل پرسش‌وپاسخ)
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
