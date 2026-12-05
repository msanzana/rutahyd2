"""G23I: full-plan integration in a disposable FTPS fixture, not production."""
import ftplib,ssl,io,os,json,tempfile,threading,subprocess,secrets,importlib.util,sys
from pathlib import Path
def load(name):
    s=importlib.util.spec_from_file_location(name,Path(__file__).with_name(name+'.py'))
    m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
h=load('pub-v109g23h-writer')
f=h.reader
tx=load('pub-v109g23e-transaction')
report=json.loads(Path('evidencia-g23d/resultado.json').read_text())
real,guard_rows=f.contract(report)
originals={r['path']:None if r['action']=='crear' else ('original:'+r['path']).encode() for r in real}
targets={r['path']:('candidato:'+r['path']).encode() for r in real}
rows=[dict(r,before_sha256=tx.digest(originals[r['path']]),after_sha256=tx.digest(targets[r['path']])) for r in real]
guards={g['remote']:('guard:'+g['path']).encode() for g in guard_rows}
out=Path('resultado-g23i');out.mkdir(exist_ok=True)
from pyftpdlib.authorizers import DummyAuthorizer
from pyftpdlib.handlers import TLS_FTPHandler
from pyftpdlib.servers import FTPServer

with tempfile.TemporaryDirectory(prefix='g23i-') as tmp:
    base=Path(tmp);root=base/'ftp';root.mkdir()
    cert=base/'cert';key=base/'key'
    subprocess.run(['openssl','req','-x509','-newkey','rsa:2048','-nodes','-days','1','-subj','/CN=127.0.0.1','-addext','subjectAltName=IP:127.0.0.1','-keyout',str(key),'-out',str(cert)],check=True,capture_output=True,timeout=30)
    auth=DummyAuthorizer();pw=secrets.token_hex(24);auth.add_user('g23i-local',pw,str(root),perm='elrwd')
    class Handler(TLS_FTPHandler):pass
    Handler.authorizer=auth;Handler.certfile=str(cert);Handler.keyfile=str(key)
    Handler.tls_control_required=True;Handler.tls_data_required=True
    server=FTPServer(('127.0.0.1',0),Handler);port=server.socket.getsockname()[1]
    thread=threading.Thread(target=server.serve_forever,kwargs={'timeout':0.1,'handle_exit':False},daemon=True);thread.start()
    ctx=ssl.create_default_context(cafile=str(cert))
    def connect():return f.connect('127.0.0.1',port,'g23i-local',pw,ctx)
    def dest(remote):
        p=root/remote.lstrip('/')
        h.need(p.resolve().is_relative_to(root.resolve()),'Ruta fuera de fixture')
        return p
    def reset():
        for r in rows:
            p=dest(r['remote']);p.parent.mkdir(parents=True,exist_ok=True);data=originals[r['path']]
            if data is None:p.unlink(missing_ok=True)
            else:p.write_bytes(data)
        for path,data in guards.items():
            p=dest(path);p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(data)
    class Writer(h.Writer):
        def read(self,path):
            # Local-only absence proof, as in E2; no production inference.
            self.local();h.need(path in self.allowed,'Ruta no autorizada')
            ftp=self.ftp;ftp.voidcmd('TYPE I')
            try:size=ftp.size(path)
            except ftplib.error_perm as exc:
                if not str(exc).startswith('550 '):raise
                parent,name=path.rsplit('/',1)
                facts=ftp.sendcmd('MLST '+parent)
                h.need(facts.startswith('250') and 'type=dir;' in facts.lower(),'Padre no confirmado')
                directory=dest(parent)
                h.need(directory.is_dir() and not any(p.name.casefold()==name.casefold() for p in directory.iterdir()),'Ausencia no acreditada')
                return None
            h.need(isinstance(size,int) and 0<=size<=f.LIMIT,'Tamano invalido')
            b=io.BytesIO();ftp.retrbinary('RETR '+path,b.write)
            data=b.getvalue();h.need(len(data)==size,'SIZE/RETR distinto')
            return data
    class Journal(h.Journal):
        # Enforce pairing, so an uncertain prior operation blocks further writes.
        def __init__(self,*args):super().__init__(*args);self.pending=None
        def append(self,state,row,before,after):
            if state in ('INTENT','ROLLBACK_INTENT'):h.need(self.pending is None,'Intento pendiente')
            else:h.need(self.pending==(row['path'],'INTENT' if state=='VERIFIED' else 'ROLLBACK_INTENT'),'Cierre sin intento')
            head=super().append(state,row,before,after)
            self.pending=(row['path'],state) if state in ('INTENT','ROLLBACK_INTENT') else None
            return head
    class FailOnce(h.FixtureStore):
        def __init__(self,root):super().__init__(root);self.failed=False
        def put(self,key,data):
            if key.endswith('-0049') and not self.failed:
                self.failed=True;raise OSError('Almacen no disponible antes de intento 25')
            super().put(key,data)
    results=[]
    try:
        for scenario,expected,n,records in [
            ('full','TRANSFERENCIA_VERIFICADA',49,98),
            ('rollback_http','ROLLBACK_VERIFICADO',49,196),
            ('ack_failure','ROLLBACK_VERIFICADO',25,96)]:
            reset();directory=base/scenario;directory.mkdir()
            store=(FailOnce if scenario=='ack_failure' else h.FixtureStore)(directory)
            journal=Journal(scenario,rows,store)
            def writer(ftp):return Writer(ftp,port,rows,guards,journal)
            def read(ftp,row):return writer(ftp).read(row['remote'])
            def verify(ftp,expected_bytes):
                w=writer(ftp);w.check_guards()
                for row in rows:h.need(w.read(row['remote'])==expected_bytes[row['path']],'Cotejo '+row['path'])
            def write(ftp,row,data):
                p=row['path'];rollback=data==originals[p]
                writer(ftp).change(row,targets[p] if rollback else originals[p],data,rollback)
            def health(phase):
                if phase=='despues' and scenario=='rollback_http':raise RuntimeError('HTTP posterior simulado')
            state,count,errors=tx.transact(rows,originals,targets,connect,read,write,verify,health,base/(scenario+'.jsonl'))
            h.need((state,count,errors)==(expected,n,[]),'Resultado inesperado: '+str((scenario,state,count,errors)))
            total,head,pending=h.verify_chain(directory,scenario,rows)
            h.need(total==records and head==journal.head and pending is None,'Cadena incompleta')
            chain=[json.loads(p.read_bytes()) for p in sorted(directory.iterdir())]
            forward=[r['path'] for r in chain if r['state']=='INTENT'];reverse=[r['path'] for r in chain if r['state']=='ROLLBACK_INTENT']
            expected_forward=[r['path'] for r in rows[:24 if scenario=='ack_failure' else 49]]
            h.need(forward==expected_forward and reverse==(list(reversed(forward)) if scenario!='full' else []),'Orden de transferencia distinto')
            with connect() as ftp:verify(ftp,targets if scenario=='full' else originals)
            result=dict(scenario=scenario,state=state,attempted=count,checkpoints=total,forward=len(forward),reverse=len(reverse))
            results.append(result)
            (out/'integracion.json').write_text(json.dumps(dict(version='V109G23I',synthetic=True,plan_sha256=f.PIN,remote_writes=0,publication_enabled=False,cases=results),indent=2))
            print('G23I_CASO_OK '+json.dumps(result,sort_keys=True),flush=True)
    finally:server.close_all();thread.join(timeout=5)
print('G23I_INTEGRACION_OK archivos=49 protecciones=3 casos=3 PUBLICACION_BLOQUEADA',flush=True)
