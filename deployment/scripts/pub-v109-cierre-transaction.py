"""V109 local transaction core. No network in test mode. Production entry deliberately disabled.
55 exact destinations; never write without a verified immutable journal acknowledgement.
Ambiguous operations stop all automatic changes; do not overwrite unrecognized bytes.
"""
import hashlib,json
def need(v,m):
    if not v:raise RuntimeError(m)
def digest(v):return None if v is None else hashlib.sha256(v).hexdigest()
def raw(v):return json.dumps(v,sort_keys=True,separators=(',',':'),ensure_ascii=True).encode()
def validate(rows,originals,targets,guards):
    need(len(rows)==55 and len(originals)==len(targets)==55 and len(guards)==2,'Inventario')
    names=[r['path'] for r in rows];remote=[r['target'] for r in rows]
    need(len(set(names))==len(set(remote))==55 and set(names)==set(originals)==set(targets) and not set(remote)&set(guards),'Rutas')
    need([r['order'] for r in rows]==list(range(1,56)) and names[-1]=='frontend/index.html','Orden')
    backend=[i for i,n in enumerate(names) if n.startswith('backend/')]
    frontend=[i for i,n in enumerate(names) if n.startswith('frontend/')]
    need(len(backend)==47 and len(frontend)==8 and max(backend)<min(frontend) and names[max(backend)]=='backend/routes/api.php','Orden backend/frontend')
    for r in rows:
        n=r['path'];old=originals[n];new=targets[n]
        need((r['action']=='crear' and old is None or r['action']=='reemplazar' and old is not None) and isinstance(new,bytes) and digest(old)==r['original_sha256'] and digest(new)==r['target_sha256'],'Bytes fuera de contrato')
    need(sum(v is None for v in originals.values())==20,'Ausencias')
class Journal:
    def __init__(self,run,plan,backup,put_verify):
        self.run=run;self.plan=plan;self.backup=backup;self.put_verify=put_verify;self.seq=0;self.head='0'*64;self.pending=None;self.uncertain=False
    def record(self,state,row,before,after):
        need(not self.uncertain,'Journal incierto')
        n=row['path']
        if state in ('INTENT','ROLLBACK_INTENT'):
            need(self.pending is None,'Intento pendiente')
        else:
            need(self.pending==(n,'INTENT' if state=='VERIFIED' else 'ROLLBACK_INTENT'),'Cierre sin intento')
        body=dict(run=self.run,seq=self.seq+1,plan=self.plan,backup=self.backup,previous=self.head,state=state,path=n,remote=row['target'],before=digest(before),after=digest(after))
        h=digest(raw(body));data=raw(dict(body,hash=h))
        # Treat even an unsuccessful acknowledgment as uncertain: provider may have persisted it.
        self.uncertain=True
        ack=self.put_verify(self.seq+1,data)
        need(ack is True,'Acuse no acreditado')
        self.seq+=1;self.head=h;self.pending=(n,state) if state in ('INTENT','ROLLBACK_INTENT') else None;self.uncertain=False
def transact(rows,originals,targets,guards,transport,journal,health):
    validate(rows,originals,targets,guards)
    complete=[];stage='PREFLIGHT';changes=0
    def guard():
        for p,v in guards.items():need(transport.read(p)==v,'Guarda divergente')
    def verify(expected):
        guard()
        for r in rows:need(transport.read(r['target'])==expected[r['path']],'Cotejo divergente')
    def change(row,old,new,rollback=False):
        nonlocal changes
        p=row['target'];guard();need(transport.read(p)==old,'Cambio previo')
        need(new is not None or rollback and row['action']=='crear','Borrado fuera de contrato')
        journal.record('ROLLBACK_INTENT' if rollback else 'INTENT',row,old,new)
        guard();need(transport.read(p)==old,'Cambio posterior a acuse')
        # A failure after INTENT leaves pending evidence and prohibits more operations.
        changes+=1;transport.change(p,new)
        need(transport.read(p)==new,'Cotejo posterior')
        journal.record('RESTORED' if rollback else 'VERIFIED',row,old,new)
    try:
        health('antes');verify(originals)
        stage='TRANSFERENCIA'
        for row in rows:
            n=row['path'];change(row,originals[n],targets[n]);complete.append(row)
        stage='POSTVERIFICACION';verify(targets);health('despues');verify(targets)
        return dict(status='TRANSFERENCIA_VERIFICADA',changes=changes,records=journal.seq,head=journal.head)
    except Exception:
        if journal.uncertain or journal.pending is not None:
            return dict(status='DETENIDO_INTENTO_INCIERTO',changes=changes,records=journal.seq,head=journal.head,stage=stage)
        if not complete:
            return dict(status='BLOQUEADO_SIN_ESCRITURAS',changes=changes,records=journal.seq,head=journal.head,stage=stage)
        try:
            for row in reversed(complete):
                n=row['path'];change(row,targets[n],originals[n],True)
            verify(originals);health('restaurado')
            return dict(status='ROLLBACK_VERIFICADO',changes=changes,records=journal.seq,head=journal.head,stage=stage)
        except Exception:
            return dict(status='ROLLBACK_DETENIDO',changes=changes,records=journal.seq,head=journal.head,stage=stage)
class MemoryTransport:
    def __init__(self,rows,old,guards,fail_write=None):
        self.data={**guards,**{r['target']:old[r['path']] for r in rows}};self.writes=0;self.fail=fail_write
    def read(self,p):return self.data[p]
    def change(self,p,v):
        self.writes+=1
        if self.writes==self.fail:raise RuntimeError('Fallo simulado')
        self.data[p]=v
def fixture(plan):
    rows=[];old={};new={}
    for r in plan['files']:
        n=r['path'];a=None if r['action']=='crear' else ('old:'+n).encode();b=('new:'+n).encode()
        old[n]=a;new[n]=b;rows.append(dict(r,original_sha256=digest(a),target_sha256=digest(b)))
    guards={g['path']:('guard:'+g['path']).encode() for g in plan['guards']}
    for label,fail_ack,fail_write,fail_health,status,n,records in [
       ('full',0,0,False,'TRANSFERENCIA_VERIFICADA',55,110),
       ('rollback',0,0,True,'ROLLBACK_VERIFICADO',110,220),
       ('ack',49,0,False,'DETENIDO_INTENTO_INCIERTO',24,48),
       ('write',0,25,False,'DETENIDO_INTENTO_INCIERTO',25,49),
       ('noack',1,0,False,'DETENIDO_INTENTO_INCIERTO',0,0)]:
        t=MemoryTransport(rows,old,guards,fail_write);chain=[]
        def ack(i,b):
            if i==fail_ack:return False
            need(i==len(chain)+1,'Secuencia');chain.append(b);return True
        j=Journal(label,'a'*64,'b'*64,ack)
        def health(phase):
            if fail_health and phase=='despues':raise RuntimeError('HTTP simulado')
        result=transact(rows,old,new,guards,t,j,health)
        need((result['status'],result['changes'],result['records'],t.writes)==(status,n,records,n),'Fixture '+label)
        prev='0'*64
        for i,b in enumerate(chain,1):
            r=json.loads(b);h=r.pop('hash');need(r['seq']==i and r['previous']==prev and h==digest(raw(r)),'Cadena');prev=h
        need(prev==j.head,'Cabeza')
        expected=new if label=='full' else old if label=='rollback' else None
        if expected is not None:
            need(all(t.read(r['target'])==expected[r['path']] for r in rows),'Estado final')
        need(all(t.read(p)==v for p,v in guards.items()),'Guarda')
        print('V109_55_FIXTURE_OK '+label+' '+status+' cambios='+str(n)+' registros='+str(records),flush=True)
if __name__=='__main__':
    import sys,pathlib
    need(sys.argv[1:]==['test'],'Publicacion productiva no habilitada')
    p=pathlib.Path(__file__).resolve().parent/'v109-plan-final-1796504794596.json';b=p.read_bytes()
    need(digest(b)=='d5fa12895f04e5b65919f51663a9468b323e5fb8c2112115cf2cfbc789005b2f','Plan historico divergente')
    fixture(json.loads(b));print('V109_NUCLEO_55_OK; SIN RED NI ESCRITURAS PRODUCTIVAS')
