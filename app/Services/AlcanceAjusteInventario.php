<?php
declare(strict_types=1);
namespace App\Services;
use Illuminate\Support\Facades\DB;

/** Consultas de ajustes: nunca entregar detalles ni adjuntos de una operación con atribución dudosa. */
final class AlcanceAjusteInventario
{
    public static function limitar($q,int $sid){
        return $q->whereExists(fn($x)=>$x->selectRaw('1')->from('inventario_operaciones_detalle as ad')->whereColumn('ad.operacion_id','o.id'))
          ->whereNotExists(fn($x)=>$x->selectRaw('1')->from('inventario_operaciones_detalle as ad')->whereColumn('ad.operacion_id','o.id')
            ->where(fn($bad)=>$bad
              ->whereNotExists(fn($m)=>$m->selectRaw('1')->from('inventario_bodegas_sucursales as bs')->whereColumn('bs.bodega_id','ad.bodega_id')->where('bs.sucursal_id',$sid))
              ->orWhereExists(fn($m)=>$m->selectRaw('1')->from('inventario_bodegas_sucursales as bs')->whereColumn('bs.bodega_id','ad.bodega_id')->where(fn($s)=>$s->whereNull('bs.sucursal_id')->orWhere('bs.sucursal_id','<>',$sid)))));
    }
    public static function bodega(int $bid,int $sid,bool $lock=false,int $status=404):void{
        $q=DB::table('inventario_bodegas_sucursales')->where('bodega_id',$bid);
        if($lock)$q->lockForUpdate();
        $rows=$q->get(['sucursal_id']);
        abort_unless($rows->count()===1&&(int)$rows[0]->sucursal_id===$sid,$status,'Bodega no disponible en la sucursal.');
    }
    public static function acreditar(int $id,int $sid):void{
        abort_unless(DB::transactionLevel()>0,500,'Consulta sin transacción.');
        $lines=DB::table('inventario_operaciones_detalle')->where('operacion_id',$id)->orderBy('bodega_id')->lockForUpdate()->get(['bodega_id']);
        abort_unless($lines->isNotEmpty(),404,'Operación no disponible.');
        foreach($lines->pluck('bodega_id')->unique()->values() as $bid)self::bodega((int)$bid,$sid,true);
    }
}
