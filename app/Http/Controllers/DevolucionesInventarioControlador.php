<?php
declare(strict_types=1);
namespace App\Http\Controllers;

use App\Services\ContextoCompras;
use App\Services\PlanDevolucionInventario;
use App\Services\ReferenciaDevolucionCompra;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** V109G4A: devolución simple a proveedor, motivo 605, CPP vigente.
 * Candidato sin rutas; requiere contratos, permisos y aislamiento antes de habilitar.
 */
final class DevolucionesInventarioControlador extends AjustesGeneralesControlador
{
    public static function habilitado(): bool {
        $c=config('devoluciones.contratos',[])[605]??null;
        $doc=config('devoluciones.tipo_documento_interno');
        return config('devoluciones.escrituras')===true&&config('devoluciones.historial_verificado')===true
            &&config('devoluciones.referencias_verificadas')===true&&config('devoluciones.integracion_comercial_verificada')===true
            &&config('devoluciones.aislamiento_verificado')===true&&config('devoluciones.clase_operacion')==='AJUSTE'
            &&is_int($doc)&&$doc>0&&is_array($c)&&is_string($c['regla']??null)&&array_key_exists('indicador',$c)
            &&(config('devoluciones.origenes_verificados',[])[605]['origen']??null)==='COMPRA_DISPONIBLE';
    }
    public function capacidades(Request $r){
        $enabled=self::habilitado();
        if($enabled)DB::transaction(fn()=>app(ContextoCompras::class)->resolver($r,true),3);
        return response()->json(['habilitado'=>$enabled,'motivos'=>$enabled?[605]:[],'mixto'=>false])->header('Cache-Control','private, no-store');
    }
    protected function codigos(): array {
        abort_unless(self::habilitado(),409,'Devoluciones todavía no habilitadas.');
        return [605];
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
        $this->codigos();
        abort_unless(DB::transactionLevel()>0&&(int)$v['motivo_codigo']===605,409,'Motivo no habilitado.');
        $x=(new ReferenciaDevolucionCompra())->verificar((int)$v['kardex_id'],$sid,605,$propia);
        $pid=$x['producto_id'];$bid=$x['bodega_id'];
        abort_unless($pid===(int)$v['producto_id']&&$bid===(int)$v['bodega_id']&&($x['historial']['historial_acreditado']??false)===true,409,'Origen o historial no acreditado.');
        $m=DB::table('inventario_motivos as m')->join('inventario_grupos_motivos as g','g.id','=','m.grupo_id')
            ->join('inventario_tipos_movimiento as t','t.id','=','m.tipo_movimiento_id')->where('m.codigo',605)
            ->where('m.activo',1)->where('g.activo',1)->where('t.activo',1)->where('t.codigo','SALIDA')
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
            (string)$this->decimal($p->costo_promedio_ponderado),(string)$base,(string)$original,(string)$used);
        $plan=$plan+$plan['lineas']['salida'];
        $plan['referencia_kardex_id']=$x['referencia_kardex_id'];$plan['referencia_tipo_documento_id']=$x['tipo_documento_id'];
        $plan['referencia_folio']=$x['folio'];
        if($propia!==null){
            $o=DB::table('inventario_operaciones')->where('id',$propia)->lockForUpdate()->first();
            abort_unless($o&&(int)$o->referencia_tipo_documento_id===$x['tipo_documento_id']&&$o->referencia_folio===$x['folio'],409,'Documento original cambió.');
        }
        return [$m,$b,$p,$plan,$stock];
    }
    protected function cabeceraReferencia(array $plan): array {
        return ['referencia_kardex_id'=>$plan['referencia_kardex_id'],'referencia_tipo_documento_id'=>$plan['referencia_tipo_documento_id'],'referencia_folio'=>$plan['referencia_folio']];
    }
    protected function detalleReferencia(array $plan): array {return ['kardex_referencia_id'=>$plan['referencia_kardex_id']];}
    protected function validarReintentoReferencia(object $o,object $l,array $v): void {
        abort_unless((int)$o->referencia_kardex_id===(int)$v['kardex_id']&&(int)$l->kardex_referencia_id===(int)$v['kardex_id'],409,'Token de otra referencia.');
    }
    protected function solicitudGuardada(object $o,object $l): array {
        abort_unless((int)$o->referencia_kardex_id>0&&(int)$o->referencia_kardex_id===(int)$l->kardex_referencia_id
            &&(int)$o->referencia_tipo_documento_id>0&&is_string($o->referencia_folio)&&trim($o->referencia_folio)!=='',409,'Referencia guardada inconsistente.');
        return ['motivo_codigo'=>605,'producto_id'=>$l->producto_id,'bodega_id'=>$l->bodega_id,'cantidad'=>(string)$l->cantidad,'kardex_id'=>$o->referencia_kardex_id];
    }
    protected function verificarTributario(object $o,array $plan): void {
        abort_unless($o->revision_tributaria==='PENDIENTE'&&$o->evaluacion_aviso_sii==='NO_APLICA',409,'Estado tributario inconsistente.');
    }
    protected function verificarConfirmador(object $o,int $uid): void {
        abort_unless((int)$o->aprobado_por===$uid&&(int)$o->creado_por!==$uid,409,'Confirma el aprobador independiente.');
    }
    protected function tipoKardex(object $o): int {return 2;}
    protected function documentoKardex(object $o): ?int {
        $doc=config('devoluciones.tipo_documento_interno');
        abort_unless(is_int($doc)&&$doc>0&&DB::table('tipo_documentos')->where('id',$doc)->where('activo',1)->where('familia','INTERNO')->where('codigo_sii',0)->exists(),409,'Documento interno no acreditado.');
        return $doc;
    }
    protected function aplicarCpp(object $p,array $plan): void {
        abort_unless($this->decimal($p->costo_promedio_ponderado)->isEqualTo($plan['cpp_anterior'])
            &&BigDecimal::of($plan['cpp_actual'])->isEqualTo($plan['cpp_anterior']),409,'CPP vigente no conservado.');
    }
    protected function mensajeConfirmacion(): string {return 'Devolución física confirmada a CPP vigente; revisión tributaria pendiente. No emite DTE.';}
}
