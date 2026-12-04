-- DDL53 candidato: solo después de validar y cotejar estructura real.
-- No modificar históricos. Si el CHECK falla, detener y auditar.
ALTER TABLE recepcion_detalle
 ADD COLUMN motivo_rechazo VARCHAR(500) NULL,
 ADD CONSTRAINT chk_hd_rd_rechazo_entrega CHECK (
   cantidad_recibida >= 0 AND cantidad_aceptada >= 0 AND cantidad_rechazada >= 0
   AND cantidad_recibida = cantidad_aceptada + cantidad_rechazada
   AND ((cantidad_rechazada = 0 AND motivo_rechazo IS NULL)
     OR (cantidad_rechazada > 0 AND motivo_rechazo IS NOT NULL AND CHAR_LENGTH(TRIM(motivo_rechazo)) >= 3))
 );
