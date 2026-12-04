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
deps=['routes/api.php','bootstrap/app.php','bootstrap/providers.php','composer.json','config/devoluciones.php','config/traspasos.php','config/reservas.php','config/conteos.php','config/perdidas.php','app/Http/Middleware/AutorizarPermiso.php','app/Services/CostoPromedioPonderado.php','app/Services/LibroComprasInterno.php','app/Services/BaseValorizadaInventario.php','app/Services/PlanAjusteGeneral.php','app/Services/PlanStockTraspaso.php','app/Services/PlanCantidadesTraspaso.php','app/Services/LectorSaldoReservaInventario.php','app/Services/SaldoReservaInventario.php','app/Services/ReferenciaDespachoReserva.php','app/Services/PlanConteoInventario.php','app/Services/ActaConteoPdf.php','app/Services/ComprobanteReservaPdf.php']
need(all(p in trees['backend'] for p in deps),'Dependencia Git ausente')
pub=serialization.load_pem_public_key(Path('fuente-publicador/deployment/keys/rutahd-respaldo-public-20261128.pem').read_bytes())
fingerprint=sha(pub.public_bytes(serialization.Encoding.DER,serialization.PublicFormat.SubjectPublicKeyInfo))
need(isinstance(pub,rsa.RSAPublicKey) and pub.key_size==4096 and fingerprint=='42a6f13d14c18b848a1648bfca08cf1d708abaea26037fd20624c0a9c8090a6b','Clave publica no acreditada')
password=os.environ.get('FTP_PASSWORD','')
need(bool(password),'Secreto FTPS no configurado')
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
blockers += ['dependencia:'+x['path'] for x in dependencies if not x['match']]
# Never approve divergence automatically. An audit reports differences and preserves encrypted originals.
plan,initial,targets=lib.prepare_plan(items,originals,package,{})
# Local model only. Even if remote diverges, the hypothetical plan is NOT authorized.
need(lib.simulate_transfer(plan,initial,targets)=='success','Simulacion local fallida')
mutable=sum(x['action']!='sin_cambios' for x in plan)
for i in range(1,mutable+1):
    need(lib.simulate_transfer(plan,initial,targets,i)=='restored','Rollback local fallido')
pending=['DDL52/53/54 sin acreditar','Aceptacion funcional G8 y segundo usuario real G9','Custodia externa y recuperacion de respaldo','Politica documental/tributaria transporte','Dependencias y rollback FTPS aislado de version final','Autorizacion productiva expresa']
meta=dict(version='V109G23',candidate='V109G22',source_run='47286090860',preflight_run=os.environ['GITHUB_RUN_ID'],manifest_sha256=sha(manifest),publication_enabled=False,remote_writes=0,dependencies=dependencies,plan_hypothetical=plan,local_rollback_cases=mutable,pending=pending)
encrypted=lib.encrypt_backup(items,originals,blockers,pub,meta)
out=Path('respaldo-g23');out.mkdir(exist_ok=False)
enc=out/'respaldo.cifrado.json';enc.write_text(json.dumps(encrypted,separators=(',',':')))
report=dict(**meta,entries=items,blockers=blockers,encrypted_sha256=sha(enc.read_bytes()),public_key_sha256=fingerprint,estado='AUDITORIA_COMPLETA_PUBLICACION_BLOQUEADA')
(out/'resultado.json').write_text(json.dumps(report,indent=2,ensure_ascii=False))
with open(os.environ['GITHUB_STEP_SUMMARY'],'a') as f:
    f.write('## G23 - Preflight exclusivo de lectura\n')
    f.write(f'- Archivos candidatos: {len(plan)}\n- Divergencias tecnicas: {len(blockers)}\n- Ensayos rollback local: {mutable}\n- Escrituras remotas: 0\n- Publicacion: BLOQUEADA\n')
    for p in blockers: f.write('- Divergencia: '+p+'\n')
    for p in pending: f.write('- Pendiente: '+p+'\n')
print('G23_AUDITORIA_COMPLETA_PUBLICACION_BLOQUEADA')
