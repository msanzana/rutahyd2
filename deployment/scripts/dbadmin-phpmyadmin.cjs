// Ruta H&D — administrador local de phpMyAdmin. Fase 1: conexión, inspección y plan.
'use strict';
const {chromium}=require('playwright');
const fs=require('node:fs');
const path=require('node:path');
const crypto=require('node:crypto');
const readline=require('node:readline/promises');
const DB='if0_43460400_rutahyd2_es';
const ORIGIN='https://php-myadmin.net';
const DASH='https://dash.infinityfree.com/';
const ROOT=__dirname;
const PROFILE=path.join(ROOT,'perfil-navegador');
const DDL=path.join(ROOT,'55_traspasos_externos_ddl.sql');
const HASH='7f8f72555616926d58766caf141d54a61af7466745d6b3c218c3d4a406e5f9a5';
const sha=b=>crypto.createHash('sha256').update(b).digest('hex');
function need(ok,msg){if(!ok)throw new Error(msg);}
function hostOK(url){try{return new URL(url).origin===ORIGIN;}catch{return false;}}
function dbURL(url){if(!hostOK(url))return false;return new URL(url).searchParams.get('db')===DB;}
const sqlUrl=ORIGIN+'/db_sql.php?db='+encodeURIComponent(DB);
const tables=['inventario_traspasos','inventario_operaciones','usuarios','productos_proveedores_presentaciones','recepcion_detalle'];
const allowed=new Set(['SELECT DATABASE() AS rutahd_base',...tables.map(t=>'SHOW CREATE TABLE '+t)]);
function plan(){
 const bytes=fs.readFileSync(DDL);
 need(sha(bytes)===HASH,'DDL55 no coincide con el hash autorizado');
 const parts=bytes.toString('utf8').replace(/^--.*$/gm,'').split(';').map(s=>s.trim()).filter(Boolean);
 need(parts.length===2&&/^ALTER TABLE inventario_traspasos\s/i.test(parts[0])&&/^CREATE TABLE inventario_traspasos_documentos_externos\s/i.test(parts[1]),'Plan inesperado');
 return {database:DB,ddl_sha256:HASH,steps:parts.map((s,i)=>({sequence:i+1,sha256:sha(s+';'),operation:i===0?'ALTER TABLE inventario_traspasos':'CREATE TABLE inventario_traspasos_documentos_externos'})),production_writes:0,apply_enabled:false};
}
async function context(headless){
 return chromium.launchPersistentContext(PROFILE,{channel:'msedge',headless,acceptDownloads:true,ignoreHTTPSErrors:false,timeout:30000,args:['--disable-sync','--no-first-run'],viewport:null});
}
async function login(){
 const ctx=await context(false);
 const page=ctx.pages()[0]||await ctx.newPage();
 const rl=readline.createInterface({input:process.stdin,output:process.stdout});
 try{
  await page.goto(DASH,{waitUntil:'domcontentloaded',timeout:45000});
  console.log('En Edge, inicia sesion en InfinityFree, abre MySQL Databases y phpMyAdmin de '+DB+'. No escribas claves en esta terminal.');
  await rl.question('Cuando veas la base correcta en phpMyAdmin, pulsa ENTER aqui: ');
  const candidates=ctx.pages().filter(p=>dbURL(p.url()));
  need(candidates.length===1,'Debe quedar una sola pestana phpMyAdmin con la base esperada');
  const target=candidates[0];
  const row=await readQuery(target,'SELECT DATABASE() AS rutahd_base',['rutahd_base']);
  need(row.rutahd_base===DB,'Respuesta de base incorrecta');
  const evidence={status:'CONEXION_SQL_SOLO_LECTURA_OK',database:DB,observed_at:new Date().toISOString(),mode:'login_same_context',production_writes:0,apply_enabled:false};
  fs.writeFileSync(path.join(ROOT,'probe-'+Date.now()+'.json'),JSON.stringify(evidence,null,2),{flag:'wx'});
  console.log(JSON.stringify(evidence));
 }finally{rl.close();await ctx.close();}
}
async function openSql(page){
 // La URL directa puede provocar redirecciones al perderse la sesion PHP.
 // En la sesion activa usar exclusivamente el enlace SQL emitido por phpMyAdmin.
 if(dbURL(page.url())){
  const links=await page.locator('a[href]').evaluateAll(es=>es.map(a=>a.href));
  const targets=[...new Set(links.filter(h=>{try{const u=new URL(h);return dbURL(h)&&u.pathname==='/db_sql.php'&&!u.hash;}catch{return false;}}))];
  need(targets.length<=1,'Enlaces SQL ambiguos en la base activa');
  if(targets.length===1)await page.goto(targets[0],{waitUntil:'domcontentloaded',timeout:45000});
  else need(await page.locator('form#sqlqueryform').count()===1,'Abra la pestana SQL de la base seleccionada antes de continuar');
 }else await page.goto(sqlUrl,{waitUntil:'domcontentloaded',timeout:45000});
 need(hostOK(page.url()),'Sesion no autorizada o redireccion fuera de phpMyAdmin');
 const form=page.locator('form#sqlqueryform');
 await form.waitFor({state:'visible',timeout:10000}).catch(()=>{throw new Error('No se encontro el formulario SQL. Inicia sesion o actualiza el adaptador.');});
 need(await form.count()===1,'Formulario SQL ambiguo');
 const db=await form.locator('input[name="db"]').evaluateAll(es=>es.map(e=>e.value));
 need((db.length===1&&db[0]===DB)||(db.length===0&&dbURL(page.url())),'Base seleccionada distinta');
 const action=await form.getAttribute('action');
 need(action&&hostOK(new URL(action,page.url()).href),'Destino del formulario SQL no autorizado');
 return form;
}
async function fillSQL(form,sql){
 const field=form.locator('textarea[name="sql_query"],textarea#sqlquery');
 need(await field.count()===1,'Editor SQL ambiguo');
 const cm=form.locator('.CodeMirror');
 if(await cm.count()===1){
  await cm.evaluate((e,s)=>{if(!e.CodeMirror||typeof e.CodeMirror.setValue!=='function')throw Error('Editor no compatible');e.CodeMirror.setValue(s);e.CodeMirror.save();},sql);
 }else{
  need(await cm.count()===0,'Editor ambiguo');await field.fill(sql);
 }
 need(await field.inputValue()===sql,'El texto SQL no coincide');
}
async function getRows(page,headers){
 const tables=page.locator('table.table_results,table#table_results');
 await page.waitForFunction(({headers})=>[...document.querySelectorAll('table.table_results,table#table_results')].some(t=>{
  const h=[...t.querySelectorAll('thead th')].map(e=>e.innerText.trim());return headers.every(k=>h.includes(k))&&t.getBoundingClientRect().width>0;
 }),{headers},{timeout:25000}).catch(()=>{throw new Error('Resultado SQL esperado ausente; no reintentar automaticamente.');});
 need(hostOK(page.url()),'Respuesta fuera de phpMyAdmin');
 const matches=await tables.evaluateAll((ts,headers)=>ts.filter(t=>t.getBoundingClientRect().width>0).map(t=>{
  const h=[...t.querySelectorAll('thead tr:last-child > th,thead tr:last-child > td')].map(e=>e.innerText.trim());
  const rows=[...t.querySelectorAll('tbody > tr')].map(r=>[...r.cells].map(c=>c.innerText.trim()));
  return {h,rows};
 }).filter(x=>headers.every(k=>x.h.includes(k))),headers);
 need(matches.length===1,'Resultado ambiguo');
 const {h,rows}=matches[0];
 need(rows.length===1&&rows[0].length===h.length,'Estructura de resultado no acreditada');
 return Object.fromEntries(headers.map(k=>[k,rows[0][h.indexOf(k)]]));
}
async function readQuery(page,sql,headers){
 need(allowed.has(sql),'Consulta fuera de lista de solo lectura');
 const form=await openSql(page);
 await fillSQL(form,sql);
 const submit=form.locator('#button_submit_query');
 need(await submit.count()===1&&await submit.isVisible()&&await submit.isEnabled(),'Boton SQL no acreditado');
 await submit.click();
 return getRows(page,headers);
}
async function probe(){
 const ctx=await context(true);
 try{
  const page=ctx.pages()[0]||await ctx.newPage();
  const row=await readQuery(page,'SELECT DATABASE() AS rutahd_base',['rutahd_base']);
  need(row.rutahd_base===DB,'Respuesta de base incorrecta');
  console.log(JSON.stringify({status:'CONEXION_SQL_SOLO_LECTURA_OK',database:DB,production_writes:0,apply_enabled:false}));
 }finally{await ctx.close();}
}
async function schema(){
 const ctx=await context(true);
 try{
  const page=ctx.pages()[0]||await ctx.newPage();
  const row=await readQuery(page,'SELECT DATABASE() AS rutahd_base',['rutahd_base']);
  need(row.rutahd_base===DB,'Base distinta');
  const result=[];
  for(const t of tables){
   const r=await readQuery(page,'SHOW CREATE TABLE '+t,['Table','Create Table']);
   const ddl=r['Create Table'];
   need(r.Table===t&&ddl.startsWith('CREATE TABLE \x60'+t+'\x60')&&!/\.{3}|…/.test(ddl)&&/\)\s*ENGINE\s*=/i.test(ddl),'DDL incompleto o truncado: '+t+'; activar Textos completos en phpMyAdmin');
   result.push({table:t,sha256:sha(ddl),ddl});
  }
  // Guardar únicamente estructuras, nunca datos, cookies, HTML ni token.
  const out=path.join(ROOT,'esquema-'+Date.now()+'.json');
  fs.writeFileSync(out,JSON.stringify({database:DB,observed_at:new Date().toISOString(),tables:result},null,2),{flag:'wx'});
  console.log(JSON.stringify({status:'ESQUEMA_SOLO_LECTURA_OK',tables:result.map(x=>({table:x.table,sha256:x.sha256})),file:path.basename(out),production_writes:0}));
 }finally{await ctx.close();}
}
async function smoke(){
 const ctx=await context(true);
 try{
  const p=ctx.pages()[0]||await ctx.newPage();
  await p.setContent('<form id="sqlqueryform" action="https://php-myadmin.net/import.php"><textarea name="sql_query"></textarea><button id="button_submit_query" type="button">OK</button></form><table class="table_results"><thead><tr><th>rutahd_base</th></tr></thead><tbody><tr><td>'+DB+'</td></tr></tbody></table>');
  await fillSQL(p.locator('form#sqlqueryform'),'SELECT DATABASE() AS rutahd_base');
  // Test local DOM only, no submit, no network, no live database.
  const v=await p.locator('textarea').inputValue();need(v==='SELECT DATABASE() AS rutahd_base','Editor fixture');
  need(plan().steps.length===2,'Plan fixture');
  console.log('PLAYWRIGHT_EDGE_Y_PLAN_LOCAL_OK; cero escrituras productivas; no acredita adaptador real');
 }finally{await ctx.close();}
}
(async()=>{
 const mode=process.argv[2];
 if(mode==='login')await login();
 else if(mode==='probe')await probe();
 else if(mode==='schema')await schema();
 else if(mode==='plan55')console.log(JSON.stringify(plan(),null,2));
 else if(mode==='smoke')await smoke();
 else if(mode==='apply55')throw new Error('Ejecucion bloqueada: validar adaptador real, respaldo fresco cifrado/sincronizado, esquema y autorizacion especifica del plan antes de habilitar escritura.');
 else throw new Error('Modos: login, probe, schema, plan55, smoke');
})().catch(e=>{console.error('DBADMIN_BLOQUEADO: '+String(e.message).replace(/https?:\/\/[^\s]+/g,'[URL omitida]').slice(0,350));process.exitCode=1;});
