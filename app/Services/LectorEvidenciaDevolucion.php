<?php
declare(strict_types=1);
namespace App\Services;

use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * V109G3B2B2: integra descubrimiento y verificación física histórica.
 * La auditoría nunca convierte un vínculo físico en acreditación comercial.
 * No devuelve saldo autorizable ni habilita solicitudes o confirmaciones.
 */
final class LectorEvidenciaDevolucion
{
    private function pos(mixed $v): BigDecimal {
        abort_unless((is_string($v)||is_int($v))&&preg_match('/^(?:0|[1-9][0-9]{0,19})(?:\.[0-9]{1,8})?$/D',(string)$v),409,'Decimal histórico no exacto.');
        $q=BigDecimal::of($v)->toScale(8);
        abort_unless($q->isPositive(),409,'Cantidad o costo histórico no positivo.');
        return $q;
    }

    private function origen(object $k): string {
        if((int)$k->tipo_movimiento===1&&(
            ($k->origen_tipo==='RECEPCION'&&in_array($k->operacion_codigo,['ENTRADA_DIRECTA','LIBERAR_TRANSITO_DIRECTO'],true))
            ||($k->origen_tipo==='CONSOLIDACION_RECEPCION'&&$k->operacion_codigo==='CONSOLIDAR_TRANSITO')
        ))return 'COMPRA_DISPONIBLE';
        if($k->origen_tipo==='AJUSTE_INVENTARIO'&&$k->operacion_codigo==='DESPACHAR'
            &&is_int(config('reservas.tipo_kardex_despachar'))
            &&config('reservas.tipo_kardex_despachar')>0
            &&(int)$k->tipo_movimiento===config('reservas.tipo_kardex_despachar'))return 'DESPACHO_RESERVA_712';
        abort(409,'Movimiento original incompatible.');
    }

    public function leer(int $sid,array $semillas): array {
        abort_unless(DB::transactionLevel()>0,409,'Se requiere transacción.');
        $grafo=(new GrafoReferenciasDevolucion())->descubrir($sid,$semillas);
        $refs=[];$ops=[];$seenMov=[];$zero=BigDecimal::zero()->toScale(8);
        foreach($grafo['referencias'] as $kid=>$r){
            $k=DB::table('kardex')->where('id',$kid)->lockForUpdate()->first();
            abort_unless($k&&(int)$k->sucursal_id===$sid&&(int)$k->producto_id===$r['producto_id']
                &&(int)$k->bodega_id===$r['bodega_id']&&(int)$k->origen_detalle_id>0
                &&is_string($k->token_idempotencia)&&trim($k->token_idempotencia)!==''
                &&$k->movimiento_reversado_id===null,409,'Origen físico incompatible.');
            abort_if(DB::table('kardex')->where('movimiento_reversado_id',$kid)->lockForUpdate()->get(['id'])->isNotEmpty(),409,'Origen revertido.');
            $refs[$kid]=$r+['origen'=>$this->origen($k),'cantidad_original'=>$this->pos($k->cantidad_documento),
                'costo_origen'=>$this->pos($k->costo_unitario_neto),'confirmada'=>$zero,'pendiente'=>$zero];
        }
        $verificador=new VerificadorDetalleDevolucion();
        foreach($grafo['operaciones'] as $oid=>$o){
            $lines=[];$dirs=[];$state=null;
            foreach($o['detalles'] as $did=>$d){
                $kid=$d['referencia_kardex_id'];$r=$refs[$kid];
                $v=$verificador->verificar($sid,$oid,$did,$kid,$r['origen']);
                abort_unless($v['detalle_fisico_verificado']===true&&$v['motivo_codigo']===$o['motivo_codigo']
                    &&$v['producto_id']===$d['producto_id']&&$v['bodega_id']===$d['bodega_id'],409,'Detalle cambió durante lectura.');
                $state??=$v['estado'];
                abort_unless($state===$v['estado'],409,'Estados de una operación incompatibles.');
                $dirs[$v['direccion']]=true;
                $mov=$v['kardex_id'];
                if($mov!==null){
                    abort_unless(!isset($seenMov[$mov])&&!isset($refs[$mov]),409,'Movimiento reutilizado o convertido en origen.');
                    $seenMov[$mov]=true;
                }
                $q=$this->pos($v['cantidad']);
                if($state==='INV_CONFIRMADA')$refs[$kid]['confirmada']=$refs[$kid]['confirmada']->plus($q);
                elseif(in_array($state,['INV_APROBADA','INV_PEND_APROBACION'],true))$refs[$kid]['pendiente']=$refs[$kid]['pendiente']->plus($q);
                abort_unless($refs[$kid]['confirmada']->plus($refs[$kid]['pendiente'])->isLessThanOrEqualTo($refs[$kid]['cantidad_original']),409,'Historial físico excede cantidad original.');
                $lines[]=$v;
            }
            abort_unless($o['motivo_codigo']!==603||isset($dirs['ENTRADA'],$dirs['SALIDA']),409,'Operación mixta sin ambos sentidos.');
            $ops[$oid]=['motivo_codigo'=>$o['motivo_codigo'],'estado'=>$state,'lineas'=>$lines,
                'detalle_fisico_verificado'=>true,'grupo_comercial_acreditado'=>false];
        }
        foreach($refs as &$r){
            foreach(['cantidad_original','costo_origen','confirmada','pendiente'] as $key)$r[$key]=(string)$r[$key];
            $r['referencia_acreditada']=false;
        }
        unset($r);
        return ['sucursal_id'=>$sid,'referencias'=>$refs,'operaciones'=>$ops,
            'evidencia_fisica_verificada'=>true,'historial_acreditado'=>false,'grupo_comercial_acreditado'=>false,
            'saldo_autorizable'=>null,'solo_lectura'=>true];
    }
}
