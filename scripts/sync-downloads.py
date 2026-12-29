"""Mirror publicly linked downloads to private local storage; never uses credentials.
Run from the project root: python scripts/sync-downloads.py
"""
import concurrent.futures, hashlib, json, pathlib, re, time, urllib.request, zipfile, io
ROOT=pathlib.Path(__file__).resolve().parents[1]
BASE='https://cashflow-skills.pages.dev'
DEST=ROOT/'storage/app/private'
opener=urllib.request.build_opener(urllib.request.ProxyHandler({}))
def fetch(url):
    return opener.open(urllib.request.Request(url,headers={'User-Agent':'Mozilla/5.0'}),timeout=45)
source=fetch(BASE+'/').read().decode()
linked=set(re.findall(r'/downloads/[^\s"<>\\]+\.(?:zip|pdf|md)',source))
catalog=json.loads((ROOT/'resources/data/catalog.json').read_text(encoding='utf-8'))
jobs=[]
for skill in catalog['skills']:
    url='/downloads/skills-md/'+skill['id']+'.md'
    if url not in linked: raise RuntimeError('Missing public download link: '+skill['id'])
    jobs.append((url,'skills/'+skill['id']+'.md','skill',skill['id']))
for url in sorted(linked):
    if url.endswith('.zip'):
        kind='ebook' if '/ebooks/' in url else 'category'
        jobs.append((url,'downloads/'+kind+'/'+url.rsplit('/',1)[1],kind,url.rsplit('/',1)[1][:-4]))
def download(job):
    url,local,kind,key=job
    target=DEST/local
    for attempt in range(3):
        try:
            data=fetch(BASE+url).read(64*1024*1024+1)
            if not data or len(data)>64*1024*1024:raise ValueError('Empty or oversized file')
            if url.endswith('.zip'):
                z=zipfile.ZipFile(io.BytesIO(data))
                if z.testzip():raise ValueError('Corrupt ZIP')
            else:
                decoded=data.decode('utf-8-sig')
                if '<!doctype html' in decoded[:200].lower() or '<html' in decoded[:200].lower():raise ValueError('HTML received instead of Markdown')
            target.parent.mkdir(parents=True,exist_ok=True)
            temp=target.with_suffix(target.suffix+'.part');temp.write_bytes(data);temp.replace(target)
            return {'key':key,'type':kind,'path':local,'source':BASE+url,'bytes':len(data),'sha256':hashlib.sha256(data).hexdigest()}
        except Exception:
            if attempt==2:raise
            time.sleep(attempt+1)
records=[];errors=[]
with concurrent.futures.ThreadPoolExecutor(max_workers=6) as pool:
    futures={pool.submit(download,j):j for j in jobs}
    for future in concurrent.futures.as_completed(futures):
        try:records.append(future.result())
        except Exception as e:errors.append({'path':futures[future][0],'error':str(e)})
        done=len(records)+len(errors)
        if done%100==0 or done==len(jobs):print(f'{done}/{len(jobs)} processed; errors={len(errors)}',flush=True)
manifest={'synced_at':time.strftime('%Y-%m-%dT%H:%M:%S%z'),'files':sorted(records,key=lambda x:x['path']),'errors':errors}
(DEST/'download-manifest.json').write_text(json.dumps(manifest,ensure_ascii=False,indent=2),encoding='utf-8')
if errors:raise RuntimeError(f'{len(errors)} downloads failed; see private manifest')
pack=DEST/'downloads/wizard-skill-complete.zip'
with zipfile.ZipFile(pack.with_suffix('.part'), 'w',zipfile.ZIP_DEFLATED) as z:
    for entry in records:
        if entry['type']=='skill':
            skill=next(x for x in catalog['skills'] if x['id']==entry['key'])
            z.write(DEST/entry['path'],'Skills/'+skill['category_folder']+'/'+entry['key']+'.md')
        elif entry['type']=='ebook':z.write(DEST/entry['path'],'Bonus/'+pathlib.Path(entry['path']).name)
pack.with_suffix('.part').replace(pack)
print(json.dumps({'files':len(records),'skills':sum(x['type']=='skill' for x in records),'categories':sum(x['type']=='category' for x in records),'ebooks':sum(x['type']=='ebook' for x in records),'complete_pack_bytes':pack.stat().st_size}),flush=True)
