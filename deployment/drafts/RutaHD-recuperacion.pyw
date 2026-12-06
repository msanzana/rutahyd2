"""Inactive draft: emergency recovery without a password manager, 2-of-2 offline shares.
Provision ONLY from the supported Centro de control after validation. Portable recovery
can run on another Windows computer with Python/Tk and Node, without original DPAPI.
Never publish or upload either recovery share. Never place both on one physical device.
"""
import os,sys,pathlib,json,base64,hashlib,secrets,subprocess,ctypes,time
PIN='079d315d6fda6fabb47d4f65da56cb708faa52c4401a85fc414f0ea5498fc719'
MAX=16*1024*1024
PRIV='rutahd-respaldo-private.pem';PUB='rutahd-respaldo-public.pem';SHARE='parte-recuperacion.json'
FORMAT='rutahd-emergency-2of2-v1'
NODE=r"""
const fs=require('node:fs'),c=require('node:crypto');
const sha=b=>c.createHash('sha256').update(b).digest('hex');
const need=v=>{if(!v)throw Error('CONTROL');};
let q,secret,clear,pem,packet;
try {
 packet=fs.readFileSync(0);need(packet.length<65536);q=JSON.parse(packet);packet.fill(0);
 need(/^[A-Za-z0-9_-]{43}$/.test(q.phrase));pem=fs.readFileSync(q.pem);
 need(sha(pem)===q.pem_hash);const k=c.createPrivateKey({key:pem,format:'pem',passphrase:q.phrase});delete q.phrase;
 const pub=c.createPublicKey(k);need(k.asymmetricKeyType==='rsa'&&k.asymmetricKeyDetails.modulusLength===4096&&sha(pub.export({type:'spki',format:'der'}))===q.pin);
 if(q.mode==='verify'){
  const r=c.randomBytes(32);secret=c.privateDecrypt({key:k,padding:c.constants.RSA_PKCS1_OAEP_PADDING,oaepHash:'sha256'},c.publicEncrypt({key:pub,padding:c.constants.RSA_PKCS1_OAEP_PADDING,oaepHash:'sha256'},r));need(r.equals(secret));r.fill(0);
  console.log('PORTABLE_RSA_OK');
 }else{
  need(q.mode==='recover'&&fs.statSync(q.backup).size<=16777216);
  const e=JSON.parse(fs.readFileSync(q.backup));need(e.format==='rutahd-app-backup-v1'&&e.algorithm==='AES-256-GCM'&&e.key_algorithm==='RSA-OAEP-SHA256'&&e.public_key_sha256===q.pin);
  const b64=v=>{need(typeof v==='string'&&v.length<=33554432);const b=Buffer.from(v,'base64');need(b.toString('base64')===v);return b;};
  const wrap=b64(e.wrapped_key),iv=b64(e.iv),tag=b64(e.tag),cipher=b64(e.ciphertext);
  need(wrap.length===512&&iv.length===12&&tag.length===16&&Number.isSafeInteger(e.original_bytes)&&e.original_bytes>0&&cipher.length===e.original_bytes);
  secret=c.privateDecrypt({key:k,padding:c.constants.RSA_PKCS1_OAEP_PADDING,oaepHash:'sha256'},wrap);need(secret.length===32);
  const d=c.createDecipheriv('aes-256-gcm',secret,iv,{authTagLength:16});d.setAuthTag(tag);clear=Buffer.concat([d.update(cipher),d.final()]);
  need(clear.length===e.original_bytes&&sha(clear)===e.original_sha256);fs.writeFileSync(1,clear);
 }
}catch{console.error('RECUPERACION_PORTATIL_DETENIDA');process.exitCode=1;}
finally{if(q)delete q.phrase;for(const b of [secret,clear,pem,packet])if(b)b.fill(0);}
"""
def need(x,msg):
    if not x:raise RuntimeError(msg)
def sha(x):return hashlib.sha256(x).hexdigest()
def raw(x):return json.dumps(x,sort_keys=True,separators=(',',':')).encode()
def save(p,b):
    with p.open('xb') as f:f.write(b);f.flush();os.fsync(f.fileno())
    need(p.read_bytes()==b,'Relectura divergente')
def xor(a,b):
    need(len(a)==len(b)==43,'Longitud invalida')
    return bytearray(x^y for x,y in zip(a,b))
def split(phrase):
    a=bytearray(secrets.token_bytes(43));return a,xor(a,phrase)
def read_share(p):
    need(p.name==SHARE and p.stat().st_size<=4096,'Parte invalida')
    d=json.loads(p.read_bytes())
    need(d.get('format')==FORMAT and d.get('pin')==PIN and d.get('part') in (1,2),'Formato o huella divergente')
    need(isinstance(d.get('set_id'),str) and len(d['set_id'])==32 and isinstance(d.get('pem_hash'),str) and len(d['pem_hash'])==64,'Identificadores invalidos')
    b=bytearray(base64.b64decode(d['share'],validate=True));need(len(b)==43,'Parte invalida')
    return d,b
def pair(p1,p2):
    a,x=read_share(p1);b,y=read_share(p2)
    try:
        need(a['part']!=b['part'] and a['set_id']==b['set_id'] and a['pem_hash']==b['pem_hash'],'Partes no complementarias')
        phrase=xor(x,y)
        need(len(base64.urlsafe_b64decode(phrase+b'='))==32,'Formato recuperado invalido')
        return a,phrase
    finally:
        x[:]=b'\0'*len(x);y[:]=b'\0'*len(y)
def node(mode,pem,h,phrase,backup=None):
    q={'mode':mode,'pem':str(pem),'pem_hash':h,'pin':PIN,'phrase':phrase.decode('ascii')}
    if backup is not None:q['backup']=str(backup)
    packet=bytearray(raw(q));del q
    try:r=subprocess.run(['node','-e',NODE],input=packet,capture_output=True,timeout=120,creationflags=0x08000000 if os.name=='nt' else 0)
    finally:packet[:]=b'\0'*len(packet)
    need(r.returncode==0,'No se acredito recuperacion criptografica')
    if mode=='verify':need(r.stdout.strip()==b'PORTABLE_RSA_OK','Reto no acreditado')
    return r.stdout
def removable_volume(p):
    # Restrict provisioning to distinct removable Windows volumes.
    p=p.resolve();root=p.anchor
    need(os.name=='nt' and len(root)==3 and root[1:]==':\\','Selecciona una unidad USB extraible')
    k=ctypes.windll.kernel32;need(k.GetDriveTypeW(root)==2,'Selecciona una unidad USB extraible')
    buf=ctypes.create_unicode_buffer(1024);need(k.GetVolumeNameForVolumeMountPointW(root,buf,len(buf))!=0,'No se identifica volumen')
    need(not p.is_relative_to(pathlib.Path(os.environ['LOCALAPPDATA']).resolve()),'Destino no independiente')
    return buf.value.casefold()
def provision_ui():
    import tkinter as tk
    from tkinter import messagebox,filedialog
    import importlib.util
    root=tk.Tk();root.withdraw()
    phrase=a=b=None
    try:
        spec=importlib.util.spec_from_file_location('custodia',pathlib.Path(__file__).resolve().parent/'v109-custodia-dpapi.py')
        c=importlib.util.module_from_spec(spec);spec.loader.exec_module(c)
        meta=c.load(c.DIR);need(meta['public_key_sha256']==PIN,'Huella local divergente')
        evidence=c.DIR/'emergencia-2of2-verificada.json'
        need(not evidence.exists(),'Existe evidencia; no sobrescribir ni crear otro juego')
        messagebox.showinfo('Ruta H&D','Conecta dos memorias USB distintas. Cada una guardara una mitad de recuperacion; ninguna contiene la frase completa. Conserva las dos por separado.',parent=root)
        paths=[]
        for i in (1,2):
            f=filedialog.askdirectory(title='Seleccionar memoria USB '+str(i),parent=root)
            need(bool(f),'Configuracion cancelada');paths.append(pathlib.Path(f).resolve())
        v=[removable_volume(p) for p in paths];need(v[0]!=v[1],'Las dos selecciones deben ser volumenes distintos')
        need(messagebox.askyesno('Ruta H&D','Confirma que son dos dispositivos fisicos distintos y que los guardaras por separado. Si pierdes ambos o una parte y el PC, no podras recuperar la clave.',parent=root),'Configuracion cancelada')
        dirs=[p/'RutaHD-V109-emergencia' for p in paths];need(all(not p.exists() for p in dirs),'Existe un juego previo; no sobrescribir')
        phrase=bytearray(c.dpapi((c.DIR/c.BLOB).read_bytes(),False));need(len(phrase)==43,'Custodia local')
        a,b=split(phrase);set_id=secrets.token_hex(16);pem=(c.DIR/PRIV).read_bytes();pub=(c.DIR/PUB).read_bytes()
        need(sha(pem)==meta['files'][PRIV] and sha(pub)==meta['files'][PUB],'Huellas locales')
        script=pathlib.Path(__file__).read_bytes()
        for i,(p,share) in enumerate(zip(dirs,(a,b)),1):
            p.mkdir(exist_ok=False);save(p/PRIV,pem);save(p/PUB,pub)
            save(p/'RutaHD-recuperacion.pyw',script)
            save(p/SHARE,raw({'format':FORMAT,'pin':PIN,'set_id':set_id,'part':i,'pem_hash':sha(pem),'share':base64.b64encode(share).decode('ascii')}))
        d,recovered=pair(dirs[0]/SHARE,dirs[1]/SHARE)
        try:
            need(secrets.compare_digest(recovered,phrase),'Reconstruccion divergente')
            for p in dirs:node('verify',p/PRIV,d['pem_hash'],recovered)
        finally:recovered[:]=b'\0'*len(recovered)
        # Only nonsecret evidence. Do not record the shares or claim physical verification.
        save(evidence,raw({'status':'V109_DPAPI_EMERGENCIA_2OF2_VERIFICADA','public_key_sha256':PIN,'pem_sha256':sha(pem),'set_id':set_id,'portable_reopened':True,'two_distinct_removable_volumes':True,'physical_separation_holder_confirmed':True,'independent_device_tested':False,'activated':False,'observed_at_epoch':int(time.time())}))
        messagebox.showinfo('Ruta H&D','Recuperacion comprobada desde ambas memorias. Retiralas y guardalas por separado. No compartas sus archivos.',parent=root)
    except Exception:
        messagebox.showerror('Ruta H&D','Configuracion no acreditada. Conserva las copias parciales; no las sobrescribas. No se activa la clave.',parent=root);raise SystemExit(1)
    finally:
        for x in (phrase,a,b):
            if x is not None:x[:]=b'\0'*len(x)
        root.destroy()
def portable_ui():
    import tkinter as tk
    from tkinter import messagebox,filedialog
    root=tk.Tk();root.withdraw();phrase=None
    try:
        messagebox.showinfo('Ruta H&D','Recuperacion de emergencia en otro computador. Selecciona las dos partes de tus memorias y el respaldo cifrado. No se solicita frase ni DPAPI.',parent=root)
        p=[]
        for i in (1,2):
            f=filedialog.askopenfilename(title='Seleccionar parte '+str(i),filetypes=[('Parte de recuperacion',SHARE)],parent=root)
            need(bool(f),'Cancelado');p.append(pathlib.Path(f))
        d,phrase=pair(*p);pem=p[0].parent/PRIV
        node('verify',pem,d['pem_hash'],phrase)
        f=filedialog.askopenfilename(title='Seleccionar respaldo cifrado',filetypes=[('Sobre cifrado','*.json')],parent=root);need(bool(f),'Cancelado')
        clear=node('recover',pem,d['pem_hash'],phrase,pathlib.Path(f))
        need(messagebox.askyesno('Ruta H&D','Cifrado y huella interna comprobados. El ZIP recuperado puede contener datos confidenciales. Verifica su procedencia antes de utilizarlo. Guardar una copia privada sin extraer archivos?',parent=root),'Cancelado')
        out=filedialog.asksaveasfilename(title='Guardar ZIP recuperado en carpeta privada',defaultextension='.zip',filetypes=[('ZIP','*.zip')],parent=root);need(bool(out),'Cancelado')
        save(pathlib.Path(out),clear);messagebox.showinfo('Ruta H&D','ZIP recuperado. No se ha publicado ni extraido ningun archivo.',parent=root)
    except Exception:messagebox.showerror('Ruta H&D','Recuperacion detenida. No se ha acreditado una restauracion.',parent=root)
    finally:
        if phrase is not None:phrase[:]=b'\0'*len(phrase)
        root.destroy()
def selftest():
    p=bytearray(base64.urlsafe_b64encode(secrets.token_bytes(32)).rstrip(b'='))
    a,b=split(p)
    need(xor(a,b)==p and a!=p and b!=p,'Prueba reconstruccion')
    print('EMERGENCIA_2OF2_FIXTURE_OK; solo material sintetico')
if __name__=='__main__':
    if sys.argv[1:]==['--self-test']:selftest()
    elif sys.argv[1:]==['--provision']:provision_ui()
    elif not sys.argv[1:]:portable_ui()
    else:raise SystemExit('Modo no permitido')
