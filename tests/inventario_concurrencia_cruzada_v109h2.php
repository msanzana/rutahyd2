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
check(config('app.env')==='testing'&&$mysql&&DB::getDatabaseName()==='rutahyd_v109h2_ci'&&config('database.connections.mysql.host')==='127.0.0.1'&&function_exists('pcntl_fork'),'Solo MariaDB CI aislado con pcntl');
if($mysql)check(DB::selectOne('SELECT DATABASE() AS db')->db==='rutahyd_v109h2_ci','Base CI incorrecta');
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
 'CREATE TABLE inventario_operaciones(id INTEGER PRIMARY KEY,sucursal_id INTEGER,numero_interno TEXT UNIQUE,clase TEXT,motivo_id INTEGER,estado_id INTEGER,motivo_codigo_snapshot INTEGER,motivo_nombre_snapshot TEXT,regla_snapshot TEXT,politica_cpp_snapshot TEXT,justificacion TEXT,referencia_tipo_documento_id INTEGER,referencia_folio TEXT,referencia_kardex_id INTEGER,indicador_traslado_sii INTEGER,revision_tributaria TEXT,evaluacion_aviso_sii TEXT,token_creacion TEXT UNIQUE,token_confirmacion TEXT UNIQUE,version INTEGER DEFAULT 1,creado_por INTEGER,aprobado_por INTEGER,confirmado_por INTEGER,anulado_por INTEGER,motivo_anulacion TEXT,creado_en TEXT DEFAULT CURRENT_TIMESTAMP,aprobado_en TEXT,confirmado_en TEXT,anulado_en TEXT)',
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
 'CREATE TABLE tipo_documentos(id INTEGER PRIMARY KEY,codigo VARCHAR(60) UNIQUE,codigo_sii INTEGER UNIQUE,documento_compra INTEGER,activo INTEGER,familia VARCHAR(30),nombre VARCHAR(150),documento_venta INTEGER DEFAULT 0,disponible_pos INTEGER DEFAULT 0,documento_electronico INTEGER DEFAULT 0,dias_vencimiento INTEGER DEFAULT 0,orden INTEGER DEFAULT 110,actualizado_en VARCHAR(60))',
 'CREATE TABLE ordenes_compra(id INTEGER PRIMARY KEY,sucursal_id BIGINT,proveedor_id BIGINT,estado_id BIGINT)',
 'CREATE TABLE detalles_ordenes_compra(id INTEGER PRIMARY KEY,orden_compra_id BIGINT,producto_id BIGINT)',
 'CREATE TABLE compras(id INTEGER PRIMARY KEY,sucursal_id BIGINT,orden_compra_id BIGINT,proveedor_id BIGINT,estado_id BIGINT,documento_id BIGINT,folio VARCHAR(60))',
 'CREATE TABLE recepciones(id INTEGER PRIMARY KEY,sucursal_id BIGINT,bodega_id BIGINT,compra_id BIGINT,orden_compra_id BIGINT,proveedor_id BIGINT,estado_id BIGINT,stock_aplicado INTEGER,token_confirmacion VARCHAR(60),recepcion_consolidada_id BIGINT,recepcion_tipo INTEGER)',
 'CREATE TABLE recepcion_detalle(id INTEGER PRIMARY KEY,recepcion_id BIGINT,producto_id BIGINT,detalle_orden_compra_id BIGINT,presentacion_id BIGINT,unidades_por_presentacion_snapshot DECIMAL(28,8),cantidad_aceptada DECIMAL(28,8),cantidad_recibida DECIMAL(28,8),cantidad_rechazada DECIMAL(28,8),costo_unitario_neto DECIMAL(28,8))'
] as $sql)DB::statement($mysql?$sql:str_replace('DECIMAL(28,8)','TEXT',$sql));
DB::table('estados')->insert(['id'=>20,'codigo'=>'RECEPCIONADA','nombre'=>'Recepcionada','activo'=>1]);
DB::table('tipo_documentos')->insert([['id'=>1,'codigo'=>'FACTURA_CI','codigo_sii'=>33,'documento_compra'=>1,'activo'=>1,'familia'=>'TRIBUTARIO'],['id'=>9,'codigo'=>'CONSOLIDACION_RECEPCION','codigo_sii'=>0,'documento_compra'=>1,'activo'=>1,'familia'=>'INTERNO']]);
DB::table('ordenes_compra')->insert(['id'=>1,'sucursal_id'=>1,'proveedor_id'=>5,'estado_id'=>20]);
DB::table('detalles_ordenes_compra')->insert(['id'=>1,'orden_compra_id'=>1,'producto_id'=>1]);
DB::table('compras')->insert(['id'=>1,'sucursal_id'=>1,'orden_compra_id'=>1,'proveedor_id'=>5,'estado_id'=>20,'documento_id'=>1,'folio'=>'000045']);
DB::table('recepciones')->insert(['id'=>1,'sucursal_id'=>1,'bodega_id'=>1,'compra_id'=>1,'orden_compra_id'=>1,'proveedor_id'=>5,'estado_id'=>20,'stock_aplicado'=>1,'token_confirmacion'=>'CI','recepcion_tipo'=>1]);
DB::table('recepcion_detalle')->insert(['id'=>1,'recepcion_id'=>1,'producto_id'=>1,'detalle_orden_compra_id'=>1,'presentacion_id'=>null,'unidades_por_presentacion_snapshot'=>'1','cantidad_aceptada'=>'4','cantidad_recibida'=>'4','cantidad_rechazada'=>'0','costo_unitario_neto'=>'400']);
DB::table('kardex')->insert(['id'=>10,'sucursal_id'=>1,'producto_id'=>1,'bodega_id'=>1,'tipo_documento_id'=>1,'folio_documento'=>'000045','tipo_movimiento'=>1,'cantidad_anterior'=>'1','cantidad_documento'=>'4','cantidad_actual'=>'5','transito_anterior'=>'1','transito_actual'=>'1','comprometido_anterior'=>'2','comprometido_actual'=>'2','fisico_anterior'=>'4','fisico_actual'=>'8','costo_unitario_neto'=>'400','ultimo_costo_anterior'=>'500','ultimo_costo_actual'=>'500','cpp_anterior'=>'500','cpp_actual'=>'500','origen_tipo'=>'RECEPCION','origen_detalle_id'=>1,'operacion_codigo'=>'ENTRADA_DIRECTA','token_idempotencia'=>(string)Str::uuid()]);
DB::table('inventario_grupos_motivos')->insert(['id'=>60,'codigo'=>600,'nombre'=>'Devoluciones','activo'=>1]);

DB::table('tipo_documentos')->insert(['id'=>11,'codigo'=>'DEVOLUCION_INVENTARIO','codigo_sii'=>null,'documento_compra'=>0,'activo'=>1,'familia'=>'INTERNO','nombre'=>'Devolucion de inventario']);
foreach([[602,'DEVOLUCION_PROVEEDOR','ESPECIFICA',7],[605,'GARANTIA_SALIDA','VIGENTE',null]] as [$code,$rule,$cpp,$indicator])
 DB::table('inventario_motivos')->insert(['id'=>$code,'codigo'=>$code,'grupo_id'=>60,'tipo_movimiento_id'=>3,'nombre'=>$rule,'regla'=>$rule,'politica_cpp'=>$cpp,'activo'=>1,'ajuste_rapido'=>0,'requiere_referencia'=>1,'requiere_aprobacion'=>1,'requiere_respaldo'=>1,'revision_tributaria'=>1,'evaluar_aviso_sii'=>0,'indicador_traslado_sii'=>$indicator]);
$d=$app->make(\App\Http\Controllers\DevolucionesInventarioControlador::class);
$catalog=$app->make(\App\Http\Controllers\TiposDocumentosControlador::class);
check(val($d->capacidades(req()))['habilitado']===false,'Guardas cerradas');
$contracts=[602=>['regla'=>'DEVOLUCION_PROVEEDOR','indicador'=>7,'valorizacion'=>'ESPECIFICA_CPP_RESIDUAL'],605=>['regla'=>'GARANTIA_SALIDA','indicador'=>null]];
config(['devoluciones.escrituras'=>true,'devoluciones.historial_verificado'=>true,'devoluciones.referencias_verificadas'=>true,'devoluciones.integracion_comercial_verificada'=>true,'devoluciones.aislamiento_verificado'=>true,'devoluciones.clase_operacion'=>'AJUSTE','devoluciones.tipo_documento_interno'=>11,'devoluciones.contratos'=>$contracts,'devoluciones.origenes_verificados'=>[602=>['origen'=>'COMPRA_DISPONIBLE'],605=>['origen'=>'COMPRA_DISPONIBLE']]]);

check(val($d->capacidades(req()))['motivos']===[602],'Contrato CI');
/** Dos procesos, conexiones independientes y barrera de arranque. */
function race(array $tasks): array {
    check(count($tasks)===2&&DB::transactionLevel()===0,'Carrera invalida');
    $dir=sys_get_temp_dir().'/rutahyd-h2-'.bin2hex(random_bytes(12));
    check(mkdir($dir,0700),'Directorio CI');
    $children=[];$reaped=[];
    DB::purge();
    try{
        foreach($tasks as $i=>$task){
            $pid=pcntl_fork();
            check($pid>=0,'fork fallo');
            if($pid===0){
                try{
                    DB::purge();
                    $conn=(int)DB::selectOne('SELECT CONNECTION_ID() AS cid')->cid;
                    DB::statement('SET SESSION innodb_lock_wait_timeout=10');
                    file_put_contents("$dir/ready-$i",(string)$conn);
                    $deadline=microtime(true)+20;
                    while(!is_file("$dir/go")){
                        if(microtime(true)>$deadline)throw new RuntimeException('Barrera vencida');
                        usleep(10000);
                    }
                    try{$result=['status'=>200,'data'=>$task()];}
                    catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$result=['status'=>$e->getStatusCode(),'message'=>$e->getMessage()];}
                    catch(\Illuminate\Validation\ValidationException $e){$result=['status'=>422,'message'=>$e->getMessage()];}
                    $result['connection']=$conn;
                    file_put_contents("$dir/result-$i",json_encode($result,JSON_THROW_ON_ERROR));
                    DB::disconnect();
                    exit(0);
                }catch(Throwable $e){
                    file_put_contents("$dir/result-$i",json_encode(['status'=>500,'message'=>get_class($e).': '.$e->getMessage()]));
                    exit(1);
                }
            }
            $children[]=$pid;
        }
        $deadline=microtime(true)+20;
        while(!is_file("$dir/ready-0")||!is_file("$dir/ready-1")){
            check(microtime(true)<$deadline,'Conexiones independientes no listas');
            usleep(10000);
        }
        check(file_get_contents("$dir/ready-0")!==file_get_contents("$dir/ready-1"),'Conexiones deben ser diferentes');
        file_put_contents("$dir/go",'1');
        $deadline=microtime(true)+40;
        foreach($children as $pid){
            do{
                $wait=pcntl_waitpid($pid,$status,WNOHANG);
                check($wait>=0&&microtime(true)<$deadline,'Proceso CI excedio plazo');
                if($wait===0)usleep(10000);
            }while($wait===0);
            $reaped[$pid]=true;
            check(pcntl_wifexited($status)&&pcntl_wexitstatus($status)===0,'Proceso CI fallo: '.@file_get_contents("$dir/result-0").' '.@file_get_contents("$dir/result-1"));
        }
        return array_map(fn($i)=>json_decode(file_get_contents("$dir/result-$i"),true,512,JSON_THROW_ON_ERROR),[0,1]);
    }finally{
        foreach($children as $pid)if(!isset($reaped[$pid])){posix_kill($pid,SIGKILL);pcntl_waitpid($pid,$status);}
        foreach(glob("$dir/*") as $file)unlink($file);
        rmdir($dir);DB::purge();
    }
}

$pdf="%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
function approved($controller,array $payload,string $pdf):int {
    $id=(int)val($controller->crear(uploadReq($payload+['justificacion'=>'Operacion cruzada CI','token_creacion'=>(string)Str::uuid()],$pdf)))['id'];
    $controller->aprobar(req(['version'=>1,'motivo'=>'Respaldo revisado CI'],2),$id);
    return $id;
}
function confirmPayload():array{return ['version'=>2,'token_confirmacion'=>(string)Str::uuid()];}
function confirmed(int $id):bool{
    return (int)DB::table('inventario_operaciones')->where('id',$id)->value('estado_id')===4;
}
function assertOperation(int $id,bool $done):void{
    $o=DB::table('inventario_operaciones')->where('id',$id)->first();
    $l=DB::table('inventario_operaciones_detalle')->where('operacion_id',$id)->first();
    check($o&&$l&&(int)$o->estado_id===($done?4:3)&&(int)$o->version===($done?3:2),'Estado y version atomicos');
    check(($o->token_confirmacion!==null)===$done&&($l->kardex_id!==null)===$done,'Token y Kardex atomicos');
    check(DB::table('inventario_operaciones_historial')->where('operacion_id',$id)->where('accion','CONFIRMAR')->count()===($done?1:0),'Historial exacto');
    check(DB::table('kardex')->where('origen_tipo','AJUSTE_INVENTARIO')->where('origen_detalle_id',$l->id)->count()===($done?1:0),'Movimiento exacto');
    check(DB::table('inventario_operaciones_adjuntos')->where('operacion_id',$id)->count()===1,'Respaldo conservado');
}
$original=(array)DB::table('kardex')->where('id',10)->first();
$a=approved($c,['motivo_codigo'=>102,'producto_id'=>1,'bodega_id'=>1,'cantidad'=>'3'],$pdf);
$b=approved($d,['motivo_codigo'=>602,'producto_id'=>1,'bodega_id'=>1,'cantidad'=>'3','kardex_id'=>10],$pdf);
$pa=confirmPayload();$pb=confirmPayload();
$results=race([fn()=>val($c->confirmar(req($pa,2),$a)),fn()=>val($d->confirmar(req($pb,2),$b))]);
$statuses=array_column($results,'status');sort($statuses);
check($statuses===[200,409],'Salidas incompatibles: '.json_encode($results));
$aw=$results[0]['status']===200;$bw=$results[1]['status']===200;
assertOperation($a,$aw);assertOperation($b,$bw);
balance(1,1,'2','5');balance(1,2,'5','8');
$cpp=$bw?'527.27272727':'500';
check(BigDecimal::of(DB::table('productos')->where('id',1)->value('costo_promedio_ponderado'))->isEqualTo($cpp),'CPP segun operacion ganadora');
check((array)DB::table('kardex')->where('id',10)->first()===$original,'Origen de compra intacto');
$loser=$aw?$b:$a;
$ctrl=$aw?$d:$c;
$ctrl->anular(req(['version'=>2,'motivo'=>'Solicitud incompatible CI'],2),$loser);
check((int)DB::table('inventario_operaciones')->where('id',$loser)->value('estado_id')===5,'Anulacion explicita de perdedora');
check(val($d->origen(req(['motivo_codigo'=>602]),10))['saldo_solicitable']===($bw?'1.00000000':'4.00000000'),'Saldo tras anular');
echo "V109H2_SALIDAS_CRUZADAS_OK\n";

// Segundo producto: misma base global, bodegas diferentes y dos escritores reales.
foreach(['ordenes_compra','detalles_ordenes_compra','compras','recepciones','recepcion_detalle'] as $table){
    $row=(array)DB::table($table)->where('id',1)->first();$row['id']=2;
    foreach(['orden_compra_id','compra_id','recepcion_id','detalle_orden_compra_id','producto_id'] as $key)if(array_key_exists($key,$row))$row[$key]=2;
    if($table==='compras')$row['folio']='000046';
    if($table==='recepciones')$row['token_confirmacion']='CI-2';
    DB::table($table)->insert($row);
}
$origin2=$original;$origin2['id']=11+100;$origin2['producto_id']=2;$origin2['origen_detalle_id']=2;$origin2['folio_documento']='000046';$origin2['token_idempotencia']=(string)Str::uuid();
DB::table('kardex')->insert($origin2);
$a=approved($c,['motivo_codigo'=>101,'producto_id'=>2,'bodega_id'=>2,'cantidad'=>'2'],$pdf);
$b=approved($d,['motivo_codigo'=>602,'producto_id'=>2,'bodega_id'=>1,'cantidad'=>'3','kardex_id'=>111],$pdf);
$pa=confirmPayload();$pb=confirmPayload();
$results=race([fn()=>val($c->confirmar(req($pa,2),$a)),fn()=>val($d->confirmar(req($pb,2),$b))]);
check(in_array($results[0]['status'],[200,409],true)&&$results[1]['status']===200,'CPP global entre bodegas: '.json_encode($results));
$aw=$results[0]['status']===200;
assertOperation($a,$aw);assertOperation($b,true);
balance(2,1,'2','5');balance(2,2,$aw?'7':'5',$aw?'10':'8');
$cpp=$aw?'523.07692308':'527.27272727';
check(BigDecimal::of(DB::table('productos')->where('id',2)->value('costo_promedio_ponderado'))->isEqualTo($cpp),'CPP global revalidado');
if(!$aw){
    $c->anular(req(['version'=>2,'motivo'=>'CPP anterior obsoleto CI'],2),$a);
}else{
    // Forzar la variante de snapshot obsoleto si el ajuste gano la carrera.
    $stale=approved($c,['motivo_codigo'=>101,'producto_id'=>2,'bodega_id'=>2,'cantidad'=>'1'],$pdf);
    $last=approved($d,['motivo_codigo'=>602,'producto_id'=>2,'bodega_id'=>1,'cantidad'=>'1','kardex_id'=>111],$pdf);
    $d->confirmar(req(confirmPayload(),2),$last);
    blocked(fn()=>$c->confirmar(req(confirmPayload(),2),$stale));
    assertOperation($stale,false);assertOperation($last,true);
    balance(2,1,'1','4');balance(2,2,'7','10');
}
echo "V109H2_CPP_CRUZADO_OK\n";
foreach(DB::table('stock')->get() as $row){
    $a=BigDecimal::of($row->disponible);$t=BigDecimal::of($row->transito);$cmt=BigDecimal::of($row->comprometido);
    check(!$a->isNegative()&&!$t->isNegative()&&!$cmt->isNegative()&&BigDecimal::of($row->cantidad_fisica)->isEqualTo($a->plus($t)->plus($cmt)),'Ecuacion de stock final');
}
config(['devoluciones.escrituras'=>false]);
check(val($d->capacidades(req()))['habilitado']===false,'Cierre final CI');
echo "V109H2_CONCURRENCIA_OK\n";
