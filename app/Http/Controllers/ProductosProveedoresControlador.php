<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use App\Services\PresentacionesComercialesProducto;

/** Contratos de abastecimiento por producto y proveedor; nunca altera inventario. */
final class ProductosProveedoresControlador extends Controller
{
    /**
     * Directorio de proveedores con cardinalidad real del mix (producto distinto),
     * sin crear recepciones ni materializar contadores sujetos a desincronización.
     */
    public function mix(Request $request)
    {
        $input=$request->validate([
            'page'=>['sometimes','integer','min:1','max:10000'],
            'por_pagina'=>['sometimes','integer','min:1','max:25'],
            'buscar'=>['sometimes','nullable','string','max:120'],
        ]);
        $counts=DB::table('productos_proveedores')
            ->where('activo',1)
            ->select('proveedor_id')
            ->selectRaw('COUNT(DISTINCT producto_id) AS cantidad_productos_mix')
            ->groupBy('proveedor_id');
        $query=DB::table('proveedores as prov')
            ->leftJoinSub($counts,'mix',fn($join)=>
                $join->on('mix.proveedor_id','=','prov.id'))
            ->leftJoin('ciudades as ci','ci.id','=','prov.ciudad_id')
            ->leftJoin('comunas as co','co.id','=','ci.comuna_id')
            ->leftJoin('provincias as pr','pr.id','=','co.provincia_id')
            ->leftJoin('regiones as re','re.id','=','pr.region_id')
            ->leftJoin('paises as pa','pa.id','=','re.pais_id')
            ->select('prov.*','ci.nombre as ciudad','co.nombre as comuna_nombre',
                'pr.nombre as provincia','re.nombre as region','pa.nombre as pais')
            ->selectRaw('COALESCE(mix.cantidad_productos_mix,0) AS cantidad_productos_mix');
        if(!empty($input['buscar'])){
            $like='%'.trim($input['buscar']).'%';
            $query->where(fn($q)=>$q->where('prov.nombre','like',$like)
                ->orWhere('prov.razon_social','like',$like)
                ->orWhere('prov.rut','like',$like)
                ->orWhere('prov.correo_electronico','like',$like));
        }
        return response()->json($query->orderBy('prov.nombre')->orderBy('prov.id')
            ->paginate((int)($input['por_pagina']??25)))
            ->header('Cache-Control','no-store');
    }

    private function base()
    {
        return DB::table('productos_proveedores as pp')
            ->join('productos as p','p.id','=','pp.producto_id')
            ->join('proveedores as prov','prov.id','=','pp.proveedor_id')
            ->select('pp.id','pp.producto_id','pp.proveedor_id',
                'p.sku as codigo_producto','p.nombre as producto',
                'prov.nombre as proveedor','pp.codigo_proveedor_producto',
                'pp.costo_proveedor','pp.ultima_recepcion_id',
                'pp.fecha_ultima_recepcion','pp.activo',
                'pp.creado_en','pp.actualizado_en');
    }

    public function listar(Request $request)
    {
        $data=$request->validate([
            'proveedor_id'=>['sometimes','nullable','integer','min:1'],
            'producto_id'=>['sometimes','nullable','integer','min:1'],
            'buscar'=>['sometimes','nullable','string','max:120'],
            'por_pagina'=>['sometimes','integer','min:1','max:100'],
            'incluye_inactivos'=>['sometimes','boolean']
        ]);
        $query=$this->base();
        if (!empty($data['proveedor_id'])) $query->where('pp.proveedor_id',$data['proveedor_id']);
        if (!empty($data['producto_id'])) $query->where('pp.producto_id',$data['producto_id']);
        if (!(bool)($data['incluye_inactivos']??false)) $query->where('pp.activo',1);
        if (!empty($data['buscar'])) {
            $like='%'.trim($data['buscar']).'%';
            $query->where(function($q)use($like){
                $q->where('p.sku','like',$like)->orWhere('p.nombre','like',$like)
                    ->orWhere('prov.nombre','like',$like)
                    ->orWhere('pp.codigo_proveedor_producto','like',$like);
            });
        }
        $page=$query->orderBy('pp.id','desc')->paginate((int)($data['por_pagina']??25));
        $service=new PresentacionesComercialesProducto();
        if($service::habilitado()){
            $items=$service->porVinculos($page->getCollection()->pluck('id')->all());
            $page->getCollection()->transform(function($row)use($items){$row->presentacionesCompra=$items->get($row->id,collect())->values()->all();return $row;});
        }
        $result=$page->toArray();$result['presentacionesConfigurables']=$service::habilitado();
        return response()->json($result)->header('Cache-Control','no-store');
    }

    public function ver(int $id)
    {
        $row=$this->base()->where('pp.id',$id)->first();
        abort_unless($row,404,'Relación no encontrada');
        return response()->json($this->completarPresentaciones($row))->header('Cache-Control','no-store');
    }

    private function completarPresentaciones(object $row): object
    {
        $service=new PresentacionesComercialesProducto();
        $row->presentacionesConfigurables=$service::habilitado();
        if($service::habilitado()){
            $row->presentacionesCompra=$service->porVinculos([(int)$row->id])->get($row->id,collect())->values()->all();
            $row->catalogoPresentaciones=$service->porProductos([(int)$row->producto_id])->get($row->producto_id,collect())->values()->all();
        }
        return $row;
    }

    private function validar(Request $request, bool $new): array
    {
        $data=Validator::make($request->all(),[
            'producto_id'=>[$new?'required':'sometimes','integer','min:1'],
            'proveedor_id'=>[$new?'required':'sometimes','integer','min:1'],
            'codigo_proveedor_producto'=>['sometimes','nullable','string','max:80'],
            'costo_proveedor'=>['sometimes','nullable','numeric','min:0','max:99999999999'],
            'activo'=>['sometimes','boolean'],
            'presentacionesCompra'=>['sometimes','array','max:50'],
            'presentacionesCompra.*'=>['required','array:presentacion_id,codigo_comercial,preferente'],
            'presentacionesCompra.*.presentacion_id'=>['required','integer','min:1','distinct'],
            'presentacionesCompra.*.codigo_comercial'=>['sometimes','nullable','string','max:80'],
            'presentacionesCompra.*.preferente'=>['required','boolean'],
        ])->validate();
        abort_if(array_diff(array_keys($request->all()),array_keys(
            ['producto_id'=>1,'proveedor_id'=>1,'codigo_proveedor_producto'=>1,
             'costo_proveedor'=>1,'activo'=>1,'presentacionesCompra'=>1]))!==[],
            422,'Los campos de última recepción son de solo lectura');
        abort_if(!$new && $data===[],422,'No existen cambios');
        if (isset($data['codigo_proveedor_producto'])) {
            $code=trim($data['codigo_proveedor_producto']);
            $data['codigo_proveedor_producto']=$code!==''?$code:null;
        }
        return $data;
    }

    private function save(Request $request, ?int $id)
    {
        $new=$id===null;
        $data=$this->validar($request,$new);
        try {
            return DB::transaction(function()use($new,$id,$data){
                $presentaciones=$data['presentacionesCompra']??null;
                unset($data['presentacionesCompra']);
                if($presentaciones!==null)abort_unless(PresentacionesComercialesProducto::habilitado(),409,'Presentaciones comerciales no habilitadas.');
                if (!$new) {
                    $record=DB::table('productos_proveedores')->where('id',$id)
                        ->lockForUpdate()->first();
                    abort_unless($record,404,'Relación no encontrada');
                    // Reasignar proveedor o producto de un contrato altera el historial.
                    abort_if(isset($data['producto_id']) && (int)$data['producto_id']!==(int)$record->producto_id,
                        422,'El producto no puede cambiarse en esta relación');
                    abort_if(isset($data['proveedor_id']) && (int)$data['proveedor_id']!==(int)$record->proveedor_id,
                        422,'El proveedor no puede cambiarse en esta relación');
                    unset($data['producto_id'],$data['proveedor_id']);
                }
                if ($new){
                    abort_unless(DB::table('productos')->where('id',$data['producto_id'])
                        ->where('activo',1)->exists(),422,'Producto no disponible');
                    abort_unless(DB::table('proveedores')->where('id',$data['proveedor_id'])
                        ->where('activo',1)->exists(),422,'Proveedor no disponible');
                    $data['activo']=$data['activo']??1;
                    $id=(int)DB::table('productos_proveedores')->insertGetId($data);
                }elseif($data) DB::table('productos_proveedores')->where('id',$id)->update($data);
                if($presentaciones!==null)(new PresentacionesComercialesProducto())->sincronizarVinculo($id,$presentaciones);
                return $this->completarPresentaciones($this->base()->where('pp.id',$id)->first());
            });
        }catch(QueryException $e){
            if((string)$e->getCode()==='23000')abort(409,
                'Ya existe la relación proveedor-producto o su código de compra');
            throw $e;
        }
    }

    public function crear(Request $request)
    {
        return response()->json($this->save($request,null),201)
            ->header('Cache-Control','no-store');
    }
    /**
     * Guarda una selección múltiple del buscador en una sola transacción:
     * o se crean TODOS los vínculos o no se modifica ninguno.
     * No crea recepciones, códigos de barras ni movimientos de stock.
     */
    public function crearLote(Request $request)
    {
        $data=Validator::make($request->all(),[
            'proveedor_id'=>['required','integer','min:1'],
            'productos'=>['required','array','min:1','max:50'],
            'productos.*'=>['required','array'],
            'productos.*.producto_id'=>['required','integer','min:1','distinct'],
            'productos.*.codigo_proveedor_producto'=>['sometimes','nullable','string','max:80'],
            'productos.*.costo_proveedor'=>['sometimes','nullable','numeric','min:0','max:99999999999'],
        ])->validate();
        abort_if(array_diff(array_keys($request->all()),['proveedor_id','productos'])!==[],
            422,'Hay campos no permitidos en la selección');
        $allowed=['producto_id','codigo_proveedor_producto','costo_proveedor'];
        $ids=[];$codes=[];
        foreach($data['productos'] as &$item){
            abort_if(array_diff(array_keys($item),$allowed)!==[],
                422,'Hay campos no permitidos en un producto');
            $id=(int)$item['producto_id'];
            abort_if(in_array($id,$ids,true),422,'No se puede repetir el mismo producto');
            $ids[]=$id;
            $code=trim((string)($item['codigo_proveedor_producto']??''));
            $item['codigo_proveedor_producto']=$code!==''?$code:null;
            if($code!==''){
                $comparison=mb_strtolower($code,'UTF-8');
                abort_if(in_array($comparison,$codes,true),422,
                    'El código del proveedor debe ser distinto para cada producto');
                $codes[]=$comparison;
            }
        }
        unset($item);
        try{
            $result=DB::transaction(function()use($data,$ids){
                $supplier=DB::table('proveedores')
                    ->where('id',$data['proveedor_id'])->lockForUpdate()->first();
                abort_unless($supplier && (bool)$supplier->activo,422,
                    'El proveedor no está disponible');
                $valid=DB::table('productos')->whereIn('id',$ids)
                    ->where('activo',1)->count();
                abort_unless($valid===count($ids),422,
                    'Uno o más productos no están disponibles');
                $already=DB::table('productos_proveedores')
                    ->where('proveedor_id',$data['proveedor_id'])
                    ->whereIn('producto_id',$ids)->pluck('producto_id')->all();
                abort_if(!empty($already),409,
                    'Uno o más productos ya pertenecen al mix del proveedor. Actualiza la lista y revisa los repetidos');
                $created=[];
                foreach($data['productos'] as $item){
                    $relation=[
                        'proveedor_id'=>(int)$data['proveedor_id'],
                        'producto_id'=>(int)$item['producto_id'],
                        'codigo_proveedor_producto'=>$item['codigo_proveedor_producto'],
                        'costo_proveedor'=>$item['costo_proveedor']??null,
                        'activo'=>1,
                    ];
                    $created[]=(int)DB::table('productos_proveedores')->insertGetId($relation);
                }
                return $created;
            },3);
            return response()->json(['cantidad'=>count($result),'ids'=>$result,
                'mensaje'=>'Productos asociados correctamente al proveedor'],201)
                ->header('Cache-Control','no-store');
        }catch(QueryException $e){
            if((string)$e->getCode()==='23000')
                abort(409,'La selección contiene un producto o código ya asociado al proveedor');
            throw $e;
        }
    }

    public function actualizar(Request $request,int $id)
    {
        return response()->json($this->save($request,$id))
            ->header('Cache-Control','no-store');
    }
    public function desactivar(int $id)
    {
        $found=DB::table('productos_proveedores')->where('id',$id)->first();
        abort_unless($found,404,'Relación no encontrada');
        DB::table('productos_proveedores')->where('id',$id)->update(['activo'=>0]);
        return response()->json(['id'=>$id,'activo'=>false,'eliminacion'=>'logica']);
    }
}
