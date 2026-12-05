-- V109 cierre transporte externo. CANDIDATO, no ejecutar automáticamente.
-- Cotejado contra exportación 2026-12-05 posterior DDL52/53/54.
-- Los traslados existentes conservan su alcance interno. No generar DTE.
ALTER TABLE inventario_traspasos
    ADD COLUMN alcance_traslado ENUM('INTERNO','EXTERNO') NOT NULL DEFAULT 'INTERNO',
    ADD CONSTRAINT chk_hd_tr_ambito_externo CHECK (
        alcance_traslado = 'INTERNO' OR
        (modalidad = 'DESPACHO_RECEPCION' AND guia_despacho_id IS NULL)
    );

CREATE TABLE inventario_traspasos_documentos_externos (
    traspaso_id BIGINT UNSIGNED NOT NULL,
    operacion_id BIGINT UNSIGNED NOT NULL,
    rut_emisor VARCHAR(12) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    folio BIGINT UNSIGNED NOT NULL,
    fecha_emision DATE NOT NULL,
    snapshot_documental LONGTEXT NOT NULL,
    documento_pdf MEDIUMBLOB NOT NULL,
    documento_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    consulta_pdf MEDIUMBLOB NOT NULL,
    consulta_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    contrato_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    creado_por BIGINT UNSIGNED NOT NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revisado_por BIGINT UNSIGNED NULL,
    revisado_en DATETIME NULL,
    PRIMARY KEY (traspaso_id),
    UNIQUE KEY uq_hd_tr_ext_op (operacion_id),
    UNIQUE KEY uq_hd_tr_ext_folio (rut_emisor, folio),
    KEY ix_hd_tr_ext_creador (creado_por),
    KEY ix_hd_tr_ext_revisor (revisado_por),
    CONSTRAINT fk_hd_tr_ext_traspaso FOREIGN KEY (traspaso_id) REFERENCES inventario_traspasos (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_hd_tr_ext_op FOREIGN KEY (operacion_id) REFERENCES inventario_operaciones (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_hd_tr_ext_creador FOREIGN KEY (creado_por) REFERENCES usuarios (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_hd_tr_ext_revisor FOREIGN KEY (revisado_por) REFERENCES usuarios (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT chk_hd_tr_ext_folio CHECK (folio > 0),
    CONSTRAINT chk_hd_tr_ext_snapshot CHECK (JSON_VALID(snapshot_documental)),
    CONSTRAINT chk_hd_tr_ext_pdf CHECK (
        OCTET_LENGTH(documento_pdf) BETWEEN 8 AND 1048576
        AND OCTET_LENGTH(consulta_pdf) BETWEEN 8 AND 1048576
        AND documento_sha256 <> consulta_sha256
    ),
    CONSTRAINT chk_hd_tr_ext_revision CHECK (
        (revisado_por IS NULL AND revisado_en IS NULL)
        OR (revisado_por IS NOT NULL AND revisado_en IS NOT NULL AND revisado_por <> creado_por)
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
