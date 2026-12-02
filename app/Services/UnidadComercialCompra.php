<?php
declare(strict_types=1);
namespace App\Services;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\RoundingNecessaryException;

/**
 * Unidad comercial distinta de unidad base. Sin consultas ni escrituras.
 * Los escritores actuales aceptan cantidad base (3 decimales) y costo base
 * (4 decimales). No redondear ni cambiar el valor documental para encajar.
 */
final class UnidadComercialCompra
{
    private function exacto(mixed $v,int $enteros,int $decimales): BigDecimal
    {
        abort_unless(is_string($v)||is_int($v),422,'Utilice un decimal exacto.');
        $pattern='/^(?:0|[1-9][0-9]{0,'.($enteros-1).'})(?:\.[0-9]{1,'.$decimales.'})?$/D';
        abort_unless(preg_match($pattern,(string)$v)===1,422,'Cantidad o costo fuera de formato.');
        return BigDecimal::of($v);
    }

    public function normalizar(mixed $factor,mixed $documentada,mixed $recibida,mixed $costoComercial,bool $confirmarCero=false): array
    {
        $f=$this->exacto($factor,12,3);
        $qd=$this->exacto($documentada,6,3);
        $qr=$this->exacto($recibida,6,3);
        $c=$this->exacto($costoComercial,11,4);
        abort_unless($f->isPositive()&&$qd->isPositive(),422,'Factor y cantidad documentada deben ser positivos.');
        abort_unless($c->isPositive()||$confirmarCero,422,'Confirme expresamente el costo cero.');
        try {
            $db=$qd->multipliedBy($f)->toScale(3);
            $rb=$qr->multipliedBy($f)->toScale(3);
            $cb=$c->dividedBy($f,4);
        } catch(RoundingNecessaryException $e) {
            abort(422,'La presentación requiere una precisión no admitida por los documentos actuales.');
        }
        abort_unless($db->isPositive()&&$db->isLessThanOrEqualTo('999999.999')
            &&$rb->isLessThanOrEqualTo('999999.999')&&$cb->isLessThanOrEqualTo('9999999.9999'),422,'Conversión fuera del rango de compra.');
        abort_unless($qd->multipliedBy($c)->isEqualTo($db->multipliedBy($cb))
            &&$qr->multipliedBy($c)->isEqualTo($rb->multipliedBy($cb)),409,'Conversión altera valor documental.');
        return [
            'factor'=>(string)$f->toScale(3),
            'cantidad_documentada_comercial'=>(string)$qd->toScale(3),
            'cantidad_recibida_comercial'=>(string)$qr->toScale(3),
            'costo_comercial'=>(string)$c->toScale(4),
            'cantidad_documentada_base'=>(string)$db,
            'cantidad_recibida_base'=>(string)$rb,
            'costo_unitario_neto_base'=>(string)$cb,
            'cupo_base'=>(string)($db->isLessThan($rb)?$db:$rb),
            'valor_documentado_exacto'=>(string)$db->multipliedBy($cb)->toScale(7),
            'valor_recibido_exacto'=>(string)$rb->multipliedBy($cb)->toScale(7),
        ];
    }

    /**
     * Revalida datos persistidos, nunca vuelve a leer el factor vigente de
     * un catálogo para reinterpretar el documento histórico.
     */
    public function verificarSnapshot(array $snapshot, mixed $documentadaBase,mixed $recibidaBase,mixed $costoBase): array
    {
        foreach(['factor','cantidad_documentada_comercial','cantidad_recibida_comercial','costo_comercial'] as $key)
            abort_unless(array_key_exists($key,$snapshot),409,'Snapshot comercial incompleto.');
        try {
            $n=$this->normalizar($snapshot['factor'],$snapshot['cantidad_documentada_comercial'],
                $snapshot['cantidad_recibida_comercial'],$snapshot['costo_comercial'],true);
            $d=$this->exacto($documentadaBase,6,3);
            $r=$this->exacto($recibidaBase,6,3);
            $c=$this->exacto($costoBase,7,4);
        } catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            abort(409,'Snapshot comercial no conciliable.');
        }
        abort_unless($d->isEqualTo($n['cantidad_documentada_base'])&&$r->isEqualTo($n['cantidad_recibida_base'])
            &&$c->isEqualTo($n['costo_unitario_neto_base']),409,'Snapshot y unidades base no coinciden.');
        return $n;
    }
}
