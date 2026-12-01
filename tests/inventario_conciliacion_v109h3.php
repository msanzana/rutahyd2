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
check(DB::connection()->getDriverName()==='mysql'&&DB::getDatabaseName()==='rutahyd_v109h3_ci'&&config('app.env')==='testing'&&config('database.connections.mysql.host')==='127.0.0.1','Solo MariaDB CI aislado');
check(DB::selectOne('SELECT DATABASE() AS db')->db==='rutahyd_v109h3_ci','Base incorrecta');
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

// Fixture nuevo: una sucursal, dos bodegas, un SKU. Sin repetir carreras H1/H2/H2B/H2C.
DB::table('bodegas')->insert(['id'=>2,'activo'=>1,'nombre'=>'Segunda bodega CI']);
DB::table('inventario_bodegas_sucursales')->insert(['bodega_id'=>2,'sucursal_id'=>1]);
function directH3($c,array $p,int $oc,int $qty,int $cost,int $bid):int {
    orderCI($oc,(string)$qty,(string)$cost);
    $p['bodega_id']=$bid;$net=$qty*$cost;
    $id=draftCI($c,$p,$oc,'CI-H3-DIRECTA-'.$oc,(string)$qty,(string)$qty,(string)$cost,(string)$net,(string)intdiv($net*119,100));
    $rv=val($c->revisar(req(),$id));
    check($rv['cierre_directo']===true,'H3 origen directo');
    $c->confirmar(req(confirmPayload($rv)),$id);
    return $id;
}
$r1=directH3($c,$payload,2,5,400,1);
$r2=directH3($c,$payload,3,3,600,2);
$kid=(int)DB::table('kardex')->where('folio_documento','CI-H3-DIRECTA-2')->value('id');
[$cid,$ids,$cp,$sources]=prepareCon($c,$con,$payload,4,1,900);
$con->confirmar(req($cp),$cid);
$aid=approvedOperation($adj,['motivo_codigo'=>102,'producto_id'=>1,'bodega_id'=>2,'cantidad'=>'1'],$pdf);
$adj->confirmar(req(['version'=>2,'token_confirmacion'=>(string)Str::uuid()],2),$aid);
$did=approvedOperation($dev,['motivo_codigo'=>602,'producto_id'=>1,'bodega_id'=>1,'cantidad'=>'2','kardex_id'=>$kid],$pdf);
$dev->confirmar(req(['version'=>2,'token_confirmacion'=>(string)Str::uuid()],2),$did);
// Una compra parcial pendiente conserva transito no valorizado.
orderCI(5,'2','700');
$r5=draftCI($c,$payload,5,'CI-H3-TRANSITO','1','1','700','700','833');
$rv=val($c->revisar(req(),$r5));
check($rv['cierre_directo']===false&&$rv['resultado_previsto']==='RECEPCIONADA','H3 transito pendiente');
$c->confirmar(req(confirmPayload($rv)),$r5);
// Solicitud aprobada no confirmada: no debe contaminar inventario ni historial.
$pending=approvedOperation($adj,['motivo_codigo'=>102,'producto_id'=>1,'bodega_id'=>1,'cantidad'=>'1'],$pdf);
echo "V109H3_FIXTURE_OK\n";

final class DiferenciaH3 extends RuntimeException {}
function mustH3(bool $ok,string $code):void {if(!$ok)throw new DiferenciaH3($code);}
function dH3($n):BigDecimal {return BigDecimal::of((string)$n);}
function eqH3($n,BigDecimal $expected,string $code):void {
    mustH3($n!==null&&dH3($n)->isEqualTo($expected),$code);
}
function zeroH3():array {return array_fill_keys(['a','t','m','f'],BigDecimal::zero());}
function totalH3(array $balances):BigDecimal {
    $q=BigDecimal::zero();foreach($balances as $s)$q=$q->plus($s['a'])->plus($s['m']);return $q;
}
/** Oraculo de prueba de solo lectura: no utiliza calculadores productivos de CPP/stock.
 * Alcance cerrado: movimientos simples, un producto, una linea valorizada por compra
 * o consolidacion, transito exclusivamente de compra. No es un auditor productivo.
 */
function reconcileH3():array {
    $round=defined(RoundingMode::class.'::HalfUp')?constant(RoundingMode::class.'::HalfUp'):constant(RoundingMode::class.'::HALF_UP');
    $balances=[1=>zeroH3(),2=>zeroH3()];
    $cpp=BigDecimal::zero();$last=dH3('90');$refs=[];$seen=[];$tokens=[];$docs=[];$count=0;
    $moves=DB::table('kardex')->orderBy('id')->get();
    foreach($moves as $k){
        $count++;$bid=(int)$k->bodega_id;$key=$k->origen_tipo.':'.$k->origen_detalle_id;
        mustH3((int)$k->sucursal_id===1&&(int)$k->producto_id===1&&isset($balances[$bid]),'ATRIBUCION');
        mustH3(!isset($seen[$key])&&!isset($tokens[$k->token_idempotencia])&&$k->token_idempotencia!==null,'DUPLICADO');
        $seen[$key]=$k;$tokens[$k->token_idempotencia]=true;
        $s=$balances[$bid];$beforeQty=totalH3($balances);
        foreach(['a'=>'cantidad','t'=>'transito','m'=>'comprometido','f'=>'fisico'] as $name=>$col)eqH3($k->{$col.'_anterior'},$s[$name],'CADENA_'.$name);
        eqH3($k->cpp_anterior,$cpp,'CPP_ANTERIOR');eqH3($k->ultimo_costo_anterior,$last,'COSTO_ANTERIOR');
        $qty=dH3($k->cantidad_documento);$cost=dH3($k->costo_unitario_neto);
        mustH3($qty->isPositive()&&!$cost->isNegative(),'CANTIDAD_COSTO');
        $code=$k->operacion_codigo;
        if($k->origen_tipo==='RECEPCION'){
            $line=DB::table('recepcion_detalle')->where('id',$k->origen_detalle_id)->first();
            mustH3($line!==null,'RECEPCION_ORIGEN');
            $r=DB::table('recepciones')->where('id',$line->recepcion_id)->first();
            $c=DB::table('compras')->where('id',$r->compra_id)->first();
            $oc=DB::table('ordenes_compra')->where('id',$r->orden_compra_id)->first();
            $cl=DB::table('compras_detalle')->where('id',$line->compra_detalle_id)->first();
            mustH3($r&&$c&&$oc&&$cl&&(int)$r->estado_id===2&&(int)$r->stock_aplicado===1&&$r->token_confirmacion!==null&&(int)$r->sucursal_id===1&&(int)$c->sucursal_id===1&&(int)$oc->sucursal_id===1&&(int)$r->bodega_id===$bid&&(int)$c->estado_id===2&&(int)$c->orden_compra_id===(int)$oc->id&&(int)$cl->compra_id===(int)$c->id&&(int)$line->producto_id===1&&(int)$cl->producto_id===1,'RECEPCION_VINCULO');
            mustH3((int)$k->tipo_documento_id===(int)$c->documento_id&&$k->folio_documento===$c->folio,'RECEPCION_FOLIO');
            eqH3($line->cantidad_aceptada,$qty,'RECEPCION_CANTIDAD');eqH3($line->costo_unitario_neto,$cost,'RECEPCION_COSTO');
            eqH3($cl->cantidad,dH3($line->cantidad_documentada),'COMPRA_CANTIDAD');eqH3($cl->costo_unitario_neto,$cost,'COMPRA_COSTO');
            mustH3(!isset($docs[$c->id]),'COMPRA_DUPLICADA');$docs[$c->id]=[$c,$r];
            if($code==='ENTRADA_DIRECTA'){
                mustH3((int)$k->tipo_movimiento===1&&(int)$oc->estado_id===2&&$r->recepcion_consolidada_id===null,'DIRECTA_ESTADO');
                $s['a']=$s['a']->plus($qty);$s['f']=$s['f']->plus($qty);
                $cpp=$beforeQty->multipliedBy($cpp)->plus($qty->multipliedBy($cost))->dividedBy($beforeQty->plus($qty),8,$round);
                $last=$cost->toScale(4,$round);
                $refs[$k->id]=['qty'=>$qty,'cost'=>$cost,'bid'=>$bid,'doc'=>$k->tipo_documento_id,'folio'=>$k->folio_documento,'used'=>BigDecimal::zero()];
            }elseif($code==='ENTRADA_TRANSITO'){
                mustH3((int)$k->tipo_movimiento===3,'TRANSITO_TIPO');
                if($r->recepcion_consolidada_id===null)mustH3((int)$oc->estado_id===1,'TRANSITO_OC');
                $s['t']=$s['t']->plus($qty);$s['f']=$s['f']->plus($qty);
            }else{throw new DiferenciaH3('RECEPCION_NO_SOPORTADA');}
        }elseif($k->origen_tipo==='CONSOLIDACION_RECEPCION'){
            $l=DB::table('recepciones_consolidadas_detalle')->where('id',$k->origen_detalle_id)->first();
            mustH3($l!==null,'CONSOLIDACION_ORIGEN');
            $co=DB::table('recepciones_consolidadas')->where('id',$l->recepcion_consolidada_id)->first();
            mustH3($co&&(int)$co->estado_id===7&&$co->token_confirmacion!==null&&(int)$co->sucursal_id===1&&(int)$co->bodega_id===$bid&&(int)$l->producto_id===1&&$code==='CONSOLIDAR_TRANSITO'&&(int)$k->tipo_movimiento===1&&(int)$k->tipo_documento_id===10&&$k->folio_documento===$co->numero_interno,'CONSOLIDACION_VINCULO');
            mustH3((int)DB::table('ordenes_compra')->where('id',$co->orden_compra_id)->value('estado_id')===2,'CONSOLIDACION_OC');
            $parts=DB::table('recepcion_detalle as d')->join('recepciones as r','r.id','=','d.recepcion_id')->where('r.recepcion_consolidada_id',$co->id)->where('d.producto_id',1)->where('d.detalle_orden_compra_id',$l->detalle_orden_compra_id)->get(['d.*','r.bodega_id','r.orden_compra_id']);
            $sum=BigDecimal::zero();$value=BigDecimal::zero();
            foreach($parts as $part){
                $entry=$seen['RECEPCION:'.$part->id]??null;
                mustH3($entry&&$entry->operacion_codigo==='ENTRADA_TRANSITO'&&(int)$part->bodega_id===$bid&&(int)$part->orden_compra_id===(int)$co->orden_compra_id,'CONSOLIDACION_ENTRADA');
                $n=dH3($part->cantidad_aceptada);$sum=$sum->plus($n);$value=$value->plus($n->multipliedBy(dH3($part->costo_unitario_neto)));
            }
            mustH3($parts->count()===2&&$sum->isEqualTo($qty),'CONSOLIDACION_CANTIDAD');
            eqH3($l->cantidad_aceptada,$qty,'CONSOLIDACION_DETALLE');
            eqH3($l->costo_unitario_neto_ponderado,$value->dividedBy($qty,8,$round),'CONSOLIDACION_COSTO');
            mustH3($cost->isEqualTo($value->dividedBy($qty,8,$round)),'CONSOLIDACION_KARDEX_COSTO');
            $s['a']=$s['a']->plus($qty);$s['t']=$s['t']->minus($qty);
            $cpp=$beforeQty->multipliedBy($cpp)->plus($value)->dividedBy($beforeQty->plus($qty),8,$round);
            $last=$value->dividedBy($qty,4,$round);
        }elseif($k->origen_tipo==='AJUSTE_INVENTARIO'){
            $l=DB::table('inventario_operaciones_detalle')->where('id',$k->origen_detalle_id)->first();
            mustH3($l!==null,'OPERACION_DETALLE');
            $o=DB::table('inventario_operaciones')->where('id',$l->operacion_id)->first();
            mustH3($o&&(int)$o->estado_id===11&&(int)$o->sucursal_id===1&&(int)$l->bodega_id===$bid&&(int)$l->producto_id===1&&(int)$l->kardex_id===(int)$k->id&&$o->token_confirmacion!==null&&$o->regla_snapshot===$code&&$o->numero_interno===$k->folio_documento&&(int)$k->tipo_movimiento===2,'OPERACION_VINCULO');
            eqH3($l->cantidad,$qty,'OPERACION_CANTIDAD');eqH3($l->costo_unitario_snapshot,$cost,'OPERACION_COSTO');
            eqH3($l->delta_disponible,$qty->negated(),'OPERACION_DELTA');eqH3($l->delta_fisico,$qty->negated(),'OPERACION_FISICO');
            eqH3($l->delta_transito,BigDecimal::zero(),'OPERACION_TRANSITO');eqH3($l->delta_comprometido,BigDecimal::zero(),'OPERACION_COMPROMETIDO');
            mustH3(DB::table('inventario_operaciones_historial')->where('operacion_id',$o->id)->where('accion','CONFIRMAR')->count()===1,'OPERACION_HISTORIAL');
            $s['a']=$s['a']->minus($qty);$s['f']=$s['f']->minus($qty);
            if($code==='AJUSTE_NEGATIVO'){
                mustH3((int)$o->motivo_codigo_snapshot===102&&$o->referencia_kardex_id===null&&$l->kardex_referencia_id===null&&$cost->isEqualTo($cpp),'AJUSTE_CONTRATO');
            }elseif($code==='DEVOLUCION_PROVEEDOR'){
                $ref=$o->referencia_kardex_id;
                mustH3((int)$o->motivo_codigo_snapshot===602&&(int)$o->indicador_traslado_sii===7&&(int)$k->tipo_documento_id===11&&isset($refs[$ref])&&(int)$l->kardex_referencia_id===(int)$ref,'DEVOLUCION_REFERENCIA');
                $x=$refs[$ref];
                mustH3($x['bid']===$bid&&(int)$x['doc']===(int)$o->referencia_tipo_documento_id&&$x['folio']===$o->referencia_folio&&$cost->isEqualTo($x['cost']),'DEVOLUCION_DOCUMENTO');
                $x['used']=$x['used']->plus($qty);
                mustH3(!$x['used']->isGreaterThan($x['qty']),'DEVOLUCION_EXCESO');
                $refs[$ref]=$x;
                mustH3($beforeQty->minus($qty)->isPositive(),'DEVOLUCION_BASE');
                $cpp=$beforeQty->multipliedBy($cpp)->minus($qty->multipliedBy($x['cost']))->dividedBy($beforeQty->minus($qty),8,$round);
            }else{throw new DiferenciaH3('OPERACION_NO_SOPORTADA');}
        }else{throw new DiferenciaH3('ORIGEN_NO_SOPORTADO');}
        foreach($s as $n)mustH3(!$n->isNegative(),'SALDO_NEGATIVO');
        mustH3($s['f']->isEqualTo($s['a']->plus($s['t'])->plus($s['m'])),'ECUACION_FISICA');
        foreach(['a'=>'cantidad','t'=>'transito','m'=>'comprometido','f'=>'fisico'] as $name=>$col)eqH3($k->{$col.'_actual'},$s[$name],'MOVIMIENTO_'.$name);
        eqH3($k->cpp_actual,$cpp,'CPP_MOVIMIENTO');eqH3($k->ultimo_costo_actual,$last,'COSTO_MOVIMIENTO');
        $balances[$bid]=$s;
    }
    // Completitud inversa: no basta con cuadrar los movimientos que existan.
    foreach(DB::table('recepcion_detalle as d')->join('recepciones as r','r.id','=','d.recepcion_id')->where('r.stock_aplicado',1)->get(['d.id','d.cantidad_aceptada']) as $l)
        if(dH3($l->cantidad_aceptada)->isPositive())mustH3(isset($seen['RECEPCION:'.$l->id]),'FALTA_RECEPCION');
    foreach(DB::table('recepciones_consolidadas_detalle as d')->join('recepciones_consolidadas as r','r.id','=','d.recepcion_consolidada_id')->where('r.estado_id',7)->get(['d.id','d.cantidad_aceptada']) as $l)
        if(dH3($l->cantidad_aceptada)->isPositive())mustH3(isset($seen['CONSOLIDACION_RECEPCION:'.$l->id]),'FALTA_CONSOLIDACION');
    foreach(DB::table('inventario_operaciones_detalle as d')->join('inventario_operaciones as o','o.id','=','d.operacion_id')->get(['d.id','d.kardex_id','o.estado_id']) as $l){
        $m=$seen['AJUSTE_INVENTARIO:'.$l->id]??null;
        mustH3((int)$l->estado_id===11?($m&&(int)$m->id===(int)$l->kardex_id):(!$m&&$l->kardex_id===null),'COMPLETITUD_OPERACION');
    }
    $stocks=DB::table('stock')->where('producto_id',1)->get();
    mustH3($stocks->count()===count($balances),'BODEGAS_STOCK');
    foreach($stocks as $row){
        $s=$balances[(int)$row->bodega_id]??null;mustH3($s!==null,'BODEGA_STOCK');
        foreach(['a'=>'disponible','t'=>'transito','m'=>'comprometido','f'=>'cantidad_fisica'] as $key=>$col)eqH3($row->$col,$s[$key],'STOCK_'.$key);
    }
    $p=DB::table('productos')->where('id',1)->first();eqH3($p->costo_promedio_ponderado,$cpp,'CPP_PRODUCTO');eqH3($p->costo_neto,$last,'COSTO_PRODUCTO');
    mustH3(DB::table('libro_compras')->count()===count($docs)&&DB::table('compras')->where('estado_id',2)->count()===count($docs),'LIBRO_COMPLETITUD');
    foreach($docs as $id=>[$c,$r]){
        $l=DB::table('libro_compras')->where('compra_id',$id)->first();
        mustH3($l&&(int)$l->documento_id===(int)$c->documento_id&&$l->folio===$c->folio&&$l->numero_interno===$r->numero_interno&&(int)$l->signo_contable===1&&$l->estado_rcv==='INTERNO_NO_CONCILIADO','LIBRO_IDENTIDAD');
        foreach(['monto_neto'=>'subtotal_neto','monto_exento'=>'total_exento','monto_iva_recuperable'=>'iva_recuperable','monto_iva_no_recuperable'=>'iva_no_recuperable','monto_iva_uso_comun'=>'iva_uso_comun','monto_impuestos_adicionales'=>'otros_impuestos','monto_retenciones'=>'impuestos_retenidos','monto_total'=>'total'] as $to=>$from)eqH3($l->$to,dH3($c->$from),'LIBRO_IMPORTE');
    }
    return ['balances'=>$balances,'cpp'=>$cpp,'last'=>$last,'refs'=>$refs,'moves'=>$count,'docs'=>count($docs),'valor'=>$cpp->multipliedBy(totalH3($balances))];
}
function expectedH3(array $r,int $kid):void{
    foreach([1=>['5','1','0','6'],2=>['2','0','0','2']] as $bid=>$vals)
        foreach(array_combine(['a','t','m','f'],$vals) as $k=>$v)mustH3($r['balances'][$bid][$k]->isEqualTo($v),'ORACULO_'.$bid.'_'.$k);
    mustH3($r['cpp']->isEqualTo('605.71428571')&&$r['last']->isEqualTo('900')&&$r['valor']->isEqualTo('4239.99999997'),'ORACULO_VALOR');
    mustH3($r['moves']===8&&$r['docs']===5,'ORACULO_CONTEOS');
    mustH3($r['refs'][$kid]['qty']->minus($r['refs'][$kid]['used'])->isEqualTo('3'),'ORACULO_REFERENCIA');
}
$r=reconcileH3();expectedH3($r,$kid);
check(val($dev->origen(req(['motivo_codigo'=>602]),$kid))['saldo_solicitable']==='3.00000000','Saldo API contra reconstruccion');
echo "V109H3_CONCILIACION_OK\n";
// Alteraciones artificiales aisladas y revertidas: demostrar capacidad de deteccion.
function corruptH3(string $code,callable $mutation,int $kid):void{
    DB::beginTransaction();
    try{
        $mutation();
        try{reconcileH3();throw new RuntimeException('Inconsistencia no detectada: '.$code);}
        catch(DiferenciaH3 $e){check($e->getMessage()===$code,'Diagnostico esperado '.$code.' recibido '.$e->getMessage());}
    }finally{DB::rollBack();}
    expectedH3(reconcileH3(),$kid);
}
corruptH3('STOCK_a',fn()=>DB::table('stock')->where('bodega_id',1)->update(['disponible'=>'6','cantidad_fisica'=>'7']),$kid);
corruptH3('STOCK_a',fn()=>DB::table('stock')->where('bodega_id',1)->update(['disponible'=>'4','comprometido'=>'1']),$kid);
corruptH3('CADENA_a',fn()=>DB::table('kardex')->where('id',$kid)->update(['cantidad_anterior'=>'1']),$kid);
corruptH3('CPP_MOVIMIENTO',fn()=>DB::table('kardex')->where('id',$kid)->update(['cpp_actual'=>'401']),$kid);
corruptH3('CPP_PRODUCTO',fn()=>DB::table('productos')->where('id',1)->update(['costo_promedio_ponderado'=>'606']),$kid);
corruptH3('LIBRO_IMPORTE',fn()=>DB::table('libro_compras')->where('folio','CI-H3-DIRECTA-2')->update(['monto_total'=>'999']),$kid);
corruptH3('LIBRO_COMPLETITUD',fn()=>DB::table('libro_compras')->where('folio','CI-H3-DIRECTA-2')->delete(),$kid);
corruptH3('DEVOLUCION_DOCUMENTO',fn()=>DB::table('inventario_operaciones')->where('id',$did)->update(['referencia_folio'=>'ALTERADO-CI']),$kid);
echo "V109H3_DETECCION_OK\n";
config(['devoluciones.escrituras'=>false]);
check(val($dev->capacidades(req()))['habilitado']===false,'Guardas finales');
echo "V109H3_CONCILIACION_INTEGRAL_OK\n";
