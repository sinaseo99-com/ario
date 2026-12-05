#!/usr/bin/env python3
"""Scrape one felder-group.com product page (English) into structured JSON.
Usage: scrape.py URL OUT.json
Only public product content; polite (single request per page)."""
import sys, re, json, urllib.request
from bs4 import BeautifulSoup, NavigableString
BASE = "https://www.felder-group.com"
UA = "Mozilla/5.0 (compatible; ArioCatalogBot/1.0)"

def get(url):
    req = urllib.request.Request(url, headers={"User-Agent": UA, "Accept-Language": "en"})
    return urllib.request.urlopen(req, timeout=60).read().decode("utf8", "replace")

def t(x):
    return " ".join(x.get_text(" ").split()) if x else ""

def absu(p):
    if not p: return ""
    return p if p.startswith("http") else BASE + p

def img_of(node):
    """Largest un-suffixed image url inside node."""
    pic = node.select_one("picture[data-default-src]")
    if pic and pic.get("data-default-src"): return absu(pic["data-default-src"])
    pic = node.select_one("picture[data-alt]")
    im = node.select_one("img[data-src],img[src]")
    if im:
        s = im.get("data-src") or im.get("src")
        s = re.sub(r"~-~media--[0-9a-f]+--query", "", s)
        return absu(s)
    return ""

def imgs_of(node):
    out = []
    for p in node.select("picture"):
        u = p.get("data-default-src")
        if u and absu(u) not in out and "pixel" not in u: out.append(absu(u))
    if not out:
        for im in node.select("img[data-src]"):
            u = absu(re.sub(r"~-~media--[0-9a-f]+--query", "", im["data-src"]))
            if u not in out: out.append(u)
    return out

def videos_of(node):
    ids = []
    for el in node.select("[id^=fel-video-]"):
        m = re.match(r"fel-video-([A-Za-z0-9_-]{11})-", el["id"])
        if m and m.group(1) not in ids: ids.append(m.group(1))
    return ids

def rich(node):
    """Clean block list: [{'p':text}|{'ul':[...]}]"""
    blocks = []
    if not node: return blocks
    for el in node.find_all(["p", "ul", "ol", "h4", "h5"], recursive=True):
        if el.name in ("p", "h4", "h5"):
            if el.find_parent("li"): continue
            s = t(el)
            if s and s != "\xa0": blocks.append({"p": s, "strong": bool(el.find("strong")) and len(t(el.find("strong"))) > .8 * len(s)})
        else:
            if el.find_parent("li"): continue
            items = [t(li) for li in el.find_all("li") if t(li)]
            if items: blocks.append({"ul": items})
    return blocks

def scrape(url):
    s = get(url)
    b = BeautifulSoup(s, "lxml")
    out = {"source": url, "pid": (re.search(r"-p(\d+)", url) or [0, ""])[1]}
    h1 = b.select_one("h1")
    out["title"] = t(h1)
    cat = b.select_one(".breadcrumb li:nth-last-child(2)")
    out["category"] = t(cat)
    head = b.select_one("#product_header")
    out["gallery"] = imgs_of(head) if head else []
    out["videos"] = list(dict.fromkeys(re.findall(r"youtube\.com\\?/watch\?v=([A-Za-z0-9_-]{11})", s)))
    d = b.select_one("#description")
    out["description"] = rich(d.select_one(".fel-detail--description--restricted")) if d else []
    # variants
    var = []
    comp = b.select_one("#compare")
    if comp:
        for card in comp.select(".fel-m31, .fel-card, [class*=variant]"):
            pass
    vh = b.select_one("#productVariants")
    out["variants"] = []
    if comp:
        seen = set()
        for h in comp.find_all(["h3", "h4"]):
            name = t(h)
            if not name or name in seen or name.lower() in ("variants", "models"): continue
            seen.add(name)
            box = h.parent
            for _ in range(5):
                if box.find_all("li") or len(box.find_all(["p", "li"])) > 2: break
                box = box.parent
            lis = [t(li) for li in box.find_all("li") if t(li)]
            if not lis:
                lis = [t(x) for x in box.select(".fel-m31--usp, .usp") if t(x)]
            out["variants"].append({"name": name, "points": lis, "image": img_of(box)})
    # highlights
    hl = []
    hs = b.select_one("#highlights")
    if hs:
        out["highlights_title"] = t(hs.select_one("h2"))
        for card in hs.select(".fel-card__plain"):
            ti = card.select_one(".fel-card--title")
            modal = card.select_one(".modal-body")
            hl.append({"title": t(ti), "image": img_of(card.select_one("a.fel-card--media") or card),
                       "body": rich(modal), "videos": videos_of(card), "images": imgs_of(modal) if modal else []})
    out["highlights"] = hl
    # usp
    us = b.select_one("#product_usp")
    out["usp"] = {"title": t(us.select_one("h2")) if us and us.select_one("h2") else "",
                  "points": [t(li) for li in us.find_all(["li"]) if t(li)] if us else []}
    # details
    det = b.select_one("#details")
    items = []
    if det:
        group = ""
        for el in det.find_all(["h2", "div"]):
            if el.name == "h2": group = t(el); continue
            if "fel-accitem" in (el.get("class") or []) and el.name == "div":
                h3 = el.select_one("h3")
                body = el.select_one(".fel-accitem--body")
                big = [i for i in imgs_of(body)] if body else []
                th = img_of(el.select_one(".fel-accitem--media") or el)
                items.append({"group": group, "title": t(h3), "thumb": th, "body": rich(body), "images": big,
                              "videos": videos_of(el)})
    out["details"] = items
    # tecsheet
    ts = b.select_one("#tecsheet")
    sheet = {"title": "", "variants": [], "sections": []}
    if ts:
        sheet["title"] = t(ts.select_one("h2"))
        cur = None
        for el in ts.select(".content-table-heading, .content-table-row"):
            cls = el.get("class") or []
            if "content-table-heading" in cls:
                cur = {"heading": t(el), "rows": []}; sheet["sections"].append(cur); continue
            cols = el.select(".content-table-column")
            if len(cols) < 3: continue
            code, label = t(cols[0]), t(cols[1])
            vals = [t(v) for v in cols[2].select(":scope > div")] or []
            if not label and vals and all(v for v in vals):
                if not sheet["variants"]: sheet["variants"] = vals
                continue
            if label and cur is not None: cur["rows"].append({"code": code if code != "-" else "", "label": label, "vals": vals})
    out["sheet"] = sheet
    cs = b.select_one("#product_customer_service")
    out["service"] = t(cs)
    return out

if __name__ == "__main__":
    r = scrape(sys.argv[1])
    json.dump(r, open(sys.argv[2], "w", encoding="utf8"), ensure_ascii=False, indent=1)
    print(sys.argv[2], {k: (len(v) if isinstance(v, (list, dict)) else v) for k, v in r.items() if k != "source"})
