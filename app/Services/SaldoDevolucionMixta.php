<?php
declare(strict_types=1);
namespace App\Services;

use Brick\Math\BigDecimal;

/**
 * V109G3B1: conciliación cruzada sobre referencias y operaciones normalizadas
 * por un lector confiable. No consulta documentos, no acredita un vínculo
 * comercial por sí sola, no escribe ni habilita devoluciones.
 */
final class SaldoDevolucionMixta
{
    private function id(mixed $v): int {
        abort_unless(is_int($v)&&$v>0,409,'Identidad documental inválida.');
        return $v;
    }
    private function qty(mixed $v): BigDecimal {
        abort_unless((is_string($v)||is_int($v))&&preg_match('/^(?:0|[1-9][0-9]{0,19})(?:\.[0-9]{1,8})?$/D',(string)$v),409,'Cantidad documental no exacta.');
        $q=BigDecimal::of($v)->toScale(8);
        abort_unless($q->isPositive(),409,'Cantidad documental no positiva.');
        return $q;
    }
    public function conciliar(int $sid,array $referencias,array $operaciones,?int $propia=null): array {
        abort_unless($sid>0&&$referencias!==[]&&($propia===null||$propia>0),409,'Contexto documental inválido.');
        $refs=[];$rows=[];$own=[];$seenOps=[];$seenDetails=[];$seenK=[];
        foreach($referencias as $r){
            abort_unless(is_array($r)&&($r['acreditada']??null)===true&&($r['sucursal_id']??null)===$sid,409,'Origen no acreditado.');
            $kid=$this->id($r['referencia_kardex_id']??null);
            $pid=$this->id($r['producto_id']??null);$bid=$this->id($r['bodega_id']??null);
            $origin=$r['origen']??null;
            abort_unless(!isset($refs[$kid])&&in_array($origin,['COMPRA_DISPONIBLE','DESPACHO_RESERVA_712'],true),409,'Origen duplicado o incompatible.');
            $refs[$kid]=['producto_id'=>$pid,'bodega_id'=>$bid,'origen'=>$origin,'cantidad'=>(string)$this->qty($r['cantidad_original']??null)];
            $rows[$kid]=[];
        }
        $ownFound=false;
        foreach($operaciones as $o){
            abort_unless(is_array($o)&&($o['sucursal_id']??null)===$sid&&($o['referencia_acreditada']??null)===true,409,'Operación no acreditada.');
            $oid=$this->id($o['id']??null);$creator=$this->id($o['creado_por']??null);
            $code=$o['motivo_codigo']??null;$state=$o['estado']??null;$lines=$o['lineas']??null;
            abort_unless(!isset($seenOps[$oid])&&in_array($code,[601,602,603,605,606],true)
                &&in_array($state,['INV_CONFIRMADA','INV_PEND_APROBACION','INV_APROBADA','INV_ANULADA'],true)
                &&is_array($lines)&&count($lines)>=1&&count($lines)<=50,409,'Cabecera documental incompatible.');
            $seenOps[$oid]=true;$mixed=$code===603;$confirmed=$state==='INV_CONFIRMADA';
            $approver=$o['aprobado_por']??null;
            if($confirmed||$state==='INV_APROBADA')abort_unless($this->id($approver)!==$creator,409,'Aprobación no independiente.');
            if($confirmed)$this->id($o['confirmado_por']??null);
            else abort_unless(($o['confirmado_por']??null)===null,409,'Confirmador en operación no confirmada.');
            if($state==='INV_ANULADA')$this->id($o['anulado_por']??null);
            else abort_unless(($o['anulado_por']??null)===null,409,'Anulación inconsistente.');
            $group=$o['grupo_documental']??null;
            abort_unless($mixed?(count($lines)>=2&&($o['grupo_acreditado']??null)===true&&is_string($group)&&trim($group)!==''):count($lines)===1,409,'Grupo documental no acreditado.');
            $directions=[];$seenRefs=[];
            foreach($lines as $d){
                abort_unless(is_array($d)&&($d['referencia_acreditada']??null)===true,409,'Detalle no acreditado.');
                $did=$this->id($d['id']??null);$kid=$this->id($d['referencia_kardex_id']??null);
                $r=$refs[$kid]??null;
                abort_unless($r&&!isset($seenDetails[$did])&&!isset($seenRefs[$kid])
                    &&($d['producto_id']??null)===$r['producto_id']&&($d['bodega_id']??null)===$r['bodega_id'],409,'Detalle duplicado o referencia incompatible.');
                $seenDetails[$did]=true;$seenRefs[$kid]=true;
                $dir=$r['origen']==='COMPRA_DISPONIBLE'?'SALIDA':'ENTRADA';
                abort_unless(($d['direccion']??null)===$dir&&($mixed||in_array($code,$dir==='SALIDA'?[602,605]:[601,606],true))
                    &&(!$mixed||($d['grupo_documental']??null)===$group),409,'Dirección o grupo incompatible.');
                $directions[$dir]=true;$q=$this->qty($d['cantidad']??null);$movement=$d['kardex_id']??null;
                if($confirmed){
                    abort_unless($this->id($movement)>$kid&&!isset($seenK[$movement])&&($d['movimiento_acreditado']??null)===true,409,'Movimiento duplicado o no acreditado.');
                    $seenK[$movement]=true;
                }else abort_unless($movement===null&&($d['movimiento_acreditado']??null)===false,409,'Movimiento en solicitud no confirmada.');
                if($propia===$oid){
                    abort_unless(in_array($state,['INV_PEND_APROBACION','INV_APROBADA'],true),409,'Solicitud propia no vigente.');
                    $ownFound=true;$own[$kid]=$q;
                }
                $rows[$kid][]=['id'=>$oid,'sucursal_id'=>$sid,'producto_id'=>$r['producto_id'],'referencia_kardex_id'=>$kid,
                    'motivo_codigo'=>$code,'referencia_acreditada'=>true,'estado'=>$state,'cantidad'=>(string)$q,
                    'kardex_id'=>$movement,'creado_por'=>$creator,'aprobado_por'=>$approver,'movimiento_acreditado'=>$confirmed];
            }
            abort_unless(!$mixed||isset($directions['ENTRADA'],$directions['SALIDA']),409,'Operación mixta incompleta.');
        }
        abort_unless($propia===null||$ownFound,409,'Solicitud propia no encontrada.');
        $result=[];
        foreach($refs as $kid=>$r){
            usort($rows[$kid],fn($a,$b)=>($a['kardex_id']??PHP_INT_MAX)<=>($b['kardex_id']??PHP_INT_MAX));
            $codes=$r['origen']==='COMPRA_DISPONIBLE'?[602,603,605]:[601,603,606];
            $saldo=(new SaldoDevolucionReferencia())->conciliar($sid,$r['producto_id'],$kid,$r['cantidad'],$rows[$kid],$codes);
            $q=$own[$kid]??BigDecimal::zero()->toScale(8);
            $result[$kid]=$saldo+['cantidad_propia'=>(string)$q,'disponible_para_propia'=>(string)BigDecimal::of($saldo['disponible_para_solicitar'])->plus($q)];
        }
        ksort($result,SORT_NUMERIC);
        return ['sucursal_id'=>$sid,'referencias'=>$result,'solo_conciliacion'=>true,'documentos_acreditados_por_este_servicio'=>false];
    }
}
