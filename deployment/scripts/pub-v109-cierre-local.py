"""Controlled local V109 publisher adapter. Current entry is verify-material only.
No credential collection, no network writes, and no automatic production enablement.
The live transport and journal are separate from the tested transaction core.
"""
import os,sys,pathlib,io,json,zipfile,subprocess,ssl,ftplib,time,hashlib,importlib.util
ROOT=pathlib.Path(__file__).resolve().parent
EVIDENCE='v109-gh-47708315700-1-dpapi-recuperado-1796596849632516300.json'
RUN='47708315700';ART='16012910798'
PLAN='d5fa12895f04e5b65919f51663a9468b323e5fb8c2112115cf2cfbc789005b2f'
BACKUP='11129186edd6d1ba17af974fc4964bd0082950286a62cb540110a6dce19a4430'
PKG='ca46d4364d1e0670021d23d5c0cde760e51399dbcefd434398bbe9a458486936'
ARCH='f94a8b60bc520949a4ae46927c3bb5bb3918c542a7687037d2e9fae6f251ef6e'
def load(name,file):
    s=importlib.util.spec_from_file_location(name,ROOT/file);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
tx=load('tx','pub-v109-cierre-transaction.py')
imp=load('imp','v109-importar-dpapi.py')
def need(ok,msg):tx.need(ok,msg)
def sha(b):return tx.digest(b)
def jsonfile(p):return json.loads(p.read_bytes())
def run(args,timeout):
    return subprocess.run(args,cwd=ROOT,capture_output=True,timeout=timeout,creationflags=0x08000000)
def material():
    prep=imp.module('prep','v109-preparar-renovacion.py');m=prep.m
    plan,ds,_,_,_=m.contract()
    e=jsonfile(ROOT/EVIDENCE);d=jsonfile(ROOT/'centro-dpapi-artefacto-autorizado.json')
    need(e['status']=='V109_DPAPI_RESPALDO_REAL_RECUPERADO_OK' and e['github_run_id']==RUN and e['github_artifact_id']==ART and e['plan_sha256']==PLAN and e['backup_sha256']==BACKUP and e['target_package_sha256']==PKG and e['archive_sha256']==ARCH and e['private_key_recovery_verified'] is True and e['cloud_sync'] is True and e['production_writes']==0 and e['publication_enabled'] is False,'Evidencia divergente')
    need(d['run_id']==RUN and d['artifact_id']==ART and d['archive_sha256']==ARCH and d['attempt']=='1' and d['workflow_blob_sha']=='e1f47b4367c85e5375a44a345a59bc25eb76ca4a' and d['head_sha']=='6398817d14dc049c891858dd61ef51a3b5ce4897','Descriptor divergente')
    folder=pathlib.Path(os.environ['OneDrive'])/'Ruta H&D - Respaldos privados'/'02 - Archivos de aplicacion cifrados'
    a=folder/('RutaHD-GitHub-'+RUN+'-artefacto-dpapi-cifrado.zip')
    b=folder/('RutaHD-GitHub-'+RUN+'-respaldo-dpapi.cifrado.json')
    need(sha(a.read_bytes())==ARCH and sha(b.read_bytes())==BACKUP,'Respaldo divergente')
    p=ROOT/('v109-gh-'+RUN+'-1-objetivos.zip');need(sha(p.read_bytes())==PKG,'Paquete divergente')
    c=imp.module('custody','v109-custodia-dpapi.py');meta=c.load(c.DIR);need(meta['public_key_sha256']==imp.PIN,'Custodia')
    phrase=bytearray(c.dpapi((c.DIR/c.BLOB).read_bytes(),False));packet=None
    try:
        packet=bytearray(m.raw({'run':RUN,'hash':BACKUP,'phrase':phrase.decode('ascii'),'authorization':imp.AUTH}))
        z=subprocess.run(['node',str(ROOT/'v109-decrypt-dpapi.cjs')],input=packet,capture_output=True,timeout=120,creationflags=0x08000000)
    finally:
        phrase[:]=b'\0'*len(phrase)
        if packet is not None:packet[:]=b'\0'*len(packet)
    need(z.returncode==0 and sha(z.stdout)==e['original_zip_sha256'],'Descifrado')
    rows=plan['files'];names={'MANIFIESTO.json'}|{'originales/'+r['path'] for r in rows if r['original_sha256'] is not None}|{'guardas/'+g['path'].lstrip('/') for g in plan['guards']}
    with zipfile.ZipFile(io.BytesIO(z.stdout)) as f:
        imp.entries(f,names);origmeta=json.loads(f.read('MANIFIESTO.json'))
        originals={r['path']:None if r['original_sha256'] is None else f.read('originales/'+r['path']) for r in rows}
        guards={g['path']:f.read('guardas/'+g['path'].lstrip('/')) for g in plan['guards']}
    del z
    with zipfile.ZipFile(p) as f:
        imp.entries(f,{'MANIFIESTO.json'}|{'candidato/'+r['path'] for r in rows})
        need(json.loads(f.read('MANIFIESTO.json'))==origmeta and origmeta['files']==rows and origmeta['guards']==plan['guards'] and origmeta['plan_sha256']==PLAN,'Manifiesto')
        targets={r['path']:f.read('candidato/'+r['path']) for r in rows}
    for g in plan['guards']:need(sha(guards[g['path']])==g['actual_sha256'],'Guarda')
    tx.validate(rows,originals,targets,guards)
    for file,h in ((a,ARCH),(b,BACKUP)):
        q=run(['powershell.exe','-NoProfile','-NonInteractive','-File',str(ROOT/'dbadmin-cloud-check.ps1'),'-FilePath',str(file),'-ExpectedSha256',h],40)
        need(q.returncode==0,'Custodia');v=json.loads(q.stdout);need(v.get('in_sync') is True and v.get('sha256')==h,'Custodia pendiente')
    return rows,originals,targets,guards,ds
class OneDriveStore:
    def __init__(self,run_id,record_dir):
        self.run=run_id;self.dir=record_dir;self.dir.mkdir(exist_ok=False)
    def put_verify(self,seq,data):
        p=self.dir/('{:06d}.json'.format(seq))
        with p.open('xb') as f:f.write(data);f.flush();os.fsync(f.fileno())
        h=sha(data)
        for mode in ('Put','Verify'):
            args=['powershell.exe','-NoProfile','-NonInteractive','-File',str(ROOT/'dbadmin-journal.ps1'),'-Mode',mode,'-RunId',self.run,'-Sequence',str(seq),'-ExpectedSha256',h,'-TimeoutSeconds','120']
            if mode=='Put':args.extend(['-RecordFile',str(p)])
            q=run(args,150);need(q.returncode==0,'Acuse no acreditado')
            a=json.loads(q.stdout);need(a.get('run')==self.run and a.get('seq')==seq and a.get('sha256')==h and a.get('in_sync') is True and a.get('mode')==mode,'Acuse divergente')
        return True
class ReadTransport:
    def __init__(self,ftp,rows,guards):
        from dbadmin_php_publisher_readonly import read
        self.ftp=ftp;self.reader=read;self.allowed={r['target'] for r in rows}|set(guards)
    def read(self,path):
        need(path in self.allowed and isinstance(self.ftp.sock,ssl.SSLSocket) and self.ftp.context.check_hostname and self.ftp.context.verify_mode==ssl.CERT_REQUIRED and self.ftp._prot_p,'FTPS/ruta no acreditada')
        return self.reader(self.ftp,path)
    def change(self,path,value):
        # This adapter must not be enabled by a status check or a synthetic test.
        raise RuntimeError('Escritura productiva no habilitada')
def main():
    need(sys.argv[1:]==['verify-material'],'Publicacion bloqueada')
    rows,o,t,g,ds=material()
    need(len(ds)==23,'Dependencias')
    print('V109_MATERIAL_REAL_55_OK; 35 originales; 20 ausencias; 2 guardas; paquete y custodia; sin FTPS ni escritura')
if __name__=='__main__':
    try:main()
    except Exception:
        print('V109_MATERIAL_DETENIDO; sin escritura productiva')
        sys.exit(1)
