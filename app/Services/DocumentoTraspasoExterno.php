<?php
declare(strict_types=1);
namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/** Contrato de datos/evidencia externa. No emite DTE ni certifica autenticidad fiscal.
 * Cantidades en unidad base, sin float ni reinterpretación comercial.
 */
final class DocumentoTraspasoExterno
{
    private static function exigir(bool $ok,string $campo): void {
        if(!$ok)throw new InvalidArgumentException('Dato documental inválido: '.$campo);
    }
    private static function texto(mixed $valor,string $campo,int $max,int $min=1): string {
        self::exigir(is_string($valor),$campo);
        $v=trim($valor);
        self::exigir(strlen($v)>=$min&&strlen($v)<=$max&&preg_match('//u',$v)===1&&!preg_match('/[\x00-\x1f\x7f]/u',$v),$campo);
        return $v;
    }
    public static function rut(mixed $valor): string {
        $v=strtoupper(self::texto($valor,'RUT',16));
        self::exigir(preg_match('/^[0-9.]+-?[0-9K]$/D',$v)===1,'RUT');
        $v=str_replace(['.','-'],'',$v);
        self::exigir(preg_match('/^[1-9][0-9]{0,7}[0-9K]$/D',$v)===1,'RUT');
        $body=substr($v,0,-1);$digit=substr($v,-1);$sum=0;$mul=2;
        for($i=strlen($body)-1;$i>=0;$i--){$sum+=(int)$body[$i]*$mul;$mul=$mul===7?2:$mul+1;}
        $dv=11-($sum%11);$expected=$dv===11?'0':($dv===10?'K':(string)$dv);
        self::exigir($digit===$expected,'RUT');
        return $body.'-'.$digit;
    }
    private static function folio(mixed $v): string {
        self::exigir((is_string($v)||is_int($v))&&preg_match('/^[1-9][0-9]{0,17}$/D',(string)$v)===1,'folio');
        return (string)$v;
    }
    private static function id(mixed $v): string {
        self::exigir((is_string($v)||is_int($v))&&preg_match('/^[1-9][0-9]{0,18}$/D',(string)$v)===1,'identificador');
        return (string)$v;
    }
    private static function cantidad(mixed $v): string {
        self::exigir(is_string($v)&&preg_match('/^(?:0|[1-9][0-9]{0,19})(?:\.[0-9]{1,8})?$/D',$v)===1,'cantidad');
        $p=explode('.',$v,2);$q=$p[0].'.'.str_pad($p[1]??'',8,'0');
        self::exigir($q!=='0.00000000','cantidad');
        return $q;
    }
    private static function lineas(mixed $items): array {
        self::exigir(is_array($items)&&array_is_list($items)&&count($items)>=1&&count($items)<=50,'detalle');
        $out=[];
        foreach($items as $i){
            self::exigir(is_array($i),'detalle');$id=self::id($i['producto_id']??null);
            self::exigir(!isset($out[$id]),'producto repetido');
            $out[$id]=['producto_id'=>$id,'cantidad'=>self::cantidad($i['cantidad']??null)];
        }
        uksort($out,fn($a,$b)=>strlen((string)$a)<=>strlen((string)$b)?:strcmp((string)$a,(string)$b));
        return array_values($out);
    }
    private static function fecha(mixed $v,bool $hora): DateTimeImmutable {
        $s=self::texto($v,'fecha',32);
        $format=$hora?'Y-m-d\TH:i':'Y-m-d';
        $t=DateTimeImmutable::createFromFormat('!'.$format,$s,new DateTimeZone('America/Santiago'));
        self::exigir($t instanceof DateTimeImmutable&&$t->format($format)===$s,'fecha');
        return $t;
    }
    private static function pdf(mixed $v,string $campo): string {
        self::exigir(is_string($v)&&strlen($v)<=1398104,$campo);
        $b=base64_decode($v,true);
        self::exigir(is_string($b)&&strlen($b)>=8&&strlen($b)<=1048576&&str_starts_with($b,'%PDF-')&&base64_encode($b)===$v,$campo);
        // Solo identificación de formato; no abrir ni ejecutar contenido adjunto.
        return $b;
    }
    /** El par es configuración verificada por el servidor, no datos del navegador.
     * Revisión humana cotejará cada dato con documento y consulta oficial.
     */
    public function preparar(array $datos,array $par,array $items): array {
        $rut=self::rut($datos['rut_emisor']??null);
        self::exigir($rut===self::rut($par['rut_emisor']??null)&&$rut===self::rut($datos['rut_receptor']??null),'mismo contribuyente');
        self::exigir(($datos['tipo_dte']??null)===52&&($datos['indicador_traslado']??null)===5,'tipo de documento o traslado');
        $folio=self::folio($datos['folio']??null);
        $emision=self::fecha($datos['fecha_emision']??null,false);
        $salida=self::fecha($datos['salida']??null,true);$llegada=self::fecha($datos['llegada']??null,true);
        // Alcance acotado: solo trayectos con datos completos y salida el día de emisión.
        self::exigir($salida>$emision&&$salida->format('Y-m-d')===$emision->format('Y-m-d')&&$llegada>$salida&&$llegada->format('Y-m-d')===$salida->format('Y-m-d'),'ventana de traslado');
        $detalle=self::lineas($datos['detalle']??null);
        self::exigir($detalle===self::lineas($items),'cantidades documentadas');
        $s=[
            'version'=>1,'tipo_dte'=>52,'indicador_traslado'=>5,'rut_emisor'=>$rut,'rut_receptor'=>$rut,'folio'=>$folio,
            'fecha_emision'=>$emision->format('Y-m-d'),'salida'=>$salida->format('Y-m-d\TH:i'),'llegada'=>$llegada->format('Y-m-d\TH:i'),
        ];
        foreach(['sucursal_origen','sucursal_destino','origen','destino'] as $k)$s[$k]=self::id($par[$k]??null);
        self::exigir($s['origen']!==$s['destino'],'bodegas');
        foreach(['direccion_origen','direccion_destino','comuna_origen','comuna_destino'] as $k){
            $s[$k]=self::texto($par[$k]??null,$k,200);
            self::exigir(self::texto($datos[$k]??null,$k,200)===$s[$k],$k);
        }
        self::exigir($s['direccion_origen']!==$s['direccion_destino']||$s['comuna_origen']!==$s['comuna_destino'],'recinto externo');
        $s['rut_transportista']=self::rut($datos['rut_transportista']??null);
        $s['rut_conductor']=self::rut($datos['rut_conductor']??null);
        $s['nombre_conductor']=self::texto($datos['nombre_conductor']??null,'conductor',160);
        $s['patente']=strtoupper(self::texto($datos['patente']??null,'patente',12));
        self::exigir(preg_match('/^[A-Z0-9]{4,12}$/D',$s['patente'])===1,'patente');
        $s['detalle']=$detalle;
        $pdf=self::pdf($datos['documento_pdf_base64']??null,'representación guía');
        $consulta=self::pdf($datos['consulta_pdf_base64']??null,'evidencia consulta SII');
        $a=hash('sha256',$pdf);$b=hash('sha256',$consulta);
        self::exigir(!hash_equals($a,$b),'evidencias distintas');
        $json=json_encode($s,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        return ['rut_emisor'=>$rut,'folio'=>$folio,'fecha_emision'=>$s['fecha_emision'],'snapshot_documental'=>$json,
            'documento_pdf'=>$pdf,'documento_sha256'=>$a,'consulta_pdf'=>$consulta,'consulta_sha256'=>$b,
            'contrato_sha256'=>hash('sha256',$json."\n".$a."\n".$b)];
    }
    /** Relectura exacta de bytes y metadatos contra el contrato original. */
    public function verificar(object $row,array $par,array $items): array {
        self::exigir(is_string($row->snapshot_documental??null)&&is_string($row->documento_pdf??null)&&is_string($row->consulta_pdf??null),'registro');
        $s=json_decode($row->snapshot_documental,true,32,JSON_THROW_ON_ERROR);self::exigir(is_array($s),'snapshot');
        $s['documento_pdf_base64']=base64_encode($row->documento_pdf);
        $s['consulta_pdf_base64']=base64_encode($row->consulta_pdf);
        $actual=$this->preparar($s,$par,$items);
        foreach(['rut_emisor','folio','fecha_emision','snapshot_documental','documento_sha256','consulta_sha256','contrato_sha256'] as $k){
            self::exigir(is_string($row->$k??null)||is_int($row->$k??null),$k);
            self::exigir(hash_equals((string)$actual[$k],(string)$row->$k),$k);
        }
        return json_decode($actual['snapshot_documental'],true,32,JSON_THROW_ON_ERROR);
    }
    public function exigirVentanaDespacho(array $snapshot,DateTimeImmutable $ahora): void {
        $inicio=self::fecha($snapshot['salida']??null,true);$fin=self::fecha($snapshot['llegada']??null,true);
        self::exigir($ahora>=$inicio&&$ahora<$fin,'ventana de despacho');
    }
}
