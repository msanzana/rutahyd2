<?php
declare(strict_types=1);
namespace App\Http\Controllers;

use App\Services\ContextoCompras;
use App\Services\PlanConteoInventario;
use App\Services\PlanAjusteGeneral;
use Illuminate\Support\Str;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** V109D2: registro selectivo, corte, conteo ciego y reconteo. Sin ajustes. */
final class ConteosInventarioControlador extends Controller
{
    private function auditoria(int $id,int $uid,string $action,array $before,array $after): void {
        DB::table('registros_auditoria')->insert(['usuario_id'=>$uid,'accion'=>$action,'tipo_entidad'=>'inventario_conteos','entidad_id'=>$id,'valores_anteriores'=>json_encode($before,JSON_THROW_ON_ERROR),'valores_nuevos'=>json_encode($after,JSON_THROW_ON_ERROR)]);
    }
    private function bodega(int $sid,int $bid): void {
        \App\Services\AlcanceAjusteInventario::bodega($bid,$sid,true);
        $b=DB::table('bodegas as b')->join('inventario_bodegas_sucursales as bs','bs.bodega_id','=','b.id')->where('b.id',$bid)->where('b.activo',1)->where('bs.sucursal_id',$sid)->select('b.id')->lockForUpdate()->first();
        abort_unless($b,404,'Bodega no autorizada.');
    }
    private function actual(int $pid,int $bid,int $sid): array {
        $p=DB::table('productos')->where('id',$pid)->where('activo',1)->lockForUpdate()->first();abort_unless($p,404,'Producto no disponible.');
        abort_if(DB::table('saldos_inventario as s')->join('presentaciones_productos as pp','pp.id','=','s.presentacion_id')->where('pp.producto_id',$pid)->where('s.cantidad','<>',0)->exists(),409,'Inventario legado pendiente.');
        $stock=DB::table('stock')->where('producto_id',$pid)->where('bodega_id',$bid)->lockForUpdate()->first()??(object)['disponible'=>'0','transito'=>'0','comprometido'=>'0','cantidad_fisica'=>'0'];
        $last=DB::table('kardex')->where('producto_id',$pid)->where('bodega_id',$bid)->orderByDesc('id')->lockForUpdate()->first(['id','sucursal_id']);
        abort_if($last&&(int)$last->sucursal_id!==$sid,409,'Kardex sin atribución válida.');
        $global=DB::table('kardex')->where('producto_id',$pid)->orderByDesc('id')->lockForUpdate()->first(['id']);
        $plan=(new PlanConteoInventario())->calcular($stock,(string)BigDecimal::of((string)$stock->disponible)->plus((string)$stock->comprometido)->toScale(8),(string)$p->costo_promedio_ponderado);
        return ['stock'=>$stock,'cpp'=>(string)$p->costo_promedio_ponderado,'saldo'=>$plan['esperado'],'snapshot'=>$plan['snapshot'],'ultimo'=>$last?(int)$last->id:null,'ultimo_global'=>$global?(int)$global->id:null];
    }
    private function cabecera(int $id,int $sid): object {
        $c=DB::table('inventario_conteos')->where('id',$id)->where('sucursal_id',$sid)->lockForUpdate()->first();abort_unless($c,404,'Conteo no disponible.');
        $this->bodega($sid,(int)$c->bodega_id);return $c;
    }
    private function corte(object $c): array {
        $rows=DB::table('registros_auditoria')->where('tipo_entidad','inventario_conteos')->where('entidad_id',$c->id)->where('accion','CONTEO_CORTE')->lockForUpdate()->get(['valores_nuevos']);
        abort_unless($rows->count()===1,409,'No existe un corte de inventario verificable.');
        $v=json_decode($rows[0]->valores_nuevos,true,512,JSON_THROW_ON_ERROR);
        abort_unless(is_array($v)&&isset($v['productos'])&&is_array($v['productos']),409,'Corte inválido.');return $v['productos'];
    }
    private function vigente(object $c,object $l,array $snap,int $sid): array {
        $cut=$snap[$l->producto_id]??null;
        abort_unless(is_array($cut)&&isset($cut['snapshot'])&&array_key_exists('ultimo_global',$cut)&&array_key_exists('ultimo',$cut),409,'Producto sin corte verificable.');
        $a=$this->actual((int)$l->producto_id,(int)$c->bodega_id,$sid);
        abort_unless(($l->ultimo_kardex_id===null?null:(int)$l->ultimo_kardex_id)===$cut['ultimo']&&$a['ultimo']===$cut['ultimo']&&$a['ultimo_global']===$cut['ultimo_global']&&BigDecimal::of($a['saldo'])->isEqualTo((string)$l->saldo_corte),409,'Hubo movimientos desde el corte. Se requiere un nuevo conteo.');
        (new PlanConteoInventario())->verificarVigencia($cut['snapshot'],$a['stock'],$a['cpp']);
        return $a;
    }
    public function crear(Request $r){
        $v=$r->validate(['bodega_id'=>'required|integer|min:1','productos'=>'required|array|min:1|max:50','productos.*'=>'required|integer|min:1|distinct','conteo_ciego'=>'required|boolean','token_creacion'=>'required|uuid']);
        $number='CNT-'.strtolower($v['token_creacion']);$ids=array_map('intval',$v['productos']);sort($ids,SORT_NUMERIC);
        $res=DB::transaction(function()use($r,$v,$number,$ids){
            $sid=(int)app(ContextoCompras::class)->resolver($r,true)->id;$uid=(int)$r->user()->id;$bid=(int)$v['bodega_id'];$this->bodega($sid,$bid);
            $old=DB::table('inventario_conteos')->where('numero_interno',$number)->lockForUpdate()->first();
            if($old){
                abort_unless((int)$old->sucursal_id===$sid&&(int)$old->creado_por===$uid&&(int)$old->bodega_id===$bid&&(bool)$old->conteo_ciego===(bool)$v['conteo_ciego']&&$old->alcance==='SELECTIVO',409,'Solicitud incompatible.');
                $saved=DB::table('inventario_conteos_detalle')->where('conteo_id',$old->id)->orderBy('producto_id')->pluck('producto_id')->map(fn($x)=>(int)$x)->all();
                abort_unless($saved===$ids,409,'Solicitud incompatible.');
                return ['id'=>(int)$old->id,'numero_interno'=>$number,'estado'=>$old->estado,'repetida'=>true];
            }
            abort_if(DB::table('inventario_conteos')->where('sucursal_id',$sid)->where('bodega_id',$bid)->whereIn('estado',['BORRADOR','EN_CONTEO','EN_REVISION'])->exists(),409,'Existe un conteo activo en esta bodega.');
            $snap=[];foreach($ids as $pid){$a=$this->actual($pid,$bid,$sid);$snap[$pid]=['saldo'=>$a['saldo'],'ultimo'=>$a['ultimo'],'ultimo_global'=>$a['ultimo_global'],'snapshot'=>$a['snapshot']];}
            $id=DB::table('inventario_conteos')->insertGetId(['numero_interno'=>$number,'bodega_id'=>$bid,'sucursal_id'=>$sid,'alcance'=>'SELECTIVO','estado'=>'EN_CONTEO','conteo_ciego'=>(int)(bool)$v['conteo_ciego'],'fecha_corte'=>now()->format('Y-m-d H:i:s.u'),'creado_por'=>$uid]);
            foreach($snap as $pid=>$a)DB::table('inventario_conteos_detalle')->insert(['conteo_id'=>$id,'producto_id'=>$pid,'saldo_corte'=>$a['saldo'],'ultimo_kardex_id'=>$a['ultimo']]);
            $this->auditoria($id,$uid,'CONTEO_CORTE',[],['productos'=>$snap]);
            return ['id'=>$id,'numero_interno'=>$number,'estado'=>'EN_CONTEO','repetida'=>false];
        },3);
        return response()->json($res,$res['repetida']?200:201)->header('Cache-Control','no-store');
    }
    public function contar(Request $r,int $id,int $line){return $this->registrar($r,$id,$line,false);}
    public function recontar(Request $r,int $id,int $line){return $this->registrar($r,$id,$line,true);}
    private function registrar(Request $r,int $id,int $line,bool $recount){
        $v=$r->validate(['cantidad'=>['required','string','regex:/^(?:0|[1-9][0-9]{0,19})(?:\.[0-9]{1,8})?$/D'],'observaciones'=>'nullable|string|max:1000']);
        $qty=(string)BigDecimal::of($v['cantidad'])->toScale(8);$obs=trim($v['observaciones']??'');
        return response()->json(DB::transaction(function()use($r,$id,$line,$recount,$qty,$obs){
            $sid=(int)app(ContextoCompras::class)->resolver($r,true)->id;$uid=(int)$r->user()->id;$c=$this->cabecera($id,$sid);
            abort_unless($c->estado==='EN_CONTEO'&&$c->operacion_ajuste_id===null,409,'Conteo no editable.');
            $l=DB::table('inventario_conteos_detalle')->where('conteo_id',$id)->where('id',$line)->lockForUpdate()->first();abort_unless($l,404);
            $field=$recount?'cantidad_recontada':'cantidad_contada';$who=$recount?'recontado_por':'contado_por';
            if($recount)abort_unless($l->cantidad_contada!==null&&(int)$l->contado_por!==$uid,409,'El reconteo requiere otra persona.');
            if($l->$field!==null){
                $action=$recount?'CONTEO_RECONTEO':'CONTEO_REGISTRO';
                $audit=DB::table('registros_auditoria')->where('tipo_entidad','inventario_conteos')->where('entidad_id',$id)->where('accion',$action)->where('usuario_id',$uid)->get(['valores_nuevos'])->map(fn($a)=>json_decode($a->valores_nuevos,true,512,JSON_THROW_ON_ERROR))->filter(fn($a)=>(int)($a['linea']??0)===$line);
                abort_unless($audit->count()===1&&(int)$l->$who===$uid&&BigDecimal::of((string)$l->$field)->isEqualTo($qty)&&($audit->first()['observaciones']??null)===$obs,409,'La medición registrada no puede reemplazarse.');
                return ['id'=>$id,'linea'=>$line,'repetida'=>true];
            }
            $this->vigente($c,$l,$this->corte($c),$sid);
            DB::table('inventario_conteos_detalle')->where('id',$line)->update([$field=>$qty,$who=>$uid,'observaciones'=>$obs]);
            $this->auditoria($id,$uid,$recount?'CONTEO_RECONTEO':'CONTEO_REGISTRO',['linea'=>$line],['linea'=>$line,'cantidad'=>$qty,'observaciones'=>$obs]);
            return ['id'=>$id,'linea'=>$line,'repetida'=>false];
        },3))->header('Cache-Control','no-store');
    }
    public function revisar(Request $r,int $id){
        return response()->json(DB::transaction(function()use($r,$id){
            $sid=(int)app(ContextoCompras::class)->resolver($r,true)->id;$uid=(int)$r->user()->id;$c=$this->cabecera($id,$sid);
            abort_unless($c->estado==='EN_CONTEO'&&$c->operacion_ajuste_id===null,409,'Conteo no disponible para revisión.');
            $snap=$this->corte($c);$lines=DB::table('inventario_conteos_detalle')->where('conteo_id',$id)->orderBy('producto_id')->lockForUpdate()->get();
            abort_unless($lines->count()===count($snap)&&$lines->count()>0&&$lines->pluck('producto_id')->unique()->count()===$lines->count(),409,'Detalle de corte inconsistente.');
            $plans=[];
            foreach($lines as $l){
                abort_unless($l->cantidad_contada!==null&&$l->contado_por!==null&&(int)$l->contado_por!==$uid,409,'Se requiere conteo completo y revisión independiente.');
                $diff=!BigDecimal::of((string)$l->cantidad_contada)->isEqualTo((string)$l->saldo_corte);
                if($diff)abort_unless($l->cantidad_recontada!==null&&$l->recontado_por!==null&&(int)$l->recontado_por!==(int)$l->contado_por,409,'Las diferencias requieren reconteo independiente.');
                if($l->cantidad_recontada!==null)abort_unless((int)$l->recontado_por!==$uid&&(int)$l->recontado_por!==(int)$l->contado_por,409,'Revisor debe ser distinto de los contadores.');
                $a=$this->vigente($c,$l,$snap,$sid);
                $plans[]=['producto_id'=>(int)$l->producto_id]+(new PlanConteoInventario())->calcular($a['stock'],(string)($l->cantidad_recontada??$l->cantidad_contada),$a['cpp']);
            }
            DB::table('inventario_conteos')->where('id',$id)->update(['estado'=>'EN_REVISION']);
            $this->auditoria($id,$uid,'CONTEO_REVISION',['estado'=>'EN_CONTEO'],['estado'=>'EN_REVISION','planes'=>$plans]);
            return ['id'=>$id,'estado'=>'EN_REVISION','planes'=>$plans,'movimiento_aplicado'=>false];
        },3))->header('Cache-Control','no-store');
    }
    private function revisionRegistrada(int $id): object {
        $rows=DB::table('registros_auditoria')->where('tipo_entidad','inventario_conteos')->where('entidad_id',$id)->where('accion','CONTEO_REVISION')->lockForUpdate()->get(['usuario_id','valores_nuevos']);
        abort_unless($rows->count()===1,409,'No hay una revisión única verificable.');
        return $rows->first();
    }
    private function prepararAprobacion(object $c,int $sid,int $uid): array {
        abort_unless($c->estado==='EN_REVISION'&&$c->operacion_ajuste_id===null,409,'Conteo no disponible para autorización.');
        $review=$this->revisionRegistrada((int)$c->id);$saved=json_decode($review->valores_nuevos,true,512,JSON_THROW_ON_ERROR);
        $snap=$this->corte($c);
        $lines=DB::table('inventario_conteos_detalle')->where('conteo_id',$c->id)->orderBy('producto_id')->lockForUpdate()->get();
        abort_unless($lines->count()===count($snap)&&$lines->count()>0&&$lines->pluck('producto_id')->unique()->count()===$lines->count(),409,'Detalle inconsistente.');
        $plans=[];$groups=[101=>[],102=>[]];$blocked=[];
        foreach($lines as $l){
            abort_unless($l->cantidad_contada!==null&&$l->contado_por!==null&&(int)$l->contado_por!==$uid,409,'Autorización independiente de los contadores.');
            if($l->cantidad_recontada!==null)abort_unless($l->recontado_por!==null&&(int)$l->recontado_por!==$uid&&(int)$l->recontado_por!==(int)$l->contado_por,409,'Autorización independiente del reconteo.');
            if(!BigDecimal::of((string)$l->cantidad_contada)->isEqualTo((string)$l->saldo_corte))abort_unless($l->cantidad_recontada!==null,409,'Reconteo pendiente.');
            $a=$this->vigente($c,$l,$snap,$sid);
            $p=(new PlanConteoInventario())->calcular($a['stock'],(string)($l->cantidad_recontada??$l->cantidad_contada),$a['cpp']);
            $plans[]=['producto_id'=>(int)$l->producto_id]+$p;
            if(!$p['requiere_ajuste'])continue;
            if(!$p['ajuste_calculable']){$blocked[]=['producto_id'=>(int)$l->producto_id,'bloqueos'=>$p['bloqueos']];continue;}
            // El motivo está en cabecera de operación, no en el detalle.
            // Agrupar sin crear operaciones ni asumir un vínculo que no existe.
            $groups[$p['motivo_sugerido']][]=['producto_id'=>(int)$l->producto_id,'conteo_detalle_id'=>(int)$l->id,'bodega_id'=>(int)$c->bodega_id,'cantidad'=>(string)BigDecimal::of($p['diferencia'])->abs()->toScale(8),'delta_disponible'=>$p['diferencia'],'cpp'=>$p['snapshot']['cpp']];
        }
        abort_unless(isset($saved['planes'])&&$saved['planes']===$plans,409,'La revisión registrada no coincide con el corte vigente.');
        $data=['conteo_id'=>(int)$c->id,'sucursal_id'=>$sid,'bodega_id'=>(int)$c->bodega_id,'revisor_id'=>(int)$review->usuario_id,'planes'=>$plans,'grupos'=>$groups,'bloqueos'=>$blocked];
        return $data+['huella'=>hash('sha256',json_encode($data,JSON_THROW_ON_ERROR))];
    }
    public function previsualizarAprobacion(Request $r,int $id){
        return response()->json(DB::transaction(function()use($r,$id){
            $sid=(int)app(ContextoCompras::class)->resolver($r,true)->id;
            $c=$this->cabecera($id,$sid);$plan=$this->prepararAprobacion($c,$sid,(int)$r->user()->id);
            return $plan+['puede_autorizar'=>$plan['bloqueos']===[],'movimiento_aplicado'=>false];
        },3))->header('Cache-Control','no-store');
    }
    public function autorizarDiferencias(Request $r,int $id){
        $v=$r->validate(['huella'=>'required|string|size:64|regex:/^[a-f0-9]{64}$/D','motivo'=>'required|string|min:10|max:1000']);
        $obs=trim($v['motivo']);abort_if(mb_strlen($obs)<10,422,'Justificación insuficiente.');
        return response()->json(DB::transaction(function()use($r,$id,$v,$obs){
            $sid=(int)app(ContextoCompras::class)->resolver($r,true)->id;$uid=(int)$r->user()->id;$c=$this->cabecera($id,$sid);
            $plan=$this->prepararAprobacion($c,$sid,$uid);
            abort_unless(hash_equals($plan['huella'],$v['huella'])&&$plan['bloqueos']===[],409,'Plan modificado o con diferencias no ajustables.');
            $old=DB::table('registros_auditoria')->where('tipo_entidad','inventario_conteos')->where('entidad_id',$id)->where('accion','CONTEO_AUTORIZACION')->lockForUpdate()->get(['usuario_id','valores_nuevos']);
            if($old->isNotEmpty()){
                $first=$old->first();$a=json_decode($first->valores_nuevos,true,512,JSON_THROW_ON_ERROR);
                abort_unless($old->count()===1&&(int)$first->usuario_id===$uid&&($a['huella']??null)===$plan['huella']&&($a['motivo']??null)===$obs,409,'Ya existe autorización registrada.');
                return ['id'=>$id,'estado'=>'EN_REVISION','autorizado'=>true,'repetida'=>true,'movimiento_aplicado'=>false];
            }
            $this->auditoria($id,$uid,'CONTEO_AUTORIZACION',['estado'=>'EN_REVISION'],['estado'=>'EN_REVISION','huella'=>$plan['huella'],'motivo'=>$obs,'grupos'=>$plan['grupos']]);
            // No se altera el estado hasta confirmar ENUM final y relación de ajustes.
            return ['id'=>$id,'estado'=>'EN_REVISION','autorizado'=>true,'repetida'=>false,'movimiento_aplicado'=>false];
        },3))->header('Cache-Control','no-store');
    }
    private function estadoOperacion(string $code): int {
        $id=DB::table('modulos_estados as me')->join('modulos as m','m.id','=','me.modulo_id')->join('estados as e','e.id','=','me.estado_id')->where('m.codigo','INVENTARIO_OPERACION')->where('m.activo',1)->where('me.activo',1)->where('e.activo',1)->where('e.codigo',$code)->value('e.id');
        abort_unless($id,409,'Estado de operación no configurado.');return (int)$id;
    }
    private function respaldos(Request $r): array {
        $out=[];$total=0;
        foreach($r->file('respaldos',[]) as $file){
            abort_unless($file->isValid(),422,'Respaldo no válido.');
            $data=$file->get();$total+=strlen($data);
            abort_if($total>2097152||strlen($data)===0,422,'Respaldos de hasta 2 MB en conjunto.');
            $mime=(new \finfo(FILEINFO_MIME_TYPE))->buffer($data);
            $ext=match($mime){'application/pdf'=>'pdf','image/png'=>'png','image/jpeg'=>'jpg',default=>null};
            abort_unless($ext,422,'Solo PDF, PNG y JPEG.');
            $raw=basename(str_replace('\\','/',$file->getClientOriginalName()));
            $name=preg_replace('/[^\p{L}\p{N} _.-]/u','_',pathinfo($raw,PATHINFO_FILENAME))??'respaldo';
            $name=mb_substr(trim($name,' ._'),0,175);
            $out[]=['nombre'=>($name?:'respaldo').'.'.$ext,'mime'=>$mime,'contenido'=>$data,'sha256'=>hash('sha256',$data)];
        }
        return $out;
    }
    public function prepararAjustes(Request $r,int $id){
        $v=$r->validate(['huella'=>'required|string|size:64|regex:/^[a-f0-9]{64}$/D','respaldos'=>'nullable|array|max:3','respaldos.*'=>'required|file|max:2048']);
        $files=$this->respaldos($r);
        return response()->json(DB::transaction(function()use($r,$v,$id,$files){
            $sid=(int)app(ContextoCompras::class)->resolver($r,true)->id;$uid=(int)$r->user()->id;$c=$this->cabecera($id,$sid);
            $plan=$this->prepararAprobacion($c,$sid,$uid);
            abort_unless($plan['bloqueos']===[]&&hash_equals($plan['huella'],$v['huella']),409,'Conciliación no vigente.');
            $auth=DB::table('registros_auditoria')->where('tipo_entidad','inventario_conteos')->where('entidad_id',$id)->where('accion','CONTEO_AUTORIZACION')->lockForUpdate()->get(['usuario_id','valores_nuevos']);
            abort_unless($auth->count()===1&&(int)$auth[0]->usuario_id===$uid,409,'Requiere la autorización registrada del responsable.');
            $approved=json_decode($auth[0]->valores_nuevos,true,512,JSON_THROW_ON_ERROR);
            abort_unless(($approved['huella']??null)===$plan['huella']&&($approved['grupos']??null)===$plan['grupos'],409,'Autorización no coincide.');
            $groups=array_filter($plan['grupos'],fn($g)=>count($g)>0);
            abort_unless(!$groups||($files&&$uid!==(int)$c->creado_por),409,'Los ajustes requieren respaldo y aprobación independiente del creador.');
            $manifest=array_map(fn($f)=>['nombre'=>$f['nombre'],'mime'=>$f['mime'],'sha256'=>$f['sha256']],$files);
            $prior=DB::table('registros_auditoria')->where('tipo_entidad','inventario_conteos')->where('entidad_id',$id)->where('accion','CONTEO_AJUSTES_PREPARADOS')->lockForUpdate()->get(['usuario_id','valores_nuevos']);
            $links=DB::table('inventario_conteos_operaciones')->where('conteo_id',$id)->orderBy('operacion_id')->lockForUpdate()->pluck('operacion_id')->map(fn($x)=>(int)$x)->all();
            if($prior->isNotEmpty()){
                $prev=json_decode($prior[0]->valores_nuevos,true,512,JSON_THROW_ON_ERROR);
                abort_unless($prior->count()===1&&(int)$prior[0]->usuario_id===$uid&&($prev['huella']??null)===$plan['huella']&&($prev['respaldos']??null)===$manifest&&($prev['operaciones']??null)===$links,409,'Preparación previa incompatible.');
                return ['id'=>$id,'operaciones'=>$links,'repetida'=>true,'movimiento_aplicado'=>false];
            }
            abort_unless($links===[],409,'Vínculos previos sin preparación verificable.');
            $pending=$groups?$this->estadoOperacion('INV_PEND_APROBACION'):null;
            $state=$groups?$this->estadoOperacion('INV_APROBADA'):null;
            foreach($groups as $code=>$items){
                $m=DB::table('inventario_motivos as m')->join('inventario_grupos_motivos as g','g.id','=','m.grupo_id')->join('inventario_tipos_movimiento as t','t.id','=','m.tipo_movimiento_id')->where('m.codigo',$code)->where('m.activo',1)->where('g.activo',1)->where('t.activo',1)->select('m.*','g.codigo as grupo_codigo','t.naturaleza','t.codigo as tipo_codigo')->lockForUpdate()->first();
                abort_unless($m&&$m->tipo_codigo===$m->naturaleza,409,'Motivo no disponible.');
                $op=DB::table('inventario_operaciones')->insertGetId(['sucursal_id'=>$sid,'clase'=>'CONTEO','motivo_id'=>$m->id,'estado_id'=>$state,'motivo_codigo_snapshot'=>$m->codigo,'motivo_nombre_snapshot'=>$m->nombre,'regla_snapshot'=>$m->regla,'politica_cpp_snapshot'=>$m->politica_cpp,'justificacion'=>$approved['motivo'],'revision_tributaria'=>'PENDIENTE','evaluacion_aviso_sii'=>'NO_APLICA','token_creacion'=>(string)Str::uuid(),'creado_por'=>$c->creado_por,'aprobado_por'=>$uid,'aprobado_en'=>now(),'version'=>2]);
                DB::table('inventario_operaciones')->where('id',$op)->update(['numero_interno'=>'CNT-AJ-'.str_pad((string)$op,8,'0',STR_PAD_LEFT)]);
                foreach($items as $n=>$item){
                    abort_if(DB::table('inventario_traspasos_detalle')->where('producto_id',$item['producto_id'])->whereRaw('(cantidad_despachada-cantidad_recibida-cantidad_regularizada)>0')->exists(),409,'Producto con traspaso pendiente.');
                    $a=$this->actual($item['producto_id'],(int)$c->bodega_id,$sid);
                    $p=(new PlanAjusteGeneral())->calcular($m,$item['cantidad'],$a['stock'],$a['cpp']);
                    abort_unless($p['delta_disponible']===$item['delta_disponible']&&$p['cpp_actual']===$item['cpp'],409,'Ajuste no coincide con la autorización.');
                    DB::table('inventario_operaciones_detalle')->insert(['operacion_id'=>$op,'numero_linea'=>$n+1,'producto_id'=>$item['producto_id'],'bodega_id'=>$item['bodega_id'],'cantidad'=>$p['cantidad'],'delta_disponible'=>$p['delta_disponible'],'delta_fisico'=>$p['delta_fisico'],'delta_transito'=>$p['delta_transito'],'delta_comprometido'=>$p['delta_comprometido'],'costo_unitario_snapshot'=>$p['costo_unitario_snapshot']]);
                }
                foreach($files as $f)DB::table('inventario_operaciones_adjuntos')->insert($f+['operacion_id'=>$op,'creado_por'=>$uid]);
                DB::table('inventario_conteos_operaciones')->insert(['conteo_id'=>$id,'operacion_id'=>$op]);
                DB::table('inventario_operaciones_historial')->insert([
                    ['operacion_id'=>$op,'estado_anterior_id'=>null,'estado_nuevo_id'=>$pending,'usuario_id'=>$c->creado_por,'accion'=>'CREAR','observaciones'=>'Origen: conteo '.$id],
                    ['operacion_id'=>$op,'estado_anterior_id'=>$pending,'estado_nuevo_id'=>$state,'usuario_id'=>$uid,'accion'=>'APROBAR','observaciones'=>'Autorización de diferencias de conteo '.$id]
                ]);
                $links[]=(int)$op;
            }
            sort($links,SORT_NUMERIC);
            $this->auditoria($id,$uid,'CONTEO_AJUSTES_PREPARADOS',[],['huella'=>$plan['huella'],'respaldos'=>$manifest,'operaciones'=>$links]);
            return ['id'=>$id,'operaciones'=>$links,'repetida'=>false,'movimiento_aplicado'=>false];
        },3))->header('Cache-Control','no-store');
    }
    public function confirmar(Request $r,int $id){
        $v=$r->validate(['huella'=>'required|string|size:64|regex:/^[a-f0-9]{64}$/D','token_confirmacion'=>'required|uuid']);
        $token=strtolower($v['token_confirmacion']);
        // El ENUM productivo quedó truncado. No asumir su valor final.
        $final=config('conteos.estado_confirmado');
        abort_unless($final==='CONFIRMADO',409,'Estado final de conteos pendiente de verificación.');
        return response()->json(DB::transaction(function()use($r,$v,$id,$token,$final){
            $sid=(int)app(ContextoCompras::class)->resolver($r,true)->id;$uid=(int)$r->user()->id;$c=$this->cabecera($id,$sid);
            $previous=DB::table('registros_auditoria')->where('tipo_entidad','inventario_conteos')->where('entidad_id',$id)->where('accion','CONTEO_CONFIRMACION')->lockForUpdate()->get(['usuario_id','valores_nuevos']);
            if($previous->isNotEmpty()){
                $p=json_decode($previous[0]->valores_nuevos,true,512,JSON_THROW_ON_ERROR);
                abort_unless($previous->count()===1&&$c->estado===$final&&(int)$previous[0]->usuario_id===$uid&&($p['token']??null)===$token&&($p['huella']??null)===$v['huella'],409,'Confirmación previa incompatible.');
                return ['id'=>$id,'estado'=>$final,'operaciones'=>$p['operaciones'],'movimiento_aplicado'=>count($p['operaciones'])>0,'repetida'=>true];
            }
            $plan=$this->prepararAprobacion($c,$sid,$uid);
            abort_unless($plan['bloqueos']===[]&&hash_equals($plan['huella'],$v['huella']),409,'Conciliación no vigente.');
            $auth=DB::table('registros_auditoria')->where('tipo_entidad','inventario_conteos')->where('entidad_id',$id)->where('accion','CONTEO_AUTORIZACION')->lockForUpdate()->get(['usuario_id','valores_nuevos']);
            $prep=DB::table('registros_auditoria')->where('tipo_entidad','inventario_conteos')->where('entidad_id',$id)->where('accion','CONTEO_AJUSTES_PREPARADOS')->lockForUpdate()->get(['usuario_id','valores_nuevos']);
            abort_unless($auth->count()===1&&$prep->count()===1&&(int)$auth[0]->usuario_id===(int)$prep[0]->usuario_id,409,'Autorización y preparación requeridas.');
            $approved=json_decode($auth[0]->valores_nuevos,true,512,JSON_THROW_ON_ERROR);$prepared=json_decode($prep[0]->valores_nuevos,true,512,JSON_THROW_ON_ERROR);
            $links=DB::table('inventario_conteos_operaciones')->where('conteo_id',$id)->orderBy('operacion_id')->lockForUpdate()->pluck('operacion_id')->map(fn($x)=>(int)$x)->all();
            $groups=array_filter($plan['grupos'],fn($g)=>count($g)>0);
            abort_unless(($approved['huella']??null)===$plan['huella']&&($approved['grupos']??null)===$plan['grupos']&&($prepared['huella']??null)===$plan['huella']&&($prepared['operaciones']??null)===$links&&count($links)===count($groups),409,'Operaciones no coinciden con la autorización.');
            $state=$groups?$this->estadoOperacion('INV_APROBADA'):null;$done=$groups?$this->estadoOperacion('INV_CONFIRMADA'):null;
            $validated=[];$seen=[];
            foreach($links as $oid){
                $o=DB::table('inventario_operaciones')->where('id',$oid)->lockForUpdate()->first();
                abort_unless($o&&$o->clase==='CONTEO'&&(int)$o->sucursal_id===$sid&&(int)$o->estado_id===$state&&(int)$o->version===2&&(int)$o->creado_por===(int)$c->creado_por&&(int)$o->aprobado_por===(int)$auth[0]->usuario_id&&(int)$o->aprobado_por!==(int)$o->creado_por&&$o->confirmado_por===null&&$o->token_confirmacion===null&&$o->justificacion===$approved['motivo'],409,'Operación de conteo no válida.');
                $code=(int)$o->motivo_codigo_snapshot;$items=$groups[$code]??null;
                abort_unless($items&&!isset($seen[$code]),409,'Motivo duplicado o no autorizado.');$seen[$code]=true;
                $m=DB::table('inventario_motivos as m')->join('inventario_grupos_motivos as g','g.id','=','m.grupo_id')->join('inventario_tipos_movimiento as t','t.id','=','m.tipo_movimiento_id')->where('m.codigo',$code)->where('m.activo',1)->where('g.activo',1)->where('t.activo',1)->select('m.*','g.codigo as grupo_codigo','t.naturaleza','t.codigo as tipo_codigo')->lockForUpdate()->first();
                abort_unless($m&&(int)$m->id===(int)$o->motivo_id&&$m->regla===$o->regla_snapshot&&$m->politica_cpp===$o->politica_cpp_snapshot&&$m->tipo_codigo===$m->naturaleza,409,'Motivo de ajuste modificado.');
                $files=DB::table('inventario_operaciones_adjuntos')->where('operacion_id',$oid)->orderBy('id')->lockForUpdate()->get();$manifest=[];$total=0;
                foreach($files as $f){$total+=strlen($f->contenido);abort_unless(strlen($f->contenido)>0&&$total<=2097152&&hash_equals($f->sha256,hash('sha256',$f->contenido))&&in_array($f->mime,['application/pdf','image/png','image/jpeg'],true)&&(new \finfo(FILEINFO_MIME_TYPE))->buffer($f->contenido)===$f->mime,409,'Respaldo alterado.');$manifest[]=['nombre'=>$f->nombre,'mime'=>$f->mime,'sha256'=>$f->sha256];}
                abort_unless(count($manifest)>=1&&count($manifest)<=3&&$manifest===($prepared['respaldos']??null),409,'Respaldos no coinciden.');
                $details=DB::table('inventario_operaciones_detalle')->where('operacion_id',$oid)->orderBy('numero_linea')->lockForUpdate()->get();
                abort_unless($details->count()===count($items),409,'Detalle de ajuste incompleto.');
                foreach($items as $i=>$item){
                    $l=$details[$i];abort_unless((int)$l->numero_linea===$i+1&&(int)$l->producto_id===$item['producto_id']&&(int)$l->bodega_id===$item['bodega_id']&&$l->kardex_id===null&&$l->kardex_referencia_id===null,409,'Detalle no autorizado.');
                    abort_if(DB::table('inventario_traspasos_detalle')->where('producto_id',$item['producto_id'])->whereRaw('(cantidad_despachada-cantidad_recibida-cantidad_regularizada)>0')->exists(),409,'Producto con traspaso pendiente.');
                    $a=$this->actual($item['producto_id'],(int)$c->bodega_id,$sid);$p=(new PlanAjusteGeneral())->calcular($m,$item['cantidad'],$a['stock'],$a['cpp']);
                    foreach(['cantidad','delta_disponible','delta_fisico','delta_transito','delta_comprometido','costo_unitario_snapshot'] as $key)abort_unless($l->$key!==null&&BigDecimal::of((string)$l->$key)->isEqualTo($p[$key]),409,'Detalle o costo modificado.');
                    abort_unless($p['delta_disponible']===$item['delta_disponible']&&$p['cpp_actual']===$item['cpp'],409,'Plan no autorizado.');
                    $product=DB::table('productos')->where('id',$l->producto_id)->first(['costo_neto']);
                    $validated[$oid][]=['l'=>$l,'p'=>$p,'s'=>$a['stock'],'cost'=>$product->costo_neto];
                }
            }
            foreach($links as $oid){
                $o=DB::table('inventario_operaciones')->where('id',$oid)->first();
                foreach($validated[$oid] as $x){
                    $l=$x['l'];$p=$x['p'];$s=$x['s'];$stockId=$s->id??null;
                    if(!$stockId)$stockId=DB::table('stock')->insertGetId(['producto_id'=>$l->producto_id,'bodega_id'=>$l->bodega_id,'disponible'=>0,'transito'=>0,'comprometido'=>0,'cantidad_fisica'=>0]);
                    $k=DB::table('kardex')->insertGetId(['sucursal_id'=>$sid,'producto_id'=>$l->producto_id,'bodega_id'=>$l->bodega_id,'tipo_documento_id'=>null,'folio_documento'=>$o->numero_interno,'tipo_movimiento'=>(int)$o->motivo_codigo_snapshot===102?2:1,'cantidad_anterior'=>$p['disponible_anterior'],'cantidad_documento'=>$p['cantidad'],'cantidad_actual'=>$p['disponible_actual'],'transito_anterior'=>$p['transito'],'transito_actual'=>$p['transito'],'comprometido_anterior'=>$p['comprometido'],'comprometido_actual'=>$p['comprometido'],'fisico_anterior'=>$p['fisico_anterior'],'fisico_actual'=>$p['fisico_actual'],'costo_unitario_neto'=>$p['costo_unitario_snapshot'],'ultimo_costo_anterior'=>$x['cost'],'ultimo_costo_actual'=>$x['cost'],'cpp_anterior'=>$p['cpp_anterior'],'cpp_actual'=>$p['cpp_actual'],'origen_tipo'=>'AJUSTE_INVENTARIO','origen_detalle_id'=>$l->id,'operacion_codigo'=>$o->regla_snapshot,'token_idempotencia'=>(string)Str::uuid(),'registrado_por'=>$uid,'observaciones'=>$o->numero_interno.' | Conteo '.$id]);
                    DB::table('stock')->where('id',$stockId)->update(['disponible'=>$p['disponible_actual'],'cantidad_fisica'=>$p['fisico_actual']]);
                    DB::table('inventario_operaciones_detalle')->where('id',$l->id)->update(['kardex_id'=>$k]);
                }
                DB::table('inventario_operaciones')->where('id',$oid)->update(['estado_id'=>$done,'version'=>3,'confirmado_por'=>$uid,'confirmado_en'=>now(),'token_confirmacion'=>(string)Str::uuid()]);
                DB::table('inventario_operaciones_historial')->insert(['operacion_id'=>$oid,'estado_anterior_id'=>$state,'estado_nuevo_id'=>$done,'usuario_id'=>$uid,'accion'=>'CONFIRMAR','observaciones'=>'Confirmación conjunta de conteo '.$id]);
            }
            DB::table('inventario_conteos')->where('id',$id)->update(['estado'=>$final,'operacion_ajuste_id'=>count($links)===1?$links[0]:null]);
            $this->auditoria($id,$uid,'CONTEO_CONFIRMACION',['estado'=>'EN_REVISION'],['estado'=>$final,'token'=>$token,'huella'=>$plan['huella'],'operaciones'=>$links]);
            return ['id'=>$id,'estado'=>$final,'operaciones'=>$links,'movimiento_aplicado'=>count($links)>0,'repetida'=>false];
        },3))->header('Cache-Control','no-store');
    }

    /** V109D6A: anula sin revertir ni ejecutar stock, incluso con corte obsoleto. */
    public function anular(Request $r,int $id){
        $v=$r->validate(['motivo'=>'required|string|min:10|max:1000']);
        $obs=trim($v['motivo']);abort_if(mb_strlen($obs)<10,422,'Justificación insuficiente.');
        $final=config('conteos.estado_anulado');
        abort_unless($final==='ANULADO',409,'Estado de anulación pendiente de verificación.');
        return response()->json(DB::transaction(function()use($r,$id,$obs,$final){
            $sid=(int)app(ContextoCompras::class)->resolver($r,true)->id;$uid=(int)$r->user()->id;$c=$this->cabecera($id,$sid);
            $events=DB::table('registros_auditoria')->where('tipo_entidad','inventario_conteos')->where('entidad_id',$id)->whereIn('accion',['CONTEO_ANULACION','CONTEO_CONFIRMACION','CONTEO_AJUSTES_PREPARADOS'])->orderBy('id')->lockForUpdate()->get(['accion','usuario_id','valores_nuevos']);
            $previous=$events->where('accion','CONTEO_ANULACION');
            if($previous->isNotEmpty()){
                $p=json_decode($previous->first()->valores_nuevos,true,512,JSON_THROW_ON_ERROR);
                abort_unless($previous->count()===1&&$c->estado===$final&&(int)$previous->first()->usuario_id===$uid&&($p['motivo']??null)===$obs,409,'Anulación previa incompatible.');
                return ['id'=>$id,'estado'=>$final,'operaciones'=>$p['operaciones'],'repetida'=>true,'movimiento_aplicado'=>false];
            }
            abort_unless(in_array($c->estado,['BORRADOR','EN_CONTEO','EN_REVISION'],true)&&$c->operacion_ajuste_id===null&&$events->where('accion','CONTEO_CONFIRMACION')->isEmpty(),409,'Solo conteos sin ejecución pueden anularse.');
            $links=DB::table('inventario_conteos_operaciones')->where('conteo_id',$id)->orderBy('operacion_id')->lockForUpdate()->pluck('operacion_id')->map(fn($x)=>(int)$x)->all();
            $prep=$events->where('accion','CONTEO_AJUSTES_PREPARADOS');
            abort_unless($prep->count()<=1&&($links===[]||$prep->count()===1),409,'Vínculos sin preparación verificable.');
            if($prep->count()===1){
                $p=json_decode($prep->first()->valores_nuevos,true,512,JSON_THROW_ON_ERROR);
                abort_unless(($p['operaciones']??null)===$links,409,'Vínculos de ajuste inconsistentes.');
            }
            if($links){
                abort_unless($c->estado==='EN_REVISION',409,'Conteo con ajustes fuera de revisión.');
                $approved=$this->estadoOperacion('INV_APROBADA');$cancelled=$this->estadoOperacion('INV_ANULADA');
                foreach($links as $oid){
                    $o=DB::table('inventario_operaciones')->where('id',$oid)->lockForUpdate()->first();
                    abort_unless($o&&$o->clase==='CONTEO'&&(int)$o->sucursal_id===$sid&&(int)$o->estado_id===$approved&&(int)$o->version===2&&(int)$o->creado_por===(int)$c->creado_por&&(int)$o->aprobado_por===(int)$prep->first()->usuario_id&&$o->confirmado_por===null&&$o->confirmado_en===null&&$o->token_confirmacion===null&&$o->anulado_por===null,409,'Ajuste vinculado no anulable.');
                    $details=DB::table('inventario_operaciones_detalle')->where('operacion_id',$oid)->orderBy('id')->lockForUpdate()->get(['id','bodega_id','kardex_id','kardex_referencia_id']);
                    abort_unless($details->isNotEmpty(),409,'Ajuste sin detalle.');
                    foreach($details as $l)abort_unless((int)$l->bodega_id===(int)$c->bodega_id&&$l->kardex_id===null&&$l->kardex_referencia_id===null,409,'Ajuste con movimiento o referencia.');
                    abort_if(DB::table('kardex')->where('origen_tipo','AJUSTE_INVENTARIO')->whereIn('origen_detalle_id',$details->pluck('id')->all())->exists(),409,'Existe Kardex asociado.');
                }
                foreach($links as $oid){
                    DB::table('inventario_operaciones')->where('id',$oid)->update(['estado_id'=>$cancelled,'version'=>3,'anulado_por'=>$uid,'anulado_en'=>now(),'motivo_anulacion'=>$obs]);
                    DB::table('inventario_operaciones_historial')->insert(['operacion_id'=>$oid,'estado_anterior_id'=>$approved,'estado_nuevo_id'=>$cancelled,'usuario_id'=>$uid,'accion'=>'ANULAR','observaciones'=>$obs]);
                }
            }
            DB::table('inventario_conteos')->where('id',$id)->update(['estado'=>$final]);
            abort_unless(DB::table('inventario_conteos')->where('id',$id)->value('estado')===$final,409,'Estado de anulación no admitido.');
            $this->auditoria($id,$uid,'CONTEO_ANULACION',['estado'=>$c->estado],['estado'=>$final,'motivo'=>$obs,'operaciones'=>$links]);
            return ['id'=>$id,'estado'=>$final,'operaciones'=>$links,'repetida'=>false,'movimiento_aplicado'=>false];
        },3))->header('Cache-Control','no-store');
    }

    public function listar(Request $r){
        $v=$r->validate(['buscar'=>'nullable|string|max:120','page'=>'nullable|integer|min:1','bodega_id'=>'nullable|integer|min:1','estado'=>'nullable|in:BORRADOR,EN_CONTEO,EN_REVISION,CONFIRMADO']);
        $sid=(int)app(ContextoCompras::class)->resolver($r)->id;
        $q=DB::table('inventario_conteos as c')->join('bodegas as b','b.id','=','c.bodega_id')->where('c.sucursal_id',$sid)
          ->whereExists(fn($q)=>$q->selectRaw('1')->from('inventario_bodegas_sucursales as bs')->whereColumn('bs.bodega_id','c.bodega_id')->where('bs.sucursal_id',$sid))
          ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('inventario_bodegas_sucursales as bs')->whereColumn('bs.bodega_id','c.bodega_id')->where(fn($x)=>$x->whereNull('bs.sucursal_id')->orWhere('bs.sucursal_id','<>',$sid)))
          ->whereIn('c.estado',['BORRADOR','EN_CONTEO','EN_REVISION','CONFIRMADO'])
          ->select('c.id','c.numero_interno','c.bodega_id','b.nombre as bodega','c.alcance','c.estado','c.conteo_ciego','c.fecha_corte','c.creado_en');
        $term=trim($v['buscar']??'');
        if($term!=='')$q->where(fn($x)=>$x->where('c.numero_interno','like','%'.$term.'%')->orWhere('b.nombre','like','%'.$term.'%')->orWhereExists(fn($y)=>$y->selectRaw('1')->from('inventario_conteos_detalle as l')->join('productos as p','p.id','=','l.producto_id')->whereColumn('l.conteo_id','c.id')->where(fn($z)=>$z->where('p.sku','like','%'.$term.'%')->orWhere('p.nombre','like','%'.$term.'%'))));
        foreach(['estado','bodega_id'] as $k)if(isset($v[$k]))$q->where('c.'.$k,$v[$k]);
        $page=$q->orderByDesc('c.id')->paginate(25,['*'],'page',(int)($v['page']??1))->toArray();
        $page['escrituras_habilitadas']=\App\Http\Middleware\AutorizarConteos::habilitado();
        return response()->json($page)->header('Cache-Control','no-store');
    }
    private function acreditarOperacionConsulta(int $op,object $c,int $sid):void{
        \App\Services\AlcanceAjusteInventario::acreditar($op,$sid);
        $lines=DB::table('inventario_operaciones_detalle')->where('operacion_id',$op)->lockForUpdate()->get(['bodega_id']);
        abort_unless($lines->every(fn($l)=>(int)$l->bodega_id===(int)$c->bodega_id),404,'Operación no disponible.');
        $links=DB::table('inventario_conteos_operaciones')->where('operacion_id',$op)->lockForUpdate()->get(['conteo_id']);
        abort_unless($links->count()===1&&(int)$links[0]->conteo_id===(int)$c->id,404,'Vínculo de conteo no disponible.');
    }
    private function datos(Request $r,int $id): array {
        return DB::transaction(function()use($r,$id){
            $sid=(int)app(ContextoCompras::class)->resolver($r,true)->id;$uid=(int)$r->user()->id;$c=$this->cabecera($id,$sid);
            abort_if($c->estado==='ANULADO',404,'Conteo no disponible.');
            $lines=DB::table('inventario_conteos_detalle as l')->join('productos as p','p.id','=','l.producto_id')->where('l.conteo_id',$id)->orderBy('l.id')->select('l.*','p.sku','p.nombre as producto')->get();
            if((bool)$c->conteo_ciego&&$c->estado==='EN_CONTEO')foreach($lines as $l){
                $l->contado=$l->cantidad_contada!==null;$l->recontado=$l->cantidad_recontada!==null;
                unset($l->saldo_corte,$l->ultimo_kardex_id,$l->observaciones);
                if((int)$l->contado_por!==$uid)unset($l->cantidad_contada);
                if((int)$l->recontado_por!==$uid)unset($l->cantidad_recontada);
            }
            $review=null;$authorized=false;$prepared=false;$ops=[];
            if(in_array($c->estado,['EN_REVISION','CONFIRMADO'],true)){
                $events=DB::table('registros_auditoria')->where('tipo_entidad','inventario_conteos')->where('entidad_id',$id)->whereIn('accion',['CONTEO_REVISION','CONTEO_AUTORIZACION','CONTEO_AJUSTES_PREPARADOS'])->orderBy('id')->get(['accion','usuario_id','valores_nuevos']);
                $rev=$events->where('accion','CONTEO_REVISION');$auth=$events->where('accion','CONTEO_AUTORIZACION');$prep=$events->where('accion','CONTEO_AJUSTES_PREPARADOS');
                if($rev->count()===1){
                    $data=json_decode($rev->first()->valores_nuevos,true,512,JSON_THROW_ON_ERROR);
                    $review=['usuario_id'=>(int)$rev->first()->usuario_id,'planes'=>$data['planes']??[]];
                }
                $authorized=$auth->count()===1;$prepared=$prep->count()===1;
                if($prepared)$ops=DB::table('inventario_conteos_operaciones as x')->join('inventario_operaciones as o','o.id','=','x.operacion_id')->join('estados as e','e.id','=','o.estado_id')->where('x.conteo_id',$id)->where('o.sucursal_id',$sid)->where('o.clase','CONTEO')->select('o.id','o.numero_interno','o.motivo_codigo_snapshot','o.motivo_nombre_snapshot','e.codigo as estado','e.nombre as estado_nombre')->orderBy('o.id')->get();
                foreach($ops as $o){
                    $this->acreditarOperacionConsulta((int)$o->id,$c,$sid);
                    $o->detalles=DB::table('inventario_operaciones_detalle as l')->join('productos as p','p.id','=','l.producto_id')->where('l.operacion_id',$o->id)->where('l.bodega_id',$c->bodega_id)->select('p.sku','p.nombre as producto','l.cantidad','l.delta_disponible','l.costo_unitario_snapshot','l.kardex_id')->orderBy('l.numero_linea')->get();
                    $o->respaldos=DB::table('inventario_operaciones_adjuntos')->where('operacion_id',$o->id)->orderBy('id')->get(['id','nombre','mime','sha256']);
                }
            }
            return ['conteo'=>$c,'detalles'=>$lines,'usuario_actual_id'=>$uid,'revision'=>$review,'autorizado'=>$authorized,'ajustes_preparados'=>$prepared,'operaciones'=>$ops,'escrituras_habilitadas'=>\App\Http\Middleware\AutorizarConteos::habilitado(),'cierre_habilitado'=>\App\Http\Middleware\AutorizarConteos::habilitado(),'anulacion_habilitada'=>\App\Http\Middleware\AutorizarConteos::habilitado()];
        },3);
    }
    public function ver(Request $r,int $id){return response()->json($this->datos($r,$id))->header('Cache-Control','no-store');}
    public function pdf(Request $r,int $id){
        $data=$this->datos($r,$id);
        abort_unless(in_array($data['conteo']->estado,['EN_REVISION','CONFIRMADO'],true)&&$data['revision']!==null,409,'El acta estará disponible después de la revisión.');
        $data['bodega']=DB::table('bodegas')->where('id',$data['conteo']->bodega_id)->value('nombre')??'Bodega '.$data['conteo']->bodega_id;
        $pdf=(new \App\Services\ActaConteoPdf())->generar($data);
        return response($pdf,200,['Content-Type'=>'application/pdf','Content-Disposition'=>'inline; filename="conteo-'.$id.'.pdf"','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
    public function respaldo(Request $r,int $id,int $op,int $aid){
        return DB::transaction(function()use($r,$id,$op,$aid){
            $sid=(int)app(ContextoCompras::class)->resolver($r,true)->id;$c=$this->cabecera($id,$sid);
            abort_unless(in_array($c->estado,['EN_REVISION','CONFIRMADO'],true),404);
            $a=DB::table('inventario_conteos_operaciones as x')->join('inventario_operaciones as o','o.id','=','x.operacion_id')->join('inventario_operaciones_adjuntos as a','a.operacion_id','=','o.id')->where('x.conteo_id',$id)->where('o.id',$op)->where('o.clase','CONTEO')->where('o.sucursal_id',$sid)->where('a.id',$aid)->select('a.nombre','a.mime','a.contenido','a.sha256')->lockForUpdate()->first();
            abort_unless($a,404,'Respaldo no disponible.');
            $this->acreditarOperacionConsulta($op,$c,$sid);
            $ext=match($a->mime){'application/pdf'=>'pdf','image/png'=>'png','image/jpeg'=>'jpg',default=>null};
            abort_unless($ext&&strlen($a->contenido)>0&&strlen($a->contenido)<=2097152&&hash_equals($a->sha256,hash('sha256',$a->contenido))&&(new \finfo(FILEINFO_MIME_TYPE))->buffer($a->contenido)===$a->mime,409,'Respaldo inválido.');
            return response($a->contenido,200,['Content-Type'=>$a->mime,'Content-Disposition'=>'attachment; filename="respaldo-'.$aid.'.'.$ext.'"','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
        },3);
    }
}
