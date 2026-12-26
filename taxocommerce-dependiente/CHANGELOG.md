## [0.3.82] — 2026-12-26 — Filtros debajo del recorrido de búsqueda

- Move the dynamic result filters below the search trace in the left column. Product results use the full right column; the shared facet renderer continues to operate from the outer Dependiente layout.

## [0.3.81] — 2026-12-26 — Consulta pública mediante query var registrado

- Replace direct `$_GET` access with a registered public `dep_q` query var and `get_query_var()`. The storefront handoff still restores and auto-runs the initial query, while removing the Plugin Check nonce warning without suppressing the sniff. Extend regression assertions.

## [0.3.80] — 2026-12-26 — Recuperación de búsquedas desde portada

- Restore the `dep_q` query sent by desktop/mobile storefront forms into the public Dependiente search field and automatically execute one initial search when non-empty. Direct visits without a query remain idle; manual searches, clarifications, feedback and REST transport are unchanged. Regression coverage in `tests/public-layout-smoke.php`.

## [0.3.79] — 2026-12-15 — L4 atributos canónicos (#3675)

- L4 canonical Vocabulary evidence (#3675): optionally read active canonical product assignments with term, numeric value, range, units and original value, store and verify structured learned signals separately from native WooCommerce and textual evidence. Brand/model alone cannot pass L4. Distinguish absent provider, empty data and incomplete reads. Preserve L2/L9, ranking, thresholds and catalogue data. Re-run L4 individually to rebuild the snapshot.

## [0.3.78] — 2026-12-14 — Adquisición e integridad L2 (#3644)

- L2 acquisition audit (#3644): read the complete native product fields, retain existing sealed fingerprints and portable receipts, and validate a deterministic sample of up to 180 products against live field fingerprints and persisted memory. No customer questions or ranking searches during L2. Report verified, empty, changed and missing-receipt fields separately, retaining the configured quality threshold and coverage guard. The legacy pass_top8 storage slot remains a compatibility count for L2 only; quality_metric=inventory_integrity identifies its meaning. Preserve the 0.3.77 public lexical search, L4/L9 exams, all catalogue data and prior learning; old L2 rank reports require reevaluation. Canonical-only Vocabulary attributes are outside this native corpus.

## [0.3.77] — 2026-12-14 — Recuperación textual L2 (#3633)

- L2 native retrieval (#3633): exact WooCommerce SKU lookup and intersection of historic normalized SKU tokens, mixed native text/taxonomy searches, decimal/unit variants and fair bounded candidate verification. Full verified SKU outranks partial matches. Preserve sealed source fingerprints, receipts, prior course and 88% threshold; refresh only the L2 evaluator revision. Classified attributes stored exclusively in optional Vocabulary canonical tables remain outside native WooCommerce fields; no catalogue writes or cross-plugin dependency. Re-examination with live catalogue required.

## [0.3.76] — 2026-12-12 — Lectura y recuperación textual L2 (#3532)

- L2 native textual recovery (#3532): read full title, excerpt, product description, SKU, native tags, attributes, categories and brands before preview truncation. Keep the original WooCommerce catalogue as the lexical corpus, with compact source-field fingerprints and a single portable receipt per learned product revision, not duplicated descriptions. Retrieve original customer words independently of semantic rewriting, verify terms across native fields and preserve L4/L9 technical constraints. L2 samples up to three independent source-field probes per product; report receipt failures, changed sources, bounded candidate retrieval and source rank separately. M12 and individual product refresh use the same material. Only previous L2 reports are invalidated; no other lesson is reset or automatically launched. Native query pools and candidate checks are bounded; production-scale latency and coverage require validation on staging.

## [0.3.75] — 2026-12-11 — Formación técnica L4/L9 y ejecución individual (#3525)

- Technical learning and individual lessons (#3525): freeze source-backed typed specifications from title, excerpt, complete product description, native attributes and labelled tags before the legacy preview truncation; normalize units and report contradictions. L4 stores and examines product feature signals rather than title identity, reports coverage and missing evidence; L9 reserves typed signals and evaluates family plus verified conditions without forcing the original SKU. Explicit exact technical requests exclude incompatible or unverified live candidates; broad requests retain prior ranking. Individual L1-L10 and M11 runs preserve the original course, use existing CPU limits and new snapshots, stop at the selected lesson and retain other lessons, active identical memory and audit history. M12 uses the same extractor; no automatic full reset or catalog writes. Re-run L4 and L9, and optionally L8/L10 for fresh regression reports.

## [0.3.74] — 2026-12-11 — Exportación portable por bloques (#3511)

- Portable knowledge export (#3511): replace the single long PHP download with authenticated cursor-based requests bounded by rows, encoded bytes and processing time; independent CPU priority 1–5 with adaptive delays, progress, pause/resume and same-page retry. Browser assembles compatible complete v1 JSON and smaller standalone import parts. Preserve all original fields and inactive rows, detect count changes and SQL failures, no public temporary files. Requires the export page to remain open; stop learning during export for consistency. Import and full backup formats are unchanged.

## [0.3.73] — 2026-12-11 — Second cleanup 3/5 (#3497)

- Second cleanup 3/5 (#3497): physically remove seven unused methods (314 definition lines), including the obsolete unreferenced host-wide CPU controller, two replaced interpreter administration views and a redundant log path helper. Retain the inert old CPU file only to overwrite installed copies; active load regulation, original interpretation, integrated M11/M12, current log, course, API/FAQ contracts and data remain unchanged. Preserve historical build_interpreter and audit contracts pending independent compatibility review. Extend independent-worker and family reference regressions; align the old parity assertion with the current integrated UI.

## [0.3.72] — 2026-12-11 — Cobertura L9 y persistencia M12 (#3487)

- L9/M12 (#3487): correct the collision between queue status and internal exam verdict that corrupted M12 #22 status records and could exceed the varchar(20) column; validate canonical queue status and capture bounded database failure categories. Preserve the affected historical snapshot and start a fresh run when resuming an interrupted v1 exam. Improve family recognition with brand aliases, leading descriptors, and corroborated title/category phrases; use explicit title-backed technical tags, and record simplified exams separately from full exams. Retain tri-state grading and preserve public search, M11, catalog and source signatures.

## [0.3.71] — 2026-12-10 — Examen L9 verificable (#3476)

- L9 evidence-backed exam (#3476): distinguish explicit model identity, family and verifiable requirements; classify each candidate as matches, does not match or unknown using native WooCommerce evidence. Retain complete ranges and avoid ambiguous source measurements. Report confirmed Top1/3/8, precision and coverage; M12 defers unverifiable units, preserving previous knowledge and original snapshots. Public search/ranking and historical M11 unchanged. Conservative first release: no inferred compatibility, cross-unit conversions or unsupported measurement roles.

## [0.3.70] — 2026-12-09 — Limpieza 3/6: workers independientes (#3391)

- Cleanup 3/6 (#3391): retire the old central-supervisor registrations, callbacks, no-op compatibility branches and repeated manager-unavailable log warnings from Academy, M12 and Linguist. Keep native Cron, authenticated browser fallback, current worker locks, cooldowns, learning and checkpoints. Preserve the active Linguist worker and monitoring payload. Add independent-worker, functional Autocheck and Code Check regressions; update the administration guide in five languages.

## [0.3.69] — 2026-12-08 — Aviso de consumo de recursos en aprendizaje (#3421)

- Añade una advertencia traducida en el selector de prioridad: el aprendizaje y mantenimiento pueden utilizar CPU y memoria de forma intensiva; recomienda prioridades 1–2 en alojamiento compartido y evitar trabajos simultáneos. Distingue la autorregulación local del límite global. No modifica la prioridad guardada, los procesos ni la tienda pública.

## [0.3.68] — 2026-12-06 — Filtros laterales en recomendaciones comerciales (#3333)

- Las recomendaciones mostradas por REST ofrecen filtros de precio, marca, etiquetas y atributos WooCommerce existentes; solo se muestran facetas con valores observados.
- Reutiliza opcionalmente los recursos de TaxoCommerce Templates y conserva el sistema de búsqueda y comparación previo.
- El filtrado se aplica únicamente a los productos recomendados actualmente, sin modificar la clasificación semántica ni los datos del catálogo.

## [0.3.67] — 2026-12-06 — Eliminar nota técnica L9 de la página pública (#3331)

- Eliminado exclusivamente el párrafo visible al comprador que mencionaba conocimiento semántico, memoria L9 y feedback.
- Se conserva sin cambios el aprendizaje, las búsquedas REST, el comparador, el feedback y los contenidos comerciales.

## [0.3.66] — 2026-12-06 — Comparativa de productos en Dependiente (#3319)

- Las tarjetas recomendadas permiten comparar entre 2 y 4 productos utilizando el mismo componente de comparativas de TaxoCommerce Templates y datos canónicos WooCommerce; no se duplican tablas, atributos ni lógica de selección.
- Las recomendaciones cargadas mediante REST inicializan el comparador compartido al actualizarse el DOM; se elimina automáticamente la selección anterior en consultas sucesivas.
- Integración opcional: sin Templates, con el componente no disponible o menos de dos productos comparables, las tarjetas conservan el funcionamiento original.
- No se modifica ranking semántico, lecciones L1–L10, M11/M12, feedback, bloques VEVOR/Amazon o disposición general.

## [0.3.65] — 2026-12-05 — Amazon en Dependiente como en categoría WooCommerce (#3295)

- Dependiente invoca directamente `dht_render_amazon_category_block()` con la categoría confirmada, el modo `dynamic` de Templates y `affiliate_only` para evitar OAuth de Creators API.
- Eliminada una segunda comprobación previa del Partner Tag que podía ocultar íntegramente el bloque; el renderizador compartido mantiene su control de enlaces etiquetados.
- Sin cambios en selección de resultados, VEVOR, configuración de Afiliados, categorías, M12 ni componentes externos. Añadida prueba del renderizado aunque el helper heredado devuelva un tag vacío.

## [0.3.64] — 2026-12-05 — Amazon Afiliados sin OAuth (#3286)

- Dependiente utiliza la plantilla Amazon compartida en modo de enlaces de búsqueda por categoría, sin invocar Creators API ni depender de sus credenciales o del error HTTP 401.
- Mantiene la integración básica por Partner Tag y las secciones de resultados, navegación y VEVOR. Complementa Templates 0.4.40, que prioriza la configuración actual del identificador de afiliación.
- Prueba de regresión para activar el modo básico. Conserva íntegra la formación continua M12 0.3.63 y sus traducciones.

## [0.3.63] — 2026-12-05 — Continuidad de los lotes M12 (#3281)

- Integrate M12 with the optional process supervisor used by Academy and a native authenticated browser batch driver. All cron, supervisor and browser requests use the same connection-owned lock, snapshot identity, persisted next-eligible time, regulated batch and transaction checkpoint. Recover missing/overdue cron on ordinary visits; a failed cron schedule no longer prevents an eligible batch. The browser requests one batch at a time until completion, stop or error, with backoff; background operation still needs WordPress requests, cron or a supervisor. The browser renews its batch nonce after authenticated replies, allowing long sessions to continue; an expired login still requires authentication. No change to learning content, thresholds, previous snapshots or L1–L10. Issue #3281.

## [0.3.62] — 2026-12-04 — Progreso visible de M12 (#3274)

- Show live M12 progress from committed checkpoints. During detection show scanned records and completed source groups; during learning show exact resolved/total, successful, failed, deferred and pending units. Display last committed progress and scheduled execution (including overdue or missing schedule); refresh only the progress and quality tables through a read-only authenticated AJAX request while visible, with backoff on errors. Existing learning, scheduling, priority, data and diagnostics stay unchanged. Issue #3274.

## [0.3.61] — 2026-12-04 — Tarjetas ilustradas y presentación de afiliados (#3272)

- El bloque de categoría principal elimina el título redundante y conserva el enlace y su descripción.
- Las categorías relacionadas muestran la imagen de su miniatura WooCommerce y los artículos/páginas muestran su imagen destacada, en tarjetas tipo revista y con alternativa visual si no hay imagen.
- La selección genérica de VEVOR se presenta con el título «Otros productos de VEVOR» sin atribuir productos aleatorios a una categoría concreta.
- Amazon conserva el bloque comercial original cuando existe Partner Tag. Si falta, se evita publicar enlaces de afiliación incorrectos y los administradores reciben un aviso de configuración.
- Sin cambios en Templates, Suppliers, entrenamiento o servicios de búsqueda.

## [0.3.60] — 2026-12-04 — Scroll sin columna lateral en resultados extendidos (#3265)

- El recorrido de la búsqueda deja de ser fijo al desplazarse: se mantiene junto a la respuesta y resultados, sin solapar los contenidos posteriores.
- Las categorías relacionadas, los enlaces internos y los assets VEVOR/Amazon conservan su distribución a todo el ancho, con separación visual respecto a la zona de resultados.
- No se modifica la lógica de búsqueda, aprendizaje, feedback o afiliación; se mantiene el diseño adaptable en móviles.

## [0.3.59] — 2026-12-04 — Footer comercial y bloques de afiliados tras resultados (#3262)

- Las páginas dedicadas reutilizan el footer completo de TaxoCommerce Templates cuando está activo, sin duplicar cierre HTML ni `wp_footer()`. Sin Templates se conserva el footer propio y autónomo.
- Tras resultados confirmados se muestran, si hay categoría válida y datos reales, los assets existentes de VEVOR y Amazon de Templates en su diseño original. No se inventan productos ni enlaces.
- Los bloques comerciales desaparecen al iniciar otra consulta o al solicitar aclaraciones, y no sustituyen categorías ni resultados de WooCommerce.
- No se modifica la lógica de selección, la configuración comercial, las APIs de afiliación ni los plugins Templates o Suppliers.
- Pruebas de contratos visuales, renderizado opcional y regresiones actualizadas.

## [0.3.58] — 2026-12-04 — Cabecera comercial compartida y autónoma (#3260)

- En páginas dedicadas, Dependiente reutiliza de forma opcional la cabecera de TaxoCommerce Templates, con el mismo logotipo, buscador, navegación GeneratePress y accesos que la portada.
- Se emplea el modo compacto ya previsto en Templates, sin duplicar barras promocionales, campañas ni migas de pan dentro del Dependiente.
- Se preserva la cabecera autónoma del plugin si Templates no está instalado o no tiene habilitada la publicación; no se modifican las plantillas ni el aprendizaje de otros módulos.
- Una única estructura HTML, `wp_head()`, `wp_footer()` y menú por respuesta; regresión estructural incluida.

## [0.3.57] — 2026-12-04 — Imágenes de proveedores en resultados (#3252)

- Las fichas de resultados del Dependiente conservan la prioridad de las imágenes destacadas de WooCommerce.
- Cuando no hay imagen local válida, se consulta opcionalmente el registro de imágenes de proveedor asociadas al mismo producto, priorizando la imagen principal y descartando registros inactivos o URL no válidas.
- Sin descargas a Medios, sin cambiar Suppliers, sin dependencia obligatoria de otros módulos y con marcador de posición si no existe ninguna imagen.
- Prueba de regresión de resolución de imágenes añadida.

## [0.3.56] — 2026-12-04 — Plantilla comercial completa y navegación contextual (#3248)

- Recuperada la distribución solicitada: cabecera y menú del sitio, imagen destacada del Dependiente junto al buscador en fila superior, registro lateral a la izquierda y resultados a la derecha.
- Tras las respuestas aparecen, a todo el ancho, la categoría relacionada con nombre, descripción y enlace reales, categorías padre/hijas y enlaces a contenidos editoriales publicados que mencionen expresamente esa categoría.
- Bloques de jerarquía, FAQs o proveedores (por ejemplo, VEVOR y Amazon) opcionales mediante filtro estándar de WordPress `taxocommerce_dependiente_related_sections`, con URLs verificadas y ocultación cuando faltan datos. Nunca se inventan categorías, productos, precios o enlaces afiliados.
- Se preservan las fichas de productos, las aclaraciones cuando hay ambigüedad, el feedback tras los productos, el transporte REST existente y el diseño adaptable.
- No se cambia el aprendizaje L1–L12, su clasificación, las tablas, las configuraciones ni otros plugins. Prueba de diseño y de relaciones nativas / filtros de proveedores incorporadas al despliegue.

## [0.3.55] — 2026-12-04 — Recuperar tarjetas comerciales y aclaraciones (#3242)

- Recuperada la presentación comercial de las plantillas antiguas del Dependiente (`includes/dependiente/assets/js/seo-dependiente.js` y variante v3) dentro del frontend genérico moderno.
- Consultas con evidencia suficiente muestran fichas de WooCommerce con imagen, título, precio, disponibilidad, enlace al producto y categorías relacionadas debajo. Sin imágenes/precios se muestran alternativas seguras.
- Solo las consultas ambiguas muestran preguntas de aclaración en tarjetas seleccionables, a partir de las opciones semánticas existentes; se mantienen profundidad máxima y validaciones del feedback.
- La valoración Sí/No se presenta después de los productos y no sustituye los resultados. Se mantiene la trazabilidad de búsqueda en la columna izquierda.
- Sin cambios en rankings, L1–L12, tablas, consultas de aprendizaje ni SEO de la tienda; sin dependencia del plugin histórico ni de Templates/Core.
- Añadidas pruebas de regresión de presentación y contratos. Pendiente validar visualmente en STAGING.

## [0.3.54] — 2026-12-03 — Compatibilidad de plantilla en páginas heredadas (#3214)

- Permite que las páginas dedicadas con el shortcode anterior `taxocommerce_dependiente_productos` utilicen el Dependiente moderno y su plantilla aislada **solo si ningún otro plugin registra ese shortcode**; nunca reemplaza los handlers de otras instalaciones.
- Corrige el caso real de STAGING, donde el plugin moderno responde en REST pero la página aún conserva el shortcode antiguo sin intérprete. No modifica la base de datos ni los contenidos de WordPress.
- Añade pruebas de coexistencia y de selección de plantilla para contenido antiguo y moderno. Sin cambios en búsqueda, lecciones L1–L12, feedback ni datos de producción.

## [0.3.53] — 2026-12-03 — Recuperar plantilla pública independiente (#3214)

- Recupera una plantilla propia y de ancho completo para las páginas dedicadas al Dependiente. Evita la cabecera desproporcionada, el menú lateral y el pie dentro de la columna provocados por el envoltorio general del tema.
- Conserva wp_head, wp_body_open, wp_footer, título y contenido original de WordPress, así como las integraciones SEO, consentimiento y analítica que utilicen estos hooks.
- Una página que contiene el shortcode entre otros contenidos o que ya tiene una plantilla propia mantiene su tema; el plugin no depende de GeneratePress ni de TaxoCommerce Templates y no configura rutas por cliente.
- Conserva imagen pequeña, registro de consulta a la izquierda, respuesta/feedback y resultados condicionales a la derecha; sin cambios en búsqueda, motor de aprendizaje ni datos.
- Añade pruebas de selección de plantilla, bloques de shortcode de WordPress, preservación de hooks y aislamiento del resto de páginas. No se despliega a producción.

## [0.3.52] — 2026-12-03 — L9 source-backed question generation (#3208)

- Rebuild L9 exam wording from frozen title and corroborated source facts: retain product identity, complete measurements, explicit constraints and model tokens; select relevant attributes and context instead of concatenating generic classifications. Preserve legacy snapshot signatures and existing grading scope, thresholds, memory and frontend. Mark older L9/L10 reports stale; no automatic restart or re-examination. Add report-derived regression fixtures and independent-catalog tests. Issue #3208.

## [0.3.51] — 2026-12-03 — Diseño de consulta e imagen lateral (#3204)

- Restaura la distribución anterior del Dependiente: registro de la consulta e interpretación en una columna izquierda, respuesta del Dependiente y valoración explícita («Sí»/«No») en la columna principal, y productos debajo de la respuesta solo cuando existan resultados. La valoración se registra como evidencia de feedback sin modificar automáticamente el aprendizaje.
- Muestra la imagen destacada de la página en tamaño pequeño dentro de la columna izquierda y prioriza el espacio del formulario, las respuestas, las aclaraciones y los resultados.
- Evita duplicar la imagen gigante que GeneratePress sitúa por encima de la página. Los estilos se aplican exclusivamente a páginas con el shortcode moderno y se adaptan a móviles; sin URLs de imágenes ni IDs de página específicos.
- Añade comprobaciones de regresión del HTML, encolado de CSS, página sin imagen y aislamiento de otras páginas.
- Sin cambios en REST, lógica de búsqueda, L1–L12, datos ni feedback; no se modifica producción.

## [0.3.50] — 2026-12-03 — M12 individual learning diagnostics (#3182)

- Add read-only per-source M12 diagnostics from already stored failed/deferred items, with exact failed exam queries, ranking evidence, thresholds, actionable source observations, and separate editor CSV and technical JSON exports. Paginate in the admin, stream exports with authenticated run scope, protect CSV formulas, and keep source observations distinct from proven causes. Preserve original audit JSON, all checkpoints, learning, thresholds, content, M11 and automatic maintenance. Issue #3182.
- Use uniquely prefixed internal PHP classes after strict Plugin Check identified the legacy three-letter class prefix. Preserve the two optional compatibility aliases used by System Check and Auditor; no changes to tables, options, cron hooks, source data or learning state.

## [0.3.49] — 2026-12-01 — Manual M12 continuous training (#3172)

- Add manual, resumable M12 continuous training of changed published products, product categories, pages, posts and available FAQ/Vocabulary/cross sources. Compare immutable course signatures and successful M12 units, traverse by ID, preserve original snapshots and M11, evaluate applicable L1–L10 phases per source, commit passing units transactionally and retain failures/deferred changes for another run. Add per-source progress, Top 1/3/8 audit JSON, backup/restore and restart guards, shared CPU regulation, translated controls and manuals. Restore L2 identity during existing automatic product refresh. Issue #3172.
- Each changed source has its own applicable quality checks; failure rolls back only that unit. Existing automatic maintenance remains separate. No historical L1–L10 exam is overwritten. A scan reads all current/previously learned IDs, but unchanged signatures are never retrained.

## [0.3.48] — 2026-11-30 — Traducciones administrativas de Autocheck y Code Check (#3135)

- Añade 82 claves gettext en ES/EN/FR/DE/NL (410 entradas), manteniendo las 368 anteriores; 450 claves y 2.250 traducciones en total.
- Completa 73 controles, mensajes y avisos de Code Check y cabecera, y nueve etiquetas y mensajes de Autocheck, permisos y JSON. Regenera los cinco MO y amplía la regresión POT/PO/MO.
- Sin cambios en aprendizaje, búsqueda, respuestas, datos, permisos, manual existente ni otros plugins.

## [0.3.47] — 2026-11-29 — Complete integrated manual translations (#3044)

- Complete the remaining 34 technical manual passages in ES/EN/FR/DE/NL (170 newly filled entries). All five catalogs now cover 368 of 368 extracted gettext keys (1,840 translated entries). Preserve technical identifiers, existing translations, learning data, generated text, permissions and search behavior. Rebuild and verify five independent PO/MO pairs; require complete POT/PO/MO coverage in the catalog regression.

## [0.3.46] — 2026-11-29 — Integrated manual translations (#3044)

- Translate 62 manual labels, section headings, table descriptions and introductory texts in ES/EN/FR/DE/NL (307 newly filled entries, including the English and French Content label). All five catalogs now cover 334 of 368 extracted gettext keys. Rebuild and verify PO/MO pairs, preserve previous translations, technical identifiers, generated content, learning data and search behavior. Leave 34 longer technical manual passages per locale for the next review.

## [0.3.45] — 2026-11-19 — Administration gettext coverage (#2783)

- Translate the remaining 41 administration notices and explanatory controls in ES/EN/FR/DE/NL, including learning/Academy progress, diagnostics, backups, portable knowledge import, permission errors and Linguist export.
- Complete the French "Origen" field label and rebuild all five PO/MO catalog pairs. Leave long user-manual prose and generated assistant knowledge, reasoning, customer answers, catalog content and semantic export data untouched.
- Extend the existing gettext regression to require translations of all source-referenced administration messages and byte-for-byte PO/MO agreement across the five locales.
- No changes to the learning engines, L1–L10/M11/M12 execution, scheduled jobs, database, security controls or WooCommerce integration.

## [0.3.44] — 2026-11-13 — Code Check equiparado a Core 0.4.82 (#2626)

- Code Check equiparado a Core 0.4.82: reglas autónomas PHP/WordPress/seguridad, clasificación por gravedad, detalles de archivos y recomendaciones, resumen y JSON; sin modificar el Autotest funcional. Issue #2626.
- Continúa siendo una revisión estática independiente del Plugin Check oficial, con ejecución por bloques y control de CPU.

## [0.3.43] — 2026-11-13 — Traducciones del manual de usuario y controles de aprendizaje (#2062)

- Añade 46 traducciones por idioma en ES/EN/FR/DE/NL (230 entradas) del manual: inicio del aprendizaje, prioridades, lecciones, intérprete, mantenimiento M12, calidad y reevaluación, buscador, conocimiento portable, backups, logs y preguntas frecuentes.
- Conserva numeración de las secciones 7–11 en los cinco idiomas y los identificadores técnicos, y recompila los MO sin entradas vacías.
- Refuerza el test de gettext para detectar la ausencia de la sección de búsqueda en la documentación traducida, sin modificar lógica, datos, cron, aprendizaje, WooCommerce ni importación.
- Restan 136/137/138/136/136 entradas gettext pendientes (ES/EN/FR/DE/NL); no se declara completada la interfaz ni validado cada literal de PHP/JS.

## [0.3.42] — 2026-11-12 — Traducciones de conocimiento, copias y controles de Dependiente (#2062)

- Traduce 87 cadenas adicionales en los cinco idiomas ES/EN/FR/DE/NL (435 entradas gettext). Incluye restauración, backup, conocimiento portable, importación/fusión, aprendizaje, categorías de documentación y títulos de manuales.
- Mantiene intactas las reglas de aprendizaje, la base de datos, procesos L1-L10/M11/M12, seguridad, API y los datos existentes. Los MO se regeneran con solo las cadenas traducidas y cabeceras válidas.
- Amplía el test i18n para exigir la traducción de controles y documentación en los cinco idiomas.
- Persisten 182/183/184/182/182 cadenas vacías en los PO (ES/EN/FR/DE/NL), principalmente textos descriptivos largos, más los textos todavía no extraídos desde PHP/JS.

## [0.3.41] — 2026-11-10 — Cabecera en tres zonas sin contenido duplicado (#2521)

- Izquierda: nombre, descripción local del plugin y un único enlace estático `Plugin URI` bajo el texto.
- Centro: desplegable más ancho con el historial local `CHANGELOG.md`, cerrado inicialmente.
- Derecha: versión y fecha reales del propio plugin.
- Se retira la segunda caja «Información del plugin», sin cambios en servicios, menús ni consultas externas.

## [0.3.40] — 2026-11-10 — Descripción visible desde el plugin (#2494)

- La descripción inmediatamente debajo del título administrativo procede de `Description:` del archivo principal, sin textos duplicados ni consultas externas.
- Se mantienen el enlace estático `Plugin URI`, el historial local y las funcionalidades anteriores.

## [0.3.39] — 2026-11-10 — Ficha local en el encabezado (#2494)

- Elimina consultas REST/caché del extracto y usa `Description` y `Plugin URI` locales.
- Conserva el enlace oficial y el historial, sin alterar servicios existentes.

## [0.3.38] - 2026-11-10 - Resiliencia del extracto oficial (#2489)

- Consulta exclusivamente la API REST pública de la página indicada en Plugin URI (autor del plugin), nunca páginas de la tienda del cliente.
- Conserva el último extracto oficial comprobado; los fallos de red no borran el texto. Caché de errores reducida a 5 minutos y versión nueva de clave para ignorar fallos antiguos cacheados.
- Si nunca se ha obtenido un extracto, muestra provisionalmente la Description incluida por el autor en el plugin; permite abrir la ficha oficial. No cambia operaciones comerciales ni requiere Core.
- Pruebas para recuperación tras fallos HTTP, JSON inválido y caché negativa; compatibles con la familia completa.

## [0.3.37] — 2026-11-09 — Ficha oficial del desarrollador y cabecera centrada en tres zonas (#2476)

- La cabecera distribuye identificación a la izquierda, dos desplegables alineados y centrados (extracto oficial a la izquierda e historial local a la derecha), y versión y fecha a la derecha; distribución adaptable a móvil.
- El enlace oficial se obtiene exclusivamente de Plugin URI, definido por el autor del plugin. Eliminados el formulario de URL y su acción de guardado; los ajustes antiguos de la tienda no pueden sobrescribirlo.
- El historial se lee del CHANGELOG.md incluido, plegado de inicio. Sin dependencias obligatorias entre plugins ni cambios en productos, pedidos, datos o funcionalidades existentes.

## [0.3.36] — 2026-11-09 — Ampliación i18n del panel Dependiente (#2062)

- Completadas 87 cadenas de control en ES/EN/FR/DE/NL para aprendizaje L1–L10, M11/M12, autotest, diagnósticos y copia de seguridad.
- Recompilados cinco catálogos MO/PO, respetando el catálogo original y marcadores gettext/printf; prueba de regresión del catálogo incluida en CI.
- Preservados los cambios de 0.3.35 de ficha oficial y cabecera, sin alterar aprendizaje, datos ni procesos.
- Sigue pendiente la traducción de las demás cadenas y la auditoría de literales fuera de gettext.

## [0.3.35] — 2026-11-08 — Información dinámica desde ficha oficial (#2443)

- El desplegable izquierdo consulta el excerpt publicado en la página Plugin URI, con caché y configuración independiente.
- Formulario sanitizado; soporte para desactivación y funcionamiento sin servicios externos. Historial local sin cambios.

## [0.3.34] — 2026-11-08 — Extracto público remoto opcional (#2443)

- Consulta opcional por HTTPS del excerpt REST de una ficha oficial configurada; muestra el enlace a esa página en un panel izquierdo plegado.
- Mantiene el historial propio en el panel derecho. Caché, permisos y escape de salida; sin servicios obligatorios ni cambios en datos.

## [0.3.33] - 2026-11-08 - Autotest funcional y de codigo (#2401)

- Conserva autotest funcional y JSON; nuevo Code Check independiente del propio plugin: PHP, WordPress, seguridad. Cinco velocidades, lotes y JSON separado. Sin PCP ni Core obligatorio.

## [0.3.32] — 2026-11-08 — Historial plegable en cabecera (#2382)

- Desplegable cerrado por defecto inmediatamente debajo del título, con el historial propio de `CHANGELOG.md`; sin nueva pestaña ni dependencia de otros plugins.
- Textos del título preparados para ES/EN/FR/DE/NL, salida escapada, desplazamiento vertical y mantenimiento de menús y funciones existentes.
- El paquete instalable y la subida incremental incluyen únicamente el historial raíz necesario. Sin cambios en base de datos ni servicios.

## [0.3.31] — 2026-11-07 — Cabecera administrativa de versión y fecha (#2336)

- Muestra título, versión activa y fecha de publicación en el administrador mediante Release Date.
- La fecha no depende de la hora de consulta ni del momento de copia por FTP. Sin cambios en servicios, datos, menús ni permisos.

## [Unreleased] — Reutilización segura de traducciones (#2307)

- Completadas únicamente entradas gettext PO vacías con traducciones idénticas y no ambiguas ya existentes en otros catálogos TaxoCommerce.
- Regenerados los MO de los idiomas modificados. Se conservan los textos, identificadores técnicos, funciones y datos anteriores sin cambios.
- Esta corrección es parcial: los textos restantes, las cadenas fuera de gettext y la validación visual por idioma siguen abiertos en #2062.

## [Unreleased] — Regional WordPress locale fallback (#2295)

- Respeta primero los paquetes oficiales de WordPress .mo y .l10n.php para el locale exacto.
- Si falta un catálogo local regional, usa el catálogo existente del mismo idioma (es_ES, en_US, fr_FR, de_DE o nl_NL); no cambia la configuración ni el idioma del usuario.
- Sin cambios en lógica, datos, menús o dependencias del plugin. Las traducciones de contenido incompletas siguen abiertas en #2062.

## Unreleased - Familia i18n #2062


## [0.3.30] — 2026-11-06 (Issue #2252)

- La regresión lingüística de M11 utiliza índices por primera palabra y concepto de acción, sin recorrer las más de 33.000 expresiones activas por cada consulta. La memoria se invalida tras altas o actualizaciones.
- Cada expresión de la regresión activa o la fase de hipótesis guarda un marcador antes de evaluarse y confirma el cursor y los contadores al terminar, sin doble cómputo desde el supervisor.
- Ante dos interrupciones consecutivas del mismo identificador, se registra el caso como deuda de evaluación (rechazado y en cuarentena), se avanza y se mantiene el progreso de L1–L10; errores PHP recuperables quedan asociados al identificador.
- Se registran identificador y duración de evaluaciones lentas, preservando el curso anterior, las cinco velocidades y la memoria aprendida.
- Prueba autónoma con 33.409 expresiones y recuperación de cursor 348 tras interrupciones; sin modificar datos de ninguna tienda.

## [0.3.29] — 2026-11-06

- Mostrar 100 % de progreso para snapshots de lecciones vacías (`skipped_empty`) ya cerradas, con 0/0 elementos y sin aprobar exámenes ni crear aprendizaje ficticio.
- Los estados pendientes, en ejecución y con error conservan su progreso real. No cambia el motor L1-L10 ni el mantenimiento incremental M12. Issue #2243.

## [0.3.28] — 2026-11-05

- Las lecciones con cero fuentes se registran como `skipped_empty`, sin puntuación ficticia ni conocimiento inventado; la formación continúa en la siguiente lección.
- L1 puede aprender categorías sin productos. Se elimina la restricción introducida en 0.3.27 para arrancar cursos manuales sin productos.
- Rescate autónomo y limitado de WP-Cron cuando el supervisor no está disponible: máximo cuatro ticks por visita autorizada al panel y 2 segundos por petición; respeta bloqueo del trabajador y no reinicia el curso.
- El panel distingue «Sin material» y «Lección omitida; no evaluada», conservando snapshots y auditoría.

## [0.3.27] — 2026-11-05

- Guardas de Inicio/Reinicio: sin productos publicados no se inicia una formación imposible y no se borran los datos del cliente.
- El watchdog informa del catálogo vacío en cursos recién iniciados y cambia el estado a error, conservando snapshots ya existentes.
- El panel actualiza el progreso también durante la foto fija y el aprendizaje (20 segundos; no interrumpe la edición de formularios).
- Pruebas de tienda vacía, con producto y recuperación sin pérdida de datos.

## [0.3.26] — 2026-11-05

- Primera instalación con al menos un producto WooCommerce publicado: **programa** el aprendizaje L1–L10 por lotes desde la tienda local, tras crear los esquemas vacíos. No ejecuta un escaneo masivo durante la activación.
- Sin productos publicados: queda en reposo sin inventar conocimiento.
- Reactivaciones, actualizaciones y sitios con conocimiento o cursores previos: no reinician aprendizaje ni borran datos.
- Prueba aislada de arranque, ausencia de productos, registros preexistentes y errores SQL; se mantienen los controles Iniciar/Detener y el regulador existente.

## [0.3.25] — 2026-11-05

- Instalación nueva: crea el esquema del léxico y sus evidencias **sin insertar las 17 expresiones de herramientas de prueba**, que procedían del desarrollo de la tienda original.
- Retirado del plugin independiente el método de semilla sectorial. Se conserva el aprendizaje L1–L10 y M11 desde los productos, categorías, etiquetas y Vocabulary **del WordPress del cliente**, cuando el administrador lo inicia.
- Actualizaciones no eliminan los conocimientos ni las evidencias ya existentes. Los registros históricos de Focazul no se borran automáticamente.
- Prueba de regresión ejecutable: primera instalación vacía, reconciliación del esquema sin pérdida de registros y existencia de los lectores del catálogo local. Issue #2195.

## [0.3.24] — 2026-11-03

- Unifica «Autocheck» y permite descargar JSON autenticado de los resultados de la última ejecución, sin modificar servicios ni contenidos.
- Issue #2150, PR #2151; rutas de pestaña y acciones previas conservadas.

- Dominio gettext, carga de catalogos locales, etiquetas de menús y textos HTML de salida estáticos; catálogos PO/MO sincronizados con el texto fuente.

# CHANGELOG — TaxoCommerce Assistant

## [0.3.23] — 2026-11-03

- Cabecera común de la familia basada en Core: icono, nombre, descripción, versión y diseño adaptable.
- Navegación y funciones originales conservadas, sin dependencia de Core. Issue #2137.

> Historial maestro de versiones del plugin independiente. El origen monolítico se documenta en [`changelog.txt`](changelog.txt).

## Versiones independientes

### Pendiente de publicación

* Sanitize the admin-post L1-L10 quality thresholds recursively with WordPress `map_deep()` and `sanitize_text_field()` before applying existing strict numeric validation; resolves the Plugin Check unsanitized `$_POST['thresholds']` warning.
* Add a regression guard for the sanitized control input. Preserve saved thresholds, lesson scores, user permissions, nonces and explicit quality-acceptance behavior.

### 0.3.22

* Allow administrators to set an independent Top-8 quality threshold for each L1-L10 lesson (0–100%), preserving previous defaults.
* Provide explicit, audited acceptance of an existing failed lesson once its actual result meets the new chosen threshold.
* Preserve exam scores, failed examples and source content while advancing without retraining completed lessons.

### 0.3.21

* Replace the dynamic L8/L10 UNION review query with a fixed, fully prepared SQL statement; preserve per-lesson sample caps and pagination.
* The packaged plugin passed strict Plugin Check with zero errors and zero warnings after this change.

### 0.3.20

* Document the safety of prepared L8/L10 review SQL and the atomic, owner-checked release of learning worker locks.
* Retain learning state and concurrency safety while addressing strict Plugin Check findings.

### 0.3.19

* Keep CI test scripts and hidden FTP state outside WordPress.org release packages.
* Validate learning priority input and safely quote internal learning table identifiers.

### 0.3.18

* Add a responsive User Guide tab with separate User Manual and Technical Manual inside Dependiente.
* Explain learning, quality recovery, Interpreter M11, M12, search and feedback, backups, plugin architecture and data contracts.
* Preserve all training controls, imports, exports, cron and frontend behavior.



* Auto Test reports functional readiness separately from educational outcomes and historical process errors. M11, learning and M12 remain green when endpoints, workers and state contracts are available, with diagnostic detail.
* A bounded search that returns no candidates is marked as inconclusive instead of reporting a broken search engine solely from its result set.
* No training, feedback, content or backup mutations are performed by Auto Test.

### 0.3.17

* Add 51 non-destructive Auto Test checks in ten groups, covering runtime, schema, learning sources, quality, interpreter, search, feedback, M12 and backup.

### 0.3.16

* Port the original Interpreter 1.2.0 runtime and full Linguist course into the independent Assistant while preserving legacy functionality and training state.

### 0.3.15

* Raised the adaptive maximum-speed learning ceiling from 79 to 600 items per chunk, starting from 47 and growing only when duration and memory allow it.
* Avoid reducing a fast worker simply because its own PHP process has high CPU utilisation: it is not the hosting account CPU.
* The manager can execute up to four bounded learning ticks per callback on maximum speed, subject to its runtime budget, stop flag and locks.
* The previous learning snapshots, results, cursor and quality gates remain unchanged.

### 0.3.14

* M11 validates 180 distributed L9 queries with the current family/product evaluator instead of 100 obsolete stored queries.
* Resume M11 regression in CPU-limited batches without restarting any of the ten lessons.
* Add M11 audit JSON, progress counters, failure evidence, revision and version tracking.

### 0.3.13

* Record evaluator revision, actual PHP plugin version and L9 query provenance in quality JSON reports.
* Flag old L9/L10 audit results as stale and allow repeat of only the current quality examination.
* Preserve existing L1-L9 snapshots and the 90% quality gate for L10.

### 0.3.12

* Rebuild L9 evaluation needs deterministically from sealed learned facts, instead of reusing historical legacy questions.
* Treat non-unique colour/material hints as family requests; retain exact-product requests for model/measure/capacity.
* Fix generic repair-token ranking bias; include per-result evidence and per-run query provenance in L9 audit.
* Re-evaluation does not clear L1-L8 memory or change source catalog content.

### 0.3.11

* Stabilise the L9 evaluation sample and expose the actual plugin version in diagnostics.

### 0.3.10

* Make L6 FAQ reading tolerant of optional columns in legacy and modern seo_faq tables.
* Diagnose empty, inactive, incompatible, or unreadable FAQ sources in the learning log without modifying FAQ content.
* Verify FAQ source compatibility with an executable regression for both database layouts.

### 0.3.9

* Make FAQ schema compatibility queries explicit and fully prepared.
* Remove dynamic SQL condition fragments from semantic and identity lookups.
* Harden streamed knowledge export output for WordPress Plugin Check.

### 0.3.8

* L6 reads both current and historical `seo_faq` schemas during migration.
* Falls back to `0 AS product_cat_id` when the legacy FAQ table has not yet been upgraded.
* Reports SQL read failures explicitly instead of misreporting them as an empty training source.

### 0.3.7

* Standalone auditable L1-L10 learning and M11/M12 semantic search.
* Knowledge transfer and local backup interfaces.
* Explicit shortcode for parallel testing.

### 0.3.6

* Extend structured learning audit reports and correction queues consistently across lessons L1–L10.

### 0.3.0

* Launch the independent learning architecture with L1–L10 snapshots, M11 Interpreter and M12 continuous update.

## Fuentes

- [`changelog.txt`](changelog.txt), etapa monolítica.
- [`docs/PLUGIN-HISTORY-SOURCES.md`](../docs/PLUGIN-HISTORY-SOURCES.md), PR y referencias históricas.

## Actualizaciones

Para nuevas funcionalidades se edita este `CHANGELOG.md`. Antes de publicar, se debe reflejar el resumen de la versión en `readme.txt`, que es el único Changelog mostrado automáticamente por WordPress.org.
