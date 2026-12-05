"""Deterministic order for G23D. No network or write transport."""
import hashlib,re,json
from pathlib import Path

def require(ok,msg):
    if not ok: raise RuntimeError(msg)
def sha(data): return hashlib.sha256(data).hexdigest()
def phase(p):
    if p.startswith('backend/config/'):return 1
    if p.startswith('backend/app/Services/'):return 2
    if p.startswith('backend/app/Http/Middleware/'):return 3
    if p.startswith('backend/app/Http/Controllers/'):return 4
    if p.startswith('frontend/assets/js/'):return 5
    if p=='frontend/index.html':return 6
    raise RuntimeError('Ruta fuera del contrato: '+p)

FRONT=['catalogos-api.js','unidades-compra-v109g11.js','productos-remotos.js','proveedores-productos.js','ordenes-compra-v55.js','compras-consultas-v66.js','inventario-v104.js']
def ordered_plan(plan,targets):
    by={r['path']:r for r in plan}
    require(len(by)==len(plan)==49 and set(by)==set(targets),'Plan incompleto')
    require([sum(phase(p)==n for p in by) for n in range(1,7)]==[7,18,1,15,7,1],'Fases inesperadas')
    classes={Path(p).stem:p for p in by if p.startswith('backend/app/')}
    require(len(classes)==34,'Clases ambiguas')
    edges={p:set() for p in by}
    for p in by:
        # All earlier phases precede later phases. Within PHP scan named
        # references (including imports and inheritance); conservatively
        # count references in comments too. Unknown cycles block.
        edges[p].update(q for q in by if phase(q)<phase(p))
        if p.startswith('backend/app/'):
            text=targets[p].decode('utf-8')
            for cls,q in classes.items():
                if p!=q and re.search(r'\b'+re.escape(cls)+r'\b',text):edges[p].add(q)
            for q in by:
                if phase(q)==1 and re.search(r'\b'+re.escape(Path(q).stem)+r'\.',text):
                    edges[p].add(q)
    front=['frontend/assets/js/'+n for n in FRONT]
    require(set(front)=={p for p in by if phase(p)==5},'Scripts distintos')
    for i,p in enumerate(front):
        edges[p].update(front[:i])
    remaining=set(by);done=[]
    while remaining:
        ready=[p for p in remaining if not(edges[p]&remaining)]
        require(bool(ready),'Ciclo de dependencias: '+','.join(sorted(remaining)))
        p=min(ready,key=lambda p:(phase(p),by[p]['action']!='crear',p))
        done.append(p);remaining.remove(p)
    pos={p:i for i,p in enumerate(done)}
    require(all(pos[q]<pos[p] for p in done for q in edges[p]),'Orden invalido')
    # These explicit critical edges are independent of the scanner.
    mandatory=[('UnidadComercialCompra','PdfOrdenCompra'),('UnidadComercialCompra','PdfRecepcionCompra'),('AlcanceAjusteInventario','ResolverEvaluacionPerdida'),('AlcanceTraspasoIntersucursal','HabilitacionTraspasos'),('AjustesGeneralesControlador','DevolucionesInventarioControlador'),('PresentacionPrincipalLegada','ServicioNotaVenta'),('PresentacionPrincipalLegada','ServicioTrasladoInventario'),('ContextoCompras','RecursoControlador')]
    require(all(classes[a] in edges[classes[b]] for a,b in mandatory),'Referencia critica ausente')
    require(done[-1]=='frontend/index.html','HTML no final')
    ordered=[by[p] for p in done]
    for i,p in enumerate(done,1):print('G23D_ORDEN '+str(i)+' '+str(phase(p))+' '+p)
    return ordered,dict((p,sorted(edges[p])) for p in done)

def compare_previous(previous,plan,items,dependencies):
    require(previous['version']=='V109G23C' and previous['preflight_run']=='47466777800','Evidencia anterior distinta')
    require(previous['publication_enabled'] is False and previous['remote_writes']==0 and previous['blockers']==[],'Estado previo no conforme')
    require(previous['local_rollback_cases']==49 and previous['isolated_ftps_rollback_cases']==49,'Ensayo previo incompleto')
    require({r['path']:r for r in previous['plan_hypothetical']}=={r['path']:r for r in plan},'Huellas originales/objetivos cambiaron')
    require({r['path']:r for r in previous['entries']}=={r['path']:r for r in items},'Inventario/protecciones cambiaron')
    require(previous['dependencies']==dependencies,'Dependencias cambiaron')
    print('G23D_SNAPSHOT_G23C_OK')

def protected_test_rows(plan,initial,targets,items,originals,routes):
    rows=list(plan);before=dict(initial);after=dict(targets)
    require(sha(routes)=='42641e2b58ce11cc2ed9ef3d0564ccf1ba313d91d18d080f8a4fdcea52bac9d9','Rutas historicas incorrectas')
    protected=[(x['path'],x['remote'],originals['protecciones/'+x['path']]) for x in items if x.get('protected')]
    require(len(protected)==2,'Protecciones inesperadas')
    protected.append(('protected/routes/api.php','/htdocs/api-v2/routes/api.php',routes))
    for p,remote,data in protected:
        require(p not in before and remote not in {r['remote'] for r in rows},'Proteccion en plan mutable')
        digest=sha(data);before[p]=data;after[p]=data
        rows.append(dict(path=p,remote=remote,action='sin_cambios',before_sha256=digest,after_sha256=digest,reconciled=False))
    return rows,before,after

def contract_checks(plan,initial,targets,edges):
    # Guard against a stale precondition, target drift, or wrong order before
    # a write session could be opened. Exercise rejection in memory.
    def verify(rows,live,dest):
        require(len(rows)==49 and len(set(r['path'] for r in rows))==49,'Plan duplicado')
        positions={r['path']:i for i,r in enumerate(rows)}
        require(all(positions[q]<positions[p] for p,qs in edges.items() for q in qs),'Dependencia desordenada')
        for r in rows:
            p=r['path'];b=live[p]
            require((sha(b) if b is not None else None)==r['before_sha256'],'Original cambio')
            require(sha(dest[p])==r['after_sha256'],'Objetivo cambio')
    verify(plan,initial,targets)
    p=next(r['path'] for r in plan if r['action']=='reemplazar')
    bad=dict(initial);bad[p]=b'original modificado'
    bad_target=dict(targets);bad_target[p]=b'objetivo modificado'
    for rows,before,after in [(plan,bad,targets),(plan,initial,bad_target),(list(reversed(plan)),initial,targets)]:
        try:verify(rows,before,after)
        except RuntimeError:continue
        raise RuntimeError('Guarda no rechazo alteracion')
    print('G23D_GUARDAS_PREVIAS_OK casos=3')
