-- Ruta H&D V109G11D / DDL52 candidato. Aplicación productiva exclusivamente manual.
-- Verificar previamente estructura, índices y tipos reales de las dos tablas padre.
-- Los tres bloques son independientes: no repetir uno ya aplicado.
ALTER TABLE productos_proveedores
 ADD UNIQUE KEY uq_hd_pp_id_producto (id, producto_id);

ALTER TABLE presentaciones_productos
 ADD UNIQUE KEY uq_hd_pres_id_producto (id, producto_id);

CREATE TABLE productos_proveedores_presentaciones (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 producto_proveedor_id BIGINT UNSIGNED NOT NULL,
 producto_id BIGINT UNSIGNED NOT NULL,
 presentacion_id BIGINT UNSIGNED NOT NULL,
 codigo_comercial VARCHAR(80) NULL,
 preferente TINYINT(1) NOT NULL DEFAULT 0,
 activo TINYINT(1) NOT NULL DEFAULT 1,
 vinculo_preferente BIGINT UNSIGNED GENERATED ALWAYS AS
   (CASE WHEN activo = 1 AND preferente = 1 THEN producto_proveedor_id ELSE NULL END) PERSISTENT,
 creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY (id),
 UNIQUE KEY uq_hd_ppp_vinculo_pres (producto_proveedor_id, presentacion_id),
 UNIQUE KEY uq_hd_ppp_preferente (vinculo_preferente),
 KEY ix_hd_ppp_vinculo_producto (producto_proveedor_id, producto_id),
 KEY ix_hd_ppp_pres_producto (presentacion_id, producto_id),
 CONSTRAINT fk_hd_ppp_vinculo_producto FOREIGN KEY (producto_proveedor_id, producto_id)
   REFERENCES productos_proveedores (id, producto_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT fk_hd_ppp_pres_producto FOREIGN KEY (presentacion_id, producto_id)
   REFERENCES presentaciones_productos (id, producto_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT chk_hd_ppp_flags CHECK (activo IN (0,1) AND preferente IN (0,1)),
 CONSTRAINT chk_hd_ppp_codigo CHECK (codigo_comercial IS NULL OR CHAR_LENGTH(TRIM(codigo_comercial)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Sin semillas. No inferir que la presentación existente es la acordada con el proveedor.
-- No copiar costos, precios, factores ni códigos de barras a la pivote.
