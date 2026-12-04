<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use App\Http\Controllers\RecursoControlador;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function check20(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
function reject20(callable $fn,int $status):void{try{$fn();}catch(HttpExceptionInterface $e){check20($e->getStatusCode()===$status,'HTTP esperado '.$status.' recibido '.$e->getStatusCode());return;}throw new RuntimeException('Consulta indebida aceptada');}
check20(config('app.env')==='testing'&&DB::connection()->getDriverName()==='mysql'&&config('database.connections.mysql.host')==='127.0.0.1'&&DB::getDatabaseName()==='rutahyd_v109g20_ci','Solo CI');
check20(DB::selectOne('SELECT DATABASE() AS db')->db==='rutahyd_v109g20_ci','Base incorrecta');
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
foreach([[1,1],[2,2],[3,null]] as [$id,$sid])DB::table('ordenes_compra')->insert(['id'=>$id,'sucursal_id'=>$sid,'numero'=>'OC-'.$id,'proveedor_id'=>1]);
foreach([1,2,3,4] as $i)DB::table('detalles_ordenes_compra')->insert(['id'=>$i,'orden_compra_id'=>$i,'producto_id'=>1,'cantidad'=>'1']);
foreach(['movimientos_inventario','guias_despacho','detalles_guias_despacho'] as $t)DB::table($t)->insert(['id'=>1]);
function req20(int $uid,array $data=[]):Request{
 $role=match($uid){3=>2,4=>3,default=>1};
 $r=Request::create('/','GET',$data);
 $r->setUserResolver(fn()=>(object)['id'=>$uid,'activo'=>1,'rol_id'=>$role,'rol'=>(object)['codigo'=>match($role){2=>'administrador',3=>'sin_permiso',default=>'operador'}]]);
 $r->attributes->set('id_token_acceso',$uid);return $r;
}
function ids20($response):array{return array_map(fn($row)=>(int)$row['id'],$response->getData(true)['data']);}
$ctrl=new RecursoControlador();
config(['compras_multisucursal.habilitado'=>true]);
foreach(['ordenes_compra','detalles_ordenes_compra','bodegas'] as $resource){
 foreach([1,2,3] as $uid){
  $own=$uid===2?2:1;$other=3-$own;
  check20(ids20($ctrl->listar(req20($uid),$resource))===[$own],'Listado aislado '.$resource);
  check20((int)$ctrl->ver(req20($uid),$resource,$own)->getData(true)['id']===$own,'Detalle propio');
  reject20(fn()=>$ctrl->ver(req20($uid),$resource,$other),404);
  reject20(fn()=>$ctrl->ver(req20($uid),$resource,3),404);
  reject20(fn()=>$ctrl->ver(req20($uid),$resource,4),404);
  check20(ids20($ctrl->listar(req20($uid,['filtros'=>[$resource==='bodegas'?'nombre':($resource==='ordenes_compra'?'numero':'orden_compra_id')=>$resource==='bodegas'?'Bodega '.$other:($resource==='ordenes_compra'?'OC-'.$other:$other)]]),$resource))===[],'Filtro no amplia alcance');
 }
 reject20(fn()=>$ctrl->listar(req20(4),$resource),403);
}
echo "V109G20_RECURSOS_AISLADOS_OK\n";
foreach(['movimientos_inventario','guias_despacho','detalles_guias_despacho'] as $resource){
 reject20(fn()=>$ctrl->listar(req20(1),$resource),409);
 reject20(fn()=>$ctrl->ver(req20(1),$resource,1),409);
}
echo "V109G20_LEGADO_CERRADO_OK\n";
DB::table('tokens_acceso')->where('id',2)->delete();
reject20(fn()=>$ctrl->listar(req20(2),'ordenes_compra'),401);
DB::table('usuarios_sucursales')->where('usuario_id',1)->update(['activo'=>0]);
reject20(fn()=>$ctrl->listar(req20(1),'bodegas'),403);
DB::table('usuarios_sucursales')->where('usuario_id',1)->update(['activo'=>1]);
config(['compras_multisucursal.habilitado'=>false]);
reject20(fn()=>$ctrl->listar(req20(1),'ordenes_compra'),409);
DB::table('sucursales')->where('id',2)->delete();
foreach(['movimientos_inventario','guias_despacho','detalles_guias_despacho'] as $resource)check20(ids20($ctrl->listar(req20(1),$resource))===[1],'Compatibilidad historica unica');
check20(ids20($ctrl->listar(req20(1),'ordenes_compra'))===[1],'Compatibilidad compra unica');
echo "V109G20_GUARDAS_OK\n";
