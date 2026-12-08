<?php
declare(strict_types=1);
// Test exact candidate fragments against isolated real MariaDB, never production.
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
function check(bool $ok,string $msg):void {if(!$ok)throw new RuntimeException($msg);}
check(config('app.env')==='testing' && DB::connection()->getDriverName()==='mysql' && config('database.connections.mysql.host')==='127.0.0.1' && (int)config('database.connections.mysql.port')===13359 && config('database.connections.mysql.username')==='rutahd_fixture' && DB::getDatabaseName()==='rutahyd_perfiles_ci' && !config('database.connections.mysql.url'),'Solo fixture');
check(DB::selectOne('SELECT DATABASE() AS db')->db==='rutahyd_perfiles_ci','Base');
$file=__DIR__.'/fixtures/perfiles-v109/ProductoComercialControlador.php';
$source=file_get_contents($file);
check(hash('sha256',$source)==='82d273374d274710659c3a9fd5f63839623d446d01b690e0cec126dac698df0e','Candidato exacto');
check(!str_contains($source,'Schema::')&&!str_contains(strtoupper($source),'INFORMATION_SCHEMA'),'Sin introspeccion');
$start=strpos($source,'        $fotos=collect();');
$end=strpos($source,'        $impuestos=', $start);
$read=substr($source,$start,$end-$start);
$start=strpos($source,"                try {\n                    DB::table('productos_fotos')");
$end=strpos($source,"\n            }\n            \$costo=", $start);
$write=substr($source,$start,$end-$start);
check(str_contains($read,'self::tablaFotosAusente')&&str_contains($write,'self::tablaFotosAusente'),'Bloques exactos');
require $file;
$method=new ReflectionMethod(\App\Http\Controllers\ProductoComercialControlador::class,'tablaFotosAusente');
// Execute the exact read/write blocks in a fixture class delegating the predicate to the real candidate.
class FotosFixture {
 public static function tablaFotosAusente(QueryException $e):bool {global $method;return $method->invoke(null,$e);}
 public static function run(string $fragment,array $ids=[],int $id=1,array $cambios=[]):array {
  eval('use Illuminate\\Database\\QueryException; use Illuminate\\Support\\Facades\\DB; '.$fragment);
  return [$fotosDisponibles??null,$fotos??null];
 }
}
check(!DB::select("SHOW TABLES LIKE 'productos_fotos'"),'Tabla fixture inicialmente ausente');
[$available,$rows]=FotosFixture::run($read,[1]);check(!$available&&$rows->isEmpty(),'Ausente');
[$available]=FotosFixture::run($read,[]);check(!$available,'Ausente vacio');
DB::statement('CREATE TABLE productos_fotos (id INT PRIMARY KEY,producto_id INT NOT NULL,sku VARCHAR(40),actualizado_en DATETIME) ENGINE=InnoDB');
DB::table('productos_fotos')->insert([['id'=>1,'producto_id'=>1,'sku'=>'A'],['id'=>2,'producto_id'=>1,'sku'=>'A'],['id'=>3,'producto_id'=>2,'sku'=>'B']]);
[$available,$rows]=FotosFixture::run($read,[1]);check($available&&(int)$rows->get(1)===2&&$rows->count()===1,'Conteo');
[$available,$rows]=FotosFixture::run($read,[]);check($available&&$rows->isEmpty(),'Pagina vacia');
DB::transaction(fn()=>FotosFixture::run($write,[],1,['sku'=>'C']));
check(DB::table('productos_fotos')->where('producto_id',1)->where('sku','C')->count()===2,'SKU');
try {DB::transaction(function()use($write){FotosFixture::run($write,[],1,['sku'=>'D']);throw new RuntimeException('rollback fixture');});throw new LogicException('Rollback no lanzado');}catch(RuntimeException $e){check($e->getMessage()==='rollback fixture','Rollback esperado');}
check(DB::table('productos_fotos')->where('sku','C')->count()===2,'Rollback SKU');
DB::statement('ALTER TABLE productos_fotos DROP COLUMN sku');
try {FotosFixture::run($write,[],1,['sku'=>'E']);throw new LogicException('Error ocultado');}catch(QueryException $e){check((int)$e->errorInfo[1]===1054&&!FotosFixture::tablaFotosAusente($e),'Error columna propagado');}
DB::statement('DROP TABLE productos_fotos');
DB::transaction(fn()=>FotosFixture::run($write,[],1,['sku'=>'F']));
echo "PRODUCTOS_FOTOS_SQL_DIRECTO_OK\n";
