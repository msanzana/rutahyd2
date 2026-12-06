"""Draft V109 DPAPI importer. No FTPS, SQL, credentials prompt or production writes.
Requires the exact trusted GitHub artifact descriptor installed by authorized integration.
The local DPAPI secret never leaves the local process tree. No decrypted originals on disk.
"""
import pathlib,os,sys,json,io,zipfile,subprocess,time,importlib.util
ROOT=pathlib.Path(__file__).resolve().parent
PIN='079d315d6fda6fabb47d4f65da56cb708faa52c4401a85fc414f0ea5498fc719'
PLAN='d5fa12895f04e5b65919f51663a9468b323e5fb8c2112115cf2cfbc789005b2f'
MAX=16*1024*1024
REPO='msanzana/rutahyd2'
def need(ok,msg):
    if not ok:raise RuntimeError(msg)
def module(name,filename):
    s=importlib.util.spec_from_file_location(name,ROOT/filename)
    m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
def readjson(p):return json.loads(p.read_bytes())
def hexsha(v):return isinstance(v,str) and len(v)==64 and all(c in '0123456789abcdef' for c in v)
def gitsha(v):return isinstance(v,str) and len(v)==40 and all(c in '0123456789abcdef' for c in v)
def digits(v):return isinstance(v,str) and v.isascii() and v.isdigit() and 1<=len(v)<=24
def entries(z,names):
    a=z.infolist()
    need(len(a)==len(names) and set(z.namelist())==names,'Inventario ZIP divergente')
    need(all(not i.is_dir() and not i.flag_bits&1 and 0<=i.file_size<=MAX for i in a) and sum(i.file_size for i in a)<=MAX,'Limite ZIP')
    need(z.testzip() is None,'CRC ZIP')
def main():
    prep=module('v109_prep','v109-preparar-renovacion.py');m=prep.m
    c=module('v109_custody','v109-custodia-dpapi.py')
    plan,ds,reconcile,pairs,targets=m.contract()
    need(m.PLAN_SHA==PLAN and len(plan['files'])==55 and len(plan['guards'])==2 and len(ds)==23,'Contrato local')
    if sys.argv[1:]==['test-contract']:
        print('DPAPI_IMPORTADOR_CONTRATO_OK; sin red ni secretos');return
    need(not sys.argv[1:],'Modo no permitido')
    custody=c.load(c.DIR);e=readjson(c.DIR/'emergencia-verificada.json')
    need(custody['public_key_sha256']==PIN and e.get('status')=='V109_DPAPI_EMERGENCIA_VERIFICADA' and e.get('public_key_sha256')==PIN and e.get('pem_sha256')==custody['files'][c.PRIV] and e.get('portable_reopened') is True and e.get('password_manager_reentry_matched') is True,'Custodia de emergencia no acreditada')
    # Trusted descriptor comes from authenticated GitHub run/artifact metadata, not from ZIP itself.
    d=readjson(ROOT/'centro-dpapi-artefacto-autorizado.json')
    need(d.get('repository')==REPO and d.get('branch')=='main' and d.get('event')=='workflow_dispatch' and d.get('conclusion')=='success' and d.get('workflow_path')=='.github/workflows/rutahd-respaldo-dpapi-v109.yml','Origen no acreditado')
    run,attempt,artifact=d['run_id'],d['attempt'],d['artifact_id']
    need(all(digits(x) for x in (run,attempt,artifact)) and d['artifact_name']=='rutahd-v109-dpapi-'+run and d.get('expired') is False and hexsha(d['archive_sha256']) and gitsha(d['workflow_blob_sha']) and gitsha(d['head_sha']) and d['public_key_sha256']==PIN and d['plan_sha256']==PLAN,'Descriptor divergente')
    need(isinstance(d['archive_bytes'],int) and 0<d['archive_bytes']<=MAX,'Tamano')
    folder=pathlib.Path(os.environ['OneDrive'])/'Ruta H&D - Respaldos privados'/'02 - Archivos de aplicacion cifrados'
    a=folder/('RutaHD-GitHub-'+run+'-artefacto-dpapi-cifrado.zip')
    need(a.stat().st_size==d['archive_bytes'],'Tamano artefacto')
    data=a.read_bytes();need(m.sha(data)==d['archive_sha256'],'SHA artefacto')
    with zipfile.ZipFile(io.BytesIO(data)) as z:
        entries(z,{'respaldo.cifrado.json','resultado.json'})
        encrypted=z.read('respaldo.cifrado.json');r=json.loads(z.read('resultado.json'))
    expected=set(ds)|{'routes/api.php','bootstrap/cache/config-routes','vendor/autoload.php','vendor:laravel/framework','vendor:firebase/php-jwt','vendor:brick/math'}
    need(r['status']=='V109_RESPALDO_GITHUB_CIFRADO_OK' and r['run']=='v109-gh-'+run+'-'+attempt and r['plan_sha256']==PLAN and r['ddl55_verified'] is True and r['files']==plan['files'] and r['guards']==plan['guards'] and len(r['dependencies'])==29 and set(r['dependencies'])==expected and r['publication_enabled'] is False and r['remote_writes']==0,'Resultado divergente')
    need(r['backup_originals']==35 and r['backup_absences']==20 and r['public_key_sha256']==PIN and r['backup_sha256']==m.sha(encrypted) and hexsha(r['original_zip_sha256']),'Sobre divergente')
    env=json.loads(encrypted)
    need(env['public_key_sha256']==PIN and env['original_sha256']==r['original_zip_sha256'],'Contrato sobre')
    backup=folder/('RutaHD-GitHub-'+run+'-respaldo-dpapi.cifrado.json')
    if backup.exists():need(backup.read_bytes()==encrypted,'Custodia divergente')
    else:m.save(backup,encrypted)
    need(m.sha(backup.read_bytes())==r['backup_sha256'],'Relectura custodia')
    phrase=bytearray(c.dpapi((c.DIR/c.BLOB).read_bytes(),False))
    packet=None
    try:
        packet=bytearray(m.raw({'run':run,'hash':r['backup_sha256'],'phrase':phrase.decode('ascii')}))
        p=subprocess.run(['node',str(ROOT/'v109-decrypt-dpapi.cjs')],input=packet,capture_output=True,timeout=120,creationflags=0x08000000)
    finally:
        phrase[:]=b'\0'*len(phrase)
        if packet is not None:packet[:]=b'\0'*len(packet)
    need(p.returncode==0,'Descifrado local no acreditado')
    clear=p.stdout;need(m.sha(clear)==r['original_zip_sha256'],'ZIP original divergente')
    meta={k:r[k] for k in ('run','plan_sha256','ddl55_verified','files','guards','dependencies','publication_enabled','remote_writes')}
    names={'MANIFIESTO.json'}|{'originales/'+x['path'] for x in plan['files'] if x['original_sha256'] is not None}|{'guardas/'+g['path'].lstrip('/') for g in plan['guards']}
    with zipfile.ZipFile(io.BytesIO(clear)) as z:
        need(len(names)==38,'Inventario esperado')
        entries(z,names);need(json.loads(z.read('MANIFIESTO.json'))==meta,'Manifiesto divergente')
        for x in plan['files']:
            n=x['path'];old=z.read('originales/'+n) if x['original_sha256'] is not None else None
            need(m.digest(old)==x['original_sha256'],'Original divergente')
            if x['requires_reproduction']:
                need(n in ('backend/routes/api.php','frontend/index.html'),'Ruta reconciliacion no autorizada')
                kind='routes' if n=='backend/routes/api.php' else 'index'
                base,cand=pairs[kind]
                targets[n]=reconcile.route_patch(old,base,cand) if kind=='routes' else reconcile.index_patch(old,cand)
            need(m.sha(targets[n])==x['target_sha256'],'Objetivo divergente')
        for g in plan['guards']:need(m.sha(z.read('guardas/'+g['path'].lstrip('/')))==g['actual_sha256'],'Guarda divergente')
    del clear,p
    need(set(targets)=={x['path'] for x in plan['files']},'Inventario objetivos')
    pkg=ROOT/(r['run']+'-objetivos.zip')
    package={'MANIFIESTO.json':m.raw(meta),**{'candidato/'+n:v for n,v in targets.items()}}
    if pkg.exists():
        with zipfile.ZipFile(pkg) as z:
            entries(z,set(package));need(all(z.read(n)==v for n,v in package.items()),'Paquete previo divergente')
    else:m.save(pkg,m.archive(package))
    with zipfile.ZipFile(pkg) as z:
        entries(z,set(package));need(all(z.read(n)==v for n,v in package.items()),'Relectura paquete')
    def cloud(path,h):
        q=subprocess.run(['powershell.exe','-NoProfile','-NonInteractive','-File',str(ROOT/'dbadmin-cloud-check.ps1'),'-FilePath',str(path),'-ExpectedSha256',h],capture_output=True,timeout=30,creationflags=0x08000000)
        need(q.returncode==0,'Consulta OneDrive detenida')
        x=json.loads(q.stdout);need(x.get('in_sync') is True and x.get('sha256')==h,'Sincronizacion pendiente')
        return x
    cloud(backup,r['backup_sha256']);cloud(a,d['archive_sha256'])
    evidence={'status':'V109_DPAPI_RESPALDO_REAL_RECUPERADO_OK','run':r['run'],'github_run_id':run,'github_artifact_id':artifact,'archive_sha256':d['archive_sha256'],'backup_sha256':r['backup_sha256'],'original_zip_sha256':r['original_zip_sha256'],'public_key_sha256':PIN,'plan_sha256':PLAN,'originals':35,'absences':20,'guards':2,'dependencies':29,'targets':55,'target_package':pkg.name,'target_package_sha256':m.sha(pkg.read_bytes()),'cloud_sync':True,'remote_readback':False,'private_key_recovery_verified':True,'publication_enabled':False,'production_writes':0,'observed_at_epoch':int(time.time())}
    out=ROOT/(r['run']+'-dpapi-recuperado-'+str(time.time_ns())+'.json');m.save(out,m.raw(evidence))
    print(evidence['status'])
if __name__=='__main__':
    try:main()
    except Exception:
        print('IMPORTACION_DPAPI_DETENIDA; revisar controles locales; sin escrituras productivas')
        sys.exit(1)
