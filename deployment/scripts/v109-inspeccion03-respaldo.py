"""V109 inspection incremental backup. Exact fixed candidate; FTPS read-only, no publish.
New tax flag is a candidate only. No SQL or hosting writes.
"""
import pathlib,os,sys,json,hashlib,io,zipfile,uuid,time,subprocess,importlib.util
R=pathlib.Path(__file__).resolve().parent
O=R/'v109-inspeccion-candidato-03'
MAN='6a2da384de8628e82bdd17c5351c04972834dd8be018e10f950b39e18a916629'
BASE='d5fa12895f04e5b65919f51663a9468b323e5fb8c2112115cf2cfbc789005b2f'
PIN='079d315d6fda6fabb47d4f65da56cb708faa52c4401a85fc414f0ea5498fc719'
AUTH='49b7ef5e1f2c47ba54896bedc95e99d2ef0967f1'
def sha(b):return None if b is None else hashlib.sha256(b).hexdigest()
def raw(x):return json.dumps(x,sort_keys=True,separators=(',',':'),ensure_ascii=True).encode()
def need(v,m):
    if not v:raise RuntimeError(m)
def load(n,f):
    s=importlib.util.spec_from_file_location(n,R/f);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
def readjson(p):return json.loads(p.read_bytes())
def save(p,b):
    with p.open('xb') as f:f.write(b);f.flush();os.fsync(f.fileno())
def archive(entries):
    buf=io.BytesIO()
    with zipfile.ZipFile(buf,'w',zipfile.ZIP_DEFLATED) as z:
        for k,v in sorted(entries.items()):
            need(not k.startswith('/') and '..' not in k.split('/') and '\\' not in k,'Ruta ZIP')
            zi=zipfile.ZipInfo(k,(2026,12,6,0,0,0));zi.compress_type=zipfile.ZIP_DEFLATED;z.writestr(zi,v)
    b=buf.getvalue()
    with zipfile.ZipFile(io.BytesIO(b)) as z:need(z.testzip() is None and set(z.namelist())==set(entries) and all(z.read(k)==v for k,v in entries.items()),'ZIP')
    return b
def local():
    b=(O/'manifest.json').read_bytes();need(sha(b)==MAN,'Manifest candidato')
    m=json.loads(b);need(m['production_writes']==0 and len(m['changes'])==15,'Inventario')
    b=(R/'v109-plan-final-1796504794596.json').read_bytes();need(sha(b)==BASE,'Plan historico');old=json.loads(b)
    prior={r['path']:r for r in old['files']}
    z=R/'v109-gh-47708315700-1-objetivos.zip';need(sha(z.read_bytes())==m['base_v109_sha256']=='ca46d4364d1e0670021d23d5c0cde760e51399dbcefd434398bbe9a458486936','Base candidato')
    p='backend/config/productos_impuestos.php'
    with zipfile.ZipFile(z) as f:cfg=f.read('candidato/'+p)
    need(sha(cfg)==prior[p]['target_sha256']=='d9911da12e4e63d7c0b0b0c9e6f30ff27814db2a369dc7c23c49517e229d80b9' and cfg.count(b"'habilitado'=>false")==1,'Guarda impuestos')
    newcfg=cfg.replace(b"'habilitado'=>false",b"'habilitado'=>true")
    need(sha(newcfg)=='6d3bd5da42c47ad5fd722d8ceb47743acc687cc33899eba6f1bf239705eae06e','Candidato activacion')
    targets={};rows=[]
    for r in m['changes']+[dict(path=p,before_sha256=sha(cfg),after_sha256=sha(newcfg),bytes=len(newcfg))]:
        n=r['path'];need(n not in targets and n.startswith(('backend/','frontend/')) and '..' not in n.split('/') and '\\' not in n,'Ruta')
        v=newcfg if n==p else (O/n).read_bytes()
        need(sha(v)==r['after_sha256'] and len(v)==r['bytes'],'Candidato '+n)
        if n in prior:need(r['before_sha256']==prior[n]['target_sha256'],'Base '+n)
        dest=('/htdocs/api-v2/'+n[8:]) if n.startswith('backend/') else ('/htdocs/'+n[9:])
        rows.append(dict(path=n,target=dest,original_sha256=r['before_sha256'],target_sha256=sha(v),action='crear' if r['before_sha256'] is None else 'reemplazar'))
        targets[n]=v
    def order(r):
        n=r['path']
        return (0 if '/Services/' in n else 1 if '/Controllers/' in n else 2 if n=='backend/routes/api.php' else 3 if n==p else 5 if n=='frontend/index.html' else 4,n)
    rows.sort(key=order)
    for i,r in enumerate(rows,1):r['order']=i
    need(len(rows)==16 and sum(r['action']=='crear' for r in rows)==4 and rows[-1]['path']=='frontend/index.html','Orden')
    guard={g['path']:g['actual_sha256'] for g in old['guards']}
    for n in ['backend/app/Services/ImpuestosProducto.php','backend/app/Http/Controllers/ProductoComercialControlador.php','backend/app/Services/AlcanceAjusteInventario.php','backend/app/Services/ContextoCompras.php']:
        guard[prior[n]['target']]=prior[n]['target_sha256']
    guard['/htdocs/assets/js/listados-ui.js']='37aecf7b937eb7bb077516754c9c3f06cc19a2f20644d2592d1886a3f226220c'
    need(not set(guard)&{r['target'] for r in rows},'Guardas solapadas')
    deps=(R/'v109-dependencies-pins.json').read_bytes();need(sha(deps)=='05a2e9b28718f3631fb95833eda129ed6c9a3a10b5c2f2cffff6393afb5bf613','Dependencias')
    ds=json.loads(deps)['dependencies']
    plan=dict(version='V109-INSPECCION-03',manifest_sha256=MAN,base_plan_sha256=BASE,files=rows,guards=guard,dependencies_sha256=sha(deps),publication_enabled=False,tax_activation_candidate=True,tax_activation_requires_integration=True,ddl_changes=0)
    data=raw(plan);pkg=archive({'MANIFIESTO.json':data,**{'candidato/'+k:v for k,v in targets.items()}})
    return plan,data,pkg,ds
def materialize(data,pkg):
    for path,b in [(R/'v109-inspeccion03-plan-16.json',data),(R/'v109-inspeccion03-objetivos-16.zip',pkg)]:
        if path.exists():need(path.read_bytes()==b,'Archivo divergente '+path.name)
        else:save(path,b)
def main():
    plan,data,pkg,ds=local();materialize(data,pkg)
    print('V109_INSPECCION_PLAN_16_OK '+sha(data)+' PACKAGE '+sha(pkg),flush=True)
    if sys.argv[1:]==['prepare']:return
    need(sys.argv[1:]==['backup'],'Modo')
    need(not any((R/n).exists() for n in ['v109-publicacion.lock','v109-continuacion.lock','v109-inspeccion-publicacion.lock']),'Publicacion pendiente')
    import tkinter as tk
    from tkinter import simpledialog,messagebox
    root=tk.Tk();root.withdraw();t=None;pw=None;stage='AUTENTICACION'
    live=load('live','pub-v109-cierre-live.py')
    from dbadmin_php_publisher_readonly import error_info
    class ReadOnly(live.Transport):
        def change(self,*args):raise RuntimeError('Escritura prohibida')
    try:
        pw=simpledialog.askstring('Ruta H&D — respaldo correcciones V109','Ingrese clave FTP de InfinityFree para respaldar 16 destinos. Solo lectura; no se publicara ni se activaran impuestos.',show='*',parent=root)
        if not pw:print('RESPALDO_CANCELADO',flush=True);return
        t=ReadOnly(pw,plan['files'],dict.fromkeys(plan['guards']),ds);pw=None
        stage='LECTURA';originals={};guards={}
        for r in plan['files']:
            b=t.read(r['target']);need(sha(b)==r['original_sha256'],'Original divergente '+r['path'])
            originals[r['path']]=b;print('RESPALDO_LECTURA_OK '+r['path'],flush=True)
        for p,h in plan['guards'].items():
            b=t.read(p);need(sha(b)==h,'Guarda divergente '+p);guards[p]=b
        t.dependencies();live.http('despues')
        for r in plan['files']:need(t.read(r['target'])==originals[r['path']],'Cambio durante lectura')
        for p,b in guards.items():need(t.read(p)==b,'Guarda cambio')
        t.close();t.pw=None
        run=uuid.uuid4().hex
        meta=dict(run=run,plan_sha256=sha(data),package_sha256=sha(pkg),files=plan['files'],guards=plan['guards'],epoch=int(time.time()),production_writes=0)
        clear=archive({'MANIFIESTO.json':raw(meta),**{'originales/'+k:v for k,v in originals.items() if v is not None},**{'guardas/'+k.lstrip('/'):v for k,v in guards.items()}})
        h=sha(clear)
        stage='CIFRADO';cust=load('cust','v109-custodia-dpapi.py');c=cust.load(cust.DIR);need(c['public_key_sha256']==PIN,'Custodia')
        helper=R/'v109-inspeccion-cifrado.cjs';cmd=['node',str(helper)]
        enc=subprocess.run(cmd+['encrypt'],input=clear,capture_output=True,timeout=60,creationflags=0x08000000)
        need(enc.returncode==0,'Cifrado detenido')
        e=json.loads(enc.stdout);need(e['original_sha256']==h and e['original_bytes']==len(clear) and e['public_key_sha256']==PIN,'Sobre')
        folder=pathlib.Path(os.environ['OneDrive'])/'Ruta H&D - Respaldos privados'/'02 - Archivos de aplicacion cifrados'
        out=folder/('RutaHD-V109-inspeccion-'+run+'.cifrado.json');save(out,enc.stdout);eh=sha(enc.stdout)
        stage='RECUPERACION';phrase=bytearray(cust.dpapi((cust.DIR/cust.BLOB).read_bytes(),False));packet=None
        try:
            packet=bytearray(raw(dict(file=out.name,hash=eh,original=h,phrase=phrase.decode('ascii'),authorization=AUTH)))
            q=subprocess.run(cmd+['verify'],input=packet,capture_output=True,timeout=120,creationflags=0x08000000)
        finally:
            phrase[:]=b'\0'*len(phrase)
            if packet is not None:packet[:]=b'\0'*len(packet)
        need(q.returncode==0,'Recuperacion detenida');v=json.loads(q.stdout)
        need(v['status']=='V109_INSPECCION_RECUPERACION_OK' and v['sha256']==h and v['bytes']==len(clear),'Recuperacion divergente')
        del clear,originals,guards
        stage='CUSTODIA';m=load('prep','v109-preparar-publicacion.py');m.sync(out,eh)
        report=dict(status='V109_INSPECCION_RESPALDO_REAL_OK',run=run,plan_sha256=sha(data),package_sha256=sha(pkg),backup_sha256=eh,original_zip_sha256=h,backup_file=out.name,files=16,originals=12,absences=4,guards=7,dependencies=29,cloud_sync=True,remote_readback=False,private_key_recovery_verified=True,emergency_recovery_deferred=True,publication_enabled=False,production_writes=0,epoch=int(time.time()))
        save(R/('v109-inspeccion-respaldo-'+run+'.json'),raw(report));print(report['status'],flush=True)
        messagebox.showinfo('Ruta H&D','Respaldo de correcciones verificado. No se realizaron escrituras productivas.',parent=root)
    except Exception as e:
        print('V109_INSPECCION_RESPALDO_DETENIDO '+json.dumps(error_info(e,stage)),flush=True)
        if type(e) is RuntimeError:print('CONTROL '+str(e)[:180],flush=True)
        messagebox.showerror('Ruta H&D','Respaldo detenido. No se realizaron escrituras productivas.',parent=root)
        raise SystemExit(1)
    finally:
        if t is not None:t.close();t.pw=None
        pw=None;root.destroy()
if __name__=='__main__':main()
