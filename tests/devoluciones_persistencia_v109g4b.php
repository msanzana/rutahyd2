<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
$app=require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Brick\Math\BigDecimal;
function check(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
$mysql=DB::connection()->getDriverName()==='mysql';
check(config('app.env')==='testing'&&($mysql?DB::getDatabaseName()==='rutahyd_v109g4b_ci':DB::getDatabaseName()===':memory:'),'Solo CI aislado');
if($mysql)check(DB::selectOne('SELECT DATABASE() AS db')->db==='rutahyd_v109g4b_ci','Base CI incorrecta');
foreach([
 'CREATE TABLE sucursales(id INTEGER PRIMARY KEY,activo INTEGER,codigo TEXT)',
 'CREATE TABLE roles(id INTEGER PRIMARY KEY,codigo TEXT)',
 'CREATE TABLE usuarios(id INTEGER PRIMARY KEY,rol_id INTEGER,activo INTEGER)',
 'CREATE TABLE tokens_acceso(id INTEGER PRIMARY KEY,usuario_id INTEGER,expira_en TEXT)',
 'CREATE TABLE sesiones_sucursales(token_acceso_id INTEGER PRIMARY KEY,sucursal_id INTEGER)',
 'CREATE TABLE usuarios_sucursales(usuario_id INTEGER,sucursal_id INTEGER,activo INTEGER)',
 'CREATE TABLE inventario_bodegas_sucursales(bodega_id INTEGER PRIMARY KEY,sucursal_id INTEGER)',
 'CREATE TABLE productos(id INTEGER PRIMARY KEY,sku TEXT,nombre TEXT,activo INTEGER,costo_neto TEXT,costo_promedio_ponderado TEXT)',
 'CREATE TABLE bodegas(id INTEGER PRIMARY KEY,nombre TEXT,activo INTEGER)',
 'CREATE TABLE stock(id INTEGER PRIMARY KEY,producto_id INTEGER,bodega_id INTEGER,disponible TEXT,transito TEXT,comprometido TEXT,cantidad_fisica TEXT,UNIQUE(producto_id,bodega_id))',
 'CREATE TABLE saldos_inventario(id INTEGER PRIMARY KEY,presentacion_id INTEGER,cantidad NUMERIC)',
 'CREATE TABLE presentaciones_productos(id INTEGER PRIMARY KEY,producto_id INTEGER,unidades_por_envase DECIMAL(15,3))',
 'CREATE TABLE inventario_traspasos_detalle(id INTEGER PRIMARY KEY,producto_id INTEGER,cantidad_despachada NUMERIC,cantidad_recibida NUMERIC,cantidad_regularizada NUMERIC)',
 'CREATE TABLE kardex(id INTEGER PRIMARY KEY,sucursal_id INTEGER,producto_id INTEGER,bodega_id INTEGER,tipo_documento_id INTEGER,folio_documento TEXT,tipo_movimiento INTEGER,cantidad_anterior TEXT,cantidad_documento TEXT,cantidad_actual TEXT,transito_anterior TEXT,transito_actual TEXT,comprometido_anterior TEXT,comprometido_actual TEXT,fisico_anterior TEXT,fisico_actual TEXT,costo_unitario_neto TEXT,ultimo_costo_anterior TEXT,ultimo_costo_actual TEXT,cpp_anterior TEXT,cpp_actual TEXT,origen_tipo TEXT,origen_detalle_id INTEGER,operacion_codigo TEXT,token_idempotencia TEXT UNIQUE,movimiento_reversado_id INTEGER,registrado_por INTEGER,observaciones TEXT,fecha_movimiento TEXT DEFAULT CURRENT_TIMESTAMP)',
 'CREATE TABLE modulos(id INTEGER PRIMARY KEY,codigo TEXT,activo INTEGER)',
 'CREATE TABLE estados(id INTEGER PRIMARY KEY,codigo TEXT,nombre TEXT,activo INTEGER)',
 'CREATE TABLE modulos_estados(modulo_id INTEGER,estado_id INTEGER,activo INTEGER)',
 'CREATE TABLE inventario_grupos_motivos(id INTEGER PRIMARY KEY,codigo INTEGER,nombre TEXT,activo INTEGER)',
 'CREATE TABLE inventario_tipos_movimiento(id INTEGER PRIMARY KEY,codigo TEXT,nombre TEXT,naturaleza TEXT,activo INTEGER)',
 'CREATE TABLE inventario_motivos(id INTEGER PRIMARY KEY,codigo INTEGER,grupo_id INTEGER,tipo_movimiento_id INTEGER,nombre TEXT,regla TEXT,politica_cpp TEXT,activo INTEGER,ajuste_rapido INTEGER,requiere_referencia INTEGER,requiere_aprobacion INTEGER,requiere_respaldo INTEGER,revision_tributaria INTEGER,evaluar_aviso_sii INTEGER,indicador_traslado_sii INTEGER)',
 'CREATE TABLE inventario_indicadores_traslado_sii(codigo INTEGER PRIMARY KEY,nombre TEXT)',
 'CREATE TABLE inventario_referencias_sii(codigo INTEGER PRIMARY KEY,nombre TEXT)',
 'CREATE TABLE inventario_operaciones(id INTEGER PRIMARY KEY,sucursal_id INTEGER,numero_interno TEXT UNIQUE,clase TEXT,motivo_id INTEGER,estado_id INTEGER,motivo_codigo_snapshot INTEGER,motivo_nombre_snapshot TEXT,regla_snapshot TEXT,politica_cpp_snapshot TEXT,justificacion TEXT,referencia_tipo_documento_id INTEGER,referencia_folio TEXT,referencia_kardex_id INTEGER,revision_tributaria TEXT,evaluacion_aviso_sii TEXT,token_creacion TEXT UNIQUE,token_confirmacion TEXT UNIQUE,version INTEGER DEFAULT 1,creado_por INTEGER,aprobado_por INTEGER,confirmado_por INTEGER,anulado_por INTEGER,motivo_anulacion TEXT,creado_en TEXT DEFAULT CURRENT_TIMESTAMP,aprobado_en TEXT,confirmado_en TEXT,anulado_en TEXT)',
 'CREATE TABLE inventario_operaciones_detalle(id INTEGER PRIMARY KEY,operacion_id INTEGER,numero_linea INTEGER,producto_id INTEGER,bodega_id INTEGER,cantidad TEXT,delta_disponible TEXT,delta_fisico TEXT,delta_transito TEXT DEFAULT "0",delta_comprometido TEXT DEFAULT "0",kardex_referencia_id INTEGER,kardex_id INTEGER,costo_unitario_snapshot TEXT)',
 'CREATE TABLE inventario_operaciones_adjuntos(id INTEGER PRIMARY KEY,operacion_id INTEGER NOT NULL,nombre VARCHAR(190) NOT NULL,mime VARCHAR(100) NOT NULL,contenido MEDIUMBLOB NOT NULL,sha256 CHAR(64) NOT NULL,creado_por INTEGER NOT NULL,creado_en TEXT DEFAULT CURRENT_TIMESTAMP)',
 'CREATE TABLE inventario_operaciones_historial(id INTEGER PRIMARY KEY,operacion_id INTEGER,estado_anterior_id INTEGER,estado_nuevo_id INTEGER,usuario_id INTEGER,accion TEXT,observaciones TEXT)',
 'CREATE TABLE registros_auditoria(id INTEGER PRIMARY KEY,usuario_id INTEGER,accion TEXT,tipo_entidad TEXT,entidad_id INTEGER,valores_anteriores TEXT,valores_nuevos TEXT)'
] as $sql){
 if($mysql){
   $sql=str_replace('INTEGER PRIMARY KEY','BIGINT PRIMARY KEY AUTO_INCREMENT',$sql);
   $sql=preg_replace('/\\b(fecha_movimiento|creado_en) TEXT DEFAULT CURRENT_TIMESTAMP\\b/','$1 DATETIME DEFAULT CURRENT_TIMESTAMP',$sql);
   $sql=preg_replace('/\\b(expira_en|aprobado_en|confirmado_en|anulado_en) TEXT\\b/','$1 DATETIME NULL',$sql);
   $sql=preg_replace('/\\b(disponible|transito|comprometido|cantidad_fisica|cantidad|delta_disponible|delta_fisico|delta_transito|delta_comprometido|cantidad_anterior|cantidad_documento|cantidad_actual|transito_anterior|transito_actual|comprometido_anterior|comprometido_actual|fisico_anterior|fisico_actual|costo_unitario_neto|costo_neto|costo_promedio_ponderado|ultimo_costo_anterior|ultimo_costo_actual|cpp_anterior|cpp_actual|costo_unitario_snapshot) TEXT\\b/','$1 DECIMAL(28,8)',$sql);
   $sql=str_replace('NUMERIC','DECIMAL(28,8)',$sql);
   $sql=preg_replace('/\\b(numero_interno|token_creacion|token_confirmacion|token_idempotencia) TEXT UNIQUE\\b/','$1 VARCHAR(100) UNIQUE',$sql);
 }
 DB::statement($sql);
}
DB::table('sucursales')->insert(['id'=>1,'activo'=>1,'codigo'=>'S01']);
DB::table('roles')->insert(['id'=>1,'codigo'=>'operador']);
foreach([1,2] as $u){DB::table('usuarios')->insert(['id'=>$u,'rol_id'=>1,'activo'=>1]);DB::table('tokens_acceso')->insert(['id'=>$u,'usuario_id'=>$u,'expira_en'=>now()->addHour()]);DB::table('sesiones_sucursales')->insert(['token_acceso_id'=>$u,'sucursal_id'=>1]);DB::table('usuarios_sucursales')->insert(['usuario_id'=>$u,'sucursal_id'=>1,'activo'=>1]);DB::table('inventario_bodegas_sucursales')->insert(['bodega_id'=>$u,'sucursal_id'=>1]);}
DB::table('modulos')->insert(['id'=>1,'codigo'=>'INVENTARIO_OPERACION','activo'=>1]);
foreach(['INV_BORRADOR','INV_PEND_APROBACION','INV_APROBADA','INV_CONFIRMADA','INV_ANULADA','INV_REVERSADA'] as $i=>$code){DB::table('estados')->insert(['id'=>$i+1,'codigo'=>$code,'nombre'=>$code,'activo'=>1]);DB::table('modulos_estados')->insert(['modulo_id'=>1,'estado_id'=>$i+1,'activo'=>1]);}
DB::table('inventario_grupos_motivos')->insert(['id'=>1,'codigo'=>200,'nombre'=>'Errores','activo'=>1]);
DB::table('inventario_tipos_movimiento')->insert(['id'=>1,'codigo'=>'MIXTO','nombre'=>'Mixto','naturaleza'=>'MIXTO','activo'=>1]);
foreach([[201,'CORREGIR_DESPACHO_SKU','HISTORICO'],[203,'CORREGIR_DESPACHO_BODEGA','CONSERVAR'],[207,'DESPACHO_NO_REALIZADO','HISTORICO']] as [$code,$rule,$cpp])DB::table('inventario_motivos')->insert(['id'=>$code,'codigo'=>$code,'grupo_id'=>1,'tipo_movimiento_id'=>1,'nombre'=>$rule,'regla'=>$rule,'politica_cpp'=>$cpp,'activo'=>1,'ajuste_rapido'=>1,'requiere_referencia'=>1,'requiere_aprobacion'=>1,'requiere_respaldo'=>0]);
foreach([1,2] as $id)DB::table('bodegas')->insert(['id'=>$id,'nombre'=>'Bodega '.$id,'activo'=>1]);
foreach([1,2,3,4,5] as $id){DB::table('productos')->insert(['id'=>$id,'sku'=>'CI-'.$id,'nombre'=>'Producto CI '.$id,'activo'=>1,'costo_neto'=>'500.0000','costo_promedio_ponderado'=>'500']);foreach([1,2] as $b)DB::table('stock')->insert(['producto_id'=>$id,'bodega_id'=>$b,'disponible'=>'5','transito'=>'1','comprometido'=>'2','cantidad_fisica'=>'8']);}
DB::table('stock')->where('producto_id',5)->where('bodega_id',2)->update(['disponible'=>'0','cantidad_fisica'=>'3']);
foreach([1,3,4,5] as $id)DB::table('kardex')->insert(['id'=>$id,'sucursal_id'=>1,'producto_id'=>$id,'bodega_id'=>1,'tipo_documento_id'=>1,'folio_documento'=>(string)$id,'tipo_movimiento'=>2,'cantidad_anterior'=>'6','cantidad_documento'=>'1','cantidad_actual'=>'5','transito_anterior'=>'1','transito_actual'=>'1','comprometido_anterior'=>'2','comprometido_actual'=>'2','fisico_anterior'=>'9','fisico_actual'=>'8','costo_unitario_neto'=>'500','ultimo_costo_anterior'=>'500','ultimo_costo_actual'=>'500','cpp_anterior'=>'500','cpp_actual'=>'500','origen_tipo'=>'VENTA','origen_detalle_id'=>$id,'operacion_codigo'=>'DESPACHO','token_idempotencia'=>(string)Str::uuid()]);
$c=$app->make(\App\Http\Controllers\InventarioOperacionesControlador::class);
function req(array $data=[],int $user=1): Request {$r=Request::create('/','POST',$data);$r->setUserResolver(fn()=> (object)['id'=>$user]);$r->attributes->set('id_token_acceso',$user);return $r;}
function val($response):array{return $response->getData(true);}
function balance(int $p,int $b,string $a,string $f):void{$s=DB::table('stock')->where('producto_id',$p)->where('bodega_id',$b)->first();check(BigDecimal::of($s->disponible)->isEqualTo($a)&&BigDecimal::of($s->cantidad_fisica)->isEqualTo($f)&&BigDecimal::of($s->transito)->isEqualTo(1)&&BigDecimal::of($s->comprometido)->isEqualTo(2),'saldo '.$p.':'.$b);}
function blocked(callable $f):void{try{$f();}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){check($e->getStatusCode()===409,'rechazo esperado');return;}throw new RuntimeException('No bloqueado');}

DB::table('inventario_grupos_motivos')->insert(['id'=>2,'codigo'=>100,'nombre'=>'Diferencias','activo'=>1]);
DB::table('inventario_tipos_movimiento')->insert([['id'=>2,'codigo'=>'ENTRADA','nombre'=>'Entrada','naturaleza'=>'ENTRADA','activo'=>1],['id'=>3,'codigo'=>'SALIDA','nombre'=>'Salida','naturaleza'=>'SALIDA','activo'=>1]]);
foreach([[101,'AJUSTE_POSITIVO',2],[102,'AJUSTE_NEGATIVO',3],[107,'RECUPERAR_EXISTENCIA',2]] as [$code,$rule,$type])DB::table('inventario_motivos')->insert(['id'=>$code,'codigo'=>$code,'grupo_id'=>2,'tipo_movimiento_id'=>$type,'nombre'=>$rule,'regla'=>$rule,'politica_cpp'=>'VIGENTE','activo'=>1,'ajuste_rapido'=>0,'requiere_referencia'=>0,'requiere_aprobacion'=>1,'requiere_respaldo'=>1,'revision_tributaria'=>1,'evaluar_aviso_sii'=>0]);
$c=$app->make(\App\Http\Controllers\AjustesGeneralesControlador::class);
function rejected(callable $f,int $status):void{try{$f();}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){check($e->getStatusCode()===$status,'rechazo esperado '.$status);return;}throw new RuntimeException('No bloqueado');}
function uploadReq(array $data,string $bytes,string $name='acta.pdf',int $user=1):Request {
 $tmp=tempnam(sys_get_temp_dir(),'ajuste-ci-');file_put_contents($tmp,$bytes);
 register_shutdown_function(fn()=>@unlink($tmp));
 $r=Request::create('/','POST',$data,[],['respaldos'=>[new \Illuminate\Http\UploadedFile($tmp,$name,null,null,true)]]);
 $r->setUserResolver(fn()=>(object)['id'=>$user]);$r->attributes->set('id_token_acceso',$user);return $r;
}
function invalid(callable $f):void{try{$f();}catch(\Illuminate\Validation\ValidationException $e){return;}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){check($e->getStatusCode()===422,'rechazo archivo');return;}throw new RuntimeException('Validación omitida');}



foreach([
 'CREATE TABLE tipo_documentos(id INTEGER PRIMARY KEY,codigo VARCHAR(60),codigo_sii INTEGER,documento_compra INTEGER,activo INTEGER,familia VARCHAR(30))',
 'CREATE TABLE ordenes_compra(id INTEGER PRIMARY KEY,sucursal_id BIGINT,proveedor_id BIGINT,estado_id BIGINT)',
 'CREATE TABLE detalles_ordenes_compra(id INTEGER PRIMARY KEY,orden_compra_id BIGINT,producto_id BIGINT)',
 'CREATE TABLE compras(id INTEGER PRIMARY KEY,sucursal_id BIGINT,orden_compra_id BIGINT,proveedor_id BIGINT,estado_id BIGINT,documento_id BIGINT,folio VARCHAR(60))',
 'CREATE TABLE recepciones(id INTEGER PRIMARY KEY,sucursal_id BIGINT,bodega_id BIGINT,compra_id BIGINT,orden_compra_id BIGINT,proveedor_id BIGINT,estado_id BIGINT,stock_aplicado INTEGER,token_confirmacion VARCHAR(60),recepcion_consolidada_id BIGINT,recepcion_tipo INTEGER)',
 'CREATE TABLE recepcion_detalle(id INTEGER PRIMARY KEY,recepcion_id BIGINT,producto_id BIGINT,detalle_orden_compra_id BIGINT,presentacion_id BIGINT,unidades_por_presentacion_snapshot DECIMAL(28,8),cantidad_aceptada DECIMAL(28,8),cantidad_recibida DECIMAL(28,8),cantidad_rechazada DECIMAL(28,8),costo_unitario_neto DECIMAL(28,8))'
] as $sql)DB::statement($mysql?$sql:str_replace('DECIMAL(28,8)','TEXT',$sql));
DB::table('estados')->insert(['id'=>20,'codigo'=>'RECEPCIONADA','nombre'=>'Recepcionada','activo'=>1]);
DB::table('tipo_documentos')->insert([['id'=>1,'codigo'=>'FACTURA_CI','codigo_sii'=>33,'documento_compra'=>1,'activo'=>1,'familia'=>'TRIBUTARIO'],['id'=>9,'codigo'=>'DEV_INTERNO_CI','codigo_sii'=>0,'documento_compra'=>0,'activo'=>1,'familia'=>'INTERNO']]);
DB::table('ordenes_compra')->insert(['id'=>1,'sucursal_id'=>1,'proveedor_id'=>5,'estado_id'=>20]);
DB::table('detalles_ordenes_compra')->insert(['id'=>1,'orden_compra_id'=>1,'producto_id'=>1]);
DB::table('compras')->insert(['id'=>1,'sucursal_id'=>1,'orden_compra_id'=>1,'proveedor_id'=>5,'estado_id'=>20,'documento_id'=>1,'folio'=>'000045']);
DB::table('recepciones')->insert(['id'=>1,'sucursal_id'=>1,'bodega_id'=>1,'compra_id'=>1,'orden_compra_id'=>1,'proveedor_id'=>5,'estado_id'=>20,'stock_aplicado'=>1,'token_confirmacion'=>'CI','recepcion_tipo'=>1]);
DB::table('recepcion_detalle')->insert(['id'=>1,'recepcion_id'=>1,'producto_id'=>1,'detalle_orden_compra_id'=>1,'presentacion_id'=>null,'unidades_por_presentacion_snapshot'=>'1','cantidad_aceptada'=>'4','cantidad_recibida'=>'4','cantidad_rechazada'=>'0','costo_unitario_neto'=>'400']);
DB::table('kardex')->insert(['id'=>10,'sucursal_id'=>1,'producto_id'=>1,'bodega_id'=>1,'tipo_documento_id'=>1,'folio_documento'=>'000045','tipo_movimiento'=>1,'cantidad_anterior'=>'1','cantidad_documento'=>'4','cantidad_actual'=>'5','transito_anterior'=>'1','transito_actual'=>'1','comprometido_anterior'=>'2','comprometido_actual'=>'2','fisico_anterior'=>'4','fisico_actual'=>'8','costo_unitario_neto'=>'400','ultimo_costo_anterior'=>'500','ultimo_costo_actual'=>'500','cpp_anterior'=>'500','cpp_actual'=>'500','origen_tipo'=>'RECEPCION','origen_detalle_id'=>1,'operacion_codigo'=>'ENTRADA_DIRECTA','token_idempotencia'=>(string)Str::uuid()]);
DB::table('inventario_grupos_motivos')->insert(['id'=>60,'codigo'=>600,'nombre'=>'Devoluciones','activo'=>1]);
DB::table('inventario_motivos')->insert(['id'=>605,'codigo'=>605,'grupo_id'=>60,'tipo_movimiento_id'=>3,'nombre'=>'Devolucion CI','regla'=>'DEVOLUCION_CI','politica_cpp'=>'VIGENTE','activo'=>1,'ajuste_rapido'=>0,'requiere_referencia'=>1,'requiere_aprobacion'=>1,'requiere_respaldo'=>1,'revision_tributaria'=>1,'evaluar_aviso_sii'=>0,'indicador_traslado_sii'=>null]);

foreach([
 'CREATE TABLE inventario_reservas(id BIGINT PRIMARY KEY,estado VARCHAR(30),nota_venta_id BIGINT,sucursal_id BIGINT)',
 'CREATE TABLE inventario_reservas_detalle(id BIGINT PRIMARY KEY,reserva_id BIGINT,producto_id BIGINT,bodega_id BIGINT,cantidad_reservada DECIMAL(28,8),cantidad_despachada DECIMAL(28,8),cantidad_liberada DECIMAL(28,8))',
 'CREATE TABLE inventario_reservas_operaciones(reserva_id BIGINT,operacion_id BIGINT,PRIMARY KEY(reserva_id,operacion_id))',
 'CREATE TABLE notas_venta(id BIGINT PRIMARY KEY,sucursal_id BIGINT)',
 'CREATE TABLE guias_despacho(id BIGINT PRIMARY KEY,folio_interno VARCHAR(60),nota_venta_id BIGINT,estado VARCHAR(30),bodega_origen_id BIGINT,bodega_destino_id BIGINT)',
 'CREATE TABLE detalles_guias_despacho(id BIGINT PRIMARY KEY,guia_despacho_id BIGINT,presentacion_id BIGINT,cantidad DECIMAL(28,8))'
] as $sql)DB::statement($mysql?$sql:str_replace('DECIMAL(28,8)','TEXT',$sql));
DB::table('inventario_reservas')->insert(['id'=>1,'estado'=>'PARCIAL','nota_venta_id'=>8,'sucursal_id'=>1]);
DB::table('inventario_reservas_detalle')->insert(['id'=>1,'reserva_id'=>1,'producto_id'=>2,'bodega_id'=>1,'cantidad_reservada'=>'4.12345678','cantidad_despachada'=>'2','cantidad_liberada'=>'1.12345678']);
DB::table('stock')->where('producto_id',2)->where('bodega_id',1)->update(['disponible'=>'7','transito'=>'3','comprometido'=>'1','cantidad_fisica'=>'11']);
DB::table('notas_venta')->insert(['id'=>8,'sucursal_id'=>1]);
DB::table('presentaciones_productos')->insert(['id'=>1,'producto_id'=>2,'unidades_por_envase'=>'1']);
DB::table('guias_despacho')->insert(['id'=>1,'folio_interno'=>'GD-CI-1','nota_venta_id'=>8,'estado'=>'DESPACHADA_CI','bodega_origen_id'=>1,'bodega_destino_id'=>null]);
DB::table('detalles_guias_despacho')->insert(['id'=>1,'guia_despacho_id'=>1,'presentacion_id'=>1,'cantidad'=>'2']);
foreach([
 [100,20,100,710,'RESERVAR','CONSERVAR','4.12345678','-4.12345678','4.12345678','10','5.87654322','2','6.12345678','15','15','120'],
 [101,21,101,711,'LIBERAR_RESERVA','CONSERVAR','1.12345678','1.12345678','-1.12345678','5.87654322','7','6.12345678','5','15','15','120'],
 [102,22,102,712,'DESPACHAR','VIGENTE','2','0','-2','7','7','3','1','13','11','125']
] as [$oid,$kid,$did,$code,$rule,$policy,$q,$da,$dc,$a0,$a1,$c0,$c1,$f0,$f1,$cost]){
 DB::table('inventario_reservas_operaciones')->insert(['reserva_id'=>1,'operacion_id'=>$oid]);
 DB::table('inventario_operaciones')->insert(['id'=>$oid,'clase'=>'RESERVA','sucursal_id'=>1,'estado_id'=>4,'motivo_codigo_snapshot'=>$code,'regla_snapshot'=>$rule,'politica_cpp_snapshot'=>$policy,'creado_por'=>5,'aprobado_por'=>6,'confirmado_por'=>7,'token_confirmacion'=>'ci-'.$oid,'referencia_tipo_documento_id'=>$code===712?42:null,'referencia_folio'=>$code===712?'GD-CI-1':null]);
 DB::table('inventario_operaciones_detalle')->insert(['id'=>$did,'operacion_id'=>$oid,'producto_id'=>2,'bodega_id'=>1,'cantidad'=>$q,'delta_disponible'=>$da,'delta_comprometido'=>$dc,'delta_transito'=>'0','delta_fisico'=>$code===712?'-2':'0','costo_unitario_snapshot'=>$cost,'kardex_id'=>$kid]);
 DB::table('kardex')->insert(['id'=>$kid,'producto_id'=>2,'bodega_id'=>1,'sucursal_id'=>1,'origen_tipo'=>'AJUSTE_INVENTARIO','origen_detalle_id'=>$did,'operacion_codigo'=>$rule,'cantidad_documento'=>$q,'costo_unitario_neto'=>$cost,'cpp_anterior'=>$cost,'cpp_actual'=>$cost,'cantidad_anterior'=>$a0,'cantidad_actual'=>$a1,'comprometido_anterior'=>$c0,'comprometido_actual'=>$c1,'transito_anterior'=>'3','transito_actual'=>'3','fisico_anterior'=>$f0,'fisico_actual'=>$f1,'tipo_movimiento'=>$code===712?6:null,'tipo_documento_id'=>$code===712?42:null,'folio_documento'=>$code===712?'GD-CI-1':null,'token_idempotencia'=>'RES-CI-'.$kid]);
}
foreach([[601,'HISTORICA_CI','HISTORICO',2],[602,'ESPECIFICA_CI','ESPECIFICA',3],[606,'HISTORICA_OTRA_CI','HISTORICO',2]] as [$code,$rule,$policy,$type]){
 DB::table('inventario_motivos')->insert(['id'=>$code,'codigo'=>$code,'grupo_id'=>60,'tipo_movimiento_id'=>$type,'nombre'=>$rule,'regla'=>$rule,'politica_cpp'=>$policy,'activo'=>1,'ajuste_rapido'=>0,'requiere_referencia'=>1,'requiere_aprobacion'=>1,'requiere_respaldo'=>1,'revision_tributaria'=>1,'evaluar_aviso_sii'=>0,'indicador_traslado_sii'=>7]);
}
$d=$app->make(\App\Http\Controllers\DevolucionesInventarioControlador::class);
check(val($d->capacidades(req()))['motivos']===[],'Guardas cerradas');
$contracts=[605=>['regla'=>'DEVOLUCION_CI','indicador'=>null],602=>['regla'=>'ESPECIFICA_CI','indicador'=>7],601=>['regla'=>'HISTORICA_CI','indicador'=>7,'valorizacion'=>'HISTORICO_CPP_PONDERADO'],606=>['regla'=>'HISTORICA_OTRA_CI','indicador'=>7,'valorizacion'=>'HISTORICO_CPP_PONDERADO']];
config(['devoluciones.escrituras'=>true,'devoluciones.historial_verificado'=>true,'devoluciones.referencias_verificadas'=>true,'devoluciones.integracion_comercial_verificada'=>true,'devoluciones.aislamiento_verificado'=>true,'devoluciones.clase_operacion'=>'AJUSTE','devoluciones.tipo_documento_interno'=>9,'devoluciones.contratos'=>$contracts,'devoluciones.origenes_verificados'=>[605=>['origen'=>'COMPRA_DISPONIBLE'],602=>['origen'=>'COMPRA_DISPONIBLE'],601=>['origen'=>'DESPACHO_RESERVA_712'],606=>['origen'=>'DESPACHO_RESERVA_712']]]);
check(val($d->capacidades(req()))['motivos']===[605],'Sin contrato contable o despacho no se habilita');
$contracts[602]['valorizacion']='ESPECIFICA_CPP_RESIDUAL';
config(['devoluciones.contratos'=>$contracts,'reservas.consumo_lectura_verificado'=>true,'reservas.estado_consumida'=>'CONSUMIDA','reservas.tipo_kardex_despachar'=>6,'reservas.tipo_documento_guia'=>42,'reservas.estado_guia_despachada'=>'DESPACHADA_CI']);
check(val($d->capacidades(req()))['motivos']===[601,602,605,606],'Contratos independientes');
$pdf="%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
function dataDev(int $code,int $pid,int $kid,string $q):array{return ['motivo_codigo'=>$code,'producto_id'=>$pid,'bodega_id'=>1,'cantidad'=>$q,'kardex_id'=>$kid,'justificacion'=>'Devolucion documentada CI','token_creacion'=>(string)Str::uuid()];}
function cpp(int $pid):string{return (string)DB::table('productos')->where('id',$pid)->value('costo_promedio_ponderado');}
function equalDec(string $a,string $b):bool{return BigDecimal::of($a)->isEqualTo($b);}
$baseMoves=DB::table('kardex')->count();$original=DB::table('kardex')->whereIn('id',[10,22])->orderBy('id')->get()->toJson();
$pending=val($d->crear(uploadReq(dataDev(605,1,10,'1'),$pdf)))['id'];
$payload=dataDev(602,1,10,'2');$preview=val($d->revisar(req($payload)))['plan'];
check($preview['costo_unitario_snapshot']==='400.00000000'&&$preview['cpp_actual']==='516.66666667'&&$preview['referencia_pendiente']==='1.00000000','Costo especifico y saldo cruzado');
$id=val($d->crear(uploadReq($payload,$pdf)))['id'];
blocked(fn()=>$d->crear(uploadReq(dataDev(602,1,10,'1.00000001'),$pdf)));
$approve=['version'=>1,'motivo'=>'Respaldo revisado CI'];
$d->aprobar(req($approve,2),$id);
$confirm=['version'=>2,'token_confirmacion'=>(string)Str::uuid()];
$stock=DB::table('stock')->orderBy('id')->get()->toJson();
if($mysql)DB::unprepared("CREATE TRIGGER ci_fail_dev BEFORE INSERT ON inventario_operaciones_historial FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fallo CI'");
else DB::unprepared("CREATE TRIGGER ci_fail_dev BEFORE INSERT ON inventario_operaciones_historial BEGIN SELECT RAISE(ABORT,'Fallo CI'); END");
try{$d->confirmar(req($confirm,2),$id);throw new RuntimeException('No hubo rollback');}catch(\Illuminate\Database\QueryException $e){}
DB::unprepared('DROP TRIGGER ci_fail_dev');
check(DB::table('stock')->orderBy('id')->get()->toJson()===$stock&&equalDec(cpp(1),'500')&&DB::table('kardex')->count()===$baseMoves,'Rollback CPP stock Kardex');
$d->confirmar(req($confirm,2),$id);$d->confirmar(req($confirm,2),$id);
check(equalDec(cpp(1),'516.66666667'),'CPP residual persistido');
balance(1,1,'3','6');
$k=DB::table('kardex')->where('operacion_codigo','ESPECIFICA_CI')->first();
check((int)$k->tipo_movimiento===2&&(int)$k->tipo_documento_id===9&&equalDec((string)$k->costo_unitario_neto,'400')&&equalDec((string)$k->cpp_actual,'516.66666667'),'Kardex especifico');
blocked(fn()=>$d->aprobar(req($approve,2),$pending));
$d->anular(req(['version'=>1,'motivo'=>'Anulacion CI'],2),$pending);
check(val($d->revisar(req(dataDev(602,1,10,'2'))))['plan']['referencia_pendiente']==='0.00000000','Anulacion libera saldo cruzado');
foreach([601,606] as $code){
 $payload=dataDev($code,2,22,'1');$v=val($d->revisar(req($payload)))['plan'];
 check($v['costo_unitario_snapshot']==='125.00000000'&&$v['referencia_folio']==='GD-CI-1','Origen historico');
 $id=val($d->crear(uploadReq($payload,$pdf)))['id'];$d->aprobar(req($approve,2),$id);
 $confirm=['version'=>2,'token_confirmacion'=>(string)Str::uuid()];
 $d->confirmar(req($confirm,2),$id);$d->confirmar(req($confirm,2),$id);
 check(equalDec(cpp(2),$code===601?'476.56250000':'455.88235294'),'CPP historico ponderado');
}
$st=DB::table('stock')->where('producto_id',2)->where('bodega_id',1)->first();
check(equalDec((string)$st->disponible,'9')&&equalDec((string)$st->cantidad_fisica,'13')&&equalDec((string)$st->transito,'3')&&equalDec((string)$st->comprometido,'1'),'Entradas sin alterar reserva');
blocked(fn()=>$d->crear(uploadReq(dataDev(601,2,22,'0.00000001'),$pdf)));
check(DB::table('kardex')->count()===$baseMoves+3&&DB::table('kardex')->whereIn('id',[10,22])->orderBy('id')->get()->toJson()===$original,'Un movimiento por confirmacion y origen intacto');
check(val($d->listar(req()))['total']===3,'Solo devoluciones no anuladas');
echo "V109G4B_PERSISTENCIA_OK\n";
