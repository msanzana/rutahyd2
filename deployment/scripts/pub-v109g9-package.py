"""Build the single configuration change from G9 audited immutable commit."""
import hashlib, os, subprocess, zipfile
from pathlib import Path
B0='1a0b28a972c09bf5f18d27e3cf045ea2d30abf4a'
B1='51e49ef4d4f543a59b8e13bdce827b7925d4a912'
def need(ok,msg):
    if not ok: raise SystemExit(msg)
def git(*args):
    return subprocess.check_output(['git','-C','fuente-backend',*args],timeout=60)
def sha(data): return hashlib.sha256(data).hexdigest()
def blobhash(data): return hashlib.sha1(('blob '+str(len(data))+'\0').encode()+data).hexdigest()
need(git('rev-parse','HEAD').decode().strip()==B1,'Candidato distinto')
subprocess.run(['git','-C','fuente-backend','merge-base','--is-ancestor',B0,B1],check=True,timeout=60)
files={x for x in git('diff','--name-only','-z',B0,B1).decode().split('\0') if x}
need(files=={'config/devoluciones.php','tests/devoluciones_habilitacion_v109g9.php'},'Delta distinto')
before=git('show',B0+':config/devoluciones.php')
after=git('show',B1+':config/devoluciones.php')
need(blobhash(before)=='39a562dc20dd9484c6d460f499ec3d483b3528df','Referencia cerrada no conforme')
need(blobhash(after)=='e6370c5b0a7a76ee8acc2cd8326e91495993e441','Configuracion habilitada distinta')
payload={'referencia/backend/config/devoluciones.php':before,'candidato/backend/config/devoluciones.php':after}
payload['SHA256SUMS']=''.join(sha(data)+'  '+path+'\n' for path,data in sorted(payload.items())).encode('ascii')
payload['ESTADO.txt']=('V109G9: activacion exclusiva 602\nBackend '+B1+'\n').encode()
out=Path('paquete');out.mkdir(exist_ok=False)
for path,data in payload.items():
    p=out/path;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(data)
with zipfile.ZipFile('paquete.zip','x',compression=zipfile.ZIP_DEFLATED) as z:
    for path,data in sorted(payload.items()):
        item=zipfile.ZipInfo(path,date_time=(2026,12,1,0,0,0))
        item.external_attr=0o100644<<16
        item.compress_type=zipfile.ZIP_DEFLATED
        z.writestr(item,data,compresslevel=9)
with zipfile.ZipFile('paquete.zip') as z:
    need(z.testzip() is None and set(z.namelist())==set(payload),'ZIP incorrecto')
    need(all(z.read(path)==data for path,data in payload.items()),'ZIP no coincide')
digest=sha(Path('paquete.zip').read_bytes())
with open(os.environ['GITHUB_ENV'],'a') as f:f.write('EXPECTED_SHA='+digest+'\n')
print('V109G9_PAQUETE_OK SHA256='+digest)
