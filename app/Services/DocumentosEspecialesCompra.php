<?php
declare(strict_types=1);
namespace App\Services;
use Brick\Math\BigDecimal;

final class DocumentosEspecialesCompra
{
    public static function habilitado(): bool {return config('compras_especiales.habilitado')===true;}

    public function capturar(object $doc,string $cantidad,string $costo,array $line,array $distribucion,?object $prev=null): array
    {
        if(!self::habilitado()){
            abort_if(!empty($line['motivo_costo_cero']),409,'Documentos especiales no habilitados.');
            return [];
        }
        $motivo=trim((string)(array_key_exists('motivo_costo_cero',$line)?$line['motivo_costo_cero']:($prev->motivo_costo_cero??'')));
        $data=$distribucion+['cantidad_documentada'=>$cantidad,'costo_unitario_neto'=>$costo,'motivo_costo_cero'=>$motivo===''?null:$motivo];
        $this->validar($doc,$data,422);
        return ['motivo_costo_cero'=>$data['motivo_costo_cero']];
    }

    /** No confundir una guía o una cantidad no facturada con una compra gratuita. */
    public function validar(object $doc,object|array $line,int $status=409): void
    {
        if(!self::habilitado())return;
        $d=(array)$line;
        $cost=BigDecimal::of((string)$d['costo_unitario_neto']);
        $qty=BigDecimal::of((string)$d['cantidad_documentada']);
        $accepted=BigDecimal::of((string)$d['cantidad_aceptada']);
        $motivo=trim((string)($d['motivo_costo_cero']??''));
        abort_unless($qty->isPositive()&&!$cost->isNegative(),$status,'Cantidad documentada positiva y costo no negativo requeridos.');
        abort_if($doc->familia==='GUIA'&&$accepted->isPositive(),$status,'Guía con mercadería requiere vincular una factura o una valorización acreditada antes de ingresar al inventario.');
        if($cost->isZero()){
            abort_unless(in_array((int)$doc->codigo_sii,[33,34],true)&&mb_strlen($motivo)>=3&&mb_strlen($motivo)<=500,
                $status,'Costo cero: se requiere factura afecta o exenta y motivo documentado de gratuidad.');
            abort_if($accepted->isGreaterThan($qty),$status,'Excedente sin valor documental requiere regularización separada.');
        }else abort_if($motivo!=='',$status,'No corresponde motivo de costo cero para un costo positivo.');
    }

    /** Compra gratuita aumenta cantidad, no valor; conserva último costo de compra pagada.
     * En una consolidación mixta, el último costo sigue la media de entradas pagadas. */
    public function ultimoCosto(string $anterior,BigDecimal $valor,BigDecimal $cantidad,BigDecimal $cantidadPagada): string
    {
        $round=defined(\Brick\Math\RoundingMode::class.'::HalfUp')?constant(\Brick\Math\RoundingMode::class.'::HalfUp'):constant(\Brick\Math\RoundingMode::class.'::HALF_UP');
        if(!self::habilitado())return (string)$valor->dividedBy($cantidad,4,$round);
        if($cantidadPagada->isZero()){
            abort_unless($valor->isZero(),409,'Valor positivo sin cantidad pagada.');
            return (string)BigDecimal::of($anterior)->toScale(4);
        }
        return (string)$valor->dividedBy($cantidadPagada,4,$round);
    }
}
