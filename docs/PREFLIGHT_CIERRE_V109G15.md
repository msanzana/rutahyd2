# V109G15 — Preparación de publicación y bloqueo de activación
## Referencias
Base Git publicada G8: backend 1a0b28a972c09bf5f18d27e3cf045ea2d30abf4a; frontend 23a20c2104be39c99ddf29857fb11d081bc9d601. No equivale a cotejar bytes actuales del hosting. Candidato backend db3f1faf7c147607e0dfc8d7a6720a4682c55393, frontend 5608ee5e5e926c7b3c1810e653d8cf422699d1c6. Inventario Git deployment/v109g15-inventario-candidato.json: 27 archivos operativos backend y 7 frontend; excluir tests, docs, workflow, SQL y secretos; index.html solo reconciliar etiquetas script sobre índice remoto verificado. No publicar todavía.
## Validación nueva
Dos procesos independientes, barrera común y conexiones MariaDB diferentes. Compra base S1 4@400, dos confirmaciones paralelas S1 4@600 y S2 8@800; verificar continuidad secuencial de CPP y saldo final 8 por bodega, CPP650. Confirmación duplicada simultánea S2 2@650 debe producir un movimiento/libro único. Kernel HTTP real con JWT sintéticos: 401 sin token/revocado, 403 permiso revocado, 404 documento/PDF ajeno, 200 propio. Intento de traspaso entre sucursales debe fallar sin escritura (no acredita operación real). CI pendiente. No repetir G14 sin delta.
## Datos requeridos (solo lectura)
Exportación SQL personalizada solo estructura de productos_proveedores, presentaciones_productos, recepcion_detalle. Sin datos, sin CREATE DATABASE/USE/DROP. Confirmar existencia del pivote:
```sql
SHOW TABLES LIKE 'productos_proveedores_presentaciones';
SELECT COUNT(*) AS lineas,
 COALESCE(SUM(CASE WHEN cantidad_recibida IS NULL OR cantidad_aceptada IS NULL OR cantidad_rechazada IS NULL
 OR cantidad_recibida < 0 OR cantidad_aceptada < 0 OR cantidad_rechazada < 0
 OR cantidad_recibida <> cantidad_aceptada + cantidad_rechazada THEN 1 ELSE 0 END),0) AS distribucion_inconsistente,
 COALESCE(SUM(CASE WHEN cantidad_rechazada > 0 THEN 1 ELSE 0 END),0) AS rechazos_historicos,
 COALESCE(SUM(CASE WHEN costo_unitario_neto = 0 THEN 1 ELSE 0 END),0) AS costos_cero_historicos
FROM recepcion_detalle;
```
No INFORMATION_SCHEMA, no reparar históricos automáticamente. DDL52/53/54 solo tras cotejo real de tipos, motores, índices y CHECK, respaldo y decisión frente a históricos, ejecución manual titular. Si existe pivote, exportar también su estructura, no recrear. DDL50/51 ya informados no repetir.
## Barreras
No habilitar compras_multisucursal (ContextoCompras también utilizado fuera Compras) ni AISLAMIENTO_COMPLETO selector. El controlador TraspasosInventarioControlador exige ambas bodegas en la misma sucursal, sus rutas operativas y consultas deben rediseñarse para origen/destino separados: despacho autorizado origen, recepción y aprobación destino; segregar usuarios, auditoría por etapa, Kardex atribuido a bodega real, conteo global tránsito interno una vez y sin liberar tránsito compra. Probar rechazo de inmediato intersucursal, reintentos, parciales, anulaciones y cambios CPP; no inventar contrato. Pendiente liquidación impuestos adicionales, guía/factura, cuarentena y casos documentales cero no autorizados, aceptación política costo cero, HTTP/DOM integral, compatibilidad de todos lectores legados, segundo usuario G9 y custodia respaldos. Publicación protegida exige lectura remota, manifest allowlist/hash, backup cifrado y recuperación, verificación post-deploy y guardas cerradas; inspección posterior con datos sintéticos en entorno aislado y pruebas de solo lectura productiva. 
