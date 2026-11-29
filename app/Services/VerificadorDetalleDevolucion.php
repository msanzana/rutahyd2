<?php
declare(strict_types=1);
namespace App\Services;

use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/** V109G3B2B1: verifica evidencia física de un detalle histórico.
 * Requiere grafo bloqueado y contrato explícito. No acredita grupo comercial,
 * origen fiscal, ni completitud del historial; no escribe inventario.
 */
final class VerificadorDetalleDevolucion
{
    private function dec(mixed $v): BigDecimal {
        abort_unless((is_string($v)||is_int($v))&&preg_match('/^-?(?:0|[1-9][0-9]{0,19})(?:\.[0-9]{1,8})?$/D',(string)$v),409,'Decimal histórico no exacto.');
        return BigDecimal::of($v)->toScale(8);
    }
    private function pos(mixed $v): BigDecimal {
        $q=$this->dec($v);abort_unless($q->isPositive(),409,'Cantidad o costo inválido.');return $q;
    }
    private function token(mixed $v): bool {
        return is_string($v)&&trim($v)!=='';
    }
    public function verificar(int $sid,int $oid,int $did,int $kid,string $origen): array {
        abort_unless(DB::transactionLevel()>0&&min($sid,$oid,$did,$kid)>0
            &&config('devoluciones.historial_verificado')===true
            &&config('devoluciones.mixto_referencias_verificadas')===true
            &&config('devoluciones.aislamiento_verificado')===true
            &&config('devoluciones.clase_operacion')==='AJUSTE',409,'Verificación histórica no habilitada.');
        abort_unless(in_array($origen,['COMPRA_DISPONIBLE','DESPACHO_RESERVA_712'],true),409,'Origen no soportado.');
        $doc=config('devoluciones.tipo_documento_interno');
        abort_unless(is_int($doc)&&$doc>0&&DB::table('tipo_documentos')->where('id',$doc)->where('activo',1)
            ->where('familia','INTERNO')->where('codigo_sii',0)->exists(),409,'Documento interno no acreditado.');
        $k0=DB::table('kardex')->where('id',$kid)->lockForUpdate()->first();
        $o=DB::table('inventario_operaciones as o')->leftJoin('estados as e','e.id','=','o.estado_id')
            ->where('o.id',$oid)->select('o.*','e.codigo as estado_codigo')->lockForUpdate()->first();
        $d=DB::table('inventario_operaciones_detalle')->where('id',$did)->where('operacion_id',$oid)->lockForUpdate()->first();
        abort_unless($o&&$d&&$k0&&(int)$o->sucursal_id===$sid&&(int)$k0->sucursal_id===$sid
            &&$o->clase==='AJUSTE'&&(int)$d->kardex_referencia_id===$kid
            &&(int)$d->producto_id>0&&(int)$d->bodega_id>0
            &&(int)$d->producto_id===(int)$k0->producto_id&&(int)$d->bodega_id===(int)$k0->bodega_id
            &&$this->token($o->token_creacion)&&(int)$o->creado_por>0,409,'Identidad histórica incompatible.');
        $code=(int)$o->motivo_codigo_snapshot;$entrada=$origen==='DESPACHO_RESERVA_712';
        $policy=match($code){601,606=>'HISTORICO',602,603=>'ESPECIFICA',605=>'VIGENTE',default=>null};
        $contract=config('devoluciones.contratos',[])[$code]??null;
        abort_unless(in_array($code,$entrada?[601,603,606]:[602,603,605],true)&&is_array($contract)
            &&is_string($contract['regla']??null)&&trim($contract['regla'])!==''
            &&$o->regla_snapshot===$contract['regla']&&$o->politica_cpp_snapshot===$policy,409,'Motivo histórico incompatible.');
        if($code!==603)abort_unless((int)$o->referencia_kardex_id===$kid
            &&(config('devoluciones.origenes_verificados',[])[$code]['origen']??null)===$origen,409,'Origen simple incompatible.');
        else abort_unless(($contract['valorizacion']??null)==='ESPECIFICA_NETO_POR_PRODUCTO',409,'Valorización mixta no acreditada.');
        abort_unless($entrada?($k0->origen_tipo==='AJUSTE_INVENTARIO'&&$k0->operacion_codigo==='DESPACHAR'
                &&is_int(config('reservas.tipo_kardex_despachar'))&&(int)$k0->tipo_movimiento===config('reservas.tipo_kardex_despachar')):
            ((int)$k0->tipo_movimiento===1&&(($k0->origen_tipo==='RECEPCION'&&in_array($k0->operacion_codigo,['ENTRADA_DIRECTA','LIBERAR_TRANSITO_DIRECTO'],true))
                ||($k0->origen_tipo==='CONSOLIDACION_RECEPCION'&&$k0->operacion_codigo==='CONSOLIDAR_TRANSITO'))),409,'Movimiento original incompatible.');
        abort_unless($this->token($k0->token_idempotencia)&&$k0->movimiento_reversado_id===null,409,'Origen no vigente.');
        abort_if(DB::table('kardex')->where('movimiento_reversado_id',$kid)->lockForUpdate()->get(['id'])->isNotEmpty(),409,'Origen revertido.');
        $q=$this->pos($d->cantidad);$unit=$this->pos($d->costo_unitario_snapshot);$cost=$this->pos($k0->costo_unitario_neto);
        $delta=$entrada?$q:$q->negated();
        abort_unless($q->isLessThanOrEqualTo($this->pos($k0->cantidad_documento))
            &&($policy==='VIGENTE'||$unit->isEqualTo($cost))
            &&$this->dec($d->delta_disponible)->isEqualTo($delta)&&$this->dec($d->delta_fisico)->isEqualTo($delta)
            &&$this->dec($d->delta_transito)->isZero()&&$this->dec($d->delta_comprometido)->isZero(),409,'Detalle histórico no conciliable.');
        $state=$o->estado_codigo;$confirmed=$state==='INV_CONFIRMADA';
        abort_unless(in_array($state,['INV_CONFIRMADA','INV_APROBADA','INV_PEND_APROBACION','INV_ANULADA'],true),409,'Estado histórico inválido.');
        if($confirmed||$state==='INV_APROBADA')abort_unless((int)$o->aprobado_por>0&&(int)$o->aprobado_por!==(int)$o->creado_por,409,'Aprobación no independiente.');
        if($state==='INV_ANULADA')abort_unless((int)$o->anulado_por>0,409,'Anulación no acreditada.');
        else abort_unless($o->anulado_por===null,409,'Anulación incompatible.');
        $movs=DB::table('kardex')->where('origen_tipo','AJUSTE_INVENTARIO')->where('origen_detalle_id',$did)->lockForUpdate()->get();
        $movement=null;
        if($confirmed){
            abort_unless($movs->count()===1&&$this->token($o->token_confirmacion)&&(int)$o->confirmado_por>0,409,'Confirmación no acreditada.');
            $k=$movs->first();$movement=(int)$k->id;
            abort_unless($movement>$kid&&(int)$d->kardex_id===$movement&&(int)$k->sucursal_id===$sid
                &&(int)$k->producto_id===(int)$d->producto_id&&(int)$k->bodega_id===(int)$d->bodega_id
                &&$k->operacion_codigo===$o->regla_snapshot&&(int)$k->tipo_movimiento===($entrada?1:2)
                &&(int)$k->tipo_documento_id===$doc&&$this->token($o->numero_interno)
                &&$k->folio_documento===$o->numero_interno&&$this->token($k->token_idempotencia)
                &&$k->movimiento_reversado_id===null&&$this->pos($k->cantidad_documento)->isEqualTo($q)
                &&$this->pos($k->costo_unitario_neto)->isEqualTo($unit)
                &&($policy!=='VIGENTE'||$this->dec($k->cpp_anterior)->isEqualTo($unit)),409,'Kardex histórico incompatible.');
            foreach([['cantidad_anterior','cantidad_actual',$delta],['fisico_anterior','fisico_actual',$delta],
                ['transito_anterior','transito_actual',BigDecimal::zero()],['comprometido_anterior','comprometido_actual',BigDecimal::zero()]] as [$a,$b,$expected]){
                $x=$this->dec($k->$a);$y=$this->dec($k->$b);
                abort_unless(!$x->isNegative()&&!$y->isNegative()&&$y->minus($x)->isEqualTo($expected),409,'Variación histórica incorrecta.');
            }
            foreach(['anterior','actual'] as $s)abort_unless($this->dec($k->{'fisico_'.$s})->isEqualTo($this->dec($k->{'cantidad_'.$s})
                ->plus($this->dec($k->{'transito_'.$s}))->plus($this->dec($k->{'comprometido_'.$s}))),409,'Identidad física incorrecta.');
            abort_if(DB::table('kardex')->where('movimiento_reversado_id',$movement)->lockForUpdate()->get(['id'])->isNotEmpty(),409,'Devolución revertida.');
        }else abort_unless($movs->isEmpty()&&$d->kardex_id===null&&$o->confirmado_por===null&&$o->token_confirmacion===null,409,'Movimiento en operación no confirmada.');
        return ['id'=>$did,'operacion_id'=>$oid,'referencia_kardex_id'=>$kid,'sucursal_id'=>$sid,
            'producto_id'=>(int)$d->producto_id,'bodega_id'=>(int)$d->bodega_id,'motivo_codigo'=>$code,
            'estado'=>$state,'direccion'=>$entrada?'ENTRADA':'SALIDA','cantidad'=>(string)$q,
            'costo_unitario_snapshot'=>(string)$unit,'kardex_id'=>$movement,'movimiento_acreditado'=>$confirmed,
            'detalle_fisico_verificado'=>true,'referencia_acreditada'=>false,'grupo_comercial_acreditado'=>false,'solo_lectura'=>true];
    }
}
