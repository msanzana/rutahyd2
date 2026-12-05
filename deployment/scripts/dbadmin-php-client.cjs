'use strict';
const fs=require('node:fs');
const {chromium}=require('playwright');
const ORIGIN='https://rutahyd2.free.nf';
const diagnostics=[];
let stage='input';
(async()=>{
 const x=JSON.parse(fs.readFileSync(0,'utf8'));
 if(!/^rutahd-dbdiag-[a-f0-9]{32}\.php$/.test(x.name)||!(/^[a-f0-9]{64}$/.test(x.token)))throw Error('INPUT_INVALID');
 stage='browser';
 const browser=await chromium.launch({channel:'msedge',headless:true,ignoreHTTPSErrors:false});
 try{
  const p=await browser.newPage();
  stage='home';
  const home=await p.goto(ORIGIN+'/',{waitUntil:'domcontentloaded',timeout:30000});
  if(home.status()!==200||new URL(p.url()).origin!==ORIGIN)throw Error('HOME_INVALID');
  await p.waitForSelector('input[type=password]',{state:'attached',timeout:20000});
  stage='https';
  const result=await p.evaluate(async ({name,token})=>{
   const diagnostic=[];
   let phase='api_preflight';
   const fail=reason=>({auth_negativa_ok:false,diagnostic,failed_stage:phase,reason});
   async function call(label,url,key){
    const headers={Accept:'application/json'};
    const options={headers,redirect:'error',cache:'no-store',credentials:'same-origin',signal:AbortSignal.timeout(12000)};
    if(label!=='api_preflight'){headers['Content-Type']='text/plain';options.method='POST';options.body='probe';}
    if(key)headers['X-RutaHD-Maintenance']=key;
    try{
     const r=await fetch(url,options);
     const content=(r.headers.get('content-type')||'').split(';')[0].trim().toLowerCase();
     const text=await r.text();
     const meta={phase:label,http:r.status,format:content==='application/json'?'json':content==='text/html'?'html':'other',browser_challenge:/aes\.js|This site requires Javascript/i.test(text),bytes:text.length};
     diagnostic.push(meta);
     if(meta.format!=='json'||text.length>16384)return {http:r.status,body:null};
     try{return {http:r.status,body:JSON.parse(text)};}catch{return {http:r.status,body:null};}
    }catch(e){diagnostic.push({phase:label,error:e.name});return {http:0,body:null};}
   }
   const api=await call(phase,'/api/v1/estado',null);
   if(api.http!==200||api.body?.servicio!=='Ruta H&D2 API'||api.body?.estado!=='disponible')return fail('API_SESSION_NOT_READY');
   phase='missing_token';
   const missing=await call(phase,'/'+name,null);
   if(missing.http!==404||missing.body?.estado!=='no_disponible')return fail('MISSING_TOKEN_REJECTION_NOT_VERIFIED');
   phase='wrong_token';
   const wrong=await call(phase,'/'+name,token==='0'.repeat(64)?'1'.repeat(64):'0'.repeat(64));
   if(wrong.http!==404||wrong.body?.estado!=='no_disponible')return fail('WRONG_TOKEN_REJECTION_NOT_VERIFIED');
   phase='valid_token';
   const good=await call(phase,'/'+name,token);
   const b=good.body;
   const run=name.slice('rutahd-dbdiag-'.length,-4);
   if(!b||b.run!==run||b.escrituras_sql!==0||b.ddl_habilitado!==false||![200,503].includes(good.http))return fail('PROBE_RESPONSE_NOT_VERIFIED');
   // Never forward arbitrary HTML, cookies, headers, or a raw response.
   if(good.http===503){
    if(b.estado!=='DB_INTERNA_NO_ACREDITADA'||!['bootstrap','conexion','identidad','esquema'].includes(b.etapa))return fail('UNEXPECTED_ERROR_CONTRACT');
    return {auth_negativa_ok:true,http:503,result:{estado:b.estado,run,etapa:b.etapa,escrituras_sql:0,ddl_habilitado:false},diagnostic};
   }
   const names=['inventario_traspasos','inventario_operaciones','usuarios'];
   if(b.estado!=='DB_INTERNA_OK'||b.base_correcta!==true||b.mariadb!==true||typeof b.version!=='string'||!/^[A-Za-z0-9._+\-]{1,80}$/.test(b.version)||!Number.isInteger(b.total_tablas)||typeof b.tabla_externa_presente!=='boolean'||!b.tablas||Object.keys(b.tablas).length!==3)return fail('UNEXPECTED_SUCCESS_CONTRACT');
   const tablas={};
   for(const n of names){
    const t=b.tablas[n];
    if(!t||!/^[a-f0-9]{64}$/.test(t.sha256)||!Number.isInteger(t.bytes)||typeof t.pk_bigint_unsigned!=='boolean')return fail('SCHEMA_RESPONSE_INVALID');
    tablas[n]={sha256:t.sha256,bytes:t.bytes,pk_bigint_unsigned:t.pk_bigint_unsigned};
    if(n===names[0]){
     if(typeof t.alcance_presente!=='boolean'||typeof t.check_externo_presente!=='boolean')return fail('SCHEMA_FLAGS_INVALID');
     tablas[n].alcance_presente=t.alcance_presente;tablas[n].check_externo_presente=t.check_externo_presente;
    }
   }
   return {auth_negativa_ok:true,http:200,result:{estado:b.estado,run,base_correcta:true,mariadb:true,version:b.version,tablas,total_tablas:b.total_tablas,tabla_externa_presente:b.tabla_externa_presente,escrituras_sql:0,ddl_habilitado:false},diagnostic};
  },x);
  console.log(JSON.stringify(result));
  if(!result.auth_negativa_ok)process.exitCode=1;
 }finally{await browser.close();}
})().catch(e=>{console.log(JSON.stringify({auth_negativa_ok:false,failed_stage:stage,reason:'CLIENT_EXCEPTION',error_type:['Error','TimeoutError','TypeError','SyntaxError'].includes(e.name)?e.name:'Other',diagnostic:diagnostics}));process.exitCode=1;});
