<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use App\Services\PresentacionesComercialesProducto as S;
use App\Http\Controllers\OrdenesCompraControlador;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function checkD(bool $ok,string $msg):void {if(!$ok)throw new RuntimeException($msg);}
function rejectD(callable $f,int $status):void {
    try{$f();}catch(HttpExceptionInterface $e){checkD($e->getStatusCode()===$status,'HTTP inesperado');return;}
    throw new RuntimeException('Operación inválida aceptada');
}
checkD(config('app.env')==='testing'&&DB::connection()->getDriverName()==='mysql'
    &&config('database.connections.mysql.host')==='127.0.0.1'
    &&DB::getDatabaseName()==='rutahyd_v109g11d3_ci'
    &&DB::selectOne('SELECT DATABASE() AS db')->db==='rutahyd_v109g11d3_ci','Solo MariaDB CI aislado');
$s=new S();
checkD($s->opcionesCompra(1,[1])===[],'Guarda cerrada');
DB::statement('CREATE TABLE productos(id BIGINT UNSIGNED PRIMARY KEY,activo TINYINT NOT NULL,costo_neto DECIMAL(28,8),costo_promedio_ponderado DECIMAL(28,8)) ENGINE=InnoDB');
DB::statement('CREATE TABLE proveedores(id BIGINT UNSIGNED PRIMARY KEY,activo TINYINT NOT NULL) ENGINE=InnoDB');
DB::statement('CREATE TABLE productos_proveedores(id BIGINT UNSIGNED PRIMARY KEY,producto_id BIGINT UNSIGNED NOT NULL,proveedor_id BIGINT UNSIGNED NOT NULL,activo TINYINT NOT NULL,costo_proveedor DECIMAL(15,4),UNIQUE KEY pp(producto_id,proveedor_id), FOREIGN KEY(producto_id) REFERENCES productos(id), FOREIGN KEY(proveedor_id) REFERENCES proveedores(id)) ENGINE=InnoDB');
DB::statement('CREATE TABLE presentaciones_productos(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,producto_id BIGINT UNSIGNED NOT NULL,nombre VARCHAR(150) NOT NULL,unidades_por_envase DECIMAL(28,8) NOT NULL,activo TINYINT NOT NULL DEFAULT 1,codigo_barras VARCHAR(80) NULL,precio_neto DECIMAL(15,4) NOT NULL,tasa_iva DECIMAL(5,2) NOT NULL,actualizado_en DATETIME DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY pn(producto_id,nombre),FOREIGN KEY(producto_id) REFERENCES productos(id)) ENGINE=InnoDB');
DB::statement('INSERT INTO productos VALUES (1,1,500,450),(2,1,100,90)');
DB::statement('INSERT INTO proveedores VALUES (1,1),(2,1)');
DB::statement('INSERT INTO productos_proveedores VALUES (10,1,1,1,500),(11,1,2,1,520),(12,2,1,1,100)');
DB::statement("INSERT INTO presentaciones_productos (id,producto_id,nombre,unidades_por_envase,activo,precio_neto,tasa_iva) VALUES (20,1,'Unidad',1,1,890,19),(22,2,'Unidad',1,1,150,19)");
foreach(explode(';',preg_replace('/^--.*$/m','',file_get_contents(dirname(__DIR__).'/database/espanol/52_presentaciones_proveedores_ddl.sql'))) as $stmt){
    if(trim($stmt)!=='')DB::statement(trim($stmt));
}

DB::statement('CREATE TABLE condiciones_tributarias(id BIGINT UNSIGNED PRIMARY KEY,codigo VARCHAR(40))');
DB::statement("INSERT INTO condiciones_tributarias VALUES (1,'AFECTO')");
DB::statement('ALTER TABLE productos ADD condicion_tributaria_id BIGINT UNSIGNED NOT NULL DEFAULT 1');
config(['productos_presentaciones.habilitado'=>true,'compras_unidades.habilitado'=>true]);
DB::statement("INSERT INTO presentaciones_productos (id,producto_id,nombre,unidades_por_envase,activo,precio_neto,tasa_iva) VALUES (24,1,'Caja 12',12,1,0,19),(25,1,'Caja 24',24,1,0,19)");
DB::transaction(fn()=>$s->sincronizarVinculo(10,[['presentacion_id'=>24,'preferente'=>true,'codigo_comercial'=>'C12']]));
DB::transaction(fn()=>$s->sincronizarVinculo(11,[['presentacion_id'=>25,'preferente'=>true,'codigo_comercial'=>'C24']]));
$controller=new OrdenesCompraControlador();
$costs=$controller->costosProductos(Request::create('/','POST',['proveedor_id'=>1,'productos'=>[1,2]]))->getData(true);
checkD(count($costs['costos'])===2,'Faltan costos');
$opts=array_column($costs['costos'],null,'producto_id');
checkD($opts[1]['presentaciones_compra'][0]['id']==='24'&&$opts[1]['presentaciones_compra'][0]['preferente']===true
    &&$opts[1]['presentaciones_compra'][0]['codigo_comercial']==='C12'&&$opts[2]['presentaciones_compra']===[],'Filtro proveedor incorrecto');
checkD($s->opcionesCompra(2,[1])[1][0]['id']==='25','Presentación cruzada');
$method=new ReflectionMethod($controller,'prepararLineas');
$line=['producto_id'=>1,'cantidad'=>'24.000','costo_unitario_neto'=>'500.0000','unidad_comercial'=>[
    'presentacion_id'=>24,'factor'=>'12','cantidad_documentada_comercial'=>'2','costo_comercial'=>'6000']];
$prepare=fn(int $pid,array $items,array $history=[])=>DB::transaction(fn()=>$method->invoke($controller,$pid,$items,$history));
[$rows,$totals]=$prepare(1,[$line]);
checkD($rows[0]['presentacion_compra_id']===24&&$totals['subtotal_neto']==='12000.00'&&$totals['total_bruto']==='14280.00','Importe o snapshot incorrecto');
rejectD(fn()=>$prepare(2,[$line]),422);
$base=['producto_id'=>2,'cantidad'=>'1','costo_unitario_neto'=>'100'];
[$baseRows]=$prepare(1,[$base]);
checkD(!isset($baseRows[0]['presentacion_compra_id']),'Modo base no preservado');
DB::transaction(fn()=>$s->sincronizarVinculo(10,[]));
rejectD(fn()=>$prepare(1,[$line]),422);
[$old]=$prepare(1,[$line],[1=>(object)$rows[0]]);
checkD($old[0]['presentacion_compra_id']===24&&$old[0]['factor_compra_snapshot']===$rows[0]['factor_compra_snapshot'],'Histórico modificado');
echo "V109G11D3_OPCIONES_OK\nV109G11D3_OC_OK\nV109G11D3_HISTORICO_OK\n";
