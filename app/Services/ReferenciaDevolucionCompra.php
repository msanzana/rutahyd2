<?php
declare(strict_types=1);
namespace App\Services;

use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/** V109G2B2A: acredita origen de compra disponible, no autoriza devolución ni DTE.
 * Las consolidaciones multi-origen usan su tránsito individual acreditado,
 * sin duplicar la liberación ni el cupo documental.
 */
final class ReferenciaDevolucionCompra
{
    private function qty(mixed $v): BigDecimal {
        abort_unless((is_string($v)||is_int($v))&&preg_match('/^(?:0|[1-9][0-9]{0,19})(?:\.[0-9]{1,8})?$/D',(string)$v),409,'Valor de compra no exacto.');
        return BigDecimal::of($v)->toScale(8);
    }
    private function estado(object $row,string $code): bool {
        return DB::table('estados')->where('id',$row->estado_id)->where('codigo',$code)->exists();
    }
    private function compra(object $r,int $sid,int $bid): array {
        abort_unless((int)$r->sucursal_id===$sid&&(int)$r->bodega_id===$bid&&(int)$r->stock_aplicado===1
            &&is_string($r->token_confirmacion)&&$r->token_confirmacion!=='',409,'Recepción no acreditada.');
        $c=DB::table('compras')->where('id',$r->compra_id)->where('sucursal_id',$sid)->lockForUpdate()->first();
        $o=DB::table('ordenes_compra')->where('id',$r->orden_compra_id)->where('sucursal_id',$sid)->lockForUpdate()->first();
        abort_unless($c&&$o&&$this->estado($c,'RECEPCIONADA')&&$this->estado($o,'RECEPCIONADA')
            &&(int)$c->orden_compra_id===(int)$o->id&&(int)$c->proveedor_id===(int)$r->proveedor_id
            &&(int)$o->proveedor_id===(int)$r->proveedor_id&&(int)$c->documento_id>0&&trim((string)$c->folio)!=='',409,'Compra u orden no acreditada.');
        abort_unless(DB::table('tipo_documentos')->where('id',$c->documento_id)->where('documento_compra',1)->where('activo',1)->exists(),409,'Tipo de documento de compra incompatible.');
        return [$c,$o];
    }
    private function linea(object $d,object $o,int $pid,bool $permiteCero=false): array {
        (new UnidadComercialCompra())->acreditar($d);
        [,$q]=(new DistribucionRecepcionCompra())->acreditar($d);$cost=$this->qty($d->costo_unitario_neto);
        abort_unless((int)$d->producto_id===$pid&&$d->presentacion_id===null&&$this->qty($d->unidades_por_presentacion_snapshot)->isEqualTo(1)
            &&($permiteCero||$q->isPositive())&&($q->isZero()||$cost->isPositive())&&$q->isLessThanOrEqualTo($this->qty($d->cantidad_recibida)),409,'Detalle de compra no conciliable.');
        $ol=DB::table('detalles_ordenes_compra')->where('id',$d->detalle_orden_compra_id)->where('orden_compra_id',$o->id)->where('producto_id',$pid)->lockForUpdate()->first();
        abort_unless($ol,409,'Detalle de orden incompatible.');
        (new UnidadComercialCompra())->acreditar($ol,true);
        return [$q,$cost];
    }
    /** Cantidad física acreditada y cupo facturado son magnitudes distintas.
     * Una diferencia no constituye por sí misma una regularización fiscal. */
    private function cupoConsolidado(object $d,object $r,object $c,BigDecimal $q,BigDecimal $cost): array {
        $cl=DB::table('compras_detalle')->where('id',$d->compra_detalle_id)->where('compra_id',$c->id)
            ->where('producto_id',$d->producto_id)->lockForUpdate()->first();
        $doc=$this->qty($d->cantidad_documentada);[$received,$accepted,$rejected]=(new DistribucionRecepcionCompra())->acreditar($d);
        abort_unless($cl&&$doc->isPositive()&&$this->qty($cl->cantidad)->isEqualTo($doc)
            &&$this->qty($cl->costo_unitario_neto)->isEqualTo($cost)&&$q->isEqualTo($accepted),409,'Cantidad o costo no atribuido al documento de compra.');
        (new DistribucionRecepcionCompra())->acreditarRechazoPersistido($d);
        $delta=$accepted->minus($doc);
        if(!$delta->isZero()){
            abort_unless($this->estado($r,'DESCUADRADA')||$this->estado($r,'FINALIZADA'),409,'Estado de diferencia incompatible.');
            $diff=DB::table('recepcion_diferencias')->where('recepcion_id',$r->id)->where('recepcion_detalle_id',$d->id)
                ->where('producto_id',$d->producto_id)->where('motivo',$rejected->isPositive()?DistribucionRecepcionCompra::DIFERENCIA_ADMITIDA:'Cantidad física distinta del documento.')->lockForUpdate()->get();
            abort_unless($diff->count()===1,409,'Diferencia física no acreditada.');
            $x=$diff->first();
            abort_unless($x->tipo_diferencia===($delta->isNegative()?'FALTANTE':'EXCEDENTE')
                &&$this->qty($x->cantidad_documentada)->isEqualTo($doc)&&$this->qty($x->cantidad_contada)->isEqualTo($accepted)
                &&$this->qty($x->cantidad_diferencia)->isEqualTo($delta->abs()),409,'Diferencia documental incompatible.');
        }
        return [(int)$cl->id,$q->isGreaterThan($doc)?$doc:$q];
    }
    private function comprobarKardex(object $k,BigDecimal $q,BigDecimal $cost,bool $libera): void {
        $a0=$this->qty($k->cantidad_anterior);$a1=$this->qty($k->cantidad_actual);
        $t0=$this->qty($k->transito_anterior);$t1=$this->qty($k->transito_actual);
        $c0=$this->qty($k->comprometido_anterior);$c1=$this->qty($k->comprometido_actual);
        $f0=$this->qty($k->fisico_anterior);$f1=$this->qty($k->fisico_actual);
        abort_unless($q->isEqualTo($this->qty($k->cantidad_documento))&&$cost->isEqualTo($this->qty($k->costo_unitario_neto))
            &&$a1->minus($a0)->isEqualTo($q)&&$c0->isEqualTo($c1)
            &&$t1->minus($t0)->isEqualTo($libera?$q->negated():'0')&&$f1->minus($f0)->isEqualTo($libera?'0':$q)
            &&$f0->isEqualTo($a0->plus($t0)->plus($c0))&&$f1->isEqualTo($a1->plus($t1)->plus($c1)),409,'Movimiento de ingreso incoherente.');
    }
    private function comprobarTransito(object $d,object $c,object $k,BigDecimal $q,BigDecimal $cost): void {
        $rows=DB::table('kardex')->where('origen_tipo','RECEPCION')->where('origen_detalle_id',$d->id)->where('operacion_codigo','ENTRADA_TRANSITO')->lockForUpdate()->get();
        abort_unless($rows->count()===1,409,'Tránsito original ambiguo.');
        $t=$rows->first();
        abort_unless((int)$t->id<(int)$k->id&&(int)$t->tipo_movimiento===3&&(int)$t->sucursal_id===(int)$k->sucursal_id
            &&(int)$t->producto_id===(int)$k->producto_id&&(int)$t->bodega_id===(int)$k->bodega_id
            &&(int)$t->tipo_documento_id===(int)$c->documento_id&&(string)$t->folio_documento===(string)$c->folio
            &&$this->qty($t->cantidad_documento)->isEqualTo($q)&&$this->qty($t->costo_unitario_neto)->isEqualTo($cost)
            &&$this->qty($t->cantidad_actual)->isEqualTo($this->qty($t->cantidad_anterior))
            &&$this->qty($t->comprometido_actual)->isEqualTo($this->qty($t->comprometido_anterior))
            &&$this->qty($t->transito_actual)->minus($this->qty($t->transito_anterior))->isEqualTo($q)
            &&$this->qty($t->fisico_actual)->minus($this->qty($t->fisico_anterior))->isEqualTo($q),409,'Tránsito de compra no acreditado.');
        abort_if(DB::table('kardex')->where('movimiento_reversado_id',$t->id)->exists(),409,'Tránsito de compra revertido.');
    }

    /** En una consolidación multi-origen el cupo es la línea original de tránsito,
     * no el Kardex agregado. Primero acredita la totalidad del ingreso disponible.
     * No crea movimientos artificiales ni modifica el documento histórico. */
    private function verificarConsolidadoMultiple(object $origin,int $sid,int $pid,int $bid,?int $propia): array {
        $kid=(int)$origin->id;
        abort_unless($origin->origen_tipo==='RECEPCION'&&$origin->operacion_codigo==='ENTRADA_TRANSITO'
            &&(int)$origin->tipo_movimiento===3&&$origin->movimiento_reversado_id===null
            &&is_string($origin->token_idempotencia)&&trim($origin->token_idempotencia)!=='',409,'Origen documental de tránsito incompatible.');
        $d0=DB::table('recepcion_detalle')->where('id',$origin->origen_detalle_id)->lockForUpdate()->first();
        abort_unless($d0&&(int)$d0->producto_id===$pid,409,'Línea de compra inexistente.');
        $r0=DB::table('recepciones')->where('id',$d0->recepcion_id)->lockForUpdate()->first();
        abort_unless($r0&&(int)$r0->recepcion_consolidada_id>0,409,'La recepción todavía no está consolidada.');
        $con=DB::table('recepciones_consolidadas')->where('id',$r0->recepcion_consolidada_id)->where('sucursal_id',$sid)->lockForUpdate()->first();
        abort_unless($con&&(int)$con->bodega_id===$bid&&$this->estado($con,'CONSOLIDADA')
            &&$con->token_confirmacion!==null&&(int)$con->consolidado_por>0,409,'Consolidación no confirmada.');
        $details=DB::table('recepciones_consolidadas_detalle')->where('recepcion_consolidada_id',$con->id)
            ->where('producto_id',$pid)->where('detalle_orden_compra_id',$d0->detalle_orden_compra_id)->lockForUpdate()->get();
        abort_unless($details->count()===1,409,'Detalle consolidado ambiguo.');
        $cd=$details->first();
        $group=DB::table('recepcion_detalle as d')->join('recepciones as r','r.id','=','d.recepcion_id')
            ->where('r.recepcion_consolidada_id',$con->id)->where('d.detalle_orden_compra_id',$cd->detalle_orden_compra_id)
            ->where('d.producto_id',$pid)->select('d.*')->orderBy('d.id')->lockForUpdate()->get();
        abort_unless($group->count()>1,409,'Utilice la referencia disponible de la consolidación individual.');
        $ks=DB::table('kardex')->where('origen_tipo','CONSOLIDACION_RECEPCION')->where('origen_detalle_id',$cd->id)
            ->where('tipo_movimiento',1)->lockForUpdate()->get();
        abort_unless($ks->count()===1,409,'Liberación consolidada ausente o duplicada.');
        $k=$ks->first();$release=(int)$k->id;
        abort_unless($release>$kid&&(int)$k->sucursal_id===$sid&&(int)$k->producto_id===$pid&&(int)$k->bodega_id===$bid
            &&$k->operacion_codigo==='CONSOLIDAR_TRANSITO'&&$k->movimiento_reversado_id===null
            &&is_string($k->token_idempotencia)&&trim($k->token_idempotencia)!==''
            &&(string)$k->folio_documento===(string)$con->numero_interno,409,'Liberación consolidada incompatible.');
        abort_unless(DB::table('tipo_documentos')->where('id',$k->tipo_documento_id)->where('codigo','CONSOLIDACION_RECEPCION')
            ->where('codigo_sii',0)->where('documento_compra',1)->where('familia','INTERNO')->exists(),409,'Documento de consolidación incompatible.');
        abort_if(DB::table('kardex')->where('movimiento_reversado_id',$release)->exists(),409,'Liberación consolidada revertida.');
        // No mezclar un cupo agregado histórico con cupos individuales.
        abort_if(DB::table('inventario_operaciones')->where('referencia_kardex_id',$release)->lockForUpdate()->get(['id'])->isNotEmpty()
            ||DB::table('inventario_operaciones_detalle')->where('kardex_referencia_id',$release)->lockForUpdate()->get(['id'])->isNotEmpty(),409,'Existe historial agregado; requiere conciliación documental.');
        abort_unless(config('devoluciones.historial_verificado')===true,409,'Historial individual no acreditado.');
        $total=BigDecimal::zero();$value=BigDecimal::zero();$sources=[];$purchaseLines=[];
        foreach($group as $d){
            $r=DB::table('recepciones')->where('id',$d->recepcion_id)->lockForUpdate()->first();
            abort_unless($r&&(int)$r->recepcion_tipo===1&&in_array(DB::table('estados')->where('id',$r->estado_id)->value('codigo'),
                ['RECEPCIONADA','DESCUADRADA','FINALIZADA'],true),409,'Recepción de consolidación incompatible.');
            [$c,$o]=$this->compra($r,$sid,$bid);[$q,$cost]=$this->linea($d,$o,$pid,true);
            [$purchaseLine,$cap]=$this->cupoConsolidado($d,$r,$c,$q,$cost);
            abort_if(isset($purchaseLines[$purchaseLine]),409,'Detalle de compra duplicado.');
            $purchaseLines[$purchaseLine]=true;
            abort_unless((int)$con->orden_compra_id===(int)$o->id&&(int)$con->proveedor_id===(int)$c->proveedor_id,409,'Origen comercial incompatible.');
            abort_if(DB::table('kardex')->where('origen_tipo','RECEPCION')->where('origen_detalle_id',$d->id)->where('tipo_movimiento',1)->exists(),409,'Recepción también liberada directamente.');
            if($q->isZero()){
                abort_if(DB::table('kardex')->where('origen_tipo','RECEPCION')->where('origen_detalle_id',$d->id)->lockForUpdate()->get(['id'])->isNotEmpty(),409,'Línea sin unidades con movimiento.');
                continue;
            }
            $this->comprobarTransito($d,$c,$k,$q,$cost);
            $t=DB::table('kardex')->where('origen_tipo','RECEPCION')->where('origen_detalle_id',$d->id)->where('operacion_codigo','ENTRADA_TRANSITO')->lockForUpdate()->first();
            abort_unless($t&&$t->movimiento_reversado_id===null&&is_string($t->token_idempotencia)&&trim($t->token_idempotencia)!=='',409,'Tránsito no vigente.');
            foreach(['anterior','actual'] as $state)abort_unless($this->qty($t->{'fisico_'.$state})->isEqualTo(
                $this->qty($t->{'cantidad_'.$state})->plus($this->qty($t->{'transito_'.$state}))->plus($this->qty($t->{'comprometido_'.$state}))),409,'Identidad de tránsito incoherente.');
            $tid=(int)$t->id;abort_unless(!isset($sources[$tid]),409,'Tránsito duplicado.');
            $sources[$tid]=[$d,$r,$c,$o,$q,$cost,$cap];
            $total=$total->plus($q);$value=$value->plus($q->multipliedBy($cost));
        }
        abort_unless(isset($sources[$kid])&&$total->isPositive()&&$this->qty($cd->cantidad_aceptada)->isEqualTo($total),409,'Cantidad consolidada no atribuible.');
        $round=defined(\Brick\Math\RoundingMode::class.'::HalfUp')?constant(\Brick\Math\RoundingMode::class.'::HalfUp'):constant(\Brick\Math\RoundingMode::class.'::HALF_UP');
        $weighted=$value->dividedBy($total,8,$round);
        abort_unless($this->qty($cd->costo_unitario_neto_ponderado)->isEqualTo($weighted),409,'Costo consolidado no atribuible.');
        $this->comprobarKardex($k,$total,$weighted,true);
        // Verificar TODOS los cupos, incluso hermanos no seleccionados.
        $historial=null;
        foreach($sources as $tid=>[$d,$r,$c,$o,$q,$cost,$cap]){
            $h=(new LectorSaldoDevolucionReferencia())->leer($sid,$pid,$bid,$tid,(string)$q,(string)$cost,(int)$c->documento_id,(string)$c->folio,
                'COMPRA_DISPONIBLE',$tid===$kid?$propia:null,$release,(string)$cap);
            if($tid===$kid)$historial=$h;
        }
        [$d,$r,$c,$o,$q,$cost,$cap]=$sources[$kid];
        abort_unless(is_array($historial),409,'Historial no acreditado.');
        return ['referencia_kardex_id'=>$kid,'kardex_liberacion_id'=>$release,'compra_id'=>(int)$c->id,'recepcion_id'=>(int)$r->id,
            'recepcion_detalle_id'=>(int)$d->id,'consolidacion_id'=>(int)$con->id,'orden_compra_id'=>(int)$o->id,'proveedor_id'=>(int)$c->proveedor_id,
            'tipo_documento_id'=>(int)$c->documento_id,'folio'=>(string)$c->folio,'producto_id'=>$pid,'bodega_id'=>$bid,'sucursal_id'=>$sid,
            'cantidad_original'=>(string)$cap,'cantidad_fisica_origen'=>(string)$q,'costo_especifico'=>(string)$cost,'origen_fisico_acreditado'=>true,'nota_credito_acreditada'=>false,
            'solo_lectura'=>true,'historial'=>$historial,'saldo_solicitable'=>$historial['disponible_para_solicitar']];
    }

    public function verificar(int $kid,int $sid,int $motivo,?int $propia=null): array {
        $cfg=config('devoluciones.origenes_verificados',[])[$motivo]??null;
        abort_unless(DB::transactionLevel()>0&&$kid>0&&$sid>0&&config('devoluciones.referencias_verificadas')===true
            &&config('devoluciones.integracion_comercial_verificada')===true&&config('devoluciones.aislamiento_verificado')===true
            &&$motivo===602&&is_array($cfg)&&($cfg['origen']??null)==='COMPRA_DISPONIBLE',409,'Contrato de devolución a proveedor no acreditado.');
        $hint=DB::table('kardex')->where('id',$kid)->where('sucursal_id',$sid)->first();abort_unless($hint,404,'Origen no disponible.');
        $pid=(int)$hint->producto_id;$bid=(int)$hint->bodega_id;
        abort_unless(DB::table('productos')->where('id',$pid)->where('activo',1)->lockForUpdate()->first(),409,'Producto no disponible.');
        abort_unless(DB::table('bodegas as b')->join('inventario_bodegas_sucursales as bs','bs.bodega_id','=','b.id')->where('b.id',$bid)->where('b.activo',1)->where('bs.sucursal_id',$sid)->lockForUpdate()->first(),404,'Bodega no disponible.');
        $k=DB::table('kardex')->where('id',$kid)->lockForUpdate()->first();
        abort_unless($k&&(int)$k->sucursal_id===$sid&&(int)$k->producto_id===$pid&&(int)$k->bodega_id===$bid
            &&(int)$k->origen_detalle_id>0&&$k->token_idempotencia!==null&&$k->movimiento_reversado_id===null,409,'Entrada de compra no acreditada.');
        if($k->origen_tipo==='RECEPCION'&&$k->operacion_codigo==='ENTRADA_TRANSITO')return $this->verificarConsolidadoMultiple($k,$sid,$pid,$bid,$propia);
        abort_unless((int)$k->tipo_movimiento===1,409,'Movimiento no incorporado al disponible.');
        $consolidado=$k->origen_tipo==='CONSOLIDACION_RECEPCION'&&$k->operacion_codigo==='CONSOLIDAR_TRANSITO';
        abort_unless($consolidado||($k->origen_tipo==='RECEPCION'&&in_array($k->operacion_codigo,['ENTRADA_DIRECTA','LIBERAR_TRANSITO_DIRECTO'],true)),409,'Movimiento no incorporado al disponible.');
        $matches=DB::table('kardex')->where('origen_tipo',$k->origen_tipo)->where('origen_detalle_id',$k->origen_detalle_id)->where('tipo_movimiento',1)->lockForUpdate()->get();
        abort_unless($matches->count()===1&&(int)$matches->first()->id===$kid,409,'Ingreso disponible duplicado.');
        $con=null;
        if($consolidado){
            $cd=DB::table('recepciones_consolidadas_detalle')->where('id',$k->origen_detalle_id)->lockForUpdate()->first();
            abort_unless($cd&&(int)$cd->producto_id===$pid,409,'Detalle consolidado no disponible.');
            $con=DB::table('recepciones_consolidadas')->where('id',$cd->recepcion_consolidada_id)->where('sucursal_id',$sid)->lockForUpdate()->first();
            abort_unless($con&&(int)$con->bodega_id===$bid&&$this->estado($con,'CONSOLIDADA')&&$con->token_confirmacion!==null&&(int)$con->consolidado_por>0,409,'Consolidación no confirmada.');
            $doc=DB::table('tipo_documentos')->where('id',$k->tipo_documento_id)->where('codigo','CONSOLIDACION_RECEPCION')->where('codigo_sii',0)->where('documento_compra',1)->where('familia','INTERNO')->first();
            abort_unless($doc&&(string)$k->folio_documento===(string)$con->numero_interno,409,'Referencia interna de consolidación incompatible.');
            $rows=DB::table('recepcion_detalle as d')->join('recepciones as r','r.id','=','d.recepcion_id')->where('r.recepcion_consolidada_id',$con->id)
                ->where('d.detalle_orden_compra_id',$cd->detalle_orden_compra_id)->where('d.producto_id',$pid)->select('d.*')->lockForUpdate()->get();
            abort_unless($rows->count()===1,409,'Consolidación requiere asignación a documentos de compra individuales.');
            $d=$rows->first();
        }else{
            $d=DB::table('recepcion_detalle')->where('id',$k->origen_detalle_id)->lockForUpdate()->first();
            abort_unless($d,409,'Detalle de recepción no disponible.');
        }
        $r=DB::table('recepciones')->where('id',$d->recepcion_id)->lockForUpdate()->first();
        abort_unless($r,409,'Recepción inexistente.');[$c,$o]=$this->compra($r,$sid,$bid);[$q,$cost]=$this->linea($d,$o,$pid);
        $cap=$q;
        if($consolidado){
            [, $cap]=$this->cupoConsolidado($d,$r,$c,$q,$cost);
            abort_unless((int)$con->orden_compra_id===(int)$o->id&&(int)$con->proveedor_id===(int)$c->proveedor_id
                &&in_array(DB::table('estados')->where('id',$r->estado_id)->value('codigo'),['RECEPCIONADA','DESCUADRADA','FINALIZADA'],true)
                &&$this->qty($cd->cantidad_aceptada)->isEqualTo($q)&&$this->qty($cd->costo_unitario_neto_ponderado)->isEqualTo($cost),409,'Detalle consolidado no atribuible a una compra.');
            abort_if(DB::table('kardex')->where('origen_tipo','RECEPCION')->where('origen_detalle_id',$d->id)->where('tipo_movimiento',1)->exists(),409,'Recepción también liberada directamente.');
        }else{
            [, $cap]=$this->cupoConsolidado($d,$r,$c,$q,$cost);
            abort_unless($cap->isEqualTo($q)&&$this->qty($d->cantidad_documentada)->isEqualTo($q),409,'Recepción directa requiere coincidencia documental completa.');
            abort_unless($r->recepcion_consolidada_id===null&&$this->estado($r,'RECEPCIONADA')&&(int)$r->recepcion_tipo===1
                &&$this->qty($d->cantidad_rechazada)->isZero()&&$q->isEqualTo($this->qty($d->cantidad_recibida))
                &&(int)$k->tipo_documento_id===(int)$c->documento_id&&(string)$k->folio_documento===(string)$c->folio,409,'Recepción directa incompatible.');
        }
        $libera=$consolidado||$k->operacion_codigo==='LIBERAR_TRANSITO_DIRECTO';
        $this->comprobarKardex($k,$q,$cost,$libera);
        if($libera){
            $this->comprobarTransito($d,$c,$k,$q,$cost);
            // Una línea que ya tiene cupo individual no puede reutilizarse vía ingreso agregado.
            $tid=DB::table('kardex')->where('origen_tipo','RECEPCION')->where('origen_detalle_id',$d->id)
                ->where('operacion_codigo','ENTRADA_TRANSITO')->value('id');
            abort_if(DB::table('inventario_operaciones')->where('referencia_kardex_id',$tid)->lockForUpdate()->get(['id'])->isNotEmpty()
                ||DB::table('inventario_operaciones_detalle')->where('kardex_referencia_id',$tid)->lockForUpdate()->get(['id'])->isNotEmpty(),409,'Existe historial individual; no duplicar cupo de la compra.');
        }
        else abort_if(DB::table('kardex')->where('origen_tipo','RECEPCION')->where('origen_detalle_id',$d->id)->where('operacion_codigo','ENTRADA_TRANSITO')->exists(),409,'Entrada directa con tránsito previo.');
        abort_if(DB::table('kardex')->where('movimiento_reversado_id',$kid)->exists(),409,'Entrada original revertida.');
        $historial=[];
        if(config('devoluciones.historial_verificado')===true){
            $historial=(new LectorSaldoDevolucionReferencia())->leer($sid,$pid,$bid,$kid,(string)$q,(string)$cost,(int)$c->documento_id,(string)$c->folio,'COMPRA_DISPONIBLE',$propia,null,$consolidado?(string)$cap:null);
        }else{
            abort_unless($propia===null,409,'Revalidación de solicitud requiere historial acreditado.');
            // No se ignoran operaciones que ya referencian la entrada.
            $used=DB::table('inventario_operaciones as x')->leftJoin('estados as e','e.id','=','x.estado_id')->where('x.referencia_kardex_id',$kid)->select('x.*','e.codigo as estado_codigo')->lockForUpdate()->get();
            foreach($used as $u)abort_unless($u->estado_codigo==='INV_ANULADA'&&$u->confirmado_por===null&&$u->token_confirmacion===null
                &&!DB::table('inventario_operaciones_detalle')->where('operacion_id',$u->id)->whereNotNull('kardex_id')->exists(),409,'Origen utilizado: conciliar historial antes de devolver.');
        }
        return ['referencia_kardex_id'=>$kid,'compra_id'=>(int)$c->id,'recepcion_id'=>(int)$r->id,'recepcion_detalle_id'=>(int)$d->id,
            'consolidacion_id'=>$con?(int)$con->id:null,'orden_compra_id'=>(int)$o->id,'proveedor_id'=>(int)$c->proveedor_id,
            'tipo_documento_id'=>(int)$c->documento_id,'folio'=>(string)$c->folio,'producto_id'=>$pid,'bodega_id'=>$bid,'sucursal_id'=>$sid,
            'cantidad_original'=>(string)$cap,'cantidad_fisica_origen'=>(string)$q,'costo_especifico'=>(string)$cost,'origen_fisico_acreditado'=>true,
            'nota_credito_acreditada'=>false,'solo_lectura'=>true,'historial'=>$historial]+($historial?['saldo_solicitable'=>$historial['disponible_para_solicitar']]:['saldo_solicitable'=>(string)$cap]);
    }
}
