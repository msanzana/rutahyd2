"""Exercise G23E on a TLS loopback server with synthetic files, exact G23D path order."""
import ftplib,ssl,io,json,logging,tempfile,threading,subprocess,importlib.util,secrets
from pathlib import Path
from pyftpdlib.authorizers import DummyAuthorizer
from pyftpdlib.handlers import TLS_FTPHandler
from pyftpdlib.servers import FTPServer
def load(name):
    s=importlib.util.spec_from_file_location(name,Path(__file__).with_name(name+'.py'))
    m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
tx=load('pub-v109g23e-transaction')
r=json.loads(Path('evidencia-g23d/resultado.json').read_text())
real=r['plan_hypothetical']
assert r['version']=='V109G23D' and r['preflight_run']=='47470515836'
assert r['plan_sha256']==tx.digest(json.dumps(real,sort_keys=True,separators=(',',':')).encode())=='beac8e422bd38eb545a9531955322a0990da6bb2b4bd577eee464c3503d4d723'
assert len(real)==49 and real[-1]['path']=='frontend/index.html'
assert r['blockers']==[] and r['remote_writes']==0 and r['publication_enabled'] is False
originals={x['path']:None if x['action']=='crear' else ('original:'+x['path']).encode() for x in real}
targets={x['path']:('candidato:'+x['path']).encode() for x in real}
rows=[dict(x,before_sha256=tx.digest(originals[x['path']]),after_sha256=tx.digest(targets[x['path']])) for x in real]
protected={x['remote']:('protegido:'+x['path']).encode() for x in r['entries'] if x.get('protected')}
assert len(protected)==3 and not set(protected)&{x['remote'] for x in rows}
logging.getLogger('pyftpdlib').setLevel(logging.CRITICAL)
results=[]
Path('resultado-g23e').mkdir(exist_ok=True)
with tempfile.TemporaryDirectory(prefix='rutahd-g23e-') as tmp:
    base=Path(tmp);root=base/'sandbox';root.mkdir()
    cert=base/'cert.pem';key=base/'key.pem'
    subprocess.run(['openssl','req','-x509','-newkey','rsa:2048','-nodes','-days','1','-subj','/CN=127.0.0.1','-addext','subjectAltName=IP:127.0.0.1','-keyout',str(key),'-out',str(cert)],check=True,capture_output=True,timeout=30)
    auth=DummyAuthorizer();password=secrets.token_hex(24)
    auth.add_user('g23e-local',password,str(root),perm='elrwd')
    class Handler(TLS_FTPHandler):pass
    Handler.authorizer=auth;Handler.certfile=str(cert);Handler.keyfile=str(key)
    Handler.tls_control_required=True;Handler.tls_data_required=True
    server=FTPServer(('127.0.0.1',0),Handler);port=server.socket.getsockname()[1]
    thread=threading.Thread(target=server.serve_forever,kwargs={'timeout':0.1,'handle_exit':False},daemon=True);thread.start()
    context=ssl.create_default_context(cafile=str(cert))
    def connect():
        f=ftplib.FTP_TLS(context=context,timeout=15)
        f.connect('127.0.0.1',port);f.login('g23e-local',password);f.prot_p();return f
    def local(f):
        assert f.sock.getpeername()==('127.0.0.1',port) and isinstance(f.sock,ssl.SSLSocket) and f._prot_p
    def read(f,row):
        # The disposable server has a fixed regular-file fixture. Use SIZE
        # on the encrypted control channel to avoid opening a TLS data socket
        # for RETR of an absent file (which produced an unexpected SSL EOF).
        local(f)
        p=row['remote']
        f.voidcmd('TYPE I')
        try:
            size=f.size(p)
        except ftplib.error_perm as exc:
            # pyftpdlib SIZE for a missing regular file returns 550.
            # Confirm absence with a successful parent listing, never with
            # a failed RETR or a generic permission/network error.
            if not str(exc).startswith('550 '):raise
            parent,name=p.rsplit('/',1)
            # MLST reports directory metadata over the protected control channel.
            # Enumerate the fixed sandbox fixture via server-side directory
            # inspection only to detect case collisions; never use this
            # adapter outside the loopback fixture.
            facts=f.sendcmd('MLST '+parent)
            assert facts.startswith('250') and 'type=dir;' in facts.lower(), 'Parent not verified'
            directory=root/parent.lstrip('/')
            assert directory.is_dir() and directory.resolve().is_relative_to(root.resolve())
            names={entry.name for entry in directory.iterdir()}
            if name in names or any(n.casefold()==name.casefold() for n in names):raise
            return None
        assert isinstance(size,int) and size>=0
        out=io.BytesIO()
        f.retrbinary('RETR '+p,out.write)
        data=out.getvalue()
        assert len(data)==size,'SIZE/RETR mismatch'
        return data
    def rawwrite(f,row,data):
        local(f);assert row in rows
        if data is None:
            if read(f,row) is not None:f.delete(row['remote'])
        else:f.storbinary('STOR '+row['remote'],io.BytesIO(data))
    def verify(f,expected):
        for row in rows:assert read(f,row)==expected[row['path']],row['path']
        for p,d in protected.items():assert read(f,{'remote':p})==d,p
    def reset():
        for row in rows:
            p=root/row['remote'].lstrip('/');p.parent.mkdir(parents=True,exist_ok=True)
            d=originals[row['path']]
            if d is None:p.unlink(missing_ok=True)
            else:p.write_bytes(d)
        for remote,d in protected.items():
            p=root/remote.lstrip('/');p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(d)
    try:
        for scenario,expected,n in [
            ('success','TRANSFERENCIA_VERIFICADA',49),
            ('before_http','BLOQUEADO_SIN_ESCRITURAS',0),
            ('stale','BLOQUEADO_SIN_ESCRITURAS',0),
            ('partial','ROLLBACK_VERIFICADO',25),
            ('after_http','ROLLBACK_VERIFICADO',49),
            ('restored_http','ROLLBACK_INCOMPLETO_REQUIERE_INTERVENCION',49),
            ('external','ROLLBACK_INCOMPLETO_REQUIERE_INTERVENCION',49),
            ('final_bytes','ROLLBACK_INCOMPLETO_REQUIERE_INTERVENCION',49),
        ]:
            reset();journal=base/(scenario+'.jsonl');writes=0
            changed=rows[-1];changed_path=root/changed['remote'].lstrip('/')
            external=b'cambio externo ajeno a transferencia'
            def health(phase):
                if phase=='antes' and scenario=='before_http':raise RuntimeError('HTTP previo no conforme')
                if phase=='despues':
                    if scenario in ('external','final_bytes'):
                        changed_path.write_bytes(external)
                        if scenario=='external':raise RuntimeError('HTTP posterior no conforme')
                    if scenario in ('after_http','restored_http'):raise RuntimeError('HTTP posterior no conforme')
                if phase=='restaurado' and scenario=='restored_http':raise RuntimeError('HTTP restaurado no conforme')
            def write(f,row,data):
                global writes
                writes+=1
                if scenario=='partial' and writes==25:
                    rawwrite(f,row,data[:len(data)//2]);raise RuntimeError('STOR parcial')
                rawwrite(f,row,data)
            if scenario=='stale':changed_path.write_bytes(external)
            state,count,errors=tx.transact(rows,originals,targets,connect,read,write,verify,health,journal)
            history=[json.loads(line) for line in journal.read_text().splitlines()]
            if (state,count)!=(expected,n):
                print('G23E2_DIAGNOSTICO '+json.dumps(dict(scenario=scenario,last=history[-1]),sort_keys=True),flush=True)
            assert (state,count)==(expected,n),(scenario,state,count,errors)
            assert len([x for x in history if x['state']=='INTENTO_ANTES_DE_STOR'])==n
            assert history[-1]['state']==state
            with connect() as f:
                if scenario=='success':verify(f,targets)
                elif scenario in ('stale','external','final_bytes'):
                    preserved=dict(originals);preserved[changed['path']]=external;verify(f,preserved)
                else:verify(f,originals)
            if scenario in ('external','final_bytes'):assert changed['path'] in errors
            if scenario=='restored_http':assert errors==['cotejo_final_http']
            if n==0:assert writes==0
            results.append(dict(scenario=scenario,state=state,attempted=count,errors=errors))
            print('G23E_CASO_OK '+scenario+' '+state,flush=True)
            Path('resultado-g23e/casos-parciales.json').write_text(json.dumps(results,indent=2))
    finally:
        server.close_all();thread.join(timeout=5)
Path('resultado-g23e').mkdir(exist_ok=True)
Path('resultado-g23e/transaccion.json').write_text(json.dumps(dict(version='V109G23E2',plan_sha256=r['plan_sha256'],synthetic=True,remote_writes=0,publication_enabled=False,cases=results),indent=2))
print('G23E_TRANSACCION_AISLADA_OK casos='+str(len(results)))
