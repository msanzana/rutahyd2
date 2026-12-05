"""G23F: strictly read-only production FTPS adapter and restart assessment.
No production write commands, no automatic rollback, no production credentials in tests.
"""
import ftplib, ssl, io, os, json, hashlib, re, posixpath, time, tempfile, subprocess, sys
from pathlib import Path

PIN='beac8e422bd38eb545a9531955322a0990da6bb2b4bd577eee464c3503d4d723'
GUARDS={'/htdocs/api-v2/.htaccess','/htdocs/api/index.php','/htdocs/api-v2/routes/api.php'}
LIMIT=50*1024*1024
def need(ok,msg):
    if not ok: raise RuntimeError(msg)
def sha(b): return None if b is None else hashlib.sha256(b).hexdigest()
def canonical(obj): return json.dumps(obj,sort_keys=True,separators=(',',':')).encode()
def ishash(x): return isinstance(x,str) and re.fullmatch('[a-f0-9]{64}',x) is not None

def contract(report):
    rows=report['plan_hypothetical']
    need(report['version']=='V109G23D' and report['preflight_run']=='47470515836'
         and report['publication_enabled'] is False and report['remote_writes']==0 and report['blockers']==[], 'Origen no conforme')
    need(sha(canonical(rows))==report['plan_sha256']==PIN,'Plan alterado')
    need(len(rows)==49 and len({r['path'].casefold() for r in rows})==49 and rows[-1]['path']=='frontend/index.html','Plan incompleto')
    need(sum(r['action']=='crear' for r in rows)==16 and sum(r['action']=='reemplazar' for r in rows)==33,'Acciones distintas')
    for r in rows:
        area,rel=r['path'].split('/',1)
        need(re.fullmatch(r'[A-Za-z0-9_-][A-Za-z0-9_.-]*(/[A-Za-z0-9_-][A-Za-z0-9_.-]*)*',rel) is not None,'Ruta invalida')
        need(area in ('backend','frontend'),'Area invalida')
        allowed=(rel.startswith(('app/','config/')) and rel.endswith('.php')) if area=='backend' else (rel=='index.html' or rel.startswith('assets/js/') and rel.endswith('.js'))
        need(allowed and not set(rel.lower().split('/'))&{'vendor','storage','database','secrets','credentials','tests','node_modules'},'Ruta no permitida')
        need(r['remote']==('/htdocs/api-v2/' if area=='backend' else '/htdocs/')+rel and r['remote'] not in GUARDS,'Destino invalido')
        need(ishash(r['after_sha256']) and ((r['before_sha256'] is None and r['action']=='crear') or (ishash(r['before_sha256']) and r['action']=='reemplazar')),'Huellas invalidas')
    guards=[e for e in report['entries'] if e.get('protected')]
    need(len(guards)==3 and {g['remote'] for g in guards}==GUARDS and all(ishash(g['sha256']) for g in guards),'Protecciones invalidas')
    need(len({r['remote'] for r in rows})==49,'Destino duplicado')
    return rows,guards

class Reader:
    def __init__(self,ftp,allowed):
        self.ftp=ftp; self.allowed=frozenset(allowed)
    def read(self,path):
        need(path in self.allowed,'Ruta no autorizada')
        f=self.ftp
        need(isinstance(f.sock,ssl.SSLSocket) and f.context.check_hostname and f.context.verify_mode==ssl.CERT_REQUIRED and f._prot_p,'TLS no verificado')
        parent,name=posixpath.split(path)
        f.cwd(parent)
        raw=f.nlst()
        names=set()
        for value in raw:
            value=value.rstrip('/')
            if value in ('.','..',parent+'/.',parent+'/..'): continue
            if '/' in value: need(posixpath.dirname(value)==parent,'Listado ambiguo')
            n=posixpath.basename(value)
            need(n and n not in names,'Listado duplicado')
            names.add(n)
        need(not any(n!=name and n.casefold()==name.casefold() for n in names),'Colision de mayusculas')
        f.voidcmd('TYPE I')
        try: size=f.size(path)
        except ftplib.error_perm as exc:
            # Absence requires BOTH a successful parent listing and SIZE 550.
            if str(exc).startswith('550 ') and name not in names: return None
            raise
        need(name in names and isinstance(size,int) and 0<=size<=LIMIT,'SIZE/listado no conforme')
        b=io.BytesIO()
        def collect(chunk):
            need(b.tell()+len(chunk)<=LIMIT,'Limite lectura')
            b.write(chunk)
        f.retrbinary('RETR '+path,collect)
        data=b.getvalue()
        need(len(data)==size,'SIZE/RETR no conforme')
        return data
    def write(self,*args):
        raise RuntimeError('G23F: escritura deshabilitada')

def connect(host,port,user,password,context):
    need(context.check_hostname and context.verify_mode==ssl.CERT_REQUIRED,'TLS inseguro')
    f=ftplib.FTP_TLS(context=context,timeout=45)
    try:
        f.connect(host,port);f.login(user,password);f.prot_p();f.set_pasv(True)
        return f
    except BaseException:
        f.close();raise

def audit(rows,guards,password):
    expected={r['remote']:r['before_sha256'] for r in rows}
    expected.update({g['remote']:g['sha256'] for g in guards})
    results=[]
    # Reuse the authenticated session. On transient TLS shutdown, discard it
    # and retry the same path on a fresh protected connection, never downgrade.
    f=None
    try:
        for path,h in expected.items():
            for attempt in range(3):
                try:
                    if f is None:f=connect('ftpupload.net',21,'if0_43460400',password,ssl.create_default_context())
                    actual=sha(Reader(f,expected).read(path))
                    break
                except ssl.SSLError as exc:
                    if f is not None:f.close();f=None
                    if attempt==2 or exc.reason not in ('SHUTDOWN_WHILE_IN_INIT','UNEXPECTED_EOF_WHILE_READING'):raise
                    time.sleep(1)
            results.append(dict(remote=path,expected=h,actual=actual,match=actual==h))
            print('G23F_LECTURA '+path+' '+('OK' if actual==h else 'DIVERGE'),flush=True)
    finally:
        if f is not None:f.close()
    return results

def recover_plan(rows,guards,journal,observed):
    # Read-only assessment after interruption. No execution of the plan.
    # Accept only a complete strict prefix of the E2 intent/verification journal.
    data=journal.read_bytes()
    need(data.endswith(b'\n') and len(data)<=2*1024*1024,'Journal truncado o excesivo')
    records=[json.loads(line) for line in data.splitlines()]
    attempted=[];verified=0
    for record in records:
        state=record['state']
        need(record['errors']==[],'Journal con errores previos')
        if state=='INTENTO_ANTES_DE_STOR':
            need(verified==len(attempted) and len(attempted)<len(rows),'Intento fuera de orden')
            attempted.append(rows[len(attempted)]['path'])
            need(record['extra']==attempted[-1],'Intento distinto')
        elif state=='BYTES_VERIFICADOS':
            need(verified+1==len(attempted) and record['extra']==attempted[-1],'Confirmacion fuera de orden')
            verified+=1
        else: raise RuntimeError('Estado terminal o rollback previo: revision manual')
        need(record['attempted']==attempted,'Journal incoherente')
    need(attempted,'Sin intentos acreditados')
    need(set(observed)=={r['remote'] for r in rows}|{g['remote'] for g in guards},'Observacion incompleta')
    blockers=[];restore=[]
    for g in guards:
        if observed[g['remote']]!=g['sha256']: blockers.append(g['path'])
    for r in reversed(rows):
        p=r['path'];cur=observed[r['remote']]
        if cur==r['before_sha256']:continue
        if p in attempted and cur==r['after_sha256']:restore.append(p)
        else:blockers.append(p)
    return dict(state='REVISION_MANUAL' if blockers else 'PLAN_RESTAURACION_NO_EJECUTADO',attempted=len(attempted),restore=restore,blockers=blockers,remote_writes=0)

def fixture_crash(path,rows):
    # Simulate process loss after durable intent, before verification.
    with open(path,'xb') as f:
        attempted=[]
        for i,r in enumerate(rows[:2]):
            attempted.append(r['path'])
            states=['INTENTO_ANTES_DE_STOR','BYTES_VERIFICADOS'] if i==0 else ['INTENTO_ANTES_DE_STOR']
            for state in states:
                f.write(canonical(dict(state=state,attempted=attempted,errors=[],extra=r['path']))+b'\n');f.flush();os.fsync(f.fileno())
        fd=os.open(path.parent,os.O_DIRECTORY);os.fsync(fd);os.close(fd)
        os._exit(77)

def selftest(rows,guards):
    from pyftpdlib.authorizers import DummyAuthorizer
    from pyftpdlib.handlers import TLS_FTPHandler
    from pyftpdlib.servers import FTPServer
    import threading,secrets
    with tempfile.TemporaryDirectory(prefix='g23f-') as tmp:
        base=Path(tmp);root=base/'sandbox';root.mkdir()
        cert=base/'cert';key=base/'key'
        subprocess.run(['openssl','req','-x509','-newkey','rsa:2048','-nodes','-days','1','-subj','/CN=127.0.0.1','-addext','subjectAltName=IP:127.0.0.1','-keyout',str(key),'-out',str(cert)],check=True,capture_output=True,timeout=30)
        (root/'dir').mkdir();(root/'dir/present.php').write_bytes(b'original')
        auth=DummyAuthorizer();pw=secrets.token_hex(24);auth.add_user('local',pw,str(root),perm='elr')
        class Handler(TLS_FTPHandler):pass
        Handler.authorizer=auth;Handler.certfile=str(cert);Handler.keyfile=str(key);Handler.tls_control_required=True;Handler.tls_data_required=True
        server=FTPServer(('127.0.0.1',0),Handler);port=server.socket.getsockname()[1]
        thread=threading.Thread(target=server.serve_forever,kwargs={'timeout':0.1,'handle_exit':False},daemon=True);thread.start()
        try:
            context=ssl.create_default_context(cafile=str(cert))
            with connect('127.0.0.1',port,'local',pw,context) as f:
                a=Reader(f,['/dir/present.php','/dir/absent.php','/dir/PRESENT.php','/missing/x.php'])
                need(a.read('/dir/present.php')==b'original','Lectura local')
                need(a.read('/dir/absent.php') is None,'Ausencia local')
                for call in [lambda:a.read('/dir/PRESENT.php'),lambda:a.read('/missing/x.php'),lambda:a.read('/no-permitido'),lambda:a.write('/dir/present.php',b'bad')]:
                    try:call()
                    except (RuntimeError,ftplib.error_perm):continue
                    raise RuntimeError('Guarda local no rechazo')
            need((root/'dir/present.php').read_bytes()==b'original','Escritura inesperada')
        finally:server.close_all();thread.join(timeout=5)
        print('G23F_ADAPTADOR_AISLADO_OK casos=6',flush=True)
        journal=base/'journal.jsonl'
        p=subprocess.run([sys.executable,__file__,'--fixture-crash',str(journal)],timeout=30)
        need(p.returncode==77,'Interrupcion no simulada')
        before={r['remote']:r['before_sha256'] for r in rows};before.update({g['remote']:g['sha256'] for g in guards})
        observed=dict(before);observed[rows[0]['remote']]=rows[0]['after_sha256'];observed[rows[1]['remote']]=rows[1]['after_sha256']
        q=recover_plan(rows,guards,journal,observed)
        need(q['state']=='PLAN_RESTAURACION_NO_EJECUTADO' and q['restore']==[rows[1]['path'],rows[0]['path']],'Plan inverso incorrecto')
        need(recover_plan(rows,guards,journal,before)['restore']==[],'Originales no reconocidos')
        for path in [rows[0]['remote'],rows[2]['remote'],guards[0]['remote']]:
            altered=dict(observed);altered[path]='f'*64
            need(recover_plan(rows,guards,journal,altered)['state']=='REVISION_MANUAL','Divergencia no bloqueada')
        raw=journal.read_bytes()
        for bad in [raw[:-1],raw.replace(b'BYTES_VERIFICADOS',b'TRANSFERENCIA_VERIFICADA'),raw.splitlines()[1]+b'\n']:
            journal.write_bytes(bad)
            try:recover_plan(rows,guards,journal,observed)
            except (RuntimeError,ValueError):continue
            raise RuntimeError('Journal invalido aceptado')
        print('G23F_RECUPERACION_AISLADA_OK casos=8',flush=True)

def main():
    report=json.loads(Path('evidencia-g23d/resultado.json').read_text())
    rows,guards=contract(report)
    if len(sys.argv)>1 and sys.argv[1]=='--fixture-crash':
        fixture_crash(Path(sys.argv[2]),rows)
    if sys.argv[1:]==['--selftest']:
        selftest(rows,guards);return
    need(sys.argv[1:]==['--audit'],'Modo invalido')
    password=os.environ.get('FTP_PASSWORD','');need(bool(password),'Secreto FTPS no configurado')
    out=Path('resultado-g23f');out.mkdir(exist_ok=True)
    result=audit(rows,guards,password)
    blockers=[r['remote'] for r in result if not r['match']]
    (out/'resultado.json').write_text(json.dumps(dict(version='V109G23F',plan_sha256=PIN,entries=result,blockers=blockers,remote_writes=0,publication_enabled=False),indent=2))
    need(not blockers,'Divergencias productivas: publicacion bloqueada')
    print('G23F_FTPS_LECTURA_OK archivos=52 PUBLICACION_BLOQUEADA',flush=True)
if __name__=='__main__':main()
