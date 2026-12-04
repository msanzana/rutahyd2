<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
function verify52(bool $ok,string $msg):void {if(!$ok)throw new RuntimeException($msg);}
function rejects52(string $sql):void {
    try{DB::statement($sql);}catch(QueryException $e){
        verify52((string)$e->getCode()==='23000','Error SQL inesperado: '.$e->getCode());return;
    }
    throw new RuntimeException('Se permitió una operación inválida');
}
verify52(config('app.env')==='testing'&&DB::connection()->getDriverName()==='mysql'
    &&config('database.connections.mysql.host')==='127.0.0.1'
    &&DB::getDatabaseName()==='rutahyd_v109g11d_ci'
    &&DB::selectOne('SELECT DATABASE() AS db')->db==='rutahyd_v109g11d_ci','Solo MariaDB CI aislado');
DB::statement('CREATE TABLE productos(id BIGINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
DB::statement('CREATE TABLE proveedores(id BIGINT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
DB::statement('CREATE TABLE productos_proveedores(id BIGINT UNSIGNED PRIMARY KEY,producto_id BIGINT UNSIGNED NOT NULL,proveedor_id BIGINT UNSIGNED NOT NULL, UNIQUE KEY pp(producto_id,proveedor_id), FOREIGN KEY(producto_id) REFERENCES productos(id), FOREIGN KEY(proveedor_id) REFERENCES proveedores(id)) ENGINE=InnoDB');
DB::statement('CREATE TABLE presentaciones_productos(id BIGINT UNSIGNED PRIMARY KEY,producto_id BIGINT UNSIGNED NOT NULL,nombre VARCHAR(150) NOT NULL,unidades_por_envase DECIMAL(28,8) NOT NULL,activo TINYINT NOT NULL DEFAULT 1, UNIQUE KEY pn(producto_id,nombre), FOREIGN KEY(producto_id) REFERENCES productos(id)) ENGINE=InnoDB');
DB::statement('INSERT INTO productos VALUES (1),(2)');
DB::statement('INSERT INTO proveedores VALUES (1),(2)');
DB::statement('INSERT INTO productos_proveedores VALUES (10,1,1),(11,1,2),(12,2,1)');
DB::statement("INSERT INTO presentaciones_productos VALUES (20,1,'Unidad',1,1),(21,1,'Caja 12',12,1),(22,2,'Caja 24',24,1)");
foreach(explode(';',preg_replace('/^--.*$/m','',file_get_contents(dirname(__DIR__).'/database/espanol/52_presentaciones_proveedores_ddl.sql'))) as $stmt){
    if(trim($stmt)!=='')DB::statement(trim($stmt));
}
verify52(DB::table('productos_proveedores_presentaciones')->count()===0,'DDL creó vínculos no autorizados');
$insert='INSERT INTO productos_proveedores_presentaciones(producto_proveedor_id,producto_id,presentacion_id,preferente,activo) VALUES ';
DB::statement($insert.'(10,1,20,1,1),(10,1,21,0,1),(11,1,21,1,1)');
rejects52($insert.'(10,1,22,0,1)');
rejects52($insert.'(10,2,22,0,1)');
rejects52($insert.'(10,1,20,0,1)');
rejects52('UPDATE productos_proveedores_presentaciones SET preferente=1 WHERE producto_proveedor_id=10 AND presentacion_id=21');
DB::transaction(function(){
    DB::table('productos_proveedores_presentaciones')->where('producto_proveedor_id',10)->where('presentacion_id',20)->update(['activo'=>0]);
    DB::table('productos_proveedores_presentaciones')->where('producto_proveedor_id',10)->where('presentacion_id',21)->update(['preferente'=>1]);
});
verify52(DB::table('productos_proveedores_presentaciones')->count()===3,'Se perdió histórico');
rejects52('UPDATE productos_proveedores_presentaciones SET activo=1 WHERE producto_proveedor_id=10 AND presentacion_id=20');
rejects52('DELETE FROM presentaciones_productos WHERE id=20');
rejects52('DELETE FROM productos_proveedores WHERE id=10');
verify52(DB::table('productos_proveedores')->count()===3&&DB::table('presentaciones_productos')->count()===3,'Se alteraron maestros');
echo "V109G11D_DDL52_OK\nV109G11D_INTEGRIDAD_OK\nV109G11D_PREFERENCIA_OK\n";
