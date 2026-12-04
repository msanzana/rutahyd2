<?php
declare(strict_types=1);
namespace App\Services;

use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/** Recepción de compra: sólo se admite rechazo devuelto en el acto de entrega. */
final class DistribucionRecepcionCompra
{
    public const DIFERENCIA_ADMITIDA='Cantidad aceptada distinta del documento por rechazo en entrega.';
    public const RECHAZO='Rechazo devuelto al proveedor en la entrega.';
    public static function habilitado(): bool {return config('recepciones_rechazo.habilitado')===true;}

    public function capturar(string $recibida,array $entrada,?object $prev=null): array
    {
        $r=BigDecimal::of($recibida);
        $raw=$entrada['cantidad_rechazada']??($prev->cantidad_rechazada??'0');
        $q=BigDecimal::of((string)$raw);
        $motivo=trim((string)(array_key_exists('motivo_rechazo',$entrada)?$entrada['motivo_rechazo']:($prev->motivo_rechazo??'')));
        abort_unless(!$r->isNegative()&&!$q->isNegative()&&$q->isLessThanOrEqualTo($r),422,'El rechazo no puede superar la cantidad recibida.');
        if($q->isPositive()){
            abort_unless(self::habilitado(),409,'Rechazos de recepción no habilitados.');
            abort_unless(mb_strlen($motivo)>=3&&mb_strlen($motivo)<=500,422,'Indique el motivo de rechazo.');
            // El cliente confirma explícitamente la no incorporación física en custodia.
            abort_unless(($entrada['rechazo_entregado']??false)===true||($entrada['rechazo_entregado']??false)===1||($entrada['rechazo_entregado']??false)==='1',422,'Confirme la devolución de las unidades rechazadas al entregar.');
        }else{
            abort_if($motivo!==''||!empty($entrada['rechazo_entregado']),422,'No registre motivo o devolución sin unidades rechazadas.');
        }
        $out=['cantidad_aceptada'=>(string)$r->minus($q)->toScale(8),'cantidad_rechazada'=>(string)$q->toScale(8)];
        if(self::habilitado())$out['motivo_rechazo']=$q->isPositive()?$motivo:null;
        return $out;
    }

    /** Lectura de líneas persistidas incluso con la funcionalidad desactivada. */
    public function acreditar(object|array $line): array
    {
        $d=(array)$line;
        $r=BigDecimal::of((string)$d['cantidad_recibida']);
        $a=BigDecimal::of((string)$d['cantidad_aceptada']);
        $q=BigDecimal::of((string)$d['cantidad_rechazada']);
        $motivo=trim((string)($d['motivo_rechazo']??''));
        abort_unless(!$r->isNegative()&&!$a->isNegative()&&!$q->isNegative()&&$a->plus($q)->isEqualTo($r)
            &&($q->isZero()?$motivo==='':mb_strlen($motivo)>=3&&mb_strlen($motivo)<=500),409,'Distribución de recepción inconsistente.');
        return [$r,$a,$q];
    }
    public function acreditarRechazoPersistido(object $d): void
    {
        [$r,$a,$q]=$this->acreditar($d);
        if($q->isZero())return;
        $e=DB::table('recepcion_diferencias')->where('recepcion_id',$d->recepcion_id)
            ->where('recepcion_detalle_id',$d->id)->where('producto_id',$d->producto_id)
            ->where('motivo',self::RECHAZO)->get();
        abort_unless($e->count()===1,409,'Rechazo sin evidencia única.');
        $x=$e->first();
        abort_unless($x->tipo_diferencia==='DOCUMENTAL'
            &&BigDecimal::of((string)$x->cantidad_documentada)->isEqualTo((string)$d->cantidad_documentada)
            &&BigDecimal::of((string)$x->cantidad_contada)->isEqualTo($r)
            &&BigDecimal::of((string)$x->cantidad_diferencia)->isEqualTo($q),409,'Evidencia de rechazo incompatible.');
        $doc=BigDecimal::of((string)$d->cantidad_documentada);
        $delta=$a->minus($doc);
        $diff=DB::table('recepcion_diferencias')->where('recepcion_id',$d->recepcion_id)
            ->where('recepcion_detalle_id',$d->id)->where('producto_id',$d->producto_id)
            ->where('motivo',self::DIFERENCIA_ADMITIDA)->get();
        abort_unless($diff->count()===($delta->isZero()?0:1),409,'Diferencia aceptada no acreditada.');
        if(!$delta->isZero()){
            $x=$diff->first();
            abort_unless($x->tipo_diferencia===($delta->isNegative()?'FALTANTE':'EXCEDENTE')
                &&BigDecimal::of((string)$x->cantidad_documentada)->isEqualTo($doc)
                &&BigDecimal::of((string)$x->cantidad_contada)->isEqualTo($a)
                &&BigDecimal::of((string)$x->cantidad_diferencia)->isEqualTo($delta->abs()),409,'Diferencia aceptada incompatible.');
        }
    }
}
