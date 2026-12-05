"""G23H: guarded transfer adapter and write-ahead protocol, loopback only.
A production writer and durable independent store must be separately authorized.
"""
import ftplib,ssl,io,os,json,hashlib,tempfile,subprocess,threading,secrets,sys,importlib.util
from pathlib import Path
def load(name):
    s=importlib.util.spec_from_file_location(name,Path(__file__).with_name(name+'.py'))
    m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
reader=load('pub-v109g23f-adapter')
def need(ok,msg):
    if not ok:raise RuntimeError(msg)
def raw(x):return json.dumps(x,sort_keys=True,separators=(',',':')).encode()
def sha(b):return hashlib.sha256(b).hexdigest()
def digest(b):return None if b is None else sha(b)
PLAN=reader.PIN
BACKUP='c1fc4b5a6d06d8aa5021b1955d8680986b843ed2de9df28009b68a13539c6de7'

class Journal:
    def __init__(self,run,rows,store):
        self.run=run;self.rows=rows;self.store=store;self.seq=0;self.head='0'*64
    def append(self,state,row,before,after):
        need(row in self.rows,'Fila fuera de plan')
        body=dict(run=self.run,plan=PLAN,backup=BACKUP,seq=self.seq+1,previous=self.head,state=state,path=row['path'],before=digest(before),after=digest(after),synthetic=True)
        rec=dict(body,hash=sha(raw(body)));data=raw(rec)
        # A write is not authorized until immutable put AND independent read-back agree.
        key=f"{self.run}-{self.seq+1:04d}"
        self.store.put(key,data)
        need(self.store.get(key)==data,'Confirmacion durable no coincide')
        self.seq+=1;self.head=rec['hash']
        return self.head

class FixtureStore:
    """Separate directory and process, NOT a production durable provider."""
    def __init__(self,root):self.root=root
    def put(self,key,data):
        p=self.root/key
        with open(p,'xb') as f:f.write(data);f.flush();os.fsync(f.fileno())
        fd=os.open(self.root,os.O_DIRECTORY);os.fsync(fd);os.close(fd)
    def get(self,key):
        return subprocess.check_output([sys.executable,'-c','import sys;sys.stdout.buffer.write(open(sys.argv[1],"rb").read())',str(self.root/key)],timeout=10)

class Writer:
    def __init__(self,ftp,port,rows,guards,journal):
        self.ftp=ftp;self.port=port;self.rows=rows;self.guards=guards;self.journal=journal;self.writes=0
        self.allowed={r['remote'] for r in rows}|set(guards)
    def local(self):
        f=self.ftp
        need(isinstance(f.sock,ssl.SSLSocket) and f.sock.getpeername()==('127.0.0.1',self.port) and f.context.check_hostname and f.context.verify_mode==ssl.CERT_REQUIRED and f._prot_p,'Solo FTPS loopback verificado')
    def read(self,path):
        self.local();return reader.Reader(self.ftp,self.allowed).read(path)
    def check_guards(self):
        for p,b in self.guards.items():need(self.read(p)==b,'Proteccion alterada')
    def change(self,row,old,new,rollback=False):
        self.local()
        need(row in self.rows and row['remote'] not in self.guards,'Destino no autorizado')
        a,b=(row['after_sha256'],row['before_sha256']) if rollback else (row['before_sha256'],row['after_sha256'])
        need(digest(old)==a and digest(new)==b,'Bytes fuera de contrato')
        need(new is not None or rollback and row['action']=='crear','Borrado prohibido')
        self.check_guards()
        need(self.read(row['remote'])==old,'Original modificado')
        self.journal.append('ROLLBACK_INTENT' if rollback else 'INTENT',row,old,new)
        # Recheck after durable acknowledgment to reduce the race window.
        self.check_guards();need(self.read(row['remote'])==old,'Cambio posterior a checkpoint')
        if new is None:self.ftp.delete(row['remote'])
        else:self.ftp.storbinary('STOR '+row['remote'],io.BytesIO(new))
        self.writes+=1
        need(self.read(row['remote'])==new,'Cotejo posterior fallo')
        self.journal.append('RESTORED' if rollback else 'VERIFIED',row,old,new)

def verify_chain(root,run,rows):
    paths=sorted(root.glob(run+'-*'));prev='0'*64;pending=None
    for i,p in enumerate(paths,1):
        rec=json.loads(p.read_bytes());body={k:v for k,v in rec.items() if k!='hash'}
        need(rec['hash']==sha(raw(body)) and body['previous']==prev and body['seq']==i and p.name==f'{run}-{i:04d}','Cadena alterada')
        need(body['run']==run and body['plan']==PLAN and body['backup']==BACKUP and body['synthetic'] is True,'Vinculo invalido')
        row=next((r for r in rows if r['path']==body['path']),None);need(row is not None,'Ruta no permitida')
        state=body['state']
        need(state in ('INTENT','VERIFIED','ROLLBACK_INTENT','RESTORED'),'Estado invalido')
        expected=(row['before_sha256'],row['after_sha256']) if state in ('INTENT','VERIFIED') else (row['after_sha256'],row['before_sha256'])
        need((body['before'],body['after'])==expected,'Huellas distintas')
        if state in ('INTENT','ROLLBACK_INTENT'):
            need(pending is None,'Intento anterior pendiente');pending=(body['path'],state)
        else:
            need(pending==(body['path'],'INTENT' if state=='VERIFIED' else 'ROLLBACK_INTENT'),'Cierre sin intento');pending=None
        prev=rec['hash']
    return len(paths),prev,pending

def main():
    from pyftpdlib.authorizers import DummyAuthorizer
    from pyftpdlib.handlers import TLS_FTPHandler
    from pyftpdlib.servers import FTPServer
    with tempfile.TemporaryDirectory(prefix='g23h-') as t:
        base=Path(t);root=base/'ftp';root.mkdir();(root/'fixture').mkdir()
        cert=base/'cert';key=base/'key'
        subprocess.run(['openssl','req','-x509','-newkey','rsa:2048','-nodes','-days','1','-subj','/CN=127.0.0.1','-addext','subjectAltName=IP:127.0.0.1','-keyout',str(key),'-out',str(cert)],check=True,capture_output=True,timeout=30)
        old=b'original';new=b'candidato'
        rows=[dict(path='fixture/a',remote='/fixture/a',action='reemplazar',before_sha256=digest(old),after_sha256=digest(new)),dict(path='fixture/b',remote='/fixture/b',action='crear',before_sha256=None,after_sha256=digest(new))]
        guards={'/fixture/guard':b'protegido'}
        a=root/'fixture/a';b=root/'fixture/b';g=root/'fixture/guard';a.write_bytes(old);g.write_bytes(guards['/fixture/guard'])
        auth=DummyAuthorizer();pw=secrets.token_hex(24);auth.add_user('local',pw,str(root),perm='elrwd')
        class Handler(TLS_FTPHandler):pass
        Handler.authorizer=auth;Handler.certfile=str(cert);Handler.keyfile=str(key);Handler.tls_control_required=True;Handler.tls_data_required=True
        server=FTPServer(('127.0.0.1',0),Handler);port=server.socket.getsockname()[1]
        thread=threading.Thread(target=server.serve_forever,kwargs={'timeout':0.1,'handle_exit':False},daemon=True);thread.start()
        ctx=ssl.create_default_context(cafile=str(cert))
        def rejected(call):
            try:call()
            except (RuntimeError,OSError,ftplib.Error):return
            raise RuntimeError('Guarda no rechazo')
        def setup(label,storeclass=FixtureStore):
            d=base/label;d.mkdir()
            f=reader.connect('127.0.0.1',port,'local',pw,ctx)
            return f,Writer(f,port,rows,guards,Journal(label,rows,storeclass(d))),d
        try:
            f,w,d=setup('normal')
            with f:
                w.change(rows[0],old,new);w.change(rows[1],None,new)
                need(a.read_bytes()==new and b.read_bytes()==new and w.writes==2,'Transferencia incorrecta')
                w.change(rows[1],new,None,True);w.change(rows[0],new,old,True)
                need(a.read_bytes()==old and not b.exists() and w.writes==4,'Rollback incorrecto')
                n,head,pending=verify_chain(d,'normal',rows)
                need(n==8 and head==w.journal.head and pending is None,'Journal incompleto')
            print('G23H_TRANSFERENCIA_Y_ROLLBACK_OK',flush=True)
            class Down(FixtureStore):
                def put(self,key,data):raise OSError('almacen no disponible')
            class Bad(FixtureStore):
                def get(self,key):return b'ack incorrecto'
            for label,store in [('down',Down),('bad',Bad)]:
                f,w,d=setup(label,store)
                with f:rejected(lambda:w.change(rows[0],old,new));need(w.writes==0 and a.read_bytes()==old,'Escribio sin acuse')
            f,w,d=setup('blocked')
            with f:
                rejected(lambda:w.change(dict(rows[0],remote='/fixture/guard'),old,new))
                rejected(lambda:w.change(rows[0],old,b'otro'))
                rejected(lambda:w.change(rows[0],b'otro',new))
                g.write_bytes(b'externo');rejected(lambda:w.change(rows[0],old,new));g.write_bytes(guards['/fixture/guard'])
                need(w.writes==0 and a.read_bytes()==old and not list(d.iterdir()),'Guarda modifico estado')
            f,w,d=setup('crash')
            with f:
                w.journal.append('INTENT',rows[0],old,new)
                n,head,pending=verify_chain(d,'crash',rows)
                need(n==1 and pending==('fixture/a','INTENT') and w.writes==0,'Intento pendiente no reconocido')
                p=d/'crash-0001';original=p.read_bytes();p.write_bytes(original.replace(b'INTENT',b'VERIFIED'))
                rejected(lambda:verify_chain(d,'crash',rows))
            need(g.read_bytes()==guards['/fixture/guard'],'Proteccion cambio')
            print('G23H_GUARDAS_OK casos=8',flush=True)
            print('G23H_INTEGRACION_AISLADA_OK PUBLICACION_BLOQUEADA',flush=True)
        finally:server.close_all();thread.join(timeout=5)
if __name__=='__main__':main()
