"""Read-only reconciliation of the interrupted V109 run. Never unlock or write hosting."""
import os,sys,pathlib,json,hashlib,time,uuid
from dbadmin_php_publisher_readonly import connect,read,error_info
import tkinter as tk
from tkinter import simpledialog,messagebox
ROOT=pathlib.Path(__file__).resolve().parent
RUN='v109-live-3a4d73f3d77747c39c12811f13e7ced4'
PLAN='d5fa12895f04e5b65919f51663a9468b323e5fb8c2112115cf2cfbc789005b2f'
BACKUP='11129186edd6d1ba17af974fc4964bd0082950286a62cb540110a6dce19a4430'
def sha(x):return hashlib.sha256(x).hexdigest()
def digest(x):return None if x is None else sha(x)
def raw(x):return json.dumps(x,sort_keys=True,separators=(',',':'),ensure_ascii=True).encode()
def need(v,m):
    if not v:raise RuntimeError(m)
def main():
    b=(ROOT/'v109-plan-final-1796504794596.json').read_bytes();need(sha(b)==PLAN,'Plan')
    p=json.loads(b);rows=p['files'];need(len(rows)==55 and len(p['guards'])==2,'Inventario')
    lock=json.loads((ROOT/'v109-publicacion.lock').read_bytes())
    result=json.loads((ROOT/(RUN+'-resultado.json')).read_bytes())
    need(lock['run']==RUN and lock['plan']==PLAN and lock['backup']==BACKUP and result['status']=='DETENIDO_INTENTO_INCIERTO' and result['records']==6 and result['changes']==3,'Intento')
    local=ROOT/(RUN+'-journal')
    cloud=pathlib.Path(os.environ['OneDrive'])/'Ruta H&D - Respaldos privados'/'04 - Registro y evidencias'/RUN
    files=[f'{i:06d}.json' for i in range(1,7)]
    need(sorted(x.name for x in local.iterdir())==files and sorted(x.name for x in cloud.iterdir())==files,'Journal')
    prev='0'*64
    for i,n in enumerate(files,1):
        b=(local/n).read_bytes();need((cloud/n).read_bytes()==b,'Custodia journal')
        r=json.loads(b);h=r.pop('hash')
        need(r['seq']==i and r['run']==RUN and r['plan']==PLAN and r['backup']==BACKUP and r['previous']==prev and sha(raw(r))==h,'Cadena')
        if i==1:need(r['state']=='HOLDER_AUTHORIZATION' and r['confirmed_no_concurrent_operations'] is True,'Autorizacion')
        else:
            row=rows[(i-2)//2]
            need(r['path']==row['path'] and r['remote']==row['target'] and r['before']==row['original_sha256'] and r['after']==row['target_sha256'] and r['state']==('INTENT' if i%2==0 else 'VERIFIED'),'Registro')
        prev=h
    need(prev==result['head'],'Cabeza')
    root=tk.Tk();root.withdraw();f=None;pw=None
    try:
        pw=simpledialog.askstring('Ruta H&D — diagnostico de solo lectura','Se detuvo el tercer archivo. Introduce la clave FTP para comprobar los archivos reales. No se modificara el sitio.',show='*',parent=root)
        if not pw:print('V109_RECONCILIACION_CANCELADA');return
        f=connect(pw);pw=None
        checks=[]
        for r in rows:
            b=read(f,r['target']);h=digest(b)
            state='CANDIDATO' if h==r['target_sha256'] else 'ORIGINAL' if h==r['original_sha256'] else 'DIVERGENTE'
            checks.append(dict(path=r['path'],actual_sha256=h,state=state,bytes=None if b is None else len(b)))
            if len(checks)<=3:print('V109_RECONCILIACION '+r['path']+' '+state,flush=True)
        guards=[dict(path=g['path'],match=digest(read(f,g['path']))==g['actual_sha256']) for g in p['guards']]
        report=dict(status='V109_RECONCILIACION_LECTURA_OK',run=RUN,plan=PLAN,backup=BACKUP,head=prev,rows=checks,guards=guards,production_writes=0,epoch=int(time.time()))
        out=ROOT/(RUN+'-reconciliacion-'+uuid.uuid4().hex+'.json')
        with out.open('xb') as q:q.write(raw(report));q.flush();os.fsync(q.fileno())
        print('V109_RECONCILIACION_LECTURA_OK '+out.name,flush=True)
        messagebox.showinfo('Ruta H&D','Diagnostico de solo lectura finalizado. Se conserva el bloqueo de publicacion. Comunica el resultado en el chat.',parent=root)
    except Exception as e:
        print('V109_RECONCILIACION_DETENIDA '+json.dumps(error_info(e,'lectura')),flush=True)
        messagebox.showerror('Ruta H&D','No se pudo completar la lectura. No se realizaron cambios.',parent=root)
        raise SystemExit(1)
    finally:
        if f is not None:f.close()
        pw=None;root.destroy()
if __name__=='__main__':main()
