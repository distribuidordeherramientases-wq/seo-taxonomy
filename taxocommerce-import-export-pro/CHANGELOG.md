## [0.1.11] — 2026-12-12 — Exportación por categoría y atributos detallados (#3553)

- Dos botones de exportación de productos con filtros combinables de estado y categoría exacta, conservados en el trabajo, reanudación e historial.
- CSV habitual sin cambios; CSV detallado añade `attributes_detail_json` con atributos globales y locales reales, valores, términos, visibilidad, variación y posición. Columna informativa, sin importación automática. No depende de Vocabulary ni modifica productos.

## [0.1.10] — 2026-12-11 — Conversión CSV a producto externo/afiliado (#3503)

- Importación y exportación de `external_url` y `button_text` en productos WooCommerce; reconocer también los encabezados «External URL», «Button text» y «Product URL».
- Autorizar exclusivamente la transición explícita `simple` → `external` de productos existentes, previa validación HTTPS de la URL; conservar ID, estado, precio, categorías, imágenes y metadatos mediante WooCommerce CRUD. Las demás transiciones siguen bloqueadas.
- Prechequeo íntegramente de solo lectura y cobertura independiente de errores, datos conservados e idempotencia. Incidencia #3503.

## [0.1.9] — 2026-12-08 — Registro técnico sin i18n innecesaria (#3433)

- El registro técnico opcional en Core utiliza metadatos estáticos, sin gettext ni callbacks de traducción diferidos a init. Se conservan las traducciones administrativas y los procesos existentes. No se precarga el catálogo MO propio durante la navegación pública normal; se conserva en administración y contextos de trabajo cron/CLI.

## [0.1.8] — 2026-12-08 — Content market field (#3402)

- Add optional country_code to CSV import/export for pages, posts, products and both category types, using only the existing market metadata. Recognize pais_origen and country aliases, validate two-letter codes, preserve missing/blank cells, use native permissions and WooCommerce CRUD. Issue #3402.

## [0.1.7] — 2026-12-04 — Page export status filter (#3256)

- Add a publication-status filter to page CSV exports, including explicit scheduled and trash filters. Preserve the existing default scope, the product filter, permissions and native CSV schema. Keep the chosen page filter through resumed batches and history; allow direct replacement only after completion. Issue #3256.

## [0.1.6] — 2026-12-03 — Product export filter remains visible (#3178)

- Keep the WooCommerce product status selector visible even when a previous export job exists. While active or paused, lock the selector and keep the original filter immutable. Once finished, enable direct creation of a new filtered CSV, with explicit archive of the previous result; preserve the old download until the replacement checkpoint is valid. Validate ownership, token, permissions and allowed status; preserve the selected scope in history. Existing import jobs, other export types, Lite and native CSV fields are unchanged. Issue #3178.

## [0.1.5] — 2026-12-02 — Product export status filter (#3178)

- Restore the product publication-status filter (all existing supported states, published, drafts, pending and private). Preserve all other export and import blocks, fields, permissions and native APIs. Persist the filter across resumable batches and keep pre-existing jobs compatible. Include translated labels and manual instructions, with regression tests. Issue #3178.

## [0.1.4] — 2026-11-29 — Complete current Pro translations (#3028)

- Complete the 18 remaining user and technical manual gettext keys in five locales (90 additional entries). All 313 extracted keys are now translated per locale (1,565 entries). Remove the outdated hardcoded version from the architecture paragraph, preserving the technical requirements and instructions. Recompile five independent MO catalogs and verify full POT/PO/MO key coverage and translated manual headings. No change to CSV processing, job states, permissions, data, or the Lite/Pro feature separation.

## [0.1.3] — 2026-11-28 — Independent administrative translations (#3028)

- Add independent POT and five PO/MO catalogs (es_ES, en_US, fr_FR, de_DE, nl_NL), 295 of 313 extracted gettext keys per locale (1,475 entries). Reuse equivalent Lite and Ticketing translations at build time only; translate Pro batch controls, workload profiles, validation and errors, native field labels and code-check messages. Localize functionality check result labels and correct one misleading Lite reference in a Pro error. Preserve CSV keys, job states, limits, permissions and all six Pro tabs. Leave 18 manual strings for the next translation review. Test compiled catalog integrity and use dynamic release metadata in existing tests.

## [0.1.2] — 2026-11-27 — Carga por lotes visible y menú de Core (#3019)

- Identifica la pestaña Importar por lotes y el botón de carga; cada uno de los siete bloques permite seleccionar varios CSV y muestra sus nombres y cantidad. Mantiene el motor, límites, prechequeo y confirmación existentes.
- Registra ficha y módulo propios mediante hooks opcionales de Core. Con Core activo, Pro aparece como submenú de TaxoCommerce Core; sin Core, mantiene su menú autónomo. No cambia el slug de pantalla ni los trabajos guardados.
- Lite y el importador original permanecen intactos.
- Distribución (28/11, #3025): paquete ZIP instalable desde el catálogo de Core en STAGING y Focazul, con verificación SHA-256 y sin instalación automática. El código de la versión 0.1.2 no cambia.

## [0.1.1] — 2026-11-27 — Flujo limpio por contenido y recepción privada (#2989)

- Cada bloque exporta automáticamente su esquema completo de campos compatibles, sin selección de columnas. El tipo de importación depende únicamente del bloque elegido; solo se reconocen las columnas del CSV dentro de ese esquema.
- Recepción de lotes con la protección de Lite 0.1.6: origen HTTP verificado, copia privada sin Media ni filtros MIME, integridad y permisos, error identificado por archivo, alternativa de almacenamiento privado. Se conserva el bloqueo único del sitio.
- Mantiene los siete bloques, prechequeo, confirmación, colas, cinco perfiles de carga, exportación reanudable, histórico, manual técnico y chequeo de código. Lite y el original quedan intactos.

## [0.1.0] — 2026-11-26 — Primera edición independiente Pro (#2989)

- Base: TaxoCommerce Import-Export Lite 0.1.5, copiada con namespace, dominio, rutas, acciones, opciones y archivos propios.
- Siete bloques independientes por pestaña: páginas, productos, categorías WordPress, entradas, categorías de producto y etiquetas de ambos tipos.
- Cola de hasta 20 CSV por bloque, orden natural por nombre, mapeo automático por archivo, prechequeo de solo lectura y confirmación explícita de escritura.
- Exportaciones CSV por lotes con descarga autorizada, punto de control de bytes, pausa y reanudación.
- Cinco niveles adaptativos de carga, telemetría local CPU/memoria/tiempo, bloqueo compartido, recuperación explícita de interrupciones, historial de cinco trabajos por bloque.
- Cabecera, versión, fecha, histórico, chequeo funcional, chequeo de código autónomo y manuales propios.
- No sustituye ni modifica Lite ni el Import-Export original. La primera edición no incluye Media ZIP ni formatos legacy. No se instala en producción.
