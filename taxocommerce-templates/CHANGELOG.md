## 2026-12-23 - Templates 0.4.75 (#3771)

- La publicación del editor visual genera una plantilla PHP efectiva por diseño y mercado, más PHP independientes para escritorio y móvil con la composición validada. El enrutador ejecuta el PHP generado; el motor común conserva la lógica segura de renderizado. Se mantienen los JSON y publicaciones anteriores como compatibilidad y recuperación. #3771.

## 2026-12-23 - Templates 0.4.74 (#3771)

- Corrige la asociación del editor PHP con las rutas del catálogo TaxoCommerce: cluster, hubs, landings y roles personalizados. El editor abre el PHP original integrado y al guardar actualiza la asignación pública para que el enrutador cargue el archivo persistente editado. Añade regresiones para la resolución de destinos y conserva los fallbacks nativos. #3771.

## 2026-12-23 - Templates 0.4.73 (#3771)

- Generaliza la publicación del cuerpo visual para las rutas de plantilla de página admitidas por el editor. La composición publicada por diseño, mercado y dispositivo se selecciona en la petición pública; se conserva el PHP original como fallback y se amplían los bloques de archivo, fecha y autor. No se sobrescriben archivos PHP. #3771.

## 2026-12-21 - Templates 0.4.72 (#3755)

- Añade Borrar plantilla en Enrutamiento y en el editor, con confirmación, permisos de administrador y protección de diseños activos. Elimina las configuraciones del diseño inactivo por país y conserva PHP, rutas clásicas y JSON físicos históricos. #3755.

## 2026-12-16 - Templates 0.4.71 (#3722)

- Publicación explícita de la ficha de producto con JSON físico por diseño, mercado y dispositivo, usando el mismo adaptador público de FRONT/categorías. Bloques nativos de WooCommerce, imágenes externas y atributos canónicos opcionales; shortcode registrado opcional sin insertar Dependiente automáticamente. Rutas afiliado/piloto y PHP anterior sin publicar conservados. Guardar borrador no publica; recuperación y desactivación disponibles. El aviso de stock publicado usa el correo de administración y el nombre del sitio; PHP legado sin cambios. Corrige el parámetro obsoleto del bloque de categoría y los prefijos de los adaptadores nuevos. #3722.

## 2026-12-16 - Templates 0.4.70 (#3703)

- Añade el elemento visual Filtros de productos a categorías WooCommerce, con publicación explícita y estado compartido con resultados, ordenación y paginación. Mantiene FRONT y categorías sin publicación. #3703.

## [0.4.69] — 2026-12-15 — FRONT publicado independiente (#3694)

- FRONT publicado se resuelve antes del PHP comercial y utiliza un renderizador fijo independiente, incluso si existe una copia antigua en la biblioteca o se carga el enrutador legado. Publicación de dos JSON persistentes por diseño/mercado/dispositivo fuera del plugin, validación SHA-256, cambio atómico de referencia, recuperación desde la última publicación válida en base de datos y compatibilidad con publicaciones 0.4.68. Cabecera y pie publicados independientes, soporte de portada sin página estática y contenido opcional vacío sin retorno al cuerpo comercial. Diagnóstico de origen y pruebas completas de ruta, HTML, dispositivos, conflictos, restauración y fallos de escritura. Sin activaciones automáticas ni cambios en PRO. Issue #3694.
- Archivos en la carpeta de subidas de WordPress: taxocommerce-templates/published-front/<hash del diseño>/<mercado>/desktop-<SHA256>.json y mobile-<SHA256>.json. El PHP fijo está en includes/front-published-template.php. Guardar borrador no cambia los archivos ni la publicación. El editor muestra json, database_legacy o database_recovery; republicar materializa o repara los archivos. Con la portada de últimas entradas, el título y el extracto toman el nombre y la descripción nativos; no se inventa una imagen ni una página. Cabecera/pie sin publicación tienen respaldo neutro. No se modifican las demás familias de plantillas.

## [0.4.68] — 2026-12-15 — Intercambio JSON y publicación del cuerpo FRONT (#3681)

- Intercambio JSON de cabecera, cuerpo y pie (cada componente y plantilla completa), con validación de esquema, ambos dispositivos, mercado y borradores separados de las publicaciones. El cuerpo FRONT puede publicarse, recuperarse o desactivarse explícitamente; conserva cabecera, pie y JSON-LD y recurre al PHP anterior cuando no hay publicación aplicable. Listados nativos de categorías, servicios/productos y páginas hijas; shortcodes registrados. Las demás familias conservan sus renderizadores y borradores. Sin cambios automáticos de rutas ni publicaciones. Issue #3681.
- Pruebas de definición completa, aislamiento, rechazo de JSON incompatible y renderizado de FRONT. Cinco idiomas y documentación actualizada.

## [0.4.67] — 2026-12-13 — Piloto de editor de cuerpos independiente por plantilla (#3603)

- Acceso «Editar cuerpo» desde cada diseño del enrutador y desde la configuración de su módulo de contenido, sin modificar la asignación PHP ni la composición anterior.
- Reutilizar la interfaz visual de cabecera/pie: hasta seis filas y cuatro columnas por fila, anchuras porcentuales, paleta, arrastre, orden, visibilidad y configuración de cada elemento mediante el gestor común de estilos. Vista previa estructural local sin ejecutar PHP, shortcodes o consultas de catálogo.
- Catálogos y valores iniciales según el tipo de contenido: producto/afiliado, categoría/tienda, página, entrada, archivos y roles de estructura. Los bloques dinámicos representan fuentes de datos, no copias de un producto concreto. Guardado de borradores por ID de diseño, país y dispositivo en opciones no autoload, validación de JSON, límites, nonce, capacidad y comprobación de revisión.
- Sin publicación del cuerpo ni cambios en el frontend, cabecera, pie, datos, rutas o composiciones de afiliación ya publicadas. El piloto conserva dos variantes independientes. Traducciones ES/EN/FR/DE/NL y pruebas de normalización y aislamiento. Issue #3603.

## [0.4.66] — 2026-12-12 — Composición pública de fichas de afiliación (#3559)

- Catálogo específico de afiliación: asistente, descripción, especificaciones, categorías/etiquetas, información complementaria/FAQ, opiniones, relacionados y ofertas externas. Los bloques disponibles dependen del renderizador y los datos. Mantener cabecera, navegación, bloque principal con imagen/título/extracto/precio/compra, pie y avisos legales.
- Publicación explícita de orden, visibilidad y títulos compatibles por país y dispositivo; borrador, publicación y recuperación independientes. Mantener las configuraciones FRONT anteriores en almacenamiento sin aplicarlas automáticamente. Copiar borradores entre diseños de afiliación compatibles, sin sustituir la publicación activa.
- Integrar las cuatro vistas producto ES/US y la rama de producto internacional, conservando el renderizado original cuando no se ha publicado una composición, si las políticas están suspendidas o si no se utiliza la ruta/diseño de afiliación compatible. No se modifican venta directa, categorías, landings ni datos del catálogo. Los módulos del piloto internacional actuales se limitan a descripción y especificaciones.
- Diferenciar la regla activa de la composición publicada; retirar la lista técnica duplicada del enrutador, conservar los enlaces PHP dentro del editor y biblioteca. 20 cadenas nuevas en ES/EN/FR/DE/NL, POT/PO/MO y pruebas de publicación, aislamiento y orden. Issue #3559; incluye la corrección 0.4.65 del aviso nuevo del piloto (#3554). Sin PRO.

## [0.4.65] — 2026-12-12 — Corrección de nomenclatura en afiliación (#3554)

- Usar una variable con prefijo del plugin para recuperar el mercado de la plantilla internacional cuando se selecciona una copia explícita. Conservar la variable de contexto heredada y el respaldo de producto; sin cambios de comportamiento, asignaciones ni activaciones. Corrige el aviso nuevo introducido en 0.4.64; los avisos heredados siguen en #3389.

## [0.4.64] — 2026-12-12 — Edición de plantillas de afiliación desde Enrutamiento (#3554)

- Mostrar `affiliate` en Mis plantillas aunque no exista asignación activa, con estado pendiente, archivo común `template-affiliate.php` y acceso a los renderizadores de respaldo ES/US/DE/NL/FR. La búsqueda reconoce el archivo común. Sin activaciones ni migraciones automáticas.
- Centralizar el catálogo en Enrutamiento; eliminar su tabla duplicada del Diseñador y conservar FRONT, instancias, copia de composición y biblioteca PHP. Los nuevos diseños de afiliación son borradores y permiten seleccionar los cinco mercados.
- Abrir y guardar copias persistentes de los renderizadores afiliados sin asignación automática desde sus enlaces; conservar las dependencias del plugin al trasladar código a la biblioteca mediante sustitución del token PHP `__DIR__`. Los renderizadores integrados siguen siendo de solo lectura. El piloto recupera su contexto de mercado si se selecciona una copia explícita en una ficha.
- Pruebas de visibilidad, sintaxis de las copias y ausencia de la tabla duplicada. La composición visual sigue siendo un borrador, no un renderizador público. Sin cambios en PRO.

## [0.4.63] — 2026-12-12 — Optimización de contextos y renderizado compartido (#3389)

- Compartir el contexto de imágenes, atributos y especificaciones de las cuatro fichas de producto ES/US; compartir consultas SEO, datos estructurados y descripciones de las cuatro fichas de categoría. Conservar diseño, etiquetas, precio, stock y consultas; preparar tres identificadores SQL heredados de categoría US. Compartir la franja de campañas y la consulta de disponibilidad del proveedor entre variantes. Eliminar más de 2.000 líneas duplicadas adicionales; actualizar pruebas de integración. Issue #3389.
- Actualizar las pruebas de navegación contextual de los clústeres y hubs para comprobar el código común de 0.4.62.

## [0.4.62] — 2026-12-11 — Ruta de afiliación y copia de composición (#3520)

- Registrar `affiliate` como ruta independiente para productos externos WooCommerce, con prioridad de asignación explícita sobre el piloto legado. Si no está configurada, conservar la presentación anterior. Entrada única de afiliación con adaptadores existentes para evitar regresiones; todavía no se retiran los renderizadores antiguos.
- Compartir las implementaciones de clúster, hub primario y secundario entre escritorio y móvil; conservar archivos de entrada y clases CSS, consultas y comportamiento por mercado. Eliminar aproximadamente 900 líneas duplicadas. Revalidar los filtros administrativos de solo lectura y las pruebas SQL. Issue #3389.
- Copiar módulos guardados de otro diseño y mercado a un país de destino, en ordenador y móvil, sin modificar archivo PHP, países, rol ni activación. Sin cambios automáticos del escaparate.

## [0.4.60] — 2026-12-11 — Selector general del diseñador (#3521)

- Mostrar todas las rutas del registro de Enrutamiento en el diseñador y reutilizar el editor de diseños por mercado y dispositivo. Acceso directo a diseños existentes; conservar el compositor FRONT y los archivos PHP. Sin activaciones automáticas ni cambios en el renderizado público.

## [0.4.59] — 2026-12-11 — Precio del catálogo del proveedor en fichas externas (#3513)

- Las fichas de productos externos vinculados al catálogo de Suppliers muestran `precio_con_iva` del proveedor, sin margen comercial ni falso precio anterior/descuento. Se comprueba el identificador de producto, proveedor, mercado, dominio de destino y moneda, sin consultar VEVOR en cada visita.
- Escritorio y móvil ES y US, y plantilla piloto internacional US/FR/DE/NL. La oferta JSON-LD de las fichas personalizadas utiliza el mismo precio y omite políticas de nuestra tienda y precio tachado para la oferta externa. Si el catálogo es ambiguo o no aporta un precio válido, no se presenta el PVP incrementado.
- Los productos de venta directa y los afiliados ajenos a Suppliers mantienen su precio WooCommerce. No se modifican precios guardados, existencias, productos ni tablas. Catálogo Suppliers opcional y consultas acotadas por índice; regresiones aisladas en `tests/supplier-price-smoke.php`. Se ajustan los prefijos de las funciones y variables nuevas y se actualiza `Tested up to` a WordPress 7.2 conforme al Plugin Check. Issue #3513.

## [0.4.58] — 2026-12-10 — Retirada de Contenido SEO (#3481)

- Retirada de la pestaña Contenido SEO y de su clase de sincronización manual de descripciones. Eliminados el cargador, la ruta de administración y el endpoint de escritura. Sin cambios en descripciones, tablas, relaciones SEO ni plantillas públicas. Issue #3481.
- Se mantiene la lectura de las descripciones existentes y el fallback nativo de WooCommerce. Regresión de ausencia del sincronizador y actualización de ambos manuales.

- Completar los manuales de usuario y técnico (estilos por identificador, herencia de valores generales, persistencia, publicación y copias de seguridad); actualizar 337 claves nuevas por idioma en ES/EN/FR/DE/NL, 735 mensajes por catálogo, cinco PO/MO y POT 0.4.58. Localizar etiquetas y paletas del editor visual mediante gettext y preservar las traducciones anteriores. Añadir comprobaciones de cobertura y corregir fixtures de publicación compatibles con PHP 8.5.

## [0.4.57] — 2026-12-10 — Complementos comerciales reutilizables (#3474)

- Nueva pestaña Complementos con el editor compartido de Cabecera/Pie, diseños independientes por tipo, mercado y dispositivo, borradores, estilos, publicación y restauración. Incluye preferencias, categorías generales y relacionadas, clústeres, hubs primarios/secundarios y bloques afiliados Amazon/VEVOR. Inserción explícita por shortcode; sin sustituir el cuerpo existente. Preferencias opcionales en localStorage, sin perfiles SQL, con autorización de política y consentimiento vigente. Issue #3474.
- Listados por relaciones reales del catálogo con título, alcance, número de tarjetas, columnas e imagen/descripción; se reutilizan las fuentes de Front y los fragmentos afiliados existentes. Amazon usa enlaces de afiliación contextual sin nuevas llamadas a Creators API en el complemento; VEVOR filtra por mercado. Primera versión de afiliados ES/US; el resto no muestra contenido.
- Vista previa contextual o de ejemplo identificada; estilos del contenedor, JSON/HTML y publicación por separado. Sin migración automática de las plantillas públicas.

## [0.4.56] — 2026-12-10 — Saneamiento de estilos generales para Plugin Check (#3466)

- Los valores de formulario del catálogo de estilos se procesan con `wp_unslash()` y `map_deep(..., 'sanitize_text_field')` antes de consultar claves dinámicas. Se mantiene la validación específica y acotada de cada propiedad.
- Elimina una advertencia nueva del Plugin Check introducida en 0.4.55 sin modificar valores, IDs, herencia, publicaciones ni vistas previas. Mantener aparte las incidencias heredadas de nomenclatura y de versión WordPress indicada en readme.

## [0.4.55] — 2026-12-10 — Gestor de estilos por tipo y configuración por ID (#3466)

- Catálogo común de estilos v3 para Texto/enlaces/menús, Botones (incluye carrito/cuenta), Imágenes, Formularios e integraciones (buscador y contenedor de shortcodes) y Espaciadores. Las propiedades habilitables y los valores generales permanecen en un único JSON de la instalación, con migración no destructiva de los modelos v1/v2.
- Botón de tuerca visible **en cada elemento** de los editores de Cabecera y Pie, incluso sin controles activos. Formulario compartido según el tipo, valores propios de cada ID, herencia global opcional por propiedad, restaurar, Aceptar y Cancelar. Aceptar guarda mediante AJAX el JSON normalizado del borrador, sin publicar ni recargar; incluye permisos, nonce, límite de tamaño y control de revisiones de borrador.
- Texto incorpora cursiva, subrayado y etiqueta HTML semántica (H1/H2/H3/P/SPAN) optativa por título, subtítulo o texto libre, nunca heredada globalmente. Botones, imágenes, formularios y espaciadores incluyen parámetros seguros y acotados, sin CSS arbitrario ni estilos entre bloques.
- Se preservan IDs, diseños, borradores, variantes mercado/dispositivo, previsualización, auditoría y restauración de publicaciones. Un shortcode solo permite estilizar el contenedor (no sus controles internos).
- Se conserva el bloqueo de despliegue a PRO. Validación con pruebas de migración, renderizado seguro, permisos y borradores; despliegue solo a STAGING y Asociación Focazul donde corresponda.

## [0.4.54] — 2026-12-09 — Ajuste Plugin Check de entrada global (#3462)

- Normalizar con `wp_unslash()` el campo dinámico de valor general antes de sanearlo; elimina una advertencia introducida por el Gestor de Estilos en 0.4.53.
- Sin cambios funcionales, en el catálogo, en los valores existentes o en la publicación. Quedan aparte las advertencias heredadas de nomenclatura y el indicador de versión WordPress del readme.

## [0.4.53] — 2026-12-09 — Motor de estilos atómicos de Texto (#3462)

- El Gestor de Estilos define por **tipo de elemento** qué propiedades se pueden editar (primera fase: Texto, para título, subtítulo, texto libre, teléfono, correo y copyright), sin duplicar configuraciones por Cabecera/Pie.
- Siete propiedades de Texto: color, tamaño, fuente, grosor, fondo, interlineado y alineación. Los ajustes generales se guardan en el modelo JSON único de la instalación; la herencia se selecciona propiedad por propiedad.
- Cada bloque conserva su ID existente y sus valores individuales dentro del borrador y publicación correspondiente. El botón de tuerca abre el mismo formulario de estilo desde Cabecera y Pie; los cambios individuales siguen el flujo explícito de publicación con recuperación de la versión anterior.
- Se migran los ajustes 0.4.52 de color sin borrar diseños previos. Los estilos guardados siguen renderizándose aunque el administrador desactive una propiedad del formulario. No se modifican Cuerpo ni otros plugins.
- Validación de valores y CSS con lista permitida, estilos acotados al bloque, misma vista previa/auditoría HTML/JSON; pruebas de herencia, compatibilidad y regresiones.

## [0.4.52] — 2026-12-08 — Modelo de estilos JSON compartido en Cabecera y Pie (#3429)

- Nueva pestaña **Estilos** para activar por separado los controles visuales de Cabecera y Pie. Primera propiedad: color de texto, desactivada por defecto.
- Modelo de controles en un único archivo `uploads/taxocommerce-templates/styles/style-model.json` por instalación, fuera de los archivos actualizables del plugin; escritura mediante WP_Filesystem y protección de directorio.
- Ambos editores reutilizan un panel «Estilo» del bloque, visible solo si el control está habilitado. El valor CSS se valida como color hexadecimal y se limita al bloque correspondiente.
- Borradores y publicaciones existentes no cambian al actualizar; el guardado del modelo no publica diseños. Se conserva la auditoría HTML/JSON, el flujo de publicación y las políticas de Templates.
- Pruebas de validación, conservación de borradores y renderizado seguro. Solo STAGING; sin cambios en producción.

## [0.4.51] — 2026-12-08 — Diseñador del pie de página reutilizando Cabecera (#3415)

- Nueva pestaña **Pie de página**: composición con el mismo editor de bloques, filas y columnas, paletas, shortcodes registrados, menús, imágenes, contacto y enlaces de la cabecera; incorpora bloque de derechos de autor dinámicos.
- Borradores y publicaciones independientes por mercado y dispositivos, con publicación explícita, recuperación del pie anterior, desactivación y protección de revisiones concurrentes; ningún borrador se activa al actualizar el plugin.
- Vista previa aislada, auditoría JSON y HTML copiable/descargable mediante el renderizador HTML compartido. El pie conserva la semántica HTML `<footer>` y utiliza una presentación responsive propia sin duplicar la lógica de bloques.
- Integración automática con Storefront, GeneratePress y partes footer de temas de bloques; `[taxocommerce_footer]` como integración explícita de otros temas. Preserva callbacks de terceros, el tema original si se desactiva y todas las opciones de cabecera.
- Manuales de usuario/técnico y pruebas de publicación, mercados, permisos, render, recuperación y adaptadores; solo STAGING/Focazul, nunca producción.

## [0.4.50] — 2026-12-08 — Market routing consistency (#3402)

- Use one product pilot market decision in the main router and fallback dispatcher; explicit country takes precedence over category slugs and ambiguous legacy markets cannot select a foreign pilot. Reuse the international structural view for primary and secondary hubs, preserving same-market parent/child/category links, content, locale, menus and external image policy. Spanish variants, published headers, external shortcode blocks and existing designs remain available. Issue #3402.

## [0.4.49] — 2026-12-07 — Bloque de shortcodes de plugins registrados en cabeceras (#3394)

- Nuevo bloque «Shortcode externo» en el editor de Cabecera. Permite indicar una etiqueta WordPress registrada por otro plugin, por ejemplo `[taxocommerce_dependiente_moderno]`, con parámetros. Conserva las funciones de filas, columnas, orden, borradores y publicación.
- No se crea ni administra código fuente o snippets: WordPress ejecuta el callback de `add_shortcode()` que haya registrado un plugin disponible. Si no está registrado, se muestra un aviso en administración y no se imprime código literal en la web.
- La validación limita la entrada a un único shortcode simple (sin PHP, HTML, anidamientos ni múltiples etiquetas), y la auditoría JSON/HTML conserva la definición y el resultado del renderizador compartido.
- Buscador básico sin cambios, Dependiente independiente, sin instalaciones adicionales ni modificaciones en Producción.
- Nuevas pruebas de registro, parámetros, rechazo de entradas no permitidas y conservación de datos en borradores.

## [0.4.48] — 2026-12-07 — Publicación de cabeceras y auditoría JSON/HTML (#3387)

- Botón «Publicar cabecera», recuperación de la publicación anterior y desactivación por mercado. Borrador y publicación se conservan por separado; publicación atómica con revisión para evitar sobrescrituras simultáneas. Se respeta el interruptor de políticas de Templates y ninguna actualización activa borradores.
- Un renderizador PHP compartido genera la cabecera pública, la vista previa aislada y el HTML exportado. Menús y buscador nativos, enlaces de contacto, imágenes de Medios, carrito/cuenta con WooCommerce opcional, iconos SVG locales y variantes responsive de ordenador/móvil.
- Panel inferior de auditoría con JSON normalizado y HTML descargables/copiables, actualización automática, identificación de borrador y protección frente a respuestas antiguas. El HTML referencia la hoja de estilos del plugin; no se envían datos a terceros.
- Integración con cabeceras de las plantillas existentes, GeneratePress, Storefront y partes de cabecera de temas de bloques. Storefront conserva su masthead, contenedores, enlaces de salto y callbacks de terceros. Shortcode para integración explícita con otros temas clásicos; documento, contenido y pie se conservan.
- Aumento acotado del JSON a 512 KiB para composiciones completas, validación de URLs, IDs únicos y comprobación de contenido visible antes de publicar. Se corrige el descarte de cambios al cambiar de mercado.
- Pruebas de ciclo de publicación, revisión concurrente, permisos/nonce, aislamiento, seguridad, responsive y navegador; gate específico de cabeceras en deploy-staging.yml. Manuales de usuario/técnico, readme y ambos changelogs actualizados.

## [0.4.47] — 2026-12-07 — Botones con imágenes e iconos, textos libres y contraste de colores (#3336)

- Se añaden presentaciones configurables para el bloque Botón: texto, solo icono, icono y texto, solo imagen, imagen y texto. Biblioteca de medios WordPress para las imágenes y ajustes persistentes por borrador.
- Iconos predeterminados de teléfono, correo, WhatsApp y globo; banderas de España, Francia, Alemania, Países Bajos y Estados Unidos, sin dependencia externa.
- Nuevos bloques independientes de Texto libre (admite varias líneas), Teléfono y Correo electrónico; los datos los define cada tienda, sin valores heredados.
- Paleta de fondo blanco y elección automática de primer plano blanco/negro por contraste de luminancia para todas las paletas en la vista previa.
- No se cambia el motor de búsqueda ni se publica la cabecera; el frontend sigue intacto.

## [0.4.46] — 2026-12-06 — Eliminar bloques directamente desde las filas de cabecera (#3336)

- Cada bloque de la composición incorpora un botón «×» para retirarlo directamente sin abrir el inspector.
- Se solicita confirmación, se actualizan composición y vista previa del borrador y se conserva la opción de eliminación desde «Editar bloque».
- Los cambios solo se guardan al pulsar «Guardar borrador de cabecera». Sin cambios en la cabecera pública ni Producción.

## [0.4.45] — 2026-12-06 — Segunda fila y separador opcional en el editor de cabecera (#3336)

- Se permite activar una segunda fila bajo la primera, con una a cuatro columnas y anchos independientes; de forma predeterminada la segunda fila ocupa todo el ancho para ubicar el menú.
- Los bloques existentes pueden moverse entre filas y columnas mediante arrastre o selectores. Al desactivar la segunda fila, sus bloques se trasladan a la primera con confirmación.
- Se incorpora un separador horizontal opcional entre las dos filas, con color configurable y vista previa.
- Los borradores anteriores siguen en la primera fila sin cambios, y los ajustes se guardan por mercado y dispositivo con validación de color y dimensiones.
- Solo afecta al editor de borradores; no altera las cabeceras públicas ni Producción.

## [0.4.44] — 2026-12-06 — Movimiento entre columnas y logotipos en cabecera (#3336)

- Se permite arrastrar bloques entre columnas o cambiar de columna desde el inspector, conservando el orden, la configuración y los bloques existentes.
- Se corrige la selección de imágenes con la biblioteca de medios y se recupera la vista previa de logotipos e imágenes mediante sus identificadores de adjunto tras guardar y recargar.
- La imagen predeterminada del logotipo toma la identidad visual de WordPress si está definida. Los controles no modifican el frontend público; continúan siendo borradores.
- Sin cambios en los motores de búsqueda, en el pie ni en PRODUCCIÓN.

## [0.4.43] — 2026-12-06 — Editor de cabeceras por bloques en pestaña independiente (#3336)

- Nueva pestaña administrativa «Cabecera», independiente del compositor FRONT y del editor PHP existente.
- Editor de borradores por mercado y dispositivo con 1–4 columnas ajustables, bloques de logotipo, título, descripción, menú, buscador, imagen, enlace, botón, carrito, cuenta y espaciador.
- Se incorporan seis paletas coordinadas, inspector por bloque, selección de imágenes con la biblioteca de medios, ordenación y vista previa sin ejecución de HTML de usuarios.
- Configuración aislada en `tct_header_drafts_v1`, con capacidades de administrador, nonce, validación de esquema, saneamiento y `autoload=false`.
- **No se modifica el frontend ni se activan automáticamente las cabeceras guardadas.** La publicación requerirá una etapa separada de renderizado y regresión visual.
- Prueba de esquema en `tests/header-editor-smoke.php`. Issue #3336.

## [0.4.42] — 2026-12-06 — Facetas laterales compartidas para búsqueda y Dependiente (#3333)

- Se añaden filtros accesibles y adaptables en la búsqueda de productos por marca, etiquetas, atributos y rango de precios.
- El componente compartido obtiene datos mediante APIs nativas de WooCommerce, no almacena estado ni altera consultas, inventario o precios.
- Los filtros afectan a los productos cargados en la página, indicado expresamente al comprador; no se presentan como filtros globales de todos los resultados paginados.
- Dependiente puede reutilizar la interfaz sin dependencia obligatoria entre módulos. Se mantiene la comparación existente.

## [0.4.41] — 2026-12-06 — Inicialización del comparador compartido tras resultados REST (#3319)

- Se expone `window.dhtInitCategoryCompare()` para permitir que otros consumidores inicialicen el comparador existente después de insertar resultados dinámicos.
- Se conserva sin cambios el comportamiento de comparación en categorías y buscador tradicional, la selección y la tabla de atributos canónicos.
- No hay dependencia de Dependiente ni alteración de plantillas comerciales o datos del catálogo.

## [0.4.40] — 2026-12-05 — Restaurar Amazon Afiliados en Templates y Dependiente (#3286)

- Prioriza el Partner Tag de la conexión moderna de Amazon antes de funciones/opciones heredadas, manteniendo compatibilidad con tiendas no migradas.
- El nuevo parámetro opcional `affiliate_only` renderiza búsquedas afiliadas por categoría sin llamadas OAuth ni permiso Creators API.
- Regresión CLI: precedencia del Partner Tag moderno, enlace etiquetado, falta de identificador y generación de tarjetas de búsqueda con la API no disponible. Sin cambios en el catálogo, credenciales, Suppliers ni maquetación.

## [0.4.39] — 2026-12-03 — Traducciones completas del manual (#3239)

- Incorpora las 70 claves restantes de los manuales de usuario, técnico y diagnóstico (350 entradas ES/EN/FR/DE/NL). Conserva las 328 claves anteriores y cuatro plurales, recompila los cinco MO y amplía la regresión POT/PO/MO. 398 claves por idioma, sin entradas vacías. Sin cambios en rutas, diseño, plantillas públicas, configuración ni datos.

## [0.4.38] — 2026-12-03 — Traducciones de los manuales (#3216)

- 39 cadenas nuevas por idioma (195 traducciones ES/EN/FR/DE/NL): índices, encabezados, etiquetas de tablas, instrucciones breves y síntomas del diagnóstico. Conserva las 289 claves anteriores y sus plurales; recompila los cinco MO y amplía la regresión. Quedan pendientes los párrafos extensos. Sin cambios de rutas, diseños, plantillas públicas ni datos.

## [0.4.37] — 2026-12-03 — Traducciones administrativas (#3198)

- 88 nuevas cadenas por idioma (440 traducciones en ES/EN/FR/DE/NL): chequeo de código, Autocheck, cabeceras y errores. Se conservan las 201 cadenas anteriores y las formas plurales; se recompilan cinco MO y se amplía la regresión. Sin cambios de rutas, diseños, plantillas públicas ni datos. Manuales extensos pendientes.

## [0.4.36] — 2026-11-30 — Manual and traceability (#3151)

- Document the contextual discovery modules introduced in 0.4.35 in the integrated user and technical manuals, including market scope, limits, maintenance and verification. Complete historic entries for 0.4.34 and 0.4.35 and link PR #3109 / issue #3151. Documentation only; no routing, catalog or template changes.

## [0.4.35] — 2026-11-29 — Enlazado interno contextual (#3151, PR #3109)

- Clúster: especializaciones de hubs primarios; hub primario: familias hermanas y categorías de sus especializaciones; hub secundario: especializaciones hermanas.
- Categoría: navegación a páginas temáticas que la enlazan explícitamente; producto: otras categorías de la misma familia WooCommerce, sin repetir categorías asignadas ni ancestros.
- Bloques HTML compartidos en móvil y escritorio; máximo seis enlaces por bloque, consultas acotadas, sin imágenes, procesos, escrituras de catálogo ni nuevos requisitos. Pilotos internacionales no afectados. Mantener migas de pan, canonicals y JSON-LD existentes.
- Validar en STAGING antes de producción; los datos incompletos omiten los bloques.

## [0.4.34] — 2026-11-27 — Transparencia de ofertas (#2998)

- Aviso legal informativo plegado en la franja pública de campañas, móvil y escritorio, para tiendas con país base España. Sin cambios en precios ni cálculos; no certifica la comprobación histórica.

## [0.4.33] — 2026-11-13 — Code Check equiparado a Core 0.4.82 (#2626)

- Code Check equiparado a Core 0.4.82: reglas autónomas PHP/WordPress/seguridad, clasificación por gravedad, detalles de archivos y recomendaciones, resumen y JSON; sin modificar el Autotest funcional. Issue #2626.
- Continúa siendo una revisión estática independiente del Plugin Check oficial, con ejecución por bloques y control de CPU.

## [0.4.32] — 2026-11-10 — Cabecera en tres zonas sin contenido duplicado (#2521)

- Izquierda: nombre, descripción local del plugin y un único enlace estático `Plugin URI` bajo el texto.
- Centro: desplegable más ancho con el historial local `CHANGELOG.md`, cerrado inicialmente.
- Derecha: versión y fecha reales del propio plugin.
- Se retira la segunda caja «Información del plugin», sin cambios en servicios, menús ni consultas externas.

## [0.4.31] — 2026-11-10 — Descripción visible desde el plugin (#2494)

- La descripción inmediatamente debajo del título administrativo procede de `Description:` del archivo principal, sin textos duplicados ni consultas externas.
- Se mantienen el enlace estático `Plugin URI`, el historial local y las funcionalidades anteriores.

## [0.4.30] — 2026-11-10 — Ficha local en el encabezado (#2494)

- Elimina consultas REST/caché del extracto y usa `Description` y `Plugin URI` locales.
- Conserva el enlace oficial y el historial, sin alterar servicios existentes.

## [0.4.29] - 2026-11-10 - Resiliencia del extracto oficial (#2489)

- Consulta exclusivamente la API REST pública de la página indicada en Plugin URI (autor del plugin), nunca páginas de la tienda del cliente.
- Conserva el último extracto oficial comprobado; los fallos de red no borran el texto. Caché de errores reducida a 5 minutos y versión nueva de clave para ignorar fallos antiguos cacheados.
- Si nunca se ha obtenido un extracto, muestra provisionalmente la Description incluida por el autor en el plugin; permite abrir la ficha oficial. No cambia operaciones comerciales ni requiere Core.
- Pruebas para recuperación tras fallos HTTP, JSON inválido y caché negativa; compatibles con la familia completa.

## [0.4.28] — 2026-11-09 — Ficha oficial del desarrollador y cabecera centrada en tres zonas (#2476)

- La cabecera distribuye identificación a la izquierda, dos desplegables alineados y centrados (extracto oficial a la izquierda e historial local a la derecha), y versión y fecha a la derecha; distribución adaptable a móvil.
- El enlace oficial se obtiene exclusivamente de Plugin URI, definido por el autor del plugin. Eliminados el formulario de URL y su acción de guardado; los ajustes antiguos de la tienda no pueden sobrescribirlo.
- El historial se lee del CHANGELOG.md incluido, plegado de inicio. Sin dependencias obligatorias entre plugins ni cambios en productos, pedidos, datos o funcionalidades existentes.

## [0.4.27] — 2026-11-08 — Información dinámica desde ficha oficial (#2443)

- El desplegable izquierdo consulta el excerpt publicado en la página Plugin URI, con caché y configuración independiente.
- Formulario sanitizado; soporte para desactivación y funcionamiento sin servicios externos. Historial local sin cambios.

## [0.4.26] — 2026-11-08 — Extracto público remoto opcional (#2443)

- Consulta opcional por HTTPS del excerpt REST de una ficha oficial configurada; muestra el enlace a esa página en un panel izquierdo plegado.
- Mantiene el historial propio en el panel derecho. Caché, permisos y escape de salida; sin servicios obligatorios ni cambios en datos.

## [0.4.25] — 2026-11-08 — Política de cookies y preferencias en pies de página ES/US/FR/DE/NL (#2434)

- Pie español compartido: enlace a Política de cookies y, cuando Insights esté activo, a Preferencias de cookies.
- Piloto VEVOR y clústeres internacionales: enlaces del país correspondiente, en el idioma del mercado y sin remitir a la página legal española.
- Plantilla internacional de contenido legal para páginas US/FR/DE/NL, con pie de página consistente. Página española en plantilla corporativa actual.
- Enlaces exclusivamente a páginas publicadas cuyo slug y país coincidan; los borradores no originan enlaces rotos.
- Las preferencias reabren el banner existente de Insights sin otorgar ni cambiar permisos.
- Prueba de regresión para países, visibilidad de borradores y preferencias. Sin alterar productos, pedidos ni cookies almacenadas.

## [0.4.24] - 2026-11-08 - Autotest funcional y de codigo (#2401)

- Conserva autotest funcional y JSON; nuevo Code Check independiente del propio plugin: PHP, WordPress, seguridad. Cinco velocidades, lotes y JSON separado. Sin PCP ni Core obligatorio.

## [0.4.23] — 2026-11-08 — Historial plegable en cabecera (#2382)

- Desplegable cerrado por defecto inmediatamente debajo del título, con el historial propio de `CHANGELOG.md`; sin nueva pestaña ni dependencia de otros plugins.
- Textos del título preparados para ES/EN/FR/DE/NL, salida escapada, desplazamiento vertical y mantenimiento de menús y funciones existentes.
- El paquete instalable y la subida incremental incluyen únicamente el historial raíz necesario. Sin cambios en base de datos ni servicios.

## [0.4.22] — 2026-11-07 — Cabecera administrativa de versión y fecha (#2336)

- Muestra título, versión activa y fecha de publicación en el administrador mediante Release Date.
- La fecha no depende de la hora de consulta ni del momento de copia por FTP. Sin cambios en servicios, datos, menús ni permisos.

## [Unreleased] — Catálogos de idioma completos para el enrutador (#2328)

- Incorporadas 42 claves gettext que faltaban en los catálogos FR/DE/NL para políticas, enrutamiento, diseñador y asignaciones (126 traducciones nuevas).
- Traducidas 4 cadenas plurales (singular/plural) en cada uno de los cinco idiomas (20 mensajes plurales completos).
- Añadidas otras 47/46/46 traducciones iniciales de etiquetas en FR/DE/NL, respectivamente, y completadas las 99 cadenas restantes en cada idioma (297 traducciones adicionales), incluyendo avisos, configuraciones y textos de los manuales.
- Regenerados los cinco catálogos MO (es_ES, en_US, fr_FR, de_DE, nl_NL) a partir de los PO actualizados. Los cinco PO actuales tienen 201 claves de gettext, cuatro mensajes plurales y ninguna traducción vacía; el catálogo coincide con su POT. No se han comprobado todavía todos los textos PHP/JS fuera de gettext ni la interfaz real de WordPress. Las cinco variantes tienen 201 mensajes más la cabecera gettext, con claves idénticas.
- Sin cambios de lógica PHP, datos, permisos, rutas o configuración. Pendiente validación externa con Plugin Check y comprobación visual por locale.

## [Unreleased] — Traducciones gettext (taxocommerce-templates)

- Completadas las entradas de traducción vacías detectadas en los catálogos de EN/FR/DE/NL; idioma ES ya tenía traducción.
- No se modifica la lógica, el contenido de tienda ni los ajustes del plugin. Seguimiento global #2062.

## [Unreleased] — Reutilización segura de traducciones (#2307)

- Completadas únicamente entradas gettext PO vacías con traducciones idénticas y no ambiguas ya existentes en otros catálogos TaxoCommerce.
- Regenerados los MO de los idiomas modificados. Se conservan los textos, identificadores técnicos, funciones y datos anteriores sin cambios.
- Esta corrección es parcial: los textos restantes, las cadenas fuera de gettext y la validación visual por idioma siguen abiertos en #2062.


## [0.4.21] — 2026-11-07 — Reconciliación editorial de categorías (#2298)

- Nueva pestaña de mantenimiento SEO dentro de Templates que compara, sin modificar datos, la descripción nativa de WooCommerce con la descripción histórica efectivamente utilizada desde `seo_nodes`.
- Sincronización optativa y selectiva por categoría, protegida por permisos de administrador, nonce y huella de ambas versiones; solo se actualiza el registro histórico existente y se conserva el resto de la tabla.
- Compatible con tiendas sin WooCommerce o sin `seo_nodes`: no realiza escrituras ni altera contenido. No introduce claves ni categorías específicas de una instalación.
- No se sincronizan automáticamente todas las categorías ni se ejecutan migraciones durante la activación. Requiere revisión visual y pruebas en STAGING/Focazul antes de producción.

## [0.4.20] — 2026-11-07 — SEO piloto internacional FR/DE/NL/US (#2259)

- El piloto VEVOR de los cuatro mercados usa una cabecera SEO independiente de las funciones globales del antiguo SEO Taxonomy, sin modificar el diseño ni el contenido de WordPress.
- Publica una única canonical propia (incluida la paginación), mantiene hreflang y scripts de wp_head, elimina descripciones y verificaciones Pinterest duplicadas y evita el segundo viewport.
- La descripción de reserva procede de contenido existente en el idioma de la página o de la ficha, solo cuando ningún proveedor SEO genera una descripción válida.
- Prueba offline de regresión FR/DE/NL/US y su ejecución obligatoria en el workflow de validación STAGING. PRO no se modifica.

## [Unreleased] — Regional WordPress locale fallback (#2295)

- Respeta primero los paquetes oficiales de WordPress .mo y .l10n.php para el locale exacto.
- Si falta un catálogo local regional, usa el catálogo existente del mismo idioma (es_ES, en_US, fr_FR, de_DE o nl_NL); no cambia la configuración ni el idioma del usuario.
- Sin cambios en lógica, datos, menús o dependencias del plugin. Las traducciones de contenido incompletas siguen abiertas en #2062.

## [0.4.19] — 2026-11-06 — Bing: títulos de archivo y ALT de portada (#2259)

- Cuando el título nativo de WordPress supera 69 caracteres, omite la coletilla del nombre del sitio; no renombra categorías, entradas, páginas ni sus URLs. Solo cuando están activas las políticas de Templates.
- Las imágenes enlazadas de categorías, clústeres, hubs y artículos de portada reciben un texto alternativo contextual y escapado en variantes de escritorio y móvil, en vez de alt vacío.
- Prueba de regresión aislada que verifica títulos cortos sin cambios, preservación del título principal, ausencia de afectación al administrador y ALT informativos.
- Requiere comprobación del HTML real en STAGING y producción cuando se autorice instalar esta versión. Los avisos históricos de Bing pueden persistir hasta nuevo rastreo.

## [0.4.18] — 2026-11-06 — Meta descriptions para Bing (#2259)

- Elimina el meta description genérico de la portada cuando wp_head ya añade otro. Conserva una sola descripción SEO por documento, sin interferir en otras etiquetas ni scripts de wp_head.
- Genera descripción de reserva solo si WordPress/SEO no proporciona ninguna, a partir del extracto/contenido de la página, descripción de taxonomía o lema de portada; no genera etiquetas en 404/búsquedas.
- Preserva la canonical de la política ya existente de Templates y comprueba regresiones con y sin proveedor SEO.
- No modifica productos, categorías ni páginas existentes; los avisos por URL exacta de Bing requieren CSV para identificar el contenido afectado.

## [0.4.17] — 2026-11-05 — Corrección de advertencias WPC (#2189)

- Centralizados los accesos a tablas propias mediante `TCT_DB`, con caché de lectura limitada a la petición, claves efímeras e invalidación tras escrituras. Conserva los mismos SQL, datos, filtros y contratos públicos; no depende de otros plugins TaxoCommerce.
- Los filtros de taxonomías, metadatos y exclusiones siguen sujetos a los límites funcionales existentes y se documentan con excepciones PHPCS localizadas, sin desactivar reglas globales.
- El `IN` del registro de rutas emplea exclusivamente marcadores `%s` generados y argumentos enlazados con `wpdb::prepare` (excepción PHPCS acotada al bloque).
- Prueba offline de reutilización de caché y lectura inmediata tras actualización; versión 0.4.17. Requiere verificación real WPC estricta y UAT antes de fusionar; no se declara publicación WordPress.org apta mientras exista el editor PHP ejecutable (#1522).

## [Unreleased] — 2026-11-05 — Corrección WPC y verificación independiente (#2189)

- Reestructurada la salida HTML de la etiqueta de rol en `class-tct-routing-admin.php` para que la traducción y el escape se ejecuten en ramas explícitas. No cambian las rutas ni las asociaciones.
- Informe WPC del 05/11/2026 a las 19:09: 1 ERROR y 503 WARNING antes de este cambio. El workflow genérico debe verificar si el ERROR desaparece; las advertencias SQL/caché/rendimiento continúan pendientes. No se declara apto para WordPress.org.
- Solo validación por PR, sin despliegue a producción ni activación de políticas.

## [Unreleased] — 2026-11-05 — Pruebas de regresión y despliegue (Issue #2212)

- Reparadas dos pruebas offline obsoletas/rotas que bloqueaban el despliegue incremental de todos los plugins: comprobación de pestañas actualizada al gettext nativo de WordPress, y corrección de sintaxis en la prueba de advertencias de Plugin Check. Sin modificar funcionalidad ni archivos PHP instalables de Templates.

## [0.4.16] — 2026-11-05

- Internacionalización EN/ES nativa de la administración, cabeceras, enrutamiento y políticas; diccionarios `.po/.mo` completos y validados. No cambia reglas ni rutas.

## [0.4.15] — 2026-11-05

- Segundo lote parcial de avisos #2189: identificadores SQL con `%i` en las asignaciones de página, relaciones jerárquicas, ejemplos de auditoría y catálogo de roles; defensas para entradas de administración no escalares y comprobación del tipo del nonce en el metabox.
- Ampliación del lote: 34 consultas SQL en 17 plantillas de clústeres, hubs, categorías, productos, tienda, blog y piloto VEVOR ahora enlazan identificadores de tablas mediante `%i` y `$wpdb->prepare()`. Se revisan además SQL de afiliación, catálogo y utilidades, sin alterar las relaciones funcionales.
- Comprobaciones estrictas de tipo en parámetros GET y saneamiento de interruptores; los parámetros de navegación GET (solo lectura) y los POST bajo un nonce existente se documentan con excepciones de análisis estrictamente localizadas, nunca globales.
- Pruebas PHP y regresiones de enrutamiento conservadas; queda pendiente cerrar las advertencias de consultas directas/caché, seguridad y rendimiento detectadas en GitHub Actions.
- Sin cambios funcionales previstos en las asignaciones. No se declara cero avisos ni compatibilidad WordPress.org, pendiente Plugin Check/UAT y resolución del editor PHP privado (#1522).

## [0.4.14] — 2026-11-05

- Primer lote de advertencias del nuevo Plugin Check (#2189): identificadores SQL preparados con `%i` en el registro de peticiones, router, asociaciones, guardado de roles y editor; conserva los filtros `IN` parametrizados y las reglas existentes.
- Los nombres entrantes del editor comprueban el tipo escalar antes de sanearse; el código PHP original se conserva únicamente bajo la protección previa de permisos y nonce. La edición de PHP ejecutable continúa siendo una función privada y un bloqueo para WordPress.org (#1522).
- El estilo de clúster internacional declara versión para evitar caché antigua. La navegación administrativa de solo lectura se documenta separada de las acciones POST protegidas.
- Pendientes avisos de seguridad, acceso SQL/caché y rendimiento en otras rutas; no se afirma 0 warnings ni se altera producción. Requiere Plugin Check real y UAT tras el despliegue.

## [0.4.13] — 2026-11-04

- Corregidos los **32 errores SQL** detectados por Plugin Check (22:23:34) en 16 archivos: correo heredado y plantillas front, shop, landing, página, post, producto, categoría y soluciones, tanto móvil como escritorio (#2187).
- Consultas con identificadores de tablas enlazados mediante `$wpdb->prepare()` y marcadores `%i` (WordPress 6.5+). Se conservan filtros, parámetros numéricos, JOIN, ordenación, resultados y rutas existentes; también el SQL construido de entradas relacionadas.
- Prueba de regresión de los 32 puntos y comprobación de sintaxis de las plantillas ejecutables en CI. No se crean trabajos automáticos de AutoCheck ni se modifica producción.
- Quedan pendientes un nuevo Plugin Check del plugin desplegado, advertencias de seguridad/rendimiento y la separación del editor PHP privado antes de WordPress.org.

## [0.4.12] — 2026-11-04

- Corregidas las 12 incidencias ERROR del informe Plugin Check en cuatro archivos: auditoría CSV, lectura de router, editor de archivos y descarga de plantillas mediante las APIs de WordPress (`WP_Filesystem`, `wp_delete_file`).
- Conservadas descarga de PHP, exportación CSV, resolución de variantes, control de permisos, validación PHP, confirmación de sobrescritura, copias de seguridad y editor privado. No se ejecuta ningún AutoCheck automáticamente.
- Prueba funcional de sistema de archivos y regresión incluida en CI. Issue #2182; publicación en WordPress.org sigue pendiente por editor de PHP ejecutable y advertencias.

## [0.4.11] — 2026-11-04

- Pestaña **Manual** propia con manual de usuario, manual técnico e incidencias: navegación, políticas, enrutamiento, módulos, mercados, edición PHP, roles, auditoría, Autocheck, arquitectura, hooks, almacenamiento, seguridad, migración y UAT.
- Sin escrituras ni ejecuciones automáticas. Prueba de humo independiente de lectura, permisos y navegación. Issue #2159.
- No se modifican plantillas públicas, reglas, permisos existentes ni datos.

## Unreleased - Familia i18n #2062


## [0.4.10] — 2026-11-03

- Nueva pestaña «Autocheck» independiente: comprueba clases, rutas, tablas y políticas sin cambiar plantillas; exporta JSON autenticado.
- Issue #2150, PR #2151; rutas existentes conservadas y sin pruebas de escritura.

- Dominio gettext, carga de catalogos locales, etiquetas de menús y textos HTML de salida estáticos; catálogos PO/MO sincronizados con el texto fuente.

# CHANGELOG — TaxoCommerce Templates

## [0.4.9] — 2026-11-03

- Cabecera visual común basada en Core, con nombre, icono, descripción y versión desde la cabecera real.
- Rutas, pestañas, permisos y funciones conservados, sin dependencia obligatoria entre plugins. Issue #2137.

## 0.4.8 — 2026-11-01
- Protección de **consentimiento explícito tras actualización**: la opción `taxocommerce_templates_review_consent_v1` permanece a cero al instalar una versión nueva, por lo que las políticas públicas no se activan aunque el interruptor heredado `taxocommerce_templates_render_enabled` estuviera activado.
- La casilla visible **Aplicación de políticas** sigue siendo el único control de administración. Al guardar marcada establece el consentimiento y habilita las reglas; desmarcada retira primero el consentimiento de forma segura. No se pierden diseños, países, archivos, relaciones ni borradores.
- Todos los resolutores de plantillas de WordPress/WooCommerce, el enrutamiento PHP heredado, las vistas por país, los correos y el estado mostrado en el administrador utilizan el mismo estado efectivo, evitando discrepancias.
- Se mantiene la posibilidad de editar plantillas con el plugin instalado y políticas suspendidas. Las reglas VEVOR especiales del monolito no se modifican.
- Pruebas de regresión: actualización con opción antigua activa, nueva autorización explícita, suspensión de emergencia y conservación de configuraciones. No hay activación automática del nuevo enrutador ni despliegue a PRODUCCIÓN en este cambio.


## 0.4.7 — 2026-11-01
- **Interruptor maestro de políticas** visible en las dos pestañas de Templates: permite mantener el plugin activo y gestionar plantillas sin aplicarlas al frontend.
- Se reutiliza la opción histórica `taxocommerce_templates_render_enabled`; su valor se conserva durante la actualización. En instalaciones nuevas comienza desactivada.
- Con la casilla desmarcada, el plugin no registra filtros públicos de sustitución de plantillas para WordPress (`template_include`), comentarios, archivos y fragmentos WooCommerce ni clases de correo; tampoco carga el helper ES de escaparate ni ejecuta rutas por país mediante sus resolutores.
- La casilla es un control de emergencia que funciona incluso si las tablas `seo_templates`/`seo_nodes` no están disponibles. Tiene control de permisos administrativos y nonce.
- Se retiran los interruptores duplicados y ocultos: solo existe un control superior, con estado explícito y botón de guardar. El editor, los roles, los diseños, la biblioteca y los archivos almacenados siguen disponibles mientras las políticas están suspendidas.
- Al activar la casilla se recupera el comportamiento previo, respetando las rutas individuales, borradores y prioridad VEVOR. No se modifica ninguna plantilla pública, país ni asignación guardada.
- Ampliadas pruebas de regresión para confirmar que el estado OFF devuelve el archivo original de WordPress/WooCommerce, preserva correos, comentarios, el piloto VEVOR y los diseños almacenados.


## 0.4.6 — 2026-10-31
- Instancias de plantilla identificables con nombres autogenerados editables para una misma petición/rol, sin sobrescribir las rutas históricas de `seo_templates`.
- Cada plantilla guarda su identificador, petición/rol, archivo PHP opcional, países ES/US/DE/NL/FR y composiciones separadas por **país y dispositivo** mediante la opción `tct_template_designs_v1` (`autoload=false`); no se añade ninguna tabla SQL.
- El botón **Editar** de Enrutamiento abre exclusivamente la configuración guardada de esa plantilla. **Crear otra plantilla** permite múltiples diseños para el mismo tipo y rol, asignados a países distintos.
- El enrutamiento público puede usar plantillas PHP activadas explícitamente por país y rol, respetando el interruptor general y las rutas VEVOR con prioridad; detecta y rechaza solapamientos de países entre dos instancias activas de la misma ruta.
- Las composiciones visuales sin archivo PHP quedan como borradores hasta implementar y validar el renderizador modular. Los diseños nuevos no reemplazan páginas públicas ni se activan automáticamente.
- Se reutilizan los módulos y controles del compositor anterior, preservando los borradores FRONT existentes, las asociaciones legadas, la biblioteca y los formularios técnicos.
- Pruebas ampliadas para identidad, países, independencia de configuraciones, seguridad y fallback.


## 0.4.5 — 2026-10-31
- Enrutamiento abre por defecto **Mis plantillas**: solo asociaciones con archivo y estado activo, incluidas aquellas cuyo archivo falta para poder corregirlas.
- Filtros de trabajo **Mis plantillas**, **Por configurar** y **Todas**, conservando búsqueda, familia y paginación. Los fragmentos internos de WooCommerce quedan fuera de la vista de pendientes y solo se enumeran en el inventario completo, sin perder ninguna opción.
- El total ahora describe plantillas asignadas, rutas pendientes u opciones de catálogo, según el filtro, en lugar de llamar «relaciones» a las posibles rutas.
- Las instalaciones nuevas se inicializan **sin archivos asignados y con rutas inactivas**; permanecen disponibles todas las sugerencias para que el administrador las configure progresivamente. En instalaciones existentes no se modifica ni desactiva ninguna relación guardada.
- Se reutilizan los gestores y la tabla `seo_templates`; no se alteran los renderizadores públicos, el motor VEVOR ni las plantillas existentes. Se amplían las pruebas de regresión de vistas y migración.


## 0.4.4 — 2026-10-31
- La administración pasa a **Enrutamiento** y **Diseñador de plantillas**. Auditoría queda accesible como diagnóstico técnico, sin pestaña principal.
- Nueva tabla editable y filtrable que combina peticiones WordPress/WooCommerce, roles SEO registrados, asignación de archivo y estado del motor. Incluye los tipos públicos de contenido y taxonomías que registra WordPress.
- Cada relación se modifica desde el administrador y se guarda en `seo_templates`, mediante nonce, permisos y validación de archivos; se permite devolver una ruta al respaldo nativo de WordPress.
- Los enlaces de cada fila llevan al Diseñador para consultar o crear su archivo. Se mantienen los accesos anteriores y los formularios de asignación de páginas a roles, así como la biblioteca y el compositor FRONT.
- Se aclara que las rutas internacionales VEVOR tienen una prioridad especializada y que el enrutamiento configurado no equivale a haber comprobado la plantilla finalmente ejecutada. No se activa automáticamente el motor.
- Sin modificaciones de plantillas públicas, contenidos, catálogos, imágenes externas VEVOR ni reglas de campaña. Pruebas smoke ampliadas.


## 0.4.3 — 2026-10-31
- Unificada la administración de plantillas en solo dos pestañas: **Gestor de plantillas** y **Auditoría**.
- El gestor organiza el compositor FRONT, asociaciones de rol/archivo, biblioteca PHP y rutas WordPress/WooCommerce en secciones de una sola pantalla, que se abren con un clic. La sección no seleccionada no ejecuta consultas costosas.
- Se mantienen operativos los enlaces anteriores (`tab=composer`, `tab=roles`, `tab=editor`, `tab=requests`), sus filtros, permisos, redirecciones, subida y edición PHP.
- Conservadas las bases de datos, la composición FRONT y sus borradores, la asignación de roles y las plantillas públicas sin alteración. No se activa el renderizador modular.
- Añadidas comprobaciones de regresión para la navegación consolidada.


## 0.4.2 — 2026-10-31
- Clústeres de US/DE/NL/FR: presentación internacional adaptable con idioma, menú por país y contenido relacionado filtrado por mercado; sin elementos comerciales españoles ni descarga de imágenes de proveedor.
- Los clústeres españoles mantienen las plantillas originales de móvil y ordenador.
- Pruebas de aislamiento por país, navegación, marcado estructurado y coexistencia con el compositor FRONT.


## 0.4.1 — 2026-10-30
- Se añade el **compositor FRONT** como piloto administrativo dentro de TaxoCommerce Templates.
- Inventario cerrado de módulos con altas/bajas, ordenación mediante arrastre y controles de teclado, visibilidad y etiqueta opcional.
- Configuración independiente por **mercado (ES/US/DE/NL/FR)** y por dispositivo (**ordenador/móvil**), con nombre y rol automático `front_page`.
- Guardado de borradores con capacidades de administrador, nonce, saneamiento y lista blanca de módulos.
- **No activa el nuevo renderizador ni altera la portada existente, las asignaciones, las campañas o las imágenes VEVOR.** La activación pública queda para una fase posterior, después de probar la interfaz en staging.
- Se incluyen pruebas de validación de composiciones e invariantes del FRONT original.

> Este fichero documenta únicamente cambios verificables desde la versión 0.4.1. No reconstruye ni atribuye versiones históricas sin evidencia.


