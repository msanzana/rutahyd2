"""Recovery of one precisely identified interrupted V109 run.
Never rerun the original publication. Requires fresh local session and holder confirmation.
Keeps original evidence and lock until complete verification. Stops on any ambiguous change.
"""
import pathlib,os,sys,json,io,time,uuid,importlib.util,subprocess
ROOT=pathlib.Path(__file__).resolve().parent
def load(n,f):
    s=importlib.util.spec_from_file_location(n,ROOT/f);m=importlib.util.module_from_spec(s);s.loader.exec_module(m);return m
live=load('live','pub-v109-cierre-live.py');a=live.a;tx=a.tx
from dbadmin_php_publisher_readonly import error_info
RUN='v109-live-3a4d73f3d77747c39c12811f13e7ced4'
HEAD='cfe9a266ee2237e8f585b88faaf88e2e67d1c78ba1f2ee2c08793f1753f29d73'
REPORT=RUN+'-reconciliacion-b5966f55eafc46698bbcc47b91803292.json'
EMPTY=tx.digest(b'')
def need(v,m):tx.need(v,m)
def readjson(p):return json.loads(p.read_bytes())
def save(p,x):live.save(p,tx.raw(x))
def guard(t,g):
    for p,v in g.items():need(t.read(p)==v,'Guarda divergente')
def old_chain(rows):
    lock=readjson(ROOT/'v109-publicacion.lock');res=readjson(ROOT/(RUN+'-resultado.json'));report=readjson(ROOT/REPORT)
    need(lock['run']==RUN and lock['plan']==a.PLAN and lock['backup']==a.BACKUP and res['status']=='DETENIDO_INTENTO_INCIERTO' and res['records']==6 and res['changes']==3 and res['head']==HEAD,'Intento anterior')
    need(report['status']=='V109_RECONCILIACION_LECTURA_OK' and report['run']==RUN and report['head']==HEAD and report['plan']==a.PLAN and report['backup']==a.BACKUP and len(report['rows'])==55 and len(report['guards'])==2 and all(g['match'] is True for g in report['guards']),'Diagnostico')
    need([r['state'] for r in report['rows']]==['CANDIDATO','CANDIDATO','DIVERGENTE']+['ORIGINAL']*52,'Estado anterior')
    for i,r in enumerate(report['rows']):
        q=rows[i];need(r['path']==q['path'] and r['actual_sha256']==(q['target_sha256'] if i<2 else EMPTY if i==2 else q['original_sha256']),'Huella informe')
    need(report['rows'][2]['bytes']==0 and rows[2]['path']=='backend/config/compras_unidades.php' and rows[2]['original_sha256'] is None,'Reparacion fuera de alcance')
    local=ROOT/(RUN+'-journal');cloud=pathlib.Path(os.environ['OneDrive'])/'Ruta H&D - Respaldos privados'/'04 - Registro y evidencias'/RUN
    names=[f'{i:06d}.json' for i in range(1,7)]
    need(sorted(x.name for x in local.iterdir())==names and sorted(x.name for x in cloud.iterdir())==names,'Inventario anterior')
    prev='0'*64
    for i,n in enumerate(names,1):
        b=(local/n).read_bytes();need((cloud/n).read_bytes()==b,'Registro anterior divergente')
        r=json.loads(b);h=r.pop('hash')
        need(r['seq']==i and r['run']==RUN and r['plan']==a.PLAN and r['backup']==a.BACKUP and r['previous']==prev and tx.digest(tx.raw(r))==h,'Cadena anterior')
        if i==1:need(r['state']=='HOLDER_AUTHORIZATION' and r['confirmed_no_concurrent_operations'] is True and r['package']==a.PKG,'Autorizacion anterior')
        else:
            q=rows[(i-2)//2];need(r['path']==q['path'] and r['remote']==q['target'] and r['before']==q['original_sha256'] and r['after']==q['target_sha256'] and r['state']==('INTENT' if i%2==0 else 'VERIFIED'),'Registro anterior')
        prev=h
    need(prev==HEAD,'Cabeza anterior')
class RecoveryJournal:
    def __init__(self,run,put):
        self.run=run;self.put=put;self.seq=0;self.head='0'*64;self.pending=None;self.uncertain=False
    def record(self,state,row=None,old=None,new=None,**extra):
        need(not self.uncertain,'Registro incierto')
        intent=state in ('REPAIR_INTENT','INTENT','ROLLBACK_INTENT')
        if intent:need(self.pending is None,'Intento pendiente')
        elif state in ('REPAIR_VERIFIED','VERIFIED','RESTORED'):
            expected={'REPAIR_VERIFIED':'REPAIR_INTENT','VERIFIED':'INTENT','RESTORED':'ROLLBACK_INTENT'}[state]
            need(row is not None and self.pending==(row['path'],expected),'Cierre sin intento')
        else:need(self.pending is None and state in ('RECOVERY_AUTHORIZATION','COMPLETE','ROLLBACK_COMPLETE'),'Estado')
        body=dict(run=self.run,seq=self.seq+1,plan=a.PLAN,backup=a.BACKUP,package=a.PKG,previous=self.head,prior_run=RUN,prior_head=HEAD,state=state,**extra)
        if row is not None:body.update(path=row['path'],remote=row['target'],before=tx.digest(old),after=tx.digest(new))
        h=tx.digest(tx.raw(body));self.uncertain=True
        need(self.put(self.seq+1,tx.raw(dict(body,hash=h))) is True,'Acuse no acreditado')
        self.seq+=1;self.head=h;self.pending=(row['path'],state) if intent else None;self.uncertain=False
class FreshTransport(live.Transport):
    def write_exact(self,row,old,new,j,state):
        need(not j.uncertain and j.pending==(row['path'],state) and self.rows.get(row['target'])==row,'Intento no autorizado')
        if state=='REPAIR_INTENT':
            need(row['path']=='backend/config/compras_unidades.php' and row['original_sha256'] is None and old==b'' and tx.digest(new)==row['target_sha256'],'Reparacion no autorizada')
        elif state=='INTENT':
            need(tx.digest(old)==row['original_sha256'] and tx.digest(new)==row['target_sha256'],'Bytes no autorizados')
        elif state=='ROLLBACK_INTENT':
            need(tx.digest(old)==row['target_sha256'] and tx.digest(new)==row['original_sha256'],'Rollback no autorizado')
        else:raise RuntimeError('Estado no autorizado')
        need(new is not None or state=='ROLLBACK_INTENT' and row['action']=='crear','Borrado prohibido')
        # No idle connection across durable acknowledgment; no automatic retry of write.
        self.close();guard(self,self.guards);need(self.read(row['target'])==old,'Cambio posterior al acuse')
        f=self.session()
        try:
            if new is None:f.delete(row['target'])
            else:f.storbinary('STOR '+row['target'],io.BytesIO(new))
        finally:self.close()
        need(self.read(row['target'])==new,'Cotejo posterior divergente')
def audit(t,rows,expected,g):
    guard(t,g)
    for row in rows:need(t.read(row['target'])==expected[row['path']],'Estado divergente '+row['path'])
    t.dependencies();guard(t,g)
def execute(t,rows,o,v,g,j,health):
    done=list(rows[:2]);attempts=0;stage='REPAIR'
    def change(row,old,new,state):
        nonlocal attempts
        guard(t,g);need(t.read(row['target'])==old,'Cambio previo')
        j.record(state,row,old,new);attempts+=1
        t.write_exact(row,old,new,j,state)
        j.record({'REPAIR_INTENT':'REPAIR_VERIFIED','INTENT':'VERIFIED','ROLLBACK_INTENT':'RESTORED'}[state],row,old,new)
        print('V109_CONTINUACION_OK '+row['path']+' '+str(len(done)+1)+'/55',flush=True)
    try:
        r=rows[2];change(r,b'',v[r['path']],'REPAIR_INTENT');done.append(r)
        stage='TRANSFERENCIA'
        for r in rows[3:]:
            n=r['path'];change(r,o[n],v[n],'INTENT');done.append(r)
        stage='POSTVERIFICACION';audit(t,rows,v,g);health('despues');audit(t,rows,v,g)
        j.record('COMPLETE',verified_files=55,prior_verified=2,repair_verified=True)
        return dict(status='TRANSFERENCIA_VERIFICADA',attempts=attempts,verified_files=55,records=j.seq,head=j.head)
    except Exception as exc:
        info=error_info(exc,stage)
        if type(exc) is RuntimeError:info['control']=str(exc)[:160]
        print('V109_CONTINUACION_FALLO '+json.dumps(info),flush=True)
        if j.uncertain or j.pending is not None or len(done)<3 or stage!='POSTVERIFICACION':
            return dict(status='DETENIDO_INTENTO_INCIERTO',attempts=attempts,verified_files=len(done),records=j.seq,head=j.head,error=info)
        # Only a fully verified transfer with a recognized postcheck failure is eligible for rollback.
        try:
            for r in reversed(done):
                n=r['path'];change(r,v[n],o[n],'ROLLBACK_INTENT')
            audit(t,rows,o,g);health('restaurado');j.record('ROLLBACK_COMPLETE',verified_originals=55)
            return dict(status='ROLLBACK_VERIFICADO',attempts=attempts,verified_files=0,records=j.seq,head=j.head,error=info)
        except Exception as e:
            return dict(status='ROLLBACK_DETENIDO',attempts=attempts,records=j.seq,head=j.head,error=error_info(e,'rollback'))
def test():
    # Test exact 55 order with a memory-only fixture and immutable in-memory journal.
    b=(ROOT/'v109-plan-final-1796504794596.json').read_bytes();need(tx.digest(b)==a.PLAN,'Plan')
    rows=[];o={};v={}
    for r in json.loads(b)['files']:
        n=r['path'];o[n]=None if r['original_sha256'] is None else ('old:'+n).encode();v[n]=('new:'+n).encode();rows.append(dict(r,original_sha256=tx.digest(o[n]),target_sha256=tx.digest(v[n])))
    g={'/guard/a':b'a','/guard/b':b'b'}
    class Fake:
        def __init__(self,fail):
            self.data={**g,**{r['target']:v[r['path']] if i<2 else b'' if i==2 else o[r['path']] for i,r in enumerate(rows)}};self.n=0;self.fail=fail
        def read(self,p):return self.data[p]
        def dependencies(self):pass
        def write_exact(self,r,old,new,j,state):
            need(j.pending==(r['path'],state) and self.read(r['target'])==old,'Fixture')
            self.n+=1
            if self.fail==self.n:raise RuntimeError('Fixture escritura')
            self.data[r['target']]=new
    for label,fail,ackfail,healthfail,expected,n in [('ok',0,0,False,'TRANSFERENCIA_VERIFICADA',53),('write',1,0,False,'DETENIDO_INTENTO_INCIERTO',1),('ack',0,2,False,'DETENIDO_INTENTO_INCIERTO',0),('rollback',0,0,True,'ROLLBACK_VERIFICADO',108)]:
        t=Fake(fail);chain=[]
        def ack(i,b):
            if i==ackfail:return False
            need(i==len(chain)+1,'Secuencia');chain.append(b);return True
        j=RecoveryJournal(label,ack);j.record('RECOVERY_AUTHORIZATION')
        def health(phase):
            if healthfail and phase=='despues':raise RuntimeError('Fixture HTTP')
        result=execute(t,rows,o,v,g,j,health);need(result['status']==expected and t.n==n,'Fixture '+label)
        if label in ('ok','rollback'):audit(t,rows,v if label=='ok' else o,g)
        print('V109_RECOVERY_FIXTURE_OK '+label,flush=True)
def main():
    if sys.argv[1:]==['test']:test();return
    need(sys.argv[1:]==['continue'],'Modo')
    import tkinter as tk
    from tkinter import simpledialog,messagebox
    root=tk.Tk();root.withdraw();t=None;pw=None
    marker=ROOT/'v109-continuacion.lock'
    try:
        need(not marker.exists(),'Continuacion previa: no reintentar')
        rows,o,v,g,ds=a.material();old_chain(rows)
        pw=simpledialog.askstring('Ruta H&D — continuar V109','Clave FTP. Se verificaran los 2 archivos correctos, el archivo vacio y los 52 pendientes. No se repetiran los dos correctos.',show='*',parent=root)
        if not pw:return
        t=FreshTransport(pw,rows,g,ds);pw=None
        expected={r['path']:v[r['path']] if i<2 else b'' if i==2 else o[r['path']] for i,r in enumerate(rows)}
        audit(t,rows,expected,g);live.http('antes')
        need(len(v[rows[2]['path']])==119,'Longitud reparacion')
        if not messagebox.askyesno('Ruta H&D — continuar publicacion','Confirmado: dos archivos correctos, tercer archivo vacio de 0 bytes, 52 pendientes y guardas intactas. Autorizar reparar exclusivamente compras_unidades.php y publicar los 52 restantes, sin DDL, sin usuarios ni despliegues concurrentes?',parent=root):return
        run='v109-recovery-'+uuid.uuid4().hex
        save(marker,dict(run=run,prior_run=RUN,prior_head=HEAD,plan=a.PLAN,backup=a.BACKUP))
        store=a.OneDriveStore(run,ROOT/(run+'-journal'));j=RecoveryJournal(run,store.put_verify)
        j.record('RECOVERY_AUTHORIZATION',confirmed_no_concurrent_operations=True,observed_empty_sha256=EMPTY,repair_path=rows[2]['path'],prior_verified=2,remaining=52,epoch=int(time.time()))
        result=execute(t,rows,o,v,g,j,live.http);result.update(run=run,prior_run=RUN,prior_head=HEAD,plan=a.PLAN,backup=a.BACKUP,package=a.PKG,epoch=int(time.time()),remote_readback=False)
        save(ROOT/(run+'-resultado.json'),result)
        print(result['status'],flush=True)
        if result['status'] in ('TRANSFERENCIA_VERIFICADA','ROLLBACK_VERIFICADO'):
            # Preserve original lock as historical evidence, not delete it silently.
            (ROOT/'v109-publicacion.lock').rename(ROOT/(RUN+'-lock-historico.json'))
            marker.rename(ROOT/(run+'-lock-historico.json'))
        messagebox.showinfo('Ruta H&D',result['status']+'\nArchivos verificados: '+str(result.get('verified_files','incierto')),parent=root)
        if result['status']!='TRANSFERENCIA_VERIFICADA':raise SystemExit(2)
    except Exception as e:
        print('V109_CONTINUACION_DETENIDA '+json.dumps(error_info(e,'recovery')),flush=True)
        if type(e) is RuntimeError:print('CONTROL '+str(e)[:160],flush=True)
        messagebox.showerror('Ruta H&D','Continuacion detenida. No reintentar; conservar el registro y bloqueo.',parent=root);raise SystemExit(1)
    finally:
        if t is not None:t.close();t.pw=None
        pw=None;root.destroy()
if __name__=='__main__':main()
