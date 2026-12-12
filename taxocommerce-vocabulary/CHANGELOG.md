## [0.3.33] — 2026-12-12 — Aprobación por bloques (#3548)

- Complete the 15 new approval strings in ES, EN, FR, DE and NL and regenerate the MO catalogs, preserving existing translations. Issue #3548.
- Classifier bulk approval (#3548): review all proposals from the exact latest filtered analysis (up to 100 products) and apply them in small authenticated requests with progress and applied/skipped/error counts. Revalidate product text fingerprint, permissions, current proposal payload and state; skip stale, conflicting and already applied proposals. Keep individual approval and existing guarded writer. No deletion of product text; relocation requires separate evidence and verification (#3549).

- Preflight: validate the existing local filter parser nonce at the point of use; run the official check against WordPress 7.2.

## [0.3.32] — 2026-12-08 — Registro técnico sin i18n innecesaria (#3433)

- El registro técnico opcional en Core utiliza metadatos estáticos, sin gettext ni callbacks de traducción diferidos a init. Se conservan las traducciones administrativas y los procesos existentes.

## [0.3.31] — 2026-12-06 — Controles unificados (#3363)

- Selección común de ámbito y velocidad para auditoría de solo lectura y mejora segura, conservando el motor existente y los dos informes JSON.

## [0.3.30] — 2026-12-06 — Auditoría y mejora en un recorrido (#3355)

- Auditoría inicial, aplicación segura y verificación posterior en el mismo recorrido. Control de CPU existente, alcance completo o filtrado y dos JSON por ID del mismo recorrido (mejoras aplicadas y pendientes, con evidencia y motivo); bloqueo de escrituras ante evidencia insuficiente grave. Actualización de versión y regresiones de la política local estricta integrada previamente.

## [0.3.29] — 2026-12-06 — Limpieza de controles duplicados (#3340)

- Remove superseded Auditor plan renderer; keep the single dashboard launcher, standalone Vocabulary and JSON action logs.

## [0.3.28] — 2026-12-06 — Mejora de productos desde cabecera (#3338)

- Selector independiente de ámbito completo o filtrado, acción y velocidad, progreso, pausa/reanudación y JSON; aplicación segura opt-in. No requiere informe previo ni IA.

## [0.3.27] — 2026-12-06 — Enriquecimiento local (#3330)

- Diagnóstico de enriquecimiento antes de ejecutar: propuestas concretas por producto, acciones por hallazgo, pendientes de evidencia y registro JSON correlacionado. Sin llamadas a IA.

- Acciones por ámbito filtrado o catálogo completo: clasificar, extraer atributos, enriquecer relaciones lingüísticas explícitas por concepto y revisar unidades. Reutiliza el motor de cinco velocidades, con aprobación de atributos y aplicación segura opt-in.
- Maestro de relaciones y registro JSON de ejecución por producto; evidencia, propuestas, cambios, pendientes y errores. Integración opcional mediante hooks de Auditor, sin IA.

## [0.3.26] — 2026-12-03 — Traducciones de revisión del vocabulario (#3230)

- Incorpora 13 claves gettext por idioma (65 entradas ES/EN/FR/DE/NL): revisión y normalización de propuestas, aprobación y mensajes explicativos. Conserva las 206 claves anteriores y regenera los cinco MO. 219 claves por idioma, sin entradas vacías. Sin cambios del clasificador, asignaciones ni datos.

## [0.3.25] — 2026-11-29 — Traducciones administrativas del chequeo de código (#3108)

- Añade 73 claves gettext en ES/EN/FR/DE/NL (365 entradas), manteniendo las 133 anteriores; 206 claves de interfaz por idioma.
- Completa avisos, etiquetas, botones y recomendaciones del Code Check y cabecera mediante catálogos autónomos. Regenera los cinco MO y refuerza la regresión POT/PO/MO.
- Sin cambios en clasificador, vocabulario, asignaciones, datos ni otros plugins.

## [0.3.24] — 2026-11-20 — Títulos de productos en las propuestas del Clasificador (#2891)

- «Propuestas recientes» muestra el título completo del producto junto a su ID y enlace de edición para facilitar la revisión.
- Lectura agrupada y limitada a los productos de las 100 propuestas visibles; sin afectar al trabajo en curso, a las asignaciones ni a las aprobaciones.

## [0.3.23] — 2026-11-20 — Resumable classifier, CPU budgets and reviewed assignments (#2886)

- Added autonomous full-catalogue traversal using WordPress WP-Cron, keyset pagination and persisted progress; pause, resume, cancel, JSON progress export and five bounded work levels.
- Default mode only records reviewable proposals; an explicit option applies only existing canonical labels with a strong current-text match (confidence >= 0.90). It never invents terms, overwrites existing classifications or writes prices, stock or descriptions.
- Added native WooCommerce product attribute names/values as semantic and numeric evidence, plus a conservative category pattern learned from existing non-automatic canonical assignments. Old review results and masters are retained.
- Added per-proposal approval of existing semantic labels and validated controlled/numeric attributes, preserving existing product values. Legacy empty unresolved rows remain stored but no longer crowd the visible list.
- Added standalone CPU budget and extraction regression tests to the STAGING preflight. WP-Cron requires a site runner; site-specific performance and real classification results must be validated on STAGING/Focazul before enabling automatic assignment.

## [0.3.22] — 2026-11-13 — Code Check equiparado a Core 0.4.82 (#2626)

- Code Check equiparado a Core 0.4.82: reglas autónomas PHP/WordPress/seguridad, clasificación por gravedad, detalles de archivos y recomendaciones, resumen y JSON; sin modificar el Autotest funcional. Issue #2626.
- Continúa siendo una revisión estática independiente del Plugin Check oficial, con ejecución por bloques y control de CPU.

## [0.3.21] — 2026-11-10 — Cabecera en tres zonas sin contenido duplicado (#2521)

- Izquierda: nombre, descripción local del plugin y un único enlace estático `Plugin URI` bajo el texto.
- Centro: desplegable más ancho con el historial local `CHANGELOG.md`, cerrado inicialmente.
- Derecha: versión y fecha reales del propio plugin.
- Se retira la segunda caja «Información del plugin», sin cambios en servicios, menús ni consultas externas.

## [0.3.20] — 2026-11-10 — Descripción visible desde el plugin (#2494)

- La descripción inmediatamente debajo del título administrativo procede de `Description:` del archivo principal, sin textos duplicados ni consultas externas.
- Se mantienen el enlace estático `Plugin URI`, el historial local y las funcionalidades anteriores.

## [0.3.19] — 2026-11-10 — Ficha local en el encabezado (#2494)

- Elimina consultas REST/caché del extracto y usa `Description` y `Plugin URI` locales.
- Conserva el enlace oficial y el historial, sin alterar servicios existentes.

## [0.3.18] - 2026-11-10 - Resiliencia del extracto oficial (#2489)

- Consulta exclusivamente la API REST pública de la página indicada en Plugin URI (autor del plugin), nunca páginas de la tienda del cliente.
- Conserva el último extracto oficial comprobado; los fallos de red no borran el texto. Caché de errores reducida a 5 minutos y versión nueva de clave para ignorar fallos antiguos cacheados.
- Si nunca se ha obtenido un extracto, muestra provisionalmente la Description incluida por el autor en el plugin; permite abrir la ficha oficial. No cambia operaciones comerciales ni requiere Core.
- Pruebas para recuperación tras fallos HTTP, JSON inválido y caché negativa; compatibles con la familia completa.

## [0.3.17] — 2026-11-09 — Ficha oficial del desarrollador y cabecera centrada en tres zonas (#2476)

- La cabecera distribuye identificación a la izquierda, dos desplegables alineados y centrados (extracto oficial a la izquierda e historial local a la derecha), y versión y fecha a la derecha; distribución adaptable a móvil.
- El enlace oficial se obtiene exclusivamente de Plugin URI, definido por el autor del plugin. Eliminados el formulario de URL y su acción de guardado; los ajustes antiguos de la tienda no pueden sobrescribirlo.
- El historial se lee del CHANGELOG.md incluido, plegado de inicio. Sin dependencias obligatorias entre plugins ni cambios en productos, pedidos, datos o funcionalidades existentes.

## [0.3.16] — 2026-11-08 — Información dinámica desde ficha oficial (#2443)

- El desplegable izquierdo consulta el excerpt publicado en la página Plugin URI, con caché y configuración independiente.
- Formulario sanitizado; soporte para desactivación y funcionamiento sin servicios externos. Historial local sin cambios.

## [0.3.15] — 2026-11-08 — Extracto público remoto opcional (#2443)

- Consulta opcional por HTTPS del excerpt REST de una ficha oficial configurada; muestra el enlace a esa página en un panel izquierdo plegado.
- Mantiene el historial propio en el panel derecho. Caché, permisos y escape de salida; sin servicios obligatorios ni cambios en datos.

## [0.3.14] - 2026-11-08 - Autotest funcional y de codigo (#2401)

- Conserva autotest funcional y JSON; nuevo Code Check independiente del propio plugin: PHP, WordPress, seguridad. Cinco velocidades, lotes y JSON separado. Sin PCP ni Core obligatorio.

## [0.3.13] — 2026-11-08 — Historial plegable en cabecera (#2382)

- Desplegable cerrado por defecto inmediatamente debajo del título, con el historial propio de `CHANGELOG.md`; sin nueva pestaña ni dependencia de otros plugins.
- Textos del título preparados para ES/EN/FR/DE/NL, salida escapada, desplazamiento vertical y mantenimiento de menús y funciones existentes.
- El paquete instalable y la subida incremental incluyen únicamente el historial raíz necesario. Sin cambios en base de datos ni servicios.

## [0.3.12] — 2026-11-07 — Cabecera administrativa de versión y fecha (#2336)

- Muestra título, versión activa y fecha de publicación en el administrador mediante Release Date.
- La fecha no depende de la hora de consulta ni del momento de copia por FTP. Sin cambios en servicios, datos, menús ni permisos.

## [0.3.11] — 2026-11-07 — Registro Core sin traducciones prematuras (#2330)

- Registro de metadatos de este plugin en TaxoCommerce Core pospuesto a `init` prioridad 11 cuando Core solicita los datos durante `plugins_loaded`.
- Conserva el registro de módulos, traducciones por locale, menús, acciones, contenido y funcionamiento independiente sin modificar Core.
- Evita el aviso de WordPress 6.7+ `_load_textdomain_just_in_time` causado por la descripción traducida del módulo.
- La desaparición del aviso requiere confirmación en STAGING tras desplegar.

## [0.3.10] — 2026-11-07 — Vocabulary de entradas y landings (#2298)

- El JSON portable de Vocabulary incorpora dos capas opcionales: entradas y páginas nativas de WordPress; las landings se resuelven como páginas sin dependencia de TaxoCommerce SEO ni Core.
- Se conserva el contrato anterior de productos, categorías, atributos y etiquetas, con simulación obligatoria y modos MERGE/MIRROR. La identidad se resuelve mediante slug o ruta jerárquica de destino, nunca mediante un ID de otra tienda.
- La simulación informa de conflictos por páginas ausentes, papelera y términos canónicos desconocidos, evitando modificaciones silenciosas; la importación usa la tabla canónica de relaciones.
- Pruebas offline de identidad y seguridad, lint de PHP y validación de regresión. No migra ni inventa datos específicos de ningún comercio.

## [Unreleased] — Regional WordPress locale fallback (#2295)

- Respeta primero los paquetes oficiales de WordPress .mo y .l10n.php para el locale exacto.
- Si falta un catálogo local regional, usa el catálogo existente del mismo idioma (es_ES, en_US, fr_FR, de_DE o nl_NL); no cambia la configuración ni el idioma del usuario.
- Sin cambios en lógica, datos, menús o dependencias del plugin. Las traducciones de contenido incompletas siguen abiertas en #2062.

## [Unreleased] — Completar los cinco catálogos de Vocabulary (#2263)

- Traducidas las 62 cadenas iniciales y 49 textos adicionales de la interfaz (111 entradas visibles) a español, inglés, francés, alemán y neerlandés.
- Regenerados los cinco catálogos binarios GNU gettext (PO/MO) conservando el text domain y la selección de locale de WordPress. Pendiente internacionalizar el manual integrado, que todavía contiene HTML literal en español.
- Sin cambios en importación/exportación, clasificación, datos o interfaces de otros plugins. La cobertura de POT no sustituye las pruebas visuales en WordPress.

## [0.3.9] — 2026-11-05 — Recuperación del clasificador monolítico (#2232)

- Recuperado el análisis contextual local: título, descripción corta/larga, categorías, etiquetas WooCommerce, marcas, SKU y metadatos genéricos/de migración de proveedores, con extensión opcional mediante un filtro estándar.
- Incorporadas equivalencias léxicas conservadoras, puntuación con evidencia de origen, reconocimiento de términos controlados y sus alias, y lectura explícita de medidas técnicas con unidades (tensión, potencia, diámetro, piezas, etc.).
- El motor funciona de forma independiente: no llama a funciones del monolito ni a servicios externos; no crea ni asigna etiquetas/atributos automáticamente y conserva las propuestas, filtros, JSON y clasificación de categorías existentes.
- Pruebas de regresión para coincidencia contextual, alias, medidas con unidades, ausencia de falsos positivos, datos vacíos y contratos del módulo; PHP lint y Plugin Check.

## Unreleased - Familia i18n #2062


## [0.3.8] — 2026-11-03

- Nombre uniforme «Autocheck» y exportación JSON autenticada de los resultados con detalle por prueba.
- Issue #2150, PR #2151; rutas existentes conservadas y sin pruebas de escritura.

- Dominio gettext, carga de catalogos locales, etiquetas de menús y textos HTML de salida estáticos; catálogos PO/MO sincronizados con el texto fuente.

# CHANGELOG — TaxoCommerce Vocabulary

## [0.3.7] — 2026-11-03

- Cabecera visual común basada en Core: nombre, icono, descripción, versión y diseño adaptable.
- Lógica funcional, pestañas y permisos intactos; sin dependencia de Core. Issue #2137.

> Historial maestro de versiones del plugin independiente. El origen monolítico se documenta en [`changelog.txt`](changelog.txt).

## [0.3.6]

## [Unreleased]

* Lectura CSV y JSON portable: comprobación local del nonce y validación del estado y la ruta temporal de la subida PHP; no se modifica el contenido del archivo ni los modos MERGE/MIRROR.
* Documentados de manera localizada los filtros GET de solo lectura (no requieren nonce) y las consultas por categoría, ya limitadas a 50 y 500 registros.
* Justificadas de forma localizada por método las excepciones WPCS de acceso SQL directo y falta de caché en tablas canónicas compartidas, cuyas escrituras externas no tienen invalidación coordinada. No se cambian las consultas ni su semántica; no se deshabilitan los chequeos globales.

## [0.3.5]

* Se preparan los identificadores de tablas de las consultas SQL de administrador, Clasificador, importación/exportación CSV y JSON portable usando `%i`, manteniendo el esquema canónico y la semántica de las consultas.
* Se sanean los filtros de navegación y análisis y se validan los metadatos del CSV (estado de subida, ruta temporal creada por PHP, tamaño máximo y tipo).
* Se preservan las pestañas Manual y Auto Test, el importador JSON portable y las acciones comerciales actuales.
* Las correcciones que ya estaban presentes en STAGING (licencia, versiones y lectura de CSV mediante `WP_Filesystem`) no se duplican; el archivo oculto FTP existente en PRO requiere limpieza independiente autorizada.

## [0.3.4]

* Añadidas las pestañas Auto Test y Manual dentro de Vocabulary, sin alterar Etiquetas, Atributos, Clasificador, Importar / Exportar ni Control.
* Auto Test de 16 comprobaciones agrupadas: arranque, rutas, WooCommerce, MySQL, esquema canónico, columnas, lecturas acotadas, clasificador, intercambio portable y documentación; las escrituras y descargas reales se omiten explícitamente.
* Comparación de las dos últimas ejecuciones por usuario mediante transitorios de 30 días, indicando versión y regresiones.
* Manual integrado con guía de usuario y guía técnica: pantallas, grupos, datos canónicos, importación CSV, JSON MERGE/MIRROR, nonces, roles, límites y compatibilidad.
* Pruebas automatizadas y exclusión de los scripts de pruebas del ZIP distribuible y del paquete de STAGING; artefacto de despliegue con nombre estable en vez del identificador obsoleto 0.3.1.


## [0.3.3]

* Replace direct PHP filesystem access in CSV import/export with WordPress-compatible handling.
* Render import forms directly with escaped values instead of concatenating raw form markup.

## [0.3.2]

* Portable semantic backups, object identity resolution and import simulation.
* MERGE/MIRROR assignment controls and fingerprinted exports.

## [0.3.0]

* Canonical storage reuse, independent classifier and CSV master exchange.

## Fuentes

- [`changelog.txt`](changelog.txt), etapa monolítica.
- [`docs/PLUGIN-HISTORY-SOURCES.md`](../docs/PLUGIN-HISTORY-SOURCES.md), PR y referencias históricas.

## Actualizaciones

Para nuevas funcionalidades se edita este `CHANGELOG.md`. Antes de publicar, se debe reflejar el resumen de la versión en `readme.txt`, que es el único Changelog mostrado automáticamente por WordPress.org.
