<?php
declare(strict_types=1);
require_once __DIR__.'/../app/Services/DocumentoTraspasoExterno.php';
use App\Services\DocumentoTraspasoExterno;
function exige(bool $ok,string $m):void { if(!$ok)throw new RuntimeException($m); }
function rechaza(callable $fn,string $m):void {
    try{$fn();}catch(InvalidArgumentException|JsonException $e){return;}
    throw new RuntimeException('No rechazó: '.$m);
}
$par=['sucursal_origen'=>1,'sucursal_destino'=>2,'origen'=>5,'destino'=>9,'rut_emisor'=>'12.345.678-5',
    'direccion_origen'=>'Recinto origen fixture','direccion_destino'=>'Recinto destino fixture','comuna_origen'=>'Comuna A','comuna_destino'=>'Comuna B'];
$items=[['producto_id'=>3,'cantidad'=>'2.5'],['producto_id'=>1,'cantidad'=>'1']];
$datos=['tipo_dte'=>52,'indicador_traslado'=>5,'rut_emisor'=>'12345678-5','rut_receptor'=>'12.345.678-5',
    'folio'=>'123','fecha_emision'=>'2026-12-05','salida'=>'2026-12-05T09:00','llegada'=>'2026-12-05T12:00',
    'direccion_origen'=>$par['direccion_origen'],'direccion_destino'=>$par['direccion_destino'],
    'comuna_origen'=>$par['comuna_origen'],'comuna_destino'=>$par['comuna_destino'],
    'rut_transportista'=>'11111111-1','rut_conductor'=>'22222222-2','nombre_conductor'=>'Conductor fixture',
    'patente'=>'ABCD12','detalle'=>[['producto_id'=>'1','cantidad'=>'1.00000000'],['producto_id'=>'3','cantidad'=>'2.50000000']],
    'documento_pdf_base64'=>base64_encode("%PDF-1.4\nfixture A"),'consulta_pdf_base64'=>base64_encode("%PDF-1.4\nfixture B")];
$s=new DocumentoTraspasoExterno();$r=$s->preparar($datos,$par,$items);
$snap=$s->verificar((object)$r,$par,$items);
exige($snap['detalle'][1]['cantidad']==='2.50000000'&&$snap['rut_emisor']==='12345678-5','normalización incorrecta');
$s->exigirVentanaDespacho($snap,new DateTimeImmutable('2026-12-05T09:30:00-03:00'));
rechaza(fn()=>$s->exigirVentanaDespacho($snap,new DateTimeImmutable('2026-12-05T12:00:00-03:00')),'fuera de ventana');
$cases=[
    'rut inválido'=>['rut_emisor'=>'12345678-0'],
    'receptor diferente'=>['rut_receptor'=>'11111111-1'],
    'tipo inválido'=>['tipo_dte'=>33],
    'indicador inválido'=>['indicador_traslado'=>1],
    'folio cero'=>['folio'=>'0'],
    'fecha imposible'=>['fecha_emision'=>'2026-02-31'],
    'salida día distinto'=>['salida'=>'2026-12-06T09:00'],
    'llegada previa'=>['llegada'=>'2026-12-05T08:00'],
    'dirección ajena'=>['direccion_destino'=>'Otro lugar'],
    'patente no válida'=>['patente'=>'??'],
    'cantidad distinta'=>['detalle'=>[['producto_id'=>1,'cantidad'=>'1'],['producto_id'=>3,'cantidad'=>'2.6']]],
    'cantidad float'=>['detalle'=>[['producto_id'=>1,'cantidad'=>'1'],['producto_id'=>3,'cantidad'=>2.5]]],
    'producto duplicado'=>['detalle'=>[['producto_id'=>1,'cantidad'=>'1'],['producto_id'=>1,'cantidad'=>'2.5']]],
    'pdf inválido'=>['documento_pdf_base64'=>base64_encode('no PDF')],
    'evidencia repetida'=>['consulta_pdf_base64'=>$datos['documento_pdf_base64']],
    'base64 no canónico'=>['documento_pdf_base64'=>$datos['documento_pdf_base64']."\n"],
];
foreach($cases as $label=>$delta)rechaza(fn()=>$s->preparar(array_replace($datos,$delta),$par,$items),$label);
foreach(['folio'=>'124','documento_pdf'=>"%PDF-1.4\nalterado",'consulta_pdf'=>"%PDF-1.4\nalterado",'contrato_sha256'=>str_repeat('0',64)] as $k=>$v)
    rechaza(fn()=>$s->verificar((object)array_replace($r,[$k=>$v]),$par,$items),'alteración '.$k);
rechaza(fn()=>$s->verificar((object)$r,array_replace($par,['direccion_origen'=>'Dirección remapeada']),$items),'remapeo');
echo "TRASPASO_EXTERNO_CONTRATO_OK casos=".(count($cases)+7).PHP_EOL;
