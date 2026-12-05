<?php
declare(strict_types=1);
namespace App\Services;

/** Control adicional a autorización, contexto y validaciones del motor. */
final class HabilitacionTraspasos
{
    public function pares(int $sid): array {
        if(config('traspasos.escrituras')!==true||$sid<=0)return [];
        $raw=config('traspasos.pares_recinto_verificados',[]);
        if(!is_array($raw))return [];
        $out=[];
        foreach($raw as $pair){
            if(!is_array($pair)||count($pair)!==3||!isset($pair['sucursal'],$pair['origen'],$pair['destino']))continue;
            if(!is_int($pair['sucursal'])||!is_int($pair['origen'])||!is_int($pair['destino']))continue;
            if($pair['sucursal']!==$sid||$pair['origen']<=0||$pair['destino']<=0||$pair['origen']===$pair['destino'])continue;
            if((new AlcanceTransporteExterno())->reservado($pair['origen'],$pair['destino']))continue;
            $out[]=$pair;
        }
        return $out;
    }
    /** Pares direccionales válidos; no lista general de bodegas ajenas. */
    public function intersucursal(int $sid):array{
        $gate=new AlcanceTraspasoIntersucursal();
        if(!$gate->habilitado())return [];
        $out=[];$raw=config('traspasos_intersucursal.pares_recinto_verificados',[]);
        if(!is_array($raw))return [];
        foreach($raw as $p){
            if(!is_array($p))continue;
            foreach(['sucursal_origen','sucursal_destino','origen','destino'] as $k)if(!is_int($p[$k]??null))continue 2;
            if($p['sucursal_origen']!==$sid&&$p['sucursal_destino']!==$sid)continue;
            if($gate->permite($p['sucursal_origen'],$p['sucursal_destino'],$p['origen'],$p['destino']))$out[]=$p;
        }
        return $out;
    }
    public function externos(int $sid):array{return (new AlcanceTransporteExterno())->pares($sid);}
    public function puedeOperar(int $sid):bool{return $this->pares($sid)!==[]||$this->intersucursal($sid)!==[]||$this->externos($sid)!==[];}
    public function puedeCrear(int $sid):bool{
        return $this->pares($sid)!==[]||count(array_filter(array_merge($this->intersucursal($sid),$this->externos($sid)),fn($p)=>$p['sucursal_origen']===$sid))>0;
    }
    public function permiteEtapa(object $t,int $sid,bool $recepcion):bool{
        $origin=(int)$t->sucursal_origen_id;$dest=(int)$t->sucursal_destino_id;
        if($sid!==($recepcion?$dest:$origin)||$t->guia_despacho_id!==null)return false;
        $alcance=$t->alcance_traslado??'INTERNO';
        if($alcance==='EXTERNO')return $t->modalidad==='DESPACHO_RECEPCION'&&(new AlcanceTransporteExterno())->par($origin,$dest,(int)$t->bodega_origen_id,(int)$t->bodega_destino_id)!==null;
        if($alcance!=='INTERNO')return false;
        if($origin===$dest)return $this->permite($sid,(int)$t->bodega_origen_id,(int)$t->bodega_destino_id);
        return $t->modalidad==='DESPACHO_RECEPCION'&&(new AlcanceTraspasoIntersucursal())->permite($origin,$dest,(int)$t->bodega_origen_id,(int)$t->bodega_destino_id);
    }
    public function permite(int $sid,int $from,int $to): bool {
        foreach($this->pares($sid) as $p)if($p['origen']===$from&&$p['destino']===$to)return true;
        return false;
    }
}
