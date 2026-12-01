<?php
declare(strict_types=1);
namespace App\Http\Controllers;

use App\Services\ContextoCompras;
use App\Services\DocumentoInternoDevolucion;
use App\Services\PlanDevolucionInventario;
use App\Services\ReferenciaDevolucionCompra;
use App\Services\ReferenciaDevolucionDespacho;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** V109G4B: devoluciones simples 601/602/605/606, según contratos explícitos.
 * Candidato sin rutas; requiere contratos, permisos y aislamiento antes de habilitar.
 */
final class DevolucionesInventarioControlador extends AjustesGeneralesControlador
{
    private static function motivosHabilitados(): array {
        $doc=config('devoluciones.tipo_documento_interno');
        if(!(config('devoluciones.escrituras')===true&&config('devoluciones.historial_verificado')===true
            &&config('devoluciones.referencias_verificadas')===true&&config('devoluciones.integracion_comercial_verificada')===true
            &&config('devoluciones.aislamiento_verificado')===true&&config('devoluciones.clase_operacion')==='AJUSTE'
            &&is_int($doc)&&$doc>0))return [];
        $out=[];
        foreach([602] as $code){
            $c=config('devoluciones.contratos',[])[$code]??null;
            $entrada=in_array($code,[601,606],true);
            $origen=$entrada?'DESPACHO_RESERVA_712':'COMPRA_DISPONIBLE';
            if(!is_array($c)||($c['regla']??null)!=='DEVOLUCION_PROVEEDOR'
                ||!array_key_exists('indicador',$c)||($c['indicador']!==null&&(!is_int($c['indicador'])||$c['indicador']<=0))
                ||($code!==605&&$c['indicador']!==7)
                ||(config('devoluciones.origenes_verificados',[])[$code]['origen']??null)!==$origen)continue;
            if($code===602&&($c['valorizacion']??null)!=='ESPECIFICA_CPP_RESIDUAL')continue;
            if($entrada&&(($c['valorizacion']??null)!=='HISTORICO_CPP_PONDERADO'||!ReferenciaDevolucionDespacho::habilitado()))continue;
            $out[]=$code;
        }
        return $out;
    }
    public static function habilitado(): bool {return self::motivosHabilitados()!==[];}
    public function capacidades(Request $r){
        $codes=self::motivosHabilitados();$enabled=$codes!==[];
        if($enabled)DB::transaction(function()use($r){app(ContextoCompras::class)->resolver($r,true);DocumentoInternoDevolucion::verificar();},3);
        return response()->json(['habilitado'=>$enabled,'motivos'=>$codes,'mixto'=>false])->header('Cache-Control','private, no-store');
    }
    private function motivoOrigen(Request $r): int {
        $v=$r->validate(['motivo_codigo'=>'required|integer|in:'.implode(',',$this->codigos())]);
        return (int)$v['motivo_codigo'];
    }
    public function origenes(Request $r){
        $code=$this->motivoOrigen($r);
        $v=$r->validate(['buscar'=>'nullable|string|max:120','page'=>'nullable|integer|min:1']);
        return response()->json(DB::transaction(function()use($r,$code,$v){
            $sid=(int)app(ContextoCompras::class)->resolver($r,true)->id;
            $q=DB::table('kardex as k')->join('productos as p','p.id','=','k.producto_id')
                ->join('bodegas as b','b.id','=','k.bodega_id')
                ->where('k.sucursal_id',$sid)->where('p.activo',1)->where('b.activo',1)
                ->whereExists(fn($x)=>$x->selectRaw('1')->from('inventario_bodegas_sucursales as bs')->whereColumn('bs.bodega_id','k.bodega_id')->where('bs.sucursal_id',$sid))
                ->whereNull('k.movimiento_reversado_id')->where('k.cantidad_documento','>',0)
                ->whereNotExists(fn($x)=>$x->selectRaw('1')->from('kardex as rev')->whereColumn('rev.movimiento_reversado_id','k.id'));
            if(in_array($code,[601,606],true)){
                $q->where('k.origen_tipo','AJUSTE_INVENTARIO')->where('k.operacion_codigo','DESPACHAR')->where('k.tipo_movimiento',config('reservas.tipo_kardex_despachar'));
            }else{
                // Una consolidación multi-origen ofrece sus documentos individuales, nunca el cupo agregado.
                // Candidatos solamente: origen() acredita la totalidad del grupo e historial bajo bloqueo.
                $multi="EXISTS (SELECT 1 FROM recepciones_consolidadas_detalle cd
                    JOIN recepciones r ON r.recepcion_consolidada_id=cd.recepcion_consolidada_id
                    JOIN recepcion_detalle d ON d.recepcion_id=r.id AND d.detalle_orden_compra_id=cd.detalle_orden_compra_id AND d.producto_id=cd.producto_id
                    WHERE cd.id=k.origen_detalle_id GROUP BY cd.id HAVING COUNT(*)>1)";
                $individual="EXISTS (SELECT 1 FROM recepcion_detalle d
                    JOIN recepciones r ON r.id=d.recepcion_id
                    JOIN recepciones_consolidadas c ON c.id=r.recepcion_consolidada_id
                    JOIN estados e ON e.id=c.estado_id
                    JOIN recepciones_consolidadas_detalle cd ON cd.recepcion_consolidada_id=c.id AND cd.detalle_orden_compra_id=d.detalle_orden_compra_id AND cd.producto_id=d.producto_id
                    JOIN recepciones r2 ON r2.recepcion_consolidada_id=c.id
                    JOIN recepcion_detalle d2 ON d2.recepcion_id=r2.id AND d2.detalle_orden_compra_id=d.detalle_orden_compra_id AND d2.producto_id=d.producto_id AND d2.id<>d.id
                    JOIN kardex l ON l.origen_tipo='CONSOLIDACION_RECEPCION' AND l.origen_detalle_id=cd.id AND l.operacion_codigo='CONSOLIDAR_TRANSITO' AND l.tipo_movimiento=1
                    WHERE d.id=k.origen_detalle_id AND d.producto_id=k.producto_id AND e.codigo='CONSOLIDADA'
                        AND c.sucursal_id=k.sucursal_id AND c.bodega_id=k.bodega_id AND l.sucursal_id=k.sucursal_id
                        AND l.producto_id=k.producto_id AND l.bodega_id=k.bodega_id AND l.id>k.id AND l.movimiento_reversado_id IS NULL)";
                $q->where(fn($x)=>$x
                    ->where(fn($y)=>$y->where('k.tipo_movimiento',1)->where('k.origen_tipo','RECEPCION')->whereIn('k.operacion_codigo',['ENTRADA_DIRECTA','LIBERAR_TRANSITO_DIRECTO']))
                    ->orWhere(fn($y)=>$y->where('k.tipo_movimiento',1)->where('k.origen_tipo','CONSOLIDACION_RECEPCION')->where('k.operacion_codigo','CONSOLIDAR_TRANSITO')->whereRaw('NOT '.$multi))
                    ->orWhere(fn($y)=>$y->where('k.tipo_movimiento',3)->where('k.origen_tipo','RECEPCION')->where('k.operacion_codigo','ENTRADA_TRANSITO')->whereRaw($individual)));
            }
            $term=trim($v['buscar']??'');
            if($term!=='')$q->where(fn($x)=>$x->where('k.folio_documento','like','%'.$term.'%')->orWhere('p.sku','like','%'.$term.'%')->orWhere('p.nombre','like','%'.$term.'%')->orWhere('b.nombre','like','%'.$term.'%'));
            return $q->select('k.id','k.producto_id','k.bodega_id','k.folio_documento as folio','p.sku','p.nombre as producto','b.nombre as bodega','k.cantidad_documento as cantidad_original')
                ->orderByDesc('k.id')->paginate(25,['*'],'page',(int)($v['page']??1))->toArray()+['solo_candidatos'=>true];
        },3))->header('Cache-Control','private, no-store');
    }
    public function origen(Request $r,int $kid){
        $code=$this->motivoOrigen($r);
        return response()->json(DB::transaction(function()use($r,$kid,$code){
            $sid=(int)app(ContextoCompras::class)->resolver($r,true)->id;
            $x=$this->referencia($kid,$sid,$code,null);
            abort_unless(($x['historial']['historial_acreditado']??false)===true&&$this->decimal($x['saldo_solicitable'])->isPositive(),409,'Referencia sin saldo documental acreditado.');
            $p=DB::table('productos')->where('id',$x['producto_id'])->where('activo',1)->first(['sku','nombre']);
            $b=DB::table('bodegas')->where('id',$x['bodega_id'])->where('activo',1)->first(['nombre']);
            abort_unless($p&&$b,409,'Producto o bodega no disponible.');
            return ['id'=>$kid,'producto_id'=>$x['producto_id'],'bodega_id'=>$x['bodega_id'],'sku'=>$p->sku,'producto'=>$p->nombre,'bodega'=>$b->nombre,
                'folio'=>$x['folio'],'cantidad_original'=>$x['cantidad_original'],'cupo_documental'=>$x['cantidad_original'],
                'cantidad_fisica_origen'=>$x['cantidad_fisica_origen']??$x['cantidad_original'],'saldo_solicitable'=>$x['saldo_solicitable'],'solo_lectura'=>true];
        },3))->header('Cache-Control','private, no-store');
    }
    private function referencia(int $kid,int $sid,int $code,?int $propia): array {
        abort_unless(DB::transactionLevel()>0&&in_array($code,$this->codigos(),true),409,'Motivo no habilitado.');
        $entrada=in_array($code,[601,606],true);
        $x=$entrada?(new ReferenciaDevolucionDespacho())->verificar($kid,$sid,$code,$propia)
            :(new ReferenciaDevolucionCompra())->verificar($kid,$sid,$code,$propia);
        if($entrada){
            $x['tipo_documento_id']=$x['referencia_tipo_documento_id'];$x['folio']=$x['referencia_folio'];
        }
        return $x;
    }
    protected function codigos(): array {
        $codes=self::motivosHabilitados();
        abort_unless($codes!==[],409,'Devoluciones todavía no habilitadas.');
        return $codes;
    }
    protected function prefijo(): string {return 'DEV-';}
    protected function reglas(): array {
        return parent::reglas()+['kardex_id'=>'required|integer|min:1'];
    }
    private function decimal(mixed $v): BigDecimal {
        abort_unless((is_string($v)||is_int($v))&&preg_match('/^(?:0|[1-9][0-9]{0,19})(?:\.[0-9]{1,8})?$/D',(string)$v),409,'Valor de inventario no exacto.');
        return BigDecimal::of($v)->toScale(8);
    }
    protected function evaluar(array $v,int $sid,?int $propia=null): array {
        $code=(int)$v['motivo_codigo'];
        abort_unless(DB::transactionLevel()>0&&in_array($code,$this->codigos(),true),409,'Motivo no habilitado.');
        $entrada=in_array($code,[601,606],true);
        $x=$this->referencia((int)$v['kardex_id'],$sid,$code,$propia);
        $pid=$x['producto_id'];$bid=$x['bodega_id'];
        abort_unless($pid===(int)$v['producto_id']&&$bid===(int)$v['bodega_id']&&($x['historial']['historial_acreditado']??false)===true,409,'Origen o historial no acreditado.');
        $m=DB::table('inventario_motivos as m')->join('inventario_grupos_motivos as g','g.id','=','m.grupo_id')
            ->join('inventario_tipos_movimiento as t','t.id','=','m.tipo_movimiento_id')->where('m.codigo',$code)
            ->where('m.activo',1)->where('g.activo',1)->where('t.activo',1)->where('t.codigo',$entrada?'ENTRADA':'SALIDA')
            ->select('m.*','g.codigo as grupo_codigo','t.naturaleza')->lockForUpdate()->first();
        abort_unless($m,409,'Motivo no disponible.');
        $p=DB::table('productos')->where('id',$pid)->where('activo',1)->lockForUpdate()->first();
        $b=DB::table('bodegas')->where('id',$bid)->where('activo',1)->first();
        abort_unless($p&&$b,409,'Producto o bodega no disponible.');
        abort_if(DB::table('saldos_inventario as s')->join('presentaciones_productos as pp','pp.id','=','s.presentacion_id')->where('pp.producto_id',$pid)->where('s.cantidad','<>',0)->exists(),409,'Inventario anterior no conciliado.');
        abort_if(DB::table('inventario_traspasos_detalle')->where('producto_id',$pid)->whereRaw('cantidad_despachada>cantidad_recibida+cantidad_regularizada')->exists(),409,'Traspaso pendiente de valorización.');
        $base=BigDecimal::zero()->toScale(8);$stock=null;$seen=[];
        foreach(DB::table('stock')->where('producto_id',$pid)->orderBy('bodega_id')->lockForUpdate()->get() as $s){
            $key=(int)$s->bodega_id;
            abort_unless($key>0&&!isset($seen[$key]),409,'Stock duplicado.');$seen[$key]=true;
            $a=$this->decimal($s->disponible);$t=$this->decimal($s->transito);$c=$this->decimal($s->comprometido);$f=$this->decimal($s->cantidad_fisica);
            abort_unless($f->isEqualTo($a->plus($t)->plus($c)),409,'Stock incoherente.');
            $base=$base->plus($a)->plus($c);if($key===$bid)$stock=$s;
        }
        abort_unless($stock,409,'Saldo de bodega no disponible.');
        $available=$propia===null?$x['saldo_solicitable']:$x['historial']['disponible_para_propia'];
        $original=$this->decimal($x['cantidad_original']);$used=$original->minus($this->decimal($available));
        abort_unless(!$used->isNegative(),409,'Saldo de referencia incoherente.');
        $plan=(new PlanDevolucionInventario())->calcular($m,config('devoluciones.contratos'),$v['cantidad'],$stock,
            (string)$this->decimal($p->costo_promedio_ponderado),(string)$base,(string)$original,(string)$used,$entrada?$x['costo_historico']:($code===602?$x['costo_especifico']:null));
        $plan=$plan+$plan['lineas'][$entrada?'entrada':'salida'];
        $plan['referencia_kardex_id']=$x['referencia_kardex_id'];$plan['referencia_tipo_documento_id']=$x['tipo_documento_id'];
        $plan['referencia_folio']=$x['folio'];
        if($propia!==null){
            $o=DB::table('inventario_operaciones')->where('id',$propia)->lockForUpdate()->first();
            abort_unless($o&&(int)$o->referencia_tipo_documento_id===$x['tipo_documento_id']&&$o->referencia_folio===$x['folio'],409,'Documento original cambió.');
        }
        return [$m,$b,$p,$plan,$stock];
    }
    protected function cabeceraReferencia(array $plan): array {
        return ['referencia_kardex_id'=>$plan['referencia_kardex_id'],'referencia_tipo_documento_id'=>$plan['referencia_tipo_documento_id'],'referencia_folio'=>$plan['referencia_folio'],'indicador_traslado_sii'=>$plan['indicador_traslado_sii']];
    }
    protected function detalleReferencia(array $plan): array {return ['kardex_referencia_id'=>$plan['referencia_kardex_id']];}
    protected function validarReintentoReferencia(object $o,object $l,array $v): void {
        abort_unless((int)$o->referencia_kardex_id===(int)$v['kardex_id']&&(int)$l->kardex_referencia_id===(int)$v['kardex_id'],409,'Token de otra referencia.');
    }
    protected function solicitudGuardada(object $o,object $l): array {
        abort_unless((int)$o->referencia_kardex_id>0&&(int)$o->referencia_kardex_id===(int)$l->kardex_referencia_id
            &&(int)$o->referencia_tipo_documento_id>0&&is_string($o->referencia_folio)&&trim($o->referencia_folio)!=='',409,'Referencia guardada inconsistente.');
        return ['motivo_codigo'=>(int)$o->motivo_codigo_snapshot,'producto_id'=>$l->producto_id,'bodega_id'=>$l->bodega_id,'cantidad'=>(string)$l->cantidad,'kardex_id'=>$o->referencia_kardex_id];
    }
    protected function verificarTributario(object $o,array $plan): void {
        abort_unless($o->revision_tributaria==='PENDIENTE'&&$o->evaluacion_aviso_sii==='NO_APLICA'
            &&($o->indicador_traslado_sii===null?null:(int)$o->indicador_traslado_sii)===$plan['indicador_traslado_sii'],409,'Estado tributario inconsistente.');
    }
    protected function verificarConfirmador(object $o,int $uid): void {
        abort_unless((int)$o->aprobado_por===$uid&&(int)$o->creado_por!==$uid,409,'Confirma el aprobador independiente.');
    }
    protected function tipoKardex(object $o): int {return in_array((int)$o->motivo_codigo_snapshot,[601,606],true)?1:2;}
    protected function documentoKardex(object $o): ?int {
        return DocumentoInternoDevolucion::verificar();
    }
    protected function aplicarCpp(object $p,array $plan): void {
        abort_unless($this->decimal($p->costo_promedio_ponderado)->isEqualTo($plan['cpp_anterior']),409,'CPP previo inconsistente.');
        if($plan['politica_cpp']==='VIGENTE'){
            abort_unless(BigDecimal::of($plan['cpp_actual'])->isEqualTo($plan['cpp_anterior']),409,'CPP vigente no conservado.');
        }else{
            abort_unless(in_array($plan['politica_cpp'],['HISTORICO','ESPECIFICA'],true),409,'Política no soportada.');
            DB::table('productos')->where('id',$p->id)->update(['costo_promedio_ponderado'=>$plan['cpp_actual']]);
        }
    }
    protected function mensajeConfirmacion(): string {return 'Devolución física confirmada según política de CPP; revisión tributaria pendiente. No emite DTE.';}
}
