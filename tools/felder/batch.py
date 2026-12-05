#!/usr/bin/env python3
import sys, json, time, os
sys.path.insert(0, os.path.dirname(__file__))
from scrape import scrape
urls=[l.strip() for l in open(sys.argv[1]) if l.strip()]
out=sys.argv[2]; os.makedirs(out,exist_ok=True)
for u in urls:
    pid=u.rsplit('-p',1)[1]; f=f"{out}/{pid}.json"
    if os.path.exists(f): continue
    try:
        json.dump(scrape(u),open(f,'w',encoding='utf8'),ensure_ascii=False)
        print('ok',u.split('/')[-1],flush=True)
    except Exception as e: print('ERR',u,e,flush=True)
    time.sleep(1)
