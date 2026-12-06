'use strict';
// Draft, not activated. Local DPAPI adapter must pass the phrase over stdin and capture ZIP bytes in memory.
const fs=require('node:fs'), path=require('node:path'), c=require('node:crypto');
const PIN='079d315d6fda6fabb47d4f65da56cb708faa52c4401a85fc414f0ea5498fc719';
const MAX=16*1024*1024;
const sha=b=>c.createHash('sha256').update(b).digest('hex');
const need=(ok,stage)=>{if(!ok)throw new Error(stage);};
function b64(v,stage){need(typeof v==='string'&&v.length<=MAX*2&&/^[A-Za-z0-9+/]*={0,2}$/.test(v),stage);const b=Buffer.from(v,'base64');need(b.toString('base64')===v,stage);return b;}
function recover(bytes,hash,pem,phrase,pin){
 let secret,clear,stage='SOBRE';
 try{
  need(bytes.length<=MAX&&sha(bytes)===hash,stage);
  const e=JSON.parse(bytes.toString('utf8'));
  need(e.format==='rutahd-app-backup-v1'&&e.algorithm==='AES-256-GCM'&&e.key_algorithm==='RSA-OAEP-SHA256'&&e.public_key_sha256===pin,stage);
  need(Number.isSafeInteger(e.original_bytes)&&e.original_bytes>0&&e.original_bytes<=MAX&&/^[a-f0-9]{64}$/.test(e.original_sha256),stage);
  stage='APERTURA_CLAVE';const k=c.createPrivateKey({key:pem,format:'pem',passphrase:phrase});
  stage='HUELLA';need(k.asymmetricKeyType==='rsa'&&k.asymmetricKeyDetails.modulusLength===4096&&sha(c.createPublicKey(k).export({type:'spki',format:'der'}))===pin,stage);
  stage='RSA';const wrapped=b64(e.wrapped_key,stage);need(wrapped.length===512,stage);
  secret=c.privateDecrypt({key:k,padding:c.constants.RSA_PKCS1_OAEP_PADDING,oaepHash:'sha256'},wrapped);need(secret.length===32,stage);
  stage='AES';const iv=b64(e.iv,stage),tag=b64(e.tag,stage),cipher=b64(e.ciphertext,stage);need(iv.length===12&&tag.length===16&&cipher.length===e.original_bytes,stage);
  const d=c.createDecipheriv('aes-256-gcm',secret,iv,{authTagLength:16});d.setAuthTag(tag);clear=Buffer.concat([d.update(cipher),d.final()]);
  stage='ZIP';need(clear.length===e.original_bytes&&sha(clear)===e.original_sha256,stage);
  const out=clear;clear=null;return out;
 }catch{throw new Error(stage);}finally{if(secret)secret.fill(0);if(clear)clear.fill(0);}
}
function selfTest(){
 const pair=c.generateKeyPairSync('rsa',{modulusLength:4096}),phrase=c.randomBytes(32).toString('base64url'),pem=Buffer.from(pair.privateKey.export({type:'pkcs8',format:'pem',cipher:'aes-256-cbc',passphrase:phrase}));
 const pin=sha(pair.publicKey.export({type:'spki',format:'der'})),secret=c.randomBytes(32),iv=c.randomBytes(12),plain=c.randomBytes(1024);let out;
 try{
  const a=c.createCipheriv('aes-256-gcm',secret,iv),cipher=Buffer.concat([a.update(plain),a.final()]);
  const e={format:'rutahd-app-backup-v1',algorithm:'AES-256-GCM',key_algorithm:'RSA-OAEP-SHA256',public_key_sha256:pin,original_bytes:plain.length,original_sha256:sha(plain),wrapped_key:c.publicEncrypt({key:pair.publicKey,padding:c.constants.RSA_PKCS1_OAEP_PADDING,oaepHash:'sha256'},secret).toString('base64'),iv:iv.toString('base64'),tag:a.getAuthTag().toString('base64'),ciphertext:cipher.toString('base64')};
  const b=Buffer.from(JSON.stringify(e));out=recover(b,sha(b),pem,phrase,pin);need(out.equals(plain),'TEST');
  function reject(fn,expected){let caught=false;try{const x=fn();x.fill(0);}catch(err){caught=err.message===expected;}need(caught,'TEST_REJECTION_'+expected);}
  reject(()=>recover(b,'0'.repeat(64),pem,phrase,pin),'SOBRE');
  reject(()=>recover(b,sha(b),pem,'incorrect',pin),'APERTURA_CLAVE');
  const wrong={...e,public_key_sha256:'0'.repeat(64)},w=Buffer.from(JSON.stringify(wrong));reject(()=>recover(w,sha(w),pem,phrase,wrong.public_key_sha256),'HUELLA');
  const t=Buffer.from(e.tag,'base64');t[0]^=1;const bad=Buffer.from(JSON.stringify({...e,tag:t.toString('base64')}));reject(()=>recover(bad,sha(bad),pem,phrase,pin),'AES');
  const z=Buffer.from(JSON.stringify({...e,original_sha256:'0'.repeat(64)}));reject(()=>recover(z,sha(z),pem,phrase,pin),'ZIP');
  console.log('DPAPI_DECRYPT_FIXTURE_OK; cinco rechazos; sin Windows ni respaldo real');
 }finally{for(const b of [pem,secret,plain,out])if(b)b.fill(0);}
}
function main(){
 if(process.argv[2]==='--self-test'){selfTest();return;}
 need(process.argv.length===2,'ENTRADA');let packet,pem,clear,q;
 try{
  packet=fs.readFileSync(0);need(packet.length<=16384,'ENTRADA');q=JSON.parse(packet.toString('utf8'));packet.fill(0);
  need(typeof q.phrase==='string'&&/^[A-Za-z0-9_-]{43}$/.test(q.phrase)&&/^[a-f0-9]{64}$/.test(q.hash)&&/^[0-9]+$/.test(q.run),'ENTRADA');
  need(process.env.LOCALAPPDATA&&process.env.OneDrive,'RUTAS');
  const dir=path.join(process.env.LOCALAPPDATA,'RutaHD','CustodiaDPAPI','V109-R1');
  const backup=path.join(process.env.OneDrive,'Ruta H&D - Respaldos privados','02 - Archivos de aplicacion cifrados','RutaHD-GitHub-'+q.run+'-respaldo-dpapi.cifrado.json');
  // Explicit V109-only exception, no assertion of portable emergency recovery.
  need(q.authorization==='49b7ef5e1f2c47ba54896bedc95e99d2ef0967f1','AUTORIZACION');
  const e=JSON.parse(fs.readFileSync(path.join(dir,'custodia.json'),'utf8'));
  need(e.version==='V109-DPAPI-R1'&&e.scope==='CurrentUser'&&e.public_key_sha256===PIN&&Object.keys(e.files).sort().join(',')==='frase.dpapi,rutahd-respaldo-private.pem,rutahd-respaldo-public.pem','CUSTODIA');
  for(const n of Object.keys(e.files))need(sha(fs.readFileSync(path.join(dir,n)))===e.files[n],'CUSTODIA');
  need(fs.statSync(backup).size<=MAX,'SOBRE');pem=fs.readFileSync(path.join(dir,'rutahd-respaldo-private.pem'));
  need(sha(pem)===e.files['rutahd-respaldo-private.pem'],'HUELLA_PEM');
  clear=recover(fs.readFileSync(backup),q.hash,pem,q.phrase,PIN);delete q.phrase;
  fs.writeFileSync(1,clear);
 }finally{if(q)delete q.phrase;for(const b of [packet,pem,clear])if(b)b.fill(0);}
}
try{main();}catch(e){const allowed=new Set(['ENTRADA','RUTAS','AUTORIZACION','CUSTODIA','HUELLA_PEM','SOBRE','APERTURA_CLAVE','HUELLA','RSA','AES','ZIP']);console.error('DPAPI_RECUPERACION_DETENIDA:'+(allowed.has(e.message)?e.message:'CONTROL_LOCAL'));process.exitCode=1;}
