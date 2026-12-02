import ftplib, ssl, os, io, hashlib, json, zipfile, posixpath, base64, secrets
from pathlib import Path
from cryptography.hazmat.primitives import hashes, serialization
from cryptography.hazmat.primitives.asymmetric import rsa, padding
from cryptography.hazmat.primitives.ciphers.aead import AESGCM

def sha(data):
    return hashlib.sha256(data).hexdigest()

def need(ok, message):
    if not ok:
        raise SystemExit(message)

class ReadOnlyFTP:
    def __init__(self, ftp):
        self.ftp = ftp
        self.listings = {}
    def names(self, directory):
        if directory not in self.listings:
            self.ftp.cwd(directory)
            # Do not treat an error, timeout or ambiguous listing as absence.
            raw = self.ftp.nlst()
            names = set()
            for entry in raw:
                value = entry.rstrip('/')
                if value in {'.', '..', directory + '/.', directory + '/..'}:
                    continue
                if '/' in value:
                    need(posixpath.dirname(value) == directory, 'Listado FTPS ambiguo')
                name = posixpath.basename(value)
                need(name not in names and name != '', 'Listado FTPS duplicado o ambiguo')
                names.add(name)
            self.listings[directory] = names
        return self.listings[directory]
    def read(self, path, allow_absent=False):
        parent, name = posixpath.split(path)
        # A missing parent is an error, not proof of an absent file.
        names = self.names(parent)
        need(name in names or not any(x.casefold() == name.casefold() for x in names), 'Colision de mayusculas en produccion')
        listed = name in names
        buffer = io.BytesIO()
        def collect(chunk):
            need(buffer.tell() + len(chunk) <= 50 * 1024 * 1024, 'Archivo remoto fuera de limite')
            buffer.write(chunk)
        try:
            self.ftp.retrbinary('RETR ' + path, collect)
        except ftplib.error_perm as exc:
            if allow_absent and not listed and buffer.tell() == 0 and str(exc).startswith('550'):
                return None
            raise SystemExit('No se pudo leer archivo remoto esperado: ' + path) from None
        need(listed, 'Archivo remoto no listado: ' + path)
        return buffer.getvalue()

def preflight(reader, package):
    items, blobs, blockers = [], {}, []
    total = 0
    for candidate in sorted((package / 'candidato').rglob('*')):
        if not candidate.is_file():
            continue
        key = candidate.relative_to(package / 'candidato').as_posix()
        area, relative = key.split('/', 1)
        need(area in {'backend', 'frontend'}, 'Area de archivo inesperada')
        remote = ('/htdocs/api-v2/' if area == 'backend' else '/htdocs/') + relative
        ref = package / 'referencia' / key
        expected = sha(ref.read_bytes()) if ref.is_file() else None
        live = reader.read(remote, allow_absent=expected is None)
        digest = sha(live) if live is not None else None
        match = digest == expected
        item = dict(path=key, remote=remote, exists=live is not None, sha256=digest,
                    reference_sha256=expected, candidate_sha256=sha(candidate.read_bytes()), match=match)
        items.append(item)
        if live is not None:
            blobs['archivos/' + key] = live
            total += len(live)
        if not match:
            blockers.append(key)
        print(('COINCIDE' if match else 'DIVERGE') + ' ' + key + (' [ausente]' if live is None else ''))
        need(total <= 100 * 1024 * 1024, 'Respaldo demasiado grande')
    for label, path, marker in [('backend-guard', '/htdocs/api-v2/.htaccess', b'Require all denied'),
                                 ('gateway', '/htdocs/api/index.php', b'rutahd2_api_ready')]:
        data = reader.read(path)
        need(data is not None, 'Proteccion remota ausente')
        blobs['protecciones/' + label] = data
        if marker not in data:
            blockers.append(label)
        items.append(dict(path=label, remote=path, exists=True, sha256=sha(data), protected=True, marker_present=marker in data))
        total += len(data)
        need(total <= 100 * 1024 * 1024, 'Respaldo demasiado grande')
    need(items, 'No hay archivos para respaldar')
    return items, blobs, blockers

def audit_dependencies(reader):
    # Exact Git blob references from the pinned candidate, checked against remote bytes.
    pins = {
        'app/Http/Controllers/OrdenesCompraControlador.php':'663d9bcbc08e63732197ffce3cb8186c3783f1e9',
        'app/Http/Middleware/AutorizarPermiso.php':'f244bd55a9a1d517a4755113eb1b703c9ae27fdb',
        'app/Services/ContextoCompras.php':'f91a4051ae911692175539f45c94b1d5d1530d95',
        'app/Services/CostoPromedioPonderado.php':'887a07dfd79217df9103b0cba54fc697e5515971',
        'app/Services/LibroComprasInterno.php':'d78b3f1100b0aae1a18195dcc2625b740aee176d',
        'bootstrap/app.php':'5d7e1150a7b4a0cdb611af4e6575c37bc1a07f2a',
        'composer.json':'837e28d6259d74c79dbe33698c2129cd74b6eb6e',
        'config/conteos.php':'ff0a25cc202d9c3ce016caee5c5faf6e4db245be',
        'config/traspasos.php':'7b01e4ac0354362f45b6151848c0f250c8770e70',
        'config/reservas.php':'d3cbebaff08e82048df10d647815288c10a74e8e',
        'app/Services/PlanAjusteGeneral.php':'1bce538d2891fb4ce2e0c6d2dcde910112b9b27d',
        'app/Services/BaseValorizadaInventario.php':'53934ca242705b0b918ff7278a1184373e1fceca',
        'app/Http/Controllers/DevolucionesInventarioControlador.php':'2918934f481ce5ac109e801c1a1a8603a2dd3a44',
        'app/Http/Middleware/AutenticarToken.php':'81df2a8b8bb0ba6a6fe1450915fc339859b01419',
        'app/Services/LectorBaseValorizadaInventario.php':'b2a7fb0c0059f3f2d76b76c0c8cb1531dae857f2',
        'app/Services/LectorSaldoDevolucionReferencia.php':'803643e6ef203276d74bf03d4bbcc705f18c8b30',
        'app/Services/ReferenciaDevolucionCompra.php':'cb40ce6f5ddae402a139e83630a40db46449aa95',
        'app/Services/GrafoReferenciasDevolucion.php':'ec7ed38816569481e2f99903be958b944e30cb21',
        'app/Services/LectorEvidenciaDevolucion.php':'aadacdb47d97ebeb963876d1a29a12d5635bf606',
        'app/Http/Controllers/AjustesGeneralesControlador.php':'36a83219b6aff576a820c8958acb7679d1f759fe',
        'app/Services/DocumentoInternoDevolucion.php':'7cb4e27325a274bd96e5a6226c3219e3e4a5b0b1',
        'app/Services/PlanDevolucionInventario.php':'b6230ef36010497f79564054c5a64f82a3a968db',
        'app/Services/SaldoDevolucionReferencia.php':'bc54e0492ec35b89be5dad3fda7446c2305be41b',
        'app/Services/PlanStockTraspaso.php':'bb630bb2b194a3b4fed7eb6afffca1bfab33db7b',
        'app/Services/PlanCantidadesTraspaso.php':'7188b3533b52cde1e4442c65fde15346ea9a23ff',
        'app/Http/Controllers/RecepcionesBorradorControlador.php':'05e17189b2bd925d7db5d2f3bc9ced99f0bdb903',
        'app/Http/Controllers/ConsolidacionesControlador.php':'12c2dc4c33464b35a746be355ecb246b13989479',
        'config/perdidas.php':'5def640f2d85b999723b859cd33b03e2105281b3',
        'app/Services/ReferenciaDespachoReserva.php':'873ffd3a9e20737236b6d7c046d0ccdceeed2d24',
        'app/Services/LectorSaldoReservaInventario.php':'997fbbc69826ed16117203f0e846807560f48691',
        'app/Services/SaldoReservaInventario.php':'7efb51ccbfd3f8f813414b65c50fe9bdc2d526ab',
    }
    checks=[]
    for path, expected in pins.items():
        data=reader.read('/htdocs/api-v2/'+path)
        actual=hashlib.sha1(('blob '+str(len(data))+'\0').encode()+data).hexdigest()
        checks.append(dict(path=path, expected_blob=expected, actual_blob=actual, match=actual==expected))
        print('DEPENDENCIA '+path+' '+('OK' if actual==expected else 'DIVERGE'))
    for path,expected in {'assets/js/app-produccion.js':'9921a654be793b3babee7b34648f69a512b4648a','assets/js/catalogos-api.js':'7aa9fbc6eaaa0f27a031d9918f98052b32a07b06','assets/js/inventario-v104.js':'83b1c8f5b6a83a6ca41d005af4fab59e4e979d3f'}.items():
        data=reader.read('/htdocs/'+path)
        actual=hashlib.sha1(('blob '+str(len(data))+'\0').encode()+data).hexdigest()
        checks.append(dict(path='frontend/'+path,expected_blob=expected,actual_blob=actual,match=actual==expected))
        print('DEPENDENCIA frontend/'+path+' '+('OK' if actual==expected else 'DIVERGE'))
    routes=reader.read('/htdocs/api-v2/routes/api.php')
    expected='42641e2b58ce11cc2ed9ef3d0564ccf1ba313d91d18d080f8a4fdcea52bac9d9'
    actual=sha(routes)
    checks.append(dict(path='backend/routes/api.php',expected_sha256=expected,actual_sha256=actual,match=actual==expected))
    print('DEPENDENCIA backend/routes/api.php '+('OK' if actual==expected else 'DIVERGE'))
    index=reader.read('/htdocs/index.html')
    expected='23fd2d94137904173d0cc8c0dc5f7a160996a395ce265f379bb5eb2dc7fb6ad5'
    actual=sha(index)
    checks.append(dict(path='frontend/index.html',expected_sha256=expected,actual_sha256=actual,match=actual==expected))
    print('DEPENDENCIA frontend/index.html '+('OK' if actual==expected else 'DIVERGE'))
    # A cached configuration/routes would invalidate the single-file activation.
    names=reader.names('/htdocs/api-v2/bootstrap/cache')
    cached=any(n=='config.php' or (n.startswith('routes') and n.endswith('.php')) for n in names)
    checks.append(dict(path='bootstrap/cache/config-routes',match=not cached))
    print('CACHE_CONFIG_RUTAS '+('BLOQUEADO' if cached else 'OK'))
    auto=reader.read('/htdocs/api-v2/vendor/autoload.php')
    checks.append(dict(path='vendor/autoload.php', match=bool(auto and b'<?php' in auto), presence_only=True))
    return checks

def prepare_plan(items, blobs, package, previews):
    def rank(name):
        area, rel=name.split('/',1)
        if area=='backend': return (1 if rel=='routes/api.php' else 0, name)
        return (3 if rel=='index.html' else 2, name)
    targets={}
    initial={}
    rows=[]
    paths=sorted((x for x in items if not x.get('protected')),key=lambda x:rank(x['path']))
    need(bool(paths), 'Plan vacio')
    for item in paths:
        name=item['path']
        source=(package/'candidato'/name).read_bytes()
        need(sha(source)==item['candidate_sha256'],'Candidato modificado: '+name)
        target=previews.get(name,source)
        initial[name]=blobs.get('archivos/'+name)
        before=initial[name]
        need((sha(before) if before is not None else None)==item['sha256'],'Respaldo no coincide: '+name)
        targets[name]=target
        action='sin_cambios' if before==target else ('crear' if before is None else 'reemplazar')
        rows.append(dict(path=name, remote=item['remote'], action=action, before_sha256=item['sha256'], after_sha256=sha(target), reconciled=name in previews))
    return rows, initial, targets

def simulate_transfer(rows, initial, targets, fail_after=None):
    # Local in-memory transport model. No network calls, no remote writes.
    current=dict(initial)
    journal=[]
    mutable=[r for r in rows if r['action']!='sin_cambios']
    try:
        for i,r in enumerate(mutable,1):
            name=r['path']
            before=current[name]
            if (sha(before) if before is not None else None)!=r['before_sha256']:
                raise ValueError('Concurrent modification')
            journal.append(name)
            if fail_after==i:
                current[name]=b'partial write simulation'
                raise RuntimeError('Injected transfer failure')
            current[name]=targets[name]
            if sha(current[name])!=r['after_sha256']:
                raise ValueError('Verification failed')
        if current!=targets:
            raise ValueError('Final verification failed')
        return 'success'
    except (ValueError,RuntimeError):
        for name in reversed(journal): current[name]=initial[name]
        if current!=initial: raise ValueError('Local rollback failed')
        return 'restored'

def exercise_isolated_ftps(rows, initial, targets):
    # Actual TLS transport to a disposable server on this runner only.
    # Never pass the InfinityFree connection or password to this function.
    import logging, subprocess, tempfile, threading
    from pyftpdlib.authorizers import DummyAuthorizer
    from pyftpdlib.handlers import TLS_FTPHandler
    from pyftpdlib.servers import FTPServer
    logging.getLogger('pyftpdlib').setLevel(logging.CRITICAL)
    mutable = [r for r in rows if r['action'] != 'sin_cambios']
    if not mutable:
        raise ValueError('No hay cambios para ensayo FTPS')
    with tempfile.TemporaryDirectory(prefix='rutahd-pub06-') as temp:
        root=Path(temp)/'sandbox'; root.mkdir()
        cert=Path(temp)/'cert.pem'; key=Path(temp)/'key.pem'
        subprocess.run(['openssl','req','-x509','-newkey','rsa:2048','-nodes','-days','1','-subj','/CN=127.0.0.1','-addext','subjectAltName=IP:127.0.0.1','-keyout',str(key),'-out',str(cert)],check=True,capture_output=True,timeout=30)
        for row in rows:
            path=root/row['remote'].lstrip('/')
            path.parent.mkdir(parents=True,exist_ok=True)
            data=initial[row['path']]
            if data is not None: path.write_bytes(data)
        auth=DummyAuthorizer(); password=secrets.token_hex(24)
        auth.add_user('pub06-local',password,str(root),perm='elrwd')
        class IsolatedHandler(TLS_FTPHandler):
            pass
        IsolatedHandler.authorizer=auth
        IsolatedHandler.certfile=str(cert); IsolatedHandler.keyfile=str(key)
        IsolatedHandler.tls_control_required=True; IsolatedHandler.tls_data_required=True
        server=FTPServer(('127.0.0.1',0),IsolatedHandler)
        port=server.socket.getsockname()[1]
        thread=threading.Thread(target=server.serve_forever,kwargs={'timeout':0.1,'handle_exit':False},daemon=True)
        thread.start()
        try:
            context=ssl.create_default_context(cafile=str(cert))
            def connect():
                ftp=ftplib.FTP_TLS(context=context,timeout=10)
                ftp.connect('127.0.0.1',port);ftp.login('pub06-local',password);ftp.prot_p()
                return ftp
            def local_only(ftp):
                if ftp.sock is None or ftp.sock.getpeername()!=('127.0.0.1',port) or not isinstance(ftp.sock,ssl.SSLSocket) or not ftp._prot_p:
                    raise RuntimeError('Escritura permitida solo en servidor TLS aislado')
            def read(ftp,row):
                local_only(ftp)
                return ReadOnlyFTP(ftp).read(row['remote'],allow_absent=True)
            def write(ftp,row,data):
                local_only(ftp)
                if data is None:
                    if read(ftp,row) is not None: ftp.delete(row['remote'])
                else: ftp.storbinary('STOR '+row['remote'],io.BytesIO(data))
            def verify(ftp,expected):
                for row in rows:
                    if read(ftp,row)!=expected[row['path']]:
                        raise RuntimeError('Cotejo FTPS local fallido: '+row['path'])
            def reverse(ftp,journal):
                for row in reversed(journal): write(ftp,row,initial[row['path']])
                verify(ftp,initial)
            def attempt(fail_at=None):
                journal=[]; injected=False
                with connect() as ftp:
                    verify(ftp,initial)
                    try:
                        for i,row in enumerate(mutable,1):
                            name=row['path']; data=targets[name]
                            if read(ftp,row)!=initial[name] or sha(data)!=row['after_sha256']:
                                raise RuntimeError('Estado previo o objetivo incorrecto')
                            journal.append(row)
                            if fail_at==i:
                                write(ftp,row,data[:max(1,len(data)//2)]); injected=True
                                raise RuntimeError('Fallo parcial inyectado')
                            write(ftp,row,data)
                            if read(ftp,row)!=data: raise RuntimeError('Cotejo de escritura fallido')
                        verify(ftp,targets)
                    except Exception:
                        # Reconnect for rollback rather than assume a healthy transfer session.
                        with connect() as rollback:
                            reverse(rollback,journal)
                        if not injected: raise
                        return 'restored'
                if fail_at is not None: raise RuntimeError('No se inyecto el fallo esperado')
                with connect() as rollback: reverse(rollback,journal)
                return 'success'
            if attempt()!='success': raise RuntimeError('Ensayo completo FTPS fallido')
            for i in range(1,len(mutable)+1):
                if attempt(i)!='restored': raise RuntimeError('Ensayo de rollback FTPS fallido')
            return len(mutable)
        finally:
            server.close_all();thread.join(timeout=5)

def encrypt_backup(items, blobs, blockers, public_key, metadata):
    report = dict(**metadata, entries=items, blockers=blockers)
    buffer = io.BytesIO()
    with zipfile.ZipFile(buffer, 'w', compression=zipfile.ZIP_DEFLATED) as z:
        z.writestr('INVENTARIO.json', json.dumps(report, ensure_ascii=False, indent=2))
        for path, data in sorted(blobs.items()):
            z.writestr(path, data)
    plain = buffer.getvalue()
    with zipfile.ZipFile(io.BytesIO(plain)) as z:
        need(z.testzip() is None, 'Respaldo ZIP corrupto')
        for name, data in blobs.items():
            need(sha(z.read(name)) == sha(data), 'Respaldo interno no coincide')
    need(isinstance(public_key, rsa.RSAPublicKey) and public_key.key_size >= 2048, 'Clave publica RSA invalida')
    key, nonce = secrets.token_bytes(32), secrets.token_bytes(12)
    ciphertext = AESGCM(key).encrypt(nonce, plain, None)
    need(AESGCM(key).decrypt(nonce, ciphertext, None)==plain,'Autoverificacion cifrada fallida')
    need(AESGCM(key).decrypt(nonce, ciphertext, None) == plain, 'Autoverificacion cifrada fallida')
    wrapped = public_key.encrypt(key, padding.OAEP(mgf=padding.MGF1(hashes.SHA256()), algorithm=hashes.SHA256(), label=None))
    enc = lambda value: base64.b64encode(value).decode('ascii')
    result = dict(format='rutahd-backup-pub04-v1', algorithm='RSA-OAEP-SHA256+AES-256-GCM',
                  encrypted_key_b64=enc(wrapped), nonce_b64=enc(nonce), ciphertext_b64=enc(ciphertext),
                  zip_sha256=sha(plain), public_key_sha256=sha(public_key.public_bytes(serialization.Encoding.DER, serialization.PublicFormat.SubjectPublicKeyInfo)))
    return result

if __name__ == '__main__':
    password = os.environ.get('FTP_PASSWORD', '')
    need(bool(password), 'Secreto FTPS no configurado')
    pub = serialization.load_pem_public_key(Path('fuente-clave/deployment/keys/rutahd-respaldo-public-20261128.pem').read_bytes())
    need(isinstance(pub, rsa.RSAPublicKey) and pub.key_size == 4096, 'Clave de respaldo RSA4096 invalida')
    key_fingerprint = sha(pub.public_bytes(serialization.Encoding.DER, serialization.PublicFormat.SubjectPublicKeyInfo))
    need(key_fingerprint == '42a6f13d14c18b848a1648bfca08cf1d708abaea26037fd20624c0a9c8090a6b', 'Huella de clave publica no coincide')
    print('PUB06B_R1_CLAVE_PUBLICA_OK SHA256=' + key_fingerprint)
    try:
        with ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=45) as ftp:
            ftp.connect('ftpupload.net', 21)
            ftp.login('if0_43460400', password)
            ftp.prot_p()
            ftp.set_pasv(True)
            reader=ReadOnlyFTP(ftp)
            items, blobs, blockers = preflight(reader, Path('paquete'))
            dependencies = audit_dependencies(reader)
    except (OSError, ftplib.Error) as exc:
        raise SystemExit('Error FTPS; no se obtuvo preflight completo: ' + type(exc).__name__) from None
    metadata = dict(version=os.environ['VERSION'], source_run=os.environ['SOURCE_RUN'], artifact_id=os.environ['ARTIFACT_ID'],
                    source_zip_sha256=os.environ['EXPECTED_SHA'].lower(), preflight_run=os.environ['GITHUB_RUN_ID'], workflow_sha=os.environ['GITHUB_SHA'])
    metadata['public_key_sha256'] = key_fingerprint
    metadata['guard_hashes']={e['path']:e['sha256'] for e in items if e.get('protected')}
    previews={}
    reconciliations=[]
    metadata['reconciliations']=reconciliations
    metadata['raw_divergences']=list(blockers)
    resolved={x['path'] for x in reconciliations if x['reconciled']}
    blockers=[x for x in blockers if x not in resolved]
    blockers += ['reconciliacion:'+x['path'] for x in reconciliations if not x['reconciled']]
    metadata['dependencies']=dependencies
    blockers += ['dependencia:'+d['path'] for d in dependencies if not d['match']]
    if not dependencies: blockers.append('contrato_dependencias_no_definido_para_version')
    plan=[]
    targets={}
    tests=0
    isolated_tests=0
    if not blockers:
        plan, initial, targets=prepare_plan(items, blobs, Path('paquete'), previews)
        need(simulate_transfer(plan, initial, targets)=='success','Simulacion de transferencia fallo')
        tests=sum(r['action']!='sin_cambios' for r in plan)
        for i in range(1,tests+1):
            need(simulate_transfer(plan, initial, targets, i)=='restored','Simulacion de restauracion fallo')
        print('PUB05_SIMULACION_OK archivos='+str(len(plan))+' fallos_inyectados='+str(tests))
        import time
        for trial in range(3):
            try:
                isolated_tests=exercise_isolated_ftps(plan,initial,targets)
                break
            except ssl.SSLError as exc:
                if trial==2 or exc.reason!='SHUTDOWN_WHILE_IN_INIT': raise
                print('TLS_LOCAL_REINTENTO: sandbox nuevo; ninguna escritura productiva',flush=True)
                time.sleep(2)
        print('PUB06A_FTPS_LOCAL_OK archivos='+str(len(plan))+' restauraciones='+str(isolated_tests))
    if not blockers:
        need(len(plan)==1 and all(r['action']=='reemplazar' for r in plan),'Plan esperado de un reemplazo no conforme')
    # An explicit successful verification of THIS package is required to write.
    if os.environ['MODO']=='publicar':
        recovered=Path('respaldo-verificado')
        envelope=json.loads((recovered/'respaldo.cifrado.json').read_text())
        previous=json.loads((recovered/'resultado.json').read_text())
        proof=json.loads((Path('resultado-verificado')/'resultado-pub07.json').read_text())
        need(proof=={'estado':'LISTO_PARA_PUBLICACION_EXPLICITA','archivos_intentados':0,'errores':[],'run_id':os.environ['VERIFIED_RUN']},'Verificacion anterior no acredita modo solo lectura')
        need(os.environ['ARCHIVED']=='true','Copia externa no confirmada')
        need(envelope['format']=='rutahd-backup-pub04-v1' and envelope['algorithm']=='RSA-OAEP-SHA256+AES-256-GCM','Formato cifrado incorrecto')
        need(previous['isolated_ftps_rollback_cases']==1 and previous['local_rollback_cases']==1,'Ensayo previo incompleto')
        need(envelope['public_key_sha256']==key_fingerprint,'Clave recuperada distinta')
        need(sha((recovered/'respaldo.cifrado.json').read_bytes())==previous['encrypted_sha256'],'Artefacto previo inconsistente')
        need(previous['preflight_run']==os.environ['VERIFIED_RUN'] and previous['blockers']==[],'Evidencia previa incorrecta')
        for k in ('version','source_run','artifact_id','source_zip_sha256','guard_hashes','dependencies'):
            need(metadata[k]==previous[k],'Contrato previo cambio: '+k)
        need(plan==previous['plan'] and len(plan)==6,'Plan cambio desde respaldo verificado; detener y verificar nuevo respaldo')
    metadata['plan']=plan
    metadata['local_rollback_cases']=tests
    metadata['isolated_ftps_rollback_cases']=isolated_tests
    metadata['publication_enabled']=False
    encrypted = encrypt_backup(items, blobs, blockers, pub, metadata)
    out = Path('respaldo-pub04')
    out.mkdir(exist_ok=False)
    (out / 'respaldo.cifrado.json').write_text(json.dumps(encrypted, separators=(',', ':')), encoding='utf-8')
    status = dict(**metadata, candidates=sum(not i.get('protected',False) for i in items),
                  existing=sum(i['exists'] for i in items if not i.get('protected',False)),
                  absent=sum(not i['exists'] for i in items), blockers=blockers,
                  encrypted_sha256=sha((out / 'respaldo.cifrado.json').read_bytes()))
    (out / 'resultado.json').write_text(json.dumps(status, indent=2), encoding='utf-8')
    print('Respaldo cifrado generado. Divergencias:', len(blockers))
    stage=Path(os.environ['RUNNER_TEMP'])/'pub07-private'
    stage.mkdir(mode=0o700,exist_ok=False)
    for name,data in blobs.items():
        p=stage/'originales'/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(data)
    for name,data in (targets if not blockers else {}).items():
        p=stage/'objetivos'/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(data)
    (stage/'entries.json').write_text(json.dumps(items))
