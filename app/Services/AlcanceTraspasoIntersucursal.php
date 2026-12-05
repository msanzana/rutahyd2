<?php
declare(strict_types=1);
namespace App\Services;
use Illuminate\Support\Facades\DB;

/** Alcance explícito de traspaso interno entre dos sucursales, mismo recinto.
 * Nunca acredita por sí solo un traslado externo o emisión de DTE.
 */
final class AlcanceTraspasoIntersucursal
{
    public function habilitado():bool{
        return config('compras_multisucursal.habilitado')===true&&config('traspasos.escrituras')===true
            &&config('traspasos_intersucursal.habilitado')===true;
    }
    public function permite(int $origin,int $dest,int $from,int $to):bool{
        if(!$this->habilitado()||min($origin,$dest,$from,$to)<=0||$origin===$dest||$from===$to||(new AlcanceTransporteExterno())->reservado($from,$to))return false;
        foreach(config('traspasos_intersucursal.pares_recinto_verificados',[]) as $p){
            if(is_array($p)&&count($p)===4&&($p['sucursal_origen']??null)===$origin&&($p['sucursal_destino']??null)===$dest&&($p['origen']??null)===$from&&($p['destino']??null)===$to)return true;
        }
        return false;
    }
    /** Verificar atribución única y actividad actual, incluso al reintentar. */
    public function sucursalBodega(int $bid):int{
        $q=DB::table('inventario_bodegas_sucursales as bs')->join('bodegas as b','b.id','=','bs.bodega_id')
            ->join('sucursales as s','s.id','=','bs.sucursal_id')->where('bs.bodega_id',$bid);
        // En una transacción operacional no usar el snapshot anterior al bloqueo de contexto.
        if(DB::transactionLevel()>0)$q->lockForUpdate();
        $rows=$q->get(['bs.sucursal_id','b.activo as bodega_activa','s.activo as sucursal_activa']);
        abort_unless($rows->count()===1&&(int)$rows[0]->bodega_activa===1&&(int)$rows[0]->sucursal_activa===1,404,'Bodega no autorizada.');
        return (int)$rows[0]->sucursal_id;
    }
    public function acreditar(int $sid,int $from,int $to,string $modalidad,string $etapa,string $alcance='INTERNO'):array{
        $ids=[$from,$to];sort($ids,SORT_NUMERIC);$mapping=[];
        foreach(array_unique($ids) as $bid)$mapping[$bid]=$this->sucursalBodega($bid);
        $origin=$mapping[$from];$dest=$mapping[$to];
        abort_unless($sid===($etapa==='RECEPCION'?$dest:$origin),404,'Traspaso no disponible.');
        $externo=new AlcanceTransporteExterno();
        abort_unless(in_array($alcance,['INTERNO','EXTERNO'],true),422,'Alcance inválido.');
        if($alcance==='EXTERNO'){
            abort_unless($modalidad==='DESPACHO_RECEPCION'&&$externo->par($origin,$dest,$from,$to)!==null,409,'Par externo no acreditado.');
            return [$origin,$dest];
        }
        abort_if($externo->reservado($from,$to),409,'El par requiere documentación externa.');
        if($origin!==$dest){
            abort_unless($this->permite($origin,$dest,$from,$to),404,'Bodega no autorizada.');
            abort_unless($modalidad==='DESPACHO_RECEPCION',409,'Traspaso intersucursal requiere despacho y recepción separados.');
        }
        return [$origin,$dest];
    }
}
