<?php
declare(strict_types=1);
namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/** Evidencia externa inmutable. Solo se actualiza el par de campos de revisión. */
final class EvidenciaTraspasoExterno
{
    private const TABLA='inventario_traspasos_documentos_externos';
    private function transaccion():void{
        abort_unless(DB::transactionLevel()>0,500,'Evidencia sin transacción.');
    }
    private function par(object $t):array{
        $p=(new AlcanceTransporteExterno())->par((int)$t->sucursal_origen_id,(int)$t->sucursal_destino_id,(int)$t->bodega_origen_id,(int)$t->bodega_destino_id);
        abort_unless(($t->alcance_traslado??'INTERNO')==='EXTERNO'&&$t->modalidad==='DESPACHO_RECEPCION'&&$t->guia_despacho_id===null&&$p!==null,409,'Alcance externo no acreditado.');
        return $p;
    }
    private function items(object $t):array{
        return DB::table('inventario_traspasos_detalle')->where('traspaso_id',$t->id)->orderBy('producto_id')->lockForUpdate()->get(['producto_id','cantidad_solicitada'])
            ->map(fn($d)=>['producto_id'=>(string)$d->producto_id,'cantidad'=>(string)$d->cantidad_solicitada])->all();
    }
    public function preparar(array $data,array $pair,array $items):array{
        try{return (new DocumentoTraspasoExterno())->preparar($data,$pair,$items);}
        catch(InvalidArgumentException|JsonException){abort(422,'Documentación externa inválida o no coincide con el traspaso.');}
    }
    public function guardar(object $t,object $o,array $doc):void{
        $this->transaccion();$this->par($t);
        abort_unless($o->clase==='TRASPASO'&&(int)$o->sucursal_id===(int)$t->sucursal_origen_id&&(int)$o->creado_por===(int)$t->creado_por,409,'Operación no corresponde al traspaso.');
        $this->acreditarEnlace($t,$o);
        try{
            DB::table(self::TABLA)->insert($doc+['traspaso_id'=>$t->id,'operacion_id'=>$o->id,'creado_por'=>$o->creado_por]);
        }catch(QueryException $e){
            if((string)($e->errorInfo[0]??'')==='23000')abort(409,'La guía o la operación ya tiene un vínculo documental o no es válida.');
            throw $e;
        }
        $this->leer($t,$o);
    }
    private function acreditarEnlace(object $t,object $o):void{
        abort_unless(DB::table('inventario_traspasos_operaciones')->where('traspaso_id',$t->id)->where('operacion_id',$o->id)->where('etapa','DESPACHO')->lockForUpdate()->first(),409,'Enlace documental no acreditado.');
    }
    public function leer(object $t,object $o,bool $actual=true):array{
        $this->transaccion();$pair=$actual?$this->par($t):null;$this->acreditarEnlace($t,$o);
        $r=DB::table(self::TABLA)->where('traspaso_id',$t->id)->lockForUpdate()->first();
        abort_unless($r&&(int)$r->operacion_id===(int)$o->id&&(int)$r->creado_por===(int)$o->creado_por&&(int)$o->sucursal_id===(int)$t->sucursal_origen_id&&$o->clase==='TRASPASO'&&(int)$o->motivo_codigo_snapshot===709,409,'Vínculo documental inválido.');
        if(!$actual){
            // Para consulta histórica y valorización no exigir que siga habilitado el par.
            abort_unless(($t->alcance_traslado??'INTERNO')==='EXTERNO'&&$t->modalidad==='DESPACHO_RECEPCION'&&$t->guia_despacho_id===null,409,'Alcance histórico inválido.');
            try{$pair=json_decode($r->snapshot_documental,true,32,JSON_THROW_ON_ERROR);}
            catch(JsonException){abort(409,'Snapshot inválido.');}
            abort_unless(is_array($pair),409,'Snapshot inválido.');
            foreach(['sucursal_origen'=>'sucursal_origen_id','sucursal_destino'=>'sucursal_destino_id','origen'=>'bodega_origen_id','destino'=>'bodega_destino_id'] as $k=>$v)
                abort_unless((string)($pair[$k]??'')===(string)$t->$v,409,'Identidad histórica alterada.');
        }
        try{$snap=(new DocumentoTraspasoExterno())->verificar($r,$pair,$this->items($t));}
        catch(InvalidArgumentException|JsonException){abort(409,'Integridad documental no acreditada.');}
        return [$r,$snap];
    }
    public function comprobarReintento(object $t,object $o,array $nuevo):void{
        [$r]=$this->leer($t,$o);
        abort_unless(hash_equals((string)$r->contrato_sha256,$nuevo['contrato_sha256']),409,'Token de una documentación diferente.');
    }
    public function revisar(object $t,object $o,int $uid,string $hash):void{
        [$r,$snap]=$this->leer($t,$o);
        abort_unless($r->revisado_por===null&&$r->revisado_en===null&&$uid>0&&(int)$r->creado_por!==$uid&&hash_equals($r->contrato_sha256,$hash),409,'Documento ya revisado, modificado o revisor inválido.');
        abort_unless($o->revision_tributaria==='PENDIENTE'&&(string)$o->referencia_folio===$snap['folio'],409,'Referencia documental alterada.');
        abort_unless(DB::table(self::TABLA)->where('traspaso_id',$t->id)->whereNull('revisado_por')->update(['revisado_por'=>$uid,'revisado_en'=>now()])===1,409,'Revisión concurrente.');
        DB::table('inventario_operaciones')->where('id',$o->id)->update(['revision_tributaria'=>'REVISADA']);
    }
    public function acreditarRevision(object $t,object $o,bool $despacho=false,bool $actual=true):array{
        [$r,$snap]=$this->leer($t,$o,$actual);
        abort_unless($r->revisado_por!==null&&$r->revisado_en!==null&&(int)$r->revisado_por===(int)$o->aprobado_por&&(int)$r->revisado_por!==(int)$r->creado_por&&$o->revision_tributaria==='REVISADA'&&(string)$o->referencia_folio===$snap['folio'],409,'Revisión documental no acreditada.');
        if($despacho){
            try{(new DocumentoTraspasoExterno())->exigirVentanaDespacho($snap,new DateTimeImmutable('now',new DateTimeZone('America/Santiago')));}
            catch(InvalidArgumentException){abort(409,'Despacho fuera de la ventana documentada.');}
        }
        return ['snapshot'=>$snap,'contrato_sha256'=>$r->contrato_sha256,'documento_sha256'=>$r->documento_sha256,'consulta_sha256'=>$r->consulta_sha256,'revisado'=>true];
    }
    /** No devuelve bytes ni datos del transportista a listados. */
    public function resumen(object $t,object $o):array{
        [$r,$snap]=$this->leer($t,$o,false);
        return ['folio'=>$snap['folio'],'fecha_emision'=>$snap['fecha_emision'],'contrato_sha256'=>$r->contrato_sha256,'revisado'=>$r->revisado_por!==null,'snapshot'=>$snap];
    }
}
