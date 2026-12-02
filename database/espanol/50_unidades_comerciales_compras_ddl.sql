-- V109G11: PROPUESTA ADITIVA. NO EJECUTAR hasta cotejar SHOW COLUMNS y respaldo.
-- Solo titular en phpMyAdmin. No reinterpreta presentaciones históricas.
ALTER TABLE detalles_ordenes_compra
 ADD COLUMN presentacion_compra_id BIGINT UNSIGNED NULL,
 ADD COLUMN factor_compra_snapshot DECIMAL(15,3) NULL,
 ADD COLUMN nombre_presentacion_compra_snapshot VARCHAR(150) NULL,
 ADD COLUMN cantidad_documentada_comercial DECIMAL(9,3) NULL,
 ADD COLUMN costo_comercial DECIMAL(15,4) NULL,
 ADD CONSTRAINT chk_hd_oc_unidad_comercial CHECK (
 (presentacion_compra_id IS NULL AND factor_compra_snapshot IS NULL AND nombre_presentacion_compra_snapshot IS NULL AND cantidad_documentada_comercial IS NULL AND costo_comercial IS NULL)
 OR
 (presentacion_compra_id IS NOT NULL AND presentacion_compra_id>0 AND factor_compra_snapshot IS NOT NULL AND factor_compra_snapshot>0 AND nombre_presentacion_compra_snapshot IS NOT NULL AND CHAR_LENGTH(TRIM(nombre_presentacion_compra_snapshot))>0 AND cantidad_documentada_comercial IS NOT NULL AND cantidad_documentada_comercial>0 AND costo_comercial IS NOT NULL AND costo_comercial>0 AND cantidad=cantidad_documentada_comercial*factor_compra_snapshot AND costo_comercial=costo_unitario_neto*factor_compra_snapshot)
 );

ALTER TABLE recepcion_detalle
 ADD COLUMN presentacion_compra_id BIGINT UNSIGNED NULL,
 ADD COLUMN factor_compra_snapshot DECIMAL(15,3) NULL,
 ADD COLUMN nombre_presentacion_compra_snapshot VARCHAR(150) NULL,
 ADD COLUMN cantidad_documentada_comercial DECIMAL(9,3) NULL,
 ADD COLUMN cantidad_recibida_comercial DECIMAL(9,3) NULL,
 ADD COLUMN costo_comercial DECIMAL(15,4) NULL,
 ADD CONSTRAINT chk_hd_rd_unidad_comercial CHECK (
 (presentacion_compra_id IS NULL AND factor_compra_snapshot IS NULL AND nombre_presentacion_compra_snapshot IS NULL AND cantidad_documentada_comercial IS NULL AND cantidad_recibida_comercial IS NULL AND costo_comercial IS NULL)
 OR
 (presentacion_compra_id IS NOT NULL AND presentacion_compra_id>0 AND factor_compra_snapshot IS NOT NULL AND factor_compra_snapshot>0 AND nombre_presentacion_compra_snapshot IS NOT NULL AND CHAR_LENGTH(TRIM(nombre_presentacion_compra_snapshot))>0 AND cantidad_documentada_comercial IS NOT NULL AND cantidad_documentada_comercial>0 AND cantidad_recibida_comercial IS NOT NULL AND cantidad_recibida_comercial>=0 AND costo_comercial IS NOT NULL AND costo_comercial>=0 AND cantidad_documentada=cantidad_documentada_comercial*factor_compra_snapshot AND cantidad_recibida=cantidad_recibida_comercial*factor_compra_snapshot AND costo_comercial=costo_unitario_neto*factor_compra_snapshot)
 );
