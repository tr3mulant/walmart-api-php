import json,sys
S=sys.argv[1]
pairs={'getinventory':('inventory','/v3/inventory','get'),'getanitem':('items','/v3/items/{id}','get'),
 'getfeeditemstatus':('feeds','/v3/feeds/{feedId}','get'),'itembulkuploads':('items','/v3/feeds','post'),
 'updatebulkinventory':('inventory','/v3/feeds','post'),'getallfulfillmentcenters':('settings','/v3/settings/shipping/shipnodes','get')}
def res(doc,o,seen=0):
    if isinstance(o,dict) and '$ref' in o and seen<20:
        cur=doc
        for p in o['$ref'][2:].split('/'): cur=cur[p]
        return res(doc,cur,seen+1)
    if isinstance(o,dict): return {k:res(doc,v,seen+1) for k,v in o.items() if k not in('example','examples','description','title','x-readme')}
    if isinstance(o,list): return [res(doc,v,seen+1) for v in o]
    return o
def summ(doc,op):
    params=sorted((p['in'],p['name'],p.get('required',False), json.dumps(p.get('schema',{}).get('enum'))) for p in (res(doc,x) for x in op.get('parameters',[])))
    rb=op.get('requestBody',{}).get('content',{})
    r200=op.get('responses',{}).get('200',{}).get('content',{})
    return params,{k:res(doc,v.get('schema',{})) for k,v in rb.items()},{k:res(doc,v.get('schema',{})) for k,v in r200.items()}
for g,(api,path,m) in pairs.items():
    gd=json.load(open(f'{S}/global/{g}.oas.json')); ud=json.load(open(f'{S}/regen/specs/us/{api}.json'))
    gop=gd['paths'][path][m]; uop=ud['paths'].get(path,{}).get(m)
    if uop is None: print(g,'NO US OP'); continue
    gp,gb,gr=summ(gd,gop); up,ub,ur=summ(ud,uop)
    print(f'== {g} opId G={gop.get("operationId")} US={uop.get("operationId")}')
    print('  params only G:', [p for p in gp if p not in up]); print('  params only US:', [p for p in up if p not in gp])
    print('  req types G/US:', list(gb), list(ub), 'req schema equal:', [gb.get(k)==ub.get(k) for k in gb])
    print('  200 types G/US:', list(gr), list(ur), 'resp schema equal(json):', gr.get('application/json')==ur.get('application/json'))

def flat(o,p=''):
    out={}
    if isinstance(o,dict):
        if 'properties' in o:
            for k,v in o['properties'].items(): out.update(flat(v,p+'.'+k))
        if 'items' in o: out.update(flat(o['items'],p+'[]'))
        if 'type' in o and 'properties' not in o and 'items' not in o: out[p]=(o.get('type'),json.dumps(o.get('enum')))
    return out
print('\n### response/req field diffs')
for g in ['getanitem','updatebulkinventory','getallfulfillmentcenters','itembulkuploads']:
    api,path,m=pairs[g]
    gd=json.load(open(f'{S}/global/{g}.oas.json')); ud=json.load(open(f'{S}/regen/specs/us/{api}.json'))
    gop=gd['paths'][path][m]; uop=ud['paths'][path][m]
    _,gb,gr=summ(gd,gop); _,ub,ur=summ(ud,uop)
    for lbl,a,b in [('resp',gr.get('application/json'),ur.get('application/json')),('req',gb.get('multipart/form-data'),ub.get('multipart/form-data'))]:
        fa,fb=flat(a),flat(b)
        if fa!=fb: print(g,lbl,'onlyG',sorted(set(fa)-set(fb))[:8],'onlyUS',sorted(set(fb)-set(fa))[:8],'changed',[k for k in fa if k in fb and fa[k]!=fb[k]][:5])
