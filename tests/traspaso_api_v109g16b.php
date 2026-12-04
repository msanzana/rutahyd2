<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use App\Http\Controllers\RecepcionesBorradorControlador as Controller;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

function check(bool $ok,string $message): void { if(!$ok)throw new RuntimeException($message); }
check(DB::connection()->getDriverName()==='mysql'&&DB::getDatabaseName()==='rutahyd_v109g16b_ci'&&config('app.env')==='testing'&&config('database.connections.mysql.host')==='127.0.0.1','Solo MariaDB CI aislado');
check(DB::selectOne('SELECT DATABASE() AS db')->db==='rutahyd_v109g16b_ci','Base incorrecta');
$mysql=true;
foreach([
"CREATE TABLE sucursales(id BIGINT PRIMARY KEY,activo TINYINT,codigo VARCHAR(20))",
"CREATE TABLE roles(id BIGINT PRIMARY KEY,codigo VARCHAR(30))",
"CREATE TABLE usuarios(id BIGINT PRIMARY KEY,rol_id BIGINT,activo TINYINT)",
"CREATE TABLE tokens_acceso(id BIGINT PRIMARY KEY,usuario_id BIGINT,expira_en DATETIME)",
"CREATE TABLE sesiones_sucursales(token_acceso_id BIGINT PRIMARY KEY,sucursal_id BIGINT)",
"CREATE TABLE usuarios_sucursales(usuario_id BIGINT,sucursal_id BIGINT,activo TINYINT)",
"CREATE TABLE inventario_bodegas_sucursales(bodega_id BIGINT PRIMARY KEY,sucursal_id BIGINT)",
"CREATE TABLE estados (id BIGINT UNSIGNED PRIMARY KEY,codigo VARCHAR(60),activo TINYINT)",
"CREATE TABLE modulos (id BIGINT UNSIGNED PRIMARY KEY,codigo VARCHAR(60),activo TINYINT)",
"CREATE TABLE modulos_estados (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,modulo_id BIGINT UNSIGNED,estado_id BIGINT UNSIGNED,activo TINYINT)",
"CREATE TABLE proveedores (id BIGINT UNSIGNED PRIMARY KEY,activo TINYINT)",
"CREATE TABLE bodegas (id BIGINT UNSIGNED PRIMARY KEY,activo TINYINT)",
"CREATE TABLE tipo_documentos (id BIGINT UNSIGNED PRIMARY KEY,codigo_sii SMALLINT,familia VARCHAR(24),activo TINYINT,documento_compra TINYINT)",
"CREATE TABLE ordenes_compra (id BIGINT UNSIGNED PRIMARY KEY,sucursal_id BIGINT NULL,proveedor_id BIGINT UNSIGNED,estado_id BIGINT UNSIGNED)",
"CREATE TABLE condiciones_tributarias (id BIGINT UNSIGNED PRIMARY KEY,codigo VARCHAR(10))",
"CREATE TABLE productos (id BIGINT UNSIGNED PRIMARY KEY,nombre VARCHAR(190),condicion_tributaria_id BIGINT UNSIGNED)",
"CREATE TABLE detalles_ordenes_compra (id BIGINT UNSIGNED PRIMARY KEY,orden_compra_id BIGINT UNSIGNED,producto_id BIGINT UNSIGNED)",
"CREATE TABLE compras (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,sucursal_id BIGINT NULL,proveedor_id BIGINT UNSIGNED NOT NULL,documento_id BIGINT UNSIGNED NOT NULL,folio VARCHAR(60) NOT NULL,orden_compra_id BIGINT UNSIGNED,fecha_documento DATE NOT NULL,estado_id BIGINT UNSIGNED NOT NULL,subtotal_neto DECIMAL(28,8) NOT NULL DEFAULT 0,total_exento DECIMAL(28,8) NOT NULL DEFAULT 0,iva_recuperable DECIMAL(28,8) NOT NULL DEFAULT 0,otros_impuestos DECIMAL(28,8) NOT NULL DEFAULT 0,total DECIMAL(28,8) NOT NULL DEFAULT 0,total_informado DECIMAL(28,8),signo_contable TINYINT NOT NULL DEFAULT 1,observaciones TEXT,creado_por BIGINT UNSIGNED,UNIQUE KEY uq_hd_compra_prov_doc_folio(proveedor_id,documento_id,folio)) ENGINE=InnoDB",
"CREATE TABLE recepciones (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,sucursal_id BIGINT NULL,numero_interno VARCHAR(60) NOT NULL UNIQUE,recepcion_consolidada_id BIGINT UNSIGNED,orden_compra_id BIGINT UNSIGNED,compra_id BIGINT UNSIGNED NOT NULL,proveedor_id BIGINT UNSIGNED NOT NULL,bodega_id BIGINT UNSIGNED NOT NULL,recepcion_tipo TINYINT NOT NULL,estado_id BIGINT UNSIGNED NOT NULL,fecha_recepcion DATETIME,subtotal_neto DECIMAL(28,8) NOT NULL DEFAULT 0,total_exento DECIMAL(28,8) NOT NULL DEFAULT 0,total_iva DECIMAL(28,8) NOT NULL DEFAULT 0,otros_impuestos DECIMAL(28,8) NOT NULL DEFAULT 0,total DECIMAL(28,8) NOT NULL DEFAULT 0,stock_aplicado TINYINT NOT NULL DEFAULT 0,token_confirmacion CHAR(36) UNIQUE,version_borrador INT UNSIGNED NOT NULL DEFAULT 0,observaciones TEXT,creado_por BIGINT UNSIGNED,FOREIGN KEY(compra_id) REFERENCES compras(id)) ENGINE=InnoDB",
"CREATE TABLE compras_detalle (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,compra_id BIGINT UNSIGNED NOT NULL,numero_linea SMALLINT UNSIGNED NOT NULL,producto_id BIGINT UNSIGNED,descripcion VARCHAR(255) NOT NULL,cantidad DECIMAL(28,8) NOT NULL,costo_unitario_neto DECIMAL(28,8) NOT NULL,es_exento TINYINT NOT NULL DEFAULT 0,tasa_iva DECIMAL(11,8) NOT NULL DEFAULT 0,monto_neto DECIMAL(28,8) NOT NULL DEFAULT 0,monto_exento DECIMAL(28,8) NOT NULL DEFAULT 0,monto_iva DECIMAL(28,8) NOT NULL DEFAULT 0,total DECIMAL(28,8) NOT NULL DEFAULT 0,UNIQUE KEY uq_hd_cd_linea(compra_id,numero_linea),FOREIGN KEY(compra_id) REFERENCES compras(id)) ENGINE=InnoDB",
"CREATE TABLE recepcion_detalle (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,recepcion_id BIGINT UNSIGNED NOT NULL,numero_linea SMALLINT UNSIGNED NOT NULL,producto_id BIGINT UNSIGNED NOT NULL,compra_detalle_id BIGINT UNSIGNED NOT NULL,detalle_orden_compra_id BIGINT UNSIGNED,cantidad_documentada DECIMAL(28,8) NOT NULL,cantidad_recibida DECIMAL(28,8) NOT NULL,cantidad_aceptada DECIMAL(28,8) NOT NULL DEFAULT 0,cantidad_rechazada DECIMAL(28,8) NOT NULL DEFAULT 0,costo_unitario_neto DECIMAL(28,8) NOT NULL,monto_neto DECIMAL(28,8) NOT NULL DEFAULT 0,monto_exento DECIMAL(28,8) NOT NULL DEFAULT 0,monto_iva DECIMAL(28,8) NOT NULL DEFAULT 0,total DECIMAL(28,8) NOT NULL DEFAULT 0,UNIQUE KEY uq_hd_rd_linea(recepcion_id,numero_linea),FOREIGN KEY(recepcion_id) REFERENCES recepciones(id),FOREIGN KEY(compra_detalle_id) REFERENCES compras_detalle(id)) ENGINE=InnoDB"
] as $sql)DB::statement($sql);
// Reproduce la invariante contable de cantidades que fallaba en producción.
DB::statement("ALTER TABLE recepcion_detalle ADD CONSTRAINT chk_hd_rd_cant CHECK (cantidad_documentada >= 0 AND cantidad_recibida >= 0 AND cantidad_aceptada >= 0 AND cantidad_rechazada >= 0 AND cantidad_aceptada + cantidad_rechazada = cantidad_recibida)");
DB::table('sucursales')->insert(['id'=>1,'activo'=>1,'codigo'=>'S01']);
DB::table('roles')->insert(['id'=>1,'codigo'=>'operador']);
DB::table('usuarios')->insert(['id'=>1,'rol_id'=>1,'activo'=>1]);
DB::table('tokens_acceso')->insert(['id'=>1,'usuario_id'=>1,'expira_en'=>now()->addHour()]);
DB::table('sesiones_sucursales')->insert(['token_acceso_id'=>1,'sucursal_id'=>1]);
DB::table('usuarios_sucursales')->insert(['usuario_id'=>1,'sucursal_id'=>1,'activo'=>1]);
DB::table('inventario_bodegas_sucursales')->insert(['bodega_id'=>1,'sucursal_id'=>1]);
DB::table('estados')->insert([['id'=>1,'codigo'=>'ACTIVA','activo'=>1],['id'=>4,'codigo'=>'PENDIENTE','activo'=>1],['id'=>2,'codigo'=>'RECEPCIONADA','activo'=>1]]);
DB::table('modulos')->insert([['id'=>2,'codigo'=>'FACTURA_COMPRA','activo'=>1],['id'=>3,'codigo'=>'RECEPCION','activo'=>1]]);
DB::table('modulos_estados')->insert([['modulo_id'=>2,'estado_id'=>4,'activo'=>1],['modulo_id'=>3,'estado_id'=>4,'activo'=>1]]);
DB::table('proveedores')->insert(['id'=>1,'activo'=>1]);DB::table('bodegas')->insert(['id'=>1,'activo'=>1]);
DB::table('tipo_documentos')->insert([['id'=>1,'codigo_sii'=>33,'familia'=>'FACTURA','activo'=>1,'documento_compra'=>1],['id'=>2,'codigo_sii'=>34,'familia'=>'FACTURA','activo'=>1,'documento_compra'=>1]]);
DB::table('ordenes_compra')->insert(['sucursal_id'=>1,'id'=>1,'proveedor_id'=>1,'estado_id'=>1]);
DB::table('condiciones_tributarias')->insert(['id'=>1,'codigo'=>'AFECTO']);
DB::table('productos')->insert(['id'=>1,'nombre'=>'Producto CI','condicion_tributaria_id'=>1]);
DB::table('detalles_ordenes_compra')->insert(['id'=>1,'orden_compra_id'=>1,'producto_id'=>1]);
DB::statement("CREATE TABLE solicitudes_regularizacion(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,numero_interno VARCHAR(60) NOT NULL UNIQUE,recepcion_consolidada_id BIGINT UNSIGNED NOT NULL,recepcion_id BIGINT UNSIGNED NOT NULL,compra_id BIGINT UNSIGNED NOT NULL,proveedor_id BIGINT UNSIGNED NOT NULL,tipo_solicitud ENUM('NC','ND','AVISO_COMERCIAL') NOT NULL,tipo_documento_solicitado_id BIGINT UNSIGNED NULL,estado ENUM('PENDIENTE','ENVIADA','RESPONDIDA','RESUELTA','NULA') DEFAULT 'PENDIENTE',motivo TEXT NOT NULL,monto_neto DECIMAL(28,8) DEFAULT 0,monto_exento DECIMAL(28,8) DEFAULT 0,monto_iva DECIMAL(28,8) DEFAULT 0,otros_impuestos DECIMAL(28,8) DEFAULT 0,monto_total DECIMAL(28,8) DEFAULT 0,token_idempotencia CHAR(36) NOT NULL UNIQUE,creado_por BIGINT UNSIGNED,enviada_en DATETIME NULL) ENGINE=InnoDB");
DB::statement("CREATE TABLE solicitudes_regularizacion_detalle(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,solicitud_id BIGINT UNSIGNED NOT NULL,recepcion_diferencia_id BIGINT UNSIGNED NOT NULL,recepcion_detalle_id BIGINT UNSIGNED NULL,producto_id BIGINT UNSIGNED NULL,numero_linea SMALLINT UNSIGNED NOT NULL,descripcion VARCHAR(255) NOT NULL,tipo_diferencia VARCHAR(40),cantidad_documentada DECIMAL(28,8),cantidad_recibida DECIMAL(28,8),cantidad_diferencia DECIMAL(28,8) NOT NULL DEFAULT 0,costo_unitario_neto DECIMAL(28,8) DEFAULT 0,monto_neto DECIMAL(28,8) DEFAULT 0,monto_exento DECIMAL(28,8) DEFAULT 0,monto_iva DECIMAL(28,8) DEFAULT 0,otros_impuestos DECIMAL(28,8) DEFAULT 0,monto_total DECIMAL(28,8) DEFAULT 0,observaciones TEXT,UNIQUE KEY uq_linea(solicitud_id,numero_linea),UNIQUE KEY uq_diff(solicitud_id,recepcion_diferencia_id)) ENGINE=InnoDB");
DB::statement("CREATE TABLE cola_notificaciones_correo(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,modulo_codigo VARCHAR(60),origen_tipo VARCHAR(60),origen_id BIGINT UNSIGNED,solicitud_id BIGINT UNSIGNED,proveedor_id BIGINT UNSIGNED,destinatario VARCHAR(190) NOT NULL,destinatario_nombre VARCHAR(190),asunto VARCHAR(255),plantilla_codigo VARCHAR(60),cuerpo_html MEDIUMTEXT,estado ENUM('PENDIENTE','PROCESANDO','ENVIADA','ERROR','NULA') DEFAULT 'PENDIENTE',intentos SMALLINT UNSIGNED DEFAULT 0,maximo_intentos SMALLINT UNSIGNED DEFAULT 5,token_idempotencia CHAR(36) UNIQUE,clave_evento VARCHAR(190) UNIQUE,token_procesamiento CHAR(36),ultimo_error TEXT,creado_por BIGINT UNSIGNED,procesando_en DATETIME,ultimo_intento_en DATETIME,enviada_en DATETIME) ENGINE=InnoDB");
DB::statement("CREATE TABLE cola_notificaciones_adjuntos(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,notificacion_id BIGINT UNSIGNED NOT NULL,origen_tipo VARCHAR(60),origen_id BIGINT UNSIGNED,nombre_archivo VARCHAR(255),tipo_mime VARCHAR(100),UNIQUE KEY uq_adj(notificacion_id,origen_tipo,origen_id)) ENGINE=InnoDB");
$c=new Controller();
$payload=['orden_compra_id'=>1,'bodega_id'=>1,'documento_id'=>1,'folio'=>'CI-1','fecha_documento'=>'2026-11-25','fecha_recepcion'=>'2026-11-25','neto'=>'240','exento'=>'0','otros'=>'0','total_informado'=>'286','detalles'=>[['detalle_orden_compra_id'=>1,'cantidad_documentada'=>'2','cantidad_recibida'=>'1.5','costo_unitario_neto'=>'120.1234','confirmar_cero'=>false]]];
function req(array $v=[],int $uid=1): Request {$r=Request::create('/','POST',$v);$r->setUserResolver(fn()=>(object)['id'=>$uid]);$r->attributes->set('id_token_acceso',$uid);return $r;}
function reject(callable $call,int $status): void{try{$call();}catch(ValidationException $e){check($status===422,'Validación inesperada');return;}catch(HttpExceptionInterface $e){check($e->getStatusCode()===$status,'HTTP incorrecto');return;}throw new RuntimeException('Operación inválida aceptada');}
DB::statement("ALTER TABLE productos ADD sku VARCHAR(80)");
DB::statement("ALTER TABLE detalles_ordenes_compra ADD cantidad DECIMAL(28,8) NOT NULL DEFAULT 2, ADD costo_unitario_neto DECIMAL(28,8) NOT NULL DEFAULT 120.1234");
DB::table('productos')->where('id',1)->update(['sku'=>'SKU-CI']);
DB::table('estados')->insert(['id'=>3,'codigo'=>'NULA','activo'=>1]);
DB::table('modulos_estados')->insert([['modulo_id'=>2,'estado_id'=>3,'activo'=>1],['modulo_id'=>3,'estado_id'=>3,'activo'=>1]]);
DB::statement("CREATE TABLE libro_compras (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,compra_id BIGINT UNSIGNED UNIQUE)");
DB::statement("CREATE TABLE kardex (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,origen_tipo VARCHAR(50),origen_detalle_id BIGINT UNSIGNED)");
DB::statement("CREATE TABLE registros_auditoria (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,usuario_id BIGINT UNSIGNED,accion VARCHAR(80),tipo_entidad VARCHAR(80),entidad_id BIGINT UNSIGNED,valores_anteriores LONGTEXT,valores_nuevos LONGTEXT)");
DB::statement("ALTER TABLE proveedores ADD rut VARCHAR(25) NULL, ADD razon_social VARCHAR(190) NULL");
DB::table('proveedores')->where('id',1)->update(['rut'=>'11111111-1','razon_social'=>'Proveedor CI']);
DB::statement("ALTER TABLE compras ADD fecha_ingreso DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, ADD fecha_vencimiento DATE NULL, ADD iva_no_recuperable DECIMAL(28,8) NOT NULL DEFAULT 0, ADD iva_uso_comun DECIMAL(28,8) NOT NULL DEFAULT 0, ADD impuestos_retenidos DECIMAL(28,8) NOT NULL DEFAULT 0");
DB::statement("ALTER TABLE tipo_documentos ADD nombre VARCHAR(150) NOT NULL DEFAULT 'Factura CI'");
DB::statement("ALTER TABLE libro_compras ADD documento_id BIGINT UNSIGNED NOT NULL, ADD periodo_tributario CHAR(7) NOT NULL, ADD folio VARCHAR(60) NOT NULL, ADD rut_emisor VARCHAR(20) NOT NULL, ADD razon_social_emisor VARCHAR(190) NOT NULL, ADD fecha_documento DATE NOT NULL, ADD fecha_ingreso DATETIME NOT NULL, ADD fecha_vencimiento DATE NULL, ADD numero_interno VARCHAR(60) NULL, ADD monto_exento DECIMAL(28,8) NOT NULL DEFAULT 0, ADD monto_neto DECIMAL(28,8) NOT NULL DEFAULT 0, ADD monto_iva_recuperable DECIMAL(28,8) NOT NULL DEFAULT 0, ADD monto_iva_no_recuperable DECIMAL(28,8) NOT NULL DEFAULT 0, ADD monto_iva_uso_comun DECIMAL(28,8) NOT NULL DEFAULT 0, ADD monto_impuestos_adicionales DECIMAL(28,8) NOT NULL DEFAULT 0, ADD monto_retenciones DECIMAL(28,8) NOT NULL DEFAULT 0, ADD monto_total DECIMAL(28,8) NOT NULL DEFAULT 0, ADD signo_contable TINYINT NOT NULL DEFAULT 1, ADD estado_rcv VARCHAR(30) NOT NULL DEFAULT 'INTERNO_NO_CONCILIADO'");
DB::statement("ALTER TABLE productos ADD activo TINYINT NOT NULL DEFAULT 1, ADD costo_neto DECIMAL(15,4) NOT NULL DEFAULT 90, ADD costo_promedio_ponderado DECIMAL(28,8) NOT NULL DEFAULT 0");
DB::statement("ALTER TABLE recepciones ADD stock_aplicado_en DATETIME NULL, ADD finalizado_por BIGINT UNSIGNED NULL");
DB::statement("ALTER TABLE recepcion_detalle ADD presentacion_id BIGINT UNSIGNED NULL, ADD unidades_por_presentacion_snapshot DECIMAL(28,8) NOT NULL DEFAULT 1");
DB::statement("CREATE TABLE presentaciones_productos(id BIGINT UNSIGNED PRIMARY KEY,producto_id BIGINT UNSIGNED NOT NULL)");
DB::statement("CREATE TABLE saldos_inventario(bodega_id BIGINT UNSIGNED,presentacion_id BIGINT UNSIGNED,cantidad DECIMAL(15,3) NOT NULL DEFAULT 0,PRIMARY KEY(bodega_id,presentacion_id))");
DB::statement("CREATE TABLE stock(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,producto_id BIGINT UNSIGNED NOT NULL,bodega_id BIGINT UNSIGNED NOT NULL,disponible DECIMAL(28,8) NOT NULL DEFAULT 0,transito DECIMAL(28,8) NOT NULL DEFAULT 0,comprometido DECIMAL(28,8) NOT NULL DEFAULT 0,cantidad_fisica DECIMAL(28,8) NOT NULL DEFAULT 0,UNIQUE KEY uq_stock(producto_id,bodega_id)) ENGINE=InnoDB");
DB::statement("DROP TABLE kardex");
DB::statement("CREATE TABLE kardex(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,sucursal_id BIGINT NULL,producto_id BIGINT UNSIGNED NOT NULL,bodega_id BIGINT UNSIGNED NOT NULL,tipo_documento_id BIGINT UNSIGNED,folio_documento VARCHAR(60),tipo_movimiento TINYINT UNSIGNED NOT NULL,cantidad_anterior DECIMAL(28,8) NOT NULL,cantidad_documento DECIMAL(28,8) NOT NULL,cantidad_actual DECIMAL(28,8) NOT NULL,transito_anterior DECIMAL(28,8) NOT NULL DEFAULT 0,transito_actual DECIMAL(28,8) NOT NULL DEFAULT 0,comprometido_anterior DECIMAL(28,8) NOT NULL DEFAULT 0,comprometido_actual DECIMAL(28,8) NOT NULL DEFAULT 0,fisico_anterior DECIMAL(28,8) NOT NULL DEFAULT 0,fisico_actual DECIMAL(28,8) NOT NULL DEFAULT 0,costo_unitario_neto DECIMAL(28,8),ultimo_costo_anterior DECIMAL(15,4),ultimo_costo_actual DECIMAL(15,4),cpp_anterior DECIMAL(28,8),cpp_actual DECIMAL(28,8),origen_tipo VARCHAR(50) NOT NULL,origen_detalle_id BIGINT UNSIGNED NOT NULL,operacion_codigo VARCHAR(32) NOT NULL,token_idempotencia CHAR(36) NOT NULL UNIQUE,registrado_por BIGINT UNSIGNED,observaciones TEXT,UNIQUE KEY uq_origen(origen_tipo,origen_detalle_id,operacion_codigo)) ENGINE=InnoDB");
DB::statement("CREATE TABLE recepcion_diferencias(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,recepcion_id BIGINT UNSIGNED NOT NULL,recepcion_detalle_id BIGINT UNSIGNED,producto_id BIGINT UNSIGNED,tipo_diferencia VARCHAR(40) NOT NULL,cantidad_documentada DECIMAL(28,8),cantidad_oc_pendiente DECIMAL(28,8),cantidad_contada DECIMAL(28,8),cantidad_diferencia DECIMAL(28,8) NOT NULL DEFAULT 0,estado_resolucion VARCHAR(24) NOT NULL DEFAULT 'ABIERTA',motivo TEXT) ENGINE=InnoDB");
DB::table('estados')->insert(['id'=>6,'codigo'=>'DESCUADRADA','activo'=>1]);
DB::table('modulos_estados')->insert([['modulo_id'=>2,'estado_id'=>2,'activo'=>1],['modulo_id'=>3,'estado_id'=>2,'activo'=>1],['modulo_id'=>3,'estado_id'=>6,'activo'=>1]]);
DB::statement("ALTER TABLE ordenes_compra ADD numero VARCHAR(50), ADD estado VARCHAR(40) NOT NULL DEFAULT 'activa', ADD recibida_en DATETIME NULL");
DB::table('modulos')->insert(['id'=>1,'codigo'=>'ORDEN_COMPRA','activo'=>1]);
DB::table('modulos_estados')->insert(['modulo_id'=>1,'estado_id'=>2,'activo'=>1]);
function confirmPayload(array $rev,bool $accept=false): array{return ['version_borrador'=>$rev['version_borrador'],'huella_revision'=>$rev['huella_revision'],'token_confirmacion'=>(string)\Illuminate\Support\Str::uuid(),'aceptar_diferencias'=>$accept,'motivo'=>$accept?'Diferencia CI':null];}
function orderCI(int $id,string $qty,string $cost): void {
 DB::table('ordenes_compra')->insert(['sucursal_id'=>1,'id'=>$id,'proveedor_id'=>1,'estado_id'=>1,'numero'=>'OC-CI-'.$id]);
 DB::table('detalles_ordenes_compra')->insert(['id'=>$id,'orden_compra_id'=>$id,'producto_id'=>1,'cantidad'=>$qty,'costo_unitario_neto'=>$cost]);
}
function draftCI($c,array $payload,int $oc,string $folio,string $documented,string $received,string $cost,string $net,string $total): int{
 $p=$payload;$p['orden_compra_id']=$oc;$p['folio']=$folio;$p['neto']=$net;$p['total_informado']=$total;$p['detalles'][0]=['detalle_orden_compra_id'=>$oc,'cantidad_documentada'=>$documented,'cantidad_recibida'=>$received,'costo_unitario_neto'=>$cost,'confirmar_cero'=>false];
 return $c->crear(req($p))->getData(true)['id'];
}
DB::statement("CREATE TABLE inventario_traspasos(id BIGINT PRIMARY KEY,bodega_origen_id BIGINT,bodega_destino_id BIGINT,sucursal_origen_id BIGINT,sucursal_destino_id BIGINT,modalidad VARCHAR(30),estado VARCHAR(30))");
DB::statement("CREATE TABLE inventario_traspasos_detalle(id BIGINT PRIMARY KEY,traspaso_id BIGINT,producto_id BIGINT,cantidad_solicitada DECIMAL(28,8),cantidad_despachada DECIMAL(28,8),cantidad_recibida DECIMAL(28,8),cantidad_regularizada DECIMAL(28,8),costo_cpp_snapshot DECIMAL(28,8))");
DB::statement("CREATE TABLE inventario_traspasos_operaciones(traspaso_id BIGINT,operacion_id BIGINT,etapa VARCHAR(30),PRIMARY KEY(traspaso_id,operacion_id))");


foreach([
 'CREATE TABLE inventario_grupos_motivos(id INTEGER PRIMARY KEY,codigo INTEGER,nombre TEXT,activo INTEGER)',
 'CREATE TABLE inventario_tipos_movimiento(id INTEGER PRIMARY KEY,codigo TEXT,nombre TEXT,naturaleza TEXT,activo INTEGER)',
 'CREATE TABLE inventario_motivos(id INTEGER PRIMARY KEY,codigo INTEGER,grupo_id INTEGER,tipo_movimiento_id INTEGER,nombre TEXT,regla TEXT,politica_cpp TEXT,activo INTEGER,ajuste_rapido INTEGER,requiere_referencia INTEGER,requiere_aprobacion INTEGER,requiere_respaldo INTEGER,revision_tributaria INTEGER,evaluar_aviso_sii INTEGER,indicador_traslado_sii INTEGER)',
 'CREATE TABLE inventario_indicadores_traslado_sii(codigo INTEGER PRIMARY KEY,nombre TEXT)',
 'CREATE TABLE inventario_referencias_sii(codigo INTEGER PRIMARY KEY,nombre TEXT)',
 'CREATE TABLE inventario_operaciones(id INTEGER PRIMARY KEY,sucursal_id INTEGER,numero_interno TEXT UNIQUE,clase TEXT,motivo_id INTEGER,estado_id INTEGER,motivo_codigo_snapshot INTEGER,motivo_nombre_snapshot TEXT,regla_snapshot TEXT,politica_cpp_snapshot TEXT,justificacion TEXT,referencia_tipo_documento_id INTEGER,referencia_folio TEXT,referencia_kardex_id INTEGER,indicador_traslado_sii INTEGER,revision_tributaria TEXT,evaluacion_aviso_sii TEXT,token_creacion TEXT UNIQUE,token_confirmacion TEXT UNIQUE,version INTEGER DEFAULT 1,creado_por INTEGER,aprobado_por INTEGER,confirmado_por INTEGER,anulado_por INTEGER,motivo_anulacion TEXT,creado_en TEXT DEFAULT CURRENT_TIMESTAMP,aprobado_en TEXT,confirmado_en TEXT,anulado_en TEXT)',
 'CREATE TABLE inventario_operaciones_detalle(id INTEGER PRIMARY KEY,operacion_id INTEGER,numero_linea INTEGER,producto_id INTEGER,bodega_id INTEGER,cantidad TEXT,delta_disponible TEXT,delta_fisico TEXT,delta_transito TEXT DEFAULT "0",delta_comprometido TEXT DEFAULT "0",kardex_referencia_id INTEGER,kardex_id INTEGER,costo_unitario_snapshot TEXT)',
 'CREATE TABLE inventario_operaciones_adjuntos(id INTEGER PRIMARY KEY,operacion_id INTEGER NOT NULL,nombre VARCHAR(190) NOT NULL,mime VARCHAR(100) NOT NULL,contenido MEDIUMBLOB NOT NULL,sha256 CHAR(64) NOT NULL,creado_por INTEGER NOT NULL,creado_en TEXT DEFAULT CURRENT_TIMESTAMP)',
 'CREATE TABLE inventario_operaciones_historial(id INTEGER PRIMARY KEY,operacion_id INTEGER,estado_anterior_id INTEGER,estado_nuevo_id INTEGER,usuario_id INTEGER,accion TEXT,observaciones TEXT)',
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

DB::statement("ALTER TABLE estados ADD nombre VARCHAR(100) NULL");
DB::statement("ALTER TABLE bodegas ADD nombre VARCHAR(100) NOT NULL DEFAULT 'Bodega CI'");
DB::statement("ALTER TABLE kardex ADD movimiento_reversado_id BIGINT NULL");
DB::statement("ALTER TABLE tipo_documentos ADD codigo VARCHAR(60) NULL UNIQUE, ADD documento_venta TINYINT DEFAULT 0, ADD disponible_pos TINYINT DEFAULT 0, ADD documento_electronico TINYINT DEFAULT 0, ADD dias_vencimiento INT DEFAULT 0");
DB::table('usuarios')->insert(['id'=>2,'rol_id'=>1,'activo'=>1]);
DB::table('tokens_acceso')->insert(['id'=>2,'usuario_id'=>2,'expira_en'=>now()->addHour()]);
DB::table('sesiones_sucursales')->insert(['token_acceso_id'=>2,'sucursal_id'=>1]);
DB::table('usuarios_sucursales')->insert(['usuario_id'=>2,'sucursal_id'=>1,'activo'=>1]);
DB::table('modulos')->insert(['id'=>8,'codigo'=>'INVENTARIO_OPERACION','activo'=>1]);
foreach(['INV_BORRADOR','INV_PEND_APROBACION','INV_APROBADA','INV_CONFIRMADA','INV_ANULADA','INV_REVERSADA'] as $i=>$code){
    DB::table('estados')->insert(['id'=>$i+8,'codigo'=>$code,'nombre'=>$code,'activo'=>1]);
    DB::table('modulos_estados')->insert(['modulo_id'=>8,'estado_id'=>$i+8,'activo'=>1]);
}
DB::table('inventario_grupos_motivos')->insert([['id'=>1,'codigo'=>100,'nombre'=>'Ajustes','activo'=>1],['id'=>2,'codigo'=>600,'nombre'=>'Devoluciones','activo'=>1]]);
DB::table('inventario_tipos_movimiento')->insert(['id'=>1,'codigo'=>'SALIDA','nombre'=>'Salida','naturaleza'=>'SALIDA','activo'=>1]);
foreach([[102,1,'AJUSTE_NEGATIVO','VIGENTE',0,null],[602,2,'DEVOLUCION_PROVEEDOR','ESPECIFICA',1,7]] as [$code,$group,$rule,$cpp,$ref,$indicator]){
    DB::table('inventario_motivos')->insert(['id'=>$code,'codigo'=>$code,'grupo_id'=>$group,'tipo_movimiento_id'=>1,'nombre'=>$rule,'regla'=>$rule,'politica_cpp'=>$cpp,'activo'=>1,'ajuste_rapido'=>0,'requiere_referencia'=>$ref,'requiere_aprobacion'=>1,'requiere_respaldo'=>1,'revision_tributaria'=>1,'evaluar_aviso_sii'=>0,'indicador_traslado_sii'=>$indicator]);
}
DB::table('tipo_documentos')->insert(['id'=>11,'codigo'=>'DEVOLUCION_INVENTARIO','codigo_sii'=>null,'documento_compra'=>0,'activo'=>1,'familia'=>'INTERNO','nombre'=>'Devolucion de inventario']);
$adj=$app->make(\App\Http\Controllers\AjustesGeneralesControlador::class);
$dev=$app->make(\App\Http\Controllers\DevolucionesInventarioControlador::class);
check($dev->capacidades(req())->getData(true)['habilitado']===false,'Guardas cerradas');
config(['devoluciones.escrituras'=>true,'devoluciones.historial_verificado'=>true,'devoluciones.referencias_verificadas'=>true,'devoluciones.integracion_comercial_verificada'=>true,'devoluciones.aislamiento_verificado'=>true,'devoluciones.clase_operacion'=>'AJUSTE','devoluciones.tipo_documento_interno'=>11,'devoluciones.contratos'=>[602=>['regla'=>'DEVOLUCION_PROVEEDOR','indicador'=>7,'valorizacion'=>'ESPECIFICA_CPP_RESIDUAL']],'devoluciones.origenes_verificados'=>[602=>['origen'=>'COMPRA_DISPONIBLE']]]);
check($dev->capacidades(req())->getData(true)['motivos']===[602],'Contrato CI');
function uploadReq(array $data,string $bytes,string $name='acta.pdf',int $user=1):Request {
 $tmp=tempnam(sys_get_temp_dir(),'ajuste-ci-');file_put_contents($tmp,$bytes);
 register_shutdown_function(fn()=>@unlink($tmp));
 $r=Request::create('/','POST',$data,[],['respaldos'=>[new \Illuminate\Http\UploadedFile($tmp,$name,null,null,true)]]);
 $r->setUserResolver(fn()=>(object)['id'=>$user]);$r->attributes->set('id_token_acceso',$user);return $r;
}
$pdf="%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
function val($r):array{return $r->getData(true);}
function approvedOperation($ctrl,array $data,string $pdf):int {
    $id=(int)val($ctrl->crear(uploadReq($data+['justificacion'=>'Operacion cruzada compra CI','token_creacion'=>(string)Str::uuid()],$pdf)))['id'];
    $ctrl->aprobar(req(['version'=>1,'motivo'=>'Respaldo revisado CI'],2),$id);
    return $id;
}
function assertBalance(string $qty,string $cpp,string $last):void{
    $s=DB::table('stock')->where('producto_id',1)->where('bodega_id',1)->first();
    $p=DB::table('productos')->where('id',1)->first();
    check(BigDecimal::of($s->disponible)->isEqualTo($qty)&&BigDecimal::of($s->cantidad_fisica)->isEqualTo($qty)&&BigDecimal::of($s->transito)->isZero()&&BigDecimal::of($s->comprometido)->isZero(),'Balance fisico exacto');
    check(BigDecimal::of($p->costo_promedio_ponderado)->isEqualTo($cpp)&&BigDecimal::of($p->costo_neto)->isEqualTo($last),'CPP y ultimo costo exactos');
}
function assertPurchase(int $rid,int $oc):void {
    $r=DB::table('recepciones')->where('id',$rid)->first();
    check((int)$r->estado_id===2&&(int)$r->stock_aplicado===1&&(int)DB::table('ordenes_compra')->where('id',$oc)->value('estado_id')===2&&(int)DB::table('compras')->where('id',$r->compra_id)->value('estado_id')===2,'Compra cerrada');
    check(DB::table('libro_compras')->where('compra_id',$r->compra_id)->count()===1,'Libro unico');
    check(DB::table('kardex')->where('origen_tipo','RECEPCION')->whereIn('origen_detalle_id',DB::table('recepcion_detalle')->where('recepcion_id',$rid)->select('id'))->count()===1,'Un Kardex de compra');
}
function assertOp(int $id,bool $done):void{
    $o=DB::table('inventario_operaciones')->where('id',$id)->first();
    $l=DB::table('inventario_operaciones_detalle')->where('operacion_id',$id)->first();
    check((int)$o->estado_id===($done?11:10)&&(int)$o->version===($done?3:2)&&($o->token_confirmacion!==null)===$done&&($l->kardex_id!==null)===$done,'Operacion atomica');
    check(DB::table('kardex')->where('origen_tipo','AJUSTE_INVENTARIO')->where('origen_detalle_id',$l->id)->count()===($done?1:0),'Kardex operacion unico');
    check(DB::table('inventario_operaciones_historial')->where('operacion_id',$id)->where('accion','CONFIRMAR')->count()===($done?1:0),'Historial unico');
}

use App\Http\Controllers\ConsolidacionesControlador as Consolidaciones;
DB::statement("ALTER TABLE recepciones ADD total_descuentos DECIMAL(28,8) NOT NULL DEFAULT 0");
DB::statement("ALTER TABLE recepcion_detalle ADD descuento DECIMAL(28,8) NOT NULL DEFAULT 0");
DB::statement("CREATE TABLE recepciones_consolidadas(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,numero_interno VARCHAR(60) NOT NULL UNIQUE,sucursal_id BIGINT NULL,orden_compra_id BIGINT UNSIGNED,proveedor_id BIGINT UNSIGNED NOT NULL,bodega_id BIGINT UNSIGNED NOT NULL,recepcion_tipo TINYINT NOT NULL,estado_id BIGINT UNSIGNED NOT NULL,fecha_consolidacion DATETIME NULL,cantidad_recepciones SMALLINT UNSIGNED NOT NULL DEFAULT 0,subtotal_neto DECIMAL(28,8) NOT NULL DEFAULT 0,total_descuentos DECIMAL(28,8) NOT NULL DEFAULT 0,total_exento DECIMAL(28,8) NOT NULL DEFAULT 0,total_iva DECIMAL(28,8) NOT NULL DEFAULT 0,otros_impuestos DECIMAL(28,8) NOT NULL DEFAULT 0,total DECIMAL(28,8) NOT NULL DEFAULT 0,token_confirmacion CHAR(36) UNIQUE,observaciones TEXT,creado_por BIGINT UNSIGNED,consolidado_por BIGINT UNSIGNED)");
DB::statement("CREATE TABLE recepciones_consolidadas_detalle(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,recepcion_consolidada_id BIGINT UNSIGNED NOT NULL,numero_linea SMALLINT UNSIGNED NOT NULL,producto_id BIGINT UNSIGNED NOT NULL,detalle_orden_compra_id BIGINT UNSIGNED,cantidad_documentada DECIMAL(28,8) NOT NULL DEFAULT 0,cantidad_recibida DECIMAL(28,8) NOT NULL DEFAULT 0,cantidad_aceptada DECIMAL(28,8) NOT NULL DEFAULT 0,cantidad_rechazada DECIMAL(28,8) NOT NULL DEFAULT 0,costo_unitario_neto_ponderado DECIMAL(28,8) NOT NULL DEFAULT 0,descuento DECIMAL(28,8) NOT NULL DEFAULT 0,monto_neto DECIMAL(28,8) NOT NULL DEFAULT 0,monto_exento DECIMAL(28,8) NOT NULL DEFAULT 0,monto_iva DECIMAL(28,8) NOT NULL DEFAULT 0,total DECIMAL(28,8) NOT NULL DEFAULT 0,UNIQUE KEY uq_cd(recepcion_consolidada_id,numero_linea))");
DB::table('modulos')->insert(['id'=>4,'codigo'=>'CONSOLIDACION_RECEPCION','activo'=>1]);
DB::table('estados')->insert(['id'=>7,'codigo'=>'CONSOLIDADA','activo'=>1]);
foreach([1,7,3] as $eid)DB::table('modulos_estados')->insert(['modulo_id'=>4,'estado_id'=>$eid,'activo'=>1]);
DB::table('tipo_documentos')->insert(['id'=>10,'codigo'=>'CONSOLIDACION_RECEPCION','codigo_sii'=>0,'familia'=>'INTERNO','activo'=>1,'documento_compra'=>1,'nombre'=>'Consolidacion CI']);
$con=new Consolidaciones();

function stockCI(): array {
    $s=DB::table('stock')->where('producto_id',1)->where('bodega_id',1)->first();
    $p=DB::table('productos')->where('id',1)->first();
    return ['a'=>BigDecimal::of($s->disponible),'t'=>BigDecimal::of($s->transito),'f'=>BigDecimal::of($s->cantidad_fisica),'m'=>BigDecimal::of($s->comprometido),'cpp'=>BigDecimal::of($p->costo_promedio_ponderado),'last'=>BigDecimal::of($p->costo_neto)];
}
function balanceCI(string $a,string $t,string $f,string $cpp,string $last):void {
    $s=stockCI();
    foreach(compact('a','t','f','cpp','last') as $k=>$v)check($s[$k]->isEqualTo($v),'Saldo '.$k.' esperado '.$v.' recibido '.$s[$k]);
    check($s['m']->isZero()&&$s['f']->isEqualTo($s['a']->plus($s['t']))&&!$s['a']->isNegative()&&!$s['t']->isNegative(),'Ecuacion fisica');
}
function prepareCon($c,$con,array $payload,int $oc,int $each,int $cost):array {
    orderCI($oc,(string)(2*$each),(string)$cost);
    $ids=[];
    $prior=stockCI();
    for($i=1;$i<=2;$i++){
        $net=$each*$cost;
        check($net*119%100===0,'Total fixture exacto');
        $rid=draftCI($c,$payload,$oc,"CI-H3-$oc-$i",(string)$each,(string)$each,(string)$cost,(string)$net,(string)intdiv($net*119,100));
        $rv=val($c->revisar(req(),$rid));
        check($rv['resultado_previsto']==='RECEPCIONADA'&&$rv['cierre_directo']===false,'Recepcion parcial cuadrada en transito');
        $c->confirmar(req(confirmPayload($rv)),$rid);
        $ids[]=$rid;
    }
    $post=stockCI();
    check($post['a']->isEqualTo($prior['a'])&&$post['t']->isEqualTo($prior['t']->plus(2*$each))&&$post['f']->isEqualTo($prior['f']->plus(2*$each))&&$post['cpp']->isEqualTo($prior['cpp']),'Solo ingreso a transito');
    check((int)DB::table('ordenes_compra')->where('id',$oc)->value('estado_id')===1,'OC abierta antes de consolidar');
    $cid=(int)val($con->crear(req(['orden_compra_id'=>$oc,'recepciones'=>$ids])))['id'];
    $view=val($con->ver(req(),$cid));
    check($view['cierre_habilitado']&&!$view['requiere_aceptacion'],'Consolidacion cuadrada');
    $sources=DB::table('kardex')->where('origen_tipo','RECEPCION')->whereIn('origen_detalle_id',DB::table('recepcion_detalle')->whereIn('recepcion_id',$ids)->select('id'))->orderBy('id')->get()->map(fn($r)=>(array)$r)->all();
    check(count($sources)===2&&array_unique(array_column($sources,'operacion_codigo'))===['ENTRADA_TRANSITO'],'Origenes reales en transito');
    return [$cid,$ids,['huella'=>$view['huella'],'token_confirmacion'=>(string)Str::uuid()],$sources];
}
function assertCon(int $cid,int $oc,array $ids,array $sources,string $token):void {
    $co=DB::table('recepciones_consolidadas')->where('id',$cid)->first();
    check((int)$co->estado_id===7&&$co->token_confirmacion===$token&&$co->consolidado_por!==null&&(int)DB::table('ordenes_compra')->where('id',$oc)->value('estado_id')===2,'Cierre unico y OC recepcionada');
    check(DB::table('recepciones')->whereIn('id',$ids)->where('recepcion_consolidada_id',$cid)->where('estado_id',2)->where('stock_aplicado',1)->count()===2,'Recepciones vinculadas');
    foreach($ids as $rid){
        $purchase=DB::table('recepciones')->where('id',$rid)->value('compra_id');
        check(DB::table('libro_compras')->where('compra_id',$purchase)->count()===1,'Libro sin duplicidad');
    }
    $now=DB::table('kardex')->whereIn('id',array_column($sources,'id'))->orderBy('id')->get()->map(fn($r)=>(array)$r)->all();
    check($now===$sources,'Entradas de transito intactas');
    $moves=DB::table('kardex')->where('origen_tipo','CONSOLIDACION_RECEPCION')->whereIn('origen_detalle_id',DB::table('recepciones_consolidadas_detalle')->where('recepcion_consolidada_id',$cid)->select('id'))->get();
    check($moves->count()===1,'Un Kardex de consolidacion');
    $k=$moves->first();$q=BigDecimal::of($k->cantidad_documento);
    check($k->operacion_codigo==='CONSOLIDAR_TRANSITO'&&(int)$k->tipo_documento_id===10&&$k->folio_documento===$co->numero_interno&&BigDecimal::of($k->cantidad_actual)->minus($k->cantidad_anterior)->isEqualTo($q)&&BigDecimal::of($k->transito_anterior)->minus($k->transito_actual)->isEqualTo($q)&&BigDecimal::of($k->fisico_actual)->isEqualTo($k->fisico_anterior),'Liberacion sin duplicar fisico');
    check(DB::table('registros_auditoria')->where('tipo_entidad','recepciones_consolidadas')->where('entidad_id',$cid)->where('accion','CONFIRMAR_CONSOLIDACION')->count()===1,'Auditoria unica');
    check(DB::table('solicitudes_regularizacion')->where('recepcion_consolidada_id',$cid)->count()===0,'Sin solicitudes en compra cuadrada');
}



// Casos nuevos, con controladores reales y documentos sintéticos.
DB::statement("ALTER TABLE proveedores ADD nombre VARCHAR(190) NULL, ADD correo_electronico VARCHAR(190) NULL");
DB::table('proveedores')->where('id',1)->update(['nombre'=>'Proveedor CI','correo_electronico'=>'']);
DB::statement("ALTER TABLE compras_detalle ADD descuento DECIMAL(28,8) NOT NULL DEFAULT 0, ADD recargo DECIMAL(28,8) NOT NULL DEFAULT 0");
DB::table('tipo_documentos')->insert([
    ['id'=>12,'codigo'=>'NC_CI','codigo_sii'=>61,'familia'=>'FACTURA','activo'=>1,'documento_compra'=>1,'nombre'=>'Nota credito CI'],
    ['id'=>13,'codigo'=>'ND_CI','codigo_sii'=>56,'familia'=>'FACTURA','activo'=>1,'documento_compra'=>1,'nombre'=>'Nota debito CI']]);
DB::table('bodegas')->insert(['id'=>2,'activo'=>1,'nombre'=>'Bodega 2 CI']);
DB::table('inventario_bodegas_sucursales')->insert(['bodega_id'=>2,'sucursal_id'=>1]);

use App\Services\DistribucionRecepcionCompra as Distribution;
check(DB::selectOne('SELECT DATABASE() AS db')->db==='rutahyd_v109g16b_ci','Aislamiento de conexión');
check(!Distribution::habilitado(),'Guarda cerrada de rechazo');
$dist=new Distribution();
reject(fn()=>$dist->capturar('10',['cantidad_rechazada'=>'2','motivo_rechazo'=>'Dañado','rechazo_entregado'=>true]),409);
foreach(explode(';',preg_replace('/^--.*$/m','',file_get_contents(dirname(__DIR__).'/database/espanol/53_rechazos_recepcion_ddl.sql'))) as $stmt){
 if(trim($stmt)!=='')DB::statement(trim($stmt));
}
config(['recepciones_rechazo.habilitado'=>true]);
function eq12($actual,string $expected,string $msg):void{check(BigDecimal::of((string)$actual)->isEqualTo($expected),$msg.': '.$actual);}
function rejectPayload12(array $p,int $oc,string $folio,int $doc,int $rec,int $reject,int $cost):array{
 $net=$doc*$cost;$p['orden_compra_id']=$oc;$p['folio']=$folio;$p['neto']=(string)$net;$p['total_informado']=(string)intdiv($net*119,100);
 $p['detalles']=[['detalle_orden_compra_id'=>$oc,'cantidad_documentada'=>(string)$doc,'cantidad_recibida'=>(string)$rec,
 'costo_unitario_neto'=>(string)$cost,'confirmar_cero'=>false,'cantidad_rechazada'=>(string)$reject,
 'motivo_rechazo'=>$reject?'Embalaje dañado':null,'rechazo_entregado'=>$reject>0]];
 return $p;
}





use App\Services\AlcanceTraspasoIntersucursal;
use App\Services\LectorBaseValorizadaInventario;
use App\Http\Controllers\TraspasosInventarioControlador;
DB::statement("ALTER TABLE inventario_traspasos MODIFY id BIGINT NOT NULL AUTO_INCREMENT, ADD numero_interno VARCHAR(100) NULL UNIQUE, ADD creado_por BIGINT NULL, ADD creado_en DATETIME DEFAULT CURRENT_TIMESTAMP, ADD guia_despacho_id BIGINT NULL");
DB::statement("ALTER TABLE inventario_traspasos_detalle MODIFY id BIGINT NOT NULL AUTO_INCREMENT");
DB::table('sucursales')->insert(['id'=>2,'codigo'=>'S02','activo'=>1]);
DB::table('inventario_bodegas_sucursales')->where('bodega_id',2)->update(['sucursal_id'=>2]);
foreach([2,3,4] as $uid){
 if($uid!==2){
  DB::table('usuarios')->insert(['id'=>$uid,'rol_id'=>1,'activo'=>1]);
  DB::table('tokens_acceso')->insert(['id'=>$uid,'usuario_id'=>$uid,'expira_en'=>now()->addHour()]);
  DB::table('usuarios_sucursales')->insert(['usuario_id'=>$uid,'sucursal_id'=>2,'activo'=>1]);
  DB::table('sesiones_sucursales')->insert(['token_acceso_id'=>$uid,'sucursal_id'=>2]);
 }
}
DB::table('inventario_grupos_motivos')->insert(['id'=>7,'codigo'=>700,'nombre'=>'Especiales CI','activo'=>1]);
DB::table('inventario_tipos_movimiento')->insert(['id'=>5,'codigo'=>'TRASLADO','nombre'=>'Traslado','naturaleza'=>'TRASLADO','activo'=>1]);
DB::table('inventario_motivos')->insert(['id'=>709,'codigo'=>709,'grupo_id'=>7,'tipo_movimiento_id'=>5,'nombre'=>'Traspaso CI','regla'=>'TRASPASO_INTERNO','politica_cpp'=>'CONSERVAR','activo'=>1,'ajuste_rapido'=>0,'requiere_referencia'=>0,'requiere_aprobacion'=>1,'requiere_respaldo'=>0,'revision_tributaria'=>0,'evaluar_aviso_sii'=>0,'indicador_traslado_sii'=>5]);
config(['compras_multisucursal.habilitado'=>true]);
$tr=new TraspasosInventarioControlador();
$gate=new AlcanceTraspasoIntersucursal();
check(!$gate->habilitado(),'Guarda cerrada');
function purchase16($c,array $payload,int $oc,int $sid,int $uid,int $qty,int $cost):int{
 orderCI($oc,(string)$qty,(string)$cost);
 DB::table('ordenes_compra')->where('id',$oc)->update(['sucursal_id'=>$sid]);
 $p=rejectPayload12($payload,$oc,'G16-'.$oc,$qty,$qty,0,$cost);$p['bodega_id']=$sid;
 $id=(int)val($c->crear(req($p,$uid)))['id'];
 $v=val($c->revisar(req([],$uid),$id));check($v['cierre_directo'],'Compra directa');
 $c->confirmar(req(confirmPayload($v),$uid),$id);return $id;
}
purchase16($c,$payload,2,1,1,8,400);

DB::statement('ALTER TABLE tokens_acceso ADD hash_token CHAR(64) NULL');
DB::statement('CREATE TABLE permisos(id BIGINT PRIMARY KEY,codigo VARCHAR(100))');
DB::statement('CREATE TABLE roles_permisos(rol_id BIGINT,permiso_id BIGINT,PRIMARY KEY(rol_id,permiso_id))');
foreach(['ver','gestionar','aprobar','confirmar','anular'] as $i=>$action){
 DB::table('permisos')->insert(['id'=>$i+1,'codigo'=>'inventario.operaciones.'.$action]);
 DB::table('roles_permisos')->insert(['rol_id'=>1,'permiso_id'=>$i+1]);
}
DB::table('sucursales')->insert(['id'=>3,'codigo'=>'S03','activo'=>1]);
DB::table('usuarios')->insert(['id'=>5,'rol_id'=>1,'activo'=>1]);
DB::table('tokens_acceso')->insert(['id'=>5,'usuario_id'=>5,'expira_en'=>now()->addHour()]);
DB::table('usuarios_sucursales')->insert(['usuario_id'=>5,'sucursal_id'=>3,'activo'=>1]);
DB::table('sesiones_sucursales')->insert(['token_acceso_id'=>5,'sucursal_id'=>3]);
config(['rutahd.jwt_secret'=>str_repeat('ci-g16b-secret-',4),'rutahd.jwt_issuer'=>'ci-g16b','rutahd.jwt_audience'=>'ci-g16b']);
$tokens=[];
foreach(range(1,5) as $uid){
 $jti=hash('sha256','ci-g16b-'.$uid);
 DB::table('tokens_acceso')->where('id',$uid)->update(['hash_token'=>hash('sha256',$jti)]);
 $tokens[$uid]=\Firebase\JWT\JWT::encode(['iss'=>config('rutahd.jwt_issuer'),'aud'=>config('rutahd.jwt_audience'),'sub'=>(string)$uid,'jti'=>$jti,'iat'=>time()-2,'nbf'=>time()-2,'exp'=>time()+600],config('rutahd.jwt_secret'),'HS256');
}
function http16b(string $method,string $uri,int $uid,int $status,array $payload=[]){
 global $app,$tokens;
 $headers=['HTTP_ACCEPT'=>'application/json','CONTENT_TYPE'=>'application/json'];
 if($uid)$headers['HTTP_AUTHORIZATION']='Bearer '.$tokens[$uid];
 $req=Request::create('/api/v1/inventario/traspasos'.$uri,$method,[],[],[],$headers,json_encode($payload,JSON_THROW_ON_ERROR));
 $kernel=$app->make(\Illuminate\Contracts\Http\Kernel::class);
 $res=$kernel->handle($req);$kernel->terminate($req,$res);
 check($res->getStatusCode()===$status,"HTTP $method $uri uid=$uid esperado=$status recibido=".$res->getStatusCode().' '.substr((string)$res->getContent(),0,300));
 if(str_contains((string)$res->headers->get('Content-Type'),'application/pdf'))return $res->getContent();
 return json_decode($res->getContent(),true,512,JSON_THROW_ON_ERROR);
}
$input=['bodega_origen_id'=>1,'bodega_destino_id'=>2,'modalidad'=>'DESPACHO_RECEPCION','items'=>[['producto_id'=>1,'cantidad'=>'4']],'justificacion'=>'Traspaso intersucursal HTTP CI','token_creacion'=>(string)Str::uuid()];
http16b('GET','',0,401);
http16b('POST','',1,409,$input);
config(['traspasos.escrituras'=>true,'traspasos_intersucursal.habilitado'=>true,'traspasos_intersucursal.pares_recinto_verificados'=>[['sucursal_origen'=>1,'sucursal_destino'=>2,'origen'=>1,'destino'=>2]]]);
$x=http16b('GET','/bodegas',1,200);check(count($x['bodegas'])===1&&count($x['destinos_intersucursal'])===1&&(int)$x['destinos_intersucursal'][0]['destino']===2,'Destino autorizado');
$x=http16b('GET','/bodegas',3,200);check(count($x['bodegas'])===1&&$x['destinos_intersucursal']===[],'No catálogo ajeno');
check(http16b('GET','',1,200)['creacion_habilitada']===true&&http16b('GET','',3,200)['creacion_habilitada']===false,'Capacidad direccional');
http16b('POST','',1,409,array_replace($input,['modalidad'=>'INMEDIATO']));
http16b('POST','',3,409,$input);
$tid=(int)http16b('POST','',1,201,$input)['id'];
check(http16b('GET','/'.$tid,1,200)['puede_despachar']===true,'Origen habilitado');
http16b('GET','/'.$tid,3,404);http16b('GET','/'.$tid.'/pdf',3,404);http16b('GET','/'.$tid,5,404);
$ap=['version'=>1,'motivo'=>'Aprobación CI'];
http16b('POST','/'.$tid.'/aprobar',1,409,$ap);
http16b('POST','/'.$tid.'/aprobar',3,404,$ap);
DB::table('roles_permisos')->where('permiso_id',3)->delete();
http16b('POST','/'.$tid.'/aprobar',2,403,$ap);
DB::table('roles_permisos')->insert(['rol_id'=>1,'permiso_id'=>3]);
http16b('POST','/'.$tid.'/aprobar',2,200,$ap);
$cp=['version'=>2,'token_confirmacion'=>(string)Str::uuid()];
http16b('POST','/'.$tid.'/despachar',2,200,$cp);
$x=http16b('GET','/'.$tid,3,200);
check($x['rol_sucursal']==='DESTINO'&&$x['puede_recibir']===true&&$x['puede_despachar']===false&&$x['operaciones']===[],'Destino no ve operaciones privadas de origen');
check(!str_contains(json_encode($x),'token_confirmacion')&&!str_contains(json_encode($x),'token_creacion'),'Tokens privados');
check(http16b('GET','',3,200)['total']===1&&http16b('GET','',5,200)['total']===0,'Listados aislados');
check(str_starts_with(http16b('GET','/'.$tid.'/pdf',3,200),'%PDF-'),'PDF destino');
http16b('GET','/'.$tid.'/pdf',5,404);
echo "V109G16B_HTTP_DESPACHO_OK\n";
$rec=['items'=>[['producto_id'=>1,'cantidad'=>'4']],'justificacion'=>'Recepción HTTP CI','token_creacion'=>(string)Str::uuid()];
http16b('POST','/'.$tid.'/recepciones',1,404,$rec);
$op=(int)http16b('POST','/'.$tid.'/recepciones',3,201,$rec)['operacion_id'];
http16b('POST','/'.$tid.'/recepciones/'.$op.'/aprobar',3,409,$ap);
http16b('POST','/'.$tid.'/recepciones/'.$op.'/aprobar',2,404,$ap);
http16b('POST','/'.$tid.'/recepciones/'.$op.'/aprobar',4,200,$ap);
$cp=['version'=>2,'token_confirmacion'=>(string)Str::uuid()];
http16b('POST','/'.$tid.'/recepciones/'.$op.'/confirmar',4,200,$cp);
http16b('POST','/'.$tid.'/recepciones/'.$op.'/confirmar',4,200,$cp);
$x=http16b('GET','/'.$tid,1,200);
check($x['rol_sucursal']==='ORIGEN'&&$x['puede_recibir']===false&&$x['traspaso']['estado_traspaso']==='RECIBIDO'&&count($x['operaciones'])===1,'Origen no ve operaciones privadas de destino');
check(DB::table('kardex')->where('operacion_codigo','TRASPASO_RECEPCION')->count()===1,'Idempotencia HTTP');
eq12(DB::table('stock')->where('producto_id',1)->where('bodega_id',2)->value('disponible'),'4','Disponible destino');
config(['traspasos_intersucursal.habilitado'=>false]);
http16b('POST','/'.$tid.'/recepciones/'.$op.'/confirmar',4,409,$cp);
check(http16b('GET','/'.$tid,3,200)['escrituras_habilitadas']===false,'Consulta histórica con guarda cerrada');
echo "V109G16B_HTTP_RECEPCION_OK\n";
// El flujo HTTP anterior consume la ventana throttle:20,1.
// Avanzar exclusivamente el reloj del fixture; no desactivar middleware ni modificar límites.
\Illuminate\Support\Carbon::setTestNow(now()->addSeconds(61));
// Nuevo caso local: el cambio de etapa no debe romper el contrato existente.
DB::table('bodegas')->insert(['id'=>3,'activo'=>1,'nombre'=>'Bodega local CI']);
DB::table('inventario_bodegas_sucursales')->insert(['bodega_id'=>3,'sucursal_id'=>1]);
config(['traspasos.pares_recinto_verificados'=>[['sucursal'=>1,'origen'=>1,'destino'=>3]]]);
$local=array_replace($input,['bodega_destino_id'=>3,'modalidad'=>'INMEDIATO','token_creacion'=>(string)Str::uuid(),'items'=>[['producto_id'=>1,'cantidad'=>'1']]]);
$lid=(int)http16b('POST','',1,201,$local)['id'];
http16b('POST','/'.$lid.'/aprobar',2,200,$ap);
http16b('POST','/'.$lid.'/confirmar',2,200,['version'=>2,'token_confirmacion'=>(string)Str::uuid()]);
$x=http16b('GET','/'.$lid,1,200);check($x['rol_sucursal']==='LOCAL'&&$x['puede_despachar']&&$x['puede_recibir']&&$x['traspaso']['estado_traspaso']==='RECIBIDO','Contrato local');
http16b('GET','/'.$lid,3,404);
eq12(DB::table('productos')->where('id',1)->value('costo_promedio_ponderado'),'400','CPP conservado');
echo "V109G16B_COMPAT_LOCAL_OK\n";
config(['traspasos.escrituras'=>false,'traspasos.pares_recinto_verificados'=>[],'compras_multisucursal.habilitado'=>false,'recepciones_rechazo.habilitado'=>false,'devoluciones.escrituras'=>false]);
echo "V109G16B_VALIDACION_OK\n";
