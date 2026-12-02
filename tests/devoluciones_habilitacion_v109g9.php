<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
$app=require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Http\Controllers\DevolucionesInventarioControlador as Devoluciones;
use App\Http\Middleware\AutenticarToken;
use App\Http\Middleware\AutorizarPermiso;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function rejected(callable $fn,int $status):void{
    try{$fn();}catch(HttpExceptionInterface $e){check($e->getStatusCode()===$status,'HTTP inesperado');return;}
    throw new RuntimeException('Solicitud indebida aceptada');
}
check(config('app.env')==='testing'&&DB::connection()->getDriverName()==='sqlite'&&DB::getDatabaseName()===':memory:','Solo CI aislado');
$expected=[
    'mixto_verificado'=>false,'mixto_referencias_verificadas'=>false,
    'historial_verificado'=>true,'clase_operacion'=>'AJUSTE','tipo_documento_interno'=>11,
    'origenes_verificados'=>[602=>['origen'=>'COMPRA_DISPONIBLE']],
    'contratos'=>[602=>['regla'=>'DEVOLUCION_PROVEEDOR','indicador'=>7,'valorizacion'=>'ESPECIFICA_CPP_RESIDUAL']],
    'referencias_verificadas'=>true,'escrituras'=>true,'integracion_comercial_verificada'=>true,'aislamiento_verificado'=>true,
];
check(config('devoluciones')===$expected,'Configuración de candidato no exacta');
check(Devoluciones::habilitado(),'Contrato 602 no habilitado');
$routes=[
 'capacidades|GET'=>'ver','origenes|GET'=>'gestionar','origenes/{kid}|GET'=>'gestionar',
 '|GET'=>'ver','{id}|GET'=>'ver','{id}/respaldos/{adjunto}|GET'=>'ver',
 'revision|POST'=>'gestionar','|POST'=>'gestionar','{id}/aprobar|POST'=>'aprobar',
 '{id}/anular|POST'=>'anular','{id}/confirmar|POST'=>'confirmar'
];
$found=[];
foreach(Route::getRoutes()->getRoutes() as $route){
    $prefix='api/v1/inventario/devoluciones';
    if(!str_starts_with($route->uri(),$prefix))continue;
    $suffix=ltrim(substr($route->uri(),strlen($prefix)),'/').'|'.$route->methods()[0];
    check(isset($routes[$suffix])&&!isset($found[$suffix]),'Ruta imprevista '.$suffix);
    $mw=$route->gatherMiddleware();
    check(in_array('token.rutahd',$mw,true)&&in_array('permiso.rutahd:inventario.operaciones.'.$routes[$suffix],$mw,true),'Permiso o JWT ausente');
    $found[$suffix]=true;
    $request=Request::create('/'.str_replace(['{id}','{kid}','{adjunto}'],'1',$route->uri()),$route->methods()[0],[],[],[],['HTTP_ACCEPT'=>'application/json']);
    $response=$app->make(\Illuminate\Contracts\Http\Kernel::class)->handle($request);
    check($response->getStatusCode()===401,'Ruta sin token no devuelve 401: '.$suffix);
}
check(count($found)===11,'Cantidad de rutas distinta');
echo "V109G9_RUTAS_JWT_OK\n";
DB::statement('CREATE TABLE permisos(id INTEGER PRIMARY KEY,codigo TEXT)');
DB::statement('CREATE TABLE roles_permisos(rol_id INTEGER,permiso_id INTEGER)');
DB::table('permisos')->insert(['id'=>1,'codigo'=>'inventario.operaciones.ver']);
DB::table('roles_permisos')->insert(['rol_id'=>1,'permiso_id'=>1]);
$perm=new AutorizarPermiso();
$r=Request::create('/');
$r->setUserResolver(fn()=>(object)['activo'=>1,'rol_id'=>1,'rol'=>(object)['codigo'=>'operador']]);
$next=fn()=>response('OK');
check($perm->handle($r,$next,'inventario.operaciones.ver')->getContent()==='OK','Lectura permitida');
foreach(['gestionar','aprobar','anular','confirmar'] as $action)
    rejected(fn()=>$perm->handle($r,$next,'inventario.operaciones.'.$action),403);
echo "V109G9_PERMISOS_OK\n";
foreach(['historial_verificado','referencias_verificadas','escrituras','integracion_comercial_verificada','aislamiento_verificado'] as $key){
    config(['devoluciones'=>$expected]);config(['devoluciones.'.$key=>false]);
    check(!Devoluciones::habilitado(),'Guarda no efectiva '.$key);
}
config(['devoluciones'=>$expected]);
config(['devoluciones.contratos'=>[601=>['regla'=>'DEVOLUCION_PROVEEDOR','indicador'=>7,'valorizacion'=>'ESPECIFICA_CPP_RESIDUAL']]]);
check(!Devoluciones::habilitado(),'Motivo ajeno habilitado');
config(['devoluciones'=>$expected]);
config(['devoluciones.escrituras'=>false]);
$c=new Devoluciones();
check($c->capacidades(Request::create('/'))->getData(true)===['habilitado'=>false,'motivos'=>[],'mixto'=>false],'Cierre runtime no efectivo');
echo "V109G9_GUARDAS_OK\n";
echo "V109G9_VALIDACION_OK\n";
