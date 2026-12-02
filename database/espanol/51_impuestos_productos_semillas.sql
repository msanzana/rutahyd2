-- DML51 manual. Catálogo de 33 códigos principales y 7 alternativas de retención total.
-- SII DTE 2.5 (2026-02), sección 4, páginas 51-54:
-- https://www.sii.cl/factura_electronica/factura_mercado/formato_dte_202602.pdf
-- Combustibles: https://www.sii.cl/preguntas_frecuentes/impuestos_mensuales/001_130_0739.htm
-- Valores referenciales, no liquidan impuestos. No asigna ningún producto.
INSERT INTO impuestos (codigo_sii,codigo_sii_retencion_total,nombre,familia,calculo,valor_referencia,unidad_referencia,asignable_producto,grupo_excluyente,observacion) VALUES
(14,NULL,'IVA margen comercial','MARGEN','DOCUMENTAL',NULL,NULL,0,NULL,'Concepto documental; no se suma como impuesto de producto.'),
(15,NULL,'IVA retenido total','RETENCION','TOTAL_IVA',NULL,NULL,0,NULL,'Depende de factura de compra y calidad tributaria.'),
(17,NULL,'Anticipo IVA faenamiento de carne','ANTICIPO_IVA','PORCENTAJE',5,'PORCENTAJE',1,NULL,'Base especial de faenamiento; verificar régimen.'),
(18,NULL,'Anticipo IVA carne','ANTICIPO_IVA','PORCENTAJE',5,'PORCENTAJE',1,NULL,'Sujeto a régimen de anticipo.'),
(19,NULL,'Anticipo IVA harina','ANTICIPO_IVA','PORCENTAJE',12,'PORCENTAJE',1,NULL,'Sujeto a régimen de anticipo.'),
(23,NULL,'Adicional artículos suntuarios','ADICIONAL','PORCENTAJE',15,'PORCENTAJE',1,NULL,'DL 825 art. 37 letras a, b, c; verificar hecho gravado.'),
(24,NULL,'ILA destilados y licores','ADICIONAL','PORCENTAJE',31.5,'PORCENTAJE',1,'ILA','DL 825 art. 42 b; depende de operación y contribuyente.'),
(25,NULL,'ILA vinos','ADICIONAL','PORCENTAJE',20.5,'PORCENTAJE',1,'ILA','DL 825 art. 42 c; depende de operación y contribuyente.'),
(26,NULL,'ILA cervezas y otras bebidas alcohólicas','ADICIONAL','PORCENTAJE',20.5,'PORCENTAJE',1,'ILA','DL 825 art. 42 c; depende de operación y contribuyente.'),
(27,NULL,'ILA bebidas analcohólicas tasa general','ADICIONAL','PORCENTAJE',10,'PORCENTAJE',1,'ILA','DL 825 art. 42 a; no acumular con 271.'),
(271,NULL,'ILA bebidas altas en azúcar','ADICIONAL','PORCENTAJE',18,'PORCENTAJE',1,'ILA','DL 825 art. 42 a inciso segundo; no acumular con 27.'),
(28,NULL,'Específico diésel','ESPECIFICO','UTM_VARIABLE',1.5,'UTM_M3',1,'COMBUSTIBLE','Componente base; verificar componente variable, UTM, volumen y derecho a crédito.'),
(30,301,'Retención IVA legumbres','RETENCION','PORCENTAJE',10,'PORCENTAJE',1,NULL,'Tasa referencial DTE; depende del agente y operación.'),
(31,NULL,'Retención IVA productos silvestres','RETENCION','TOTAL_IVA',NULL,NULL,1,NULL,'Retención total cuando corresponda.'),
(32,321,'Retención IVA ganado','RETENCION','PORCENTAJE',8,'PORCENTAJE',1,NULL,'Tasa referencial DTE; verificar agente y operación.'),
(33,331,'Retención IVA madera','RETENCION','PORCENTAJE',8,'PORCENTAJE',1,NULL,'Tasa referencial DTE; verificar agente y operación.'),
(34,341,'Retención IVA trigo','RETENCION','PORCENTAJE',4,'PORCENTAJE',1,NULL,'Tasa referencial DTE; verificar agente y operación.'),
(35,NULL,'Específico gasolina automotriz','ESPECIFICO','UTM_VARIABLE',6,'UTM_M3',1,'COMBUSTIBLE','Componente base; verificar componente variable, UTM y volumen.'),
(36,361,'Retención IVA arroz','RETENCION','PORCENTAJE',10,'PORCENTAJE',1,NULL,'Tasa referencial DTE; verificar agente y operación.'),
(37,371,'Retención IVA hidrobiológicos','RETENCION','PORCENTAJE',10,'PORCENTAJE',1,NULL,'Tasa referencial DTE; verificar agente y operación.'),
(38,NULL,'Retención IVA chatarra','RETENCION','TOTAL_IVA',NULL,NULL,1,NULL,'Retención total cuando corresponda.'),
(39,NULL,'Retención IVA PPA','RETENCION','TOTAL_IVA',NULL,NULL,0,NULL,'Concepto especial; requiere validación documental.'),
(41,NULL,'Retención IVA construcción','RETENCION','TOTAL_IVA',NULL,NULL,0,NULL,'Concepto especial; requiere validación documental.'),
(44,NULL,'Adicional otras especies art. 37','ADICIONAL','PORCENTAJE',15,'PORCENTAJE',1,NULL,'Verificar primera venta y especie legal.'),
(45,NULL,'Adicional pirotecnia','ADICIONAL','PORCENTAJE',50,'PORCENTAJE',1,NULL,'Verificar primera venta.'),
(46,NULL,'Retención IVA oro','RETENCION','TOTAL_IVA',NULL,NULL,1,NULL,'Retención total cuando corresponda.'),
(47,NULL,'Retención IVA cartones','RETENCION','TOTAL_IVA',NULL,NULL,1,NULL,'Retención total cuando corresponda.'),
(48,481,'Retención IVA frambuesas','RETENCION','PORCENTAJE',14,'PORCENTAJE',1,NULL,'Tasa referencial DTE; verificar alcance de cambio de sujeto.'),
(49,NULL,'Factura de compra sin retención','DOCUMENTAL','PORCENTAJE',0,'PORCENTAJE',0,NULL,'Caso documental especial, no asignar a producto.'),
(50,NULL,'IVA margen instrumentos de prepago','MARGEN','DOCUMENTAL',NULL,NULL,0,NULL,'Concepto documental.'),
(51,NULL,'Específico GNC vehicular','ESPECIFICO','UTM_VARIABLE',1.93,'UTM_1000M3',1,'COMBUSTIBLE','Componente base por 1000 m3; verificar componente variable.'),
(52,NULL,'Específico GLP vehicular','ESPECIFICO','UTM_VARIABLE',1.4,'UTM_M3',1,'COMBUSTIBLE','Componente base por m3; verificar componente variable.'),
(53,NULL,'Retención suplementeros','RETENCION','PORCENTAJE',0.5,'PORCENTAJE',1,NULL,'Base especial precio venta público; art. 74 N°5 LIR.');
