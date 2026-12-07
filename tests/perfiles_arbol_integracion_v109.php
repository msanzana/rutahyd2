<?php
declare(strict_types=1);
// Fixture MariaDB efímero; jamás se conecta a la base real.
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(static function(\Throwable $e):void{fwrite(STDERR,get_class($e).': '.$e->getMessage().PHP_EOL);exit(1);});
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Firebase\JWT\JWT;
function ok(bool $condition,string $why):void{if(!$condition)throw new RuntimeException($why);}
ok(config('app.env')==='testing'&&DB::connection()->getDriverName()==='mysql'
 &&config('database.connections.mysql.host')==='127.0.0.1'
 &&(int)config('database.connections.mysql.port')===13359
 &&config('database.connections.mysql.username')==='rutahd_fixture'
 &&DB::getDatabaseName()==='rutahyd_perfiles_ci'
 &&!config('database.connections.mysql.url'),'Solo fixture aislado');
ok(DB::selectOne('SELECT DATABASE() AS db')->db==='rutahyd_perfiles_ci'&&DB::select('SHOW TABLES')===[],'Base no vacía');
$ddl=[
 'roles'=>'id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,codigo VARCHAR(40) UNIQUE,nombre VARCHAR(100),descripcion VARCHAR(255) NULL,creado_en DATETIME,actualizado_en DATETIME',
 'usuarios'=>'id BIGINT UNSIGNED PRIMARY KEY,rol_id BIGINT UNSIGNED,activo TINYINT',
 'tokens_acceso'=>'id BIGINT UNSIGNED PRIMARY KEY,usuario_id BIGINT UNSIGNED,hash_token CHAR(64),expira_en DATETIME',
 'permisos'=>'id BIGINT UNSIGNED PRIMARY KEY,codigo VARCHAR(150) UNIQUE',
 'roles_permisos'=>'rol_id BIGINT UNSIGNED,permiso_id BIGINT UNSIGNED,PRIMARY KEY(rol_id,permiso_id)',
 'roles_submodulos'=>'rol_id BIGINT UNSIGNED,submodulo VARCHAR(80),ver TINYINT,gestionar TINYINT,actualizado_en DATETIME,PRIMARY KEY(rol_id,submodulo)',
];
foreach($ddl as $t=>$d)DB::statement("CREATE TABLE $t ($d) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
DB::table('roles')->insert([
 ['id'=>1,'codigo'=>'administrador','nombre'=>'Administrador'],
 ['id'=>2,'codigo'=>'operador','nombre'=>'Operador']
]);
$codes=['compras.gestionar','productos.catalogos.rubros.ver','productos.catalogos.rubros.gestionar','reservado.privado','usuarios.gestionar','productos.gestionar'];
foreach($codes as $i=>$code)DB::table('permisos')->insert(['id'=>$i+1,'codigo'=>$code]);
DB::table('roles_permisos')->insert([['rol_id'=>2,'permiso_id'=>1],['rol_id'=>2,'permiso_id'=>4]]);
config(['rutahd.jwt_secret'=>str_repeat('fixture-perfiles-',4),'rutahd.jwt_issuer'=>'ci-perfiles','rutahd.jwt_audience'=>'ci-perfiles','cache.default'=>'array']);
$tokens=[];
foreach([1,2] as $id){
 DB::table('usuarios')->insert(['id'=>$id,'rol_id'=>$id,'activo'=>1]);
 $jti=hash('sha256','fixture-'.$id);
 DB::table('tokens_acceso')->insert(['id'=>$id,'usuario_id'=>$id,'hash_token'=>hash('sha256',$jti),'expira_en'=>now()->addHour()]);
 $tokens[$id]=JWT::encode(['iss'=>'ci-perfiles','aud'=>'ci-perfiles','sub'=>(string)$id,'jti'=>$jti,'iat'=>time()-2,'nbf'=>time()-2,'exp'=>time()+600],config('rutahd.jwt_secret'),'HS256');
}
$kernel=$app->make(\Illuminate\Contracts\Http\Kernel::class);
function callApi(string $method,string $path,?int $uid=null,?array $data=null):array{
 global $kernel,$tokens;
 $headers=['HTTP_ACCEPT'=>'application/json','CONTENT_TYPE'=>'application/json'];
 if($uid!==null)$headers['HTTP_AUTHORIZATION']='Bearer '.$tokens[$uid];
 $req=Request::create('/api/v1/perfiles/gestion'.$path,$method,[],[],[],$headers,$data===null?null:json_encode($data,JSON_THROW_ON_ERROR));
 $res=$kernel->handle($req);$kernel->terminate($req,$res);
 return [$res->getStatusCode(),json_decode($res->getContent(),true)];
}
ok(callApi('GET','')[0]===401,'JWT obligatorio');
ok(callApi('GET','',2)[0]===403,'Lectura solo administrador');
[$status,$res]=callApi('GET','',1);
ok($status===200&&count($res['roles'])===2,'Listado');
$operador=array_values(array_filter($res['roles'],fn($r)=>$r['id']===2))[0];
$admin=array_values(array_filter($res['roles'],fn($r)=>$r['id']===1))[0];
ok($admin['editable']===false&&$operador['submodulos']['proveedores_listado']===null,'Administrador / herencia');
$sub=array_fill_keys(array_keys($res['submodulos']),['ver'=>false,'gestionar'=>false]);
$payload=['nombre'=>'Nuevo operativo','descripcion'=>null,'permisos'=>[],'submodulos'=>$sub];
ok(callApi('POST','',2,$payload)[0]===403,'Alta no administrador');
$forbidden=$payload;$forbidden['permisos']=['usuarios.gestionar'];
ok(callApi('POST','',1,$forbidden)[0]===422,'Permiso reservado');
ok(DB::table('roles')->count()===2,'Sin altas ante rechazo');
$invalid=$payload;$invalid['permisos']=['productos.catalogos.rubros.gestionar'];
ok(callApi('POST','',1,$invalid)[0]===422,'Gestionar catálogo sin Ver');
$payload['permisos']=['productos.catalogos.rubros.ver','productos.catalogos.rubros.gestionar'];
[$status,$made]=callApi('POST','',1,$payload);
ok($status===201,'Alta real: '.json_encode($made));
$new=$made['rol'];
ok($new['id']>2&&$new['editable']&&count($new['permisos'])===2&&$new['submodulos']===$sub,'Alta mínima');
$edit=['nombre'=>'Operador editado','descripcion'=>'Descripción','permisos'=>['compras.gestionar'],'submodulos'=>$operador['submodulos'],'revision'=>$operador['revision']];
$protected=$edit;$protected['revision']=$admin['revision'];
ok(callApi('PUT','/1',1,$protected)[0]===403,'Administrador protegido');
ok(callApi('PUT','/2',2,$edit)[0]===403,'Edición no administrador');
[$status,$updated]=callApi('PUT','/2',1,$edit);
ok($status===200,'Edición real: '.json_encode($updated));
ok(in_array('reservado.privado',$updated['rol']['permisos'],true)&&$updated['rol']['submodulos']['proveedores_listado']===null,'Preserva reservado y herencia');
ok(callApi('PUT','/2',1,$edit)[0]===409,'Revisión obsoleta');
$edit['revision']=$updated['rol']['revision'];$edit['submodulos']['proveedores_listado']=['ver'=>true,'gestionar'=>false];
[$status,$updated]=callApi('PUT','/2',1,$edit);
ok($status===200&&$updated['rol']['submodulos']['proveedores_listado']['ver']===true,'Restricción explícita');
$edit['revision']=$updated['rol']['revision'];$edit['submodulos']['proveedores_listado']=null;
[$status,$updated]=callApi('PUT','/2',1,$edit);
ok($status===200&&$updated['rol']['submodulos']['proveedores_listado']===null,'Restaurar herencia explícita');
ok((int)DB::table('usuarios')->where('id',2)->value('rol_id')===2,'No reasigna usuarios');
ok(DB::table('roles')->count()===3,'Solo alta autorizada');
echo "PERFILES_ARBOL_HTTP_ACL_OK\n";
