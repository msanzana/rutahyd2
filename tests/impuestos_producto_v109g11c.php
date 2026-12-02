<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use App\Services\ImpuestosProducto;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

function checkTax(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);}
function rejectTax(callable $f,int $status): void {
    try{$f();}catch(HttpExceptionInterface $e){checkTax($e->getStatusCode()===$status,'HTTP inesperado');return;}
    throw new RuntimeException('Se aceptó una operación inválida');
}
checkTax(config('app.env')==='testing'&&DB::connection()->getDriverName()==='mysql'
    &&config('database.connections.mysql.host')==='127.0.0.1'
    &&DB::getDatabaseName()==='rutahyd_v109g11c_ci'
    &&DB::selectOne('SELECT DATABASE() AS db')->db==='rutahyd_v109g11c_ci','Solo MariaDB CI aislado');
$tax=new ImpuestosProducto();
checkTax(!ImpuestosProducto::habilitado()&&$tax->catalogo()===[]&&$tax->porProductos([1])->isEmpty(),'Guarda cerrada');
rejectTax(fn()=>DB::transaction(fn()=>$tax->sincronizar(1,[])),409);
DB::statement('CREATE TABLE productos(id BIGINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
foreach(explode(';',preg_replace('/^--.*$/m','',file_get_contents(dirname(__DIR__).'/database/espanol/51_impuestos_productos_ddl.sql'))) as $stmt){
    if(trim($stmt)!=='')DB::statement(trim($stmt));
}
DB::unprepared(file_get_contents(dirname(__DIR__).'/database/espanol/51_impuestos_productos_semillas.sql'));
DB::table('productos')->insert([['id'=>1],['id'=>2]]);
config(['productos_impuestos.habilitado'=>true]);
checkTax(count($tax->catalogo())===33&&DB::table('impuestos')->whereNotNull('codigo_sii_retencion_total')->count()===7,'Catálogo incompleto');
$id=fn(int $c)=>(int)DB::table('impuestos')->where('codigo_sii',$c)->value('id');
$a=$id(27);$b=$id(271);$c=$id(19);$d=$id(14);
DB::transaction(fn()=>$tax->sincronizar(1,[$a,$c]));
checkTax($tax->porProductos([1,2])->get(1)->count()===2&&!$tax->porProductos([1,2])->has(2),'Asignación cruzada');
rejectTax(fn()=>DB::transaction(fn()=>$tax->sincronizar(1,[$a,$b])),422);
rejectTax(fn()=>DB::transaction(fn()=>$tax->sincronizar(1,[$d])),422);
rejectTax(fn()=>DB::transaction(fn()=>$tax->sincronizar(1,[$a,$a])),422);
rejectTax(fn()=>DB::transaction(fn()=>$tax->sincronizar(1,[99999])),422);
checkTax($tax->porProductos([1])->get(1)->count()===2,'Rollback no preservó vínculos');
DB::transaction(fn()=>$tax->sincronizar(1,[$b]));
checkTax(DB::table('productos_impuestos')->where('producto_id',1)->count()===3
    &&$tax->porProductos([1])->get(1)->count()===1,'Baja lógica incorrecta');
DB::transaction(fn()=>$tax->sincronizar(1,[$a]));
checkTax(DB::table('productos_impuestos')->where('producto_id',1)->count()===3
    &&(int)$tax->porProductos([1])->get(1)->first()->id===$a,'Reactivación no idempotente');
echo "V109G11C_IMPUESTOS_CATALOGO_OK\nV109G11C_IMPUESTOS_PIVOTE_OK\nV109G11C_IMPUESTOS_GUARDAS_OK\n";
