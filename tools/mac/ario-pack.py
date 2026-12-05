#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
ario-pack — تبدیل خروجی SQL وردپرس/ووکامرس به «بستهٔ خصوصی مهاجرت» آریو (روی مک؛ فقط Python 3 و کتابخانهٔ استاندارد).

  python3 ario-pack.py "/Users/sinaabbasi/Downloads/arioco_ario-co.sql"

  - فایل SQL فقط خوانده می‌شود (هرگز تغییر نمی‌کند و جایی آپلود نمی‌شود)؛ جریانی پردازش می‌شود، پس ۶۰۰ مگابایت هم حافظهٔ زیادی نمی‌خواهد.
  - فقط جدول‌های لازم خوانده می‌شود؛ رمز عبور و ایمیل کاربران، سشن‌ها، لاگ‌ها و ... هرگز وارد بسته نمی‌شود.
  - خروجی: <پوشهٔ خروجی>/ario-migration-<زمان>.zip  +  گزارش متنی. متن SQL یا اطلاعات کاربران چاپ نمی‌شود.
"""
import argparse, collections, datetime, gzip, hashlib, html, json, os, re, shutil, sqlite3, sys, time, urllib.parse, zipfile

TOOL_VERSION = "1.1.0"
FORMAT = "ario-migration/1"

# ───────────────────────── خواندن SQL
Q = re.compile(rb"'")


def open_sql(path):
    return gzip.open(path, "rb") if path.endswith(".gz") else open(path, "rb")


def parity_odd(line):
    """آیا تعداد کوتیشن‌های «باز» در این خط فرد است (با نادیده‌گرفتن \\' و \\\\ )؟"""
    t = line.replace(b"\\\\", b"").replace(b"\\'", b"")
    return t.count(b"'") % 2 == 1


def prescan(path, progress):
    """نام جدول‌ها و CREATE TABLE (ستون‌ها) را می‌خواند. @return (tables:list, columns:{table:[cols]}, kind:str)"""
    tables, cols = [], {}
    kind = "unknown"
    cur, depth = None, False
    size = os.path.getsize(path)
    done = 0
    with open_sql(path) as f:
        for i, line in enumerate(f):
            done += len(line)
            if i == 0 or kind == "unknown":
                if line.startswith(b"-- MySQL dump") or line.startswith(b"-- MariaDB dump"):
                    kind = "mysqldump"
                elif line.startswith(b"-- phpMyAdmin SQL Dump"):
                    kind = "phpMyAdmin"
            if cur is not None:
                s = line.strip()
                m = re.match(rb"`([^`]+)`\s", s)
                if m:
                    cols[cur].append(m.group(1).decode())
                elif s.startswith(b")") or s.startswith(b"PRIMARY") or s.startswith(b"KEY") or s.startswith(b"UNIQUE") or s.startswith(b"FULLTEXT") or s.startswith(b"CONSTRAINT"):
                    cur = None
                continue
            if line.startswith(b"CREATE TABLE"):
                m = re.match(rb"CREATE TABLE (?:IF NOT EXISTS )?`([^`]+)`", line)
                if m:
                    cur = m.group(1).decode()
                    tables.append(cur)
                    cols[cur] = []
            if i % 200000 == 0:
                progress("pre", done, size)
    return tables, cols, kind


ROLES = ["posts", "postmeta", "terms", "term_taxonomy", "term_relationships", "termmeta", "options", "comments", "commentmeta", "users", "usermeta",
         "woocommerce_attribute_taxonomies", "redirection_items", "rank_math_redirections"]


def detect_prefix(tables, forced=None):
    names = set(tables)
    cands = []
    for t in tables:
        if t.endswith("posts") and not t.endswith("_term_posts"):
            p = t[: -len("posts")]
            if all((p + r) in names for r in ("options", "postmeta", "terms", "term_taxonomy", "term_relationships")):
                cands.append(p)
    if forced:
        return forced, cands
    if not cands:
        return None, cands
    if "wp_" in cands:
        return "wp_", cands
    return sorted(cands, key=lambda p: len(p))[0], cands


# نسخهٔ کارا: رشته با بک‌اسلش/کوتیشن دوتایی را به‌صورت حلقهٔ بازشده می‌خواند
VALUE = re.compile(r"'([^'\\]*(?:(?:\\.|'')[^'\\]*)*)'|(NULL)|(-?\d+(?:\.\d+)?(?:[eE][-+]?\d+)?)|(0x[0-9A-Fa-f]+)|_binary\s+'([^'\\]*(?:(?:\\.|'')[^'\\]*)*)'", re.S)
ESC = {"0": "\0", "b": "\b", "n": "\n", "r": "\r", "t": "\t", "Z": "\x1a", "'": "'", '"': '"', "\\": "\\"}
UNESC = re.compile(r"\\(.)|''", re.S)


def unescape(s):
    if "\\" not in s and "''" not in s:
        return s
    return UNESC.sub(lambda m: "'" if m.group(0) == "''" else ESC.get(m.group(1), "\\" + m.group(1) if m.group(1) in "%_" else m.group(1)), s)


def parse_values(text, ncols, fail):
    """متن VALUES (...),(...) ← ردیف‌ها (لیست مقدارها). مقدارها بدون تفسیر نوع: رشته یا None یا عدد-رشته."""
    vals = []
    for m in VALUE.finditer(text):
        if m.group(1) is not None:
            vals.append(unescape(m.group(1)))
        elif m.group(2) is not None:
            vals.append(None)
        elif m.group(3) is not None:
            vals.append(m.group(3))
        elif m.group(4) is not None:
            vals.append(m.group(4))
        else:
            vals.append(unescape(m.group(5)))
    if ncols <= 0 or len(vals) % ncols:
        fail("تعداد مقدارها (%d) با تعداد ستون‌ها (%d) هم‌خوان نیست" % (len(vals), ncols))
        return []
    return [vals[i: i + ncols] for i in range(0, len(vals), ncols)]


def statements(path, wanted, progress):
    """(table, text) برای هر INSERT جدول‌های خواسته. اگر جدول خواسته نباشد، فقط عبور می‌کند."""
    size = os.path.getsize(path)
    done = 0
    inq = False
    buf = None
    want_cur = False
    table = None
    last = 0
    with open_sql(path) as f:
        for line in f:
            done += len(line)
            if buf is None:
                if not line.startswith(b"INSERT INTO") and not line.startswith(b"REPLACE INTO"):
                    continue
                m = re.match(rb"(?:INSERT|REPLACE) INTO\s+`?([^`\s(]+)`?", line)
                table = m.group(1).decode() if m else ""
                want_cur = table in wanted
                buf = [line] if want_cur else None
                inq = parity_odd(line)
                if not inq and line.rstrip().endswith(b";"):
                    if want_cur:
                        yield table, b"".join(buf)
                    buf = None
                elif not want_cur:
                    buf = False  # فقط ادامه را مصرف کن
            else:
                if buf is not False:
                    buf.append(line)
                if parity_odd(line):
                    inq = not inq
                if not inq and line.rstrip().endswith(b";"):
                    if buf is not False:
                        yield table, b"".join(buf)
                    buf = None
            if done - last > 8_000_000:
                last = done
                progress("read", done, size)
    progress("read", size, size)


# ───────────────────────── unserialize (PHP)
class PhpErr(Exception):
    pass


def php_unserialize(b):
    if isinstance(b, str):
        b = b.encode("utf-8", "surrogatepass")
    pos = [0]

    def readto(ch):
        i = b.index(ch, pos[0])
        s = b[pos[0]: i]
        pos[0] = i + 1
        return s

    def val():
        t = b[pos[0]: pos[0] + 1]
        pos[0] += 2  # t:
        if t == b"N":
            return None
        if t == b"b":
            return readto(b";") == b"1"
        if t == b"i":
            return int(readto(b";"))
        if t == b"d":
            return float(readto(b";"))
        if t == b"s":
            n = int(readto(b":"))
            pos[0] += 1  # "
            s = b[pos[0]: pos[0] + n].decode("utf-8", "replace")
            pos[0] += n + 2  # ";
            return s
        if t == b"a":
            n = int(readto(b":"))
            pos[0] += 1  # {
            d = collections.OrderedDict()
            for _ in range(n):
                k = val()
                d[k] = val()
            pos[0] += 1  # }
            return d
        if t == b"O":
            readto(b":")
            ln = int(readto(b":"))
            pos[0] += ln + 3
            n = int(readto(b":"))
            pos[0] += 1
            d = collections.OrderedDict()
            for _ in range(n):
                k = val()
                d[k] = val()
            pos[0] += 1
            return d
        raise PhpErr("نوع " + repr(t))

    try:
        return val()
    except (ValueError, IndexError, PhpErr):
        return None


# ───────────────────────── مرحلهٔ ۱: ورود به SQLite موقت
META_KEEP = {
    "_sku", "_thumbnail_id", "_product_image_gallery", "_product_attributes", "custom_permalink", "_wp_attached_file", "_wp_attachment_image_alt",
    "_yoast_wpseo_metadesc", "_yoast_wpseo_title", "_yoast_wpseo_canonical", "rank_math_description", "rank_math_title", "rank_math_canonical_url",
    "_virtual", "_downloadable", "_visibility", "_wc_average_rating", "_regular_price", "_price", "_menu_order",
}
META_KEEP_PREFIX = ("attribute_",)
META_NOISE = ("_edit_", "_oembed", "_elementor", "_wpb_", "_et_", "_wp_old", "_wp_page_template", "_pingme", "_encloseme", "_vc_", "_transient", "_wc_", "_wp_attachment_metadata",
              "_yoast", "rank_math", "_wp_desired", "_last_editor", "_total_sales", "_stock", "_manage", "_backorders", "_sold", "_tax", "_weight", "_length", "_width", "_height",
              "_sale_", "_upsell", "_crosssell", "_purchase", "_download", "_product_version", "_crosssell", "total_sales", "slide_template", "_thumbnail", "_wp_trash")
OPT_KEEP = {"siteurl", "home", "blogname", "permalink_structure", "category_base", "tag_base", "woocommerce_permalinks", "active_plugins", "woocommerce_shop_page_id",
            "woocommerce_cart_page_id", "woocommerce_checkout_page_id", "woocommerce_myaccount_page_id", "wpseo-premium-redirects-base", "custom_permalinks_table", "db_version", "WPLANG"}
POST_TYPES = {"product", "product_variation", "post", "page", "attachment"}


class Stage:
    def __init__(self, path):
        if os.path.exists(path):
            os.remove(path)
        self.db = sqlite3.connect(path)
        self.db.executescript(
            """
            PRAGMA journal_mode=OFF; PRAGMA synchronous=OFF;
            CREATE TABLE posts(ID INTEGER PRIMARY KEY, author INT, date TEXT, content TEXT, title TEXT, excerpt TEXT, status TEXT, comment_status TEXT, password TEXT, name TEXT, modified TEXT, parent INT, guid TEXT, menu_order INT, type TEXT, mime TEXT);
            CREATE TABLE postmeta(post_id INT, k TEXT, v TEXT);
            CREATE TABLE terms(term_id INTEGER PRIMARY KEY, name TEXT, slug TEXT);
            CREATE TABLE tt(tt_id INTEGER PRIMARY KEY, term_id INT, taxonomy TEXT, parent INT, count INT);
            CREATE TABLE tr(object_id INT, tt_id INT, term_order INT);
            CREATE TABLE options(k TEXT PRIMARY KEY, v TEXT);
            CREATE TABLE comments(id INTEGER PRIMARY KEY, post_id INT, author TEXT, date TEXT, content TEXT, approved TEXT, parent INT, type TEXT);
            CREATE TABLE commentmeta(comment_id INT, k TEXT, v TEXT);
            CREATE TABLE users(id INTEGER PRIMARY KEY, display_name TEXT);
            CREATE TABLE usermeta(user_id INT, k TEXT, v TEXT);
            CREATE TABLE attr_tax(name TEXT, label TEXT);
            CREATE TABLE redir(source TEXT, frm TEXT, to_ TEXT, code INT, regex INT, status TEXT);
            """
        )

    def many(self, sql, rows):
        self.db.executemany(sql, rows)


def ingest(path, prefix, cols, progress, failures, tallies):
    st = Stage(os.path.join(os.path.dirname(path_out_work), "stage.sqlite"))
    role_of = {prefix + r: r for r in ROLES}
    meta_counter = collections.Counter()
    meta_for_type = collections.Counter()
    counts = collections.Counter()
    # توجه: رشتهٔ ورودی نام جدول‌هاست؛ ستون‌ها از CREATE TABLE
    def fail(msg):
        failures.append(msg)

    rows_read = collections.Counter()
    for table, text in statements(path, set(role_of), progress):
        role = role_of[table]
        s = text.decode("utf-8", "replace")
        i = s.index("VALUES") + 6 if "VALUES" in s[:4000] else None
        if i is None:
            failures.append("INSERT بدون VALUES در " + table)
            continue
        head = s[:i]
        m = re.search(r"\(([^)]*)\)\s*VALUES$", head.strip().replace("\n", " "), re.I)
        cn = [c.strip().strip("`") for c in m.group(1).split(",")] if m else cols.get(table, [])
        rows = parse_values(s[i:], len(cn), lambda msg: failures.append(table + ": " + msg))
        rows_read[role] += len(rows)
        ix = {c: n for n, c in enumerate(cn)}
        g = lambda r, c: r[ix[c]] if c in ix else None
        if role == "posts":
            out = []
            for r in rows:
                t, stt = g(r, "post_type"), g(r, "post_status")
                if t not in POST_TYPES or stt in ("auto-draft", "trash") or (stt == "inherit" and t != "attachment"):
                    tallies["posts_skipped"][(t, stt)] += 1
                    continue
                keep_c = t != "attachment"
                out.append((int(g(r, "ID")), int(g(r, "post_author") or 0), g(r, "post_date"), g(r, "post_content") if keep_c else "", g(r, "post_title"), g(r, "post_excerpt") if keep_c else "", stt,
                            g(r, "comment_status"), g(r, "post_password"), g(r, "post_name"), g(r, "post_modified"), int(g(r, "post_parent") or 0), g(r, "guid"), int(g(r, "menu_order") or 0), t, g(r, "post_mime_type")))
            st.many("INSERT OR REPLACE INTO posts VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)", out)
        elif role == "postmeta":
            out = []
            for r in rows:
                k = g(r, "meta_key") or ""
                if k in META_KEEP or k.startswith(META_KEEP_PREFIX):
                    out.append((int(g(r, "post_id")), k, g(r, "meta_value")))
                else:
                    meta_counter[k] += 1
            st.many("INSERT INTO postmeta VALUES (?,?,?)", out)
        elif role == "terms":
            st.many("INSERT OR REPLACE INTO terms VALUES (?,?,?)", [(int(g(r, "term_id")), g(r, "name"), g(r, "slug")) for r in rows])
        elif role == "term_taxonomy":
            st.many("INSERT OR REPLACE INTO tt VALUES (?,?,?,?,?)", [(int(g(r, "term_taxonomy_id")), int(g(r, "term_id")), g(r, "taxonomy"), int(g(r, "parent") or 0), int(g(r, "count") or 0)) for r in rows])
        elif role == "term_relationships":
            st.many("INSERT INTO tr VALUES (?,?,?)", [(int(g(r, "object_id")), int(g(r, "term_taxonomy_id")), int(g(r, "term_order") or 0)) for r in rows])
        elif role == "options":
            st.many("INSERT OR REPLACE INTO options VALUES (?,?)", [(g(r, "option_name"), g(r, "option_value")) for r in rows if g(r, "option_name") in OPT_KEEP])
        elif role == "comments":
            st.many("INSERT OR REPLACE INTO comments VALUES (?,?,?,?,?,?,?,?)",
                    [(int(g(r, "comment_ID")), int(g(r, "comment_post_ID")), g(r, "comment_author"), g(r, "comment_date"), g(r, "comment_content"), g(r, "comment_approved"), int(g(r, "comment_parent") or 0), g(r, "comment_type")) for r in rows])
        elif role == "commentmeta":
            st.many("INSERT INTO commentmeta VALUES (?,?,?)", [(int(g(r, "comment_id")), g(r, "meta_key"), g(r, "meta_value")) for r in rows if g(r, "meta_key") == "rating"])
        elif role == "users":
            st.many("INSERT OR REPLACE INTO users VALUES (?,?)", [(int(g(r, "ID")), g(r, "display_name")) for r in rows])   # عمداً بدون ایمیل/گذرواژه
        elif role == "usermeta":
            st.many("INSERT INTO usermeta VALUES (?,?,?)", [(int(g(r, "user_id")), g(r, "meta_key"), g(r, "meta_value")) for r in rows if g(r, "meta_key") in ("first_name", "last_name")])
        elif role == "woocommerce_attribute_taxonomies":
            st.many("INSERT INTO attr_tax VALUES (?,?)", [(g(r, "attribute_name"), g(r, "attribute_label")) for r in rows])
        elif role == "redirection_items":
            st.many("INSERT INTO redir VALUES (?,?,?,?,?,?)",
                    [("redirection", g(r, "url"), g(r, "action_data"), int(g(r, "action_code") or 301), int(g(r, "regex") or 0), g(r, "status")) for r in rows if (g(r, "action_type") or "url") == "url"])
        elif role == "rank_math_redirections":
            out = []
            for r in rows:
                srcs = php_unserialize(g(r, "sources") or "") or {}
                for s_ in (srcs.values() if isinstance(srcs, dict) else []):
                    if isinstance(s_, dict):
                        out.append(("rankmath", s_.get("pattern"), g(r, "url_to"), int(g(r, "header_code") or 301), 1 if s_.get("comparison") == "regex" else 0, g(r, "status")))
            st.many("INSERT INTO redir VALUES (?,?,?,?,?,?)", out)
    st.db.commit()
    return st, rows_read, meta_counter


# ───────────────────────── مرحلهٔ ۲: ساخت رکوردها
def q(db, sql, *a):
    return db.execute(sql, a).fetchall()


def build(st, outdir, prefix, tallies, failures):
    db = st.db
    opt = {k: v for k, v in q(db, "SELECT k, v FROM options")}
    siteurl = (opt.get("siteurl") or opt.get("home") or "https://ario.co").rstrip("/")
    perma = (opt.get("permalink_structure") or "/%postname%/")
    wcp = php_unserialize(opt.get("woocommerce_permalinks") or "") or {}
    product_base_raw = (wcp.get("product_base") or "product").strip("/")
    # product_base می‌تواند توکن %product_cat% داشته باشد (مثل «/%product_cat%» یا «/shop/%product_cat%»)؛ برای هر محصول با مسیر دستهٔ اصلی جایگزین می‌شود
    product_base = re.sub(r"/?%[^%]+%/?", "", product_base_raw).strip("/") or "product"
    cat_in_base = "%product_cat%" in product_base_raw
    category_base = (wcp.get("category_base") or "product-category").strip("/")
    sysmap = {}
    for k, role in (("woocommerce_shop_page_id", "shop"), ("woocommerce_cart_page_id", "cart"), ("woocommerce_checkout_page_id", "checkout"), ("woocommerce_myaccount_page_id", "my-account")):
        if (opt.get(k) or "").isdigit():
            sysmap[int(opt[k])] = role
    shop_id = [k for k, v in sysmap.items() if v == "shop"]

    # ترم‌ها
    terms = {r[0]: {"name": r[1], "slug": r[2]} for r in q(db, "SELECT term_id, name, slug FROM terms")}
    tt = {r[0]: {"term_id": r[1], "taxonomy": r[2], "parent": r[3], "count": r[4]} for r in q(db, "SELECT tt_id, term_id, taxonomy, parent, count FROM tt")}
    by_tax_term = collections.defaultdict(dict)   # taxonomy → term_id → tt_id
    for k, v in tt.items():
        by_tax_term[v["taxonomy"]][v["term_id"]] = k
    rel = collections.defaultdict(lambda: collections.defaultdict(list))   # object → taxonomy → [term_id]
    for obj, ttid, order in q(db, "SELECT object_id, tt_id, term_order FROM tr ORDER BY object_id, term_order"):
        if ttid in tt:
            rel[obj][tt[ttid]["taxonomy"]].append(tt[ttid]["term_id"])

    def term_path(tax, term_id, key):
        parts, seen = [], set()
        ttid = by_tax_term[tax].get(term_id)
        while ttid and ttid not in seen:
            seen.add(ttid)
            t = tt[ttid]
            parts.append(terms[t["term_id"]][key] if t["term_id"] in terms else "?")
            ttid = by_tax_term[tax].get(t["parent"]) if t["parent"] else None
        return list(reversed(parts))

    attr_label = {r[0]: r[1] for r in q(db, "SELECT name, label FROM attr_tax")}

    # متاها
    meta = collections.defaultdict(dict)
    for pid, k, v in q(db, "SELECT post_id, k, v FROM postmeta"):
        meta[pid].setdefault(k, v)
    posts = {r[0]: r for r in q(db, "SELECT ID, author, date, content, title, excerpt, status, comment_status, password, name, modified, parent, guid, menu_order, type, mime FROM posts")}
    P = collections.namedtuple("P", "id author date content title excerpt status cstatus password name modified parent guid menu_order type mime")
    posts = {k: P(*v) for k, v in posts.items()}
    children = collections.defaultdict(list)
    for p in posts.values():
        if p.type == "product_variation":
            children[p.parent].append(p)

    uploads = f"{siteurl}/wp-content/uploads/"
    media = collections.OrderedDict()   # rel → {kind, mime, refs:set, attachment_id}
    used_uploads_re = re.compile(r"(?:https?:)?//[^/\"'\s)<>]+/wp-content/uploads/([^\"'\s)<>?#]+)|(?<![A-Za-z0-9])/wp-content/uploads/([^\"'\s)<>?#]+)")

    def add_media(rel, kind, ref, mime="", att=None):
        rel = urllib.parse.unquote(rel).lstrip("/")
        if not rel or ".." in rel:
            return
        e = media.setdefault(rel, {"rel": rel, "kind": kind, "mime": mime, "attachment_id": att, "refs": set()})
        if kind == "attachment":
            e["kind"] = "attachment"; e["mime"] = mime or e["mime"]; e["attachment_id"] = att or e["attachment_id"]
        e["refs"].add(ref)

    def scan(text, ref):
        for a, b in used_uploads_re.findall(text or ""):
            add_media(html.unescape(a or b), "content", ref)

    def att_url(aid, ref):
        a = posts.get(int(aid)) if str(aid).isdigit() else None
        if not a or a.type != "attachment":
            return None, None
        f = meta.get(a.id, {}).get("_wp_attached_file")
        if not f:
            return (a.guid or None), a
        add_media(f, "attachment", ref, a.mime or "", a.id)
        return uploads + urllib.parse.quote(f, safe="/:@!$&'()*+;=-._~"), a

    def clean_seo(v):
        v = (v or "").strip()
        return "" if not v or "%%" in v or re.search(r"%[a-z_]+%", v) else v

    def seo(pid):
        m = meta.get(pid, {})
        return {"seo_title": clean_seo(m.get("_yoast_wpseo_title") or m.get("rank_math_title")), "seo_description": clean_seo(m.get("_yoast_wpseo_metadesc") or m.get("rank_math_description")),
                "canonical": (m.get("_yoast_wpseo_canonical") or m.get("rank_math_canonical_url") or "").strip()}

    def derive_uri(p, base=""):
        if base:
            return base + "/" + (urllib.parse.unquote(p.name) if p.name else "p-%d" % p.id)
        d = (p.date or "0000-00-00 00:00:00")
        path = perma.strip("/")
        path = path.replace("%year%", d[:4]).replace("%monthnum%", d[5:7]).replace("%day%", d[8:10]).replace("%postname%", urllib.parse.unquote(p.name or "") or str(p.id)).replace("%post_id%", str(p.id))
        path = re.sub(r"%[a-z_]+%", "", path).strip("/")
        return path or str(p.id)

    def page_path(p):
        parts, cur, seen = [], p, set()
        while cur and cur.id not in seen:
            seen.add(cur.id)
            parts.append(urllib.parse.unquote(cur.name or str(cur.id)))
            cur = posts.get(cur.parent) if cur.parent else None
        return "/".join(reversed(parts))

    def uri_of(p, kind):
        cp = (meta.get(p.id, {}).get("custom_permalink") or "").strip()
        if cp:
            return cp, False
        if kind == "product":
            if cat_in_base:
                cs = [t for t in rel[p.id].get("product_cat", []) if t in terms]
                prim = (meta.get(p.id, {}).get("_yoast_wpseo_primary_product_cat") or "").strip()
                if prim.isdigit() and int(prim) in cs:
                    best = int(prim)
                elif cs:
                    best = sorted(cs, key=lambda t: (-len(term_path("product_cat", t, "slug")), t))[0]
                else:
                    best = None
                if best is not None:
                    cat = "/".join(urllib.parse.unquote(x) for x in term_path("product_cat", best, "slug"))
                    base = product_base_raw.replace("%product_cat%", cat).strip("/")
                    return base + "/" + (urllib.parse.unquote(p.name) if p.name else "p-%d" % p.id), True
            return derive_uri(p, product_base), True
        if kind == "page":
            return page_path(p), True
        return derive_uri(p), True

    def csv_date(d):
        return (d or "")[:10]

    os.makedirs(outdir, exist_ok=True)
    out = {n: open(os.path.join(outdir, n), "w", encoding="utf-8", newline="\n") for n in ("products.ndjson", "articles.ndjson", "pages.ndjson", "comments.ndjson", "redirects.ndjson", "terms.ndjson", "media.ndjson")}
    counts = collections.Counter()
    dump = lambda f, o: out[f].write(json.dumps(o, ensure_ascii=False, separators=(",", ":")) + "\n")
    PUB = {"publish": "1", "private": "-1"}

    # ── محصولات
    for p in sorted((x for x in posts.values() if x.type == "product"), key=lambda x: x.id):
        m = meta.get(p.id, {})
        r = rel[p.id]
        ptype = [terms[t]["name"] for t in r.get("product_type", []) if t in terms] or ["simple"]
        flags = []
        if m.get("_virtual") == "yes": flags.append("virtual")
        if m.get("_downloadable") == "yes": flags.append("downloadable")
        vis_t = {terms[t]["slug"] for t in r.get("product_visibility", []) if t in terms}
        vis = "hidden" if {"exclude-from-catalog", "exclude-from-search"} <= vis_t else "search" if "exclude-from-catalog" in vis_t else "catalog" if "exclude-from-search" in vis_t else "visible"
        cats = []
        for t in sorted(r.get("product_cat", []), key=lambda t: terms.get(t, {}).get("name", "")):
            cats.append(" > ".join(term_path("product_cat", t, "name")).replace(",", "،"))
        imgs = []
        main, _ = att_url(m.get("_thumbnail_id", ""), "product:%d" % p.id)
        if main: imgs.append(main)
        for gid in (m.get("_product_image_gallery") or "").split(","):
            if gid.strip():
                u, _ = att_url(gid.strip(), "product:%d" % p.id)
                if u and u not in imgs: imgs.append(u)
        brands = [terms[t]["name"] for t in r.get("pwb-brand", []) + r.get("product_brand", []) if t in terms]
        attrs = []
        pa = php_unserialize(m.get("_product_attributes") or "") if m.get("_product_attributes") else None
        if isinstance(pa, dict):
            items = sorted(pa.values(), key=lambda a: (a.get("position") if isinstance(a, dict) else 0) or 0)
            for a in items:
                if not isinstance(a, dict): continue
                nm = a.get("name") or ""
                istax = str(a.get("is_taxonomy")) in ("1", "True", "true") or a.get("is_taxonomy") is True
                if istax and nm.startswith("pa_"):
                    label = attr_label.get(nm[3:]) or nm[3:]
                    vals = [terms[t]["name"] for t in r.get(nm, []) if t in terms]
                    value = ", ".join(vals)
                else:
                    label, value = nm, re.sub(r"\s*\|\s*", ", ", str(a.get("value") or ""))
                attrs.append((label, value, "1" if str(a.get("is_visible")) in ("1", "True") or a.get("is_visible") is True else "0", "1" if istax else "0"))
        row = {"شناسه": str(p.id), "نوع": ", ".join(ptype + flags), "شناسه محصول": m.get("_sku", ""), "نام": p.title, "منتشر شده": PUB.get(p.status, "0"),
               "قابل مشاهده در کاتالوگ": vis, "توضیح کوتاه": p.excerpt, "توضیحات": p.content, "دسته‌ها": ", ".join(cats), "برچسب‌ها": ", ".join(terms[t]["name"] for t in r.get("product_tag", []) if t in terms),
               "تصاویر": ", ".join(imgs), "برندها": ", ".join(brands)}
        uri, derived = uri_of(p, "product")
        row["Custom URI"] = uri
        for i, (lab, val, vis_, glob) in enumerate(attrs, 1):
            row["نام %d صفت" % i] = lab; row["مقدار(های) %d صفت" % i] = val; row["نمایان بودن %d صفت" % i] = vis_; row["صفت %d سراسری" % i] = glob
        scan(p.content, "product:%d" % p.id); scan(p.excerpt, "product:%d" % p.id)
        vlist = []
        for v in sorted(children.get(p.id, []), key=lambda x: (x.menu_order, x.id)):
            vm = meta.get(v.id, {})
            va = {}
            for k, val in vm.items():
                if k.startswith("attribute_"):
                    key = k[len("attribute_"):]
                    if key.startswith("pa_"):
                        tid = next((t for t in by_tax_term.get(key, {}) if terms.get(t, {}).get("slug") == val), None)
                        va[attr_label.get(key[3:]) or key[3:]] = terms[tid]["name"] if tid else val
                    else:
                        va[key] = val
            vimg, _ = att_url(vm.get("_thumbnail_id", ""), "product:%d" % p.id) if vm.get("_thumbnail_id") else (None, None)
            vlist.append({"id": v.id, "sku": vm.get("_sku", ""), "status": v.status, "attrs": va, "image": vimg or "", "order": v.menu_order})
            counts["variations"] += 1
        mt = {"status": p.status, "date": p.date, "modified": p.modified, "slug": p.name, "tags": [terms[t]["name"] for t in r.get("product_tag", []) if t in terms], "uri_derived": derived,
              "password": bool(p.password), "visibility": vis, **seo(p.id)}
        dump("products.ndjson", {"row": row, "meta": mt, "variations": vlist})
        counts["products"] += 1
        counts["products_" + p.status] += 1
        if not (m.get("custom_permalink")): counts["products_uri_derived"] += 1

    # ── نوشته‌ها
    def author_names(uid):
        fn = next((v for k, v in q(db, "SELECT k, v FROM usermeta WHERE user_id = ? AND k = 'first_name'", uid)), "")
        ln = next((v for k, v in q(db, "SELECT k, v FROM usermeta WHERE user_id = ? AND k = 'last_name'", uid)), "")
        if not (fn or ln):
            dn = q(db, "SELECT display_name FROM users WHERE id = ?", uid)
            fn = dn[0][0] if dn else ""
        return fn or "", ln or ""

    anames = {}
    for p in sorted((x for x in posts.values() if x.type == "post"), key=lambda x: x.id):
        m = meta.get(p.id, {})
        r = rel[p.id]
        ref = "post:%d" % p.id
        feat, att = att_url(m.get("_thumbnail_id", ""), ref)
        alt = meta.get(att.id, {}).get("_wp_attachment_image_alt", "") if att else ""
        uri, derived = uri_of(p, "post")
        if p.author not in anames: anames[p.author] = author_names(p.author)
        fn, ln = anames[p.author]
        cats = ["|".join(" > ".join(term_path("category", t, "name")) for t in r.get("category", []) if t in terms)]
        row = {"ID": str(p.id), "Title": p.title, "Content": p.content, "Excerpt": p.excerpt, "Date": csv_date(p.date), "Post Type": "post", "Permalink": siteurl + "/" + urllib.parse.quote(uri.strip("/")) + "/",
               "Image URL": feat or "", "Image Alt Text": alt, "Image Featured": feat or "", "دسته‌ها": cats[0], "برچسب‌ها": "|".join(terms[t]["name"] for t in r.get("post_tag", []) if t in terms),
               "Status": p.status, "Author First Name": fn, "Author Last Name": ln, "Slug": p.name, "Parent": str(p.parent), "Order": str(p.menu_order), "Comment Status": p.cstatus,
               "Post Modified Date": csv_date(p.modified), "Custom URI": uri}
        scan(p.content, ref)
        dump("articles.ndjson", {"row": row, "meta": {"uri_derived": derived, "modified": p.modified, "password": bool(p.password), **seo(p.id)}})
        counts["articles"] += 1
        counts["articles_" + p.status] += 1

    # ── برگه‌ها
    for p in sorted((x for x in posts.values() if x.type == "page"), key=lambda x: x.id):
        uri, derived = uri_of(p, "page")
        ref = "page:%d" % p.id
        feat, _ = att_url(meta.get(p.id, {}).get("_thumbnail_id", ""), ref)
        row = {"ID": str(p.id), "Title": p.title, "Content": p.content, "Excerpt": p.excerpt, "Date": csv_date(p.date), "Post Type": "page", "Permalink": siteurl + "/" + urllib.parse.quote(uri.strip("/")) + "/",
               "Status": p.status, "Slug": p.name, "Parent": str(p.parent), "Order": str(p.menu_order), "Comment Status": p.cstatus, "Post Modified Date": csv_date(p.modified), "Custom URI": uri, "Image URL": feat or ""}
        scan(p.content, ref)
        mt = {"uri_derived": derived, "modified": p.modified, **seo(p.id)}
        if p.id in sysmap: mt["system"] = sysmap[p.id]
        dump("pages.ndjson", {"row": row, "meta": mt})
        counts["pages"] += 1
        counts["pages_" + p.status] += 1

    # ── ضمیمه‌هایی که والدشان منتقل می‌شود (PDF و ...)
    for a in posts.values():
        if a.type == "attachment" and a.parent in posts and posts[a.parent].type in ("product", "post", "page"):
            f = meta.get(a.id, {}).get("_wp_attached_file")
            if f: add_media(f, "attachment", "%s:%d" % (posts[a.parent].type, a.parent), a.mime or "", a.id)

    # ── دیدگاه‌ها
    ratings = {r[0]: r[1] for r in q(db, "SELECT comment_id, v FROM commentmeta WHERE k = 'rating'")}
    for cid, pid, author, date, content, approved, parent, ctype in q(db, "SELECT id, post_id, author, date, content, approved, parent, type FROM comments ORDER BY id"):
        if approved in ("spam", "trash"):
            tallies["comments_skipped"][approved] += 1; continue
        if ctype in ("pingback", "trackback"):
            tallies["comments_skipped"][ctype] += 1; continue
        tp = posts.get(pid)
        if not tp or tp.type not in ("product", "post", "page"):
            tallies["comments_skipped"]["target_not_migrated"] += 1; continue
        rt = ratings.get(cid)
        dump("comments.ndjson", {"id": cid, "post": pid, "post_type": tp.type, "parent": parent, "author": author or "", "content": content or "", "date": date, "approved": approved,
                                 "rating": int(rt) if rt and str(rt).isdigit() else None})
        counts["comments"] += 1

    # ── ریدایرکت‌ها
    for src, frm, to, code, rx, status in q(db, "SELECT source, frm, to_, code, regex, status FROM redir"):
        if status not in ("enabled", "active"):
            tallies["redirects_skipped"]["disabled"] += 1; continue
        dump("redirects.ndjson", {"source": src, "from": frm or "", "to": to or "", "code": code, "regex": bool(rx)})
        counts["redirects"] += 1
    ypr = php_unserialize(opt.get("wpseo-premium-redirects-base") or "") if opt.get("wpseo-premium-redirects-base") else None
    if isinstance(ypr, dict):
        for v in ypr.values():
            if isinstance(v, dict):
                dump("redirects.ndjson", {"source": "yoast", "from": v.get("origin", ""), "to": v.get("url", ""), "code": int(v.get("type", 301) or 301), "regex": v.get("format") == "regex"})
                counts["redirects"] += 1
    ctp = php_unserialize(opt.get("custom_permalinks_table") or "") if opt.get("custom_permalinks_table") else None   # نسخه‌های قدیمی افزونه؛ فقط شمارش
    if isinstance(ctp, dict): counts["legacy_custom_permalinks_table"] = len(ctp)

    # ── ترم‌ها
    for ttid, t in sorted(tt.items()):
        tx = t["taxonomy"]
        if tx in ("nav_menu", "link_category", "product_type", "product_visibility", "product_shipping_class", "post_format", "wp_theme", "wp_template_part_area"):
            continue
        if t["term_id"] not in terms: continue
        o = {"taxonomy": tx, "term_id": t["term_id"], "parent": t["parent"], "name": terms[t["term_id"]]["name"], "slug": terms[t["term_id"]]["slug"], "count": t["count"]}
        if tx in ("product_cat", "category"):
            o["path_names"] = " > ".join(term_path(tx, t["term_id"], "name")).replace(",", "،")
            o["path_slugs"] = "/".join(urllib.parse.unquote(x) for x in term_path(tx, t["term_id"], "slug"))
        dump("terms.ndjson", o)
        counts["terms"] += 1
        counts["terms_" + tx] += 1

    # ── رسانه
    for e in media.values():
        dump("media.ndjson", {"rel": e["rel"], "kind": e["kind"], "mime": e["mime"], "attachment_id": e["attachment_id"], "refs": sorted(e["refs"])[:8], "ref_count": len(e["refs"])})
        counts["media"] += 1
    for f in out.values(): f.close()
    return dict(counts), {"siteurl": siteurl, "category_base": category_base, "product_base": product_base, "permalink_structure": perma}


# ───────────────────────── اجرا
def main():
    global path_out_work
    ap = argparse.ArgumentParser(description="ساخت بستهٔ مهاجرت آریو از خروجی SQL وردپرس")
    ap.add_argument("sql", help="مسیر فایل SQL (مثلاً /Users/sinaabbasi/Downloads/arioco_ario-co.sql)")
    ap.add_argument("--out", help="پوشهٔ خروجی (پیش‌فرض: کنار فایل SQL، پوشهٔ ario-migration)")
    ap.add_argument("--prefix", help="پیشوند جدول‌ها (پیش‌فرض: تشخیص خودکار)")
    ap.add_argument("--keep-work", action="store_true", help="فایل‌های موقت نگه داشته شود")
    a = ap.parse_args()
    sql = os.path.abspath(os.path.expanduser(a.sql))
    t0 = time.time()
    print("ario-pack %s" % TOOL_VERSION)
    if not os.path.isfile(sql):
        sys.exit("✗ فایل پیدا نشد: " + sql + "\n  اگر مسیر دقیق را نمی‌دانید، در Terminal بزنید:  ls -lh ~/Downloads | grep -i ario")
    if not os.access(sql, os.R_OK):
        sys.exit("✗ فایل خوانا نیست (مجوز): " + sql)
    size = os.path.getsize(sql)
    print("• فایل: %s  (%.1f مگابایت)" % (os.path.basename(sql), size / 1048576))
    with open_sql(sql) as f:
        head = f.read(200000)
    if not re.search(rb"\b(CREATE TABLE|INSERT INTO)\b", head):
        sys.exit("✗ این فایل شبیه خروجی SQL نیست (CREATE TABLE/INSERT پیدا نشد).")
    outroot = os.path.abspath(os.path.expanduser(a.out)) if a.out else os.path.join(os.path.dirname(sql), "ario-migration")
    stamp = datetime.datetime.now().strftime("%Y%m%d-%H%M")
    work = os.path.join(outroot, "work-" + stamp)
    pkgdir = os.path.join(work, "package")
    os.makedirs(pkgdir, exist_ok=True)
    path_out_work = os.path.join(work, "x")

    last = [0.0]

    def progress(phase, done, total):
        if time.time() - last[0] < 1.0 and done < total: return
        last[0] = time.time()
        label = {"pre": "بررسی ساختار", "read": "خواندن داده"}[phase]
        sys.stdout.write("\r  %s: %3d%%  " % (label, int(done * 100 / max(1, total))))
        sys.stdout.flush()

    failures = []
    tallies = {"posts_skipped": collections.Counter(), "comments_skipped": collections.Counter(), "redirects_skipped": collections.Counter()}
    print("• مرحلهٔ ۱/۴: بررسی ساختار جدول‌ها…")
    tables, cols, kind = prescan(sql, progress)
    print("\r  قالب فایل: %s · %d جدول                     " % (kind, len(tables)))
    prefix, cands = detect_prefix(tables, a.prefix)
    if not prefix:
        sys.exit("✗ جدول‌های وردپرس (posts/options/…) پیدا نشد. اگر پیشوند خاصی دارد با --prefix بدهید. نمونه جدول‌ها: " + ", ".join(tables[:8]))
    if len(cands) > 1:
        print("  ⚠ چند نصب وردپرس در فایل هست (%s)؛ «%s» انتخاب شد. برای دیگری --prefix بدهید." % (", ".join(cands), prefix))
    print("• پیشوند جدول‌ها: %s" % prefix)
    present = {r: (prefix + r) in tables for r in ROLES}
    print("• جدول‌های موجود: " + "، ".join(r for r, ok in present.items() if ok) + (" | ناموجود: " + "، ".join(r for r, ok in present.items() if not ok) if not all(present.values()) else ""))
    print("• مرحلهٔ ۲/۴: خواندن داده (جریانی)…")
    st, rows_read, meta_counter = ingest(sql, prefix, cols, progress, failures, tallies)
    print("\r  ردیف‌های خوانده‌شده: " + "، ".join("%s=%d" % (k, v) for k, v in rows_read.items()) + "          ")
    print("• مرحلهٔ ۳/۴: ساخت رکوردها…")
    counts, info = build(st, pkgdir, prefix, tallies, failures)
    st.db.close()
    counts["summary"] = "%d محصول، %d تنوع، %d نوشته، %d برگه، %d دیدگاه، %d ریدایرکت، %d ترم، %d فایل رسانه" % tuple(counts.get(k, 0) for k in ("products", "variations", "articles", "pages", "comments", "redirects", "terms", "media"))
    skipped = {"posts": {"%s/%s" % k: v for k, v in tallies["posts_skipped"].items()}, "comments": dict(tallies["comments_skipped"]), "redirects": dict(tallies["redirects_skipped"])}
    counts["skipped_source"] = skipped
    interesting = [(k, c) for k, c in meta_counter.most_common(80) if not k.startswith(META_NOISE)]
    files = {}
    for n in sorted(os.listdir(pkgdir)):
        fp = os.path.join(pkgdir, n)
        files[n] = {"rows": sum(1 for _ in open(fp, "rb")), "bytes": os.path.getsize(fp), "sha256": hashlib.sha256(open(fp, "rb").read()).hexdigest()}
    manifest = {"format": FORMAT, "tool": "ario-pack " + TOOL_VERSION, "created_at": datetime.datetime.now(datetime.timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ"), "min_cms": "0.2.0",
                "source": {"file_name": os.path.basename(sql), "size": size, "prefix": prefix, "dump_format": kind}, "siteurl": info["siteurl"], "category_base": info["category_base"],
                "product_base": info["product_base"], "permalink_structure": info["permalink_structure"], "counts": counts, "files": files,
                "unmapped_meta_keys": [{"key": k, "rows": c} for k, c in interesting[:40]], "failures": failures[:50], "failures_total": len(failures)}
    with open(os.path.join(pkgdir, "manifest.json"), "w", encoding="utf-8") as f:
        json.dump(manifest, f, ensure_ascii=False, indent=1)
    print("• مرحلهٔ ۴/۴: ساخت ZIP…")
    zpath = os.path.join(outroot, "ario-migration-%s.zip" % stamp)
    with zipfile.ZipFile(zpath, "w", zipfile.ZIP_DEFLATED, compresslevel=6) as z:
        for n in sorted(os.listdir(pkgdir)):
            z.write(os.path.join(pkgdir, n), n)
    zsha = hashlib.sha256(open(zpath, "rb").read()).hexdigest()
    rep = os.path.join(outroot, "ario-migration-%s-report.txt" % stamp)
    lines = ["گزارش ساخت بستهٔ مهاجرت آریو", "زمان: " + stamp, "فایل منبع: %s (%.1f MB)" % (os.path.basename(sql), size / 1048576), "پیشوند: " + prefix, "سایت: " + info["siteurl"], "",
             "ردیف‌های خوانده‌شده از SQL:"] + ["  %-34s %d" % (k, v) for k, v in rows_read.items()] + ["", "رکوردهای بسته:"] + ["  %-22s %d" % (k, v) for k, v in sorted(counts.items()) if isinstance(v, int)] + \
            ["", "ردشده در منبع (عمداً): " + json.dumps(skipped, ensure_ascii=False), "", "ناموفق/هشدار در ابزار: %d" % len(failures)] + ["  - " + x for x in failures[:30]] + \
            ["", "کلیدهای متای ناشناخته (برای بررسی):"] + ["  %-40s %d" % (k, c) for k, c in interesting[:25]] + ["", "SHA-256 بسته: " + zsha]
    open(rep, "w", encoding="utf-8").write("\n".join(lines) + "\n")
    if not a.keep_work:
        shutil.rmtree(work, ignore_errors=True)
    print("\n  رکوردهای بسته: " + counts["summary"])
    sk = json.dumps(skipped, ensure_ascii=False)
    print("  ردشده در منبع (عمداً): " + (sk if len(sk) < 300 else sk[:300] + "…"))
    print("  ناموفق/هشدار: %d" % len(failures))
    print("\n✓ تمام شد (%.0f ثانیه)" % (time.time() - t0))
    print("  بستهٔ مهاجرت : " + zpath + "  (%.1f MB)" % (os.path.getsize(zpath) / 1048576))
    print("  گزارش         : " + rep)
    print("  SHA-256        : " + zsha)
    if failures:
        print("  ⚠ %d مورد ناموفق/هشدار؛ جزئیات در گزارش." % len(failures))


if __name__ == "__main__":
    main()
