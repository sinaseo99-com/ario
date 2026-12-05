#!/usr/bin/env python3
"""EN scrape + tr/*.json (aligned with todo.json) -> ario/_app/data/felder/<pid>.json + index.json"""
import json, glob, os, re, sys
here = os.path.dirname(os.path.abspath(__file__))
en = sys.argv[1]; out = sys.argv[2]
todo = json.load(open(f'{here}/todo.json')); tr = []
for f in sorted(glob.glob(f'{here}/tr/*.json')): tr += json.load(open(f))
assert len(todo) == len(tr), (len(todo), len(tr))
PD = str.maketrans('0123456789', '۰۱۲۳۴۵۶۷۸۹')
PROT = re.compile(r'[A-Za-z]+[A-Za-z0-9®\-]*(?:[ \-]?\d+[A-Za-z]*)+|[#!]\d+|[A-Za-z]+')
def fadig(s):
    if not re.search(r'[؀-ۿ]', s): return s
    parts = []; last = 0
    for m in PROT.finditer(s):
        parts.append(re.sub(r'(?<=\d)\.(?=\d)', '٫', s[last:m.start()]).translate(PD)); parts.append(m.group(0)); last = m.end()
    parts.append(re.sub(r'(?<=\d)\.(?=\d)', '٫', s[last:]).translate(PD))
    return ''.join(parts)
FA = {a: fadig(b) for a, b in zip(todo, tr)}
miss = set()
def T(s):
    if not isinstance(s, str) or not s.strip(): return s
    if s in FA: return FA[s]
    miss.add(s); return s
def blocks(bl):
    r = []
    for b in bl or []:
        if 'p' in b:
            t = T(b['p']); parts = [x.strip() for x in re.split(r'\s*»\s*', t) if x.strip()]
            if t.count('»') >= 2 and len(parts) >= 2:
                if not t.lstrip().startswith('»'): r.append({'p': parts[0], 'strong': False}); parts = parts[1:]
                r.append({'ul': parts})
            else: r.append({'p': t, 'strong': b.get('strong', False)})
        elif 'ul' in b: r.append({'ul': [T(x) for x in b['ul']]})
    return r
M = json.load(open(f'{here}/map.json'))
for k in ('a341', 'a341a'): M.pop(k, None)          # Hammer A3 41 ≠ Felder A 341؛ بدون تأیید وصل نمی‌شود
os.makedirs(out, exist_ok=True)
for p in sorted(set(M.values())):
    d = json.load(open(f'{en}/{p}.json'))
    r = {'pid': p, 'source': d['source'], 'gallery': d['gallery'][:1]}
    r['description'] = blocks(d['description'])
    r['variants'] = [{'name': v['name'], 'points': [T(x) for x in v['points']], 'image': v['image']} for v in d['variants']]
    r['usp'] = {'title': T(d['usp']['title']), 'points': [T(x) for x in d['usp']['points']]}
    det = [{'group': T(x['group']) if x['group'] not in ('Details',) else 'جزئیات', 'title': T(x['title']), 'thumb': x['thumb'], 'body': blocks(x['body']), 'images': x['images'], 'videos': x['videos']} for x in d['details']]
    r['details'] = det
    r['highlights'] = [{'title': T(h['title']), 'image': h['image'], 'body': blocks(h['body']), 'videos': h['videos']} for h in d['highlights']]
    # متن ویژگی‌های برجسته از همان آیتم جزئیات
    by = {x['title']: x for x in det}
    for h in r['highlights']:
        if not h['body'] and h['title'] in by: h['body'] = by[h['title']]['body']
    r['sheet'] = {'variants': d['sheet']['variants'], 'sections': [{'heading': T(s['heading']), 'rows': [{'code': x['code'], 'label': T(x['label']), 'vals': x['vals']} for x in s['rows']]} for s in d['sheet']['sections']]}
    r['videos'] = d['videos']
    json.dump(r, open(f'{out}/{p}.json', 'w', encoding='utf8'), ensure_ascii=False, separators=(',', ':'))
json.dump(M, open(f'{out}/index.json', 'w', encoding='utf8'), ensure_ascii=False, indent=0)
print('products', len(set(M.values())), 'missing', len(miss)); [print(' -', x[:80]) for x in list(miss)[:10]]
