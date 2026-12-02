#!/usr/bin/env python3
"""ابزار توسعه: <main> صفحه‌های شرکتی/خدماتی طرح را به seed صفحه‌های CMS تبدیل می‌کند و مسیر هر کدام را از CSV برگه‌ها (Custom URI و Permalink خام) می‌گیرد.
  python3 tools/convert_pages.py /path/design /path/pages.csv
URL از نام فایل HTML ساخته نمی‌شود؛ فقط از رکورد وردپرس با همان شناسه."""
import csv, json, re, sys
from pathlib import Path
from bs4 import BeautifulSoup
sys.path.insert(0, str(Path(__file__).parent))
D = Path(sys.argv[1]); CSVF = sys.argv[2]
csv.field_size_limit(10**9)
rows = {r["ID"]: r for r in csv.DictReader(open(CSVF, encoding="utf-8-sig", newline=""))}
# فایل طرح → شناسه برگه در وردپرس (از عنوان و شناسه در CSV تطبیق داده شد)
MAP = {"about": "4169", "contact": "651", "service": "4156", "history": "33814", "cookies": "4795", "terms": "5957",
       "catalog-library": "50295", "brochure": "25832", "cart": "8", "checkout": "9", "account": "10", "account-security": "53549",
       "proforma": "50016", "offers": "8534", "exhibition": "28750", "instagram-campaign": "47206",
       "company-card-47033": "47033", "company-card-47085": "47085", "company-card-47093": "47093", "company-card-47099": "47099"}
sys.argv = [sys.argv[0], str(D)]
import importlib.util
spec = importlib.util.spec_from_file_location("cd", Path(__file__).parent / "convert_design_lib.py"); lib = importlib.util.module_from_spec(spec); spec.loader.exec_module(lib)
out = []
for key, pid in MAP.items():
    f = D / (key + ".html")
    if not f.exists(): print("MISSING", key); continue
    soup = BeautifulSoup(f.read_text(encoding="utf-8"), "lxml")
    main = soup.find("main")
    html = lib.norm(str(main))
    html = re.sub(r'href="(index|products|service|contact|about|catalog-library|brochure|history|cart|checkout|account)\.html"', lambda m: 'href="%s"' % lib.FALLBACK.get(m.group(0)[6:-1], "/"), html)
    r = rows.get(pid)
    if not r: print("NO CSV ROW", key, pid); continue
    out.append({"key": key, "legacy_id": pid, "title": r["Title"], "status": r["Status"], "template": "page",
                "path_raw": r["Custom URI"], "permalink_raw": r["Permalink"], "html": html,
                "seo_title": (soup.title.string or "").replace(" | آریو", "").strip() if soup.title else r["Title"]})
Path(__file__).parent.parent.joinpath("ario/_app/seed/pages.json").write_text(json.dumps(out, ensure_ascii=False, indent=1), encoding="utf-8")
for p in out: print(p["key"], "→", repr(p["path_raw"])[:60], p["status"], len(p["html"]))
