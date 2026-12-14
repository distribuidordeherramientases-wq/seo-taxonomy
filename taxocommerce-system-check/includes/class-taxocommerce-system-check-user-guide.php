<?php
/**
 * Read-only, in-plugin User Manual and Technical Manual for System Check.
 *
 * @package TaxoCommerceSystemCheck
 */
defined( 'ABSPATH' ) || exit;

final class TaxoCommerce_System_Check_User_Guide {

    /** The current manuals describe implemented behavior, not future plans. */
    public static function sections( $technical = false ) {
        if ( $technical ) {
            return array(
                'unused_code' => array(
                    'title' => __( 'Unused code', 'taxocommerce-system-check' ),
                    'body' => __( 'Find functions and methods of active TaxoCommerce plugins. Search references in WordPress core, active plugins, must-use plugins and the active and parent themes. Inactive plugins are not scanned. Core is not required.', 'taxocommerce-system-check' ),
                    'parts' => array(
                        array( __( 'Start analysis', 'taxocommerce-system-check' ), __( 'Read-only, manual analysis in browser-driven batches. No cron, no code execution or deletion. Keep this tab open; reopen it to continue a saved running analysis.', 'taxocommerce-system-check' ) ),
                        array( __( 'Candidates for review', 'taxocommerce-system-check' ), __( 'No detected reference is not proof of dead code. Dynamic calls, public APIs, snippets stored in the database, unscanned files and external consumers require manual verification. Counts are static reference locations, not executions.', 'taxocommerce-system-check' ) ),
                        array( __( 'Analysis coverage', 'taxocommerce-system-check' ), __( 'Reports are private to the administrator and site, expire after 24 hours, and contain relative source locations and counts, not source text. Download JSON for review.', 'taxocommerce-system-check' ) ),
                    ),
                ),
                'storage_cleanup' => array(
                    'title' => __( 'Storage cleanup', 'taxocommerce-system-check' ),
                    'body' => __( 'Open Storage, run Analyze storage and review the exact proposed list. Confirm permanent deletion only after checking the results. No active reports, original CSVs, feeds, learning data or unknown files are removed.', 'taxocommerce-system-check' ),
                    'parts' => array(
                        array( __( 'Storage inventory', 'taxocommerce-system-check' ), __( 'Measure logical file sizes and count files, folders and symbolic links in WordPress uploads, plugins, themes and other wp-content directories. Image totals use file extensions and include thumbnails. This is not the hosting quota: databases, other installations, symlink targets and filesystem overhead are excluded. Hard links may overstate bytes and inode estimates.', 'taxocommerce-system-check' ) ),
                        array( __( 'Analyze Media and folders', 'taxocommerce-system-check' ), __( 'Scan on demand in bounded browser-driven batches. Pause or close this tab to stop requesting more batches; resume explicitly within 24 hours. Results are private to the administrator and site. Changing files or limits can make the report partial; nested folder rows are inclusive, not additional totals. No files are deleted.', 'taxocommerce-system-check' ) ),
                        array( __( 'Debug log rotation', 'taxocommerce-system-check' ), __( 'Log rotation is off by default. In Storage enable it, choose 5, 10, 25 or 50 MiB and 0, 1, 3, 5 or 10 archives. Save settings, then check manually or hourly via WP-Cron. Only the known site debug log is moved; shared logs and multisite are excluded. Private same-device temporary storage must be available. Zero archives deletes historical content; retained copies still use space. Deactivation disables rotation.', 'taxocommerce-system-check' ) ),
                        array( __( 'Security and storage', 'taxocommerce-system-check' ), __( 'A per-user, per-site manifest expires after 30 minutes. The POST requires manage_options and a nonce; real paths, metadata, age and live references are checked again. Only the reviewed list is deleted. Limits are 30 days, 6000 entries, 150 candidates and four seconds per request. Multisite is read-only.', 'taxocommerce-system-check' ) ),
                    ),
                ),
                'coherence' => array(
                    'title' => __( 'Coherence: technical contract', 'taxocommerce-system-check' ),
                    'body' => __( 'The automatic sample uses public post types, native menus and optional Core country metadata. It compares rendered native menu item IDs, labels and internal links against saved configuration; flags mixed markets and explicitly foreign target assignments. Missing menu identities are not evaluable. The bounded plan stores menu rules once; the existing safe HTTP probe runs sequentially. No full catalogue scan.', 'taxocommerce-system-check' ),
                    'parts' => array(
                        array( __( 'Evidence and limits', 'taxocommerce-system-check' ), __( 'The DOM parser checks the declared HTML language, scoped menu links and text, configured market marker and switcher targets. Cross-market switcher links are excluded from menu rules. A repeated observation compares navigation signatures, not cache internals or browser rendering. HTTP failures and missing rules do not certify correctness.', 'taxocommerce-system-check' ) ),
                        array( __( 'Security and storage', 'taxocommerce-system-check' ), __( 'All actions require manage_options and a nonce. Only validated site-relative paths and limited selectors are accepted; no query strings, raw HTML or cookies are stored. Rules are stored per site and the current report expires after one hour per administrator. The JSON export uses the saved report without new requests.', 'taxocommerce-system-check' ) ),
                    ),
                ),
                'checkout_preflight' => array(
                    'title' => __( 'Simulador de compra: arquitectura', 'taxocommerce-system-check' ),
                    'body' => __( 'El diagnóstico y el ensayo local consultan las APIs de productos, países, impuestos y zonas de WooCommerce. No crean sesiones, carritos, pedidos, pagos ni eventos. La protección HTTP de WordPress se limita a la petición del ensayo; no es un aislamiento de todas las extensiones.', 'taxocommerce-system-check' ),
                    'parts' => array(
                        array( __( 'Seguridad', 'taxocommerce-system-check' ), __( 'Ejecución y exportación con manage_options y nonce; el único almacenamiento propio son dos informes temporales independientes por sitio y administrador. WooCommerce es opcional. No se consultan proveedores externos.', 'taxocommerce-system-check' ) ),
                    ),
                ),
                'architecture' => array(
                    'title' => 'Arquitectura e independencia',
                    'body'  => 'System Check es un plugin independiente con una entrada administrativa propia. Se integra opcionalmente en el menú de TaxoCommerce Core y conserva rutas antiguas para evitar perder enlaces existentes.',
                    'parts' => array(
                        array( 'Componentes', 'El archivo principal registra las pestañas. class-taxocommerce-system-check-php.php ofrece diagnóstico local. class-taxocommerce-system-check-url-audit.php gestiona la auditoría HTTP. includes/system-check/ conserva las implementaciones históricas de Sistema, validación e informes.' ),
                        array( 'Convivencia con el monolito', 'Si TaxoCommerce SEO conserva el motor global seo_*, System Check no vuelve a cargarlo. Si el monolito está instalado pero inactivo, System Check evita apropiarse de sus constantes globales. En esa situación pueden aparecer componentes no disponibles: no es un fallo de un servicio que no se ha ejecutado.' ),
                    ),
                ),
                'bootstrap' => array(
                    'title' => 'Arranque y navegación',
                    'body'  => 'El plugin arranca en plugins_loaded con prioridad 100, registra sus acciones, integra Core si está disponible y añade un menú principal independiente o un submenú de Core.',
                    'parts' => array(
                        array( 'Pestañas', 'Sistema, Plugin Validation, HTTP, Procesos, Auto Test y Manual utilizan la página taxocommerce-system-check y el parámetro tcs_tab. En Manual, tcs_manual selecciona user o technical sin cambios de estado.' ),
                        array( 'Seguridad', 'La administración usa manage_options. Las acciones sensibles se protegen con nonces; Auto Test solo acepta un enlace firmado y no realiza escrituras.' ),
                    ),
                ),
                'php' => array(
                    'title' => 'Motor de comprobaciones PHP',
                    'body'  => 'TaxoCommerce_System_Check_PHP::collect() calcula un conjunto de observaciones en memoria: versión, directivas ini, extensiones PHP, librería de imágenes, OPcache y configuración adicional. La vista PHP independiente muestra las mismas observaciones.',
                    'parts' => array(
                        array( 'Interpretación', 'Los estados ok, warning e info describen condiciones del entorno. No todas las extensiones opcionales ausentes son errores ni un resultado correcto implica que WooCommerce funcione.' ),
                        array( 'Límites', 'El motor PHP no necesita Core, no ejecuta consultas de base de datos y no utiliza conexiones remotas.' ),
                    ),
                ),
                'system' => array(
                    'title' => 'Sistema, seguridad e informes',
                    'body'  => 'El diagnóstico histórico presenta estados del servidor, WordPress, MySQL, cron, seguridad, rendimiento y registros. Algunos chequeos de seguridad profundos o monitorizaciones requieren que el administrador los solicite; abrir Auto Test no los inicia.',
                    'parts' => array(
                        array( 'Informes', 'El motor histórico proporciona exportaciones JSON y PDF, y permite configurar avisos de correo. Las notificaciones no se activan por defecto y su destinatario se obtiene de la configuración del sitio o del administrador.' ),
                        array( 'Compatibilidad', 'Los informes históricos dependen de que sus funciones estén cargadas. Si no están disponibles, Auto Test declara esa prueba no aplicable en vez de inventar un resultado.' ),
                    ),
                ),
                'external_availability' => array(
                    'title' => __( 'Monitor externo: arquitectura y cobertura', 'taxocommerce-system-check' ),
                    'body'  => __( 'Desde 0.2.49, el productor externo opcional registra observaciones HTTP y tiempos de respuesta. El endpoint firmado seo-system/v1/external-monitor recibe muestras autenticadas; conserva los registros anteriores y almacena el histórico nuevo en opciones UTC diarias acotadas sin autoload. La ingestión es idempotente.', 'taxocommerce-system-check' ),
                    'parts' => array(
                        array( __( 'Carga y recuperación', 'taxocommerce-system-check' ), __( 'El productor usa sondas secuenciales, límites, pausas ante fallos y reenvío acotado de muestras pendientes conservadas fuera del alojamiento. La vista de disponibilidad solo lee resultados guardados. No activa el monitor ni genera secretos al abrirla.', 'taxocommerce-system-check' ) ),
                        array( __( 'Interpretación y seguridad', 'taxocommerce-system-check' ), __( 'No publiques secretos HMAC ni detalles sensibles de las muestras. La disponibilidad observada, latencia y cobertura de 24 horas, 7 y 30 días describen las sondas registradas, no todos los visitantes ni todos los rastreadores. Contrasta errores HTTP con registros y pruebas reales antes de atribuirlos a saturación.', 'taxocommerce-system-check' ) ),
                        array( __( 'Validación', 'taxocommerce-system-check' ), __( 'tests/external-monitor-smoke.php comprueba el contrato firmado y la vista de solo lectura con datos sintéticos. Verifica por separado la configuración autorizada, recepción real, huecos, avisos y recuperación en cada instalación.', 'taxocommerce-system-check' ) ),
                    ),
                ),
                'plugins' => array(
                    'title' => 'Plugin Validation y módulos',
                    'body'  => 'taxocommerce_system_check_registered_modules() consulta los módulos activos registrados en Core. module_checks() comprueba carga, versión y, para System Check, disponibilidad de motores. Este inventario es básico y no sustituye las pruebas funcionales de cada extensión.',
                    'parts' => array(
                        array( 'Exportación', 'El endpoint admin-post taxocommerce_system_check_modules_json genera una descarga JSON protegida por permisos y nonce; no modifica el inventario.' ),
                    ),
                ),
                'processes' => array(
                    'title' => 'Control de procesos de aplicación',
                    'body'  => 'La pestaña Procesos consulta Action Scheduler y WP-Cron sin shell ni acceso a procesos Linux. Los inventarios son acotados y las acciones requieren manage_options y nonce.',
                    'parts' => array(
                        array( 'Cancelación segura', 'Solo se cancela una acción pendiente con namespace considerado no crítico; los pagos, el mantenimiento de WordPress y WooCommerce quedan protegidos. Una acción en ejecución no puede terminarse físicamente desde otra petición PHP.' ),
                        array( 'Trabajos de larga duración', 'Los adaptadores opcionales de Dependiente, Import-Export y el auditor HTTP establecen las señales de detención y preservan los avances pertinentes. La exportación CSV realiza la limpieza bajo el bloqueo de su propio worker. Los plugins de terceros pueden registrar su estado y parada cooperativa mediante filtros sin depender de System Check.' ),
                        array( 'Parada global', 'Aplica controles sobre las tareas elegibles de la página, sin detener Apache, PHP-FPM, MySQL ni trabajos de sistema. Las tareas en ejecución requieren una comprobación posterior para confirmar su finalización.' ),
                    ),
                ),
                'http' => array(
                    'title' => 'Auditoría HTTP: ejecución y persistencia',
                    'body'  => 'TaxoCommerce_System_Check_URL_Audit permite auditar páginas, entradas, imágenes y productos. Las ejecuciones se inician de forma expresa y utilizan tandas limitadas y trabajos programados cuando el entorno lo permite.',
                    'parts' => array(
                        array( 'Medidas de protección', 'Las URL se validan para impedir objetivos privados (SSRF), las redirecciones se limitan y las respuestas se leen de forma acotada. La auditoría local puede obtener fallos por restricciones de hosting que no afectan a visitantes externos.' ),
                        array( 'Persistencia y seguimiento', __( 'Results and state are stored in the existing HTTP audit inventory. Interrupted jobs require manual resumption; no permanent watchdog is scheduled.', 'taxocommerce-system-check' ) ),
                        array( 'Dependencia operativa', 'WP-Cron o un cron real debe funcionar para que los lotes programados progresen sin visitas. Auto Test solo comprueba el registro de los hooks, no ejecuta el trabajo.' ),
                    ),
                ),
                'autotest' => array(
                    'title' => 'Autocheck: contratos, cobertura y límites',
                    'body'  => 'TaxoCommerce_System_Check_Auto_Test::run() verifica contratos y resultados locales de PHP, módulos, auditor HTTP y exportaciones, además del último informe de servidor ya guardado. Devuelve estados, evidencias, cobertura y totales, sin ejecutar nuevas auditorías externas.',
                    'parts' => array(
                        array( 'Estados', 'Correcto indica una condición comprobada; Fallo indica un contrato ausente; No ejecutado / N/A señala una prueba externa, con escritura o de un motor no cargado. No se convierten omisiones en aciertos.' ),
                        array( 'Efectos secundarios', 'El Autocheck no envía correos, no consulta HTTP externo, no programa procesos ni modifica datos de la tienda. Solo conserva el informe resultante en un transient de WordPress durante una hora, separado por usuario y sitio.' ),
                        array( 'Cobertura', 'El Autocheck verifica estructuras y estados de retorno, identifica informes de servidor inexistentes o antiguos como no evaluables y muestra porcentaje real de pruebas ejecutadas. No sustituye Plugin Check de WordPress.org, UAT de compras, pruebas externas de HTTP ni diagnósticos de seguridad profundos.' ),
                    ),
                ),
                'data' => array(
                    'title' => 'Datos, privacidad y mantenimiento',
                    'body'  => 'Las exportaciones de sistema pueden contener rutas, inventarios, incidencias y detalles de configuración. Deben tratarse como información sensible y compartirse únicamente con destinatarios autorizados.',
                    'parts' => array(
                        array( 'Registros y copias', 'La instalación del plugin no sustituye copias de seguridad. Antes de actualizar, conservar una copia verificable del código y de la base de datos si el cambio afecta a operaciones del sitio.' ),
                        array( 'Despliegue', 'Validar sintaxis PHP, autotest, exportaciones y las pantallas Sistema/Plugin Validation/HTTP en STAGING antes de producción. Confirmar la compatibilidad con TaxoCommerce SEO activo e inactivo.' ),
                    ),
                ),
            );
        }
        return array(
            'unused_code' => array(
                    'title' => __( 'Unused code', 'taxocommerce-system-check' ),
                    'body' => __( 'Find functions and methods of active TaxoCommerce plugins. Search references in WordPress core, active plugins, must-use plugins and the active and parent themes. Inactive plugins are not scanned. Core is not required.', 'taxocommerce-system-check' ),
                    'parts' => array(
                        array( __( 'Start analysis', 'taxocommerce-system-check' ), __( 'Read-only, manual analysis in browser-driven batches. No cron, no code execution or deletion. Keep this tab open; reopen it to continue a saved running analysis.', 'taxocommerce-system-check' ) ),
                        array( __( 'Candidates for review', 'taxocommerce-system-check' ), __( 'No detected reference is not proof of dead code. Dynamic calls, public APIs, snippets stored in the database, unscanned files and external consumers require manual verification. Counts are static reference locations, not executions.', 'taxocommerce-system-check' ) ),
                        array( __( 'Analysis coverage', 'taxocommerce-system-check' ), __( 'Reports are private to the administrator and site, expire after 24 hours, and contain relative source locations and counts, not source text. Download JSON for review.', 'taxocommerce-system-check' ) ),
                    ),
                ),
                'storage_cleanup' => array(
                'title' => __( 'Storage cleanup', 'taxocommerce-system-check' ),
                'body' => __( 'Open Storage, run Analyze storage and review the exact proposed list. Confirm permanent deletion only after checking the results. No active reports, original CSVs, feeds, learning data or unknown files are removed.', 'taxocommerce-system-check' ),
                'parts' => array(
                    array( __( 'Storage inventory', 'taxocommerce-system-check' ), __( 'Measure logical file sizes and count files, folders and symbolic links in WordPress uploads, plugins, themes and other wp-content directories. Image totals use file extensions and include thumbnails. This is not the hosting quota: databases, other installations, symlink targets and filesystem overhead are excluded. Hard links may overstate bytes and inode estimates.', 'taxocommerce-system-check' ) ),
                        array( __( 'Analyze Media and folders', 'taxocommerce-system-check' ), __( 'Scan on demand in bounded browser-driven batches. Pause or close this tab to stop requesting more batches; resume explicitly within 24 hours. Results are private to the administrator and site. Changing files or limits can make the report partial; nested folder rows are inclusive, not additional totals. No files are deleted.', 'taxocommerce-system-check' ) ),
                        array( __( 'Debug log rotation', 'taxocommerce-system-check' ), __( 'Log rotation is off by default. In Storage enable it, choose 5, 10, 25 or 50 MiB and 0, 1, 3, 5 or 10 archives. Save settings, then check manually or hourly via WP-Cron. Only the known site debug log is moved; shared logs and multisite are excluded. Private same-device temporary storage must be available. Zero archives deletes historical content; retained copies still use space. Deactivation disables rotation.', 'taxocommerce-system-check' ) ),
                        array( __( 'Security and storage', 'taxocommerce-system-check' ), __( 'A per-user, per-site manifest expires after 30 minutes. The POST requires manage_options and a nonce; real paths, metadata, age and live references are checked again. Only the reviewed list is deleted. Limits are 30 days, 6000 entries, 150 candidates and four seconds per request. Multisite is read-only.', 'taxocommerce-system-check' ) ),
                ),
            ),
            'coherence' => array(
                'title' => __( 'Coherence: market, language and menu', 'taxocommerce-system-check' ),
                'body' => __( 'Open Coherence and click Run automatic sample. It selects published homepage, pages, posts, product categories and up to two non-external products per discovered market, up to 42 pages and six markets. Review the coverage and result totals; a zero means that type was not sampled. Advanced manual checks remain available.', 'taxocommerce-system-check' ),
                'parts' => array(
                    array( __( 'Run and review', 'taxocommerce-system-check' ), __( 'Pause, resume or stop after the current request. Review each page and its detected menu, language and cross-market links. Download the JSON. Manual mode retains its 20-page limit. Opening the tab does not start the sample.', 'taxocommerce-system-check' ) ),
                    array( __( 'Interpretation', 'taxocommerce-system-check' ), __( 'Correct means the configured rule matched the observed HTML, not that every page or market is correct. Missing rules are not evaluable. Include switcher target pages in the sample to check their own HTML. Repeated observations may flag inconsistency, not prove a cache defect.', 'taxocommerce-system-check' ) ),
                ),
            ),
            'checkout_preflight' => array(
                'title' => __( 'Simulador de compra: diagnóstico inicial', 'taxocommerce-system-check' ),
                'body' => __( 'En System Check > Simulador de compra, introduce el ID de un producto publicado o selecciona uno de los productos recientes. Ejecuta el diagnóstico o indica cantidad y destino ficticio mediante los países y provincias de WooCommerce y pulsa Ensayar cesta local.', 'taxocommerce-system-check' ),
                'parts' => array(
                    array( __( 'Resultados', 'taxocommerce-system-check' ), __( 'Correcto acredita un requisito local; Revisar indica un requisito ausente o ambiguo; No ejecutado indica un paso aún no probado; No aplicable distingue requisitos que no afectan al producto; No configurado identifica una integración explícitamente desactivada. Los dos resultados conservan su propio JSON durante una hora.', 'taxocommerce-system-check' ) ),
                    array( __( 'Importes estimados', 'taxocommerce-system-check' ), __( 'El ensayo utiliza el precio almacenado, stock, impuestos nativos y costes de envío fijos sin condiciones. Los descuentos dinámicos, transportistas externos, tarifas condicionadas y disponibilidad real de pasarelas no se prueban.', 'taxocommerce-system-check' ) ),
                    array( __( 'Sin impacto comercial', 'taxocommerce-system-check' ), __( 'El motor no realiza cobros ni emite eventos de Analytics. Los eventos reales permanecen no ejecutados; la prueba integral requiere un entorno independiente con pasarelas y medición aisladas.', 'taxocommerce-system-check' ) ),
                ),
            ),
            'purpose' => array(
                'title' => '¿Para qué sirve System Check?',
                'body'  => 'System Check ayuda a revisar el estado de WordPress, PHP, el servidor, los módulos instalados y determinadas URL del sitio. Sus resultados aportan información para el diagnóstico, no corrigen automáticamente incidencias.',
                'parts' => array(
                    array( 'Quién puede utilizarlo', 'Es una herramienta para administradores con el permiso manage_options. No aparece en el área pública de la tienda.' ),
                ),
            ),
            'start' => array(
                'title' => 'Acceso y primeros pasos',
                'body'  => 'En el escritorio de WordPress, entra en System Check. Si TaxoCommerce Core está activo, busca System Check dentro de su menú. Elige la pestaña adecuada sin ejecutar chequeos innecesarios.',
                'parts' => array(
                    array( 'Orden recomendado', 'Revisa Sistema para el estado del alojamiento; abre Plugin Validation para la carga de los módulos; utiliza Auto Test para comprobar los servicios del propio System Check. HTTP debe ejecutarse solo cuando quieras examinar direcciones reales.' ),
                ),
            ),
            'system' => array(
                'title' => 'Pestaña Sistema',
                'body'  => 'Presenta diagnósticos de WordPress, PHP, base de datos, seguridad, tareas programadas y rendimiento. Su contenido depende del motor histórico disponible en la instalación.',
                'parts' => array(
                    array( __( 'Disponibilidad y rendimiento', 'taxocommerce-system-check' ), __( 'Consulta el gráfico externo y las incidencias sin iniciar chequeos. Configura el destino público y el secreto HMAC en GitHub; activa SEO_MONITOR_ENABLED únicamente para un sitio autorizado. La segunda instalación puede usar las variables y secretos con prefijo SEO_MONITOR_SECONDARY. No compartas el secreto. Un webhook HTTPS opcional recibe avisos de incidencia y recuperación; las notificaciones de fallo de GitHub deben estar habilitadas. Los huecos de muestreo no demuestran disponibilidad ni una causa raíz.', 'taxocommerce-system-check' ) ),
                    array( 'Diagnóstico PHP independiente', 'Utiliza el enlace «Abrir diagnóstico PHP independiente» para ver versión de PHP, memoria, límites de ejecución, extensiones y otras observaciones sin iniciar un análisis remoto.' ),
                    array( 'Cómo leer los avisos', 'Una advertencia de entorno no implica necesariamente que una función haya fallado. Revisa cada detalle y compáralo con las necesidades de tu tienda.' ),
                ),
            ),
            'availability_limits' => array(
                'title' => __( 'Interpretar la disponibilidad y el rastreo', 'taxocommerce-system-check' ),
                'body'  => __( 'En Sistema, consulta Disponibilidad y rendimiento y elige una ventana de 24 horas, 7 o 30 días. Revisa cobertura, antigüedad, códigos HTTP, tiempos e incidencias observadas. Si no existen muestras suficientes, no interpretes un hueco como disponibilidad o caída demostrada.', 'taxocommerce-system-check' ),
                'parts' => array(
                    array( __( 'Buscadores e IA', 'taxocommerce-system-check' ), __( 'Una sonda HTTP correcta no confirma acceso de Googlebot, Bingbot u OAI-SearchBot. Contrasta robots.txt, respuestas reales y registros disponibles para las URL públicas. No modifiques reglas de rastreo ni lances auditorías masivas solo por una muestra aislada.', 'taxocommerce-system-check' ) ),
                ),
            ),
            'processes' => array(
                'title' => 'Pestaña Procesos',
                'body' => 'Permite consultar tareas de WordPress y WooCommerce gestionadas por Action Scheduler, WP-Cron y los procesos integrados. No requiere acceso al servidor.',
                'parts' => array(
                    array( 'Detener', 'Puedes cancelar tareas pendientes elegibles o solicitar que los trabajos compatibles no ejecuten nuevos lotes. La parada no interrumpe el PHP que ya esté ejecutándose.' ),
                    array( 'Detener todos', 'Actúa solo sobre tareas de aplicación consideradas cancelables y conserva los trabajos internos críticos. Comprueba el estado después: solicitar una parada no equivale a confirmar su finalización.' ),
                ),
            ),
            'plugin' => array(
                'title' => 'Pestaña Plugin Validation',
                'body'  => 'Resume qué módulos están registrados y sus versiones. Los módulos disponibles proceden del registro de TaxoCommerce Core si está instalado.',
                'parts' => array(
                    array( 'Alcance', 'Esta comprobación es básica: confirma carga y ciertos servicios. No sustituye Plugin Check de WordPress.org ni el autotest individual de cada plugin.' ),
                    array( 'Exportar', 'Puedes descargar un JSON del estado de los módulos sin realizar nuevas pruebas de carga.' ),
                ),
            ),
            'http' => array(
                'title' => 'Pestaña HTTP',
                'body'  => 'Audita URL de Páginas, Posts, Imágenes y Productos. Presenta resultados y estadísticas por tipo de contenido, incluidos errores HTTP y tiempos de respuesta.',
                'parts' => array(
                    array( 'Iniciar', 'Selecciona el tipo de contenido y utiliza los controles de la pestaña HTTP. Los trabajos se procesan por lotes pequeños para limitar el consumo de recursos.' ),
                    array( 'Detener y reanudar', 'Utiliza los controles del auditor cuando necesites interrumpir un proceso. El funcionamiento en segundo plano necesita WP-Cron o un cron real operativo.' ),
                    array( 'Interpretar los fallos', 'Un error desde el propio servidor puede deberse a DNS, firewall o límites del alojamiento. Confirma desde fuera del sitio antes de considerar inaccesible una URL.' ),
                ),
            ),
            'autotest' => array(
                'title' => 'Pestaña Autocheck',
                'body'  => 'Pulsa «Ejecutar Autocheck» para validar los servicios de System Check y examinar el último snapshot guardado del servidor sin lanzar otro escaneo. Puedes descargar el JSON del último informe mientras esté vigente.',
                'parts' => array(
                    array( 'Resultados', 'Correcto significa que la comprobación se completó; Fallo señala una dependencia ausente; No ejecutado / N/A indica algo que necesita una prueba independiente. Un test omitido nunca se considera correcto.' ),
                    array( 'Seguridad', 'La ejecución no envía correos, no inicia auditorías HTTP, no programa trabajos y no modifica productos ni opciones. El único dato que se guarda es el JSON del último resultado en un transient de una hora, protegido por usuario, sitio, permisos y nonce.' ),
                ),
            ),
            'reports' => array(
                'title' => 'Informes y exportaciones',
                'body'  => 'Algunas pestañas permiten descargar JSON con datos de las comprobaciones actuales o históricas. El motor original también puede ofrecer PDF y alertas de correo configuradas por el administrador.',
                'parts' => array(
                    array( 'Privacidad', 'No publiques archivos de diagnóstico: pueden mostrar nombres de tablas, rutas, URL y detalles de configuración. Revisa su contenido antes de compartirlo.' ),
                ),
            ),
            'help' => array(
                'title' => 'Problemas habituales',
                'body'  => 'Si una pantalla informa de que el motor original no está disponible, comprueba qué versión de TaxoCommerce SEO está instalada y activa. Si falla HTTP, verifica cron, DNS y las restricciones del proveedor.',
                'parts' => array(
                    array( 'Después de actualizar', 'Comprueba la versión, ejecuta Auto Test y revisa los informes relevantes. Realiza la validación completa en STAGING antes de desplegar en producción.' ),
                ),
            ),
        );
    }

    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Acceso no autorizado.', 'taxocommerce-system-check' ) );
        }
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only manual selection without state changes.
        $requested = isset( $_GET['tcs_manual'] ) && is_scalar( $_GET['tcs_manual'] )
            ? sanitize_key( wp_unslash( $_GET['tcs_manual'] ) ) : 'user';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $technical = 'technical' === $requested;
        $sections = self::sections( $technical );
        $manual_id = $technical ? 'technical' : 'user';

        echo '<section class="wrap tcs-guide">' . '<h2>' . esc_html__( 'Manual de System Check', 'taxocommerce-system-check' ) . '</h2>';
        echo '<p>' . esc_html__( 'Documentación de usuario y técnica de las funciones disponibles en este plugin.', 'taxocommerce-system-check' ) . '</p>';
        echo '<nav aria-label="Tipo de manual"><p>';
        foreach ( array( 'user' => 'Manual de usuario', 'technical' => 'Manual técnico' ) as $id => $label ) {
            $link = taxocommerce_system_check_tab_url( 'manual', array( 'tcs_manual' => $id ) );
            echo '<a class="button' . ( $id === $manual_id ? ' button-primary' : '' ) . '" href="'
                . esc_url( $link ) . '"' . ( $id === $manual_id ? ' aria-current="page"' : '' ) . '>'
                . esc_html( $label ) . '</a> ';
        }
        echo '</p></nav>';
        echo '<h3>' . esc_html__( 'Índice', 'taxocommerce-system-check' ) . '</h3>' . '<ol>';
        foreach ( $sections as $id => $section ) {
            echo '<li><a href="#' . esc_attr( 'tcs-guide-' . $manual_id . '-' . $id ) . '">'
                . esc_html( $section['title'] ) . '</a></li>';
        }
        echo '</ol><hr />';
        foreach ( $sections as $id => $section ) {
            echo '<section id="' . esc_attr( 'tcs-guide-' . $manual_id . '-' . $id ) . '">';
            echo '<h2>' . esc_html( $section['title'] ) . '</h2>';
            echo '<p>' . esc_html( $section['body'] ) . '</p>';
            foreach ( $section['parts'] as $part ) {
                echo '<h3>' . esc_html( $part[0] ) . '</h3><p>' . esc_html( $part[1] ) . '</p>';
            }
            echo '</section>';
        }
        echo '</section>';
    }
}
