-- DDL54 candidato: no ejecutar hasta validar y cotejar la estructura productiva.
ALTER TABLE recepcion_detalle
 ADD COLUMN motivo_costo_cero VARCHAR(500) NULL,
 ADD CONSTRAINT chk_hd_rd_motivo_cero CHECK (
   motivo_costo_cero IS NULL OR
   (costo_unitario_neto = 0 AND CHAR_LENGTH(TRIM(motivo_costo_cero)) >= 3)
 );
-- Los históricos con costo cero quedan intactos; no se inventa un motivo.
