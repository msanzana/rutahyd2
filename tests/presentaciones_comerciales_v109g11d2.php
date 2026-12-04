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
    &&DB::getDatabaseName()==='rutahyd_v109g11d2_ci'
    &&DB::selectOne('SELECT DATABASE() AS db')->db==='rutahyd_v109g11d2_ci','Solo MariaDB CI aislado');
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
config(['productos_presentaciones.habilitado'=>true]);
$principal=(array)DB::table('presentaciones_productos')->where('id',20)->first();
$prod=(array)DB::table('productos')->where('id',1)->first();
$prov=(array)DB::table('productos_proveedores')->where('id',10)->first();
$create=fn(string $n,string $f)=>['nombre'=>$n,'factor'=>$f,'activo'=>true];
$save=fn(array $rows)=>DB::transaction(fn()=>$s->guardarAdicionales(1,$rows));
$save([$create('Caja 12','12'),$create('Pack 6','6')]);
$a=(int)DB::table('presentaciones_productos')->where('producto_id',1)->where('nombre','Caja 12')->value('id');
$b=(int)DB::table('presentaciones_productos')->where('producto_id',1)->where('nombre','Pack 6')->value('id');
checkD($a>22&&$b>$a&&$s->porProductos([1,2])->get(1)->count()===3,'Alta incorrecta');
rejectD(fn()=>$save([$create('Caja 12','12')]),409);
rejectD(fn()=>$save([$create('Inexacta','1.0001')]),422);
rejectD(fn()=>$save([$create('Cero','0')]),422);
rejectD(fn()=>$save([['id'=>20]+$create('Unidad','1')]),422);
rejectD(fn()=>$save([['id'=>22]+$create('Unidad','1')]),422);
rejectD(fn()=>$save([['id'=>$a]+$create('Caja 12','24')]),422);
$link=fn(int $id,bool $preferred)=>['presentacion_id'=>$id,'preferente'=>$preferred,'codigo_comercial'=>'C'.$id];
$sync=fn(int $id,array $rows)=>DB::transaction(fn()=>$s->sincronizarVinculo($id,$rows));
$sync(10,[$link($a,true),$link($b,false)]);
$sync(11,[$link($b,true)]);
rejectD(fn()=>$sync(10,[$link(22,true)]),422);
rejectD(fn()=>$sync(10,[$link($a,true),$link($b,true)]),422);
rejectD(fn()=>$sync(10,[$link($a,true),$link($a,false)]),422);
$off=['id'=>$a,'nombre'=>'Caja 12','factor'=>'12','activo'=>false];
rejectD(fn()=>$save([$off]),409);
$sync(10,[$link($b,true)]);
$save([$off]);
checkD((int)DB::table('presentaciones_productos')->where('id',$a)->value('activo')===0,'Desactivación falló');
rejectD(fn()=>$sync(10,[$link($a,true)]),422);
checkD(DB::table('productos_proveedores_presentaciones')->where('producto_proveedor_id',10)->count()===2,'Histórico eliminado');
checkD($s->porVinculos([10,11])->get(10)->where('activo',1)->count()===1,'Selección no sincronizada');
checkD((array)DB::table('presentaciones_productos')->where('id',20)->first()===$principal
    &&(array)DB::table('productos')->where('id',1)->first()===$prod
    &&(array)DB::table('productos_proveedores')->where('id',10)->first()===$prov,'Se modificó maestro o costo');
echo "V109G11D2_MAESTRO_OK\nV109G11D2_PROVEEDORES_OK\nV109G11D2_HISTORICO_OK\nV109G11D2_GUARDAS_OK\n";
