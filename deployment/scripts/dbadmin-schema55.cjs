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
const sqlNav=new WeakMap();
async function openSql(page){
 need(hostOK(page.url()),'Origen SQL no autorizado');
 if(!sqlNav.has(page)){
  const links=await page.locator('a[href]').evaluateAll(es=>es.map(a=>a.href));
  const targets=[...new Set(links.filter(h=>{try{const u=new URL(h);return dbURL(h)&&u.pathname==='/db_sql.php'&&!u.hash;}catch{return false;}}))];
  need(targets.length===1,'Enlace SQL inicial ambiguo');
  sqlNav.set(page,targets[0]);
 }
 const target=sqlNav.get(page);
 need(dbURL(target)&&new URL(target).pathname==='/db_sql.php','Destino SQL invalido');
 await page.goto(target,{waitUntil:'domcontentloaded',timeout:45000});
 need(await page.locator('table.table_results').count()===0,'Resultados anteriores presentes');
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
  const h=[...t.querySelectorAll('thead tr:last-child > th')].map(e=>e.innerText.trim());
  const rows=[...t.querySelectorAll('tbody > tr')].map(r=>[...r.cells].filter(c=>c.matches('td.data')).map(c=>c.innerText.trim()));
  return {h,rows};
 }).filter(x=>headers.every(k=>x.h.includes(k))),headers);
 need(matches.length===1,'Resultado ambiguo');
 const {h,rows}=matches[0];
 need(rows.length===1&&rows[0].length===h.length&&h.length===headers.length&&new Set(h).size===h.length,'Estructura de resultado no acreditada');
 return Object.fromEntries(headers.map(k=>[k,rows[0][h.indexOf(k)]]));
}
async function readQuery(page,sql,headers){
 need(allowed.has(sql),'Consulta fuera de lista de solo lectura');
 const form=await openSql(page);
 await fillSQL(form,sql);
 const submit=form.locator('#button_submit_query');
 need(await submit.count()===1&&await submit.isVisible()&&await submit.isEnabled(),'Boton SQL no acreditado');
 // Solo consultas de lectura de la lista cerrada, mediante el formulario nativo.
 need(allowed.has(sql),'Consulta fuera de lista');
 await form.evaluate((f,sql)=>{const b=f.querySelector('#button_submit_query'),v=f.querySelector('textarea[name="sql_query"],textarea#sqlquery');if(!b||b.disabled||!v||v.value!==sql||new URL(f.action,location.href).origin!==location.origin)throw Error('Formulario no acreditado');f.requestSubmit(b);},sql);
 return getRows(page,headers);
}
async function dashboardPage(ctx){
 const page=ctx.pages()[0]||await ctx.newPage();
 await page.goto(DASH+'accounts/if0_43460400/databases',{waitUntil:'domcontentloaded',timeout:45000});
 need(new URL(page.url()).origin===new URL(DASH).origin,'Panel redirigido fuera de origen autorizado');
 const row=page.locator('tr').filter({has:page.getByText(DB,{exact:true})});
 await row.waitFor({state:'visible',timeout:25000});
 need(await row.count()===1,'Fila de base ambigua');
 const link=row.getByRole('link',{name:'phpMyAdmin',exact:true});
 need(await link.count()===1,'Enlace phpMyAdmin ambiguo');
 const href=await link.getAttribute('href');
 need(href&&new URL(href,page.url()).origin===new URL(DASH).origin,'Enlace fuera del panel autorizado');
 const [target]=await Promise.all([page.waitForEvent('popup',{timeout:30000}),link.click()]);
 await target.waitForLoadState('domcontentloaded',{timeout:45000});
 await target.waitForURL(u=>u.origin===ORIGIN&&u.searchParams.get('db')===DB,{timeout:25000}).catch(()=>{});
 need(hostOK(target.url()),'No se alcanzo phpMyAdmin autorizado');
 const info=await target.evaluate(db=>({path:location.pathname,dbInUrl:new URL(location.href).searchParams.get('db')===db,sqlForms:document.querySelectorAll('form#sqlqueryform').length,sqlLinks:[...document.querySelectorAll('a[href]')].filter(a=>{try{const u=new URL(a.href);return u.origin===location.origin&&u.pathname==='/db_sql.php'&&u.searchParams.get('db')===db;}catch{return false;}}).length}),DB);
 console.log(JSON.stringify({stage:'PHPMYADMIN_OPEN',...info}));
 need(dbURL(target.url())||info.sqlLinks>0,'No se identifica la base seleccionada');
 return target;
}
async function dashboardProbe(){
 const ctx=await context(false);
 try{
  const target=await dashboardPage(ctx);
  const row=await readQuery(target,'SELECT DATABASE() AS rutahd_base',['rutahd_base']);
  need(row.rutahd_base===DB,'Respuesta de base incorrecta');
  const evidence={status:'CONEXION_SQL_SOLO_LECTURA_OK',database:DB,observed_at:new Date().toISOString(),mode:'dashboard_session',production_writes:0,apply_enabled:false};
  fs.writeFileSync(path.join(ROOT,'probe-'+Date.now()+'.json'),JSON.stringify(evidence,null,2),{flag:'wx'});
  console.log(JSON.stringify(evidence));
 }finally{await ctx.close();}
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
 const ctx=await context(false);
 try{
 const p=await dashboardPage(ctx);
 const row=await readQuery(p,'SELECT DATABASE() AS rutahd_base',['rutahd_base']);
 need(row.rutahd_base===DB,'Base distinta');
 const result=[];
 for(const t of tables.slice(0,3)){
 let r=await readQuery(p,'SHOW CREATE TABLE '+t,['Table','Create Table']);
 if(/\.{3}|…/.test(r['Create Table'])){
  const options=p.getByText('+ Opciones',{exact:true});
  need(await options.count()===1,'Opciones ambiguas');
  await options.click({timeout:12000});
  const full=p.getByLabel('Textos completos',{exact:true});
  await full.waitFor({state:'visible',timeout:10000});
  need(await full.count()===1,'Control textos completos ambiguo');
  const detail=await full.evaluate(e=>({type:e.type,name:e.name,id:e.id,checked:e.checked,form:e.form?{action:new URL(e.form.action,location.href).pathname,method:e.form.method,submit:[...e.form.querySelectorAll('input[type=submit],button[type=submit]')].map(b=>({id:b.id,name:b.name,label:b.value||b.innerText,visible:!!b.getClientRects().length})),sqlMatches:e.form.querySelector('[name=sql_query]')?.value?.trim()===('SHOW CREATE TABLE '+document.querySelector('table.table_results tbody td.data')?.innerText.trim()),controlNames:[...e.form.elements].map(c=>c.name).filter(Boolean).slice(0,30)}:null}));
  console.log(JSON.stringify({stage:'FULL_TEXT_CONTROL',...detail}));
  need(detail.type==='radio'||detail.type==='checkbox','Control de texto no reconocido');
  await full.check({timeout:10000});
  await p.waitForTimeout(1500);
  const cell=p.locator('table.table_results tbody td.data.truncated');
  if(await cell.count()>0){
   const form=full.locator('xpath=ancestor::form');
   need(await form.count()===1,'Formulario opciones ambiguo');
   const button=form.locator('input[type=submit],button[type=submit]').filter({visible:true});
   need(await button.count()===1,'Boton opciones ambiguo');
   need(await form.evaluate(f=>new URL(f.action,location.href).origin===location.origin),'Destino opciones no autorizado');
   await button.click({timeout:12000});
  }
  await p.waitForFunction(()=>!document.querySelector('table.table_results tbody td.data.truncated'),null,{timeout:20000});
  r=await getRows(p,['Table','Create Table']);
 }
 const ddl=r['Create Table'];
 const detail=await p.evaluate(()=>({options:[...document.querySelectorAll('a,button,label')].filter(e=>/textos completos|full texts|opciones|options/i.test(e.innerText.trim())&&e.innerText.trim().length<60).map(e=>({tag:e.tagName,id:e.id,label:e.innerText.trim(),cls:typeof e.className==='string'?e.className.slice(0,80):''})).slice(0,12),cells:[...document.querySelectorAll('table.table_results tbody td.data')].map(e=>({textLength:e.innerText.length,titleLength:(e.title||'').length,cls:e.className}))}));
 console.log(JSON.stringify({stage:'SCHEMA_READ',table:t,length:ddl.length,truncated:/\.{3}|…/.test(ddl),detail}));
 need(r.Table===t&&ddl.startsWith('CREATE TABLE \x60'+t+'\x60')&&!/\.{3}|…/.test(ddl)&&/\)\s*ENGINE\s*=/i.test(ddl),'DDL incompleto o truncado: '+t);
 result.push({table:t,sha256:sha(ddl),ddl});
 }
 const evidence={status:'ESQUEMA_DDL55_OK',database:DB,observed_at:new Date().toISOString(),tables:result,production_writes:0};
 fs.writeFileSync(path.join(ROOT,'esquema-'+Date.now()+'.json'),JSON.stringify(evidence,null,2),{flag:'wx'});
 console.log(JSON.stringify({status:evidence.status,tables:result.map(x=>({table:x.table,sha256:x.sha256})),production_writes:0}));
 }finally{await ctx.close();}
})().catch(e=>{console.error('SCHEMA_BLOQUEADO '+String(e.message).replace(/https?:\/\/[^\s]+/g,'[URL omitida]').slice(0,220));process.exitCode=1;});
