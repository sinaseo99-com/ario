#!/usr/bin/env python3
"""ابزار توسعه: <main> صفحه‌های طرح (Refined Plus) را به seed صفحه‌های CMS تبدیل می‌کند؛ مسیر هر کدام از CSV برگه‌ها (Custom URI و Permalink خام) می‌آید.
  python3 tools/convert_pages.py /path/design /path/pages.csv
URL از نام فایل HTML ساخته نمی‌شود؛ فقط از رکورد وردپرس با همان شناسه. فرم‌های نمایشی طرح با توکن فرم واقعی، و کتابخانه کاتالوگ با توکن دیتابیسی جایگزین می‌شود."""
import csv, json, re, sys
from pathlib import Path
from bs4 import BeautifulSoup
D = Path(sys.argv[1]); CSVF = sys.argv[2]
csv.field_size_limit(10**9)
rows = {r["ID"]: r for r in csv.DictReader(open(CSVF, encoding="utf-8-sig", newline=""))}
# فایل طرح → شناسه برگه در وردپرس (از عنوان و شناسه در CSV تطبیق داده شد)
MAP = {"about": "4169", "contact": "651", "service": "4156", "history": "33814", "cookies": "4795", "terms": "5957",
       "catalog-library": "50295", "brochure": "25832", "cart": "8", "checkout": "9", "account": "10", "account-security": "53549",
       "proforma": "50016", "offers": "8534", "exhibition": "28750", "instagram-campaign": "47206",
       "company-card-47033": "47033", "company-card-47085": "47085", "company-card-47093": "47093", "company-card-47099": "47099"}
# صفحه‌ای که در سایت قدیم نشانی مستقل تأییدشده ندارد: مسیر تازه /agency/ (لنگرهای a3/a4 در صفحه «درباره» حفظ می‌شود)
NEW_PAGES = {"agency": {"title": "دریافت عاملیت فروش", "path_raw": "agency", "seo": "دریافت عاملیت فروش | گروه صنعتی آریو"}}
import importlib.util
spec = importlib.util.spec_from_file_location("cd", Path(__file__).parent / "convert_design_lib.py"); lib = importlib.util.module_from_spec(spec); spec.loader.exec_module(lib)

FORM_TOKEN = {"service": "{{form_service}}", "contact": "{{form_consult}}", "agency": "{{form_agency}}"}


def transform(key, html):
    html = lib.norm(html)
    if key in FORM_TOKEN:
        html, n = re.subn(r'<form data-seven-form="">.*?</form>', FORM_TOKEN[key], html, flags=re.S)
        assert n == 1, key
    if key == "catalog-library":
        html, n = re.subn(r'<section class="seven-filters">.*?</dialog>', "{{catalog_library}}", html, flags=re.S)
        assert n == 1, key
    if key == "contact":
        html, n = re.subn(r'(<h2>دفتر و شوروم آریو</h2><p>)[^<]*(</p><dl>).*?(</dl>)', r"\1{{address}}\2{{hours_rows}}\3", html, flags=re.S)
        assert n == 1
        html = html.replace('<p>فروش ماشین‌آلات <a href="tel:{{phone_tel}}">', '<p>فروش ماشین‌آلات <a href="tel:{{phone_tel}}">')
    # کارت‌های شرکتی: نام فایل طرح → مسیر واقعی برگهٔ مربوط (از Custom URI در CSV)
    for k, pid in MAP.items():
        if k.startswith("company-card-") and pid in rows: html = html.replace(k + ".html", "/" + rows[pid]["Custom URI"].strip("/") + "/")
    # پیش‌نمایش نمایشی طرح؛ نباید به کاربر برسد
    html = html.replace("پیش‌نمایش فرم؛ اطلاعات در این نسخه ارسال نمی‌شود.", "")
    return html


out = []
for key, pid in MAP.items():
    f = D / (key + ".html")
    if not f.exists(): print("MISSING", key); continue
    soup = BeautifulSoup(f.read_text(encoding="utf-8"), "lxml")
    main = soup.find("main")
    r = rows.get(pid)
    if not r: print("NO CSV ROW", key, pid); continue
    out.append({"key": key, "legacy_id": pid, "title": r["Title"], "status": r["Status"], "template": "page",
                "path_raw": r["Custom URI"], "permalink_raw": r["Permalink"], "html": transform(key, str(main)),
                "seo_title": (soup.title.string or "").replace(" | آریو", "").strip() if soup.title else r["Title"]})
for key, meta in NEW_PAGES.items():
    soup = BeautifulSoup((D / (key + ".html")).read_text(encoding="utf-8"), "lxml")
    out.append({"key": key, "legacy_id": None, "title": meta["title"], "status": "publish", "template": "page", "path_raw": meta["path_raw"], "permalink_raw": "",
                "html": transform(key, str(soup.find("main"))), "seo_title": meta["seo"]})
bad = [(p["key"], m) for p in out for m in re.findall(r'(?:href|src|action)="([^"]*\.html[^"]*)"', p["html"])]
if bad: print("هشدار: پیوند .html باقی‌مانده:", bad)
Path(__file__).parent.parent.joinpath("ario/_app/seed/pages.json").write_text(json.dumps(out, ensure_ascii=False, indent=1), encoding="utf-8")
for p in out: print(p["key"], "→", repr(p["path_raw"])[:60], p["status"], len(p["html"]))
