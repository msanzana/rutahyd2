"""Ruta H&D: publicacion temporal de una sonda PHP de solo lectura.
No modifica archivos existentes, no ejecuta DDL, no guarda la clave FTPS.
Usar en consola local del titular, no por stdin remoto.
"""
import argparse, ftplib, getpass, hashlib, io, json, os, pathlib, posixpath, re, secrets, ssl, subprocess, sys, time
ROOT=pathlib.Path(__file__).resolve().parent
HOST='ftpupload.net'
USER='if0_43460400'
GUARDS=('/htdocs/api-v2/.htaccess','/htdocs/api/index.php','/htdocs/api-v2/routes/api.php')
ROUTES_SHA='42641e2b58ce11cc2ed9ef3d0564ccf1ba313d91d18d080f8a4fdcea52bac9d9'
BACKUP_SHA='c1fc4b5a6d06d8aa5021b1955d8680986b843ed2de9df28009b68a13539c6de7'
BACKUP_NAME='RutaHD-G23D-respaldo-cifrado.zip'
LIMIT=2*1024*1024
def need(ok,msg):
    if not ok: raise RuntimeError(msg)
def sha(b): return hashlib.sha256(b).hexdigest()
def canonical(obj): return json.dumps(obj,sort_keys=True,separators=(',',':'),ensure_ascii=True).encode('ascii')
def store(file,data):
    with open(file,'xb') as f: f.write(data);f.flush();os.fsync(f.fileno())
def check_backup():
    root=pathlib.Path(os.environ['OneDrive'])/'Ruta H&D - Respaldos privados'
    p=root/'02 - Archivos de aplicacion cifrados'/BACKUP_NAME
    need(sha(p.read_bytes())==BACKUP_SHA,'Respaldo aplicacion previo divergente')
    check=subprocess.run(['powershell.exe','-NoProfile','-File',str(ROOT/'dbadmin-cloud-check.ps1'),'-FilePath',str(p),'-ExpectedSha256',BACKUP_SHA],capture_output=True,text=True,timeout=45)
    need(check.returncode==0,'No se pudo verificar custodia previa')
    a=json.loads(check.stdout.strip());need(a['in_sync'] is True and a['sha256']==BACKUP_SHA,'Custodia previa sin acuse')
def render(run,token,expiry):
    t=(ROOT/'dbadmin-php-probe.php').read_text(encoding='utf-8')
    fields={'__RUN_ID__':run,'__TOKEN_SHA256__':sha(token.encode('ascii')),'__EXPIRES_UNIX__':str(expiry)}
    for a,b in fields.items():
        need(t.count(a)==1,'Plantilla divergente');t=t.replace(a,b)
    need(re.fullmatch(r'[a-f0-9]{32}',run) and re.fullmatch(r'[a-f0-9]{64}',token),'Identificadores invalidos')
    need(token not in t,'Token no debe quedar en PHP')
    return t.encode('utf-8')
def connect(password):
    ctx=ssl.create_default_context()
    f=ftplib.FTP_TLS(context=ctx,timeout=35)
    try:
        f.connect(HOST,21);f.login(USER,password);f.prot_p();f.set_pasv(True)
        need(isinstance(f.sock,ssl.SSLSocket) and ctx.check_hostname and ctx.verify_mode==ssl.CERT_REQUIRED and f._prot_p,'TLS no acreditado')
        return f
    except BaseException:
        f.close();raise
def read(f,path):
    parent,name=posixpath.split(path)
    f.cwd(parent); items=f.nlst(); names=[]
    for item in items:
        item=item.rstrip('/')
        if item in ('.','..',parent+'/.',parent+'/..'):continue
        need('/' not in item or posixpath.dirname(item)==parent,'Listado ambiguo')
        names.append(posixpath.basename(item))
    need(len(names)==len(set(names)) and not any(n!=name and n.casefold()==name.casefold() for n in names),'Colision de archivo')
    f.voidcmd('TYPE I')
    try: size=f.size(path)
    except ftplib.error_perm as e:
        if str(e).startswith('550 ') and name not in names:return None
        raise RuntimeError('SIZE no acreditado') from None
    need(name in names and isinstance(size,int) and 0<=size<=LIMIT,'Listado/SIZE no acreditado')
    b=io.BytesIO()
    def collect(chunk):
        need(b.tell()+len(chunk)<=LIMIT,'Lectura excedida');b.write(chunk)
    f.retrbinary('RETR '+path,collect)
    need(b.tell()==size,'Lectura incompleta')
    return b.getvalue()
def error_info(e,stage):
    out={'stage':stage,'type':type(e).__name__}
    if isinstance(e,(ftplib.error_temp,ftplib.error_perm,ftplib.error_reply,ftplib.error_proto)):
        m=re.match(r'^([1-5][0-9]{2})(?:[ -]|$)',str(e))
        if m:out['ftp_code']=int(m.group(1))
    if isinstance(e,ssl.SSLError):
        reason=getattr(e,'reason',None)
        if isinstance(reason,str) and re.fullmatch(r'[A-Z0-9_]{1,80}',reason):out['tls_reason']=reason
    return out

def transient(e):
    return isinstance(e,(ftplib.error_temp,EOFError,TimeoutError,ConnectionError,ssl.SSLEOFError)) or (isinstance(e,ssl.SSLError) and getattr(e,'reason',None) in ('SHUTDOWN_WHILE_IN_INIT','UNEXPECTED_EOF_WHILE_READING'))

def inspect_fresh(password,remote,stage,baseline=None,expected=None):
    # Only repeat read operations on fresh verified TLS sessions.
    # A failed listing or SIZE never establishes absence.
    for attempt in range(1,4):
        f=None
        try:
            f=connect(password)
            current=guards(f)
            if baseline is not None:need(current==baseline,'Guardas divergentes')
            actual=read(f,remote)
            if expected is not None:need(actual==expected,'Bytes remotos divergentes')
            print(json.dumps({'stage':stage,'attempt':attempt,'read_verified':True,'exists':actual is not None}),flush=True)
            return f,current,actual
        except Exception as e:
            if f is not None:f.close()
            print(json.dumps({**error_info(e,stage),'attempt':attempt,'read_verified':False}),flush=True)
            if attempt==3 or not transient(e):raise
            time.sleep(attempt*2)

def guards(f):
    result={}
    for p in GUARDS:
        b=read(f,p);need(b is not None,'Guarda ausente');result[p]=sha(b)
    need(result[GUARDS[2]]==ROUTES_SHA,'Rutas productivas divergentes de referencia acreditada')
    return result
def ack(run,seq,kind,plan,details):
    record={'run':run,'seq':seq,'kind':kind,'plan':plan,'backup':BACKUP_SHA,'utc':int(time.time()),**details}
    b=canonical(record);file=ROOT/(run+'-'+str(seq)+'.json');store(file,b)
    r=subprocess.run(['powershell.exe','-NoProfile','-File',str(ROOT/'dbadmin-journal.ps1'),'-Mode','Put','-RunId',run,'-Sequence',str(seq),'-ExpectedSha256',sha(b),'-RecordFile',str(file),'-TimeoutSeconds','120'],capture_output=True,text=True,timeout=150)
    need(r.returncode==0,'Registro de intencion sin acuse; no escribir')
    a=json.loads(r.stdout.strip());need(a['run']==run and a['seq']==seq and a['sha256']==sha(b) and a['in_sync'] is True,'Acuse divergente')
    print('ACUSE',kind,flush=True)
def evidence(run,obj):
    store(ROOT/('php-probe-'+run+'.json'),canonical(obj))
def test():
    run='a'*32; token='b'*64; data=render(run,token,0)
    need(b'__EXPIRES_UNIX__' not in data and b'__TOKEN_SHA256__' not in data,'Marcador pendiente')
    tmp=ROOT/('test-probe-'+secrets.token_hex(8)+'.php')
    try:
        store(tmp,data)
        r=subprocess.run(['php','-l',str(tmp)],capture_output=True,text=True,timeout=20)
        need(r.returncode==0,'PHP lint fallido')
        r=subprocess.run(['php',str(tmp)],capture_output=True,text=True,timeout=20)
        need(r.returncode==0 and json.loads(r.stdout)=={'estado':'no_disponible'},'Rechazo CLI incorrecto')
        # Control de metodo y expiracion antes del bootstrap; no hay red ni BD.
        wrapper='$_SERVER["REQUEST_METHOD"]="POST";$_SERVER["HTTPS"]="on";$_SERVER["HTTP_X_RUTAHD_MAINTENANCE"]="'+token+'";$_SERVER["CONTENT_LENGTH"]="5";require $argv[1];'
        r=subprocess.run(['php','-r',wrapper,str(tmp)],capture_output=True,text=True,timeout=20)
        need(r.returncode==0 and json.loads(r.stdout)=={'estado':'no_disponible'},'Rechazo expirado incorrecto')
    finally:tmp.unlink(missing_ok=True)
    need(error_info(ftplib.error_temp('421 service unavailable'),'pre_stor_read')['ftp_code']==421,'Codigo FTP no detectado')
    need(transient(ftplib.error_temp('425 temporary')) and not transient(ftplib.error_perm('530 denied')),'Clasificacion FTP incorrecta')
    need('secret' not in json.dumps(error_info(ftplib.error_temp('421 secret'),'pre_stor_read')),'Diagnostico expone contenido')
    print('PHP_PROBE_PRUEBA_LOCAL_OK; sin red ni escrituras SQL',flush=True)
    print('FTPS_DIAGNOSTICO_LOCAL_OK; solo lecturas reintentables',flush=True)
def execute():
    need(sys.stdin.isatty(),'Ejecutar en consola local interactiva')
    test();check_backup()
    password=getpass.getpass('Clave FTPS de InfinityFree (no se guarda ni se muestra): ')
    need(bool(password),'Clave vacia')
    run=secrets.token_hex(16);token=secrets.token_hex(32)
    name='rutahd-dbdiag-'+run+'.php';remote='/htdocs/'+name
    expiry=int(time.time())+900
    data=render(run,token,expiry);digest=sha(data)
    journal_run='phpdiag-'+run
    f=None;attempted=False;clean=False;result=None;baseline=None;plan=None;failure=None;cleanup_failure=None;stage='initial_read'
    try:
        f,baseline,actual=inspect_fresh(password,remote,stage)
        need(actual is None,'Destino ya existe')
        f.close();f=None
        plan=sha(canonical({'path':remote,'sha256':digest,'expires':expiry,'guards':baseline,'original':'ausente','sql_writes':0}))
        stage='create_ack'
        ack(journal_run,1,'INTENT_CREATE',plan,{'path':remote,'original':'ausente','candidate_sha256':digest,'guards':baseline,'expires':expiry})
        stage='pre_stor_read'
        f,_,actual=inspect_fresh(password,remote,stage,baseline)
        need(actual is None,'Precondicion cambio')
        need(expiry-int(time.time())>180,'Ventana de sonda insuficiente')
        stage='stor_once'
        attempted=True
        f.storbinary('STOR '+remote,io.BytesIO(data))
        f.close();f=None
        stage='post_stor_read'
        f,_,actual=inspect_fresh(password,remote,stage,baseline,data)
        f.close();f=None
        need(actual==data,'STOR no acreditado')
        print('SONDA_SUBIDA_BYTES_OK',flush=True)
        stage='https_probe'
        x=subprocess.run(['node',str(ROOT/'dbadmin-php-client.cjs')],input=canonical({'name':name,'token':token}),capture_output=True,timeout=130)
        # Cliente emite solo diagnosticos estructurados sin tokens ni cuerpos HTTP crudos.
        try: result=json.loads(x.stdout)
        except (ValueError,UnicodeError): result={'auth_negativa_ok':False,'failed_stage':'client_output','reason':'JSON_NOT_AVAILABLE'}
        need(isinstance(result,dict),'Diagnostico invalido')
        if x.returncode!=0 or result.get('auth_negativa_ok') is not True:
            print(json.dumps(result,ensure_ascii=True),flush=True)
            raise RuntimeError('Prueba HTTPS no acreditada: ver diagnostico por etapa')
        need(result.get('auth_negativa_ok') is True,'Prueba autenticacion negativa fallida')
        body=result.get('result',{})
        need(body.get('run')==run and body.get('escrituras_sql')==0 and body.get('ddl_habilitado') is False,'Respuesta sonda divergente')
        print(json.dumps(result,ensure_ascii=True),flush=True)
    except Exception as e:
        failure=error_info(e,stage)
        print(json.dumps(failure),flush=True)
        raise
    finally:
        if f is not None:f.close()
        if attempted:
            # Reconectar y comprobar bytes; nunca borrar un archivo divergente.
            try:
                cleanup_stage='cleanup_read'
                f,_,actual=inspect_fresh(password,remote,cleanup_stage,baseline)
                f.close();f=None
                if actual is None:clean=True
                else:
                    need(actual==data,'Archivo temporal divergente: revision manual')
                    cleanup_stage='remove_ack'
                    ack(journal_run,2,'INTENT_REMOVE',plan,{'path':remote,'candidate_sha256':digest,'expires':expiry})
                    cleanup_stage='pre_delete_read'
                    f,_,actual=inspect_fresh(password,remote,cleanup_stage,baseline,data)
                    need(actual==data,'Precondicion retiro cambio')
                    cleanup_stage='delete_once'
                    f.delete(remote)
                    f.close();f=None
                    cleanup_stage='post_delete_read'
                    f,_,actual=inspect_fresh(password,remote,cleanup_stage,baseline)
                    need(actual is None,'Retiro no acreditado')
                    clean=True
                    print('SONDA_RETIRADA_OK',flush=True)
            except Exception as e:
                cleanup_failure=error_info(e,cleanup_stage)
                print(json.dumps(cleanup_failure),flush=True)
                print('RETIRO_PENDIENTE_REVISION_MANUAL; sonda caduca automaticamente; no repetir STOR/DELETE',flush=True)
            finally:
                if f is not None:f.close()
        evidence(run,{'run':run,'plan':plan,'path':remote,'candidate_sha256':digest,'expires':expiry,'attempted_upload':attempted,'removed':clean,'result':result,'failure':failure,'cleanup_failure':cleanup_failure,'sql_writes':0})
        password=None;token=None
    need(attempted and clean and result and result['http']==200 and result['result']['estado']=='DB_INTERNA_OK','Diagnostico interno no acreditado')
    print('DB_INTERNA_OK; SONDA_RETIRADA; DDL_BLOQUEADO',flush=True)
def main():
    parser=argparse.ArgumentParser();parser.add_argument('mode',choices=['test','probe'])
    a=parser.parse_args()
    if a.mode=='test':test()
    else:execute()
if __name__=='__main__':
    try:main()
    except Exception as e:
        # No registrar errores de librerias que pudieran contener secretos/URLs.
        print('DBADMIN_PHP_DETENIDO: '+(str(e) if type(e) is RuntimeError else type(e).__name__),file=sys.stderr)
        sys.exit(1)
