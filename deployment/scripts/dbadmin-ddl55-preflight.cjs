'use strict';
const fs=require('node:fs'),path=require('node:path'),crypto=require('node:crypto');
const ROOT=__dirname, DB='if0_43460400_rutahyd2_es';
const HASH='7f8f72555616926d58766caf141d54a61af7466745d6b3c218c3d4a406e5f9a5';
const STEPS=['19738e428ff982f83be35b196eeb370fb44295fa737d7d03a52810f9eb4c7fff','b708db010ca560ed15cf87ef65d42cde09b8e02dbf9327eea82d17fdae18591b'];
const KEY='42a6f13d14c18b848a1648bfca08cf1d708abaea26037fd20624c0a9c8090a6b';
const sha=b=>crypto.createHash('sha256').update(b).digest('hex');
const need=(ok,msg)=>{if(!ok)throw Error(msg)};
function load(name){need(/^[a-z]+-\d+\.json$/.test(name),'Nombre evidencia invalido');return JSON.parse(fs.readFileSync(path.join(ROOT,name),'utf8'));}
function preflight(){
 const bytes=fs.readFileSync(path.join(ROOT,'55_traspasos_externos_ddl.sql'));
 need(sha(bytes)===HASH,'DDL divergente');
 const stmts=bytes.toString('utf8').replace(/^--.*$/gm,'').split(';').map(s=>s.trim()).filter(Boolean);
 need(stmts.length===2&&stmts.every((s,i)=>sha(s+';')===STEPS[i]),'Sentencias divergentes');
 const schema=load(process.argv[3]), backup=load(process.argv[4]),engines=load(process.argv[5]);
 need([schema,backup,engines].every(e=>e.database===DB&&e.production_writes===0),'Evidencia base/escrituras incorrecta');
 need(schema.status==='ESQUEMA_DDL55_OK'&&backup.status==='RESPALDO_FRESCO_CIFRADO_LOCAL_OK'&&engines.status==='MOTORES_DDL55_OK','Estado de evidencia incorrecto');
 const tables=['inventario_traspasos','inventario_operaciones','usuarios'];
 need(schema.tables.length===3&&engines.engines.length===3&&engines.external_table_present===false,'Alcance de tablas incorrecto');
 for(const t of tables){
  const r=schema.tables.find(x=>x.table===t),e=engines.engines.find(x=>x.table===t);
  need(r&&e&&e.engine==='InnoDB'&&sha(r.ddl)===r.sha256&&!/\.{3}|…/.test(r.ddl),'Estructura incompleta: '+t);
  need(/(?:^|\n)\s*\x60id\x60 bigint(?:\(\d+\))? unsigned NOT NULL\b/i.test(r.ddl)&&/PRIMARY KEY \(\x60id\x60\)/i.test(r.ddl)&&/\)\s*ENGINE=InnoDB\b/i.test(r.ddl),'Contrato PK/motor incorrecto: '+t);
 }
 const tr=schema.tables.find(x=>x.table===tables[0]).ddl;
 need(/\x60modalidad\x60 enum\('INMEDIATO','DESPACHO_RECEPCION'\) NOT NULL/i.test(tr)&&/\x60guia_despacho_id\x60 bigint(?:\(\d+\))? unsigned DEFAULT NULL/i.test(tr)&&!/\b(?:alcance_traslado|chk_hd_tr_ambito_externo)\b/i.test(tr),'Precondicion ALTER incorrecta');
 need(backup.tables===110&&backup.public_key_sha256===KEY&&/^[a-f0-9]{64}$/.test(backup.encrypted_sha256)&&/^RutaHD-pre-DDL55-[0-9TZ-]+\.cifrado\.json$/.test(backup.file),'Respaldo incorrecto');
 const file=path.join(process.env.OneDrive||'', 'Ruta H&D - Respaldos privados','01 - Base de datos',backup.file);
 need(process.env.OneDrive&&path.isAbsolute(file),'OneDrive no localizado');
 const enc=fs.readFileSync(file);need(enc.length===backup.encrypted_bytes&&sha(enc)===backup.encrypted_sha256,'Respaldo cifrado divergente');
 const env=JSON.parse(enc);need(env.format==='rutahd-sql-backup-v1'&&env.public_key_sha256===KEY&&env.original_sha256===backup.zip_sha256&&env.original_bytes===backup.zip_bytes,'Metadatos divergentes');
 const out={status:'PREFLIGHT_ESTRUCTURAL_DDL55_OK',database:DB,plan:HASH,steps:STEPS,backup:backup.encrypted_sha256,backup_at:backup.observed_at,schema_at:schema.observed_at,schema_hashes:schema.tables.map(x=>({table:x.table,sha256:x.sha256})),verified_at:new Date().toISOString(),window_confirmed:false,cloud_sync_recheck_required:true,writer_enabled:false,production_writes:0};
 const dest=path.join(ROOT,'preflight-'+Date.now()+'.json');
 fs.writeFileSync(dest,JSON.stringify(out,null,2),{flag:'wx'});
 console.log(JSON.stringify({...out,file:path.basename(dest)}));
}
try{if(process.argv[2]!=='prepare')throw Error('Escritura deshabilitada: solo prepare');preflight();}catch(e){console.error('PREFLIGHT_BLOQUEADO '+String(e.message).slice(0,160));process.exitCode=1;}
