<?php
declare(strict_types=1);
namespace App\Services;

use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;

/** Maestro comercial; nunca escribe inventario, precios, CPP ni documentos. */
final class PresentacionesComercialesProducto
{
    public static function habilitado(): bool
    {
        return config('productos_presentaciones.habilitado')===true;
    }
    public function porProductos(array $ids): Collection
    {
        if(!self::habilitado()||!$ids)return collect();
        return DB::table('presentaciones_productos')->whereIn('producto_id',$ids)
            ->orderBy('id')->get(['id','producto_id','nombre','unidades_por_envase','activo'])
            ->groupBy('producto_id');
    }

    /** El CRUD del producto ya mantiene el bloqueo de la fila padre. */
    public function guardarAdicionales(int $productoId,array $filas): void
    {
        abort_unless(self::habilitado(),409,'Presentaciones comerciales no habilitadas.');
        abort_unless(DB::transactionLevel()>0,500,'Se requiere transacción.');
        $producto=DB::table('productos')->where('id',$productoId)->lockForUpdate()->first();
        abort_unless($producto&&(bool)$producto->activo,422,'Producto no activo.');
        $existentes=DB::table('presentaciones_productos')->where('producto_id',$productoId)
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $principal=$existentes->first();
        abort_unless($principal,409,'Falta presentación principal.');
        $seen=[];
        foreach($filas as $f){
            $id=isset($f['id'])?(int)$f['id']:null;
            $nombre=trim((string)$f['nombre']);
            $factor=(string)$f['factor'];
            abort_unless($nombre!==''&&mb_strlen($nombre)<=150&&preg_match('/^(?:0|[1-9][0-9]{0,11})(?:\\.[0-9]{1,3})?$/D',$factor)
                &&BigDecimal::of($factor)->isPositive(),422,'Nombre o factor comercial inválido.');
            if($id!==null){
                abort_if(isset($seen[$id]),422,'Presentación repetida.');
                $seen[$id]=true;
                $actual=$existentes->get($id);
                abort_unless($actual&&$id!==(int)$principal->id,422,'Presentación ajena o principal.');
                // No reinterpretar códigos, factores o identidades históricos. Nueva presentación para un nuevo factor.
                abort_unless($nombre===$actual->nombre&&BigDecimal::of((string)$actual->unidades_por_envase)->isEqualTo($factor),
                    422,'Nombre y factor registrados son inmutables. Cree una nueva presentación.');
                if(!(bool)$f['activo']){
                    abort_if(DB::table('productos_proveedores_presentaciones')->where('presentacion_id',$id)->where('activo',1)->exists(),
                        409,'Desactive primero las asociaciones activas del proveedor.');
                }
                DB::table('presentaciones_productos')->where('id',$id)->update(['activo'=>(bool)$f['activo'],'actualizado_en'=>now()]);
            }else{
                abort_if(DB::table('presentaciones_productos')->where('producto_id',$productoId)->where('nombre',$nombre)->exists(),
                    409,'Nombre de presentación ya registrado.');
                DB::table('presentaciones_productos')->insert(['producto_id'=>$productoId,'nombre'=>$nombre,
                    'unidades_por_envase'=>$factor,'codigo_barras'=>null,'precio_neto'=>0,'tasa_iva'=>$principal->tasa_iva,
                    'activo'=>(bool)$f['activo']]);
            }
        }
    }

    public function porVinculos(array $ids): Collection
    {
        if(!self::habilitado()||!$ids)return collect();
        return DB::table('productos_proveedores_presentaciones as v')
            ->join('presentaciones_productos as p','p.id','=','v.presentacion_id')
            ->whereIn('v.producto_proveedor_id',$ids)->orderByDesc('v.preferente')->orderBy('v.id')
            ->get(['v.id','v.producto_proveedor_id','v.presentacion_id','v.codigo_comercial','v.activo','v.preferente',
                'p.nombre','p.unidades_por_envase','p.activo as presentacion_activa'])->groupBy('producto_proveedor_id');
    }

    /** Opciones activas del proveedor; sin contrato configurado solo unidad base. */
    public function opcionesCompra(int $proveedorId,array $ids): array
    {
        if(!self::habilitado()||!$ids)return [];
        $out=[];
        $rows=DB::table('productos_proveedores_presentaciones as v')
            ->join('productos_proveedores as pp','pp.id','=','v.producto_proveedor_id')
            ->join('presentaciones_productos as p','p.id','=','v.presentacion_id')
            ->join('productos as prod','prod.id','=','pp.producto_id')
            ->join('proveedores as prov','prov.id','=','pp.proveedor_id')
            ->where('pp.proveedor_id',$proveedorId)->whereIn('pp.producto_id',$ids)
            ->whereColumn('v.producto_id','pp.producto_id')->whereColumn('p.producto_id','pp.producto_id')
            ->where('pp.activo',1)->where('v.activo',1)->where('p.activo',1)
            ->where('prod.activo',1)->where('prov.activo',1)->where('p.unidades_por_envase','>',0)
            ->orderByDesc('v.preferente')->orderBy('p.id')
            ->get(['p.id','p.producto_id','p.nombre','p.unidades_por_envase','v.codigo_comercial','v.preferente']);
        foreach($rows as $p)$out[(int)$p->producto_id][]=[
            'id'=>(string)$p->id,'nombre'=>(string)$p->nombre,'factor'=>(string)$p->unidades_por_envase,
            'codigo_comercial'=>$p->codigo_comercial,'preferente'=>(bool)$p->preferente
        ];
        return $out;
    }

    /** Revalidar una selección nueva. El histórico ya acreditado no se reinterpreta. */
    public function acreditarSeleccionCompra(int $proveedorId,int $productoId,int $presentacionId): void
    {
        if(!self::habilitado())return;
        $q=DB::table('productos_proveedores')->where('proveedor_id',$proveedorId)
            ->where('producto_id',$productoId)->where('activo',1);
        if(DB::transactionLevel()>0)$q->lockForUpdate();
        $v=$q->first();
        abort_unless($v,422,'El producto no pertenece al proveedor activo.');
        $query=DB::table('productos_proveedores_presentaciones')->where('producto_proveedor_id',$v->id)
            ->where('producto_id',$productoId)->where('presentacion_id',$presentacionId)->where('activo',1);
        if(DB::transactionLevel()>0)$query->lockForUpdate();
        abort_unless($query->first(),422,'Presentación no asociada al proveedor.');
    }

    /** Reemplaza selección activa de un contrato, sin borrar sus vínculos históricos. */
    public function sincronizarVinculo(int $id,array $filas): void
    {
        abort_unless(self::habilitado(),409,'Presentaciones comerciales no habilitadas.');
        abort_unless(DB::transactionLevel()>0,500,'Se requiere transacción.');
        $v=DB::table('productos_proveedores')->where('id',$id)->lockForUpdate()->first();
        abort_unless($v&&(bool)$v->activo,422,'Relación comercial no activa.');
        $p=DB::table('productos')->where('id',$v->producto_id)->lockForUpdate()->first();
        abort_unless($p&&(bool)$p->activo&&DB::table('proveedores')->where('id',$v->proveedor_id)->where('activo',1)->exists(),
            422,'Producto o proveedor no activo.');
        $ids=[];$preferentes=0;
        foreach($filas as $f){
            $pid=(int)$f['presentacion_id'];
            abort_if(isset($ids[$pid]),422,'Presentación repetida.');
            $ids[$pid]=true;
            $preferentes+=(int)(bool)$f['preferente'];
        }
        abort_if($preferentes>1,422,'Solo una presentación preferente.');
        $catalogo=DB::table('presentaciones_productos')->where('producto_id',$v->producto_id)
            ->whereIn('id',array_keys($ids))->where('activo',1)->orderBy('id')->lockForUpdate()->get();
        abort_unless($catalogo->count()===count($ids),422,'Presentación ajena o inactiva.');
        // Primero liberar el índice de preferencia; todo queda dentro de una sola transacción.
        DB::table('productos_proveedores_presentaciones')->where('producto_proveedor_id',$id)
            ->update(['activo'=>0,'preferente'=>0,'actualizado_en'=>now()]);
        foreach($filas as $f){
            $codigo=trim((string)($f['codigo_comercial']??''));
            DB::table('productos_proveedores_presentaciones')->updateOrInsert(
                ['producto_proveedor_id'=>$id,'presentacion_id'=>(int)$f['presentacion_id']],
                ['producto_id'=>(int)$v->producto_id,'codigo_comercial'=>$codigo===''?null:$codigo,
                    'activo'=>1,'preferente'=>(bool)$f['preferente'],'actualizado_en'=>now()]
            );
        }
    }
}
