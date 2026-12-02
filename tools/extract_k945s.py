#!/usr/bin/env python3
"""ابزار توسعه: محتوای غنی صفحه مرجع K945S را از طرح تحویلی به seed قابل‌ویرایش در CMS تبدیل می‌کند.
خروجی: ario/_app/seed/product-41802-rich.json — هر بخش جدا (بلوک)، با منبع. هیچ داده‌ای از خودم اضافه نمی‌شود."""
import json, re, sys
from pathlib import Path
from bs4 import BeautifulSoup
D = Path(sys.argv[1])
soup = BeautifulSoup((D / "product.html").read_text(encoding="utf-8"), "lxml")
main = soup.find("main")
T = lambda n: re.sub(r"\s+", " ", n.get_text(" ", strip=True)) if n else ""
def inner(n): return "".join(str(c) for c in n.children).strip() if n else ""

out = {"legacy_id": 41802, "source": "design-delivery:product.html", "blocks": {}, "documents": [], "faqs": []}
buy = main.select_one(".pdp-buy")
out["h1"] = T(buy.find("h1"))
out["summary"] = T(buy.find("p", class_=False))
out["supply_note"] = T(buy.select_one(".supply-note"))
out["blocks"]["keytiles"] = {"items": [{"label": T(d.find("small")), "value": T(d.find("b"))} for d in buy.select(".keytiles > div")]}
# شاخص‌هایی که مشخصه معادل در رکورد دارند به همان مشخصه متصل می‌شوند (ویرایش مشخصه، نوار را هم عوض می‌کند)
BIND = {"ارتفاع برش تا": "حداکثر ارتفاع برش", "قدرت موتور پایه": "قدرت موتور"}
out["blocks"]["factbar"] = {"items": [dict({"label": T(d.find("small")), "value": T(d.find("b")), "unit": T(d.find("em"))}, **({"attr": BIND[T(d.find("small"))]} if T(d.find("small")) in BIND else {})) for d in main.select(".factbar > div")]}
views = []
for b in main.select(".pdp-views button"):
    st = b.get("style", "")
    o = re.search(r"--origin:([^;]+)", st); z = re.search(r"--zoom:([^;]+)", st)
    if o and z: views.append({"label": T(b), "origin": o.group(1).strip(), "zoom": float(z.group(1))})
out["blocks"]["views"] = {"items": views}
ov = main.select_one("#overview")
out["blocks"]["longcopy"] = {
    "title": T(ov.find("h2")), "lead": T(ov.find("p")),
    "sections": [], }
lc = ov.select_one("#product-long-copy")
cur = None
for el in lc.children:
    if getattr(el, "name", None) == "h3": cur = {"heading": T(el), "paragraphs": []}; out["blocks"]["longcopy"]["sections"].append(cur)
    elif getattr(el, "name", None) == "p" and cur is not None: cur["paragraphs"].append(T(el))
out["blocks"]["options"] = {"title": "گزینه‌های پیکربندی", "items": [{"title": T(a.find("h3")), "text": T(a.find("p"))} for a in ov.select(".pdp-options article")]}
# فقط مقدارهایی که در طرح همان مقدار خام رکورد هستند (بدون توضیح تکمیلی) به مشخصه متصل می‌شوند
SPEC_BIND = {"مکانیزم ریل": "مکانیزم ریل", "قدرت موتور پایه": "قدرت موتور", "برند": "برند"}
sd = main.select_one("#specs")
out["blocks"]["spec_groups"] = {"title": T(sd.find("h2")), "intro": T(sd.find("p")),
    "groups": [{"title": T(g.find("h3")), "items": [dict({"name": T(r.find("dt")), "value": T(r.find("dd"))}, **({"attr": SPEC_BIND[T(r.find("dt"))]} if T(r.find("dt")) in SPEC_BIND else {})) for r in g.select("dl > div")]} for g in sd.select(".spec-data > div") if g.find("dl")]}
tb = sd.select_one(".config-compare table")
out["blocks"]["config_table"] = {"caption": T(tb.find("caption")), "head": [T(th) for th in tb.select("thead th")],
    "rows": [[T(c) for c in tr.find_all(["th", "td"])] for tr in tb.select("tbody tr")]}
fg = sd.select_one(".fit-guide")
out["blocks"]["fit_guide"] = {"sections": [{"heading": T(h), "text": T(h.find_next_sibling("p"))} for h in fg.find_all("h3")]}
cat = main.select_one("#catalogue")
out["blocks"]["catalog_notes"] = {"title": T(cat.find("h2")), "subtitle": T(cat.find("p")), "items": [{"term": T(r.find("dt")), "text": T(r.find("dd"))} for r in cat.select(".catalog-notes > div")]}
# اسناد
vid = main.select_one("#video")
yt = vid.select_one(".media-credit")["href"]
thumb = vid.select_one(".watch img")["src"]
out["documents"].append({"kind": "video", "title": "ویدئوی رسمی فلدر", "url": yt, "thumb_url": thumb, "source_name": "Felder", "source_url": yt, "lang": "en"})
pdf = cat.select_one("#show-pdf")["data-src"]
out["documents"].append({"kind": "pdf", "title": "کاتالوگ کامل فلدر K945S", "url": pdf, "source_name": "Felder", "source_url": pdf, "lang": "en"})
src = ov.select_one("a.source")["href"]
out["documents"].append({"kind": "link", "title": T(ov.select_one("a.source")), "url": src, "source_name": "Felder", "source_url": src, "lang": "en"})
fig = ov.select_one(".media-split figure a")
if fig: out["documents"].append({"kind": "image", "title": "نمای دستگاه در کاتالوگ فلدر", "url": fig["href"], "source_name": "Felder", "source_url": fig["href"], "lang": "en"})
for d in main.select("#qa details:not(.feedback)"):
    out["faqs"].append({"question": T(d.find("summary")), "answer": T(d.find("p"))})
Path(sys.argv[2]).write_text(json.dumps(out, ensure_ascii=False, indent=1), encoding="utf-8")
print({k: (len(v) if hasattr(v, "__len__") else v) for k, v in out.items() if k != "blocks"}, list(out["blocks"]))
