<?php
declare(strict_types=1);
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\SesionControlador;
use App\Http\Controllers\PreferenciasUsuarioControlador;
use App\Http\Controllers\RecursoControlador;
use App\Http\Controllers\EntidadesComercialesControlador;
use App\Http\Controllers\VentaControlador;
use App\Http\Controllers\NotaVentaControlador;
use App\Http\Controllers\InventarioControlador;
use App\Http\Controllers\CatalogoComercialControlador;
use App\Http\Controllers\ClasificacionProductoControlador;
use App\Http\Controllers\ProductoComercialControlador;
use App\Http\Controllers\FotosProductoControlador;
use App\Http\Controllers\ListasPreciosControlador;
use App\Http\Controllers\ListasPreciosClientesControlador;
use App\Http\Controllers\ProductosProveedoresControlador;
use App\Http\Controllers\CodigosBarrasProductoControlador;
use App\Http\Controllers\PerfilesCatalogosControlador;
use App\Http\Controllers\UsuariosControlador;
use App\Http\Controllers\UbicacionesControlador;
use App\Http\Controllers\GirosSiiControlador;
use App\Http\Controllers\BuscadorProductosControlador;
use App\Http\Controllers\OrdenesCompraControlador;
use App\Http\Controllers\TiposDocumentosControlador;
use App\Http\Controllers\RecuperacionContrasenaControlador;

// El frontend pregunta /api/v1/estado; la ruta antigua /api/estado sigue disponible.
Route::get('/estado',fn()=>response()->json(['servicio'=>'RutaH&D2 API','estado'=>'disponible','version'=>'v2-es']));
Route::get('/v1/estado',fn()=>response()->json(['servicio'=>'Ruta H&D2 API','estado'=>'disponible','version'=>'v2-es']))->middleware('throttle:30,1');
Route::post('/v1/sesion',[SesionControlador::class,'iniciar'])->middleware('throttle:5,1');
Route::post('/v1/recuperacion/solicitar',[RecuperacionContrasenaControlador::class,'solicitar'])->middleware('throttle:5,1');
Route::post('/v1/recuperacion/restablecer',[RecuperacionContrasenaControlador::class,'restablecer'])->middleware('throttle:5,1');

Route::prefix('v1')->middleware('token.rutahd')->group(function(): void {
    // Geografía normalizada. Lecturas JWT para entidades comerciales;
    // edición de países/regiones/provincias/comunas/ciudades: solo administrador.
    Route::get('/ubicaciones/jerarquia/{ciudadId}',[UbicacionesControlador::class,'jerarquia'])
        ->whereNumber('ciudadId');
    Route::get('/ubicaciones/{tipo}',[UbicacionesControlador::class,'listar'])
        ->where('tipo','paises|regiones|provincias|comunas|ciudades');
    Route::post('/ubicaciones/{tipo}',[UbicacionesControlador::class,'crear'])
        ->where('tipo','paises|regiones|provincias|comunas|ciudades');
    Route::put('/ubicaciones/{tipo}/{id}',[UbicacionesControlador::class,'actualizar'])
        ->where('tipo','paises|regiones|provincias|comunas|ciudades')->whereNumber('id');
    Route::delete('/ubicaciones/{tipo}/{id}',[UbicacionesControlador::class,'desactivar'])
        ->where('tipo','paises|regiones|provincias|comunas|ciudades')->whereNumber('id');
    // V39: contratos transversales de lectura JWT, sin escrituras ni acceso público.
    Route::get('/giros-sii',[GirosSiiControlador::class,'listar'])
        ->middleware('throttle:90,1');
    Route::get('/productos/buscador',[BuscadorProductosControlador::class,'listar'])
        ->middleware('throttle:120,1');
    // V63: Administración / Documentos (DDL previamente ejecutado por titular).
    // Solo administrador o permiso específico; no afecta compras ni inventario.
    Route::get('/tipos-documentos',[TiposDocumentosControlador::class,'listar'])
        ->middleware('permiso.rutahd:administracion.documentos.ver');
    Route::post('/tipos-documentos',[TiposDocumentosControlador::class,'crear'])
        ->middleware('permiso.rutahd:administracion.documentos.gestionar')->middleware('throttle:20,1');
    Route::get('/tipos-documentos/{id}',[TiposDocumentosControlador::class,'ver'])
        ->middleware('permiso.rutahd:administracion.documentos.ver')->whereNumber('id');
    Route::put('/tipos-documentos/{id}',[TiposDocumentosControlador::class,'actualizar'])
        ->middleware('permiso.rutahd:administracion.documentos.gestionar')->whereNumber('id');
    Route::patch('/tipos-documentos/{id}/estado',[TiposDocumentosControlador::class,'cambiarEstado'])
        ->middleware('permiso.rutahd:administracion.documentos.gestionar')->whereNumber('id');
    // V73: guardar y editar exclusivamente borradores, sin inventario.
    Route::post('/recepciones-borrador',[\App\Http\Controllers\RecepcionesBorradorControlador::class,'crear'])->middleware('permiso.rutahd:compras.gestionar');
    Route::get('/recepciones-borrador/{id}',[\App\Http\Controllers\RecepcionesBorradorControlador::class,'ver'])->middleware('permiso.rutahd:compras.gestionar')->whereNumber('id');
    Route::put('/recepciones-borrador/{id}',[\App\Http\Controllers\RecepcionesBorradorControlador::class,'actualizar'])->middleware('permiso.rutahd:compras.gestionar')->whereNumber('id');
    Route::get('/recepciones-borrador/{id}/revision',[\App\Http\Controllers\RecepcionesBorradorControlador::class,'revisar'])->middleware('permiso.rutahd:compras.gestionar')->whereNumber('id');
    Route::post('/recepciones-borrador/{id}/anular',[\App\Http\Controllers\RecepcionesBorradorControlador::class,'anular'])->middleware('permiso.rutahd:compras.gestionar')->whereNumber('id');
    Route::post('/recepciones-borrador/{id}/confirmar',[\App\Http\Controllers\RecepcionesBorradorControlador::class,'confirmar'])->middleware('permiso.rutahd:compras.gestionar')->whereNumber('id');
    // V76/V77: consolidación y CPP, con permiso de Compras.
    Route::get('/consolidaciones-recepcion/candidatas/{oc}',[\App\Http\Controllers\ConsolidacionesControlador::class,'candidatas'])->middleware('permiso.rutahd:compras.gestionar')->whereNumber('oc');
    Route::post('/consolidaciones-recepcion',[\App\Http\Controllers\ConsolidacionesControlador::class,'crear'])->middleware('permiso.rutahd:compras.gestionar');
    Route::get('/consolidaciones-recepcion/{id}',[\App\Http\Controllers\ConsolidacionesControlador::class,'ver'])->middleware('permiso.rutahd:compras.gestionar')->whereNumber('id');
    Route::put('/consolidaciones-recepcion/{id}',[\App\Http\Controllers\ConsolidacionesControlador::class,'actualizar'])->middleware('permiso.rutahd:compras.gestionar')->whereNumber('id');
    Route::post('/consolidaciones-recepcion/{id}/confirmar',[\App\Http\Controllers\ConsolidacionesControlador::class,'confirmar'])->middleware('permiso.rutahd:compras.gestionar')->whereNumber('id');
    Route::post('/consolidaciones-recepcion/{id}/anular',[\App\Http\Controllers\ConsolidacionesControlador::class,'anular'])->middleware('permiso.rutahd:compras.gestionar')->whereNumber('id');
    Route::get('/solicitudes-regularizacion/{id}/pdf',[\App\Http\Controllers\ConsolidacionesControlador::class,'solicitudPdf'])->middleware('permiso.rutahd:compras.gestionar')->whereNumber('id');
    Route::post('/notificaciones-regularizacion/{id}/reenviar',[\App\Http\Controllers\ConsolidacionesControlador::class,'reenviarSolicitud'])->middleware('permiso.rutahd:compras.gestionar')->whereNumber('id');
    Route::get('/documentos-recepcion/{tipo}/{id}/pdf',[\App\Http\Controllers\ComprasConsultasControlador::class,'pdf'])->middleware('permiso.rutahd:compras.gestionar')->where('tipo','recepcion|consolidacion')->whereNumber('id');
    // V107: preparar contexto de sesión; no activar hasta completar aislamiento operacional.
    Route::get('/contexto-sucursal',[\App\Http\Controllers\ContextoSucursalControlador::class,'estado'])->middleware('throttle:60,1');
    Route::post('/contexto-sucursal',[\App\Http\Controllers\ContextoSucursalControlador::class,'seleccionar'])->middleware('throttle:20,1');
    // V106: núcleo administrativo multisucursal (DDL44-45 requeridos).
    Route::get('/sucursales',[\App\Http\Controllers\SucursalesControlador::class,'listar'])->middleware('permiso.rutahd:inventario.sucursales.gestionar');
    Route::post('/sucursales',[\App\Http\Controllers\SucursalesControlador::class,'crear'])->middleware('permiso.rutahd:inventario.sucursales.gestionar');
    Route::put('/sucursales/{id}',[\App\Http\Controllers\SucursalesControlador::class,'actualizar'])->middleware('permiso.rutahd:inventario.sucursales.gestionar')->whereNumber('id');
    Route::patch('/sucursales/{id}/estado',[\App\Http\Controllers\SucursalesControlador::class,'estado'])->middleware('permiso.rutahd:inventario.sucursales.gestionar')->whereNumber('id');
    Route::get('/sucursales/{id}/bodegas',[\App\Http\Controllers\SucursalesControlador::class,'bodegas'])->middleware('permiso.rutahd:inventario.sucursales.gestionar')->whereNumber('id');
    Route::put('/sucursales/{id}/bodegas/{bodega}',[\App\Http\Controllers\SucursalesControlador::class,'asignarBodega'])->middleware('permiso.rutahd:inventario.sucursales.gestionar')->whereNumber(['id','bodega']);
    Route::get('/sucursales/{id}/usuarios',[\App\Http\Controllers\SucursalesControlador::class,'usuarios'])->middleware('permiso.rutahd:sucursales.accesos.gestionar')->whereNumber('id');
    Route::put('/sucursales/{id}/usuarios/{usuario}',[\App\Http\Controllers\SucursalesControlador::class,'acceso'])->middleware('permiso.rutahd:sucursales.accesos.gestionar')->whereNumber(['id','usuario']);
    // V104: inventario unificado; habilitar únicamente tras confirmar DDL39-42.
    Route::get('/inventario/catalogos',[\App\Http\Controllers\InventarioOperacionesControlador::class,'catalogos'])->middleware('permiso.rutahd:inventario.catalogos.ver');
    Route::put('/inventario/motivos/{id}',[\App\Http\Controllers\InventarioOperacionesControlador::class,'actualizarMotivo'])->middleware('permiso.rutahd:inventario.catalogos.gestionar')->whereNumber('id');
    // V109C6A: consultas; escrituras de traspasos pendientes de habilitación integral.
    // V109E6A: reservas. JWT global + permiso + barrera de integración.
    Route::get('/inventario/reservas/capacidades',[\App\Http\Controllers\ReservasConsultasControlador::class,'capacidades'])->middleware('permiso.rutahd:inventario.operaciones.ver');
    if (\App\Http\Middleware\AutorizarReservas::consultas()) {
        Route::get('/inventario/reservas',[\App\Http\Controllers\ReservasConsultasControlador::class,'listar'])->middleware(['permiso.rutahd:inventario.operaciones.ver',\App\Http\Middleware\AutorizarReservas::class.':consulta']);
        Route::get('/inventario/reservas/{id}',[\App\Http\Controllers\ReservasConsultasControlador::class,'ver'])->middleware(['permiso.rutahd:inventario.operaciones.ver',\App\Http\Middleware\AutorizarReservas::class.':consulta'])->whereNumber('id');
    }
    if (\App\Http\Middleware\AutorizarReservas::pdf()) {
        Route::get('/inventario/reservas/{id}/pdf',[\App\Http\Controllers\ReservasConsultasControlador::class,'pdf'])->middleware(['permiso.rutahd:inventario.operaciones.ver',\App\Http\Middleware\AutorizarReservas::class.':pdf','throttle:30,1'])->whereNumber('id');
    }
    if (\App\Http\Middleware\AutorizarReservas::escrituras()) {
        Route::post('/inventario/reservas',[\App\Http\Controllers\ReservasInventarioControlador::class,'crear'])->middleware(['permiso.rutahd:inventario.operaciones.gestionar',\App\Http\Middleware\AutorizarReservas::class.':escritura','throttle:20,1']);
        Route::post('/inventario/reservas/{id}/aprobar',[\App\Http\Controllers\ReservasInventarioControlador::class,'aprobar'])->middleware(['permiso.rutahd:inventario.operaciones.aprobar',\App\Http\Middleware\AutorizarReservas::class.':escritura','throttle:20,1'])->whereNumber('id');
        Route::post('/inventario/reservas/{id}/confirmar',[\App\Http\Controllers\ReservasInventarioControlador::class,'confirmar'])->middleware(['permiso.rutahd:inventario.operaciones.confirmar',\App\Http\Middleware\AutorizarReservas::class.':escritura','throttle:20,1'])->whereNumber('id');
        Route::post('/inventario/reservas/{id}/liberaciones',[\App\Http\Controllers\LiberacionesReservaControlador::class,'crear'])->middleware(['permiso.rutahd:inventario.operaciones.gestionar',\App\Http\Middleware\AutorizarReservas::class.':escritura','throttle:20,1'])->whereNumber('id');
        Route::post('/inventario/reservas/{id}/liberaciones/{oid}/aprobar',[\App\Http\Controllers\LiberacionesReservaControlador::class,'aprobar'])->middleware(['permiso.rutahd:inventario.operaciones.aprobar',\App\Http\Middleware\AutorizarReservas::class.':escritura','throttle:20,1'])->whereNumber(['id','oid']);
        Route::post('/inventario/reservas/{id}/liberaciones/{oid}/confirmar',[\App\Http\Controllers\LiberacionesReservaControlador::class,'confirmar'])->middleware(['permiso.rutahd:inventario.operaciones.confirmar',\App\Http\Middleware\AutorizarReservas::class.':escritura','throttle:20,1'])->whereNumber(['id','oid']);
        Route::post('/inventario/reservas/{id}/operaciones/{oid}/anular',[\App\Http\Controllers\AnulacionesReservaControlador::class,'anular'])->middleware(['permiso.rutahd:inventario.operaciones.anular',\App\Http\Middleware\AutorizarReservas::class.':escritura','throttle:20,1'])->whereNumber(['id','oid']);
        Route::post('/inventario/reservas/{id}/vencimiento/programar',[\App\Http\Controllers\VencimientosReservaControlador::class,'programar'])->middleware(['permiso.rutahd:inventario.operaciones.gestionar',\App\Http\Middleware\AutorizarReservas::class.':escritura','throttle:20,1'])->whereNumber('id');
        Route::post('/inventario/reservas/{id}/vencimiento/solicitar',[\App\Http\Controllers\VencimientosReservaControlador::class,'solicitar'])->middleware(['permiso.rutahd:inventario.operaciones.gestionar',\App\Http\Middleware\AutorizarReservas::class.':escritura','throttle:20,1'])->whereNumber('id');
    }
    // V109D4A: consultas de conteos; sin rutas de escritura hasta integrar permisos y cierre.
    Route::get('/inventario/conteos',[\App\Http\Controllers\ConteosInventarioControlador::class,'listar'])->middleware('permiso.rutahd:inventario.operaciones.ver');
    Route::get('/inventario/conteos/{id}/pdf',[\App\Http\Controllers\ConteosInventarioControlador::class,'pdf'])->middleware('permiso.rutahd:inventario.operaciones.ver')->whereNumber('id')->middleware('throttle:30,1');
    Route::get('/inventario/conteos/{id}/operaciones/{op}/respaldos/{aid}',[\App\Http\Controllers\ConteosInventarioControlador::class,'respaldo'])->middleware('permiso.rutahd:inventario.operaciones.ver')->whereNumber(['id','op','aid'])->middleware('throttle:30,1');
    Route::get('/inventario/conteos/{id}',[\App\Http\Controllers\ConteosInventarioControlador::class,'ver'])->middleware('permiso.rutahd:inventario.operaciones.ver')->whereNumber('id');
    // V109D6B: registrar escrituras únicamente con contrato completo verificado.
    if (\App\Http\Middleware\AutorizarConteos::habilitado()) {
        Route::post('/inventario/conteos',[\App\Http\Controllers\ConteosInventarioControlador::class,'crear'])->middleware(['permiso.rutahd:inventario.operaciones.gestionar',\App\Http\Middleware\AutorizarConteos::class,'throttle:20,1']);
        Route::post('/inventario/conteos/{id}/lineas/{line}/contar',[\App\Http\Controllers\ConteosInventarioControlador::class,'contar'])->middleware(['permiso.rutahd:inventario.operaciones.gestionar',\App\Http\Middleware\AutorizarConteos::class,'throttle:20,1'])->whereNumber(['id','line']);
        Route::post('/inventario/conteos/{id}/lineas/{line}/recontar',[\App\Http\Controllers\ConteosInventarioControlador::class,'recontar'])->middleware(['permiso.rutahd:inventario.operaciones.gestionar',\App\Http\Middleware\AutorizarConteos::class,'throttle:20,1'])->whereNumber(['id','line']);
        Route::post('/inventario/conteos/{id}/revisar',[\App\Http\Controllers\ConteosInventarioControlador::class,'revisar'])->middleware(['permiso.rutahd:inventario.operaciones.aprobar',\App\Http\Middleware\AutorizarConteos::class,'throttle:20,1'])->whereNumber('id');
        Route::post('/inventario/conteos/{id}/previsualizar',[\App\Http\Controllers\ConteosInventarioControlador::class,'previsualizarAprobacion'])->middleware(['permiso.rutahd:inventario.operaciones.ver',\App\Http\Middleware\AutorizarConteos::class,'throttle:20,1'])->whereNumber('id');
        Route::post('/inventario/conteos/{id}/autorizar',[\App\Http\Controllers\ConteosInventarioControlador::class,'autorizarDiferencias'])->middleware(['permiso.rutahd:inventario.operaciones.aprobar',\App\Http\Middleware\AutorizarConteos::class,'throttle:20,1'])->whereNumber('id');
        Route::post('/inventario/conteos/{id}/preparar',[\App\Http\Controllers\ConteosInventarioControlador::class,'prepararAjustes'])->middleware(['permiso.rutahd:inventario.operaciones.aprobar',\App\Http\Middleware\AutorizarConteos::class,'throttle:20,1'])->whereNumber('id');
        Route::post('/inventario/conteos/{id}/confirmar',[\App\Http\Controllers\ConteosInventarioControlador::class,'confirmar'])->middleware(['permiso.rutahd:inventario.operaciones.confirmar',\App\Http\Middleware\AutorizarConteos::class,'throttle:20,1'])->whereNumber('id');
        Route::post('/inventario/conteos/{id}/anular',[\App\Http\Controllers\ConteosInventarioControlador::class,'anular'])->middleware(['permiso.rutahd:inventario.operaciones.anular',\App\Http\Middleware\AutorizarConteos::class,'throttle:20,1'])->whereNumber('id');
    }
    Route::get('/inventario/traspasos',[\App\Http\Controllers\TraspasosConsultasControlador::class,'listar'])->middleware('permiso.rutahd:inventario.operaciones.ver');
    Route::get('/inventario/traspasos/bodegas',[\App\Http\Controllers\TraspasosConsultasControlador::class,'bodegas'])->middleware('permiso.rutahd:inventario.operaciones.ver');
    Route::get('/inventario/traspasos/{id}/documentacion/{tipo}',[\App\Http\Controllers\TraspasosConsultasControlador::class,'documentacion'])->middleware(['permiso.rutahd:inventario.operaciones.ver','throttle:30,1'])->whereNumber('id')->where('tipo','documento|consulta');
    Route::get('/inventario/traspasos/{id}/pdf',[\App\Http\Controllers\TraspasosConsultasControlador::class,'pdf'])->middleware('permiso.rutahd:inventario.operaciones.ver')->whereNumber('id')->middleware('throttle:30,1');
    Route::get('/inventario/traspasos/{id}',[\App\Http\Controllers\TraspasosConsultasControlador::class,'ver'])->middleware('permiso.rutahd:inventario.operaciones.ver')->whereNumber('id');
    // V109C7C: escritura condicionada a configuración cerrada y pares de recinto verificados.
    Route::post('/inventario/traspasos',[\App\Http\Controllers\TraspasosInventarioControlador::class,'crear'])->middleware(['permiso.rutahd:inventario.operaciones.gestionar',\App\Http\Middleware\AutorizarTraspasoInterno::class,'throttle:20,1']);
    Route::post('/inventario/traspasos/{id}/aprobar',[\App\Http\Controllers\TraspasosInventarioControlador::class,'aprobar'])->middleware(['permiso.rutahd:inventario.operaciones.aprobar',\App\Http\Middleware\AutorizarTraspasoInterno::class,'throttle:20,1'])->whereNumber('id');
    Route::post('/inventario/traspasos/{id}/anular',[\App\Http\Controllers\TraspasosInventarioControlador::class,'anular'])->middleware(['permiso.rutahd:inventario.operaciones.anular',\App\Http\Middleware\AutorizarTraspasoInterno::class,'throttle:20,1'])->whereNumber('id');
    Route::post('/inventario/traspasos/{id}/confirmar',[\App\Http\Controllers\TraspasosInventarioControlador::class,'confirmar'])->middleware(['permiso.rutahd:inventario.operaciones.confirmar',\App\Http\Middleware\AutorizarTraspasoInterno::class,'throttle:20,1'])->whereNumber('id');
    Route::post('/inventario/traspasos/{id}/despachar',[\App\Http\Controllers\TraspasosInventarioControlador::class,'despachar'])->middleware(['permiso.rutahd:inventario.operaciones.confirmar',\App\Http\Middleware\AutorizarTraspasoInterno::class,'throttle:20,1'])->whereNumber('id');
    Route::post('/inventario/traspasos/{id}/recepciones',[\App\Http\Controllers\TraspasosInventarioControlador::class,'crearRecepcion'])->middleware(['permiso.rutahd:inventario.operaciones.gestionar',\App\Http\Middleware\AutorizarTraspasoInterno::class,'throttle:20,1'])->whereNumber('id');
    Route::post('/inventario/traspasos/{id}/recepciones/{op}/aprobar',[\App\Http\Controllers\TraspasosInventarioControlador::class,'aprobarRecepcion'])->middleware(['permiso.rutahd:inventario.operaciones.aprobar',\App\Http\Middleware\AutorizarTraspasoInterno::class,'throttle:20,1'])->whereNumber(['id','op']);
    Route::post('/inventario/traspasos/{id}/recepciones/{op}/anular',[\App\Http\Controllers\TraspasosInventarioControlador::class,'anularRecepcion'])->middleware(['permiso.rutahd:inventario.operaciones.anular',\App\Http\Middleware\AutorizarTraspasoInterno::class,'throttle:20,1'])->whereNumber(['id','op']);
    Route::post('/inventario/traspasos/{id}/recepciones/{op}/confirmar',[\App\Http\Controllers\TraspasosInventarioControlador::class,'confirmarRecepcion'])->middleware(['permiso.rutahd:inventario.operaciones.confirmar',\App\Http\Middleware\AutorizarTraspasoInterno::class,'throttle:20,1'])->whereNumber(['id','op']);
    // V109F2: mermas simples; ninguna ruta se registra hasta verificar el contrato.
    Route::get('/inventario/mermas/capacidades',[\App\Http\Controllers\MermasInventarioControlador::class,'capacidades'])->middleware('permiso.rutahd:inventario.operaciones.ver');
    if (\App\Http\Controllers\MermasInventarioControlador::habilitado()) {
        Route::get('/inventario/mermas',[\App\Http\Controllers\MermasInventarioControlador::class,'listar'])->middleware('permiso.rutahd:inventario.operaciones.ver');
        Route::get('/inventario/mermas/{id}',[\App\Http\Controllers\MermasInventarioControlador::class,'ver'])->middleware('permiso.rutahd:inventario.operaciones.ver')->whereNumber('id');
        Route::get('/inventario/mermas/{id}/respaldos/{adjunto}',[\App\Http\Controllers\MermasInventarioControlador::class,'respaldo'])->middleware('permiso.rutahd:inventario.operaciones.ver')->whereNumber(['id','adjunto']);
        Route::post('/inventario/mermas/revision',[\App\Http\Controllers\MermasInventarioControlador::class,'revisar'])->middleware(['permiso.rutahd:inventario.operaciones.gestionar','throttle:60,1']);
        Route::post('/inventario/mermas',[\App\Http\Controllers\MermasInventarioControlador::class,'crear'])->middleware(['permiso.rutahd:inventario.operaciones.gestionar','throttle:20,1']);
        Route::post('/inventario/mermas/{id}/aprobar',[\App\Http\Controllers\MermasInventarioControlador::class,'aprobar'])->middleware('permiso.rutahd:inventario.operaciones.aprobar')->whereNumber('id');
        Route::post('/inventario/mermas/{id}/anular',[\App\Http\Controllers\MermasInventarioControlador::class,'anular'])->middleware('permiso.rutahd:inventario.operaciones.anular')->whereNumber('id');
        Route::post('/inventario/mermas/{id}/confirmar',[\App\Http\Controllers\MermasInventarioControlador::class,'confirmar'])->middleware('permiso.rutahd:inventario.operaciones.confirmar')->whereNumber('id');
    }
    // V109F4A: pérdidas especiales sin referencia, contrato cerrado.
    Route::get('/inventario/perdidas-especiales/capacidades',[\App\Http\Controllers\PerdidasEspecialesControlador::class,'capacidades'])->middleware('permiso.rutahd:inventario.operaciones.ver');
    if (\App\Http\Controllers\PerdidasEspecialesControlador::habilitado()) {
        Route::get('/inventario/perdidas-especiales',[\App\Http\Controllers\PerdidasEspecialesControlador::class,'listar'])->middleware('permiso.rutahd:inventario.operaciones.ver');
        Route::get('/inventario/perdidas-especiales/{id}',[\App\Http\Controllers\PerdidasEspecialesControlador::class,'ver'])->middleware('permiso.rutahd:inventario.operaciones.ver')->whereNumber('id');
        Route::get('/inventario/perdidas-especiales/{id}/respaldos/{adjunto}',[\App\Http\Controllers\PerdidasEspecialesControlador::class,'respaldo'])->middleware('permiso.rutahd:inventario.operaciones.ver')->whereNumber(['id','adjunto']);
        Route::post('/inventario/perdidas-especiales/revision',[\App\Http\Controllers\PerdidasEspecialesControlador::class,'revisar'])->middleware(['permiso.rutahd:inventario.operaciones.gestionar','throttle:60,1']);
        Route::post('/inventario/perdidas-especiales',[\App\Http\Controllers\PerdidasEspecialesControlador::class,'crear'])->middleware(['permiso.rutahd:inventario.operaciones.gestionar','throttle:20,1']);
        Route::post('/inventario/perdidas-especiales/{id}/aprobar',[\App\Http\Controllers\PerdidasEspecialesControlador::class,'aprobar'])->middleware('permiso.rutahd:inventario.operaciones.aprobar')->whereNumber('id');
        Route::post('/inventario/perdidas-especiales/{id}/anular',[\App\Http\Controllers\PerdidasEspecialesControlador::class,'anular'])->middleware('permiso.rutahd:inventario.operaciones.anular')->whereNumber('id');
        Route::post('/inventario/perdidas-especiales/{id}/confirmar',[\App\Http\Controllers\PerdidasEspecialesControlador::class,'confirmar'])->middleware('permiso.rutahd:inventario.operaciones.confirmar')->whereNumber('id');
    }
    // V109F6A: revisión tributaria separada de aprobación física.
    if (\App\Http\Controllers\RevisionTributariaPerdidasControlador::habilitado()) {
        Route::get('/inventario/perdidas/{id}/revision-tributaria',[\App\Http\Controllers\RevisionTributariaPerdidasControlador::class,'ver'])->middleware(['permiso.rutahd:inventario.operaciones.ver','permiso.rutahd:inventario.operaciones.revisar_tributaria','throttle:60,1'])->whereNumber('id');
        Route::post('/inventario/perdidas/{id}/revision-tributaria',[\App\Http\Controllers\RevisionTributariaPerdidasControlador::class,'resolver'])->middleware(['permiso.rutahd:inventario.operaciones.ver','permiso.rutahd:inventario.operaciones.revisar_tributaria','throttle:20,1'])->whereNumber('id');
    }
    // V109F5C: recuperación histórica bajo contrato cerrado.
    Route::get('/inventario/recuperaciones-perdidas/capacidades',[\App\Http\Controllers\RecuperacionesPerdidaControlador::class,'capacidades'])->middleware('permiso.rutahd:inventario.operaciones.ver');
    if (\App\Http\Controllers\RecuperacionesPerdidaControlador::habilitado()) {
        Route::get('/inventario/recuperaciones-perdidas/origenes',[\App\Http\Controllers\RecuperacionesPerdidaControlador::class,'origenes'])->middleware(['permiso.rutahd:inventario.operaciones.gestionar','throttle:60,1']);
        Route::get('/inventario/recuperaciones-perdidas/origenes/{kid}',[\App\Http\Controllers\RecuperacionesPerdidaControlador::class,'origen'])->middleware(['permiso.rutahd:inventario.operaciones.gestionar','throttle:60,1'])->whereNumber('kid');
        Route::get('/inventario/recuperaciones-perdidas',[\App\Http\Controllers\RecuperacionesPerdidaControlador::class,'listar'])->middleware('permiso.rutahd:inventario.operaciones.ver');
        Route::get('/inventario/recuperaciones-perdidas/{id}',[\App\Http\Controllers\RecuperacionesPerdidaControlador::class,'ver'])->middleware('permiso.rutahd:inventario.operaciones.ver')->whereNumber('id');
        Route::get('/inventario/recuperaciones-perdidas/{id}/respaldos/{adjunto}',[\App\Http\Controllers\RecuperacionesPerdidaControlador::class,'respaldo'])->middleware('permiso.rutahd:inventario.operaciones.ver')->whereNumber(['id','adjunto']);
        Route::post('/inventario/recuperaciones-perdidas/revision',[\App\Http\Controllers\RecuperacionesPerdidaControlador::class,'revisar'])->middleware(['permiso.rutahd:inventario.operaciones.gestionar','throttle:60,1']);
        Route::post('/inventario/recuperaciones-perdidas',[\App\Http\Controllers\RecuperacionesPerdidaControlador::class,'crear'])->middleware(['permiso.rutahd:inventario.operaciones.gestionar','throttle:20,1']);
        Route::post('/inventario/recuperaciones-perdidas/{id}/aprobar',[\App\Http\Controllers\RecuperacionesPerdidaControlador::class,'aprobar'])->middleware('permiso.rutahd:inventario.operaciones.aprobar')->whereNumber('id');
        Route::post('/inventario/recuperaciones-perdidas/{id}/anular',[\App\Http\Controllers\RecuperacionesPerdidaControlador::class,'anular'])->middleware('permiso.rutahd:inventario.operaciones.anular')->whereNumber('id');
        Route::post('/inventario/recuperaciones-perdidas/{id}/confirmar',[\App\Http\Controllers\RecuperacionesPerdidaControlador::class,'confirmar'])->middleware('permiso.rutahd:inventario.operaciones.confirmar')->whereNumber('id');
    }
    // V109G6A: devoluciones simples bajo contrato cerrado.
    Route::get('/inventario/devoluciones/capacidades',[\App\Http\Controllers\DevolucionesInventarioControlador::class,'capacidades'])->middleware('permiso.rutahd:inventario.operaciones.ver');
    if (\App\Http\Controllers\DevolucionesInventarioControlador::habilitado()) {
        Route::get('/inventario/devoluciones/origenes',[\App\Http\Controllers\DevolucionesInventarioControlador::class,'origenes'])->middleware(['permiso.rutahd:inventario.operaciones.gestionar','throttle:60,1']);
        Route::get('/inventario/devoluciones/origenes/{kid}',[\App\Http\Controllers\DevolucionesInventarioControlador::class,'origen'])->middleware(['permiso.rutahd:inventario.operaciones.gestionar','throttle:60,1'])->whereNumber('kid');
        Route::get('/inventario/devoluciones',[\App\Http\Controllers\DevolucionesInventarioControlador::class,'listar'])->middleware('permiso.rutahd:inventario.operaciones.ver');
        Route::get('/inventario/devoluciones/{id}',[\App\Http\Controllers\DevolucionesInventarioControlador::class,'ver'])->middleware('permiso.rutahd:inventario.operaciones.ver')->whereNumber('id');
        Route::get('/inventario/devoluciones/{id}/respaldos/{adjunto}',[\App\Http\Controllers\DevolucionesInventarioControlador::class,'respaldo'])->middleware('permiso.rutahd:inventario.operaciones.ver')->whereNumber(['id','adjunto']);
        Route::post('/inventario/devoluciones/revision',[\App\Http\Controllers\DevolucionesInventarioControlador::class,'revisar'])->middleware(['permiso.rutahd:inventario.operaciones.gestionar','throttle:60,1']);
        Route::post('/inventario/devoluciones',[\App\Http\Controllers\DevolucionesInventarioControlador::class,'crear'])->middleware(['permiso.rutahd:inventario.operaciones.gestionar','throttle:20,1']);
        Route::post('/inventario/devoluciones/{id}/aprobar',[\App\Http\Controllers\DevolucionesInventarioControlador::class,'aprobar'])->middleware('permiso.rutahd:inventario.operaciones.aprobar')->whereNumber('id');
        Route::post('/inventario/devoluciones/{id}/anular',[\App\Http\Controllers\DevolucionesInventarioControlador::class,'anular'])->middleware('permiso.rutahd:inventario.operaciones.anular')->whereNumber('id');
        Route::post('/inventario/devoluciones/{id}/confirmar',[\App\Http\Controllers\DevolucionesInventarioControlador::class,'confirmar'])->middleware('permiso.rutahd:inventario.operaciones.confirmar')->whereNumber('id');
    }
    Route::get('/inventario/ajustes',[\App\Http\Controllers\AjustesGeneralesControlador::class,'listar'])->middleware('permiso.rutahd:inventario.operaciones.ver');
    Route::get('/inventario/ajustes/{id}',[\App\Http\Controllers\AjustesGeneralesControlador::class,'ver'])->middleware('permiso.rutahd:inventario.operaciones.ver')->whereNumber('id');
    Route::get('/inventario/ajustes/{id}/respaldos/{adjunto}',[\App\Http\Controllers\AjustesGeneralesControlador::class,'respaldo'])->middleware('permiso.rutahd:inventario.operaciones.ver')->whereNumber(['id','adjunto']);
    Route::post('/inventario/ajustes',[\App\Http\Controllers\AjustesGeneralesControlador::class,'crear'])->middleware('permiso.rutahd:inventario.operaciones.gestionar')->middleware('throttle:20,1');
    Route::post('/inventario/ajustes/{id}/aprobar',[\App\Http\Controllers\AjustesGeneralesControlador::class,'aprobar'])->middleware('permiso.rutahd:inventario.operaciones.aprobar')->whereNumber('id');
    Route::post('/inventario/ajustes/{id}/anular',[\App\Http\Controllers\AjustesGeneralesControlador::class,'anular'])->middleware('permiso.rutahd:inventario.operaciones.anular')->whereNumber('id');
    Route::post('/inventario/ajustes/{id}/confirmar',[\App\Http\Controllers\AjustesGeneralesControlador::class,'confirmar'])->middleware('permiso.rutahd:inventario.operaciones.confirmar')->whereNumber('id');
    Route::post('/inventario/ajustes/revision',[\App\Http\Controllers\AjustesGeneralesControlador::class,'revisar'])->middleware('permiso.rutahd:inventario.operaciones.gestionar')->middleware('throttle:60,1');
    Route::get('/inventario/ajustes-rapidos/candidatos',[\App\Http\Controllers\InventarioOperacionesControlador::class,'candidatos'])->middleware('permiso.rutahd:inventario.operaciones.gestionar');
    Route::get('/inventario/ajustes-rapidos/bodegas',[\App\Http\Controllers\InventarioOperacionesControlador::class,'bodegas'])->middleware('permiso.rutahd:inventario.operaciones.gestionar');
    Route::get('/inventario/ajustes-rapidos/origen/{id}',[\App\Http\Controllers\InventarioOperacionesControlador::class,'origen'])->middleware('permiso.rutahd:inventario.operaciones.gestionar')->whereNumber('id');
    Route::get('/inventario/ajustes-rapidos',[\App\Http\Controllers\InventarioOperacionesControlador::class,'listar'])->middleware('permiso.rutahd:inventario.operaciones.ver');
    Route::get('/inventario/ajustes-rapidos/{id}',[\App\Http\Controllers\InventarioOperacionesControlador::class,'ver'])->middleware('permiso.rutahd:inventario.operaciones.ver')->whereNumber('id');
    Route::post('/inventario/ajustes-rapidos',[\App\Http\Controllers\InventarioOperacionesControlador::class,'crear'])->middleware('permiso.rutahd:inventario.operaciones.gestionar')->middleware('throttle:20,1');
    Route::post('/inventario/ajustes-rapidos/{id}/aprobar',[\App\Http\Controllers\InventarioOperacionesControlador::class,'aprobar'])->middleware('permiso.rutahd:inventario.operaciones.aprobar')->whereNumber('id');
    Route::post('/inventario/ajustes-rapidos/{id}/anular',[\App\Http\Controllers\InventarioOperacionesControlador::class,'anular'])->middleware('permiso.rutahd:inventario.operaciones.anular')->whereNumber('id');
    Route::post('/inventario/ajustes-rapidos/{id}/confirmar',[\App\Http\Controllers\InventarioOperacionesControlador::class,'confirmar'])->middleware('permiso.rutahd:inventario.operaciones.confirmar')->whereNumber('id');
    // V66: consultas de compras; sin operaciones de escritura.
    Route::get('/compras-consultas/{modulo}',[\App\Http\Controllers\ComprasConsultasControlador::class,'listar'])
        ->where('modulo','facturas|recepciones|consolidaciones|libro')
        ->middleware('permiso.rutahd:compras.gestionar');
    Route::get('/inventario-consultas/{modulo}',[\App\Http\Controllers\ComprasConsultasControlador::class,'listar'])
        ->where('modulo','stock|kardex')
        ->middleware('permiso.rutahd:inventario.gestionar');
    // V55: Orden de compra y catálogo de estados, con permisos Compras existentes.
    // El estado no se modifica vía PUT: solo cancelación explícita o futura recepción.
    Route::get('/ordenes-compra/proveedores',[OrdenesCompraControlador::class,'proveedores'])
        ->middleware('permiso.rutahd:compras.gestionar');
    Route::get('/ordenes-compra/estados',[OrdenesCompraControlador::class,'estados'])
        ->middleware('permiso.rutahd:compras.gestionar');
    Route::get('/ordenes-compra',[OrdenesCompraControlador::class,'listar'])
        ->middleware('permiso.rutahd:compras.gestionar');
    // Cálculo autorizado sin escrituras; comparte validación exacta con crear/editar.
    Route::post('/ordenes-compra/costos-productos',[OrdenesCompraControlador::class,'costosProductos'])
        ->middleware('permiso.rutahd:compras.gestionar');
    Route::post('/ordenes-compra/calcular',[OrdenesCompraControlador::class,'calcular'])
        ->middleware('permiso.rutahd:compras.gestionar')->middleware('throttle:120,1');
    Route::post('/ordenes-compra',[OrdenesCompraControlador::class,'crear'])
        ->middleware('permiso.rutahd:compras.gestionar')
        ->middleware('throttle:10,1');
    Route::get('/ordenes-compra/{id}',[OrdenesCompraControlador::class,'ver'])
        ->middleware('permiso.rutahd:compras.gestionar')->whereNumber('id');
    Route::put('/ordenes-compra/{id}',[OrdenesCompraControlador::class,'actualizar'])
        ->middleware('permiso.rutahd:compras.gestionar')->whereNumber('id');
    Route::post('/ordenes-compra/{id}/anular',[OrdenesCompraControlador::class,'anular'])
        ->middleware('permiso.rutahd:compras.gestionar')->whereNumber('id');
    Route::post('/ordenes-compra/{id}/reenviar',[OrdenesCompraControlador::class,'reenviar'])
        ->middleware('permiso.rutahd:compras.gestionar')
        ->whereNumber('id');
    Route::get('/ordenes-compra/{id}/pdf',[OrdenesCompraControlador::class,'pdf'])
        ->middleware('permiso.rutahd:compras.gestionar')->whereNumber('id');

    // Vista Mix de productos por proveedor: contar vínculos únicos desde SQL, sin recepciones.
    Route::get('/proveedores/mix',[ProductosProveedoresControlador::class,'mix'])
        ->middleware('permiso.rutahd:compras.gestionar')
        ->middleware('submodulo.rutahd:proveedores_productos,ver');
    Route::get('/catalogos/{catalogo}',[CatalogoComercialControlador::class,'listar']);
    Route::post('/catalogos/{catalogo}',[CatalogoComercialControlador::class,'crear']);
    Route::put('/catalogos/{catalogo}/{id}',[CatalogoComercialControlador::class,'actualizar'])->whereNumber('id');
    Route::delete('/catalogos/{catalogo}/{id}',[CatalogoComercialControlador::class,'eliminar'])->whereNumber('id');
    // CRUD de productos reales. Precio y envase residen en presentaciones_productos,
    // stock se gestiona exclusivamente en Inventario; DELETE es baja lógica.
    Route::get('/productos',[ProductoComercialControlador::class,'listar'])->middleware('permiso.rutahd:productos.gestionar')->middleware('submodulo.rutahd:productos_listado,ver');
    Route::post('/productos',[ProductoComercialControlador::class,'crear'])->middleware('permiso.rutahd:productos.gestionar')->middleware('submodulo.rutahd:productos_listado,gestionar');
    Route::get('/productos/{id}',[ProductoComercialControlador::class,'ver'])->middleware('permiso.rutahd:productos.gestionar')->middleware('submodulo.rutahd:productos_listado,ver')->whereNumber('id');
    Route::put('/productos/{id}',[ProductoComercialControlador::class,'actualizar'])->middleware('permiso.rutahd:productos.gestionar')->middleware('submodulo.rutahd:productos_listado,gestionar')->whereNumber('id');
    Route::delete('/productos/{id}',[ProductoComercialControlador::class,'desactivar'])->middleware('permiso.rutahd:productos.gestionar')->middleware('submodulo.rutahd:productos_listado,gestionar')->whereNumber('id');
    Route::get('/productos/{id}/clasificacion',[ClasificacionProductoControlador::class,'ver'])->middleware('permiso.rutahd:productos.gestionar')->middleware('submodulo.rutahd:productos_listado,ver')->whereNumber('id');
    Route::patch('/productos/{id}/clasificacion',[ClasificacionProductoControlador::class,'guardar'])->middleware('permiso.rutahd:productos.gestionar')->middleware('submodulo.rutahd:productos_listado,gestionar')->whereNumber('id');

    // Fotos de productos - solo JWT con permiso de Productos, sin enlaces públicos.
    Route::get('/productos/{productoId}/fotos',[FotosProductoControlador::class,'listar'])
        ->middleware('permiso.rutahd:productos.gestionar')->middleware('submodulo.rutahd:productos_listado,ver')->whereNumber('productoId');
    Route::get('/productos/{productoId}/fotos/{fotoId}',[FotosProductoControlador::class,'imagen'])
        ->middleware('permiso.rutahd:productos.gestionar')->middleware('submodulo.rutahd:productos_listado,ver')->whereNumber('productoId')->whereNumber('fotoId');
    Route::post('/productos/{productoId}/fotos',[FotosProductoControlador::class,'subir'])
        ->middleware('permiso.rutahd:productos.gestionar')->middleware('submodulo.rutahd:productos_listado,gestionar')
        ->middleware('throttle:12,1')->whereNumber('productoId');
    Route::delete('/productos/{productoId}/fotos/{fotoId}',[FotosProductoControlador::class,'eliminar'])
        ->middleware('permiso.rutahd:productos.gestionar')->middleware('submodulo.rutahd:productos_listado,gestionar')
        ->whereNumber('productoId')->whereNumber('fotoId');

    // Listas de precios: precio base y listas especiales. JWT + autorización backend.
    Route::get('/listas-precios',[ListasPreciosControlador::class,'listar']);
    Route::post('/listas-precios',[ListasPreciosControlador::class,'crear']);
    Route::put('/listas-precios/{id}',[ListasPreciosControlador::class,'actualizar'])->whereNumber('id');
    Route::delete('/listas-precios/{id}',[ListasPreciosControlador::class,'desactivar'])->whereNumber('id');
    Route::get('/productos/{productoId}/precios',[ListasPreciosControlador::class,'detallesProducto'])->whereNumber('productoId');
    Route::put('/productos/{productoId}/precios/{listaId}',[ListasPreciosControlador::class,'guardarDetalle'])
        ->whereNumber('productoId')->whereNumber('listaId');
    Route::delete('/productos/{productoId}/precios/{listaId}',[ListasPreciosControlador::class,'quitarDetalle'])
        ->whereNumber('productoId')->whereNumber('listaId');
    Route::get('/clientes/{clienteId}/lista-precio',[ListasPreciosClientesControlador::class,'listaCliente'])
        ->whereNumber('clienteId');
    Route::put('/clientes/{clienteId}/lista-precio',[ListasPreciosClientesControlador::class,'asignar'])
        ->whereNumber('clienteId');
    Route::get('/ventas/clientes-disponibles',[ListasPreciosClientesControlador::class,'clientesVenta']);
    Route::get('/ventas/productos-disponibles',[ListasPreciosClientesControlador::class,'productosVenta']);
    Route::get('/ventas/precio-cliente',[ListasPreciosClientesControlador::class,'cotizar']);

    // Catálogo de productos de cada proveedor. No modifica inventario, costos históricos ni recepciones.
    Route::get('/proveedores-productos',[ProductosProveedoresControlador::class,'listar'])
        ->middleware('permiso.rutahd:compras.gestionar')->middleware('submodulo.rutahd:proveedores_productos,ver');
    Route::post('/proveedores-productos',[ProductosProveedoresControlador::class,'crear'])
        ->middleware('permiso.rutahd:compras.gestionar')->middleware('submodulo.rutahd:proveedores_productos,gestionar');
    Route::post('/proveedores-productos/lote',[ProductosProveedoresControlador::class,'crearLote'])
        ->middleware('permiso.rutahd:compras.gestionar')
        ->middleware('submodulo.rutahd:proveedores_productos,gestionar')
        ->middleware('throttle:20,1');
    Route::get('/proveedores-productos/{id}',[ProductosProveedoresControlador::class,'ver'])
        ->middleware('permiso.rutahd:compras.gestionar')->middleware('submodulo.rutahd:proveedores_productos,ver')->whereNumber('id');
    Route::put('/proveedores-productos/{id}',[ProductosProveedoresControlador::class,'actualizar'])
        ->middleware('permiso.rutahd:compras.gestionar')->middleware('submodulo.rutahd:proveedores_productos,gestionar')->whereNumber('id');
    Route::delete('/proveedores-productos/{id}',[ProductosProveedoresControlador::class,'desactivar'])
        ->middleware('permiso.rutahd:compras.gestionar')->middleware('submodulo.rutahd:proveedores_productos,gestionar')->whereNumber('id');

    // Cada relación proveedor-producto posee códigos de identificación de compra.
    Route::get('/proveedores-productos/{vinculoId}/codigos-compra',[CodigosBarrasProductoControlador::class,'listarCompra'])
        ->middleware('permiso.rutahd:compras.gestionar')->middleware('submodulo.rutahd:proveedores_productos,ver')->whereNumber('vinculoId');
    Route::post('/proveedores-productos/{vinculoId}/codigos-compra',[CodigosBarrasProductoControlador::class,'crearCompra'])
        ->middleware('permiso.rutahd:compras.gestionar')->middleware('submodulo.rutahd:proveedores_productos,gestionar')->whereNumber('vinculoId');
    Route::put('/proveedores-productos/{vinculoId}/codigos-compra/{id}',[CodigosBarrasProductoControlador::class,'actualizarCompra'])
        ->middleware('permiso.rutahd:compras.gestionar')->middleware('submodulo.rutahd:proveedores_productos,gestionar')->whereNumber('vinculoId')->whereNumber('id');
    Route::delete('/proveedores-productos/{vinculoId}/codigos-compra/{id}',[CodigosBarrasProductoControlador::class,'desactivarCompra'])
        ->middleware('permiso.rutahd:compras.gestionar')->middleware('submodulo.rutahd:proveedores_productos,gestionar')->whereNumber('vinculoId')->whereNumber('id');

    // Venta: producto + tipo EAN/DUN/CODE + código y unidades. Nunca hay proveedor.
    Route::get('/productos/{productoId}/codigos-venta',[CodigosBarrasProductoControlador::class,'listarVenta'])
        ->middleware('permiso.rutahd:productos.gestionar')->middleware('submodulo.rutahd:productos_listado,ver')->whereNumber('productoId');
    Route::post('/productos/{productoId}/codigos-venta',[CodigosBarrasProductoControlador::class,'crearVenta'])
        ->middleware('permiso.rutahd:productos.gestionar')->middleware('submodulo.rutahd:productos_listado,gestionar')->whereNumber('productoId');
    Route::put('/productos/{productoId}/codigos-venta/{id}',[CodigosBarrasProductoControlador::class,'actualizarVenta'])
        ->middleware('permiso.rutahd:productos.gestionar')->middleware('submodulo.rutahd:productos_listado,gestionar')->whereNumber('productoId')->whereNumber('id');
    Route::delete('/productos/{productoId}/codigos-venta/{id}',[CodigosBarrasProductoControlador::class,'desactivarVenta'])
        ->middleware('permiso.rutahd:productos.gestionar')->middleware('submodulo.rutahd:productos_listado,gestionar')->whereNumber('productoId')->whereNumber('id');

    Route::get('/perfiles/gestion',[\App\Http\Controllers\PerfilesArbolControlador::class,'listar']);
    Route::post('/perfiles/gestion',[\App\Http\Controllers\PerfilesArbolControlador::class,'crear'])->middleware('throttle:20,1');
    Route::put('/perfiles/gestion/{id}',[\App\Http\Controllers\PerfilesArbolControlador::class,'actualizar'])->whereNumber('id')->middleware('throttle:20,1');
    Route::get('/perfiles/catalogos',[PerfilesCatalogosControlador::class,'listar']);
    Route::get('/perfiles/usuarios',[PerfilesCatalogosControlador::class,'usuarios']);
    Route::get('/usuarios',[UsuariosControlador::class,'index']);
    Route::post('/usuarios',[UsuariosControlador::class,'crear']);
    Route::put('/usuarios/{id}',[UsuariosControlador::class,'actualizar'])->whereNumber('id');
    Route::delete('/usuarios/{id}',[UsuariosControlador::class,'eliminar'])->whereNumber('id');
    Route::put('/perfiles/usuarios/{id}/rol',[PerfilesCatalogosControlador::class,'asignarPerfil'])->whereNumber('id');
    Route::put('/perfiles/{id}/catalogos',[PerfilesCatalogosControlador::class,'actualizar'])->whereNumber('id');
    Route::get('/perfil',[SesionControlador::class,'perfil']);
    Route::get('/perfil/preferencias',[PreferenciasUsuarioControlador::class,'ver']);
    Route::put('/perfil/preferencias',[PreferenciasUsuarioControlador::class,'guardar']);
    Route::delete('/sesion',[SesionControlador::class,'salir']);
    // Consultas paginadas solo de recursos admitidos y con permiso por rol.
    Route::get('/clientes/tipos-juridicos',[RecursoControlador::class,'tiposJuridicosClientes']);
    Route::get('/recursos/{recurso}',[RecursoControlador::class,'listar']);
    Route::get('/recursos/{recurso}/{id}',[RecursoControlador::class,'ver'])->whereNumber('id');
    // Escrituras permitidas solo para clientes, proveedores y bodegas.
    // Nunca crear/eliminar productos, inventario, ventas u órdenes mediante una ruta genérica.
    Route::post('/recursos/{recurso}',[EntidadesComercialesControlador::class,'crear'])
        ->where('recurso','clientes|proveedores|bodegas');
    Route::put('/recursos/{recurso}/{id}',[EntidadesComercialesControlador::class,'actualizar'])
        ->where('recurso','clientes|proveedores|bodegas')->whereNumber('id');
    Route::delete('/recursos/{recurso}/{id}',[EntidadesComercialesControlador::class,'desactivar'])
        ->where('recurso','clientes|proveedores|bodegas')->whereNumber('id');

    Route::get('/ventas/{id}/detalles',[VentaControlador::class,'detalles'])->middleware('permiso.rutahd:ventas.ver')->whereNumber('id');
    Route::post('/ventas',[VentaControlador::class,'guardar'])->middleware('permiso.rutahd:ventas.gestionar');
    Route::post('/ventas/{id}/preparar-dte',[VentaControlador::class,'prepararDte'])->middleware('permiso.rutahd:ventas.gestionar')->whereNumber('id');

    Route::post('/notas-venta',[NotaVentaControlador::class,'guardar'])->middleware('permiso.rutahd:ventas.gestionar');
    Route::post('/notas-venta/{id}/estado',[NotaVentaControlador::class,'cambiarEstado'])->middleware('permiso.rutahd:ventas.gestionar')->whereNumber('id');
    Route::post('/notas-venta/{id}/pagos',[NotaVentaControlador::class,'abonar'])->middleware('permiso.rutahd:ventas.gestionar')->whereNumber('id');

    Route::post('/inventario/traslados',[InventarioControlador::class,'trasladar'])->middleware('permiso.rutahd:inventario.gestionar');
});
