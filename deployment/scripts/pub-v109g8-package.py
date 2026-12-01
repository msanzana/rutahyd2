"""V109G8: build exact six-file delta from audited immutable Git trees.
No FTP, network requests or production data. All scripts are pinned by workflow.
"""
import hashlib, os, subprocess, zipfile
from pathlib import Path

B0='51c6986ca0f3fed62f7f6dbdfc40754528506efd'
B1='1a0b28a972c09bf5f18d27e3cf045ea2d30abf4a'
F0='9c1b0a33c5754eb0ceeae9752a301b4edd4fda88'
F1='23a20c2104be39c99ddf29857fb11d081bc9d601'
BACKEND={
    'app/Http/Controllers/DevolucionesInventarioControlador.php',
    'app/Services/LectorBaseValorizadaInventario.php',
    'app/Services/LectorSaldoDevolucionReferencia.php',
    'app/Services/ReferenciaDevolucionCompra.php',
}
FRONTEND={'assets/js/inventario-v104.js'}

def need(ok,msg):
    if not ok: raise SystemExit(msg)
def git(repo,*args):
    return subprocess.check_output(['git','-C',repo,*args],timeout=60)
def sha(x): return hashlib.sha256(x).hexdigest()
def blob(repo,ref,path):
    return git(repo,'show',ref+':'+path)
def delta(repo,base,head,expected):
    need(git(repo,'rev-parse','HEAD').decode().strip()==head,'Candidato distinto')
    subprocess.run(['git','-C',repo,'merge-base','--is-ancestor',base,head],check=True,timeout=60)
    files=git(repo,'diff','--name-only','-z',base,head).decode().split('\0')
    files={x for x in files if x and not x.startswith('tests/')}
    need(files==expected,'Delta productivo distinto: '+repo)
def main():
    delta('fuente-backend',B0,B1,BACKEND)
    delta('fuente-frontend',F0,F1,FRONTEND)
    cfg=blob('fuente-backend',B1,'config/devoluciones.php')
    need(cfg==blob('fuente-backend',B0,'config/devoluciones.php'),'Guardas cambiadas')
    need(hashlib.sha1(('blob '+str(len(cfg))+'\0').encode()+cfg).hexdigest()=='39a562dc20dd9484c6d460f499ec3d483b3528df','Configuracion distinta de G6D')
    out=Path('paquete');out.mkdir(exist_ok=False)
    payload={}
    for repo,area,base,head,paths in [('fuente-backend','backend',B0,B1,BACKEND),('fuente-frontend','frontend',F0,F1,FRONTEND)]:
        for path in sorted(paths):
            before,after=blob(repo,base,path),blob(repo,head,path)
            need(before!=after,'Archivo sin delta')
            payload['referencia/'+area+'/'+path]=before
            payload['candidato/'+area+'/'+path]=after
    index=blob('fuente-frontend',F0,'index.html')
    need(index==blob('fuente-frontend',F1,'index.html'),'HTML inesperado')
    old=b'src="assets/js/inventario-v104.js?v=20261129-v109g6a"'
    new=b'src="assets/js/inventario-v104.js?v=20261201-v109g8"'
    need(index.count(old)==1 and new not in index and index.count(b'data-nav="bodega_devoluciones"')==1,'Ancla HTML inesperada')
    payload['referencia/frontend/index.html']=index
    payload['candidato/frontend/index.html']=index.replace(old,new,1)
    need(len(payload)==12,'Alcance distinto de seis archivos')
    payload['SHA256SUMS']=''.join(sha(data)+'  '+path+'\n' for path,data in sorted(payload.items())).encode('ascii')
    payload['ESTADO.txt']=('V109G8: delta protegido, guardas cerradas\nBackend '+B1+'\nFrontend '+F1+'\n').encode()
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
    print('V109G8_PAQUETE_OK SHA256='+digest)
if __name__=='__main__':main()
