"""G23E transfer core. Transport is injected; no production connector."""
import hashlib,json,os
from pathlib import Path
def digest(data):return None if data is None else hashlib.sha256(data).hexdigest()
def require(ok,msg):
    if not ok:raise RuntimeError(msg)

def transact(rows,originals,targets,connect,read,write,verify,health,journal):
    attempted=[];errors=[]
    def record(state,extra=None):
        data=dict(state=state,attempted=[r['path'] for r in attempted],errors=errors,extra=extra)
        with open(journal,'a',encoding='utf-8') as f:
            f.write(json.dumps(data,sort_keys=True)+'\n');f.flush();os.fsync(f.fileno())
    require(len(rows)==49 and len({r['path'] for r in rows})==49,'Plan invalido')
    require(set(originals)==set(targets) and set(originals)=={r['path'] for r in rows},'Bytes incompletos')
    require(rows[-1]['path']=='frontend/index.html','Orden invalido')
    for r in rows:
        p=r['path']
        require(r['action'] in ('crear','reemplazar') and digest(originals[p])==r['before_sha256'] and digest(targets[p])==r['after_sha256'],'Huella invalida')
        require((originals[p] is None)==(r['action']=='crear'),'Accion invalida')
    try:
        health('antes')
        with connect() as f:
            verify(f,originals)
            for r in rows:
                p=r['path']
                require(read(f,r)==originals[p],'Cambio previo a transferencia: '+p)
                attempted.append(r)
                record('INTENTO_ANTES_DE_STOR',p)
                write(f,r,targets[p])
                require(read(f,r)==targets[p],'Cotejo inmediato fallo: '+p)
                record('BYTES_VERIFICADOS',p)
            verify(f,targets)
        health('despues')
        # Reopen and verify after the application check, not only before it.
        with connect() as f:verify(f,targets)
        record('TRANSFERENCIA_VERIFICADA')
        return 'TRANSFERENCIA_VERIFICADA',len(attempted),[]
    except BaseException as exc:
        if not attempted:
            record('BLOQUEADO_SIN_ESCRITURAS',dict(tipo=type(exc).__name__,razon=getattr(exc,'reason',None)))
            return 'BLOQUEADO_SIN_ESCRITURAS',0,[]
        # Do not overwrite unexpected external changes. Rollback only attempted
        # paths; a missing original replacement requires manual intervention
        # rather than treating absence as a successful partial STOR.
        for r in reversed(attempted):
            p=r['path'];old=originals[p];new=targets[p]
            try:
                with connect() as f:
                    cur=read(f,r)
                    require(cur==old or cur==new or (cur is not None and new.startswith(cur)), 'Cambio externo inesperado')
                    if cur!=old:write(f,r,old)
                    require(read(f,r)==old,'Restauracion no coincide')
                record('RESTAURADO',p)
            except BaseException:
                errors.append(p)
        try:
            with connect() as f:verify(f,originals)
        except BaseException:errors.append('cotejo_final_ftps')
        try:health('restaurado')
        except BaseException:errors.append('cotejo_final_http')
        state='ROLLBACK_INCOMPLETO_REQUIERE_INTERVENCION' if errors else 'ROLLBACK_VERIFICADO'
        record(state,dict(tipo=type(exc).__name__,razon=getattr(exc,'reason',None)))
        return state,len(attempted),errors
