<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
$app=require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(config('app.env')!=='testing')throw new RuntimeException('Solo CI aislado');
use App\Services\SaldoDevolucionMixta;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function check(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);}
function reject(callable $f):void{try{$f();}catch(HttpExceptionInterface $e){check($e->getStatusCode()===409,'Rechazo inesperado');return;}throw new RuntimeException('Falta rechazo');}
$refs=[
 ['referencia_kardex_id'=>10,'sucursal_id'=>1,'producto_id'=>1,'bodega_id'=>2,'origen'=>'COMPRA_DISPONIBLE','cantidad_original'=>'5','acreditada'=>true],
 ['referencia_kardex_id'=>20,'sucursal_id'=>1,'producto_id'=>2,'bodega_id'=>2,'origen'=>'DESPACHO_RESERVA_712','cantidad_original'=>'6','acreditada'=>true],
];
function line(int $id,int $ref,string $q,?int $k=null,string $group='GRUPO-CI'):array {
 return ['id'=>$id,'referencia_kardex_id'=>$ref,'producto_id'=>$ref===10?1:2,'bodega_id'=>2,'direccion'=>$ref===10?'SALIDA':'ENTRADA','cantidad'=>$q,'kardex_id'=>$k,'movimiento_acreditado'=>$k!==null,'referencia_acreditada'=>true,'grupo_documental'=>$group];
}
function op(int $id,int $code,string $state,array $lines):array {
 return ['id'=>$id,'motivo_codigo'=>$code,'sucursal_id'=>1,'estado'=>$state,'creado_por'=>1,
 'aprobado_por'=>in_array($state,['INV_CONFIRMADA','INV_APROBADA'],true)?2:null,
 'confirmado_por'=>$state==='INV_CONFIRMADA'?3:null,'anulado_por'=>$state==='INV_ANULADA'?4:null,
 'referencia_acreditada'=>true,'grupo_acreditado'=>true,'grupo_documental'=>'GRUPO-CI','lineas'=>$lines];
}
$simple=op(1,602,'INV_CONFIRMADA',[line(1,10,'2',30)]);
$mixed=op(2,603,'INV_APROBADA',[line(2,10,'3'),line(3,20,'4')]);
$cancelled=op(3,606,'INV_ANULADA',[line(4,20,'6')]);
$p=new SaldoDevolucionMixta();
$ops=[$simple,$mixed,$cancelled];
$v=$p->conciliar(1,$refs,$ops,2);
check($v['referencias'][10]['aplicada']==='2.00000000'&&$v['referencias'][10]['solicitada_pendiente']==='3.00000000','Saldo compartido');
check($v['referencias'][10]['disponible_para_solicitar']==='0.00000000'&&$v['referencias'][10]['disponible_para_propia']==='3.00000000','Revalidacion propia');
check($v['referencias'][20]['disponible_para_solicitar']==='2.00000000'&&$v['referencias'][20]['disponible_para_propia']==='6.00000000','Anulacion no consume');
check($p->conciliar(1,array_reverse($refs),array_reverse($ops),2)===$v,'Conciliacion determinista');
$confirmed=op(2,603,'INV_CONFIRMADA',[line(2,10,'3',31),line(3,20,'4',32)]);
$v2=$p->conciliar(1,$refs,[$confirmed,$simple,$cancelled]);
check($v2['referencias'][10]['aplicada']==='5.00000000'&&$v2['referencias'][20]['aplicada']==='4.00000000','Confirmacion cruzada');
reject(fn()=>$p->conciliar(1,$refs,[$simple,op(2,603,'INV_APROBADA',[line(2,10,'3.00000001'),line(3,20,'4')])]));
reject(fn()=>$p->conciliar(1,$refs,[$simple,op(2,603,'INV_APROBADA',[line(2,10,'3')])]));
reject(fn()=>$p->conciliar(1,$refs,[$simple,op(2,603,'INV_APROBADA',[line(2,10,'3'),line(3,20,'4',null,'OTRO')])]));
reject(fn()=>$p->conciliar(1,$refs,[$simple,array_replace($mixed,['grupo_acreditado'=>false])]));
reject(fn()=>$p->conciliar(1,$refs,[$simple,op(2,603,'INV_CONFIRMADA',[line(2,10,'3',31),line(3,20,'4',31)])]));
reject(fn()=>$p->conciliar(1,$refs,[$simple,op(2,603,'INV_APROBADA',[line(2,10,'1'),line(3,10,'1'),line(4,20,'4')])]));
reject(fn()=>$p->conciliar(1,$refs,[$simple,op(2,603,'INV_APROBADA',[line(1,10,'3'),line(3,20,'4')])]));
reject(fn()=>$p->conciliar(1,[$refs[0]],[$mixed]));
reject(fn()=>$p->conciliar(1,$refs,[$simple,$mixed],1));
reject(fn()=>$p->conciliar(1,$refs,[$simple,array_replace($mixed,['sucursal_id'=>2])]));
reject(fn()=>$p->conciliar(1,$refs,[$simple,array_replace($mixed,['aprobado_por'=>1])]));
reject(fn()=>$p->conciliar(1,$refs,[$simple,op(2,603,'INV_APROBADA',[line(2,10,'3',31),line(3,20,'4')])]));
reject(fn()=>$p->conciliar(1,$refs,[$simple,$mixed],999));
check($v['documentos_acreditados_por_este_servicio']===false,'No acredita documentos reales');
echo "V109G3B1_CONCILIACION_OK\n";
