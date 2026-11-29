<?php
declare(strict_types=1);
namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * V109G3B2A: descubre el cierre transitivo de referencias Kardex y operaciones.
 * No acredita el vínculo comercial, los costos, estados ni movimientos.
 * El lector final deberá verificar el grafo completo antes de conciliar.
 */
final class GrafoReferenciasDevolucion
{
    private const MAX_REFERENCIAS=100;
    private const MAX_OPERACIONES=200;
    private const MAX_DETALLES=1000;

    private function id(mixed $v): int {
        abort_unless((is_int($v)||is_string($v))&&preg_match('/^[1-9][0-9]*$/D',(string)$v)
            &&(string)(int)$v===(string)$v,409,'Identidad documental inválida.');
        return (int)$v;
    }

    private function leer(int $sid,array $semillas,bool $bloquear): array {
        $refs=array_fill_keys($semillas,true);
        do {
            $antes=count($refs);
            $ids=array_keys($refs);sort($ids,SORT_NUMERIC);
            abort_unless(count($ids)<=self::MAX_REFERENCIAS,409,'Grafo de referencias excede límite.');
            $q=DB::table('kardex')->whereIn('id',$ids)->orderBy('id');
            if($bloquear)$q->lockForUpdate();
            $ks=$q->get(['id','sucursal_id','producto_id','bodega_id']);
            abort_unless($ks->count()===count($ids),409,'Origen documental ausente.');
            $origenes=[];
            foreach($ks as $k){
                $kid=$this->id($k->id);
                abort_unless($this->id($k->sucursal_id)===$sid,409,'Origen fuera de sucursal.');
                $origenes[$kid]=['producto_id'=>$this->id($k->producto_id),'bodega_id'=>$this->id($k->bodega_id)];
            }

            $q=DB::table('inventario_operaciones_detalle')->whereIn('kardex_referencia_id',$ids)->orderBy('id')->limit(self::MAX_DETALLES+1);
            if($bloquear)$q->lockForUpdate();
            $links=$q->get(['id','operacion_id']);
            abort_unless($links->count()<=self::MAX_DETALLES,409,'Demasiados vínculos documentales.');
            $linked=[];
            foreach($links as $d)$linked[$this->id($d->operacion_id)]=true;
            $q=DB::table('inventario_operaciones')->where(function($q)use($ids,$linked){
                $q->whereIn('referencia_kardex_id',$ids);
                if($linked!==[])$q->orWhereIn('id',array_keys($linked));
            })->orderBy('id')->limit(self::MAX_OPERACIONES+1);
            if($bloquear)$q->lockForUpdate();
            $headers=$q->get(['id','sucursal_id','clase','motivo_codigo_snapshot','referencia_kardex_id']);
            abort_unless($headers->count()<=self::MAX_OPERACIONES,409,'Demasiadas operaciones vinculadas.');
            $ops=[];
            foreach($headers as $h){
                $oid=$this->id($h->id);$code=$this->id($h->motivo_codigo_snapshot);
                abort_unless($this->id($h->sucursal_id)===$sid&&$h->clase===config('devoluciones.clase_operacion')
                    &&in_array($code,[601,602,603,605,606],true),409,'Operación vinculada incompatible.');
                $head=$h->referencia_kardex_id===null?null:$this->id($h->referencia_kardex_id);
                if($head!==null)$refs[$head]=true;
                $ops[$oid]=['motivo_codigo'=>$code,'referencia_cabecera'=>$head,'detalles'=>[]];
            }
            foreach($linked as $oid=>$_)abort_unless(isset($ops[$oid]),409,'Detalle huérfano.');
            $q=DB::table('inventario_operaciones_detalle')->whereIn('operacion_id',array_keys($ops))->orderBy('id')->limit(self::MAX_DETALLES+1);
            if($bloquear)$q->lockForUpdate();
            $details=$q->get(['id','operacion_id','kardex_referencia_id','producto_id','bodega_id']);
            abort_unless($details->count()<=self::MAX_DETALLES,409,'Demasiados detalles.');
            foreach($details as $d){
                $oid=$this->id($d->operacion_id);$did=$this->id($d->id);$kid=$this->id($d->kardex_referencia_id);
                abort_unless(isset($ops[$oid])&&!isset($ops[$oid]['detalles'][$did]),409,'Detalle incompatible.');
                $refs[$kid]=true;
                $ops[$oid]['detalles'][$did]=['referencia_kardex_id'=>$kid,'producto_id'=>$this->id($d->producto_id),'bodega_id'=>$this->id($d->bodega_id)];
            }
            foreach($ops as $o){
                $n=count($o['detalles']);$mixed=$o['motivo_codigo']===603;
                abort_unless($mixed?($n>=2&&$n<=50):($n===1&&$o['referencia_cabecera']!==null),409,'Operación documental incompleta.');
                $lineRefs=[];
                foreach($o['detalles'] as $d){
                    $kid=$d['referencia_kardex_id'];
                    abort_unless(!isset($lineRefs[$kid]),409,'Referencia repetida en operación.');
                    $lineRefs[$kid]=true;
                    if(isset($origenes[$kid]))abort_unless($origenes[$kid]['producto_id']===$d['producto_id']
                        &&$origenes[$kid]['bodega_id']===$d['bodega_id'],409,'Identidad de detalle incompatible.');
                }
                abort_unless($o['referencia_cabecera']===null||isset($lineRefs[$o['referencia_cabecera']]),409,'Referencia de cabecera sin detalle.');
            }
            abort_unless(count($refs)<=self::MAX_REFERENCIAS,409,'Grafo excede límite.');
        } while(count($refs)!==$antes);
        ksort($origenes,SORT_NUMERIC);ksort($ops,SORT_NUMERIC);
        return ['referencias'=>$origenes,'operaciones'=>$ops];
    }

    public function descubrir(int $sid,array $semillas): array {
        abort_unless(DB::transactionLevel()>0&&$sid>0&&$semillas!==[]
            &&count($semillas)<=self::MAX_REFERENCIAS&&config('devoluciones.historial_verificado')===true
            &&config('devoluciones.mixto_referencias_verificadas')===true
            &&config('devoluciones.aislamiento_verificado')===true
            &&config('devoluciones.clase_operacion')==='AJUSTE',409,'Descubrimiento documental no habilitado.');
        $ids=[];foreach($semillas as $v){$id=$this->id($v);abort_unless(!isset($ids[$id]),409,'Semilla repetida.');$ids[$id]=true;}
        $ids=array_keys($ids);
        $preview=$this->leer($sid,$ids,false);
        $products=array_values(array_unique(array_column($preview['referencias'],'producto_id')));
        sort($products,SORT_NUMERIC);
        $locked=DB::table('productos')->whereIn('id',$products)->orderBy('id')->lockForUpdate()->get(['id']);
        abort_unless($locked->count()===count($products),409,'Producto de referencia ausente.');
        $actual=$this->leer($sid,$ids,true);
        abort_unless($preview===$actual,409,'Grafo cambió; reiniciar transacción.');
        return ['sucursal_id'=>$sid]+$actual+['solo_descubrimiento'=>true,'grupo_comercial_acreditado'=>false,'historial_acreditado'=>false];
    }
}
