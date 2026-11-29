<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
$app=require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\VerificadorDetalleDevolucion;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function check(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
function reject(callable $f):void{try{$f();}catch(HttpExceptionInterface $e){check($e->getStatusCode()===409,'Rechazo inesperado: '.$e->getMessage());return;}throw new RuntimeException('Falta rechazo');}
$mysql=DB::connection()->getDriverName()==='mysql';
check(config('app.env')==='testing'&&DB::getDatabaseName()===($mysql?'rutahyd_v109g3b2b1_ci':':memory:'),'Solo CI aislado');
if($mysql)check(config('database.connections.mysql.host')==='127.0.0.1'&&DB::selectOne('SELECT DATABASE() AS db')->db==='rutahyd_v109g3b2b1_ci','Base incorrecta');
foreach([
 'CREATE TABLE estados(id BIGINT PRIMARY KEY,codigo VARCHAR(40))',
 'CREATE TABLE tipo_documentos(id BIGINT PRIMARY KEY,activo INTEGER,familia VARCHAR(30),codigo_sii INTEGER)',
 'CREATE TABLE inventario_operaciones(id BIGINT PRIMARY KEY,sucursal_id BIGINT,clase VARCHAR(30),motivo_codigo_snapshot INTEGER,regla_snapshot VARCHAR(60),politica_cpp_snapshot VARCHAR(30),referencia_kardex_id BIGINT NULL,estado_id BIGINT,creado_por BIGINT,aprobado_por BIGINT NULL,confirmado_por BIGINT NULL,anulado_por BIGINT NULL,token_creacion VARCHAR(60),token_confirmacion VARCHAR(60) NULL,numero_interno VARCHAR(60))',
 'CREATE TABLE inventario_operaciones_detalle(id BIGINT PRIMARY KEY,operacion_id BIGINT,kardex_referencia_id BIGINT,producto_id BIGINT,bodega_id BIGINT,kardex_id BIGINT NULL,cantidad DECIMAL(28,8),costo_unitario_snapshot DECIMAL(28,8),delta_disponible DECIMAL(28,8),delta_fisico DECIMAL(28,8),delta_transito DECIMAL(28,8),delta_comprometido DECIMAL(28,8))',
 'CREATE TABLE kardex(id BIGINT PRIMARY KEY,sucursal_id BIGINT,producto_id BIGINT,bodega_id BIGINT,origen_tipo VARCHAR(40),origen_detalle_id BIGINT,operacion_codigo VARCHAR(60),tipo_movimiento INTEGER,tipo_documento_id BIGINT,folio_documento VARCHAR(60),token_idempotencia VARCHAR(60),movimiento_reversado_id BIGINT NULL,cantidad_documento DECIMAL(28,8),costo_unitario_neto DECIMAL(28,8),cantidad_anterior DECIMAL(28,8),cantidad_actual DECIMAL(28,8),fisico_anterior DECIMAL(28,8),fisico_actual DECIMAL(28,8),transito_anterior DECIMAL(28,8),transito_actual DECIMAL(28,8),comprometido_anterior DECIMAL(28,8),comprometido_actual DECIMAL(28,8),cpp_anterior DECIMAL(28,8))'
] as $sql)DB::statement($mysql?$sql:str_replace('DECIMAL(28,8)','TEXT',$sql));
DB::table('estados')->insert([['id'=>1,'codigo'=>'INV_CONFIRMADA'],['id'=>2,'codigo'=>'INV_APROBADA'],['id'=>3,'codigo'=>'INV_PEND_APROBACION'],['id'=>4,'codigo'=>'INV_ANULADA']]);
DB::table('tipo_documentos')->insert(['id'=>9,'activo'=>1,'familia'=>'INTERNO','codigo_sii'=>0]);
function mov(int $id,int $pid,int $did,string $origen,string $regla,int $tipo,string $q,string $c,string $a,string $b,string $fa,string $fb,string $folio):array{
 return ['id'=>$id,'sucursal_id'=>1,'producto_id'=>$pid,'bodega_id'=>2,'origen_tipo'=>$origen,'origen_detalle_id'=>$did,
 'operacion_codigo'=>$regla,'tipo_movimiento'=>$tipo,'tipo_documento_id'=>9,'folio_documento'=>$folio,
 'token_idempotencia'=>'CI-'.$id,'movimiento_reversado_id'=>null,'cantidad_documento'=>$q,'costo_unitario_neto'=>$c,
 'cantidad_anterior'=>$a,'cantidad_actual'=>$b,'fisico_anterior'=>$fa,'fisico_actual'=>$fb,
 'transito_anterior'=>'0','transito_actual'=>'0','comprometido_anterior'=>'1','comprometido_actual'=>'1','cpp_anterior'=>$c];
}
function op(int $id,int $code,int $state,?int $ref,string $rule,string $policy):void{
 DB::table('inventario_operaciones')->insert(['id'=>$id,'sucursal_id'=>1,'clase'=>'AJUSTE','motivo_codigo_snapshot'=>$code,
 'regla_snapshot'=>$rule,'politica_cpp_snapshot'=>$policy,'referencia_kardex_id'=>$ref,'estado_id'=>$state,'creado_por'=>5,
 'aprobado_por'=>in_array($state,[1,2],true)?6:null,'confirmado_por'=>$state===1?6:null,'anulado_por'=>$state===4?7:null,
 'token_creacion'=>'CREA-'.$id,'token_confirmacion'=>$state===1?'CONF-'.$id:null,'numero_interno'=>'DEV-CI-'.$id]);
}
function line(int $id,int $oid,int $ref,int $pid,?int $k,string $q,string $cost,string $delta):void{
 DB::table('inventario_operaciones_detalle')->insert(['id'=>$id,'operacion_id'=>$oid,'kardex_referencia_id'=>$ref,
 'producto_id'=>$pid,'bodega_id'=>2,'kardex_id'=>$k,'cantidad'=>$q,'costo_unitario_snapshot'=>$cost,
 'delta_disponible'=>$delta,'delta_fisico'=>$delta,'delta_transito'=>'0','delta_comprometido'=>'0']);
}
DB::table('kardex')->insert(mov(10,1,900,'RECEPCION','ENTRADA_DIRECTA',1,'5','100.25','0','5','1','6','OC-CI'));
DB::table('kardex')->insert(mov(20,2,901,'AJUSTE_INVENTARIO','DESPACHAR',2,'4','200.75','6','2','7','3','GUIA-CI'));
op(1,603,1,null,'MIXTA_CI','ESPECIFICA');
line(1,1,10,1,30,'2','100.25','-2');
line(2,1,20,2,31,'1.5','200.75','1.5');
DB::table('kardex')->insert(mov(30,1,1,'AJUSTE_INVENTARIO','MIXTA_CI',2,'2','100.25','5','3','6','4','DEV-CI-1'));
DB::table('kardex')->insert(mov(31,2,2,'AJUSTE_INVENTARIO','MIXTA_CI',1,'1.5','200.75','2','3.5','3','4.5','DEV-CI-1'));
op(2,602,2,10,'SALIDA_CI','ESPECIFICA');line(3,2,10,1,null,'1','100.25','-1');
op(3,606,4,20,'ENTRADA_CI','HISTORICO');line(4,3,20,2,null,'2','200.75','2');
op(4,605,1,10,'VIGENTE_CI','VIGENTE');line(5,4,10,1,32,'1','120','-1');
DB::table('kardex')->insert(mov(32,1,5,'AJUSTE_INVENTARIO','VIGENTE_CI',2,'1','120','3','2','4','3','DEV-CI-4'));
$p=new VerificadorDetalleDevolucion();
$read=fn()=>DB::transaction(fn()=>$p->verificar(1,1,1,10,'COMPRA_DISPONIBLE'));
reject($read);
config(['devoluciones.historial_verificado'=>true,'devoluciones.mixto_referencias_verificadas'=>true,
 'devoluciones.aislamiento_verificado'=>true,'devoluciones.clase_operacion'=>'AJUSTE','devoluciones.tipo_documento_interno'=>9,
 'devoluciones.contratos'=>[603=>['regla'=>'MIXTA_CI','valorizacion'=>'ESPECIFICA_NETO_POR_PRODUCTO'],602=>['regla'=>'SALIDA_CI'],606=>['regla'=>'ENTRADA_CI'],605=>['regla'=>'VIGENTE_CI']],
 'devoluciones.origenes_verificados'=>[602=>['origen'=>'COMPRA_DISPONIBLE'],605=>['origen'=>'COMPRA_DISPONIBLE'],606=>['origen'=>'DESPACHO_RESERVA_712']],
 'reservas.tipo_kardex_despachar'=>2]);
reject(fn()=>$p->verificar(1,1,1,10,'COMPRA_DISPONIBLE'));
$x=$read();check($x['cantidad']==='2.00000000'&&$x['direccion']==='SALIDA'&&$x['kardex_id']===30&&$x['movimiento_acreditado']===true,'Salida mixta');
check($x['referencia_acreditada']===false&&$x['grupo_comercial_acreditado']===false,'No acredita documentos');
$y=DB::transaction(fn()=>$p->verificar(1,1,2,20,'DESPACHO_RESERVA_712'));
check($y['cantidad']==='1.50000000'&&$y['direccion']==='ENTRADA'&&$y['kardex_id']===31,'Entrada mixta');
$z=DB::transaction(fn()=>$p->verificar(1,2,3,10,'COMPRA_DISPONIBLE'));
check($z['estado']==='INV_APROBADA'&&$z['kardex_id']===null&&$z['movimiento_acreditado']===false,'Pendiente sin movimiento');
$z=DB::transaction(fn()=>$p->verificar(1,3,4,20,'DESPACHO_RESERVA_712'));
check($z['estado']==='INV_ANULADA'&&$z['kardex_id']===null,'Anulada sin movimiento');
$z=DB::transaction(fn()=>$p->verificar(1,4,5,10,'COMPRA_DISPONIBLE'));
check($z['costo_unitario_snapshot']==='120.00000000','Salida vigente a CPP anterior');
foreach([
 ['inventario_operaciones',1,'aprobado_por',5],['inventario_operaciones',1,'token_confirmacion',''],['inventario_operaciones',1,'sucursal_id',2],
 ['inventario_operaciones_detalle',1,'producto_id',2],['inventario_operaciones_detalle',1,'cantidad','5.00000001'],
 ['inventario_operaciones_detalle',1,'delta_fisico','0'],['inventario_operaciones_detalle',1,'costo_unitario_snapshot','999'],
 ['kardex',10,'operacion_codigo','ENTRADA_TRANSITO'],['kardex',30,'cantidad_actual','4'],['kardex',30,'folio_documento','OTRO'],
 ['kardex',30,'fisico_actual','3'],['kardex',30,'costo_unitario_neto','999'],['kardex',30,'movimiento_reversado_id',10]
] as [$t,$id,$field,$bad]){
 $old=DB::table($t)->where('id',$id)->value($field);
 DB::table($t)->where('id',$id)->update([$field=>$bad]);
 try{reject($read);}finally{DB::table($t)->where('id',$id)->update([$field=>$old]);}
}
DB::table('kardex')->insert(array_replace(mov(40,1,1,'AJUSTE_INVENTARIO','MIXTA_CI',2,'2','100.25','5','3','6','4','DEV-CI-1'),['movimiento_reversado_id'=>30]));
try{reject($read);}finally{DB::table('kardex')->where('id',40)->delete();}
reject(fn()=>DB::transaction(fn()=>$p->verificar(1,1,1,10,'DESPACHO_RESERVA_712')));
reject(fn()=>DB::transaction(fn()=>$p->verificar(1,1,1,20,'DESPACHO_RESERVA_712')));
check($read()===$x&&DB::table('kardex')->count()===5,'Sin movimientos nuevos');
echo "V109G3B2B1_DETALLE_OK\n";
