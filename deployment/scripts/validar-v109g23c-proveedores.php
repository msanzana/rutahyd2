<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use App\Http\Controllers\RecursoControlador;
use App\Models\Usuario;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function ok23(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
function denied23(callable $fn,int $status):void{
 try{$fn();}catch(HttpExceptionInterface $e){ok23($e->getStatusCode()===$status,'HTTP esperado '.$status.' recibido '.$e->getStatusCode());return;}
 throw new RuntimeException('Consulta indebida aceptada');
}
ok23(config('app.env')==='testing'&&DB::connection()->getDriverName()==='mysql'&&config('database.connections.mysql.host')==='127.0.0.1'&&DB::getDatabaseName()==='rutahyd_v109g23c_ci','Solo CI');
ok23(DB::selectOne('SELECT DATABASE() AS db')->db==='rutahyd_v109g23c_ci','Base incorrecta');
ok23(hash_file('sha256',dirname(__DIR__).'/app/Http/Controllers/RecursoControlador.php')==='9c22583e28f7724f465decf3b11c99b4b0ef5120ddc0443121254d72410fcd48','Objetivo reconciliado incorrecto');
foreach([
 'CREATE TABLE roles(id BIGINT PRIMARY KEY,codigo VARCHAR(30))',
 'CREATE TABLE usuarios(id BIGINT PRIMARY KEY,rol_id BIGINT,activo TINYINT)',
 'CREATE TABLE permisos(id BIGINT PRIMARY KEY,codigo VARCHAR(100))',
 'CREATE TABLE roles_permisos(rol_id BIGINT,permiso_id BIGINT)',
 'CREATE TABLE roles_submodulos(rol_id BIGINT,submodulo VARCHAR(80),ver TINYINT,gestionar TINYINT,PRIMARY KEY(rol_id,submodulo))',
 'CREATE TABLE proveedores(id BIGINT PRIMARY KEY,nombre VARCHAR(100),rut VARCHAR(20),correo_electronico VARCHAR(100),ciudad_id BIGINT NULL,activo TINYINT)'
] as $sql)DB::statement($sql.' ENGINE=InnoDB');
DB::table('permisos')->insert(['id'=>1,'codigo'=>'compras.gestionar']);
foreach([1,2,3,4,5,6,7] as $id){
 DB::table('roles')->insert(['id'=>$id,'codigo'=>$id===5?'administrador':'operador']);
 DB::table('usuarios')->insert(['id'=>$id,'rol_id'=>$id,'activo'=>$id===6?0:1]);
 if(in_array($id,[1,2,3,6,7],true))DB::table('roles_permisos')->insert(['rol_id'=>$id,'permiso_id'=>1]);
}
foreach([[2,0,1],[3,1,0],[4,1,1],[5,0,0],[7,0,0]] as [$role,$ver,$gestionar])
 DB::table('roles_submodulos')->insert(['rol_id'=>$role,'submodulo'=>'proveedores_listado','ver'=>$ver,'gestionar'=>$gestionar]);
DB::table('roles_submodulos')->insert(['rol_id'=>7,'submodulo'=>'proveedores_productos','ver'=>1,'gestionar'=>1]);
DB::table('proveedores')->insert([
 ['id'=>1,'nombre'=>'Proveedor CI A','rut'=>'1-9','correo_electronico'=>'a@example.invalid','ciudad_id'=>null,'activo'=>1],
 ['id'=>2,'nombre'=>'Proveedor CI B','rut'=>'2-7','correo_electronico'=>'b@example.invalid','ciudad_id'=>null,'activo'=>1]]);
function request23(int $uid,array $data=[]):Request{
 $u=Usuario::query()->findOrFail($uid);
 $r=Request::create('/','GET',$data);$r->setUserResolver(fn()=>$u);return $r;
}
$c=new RecursoControlador();
foreach([1,3,5] as $uid){
 $a=$c->listar(request23($uid),'proveedores')->getData(true);
 ok23(array_map(fn($r)=>(int)$r['id'],$a['data'])===[2,1],'Listado permitido');
 ok23((int)$c->ver(request23($uid),'proveedores',1)->getData(true)['id']===1,'Detalle permitido');
 $b=$c->listar(request23($uid,['buscar'=>'Proveedor CI A']),'proveedores')->getData(true);
 ok23(count($b['data'])===1&&(int)$b['data'][0]['id']===1,'Busqueda permitida');
 denied23(fn()=>$c->ver(request23($uid),'proveedores',999),404);
}
foreach([2=>403,4=>403,6=>401,7=>403] as $uid=>$status){
 denied23(fn()=>$c->listar(request23($uid),'proveedores'),$status);
 denied23(fn()=>$c->ver(request23($uid),'proveedores',1),$status);
 denied23(fn()=>$c->listar(request23($uid,['buscar'=>'Proveedor CI A']),'proveedores'),$status);
}
DB::table('roles_submodulos')->where('rol_id',1)->delete();
DB::table('roles_submodulos')->insert(['rol_id'=>1,'submodulo'=>'proveedores_listado','ver'=>0,'gestionar'=>0]);
denied23(fn()=>$c->ver(request23(1),'proveedores',1),403);
DB::table('roles_submodulos')->where('rol_id',1)->delete();
ok23((int)$c->ver(request23(1),'proveedores',1)->getData(true)['id']===1,'Derecho heredado restaurado');
ok23(DB::table('proveedores')->count()===2,'Sin modificaciones de proveedores');
echo "V109G23C_PROVEEDORES_ACL_OK\n";
