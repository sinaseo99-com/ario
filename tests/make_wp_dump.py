#!/usr/bin/env python3
"""سازندهٔ خروجی SQL ساختگی (قالب mysqldump وردپرس/ووکامرس) از CSVهای خصوصی موجود، فقط برای آزمون ابزار مک.
  python3 tests/make_wp_dump.py /tmp/wc.csv /tmp/posts.csv /tmp/pages.csv /tmp/fixture
خروجی: <dir>/wp.sql  و  <dir>/uploads/ (فایل‌های ساختگی)  و  <dir>/truth.json (حقیقت مبنا برای تطبیق).
هیچ داده‌ای از اینجا وارد Git نمی‌شود؛ فقط این اسکریپت."""
import collections, csv, json, os, random, re, struct, sys, urllib.parse, zlib

csv.field_size_limit(10**9)
wc, posts_csv, pages_csv, OUT = sys.argv[1:5]
PFX = "xz_"
NOCP = os.environ.get("ARIO_FX_NOCP") == "1"   # بدون custom_permalink؛ product_base = /%product_cat% (مثل سایت زنده)
random.seed(7)
rd = lambda f: list(csv.DictReader(open(f, encoding="utf-8-sig", newline="")))
W, PO, PG = rd(wc), rd(posts_csv), rd(pages_csv)
os.makedirs(OUT + "/uploads", exist_ok=True)

ESC = {"\0": "\\0", "\n": "\\n", "\r": "\\r", "\\": "\\\\", "'": "\\'", "\x1a": "\\Z"}
def lit(v):
    if v is None: return "NULL"
    if isinstance(v, int): return str(v)
    return "'" + "".join(ESC.get(c, c) for c in str(v)) + "'"

def php(v):
    if v is None: return "N;"
    if isinstance(v, bool): return "b:%d;" % v
    if isinstance(v, int): return "i:%d;" % v
    if isinstance(v, str): return 's:%d:"%s";' % (len(v.encode()), v)
    return "a:%d:{" % len(v) + "".join(php(k) + php(x) for k, x in (v.items() if isinstance(v, dict) else enumerate(v))) + "}"

# ── شناسه‌ساز
terms, tts, rels, postmeta, posts = {}, {}, [], [], []
nterm = [100]; ntt = [5000]
def term(tax, name, parent_tt=0, slug=None):
    key = (tax, name, parent_tt)
    if key in tts: return tts[key]
    nterm[0] += 1; ntt[0] += 1
    s = slug or re.sub(r"[^\w\u0600-\u06ff-]+", "-", name.strip()).strip("-").lower() or "t%d" % nterm[0]
    terms[nterm[0]] = (name, s)
    tts[key] = (ntt[0], nterm[0], tax, parent_tt)
    return tts[key]
def cat_path(tax, path):
    parent = 0; last = None
    for part in [p.strip() for p in path.split(">")]:
        last = term(tax, part, parent); parent = last[0]
    return last

pid = [200000]
def newid(): pid[0] += 1; return pid[0]
def pm(p, k, v): postmeta.append((p, k, v))
truth = {"products": {}, "posts": {}, "pages": {}}

# ── ضمیمه (تصویر) با فایل واقعی روی دیسک؛ ۱۰٪ عمداً ناموجود
def png(path, seed):
    w = h = 16
    raw = b"".join(b"\0" + bytes([(seed * 7 + x * 5 + y * 3) % 256, (seed * 3) % 256, (x * 16) % 256] * 1) * w for y in range(h) for x in [0])  # ساده
    raw = b"".join(b"\0" + bytes([(seed * 7 + x * 5 + y * 3) % 256 for x in range(w) for _ in range(3)]) for y in range(h))
    def ch(t, d): c = struct.pack(">I", len(d)) + t + d; return c + struct.pack(">I", zlib.crc32(t + d) & 0xffffffff)
    data = b"\x89PNG\r\n\x1a\n" + ch(b"IHDR", struct.pack(">IIBBBBB", w, h, 8, 2, 0, 0, 0)) + ch(b"IDAT", zlib.compress(raw)) + ch(b"IEND", b"")
    os.makedirs(os.path.dirname(path), exist_ok=True); open(path, "wb").write(data)

atts = {}
def attach(url, owner):
    m = re.search(r"/wp-content/uploads/(.+)$", urllib.parse.unquote(url))
    if not m: return None
    rel = m.group(1)
    if rel in atts: return atts[rel]
    a = newid()
    atts[rel] = a
    mime = "application/pdf" if rel.lower().endswith(".pdf") else "image/png"
    posts.append((a, 1, "2023-01-01 10:00:00", "", rel.rsplit("/", 1)[-1], "", "inherit", "closed", "", re.sub(r"\W+", "-", rel)[:50], "2023-01-01 10:00:00", owner, url, 0, "attachment", mime))
    pm(a, "_wp_attached_file", rel); pm(a, "_wp_attachment_image_alt", "alt " + rel[-12:])
    if rel.endswith(".pdf") or random.random() > 0.10:
        if rel.endswith(".pdf"): open(OUT + "/uploads/" + rel, "wb").write(b"%PDF-1.4\n%fixture\n") if os.makedirs(os.path.dirname(OUT + "/uploads/" + rel), exist_ok=True) is None else None
        else: png(OUT + "/uploads/" + rel, a)
    return a

STAT = {"1": "publish", "-1": "private", "0": "draft"}
attr_defs = {}   # global attribute label → slug
def attr_slug(label):
    if label not in attr_defs: attr_defs[label] = "a%d" % (len(attr_defs) + 1)
    return attr_defs[label]

derived = 0
votes = {}
for i, r in enumerate(W):
    p = int(r["شناسه"]); status = STAT.get(r["منتشر شده"], "draft")
    desc, short = r["توضیحات"].replace("\\n", "\n"), r["توضیح کوتاه"].replace("\\n", "\n")
    if i % 41 == 5: desc += "\nخط با 'کوتیشن' و \\ بک‌اسلش ; و نیم‌فاصله‌ی فارسی"
    posts.append((p, 1, "2024-01-%02d 10:00:00" % (i % 28 + 1), desc, r["نام"], short, status, "closed", "", urllib.parse.quote(r["Custom URI"].split("/")[-1].lower())[:190] or "p%d" % p, "2024-02-01 10:00:00", 0, "https://ario.co/?post_type=product&p=%d" % p, 0, "product", ""))
    uri = r["Custom URI"]
    if i in (3, 77): derived += 1; uri = ""      # عمداً بدون Custom URI
    if uri: pm(p, "custom_permalink", uri)
    pm(p, "_sku", r["شناسه محصول"])
    imgs = [u.strip() for u in r["تصاویر"].split(",") if u.strip()]
    ids = [attach(u, p) for u in imgs]; ids = [x for x in ids if x]
    if ids: pm(p, "_thumbnail_id", ids[0])
    if len(ids) > 1: pm(p, "_product_image_gallery", ",".join(map(str, ids[1:])))
    ptype = r["نوع"].split(",")[0].strip() or "simple"
    if p == W[10]["شناسه"] and False: pass
    if i == 12: ptype = "variable"
    rels.append((p, term("product_type", ptype)[0]))
    first = True
    for c in [x for x in re.split(r",\s*(?=[^,]*)", r["دسته‌ها"]) if x.strip()]:
        leaf = cat_path("product_cat", c)
        rels.append((p, leaf[0]))
        segs = r["Custom URI"].strip("/").split("/")
        if first and len(segs) >= 3:      # اسلاگ دسته را از پیشوند مسیر محصول استخراج کن (مثل سایت واقعی: woodmain/sliding-table-saw)
            votes.setdefault(leaf[1], collections.Counter())[segs[1]] += 1
            par = next((t for t in tts.values() if t[0] == leaf[3]), None)
            if par: votes.setdefault(par[1], collections.Counter())[segs[0]] += 1
        first = False
    if r["قابل مشاهده در کاتالوگ"] == "hidden": rels.append((p, term("product_visibility", "exclude-from-catalog", 0, "exclude-from-catalog")[0])); rels.append((p, term("product_visibility", "exclude-from-search", 0, "exclude-from-search")[0]))
    pa = {}; pos = 0
    for k in range(1, 23):
        n = r.get("نام %d صفت" % k, "").strip()
        if not n: continue
        v = r.get("مقدار(های) %d صفت" % k, ""); glob = r.get("صفت %d سراسری" % k, "0") == "1"; vis = r.get("نمایان بودن %d صفت" % k, "1")
        if glob:
            slug = "pa_" + attr_slug(n)
            for val in [x.strip() for x in v.split(",")] if "," not in v or n != "برند" else [v]:
                if val: rels.append((p, term(slug, val)[0]))
            if n == "برند": rels.append((p, term("pwb-brand", v)[0]))
            pa[slug] = {"name": slug, "value": "", "position": pos, "is_visible": int(vis == "1"), "is_variation": 0, "is_taxonomy": 1}
        else:
            pa[n] = {"name": n, "value": v.replace(", ", " | "), "position": pos, "is_visible": int(vis == "1"), "is_variation": 0, "is_taxonomy": 0}
        pos += 1
    if pa: pm(p, "_product_attributes", php(pa))
    if i % 10 == 0: pm(p, "_yoast_wpseo_canonical", "https://ario.co/" + urllib.parse.quote(r["Custom URI"] or "x"))
    if i % 7 == 0: pm(p, "_yoast_wpseo_metadesc", "توضیح سئو برای " + r["نام"][:40]); pm(p, "_yoast_wpseo_title", "%%title%% %%sep%%")
    pm(p, "_regular_price", "100"); pm(p, "_edit_lock", "1:2"); pm(p, "_wp_old_slug", "x")
    if i % 13 == 0: rels.append((p, term("product_tag", "برچسب %d" % (i % 5))[0]))
    truth["products"][str(p)] = {"title": r["نام"], "status": r["منتشر شده"], "uri": uri, "cats": sorted(c.strip() for c in re.split(r",\s*", r["دسته‌ها"]) if c.strip()), "images": [urllib.parse.unquote(u) for u in imgs],
                                   "attrs": [(r.get("نام %d صفت" % k, ""), r.get("مقدار(های) %d صفت" % k, "")) for k in range(1, 23) if r.get("نام %d صفت" % k, "").strip()]}
    if i == 12:   # تنوع‌ها
        for vi in range(3):
            v = newid()
            posts.append((v, 1, "2024-01-01 10:00:00", "", "تنوع %d" % vi, "", "publish", "closed", "", "var-%d" % vi, "2024-01-01 10:00:00", p, "", vi, "product_variation", ""))
            pm(v, "_sku", "VAR-%d-%d" % (p, vi)); pm(v, "attribute_color", ["red", "blue", "green"][vi])
            if ids: pm(v, "_thumbnail_id", ids[0])
        truth["variations_of"] = {"parent": p, "n": 3}
for tid, cnt in votes.items():
    terms[tid] = (terms[tid][0], cnt.most_common(1)[0][0])
# محصولات حذف‌شده/auto-draft/پیش‌نویس رمزدار
posts.append((newid(), 1, "2024-01-01 00:00:00", "x", "زباله", "", "trash", "closed", "", "trash-1", "2024-01-01 00:00:00", 0, "", 0, "product", ""))
posts.append((newid(), 1, "2024-01-01 00:00:00", "", "Auto Draft", "", "auto-draft", "closed", "", "", "2024-01-01 00:00:00", 0, "", 0, "post", ""))
for k in range(30): posts.append((newid(), 1, "2024-01-01 00:00:00", "rev", "r", "", "inherit", "closed", "", "r-%d" % k, "2024-01-01 00:00:00", 1, "", 0, "revision", ""))
posts.append((newid(), 1, "2024-01-01 00:00:00", "محتوا", "محصول رمزدار", "", "publish", "closed", "secret", "pw", "2024-01-01 00:00:00", 0, "", 0, "product", ""))

# ── نوشته‌ها
for i, r in enumerate(PO):
    p = int(r["ID"]); st = r["Status"]
    content = r["Content"].replace("\\n", "\n")
    if i == 3: content += '\n<p>پیوند داخلی: <a href="https://ario.co/' + urllib.parse.quote(W[5]["Custom URI"]) + '">محصول</a> و <a href="https://ario.co/wp-content/uploads/2024/05/catalog-test.pdf">PDF</a> و <a href="https://ario.co/not-exist-page/">ناموجود</a></p>'
    if i == 3: attach("https://ario.co/wp-content/uploads/2024/05/catalog-test.pdf", p)
    posts.append((p, 1, "%s 09:00:00" % r["Date"], content, r["Title"], r["Excerpt"], st, r["Comment Status"], "", urllib.parse.quote(r["Custom URI"].strip("/").split("/")[-1] if NOCP else r["Custom URI"])[:190], "%s 09:00:00" % r["Post Modified Date"], 0, "https://ario.co/?p=%d" % p, 0, "post", ""))
    if not NOCP: pm(p, "custom_permalink", r["Custom URI"])
    for u in [x for x in r["Image URL"].split("|") if x][:1]:
        a = attach(u, p)
        if a: pm(p, "_thumbnail_id", a)
    for c in [x for x in r["دسته‌ها"].split("|") if x]:
        rels.append((p, cat_path("category", c)[0]))
    for t_ in [x for x in r["برچسب‌ها"].split("|") if x]: rels.append((p, term("post_tag", t_)[0]))
    truth["posts"][str(p)] = {"title": r["Title"], "status": st, "uri": r["Custom URI"]}
# ── برگه‌ها
for r in PG:
    p = int(r["ID"])
    posts.append((p, 1, "%s 09:00:00" % r["Date"], r["Content"].replace("\\n", "\n"), r["Title"], "", r["Status"], "closed", "", urllib.parse.quote(r["Slug"])[:190], "%s 09:00:00" % r["Post Modified Date"], 0, "https://ario.co/?page_id=%d" % p, 0, "page", ""))
    if r["Custom URI"]: pm(p, "custom_permalink", r["Custom URI"])
    truth["pages"][str(p)] = {"title": r["Title"], "status": r["Status"], "uri": r["Custom URI"]}
posts.append((900001, 1, "2024-01-01 00:00:00", "<p>برگهٔ قدیمی بدون معادل در طرح</p><p><a href=\"https://ario.co/woodmain/\">لینک</a></p>", "برگهٔ قدیمی آزمایشی", "", "publish", "closed", "", "old-page", "2024-01-01 00:00:00", 0, "", 0, "page", ""))
pm(900001, "custom_permalink", "old-page-fixture/")
truth["pages"]["900001"] = {"title": "برگهٔ قدیمی آزمایشی", "status": "publish", "uri": "old-page-fixture/"}

# ── نظرات
comments = []
cid = 1
targets = [p[0] for p in posts if p[14] in ("product", "post")][:40]
for t in targets[:30]:
    comments.append((cid, t, "کاربر %d" % cid, "u%d@example.com" % cid, "2024-03-01 10:00:00", "نظر شمارهٔ %d با 'کوتیشن' و <b>تگ</b>" % cid, "1" if cid % 4 else "0", 0, "review" if cid % 5 == 0 else "comment", 7)
                    ); cid += 1
comments.append((cid, targets[0], "اسپمر", "s@x.y", "2024-03-01 10:00:00", "spam", "spam", 0, "comment", 0)); cid += 1
comments.append((cid, targets[0], "پینگ", "p@x.y", "2024-03-01 10:00:00", "ping", "1", 0, "pingback", 0)); cid += 1
cm_meta = [(i + 1, c[0], "rating", "5") for i, c in enumerate(comments) if c[8] == "review"]

# ── ریدایرکت‌ها
redirs = [(1, "/old-url-1/", "/" + W[2]["Custom URI"], 301, 0, "enabled"), (2, "/old-url-2/", "https://ario.co/blog/", 302, 0, "enabled"), (3, "^/regex/(.*)$", "/x/$1", 301, 1, "enabled"), (4, "/disabled/", "/x/", 301, 0, "disabled")]

# ── نوشتن SQL
def write_insert(f, table, cols, rows, style="mysqldump"):
    if not rows: return
    if style == "mysqldump":
        for i in range(0, len(rows), 40):
            f.write("INSERT INTO `%s%s` VALUES %s;\n" % (PFX, table, ",".join("(" + ",".join(lit(v) for v in r) + ")" for r in rows[i:i + 40])))
    else:   # phpMyAdmin با ستون و خط‌های جدا
        f.write("INSERT INTO `%s%s` (%s) VALUES\n" % (PFX, table, ", ".join("`%s`" % c for c in cols)))
        f.write(",\n".join("(" + ", ".join(lit(v) for v in r) + ")" for r in rows) + ";\n")

def create(f, table, cols):
    f.write("DROP TABLE IF EXISTS `%s%s`;\n/*!40101 SET @saved_cs_client     = @@character_set_client */;\nCREATE TABLE `%s%s` (\n" % (PFX, table, PFX, table))
    f.write(",\n".join("  `%s` %s" % (c, t) for c, t in cols) + ",\n  PRIMARY KEY (`%s`)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;\n\n" % cols[0][0])

with open(OUT + "/wp.sql", "w", encoding="utf-8") as f:
    f.write("-- MySQL dump 10.13  Distrib 8.0.36, for Linux (x86_64)\n--\n-- Host: localhost    Database: fixture\n-- ------------------------------------------------------\n\n/*!40101 SET NAMES utf8mb4 */;\n\n")
    f.write("-- جدول‌های نامرتبط (باید رد شوند)\n")
    create(f, "actionscheduler_logs", [("log_id", "bigint unsigned NOT NULL"), ("message", "text")])
    for i in range(30): f.write("INSERT INTO `%sactionscheduler_logs` VALUES (%d,'%s;\nبا نقطه‌ویرگول سر خط و \\'کوتیشن');\n" % (PFX, i, "x" * 200))
    oc = [("option_id", "bigint unsigned NOT NULL"), ("option_name", "varchar(191)"), ("option_value", "longtext"), ("autoload", "varchar(20)")]
    create(f, "options", oc)
    opts = [(1, "siteurl", "https://ario.co", "yes"), (2, "home", "https://ario.co", "yes"), (3, "permalink_structure", "/%postname%/", "yes"),
            (4, "woocommerce_permalinks", php({"product_base": "/%product_cat%" if NOCP else "product", "category_base": "category", "tag_base": "product-tag"}), "yes"),
            (5, "woocommerce_cart_page_id", "8", "yes"), (6, "woocommerce_checkout_page_id", "9", "yes"), (7, "woocommerce_myaccount_page_id", "10", "yes"), (8, "secret_option", "do-not-copy", "yes")]
    write_insert(f, "options", [c for c, _ in oc], opts)
    pc = [("ID", "bigint unsigned NOT NULL"), ("post_author", "bigint"), ("post_date", "datetime"), ("post_content", "longtext"), ("post_title", "text"), ("post_excerpt", "text"), ("post_status", "varchar(20)"),
          ("comment_status", "varchar(20)"), ("post_password", "varchar(255)"), ("post_name", "varchar(200)"), ("post_modified", "datetime"), ("post_parent", "bigint"), ("guid", "varchar(255)"),
          ("menu_order", "int"), ("post_type", "varchar(20)"), ("post_mime_type", "varchar(100)")]
    create(f, "posts", pc)
    # بخشی از ردیف‌ها با خط‌جدید واقعی داخل رشته (چندخطی)
    ml = [p for p in posts if "\n" in str(p[3])][:3]
    write_insert(f, "posts", [c for c, _ in pc], posts)
    create(f, "postmeta", [("meta_id", "bigint unsigned NOT NULL"), ("post_id", "bigint"), ("meta_key", "varchar(255)"), ("meta_value", "longtext")])
    write_insert(f, "postmeta", ["meta_id", "post_id", "meta_key", "meta_value"], [(i + 1,) + m for i, m in enumerate(postmeta)])
    create(f, "terms", [("term_id", "bigint unsigned NOT NULL"), ("name", "varchar(200)"), ("slug", "varchar(200)"), ("term_group", "bigint")])
    write_insert(f, "terms", [], [(k, v[0], v[1], 0) for k, v in terms.items()])
    create(f, "term_taxonomy", [("term_taxonomy_id", "bigint unsigned NOT NULL"), ("term_id", "bigint"), ("taxonomy", "varchar(32)"), ("description", "longtext"), ("parent", "bigint"), ("count", "bigint")])
    ttrows = [(t[0], t[1], t[2], "", 0, 0) for t in tts.values()]
    # parent باید term_id باشد
    tt2term = {t[0]: t[1] for t in tts.values()}
    ttrows = [(t[0], t[1], t[2], "", tt2term.get(t[3], 0), 1) for t in tts.values()]
    write_insert(f, "term_taxonomy", [], ttrows)
    create(f, "term_relationships", [("object_id", "bigint unsigned NOT NULL"), ("term_taxonomy_id", "bigint"), ("term_order", "int")])
    write_insert(f, "term_relationships", [], [(o, t, 0) for o, t in rels])
    create(f, "comments", [("comment_ID", "bigint unsigned NOT NULL"), ("comment_post_ID", "bigint"), ("comment_author", "tinytext"), ("comment_author_email", "varchar(100)"), ("comment_author_IP", "varchar(100)"),
                           ("comment_date", "datetime"), ("comment_content", "text"), ("comment_approved", "varchar(20)"), ("comment_parent", "bigint"), ("comment_type", "varchar(20)"), ("user_id", "bigint")])
    write_insert(f, "comments", ["comment_ID", "comment_post_ID", "comment_author", "comment_author_email", "comment_author_IP", "comment_date", "comment_content", "comment_approved", "comment_parent", "comment_type", "user_id"],
                 [(c[0], c[1], c[2], c[3], "1.2.3.4", c[4], c[5], c[6], c[7], c[8], 0) for c in comments], style="pma")
    create(f, "commentmeta", [("meta_id", "bigint unsigned NOT NULL"), ("comment_id", "bigint"), ("meta_key", "varchar(255)"), ("meta_value", "longtext")])
    write_insert(f, "commentmeta", [], cm_meta)
    create(f, "users", [("ID", "bigint unsigned NOT NULL"), ("user_login", "varchar(60)"), ("user_pass", "varchar(255)"), ("user_nicename", "varchar(50)"), ("user_email", "varchar(100)"), ("user_url", "varchar(100)"),
                        ("user_registered", "datetime"), ("user_activation_key", "varchar(255)"), ("user_status", "int"), ("display_name", "varchar(250)")])
    write_insert(f, "users", [], [(1, "ariowood", "$P$SECRETHASH", "ariowood", "secret@example.com", "", "2020-01-01 00:00:00", "", 0, "اوستا مرتضوی")])
    create(f, "usermeta", [("umeta_id", "bigint unsigned NOT NULL"), ("user_id", "bigint"), ("meta_key", "varchar(255)"), ("meta_value", "longtext")])
    write_insert(f, "usermeta", [], [(1, 1, "first_name", "اوستا"), (2, 1, "last_name", "مرتضوی"), (3, 1, "session_tokens", "SECRET-TOKEN")])
    create(f, "woocommerce_attribute_taxonomies", [("attribute_id", "bigint unsigned NOT NULL"), ("attribute_name", "varchar(200)"), ("attribute_label", "varchar(200)"), ("attribute_type", "varchar(20)"), ("attribute_orderby", "varchar(20)"), ("attribute_public", "int")])
    write_insert(f, "woocommerce_attribute_taxonomies", [], [(i + 1, s, l, "select", "menu_order", 0) for i, (l, s) in enumerate(attr_defs.items())])
    create(f, "redirection_items", [("id", "int unsigned NOT NULL"), ("url", "mediumtext"), ("match_url", "varchar(2000)"), ("action_data", "mediumtext"), ("action_code", "int"), ("regex", "int"), ("action_type", "varchar(20)"), ("status", "varchar(20)")])
    write_insert(f, "redirection_items", [], [(r[0], r[1], r[1], r[2], r[3], r[4], "url", r[5]) for r in redirs])
    f.write("/*!40000 ALTER TABLE `%scomments` ENABLE KEYS */;\nUNLOCK TABLES;\n-- Dump completed\n" % PFX)

json.dump(truth, open(OUT + "/truth.json", "w"), ensure_ascii=False)
print("SQL: %.1f MB · posts=%d postmeta=%d terms=%d rels=%d atts=%d uploads=%d derived=%d" % (os.path.getsize(OUT + "/wp.sql") / 1e6, len(posts), len(postmeta), len(terms), len(rels), len(atts),
      sum(len(fs) for _, _, fs in os.walk(OUT + "/uploads")), derived))
