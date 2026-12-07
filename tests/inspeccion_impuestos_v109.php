<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use App\Http\Controllers\ImpuestosControlador;
use App\Services\ImpuestosProducto;
function ck($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
ck(config('app.env')==='testing'&&DB::connection()->getDriverName()==='mysql'&&config('database.connections.mysql.host')==='127.0.0.1'&&DB::getDatabaseName()==='rutahyd_inspeccion_ci'&&DB::selectOne('SELECT DATABASE() AS db')->db==='rutahyd_inspeccion_ci','Base aislada obligatoria');
DB::statement('CREATE TABLE roles(id BIGINT UNSIGNED PRIMARY KEY,codigo VARCHAR(80) NOT NULL) ENGINE=InnoDB');
DB::statement('CREATE TABLE usuarios(id BIGINT UNSIGNED PRIMARY KEY,rol_id BIGINT UNSIGNED NOT NULL,activo TINYINT NOT NULL) ENGINE=InnoDB');
DB::statement('CREATE TABLE tokens_acceso(id BIGINT UNSIGNED PRIMARY KEY,usuario_id BIGINT UNSIGNED NOT NULL,hash_token CHAR(64) NOT NULL,expira_en DATETIME NOT NULL) ENGINE=InnoDB');
DB::statement('CREATE TABLE productos(id BIGINT UNSIGNED PRIMARY KEY,costo_neto DECIMAL(28,8),costo_promedio_ponderado DECIMAL(28,8)) ENGINE=InnoDB');
DB::statement('CREATE TABLE registros_auditoria(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,usuario_id BIGINT UNSIGNED NULL,accion VARCHAR(80) NOT NULL,tipo_entidad VARCHAR(80) NOT NULL,entidad_id BIGINT UNSIGNED NULL,valores_anteriores LONGTEXT,valores_nuevos LONGTEXT,creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,KEY(tipo_entidad,entidad_id),FOREIGN KEY(usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL) ENGINE=InnoDB');
foreach(explode(';',preg_replace('/^--.*$/m','',file_get_contents(dirname(__DIR__).'/database/espanol/51_impuestos_productos_ddl.sql'))) as $s)if(trim($s)!=='')DB::statement(trim($s));
DB::unprepared(file_get_contents(dirname(__DIR__).'/database/espanol/51_impuestos_productos_semillas.sql'));
DB::table('roles')->insert([['id'=>1,'codigo'=>'administrador'],['id'=>2,'codigo'=>'operador']]);
DB::table('usuarios')->insert([['id'=>1,'rol_id'=>1,'activo'=>1],['id'=>2,'rol_id'=>2,'activo'=>1]]);
DB::table('productos')->insert([['id'=>1,'costo_neto'=>500,'costo_promedio_ponderado'=>450],['id'=>2,'costo_neto'=>100,'costo_promedio_ponderado'=>90]]);
config(['rutahd.jwt_secret'=>str_repeat('ci-inspeccion-fixture-',3),'rutahd.jwt_issuer'=>'ci-inspeccion','rutahd.jwt_audience'=>'ci-inspeccion']);
function token(int $uid):string{
 $jti=hash('sha256','fixture-'.$uid);
 DB::table('tokens_acceso')->insert(['id'=>$uid,'usuario_id'=>$uid,'hash_token'=>hash('sha256',$jti),'expira_en'=>now()->addHour()]);
 return \Firebase\JWT\JWT::encode(['iss'=>config('rutahd.jwt_issuer'),'aud'=>config('rutahd.jwt_audience'),'sub'=>(string)$uid,'jti'=>$jti,'iat'=>time()-2,'nbf'=>time()-2,'exp'=>time()+600],config('rutahd.jwt_secret'),'HS256');
}
$a=token(1);$b=token(2);
// Register only the two new route definitions, copied verbatim from candidate route contract.
Route::prefix('api/v1')->middleware('token.rutahd')->group(function(){
 Route::get('/impuestos',[ImpuestosControlador::class,'listar'])->middleware('throttle:60,1');
 Route::put('/impuestos/{id}',[ImpuestosControlador::class,'actualizar'])->whereNumber('id')->middleware('throttle:20,1');
});
function callTax(string $method,string $uri,?string $token,int $expected,array $body=[]):array{
 global $app;
 $headers=['HTTP_ACCEPT'=>'application/json','CONTENT_TYPE'=>'application/json'];
 if($token!==null)$headers['HTTP_AUTHORIZATION']='Bearer '.$token;
 $r=Request::create('/api/v1'.$uri,$method,[],[],[],$headers,$method==='PUT'?json_encode($body,JSON_THROW_ON_ERROR):null);
 $kernel=$app->make(\Illuminate\Contracts\Http\Kernel::class);$res=$kernel->handle($r);
 $status=$res->getStatusCode();$data=json_decode($res->getContent(),true);$kernel->terminate($r,$res);
 ck($status===$expected,"HTTP $method $uri expected $expected got $status ".json_encode($data));return $data??[];
}
ck(!ImpuestosProducto::habilitado(),'Guarda inicial');
callTax('GET','/impuestos',null,401);
callTax('GET','/impuestos',$b,403);
callTax('GET','/impuestos',$a,409);
config(['productos_impuestos.habilitado'=>true]);
$page=callTax('GET','/impuestos',$a,200);ck($page['total']===33&&count($page['data'])===25,'Paginador');
$page2=callTax('GET','/impuestos?page=2',$a,200);ck(count($page2['data'])===8,'Pagina dos');
$x=callTax('GET','/impuestos?buscar=27',$a,200);ck($x['total']===1&&(int)$x['data'][0]['codigo_sii']===27,'Busqueda');
$t=$x['data'][0];$id=(int)$t['id'];$uri='/impuestos/'.$id;$old=$t['observacion'];$new='Observación nueva de prueba';
$before=(array)DB::table('impuestos')->where('id',$id)->first();
callTax('PUT',$uri,$b,403,['observacion'=>$new,'observacion_anterior'=>$old]);
callTax('PUT',$uri,$a,422,['observacion'=>$new,'observacion_anterior'=>$old,'valor_referencia'=>99]);
callTax('PUT',$uri,$a,409,['observacion'=>$new,'observacion_anterior'=>'Version anterior falsa']);
ck(DB::table('registros_auditoria')->count()===0,'Rechazo sin escritura');
callTax('PUT',$uri,$a,200,['observacion'=>$new,'observacion_anterior'=>$old]);
$after=(array)DB::table('impuestos')->where('id',$id)->first();
ck($after['observacion']===$new,'Observacion');
unset($before['observacion'],$before['actualizado_en'],$after['observacion'],$after['actualizado_en']);ck($before===$after,'Datos oficiales intactos');
$log=DB::table('registros_auditoria')->first();ck((int)$log->usuario_id===1&&$log->accion==='IMPUESTO_OBSERVACION'&&(int)$log->entidad_id===$id&&json_decode($log->valores_anteriores,true)['observacion']===$old&&json_decode($log->valores_nuevos,true)['observacion']===$new,'Auditoria');
callTax('PUT',$uri,$a,200,['observacion'=>$new,'observacion_anterior'=>$new]);ck(DB::table('registros_auditoria')->count()===1,'Idempotencia');
echo "INSPECCION_IMPUESTOS_HTTP_ACL_AUDITORIA_OK\n";
$tax=new ImpuestosProducto();$master=(array)DB::table('productos')->where('id',1)->first();
DB::transaction(fn()=>$tax->sincronizar(1,[$id]));ck($tax->porProductos([1,2])->get(1)->count()===1&&!$tax->porProductos([1,2])->has(2),'Asignacion aislada');
$other=(int)DB::table('impuestos')->where('codigo_sii',271)->value('id');
try{DB::transaction(fn()=>$tax->sincronizar(1,[$id,$other]));throw new RuntimeException('Exclusividad no aplicada');}catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){ck($e->getStatusCode()===422,'Exclusividad');}
ck($tax->porProductos([1])->get(1)->count()===1,'Rollback');
DB::transaction(fn()=>$tax->sincronizar(1,[]));ck($tax->porProductos([1])->isEmpty(),'Baja logica');
ck((array)DB::table('productos')->where('id',1)->first()===$master,'Costo CPP intactos');
config(['productos_impuestos.habilitado'=>false]);callTax('GET','/impuestos',$a,409);
echo "INSPECCION_IMPUESTOS_ASIGNACION_GUARDAS_OK\n";

/* Stock: isolated two-branch fixture; no production guard changes. */
DB::statement('ALTER TABLE productos ADD sku VARCHAR(80), ADD nombre VARCHAR(160)');
DB::table('productos')->where('id',1)->update(['sku'=>'0001','nombre'=>'Producto local']);
DB::table('productos')->where('id',2)->update(['sku'=>'0002','nombre'=>'Producto ajeno']);
DB::statement('CREATE TABLE sucursales(id BIGINT UNSIGNED PRIMARY KEY,nombre VARCHAR(160),activo TINYINT NOT NULL) ENGINE=InnoDB');
DB::statement('CREATE TABLE bodegas(id BIGINT UNSIGNED PRIMARY KEY,nombre VARCHAR(160),activo TINYINT NOT NULL) ENGINE=InnoDB');
DB::statement('CREATE TABLE inventario_bodegas_sucursales(bodega_id BIGINT UNSIGNED PRIMARY KEY,sucursal_id BIGINT UNSIGNED) ENGINE=InnoDB');
DB::statement('CREATE TABLE sesiones_sucursales(token_acceso_id BIGINT UNSIGNED PRIMARY KEY,sucursal_id BIGINT UNSIGNED) ENGINE=InnoDB');
DB::statement('CREATE TABLE usuarios_sucursales(usuario_id BIGINT UNSIGNED,sucursal_id BIGINT UNSIGNED,activo TINYINT,PRIMARY KEY(usuario_id,sucursal_id)) ENGINE=InnoDB');
DB::statement('CREATE TABLE permisos(id BIGINT UNSIGNED PRIMARY KEY,codigo VARCHAR(100)) ENGINE=InnoDB');
DB::statement('CREATE TABLE roles_permisos(rol_id BIGINT UNSIGNED,permiso_id BIGINT UNSIGNED,PRIMARY KEY(rol_id,permiso_id)) ENGINE=InnoDB');
DB::statement('CREATE TABLE stock(id BIGINT UNSIGNED PRIMARY KEY,producto_id BIGINT UNSIGNED,bodega_id BIGINT UNSIGNED,disponible DECIMAL(28,8),transito DECIMAL(28,8),comprometido DECIMAL(28,8),cantidad_fisica DECIMAL(28,8)) ENGINE=InnoDB');
DB::table('sucursales')->insert([['id'=>1,'nombre'=>'Sucursal local','activo'=>1],['id'=>2,'nombre'=>'Sucursal ajena','activo'=>1]]);
DB::table('bodegas')->insert([['id'=>1,'nombre'=>'Central','activo'=>1],['id'=>2,'nombre'=>'Externa','activo'=>1]]);
DB::table('inventario_bodegas_sucursales')->insert([['bodega_id'=>1,'sucursal_id'=>1],['bodega_id'=>2,'sucursal_id'=>2]]);
DB::table('sesiones_sucursales')->insert([['token_acceso_id'=>1,'sucursal_id'=>1],['token_acceso_id'=>2,'sucursal_id'=>2]]);
DB::table('usuarios_sucursales')->insert(['usuario_id'=>2,'sucursal_id'=>2,'activo'=>1]);
DB::table('permisos')->insert(['id'=>1,'codigo'=>'inventario.gestionar']);
$rows=[];for($i=1;$i<=31;$i++)$rows[]=['id'=>$i,'producto_id'=>1,'bodega_id'=>1,'disponible'=>'4.12500000','transito'=>'1.00000000','comprometido'=>'0','cantidad_fisica'=>'4.12500000'];
$rows[]=['id'=>32,'producto_id'=>2,'bodega_id'=>2,'disponible'=>'99','transito'=>'0','comprometido'=>'0','cantidad_fisica'=>'99'];DB::table('stock')->insert($rows);
Route::prefix('api/v1')->middleware('token.rutahd')->group(function(){
 Route::get('/inventario-consultas/{modulo}',[\App\Http\Controllers\ComprasConsultasControlador::class,'listar'])->where('modulo','stock|kardex')->middleware('permiso.rutahd:inventario.gestionar');
});
$uri='/inventario-consultas/stock';
config(['compras_multisucursal.habilitado'=>false]);callTax('GET',$uri.'?exportar=1',$a,409);
config(['compras_multisucursal.habilitado'=>true]);
callTax('GET',$uri.'?exportar=1',null,401);callTax('GET',$uri.'?exportar=1',$b,403);
$stock=callTax('GET',$uri,$a,200);ck($stock['total']===31&&count($stock['data'])===25,'Stock paginado');
$all=callTax('GET',$uri.'?exportar=1',$a,200);ck($all['total']===31&&count($all['data'])===31&&$all['sucursal']['nombre']==='Sucursal local','Exportacion completa y local');
ck(count(array_filter($all['data'],fn($v)=>$v['bodega']!=='Central'))===0,'Sin fuga de bodega');
ck((string)$all['data'][0]['disponible']==='4.12500000','Precision');
$filtered=callTax('GET',$uri.'?exportar=1&buscar=0001&bodega_id=1',$a,200);ck($filtered['total']===31&&$filtered['filtros']['bodega']==='Central','Filtros');
$empty=callTax('GET',$uri.'?exportar=1&buscar=ninguno',$a,200);ck($empty['total']===0&&$empty['data']===[],'Vacio');
callTax('GET',$uri.'?exportar=1&bodega_id=2',$a,404);
DB::table('roles_permisos')->insert(['rol_id'=>2,'permiso_id'=>1]);
$other=callTax('GET',$uri.'?exportar=1',$b,200);ck($other['total']===1&&$other['data'][0]['sku']==='0002'&&$other['sucursal']['nombre']==='Sucursal ajena','Segundo usuario aislado');
$extra=[];for($i=33;$i<=5002;$i++){$extra[]=['id'=>$i,'producto_id'=>1,'bodega_id'=>1,'disponible'=>1,'transito'=>0,'comprometido'=>0,'cantidad_fisica'=>1];if(count($extra)===250){DB::table('stock')->insert($extra);$extra=[];}}if($extra)DB::table('stock')->insert($extra);
callTax('GET',$uri.'?exportar=1',$a,422);
ck(DB::table('stock')->count()===5002,'Exportacion no modifica stock');
config(['compras_multisucursal.habilitado'=>false]);echo "INSPECCION_STOCK_EXPORTACION_ACL_OK\n";
