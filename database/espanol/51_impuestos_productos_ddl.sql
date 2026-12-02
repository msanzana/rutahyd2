-- DDL51 V109G11C: ejecutar manualmente por el titular en phpMyAdmin.
-- Previo respaldo y verificacion de ausencia de ambas tablas, productos.id BIGINT UNSIGNED/InnoDB.
CREATE TABLE impuestos (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 codigo_sii SMALLINT UNSIGNED NOT NULL,
 codigo_sii_retencion_total SMALLINT UNSIGNED NULL,
 nombre VARCHAR(160) NOT NULL,
 familia ENUM('ADICIONAL','ANTICIPO_IVA','RETENCION','ESPECIFICO','MARGEN','DOCUMENTAL') NOT NULL,
 calculo ENUM('PORCENTAJE','TOTAL_IVA','UTM_VARIABLE','DOCUMENTAL') NOT NULL,
 valor_referencia DECIMAL(12,6) NULL,
 unidad_referencia ENUM('PORCENTAJE','UTM_M3','UTM_1000M3') NULL,
 asignable_producto TINYINT(1) NOT NULL DEFAULT 1,
 grupo_excluyente VARCHAR(40) NULL,
 observacion VARCHAR(400) NOT NULL,
 fuente_version VARCHAR(40) NOT NULL DEFAULT 'SII DTE 2.5 2026-02',
 activo TINYINT(1) NOT NULL DEFAULT 1,
 creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_impuestos_codigo_sii(codigo_sii),
 UNIQUE KEY uq_impuestos_codigo_total(codigo_sii_retencion_total)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE productos_impuestos (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 producto_id BIGINT UNSIGNED NOT NULL,
 impuesto_id BIGINT UNSIGNED NOT NULL,
 activo TINYINT(1) NOT NULL DEFAULT 1,
 creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_producto_impuesto(producto_id,impuesto_id),
 KEY ix_pi_impuesto(impuesto_id),
 CONSTRAINT fk_pi_producto FOREIGN KEY(producto_id) REFERENCES productos(id) ON DELETE RESTRICT,
 CONSTRAINT fk_pi_impuesto FOREIGN KEY(impuesto_id) REFERENCES impuestos(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
