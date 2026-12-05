<?php
declare(strict_types=1);
// Fixture de integración del delta externo; no importar datos reales.
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
// Laravel CLI puede renderizar una excepción sin exit != 0. La evidencia exige fallo explícito.
set_exception_handler(static function (\Throwable $e):void {
    fwrite(STDERR, 'FIXTURE_ERROR '.get_class($e).': '.$e->getMessage().PHP_EOL);
    exit(1);
});
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Brick\Math\BigDecimal;
use App\Services\LectorBaseValorizadaInventario;
function check(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
check(config('app.env')==='testing'&&DB::connection()->getDriverName()==='mysql'
 &&config('database.connections.mysql.host')==='127.0.0.1'
 &&DB::getDatabaseName()==='rutahyd_v109externo_ci'
 &&config('database.connections.mysql.username')==='rutahd_fixture'
 &&(int)config('database.connections.mysql.port')>=13306
 &&(int)config('database.connections.mysql.port')<=13999
 &&!config('database.connections.mysql.url'),'Solo fixture MariaDB aislado');
check(DB::selectOne('SELECT DATABASE() AS db')->db==='rutahyd_v109externo_ci','Base incorrecta');
check(DB::select('SHOW TABLES')===[],'Base no vacía');
$ddl=[
 'sucursales'=>'id BIGINT UNSIGNED PRIMARY KEY,activo TINYINT,codigo VARCHAR(30)',
 'roles'=>'id BIGINT UNSIGNED PRIMARY KEY,codigo VARCHAR(30)',
 'usuarios'=>'id BIGINT UNSIGNED PRIMARY KEY,rol_id BIGINT UNSIGNED,activo TINYINT',
 'tokens_acceso'=>'id BIGINT UNSIGNED PRIMARY KEY,usuario_id BIGINT UNSIGNED,expira_en DATETIME,hash_token CHAR(64)',
 'sesiones_sucursales'=>'token_acceso_id BIGINT UNSIGNED PRIMARY KEY,sucursal_id BIGINT UNSIGNED',
 'usuarios_sucursales'=>'usuario_id BIGINT UNSIGNED,sucursal_id BIGINT UNSIGNED,activo TINYINT,PRIMARY KEY(usuario_id,sucursal_id)',
 'permisos'=>'id BIGINT UNSIGNED PRIMARY KEY,codigo VARCHAR(100)',
 'roles_permisos'=>'rol_id BIGINT UNSIGNED,permiso_id BIGINT UNSIGNED,PRIMARY KEY(rol_id,permiso_id)',
 'bodegas'=>'id BIGINT UNSIGNED PRIMARY KEY,nombre VARCHAR(130),activo TINYINT',
 'inventario_bodegas_sucursales'=>'bodega_id BIGINT UNSIGNED PRIMARY KEY,sucursal_id BIGINT UNSIGNED',
 'estados'=>'id BIGINT UNSIGNED PRIMARY KEY,codigo VARCHAR(60),nombre VARCHAR(100),activo TINYINT',
 'modulos'=>'id BIGINT UNSIGNED PRIMARY KEY,codigo VARCHAR(60),activo TINYINT',
 'modulos_estados'=>'id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,modulo_id BIGINT UNSIGNED,estado_id BIGINT UNSIGNED,activo TINYINT',
 'inventario_grupos_motivos'=>'id BIGINT UNSIGNED PRIMARY KEY,codigo INT,nombre VARCHAR(160),activo TINYINT',
 'inventario_tipos_movimiento'=>'id BIGINT UNSIGNED PRIMARY KEY,codigo VARCHAR(40),nombre VARCHAR(160),naturaleza VARCHAR(40),activo TINYINT',
 'inventario_motivos'=>'id BIGINT UNSIGNED PRIMARY KEY,codigo INT,grupo_id BIGINT UNSIGNED,tipo_movimiento_id BIGINT UNSIGNED,nombre VARCHAR(160),regla VARCHAR(40),politica_cpp VARCHAR(20),activo TINYINT,ajuste_rapido TINYINT,requiere_referencia TINYINT,requiere_aprobacion TINYINT,requiere_respaldo TINYINT,revision_tributaria TINYINT,evaluar_aviso_sii TINYINT,indicador_traslado_sii TINYINT',
 'productos'=>'id BIGINT UNSIGNED PRIMARY KEY,sku VARCHAR(80),nombre VARCHAR(190),activo TINYINT,costo_neto DECIMAL(15,4) NOT NULL,costo_promedio_ponderado DECIMAL(28,8) NOT NULL',
 'presentaciones_productos'=>'id BIGINT UNSIGNED PRIMARY KEY,producto_id BIGINT UNSIGNED',
 'saldos_inventario'=>'bodega_id BIGINT UNSIGNED,presentacion_id BIGINT UNSIGNED,cantidad DECIMAL(15,3),PRIMARY KEY(bodega_id,presentacion_id)',
 'stock'=>'id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,producto_id BIGINT UNSIGNED,bodega_id BIGINT UNSIGNED,disponible DECIMAL(28,8) NOT NULL DEFAULT 0,transito DECIMAL(28,8) NOT NULL DEFAULT 0,comprometido DECIMAL(28,8) NOT NULL DEFAULT 0,cantidad_fisica DECIMAL(28,8) NOT NULL DEFAULT 0,UNIQUE KEY uq_stock(producto_id,bodega_id)',
 'inventario_traspasos'=>"id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,numero_interno VARCHAR(60) UNIQUE,bodega_origen_id BIGINT UNSIGNED NOT NULL,bodega_destino_id BIGINT UNSIGNED NOT NULL,sucursal_origen_id BIGINT UNSIGNED,sucursal_destino_id BIGINT UNSIGNED,modalidad ENUM('INMEDIATO','DESPACHO_RECEPCION') NOT NULL,estado ENUM('BORRADOR','DESPACHADO','PARCIAL','RECIBIDO','DIFERENCIAS','ANULADO','CERRADO') DEFAULT 'BORRADOR',guia_despacho_id BIGINT UNSIGNED,creado_por BIGINT UNSIGNED NOT NULL,creado_en DATETIME DEFAULT CURRENT_TIMESTAMP",
 'inventario_traspasos_detalle'=>'id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,traspaso_id BIGINT UNSIGNED,producto_id BIGINT UNSIGNED,cantidad_solicitada DECIMAL(28,8) NOT NULL,cantidad_despachada DECIMAL(28,8) NOT NULL DEFAULT 0,cantidad_recibida DECIMAL(28,8) NOT NULL DEFAULT 0,cantidad_regularizada DECIMAL(28,8) NOT NULL DEFAULT 0,costo_cpp_snapshot DECIMAL(28,8),UNIQUE KEY uq_detalle(traspaso_id,producto_id)',
 'inventario_operaciones'=>"id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,sucursal_id BIGINT UNSIGNED,numero_interno VARCHAR(60) UNIQUE,clase VARCHAR(30),motivo_id BIGINT UNSIGNED,estado_id BIGINT UNSIGNED,motivo_codigo_snapshot INT,motivo_nombre_snapshot VARCHAR(160),regla_snapshot VARCHAR(40),politica_cpp_snapshot VARCHAR(20),justificacion TEXT,referencia_tipo_documento_id BIGINT UNSIGNED,referencia_folio VARCHAR(60),referencia_kardex_id BIGINT UNSIGNED,indicador_traslado_sii TINYINT,guia_despacho_id BIGINT UNSIGNED,revision_tributaria ENUM('NO_APLICA','PENDIENTE','REVISADA'),evaluacion_aviso_sii ENUM('NO_APLICA','PENDIENTE','REVISADA'),token_creacion CHAR(36) UNIQUE,token_confirmacion CHAR(36) UNIQUE,version INT UNSIGNED NOT NULL DEFAULT 1,creado_por BIGINT UNSIGNED,aprobado_por BIGINT UNSIGNED,confirmado_por BIGINT UNSIGNED,anulado_por BIGINT UNSIGNED,motivo_anulacion VARCHAR(1000),creado_en DATETIME DEFAULT CURRENT_TIMESTAMP,aprobado_en DATETIME,confirmado_en DATETIME,anulado_en DATETIME",
 'inventario_traspasos_operaciones'=>"traspaso_id BIGINT UNSIGNED,operacion_id BIGINT UNSIGNED,etapa ENUM('DESPACHO','RECEPCION','INMEDIATO','REGULARIZACION','REVERSA'),PRIMARY KEY(traspaso_id,operacion_id)",
 'inventario_operaciones_detalle'=>'id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,operacion_id BIGINT UNSIGNED,numero_linea INT,producto_id BIGINT UNSIGNED,bodega_id BIGINT UNSIGNED,cantidad DECIMAL(28,8),delta_disponible DECIMAL(28,8),delta_transito DECIMAL(28,8),delta_comprometido DECIMAL(28,8),delta_fisico DECIMAL(28,8),costo_unitario_snapshot DECIMAL(28,8),kardex_id BIGINT UNSIGNED,kardex_referencia_id BIGINT UNSIGNED',
 'inventario_operaciones_historial'=>'id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,operacion_id BIGINT UNSIGNED,estado_anterior_id BIGINT UNSIGNED,estado_nuevo_id BIGINT UNSIGNED,usuario_id BIGINT UNSIGNED,accion VARCHAR(40),observaciones TEXT',
 'registros_auditoria'=>'id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,usuario_id BIGINT UNSIGNED,accion VARCHAR(80),tipo_entidad VARCHAR(80),entidad_id BIGINT UNSIGNED,valores_anteriores LONGTEXT,valores_nuevos LONGTEXT',
 'kardex'=>'id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,sucursal_id BIGINT UNSIGNED,producto_id BIGINT UNSIGNED,bodega_id BIGINT UNSIGNED,tipo_documento_id BIGINT UNSIGNED,folio_documento VARCHAR(60),tipo_movimiento TINYINT,cantidad_anterior DECIMAL(28,8),cantidad_documento DECIMAL(28,8),cantidad_actual DECIMAL(28,8),transito_anterior DECIMAL(28,8),transito_actual DECIMAL(28,8),comprometido_anterior DECIMAL(28,8),comprometido_actual DECIMAL(28,8),fisico_anterior DECIMAL(28,8),fisico_actual DECIMAL(28,8),costo_unitario_neto DECIMAL(28,8),ultimo_costo_anterior DECIMAL(15,4),ultimo_costo_actual DECIMAL(15,4),cpp_anterior DECIMAL(28,8),cpp_actual DECIMAL(28,8),origen_tipo VARCHAR(50),origen_detalle_id BIGINT UNSIGNED,operacion_codigo VARCHAR(32),token_idempotencia CHAR(36) UNIQUE,registrado_por BIGINT UNSIGNED,observaciones TEXT,movimiento_reversado_id BIGINT UNSIGNED,UNIQUE KEY uq_origen(origen_tipo,origen_detalle_id,operacion_codigo)',
];
foreach($ddl as $name=>$definition)DB::statement("CREATE TABLE $name ($definition) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
$sql=file_get_contents(dirname(__DIR__).'/database/espanol/55_traspasos_externos_ddl.sql');
foreach(explode(';',preg_replace('/^--.*$/m','',$sql)) as $s)if(trim($s)!=='')DB::statement(trim($s));
echo "DDL55_FIXTURE_OK\n";
foreach([1,2,3] as $sid)DB::table('sucursales')->insert(['id'=>$sid,'codigo'=>'CI'.$sid,'activo'=>1]);
DB::table('roles')->insert(['id'=>1,'codigo'=>'operador']);
foreach(['ver','gestionar','aprobar','confirmar','anular'] as $i=>$action){
 DB::table('permisos')->insert(['id'=>$i+1,'codigo'=>'inventario.operaciones.'.$action]);
 DB::table('roles_permisos')->insert(['rol_id'=>1,'permiso_id'=>$i+1]);
}
config(['rutahd.jwt_secret'=>str_repeat('fixture-externo-',4),'rutahd.jwt_issuer'=>'ci-ext','rutahd.jwt_audience'=>'ci-ext']);
$tokens=[];
foreach([1=>1,2=>1,3=>2,4=>2,5=>3] as $uid=>$sid){
 DB::table('usuarios')->insert(['id'=>$uid,'rol_id'=>1,'activo'=>1]);
 $jti=hash('sha256','fixture-ext-'.$uid);
 DB::table('tokens_acceso')->insert(['id'=>$uid,'usuario_id'=>$uid,'expira_en'=>now()->addHour(),'hash_token'=>hash('sha256',$jti)]);
 DB::table('usuarios_sucursales')->insert(['usuario_id'=>$uid,'sucursal_id'=>$sid,'activo'=>1]);
 DB::table('sesiones_sucursales')->insert(['token_acceso_id'=>$uid,'sucursal_id'=>$sid]);
 $tokens[$uid]=\Firebase\JWT\JWT::encode(['iss'=>config('rutahd.jwt_issuer'),'aud'=>config('rutahd.jwt_audience'),'sub'=>(string)$uid,'jti'=>$jti,'iat'=>time()-2,'nbf'=>time()-2,'exp'=>time()+600],config('rutahd.jwt_secret'),'HS256');
}
foreach([1=>1,2=>2,3=>1] as $bid=>$sid){
 DB::table('bodegas')->insert(['id'=>$bid,'nombre'=>'Bodega CI '.$bid,'activo'=>1]);
 DB::table('inventario_bodegas_sucursales')->insert(['bodega_id'=>$bid,'sucursal_id'=>$sid]);
}
DB::table('modulos')->insert(['id'=>8,'codigo'=>'INVENTARIO_OPERACION','activo'=>1]);
foreach(['INV_BORRADOR','INV_PEND_APROBACION','INV_APROBADA','INV_CONFIRMADA','INV_ANULADA','INV_REVERSADA'] as $i=>$code){
 DB::table('estados')->insert(['id'=>$i+8,'codigo'=>$code,'nombre'=>$code,'activo'=>1]);
 DB::table('modulos_estados')->insert(['modulo_id'=>8,'estado_id'=>$i+8,'activo'=>1]);
}
DB::table('inventario_grupos_motivos')->insert(['id'=>7,'codigo'=>700,'nombre'=>'Especiales CI','activo'=>1]);
DB::table('inventario_tipos_movimiento')->insert(['id'=>5,'codigo'=>'TRASLADO','nombre'=>'Traslado','naturaleza'=>'TRASLADO','activo'=>1]);
DB::table('inventario_motivos')->insert(['id'=>709,'codigo'=>709,'grupo_id'=>7,'tipo_movimiento_id'=>5,'nombre'=>'Traspaso CI','regla'=>'TRASPASO_INTERNO','politica_cpp'=>'CONSERVAR','activo'=>1,'ajuste_rapido'=>0,'requiere_referencia'=>0,'requiere_aprobacion'=>1,'requiere_respaldo'=>0,'revision_tributaria'=>0,'evaluar_aviso_sii'=>0,'indicador_traslado_sii'=>5]);
DB::table('productos')->insert(['id'=>1,'sku'=>'CI-SKU','nombre'=>'Producto sintético','activo'=>1,'costo_neto'=>'400','costo_promedio_ponderado'=>'400']);
DB::table('stock')->insert(['producto_id'=>1,'bodega_id'=>1,'disponible'=>'10','cantidad_fisica'=>'10']);
config(['compras_multisucursal.habilitado'=>true,'traspasos.escrituras'=>true,'traspasos.pares_recinto_verificados'=>[['sucursal'=>1,'origen'=>1,'destino'=>3]],'traspasos_intersucursal.habilitado'=>false]);
function http(string $method,string $uri,int $uid,int $status,array $payload=[]):mixed{
 global $app,$tokens;
 $headers=['HTTP_ACCEPT'=>'application/json','CONTENT_TYPE'=>'application/json'];
 if($uid)$headers['HTTP_AUTHORIZATION']='Bearer '.$tokens[$uid];
 $req=Request::create('/api/v1/inventario/traspasos'.$uri,$method,[],[],[],$headers,json_encode($payload,JSON_THROW_ON_ERROR));
 $kernel=$app->make(\Illuminate\Contracts\Http\Kernel::class);
 $res=$kernel->handle($req);$kernel->terminate($req,$res);
 check($res->getStatusCode()===$status,"HTTP $method $uri uid=$uid esperado=$status recibido=".$res->getStatusCode().' '.substr((string)$res->getContent(),0,400));
 if(str_contains((string)$res->headers->get('Content-Type'),'application/pdf'))return $res->getContent();
 return json_decode($res->getContent(),true,512,JSON_THROW_ON_ERROR);
}
function eq(mixed $a,string $b,string $msg):void{check(BigDecimal::of((string)$a)->isEqualTo($b),$msg);}
function base():array{return DB::transaction(fn()=>(new LectorBaseValorizadaInventario())->leerGlobal(1)['base']);}
function unchanged(int $moves,int $trs):void{check(DB::table('kardex')->count()===$moves&&DB::table('inventario_traspasos')->count()===$trs,'Escritura no permitida');}
$pair=['sucursal_origen'=>1,'sucursal_destino'=>2,'origen'=>1,'destino'=>2,'rut_emisor'=>'12345678-5','direccion_origen'=>'Recinto A fixture','direccion_destino'=>'Recinto B fixture','comuna_origen'=>'A','comuna_destino'=>'B'];
$today=(new DateTimeImmutable('now',new DateTimeZone('America/Santiago')))->format('Y-m-d');
$doc=['tipo_dte'=>52,'indicador_traslado'=>5,'rut_emisor'=>'12345678-5','rut_receptor'=>'12345678-5','folio'=>'1001','fecha_emision'=>$today,'salida'=>$today.'T00:01','llegada'=>$today.'T23:59','rut_transportista'=>'11111111-1','rut_conductor'=>'22222222-2','nombre_conductor'=>'Conductor CI','patente'=>'ABCD12','detalle'=>[['producto_id'=>1,'cantidad'=>'4']],'documento_pdf_base64'=>base64_encode("%PDF-1.4\nGuia fixture"),'consulta_pdf_base64'=>base64_encode("%PDF-1.4\nConsulta fixture")];
foreach(['direccion_origen','direccion_destino','comuna_origen','comuna_destino'] as $k)$doc[$k]=$pair[$k];
$payload=['bodega_origen_id'=>1,'bodega_destino_id'=>2,'modalidad'=>'DESPACHO_RECEPCION','alcance_traslado'=>'EXTERNO','items'=>[['producto_id'=>1,'cantidad'=>'4']],'justificacion'=>'Transporte externo fixture','token_creacion'=>(string)Str::uuid(),'documento_externo'=>$doc];
http('GET','',0,401);
http('POST','',1,409,$payload);unchanged(0,0);
config(['traspasos_externos.habilitado'=>true,'traspasos_externos.pares_verificados'=>[$pair]]);
check(count(http('GET','/bodegas',1,200)['destinos_externos'])===1,'Par externo');
check(http('GET','/bodegas',5,200)['destinos_externos']===[],'Tercero excluido');
http('POST','',1,409,array_replace($payload,['modalidad'=>'INMEDIATO']));
$internal=$payload;unset($internal['alcance_traslado'],$internal['documento_externo']);http('POST','',1,409,$internal);
$missing=$payload;unset($missing['documento_externo']);http('POST','',1,422,$missing);
$wrong=$payload;$wrong['documento_externo']['detalle'][0]['cantidad']='3';http('POST','',1,422,$wrong);
http('POST','',5,409,$payload);unchanged(0,0);
$x=http('POST','',1,201,$payload);$tid=(int)$x['id'];$op=(int)$x['operacion_id'];
check(http('POST','',1,200,$payload)['repetida']===true,'Idempotencia creación');
$wrong=$payload;$wrong['documento_externo']['folio']='1002';http('POST','',1,409,$wrong);
$duplicate=$payload;$duplicate['token_creacion']=(string)Str::uuid();http('POST','',1,409,$duplicate);unchanged(0,1);
$detail=http('GET','/'.$tid,1,200);$ext=$detail['documentacion_externa'];check($ext['folio']==='1001'&&!$ext['revisado'],'Documento asociado');
check(http('GET','/'.$tid.'/documentacion/documento',2,200)===base64_decode($doc['documento_pdf_base64']),'Guía idéntica');
check(http('GET','/'.$tid.'/documentacion/consulta',2,200)===base64_decode($doc['consulta_pdf_base64']),'Consulta idéntica');
http('GET','/'.$tid.'/documentacion/documento',3,404);http('GET','/'.$tid.'/documentacion/documento',5,404);
$ap=['version'=>1,'motivo'=>'Revisión fixture','documento_externo_revisado'=>true,'contrato_documental_sha256'=>$ext['contrato_sha256']];
http('POST','/'.$tid.'/aprobar',1,409,$ap);
http('POST','/'.$tid.'/aprobar',2,409,['version'=>1,'motivo'=>'Sin evidencia']);
http('POST','/'.$tid.'/aprobar',2,409,array_replace($ap,['contrato_documental_sha256'=>str_repeat('0',64)]));
http('POST','/'.$tid.'/aprobar',2,200,$ap);
// El fixture alcanzó throttle:20,1 al concentrar rechazos y aprobaciones.
// Avanzar solo el reloj de prueba entre etapas; no alterar middleware ni límites.
\Illuminate\Support\Carbon::setTestNow(now()->addSeconds(61));
$conf=['version'=>2,'token_confirmacion'=>(string)Str::uuid()];
$tbl='inventario_traspasos_documentos_externos';$original=DB::table($tbl)->where('traspaso_id',$tid)->first();
DB::table($tbl)->where('traspaso_id',$tid)->update(['documento_pdf'=>"%PDF-1.4\nAlterado"]);
http('POST','/'.$tid.'/despachar',2,409,$conf);unchanged(0,1);
DB::table($tbl)->where('traspaso_id',$tid)->update(['documento_pdf'=>$original->documento_pdf]);
http('POST','/'.$tid.'/despachar',2,200,$conf);
http('POST','/'.$tid.'/despachar',2,200,$conf);
unchanged(2,1);eq(base()['stock_valorizado'],'10','Base global');eq(base()['transito_interno'],'4','Tránsito valorizado');
check(http('GET','/'.$tid,3,200)['documentacion_externa']['revisado']===true,'Destino después de despacho');http('GET','/'.$tid,5,404);
echo "EXTERNO_DESPACHO_HTTP_OK\n";
\Illuminate\Support\Carbon::setTestNow(now()->addSeconds(61));
foreach([['2','PARCIAL'],['2','RECIBIDO']] as [$qty,$final]){
 $receipt=['items'=>[['producto_id'=>1,'cantidad'=>$qty]],'justificacion'=>'Recepción parcial fixture','token_creacion'=>(string)Str::uuid()];
 $rid=(int)http('POST','/'.$tid.'/recepciones',3,201,$receipt)['operacion_id'];
 http('POST','/'.$tid.'/recepciones/'.$rid.'/aprobar',3,409,$ap);
 http('POST','/'.$tid.'/recepciones/'.$rid.'/aprobar',4,200,$ap);
 $rc=['version'=>2,'token_confirmacion'=>(string)Str::uuid()];
 check(http('POST','/'.$tid.'/recepciones/'.$rid.'/confirmar',4,200,$rc)['estado_traspaso']===$final,'Estado recepción');
 http('POST','/'.$tid.'/recepciones/'.$rid.'/confirmar',4,200,$rc);
 eq(base()['stock_valorizado'],'10','Base global después de recepción');
}
unchanged(4,1);eq(DB::table('stock')->where('bodega_id',2)->value('disponible'),'4','Stock destino');
eq(DB::table('productos')->where('id',1)->value('costo_promedio_ponderado'),'400','CPP conservado');
eq(DB::table('productos')->where('id',1)->value('costo_neto'),'400','Último costo conservado');
config(['traspasos_externos.habilitado'=>false]);
check(http('GET','/'.$tid,3,200)['documentacion_externa']['revisado']===true,'Histórico no depende de guarda');
echo "EXTERNO_RECEPCION_PARCIAL_IDEMPOTENTE_OK\n";
$local=array_replace($internal,['bodega_destino_id'=>3,'modalidad'=>'INMEDIATO','items'=>[['producto_id'=>1,'cantidad'=>'1']],'token_creacion'=>(string)Str::uuid()]);
$lid=(int)http('POST','',1,201,$local)['id'];
http('POST','/'.$lid.'/aprobar',2,200,['version'=>1,'motivo'=>'Interno fixture']);
http('POST','/'.$lid.'/confirmar',2,200,['version'=>2,'token_confirmacion'=>(string)Str::uuid()]);
check(http('GET','/'.$lid,1,200)['documentacion_externa']===null,'Compatibilidad interna');
eq(base()['stock_valorizado'],'10','Base conservada local');
echo "EXTERNO_COMPATIBILIDAD_INTERNA_OK\n";
echo "TRASPASO_EXTERNO_INTEGRACION_OK\n";
