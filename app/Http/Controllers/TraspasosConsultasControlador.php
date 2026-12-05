<?php
declare(strict_types=1);
namespace App\Http\Controllers;

use App\Services\ContextoCompras;
use App\Services\PlanCantidadesTraspaso;
use App\Services\ComprobanteTraspasoPdf;
use App\Services\HabilitacionTraspasos;
use App\Services\EvidenciaTraspasoExterno;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** V109C6A: consultas de traspasos, sin escrituras ni exposición de tokens. */
final class TraspasosConsultasControlador extends Controller
{
    private function base(int $sid){
        return DB::table('inventario_traspasos as t')
          ->join('inventario_traspasos_operaciones as x','x.traspaso_id','=','t.id')
          ->join('inventario_operaciones as o','o.id','=','x.operacion_id')
          ->join('estados as e','e.id','=','o.estado_id')
          ->join('bodegas as bo','bo.id','=','t.bodega_origen_id')
          ->join('bodegas as bd','bd.id','=','t.bodega_destino_id')
          ->where(function($q)use($sid){
              $q->where(fn($l)=>$l->where('t.sucursal_origen_id',$sid)->where('t.sucursal_destino_id',$sid));
              if(config('compras_multisucursal.habilitado')===true)$q->orWhere(fn($l)=>$l
                ->where('t.modalidad','DESPACHO_RECEPCION')->whereColumn('t.sucursal_origen_id','<>','t.sucursal_destino_id')
                ->where(fn($v)=>$v->where('t.sucursal_origen_id',$sid)->orWhere(fn($d)=>$d->where('t.sucursal_destino_id',$sid)->whereIn('t.estado',['DESPACHADO','PARCIAL','RECIBIDO'])->where('e.codigo','INV_CONFIRMADA'))));
          })->whereColumn('o.sucursal_id','t.sucursal_origen_id')
          ->where('o.clase','TRASPASO')->where('o.motivo_codigo_snapshot',709)
          ->where(fn($q)=>$q->where(fn($m)=>$m->where('t.modalidad','INMEDIATO')->where('x.etapa','INMEDIATO'))->orWhere(fn($m)=>$m->where('t.modalidad','DESPACHO_RECEPCION')->where('x.etapa','DESPACHO')))
          ->where('e.codigo','<>','INV_ANULADA')
          ->whereExists(fn($q)=>$q->selectRaw('1')->from('inventario_bodegas_sucursales as bs')->whereColumn('bs.bodega_id','t.bodega_origen_id')->whereColumn('bs.sucursal_id','t.sucursal_origen_id'))
          ->whereExists(fn($q)=>$q->selectRaw('1')->from('inventario_bodegas_sucursales as bs')->whereColumn('bs.bodega_id','t.bodega_destino_id')->whereColumn('bs.sucursal_id','t.sucursal_destino_id'))
          ->select('t.alcance_traslado','t.id','t.sucursal_origen_id','t.sucursal_destino_id','t.numero_interno','t.modalidad','t.estado as estado_traspaso','t.bodega_origen_id','t.bodega_destino_id','bo.nombre as bodega_origen','bd.nombre as bodega_destino','t.creado_en','t.creado_por','t.guia_despacho_id','o.id as operacion_id','o.version','o.justificacion','e.codigo as estado_operacion','e.nombre as estado_operacion_nombre');
    }
    public function listar(Request $r){
        $v=$r->validate(['buscar'=>'nullable|string|max:120','page'=>'nullable|integer|min:1','modalidad'=>'nullable|in:INMEDIATO,DESPACHO_RECEPCION','estado'=>'nullable|in:BORRADOR,DESPACHADO,PARCIAL,RECIBIDO','bodega_origen_id'=>'nullable|integer|min:1','bodega_destino_id'=>'nullable|integer|min:1']);
        $sid=(int)app(ContextoCompras::class)->resolver($r)->id;$q=$this->base($sid);
        $s=trim($v['buscar']??'');
        if($s!=='')$q->where(fn($x)=>$x->where('t.numero_interno','like','%'.$s.'%')->orWhere('bo.nombre','like','%'.$s.'%')->orWhere('bd.nombre','like','%'.$s.'%')->orWhereExists(fn($z)=>$z->selectRaw('1')->from('inventario_traspasos_detalle as d')->join('productos as p','p.id','=','d.producto_id')->whereColumn('d.traspaso_id','t.id')->where(fn($p)=>$p->where('p.sku','like','%'.$s.'%')->orWhere('p.nombre','like','%'.$s.'%'))));
        foreach(['modalidad','estado','bodega_origen_id','bodega_destino_id'] as $key)if(isset($v[$key]))$q->where('t.'.$key,$v[$key]);
        $page=$q->orderByDesc('t.id')->paginate(25,['*'],'page',(int)($v['page']??1))->toArray();
        $gate=new HabilitacionTraspasos();
        $page['escrituras_habilitadas']=$gate->puedeOperar($sid);
        $page['creacion_habilitada']=$gate->puedeCrear($sid);
        return response()->json($page)->header('Cache-Control','no-store');
    }
    public function bodegas(Request $r){
        $sid=(int)app(ContextoCompras::class)->resolver($r)->id;
        $b=DB::table('bodegas as b')->join('inventario_bodegas_sucursales as bs','bs.bodega_id','=','b.id')->where('bs.sucursal_id',$sid)->where('b.activo',1)->select('b.id','b.nombre')->distinct()->orderBy('b.nombre')->get();
        $gate=new HabilitacionTraspasos();$out=[];
        foreach($gate->intersucursal($sid) as $p){
            if($p['sucursal_origen']!==$sid)continue;
            $dest=DB::table('bodegas as b')->join('inventario_bodegas_sucursales as bs','bs.bodega_id','=','b.id')->join('sucursales as s','s.id','=','bs.sucursal_id')
              ->where('b.id',$p['destino'])->where('bs.sucursal_id',$p['sucursal_destino'])->where('b.activo',1)->where('s.activo',1)->first(['b.id','b.nombre','s.codigo as sucursal']);
            if($dest&&$b->contains(fn($v)=>(int)$v->id===$p['origen']))$out[]=['origen'=>$p['origen'],'destino'=>(int)$dest->id,'nombre'=>$dest->nombre,'sucursal'=>$dest->sucursal];
        }
        $externos=[];
        foreach($gate->externos($sid) as $p){
            if($p['sucursal_origen']!==$sid||!$b->contains(fn($v)=>(int)$v->id===$p['origen']))continue;
            $dest=DB::table('bodegas as b')->join('inventario_bodegas_sucursales as bs','bs.bodega_id','=','b.id')->join('sucursales as s','s.id','=','bs.sucursal_id')
                ->where('b.id',$p['destino'])->where('bs.sucursal_id',$p['sucursal_destino'])->where('b.activo',1)->where('s.activo',1)->get(['b.id','b.nombre','s.codigo as sucursal']);
            if($dest->count()!==1)continue;
            $d=$dest->first();
            $externos[]=['origen'=>$p['origen'],'destino'=>(int)$d->id,'nombre'=>$d->nombre,'sucursal'=>$d->sucursal,'rut_emisor'=>$p['rut_emisor'],
                'direccion_origen'=>$p['direccion_origen'],'direccion_destino'=>$p['direccion_destino'],'comuna_origen'=>$p['comuna_origen'],'comuna_destino'=>$p['comuna_destino']];
        }
        return response()->json(['bodegas'=>$b,'destinos_intersucursal'=>$out,'destinos_externos'=>$externos])->header('Cache-Control','no-store');
    }
    private function datos(Request $r,int $id): array {
        return DB::transaction(function()use($r,$id){
            $sid=(int)app(ContextoCompras::class)->resolver($r,true)->id;
            $rows=$this->base($sid)->where('t.id',$id)->get();abort_unless($rows->count()===1,404,'Traspaso no disponible.');
            $t=$rows->first();
            $details=DB::table('inventario_traspasos_detalle as d')->join('productos as p','p.id','=','d.producto_id')->where('d.traspaso_id',$id)->orderBy('d.id')->select('d.*','p.sku','p.nombre as producto')->get();
            $plan=new PlanCantidadesTraspaso();
            $lines=$details->map(fn($d)=>['id'=>$d->id,'producto_id'=>$d->producto_id,'sku'=>$d->sku,'producto'=>$d->producto,'costo_cpp_snapshot'=>$d->costo_cpp_snapshot]+$plan->resumen($d));
            $ops=DB::table('inventario_traspasos_operaciones as x')->join('inventario_operaciones as o','o.id','=','x.operacion_id')->join('estados as e','e.id','=','o.estado_id')->where('x.traspaso_id',$id)->where('o.sucursal_id',$sid)->where('o.clase','TRASPASO')->where('o.motivo_codigo_snapshot',709)->where('e.codigo','<>','INV_ANULADA')->select('o.id','o.numero_interno','x.etapa','e.codigo as estado','e.nombre as estado_nombre','o.version','o.justificacion','o.creado_por','o.aprobado_por','o.confirmado_por','o.creado_en','o.aprobado_en','o.confirmado_en')->orderBy('o.id')->get();
            foreach($ops as $o){
                $o->detalles=DB::table('inventario_operaciones_detalle as d')->join('productos as p','p.id','=','d.producto_id')->where('d.operacion_id',$o->id)->whereIn('d.bodega_id',[$t->bodega_origen_id,$t->bodega_destino_id])->select('d.id','d.producto_id','p.sku','p.nombre as producto','d.bodega_id','d.cantidad','d.delta_disponible','d.delta_transito','d.delta_comprometido','d.delta_fisico','d.costo_unitario_snapshot','d.kardex_id')->orderBy('d.numero_linea')->get();
            }
            $active=$ops->first(fn($o)=>$o->etapa==='RECEPCION'&&in_array($o->estado,['INV_PEND_APROBACION','INV_APROBADA'],true));
            $gate=new HabilitacionTraspasos();$origin=$gate->permiteEtapa($t,$sid,false);$dest=$gate->permiteEtapa($t,$sid,true);
            $documento=null;
            if($t->alcance_traslado==='EXTERNO'){
                $dispatch=DB::table('inventario_operaciones')->where('id',$t->operacion_id)->lockForUpdate()->first();abort_unless($dispatch,409,'Despacho sin operación.');
                $documento=(new EvidenciaTraspasoExterno())->resumen($t,$dispatch);
            }
            return ['traspaso'=>$t,'detalles'=>$lines,'operaciones'=>$ops,'documentacion_externa'=>$documento,'recepcion_activa'=>$active?->id,'usuario_actual_id'=>(int)$r->user()->id,
                'escrituras_habilitadas'=>$origin||$dest,'puede_despachar'=>$origin,'puede_recibir'=>$dest,
                'rol_sucursal'=>(int)$t->sucursal_origen_id===(int)$t->sucursal_destino_id?'LOCAL':((int)$t->sucursal_origen_id===$sid?'ORIGEN':'DESTINO')];
        },3);
    }
    public function ver(Request $r,int $id){return response()->json($this->datos($r,$id))->header('Cache-Control','no-store');}
    public function documentacion(Request $r,int $id,string $tipo){
        abort_unless(in_array($tipo,['documento','consulta'],true),404);
        return DB::transaction(function()use($r,$id,$tipo){
            $data=$this->datos($r,$id);$t=$data['traspaso'];
            abort_unless($t->alcance_traslado==='EXTERNO',404);
            $o=DB::table('inventario_operaciones')->where('id',$t->operacion_id)->lockForUpdate()->first();
            abort_unless($o,404);
            [$row]=(new EvidenciaTraspasoExterno())->leer($t,$o,false);
            $bytes=$tipo==='documento'?$row->documento_pdf:$row->consulta_pdf;
            return response($bytes,200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="traspaso-'.$id.'-'.$tipo.'.pdf"','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
        },3);
    }
    public function pdf(Request $r,int $id){
        $data=$this->datos($r,$id);$pdf=(new ComprobanteTraspasoPdf())->generar($data);
        return response($pdf,200,['Content-Type'=>'application/pdf','Content-Disposition'=>'inline; filename="traspaso-'.$id.'.pdf"','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
}
