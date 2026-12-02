<?php
// V109G9: candidato de activación exclusiva 602.
// Publicar únicamente tras aprobación del CPP residual, cupo documental,
// aceptación autenticada y preflight protegido. No activa otros motivos.
return [
    'mixto_verificado'=>false,
    'mixto_referencias_verificadas'=>false,
    'historial_verificado'=>true,
    'clase_operacion'=>'AJUSTE',
    'tipo_documento_interno'=>11,
    'origenes_verificados'=>[602=>['origen'=>'COMPRA_DISPONIBLE']],
    'contratos'=>[602=>['regla'=>'DEVOLUCION_PROVEEDOR','indicador'=>7,'valorizacion'=>'ESPECIFICA_CPP_RESIDUAL']],
    'referencias_verificadas'=>true,
    'escrituras'=>true,
    'integracion_comercial_verificada'=>true,
    'aislamiento_verificado'=>true,
];
