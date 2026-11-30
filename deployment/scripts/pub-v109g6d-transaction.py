import ftplib, ssl, os, io, json, subprocess, signal, importlib.util
from pathlib import Path
spec=importlib.util.spec_from_file_location('preflight',Path(os.environ['RUNNER_TEMP'])/'pub07-preflight.py')
p=importlib.util.module_from_spec(spec);spec.loader.exec_module(p)

def check(ok,msg):
    if not ok: raise RuntimeError(msg)

def digest(data): return None if data is None else p.sha(data)

def transact(rows, originals, targets, connect, read, write, verify, http, report):
    attempted=[]
    try:
        with connect() as ftp:
            verify(ftp,originals)
            for row in rows:
                name=row['path']
                if row['action']=='sin_cambios': continue
                check(read(ftp,row)==originals[name], 'Archivo cambio antes de STOR: '+name)
                attempted.append(row) # record before STOR: partial writes also roll back
                write(ftp,row,targets[name]);check(read(ftp,row)==targets[name], 'Cotejo STOR fallo: '+name)
                print('PUBLICADO_BYTES_OK '+name,flush=True)
            verify(ftp,targets)
        http('despues')
        report('PUBLICADO_TECNICAMENTE_PENDIENTE_ACEPTACION',len(attempted))
    except BaseException:
        if not attempted:
            report('BLOQUEADO_SIN_ESCRITURAS',0);raise
        errors=[]
        for row in reversed(attempted):
            name=row['path']
            try:
                with connect() as ftp:
                    current=read(ftp,row);old=originals[name];new=targets[name]
                    # FTP STOR may have left an empty/truncated prefix. Do not overwrite unrelated changes.
                    check(current==old or current==new or (current is not None and new.startswith(current)) or current is None, 'Cambio externo inesperado: '+name)
                    if current!=old: write(ftp,row,old)
                    check(read(ftp,row)==old,'Rollback bytes fallo: '+name)
                    print('ROLLBACK_BYTES_OK '+name,flush=True)
            except BaseException: errors.append(name)
        try:
            with connect() as ftp: verify(ftp,originals)
        except BaseException: errors.append('cotejo_final_ftps')
        try: http('restaurado')
        except BaseException: errors.append('cotejo_final_https')
        report('ROLLBACK_INCOMPLETO_REQUIERE_INTERVENCION' if errors else 'ROLLBACK_VERIFICADO',len(attempted),errors)
        raise RuntimeError('Publicacion detenida; consultar estado de rollback') from None

def main():
    stage=Path(os.environ['RUNNER_TEMP'])/'pub07-private'
    status=Path('respaldo-pub04/resultado.json'); r=json.loads(status.read_text());rows=r['plan']
    entries=json.loads((stage/'entries.json').read_text());guards=[e for e in entries if e.get('protected')]
    check(not r['blockers'] and len(rows)==20 and len(guards)==2,'Preflight no conforme')
    check(p.sha(Path('respaldo-pub04/respaldo.cifrado.json').read_bytes())==r['encrypted_sha256'],'Respaldo cambio')
    originals={};targets={}
    for row in rows:
        name=row['path'];area,relative=name.split('/',1)
        check(area in {'backend','frontend'} and '..' not in relative.split('/') and row['remote']==('/htdocs/api-v2/' if area=='backend' else '/htdocs/')+relative,'Ruta inesperada')
        source=stage/'originales'/'archivos'/name
        originals[name]=source.read_bytes() if source.is_file() else None
        targets[name]=(stage/'objetivos'/name).read_bytes()
        check(digest(originals[name])==row['before_sha256'] and digest(targets[name])==row['after_sha256'],'Bytes de plan no conformes')
    guard_bytes={e['path']:(stage/'originales'/'protecciones'/e['path']).read_bytes() for e in guards}
    check(all(digest(guard_bytes[e['path']])==e['sha256'] for e in guards),'Guardas no coinciden')
    def connect():
        f=ftplib.FTP_TLS(context=ssl.create_default_context(),timeout=45)
        try:
            f.connect('ftpupload.net',21);f.login('if0_43460400',os.environ['FTP_PASSWORD']);f.prot_p();f.set_pasv(True);return f
        except BaseException: f.close();raise
    def read(f,row): return p.ReadOnlyFTP(f).read(row['remote'],allow_absent=True)
    def write(f,row,data):
        check(os.environ['MODO']=='publicar' and os.environ['CONFIRMACION']=='PUBLICAR-V109G6D','Escritura no autorizada')
        check(f.host=='ftpupload.net' and f.port==21 and isinstance(f.sock,ssl.SSLSocket) and f._prot_p,'FTPS no protegido')
        check(row in rows and row['action']!='sin_cambios','Ruta no autorizada')
        if data is None:
            if read(f,row) is not None: f.delete(row['remote'])
        else: f.storbinary('STOR '+row['remote'],io.BytesIO(data))
    def verify(f,expected):
        for row in rows: check(read(f,row)==expected[row['path']], 'Cotejo de archivos fallo: '+row['path'])
        for e in guards: check(read(f,e)==guard_bytes[e['path']],'Proteccion cambio')
        check(p.audit_dependencies(p.ReadOnlyFTP(f))==r['dependencies'],'Dependencias cambiaron')
    def http(phase):
        subprocess.run(['node',str(Path(os.environ['RUNNER_TEMP'])/'pub07-http.cjs'),phase,str(status)],check=True,timeout=300)
    def report(state,n,errors=None):
        result={'estado':state,'archivos_intentados':n,'errores':errors or [],'run_id':os.environ['GITHUB_RUN_ID']}
        Path('resultado-pub07.json').write_text(json.dumps(result,indent=2));print('PUB07 '+json.dumps(result),flush=True)
        with open(os.environ['GITHUB_STEP_SUMMARY'],'a') as f:f.write('\n## PUB07 resultado\n- '+state+'\n- Archivos intentados: '+str(n)+'\n')
    # Fail closed if ordinary HTTPS from runner is blocked. No production writes until this succeeds.
    http('antes')
    with connect() as ftp: verify(ftp,originals)
    if os.environ['MODO']=='verificar': report('LISTO_PARA_PUBLICACION_EXPLICITA',0);return
    check(os.environ['MODO']=='publicar' and os.environ['CONFIRMACION']=='PUBLICAR-V109G6D','Autorizacion invalida')
    transact(rows,originals,targets,connect,read,write,verify,http,report)
if __name__=='__main__':
    def interrupted(signum,frame): raise RuntimeError('Interrupcion solicitada')
    signal.signal(signal.SIGTERM,interrupted)
    main()
