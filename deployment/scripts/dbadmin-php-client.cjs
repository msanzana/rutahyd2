'use strict';
const fs=require('node:fs');
const {chromium}=require('playwright');
(async()=>{
 const x=JSON.parse(fs.readFileSync(0,'utf8'));
 if(!/^rutahd-dbdiag-[a-f0-9]{32}\.php$/.test(x.name)||!(/^[a-f0-9]{64}$/.test(x.token)))throw Error('Parametros');
 const browser=await chromium.launch({channel:'msedge',headless:true,ignoreHTTPSErrors:false});
 try{
  const p=await browser.newPage();
  const home=await p.goto('https://rutahyd2.free.nf/',{waitUntil:'domcontentloaded',timeout:30000});
  if(home.status()!==200||new URL(p.url()).origin!=='https://rutahyd2.free.nf')throw Error('Origen no acreditado');
  const result=await p.evaluate(async ({name,token})=>{
   async function call(key){
    const headers={'Content-Type':'text/plain','Accept':'application/json'};
    if(key)headers['X-RutaHD-Maintenance']=key;
    const r=await fetch('/'+name,{method:'POST',headers,body:'probe',redirect:'error',cache:'no-store',credentials:'omit',signal:AbortSignal.timeout(20000)});
    if(!(r.headers.get('content-type')||'').includes('application/json'))throw Error('Respuesta no JSON');
    return {http:r.status,body:await r.json()};
   }
   const missing=await call(null),wrong=await call('0'.repeat(64));
   if(missing.http!==404||wrong.http!==404||missing.body.estado!=='no_disponible'||wrong.body.estado!=='no_disponible')throw Error('Autenticacion no acreditada');
   const good=await call(token);
   return {auth_negativa_ok:true,http:good.http,result:good.body};
  },x);
  console.log(JSON.stringify(result));
 }finally{await browser.close();}
})().catch(()=>{console.error('PROBE_HTTP_NO_ACREDITADO');process.exitCode=1;});
