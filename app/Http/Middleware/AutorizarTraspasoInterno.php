<?php
declare(strict_types=1);
namespace App\Http\Middleware;

use App\Services\ContextoCompras;
use App\Services\HabilitacionTraspasos;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class AutorizarTraspasoInterno
{
    public function handle(Request $r,Closure $next): Response {
        $sid=(int)app(ContextoCompras::class)->resolver($r)->id;
        $gate=new HabilitacionTraspasos();
        abort_unless($gate->puedeOperar($sid),409,'Las operaciones de traspaso aún no están habilitadas para esta sucursal.');
        if($r->route('id')!==null){
            $action=$r->route()->getActionMethod();
            $receipt=in_array($action,['crearRecepcion','aprobarRecepcion','anularRecepcion','confirmarRecepcion'],true);
            $t=DB::table('inventario_traspasos')->where('id',(int)$r->route('id'))
                ->where($receipt?'sucursal_destino_id':'sucursal_origen_id',$sid)->first();
            abort_unless($t,404);
            abort_unless($gate->permiteEtapa($t,$sid,$receipt),409,'Bodegas o alcance no verificados para esta etapa.');
        }else{
            $v=$r->validate(['bodega_origen_id'=>'required|integer|min:1','bodega_destino_id'=>'required|integer|min:1|different:bodega_origen_id']);
            $from=(int)$v['bodega_origen_id'];$to=(int)$v['bodega_destino_id'];
            $alcance=$r->input('alcance_traslado','INTERNO');
            abort_unless(in_array($alcance,['INTERNO','EXTERNO'],true),422,'Alcance inválido.');
            if($alcance==='EXTERNO'){
                $allowed=false;
                foreach($gate->externos($sid) as $p)if($p['sucursal_origen']===$sid&&$p['origen']===$from&&$p['destino']===$to&&$r->input('modalidad')==='DESPACHO_RECEPCION')$allowed=true;
                abort_unless($allowed,409,'Par externo no acreditado.');
                return $next($r);
            }
            $allowed=$gate->permite($sid,$from,$to);
            if(!$allowed&&$r->input('modalidad')==='DESPACHO_RECEPCION'){
                foreach($gate->intersucursal($sid) as $p)if($p['sucursal_origen']===$sid&&$p['origen']===$from&&$p['destino']===$to)$allowed=true;
            }
            abort_unless($allowed,409,'Bodegas no verificadas para movimiento interno sin guía.');
        }
        return $next($r);
    }
}
