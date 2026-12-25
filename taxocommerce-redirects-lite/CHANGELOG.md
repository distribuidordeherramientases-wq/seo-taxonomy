## [0.1.7] — 2026-12-25 — Revisión Plugin Check de importación y traducciones (#3791)

- Retira la cabecera `Domain Path`, innecesaria porque el plugin carga explícitamente sus catálogos locales; conserva los archivos PO/MO de los cinco idiomas.
- Documenta la excepción PHPCS limitada al acceso a `$_FILES` y valida individualmente tipos, códigos de error, tamaño, nombre, extensión y archivo temporal subido.
- Añade regresiones CLI para metadatos de subida manipulados. Mantiene la validación compartida de rutas y la importación JSON. Sin cambios en reglas ni datos.

## [0.1.6] — 2026-12-25 — Validación estricta de rutas importadas (#3791)

- Centraliza la validación de origen y destino para que las reglas manuales e importadas acepten únicamente rutas locales válidas.
- Rechaza HTML literal o codificado, entidades HTML, controles, barras inversas, protocolos externos, rutas protocol-relative y parámetros/fragmentos no admitidos antes de guardar.
- Refuerza la validación de metadatos de subida, JSON malformado, estructura y tipos de campos; mantiene las comprobaciones de capacidad y nonce.
- Añade regresión CLI para rutas legítimas y entradas manipuladas. Revisa el escapado de la administración y mantiene intactas las reglas y datos existentes. Issue #3791.

## [0.1.5] — 2026-12-22 — Separación del test CLI (#3767)

- Mueve la regresión standalone a `.github/tests/`, fuera de la carpeta instalable de Redirects Lite, para que Plugin Check en WordPress no analice shims CLI ni operaciones de fixtures.
- Actualiza el workflow de calidad para ejecutar el test desde el repositorio y conserva sus comprobaciones de traducciones, locale, prioridad de catálogos y permisos de importación.
- Actualiza cabecera, constante y Stable tag. Sin cambios en Redirects Pro, motor de redirecciones, reglas, tablas, datos ni idiomas.

## [0.1.4] — 2026-12-22 — Revisión Plugin Check (#3765)

- Refuerza la protección de acceso directo del test CLI, elimina mensajes variables de las excepciones y documenta las excepciones PHPCS limitadas a los shims y fixtures temporales de esa prueba.
- La prueba de arranque se ejecuta solo por CLI, sin WordPress cargado, y verifica el registro del filtro de la cabecera administrativa (#3766). El directorio `tests/` no forma parte del ZIP distribuido.
- Documenta la excepción del namespace público establecido del plugin.
- Actualiza versión y Stable tag. Sin cambios en reglas, almacenamiento, datos, motor ni traducciones.

## [0.1.3] — 2026-12-22 — Cabecera común y revisión del test standalone (#3760, #3763)

- Incorpora la cabecera visual común de TaxoCommerce en la administración de Redirects Lite.
- Ajusta el arnés de prueba CLI: escapa los mensajes de excepción y documenta las excepciones PHPCS para las operaciones de archivos temporales que solo se usan sin bootstrap de WordPress.
- Actualiza la versión del plugin y su etiqueta estable de distribución. Sin cambios en las reglas, el almacenamiento ni el comportamiento de redirección.

## [Seguimiento] — 2026-12-22 — Ajuste de avisos del test standalone (#3760)

- Escapa los mensajes de excepción del arnés CLI con `esc_html()`.
- Delimita mediante una excepción PHPCS a nivel de archivo las operaciones `mkdir()`, `unlink()` y `rmdir()` utilizadas exclusivamente para crear y limpiar el fixture temporal del test independiente, que se ejecuta sin bootstrap de WordPress. No afectan al código distribuido del plugin.

## [Seguimiento] — 2026-12-22 — Cabecera visual común de TaxoCommerce (#3763)

- Incorpora la cabecera visual común en la administración de Redirects Lite: marca, nombre, descripción, ficha oficial, historial desplegable y versión/fecha.
- Mantiene intactos los formularios, reglas, permisos y motor; incluye textos alternativos de cabecera para español, inglés, francés, alemán y neerlandés.

## [Seguimiento] — 2026-12-22 — Cabecera estándar del plugin (#3761)

- Añade `Plugin URI` a la cabecera principal de Redirects Lite, siguiendo el formato habitual de los plugins del repositorio.
- Sin cambios de versión, requisitos, dominio de traducción, idiomas ni funcionalidad.

## [Seguimiento] — 2026-12-22 — Avisos de la prueba standalone (#3760)

- Corrige los avisos de Plugin Check en la prueba CLI independiente: los mensajes de excepción quedan identificados como mensajes internos del test, no como salida HTML.
- La limpieza de archivos temporales utiliza `wp_delete_file()`; las operaciones de creación/eliminación de directorios quedan aisladas en helpers de fixture CLI con excepciones PHPCS justificadas, ya que el test se ejecuta sin bootstrap de WordPress.
- Sin cambios en el código funcional del plugin, sus reglas, datos ni traducciones.

## [Seguimiento] — 2026-12-21 — Revisión WordPress.org y cinco idiomas (#3758)

- Seguimiento conjunto de Redirects Lite y Pro para la revisión de WordPress.org.
- Se confirma como requisito conservar los catálogos PO/MO y la plantilla POT en español, inglés, francés, alemán y neerlandés; no se deben excluir del paquete.
- Se documentan las validaciones pendientes: pruebas PHP, instalación y cambio de idioma en WordPress, multisite donde corresponda, ZIP final y Plugin Check oficial.
- Este seguimiento no declara superadas pruebas que aún no se han ejecutado.

## [0.1.2] — 2026-12-03 — Internacionalización (#3209)

- 47 cadenas gettext por idioma (235 traducciones ES/EN/FR/DE/NL): botones, validación, avisos, importación JSON y descripción del plugin.
- Carga nativa por idioma del administrador, prioridad de paquetes oficiales y respaldo de variantes regionales. Regresión de POT/PO/MO y selección de locale.
- Sin cambios en el motor, reglas, tablas ni datos. Solo edición Lite.
- Validación de capacidad y nonce en el punto de entrada de la importación; justificación específica de escrituras sin caché y sección Installation estándar (avisos de Plugin Check del código existente).

## [0.1.1] — 2026-12-03 — Corrección de activación (#3201)

- Corrige un paréntesis sin cerrar en la validación JSON que provocaba un error de análisis PHP e impedía activar Redirects Lite.
- Sin cambios de almacenamiento, reglas 301/302, configuraciones ni datos.

# CHANGELOG — TaxoCommerce Redirects Lite

## [0.1.0] — 2026-12-03 — Primera edición Lite y paquete de distribución (#3189, #3196)

- Edición gratuita e independiente del gestor de redirecciones 301/302.
- Creación, modificación y eliminación de reglas; comprobaciones de origen y destino, duplicados, cadenas y ciclos.
- Importación y exportación JSON de reglas, sin datos de actividad.
- Menú principal propio de WordPress «Redirects Lite», fuera de los menús de TaxoCommerce Core.
- Tabla de reglas y opciones independientes de Redirects Pro, sin migrar ni alterar los datos existentes.
- Lite no registra hits, últimas visitas ni estadísticas de tráfico.
- Completa los metadatos de WordPress.org, `readme.txt` y el historial de la edición; evita el bloqueo del selector de paquetes de despliegue.
- Pendiente de validación funcional en WordPress y Plugin Check oficial antes de publicación.
