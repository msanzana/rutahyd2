"""V109 exact-plan local FTPS publisher. Interactive holder authorization only.
No password persistence or export. No generic upload, arbitrary path, SQL, or automatic retry of writes.
"""
import os,sys,pathlib,json,io,ssl,ftplib,time,posixpath,subprocess,uuid,importlib.util
ROOT=pathlib.Path(__file__).resolve().parent
spec=importlib.util.spec_from_file_location('adapter',ROOT/'pub-v109-cierre-local.py')
a=importlib.util.module_from_spec(spec);spec.loader.exec_module(a)
tx=a.tx
from dbadmin_php_publisher_readonly import connect,read,transient,error_info,HOST
def need(v,msg):tx.need(v,msg)
def valid_session(f):
    return isinstance(f.sock,ssl.SSLSocket) and f.host==HOST and f.context.check_hostname and f.context.verify_mode==ssl.CERT_REQUIRED and f._prot_p
def authorize(row,old,new,pending):
    n=row['path'];state=(n,'INTENT') if tx.digest(new)==row['target_sha256'] and tx.digest(old)==row['original_sha256'] else (n,'ROLLBACK_INTENT') if tx.digest(new)==row['original_sha256'] and tx.digest(old)==row['target_sha256'] else None
    need(state is not None and state==pending,'Intento no acreditado')
    need(new is not None or state[1]=='ROLLBACK_INTENT' and row['action']=='crear','Borrado prohibido')
class Transport:
    def __init__(self,pw,rows,guards,ds,journal=None):
        self.pw=pw;self.rows={r['target']:r for r in rows};self.guards=guards;self.ds=ds;self.journal=journal;self.f=None
        self.deps={'/htdocs/api-v2/'+n for n in ds}|{'/htdocs/api-v2/vendor/autoload.php','/htdocs/api-v2/vendor/composer/installed.json'}
        need(not set(self.rows)&self.deps and not set(self.rows)&set(guards),'Rutas superpuestas')
    def close(self):
        if self.f is not None:self.f.close();self.f=None
    def session(self):
        if self.f is None:self.f=connect(self.pw)
        need(valid_session(self.f),'FTPS no acreditado')
        return self.f
    def read(self,path):
        need(path in self.rows or path in self.guards or path in self.deps,'Ruta fuera de plan')
        for i in range(2):
            try:return read(self.session(),path)
            except Exception as e:
                self.close()
                if i or not transient(e):raise
    def dependencies(self):
        for n,h in self.ds.items():
            b=self.read('/htdocs/api-v2/'+n)
            need(b is not None and a.hashlib.sha1(('blob '+str(len(b))+'\0').encode()+b).hexdigest()==h,'Dependencia divergente '+n)
        f=self.session();folder='/htdocs/api-v2/bootstrap/cache';f.cwd(folder);names=[]
        for item in f.nlst():
            item=item.rstrip('/')
            if item in ('.','..',folder+'/.',folder+'/..'):continue
            need('/' not in item or posixpath.dirname(item)==folder,'Cache ambiguo');names.append(posixpath.basename(item))
        need(len(names)==len(set(names)) and not any(n=='config.php' or n.startswith('routes') and n.endswith('.php') for n in names),'Cache divergente')
        b=self.read('/htdocs/api-v2/vendor/autoload.php');need(b and b'<?php' in b,'Autoload')
        obj=json.loads(self.read('/htdocs/api-v2/vendor/composer/installed.json'));items=obj if isinstance(obj,list) else obj['packages'];versions={x['name']:x.get('version','') for x in items}
        need(len(versions)==len(items),'Paquetes duplicados')
        for n,h in [('laravel/framework','13.43.0'),('firebase/php-jwt','7.2.2'),('brick/math','1.0.0')]:need(versions.get(n,'').lstrip('v')==h,'Version '+n)
    def change(self,path,value):
        need(self.journal is not None and not self.journal.uncertain and path in self.rows and path not in self.guards,'Escritura sin autorizacion')
        row=self.rows[path]
        for p,v in self.guards.items():need(self.read(p)==v,'Guarda divergente')
        current=self.read(path);authorize(row,current,value,self.journal.pending)
        f=self.session()
        # No retry of STOR/DELETE. Any ambiguous transfer leaves INTENT pending.
        if value is None:f.delete(path)
        else:f.storbinary('STOR '+path,io.BytesIO(value))
def http(phase):
    p=a.run(['node',str(ROOT/'pub-v109-cierre-http.cjs'),phase],300)
    need(p.returncode==0 and ('V109_HTTP_JWT_OK '+phase).encode() in p.stdout,'HTTP/JWT no acreditado')
def preflight(t,rows,originals,guards):
    for p,v in guards.items():need(t.read(p)==v,'Guarda divergente')
    for r in rows:need(t.read(r['target'])==originals[r['path']],'Original divergente '+r['path'])
    t.dependencies()
    for p,v in guards.items():need(t.read(p)==v,'Guarda cambio')
    http('antes')
def save(p,b):
    with p.open('xb') as f:f.write(b);f.flush();os.fsync(f.fileno())
def test():
    r=dict(path='a',action='crear',original_sha256=None,target_sha256=tx.digest(b'new'))
    authorize(r,None,b'new',('a','INTENT'));authorize(r,b'new',None,('a','ROLLBACK_INTENT'))
    for old,new,p in [(None,b'new',None),(None,b'bad',('a','INTENT')),(b'new',None,('a','INTENT')),(b'new',None,('b','ROLLBACK_INTENT'))]:
        try:authorize(r,old,new,p)
        except RuntimeError:continue
        raise RuntimeError('Guarda no rechazo')
    # Exercise the real change method with an injected in-memory connection.
    class Fake:
        def __init__(self):self.data={'/htdocs/a':None,'/htdocs/guard':b'g'};self.calls=[]
        def storbinary(self,cmd,stream):
            need(cmd=='STOR /htdocs/a','Comando');self.calls.append(cmd);self.data['/htdocs/a']=stream.read()
        def delete(self,path):
            need(path=='/htdocs/a','Borrado');self.calls.append('DELETE');self.data[path]=None
    class Stub:
        pending=None;uncertain=False
    class Fixture(Transport):
        def session(self):return fake
        def read(self,p):return fake.data[p]
    fake=Fake();j=Stub();t=Fixture(None,[dict(r,target='/htdocs/a')],{'/htdocs/guard':b'g'},{},j)
    for path,v in [('/htdocs/a',b'new'),('/htdocs/guard',b'x')]:
        try:t.change(path,v)
        except RuntimeError:continue
        raise RuntimeError('Escritura sin acuse')
    need(not fake.calls,'Sin acuse')
    j.pending=('a','INTENT');t.change('/htdocs/a',b'new')
    j.pending=('a','ROLLBACK_INTENT');t.change('/htdocs/a',None)
    need(fake.calls==['STOR /htdocs/a','DELETE'] and fake.data['/htdocs/a'] is None,'Transferencia/reversion')
    j.uncertain=True;j.pending=('a','INTENT')
    try:t.change('/htdocs/a',b'new')
    except RuntimeError:pass
    else:raise RuntimeError('Intento incierto')
    need(len(fake.calls)==2,'Escritura incierta')
    print('V109_LIVE_GUARDAS_OK; adaptador simulado; sin red ni escritura productiva')
def main():
    if sys.argv[1:]==['test']:test();return
    need(sys.argv[1:]==['preflight'] or sys.argv[1:]==['publish'],'Modo no permitido')
    publish=sys.argv[1:]==['publish']
    import tkinter as tk
    from tkinter import simpledialog,messagebox
    root=tk.Tk();root.withdraw();t=None;pw=None;lock=ROOT/'v109-publicacion.lock';locked=False
    try:
        need(not lock.exists(),'Existe intento pendiente; no repetir')
        rows,originals,targets,guards,ds=a.material()
        pw=simpledialog.askstring('Ruta H&D — FTPS','Clave FTP de InfinityFree. Se usa solo en esta sesion local; no se almacena.',show='*',parent=root)
        if not pw:return
        t=Transport(pw,rows,guards,ds);pw=None
        preflight(t,rows,originals,guards)
        report={'status':'V109_PREFLIGHT_LOCAL_OK','plan':a.PLAN,'backup':a.BACKUP,'package':a.PKG,'files':55,'guards':2,'dependencies':29,'http_jwt':True,'production_writes':0,'epoch':int(time.time())}
        save(ROOT/('v109-preflight-live-'+uuid.uuid4().hex+'.json'),tx.raw(report))
        print(report['status'],flush=True)
        if not publish:
            messagebox.showinfo('Ruta H&D','Preflight correcto. 55 destinos, 2 guardas, 29 dependencias, HTTP y JWT. No se publico.',parent=root);return
        if not messagebox.askyesno('Ruta H&D — autorizacion V109','Preflight correcto. Autoriza publicar exclusivamente los 55 archivos de V109, sin DDL, con respaldo verificado y rollback. Confirma ventana sin otros despliegues ni operaciones de usuarios. Durante el proceso no cierres esta aplicacion. ¿Autorizar ahora?',parent=root):return
        run_id='v109-live-'+uuid.uuid4().hex
        save(lock,tx.raw({'run':run_id,'plan':a.PLAN,'backup':a.BACKUP}));locked=True
        store=a.OneDriveStore(run_id,ROOT/(run_id+'-journal'))
        j=tx.Journal(run_id,a.PLAN,a.BACKUP,store.put_verify)
        body=dict(run=run_id,seq=1,plan=a.PLAN,backup=a.BACKUP,previous='0'*64,state='HOLDER_AUTHORIZATION',package=a.PKG,confirmed_no_concurrent_operations=True,epoch=int(time.time()))
        h=tx.digest(tx.raw(body));need(store.put_verify(1,tx.raw(dict(body,hash=h))) is True,'Autorizacion sin acuse')
        j.seq=1;j.head=h;t.journal=j
        def health(phase):
            t.dependencies();http(phase)
        result=tx.transact(rows,originals,targets,guards,t,j,health)
        result.update(run=run_id,plan=a.PLAN,backup=a.BACKUP,package=a.PKG,epoch=int(time.time()),remote_readback=False)
        save(ROOT/(run_id+'-resultado.json'),tx.raw(result))
        print(result['status'],flush=True)
        if result['status'] in ('TRANSFERENCIA_VERIFICADA','ROLLBACK_VERIFICADO','BLOQUEADO_SIN_ESCRITURAS'):
            lock.unlink();locked=False
        messagebox.showinfo('Ruta H&D',result['status']+'\nCambios intentados: '+str(result['changes'])+'\nRegistros: '+str(result['records']),parent=root)
        if result['status']!='TRANSFERENCIA_VERIFICADA':raise SystemExit(2)
    except Exception as e:
        print('V109_DETENIDO '+json.dumps(error_info(e,'publicacion' if locked else 'preflight')),flush=True)
        if type(e) is RuntimeError:print('CONTROL: '+str(e)[:160],flush=True)
        messagebox.showerror('Ruta H&D','Operacion detenida. '+('No reintentar: existe un intento de publicacion pendiente.' if locked else 'No se realizaron escrituras. Revisar conexion o controles.'),parent=root)
        raise SystemExit(1)
    finally:
        if t is not None:t.close();t.pw=None
        pw=None;root.destroy()
if __name__=='__main__':main()
