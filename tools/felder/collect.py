#!/usr/bin/env python3
"""Collect unique English strings of mapped pages -> strings.json (list), minus those already in fa.json."""
import json,sys,os
here=os.path.dirname(__file__); en=sys.argv[1]
pids=sorted(set(json.load(open(f'{here}/map.json')).values()))
S={}
def add(s):
    if isinstance(s,str) and s.strip(): S[s]=1
def walk(o,key=None):
    if isinstance(o,dict):
        for k,v in o.items():
            if k in('title','p','label','name','heading','group','highlights_title') and isinstance(v,str): add(v)
            elif k in('points','ul','usp') or isinstance(v,(list,dict)): walk(v,k)
    elif isinstance(o,list):
        for x in o:
            if isinstance(x,str) and key in('points','ul'): add(x)
            else: walk(x,key)
for p in pids:
    d=json.load(open(f'{en}/{p}.json'))
    for k in('usp','variants','highlights','details','description'): walk(d.get(k))
    for s in d['sheet']['sections']:
        add(s['heading'])
        for r in s['rows']: add(r['label'])
    sv=d['sheet']['variants']
fa=json.load(open(f'{here}/fa.json')) if os.path.exists(f'{here}/fa.json') else {}
todo=[s for s in S if s not in fa]
json.dump(todo,open(f'{here}/todo.json','w'),ensure_ascii=False,indent=0)
print(len(S),'unique;',len(todo),'to translate;',sum(len(s.split()) for s in todo),'words')
