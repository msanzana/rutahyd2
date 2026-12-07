"""Exact inspection-03 publication. Local authorization; never generic upload.
All changes tied to pinned candidate, recovered backup and successful isolated CI.
"""
import pathlib,sys,os,json,io,zipfile,uuid,time,subprocess,importlib.util
R=pathlib.Path(__file__).resolve().parent
PLAN='d56d1cba5f44c77e2cf358afc4fadd3dbac0c5919542a9a4fc6bc0393cd36f4c'
PKG='6823fb3b237ef94a7376482dda3f86879bb5534f002f383dc696398f313c20c0'
BACKUP='851145f062bf1ac5182bd2e17de390da550517334b96215a314ed157e0e51931'
ORIGINAL='76aef75249b0bd0948a633fc46d7599a6086b2257ae781d0a64ae290eb778655'
BRUN='0ed66241b2004573b05847869cc0f7d9'
CI=dict(run=47744698323,job=146383711911,head='4076f7ca9838bf84aa747461e90213295dd9f700',workflow_blob='12706e9393008850d963973a023f5e2df3c858b9',status='success')
def load(n,f):
    s=importlib.util.spec_from_file_location(n,R/f);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
live=load('live','pub-v109-cierre-live.py');tx=live.tx;a=live.a
prep=load('prep03','v109-inspeccion03-respaldo.py')
from dbadmin_php_publisher_readonly import error_info
need=tx.need;sha=tx.digest;raw=tx.raw;save=live.save
def readjson(p):return json.loads(p.read_bytes())
def material():
    plan,b,pkg,ds=prep.local()
    need(sha(b)==PLAN and sha(pkg)==PKG and (R/'v109-inspeccion03-plan-16.json').read_bytes()==b and (R/'v109-inspeccion03-objetivos-16.zip').read_bytes()==pkg,'Plan o paquete divergente')
    e=readjson(R/('v109-inspeccion-respaldo-'+BRUN+'.json'))
    need(e['status']=='V109_INSPECCION_RESPALDO_REAL_OK' and e['run']==BRUN and e['plan_sha256']==PLAN and e['package_sha256']==PKG and e['backup_sha256']==BACKUP and e['original_zip_sha256']==ORIGINAL and e['cloud_sync'] is True and e['private_key_recovery_verified'] is True and e['production_writes']==0 and e['publication_enabled'] is False and [e[k] for k in ('files','originals','absences','guards','dependencies')]==[16,12,4,7,29],'Evidencia')
    name='RutaHD-V109-inspeccion-'+BRUN+'.cifrado.json';need(e['backup_file']==name,'Sobre')
    path=pathlib.Path(os.environ['OneDrive'])/'Ruta H&D - Respaldos privados'/'02 - Archivos de aplicacion cifrados'/name
    need(sha(path.read_bytes())==BACKUP,'Respaldo')
    c=load('cust','v109-custodia-dpapi.py');meta=c.load(c.DIR);need(meta['public_key_sha256']==prep.PIN,'Custodia')
    phrase=bytearray(c.dpapi((c.DIR/c.BLOB).read_bytes(),False));packet=None
    try:
        packet=bytearray(raw(dict(file=name,hash=BACKUP,original=ORIGINAL,phrase=phrase.decode('ascii'),authorization=prep.AUTH)))
        z=subprocess.run(['node',str(R/'v109-inspeccion03-recuperar.cjs'),'recover-inspeccion03'],input=packet,capture_output=True,timeout=120,creationflags=0x08000000)
    finally:
        phrase[:]=b'\0'*len(phrase)
        if packet is not None:packet[:]=b'\0'*len(packet)
    need(z.returncode==0 and sha(z.stdout)==ORIGINAL,'Recuperacion')
    rows=plan['files'];g=plan['guards']
    expected={'MANIFIESTO.json'}|{'originales/'+r['path'] for r in rows if r['original_sha256'] is not None}|{'guardas/'+p.lstrip('/') for p in g}
    def entries(f,n):need(len(f.namelist())==len(n) and set(f.namelist())==n and f.testzip() is None,'Inventario ZIP')
    with zipfile.ZipFile(io.BytesIO(z.stdout)) as f:
        entries(f,expected);m=json.loads(f.read('MANIFIESTO.json'))
        need(m['run']==BRUN and m['plan_sha256']==PLAN and m['package_sha256']==PKG and m['files']==rows and m['guards']==g and m['production_writes']==0,'Manifiesto respaldo')
        originals={r['path']:None if r['original_sha256'] is None else f.read('originales/'+r['path']) for r in rows}
        guards={p:f.read('guardas/'+p.lstrip('/')) for p in g}
    del z
    with zipfile.ZipFile(io.BytesIO(pkg)) as f:
        entries(f,{'MANIFIESTO.json'}|{'candidato/'+r['path'] for r in rows});need(f.read('MANIFIESTO.json')==b,'Manifiesto objetivos')
        targets={r['path']:f.read('candidato/'+r['path']) for r in rows}
    need(all(sha(guards[p])==h for p,h in g.items()),'Guardas')
    validate(rows,originals,targets,guards)
    q=a.run(['powershell.exe','-NoProfile','-NonInteractive','-File',str(R/'dbadmin-cloud-check.ps1'),'-FilePath',str(path),'-ExpectedSha256',BACKUP],40)
    need(q.returncode==0,'Custodia');v=json.loads(q.stdout);need(v.get('in_sync') is True and v.get('sha256')==BACKUP,'Custodia pendiente')
    return rows,originals,targets,guards,ds
def validate(rows,o,v,g):
    n=[r['path'] for r in rows];p=[r['target'] for r in rows]
    need(len(rows)==len(set(n))==len(set(p))==16 and set(n)==set(o)==set(v) and len(g)==7 and not set(p)&set(g),'Inventario')
    need([r['order'] for r in rows]==list(range(1,17)) and n[5]=='backend/routes/api.php' and n[6]=='backend/config/productos_impuestos.php' and n[-1]=='frontend/index.html' and all(x.startswith('backend/') for x in n[:7]) and all(x.startswith('frontend/') for x in n[7:]),'Orden')
    for r in rows:
        k=r['path'];need(sha(o[k])==r['original_sha256'] and sha(v[k])==r['target_sha256'] and isinstance(v[k],bytes) and r['action']==('crear' if o[k] is None else 'reemplazar'),'Bytes')
    need(sum(x is None for x in o.values())==4,'Ausencias')
class Fresh(live.Transport):
    def change(self,p,v):
        # Fresh connection after every durable journal wait, no retry of writes.
        self.close()
        try:super().change(p,v)
        finally:self.close()
def http(phase):
    q=a.run(['node',str(R/'v109-inspeccion03-http.cjs'),phase],300)
    count=9 if phase=='despues' else 7
    need(q.returncode==0 and ('V109_INSPECCION03_HTTP_JWT_OK '+phase+' FRONT='+str(count)).encode() in q.stdout,'HTTP/JWT no acreditado')
def guard(t,g):
    for p,b in g.items():need(t.read(p)==b,'Guarda divergente')
def audit(t,rows,data,g):
    guard(t,g)
    for r in rows:need(t.read(r['target'])==data[r['path']],'Destino divergente '+r['path'])
    t.dependencies();guard(t,g)
def mark(j,state,**extra):
    need(not j.uncertain and j.pending is None,'Journal pendiente')
    d=dict(run=j.run,seq=j.seq+1,plan=j.plan,backup=j.backup,previous=j.head,state=state,package=PKG,**extra)
    h=sha(raw(d));j.uncertain=True;need(j.put_verify(j.seq+1,raw(dict(d,hash=h))) is True,'Acuse no acreditado');j.seq+=1;j.head=h;j.uncertain=False
def execute(t,rows,o,v,g,j,health):
    validate(rows,o,v,g);done=[];attempts=0;stage='PREFLIGHT'
    def change(r,old,new,rollback=False):
        nonlocal attempts
        p=r['target'];guard(t,g);need(t.read(p)==old,'Cambio previo '+r['path'])
        j.record('ROLLBACK_INTENT' if rollback else 'INTENT',r,old,new)
        t.close();guard(t,g);need(t.read(p)==old,'Cambio posterior al acuse')
        attempts+=1;t.change(p,new);need(t.read(p)==new,'Cotejo posterior '+r['path'])
        j.record('RESTORED' if rollback else 'VERIFIED',r,old,new)
        print('INSPECCION03_VERIFICADO '+r['path'],flush=True)
    def report(status,**extra):return dict(status=status,changes=attempts,verified_files=len(done),records=j.seq,head=j.head,stage=stage,**extra)
    try:
        audit(t,rows,o,g);health('antes');stage='TRANSFERENCIA'
        for r in rows:
            n=r['path'];change(r,o[n],v[n]);done.append(r)
        stage='POSTVERIFICACION';audit(t,rows,v,g);health('despues');audit(t,rows,v,g)
        mark(j,'COMPLETE',verified_files=16,ci=CI)
        return report('TRANSFERENCIA_VERIFICADA')
    except Exception as e:
        err=error_info(e,stage)
        if type(e) is RuntimeError:err['control']=str(e)[:160]
        print('INSPECCION03_FALLO '+json.dumps(err),flush=True)
        if j.uncertain or j.pending is not None:return report('DETENIDO_INTENTO_INCIERTO',error=err)
        if not done:return report('BLOQUEADO_SIN_ESCRITURAS',error=err)
        try:
            for r in reversed(done):
                n=r['path'];change(r,v[n],o[n],True)
            audit(t,rows,o,g);health('restaurado');mark(j,'ROLLBACK_COMPLETE',verified_originals=16);done.clear()
            return report('ROLLBACK_VERIFICADO',error=err)
        except Exception as e:
            return report('ROLLBACK_DETENIDO',error=err,rollback_error=error_info(e,'rollback'))
def test():
    p,b,pk,ds=prep.local();need(sha(b)==PLAN and sha(pk)==PKG,'Plan')
    rows=[];o={};v={}
    for r in p['files']:
        n=r['path'];o[n]=None if r['action']=='crear' else ('old:'+n).encode();v[n]=('new:'+n).encode();rows.append(dict(r,original_sha256=sha(o[n]),target_sha256=sha(v[n])))
    g={k:k.encode() for k in p['guards']}
    class T(tx.MemoryTransport):
        def close(self):pass
        def dependencies(self):pass
    for label,af,wf,hf,status,w,rec in [('success',0,0,False,'TRANSFERENCIA_VERIFICADA',16,34),('rollback',0,0,True,'ROLLBACK_VERIFICADO',32,66),('ack',6,0,False,'DETENIDO_INTENTO_INCIERTO',2,5),('write',0,3,False,'DETENIDO_INTENTO_INCIERTO',3,6),('complete_ack',34,0,False,'DETENIDO_INTENTO_INCIERTO',16,33)]:
        t=T(rows,o,g,wf);chain=[]
        def ack(i,b):
            if i==af:return False
            need(i==len(chain)+1,'Secuencia');chain.append(b);return True
        j=tx.Journal(label,PLAN,BACKUP,ack);mark(j,'HOLDER_AUTHORIZATION',ci=CI)
        def health(phase):
            if hf and phase=='despues':raise RuntimeError('Fixture HTTP')
        result=execute(t,rows,o,v,g,j,health)
        need((result['status'],t.writes,j.seq)==(status,w,rec),'Fixture '+label+' '+str(result))
        prev='0'*64
        for i,b in enumerate(chain,1):
            r=json.loads(b);h=r.pop('hash');need(r['seq']==i and r['previous']==prev and sha(raw(r))==h,'Cadena');prev=h
        need(prev==j.head,'Cabeza')
        if label in ('success','rollback'):audit(t,rows,v if label=='success' else o,g)
        print('INSPECCION03_FIXTURE_OK '+label,flush=True)
def main():
    if sys.argv[1:]==['test']:test();return
    need(sys.argv[1:] in (['material'],['publish']),'Modo')
    rows,o,v,g,ds=material();print('INSPECCION03_MATERIAL_OK 16 destinos; respaldo recuperado; custodia acreditada',flush=True)
    if sys.argv[1:]==['material']:return
    import tkinter as tk
    from tkinter import simpledialog,messagebox
    root=tk.Tk();root.withdraw();t=None;pw=None;lock=R/'v109-inspeccion-publicacion.lock';locked=False;run=None
    try:
        need(not any((R/n).exists() for n in ['v109-publicacion.lock','v109-continuacion.lock','v109-inspeccion-publicacion.lock']),'Publicacion pendiente')
        pw=simpledialog.askstring('Ruta H&D — publicar correcciones V109','Ingrese clave FTP. Se verificaran los 16 destinos; no se almacena la clave.',show='*',parent=root)
        if not pw:return
        t=Fresh(pw,rows,g,ds);pw=None;audit(t,rows,o,g);http('antes')
        report=dict(status='INSPECCION03_PREFLIGHT_OK',plan=PLAN,backup=BACKUP,package=PKG,ci=CI,files=16,guards=7,dependencies=29,production_writes=0,epoch=int(time.time()))
        save(R/('v109-inspeccion03-preflight-'+uuid.uuid4().hex+'.json'),raw(report));print(report['status'],flush=True)
        if not messagebox.askyesno('Ruta H&D — autorizar correcciones V109','Autoriza los 16 archivos de inspeccion 03, incluidos impuestos y Excel/PDF de stock, sin DDL ni DML. El nombre del impuesto 48 conserva su errata (tasa y codigo intactos); se acepta pendiente de correccion nominal. Confirma que no hay usuarios operando ni otros despliegues. ¿Publicar ahora?',parent=root):return
        run='v109-inspeccion03-'+uuid.uuid4().hex
        save(lock,raw(dict(run=run,plan=PLAN,backup=BACKUP,package=PKG)));locked=True
        store=a.OneDriveStore(run,R/(run+'-journal'));j=tx.Journal(run,PLAN,BACKUP,store.put_verify);t.journal=j
        mark(j,'HOLDER_AUTHORIZATION',ci=CI,confirmed_no_concurrent_operations=True,tax_activation=True,tax48_nominal_deferred=True,epoch=int(time.time()))
        result=execute(t,rows,o,v,g,j,http);result.update(run=run,plan=PLAN,backup=BACKUP,package=PKG,ci=CI,epoch=int(time.time()),remote_readback=False)
        save(R/(run+'-resultado.json'),raw(result));print(result['status'],flush=True)
        if result['status'] in ('TRANSFERENCIA_VERIFICADA','ROLLBACK_VERIFICADO','BLOQUEADO_SIN_ESCRITURAS'):
            lock.rename(R/(run+'-lock-historico.json'));locked=False
        messagebox.showinfo('Ruta H&D',result['status']+'\nCambios intentados: '+str(result['changes'])+'\nRegistros: '+str(result['records']),parent=root)
        if result['status']!='TRANSFERENCIA_VERIFICADA':raise SystemExit(2)
    except Exception as e:
        info=error_info(e,'publicacion' if locked else 'preflight');print('INSPECCION03_DETENIDA '+json.dumps(info),flush=True)
        if type(e) is RuntimeError:print('CONTROL '+str(e)[:160],flush=True)
        messagebox.showerror('Ruta H&D','Operacion detenida. '+('No reintentar; conservar bloqueo.' if locked else 'No se realizaron escrituras productivas.'),parent=root);raise SystemExit(1)
    finally:
        if t is not None:t.close();t.pw=None
        pw=None;root.destroy()
if __name__=='__main__':main()
