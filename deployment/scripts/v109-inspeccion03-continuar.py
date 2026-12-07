"""Recovery of exactly one interrupted inspection03 run; no generic resume.
Existing records are immutable; no repeated STOR of verified files.
"""
import os,sys,pathlib,uuid,time,json,importlib.util
R=pathlib.Path(__file__).resolve().parent
spec=importlib.util.spec_from_file_location('pub',R/'v109-inspeccion03-publicar.py');p=importlib.util.module_from_spec(spec);spec.loader.exec_module(p)
need=p.need;raw=p.raw;sha=p.sha;tx=p.tx
RUN='v109-inspeccion03-ba0194c3c5a04122a14d79622f3d7b0b'
HEAD4='c64b1f1c3df2cb3cb96d117af526e41f249685315c2d2808227c950d4ab10d94'
HEAD5='f3246aecc8cd45fa6695769c839696c7b125e3e2c2e6a203e31b96c424378766'
D=R/(RUN+'-journal');LOCK=R/'v109-inspeccion-publicacion.lock';EXTRA=R/'v109-inspeccion03-continuacion.lock'
def chain(rows):
    need(p.readjson(LOCK)==dict(run=RUN,plan=p.PLAN,backup=p.BACKUP,package=p.PKG),'Bloqueo divergente')
    e=p.readjson(R/(RUN+'-resultado.json'))
    need(e['run']==RUN and e['plan']==p.PLAN and e['backup']==p.BACKUP and e['package']==p.PKG and e['ci']==p.CI and e['status']=='DETENIDO_INTENTO_INCIERTO' and e['records']==4 and e['head']==HEAD4 and e['verified_files']==1 and e['changes']==2 and e['error']['type']=='TimeoutExpired','Resultado divergente')
    need({f.name for f in D.iterdir()}=={f'{i:06d}.json' for i in range(1,6)},'Inventario journal')
    out=[];prev='0'*64
    for i in range(1,6):
        b=(D/f'{i:06d}.json').read_bytes();d=json.loads(b);h=d.pop('hash')
        need(b==raw(dict(d,hash=h)) and h==sha(raw(d)) and d['previous']==prev and d['seq']==i and d['run']==RUN and d['plan']==p.PLAN and d['backup']==p.BACKUP,'Cadena')
        if i==1:need(d['state']=='HOLDER_AUTHORIZATION' and d['ci']==p.CI and d['package']==p.PKG and d['confirmed_no_concurrent_operations'] is True and d['tax_activation'] is True and d['tax48_nominal_deferred'] is True,'Autorizacion')
        else:
            r=rows[(i-2)//2]
            need(d['state']==('INTENT' if i%2==0 else 'VERIFIED') and d['path']==r['path'] and d['remote']==r['target'] and d['before']==r['original_sha256'] and d['after']==r['target_sha256'],'Registro')
        if i==4:need(h==HEAD4,'Cabeza 4')
        if i==5:need(h==HEAD5,'Cabeza 5')
        prev=h;out.append(b)
    return out
def cloud(i,b,mode):
    args=['powershell.exe','-NoProfile','-NonInteractive','-File',str(R/'dbadmin-journal.ps1'),'-Mode',mode,'-RunId',RUN,'-Sequence',str(i),'-ExpectedSha256',sha(b),'-TimeoutSeconds','180']
    if mode=='Put':args+=['-RecordFile',str(D/f'{i:06d}.json')]
    q=p.a.run(args,210);need(q.returncode==0,'Acuse '+str(i))
    v=json.loads(q.stdout);need(v.get('run')==RUN and v.get('seq')==i and v.get('sha256')==sha(b) and v.get('in_sync') is True and v.get('mode')==mode,'Acuse divergente')
def append(i,b):
    p.save(D/f'{i:06d}.json',b)
    cloud(i,b,'Put');cloud(i,b,'Verify');return True
def mixed(rows,o,v):
    return {r['path']:(v if i<2 else o)[r['path']] for i,r in enumerate(rows)}
def resume(t,rows,o,v,g,j,health,initial=2):
    p.validate(rows,o,v,g);need(initial==2,'Inicio');done=list(rows[:2]);attempts=0;stage='TRANSFERENCIA'
    def change(r,old,new,rollback=False):
        nonlocal attempts
        path=r['target'];p.guard(t,g);need(t.read(path)==old,'Cambio previo')
        j.record('ROLLBACK_INTENT' if rollback else 'INTENT',r,old,new)
        t.close();p.guard(t,g);need(t.read(path)==old,'Cambio posterior al acuse')
        attempts+=1;t.change(path,new);need(t.read(path)==new,'Cotejo posterior')
        j.record('RESTORED' if rollback else 'VERIFIED',r,old,new)
        print('INSPECCION03_CONTINUACION_VERIFICADO '+r['path'],flush=True)
    def result(s,**extra):return dict(status=s,changes=attempts,verified_files=len(done),records=j.seq,head=j.head,stage=stage,**extra)
    try:
        p.audit(t,rows,mixed(rows,o,v),g);health('antes')
        for r in rows[2:]:
            n=r['path'];change(r,o[n],v[n]);done.append(r)
        stage='POSTVERIFICACION';p.audit(t,rows,v,g);health('despues');p.audit(t,rows,v,g)
        p.mark(j,'COMPLETE',verified_files=16,ci=p.CI,recovered_records=5)
        return result('TRANSFERENCIA_VERIFICADA')
    except Exception as e:
        err=p.error_info(e,stage)
        if type(e) is RuntimeError:err['control']=str(e)[:160]
        print('INSPECCION03_CONTINUACION_FALLO '+json.dumps(err),flush=True)
        if j.uncertain or j.pending is not None:return result('DETENIDO_INTENTO_INCIERTO',error=err)
        if attempts==0:return result('DETENIDO_SIN_NUEVAS_ESCRITURAS',error=err)
        try:
            for r in reversed(done):
                n=r['path'];change(r,v[n],o[n],True)
            p.audit(t,rows,o,g);health('restaurado');p.mark(j,'ROLLBACK_COMPLETE',verified_originals=16);done.clear()
            return result('ROLLBACK_VERIFICADO',error=err)
        except Exception as e:return result('ROLLBACK_DETENIDO',error=err,rollback_error=p.error_info(e,'rollback'))
def test():
    pl,b,pkg,ds=p.prep.local();need(sha(b)==p.PLAN and sha(pkg)==p.PKG,'Plan');chain(pl['files'])
    rows=[];o={};v={}
    for r in pl['files']:
        n=r['path'];o[n]=None if r['action']=='crear' else ('old:'+n).encode();v[n]=('new:'+n).encode();rows.append(dict(r,original_sha256=sha(o[n]),target_sha256=sha(v[n])))
    g={x:x.encode() for x in pl['guards']}
    class T(tx.MemoryTransport):
        def close(self):pass
        def dependencies(self):pass
    for label,fail,post,status,changes,seq in [('success',0,False,'TRANSFERENCIA_VERIFICADA',14,35),('rollback',0,True,'ROLLBACK_VERIFICADO',30,67),('write',1,False,'DETENIDO_INTENTO_INCIERTO',1,7)]:
        t=T(rows,mixed(rows,o,v),g,fail);log=[]
        def ack(i,b):
            need(i==len(log)+7,'Secuencia');log.append(b);return True
        j=tx.Journal(RUN,p.PLAN,p.BACKUP,ack);j.seq=6;j.head='f'*64
        def health(phase):
            if post and phase=='despues':raise RuntimeError('Fixture HTTP')
        result=resume(t,rows,o,v,g,j,health)
        need((result['status'],t.writes,j.seq)==(status,changes,seq),'Fixture '+label)
        if label in ('success','rollback'):p.audit(t,rows,v if label=='success' else o,g)
        if label=='write':need(all(t.read(r['target'])==v[r['path']] for r in rows[:2]),'No repetir')
        print('INSPECCION03_CONTINUACION_FIXTURE_OK '+label,flush=True)
def main():
    if sys.argv[1:]==['test']:test();return
    need(sys.argv[1:]==['continue'],'Modo')
    rows,o,v,g,ds=p.material();logs=chain(rows)
    need(not EXTRA.exists() and not (R/'v109-publicacion.lock').exists() and not (R/'v109-continuacion.lock').exists(),'Intento activo')
    import tkinter as tk
    from tkinter import simpledialog,messagebox
    root=tk.Tk();root.withdraw();t=None;pw=None;locked=False;started=False
    try:
        pw=simpledialog.askstring('Ruta H&D — recuperar inspeccion 03','Clave FTP para cotejar los 16 archivos. No se almacena.',show='*',parent=root)
        if not pw:return
        p.save(EXTRA,raw(dict(run=RUN,head=HEAD5,epoch=int(time.time()))));locked=True
        t=p.Fresh(pw,rows,g,ds);pw=None
        p.audit(t,rows,mixed(rows,o,v),g);p.http('antes');t.close()
        print('INSPECCION03_RECOTEJO_OK 2 candidatos y 14 originales/ausencias; 7 guardas; 29 dependencias',flush=True)
        for i,b in enumerate(logs,1):
            # Only finish exact existing immutable record 5; never overwrite divergent evidence.
            if i==5:cloud(i,b,'Put')
            cloud(i,b,'Verify')
        print('INSPECCION03_JOURNAL_RECUPERADO_OK 5 registros',flush=True)
        if not messagebox.askyesno('Ruta H&D — continuar 14 archivos','Se comprobaron los 2 archivos publicados y los 14 pendientes; registro 5 recuperado. Autoriza continuar exclusivamente desde el tercer archivo del mismo paquete, sin DDL/DML y con rollback. Confirma que no hay usuarios ni otro publicador. ¿Continuar?',parent=root):return
        need(chain(rows)==logs,'Registros cambiaron')
        j=tx.Journal(RUN,p.PLAN,p.BACKUP,append);j.seq=5;j.head=HEAD5;t.journal=j
        started=True;p.mark(j,'HOLDER_RESUME_AUTHORIZATION',ci=p.CI,confirmed_no_concurrent_operations=True,verified_prefix=2,epoch=int(time.time()))
        result=resume(t,rows,o,v,g,j,p.http);result.update(run=RUN,plan=p.PLAN,backup=p.BACKUP,package=p.PKG,ci=p.CI,epoch=int(time.time()),remote_readback=False)
        p.save(R/(RUN+'-continuacion-resultado.json'),raw(result));print(result['status'],flush=True)
        if result['status'] in ('TRANSFERENCIA_VERIFICADA','ROLLBACK_VERIFICADO'):
            LOCK.rename(R/(RUN+'-lock-historico.json'));EXTRA.rename(R/(RUN+'-continuacion-lock-historico.json'));locked=False
        messagebox.showinfo('Ruta H&D',result['status']+'\nArchivos verificados: '+str(result['verified_files'])+'\nRegistros: '+str(result['records']),parent=root)
        if result['status']!='TRANSFERENCIA_VERIFICADA':raise SystemExit(2)
    except Exception as e:
        print('INSPECCION03_RECUPERACION_DETENIDA '+json.dumps(p.error_info(e,'recuperacion')),flush=True)
        if type(e) is RuntimeError:print('CONTROL '+str(e)[:160],flush=True)
        messagebox.showerror('Ruta H&D','Recuperacion detenida. Conservar bloqueo y registros; no duplicar publicador.',parent=root);raise SystemExit(1)
    finally:
        if t is not None:t.close();t.pw=None
        if locked and not started:EXTRA.rename(R/(RUN+'-preflight-'+uuid.uuid4().hex+'.json'))
        pw=None;root.destroy()
if __name__=='__main__':main()
