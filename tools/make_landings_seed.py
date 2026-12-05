#!/usr/bin/env python3
"""ابزار توسعه: بلوک‌های seed صفحه‌های ورود را از متن‌های تحویلی طراحی (wood/metal/brand/category) می‌سازد.
متن‌ها عیناً از طرح‌اند؛ هیچ مدل/مشخصه/ادعای فلز ساخته نمی‌شود."""
import json, re, sys
from pathlib import Path
from bs4 import BeautifulSoup
D = Path(sys.argv[1]); OUT = Path(sys.argv[2])
# نام فایل طرح → نشانی واقعی پروژه (نام فایل‌های HTML هرگز URL عمومی نیست)
URLMAP = {"category.html": "/category/woodmain/sliding-table-saw/", "jointer-planers.html": "/category/woodmain/jointer-planer-combo/", "sanders.html": "/category/woodmain/sanding-machines/",
          "spindle-shapers.html": "/category/woodmain/spindle-shaper/", "bandsaws.html": "/category/woodmain/vertical-bandsaw/", "combination-machines.html": "/category/woodmain/5-combination-woodworking-machine/",
          "wood.html": "/wood/", "metal.html": "/metal/", "brand.html": "/product/?filter_brand=felder", "products.html": "/product/", "catalog-library.html": "/catalog/", "proforma.html": "/پیش-فاکتور-سبد-خرید/",
          "contact.html": "/ارتباط-با-ما/", "service.html": "/تعمیر-سرویس-نگهداری-ماشین-آلات-چوب/", "about.html": "/درباره-گروه-صنعتی-آریو-ماشین/", "agency.html": "/agency/"}
def U(h):
    h = h or ""
    if h.startswith("http"): return h
    if "family=%D9%84%D8%A8%D9%87" in h: return "/category/woodmain/edgebanding-machine/"
    return URLMAP.get(h.split("?")[0].split("#")[0], "")
GL = lambda img: (re.search(r"action-([a-z]+)\.svg", (img.get("src") if img else "") or "") or [None, "grid"])[1]
def tiles(sec, title=None):
    items = []
    for a in sec.select(".atlas-tiles > a"):
        u = U(a.get("href"))
        if not u: continue
        items.append({"kicker": T(a.find("small")), "title": T(a.find("strong")), "text": T(a.find("p")), "url": u, "glyph": GL(a.select_one("i img"))})
    return {"title": title or T(sec.find("h2")), "items": items}
def paths(sec):
    items = []
    for a in sec.select(".industry-paths article"):
        l = a.find("a"); items.append({"glyph": GL(a.find("img")), "title": T(a.find("h3")), "text": T(a.find("p")), "label": T(l), "url": U(l.get("href")) if l else ""})
    return {"title": T(sec.find("h2")), "items": items}
T = lambda n: re.sub(r"\s+", " ", n.get_text(" ", strip=True)) if n else ""

def guide(sec):
    body = sec.select_one(".guide-body")
    paras = [T(p) for p in body.find_all("p", recursive=False) if "guide-peek" not in (p.get("class") or [])]
    peek = T(body.select_one(".guide-peek"))
    more = body.select_one(".guide-more"); secs = []; cur = None
    for el in more.children:
        if getattr(el, "name", None) == "h3": cur = {"heading": T(el), "text": ""}; secs.append(cur)
        elif getattr(el, "name", None) == "p" and cur is not None:
            t = T(el)
            if el.find("a"): continue          # پیوند به منبع خارجی (سایت سازنده) در این بلوک نمی‌آید
            cur["text"] = (cur["text"] + " " + t).strip()
    return {"title": T(sec.find("h2")), "paragraphs": "\n".join(paras), "peek": peek, "sections": [s for s in secs if s["text"]]}

def faq(sec, links=True):
    d = {"title": T(sec.find("h2")), "items": [{"q": T(x.find("summary")), "a": T(x.find("p"))} for x in sec.find_all("details")], "links": []}
    return d

def block(t, data, anchor="", jump=""):
    return {"type": t, "data": dict(data, anchor=anchor, jump=jump)}

def soup(f): return BeautifulSoup((D / f).read_text(encoding="utf-8"), "lxml").find("main")
out = {}

# ── صنعت چوب
m = soup("wood.html"); folio = m.select_one(".folio")
routes = [{"title": T(a.find("b")), "url": a["href"], "image": "assets/" + a.find("img")["src"]} for a in m.select(".routes a")]
g = guide(m.select_one(".guide-reader")); fq = faq(m.select_one(".industry-faq"))
fq["links"] = [{"label": "تعمیر و نگهداری ماشین‌آلات", "url": "/تعمیر-سرویس-نگهداری-ماشین-آلات-چوب/"}, {"label": "تماس با آریو", "url": "/ارتباط-با-ما/"}]
out["wood"] = {"title": "صنعت چوب", "seo_title": "ماشین‌آلات صنعت چوب", "seo_description": T(folio.find("p")), "industry": "wood", "path": "wood", "blocks": [
    block("folio", {"variant": "wood", "kicker": T(folio.find("span")), "title": T(folio.find("h1")), "text": T(folio.find("p")), "cta_label": "مرور دورکن‌های چوب", "cta_url": "/category/woodmain/sliding-table-saw/", "image": "assets/media/wood-detail.webp", "image_alt": "دورکن چوب فلدر"}),
    block("jumps", {}),
    block("families", {"title": "خانواده‌های محصول", "limit": 12}, "families", "خانواده‌های دستگاه"),
    block("routes", {"title": "دسته‌های اصلی صنعت چوب", "items": routes}, "routes", "مسیرهای انتخاب"),
    block("products", {"title": "دستگاه‌های صنعت چوب", "more_label": "مشاهده همه محصولات", "more_url": "/product/", "source": "showcase", "industry": "wood", "limit": 8}, "machines", "ویترین دستگاه‌ها"),
    block("branddir", {"title": "برندهای صنعت چوب"}, "industry-brands", "برندها"),
    block("paths", paths(m.find(id="process")), "process", "انتخاب بر اساس کار"),
    block("guide", g, "guide", "راهنمای انتخاب"),
    block("paths", paths(m.find(id="supply")), "supply", "پیگیری و خدمات"),
    block("consult", {"title": "مشاوره انتخاب دستگاه چوب", "intro": "کاربرد، جنس قطعه و ظرفیت موردنیاز کارگاه را بنویسید تا کارشناس فروش آریو با شما تماس بگیرد.", "industry": "wood"}, "consult", "مشاوره"),
    block("faq", fq, "faq", "سؤالات متداول")]}

# ── صنعت فلز
m = soup("metal.html"); folio = m.select_one(".folio"); ms = m.select_one(".metalstory"); rd = m.select_one(".reading")
g = guide(m.select_one(".guide-reader")); fq = faq(m.select_one(".industry-faq"))
fq["links"] = [{"label": "تعمیر و نگهداری ماشین‌آلات", "url": "/تعمیر-سرویس-نگهداری-ماشین-آلات-چوب/"}, {"label": "تماس با آریو", "url": "/ارتباط-با-ما/"}]
out["metal"] = {"title": "صنعت فلز", "seo_title": "ماشین‌آلات صنعت فلز", "seo_description": T(folio.find("p")), "industry": "metal", "path": "metal", "blocks": [
    block("folio", {"variant": "steel", "kicker": T(folio.find("span")), "title": T(folio.find("h1")), "text": T(folio.find("p")), "cta_label": "{{metal_cta_label}}", "cta_url": "tel:{{metal_cta_tel}}", "image": "assets/media/metal-detail.webp", "image_alt": "ماشین‌کاری لیزری ترامپف"}),
    block("jumps", {}),
    block("metalstory", {"kicker": T(ms.find("span")), "title": T(ms.find("h2")), "text": T(ms.find("p")), "image": "assets/media/dd4edc24273b.webp", "image_alt": "بنر ماشین‌آلات فلز ترامپف"}, "story", "ماشین‌کاری ورق"),
    block("reading", {"columns": [{"title": "مشاوره فنی", "text": T(rd.find_all("div", recursive=False)[0].find("p")), "link_label": "{{metal_cta_label}}", "link_url": "tel:{{metal_cta_tel}}"},
                                  {"title": "بازدید و کاتالوگ", "text": "برای دیدن تجهیزات آریو کاتالوگ دیجیتال را باز کنید یا از شوروم مجازی بازدید کنید.", "link_label": "کاتالوگ دیجیتال آریو ←", "link_url": "/catalog/"}]}, "contact", "تماس و کاتالوگ"),
    block("consult", {"title": "درخواست مشاوره صنعت فلز", "intro": "جنس و ضخامت ورق، بزرگ‌ترین ابعاد قطعه و تیراژ را بنویسید. درخواست شما با برچسب «فلز» برای کارشناس ثبت می‌شود.", "industry": "metal", "note_label": "جنس و ضخامت ورق، ابعاد قطعه، تیراژ و توضیح نیاز"}, "consult", "فرم مشاوره"),
    block("paths", paths(m.find(id="process")), "process", "انتخاب بر اساس کار"),
    block("guide", g, "guide", "راهنمای مشاوره"),
    block("paths", paths(m.find(id="supply")), "supply", "پیگیری و خدمات"),
    block("faq", fq, "faq", "سؤالات متداول")]}

# ── برند فلدر
m = soup("brand.html"); folio = m.select_one(".folio")
g = guide(m.select_one("#catalog-section-2")); fq = faq(m.select_one(".shop-faq"))
out["brand-felder"] = {"title": "محصولات فلدر", "seo_title": "محصولات فلدر Felder", "seo_description": T(folio.find("p")), "owner_type": "brand", "owner": "felder", "blocks": [
    block("folio", {"variant": "brand", "kicker": T(folio.find("span")), "title": "فلدر", "title_latin": "Felder", "text": T(folio.find("p")), "image": "assets/media/92521b7ea799.webp", "image_alt": "دورکن فلدر", "brandmark": "assets/media/4ae2d7413bc3.webp"}),
    block("jumps", {}),
    block("plp", {"title": "محصولات فلدر"}, "machines", "دستگاه‌های فلدر"),
    block("famrail", {"title": "خانواده‌های محصولات فلدر"}, "families", "خانواده‌ها"),
    block("guide", g, "guide", "راهنمای انتخاب"),
    block("quicktable", {"title": "نگاه سریع به سه مدل"}, "quick", "جدول سه‌مدلی"),
    block("documents", {"title": "منبع رسمی و مدارک", "items": [{"kind": "link", "title": "سایت رسمی Felder Group", "url": "https://www.felder-group.com/en-us", "source": "Felder Group"}]}, "docs", "منبع رسمی"),
    block("faq", fq, "faq", "سؤالات متداول"),
    block("tiles", tiles(m.select("section.catalog-panel")[-1]), "related", "مسیرهای مرتبط")]}

# ── دسته دورکن
m = soup("category.html"); folio = m.select_one(".folio")
g = guide(m.select_one("#catalog-section-3")); fq = faq(m.select_one("#catalog-section-2"))
out["category-dorkan"] = {"title": "دورکن چوب", "seo_title": "دورکن چوب", "seo_description": T(folio.find("p")), "owner_type": "category", "owner_path": "category/woodmain/sliding-table-saw", "blocks": [
    block("folio", {"variant": "wood", "kicker": T(folio.find("span")), "title": T(folio.find("h1")), "text": T(folio.find("p")), "cta_label": "مشاهده دستگاه‌ها", "cta_url": "#machines", "image": "assets/media/wood-detail.webp", "image_alt": "دورکن چوب"}),
    block("jumps", {}),
    block("subcategories", {"title": "زیردسته‌ها"}),
    block("plp", {"title": "دورکن‌های چوب"}, "machines", "دستگاه‌های دورکن"),
    block("guide", g, "guide", "راهنمای انتخاب"),
    block("quicktable", {"title": "نگاه سریع به سه مدل"}, "quick", "جدول سه‌مدلی"),
    block("faq", fq, "faq", "سؤالات متداول"),
    block("branddir", {"title": "برندهای این دسته"}, "brands", "برندها"),
    block("tiles", tiles(m.select("section.catalog-panel")[-1]), "related", "مسیرهای مرتبط")]}
OUT.write_text(json.dumps(out, ensure_ascii=False, indent=1), encoding="utf-8")
print({k: len(v["blocks"]) for k, v in out.items()})
