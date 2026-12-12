## [0.2.53] — 2026-12-12 — Persistent multi-supplier selling price updates (#3540)

- Separate bulk WooCommerce selling-price updates, read-only CSV export and individual price editing. Explicit multiple-supplier selection and applied filters, up to 100,000 references, persisted preview and confirmation, scheduled adaptive batches (speed 1–5), progress, pause/resume/stop, latest detailed CSV and last 20 run summaries. Store bounded preview chunks and checkpoint price writes; revalidate owner, tax settings, supplier costs and links; interrupted uncertain writes are flagged rather than replayed. Exclude affiliates, unlinked or ambiguous products, invalid costs/currency and scheduled sales. Existing supplier costs, stock, contents, decisions, inventory export and price history remain unchanged. Issue #3540.

## [0.2.52] — 2026-12-11 — Filtered WooCommerce price CSV (#3527)

- Add a compact read-only CSV export under Prices using the applied supplier, decision, market and search filters across all pages. Include supplier costs, tax and currency, linked WooCommerce regular, sale and effective stored prices, store currency and tax-entry basis. Reuse the private bounded export worker; distinguish price and inventory files, preserve legacy 29-column inventory exports and pending jobs. Missing linked prices remain empty; zero is preserved. No changes to prices or catalogue. Issue #3527.

## [0.2.51] — 2026-12-11 — Supplier price preview (#3515)

- Preview filtered supplier direct-sale prices in blocks of 15, using current entered margins and the WooCommerce tax-entry setting. Show current and proposed prices, require explicit confirmation before writing, skip invalid costs, affiliate/external products, ambiguous links and scheduled sales, and revalidate the preview before each write. Preserve supplier costs, stock, content, status and selection; use WooCommerce CRUD and existing price history. Browser-driven processing; stop retains completed batches. Global default margins remain a separate action. Issue #3515.

## [0.2.50] — 2026-12-11 — Second cleanup 5/5 (#3501)

- Second cleanup 5/5 (#3501): Remove unused private CSV template mapping method; retain the active template import, validation and mapping engine. Verify removed identifiers and run existing functional regressions.

## [0.2.49] — 2026-12-10 — Conservative adaptive supplier pacing (#3378)

- Conservative adaptive supplier pacing: start at level two or below, recover one level after 15 consecutive verified fast same-host responses at a completed block boundary, never exceed the configured ceiling. Ordinary blocks rest 60–120 seconds, retain 2–5 seconds between direct requests and smaller request blocks; slow responses reduce speed. Preserve memory-pressure rests, honor Retry-After and existing long cooldowns, strengthen 429 and access-denied cooldowns, and apply pacing to direct discovery verification too. Add current effective speed and rest to existing JSON diagnostics. No parallel requests, new schedules, provider-specific logic, commercial rule or indexed-source changes. Issue #3378.
- Add collapsed native speed/safety help beside both synchronization speed selectors, fold general schedule guidance, and document adaptive pacing in both manuals. One table is generated from the worker limits; all new text is translated in the five bundled languages, with render and catalogue parity regressions. No configuration or runtime changes in this follow-up.

## [0.2.48] — 2026-12-08 — CSV market country (#3398)

- Select a default market country at CSV confirmation; preserve explicit CSV or regional feed country, validate against WooCommerce's country directory, skip new rows without a market, and keep existing markets on partial updates. Scope generic identity lookups by market and reject ambiguity. Transfer an explicit supplier market to WooCommerce on acceptance without overwriting conflicting country metadata. Price-only imports do not reassign the country. No database schema changes.

## [0.2.47] — 2026-12-07 — Centralized synchronization (#3384, #3361)

- Centralize supplier run-now actions, per-supplier schedules, current/last progress, price and discovery counters, and the shared completed-cycle history in Synchronization (#3384). CSV Import remains manual with a navigation link. Targeted stock-only and read-only checks retain their original filters, controls and permissions, distinct from full catalogue plans. Preserve saved plans, queues, checkpoints, schedules, JSON exports and commercial rules. Complete the supplier scan URL/method preference integration (#3361), translations and legacy supplier-profile CSV compatibility tests.

## [0.2.46] — 2026-12-06 — Automatic supplier catalogue pilot (#3345)

- Add opt-in automatic supplier catalogue updates (#3345) beneath manual CSV import: per-supplier civil-time schedules, one shared stock worker, run-now queue, 1–7 day intervals, direct confirmed availability and optional guarded intermediate supplier price updates with history (never selling prices). Optional Google/Bing discovery uses one SerpApi query per selected source and at most 20 unique HTTPS candidate paths per cycle; verify a single self-identifying Product and Offer directly before inserting a new unlinked pending row. No automatic publication, removals, indexed commercial writes or access-control bypass. Preserve old jobs, serialize manual CSV catalogue imports and automatic inserts, and expose per-supplier cycle summaries and authenticated JSON. No schedules are installed or enabled by default. This is a bounded discovery pilot, not a complete catalogue feed.

## [0.2.45] — 2026-12-06 — Unified supplier synchronization (#3324)

- Consolidate supplier synchronization (#3324): one persistent direct worker and JSON-LD adapter for read-only checks and explicit availability updates, with the same supplier/market/ID/SKU/product/hierarchy/category filters. Prices remain informational; no price or content writes. Indexed search remains explicit, provisional and bounded. Preserve old job tokens, checkpoints, schedules and safeguards. Show the operation mode, recent observations and the last 30 completed cycle summaries in the diagnostic JSON. Older link logs remain accessible until expiry. Independent per-provider recurring schedules remain a separate enhancement; the installation still runs a single active job.

## [0.2.44] — 2026-12-06 — Verified WooCommerce stock synchronization (#3310)

- Add explicit optional WooCommerce availability propagation to the persistent worker for any selected supplier. Require HTTP 200, exact matched availability, current committed observation, explicit product identity and permissions. Preserve stock on HTTP errors or ambiguity, skip uncertain alternative sources, unsupported and quantity-managed products; update only the stock status of published simple status-only products using WooCommerce CRUD. Persist latest outcome per reference and cycle counters; old jobs remain inventory-only. No price, quantity, content or publication changes. Issue #3310.

## [0.2.43] — 2026-12-05 — Shared synchronization filters (#3241)

- Use the existing Synchronization filters for indexed availability searches. Place source controls above the direct HTTP log, resolve at most five matching references locally before any paid search, derive each reference's market from its origin country, preserve explicit source selection and throttle, and display per-reference results. Direct link checks remain available independently. No price or inventory changes. Issue #3241.

## [0.2.42] — 2026-12-04 — Multi-source availability (#3241)

- Expand indexed availability to public reference/title searches, Google Shopping seller details and optional independent ScraperAPI Google Search. One explicit combined check or individual source; bounded requests, per-source HTTP/results/exact matches and timestamps. Ignore only known attribution query parameters, retain variants and market. Never infer stock from missing offers, delivery or other sellers; conflicting signals remain provisional. No price extraction, inventory writes or background paid queries. Issue #3241.

## [0.2.41] — 2026-12-04 — Indexed availability pilot (#3241)

- Optional single-reference indexed availability pilot in Synchronization via SerpApi Google/Bing. Explicit action may consume quota. Exact URL matching, isolated availability markers, conflicting/unknown results and separate search timestamp; no stock crawl date inferred. No prices, catalogue or WooCommerce writes, no automatic fallback or scheduled external requests. Existing direct synchronization unchanged. Issue #3241.

## [0.2.40] — 2026-12-03 — Unattended adaptive acceptance (#3181)

- Run filtered mass acceptance unattended on the server via WooCommerce Action Scheduler, with WP-Cron fallback and independent recovery watchdog. Migrate an already confirmed running 0.2.39 job using its existing token, selection and position; paused jobs stay paused. Browser only controls and reads progress. Five adjustable workload ceilings, adaptive batch size and backoff from PHP process CPU, elapsed time, memory and errors; display last and next batch. Preserve native acceptance, permissions, per-row checks and uncertain-write safeguards. Issue #3181.

## [0.2.39] — 2026-12-03 — Filtered mass acceptance (#3181)

- Separate acceptance of checked rows from explicit acceptance of all applied-filter matches. Show the total, snapshot confirmed row identities, and process native acceptance in sequential bounded browser batches with durable checkpoints, progress, pause/resume/stop and per-reference errors. Existing acceptance, supplier markets and other inventory operations remain unchanged. Preserve filters after selected actions. Five-language UI and manuals; no automatic production changes. Issue #3181.

## [0.2.38] — 2026-12-01 — Mercado de afiliación y aceptación externa (#3167)

- Campo comercial independiente del país y de la identidad original del proveedor; filtro Mercado en inventario y exportación. Contexto vacío conserva venta directa.
- Aceptación de contextos `<CC>-AF` como productos externos WooCommerce en borrador, ocultos y en la categoría predeterminada. Validación HTTPS, identidad exacta, protección frente a duplicados, sin márgenes ni stock gestionado de venta directa. No modifica automáticamente los productos existentes ajenos a la referencia.
- Conserva las URL de imágenes en inventario sin reescribir el registro legado por SKU al aceptar afiliados. La edición y publicación se realizan después de la revisión. Migración de esquema, manual y comprobaciones. No activa filas ni publica productos automáticamente.

## [0.2.37] — 2026-11-30 — Diagnóstico y protección HTTP 202 (#3129)

- HTTP 202, 401 y respuestas 5xx transitorias activan la reducción de carga y el aplazamiento del proveedor/host. Para HTTP 202: mínimo 5 minutos desde el primer fallo, al menos 6 horas tras tres fallos consecutivos, respetando Retry-After. Nunca confirman stock.
- Nuevo informe paginado de últimas observaciones por referencia (incluidas las ya guardadas), filtros de proveedor, estado, HTTP, ID y fecha UTC. Descarga JSON autenticada y registro acotado de los últimos 100 eventos nuevos, con duración, tamaño, MIME, error y aplazamiento; no se guardan cuerpos, cookies, credenciales ni URLs completas. No es un histórico exhaustivo. Sin nuevas tablas ni reactivación automática de tareas detenidas.
- Regresiones de HTTP 202, aislamiento, conservación de stock, paginación y traducciones en cinco idiomas. No modifica WooCommerce, precios ni datos comerciales sin evidencia concluyente.

## [0.2.36] — 2026-11-30 — Corrección de Plugin Check (#3129)

- Utiliza una proyección SQL literal y preparada en la lectura por cursor del sincronizador de disponibilidad; elimina la concatenación de columnas rechazada por WordPress Plugin Check. Mantiene exactamente los campos y filtros anteriores. Añade regresión de la consulta. Sin cambios en datos, stock de WooCommerce ni precios.

## [0.2.35] — 2026-11-30 — Sincronización de disponibilidad (#3129)

- Nuevo proceso opt-in en Sincronización: filtros proveedor, país e ID de inventario, cinco niveles, pausa, reanudación, parada, repetición a las 24 horas de finalizar cada ciclo y contadores por resultado.
- Una consulta HTTP por ejecución, sin esperas bloqueantes, identificación exacta JSON-LD, bloqueo compartido con comprobador manual, aplazamiento por proveedor y host, Retry-After y reducción de ritmo por presión de memoria, latencia y errores. Los niveles son límites, no garantías de rendimiento.
- Escritura exclusiva en inventario intermedio aceptado, con revisión de importación CSV, marcador idempotente y fechas independientes de comprobación, estado y cantidad. Si falta evidencia, se conserva lo confirmado. Cuando se confirma estado pero no cantidad, la cantidad anterior queda como histórico, no como cantidad actual. Vigencia informativa de 72 horas.
- Se mantienen los catálogos de traducción de 0.2.34 y se añaden 31 claves en los cinco idiomas (805 claves de interfaz en total). Sin actualización automática de WooCommerce, precios, productos, pedidos, enlaces, contenidos ni decisiones de selección. El adaptador genérico inicial no garantiza cobertura de todos los proveedores o variantes.

## [0.2.34] — 2026-11-30 — Traducciones administrativas de sincronización e inventario (#3139)

- Añade 74 claves gettext en ES/EN/FR/DE/NL (370 entradas), manteniendo las 700 anteriores; 774 claves y 3.870 traducciones en total.
- Completa 53 mensajes y recomendaciones de Code Check y 21 etiquetas, avisos y controles de sincronización, estados de inventario y protección de disponibilidad. Regenera los cinco MO y amplía la regresión POT/PO/MO para comparar cada valor compilado.
- Sin cambios funcionales en proveedores, inventario, precios, stock, productos, filtros, datos ni otros plugins.

## [0.2.33] — 2026-11-29 — Exportación persistente de inventario (#3072)

- La exportación pasa de la memoria del navegador a una tarea de servidor por lotes (Action Scheduler o WP-Cron). Se conservan filtros, 29 columnas, cinco velocidades y cancelación.
- El progreso y el punto de control persisten al navegar por WordPress. Descarga privada autenticada desde Inventario, automática si se permanece en la pantalla, recuperación de un trabajo interrumpido y limpieza tras 48 horas de inactividad. Límite de archivo: 512 MiB.
- Sin cambios en inventario, productos, histórico, precios, stock ni sincronización de proveedores. No requiere otros plugins TaxoCommerce. La ejecución depende de un programador operativo.

## [0.2.32] — 2026-11-29 — Exportación del inventario de proveedores (#3030)

- Exportación CSV de todos los registros que coinciden con los filtros aplicados, opción de solo productos vinculados, cinco tamaños de lote y cancelación.
- 29 campos de identidad, contenido, costes, IVA, disponibilidad, URLs, imágenes y sincronización. Descarga local, permisos y nonce, protección frente a fórmulas CSV; sin modificaciones de datos ni exportación de fichas privadas o JSON bruto.

## [0.2.31] — 2026-11-27 — Filtros de sincronización (#3007)

- Selectores de proveedores del directorio, ID de WooCommerce y SKU de WooCommerce o proveedor, y filtros de clúster, hubs y categoría mediante relaciones opcionales. Los filtros se combinan en la consulta del inventario; no cambian los datos comerciales. Sin Core se mantienen categorías nativas.

## [0.2.30] — 2026-11-27 — Sincronización por URL, fase inicial (#3003)

- Pestaña Sincronización: observaciones HTTP y JSON-LD por producto, proveedor o inventario completo, secuenciales, cancelables y sin cambios automáticos de precios ni existencias. Registro de las últimas 100 observaciones por usuario durante 24 horas.
- Vinculación explícita de productos WooCommerce existentes con proveedores registrados y URL, sin CSV ni cambios editoriales; rechaza vínculos preexistentes y conflictos.
- Sin nuevas tablas ni dependencias. La automatización comercial queda pendiente de validación por proveedor.

## [0.2.29] — 2026-11-22 — Protección de ventas cuando se descarta la última fuente de suministro (#2935)

- La decisión «Descartar» ahora retira de publicación un producto WooCommerce solo cuando su vinculación al proveedor está verificada y no existen otras fuentes aceptadas para ese producto. Nunca elimina artículos, modifica stock, pedidos ni precios; la reaceptación no republica automáticamente.
- Los filtros de WooCommerce impiden comprar o mostrar en el catálogo productos inequívocamente vinculados a una única fuente descartada, incluso cuando el descarte se realizó antes de esta versión.
- Para referencias heredadas sin vínculo verificable pero con SKU coincidente, muestra un aviso y enlace al producto público en Inventario; evita despublicaciones peligrosas por simple coincidencia de SKU o título y no interfiere con otros proveedores o mercados.
- Añade prueba de regresión para vínculos exactos, otras fuentes, mercados, compras e inventario heredado, y prueba funcional de registro de filtros. Despliegue únicamente de pruebas, nunca producción.

## [0.2.28] — 2026-11-16 — Alta manual de proveedores sin catálogo (#2743)

- «Gestión de proveedores» permite añadir una ficha privada manual por nombre y completar los datos comerciales, de contacto y logística sin importar ningún producto; el proveedor aparece en el listado con cero productos.
- La lista fusiona sin duplicados los nombres del inventario y los registrados manualmente. Cuando llegan productos por CSV bajo el mismo nombre, el contador refleja sus referencias sin perder la ficha.
- El CSV de fichas incluye ambos tipos y solo actualiza nombres ya existentes; no crea proveedores desconocidos desde el CSV. Se mantiene la paginación y el procesamiento por bloques con control de carga.
- Eliminar una ficha manual la retira del directorio; si el proveedor tiene productos importados, permanece en el listado. No se alteran productos, pedidos, márgenes ni precios.
- Formularios protegidos por nonce, permisos WordPress, saneamiento y límite de nombre. Manual y traducciones ES/EN/FR/DE/NL actualizados, con regresiones PHP y comprobaciones WordPress.org.
- Producción no se modifica sin autorización expresa.

## [0.2.27] — 2026-11-13 — Importación/exportación masiva de fichas de proveedores

- CSV de la pestaña Gestión de proveedores con los 18 campos canónicos, incluyendo observaciones privadas; exporta también los proveedores sin ficha para facilitar su cumplimentación masiva.
- Importación por bloques de 25/50/100/200/350 fichas con límite temporal de 7 s por petición, progreso, cancelación, errores y rechazo de nombres ausentes en inventario. Máximo 50 MiB o límite inferior del alojamiento.
- Los valores vacíos sustituyen los anteriores, por lo que se recomienda exportar una copia antes de importar. No se crean proveedores ajenos al inventario ni se modifican productos, costes, existencias o pedidos.
- CSV UTF-8 con BOM para Excel; los textos exportados se protegen frente a fórmulas de hoja de cálculo. Compatible con los idiomas ES/EN/FR/DE/NL.

## [0.2.26] — 2026-11-13 — Gestión dinámica de proveedores

- Nueva pestaña de gestión con listado y búsqueda de proveedores derivados de `seo_proveedores_productos`, actualizado automáticamente tras importar nuevos CSV.
- Fichas de empresa, identificación fiscal, teléfono, correo, web, comercial, dirección, plazo de entrega y observaciones internas libres; altas, edición y eliminación de la ficha con permisos y nonce.
- Tabla independiente `seo_proveedores_fichas` (migración automática). La ficha no altera el nombre del proveedor, productos, inventario, precios ni pedidos. Las bajas no afectan a las fuentes del catálogo.
- Actualiza documentación, pruebas de regresión y catálogos locales ES/EN/FR/DE/NL.

## [0.2.25] — 2026-11-13 — Code Check equiparado a Core 0.4.82 (#2626)

- Code Check equiparado a Core 0.4.82: reglas autónomas PHP/WordPress/seguridad, clasificación por gravedad, detalles de archivos y recomendaciones, resumen y JSON; sin modificar el Autotest funcional. Issue #2626.
- Continúa siendo una revisión estática independiente del Plugin Check oficial, con ejecución por bloques y control de CPU.

## [0.2.24] — 2026-11-13 — Enlace a tienda del proveedor desde Inventario (#2610)

- La tabla Inventario muestra una columna «Supplier product» con acceso directo a la ficha del proveedor, sin que exista pedido WooCommerce.
- Emplea la URL de origen y recurre a la canónica cuando falta o no es válida, como en Compras. Abre el enlace externo en otra pestaña de forma segura; si no hay URL válida, muestra un guion.
- Reutiliza las cadenas ya traducidas en ES/EN/FR/DE/NL, sin nuevas dependencias ni cambios de base de datos, precios, productos, enlaces de pedidos o importaciones.

## [0.2.23] — 2026-11-12 — Inventario global e importación/exportación CSV de precios históricos (#2600)

- Nueva pestaña «Historial de precios»: vista global paginada de movimientos de catálogo, proveedor, SKU, precio anterior, precio actual y variación, con filtros por proveedor, búsqueda y fechas.
- Exportación CSV de todos los registros filtrados por lotes AJAX, sin limitarla a los 50 registros visibles ni depender de cron.
- Importación CSV en lotes con cinco velocidades; verifica la identidad del catálogo, omite filas sin coincidencia, rechaza fechas/precios inválidos y detecta duplicados. Nunca cambia los precios actuales ni los márgenes.
- Añade validaciones de permisos y nonce, archivo temporal fuera del directorio público y límites de tamaño. Mantiene compatibilidad con los cinco idiomas ES/EN/FR/DE/NL mediante POT/PO/MO sincronizados.
- No altera el esquema histórico ni las funcionalidades existentes de Suppliers.

## [0.2.22] — 2026-11-12 — Catálogos i18n sincronizados en cinco idiomas (#2062)

- Completa la traducción de las 335 entradas neerlandesas pendientes: recupera 179 claves que faltaban y traduce 156 mensajes que estaban vacíos. Se conservan todos los identificadores técnicos, tokens de formato y etiquetas HTML.
- Añade 29 cadenas gettext de la interfaz que existían en PHP pero no figuraban en la plantilla POT: historial de precios, controles del autochequeo de código, fechas, origen, encabezado y enlace oficial. Traduce esas 29 cadenas en ES/EN/FR/DE/NL (145 entradas).
- Los cinco PO y el POT coinciden en 560 claves; los cinco PO quedan sin msgstr vacíos. Se recompilan los cinco MO conservando la cabecera gettext.
- No se modifica la lógica de catálogo, precios, compras, historial, WooCommerce, datos ni APIs. Se preserva la versión funcional 0.2.21 anterior.
- Persisten las tareas generales del Issue #2062: revisar literales PHP/JS fuera de gettext y validar los cinco idiomas en WordPress real en STAGING/Focazul antes de dar por finalizada la internacionalización completa.

## [0.2.21] — 2026-11-12 — Historial retrospectivo ordenado por fecha (#2596)

- Consultas de precio vigente y vista histórica ordenadas por `fecha DESC, id DESC`, de modo que una importación retrospectiva no reemplace el último estado comercial al comparar.
- Sin cambios en tarifas, margen, productos ni datos existentes.

## [0.2.20] — 2026-11-12 — Historial de precios vinculado al catálogo (#2589)

- Añade `seo_proveedores_productos_historico` con migración automática, fecha, costes del proveedor, PVP normal, precio de oferta y precio efectivo.
- Registra cambios de CSV, ediciones manuales y guardados de WooCommerce; conserva la primera captura como referencia de inicio sin inventar fechas anteriores.
- Incluye consulta de solo lectura «Price history» por producto en Inventario y chequeo de tabla en Autotest.
- No altera el cálculo existente de márgenes ni aplica descuentos.

## [0.2.19] — 2026-11-10 — Cabecera en tres zonas sin contenido duplicado (#2521)

- Izquierda: nombre, descripción local del plugin y un único enlace estático `Plugin URI` bajo el texto.
- Centro: desplegable más ancho con el historial local `CHANGELOG.md`, cerrado inicialmente.
- Derecha: versión y fecha reales del propio plugin.
- Se retira la segunda caja «Información del plugin», sin cambios en servicios, menús ni consultas externas.

## [0.2.18] — 2026-11-10 — Descripción visible desde el plugin (#2494)

- La descripción inmediatamente debajo del título administrativo procede de `Description:` del archivo principal, sin textos duplicados ni consultas externas.
- Se mantienen el enlace estático `Plugin URI`, el historial local y las funcionalidades anteriores.

## [0.2.17] — 2026-11-10 — Ficha local en el encabezado (#2494)

- Elimina consultas REST/caché del extracto y usa `Description` y `Plugin URI` locales.
- Conserva el enlace oficial y el historial, sin alterar servicios existentes.

## [0.2.16] - 2026-11-10 - Resiliencia del extracto oficial (#2489)

- Consulta exclusivamente la API REST pública de la página indicada en Plugin URI (autor del plugin), nunca páginas de la tienda del cliente.
- Conserva el último extracto oficial comprobado; los fallos de red no borran el texto. Caché de errores reducida a 5 minutos y versión nueva de clave para ignorar fallos antiguos cacheados.
- Si nunca se ha obtenido un extracto, muestra provisionalmente la Description incluida por el autor en el plugin; permite abrir la ficha oficial. No cambia operaciones comerciales ni requiere Core.
- Pruebas para recuperación tras fallos HTTP, JSON inválido y caché negativa; compatibles con la familia completa.

## [0.2.15] — 2026-11-09 — Ficha oficial del desarrollador y cabecera centrada en tres zonas (#2476)

- La cabecera distribuye identificación a la izquierda, dos desplegables alineados y centrados (extracto oficial a la izquierda e historial local a la derecha), y versión y fecha a la derecha; distribución adaptable a móvil.
- El enlace oficial se obtiene exclusivamente de Plugin URI, definido por el autor del plugin. Eliminados el formulario de URL y su acción de guardado; los ajustes antiguos de la tienda no pueden sobrescribirlo.
- El historial se lee del CHANGELOG.md incluido, plegado de inicio. Sin dependencias obligatorias entre plugins ni cambios en productos, pedidos, datos o funcionalidades existentes.

## [0.2.14] — 2026-11-08 — Información dinámica desde ficha oficial (#2443)

- El desplegable izquierdo consulta el excerpt publicado en la página Plugin URI, con caché y configuración independiente.
- Formulario sanitizado; soporte para desactivación y funcionamiento sin servicios externos. Historial local sin cambios.

## [0.2.13] — 2026-11-08 — Extracto público remoto opcional (#2443)

- Consulta opcional por HTTPS del excerpt REST de una ficha oficial configurada; muestra el enlace a esa página en un panel izquierdo plegado.
- Mantiene el historial propio en el panel derecho. Caché, permisos y escape de salida; sin servicios obligatorios ni cambios en datos.

## [0.2.12] - 2026-11-08 - Autotest funcional y de codigo (#2401)

- Conserva autotest funcional y JSON; nuevo Code Check independiente del propio plugin: PHP, WordPress, seguridad. Cinco velocidades, lotes y JSON separado. Sin PCP ni Core obligatorio.

## [0.2.11] — 2026-11-08 — Historial plegable en cabecera (#2382)

- Desplegable cerrado por defecto inmediatamente debajo del título, con el historial propio de `CHANGELOG.md`; sin nueva pestaña ni dependencia de otros plugins.
- Textos del título preparados para ES/EN/FR/DE/NL, salida escapada, desplazamiento vertical y mantenimiento de menús y funciones existentes.
- El paquete instalable y la subida incremental incluyen únicamente el historial raíz necesario. Sin cambios en base de datos ni servicios.

## [0.2.10] — 2026-11-07 — Cabecera administrativa de versión y fecha (#2336)

- Muestra título, versión activa y fecha de publicación en el administrador mediante Release Date.
- La fecha no depende de la hora de consulta ni del momento de copia por FTP. Sin cambios en servicios, datos, menús ni permisos.

## [Unreleased] — Ampliación del catálogo neerlandés (#2328)

- Añadidas 92 cadenas gettext ausentes a `nl_NL` para etiquetas administrativas y documentación del plugin; regenerado el MO neerlandés.
- La cobertura de claves continúa incompleta: quedan 179 entradas presentes en `es_ES` que faltan en `nl_NL`; no se afirma traducción íntegra ni validación visual.
- Sin modificar PHP funcional, datos de proveedores ni opciones de instalación.

## [Unreleased] — Revisión i18n (seguimiento #2062)

- Completada una entrada gettext previamente vacía en NL; conserva el mismo identificador fuente y no modifica la lógica de la tienda.
- Pendiente recompilar catálogos MO y validar cobertura frente al POT, en especial discrepancias entre idiomas; no supone traducción integral del plugin.

## [Unreleased] — Reutilización segura de traducciones (#2307)

- Completadas únicamente entradas gettext PO vacías con traducciones idénticas y no ambiguas ya existentes en otros catálogos TaxoCommerce.
- Regenerados los MO de los idiomas modificados. Se conservan los textos, identificadores técnicos, funciones y datos anteriores sin cambios.
- Esta corrección es parcial: los textos restantes, las cadenas fuera de gettext y la validación visual por idioma siguen abiertos en #2062.

## [Unreleased] — Regional WordPress locale fallback (#2295)

- Respeta primero los paquetes oficiales de WordPress .mo y .l10n.php para el locale exacto.
- Si falta un catálogo local regional, usa el catálogo existente del mismo idioma (es_ES, en_US, fr_FR, de_DE o nl_NL); no cambia la configuración ni el idioma del usuario.
- Sin cambios en lógica, datos, menús o dependencias del plugin. Las traducciones de contenido incompletas siguen abiertas en #2062.

### Plugin Check 2.1.0: corrección de i18n (Issues #2219 y #2223)

- Corregidos los cuatro errores de comentarios para traductores en los textos con marcadores de formato.
- Eliminadas de gettext las 24 etiquetas formadas exclusivamente por identificadores técnicos con `<code>`, sin cambiar su presentación ni traducciones del contenido funcional.
- Internacionalizados los resultados del Autocheck; se preserva una sola cabecera de resumen y los contratos de JSON, importación y plantillas.
- Añadida regresión para impedir que se vuelvan a traducir identificadores de código sin texto.

## [0.2.9] — 2026-11-05 — Internacionalización completa ES/EN/FR/DE (#2219)

- Manual de usuario y técnico traducido en los cuatro idiomas: 49 párrafos, 121 celdas, 19 cabeceras, 5 elementos de lista y 19 enlaces de navegación.
- Textos de inventario, plantillas, imágenes, compras y Autocheck pasados a gettext; PO/POT/MO completos con pruebas de regresión.
- Conserva el aislamiento de plantillas y los formatos de importación genéricos incorporados en 0.2.8 (#2218). No se restauran plantillas de proveedor precargadas.
- No altera consultas SQL, permisos, nonces, persistencia, aceptación o logística. Neerlandés sigue como idioma adicional sin cobertura completa garantizada.

## [0.2.8] — 2026-11-05 — Aislamiento de plantillas por instalación (Issue #2218)

- Eliminados los perfiles comerciales VEVOR, SATKIT y TodoTaladros que venían incorporados en PHP y aparecían automáticamente en todas las tiendas.
- «Plantillas CSV» muestra exclusivamente las asignaciones personalizadas guardadas en la opción local de cada WordPress; una instalación nueva muestra una lista vacía y permite crear, importar y exportar plantillas propias.
- Los formatos genéricos CSV canónico y actualización de precios siguen disponibles en el importador, sin contarse como plantillas de proveedor.
- Se mantiene la compatibilidad con el importador regional existente mediante selección explícita del proveedor y comprobación de cabeceras, sin precargar una plantilla comercial.
- Ajustes de Autocheck y pruebas de regresión para aislamiento entre tiendas, importación y protección de plantillas personalizadas.

## [0.2.7] — 2026-11-05 — Internacionalización (#2062)

- Se reutiliza el mecanismo gettext nativo de TaxoCommerce Core, sin introducir un cargador alternativo.
- Se preparan para gettext las pestañas y textos de administración, etiquetas de campos CSV, mensajes de error y resultados, compras, Autocheck y el manual.
- Actualización de catálogos por idioma; preservadas las claves, formularios, nonces, estados de proveedor y contratos WooCommerce.

## Unreleased - Familia i18n #2062

## [0.2.6] — 2026-11-05

- Issue #2198: formulario plegado en CSV Templates para crear plantillas reutilizables desde JSON o CSV/TXT subidos o texto pegado.
- Validación de correspondencias canónicas, campos obligatorios, límite de tamaño, nonce, permisos y protección frente a sobrescrituras accidentales. Exportación JSON de las plantillas personalizadas.
- Reutilización del almacenamiento actual de WordPress sin ejecutar código, importar productos ni modificar las plantillas integradas. Pruebas de regresión offline.



## [0.2.5] — 2026-11-03

- Pestaña homogénea «Autocheck» y descarga JSON del último informe, por usuario y sitio, con control de permisos y nonce.
- Issue #2150, PR #2151; rutas existentes conservadas y sin pruebas de escritura.

- Dominio gettext, carga de catalogos locales, etiquetas de menús y textos HTML de salida estáticos; catálogos PO/MO sincronizados con el texto fuente.

# CHANGELOG — TaxoCommerce Suppliers

## [0.2.4] — 2026-11-03

- Cabecera visual común basada en Core: nombre, icono, descripción, versión y diseño adaptable.
- Lógica funcional, pestañas y permisos intactos. Plugin autónomo sin dependencia de Core. Issue #2137.

> Historial maestro de versiones del plugin independiente. El origen monolítico se documenta en [`changelog.txt`](changelog.txt).

## [Unreleased]

## [0.2.3]

- Comprobación de nonce dentro de cada acción POST de importación CSV, plantillas, precios, imágenes y decisiones sobre proveedores, manteniendo permisos y contratos de formulario.
- Saneamiento previo de importes y de la asignación de columnas CSV sin cambiar la semántica del valor «-1»; saneamiento de URLs de imágenes externas.
- Preparado el identificador de la tabla de imágenes de proveedor mediante `%i`; consultas SQL directas del inventario propio justificadas solamente en las instrucciones afectadas y sin introducir cachés obsoletas.
- Mantenidos los nombres públicos de clases `TCSUP_*` por compatibilidad, con justificación local del prefijo, y las búsquedas WooCommerce limitadas por metadatos.
- Plugin Check y pruebas PHP/ZIP estrictas requeridas antes de fusionar. Sin cambios en monolítico ni publicación en producción.


## [0.2.2]

- Reestructurado y ampliado el Manual integrado: dos guías completas y diferenciadas, usuario y desarrolladores, con índice, H1/H2/H3, tablas, funcionamiento y riesgos reales.
- Documentados flujos de CSV, decisiones, creación de borradores WooCommerce, precios, imágenes, compras, arquitectura, claves, hooks, permisos, pruebas y despliegue.
- Ampliadas las regresiones smoke y los estilos adaptables del manual; sin cambios de lógica de negocio ni del monolítico.


- Documentación integrada de usuario y técnica en la pestaña Manual del módulo independiente.
- Autotest manual de solo lectura para componentes, hooks, integración WooCommerce, plantillas, ajustes y esquema, con permisos y nonce.
- Conservadas las seis pestañas anteriores y añadidas Manual y Autotest; ampliada la verificación smoke.

## [0.2.1]

- Incorporadas las pestañas Manual y Autotest dentro de TaxoCommerce Suppliers.


## [0.2.0]

* Move WooCommerce sale-to-supplier purchasing from Logistics into Suppliers.
* Add Purchasing dashboard with supplier source, cost, purchase URL, and missing-source detection.

## [0.1.0]

* Initial independent Suppliers module.

## Fuentes

- [`changelog.txt`](changelog.txt), etapa monolítica.
- [`docs/PLUGIN-HISTORY-SOURCES.md`](../docs/PLUGIN-HISTORY-SOURCES.md), PR y referencias históricas.

## Actualizaciones

Para nuevas funcionalidades se edita este `CHANGELOG.md`. Antes de publicar, se debe reflejar el resumen de la versión en `readme.txt`, que es el único Changelog mostrado automáticamente por WordPress.org.
