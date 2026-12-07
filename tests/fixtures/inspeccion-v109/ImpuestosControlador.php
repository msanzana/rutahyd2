<?php
declare(strict_types=1);
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\ImpuestosProducto;
final class ImpuestosControlador extends Controller
{
    private function autorizar(Request $r): int {
        $u=$r->user();
        abort_unless($u && $u->activo,401);
        abort_unless($u->rol?->codigo==='administrador',403);
        abort_unless(ImpuestosProducto::habilitado(),409,'Catálogo tributario pendiente de habilitación.');
        return (int)$u->id;
    }
    public function listar(Request $r){
        $this->autorizar($r);
        $v=$r->validate(['buscar'=>'nullable|string|max:120','page'=>'nullable|integer|min:1']);
        $q=DB::table('impuestos')->select('id','codigo_sii','codigo_sii_retencion_total','nombre','familia','calculo','valor_referencia','unidad_referencia','asignable_producto','grupo_excluyente','observacion','fuente_version','activo','actualizado_en');
        $term=trim($v['buscar']??'');
        if($term!=='')$q->where(function($w)use($term){$w->where('nombre','like','%'.$term.'%')->orWhere('familia','like','%'.$term.'%');if(ctype_digit($term))$w->orWhere('codigo_sii',(int)$term)->orWhere('codigo_sii_retencion_total',(int)$term);});
        return response()->json($q->orderBy('familia')->orderBy('codigo_sii')->paginate(25))->header('Cache-Control','private, no-store');
    }
    public function actualizar(Request $r,int $id){
        $uid=$this->autorizar($r);
        $v=$r->validate(['observacion'=>'required|string|min:3|max:400','observacion_anterior'=>'present|string|max:400']);
        abort_unless(count(array_diff(array_keys($r->all()),['observacion','observacion_anterior']))===0,422,'Los datos oficiales están protegidos.');
        return DB::transaction(function()use($id,$uid,$v){
            $x=DB::table('impuestos')->where('id',$id)->lockForUpdate()->first();abort_unless($x,404);
            abort_unless($x->observacion===$v['observacion_anterior'],409,'El registro cambió. Actualice el listado.');
            $n=trim($v['observacion']);abort_if(mb_strlen($n)<3,422,'Observación insuficiente.');
            if($n!==$x->observacion){
                DB::table('impuestos')->where('id',$id)->update(['observacion'=>$n,'actualizado_en'=>now()]);
                DB::table('registros_auditoria')->insert(['usuario_id'=>$uid,'accion'=>'IMPUESTO_OBSERVACION','tipo_entidad'=>'impuestos','entidad_id'=>$id,'valores_anteriores'=>json_encode(['observacion'=>$x->observacion],JSON_THROW_ON_ERROR),'valores_nuevos'=>json_encode(['observacion'=>$n],JSON_THROW_ON_ERROR)]);
            }
            return response()->json(['id'=>$id,'observacion'=>$n])->header('Cache-Control','private, no-store');
        },3);
    }
}
