<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use App\Http\Controllers\RecursoControlador;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function check21(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
function reject21(callable $fn,int $status):void{try{$fn();}catch(HttpExceptionInterface $e){check21($e->getStatusCode()===$status,'HTTP esperado '.$status.' recibido '.$e->getStatusCode());return;}throw new RuntimeException('Consulta indebida aceptada');}
check21(config('app.env')==='testing'&&DB::connection()->getDriverName()==='mysql'&&config('database.connections.mysql.host')==='127.0.0.1'&&DB::getDatabaseName()==='rutahyd_v109g21_ci','Solo CI');
check21(DB::selectOne('SELECT DATABASE() AS db')->db==='rutahyd_v109g21_ci','Base incorrecta');
foreach([
 'CREATE TABLE sucursales(id BIGINT PRIMARY KEY,codigo VARCHAR(30),activo TINYINT)',
 'CREATE TABLE roles(id BIGINT PRIMARY KEY,codigo VARCHAR(30))',
 'CREATE TABLE usuarios(id BIGINT PRIMARY KEY,rol_id BIGINT,activo TINYINT)',
 'CREATE TABLE tokens_acceso(id BIGINT PRIMARY KEY,usuario_id BIGINT,expira_en DATETIME)',
 'CREATE TABLE sesiones_sucursales(token_acceso_id BIGINT PRIMARY KEY,sucursal_id BIGINT)',
 'CREATE TABLE usuarios_sucursales(usuario_id BIGINT,sucursal_id BIGINT,activo TINYINT)',
 'CREATE TABLE permisos(id BIGINT PRIMARY KEY,codigo VARCHAR(100))',
 'CREATE TABLE roles_permisos(rol_id BIGINT,permiso_id BIGINT)',
 'CREATE TABLE bodegas(id BIGINT PRIMARY KEY,nombre VARCHAR(100),activo TINYINT)',
 'CREATE TABLE inventario_bodegas_sucursales(bodega_id BIGINT,sucursal_id BIGINT,PRIMARY KEY(bodega_id,sucursal_id))',
 'CREATE TABLE ordenes_compra(id BIGINT PRIMARY KEY,sucursal_id BIGINT NULL,numero VARCHAR(30),proveedor_id BIGINT)',
 'CREATE TABLE detalles_ordenes_compra(id BIGINT PRIMARY KEY,orden_compra_id BIGINT,producto_id BIGINT,cantidad DECIMAL(28,8))',
 'CREATE TABLE movimientos_inventario(id BIGINT PRIMARY KEY)',
 'CREATE TABLE guias_despacho(id BIGINT PRIMARY KEY)',
 'CREATE TABLE detalles_guias_despacho(id BIGINT PRIMARY KEY)',
] as $sql)DB::statement($sql.' ENGINE=InnoDB');
DB::table('sucursales')->insert([['id'=>1,'codigo'=>'S1','activo'=>1],['id'=>2,'codigo'=>'S2','activo'=>1]]);
DB::table('roles')->insert([['id'=>1,'codigo'=>'operador'],['id'=>2,'codigo'=>'administrador'],['id'=>3,'codigo'=>'sin_permiso']]);
foreach([[1,1,1],[2,1,2],[3,2,1],[4,3,1]] as [$uid,$role,$sid]){
 DB::table('usuarios')->insert(['id'=>$uid,'rol_id'=>$role,'activo'=>1]);
 DB::table('tokens_acceso')->insert(['id'=>$uid,'usuario_id'=>$uid,'expira_en'=>now()->addHour()]);
 DB::table('sesiones_sucursales')->insert(['token_acceso_id'=>$uid,'sucursal_id'=>$sid]);
 DB::table('usuarios_sucursales')->insert(['usuario_id'=>$uid,'sucursal_id'=>$sid,'activo'=>1]);
}
DB::table('permisos')->insert([['id'=>1,'codigo'=>'compras.gestionar'],['id'=>2,'codigo'=>'inventario.ver']]);
DB::table('roles_permisos')->insert([['rol_id'=>1,'permiso_id'=>1],['rol_id'=>1,'permiso_id'=>2]]);
foreach([1,2,3,4] as $i)DB::table('bodegas')->insert(['id'=>$i,'nombre'=>'Bodega '.$i,'activo'=>1]);
DB::table('inventario_bodegas_sucursales')->insert([['bodega_id'=>1,'sucursal_id'=>1],['bodega_id'=>2,'sucursal_id'=>2],['bodega_id'=>4,'sucursal_id'=>1],['bodega_id'=>4,'sucursal_id'=>2]]);
function req21(int $uid,array $data=[]):Request{
 $role=match($uid){3=>2,4=>3,default=>1};
 $r=Request::create('/','GET',$data);
 $r->setUserResolver(fn()=>(object)['id'=>$uid,'activo'=>1,'rol_id'=>$role,'rol'=>(object)['codigo'=>match($role){2=>'administrador',3=>'sin_permiso',default=>'operador'}]]);
 $r->attributes->set('id_token_acceso',$uid);return $r;
}
function ids21($response):array{return array_map(fn($row)=>(int)$row['id'],$response->getData(true)['data']);}

foreach([
 'CREATE TABLE estados(id BIGINT PRIMARY KEY,codigo VARCHAR(50),nombre VARCHAR(100))',
 'CREATE TABLE productos(id BIGINT PRIMARY KEY,sku VARCHAR(50),nombre VARCHAR(100))',
 'CREATE TABLE stock(id BIGINT PRIMARY KEY,producto_id BIGINT,bodega_id BIGINT,disponible DECIMAL(28,8),cantidad_fisica DECIMAL(28,8))',
 'CREATE TABLE inventario_operaciones(id BIGINT PRIMARY KEY,sucursal_id BIGINT NULL,clase VARCHAR(30),estado_id BIGINT,motivo_codigo_snapshot INT,motivo_nombre_snapshot VARCHAR(100),numero_interno VARCHAR(50),referencia_folio VARCHAR(50))',
 'CREATE TABLE inventario_operaciones_detalle(id BIGINT PRIMARY KEY,operacion_id BIGINT,numero_linea INT,producto_id BIGINT,bodega_id BIGINT NULL)',
 'CREATE TABLE inventario_operaciones_adjuntos(id BIGINT PRIMARY KEY,operacion_id BIGINT,nombre VARCHAR(100),mime VARCHAR(100),contenido BLOB,sha256 CHAR(64),creado_en DATETIME)',
 'CREATE TABLE kardex(id BIGINT PRIMARY KEY,sucursal_id BIGINT,tipo_movimiento INT,cantidad_documento DECIMAL(28,8))'
] as $sql)DB::statement($sql.' ENGINE=InnoDB');
DB::table('estados')->insert([['id'=>1,'codigo'=>'INV_APROBADA','nombre'=>'Aprobada'],['id'=>2,'codigo'=>'INV_ANULADA','nombre'=>'Anulada']]);
DB::table('productos')->insert(['id'=>1,'sku'=>'P1','nombre'=>'Producto CI']);
foreach([1,2,3,4] as $bid)DB::table('stock')->insert(['id'=>$bid,'producto_id'=>1,'bodega_id'=>$bid,'disponible'=>$bid*100,'cantidad_fisica'=>$bid*100]);
$blob='%PDF-1.4 CI';
foreach(['AJUSTE','AJUSTE_RAPIDO'] as $i=>$class){
 $offset=$i*10;
 foreach([[1,1,1,1],[2,2,2,1],[3,1,2,1],[4,1,3,1],[5,1,4,1],[6,1,1,2],[7,1,null,1],[8,1,1,1]] as [$n,$sid,$bid,$state]){
  $id=$offset+$n;
  DB::table('inventario_operaciones')->insert(['id'=>$id,'sucursal_id'=>$sid,'clase'=>$class,'estado_id'=>$state,'motivo_codigo_snapshot'=>$i?207:101,'motivo_nombre_snapshot'=>'CI','numero_interno'=>'CI-'.$id,'referencia_folio'=>'CI']);
  if($n!==7)DB::table('inventario_operaciones_detalle')->insert(['id'=>$id,'operacion_id'=>$id,'numero_linea'=>1,'producto_id'=>1,'bodega_id'=>$bid]);
  DB::table('inventario_operaciones_adjuntos')->insert(['id'=>$id,'operacion_id'=>$id,'nombre'=>'CI.pdf','mime'=>'application/pdf','contenido'=>$blob,'sha256'=>hash('sha256',$blob),'creado_en'=>now()]);
 }
 DB::table('inventario_operaciones_detalle')->insert(['id'=>100+$offset,'operacion_id'=>8+$offset,'numero_linea'=>2,'producto_id'=>1,'bodega_id'=>2]);
}
config(['compras_multisucursal.habilitado'=>true]);
$g=new \App\Http\Controllers\AjustesGeneralesControlador();
$q=new \App\Http\Controllers\InventarioOperacionesControlador();
function state21():string{
 $out=[];foreach(['inventario_operaciones','inventario_operaciones_detalle','inventario_operaciones_adjuntos','stock','kardex'] as $t)$out[$t]=DB::table($t)->orderBy('id')->get()->toArray();
 return json_encode($out,JSON_THROW_ON_ERROR);
}
$before=state21();
foreach([1,2,3] as $uid){$own=$uid===2?2:1;$b=$q->bodegas(req21($uid))->getData(true);check21(array_map(fn($row)=>(int)$row['id'],$b)===[$own],'Buscador de bodegas aislado');}
foreach([[$g,0],[$q,10]] as [$ctrl,$off]){
 foreach([1,2,3] as $uid){
  $own=$uid===2?2:1;
  check21(ids21($ctrl->listar(req21($uid)))===[$off+$own],'Listado aislado');
  $d=$ctrl->ver(req21($uid),$off+$own)->getData(true);
  check21(count($d['detalles'])===1&&(int)$d['detalles'][0]['bodega_id']===$own,'Detalle propio');
  foreach(range(1,8) as $n)if($n!==$own)reject21(fn()=>$ctrl->ver(req21($uid),$off+$n),404);
  if($off===0){
   check21($ctrl->respaldo(req21($uid),$own,$own)->getContent()===$blob,'Descarga propia');
   check21(!array_key_exists('contenido',$d['respaldos'][0]),'BLOB no expuesto');
   foreach(range(1,8) as $n)if($n!==$own){
    reject21(fn()=>$ctrl->respaldo(req21($uid),$n,$n),404);
    reject21(fn()=>$ctrl->respaldo(req21($uid),$own,$n),404);
   }
  }else check21((int)$d['detalles'][0]['disponible']===$own*100,'Stock propio');
 }
}
check21(state21()===$before,'Consultas sin mutaciones');
echo "V109G21_AJUSTES_AISLADOS_OK\n";
DB::table('inventario_bodegas_sucursales')->where('bodega_id',1)->update(['sucursal_id'=>2]);
reject21(fn()=>$g->ver(req21(1),1),404);
reject21(fn()=>$g->respaldo(req21(1),1,1),404);
reject21(fn()=>$q->ver(req21(1),11),404);
check21(ids21($q->listar(req21(1)))===[],'Remapeo no expone stock');
DB::table('inventario_bodegas_sucursales')->where('bodega_id',1)->update(['sucursal_id'=>1]);
check21($g->respaldo(req21(1),1,1)->getContent()===$blob,'Restauracion fixture');
DB::table('inventario_operaciones_adjuntos')->where('id',1)->update(['contenido'=>'alterado']);
reject21(fn()=>$g->respaldo(req21(1),1,1),409);
DB::table('inventario_operaciones_adjuntos')->where('id',1)->update(['contenido'=>$blob]);
check21(state21()===$before,'Historial preservado');
echo "V109G21_ADJUNTOS_OK\n";
DB::table('kardex')->insert(['id'=>1,'sucursal_id'=>2,'tipo_movimiento'=>1,'cantidad_documento'=>0]);
reject21(fn()=>$q->origen(req21(1),1),404);
DB::table('tokens_acceso')->where('id',2)->delete();
reject21(fn()=>$g->ver(req21(2),2),401);
DB::table('usuarios_sucursales')->where('usuario_id',1)->update(['activo'=>0]);
reject21(fn()=>$q->ver(req21(1),11),403);
config(['compras_multisucursal.habilitado'=>false]);
reject21(fn()=>$q->listar(req21(3)),409);
echo "V109G21_GUARDAS_OK\n";
