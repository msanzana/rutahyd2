import hashlib, importlib.util, json, os, re, ssl, ftplib, subprocess
from pathlib import Path
from cryptography.hazmat.primitives import serialization
from cryptography.hazmat.primitives.asymmetric import rsa

def need(ok, msg):
    if not ok:
        raise SystemExit(msg)

def sha(b): return hashlib.sha256(b).hexdigest()
def blob(b): return hashlib.sha1(('blob '+str(len(b))+'\0').encode()+b).hexdigest()
def git(folder, *args):
    return subprocess.check_output(['git','-C',folder,*args], timeout=90)

def tree(folder, ref):
    out={}
    for row in git(folder,'ls-tree','-r','-z',ref).split(b'\0'):
        if not row: continue
        meta,p=row.split(b'\t',1)
        mode,kind,digest=meta.decode().split()
        out[p.decode()]=(mode,kind,digest)
    return out

def allowed(area,p):
    if not re.fullmatch(r'[A-Za-z0-9_-][A-Za-z0-9_.-]*(/[A-Za-z0-9_-][A-Za-z0-9_.-]*)*',p): return False
    if any(x.lower() in {'vendor','node_modules','storage','database','tests','backups','secrets','credentials'} for x in p.split('/')): return False
    return (p.startswith(('app/','config/')) and p.endswith('.php') or p=='routes/api.php') if area=='backend' else (p=='index.html' or p.startswith('assets/js/') and p.endswith('.js'))

spec=importlib.util.spec_from_file_location('reader',Path(__file__).with_name('pub-v109g6d-preflight.py'))
lib=importlib.util.module_from_spec(spec);spec.loader.exec_module(lib)
manifest=Path('fuente-publicador/deployment/v109g22-inventario-candidato.json').read_bytes()
m=json.loads(manifest)
need(m['version']=='V109G22' and m['guardas']=='cerradas' and len(m['repositories'])==2,'Manifiesto inesperado')
pins=[
 ('msanzana/rutahyd2','backend','fuente-backend','1a0b28a972c09bf5f18d27e3cf045ea2d30abf4a','e0a3e5ad037835e7b04614bded2ac0969ef2e022',41),
 ('msanzana/rutahyd2front','frontend','fuente-frontend','23a20c2104be39c99ddf29857fb11d081bc9d601','97d51a740d3d331f68e4508fe1c40d47a6afa2b2',8)]
package=Path('paquete-g23')
package.mkdir(exist_ok=False)
trees={}
for entry,(repo,area,folder,base,head,count) in zip(m['repositories'],pins):
    need((entry['repo'],entry['base'],entry['head'],len(entry['files']))==(repo,base,head,count),'Referencia Git inesperada')
    need(git(folder,'rev-parse','HEAD').decode().strip()==head,'Checkout incorrecto')
    old,new=tree(folder,base),tree(folder,head)
    trees[area]=new
    seen=set()
    for item in entry['files']:
        p=item['path'];key=area+'/'+p
        need(allowed(area,p) and p.lower() not in seen,'Ruta no permitida o duplicada')
        seen.add(p.lower())
        a,b=old.get(p),new.get(p)
        need(b is not None and b[:2]==('100644','blob'),'Candidato no regular: '+key)
        need((a is None or a[:2]==('100644','blob')) and item['candidate_blob']==b[2] and item['base_blob']==(a[2] if a else None) and item['status']==('modified' if a else 'added') and a!=b,'Blob o estado divergente: '+key)
        for section,obj,commit in [('candidato',b,head),('referencia',a,base)]:
            if obj is None: continue
            data=git(folder,'cat-file','blob',obj[2]);need(blob(data)==obj[2],'Contenido Git incorrecto')
            target=package/section/key;target.parent.mkdir(parents=True,exist_ok=True);target.write_bytes(data)
            if section=='candidato' and target.suffix in {'.php','.js'}:
                cmd=['php','-l',str(target)] if target.suffix=='.php' else ['node','--check',str(target)]
                need(subprocess.run(cmd,capture_output=True,timeout=30).returncode==0,'Sintaxis: '+key)
    diff={p.lower() for p in set(old)|set(new) if old.get(p)!=new.get(p) and (p.startswith(('app/','config/','routes/','bootstrap/','public/','assets/')) or p in {'index.html','composer.json','composer.lock'})}
    need(diff==seen,'Cambios runtime fuera del manifiesto')
    print('G23_GIT_OK',area,count)
# Static closed-config exact blob checks; never execute candidate PHP.
closed={'compras_especiales':'d449dfd01c7c0639e328c5270a8158dda7e757ee','compras_multisucursal':'f28c502eaf22764626761da0bf77e97839e9f292','compras_unidades':'58d3d1813d53b917af26c429ae5e718317c0bdef','productos_impuestos':'a045245bb50955e89c58e2d1e70115b1a311930f','productos_presentaciones':'44a7b836a23d723d358cb7e334e425da82d7e203','recepciones_rechazo':'b30bde15f1cfba42b5f52f2f62caf3ec680c3354','traspasos_intersucursal':'99b2baf5a4df5984c8ae935f0423d62704b4e03d','devoluciones':'39a562dc20dd9484c6d460f499ec3d483b3528df','traspasos':'7b01e4ac0354362f45b6151848c0f250c8770e70','reservas':'d3cbebaff08e82048df10d647815288c10a74e8e','conteos':'ff0a25cc202d9c3ce016caee5c5faf6e4db245be'}
for name,digest in closed.items():
    need(trees['backend']['config/'+name+'.php'][2]==digest,'Guarda candidata distinta: '+name)
print('G23_GUARDAS_CANDIDATO_OK')
# Critical unchanged dependencies, not an exhaustive dependency/runtime certification.
deps=['routes/api.php','bootstrap/app.php','bootstrap/providers.php','composer.json','config/devoluciones.php','config/traspasos.php','config/reservas.php','config/conteos.php','config/perdidas.php','app/Http/Middleware/AutorizarPermiso.php','app/Services/CostoPromedioPonderado.php','app/Services/LibroComprasInterno.php','app/Services/BaseValorizadaInventario.php','app/Services/PlanAjusteGeneral.php','app/Services/PlanStockTraspaso.php','app/Services/PlanCantidadesTraspaso.php','app/Services/LectorSaldoReservaInventario.php','app/Services/SaldoReservaInventario.php','app/Services/ReferenciaDespachoReserva.php','app/Services/PlanConteoInventario.php','app/Services/ActaConteoPdf.php','app/Services/ComprobanteReservaPdf.php','app/Services/PermisosSubmodulos.php','app/Services/PermisosCatalogos.php']
need(all(p in trees['backend'] for p in deps),'Dependencia Git ausente')
pub=serialization.load_pem_public_key(Path('fuente-publicador/deployment/keys/rutahd-respaldo-public-20261128.pem').read_bytes())
fingerprint=sha(pub.public_bytes(serialization.Encoding.DER,serialization.PublicFormat.SubjectPublicKeyInfo))
need(isinstance(pub,rsa.RSAPublicKey) and pub.key_size==4096 and fingerprint=='42a6f13d14c18b848a1648bfca08cf1d708abaea26037fd20624c0a9c8090a6b','Clave publica no acreditada')
password=os.environ.get('FTP_PASSWORD','')
need(bool(password),'Secreto FTPS no configurado')
# Exact, independently identified historical exceptions. No permission to publish.
RECURSO='backend/app/Http/Controllers/RecursoControlador.php'
INDEX='frontend/index.html'
RESOURCE_LIVE='f6318676e64600f14f4d3e894c21f1003cf6be6187b2cfe38886cfabecf17da9'
INDEX_LIVE='23fd2d94137904173d0cc8c0dc5f7a160996a395ce265f379bb5eb2dc7fb6ad5'
ROUTES_LIVE='42641e2b58ce11cc2ed9ef3d0564ccf1ba313d91d18d080f8a4fdcea52bac9d9'
def once(data,old,new):
    need(data.count(old)==1,'Ancla no unica')
    return data.replace(old,new,1)
def index_preview(data, source):
    # Only change the six script references already approved in the G22 Git delta.
    names=('catalogos-api.js','productos-remotos.js','proveedores-productos.js','ordenes-compra-v55.js','compras-consultas-v66.js','inventario-v104.js')
    def tag(b,name):
        rx=rb'(?m)^([ \t]*<script src="assets/js/'+re.escape(name.encode())+rb'\?v=[A-Za-z0-9_.-]+" defer></script>)(?=\r?$)'
        matches=re.findall(rx,b)
        need(len(matches)==1,'Referencia no unica: '+name)
        return matches[0]
    before=data
    replacements=[]
    for name in names:
        old,new=tag(data,name),tag(source,name)
        need(old!=new,'Version de cache inesperada: '+name)
        data=once(data,old,new)
        replacements.append((old,new))
    order=tag(data,'ordenes-compra-v55.js')
    extra=tag(source,'unidades-compra-v109g11.js')
    need(b'unidades-compra-v109g11.js' not in data,'Script nuevo ya presente')
    eol=b'\r\n' if b'\r\n' in data else b'\n'
    data=once(data,order,extra+eol+order)
    undo=once(data,extra+eol+order,order)
    for old,new in reversed(replacements): undo=once(undo,new,old)
    need(undo==before,'Delta HTML no reversible')
    return data

def reconcile(items,originals,blockers):
    previews={};proof=[]
    for key,pin in [(RECURSO,RESOURCE_LIVE),(INDEX,INDEX_LIVE)]:
        before=originals.get('archivos/'+key)
        base=(package/'referencia'/key).read_bytes()
        candidate=(package/'candidato'/key).read_bytes()
        result={'path':key,'historical_sha256':pin,'reconciled':False}
        if before is None or sha(before)!=pin:
            result['reason']='Huella historica no coincide';proof.append(result);continue
        if key==RECURSO:
            # Independently proven from G8 Git reference: live lacks EXACTLY these
            # two previously approved supplier-submodule permission lines.
            lines=[b'use App\\Services\\PermisosSubmodulos;\n',b"        if($recurso==='proveedores') PermisosSubmodulos::exigir($usuario,'proveedores_listado','ver');\n"]
            reconstructed=base
            for line in lines:
                reconstructed=once(reconstructed,line,b'')
                need(candidate.count(line)==1,'Candidato pierde permiso de proveedor')
            need(reconstructed==before,'No se reproduce original desde historico')
            need(sha(candidate)=='9c22583e28f7724f465decf3b11c99b4b0ef5120ddc0443121254d72410fcd48','Candidato de G20 inesperado')
            target=candidate
            result['method']='G8 exacto menos dos lineas de permiso; restaurar permiso acreditado y delta G20'
        else:
            need(index_preview(base,candidate)==candidate,'Delta Git HTML no coincide exactamente')
            target=index_preview(before,candidate)
            result['method']='HTML productivo G8 exacto; seis versiones y un script nuevo; resto identico'
        previews[key]=target
        result.update(reconciled=True,preview_sha256=sha(target),bytes=len(target))
        proof.append(result)
    for p in proof: print('G23B_RECONCILIACION '+json.dumps(p,ensure_ascii=False,sort_keys=True))
    resolved={p['path'] for p in proof if p['reconciled']}
    return previews,proof,[x for x in blockers if x not in resolved]

dependencies=[]
try:
    with ftplib.FTP_TLS(context=ssl.create_default_context(),timeout=45) as ftp:
        ftp.connect('ftpupload.net',21);ftp.login('if0_43460400',password);ftp.prot_p();ftp.set_pasv(True)
        reader=lib.ReadOnlyFTP(ftp)
        items, originals, blockers=lib.preflight(reader,package)
        for p in deps:
            data=reader.read('/htdocs/api-v2/'+p,allow_absent=True)
            expected=trees['backend'][p][2]
            actual=blob(data) if data is not None else None
            if p=='routes/api.php':
                # Previous G6D/G8/G9 protected publication used this exact SHA256.
                match=data is not None and sha(data)==ROUTES_LIVE and actual=='6e7edc3ef69a7b678f774d89f777a2dabc5dc6d4'
                routes_original=data
                dependencies.append(dict(path=p,expected_historical_sha256=ROUTES_LIVE,actual_sha256=sha(data) if data is not None else None,actual_blob=actual,match=match,keep_unchanged=True))
            else:
                dependencies.append(dict(path=p,expected_blob=expected,actual_blob=actual,match=actual==expected))
        names=reader.names('/htdocs/api-v2/bootstrap/cache')
        dependencies.append(dict(path='bootstrap/cache/config-routes',match=not any(n=='config.php' or (n.startswith('routes') and n.endswith('.php')) for n in names)))
        auto=reader.read('/htdocs/api-v2/vendor/autoload.php',allow_absent=True)
        dependencies.append(dict(path='vendor/autoload.php',match=bool(auto and b'<?php' in auto),presence_only=True))
        data=reader.read('/htdocs/api-v2/vendor/composer/installed.json',allow_absent=True)
        packages={}
        if data:
            obj=json.loads(data);packages={x['name']:x.get('version','') for x in (obj if isinstance(obj,list) else obj['packages'])}
        for name,major in [('laravel/framework','13'),('firebase/php-jwt','7'),('brick/math',None)]:
            v=packages.get(name,'')
            match=bool(v) and (major is None or re.match(r'^v?'+major+r'\.',v) is not None)
            dependencies.append(dict(path='vendor:'+name,version=v,match=match,metadata_only=True))
except (OSError,ftplib.Error,ValueError,KeyError) as exc:
    raise SystemExit('Lectura FTPS incompleta: '+type(exc).__name__) from None
raw_blockers=list(blockers)
previews,proof,blockers=reconcile(items,originals,blockers)
blockers += ['dependencia:'+x['path'] for x in dependencies if not x['match']]
for d in dependencies: print('G23B_DEPENDENCIA '+json.dumps(d,sort_keys=True))
print('G23B_BLOQUEOS '+json.dumps(blockers))
# Never approve divergence automatically. An audit reports differences and preserves encrypted originals.
need(not blockers and len(proof)==2 and all(p['reconciled'] for p in proof),'Cotejo cambio: detener ensayo')
need(len(dependencies)==29 and all(d['match'] for d in dependencies),'Dependencias no conformes')
need(sha(previews[INDEX])=='f73095c110eb10a40f8865c7369589e111ba20f438b8ca7ce7b4acb460b0c46f','HTML reconciliado difiere de G23B')
from html.parser import HTMLParser
class Markup(HTMLParser):
    def __init__(self,data):
        super().__init__(convert_charrefs=False);self.elements=[];self.scripts=[];self.nav=[];self.feed(data.decode('utf-8'));self.close()
    def handle_starttag(self,tag,attrs):
        a=dict(attrs)
        if tag=='script' and 'src' in a:
            self.scripts.append(a['src'])
            if a['src'].startswith('assets/js/unidades-compra-v109g11.js?'): return
            attrs=[(k,v.split('?')[0] if k=='src' and v and v.startswith('assets/js/') else v) for k,v in attrs]
        self.elements.append((tag,attrs))
        if 'data-nav' in a:self.nav.append(a['data-nav'])
old=Markup(originals['archivos/'+INDEX]);new=Markup(previews[INDEX])
need(old.elements==new.elements and old.nav==new.nav,'Estructura/menu productivo alterado')
need(all(x in new.nav for x in ('administracion_sucursales','bodega_devoluciones','clientes_listado')),'Menu esperado ausente')
need(len(new.scripts)==len(old.scripts)+1 and len(set(x.split('?')[0] for x in new.scripts))==len(new.scripts),'Scripts duplicados o faltantes')
names=[x.split('?')[0] for x in new.scripts]
need(names.index('assets/js/unidades-compra-v109g11.js')+1==names.index('assets/js/ordenes-compra-v55.js'),'Orden de dependencias JS')
need(all(x in names for x in ('assets/js/contexto-sucursal-v107.js','assets/js/login-produccion.js','assets/js/app-produccion.js')),'Arranque/sucursal ausentes')
need(b'class="brand-logo"' in previews[INDEX] and b'name="rutahd-release"' in previews[INDEX],'Logo/cache ausente')
print('V109G23C_HTML_ESTRUCTURA_OK')
plan,initial,targets=lib.prepare_plan(items,originals,package,previews)
need(len(plan)==49 and all(x['action'] in ('crear','reemplazar') for x in plan),'Plan no corresponde a 49 cambios')
need(sum(x['action']=='crear' for x in plan)==16 and sum(x['action']=='reemplazar' for x in plan)==33,'Distribucion del plan cambio')
need(plan[-1]['path']==INDEX and not any(x['remote'].endswith('/routes/api.php') for x in plan),'Orden o rutas protegidas incorrectos')
# Compare complete G23C snapshot BEFORE ordering. No automatic reconciliation
# of new drift and no remote transfer code in this runner.
order_spec=importlib.util.spec_from_file_location('g23d_order',Path(__file__).with_name('pub-v109g23d-order.py'))
order=importlib.util.module_from_spec(order_spec);order_spec.loader.exec_module(order)
previous=json.loads(Path('evidencia-g23c/resultado.json').read_text())
order.compare_previous(previous,plan,items,dependencies)
plan,edges=order.ordered_plan(plan,targets)
order.contract_checks(plan,initial,targets,edges)
plan_sha256=sha(json.dumps(plan,sort_keys=True,separators=(',',':')).encode())
print('G23D_PLAN_SHA256 '+plan_sha256)
test_rows,test_initial,test_targets=order.protected_test_rows(plan,initial,targets,items,originals,routes_original)
# Preserve actual protected route bytes in encrypted backup as well.
originals['protecciones/routes-api']=routes_original
items.append(dict(path='protected/routes/api.php',remote='/htdocs/api-v2/routes/api.php',exists=True,sha256=sha(routes_original),protected=True,historical=True))
# Local model only. No remote transfer or publication authorized.
need(lib.simulate_transfer(test_rows,test_initial,test_targets)=='success','Simulacion local fallida')
mutable=sum(x['action']!='sin_cambios' for x in plan)
for i in range(1,mutable+1):
    need(lib.simulate_transfer(test_rows,test_initial,test_targets,i)=='restored','Rollback local fallido')
print('V109G23D_ROLLBACK_ORDENADO_OK casos='+str(mutable))
# The remote read-only FTP session is closed above. All writes below go to a
# disposable TLS server listening on loopback; its implementation checks peer
# address and encrypted data channel on every read/write. No remote credentials.
import time
for attempt in range(3):
    try:
        ftps_cases=lib.exercise_isolated_ftps(test_rows,test_initial,test_targets)
        break
    except ssl.SSLError as exc:
        if attempt==2 or exc.reason!='SHUTDOWN_WHILE_IN_INIT':raise
        time.sleep(2)
need(ftps_cases==mutable,'Ensayo FTPS incompleto')
print('V109G23D_FTPS_ORDENADO_OK casos='+str(ftps_cases)+' protecciones=3')
pending=['Transaccion productiva y verificacion HTTPS/JWT aun no autorizadas; FTPS no atomico','Aceptacion autenticada y navegador productivo pendientes','DDL52/53/54 sin acreditar','Aceptacion funcional G8 y segundo usuario real G9','Custodia externa y recuperacion de respaldo','Politica documental/tributaria transporte','Autorizacion productiva expresa']
meta=dict(version='V109G23D',candidate='V109G22',source_run='47286090860',previous_preflight='47466777800',plan_sha256=plan_sha256,dependency_edges=edges,protected_test_count=3,precondition_cases=3,reconciliations=proof,raw_blockers=raw_blockers,preflight_run=os.environ['GITHUB_RUN_ID'],manifest_sha256=sha(manifest),publication_enabled=False,remote_writes=0,dependencies=dependencies,plan_hypothetical=plan,local_rollback_cases=mutable,isolated_ftps_rollback_cases=ftps_cases,pending=pending)
encrypted=lib.encrypt_backup(items,originals,blockers,pub,meta)
out=Path('respaldo-g23d');out.mkdir(exist_ok=False)
enc=out/'respaldo.cifrado.json';enc.write_text(json.dumps(encrypted,separators=(',',':')))
report=dict(**meta,entries=items,blockers=blockers,encrypted_sha256=sha(enc.read_bytes()),public_key_sha256=fingerprint,estado='AUDITORIA_COMPLETA_PUBLICACION_BLOQUEADA')
(out/'resultado.json').write_text(json.dumps(report,indent=2,ensure_ascii=False))
with open(os.environ['GITHUB_STEP_SUMMARY'],'a') as f:
    f.write('## G23D - Orden protegido, ensayo FTPS aislado y auditoria de lectura\n')
    f.write(f'- Archivos candidatos: {len(plan)}\n- Divergencias tecnicas: {len(blockers)}\n- Ensayos rollback local: {mutable}\n- Escrituras remotas: 0\n- Publicacion: BLOQUEADA\n')
    for p in blockers: f.write('- Divergencia: '+p+'\n')
    for p in pending: f.write('- Pendiente: '+p+'\n')
print('V109G23D_AUDITORIA_COMPLETA_PUBLICACION_BLOQUEADA')
