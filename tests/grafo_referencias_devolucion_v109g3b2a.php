<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
$app=require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\GrafoReferenciasDevolucion;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function check(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
function reject(callable $f):void{try{$f();}catch(HttpExceptionInterface $e){check($e->getStatusCode()===409,'Rechazo inesperado: '.$e->getMessage());return;}throw new RuntimeException('Falta rechazo');}
$mysql=DB::connection()->getDriverName()==='mysql';
check(config('app.env')==='testing'&&DB::getDatabaseName()===($mysql?'rutahyd_v109g3b2a_ci':':memory:'),'Solo CI aislado');
if($mysql)check(config('database.connections.mysql.host')==='127.0.0.1'&&DB::selectOne('SELECT DATABASE() AS db')->db==='rutahyd_v109g3b2a_ci','Base incorrecta');
foreach([
 'CREATE TABLE productos(id BIGINT PRIMARY KEY)',
 'CREATE TABLE kardex(id BIGINT PRIMARY KEY,sucursal_id BIGINT,producto_id BIGINT,bodega_id BIGINT)',
 'CREATE TABLE inventario_operaciones(id BIGINT PRIMARY KEY,sucursal_id BIGINT,clase VARCHAR(30),motivo_codigo_snapshot INTEGER,referencia_kardex_id BIGINT NULL)',
 'CREATE TABLE inventario_operaciones_detalle(id BIGINT PRIMARY KEY,operacion_id BIGINT,kardex_referencia_id BIGINT NULL,producto_id BIGINT,bodega_id BIGINT)'
] as $sql)DB::statement($sql);
foreach([1,2,3,4] as $id)DB::table('productos')->insert(['id'=>$id]);
foreach([10=>1,20=>2,30=>3,40=>4] as $k=>$p)DB::table('kardex')->insert(['id'=>$k,'sucursal_id'=>1,'producto_id'=>$p,'bodega_id'=>2]);
function op(int $id,int $code,?int $ref):void {
 DB::table('inventario_operaciones')->insert(['id'=>$id,'sucursal_id'=>1,'clase'=>'AJUSTE','motivo_codigo_snapshot'=>$code,'referencia_kardex_id'=>$ref]);
}
function line(int $id,int $op,int $ref,int $p):void {
 DB::table('inventario_operaciones_detalle')->insert(['id'=>$id,'operacion_id'=>$op,'kardex_referencia_id'=>$ref,'producto_id'=>$p,'bodega_id'=>2]);
}
op(1,602,10);line(1,1,10,1);
op(2,603,null);line(2,2,10,1);line(3,2,20,2);
op(3,603,20);line(4,3,20,2);line(5,3,30,3);
op(4,606,30);line(6,4,30,3);
op(5,602,40);line(7,5,40,4);
$p=new GrafoReferenciasDevolucion();
reject(fn()=>DB::transaction(fn()=>$p->descubrir(1,[10])));
config(['devoluciones.historial_verificado'=>true,'devoluciones.mixto_referencias_verificadas'=>true,'devoluciones.aislamiento_verificado'=>true,'devoluciones.clase_operacion'=>'AJUSTE']);
reject(fn()=>$p->descubrir(1,[10]));
$v=DB::transaction(fn()=>$p->descubrir(1,[10]));
check(array_keys($v['referencias'])===[10,20,30]&&array_keys($v['operaciones'])===[1,2,3,4],'Cierre transitivo');
check($v['solo_descubrimiento']===true&&$v['historial_acreditado']===false&&$v['grupo_comercial_acreditado']===false,'No acredita documentos');
check(DB::transaction(fn()=>$p->descubrir(1,[30,10]))===$v,'Orden determinista');
check(array_keys(DB::transaction(fn()=>$p->descubrir(1,[40]))['operaciones'])===[5],'Excluye referencias no conectadas');
reject(fn()=>DB::transaction(fn()=>$p->descubrir(1,[10,10])));
reject(fn()=>DB::transaction(fn()=>$p->descubrir(1,[999])));
function corrupt(callable $change,callable $undo,callable $read):void {
 $change();try{reject($read);}finally{$undo();}
}
$read=fn()=>DB::transaction(fn()=>$p->descubrir(1,[10]));
corrupt(fn()=>DB::table('kardex')->where('id',30)->update(['sucursal_id'=>2]),fn()=>DB::table('kardex')->where('id',30)->update(['sucursal_id'=>1]),$read);
corrupt(fn()=>DB::table('inventario_operaciones')->where('id',3)->update(['sucursal_id'=>2]),fn()=>DB::table('inventario_operaciones')->where('id',3)->update(['sucursal_id'=>1]),$read);
corrupt(fn()=>DB::table('inventario_operaciones_detalle')->where('id',5)->update(['producto_id'=>4]),fn()=>DB::table('inventario_operaciones_detalle')->where('id',5)->update(['producto_id'=>3]),$read);
corrupt(fn()=>DB::table('inventario_operaciones_detalle')->where('id',5)->update(['kardex_referencia_id'=>999]),fn()=>DB::table('inventario_operaciones_detalle')->where('id',5)->update(['kardex_referencia_id'=>30]),$read);
corrupt(fn()=>DB::table('inventario_operaciones')->where('id',2)->update(['motivo_codigo_snapshot'=>607]),fn()=>DB::table('inventario_operaciones')->where('id',2)->update(['motivo_codigo_snapshot'=>603]),$read);
corrupt(fn()=>DB::table('inventario_operaciones')->where('id',1)->update(['referencia_kardex_id'=>40]),fn()=>DB::table('inventario_operaciones')->where('id',1)->update(['referencia_kardex_id'=>10]),$read);
corrupt(fn()=>line(8,999,10,1),fn()=>DB::table('inventario_operaciones_detalle')->where('id',8)->delete(),$read);
corrupt(fn()=>line(8,2,10,1),fn()=>DB::table('inventario_operaciones_detalle')->where('id',8)->delete(),$read);
corrupt(fn()=>DB::table('inventario_operaciones_detalle')->where('id',3)->delete(),fn()=>line(3,2,20,2),$read);
check($read()===$v,'Grafo intacto tras rechazos');
echo "V109G3B2A_GRAFO_OK\n";
