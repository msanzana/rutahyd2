# Reglas operativas obligatorias — Ruta H&D V2
Fecha: 2026-11-22 (Chile)
Origen: instrucción expresa del titular del proyecto.

## Herramientas
- **Firecrawl está prohibido** en Ruta H&D V2: no utilizar Firecrawl, Hangar, su MCP, agentes, scraper, navegador ni funciones relacionadas. La integración Firecrawl de ChatGPT fue desinstalada por solicitud del titular el 2026-11-22.
- Para código, auditoría de revisiones y despliegues autorizados, utilizar GitHub y los mecanismos de CI/CD ya documentados. No habilitar herramientas de acceso alternativas que violen la restricción anterior.

## Base de datos
- Toda modificación del esquema de MariaDB/MySQL se entrega **exclusivamente como DDL SQL**, para ejecución en **phpMyAdmin** por el titular o mediante el administrador remoto controlado expresamente autorizado, conforme a la excepción del 05-12-2026 al final de estas reglas.
- No ejecutar migraciones Laravel, ALTER/CREATE/DROP automáticos, SQL de escritura por conectores, ni cambios de estructura por navegador remoto, APIs, scripts o CI/CD.
- El titular puede ejecutar el DDL en phpMyAdmin y comunicar el resultado, o autorizar su ejecución mediante el administrador remoto controlado. La confirmación del titular cuenta como declaración de ejecución; no equivale a auditoría independiente del esquema. La ejecución remota exige evidencia previa y posterior real.
- Conservar reglas de respaldo, no publicar credenciales, y no ejecutar SQL de escritura en producción para pruebas.

## Continuidad y UX
- Reutilizar pruebas anteriores exitosas y verificar únicamente deltas o regresiones justificadas. No repetir pruebas por rutina.
- Interfaz corporativa violeta, **compacta, densa y legible**, con mayor información visible, sin reducir accesibilidad, objetivos táctiles ni adaptación móvil.
- Producto: preservar la especificación de cálculo de margen/precios del formulario y encabezados ordenables, clasificaciones, etiquetas de precios y códigos del listado.
- DDL25 `productos_fotos`: el titular declara haberlo ejecutado el 2026-11-22. Verificación independiente pendiente.
- Prohibido presentar como publicada una modificación por el solo hecho de estar en GitHub o de superar pruebas simuladas: exigir evidencia de despliegue y revisión del sitio real.

## Regla de paginación transversal — 2026-11-22
- Todos los listados de registros y elementos del proyecto muestran **máximo 25 registros visibles por página** con controles de anterior/siguiente cuando corresponda.
- Para módulos con API paginada, solicitar páginas reales de máximo 25 sin fingir paginación global de resultados parciales.
- Para catálogos y relaciones ya cargados íntegramente, paginación local de 25 conservando filtros y acceso a los registros siguientes.
- No ocultar ni eliminar registros a causa de la paginación; ventas y listados conservan sus totales y permisos. Fotografías: 25 miniaturas por página sin impedir que la imagen grande recorra las N fotos.

## Regla de interruptores (switches) corporativos — 2026-11-22
- Todos los controles visibles de tipo activado/desactivado que antes utilizaban una casilla se presentan como **switches compactos violetas** en el frontend Ruta H&D V2, manteniendo legibilidad y adaptación móvil.
- Mantener comportamiento nativo del control de formulario, estado checked, navegación por teclado, foco visible y tratamiento de disabled; no alterar semánticas de campos de selección múltiple donde implique romper permisos o relaciones.
- Conservar el switch temático oscuro existente, sin duplicarlo.

## Regla visual de paginación y checkboxes — 2026-11-22
- Las páginas del sistema deben representarse con **números en círculos**; la página actual lleva el **violeta corporativo** como fondo y contraste legible, marcado con `aria-current=page`.
- Mantener Anterior/Siguiente, puntos suspensivos para secuencias extensas y máximo 25 registros por página. La navegación remota siempre debe consultar el número de página real en Laravel, sin reutilizar filas de otra página.
- Los checkboxes de selección múltiple (p. ej., permisos Ver/Gestionar) muestran esquinas suavemente **redondeadas**, marca de verificación legible, foco accesible y soporte de teclado. Los activadores binarios independientes mantienen sus switches corporativos.
- Interfaces compactas y responsive, con contraste violeta y estados deshabilitado/foco perceptibles.

## Regla de estados, tooltips y precios — v34
- **No presentar botones Eliminar/Borrar en tablas de registros.** Usar switches compactos de estado (activar/desactivar) únicamente cuando existe operación reversible respaldada por Laravel; confirmar la desactivación, revertir visualmente ante error y preservar historial. No exponer por accidente rutas destructivas al usuario. La galería de fotografías mantiene su administración independiente y requiere confirmación al eliminar una foto.
- Respetar registros protegidos: administradores, Lista Base y clasificaciones tributarias invariantes no se desactivan mediante switches.
- Los botones de guardado se titulan «Guardar» (sin «en MySQL»); en fichas de Producto usar «Precio» como encabezado visual sin alterar el significado tributario del valor almacenado.
- En Productos, etiquetas de precios por lista y códigos de barras aparecen en pila vertical dentro de cada celda; el ancho de la tabla se ajusta al contenido con desplazamiento horizontal adaptable.
- Tooltips de acciones con texto personalizado **debajo del botón**, portados fuera de tablas para evitar recortes por overflow o columnas sticky; navegación por teclado con foco visible.
- Los listados no deben exhibir avisos tecnológicos persistentes como «CRUD real con JWT» o «Producto actualizado en MariaDB»; los mensajes de error sí deben conservarse.
- El switch de activo en Lista de precios utiliza diseño violeta compacto específico (42 × 24 px) que prevalece sobre reglas genéricas de inputs.

## Regla de navegación global y paginación doble — v35 (2026-11-22)
- En todos los módulos de mantenimiento de ítems, los botones **Nuevo/Nueva/Crear/Asociar** destinados a altas de registros van **a la derecha del toolbar del listado**, antes de la tabla; filtros y búsqueda quedan a la izquierda. La ubicación se conserva en vista móvil.
- Cuando existan varias páginas, se presenta un **paginador numérico circular arriba y otro abajo** de la lista, compartiendo página seleccionada, número de registros y límite de 25 por página. No sustituir paginación remota por segmentación local de una página ya cargada.
- Al hacer clic en una flecha o número de cualquiera de los dos paginadores, navegar a la página elegida y **desplazar la vista a la parte superior**. El scroll respeta preferencia de movimiento reducido.
- Al iniciar sesión o al restaurarla, todos los **submenús principales parten contraídos** (Administración, Productos, Proveedores) y el menú móvil se cierra. Solo las interacciones del usuario los expanden nuevamente.
- Sobre el menú oficial incluir un **buscador compacto de opciones y subopciones**, tolerante a tildes y palabras omitidas, con búsqueda por varios términos y navegación de teclado. Construir resultados desde las opciones oficiales y filtrarlos por permisos JWT/ACL; nunca mostrar opciones ocultas por permisos ni inventar rutas.
- Mantener paleta violeta, densidad legible, accesibilidad y responsive. Firecrawl continúa prohibido; para cambios de esquema solo DDL en phpMyAdmin, manual o remoto controlado según excepción del 05-12-2026.

## Regla de costo promedio ponderado en Productos — V37 (2026-11-22)
- El producto mantiene `costo_neto` comercial editable; a su lado aparece `costo_promedio_ponderado` como campo **solo lectura** y con diseño corporativo responsive.
- La ficha de consulta también expone el costo promedio junto al costo neto, sin recalcularlo en frontend.
- DDL28 `database/espanol/28_costo_promedio_ponderado_productos_ddl.sql` crea la columna `DECIMAL(15,4) NOT NULL DEFAULT 0.0000`. Los productos existentes y futuros parten en 0 hasta la implementación de recepciones.
- Prohibido aceptar `costoPromedioPonderado` en POST/PUT de Productos; la actualización automática corresponderá a la futura recepción de mercadería y su metodología de costo/stock, que **NO está implementada** en V37.
- Regla histórica DDL28: ejecución en phpMyAdmin con respaldo previo; la excepción de ejecución remota controlada del 05-12-2026 rige para cambios futuros. No anunciar valor persistente en producción ni publicar funcionalidad como completa antes de confirmar DDL28 y despliegue del API compatible.


## Regla obligatoria de seguimiento y cierre de despliegues — V68 (2026-11-24)
- Cada despliegue autorizado debe seguirse desde el disparo del workflow GitHub Actions hasta su resultado terminal, dentro de la sesión de trabajo y mientras las herramientas lo permitan. Registrar ID, enlace, rama y commit exactos; consultar periódicamente el estado de la ejecución y sus jobs/steps. No dar por terminada una tarea solo por haber subido el código o generado el workflow.
- Revisar el feedback real de ejecución: validaciones nuevas pertinentes, respaldo, FTPS, cotejo de bytes, comprobación del sitio y protección JWT, y estado del rollback según corresponda. Si falla, identificar la etapa y revisar logs relevantes sin exponer secretos; verificar restauración y corregir únicamente la causa, evitando despliegues duplicados o concurrentes. No repetir pruebas exitosas ni versiones anteriores por rutina.
- Solo declarar «publicado y verificado técnicamente» cuando el workflow concluya SUCCESS y exista evidencia de las comprobaciones previstas. Separar siempre verificación técnica de aceptación funcional autenticada y de funcionalidades todavía pendientes.
- Si el workflow continúa en cola o ejecución al alcanzarse el límite operativo de la sesión, informar su estado exacto, enlace e hitos pendientes; nunca afirmar éxito, prometer seguimiento en segundo plano sin automatización autorizada ni iniciar otra publicación mientras exista una ejecución activa. Retomar la misma ejecución por su ID en la siguiente revisión.
- Incorporar al diario de continuidad el resultado final comprobado, enlace de la ejecución, alcance real, respaldo/rollback y pendientes, de modo que la siguiente sesión no repita trabajo terminado.

## Regla obligatoria de recepción directa e inventario — V95 (2026-11-25)
- Confirmación expresa del titular: una recepción directa (única, completa, cuadrada y sin consolidación) ingresa inmediatamente al stock disponible y aumenta la existencia física una sola vez. No genera entrada ni transferencia a tránsito, ni exige consolidación.
- En la misma transacción se actualiza CPP según V77, costo de entrada, Kardex de ENTRADA_DIRECTA con tipo documental y folio original, libro de compras y estado RECEPCIONADA de la OC.
- Recepciones parciales, múltiples vigentes o descuadradas mantienen tránsito hasta consolidación; ésta libera tránsito a disponible sin incrementar nuevamente el físico. Reservas de venta corresponden a comprometido, no a tránsito.
- La opción de completar cierre directo histórico sólo regulariza recepciones anteriores acreditadas en tránsito; nunca es un paso de una recepción directa nueva. No duplicar stock ni movimientos. Mantener esta regla en cambios futuros y pruebas focalizadas.

## Reglas de publicación semiautomática y continuidad — PUB (2026-11-28)
- Por instrucción expresa del titular, mantener actualizado el diario, reglas y fuentes de conocimiento al cierre de cada avance, concepto, decisión y corrección relevante; registrar resultado real, run/commit, alcance, restricciones, evidencia y pendientes. Al retomar, consultar estas fuentes y no repetir trabajo acreditado.
- Utilizar el workflow central `.github/workflows/rutahd-publicacion.yml` en main, con actualización del YAML y ejecución manual Run workflow por el titular. No eludir restricciones de permisos ni disparar despliegues antiguos. Incluir siempre los enlaces [editar YAML](https://github.com/msanzana/rutahyd2/edit/main/.github/workflows/rutahd-publicacion.yml) y [ejecutar](https://github.com/msanzana/rutahyd2/actions/workflows/rutahd-publicacion.yml) al entregar actualizaciones.
- Distinguir commit, validación, preflight, simulación, publicación productiva y aceptación autenticada. SUCCESS de validación no significa publicación. Un fallo deliberado por divergencias es una protección, no permiso para saltar controles.
- Validar versión, run de origen exitoso, artefacto asociado y vigente, SHA256 externo, manifiesto completo y sintaxis; restringir rutas y excluir secretos, vendor, datos y DDL. No ejecutar código candidato durante la validación estática.
- FTPS con TLS y certificado verificado; lectura de originales, registro de ausencias comprobadas y protección de credenciales. Respaldar antes de escribir, cifrar respaldos productivos externos, comprobar restauración con clave privada y no exponer contenidos o secretos en logs. Una referencia GitHub no equivale a respaldo real.
- Ante divergencias, detener. Reconciliar solo con históricos exactos y delta revisado; preservar rutas, permisos, menú, selector y caché productivos. No aceptar automáticamente una huella divergente nueva ni usar merge limpio como garantía funcional.
- Antes de habilitar subida real, acreditar dependencias instaladas, DDL/atribución y recuperación; recotejar originales, publicar backend con rutas al final y frontend con HTML al final; verificar bytes, HTTP/JWT y UI, restaurar originales y retirar archivos nuevos ante fallo. Sin DDL automático dentro de workflows FTPS, INFORMATION_SCHEMA ni movimientos reales de prueba. El administrador remoto es un proceso separado con autorización específica.
- Mantener cerradas las escrituras de conteos y traspasos mientras no se acrediten sus contratos y guardas. No introducir V109E/F/G ni segunda sucursal en V109D6C.
- Fuente técnica y evidencia de PUB: [FUENTE_CONOCIMIENTO_PUBLICADOR_SEMIAUTOMATICO.md](FUENTE_CONOCIMIENTO_PUBLICADOR_SEMIAUTOMATICO.md).

## Custodia y renovación de claves de respaldo — PUB06B-R1 (2026-11-28)
- Generar claves de respaldo exclusivas de Ruta H&D en equipo bajo custodia del titular: RSA4096, privada PKCS#8 cifrada con frase secreta única (mínimo 16 caracteres), pública SPKI y huella SHA256 de DER. No sobrescribir claves, no publicar privada ni frase, no usar claves de otros proyectos. En Windows elegir carpeta local con permisos restringidos (propuesta C:\RutaHD\Seguridad), evitar sincronización automática y conservar copia segura fuera del equipo; almacenar frase por separado.
- Registrar solo identificadores y huellas públicas, estado de custodia y prueba de recuperación; no registrar secretos. Compartir únicamente PEM público y huella para fijar clave en workflow. Renovar respaldo real y verificar descifrado/inventario con clave nueva antes de autorizar publicación. Conservar respaldos anteriores y sus claves correspondientes si están disponibles; rotación no permite descifrar archivos históricos. No asumir recuperación acreditada por pruebas sintéticas.

## Política de recuperación y redundancia R2 — 28-11-2026

- Por autorización del titular, comprobar descifrado real con la clave privada al establecer/rotar clave y en auditoría al menos cada 30 días; no exigirlo en cada despliegue dentro del período si la huella es la misma, el ZIP se valida y AES-GCM se autocomprueba al crearlo. No afirmar descifrado de un respaldo no recuperado. Una prueba fallida, huella distinta o auditoría vencida bloquea publicación.
- Conservar copia cifrada fuera de GitHub, en almacenamiento privado del titular, sin claves ni frases. Antes de escribir, respaldo nuevo durable, lectura de retorno y cotejo de bytes, plan/originales y rollback. Archivar también el nuevo respaldo después del despliegue. No confundir copia temporal del asistente con archivo externo durable; si el conector no admite transferencia, titular guarda copia y confirma. Mantener clave privada fuera de repositorios y de los respaldos; mantener las reglas de DDL y accesos, incluida la excepción autorizada del 05-12-2026.


## Regla de entrega de YAML semiautomáticos — 29-11-2026
- Por instrucción expresa del titular, entregar desde ahora todos los YAML de validación, preflight y publicación semiautomática **íntegros en un bloque de código YAML copiable directamente desde el chat**, sin depender de enlaces sandbox de descarga (YAML, ZIP o TXT), que en su interfaz se comportan como anclas. No entregar solo fragmentos, pseudocódigo ni obligar a descargar archivos.
- Acompañar cada bloque con la ruta/nombre exactos del workflow, el enlace de GitHub para crear o editar el archivo, las instrucciones concretas para Commit changes y el enlace de Actions para Run workflow, incluyendo los inputs necesarios cuando corresponda. Preservar el contenido exacto del validador/publicador preparado y sus guardas; no cambiar su lógica por el formato de entrega.
- Mantener el procedimiento semiautomático y las reglas de no repetir pruebas acreditadas; esta regla solo modifica el formato de entrega, no autoriza despliegues ni modifica producción.

- Entregar también el nombre exacto del archivo workflow (incluida la extensión `.yml`) en un bloque de código independiente de una sola línea con botón de copia, antes del bloque YAML completo. No incluir etiquetas, instrucciones ni rutas dentro del bloque del nombre; indicar la ruta completa por separado cuando corresponda.


## Regla obligatoria de CPP global por empresa — 2026-12-01
- Por instrucción expresa del titular, el costo promedio ponderado (CPP) es único por producto para toda Ruta H&D: calcular con la base valorizada global de todas las bodegas y sucursales de la empresa, nunca filtrar por sucursal de sesión, bodega de operación ni usuario. Persistir en productos.costo_promedio_ponderado; no crear CPP independientes por sucursal. El último costo neto y la base común de costos para precios permanecen a nivel producto; no introducir diferencias de precio por sucursal derivadas del CPP ni modificar automáticamente las listas de precios existentes sin regla comercial expresa.
- Distinguir valoración global de disponibilidad operativa: permisos, documentos, referencias, existencias disponibles y movimientos de Kardex conservan su sucursal/bodega y no permiten consumir stock ajeno. Para CPP sumar disponible + comprometido + tránsito interno ya valorizado acreditado de toda la empresa, una sola vez; excluir tránsito de compras aún no incorporado al disponible hasta su consolidación según V95/V77. No confundir físico total con base valorizada ni duplicar tránsito. Los traspasos internos no alteran CPP por sí solos. Si no se acredita tránsito interno, bloquear la operación antes de excluirlo silenciosamente.
- Aplicar a recepciones directas, consolidaciones, devoluciones, ajustes y futuras operaciones con impacto en valorización; bloquear producto y saldos globales en orden determinista y actualizar atómicamente, con precisión decimal y revalidación. Probar con al menos dos sucursales y bodegas distintas, costos distintos, devolución y concurrencia antes de habilitar operación multisucursal; el éxito de H3 solo acredita dos bodegas de una sucursal. No levantar guardas de ContextoCompras por esta regla ni alterar esquema automáticamente. La elección de política residual 602 sigue pendiente de aprobación expresa; esta regla fija el alcance de stock, no aprueba por sí sola esa política.


## Política aprobada de devolución a proveedor 602 — 2026-12-01
- El titular aprueba expresamente ESPECIFICA_CPP_RESIDUAL global empresarial y el tratamiento documental de excedentes propuesto. La salida física se valoriza al costo neto original acreditado del documento y el CPP residual único se calcula como (base valorizada global × CPP previo − cantidad devuelta × costo original)/(base valorizada global − cantidad devuelta). Excluir tránsito de compras no valorizado; incluir tránsito interno acreditado una sola vez, mantener bloqueo si no acreditado. No alterar último costo neto ni listas de precios automáticamente. Si base remanente cero, exigir valor residual cero y conservar último CPP según implementación actual; si valor negativo, remanente sin valor o diferencia sin existencias, bloquear para regularización contable expresa. Esta aprobación no autoriza ajustes fiscales implícitos.
- Cupo ordinario por origen = mínimo de cantidad físicamente aceptada y documentada acreditada, menos cantidades aplicadas/reservadas según historial. Excedentes no documentados se regularizan por separado; no emitir DTE ni modificar libro de compras original por confirmación de inventario. Mantener documento interno 11 y aprobación por otro usuario; no ampliar a otros motivos, eliminar guardas multisucursal o asumir casos no acreditados. El titular quiere terminar todos los pendientes de Compras antes de inspección general; V110 pospuesto.
- Aprobación comercial recibida explícitamente en chat. No equivale a aceptación funcional G8, custodia externa de respaldo nuevo 15553137810 ni verificación de base productiva. G9 candidato validado run 46777201988, aún cerrado en producción; no repetir CI sin delta.


## Regla de inspección de estructuras sin truncamiento — 2026-12-02
- Por instrucción expresa del titular, no solicitar como procedimiento habitual copiar resultados de SHOW CREATE TABLE, SHOW COLUMNS o SHOW FULL COLUMNS desde la grilla de phpMyAdmin: la interfaz puede abreviar nombres, tipos, ENUM, restricciones y DDL con puntos suspensivos. No interpretar un valor truncado como completo ni inferir los caracteres faltantes.
- Método preferente: exportación SQL exclusivamente de estructura, desde phpMyAdmin > base de datos > Exportar > Personalizado > seleccionar únicamente las tablas solicitadas > formato SQL > solo Estructura (sin Datos) > salida guardar archivo. Desmarcar DROP TABLE/VIEW, CREATE DATABASE/USE y otros comandos destructivos si aparecen; el archivo se comparte para inspección, nunca se ejecuta. Puede adjuntarse .sql o .zip. No pedir volcado de datos, secretos ni credenciales para revisar un esquema.
- Alternativa si no se puede exportar: ejecutar SHOW CREATE TABLE individual y activar Textos completos en + Opciones antes de copiar, o exportar directamente el resultado completo (no copiar la grilla abreviada). Si sigue truncado, solicitar archivo SQL de estructura, no repetir las mismas consultas. Para auditoría de valores de catálogo usar SELECT explícitos y resultados completos, sin INFORMATION_SCHEMA. Mantener DDL previo respaldo y revisión, manual o remoto conforme a la excepción autorizada del 05-12-2026.
- Para G11 solicitar solo estructura de detalles_ordenes_compra, recepcion_detalle, presentaciones_productos y compras_detalle. No ejecutar DDL50 hasta cotejar el archivo y validar CI; no solicitar datos ni repetir comprobaciones acreditadas.


## Evidencia parcial de ensayos — 2026-12-05
- Conservar logs y casos completados aun ante fallo de CI. Distinguir comprobaciones del fixture local de comprobaciones remotas productivas; nunca generalizar una comprobación de ausencia por filesystem local a FTPS real. Mantener guardas productivas y no declarar validación integral hasta SUCCESS y revisión de evidencia.


## Recuperación ante interrupción — G23F (2026-12-05)
- Un journal local fsync no acredita persistencia tras pérdida del runner. No habilitar escritura ni recuperación automática sin copia externa durable verificable y vinculación al plan/respaldo/ejecución. Una divergencia no reconocida, journal truncado o ambiguo, o guarda cambiada exige revisión manual. No inferir ausencia de un archivo a partir de error TLS o listado fallido.


## Checkpoint remoto — G23G
- Distinguir persistencia fuera del runner de custodia independiente de GitHub. Un artefacto sintético con retención limitada no acredita registro productivo durable antes de cada escritura. No habilitar publicación hasta acreditar ese contrato y custodia externa; no compartir claves privadas ni frases.


## Acuse previo a escritura — G23H
- Antes de cada STOR o DELETE exigir registro de intención ligado a plan, respaldo y ejecución, acuse durable verificable y recotejo de bytes/guardas. Si el almacén no responde o difiere, detener sin escribir. Distinguir ensayo local con proceso separado de almacén externo durable real; no autorizar publicación basándose en el primero.


## Validación consolidada — G23I
- La integración de 49 destinos con bytes sintéticos no acredita publicación productiva ni custodia durable. Separar inspección de versión vigente de aceptación del candidato. Priorizar evidencia real de esquema, custodia y autorización; no generar paquetes repetidos para sustituirla.


## Cierre antes de pausa — 2026-12-05
- Por instrucción del titular, cerrar pendientes actuales antes de inspección general, corregir observaciones y documentar versión estable para pausa de Ruta H&D mientras continúa SII_DTE. No iniciar V110 ni ampliar alcance; conservar guardas, autorización expresa y evidencias reales. No sustituir el cierre por nuevas simulaciones ni anticipar inspección general.


## Custodia OneDrive — 2026-12-05
- Por autorización del titular, conservar respaldos cifrados en carpeta privada de OneDrive. Validar SHA256 de origen y destino; distinguir copia local verificada de sincronización cloud e independencia del almacén durable por escritura. No almacenar clave privada ni frase junto a copias, no persistir URLs temporales. No declarar recuperación real sin prueba ni habilitar producción sin preflight y autorización.


## Administrador semiautomático MySQL mediante phpMyAdmin — 2026-12-05
- El titular autoriza explícitamente instalar Playwright, construir el administrador y modificar la regla de ejecución exclusivamente manual. Se permite ejecución remota controlada a través de Desktop Commander en su PC y sesión propia autorizada de phpMyAdmin. Se mantiene ejecución manual como alternativa. No se autoriza DDL irrestricto, DML productivo de prueba, migraciones automáticas Laravel, scripts SQL arbitrarios ni incorporación de DDL al workflow FTPS. La autorización del mecanismo no sustituye la autorización del cambio concreto.
- Perfil Edge separado en %LOCALAPPDATA%/RutaHD/DbAdmin/perfil-navegador, fuera de repositorios y OneDrive, bajo control del titular. Autenticación inicial y renovación por el titular, no pedir contraseñas, leer perfiles ajenos, extraer cookies/tokens ni publicarlos, ni eludir MFA/CAPTCHA. No exponer puerto de depuración remoto. Aceptar solo HTTPS y origen exacto del phpMyAdmin autorizado; confirmar SELECT DATABASE() y formulario/resultado reales de la base esperada, detener si sesión expira o hay divergencias. No usar INFORMATION_SCHEMA. Capturar solo estructura o agregados necesarios; no publicar datos, secretos ni HTML de sesión. 
- Antes de cada cambio: fijar archivo, SHA256, versión y base objetivo; revisar exclusivamente DDL permitido, compatibilidad, dependencias, precondiciones completas no truncadas y ausencia de divergencias, acordar ventana sin escrituras concurrentes, generar respaldo fresco completo con alcance comprobado, cifrar con clave pública acreditada y autocotejo AES, cotejar copia durable externa OneDrive y registrar recuperación. Conservar autorización específica de ejecución y acuse durable ligado al plan/respaldo antes de cada sentencia. No usar respaldo histórico como sustituto del fresco. No ejecutar SQL exportado como estructura ni concatenar DDL no revisado. No ejecutar más de una sentencia por intento sin comprobar estado posterior. Los DDL pueden tener commit implícito; ante fallo o desconexión no repetir automáticamente ni afirmar rollback transaccional. Inspeccionar estructura real, identificar cambios parciales y preparar regularización explícita sin borrar datos.
- La implementación inicial deployment/scripts/dbadmin-phpmyadmin.cjs solo permite login, prueba de navegador local, plan55 y consultas de lectura limitadas (probe/schema); apply55 falla cerrado. La capacidad de escritura sigue pendiente de implementar y acreditar tras inspección del adaptador real, exportación/cifrado y controles de acuse por sentencia. No afirmar que el DDL55 se aplicó ni habilitar código productivo dependiente hasta comprobarlo. Esta excepción no altera la regla de publicar archivos mediante FTPS protegido ni la segregación funcional.

## Administrador PHP alternativo controlado — 2026-12-05
- Autorización expresa del titular: construir e implementar el administrador PHP dentro del hosting de Ruta H&D como alternativa a phpMyAdmin y validar primero conexión interna a MariaDB, manteniendo autenticación, DDL específicos autorizados, integridad y registro. Se amplía la excepción de canal SQL únicamente para el ejecutor PHP controlado; no se autoriza consola SQL libre, DML arbitrario, migraciones automáticas, modificación de .env, extracción de secretos ni eliminación de guardas. DDL55 conserva su autorización específica y excepción puntual de nuevo respaldo; no generalizar a otros cambios.
- Fase 1: sonda temporal exclusivamente de lectura, publicada por FTPS con TLS verificado en ruta nueva de nombre aleatorio, ausencia comprobada por listado/SIZE, SHA256 de bytes y acuse durable previo a STOR/DELETE; proteger rutas/api.php, .htaccess y gateway. Autenticación independiente de mantenimiento por token aleatorio de 256 bits, solo hash en PHP, HTTPS, POST exacto, caducidad de 15 minutos, pruebas de rechazo sin token y token incorrecto, no exponer token en URL, GitHub o evidencias. No aceptar SQL, rutas ni identificadores de entrada. Reutilizar conexión Laravel, verificar base exacta con SELECT DATABASE(), VERSION(), lecturas de tabla y SHOW CREATE restringidos; solo resultados técnicos y hashes. Retirar archivo con verificación posterior; ante divergencia no borrar ni reintentar, dejar constancia de caducidad y revisión. No habilitar escritor antes de acreditar diagnóstico real.
- Fase 2: futuro ejecutor PHP separado de la sonda, requiere validar conexión real, plan cerrado por hash y base, autenticación temporal, protección contra repetición, exclusión de concurrencia, registro durable específico anterior y posterior a cada sentencia, postcondición completa, resultado ambiguo bloquea repetición, sin SQL suministrado por HTTP; retirar al terminar. Mantener reglas de publicación FTPS y recuperación. No confundir construcción local con instalación en hosting o DDL aplicado.


## Custodia DPAPI CurrentUser y recuperación independiente — 2026-12-06
- El titular autoriza expresamente implementar Windows DPAPI y modificar las reglas de custodia conservando recuperación de emergencia y respaldos históricos. Excepción acotada a la custodia de claves de respaldo Ruta H&D: se permite generar una frase aleatoria de alta entropía por programa, conservarla cifrada mediante DPAPI CurrentUser en el perfil local del titular y usarla únicamente en procesos locales autorizados de generación, recuperación y verificación. Nunca usar LocalMachine, guardar frase en claro, transmitirla a GitHub, conectores, chat o logs, ni incluirla junto a respaldos. La clave privada se mantiene PKCS#8 cifrada; RSA4096, pública SPKI y huella SHA256 DER. El proceso remoto bajo la misma cuenta puede acceder a DPAPI; no equivale a presencia del titular ni a aislamiento frente a compromiso de esa cuenta. No se extiende a contraseñas FTPS, MySQL, SII ni otros secretos.
- Antes de activar una nueva huella, acreditar reapertura desde disco en procesos independientes, conservar frase de emergencia en gestor seguro independiente de DPAPI y copia del PEM privado cifrado en custodia separada de la frase y de los respaldos de aplicación/BD. Verificar coincidencia de frase reintroducida desde el gestor y reapertura de la copia portátil. No declarar independencia física o cloud sin confirmación; el titular conserva acceso a ambos elementos. Si falla cualquiera de los controles, detener. No sobrescribir ni eliminar claves o respaldos históricos; no afirmar que una rotación recupera los anteriores.
- Mantener política R2 de recuperación real al rotar y al menos cada 30 días. Tras acreditar custodia de emergencia, renovar referencia pública de forma versionada y generar respaldo fresco desde originales vigentes, verificar cifrado, integridad, custodia durable y descifrado real antes de autorizar publicación. DPAPI no sustituye respaldo, preflight fresco, autorizaciones, guardas, rollback ni acuse durable por intento. No repetir DDL55 ni habilitar V110 por esta excepción.


## Centro de control único — 2026-12-06
- Por instrucción expresa del titular, consolidar la operación local en una sola aplicación gráfica estable, un único acceso de escritorio y una única versión soportada. No distribuir nuevos CMD ni exigir al titular localizar scripts, archivos, planes o versiones; el centro resuelve rutas y operaciones mediante registro interno y evidencia. Mantener motores y accesos anteriores archivados como histórico, sin borrar claves ni respaldos. Actualizaciones sobre el mismo punto de entrada, con pruebas y conservación de la versión anterior cuando corresponda.
- Consultar directamente estado local, OneDrive, DPAPI y adaptador de base de datos de solo lectura; para GitHub privado usar integración autorizada existente, sin extraer cookies/tokens ni solicitar credenciales recurrentemente. Mostrar qué controles son actuales y cuáles provienen de evidencia histórica. Si falta sesión autorizada, detener y señalarlo. No confundir interfaz o consulta local con publicación completa.
- No pedir contraseña ni frase en operaciones habituales; usar DPAPI CurrentUser para las claves de respaldo autorizadas. La configuración de recuperación independiente sigue siendo un control único de alta/rotación, no un prompt recurrente. No almacenar otras contraseñas mediante esta excepción ni suprimir MFA, autenticación inicial, controles de recuperación, DDL, preflight o journal. Publicación permanece cerrada hasta cumplir sus condiciones.
