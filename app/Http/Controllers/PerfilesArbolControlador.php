<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Rol;
use App\Services\PermisosCatalogos;
use App\Services\PermisosSubmodulos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Editor de perfiles. No modifica las guardas ni la semántica de autorización existente. */
final class PerfilesArbolControlador extends Controller
{
    private function admin(Request $r): void
    {
        abort_unless($r->user()?->activo && $r->user()?->rol?->codigo === 'administrador', 403);
    }

    // Solo códigos operativos acreditados. Los demás se muestran como reservados,
    // se conservan en ediciones y nunca se conceden a un perfil nuevo.
    private function catalogo(): array
    {
        $permitidos = array_merge(PermisosCatalogos::codigos(), [
            'productos.gestionar','compras.gestionar','clientes.gestionar',
            'ventas.ver','ventas.gestionar','inventario.gestionar',
            'administracion.documentos.ver','administracion.documentos.gestionar',
            'inventario.catalogos.ver','inventario.catalogos.gestionar',
            'inventario.sucursales.gestionar','sucursales.accesos.gestionar',
            'inventario.operaciones.ver','inventario.operaciones.gestionar',
            'inventario.operaciones.aprobar','inventario.operaciones.confirmar',
            'inventario.operaciones.anular','inventario.operaciones.revisar_tributaria',
        ]);
        $rows = DB::table('permisos')->orderBy('codigo')->get(['id','codigo']);
        return $rows->map(fn($p)=>['codigo'=>$p->codigo,
            'editable'=>in_array($p->codigo,$permitidos,true)])->all();
    }

    private function estado(object $rol): array
    {
        $permisos = DB::table('roles_permisos')
            ->join('permisos','roles_permisos.permiso_id','=','permisos.id')
            ->where('roles_permisos.rol_id',$rol->id)->orderBy('permisos.codigo')
            ->pluck('permisos.codigo')->all();
        $filas = DB::table('roles_submodulos')->where('rol_id',$rol->id)
            ->get(['submodulo','ver','gestionar'])->keyBy('submodulo');
        $sub = [];
        foreach (PermisosSubmodulos::SUBMODULOS as $k=>$titulo) {
            $f=$filas[$k]??null;
            $sub[$k]=$f===null?null:['ver'=>(bool)$f->ver,'gestionar'=>(bool)$f->gestionar];
        }
        $d=['id'=>(int)$rol->id,'codigo'=>$rol->codigo,'nombre'=>$rol->nombre,
            'descripcion'=>$rol->descripcion,'editable'=>$rol->codigo!=='administrador',
            'permisos'=>$permisos,'submodulos'=>$sub];
        $d['revision']=hash('sha256',json_encode($d,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        return $d;
    }

    public function listar(Request $r)
    {
        $this->admin($r);
        return response()->json([
            'roles'=>Rol::query()->orderBy('nombre')->orderBy('id')->get()->map(fn($rol)=>$this->estado($rol)),
            'permisos'=>$this->catalogo(),
            'submodulos'=>PermisosSubmodulos::SUBMODULOS,
            'bases'=>PermisosSubmodulos::BASE,
        ])->header('Cache-Control','no-store');
    }

    public function crear(Request $r) { return $this->guardar($r,null); }
    public function actualizar(Request $r,int $id) { return $this->guardar($r,$id); }

    private function guardar(Request $r,?int $id)
    {
        $this->admin($r);
        $reglas=[
            'nombre'=>['required','string','min:2','max:80'],
            'descripcion'=>['nullable','string','max:240'],
            'revision'=>$id===null?['prohibited']:['required','regex:/\A[a-f0-9]{64}\z/'],
            'permisos'=>['present','array','max:250'],
            'permisos.*'=>['required','string','max:150','distinct'],
            'submodulos'=>['required','array','size:'.count(PermisosSubmodulos::SUBMODULOS)],
        ];
        foreach(PermisosSubmodulos::SUBMODULOS as $k=>$titulo) {
            $reglas['submodulos.'.$k]=['present','nullable','array:ver,gestionar','size:2'];
            $reglas['submodulos.'.$k.'.ver']=['required_with:submodulos.'.$k,'boolean'];
            $reglas['submodulos.'.$k.'.gestionar']=['required_with:submodulos.'.$k,'boolean'];
        }
        $d=Validator::make($r->all(),$reglas)->validate();
        $nombre=trim($d['nombre']); abort_if(mb_strlen($nombre)<2,422,'Nombre inválido');
        abort_if(array_diff(array_keys($d['submodulos']),array_keys(PermisosSubmodulos::SUBMODULOS))!==[],422);
        foreach($d['submodulos'] as $k=>$s){
            abort_if($s!==null && (bool)$s['gestionar'] && !(bool)$s['ver'],422,'Gestionar requiere Ver: '.$k);
        }
        $resultado=DB::transaction(function() use($id,$d,$nombre) {
            $rol=$id===null?null:Rol::query()->lockForUpdate()->findOrFail($id);
            $actual=$rol?$this->estado($rol):null;
            abort_if($rol && $rol->codigo==='administrador',403,'Perfil administrador reservado');
            abort_if($actual && !hash_equals($actual['revision'],$d['revision']),409,'El perfil cambió. Actualiza el listado.');
            $catalogo=$this->catalogo();
            $editables=array_column(array_filter($catalogo,fn($p)=>$p['editable']),'codigo');
            abort_if(array_diff($d['permisos'],$editables)!==[],422,'Permiso no disponible para edición');
            $nuevo=array_values(array_unique($d['permisos']));
            // Los catálogos requieren Ver para una nueva concesión de Gestionar.
            // No normalizar ni alterar pares históricos que ya existían sin Ver.
            foreach(array_keys(PermisosCatalogos::MODULOS) as $k) {
                $g=PermisosCatalogos::codigo($k,'gestionar');
                $v=PermisosCatalogos::codigo($k,'ver');
                abort_if(in_array($g,$nuevo,true)&&!in_array($v,$nuevo,true)
                    && !($actual && in_array($g,$actual['permisos'],true)&&!in_array($v,$actual['permisos'],true)),
                    422,'Gestionar requiere Ver: '.$k);
            }
            if(!$rol) $rol=new Rol(['codigo'=>'perfil_'.bin2hex(random_bytes(6))]);
            $rol->nombre=$nombre;
            $rol->descripcion=$d['descripcion']??null;
            $rol->save();
            $ids=DB::table('permisos')->whereIn('codigo',$editables)->pluck('id','codigo')->all();
            abort_unless(count($ids)===count($editables),409,'Cambió el catálogo de permisos');
            // Solo diferencias. No tocar permisos reservados ni asignaciones de usuarios.
            $anteriores=array_intersect($actual['permisos']??[],$editables);
            $quitar=array_diff($anteriores,$nuevo);
            $agregar=array_diff($nuevo,$anteriores);
            if($quitar) DB::table('roles_permisos')->where('rol_id',$rol->id)
                ->whereIn('permiso_id',array_map(fn($p)=>$ids[$p],$quitar))->delete();
            if($agregar) DB::table('roles_permisos')->insert(array_values(array_map(
                fn($p)=>['rol_id'=>$rol->id,'permiso_id'=>$ids[$p]],$agregar)));
            foreach($d['submodulos'] as $k=>$s){
                $prev=$actual['submodulos'][$k]??null;
                $next=$s===null?null:['ver'=>(bool)$s['ver'],'gestionar'=>(bool)$s['gestionar']];
                if($prev===$next)continue;
                if($next===null){
                    DB::table('roles_submodulos')->where('rol_id',$rol->id)->where('submodulo',$k)->delete();
                }else{
                    DB::table('roles_submodulos')->upsert([['rol_id'=>$rol->id,'submodulo'=>$k,
                        'ver'=>(int)$next['ver'],'gestionar'=>(int)$next['gestionar'],'actualizado_en'=>now()]],
                        ['rol_id','submodulo'],['ver','gestionar','actualizado_en']);
                }
            }
            return $this->estado($rol->fresh());
        });
        return response()->json(['rol'=>$resultado],$id===null?201:200)->header('Cache-Control','no-store');
    }
}
