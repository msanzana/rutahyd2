'use strict';
const {chromium}=require('playwright');
const crypto=require('node:crypto'),fs=require('node:fs'),path=require('node:path');
const origin='https://rutahyd2.free.nf';
const phase=process.argv[2];
const plan=fs.readFileSync(path.join(__dirname,'v109-inspeccion03-plan-16.json'));
const hash=b=>crypto.createHash('sha256').update(b).digest('hex');
const need=(v,m)=>{if(!v)throw Error(m);};
need(['antes','despues','restaurado'].includes(phase),'Fase');
need(hash(plan)==='d56d1cba5f44c77e2cf358afc4fadd3dbac0c5919542a9a4fc6bc0393cd36f4c','Plan');
(async()=>{
const browser=await chromium.launch({channel:'msedge',headless:true});
try{
const ctx=await browser.newContext({ignoreHTTPSErrors:false,serviceWorkers:'block'});
const page=await ctx.newPage();
const nonce=crypto.randomUUID();
await page.goto(origin+'/',{waitUntil:'domcontentloaded',timeout:25000});
async function get(p,status,headers={}){
 const u=origin+p+'?v109='+nonce;
 const r=await ctx.request.get(u,{headers:{Accept:'application/json',...headers},timeout:25000,maxRedirects:0});
 need(new URL(r.url()).origin===origin&&r.status()===status,'HTTP '+p+' '+r.status());
 return r;
}
const state=await get('/api/v1/estado',200);
const j=await state.json();
need(j.estado==='disponible'&&j.version==='v2-es','Estado API');
for(const p of ['/api/v1/contexto-sucursal','/api/v1/ordenes-compra','/api/v1/inventario/ajustes-rapidos','/api/v1/inventario/ajustes','/api/v1/inventario/traspasos','/api/v1/inventario/conteos','/api/v1/recursos/proveedores']){
 const r=await get(p,401);need((r.headers()['content-type']||'').includes('application/json'),'Rechazo no JSON');
}
for(const p of ['/api/v1/recursos/proveedores','/api/v1/contexto-sucursal']){
 const r=await get(p,401,{Authorization:'Bearer invalid.v109.token'});need((r.headers()['content-type']||'').includes('application/json'),'JWT no JSON');
}
if(phase==='despues'){for(const p of ['/api/v1/impuestos','/api/v1/inventario-consultas/stock','/api/v1/inventario/ajustes/1/pdf','/api/v1/inventario/ajustes-rapidos/1/pdf']){const r=await get(p,401);need((r.headers()['content-type']||'').includes('application/json'),'Rechazo no JSON');}}
let count=0;
for(const r of JSON.parse(plan).files.filter(x=>x.path.startsWith('frontend/'))){
 const expected=phase==='despues'?r.target_sha256:r.original_sha256;
 if(expected===null)continue;
 const p='/'+r.path.slice('frontend/'.length);
 const resp=await get(p,200,{Accept:'*/*'});
 need(hash(await resp.body())===expected,'Bytes HTTP '+p);count++;
}
console.log('V109_INSPECCION03_HTTP_JWT_OK '+phase+' FRONT='+count);
}finally{await browser.close();}
})().catch(e=>{console.error('V109_HTTP_DETENIDO '+String(e.message).replace(/https?:\/\/[^\s]+/g,'[URL]').slice(0,160));process.exitCode=1;});
