# V109G11D — Presentaciones comerciales por proveedor
## Contrato
DDL52 agrega dos índices únicos sobre identidad ya existente y una pivote. producto_id se replica exclusivamente para garantizar por dos FK compuestas que ambos padres pertenecen al mismo producto. El código comercial opcional es del contrato de presentación y no reemplaza códigos de barras ni codigo_proveedor_producto. Una preferente activa por vínculo mediante índice único de columna generada. Ninguna preferencia automática. Baja lógica; un vínculo por presentación; no borrar historial.
## Integración pendiente
- Mantener presentación técnica principal y reglas de IVA/precios actuales. Auditar todos los lectores legados que usan primera presentación antes de habilitar altas múltiples. No reasignar ni editar la unidad base histórica; no usar nuevos IDs como stock independiente.
- Crear CRUD de presentaciones comerciales con validación decimal exacta, identidad y nombre, selección activa, proteger cambios en factores/estados usados, preservar snapshots y referencias históricas.
- CRUD proveedor: administrar varias presentaciones dentro del contrato, código y preferencia; bloquear escritura sobre relación/producto/presentación no activos, validar permisos existentes, transacción y concurrencia; no duplicar costo base.
- OC: recuperar opciones activas del proveedor, sugerir solo preferente configurada, comprobar vínculo en servidor para nuevos snapshots. Contratos sin configuración conservan modo base; no inferir preferencia. Recepción recupera snapshot OC; no reinterpretar por catálogo. Ediciones históricas conservan factor y nombre.
- Impuestos G11C: integración y pruebas CRUD/DOM pendientes; no cálculo tributario. No cambiar guardas compras_unidades/productos_impuestos.
## Pruebas y publicación
DDL52 candidato, CI aislado primero. Previo DDL manual confirmar tipos/índices mediante exportación estructura de productos_proveedores y presentaciones_productos; no INFORMATION_SCHEMA. No ejecutar si algún bloque ya existe. Sin datos ni DML inicial. Pruebas integrales y publicación protegida posteriores. No abrir devoluciones por falta de segundo usuario autorizado.
