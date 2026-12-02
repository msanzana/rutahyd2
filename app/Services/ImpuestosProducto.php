<?php
declare(strict_types=1);
namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;

/** Clasificación tributaria únicamente. No liquida ni capitaliza impuestos. */
final class ImpuestosProducto
{
    public static function habilitado(): bool
    {
        return config('productos_impuestos.habilitado')===true;
    }

    public function catalogo(): array
    {
        if(!self::habilitado())return [];
        return DB::table('impuestos')->where('activo',1)->orderBy('familia')->orderBy('codigo_sii')
            ->get(['id','codigo_sii','codigo_sii_retencion_total','nombre','familia','calculo','valor_referencia',
                'unidad_referencia','asignable_producto','grupo_excluyente','observacion'])->all();
    }

    public function porProductos(array $ids): Collection
    {
        if(!self::habilitado()||!$ids)return collect();
        return DB::table('productos_impuestos as p')->join('impuestos as i','i.id','=','p.impuesto_id')
            ->whereIn('p.producto_id',$ids)->where('p.activo',1)
            ->orderBy('i.familia')->orderBy('i.codigo_sii')
            ->get(['p.producto_id','i.id','i.codigo_sii','i.nombre','i.familia','i.calculo',
                'i.valor_referencia','i.unidad_referencia','i.activo','i.observacion'])->groupBy('producto_id');
    }

    /** Invocar dentro de la transacción del CRUD y con producto bloqueado. */
    public function sincronizar(int $productoId,array $ids): void
    {
        abort_unless(self::habilitado(),409,'Configuración tributaria adicional no disponible.');
        abort_unless(DB::transactionLevel()>0,500,'Operación tributaria fuera de transacción.');
        $ids=array_map('intval',$ids);
        abort_unless(count($ids)===count(array_unique($ids)),422,'Impuestos repetidos.');
        $actual=DB::table('productos_impuestos')->where('producto_id',$productoId)
            ->where('activo',1)->pluck('impuesto_id')->map(fn($x)=>(int)$x)->all();
        $catalogo=DB::table('impuestos')->whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get();
        abort_unless($catalogo->count()===count($ids),422,'Impuesto no registrado.');
        $grupos=[];
        foreach($catalogo as $impuesto){
            abort_unless(((bool)$impuesto->activo&&(bool)$impuesto->asignable_producto)
                ||in_array((int)$impuesto->id,$actual,true),422,'Impuesto no asignable.');
            if($impuesto->grupo_excluyente!==null){
                abort_if(isset($grupos[$impuesto->grupo_excluyente]),422,'Impuestos incompatibles entre sí.');
                $grupos[$impuesto->grupo_excluyente]=true;
            }
        }
        $retirar=array_diff($actual,$ids);
        if($retirar)DB::table('productos_impuestos')->where('producto_id',$productoId)
            ->whereIn('impuesto_id',$retirar)->update(['activo'=>0,'actualizado_en'=>now()]);
        foreach(array_diff($ids,$actual) as $id){
            DB::table('productos_impuestos')->updateOrInsert(
                ['producto_id'=>$productoId,'impuesto_id'=>$id],
                ['activo'=>1,'actualizado_en'=>now()]
            );
        }
    }
}
