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

const STEPS=['19738e428ff982f83be35b196eeb370fb44295fa737d7d03a52810f9eb4c7fff','b708db010ca560ed15cf87ef65d42cde09b8e02dbf9327eea82d17fdae18591b'];
const EXT='inventario_traspasos_documentos_externos';
allowed.add('SHOW CREATE TABLE '+EXT);
allowed.add('SHOW TABLES LIKE '+String.fromCharCode(39)+EXT+String.fromCharCode(39));
async function fullDDL(p,t){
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
  need(detail.type==='radio'&&detail.name==='pftext'&&detail.form?.action==='/sql.php'&&detail.form?.sqlMatches,'Control de texto no reconocido');
  await full.check({timeout:10000});
  await p.waitForTimeout(1500);
  const cell=p.locator('table.table_results tbody td.data.truncated');
  if(await cell.count()>0){
   const form=full.locator('xpath=ancestor::form');
   need(await form.count()===1,'Formulario opciones ambiguo');
   const button=form.locator('input[type=submit],button[type=submit]').filter({visible:true});
   need(await button.count()===1,'Boton opciones ambiguo');
   need(await form.evaluate((f,x)=>new URL(f.action,location.href).origin===location.origin&&f.querySelector('[name=db]')?.value===x.db&&f.querySelector('[name=sql_query]')?.value?.trim()===x.sql,{db:DB,sql:'SHOW CREATE TABLE '+t}),'Destino opciones no autorizado');
   await button.click({timeout:12000});
  }
  await p.waitForFunction(()=>!document.querySelector('table.table_results tbody td.data.truncated'),null,{timeout:20000});
  r=await getRows(p,['Table','Create Table']);
 }
 const ddl=r['Create Table'];

 need(r.Table===t&&ddl.startsWith('CREATE TABLE '+String.fromCharCode(96)+t+String.fromCharCode(96))&&!/\.{3}|…/.test(ddl)&&/\)\s*ENGINE\s*=\s*InnoDB/i.test(ddl),'Estructura no acreditada '+t);
 return ddl;
}

const {spawnSync}=require('node:child_process');
const oldHash='94905ea0a16e23e707e08583106bf42020bf998ba1d1dac1d9c44540af912139';
const oldRefs={'inventario_operaciones':'1d7bea9208ec80f634762baffe9813c13d4df12f0411b52cbbc7e3b4211cfb32','usuarios':'a94628425e15a0535d9a360dd8837d1dfd509ad08b539cfc3cbf47d2691fce54'};
const normal=s=>s.toLowerCase().replace(/[\s\x60()]/g,'');
function statements(){
 const b=fs.readFileSync(DDL);need(sha(b)===HASH,'Hash DDL divergente');
 const s=b.toString('utf8').replace(/^--.*$/gm,'').split(';').map(s=>s.trim()).filter(Boolean).map(s=>s+';');
 need(s.length===2&&s.every((x,i)=>sha(x)===STEPS[i]),'Hash sentencias divergente');return s;
}
function checkAlter(ddl,old){
 const lines=ddl.split('\n'),col=lines.filter(x=>/^\s*\x60alcance_traslado\x60 /i.test(x)),ck=lines.filter(x=>/^\s*CONSTRAINT \x60chk_hd_tr_ambito_externo\x60 CHECK /i.test(x));
 need(col.length===1&&normal(col[0]).replace(/,$/,'')===normal("alcance_traslado enum('INTERNO','EXTERNO') NOT NULL DEFAULT 'INTERNO'"),'Columna posterior incorrecta');
 need(ck.length===1&&normal(ck[0]).replace(/,$/,'')===normal("CONSTRAINT chk_hd_tr_ambito_externo CHECK (alcance_traslado = 'INTERNO' OR (modalidad = 'DESPACHO_RECEPCION' AND guia_despacho_id IS NULL))"),'CHECK posterior incorrecto');
 const keep=lines.filter(x=>x!==col[0]&&x!==ck[0]);const last=keep.findIndex(x=>/^\)\s*ENGINE/i.test(x));need(last>0,'Cierre DDL ausente');keep[last-1]=keep[last-1].replace(/,$/,'');
 need(sha(keep.join('\n'))===sha(old),'Divergencia respecto al esquema original');
}
function checkCreate(ddl,stmt){
 const norm=normal(ddl).replace(/bigint20unsigned/g,'bigintunsigned').replace(/current_timestamp(?=,)/g,'current_timestamp');
 // Comprobar cada columna, indice y restriccion por su definicion completa normalizada.
 const body=stmt.slice(stmt.indexOf('(')+1,stmt.lastIndexOf(') ENGINE'));
 const parts=[];let depth=0,quote=false,start=0;
 for(let i=0;i<body.length;i++){const x=body[i];if(x==="'")quote=!quote;if(!quote){if(x==='(')depth++;else if(x===')')depth--;else if(x===','&&depth===0){parts.push(body.slice(start,i).trim());start=i+1;}}}
 parts.push(body.slice(start).trim());
 const canon=x=>normal(x).replace(/bigint20unsigned/g,'bigintunsigned').replace(/character set /g,'characterset');
 const lines=ddl.split('\n').slice(1,-1).map(x=>canon(x.trim().replace(/,$/,'')));
 for(const p of parts){
  let expected=canon(p);
  // MariaDB omite RESTRICT explicito cuando es la accion por defecto.
  if(expected.startsWith('constraint')&&expected.includes('foreignkey'))expected=expected.replace(/ondelete restrict|onupdate restrict/g,'').replace(/ondeleterestrict|onupdaterestrict/g,'');
  const match=lines.some(x=>{let actual=x;if(expected.includes('foreignkey'))actual=actual.replace(/ondeleterestrict|onupdaterestrict/g,'');if(expected.includes('defaultnull')===false&&!expected.includes('notnull'))actual=actual.replace(/defaultnull$/,'');return actual===expected;});
  need(match,'Definicion posterior no coincide: '+p.split(/\s+/).slice(0,2).join(' '));
 }
 need(lines.length===parts.length&&/ENGINE=InnoDB\b/i.test(ddl)&&/DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci/i.test(ddl),'Inventario posterior no coincide');
}
function load(name,kind){
 need(new RegExp('^'+kind+'-\\d+\\.json$').test(name),'Nombre evidencia no permitido');
 return JSON.parse(fs.readFileSync(path.join(ROOT,name),'utf8'));
}
function syncBackup(b){
 need(process.env.OneDrive&&/^RutaHD-pre-DDL55-[0-9TZ-]+\.cifrado\.json$/.test(b.file),'Respaldo no localizado');
 const p=path.join(process.env.OneDrive,'Ruta H&D - Respaldos privados','01 - Base de datos',b.file);
 const bytes=fs.readFileSync(p);need(sha(bytes)===b.encrypted_sha256&&bytes.length===b.encrypted_bytes,'Respaldo divergente');
 const res=spawnSync('powershell.exe',['-NoProfile','-File',path.join(ROOT,'dbadmin-cloud-check.ps1'),'-FilePath',p,'-ExpectedSha256',b.encrypted_sha256],{encoding:'utf8',timeout:130000,windowsHide:true});
 need(res.status===0,'Respaldo sin acuse de sincronizacion');
 const ack=JSON.parse(res.stdout.trim());need(ack.in_sync===true&&ack.sha256===b.encrypted_sha256,'Acuse respaldo divergente');
}
function journal(run,seq,kind,b,step,extra={}){
 const record={run,seq,kind,plan:HASH,backup:b.encrypted_sha256,database:DB,statement_sha256:STEPS[step-1],step,at:new Date().toISOString(),authorization:'Titular autorizo DDL55 y ventana sin uso en conversacion 2026-12-05',...extra};
 const bytes=Buffer.from(JSON.stringify(record));const name=path.join(ROOT,run+'-'+seq+'.json');
 const fd=fs.openSync(name,'wx');try{fs.writeFileSync(fd,bytes);fs.fsyncSync(fd);}finally{fs.closeSync(fd);}
 const res=spawnSync('powershell.exe',['-NoProfile','-File',path.join(ROOT,'dbadmin-journal.ps1'),'-Mode','Put','-RunId',run,'-Sequence',String(seq),'-ExpectedSha256',sha(bytes),'-RecordFile',name,'-TimeoutSeconds','120'],{encoding:'utf8',timeout:150000,windowsHide:true});
 need(res.status===0,'Registro durable sin acuse; detener');
 const a=JSON.parse(res.stdout.trim());need(a.run===run&&a.seq===seq&&a.sha256===sha(bytes)&&a.in_sync===true,'Acuse journal divergente');
 console.log(JSON.stringify({stage:kind,step,run,seq,hash:sha(bytes),cloud_state:a.cloud_state}));
}
async function inventory(p){
 // SHOW TABLES LIKE: comprobar ausencia con lista completa de exportacion/estructura, no con errores.
 const target=await p.locator('a[href]').evaluateAll(es=>[...new Set(es.map(a=>a.href).filter(h=>{try{const u=new URL(h);return u.origin===location.origin&&u.pathname==='/db_structure.php'&&u.searchParams.get('db')==='if0_43460400_rutahyd2_es'&&!u.searchParams.get('table')&&!u.hash;}catch{return false;}}))]);
 need(target.length===1,'Enlace estructura ambiguo');await p.goto(target[0],{waitUntil:'domcontentloaded',timeout:45000});
 const count=await p.evaluate(()=>[...document.querySelectorAll('table tbody tr')].filter(r=>[...r.querySelectorAll('a')].some(a=>a.innerText.trim()==='inventario_traspasos')).length);
 need(count===1,'Vista estructura no acreditada');
 return await p.evaluate(ext=>[...document.querySelectorAll('table tbody tr')].filter(r=>[...r.querySelectorAll('a')].some(a=>a.innerText.trim()===ext)).length,EXT);
}
async function sendDDL(p,sql,step){
 need(sha(sql)===STEPS[step-1],'Sentencia no autorizada');
 const form=await openSql(p);await fillSQL(form,sql);
 const btn=form.locator('#button_submit_query');
 need(await btn.count()===1&&await btn.isEnabled()&&await btn.isVisible(),'Boton escritura no acreditado');
 let dialog=false;p.once('dialog',async d=>{dialog=true;await d.dismiss();});
 // Unicamente el formulario autorizado, sin reintentos. Cualquier resultado ambiguo requiere inspeccion.
 const response=p.waitForResponse(r=>{try{const u=new URL(r.url());return u.origin===ORIGIN&&['/import.php','/sql.php'].includes(u.pathname)&&r.request().method()==='POST';}catch{return false;}},{timeout:40000});
 const [,r]=await Promise.all([form.evaluate((f,x)=>{const b=f.querySelector('#button_submit_query'),v=f.querySelector('textarea[name="sql_query"],textarea#sqlquery');if(!b||b.disabled||!v||v.value!==x.sql||new URL(f.action,location.href).origin!==location.origin||f.querySelector('[name=db]')?.value!==x.db)throw Error('Formulario de escritura no acreditado');f.requestSubmit(b);},{sql,db:DB}),response]);
 need(!dialog&&r.ok(),'Respuesta DDL no acreditada');
 await p.waitForLoadState('domcontentloaded',{timeout:30000});
 const status=await p.evaluate(()=>({error:!!document.querySelector('.error:not(.hide),.error_msg'),ok:[...document.querySelectorAll('.success,.notice,.message')].some(e=>/conjunto de valores vacío|empty result set|successfully|éxito|se ejecutó/i.test(e.innerText))}));
 console.log(JSON.stringify({stage:'DDL_RESPONSE',step,http:r.status(),...status}));need(!status.error&&status.ok,'Respuesta DDL no concluyente: inspeccionar, no repetir');
}
async function execute(step,backupName,schemaName){
 const sql=statements();
 need([1,2].includes(step),'Paso invalido');
 const b=load(backupName,'backup'),s=load(schemaName,'esquema');
 need(b.database===DB&&b.status==='RESPALDO_FRESCO_CIFRADO_LOCAL_OK'&&b.tables===110&&b.production_writes===0&&Date.now()-Date.parse(b.observed_at)<30*60*1000&&Date.now()>=Date.parse(b.observed_at),'Respaldo fresco requerido');
 need(s.database===DB&&s.status==='ESQUEMA_DDL55_OK'&&s.production_writes===0,'Esquema base requerido');
 const old=s.tables.find(x=>x.table==='inventario_traspasos')?.ddl;need(sha(old)===oldHash,'Esquema base divergente');
 const run='ddl55-'+backupName.match(/\d+/)[0];
 const seq=step*2-1;
 if(step===2){const prev=JSON.parse(fs.readFileSync(path.join(ROOT,run+'-2.json'),'utf8'));need(prev.kind==='POSTCONDITION_OK'&&prev.step===1&&prev.backup===b.encrypted_sha256,'Falta postcondicion primer paso');}
 need(!fs.existsSync(path.join(ROOT,run+'-'+seq+'.json')),'Intento previo existe; no repetir');
 const ctx=await context(false);
 try{
 const p=await dashboardPage(ctx);
 need((await readQuery(p,'SELECT DATABASE() AS rutahd_base',['rutahd_base'])).rutahd_base===DB,'Base distinta');
 const ddl=await fullDDL(p,'inventario_traspasos');
 if(step===1)need(sha(ddl)===oldHash,'Precondicion ALTER divergente');else checkAlter(ddl,old);
 for(const t of Object.keys(oldRefs))need(sha(await fullDDL(p,t))===oldRefs[t],'Referencia divergente '+t);
 need(await inventory(p)===0,'Tabla externa ya existe');
 syncBackup(b);
 journal(run,seq,'INTENT',b,step);
 // Verificar base y estado nuevamente despues de acuse, antes de enviar.
 need((await readQuery(p,'SELECT DATABASE() AS rutahd_base',['rutahd_base'])).rutahd_base===DB,'Base distinta despues de acuse');
 const current=await fullDDL(p,'inventario_traspasos');
 if(step===1)need(sha(current)===oldHash,'Divergencia despues de acuse');else checkAlter(current,old);
 need(await inventory(p)===0,'Tabla externa ya existe despues de acuse');
 await sendDDL(p,sql[step-1],step);
 const post=await fullDDL(p,step===1?'inventario_traspasos':EXT);
 if(step===1)checkAlter(post,old);else checkCreate(post,sql[1]);
 journal(run,seq+1,'POSTCONDITION_OK',b,step,{post_sha256:sha(post)});
 console.log(JSON.stringify({status:'DDL55_STEP_OK',step,post_sha256:sha(post),run}));
 }finally{await ctx.close();}
}
(async()=>{
 const mode=process.argv[2];
 if(mode==='plan')console.log(JSON.stringify({status:'PLAN_EXACTO_OK',steps:statements().map(sha)}));
 else if(mode==='apply-one')throw Error('Escritor candidato bloqueado: falta prueba de postcondiciones, respaldo fresco y acuse durable real');
 else throw Error('Modo invalido');
})().catch(e=>{console.error('DDL55_DETENIDO '+String(e.message).replace(/https?:\/\/[^\s]+/g,'[URL omitida]').slice(0,220));process.exitCode=1;});
