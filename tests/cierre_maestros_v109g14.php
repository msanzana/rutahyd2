<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use App\Services\PresentacionesComercialesProducto as S;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function checkD(bool $ok,string $msg):void {if(!$ok)throw new RuntimeException($msg);}
function rejectD(callable $f,int $status):void {
    try{$f();}catch(HttpExceptionInterface $e){checkD($e->getStatusCode()===$status,'HTTP inesperado');return;}
    throw new RuntimeException('Operación inválida aceptada');
}
checkD(config('app.env')==='testing'&&DB::connection()->getDriverName()==='mysql'
    &&config('database.connections.mysql.host')==='127.0.0.1'
    &&DB::getDatabaseName()==='rutahyd_v109g14_ci'
    &&DB::selectOne('SELECT DATABASE() AS db')->db==='rutahyd_v109g14_ci','Solo MariaDB CI aislado');
$s=new S();
checkD(!S::habilitado()&&$s->porProductos([1])->isEmpty()&&$s->porVinculos([10])->isEmpty(),'Guarda cerrada');
rejectD(fn()=>DB::transaction(fn()=>$s->guardarAdicionales(1,[])),409);
rejectD(fn()=>DB::transaction(fn()=>$s->sincronizarVinculo(10,[])),409);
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

use App\Services\PresentacionPrincipalLegada;
use App\Services\ImpuestosProducto;
use Illuminate\Validation\ValidationException;
foreach(explode(';',preg_replace('/^--.*$/m','',file_get_contents(dirname(__DIR__).'/database/espanol/51_impuestos_productos_ddl.sql'))) as $stmt){
 if(trim($stmt)!=='')DB::statement(trim($stmt));
}
DB::unprepared(file_get_contents(dirname(__DIR__).'/database/espanol/51_impuestos_productos_semillas.sql'));
$guard=new PresentacionPrincipalLegada();
$tax=new ImpuestosProducto();
$assertPrincipal=fn(int $p,int $id)=>DB::transaction(fn()=>$guard->acreditar($p,$id));
function rejectedLegacy(callable $f):void{
 try{$f();}catch(ValidationException $e){checkD(isset($e->errors()['detalles']),'Validación esperada');return;}
 throw new RuntimeException('Operación legada indebida aceptada');
}
$assertPrincipal(1,20);$assertPrincipal(2,22);
rejectD(fn()=>$guard->acreditar(1,20),500);
config(['productos_presentaciones.habilitado'=>true,'productos_impuestos.habilitado'=>true]);
$taxId=(int)DB::table('impuestos')->where('codigo_sii',27)->value('id');
$primary=(array)DB::table('presentaciones_productos')->where('id',20)->first();
$master=(array)DB::table('productos')->where('id',1)->first();
DB::transaction(function()use($s,$tax,$taxId){
 $s->guardarAdicionales(1,[['nombre'=>'Caja 12','factor'=>'12','activo'=>true]]);
 $tax->sincronizar(1,[$taxId]);
});
$id=(int)DB::table('presentaciones_productos')->where('producto_id',1)->where('nombre','Caja 12')->value('id');
checkD($id>22,'Alta comercial');
DB::transaction(fn()=>$s->sincronizarVinculo(10,[['presentacion_id'=>$id,'preferente'=>true,'codigo_comercial'=>'C12']]));
checkD($s->opcionesCompra(1,[1])[1][0]['id']===(string)$id,'Compra comercial operativa');
checkD($tax->porProductos([1,2])->get(1)->count()===1&&!$tax->porProductos([1,2])->has(2),'Impuesto sin cruce');
$assertPrincipal(1,20);rejectedLegacy(fn()=>$assertPrincipal(1,$id));rejectedLegacy(fn()=>$assertPrincipal(2,20));
config(['productos_presentaciones.habilitado'=>false]);
rejectedLegacy(fn()=>$assertPrincipal(1,$id));$assertPrincipal(1,20);
checkD($s->opcionesCompra(1,[1])===[],'Guarda catálogo cerrada');
config(['productos_presentaciones.habilitado'=>true]);
DB::table('presentaciones_productos')->where('id',20)->update(['activo'=>0]);
rejectedLegacy(fn()=>$assertPrincipal(1,20));rejectedLegacy(fn()=>$assertPrincipal(1,$id));
DB::table('presentaciones_productos')->where('id',20)->update(['activo'=>1]);
DB::table('productos')->where('id',1)->update(['activo'=>0]);rejectedLegacy(fn()=>$assertPrincipal(1,20));
DB::table('productos')->where('id',1)->update(['activo'=>1]);
echo "V109G14_PRESENTACION_LEGADA_OK\n";
rejectD(fn()=>DB::transaction(function()use($s,$tax){
 $s->guardarAdicionales(1,[['nombre'=>'Pack rollback','factor'=>'6','activo'=>true]]);
 $tax->sincronizar(1,[9999999]);
}),422);
checkD(!DB::table('presentaciones_productos')->where('nombre','Pack rollback')->exists(),'Rollback integrado');
checkD($tax->porProductos([1])->get(1)->count()===1,'Impuesto conservado');
checkD((array)DB::table('productos')->where('id',1)->first()===$master
    &&(array)DB::table('presentaciones_productos')->where('id',20)->first()===$primary,'Maestro intacto');
echo "V109G14_MAESTROS_INTEGRADOS_OK\n";
config(['productos_presentaciones.habilitado'=>false,'productos_impuestos.habilitado'=>false]);
checkD($tax->porProductos([1])->isEmpty()&&$s->porProductos([1])->isEmpty(),'Guardas cerradas');
echo "V109G14_GUARDAS_OK\n";
