<?php
declare(strict_types=1);
namespace App\Services;

/** Pares externos explícitos. Un par no puede ser interno y externo a la vez. */
final class AlcanceTransporteExterno
{
    private function raw():array{
        $p=config('traspasos_externos.pares_verificados',[]);
        return is_array($p)?$p:[];
    }
    public function reservado(int $from,int $to):bool{
        foreach($this->raw() as $p)if(is_array($p)&&(int)($p['origen']??0)===$from&&(int)($p['destino']??0)===$to)return true;
        return false;
    }
    public function habilitado():bool{
        return config('traspasos.escrituras')===true&&config('traspasos_externos.habilitado')===true;
    }
    public function par(int $origin,int $dest,int $from,int $to):?array{
        if(!$this->habilitado()||min($origin,$dest,$from,$to)<=0||$from===$to)return null;
        if($origin!==$dest&&config('compras_multisucursal.habilitado')!==true)return null;
        // Detectar también configuración ambigua de recintos, aunque su guarda esté cerrada.
        foreach(['traspasos.pares_recinto_verificados','traspasos_intersucursal.pares_recinto_verificados'] as $key){
            foreach((array)config($key,[]) as $p){
                if(is_array($p)&&(int)($p['origen']??0)===$from&&(int)($p['destino']??0)===$to)return null;
            }
        }
        $matches=array_values(array_filter($this->raw(),fn($p)=>is_array($p)&&(int)($p['origen']??0)===$from&&(int)($p['destino']??0)===$to));
        if(count($matches)!==1)return null;
        $p=$matches[0];
        foreach(['sucursal_origen'=>$origin,'sucursal_destino'=>$dest,'origen'=>$from,'destino'=>$to] as $k=>$v)if(($p[$k]??null)!==$v)return null;
        foreach(['rut_emisor','direccion_origen','direccion_destino','comuna_origen','comuna_destino'] as $k)if(!is_string($p[$k]??null)||trim($p[$k])===''||trim($p[$k])!==$p[$k])return null;
        if($p['direccion_origen']===$p['direccion_destino']&&$p['comuna_origen']===$p['comuna_destino'])return null;
        try{DocumentoTraspasoExterno::rut($p['rut_emisor']);}catch(\InvalidArgumentException){return null;}
        return $p;
    }
    public function pares(int $sid):array{
        $out=[];
        foreach($this->raw() as $p){
            if(!is_array($p))continue;
            foreach(['sucursal_origen','sucursal_destino','origen','destino'] as $k)if(!is_int($p[$k]??null))continue 2;
            if($p['sucursal_origen']!==$sid&&$p['sucursal_destino']!==$sid)continue;
            $verified=$this->par($p['sucursal_origen'],$p['sucursal_destino'],$p['origen'],$p['destino']);
            if($verified!==null)$out[]=$verified;
        }
        return $out;
    }
}
