"""G23I: recotejo de dependencias productivas, sin escritura ni DDL."""
import os,json,hashlib,ssl,ftplib,importlib.util,time,posixpath
from pathlib import Path
s=importlib.util.spec_from_file_location('adapter',Path(__file__).with_name('pub-v109g23f-adapter.py'))
f=importlib.util.module_from_spec(s);s.loader.exec_module(f)
r=json.loads(Path('evidencia-g23d/resultado.json').read_text())
f.contract(r);deps=r['dependencies'];f.need(len(deps)==29 and all(d['match'] for d in deps),'Dependencias origen invalidas')
prefix='/htdocs/api-v2/'
allowed={prefix+d['path'] for d in deps if 'expected_blob' in d or 'expected_historical_sha256' in d or d.get('presence_only')}
allowed.add(prefix+'vendor/composer/installed.json')
pw=os.environ.get('FTP_PASSWORD','');f.need(bool(pw),'Falta secreto FTPS')
ftp=None
def call(fn):
    global ftp
    for attempt in range(3):
        try:
            if ftp is None:ftp=f.connect('ftpupload.net',21,'if0_43460400',pw,ssl.create_default_context())
            return fn(ftp)
        except ssl.SSLError as e:
            if ftp is not None:ftp.close();ftp=None
            if attempt==2 or e.reason not in ('SHUTDOWN_WHILE_IN_INIT','UNEXPECTED_EOF_WHILE_READING'):raise
            time.sleep(1)
def read(p):return call(lambda ftp:f.Reader(ftp,allowed).read(prefix+p))
def blob(b):return None if b is None else hashlib.sha1(('blob '+str(len(b))+'\0').encode()+b).hexdigest()
def cache(ftp):
    p=prefix+'bootstrap/cache';ftp.cwd(p)
    names=[]
    for item in ftp.nlst():
        item=item.rstrip('/')
        if item in ('.','..',p+'/.',p+'/..'):continue
        f.need('/' not in item or posixpath.dirname(item)==p,'Listado ambiguo')
        names.append(posixpath.basename(item))
    f.need(len(names)==len(set(names)),'Listado duplicado')
    return not any(n=='config.php' or (n.startswith('routes') and n.endswith('.php')) for n in names)
results=[];packages=None
try:
    for d in deps:
        p=d['path']
        if 'expected_blob' in d:ok=blob(read(p))==d['expected_blob']
        elif 'expected_historical_sha256' in d:
            b=read(p);ok=f.sha(b)==d['expected_historical_sha256'] and blob(b)==d['actual_blob']
        elif p=='bootstrap/cache/config-routes':ok=call(cache)
        elif p=='vendor/autoload.php':
            b=read(p);ok=bool(b and b'<?php' in b)
        elif p.startswith('vendor:'):
            if packages is None:
                obj=json.loads(read('vendor/composer/installed.json'))
                items=obj if isinstance(obj,list) else obj['packages']
                packages={x['name']:x.get('version','') for x in items}
                f.need(len(packages)==len(items),'Metadatos vendor duplicados')
            ok=packages.get(p[7:])==d['version']
        else:raise RuntimeError('Dependencia inesperada')
        results.append(dict(path=p,match=ok))
        print('G23I_DEPENDENCIA '+p+' '+('OK' if ok else 'DIVERGE'),flush=True)
finally:
    if ftp is not None:ftp.close()
    out=Path('resultado-g23i');out.mkdir(exist_ok=True)
    (out/'dependencias.json').write_text(json.dumps(dict(version='V109G23I',remote_writes=0,publication_enabled=False,entries=results),indent=2))
f.need(len(results)==29 and all(x['match'] for x in results),'Dependencias divergentes')
print('G23I_DEPENDENCIAS_OK casos=29 PUBLICACION_BLOQUEADA')
