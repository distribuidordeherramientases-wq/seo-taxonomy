<?php
/**
 * Read-only user and technical manuals for TaxoCommerce Templates.
 *
 * This screen does not initialize tables, modify options, run checks or load
 * executable template files. All content is escaped or deliberately static.
 *
 * @package TaxoCommerceTemplates
 */

defined( 'ABSPATH' ) || exit;

final class TCT_Manual {
    /** Documentation is a read-only administrator screen. */
    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'No tienes permisos para consultar el manual.', 'taxocommerce-templates' ) );
        }
        ?>
        <div class="wrap tct-manual" id="tct-manual">
            <h2><?php esc_html_e( 'Manual de TaxoCommerce Templates', 'taxocommerce-templates' ); ?></h2>
            <p><?php esc_html_e( 'Documentación de uso y mantenimiento del plugin de enrutamiento y diseño de plantillas WordPress y WooCommerce. Es de solo lectura: abrir esta pestaña no ejecuta chequeos ni altera la web.', 'taxocommerce-templates' ); ?></p>
            <nav aria-label="<?php esc_attr_e( 'Índice de manuales', 'taxocommerce-templates' ); ?>">
                <p>
                    <a href="#tct-manual-usuario"><?php esc_html_e( 'Manual de usuario', 'taxocommerce-templates' ); ?></a>
                    |
                    <a href="#tct-manual-tecnico"><?php esc_html_e( 'Manual técnico', 'taxocommerce-templates' ); ?></a>
                    |
                    <a href="#tct-manual-incidencias"><?php esc_html_e( 'Diagnóstico', 'taxocommerce-templates' ); ?></a>
                </p>
            </nav>

            <section id="tct-manual-usuario" aria-labelledby="tct-manual-usuario-title">
                <h2 id="tct-manual-usuario-title"><?php esc_html_e( 'Manual de usuario', 'taxocommerce-templates' ); ?></h2>
                <p><?php esc_html_e( 'Destinatarios: administradores y responsables de contenidos. Este manual describe las pantallas que existen en el plugin y diferencia guardar una configuración de aplicarla realmente a la web.', 'taxocommerce-templates' ); ?></p>

                <h3><?php esc_html_e( '1. Acceso y navegación', 'taxocommerce-templates' ); ?></h3>
                <p><?php esc_html_e( 'Accede a Templates desde el menú de TaxoCommerce Core si está disponible; en una instalación independiente utiliza el menú Templates de WordPress. Las pestañas principales son Enrutamiento, Diseñador de plantillas, Cabecera, Pie de página, Complementos, Estilos, Autocheck y Manual. Algunas direcciones antiguas abren directamente funciones avanzadas del mismo gestor.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'Solo los usuarios con capacidad de administración manage_options pueden abrir estas pantallas. Editar archivos PHP requiere permisos adicionales y que WordPress permita la edición de código.', 'taxocommerce-templates' ); ?></p>

                <p><?php esc_html_e( 'Templates presenta y enruta los contenidos existentes. La edición y mantenimiento de las descripciones de categorías se realiza fuera de Templates, en el gestor de contenidos correspondiente. Ya no existe la herramienta manual de sincronización de Contenido SEO.', 'taxocommerce-templates' ); ?></p>

                <h3><?php esc_html_e( '2. Aplicación de políticas: interruptor general', 'taxocommerce-templates' ); ?></h3>
                <p><?php esc_html_e( 'En la parte superior de la administración está Aplicación de políticas. Si está desmarcada, puedes preparar diseños, archivos y asociaciones, pero Templates no sustituye las plantillas públicas. La web conserva el comportamiento de WordPress, WooCommerce, el tema y otros plugins.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'Marcar y guardar el interruptor concede autorización expresa para utilizar rutas configuradas; no publica automáticamente los diseños que sigan como borrador. Tras actualizar a la versión con consentimiento obligatorio, las políticas permanecen suspendidas hasta que un administrador las habilite de forma consciente.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'Recomendación: conserva el interruptor desmarcado al instalar, migrar o diagnosticar. Prueba una ruta en STAGING antes de habilitarla en un sitio público.', 'taxocommerce-templates' ); ?></p>

                <h3><?php esc_html_e( '3. Enrutamiento: elegir qué plantilla corresponde a cada solicitud', 'taxocommerce-templates' ); ?></h3>
                <ol>
                    <li><?php esc_html_e( 'Abre Enrutamiento. La vista Mis plantillas muestra asociaciones activas; Por configurar muestra tipos principales pendientes; Todas amplía el inventario, incluidos fragmentos internos de WooCommerce.', 'taxocommerce-templates' ); ?></li>
                    <li><?php esc_html_e( 'Utiliza Familia, Buscar y Filtrar para localizar páginas, entradas, productos, categorías, archivos, rutas WooCommerce o roles SEO.', 'taxocommerce-templates' ); ?></li>
                    <li><?php esc_html_e( 'Revisa la columna Estado y origen. Sin asignar usa WordPress o el tema; configurado con motor desactivado no implica que se esté mostrando en la web.', 'taxocommerce-templates' ); ?></li>
                    <li><?php esc_html_e( 'Selecciona un archivo PHP existente para la petición y pulsa Guardar, o utiliza WordPress / Tema para retirar la asociación. Puedes acceder al Diseñador desde cada ruta.', 'taxocommerce-templates' ); ?></li>
                    <li><?php esc_html_e( 'Verifica la página real en STAGING: un archivo asociado puede no llegar a ejecutarse debido a reglas más prioritarias o a una ruta especializada.', 'taxocommerce-templates' ); ?></li>
                </ol>
                <p><?php esc_html_e( 'El catálogo puede detectar tipos de contenido y taxonomías públicos registrados por otros plugins. Las rutas especiales de VEVOR para mercados internacionales conservan su prioridad: la tabla de enrutamiento no garantiza por sí sola que la plantilla seleccionada sea la que se ve en el navegador.', 'taxocommerce-templates' ); ?></p>

                <h3><?php esc_html_e( '4. Diseñador de plantillas: instancias, países y dispositivos', 'taxocommerce-templates' ); ?></h3>
                <ol>
                    <li><?php esc_html_e( 'Desde Enrutamiento, utiliza Crear otra plantilla o Editar para abrir una instancia concreta. Cada instancia tiene su propio nombre, rol o petición y conjunto de países.', 'taxocommerce-templates' ); ?></li>
                    <li><?php esc_html_e( 'Selecciona los mercados ES, US, DE, NL y FR a los que debe aplicarse, y el país cuyos módulos vas a editar.', 'taxocommerce-templates' ); ?></li>
                    <li><?php esc_html_e( 'Configura por separado Ordenador y Móvil. Puedes añadir, quitar, ordenar y desactivar módulos visuales, y especificar títulos opcionales. Guarda antes de cambiar de país para no perder la composición actual.', 'taxocommerce-templates' ); ?></li>
                    <li><?php esc_html_e( 'Si solo configuras módulos, sin archivo PHP, el resultado es un borrador visual. El compositor aún no sustituye automáticamente el renderizador público.', 'taxocommerce-templates' ); ?></li>
                    <li><?php esc_html_e( 'Para activar una ruta hace falta un archivo PHP existente, países no solapados con otras plantillas activas del mismo rol y el interruptor general habilitado. Comprueba siempre el resultado en STAGING.', 'taxocommerce-templates' ); ?></li>
                </ol>
                <p><?php esc_html_e( 'El inventario de módulos incluye cabecera, menú del mercado, migas de pan, campañas, bloque principal, ventajas, populares, clústeres, hubs, categorías, productos, artículos, contenido y pie. Los módulos visuales guardados no modifican el PHP por sí mismos.', 'taxocommerce-templates' ); ?></p>

                <h3><?php esc_html_e( '4.1 Diseñador y publicación de cabeceras', 'taxocommerce-templates' ); ?></h3>
                <p><?php esc_html_e( 'Abre Editar cabecera, elige el mercado y prepara las variantes de ordenador y móvil. Puedes organizar una o dos filas, ajustar columnas, mover o eliminar bloques, elegir imágenes de Medios, menús y botones con texto, iconos o imágenes. El teléfono y el correo los introduces en sus propios bloques.', 'taxocommerce-templates' ); ?></p>
                <ol>
                    <li><?php esc_html_e( 'Guardar borrador conserva la composición sin cambiar la cabecera publicada. La vista previa muestra el resultado del renderizador público con los datos actuales del sitio.', 'taxocommerce-templates' ); ?></li>
                    <li><?php esc_html_e( 'Publicar cabecera guarda una copia independiente para el mercado seleccionado, con ordenador y móvil. Se aplica en esta instalación mientras Aplicación de políticas esté activada. Publicar en STAGING no publica en otra instalación.', 'taxocommerce-templates' ); ?></li>
                    <li><?php esc_html_e( 'Recuperar cabecera anterior vuelve a la publicación previa. Después de la primera publicación recupera la cabecera original. Desactivar cabecera publicada utiliza de nuevo la cabecera del tema o de la plantilla anterior. Ambas acciones conservan el borrador guardado.', 'taxocommerce-templates' ); ?></li>
                    <li><?php esc_html_e( 'Comprueba la página real en ordenador y móvil, incluidos el menú, el buscador y los enlaces. Si utilizas caché de páginas, vacíala cuando el sitio siga mostrando una publicación anterior.', 'taxocommerce-templates' ); ?></li>
                </ol>
                <p><?php esc_html_e( 'La integración automática cubre las plantillas de Templates, GeneratePress, Storefront y las partes de cabecera de temas de bloques. En otros temas clásicos, inserta [taxocommerce_header] en el área de cabecera mediante una integración explícita del tema. Colocarlo dentro del contenido de una página no sustituye la cabecera del tema.', 'taxocommerce-templates' ); ?></p>
                <h3><?php esc_html_e( '4.2 Exportar la composición para auditoría', 'taxocommerce-templates' ); ?></h3>
                <p><?php esc_html_e( 'Debajo del editor encontrarás el JSON de la composición y el HTML generado. Se actualizan al editar y puedes copiarlos o descargarlos. Mientras se valida el diseño, el JSON local está identificado como pendiente y el HTML anterior se retira para evitar confusiones.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'El JSON incluye ordenador y móvil. Puedes importarlo en el editor correspondiente como borrador y descargar por separado la publicación existente. Los identificadores de imágenes, menús y estilos generales son locales; revísalos antes de publicar.', 'taxocommerce-templates' ); ?></p>

                <h3><?php esc_html_e( '4.3 Diseñador del pie de página', 'taxocommerce-templates' ); ?></h3>
                <p><?php esc_html_e( 'Abre Pie de página. Añade bloques como logo, menú, texto, enlaces, contacto, imágenes, buscador y shortcode externo. Puedes moverlos entre una o dos filas y hasta cuatro columnas, y definir por separado ordenador y móvil. Un bloque de derechos de autor muestra el año y el nombre del sitio automáticamente.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'Guardar borrador no cambia la web. Publicar pie de página activa únicamente este mercado, con el interruptor de políticas de Templates habilitado. Recuperar pie anterior y Desactivar pie publicado permiten volver atrás sin eliminar el borrador ni modificar la cabecera.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'Debajo del editor se pueden copiar o descargar JSON y HTML para auditoría externa. GeneratePress, Storefront y las partes de pie de temas de bloques disponen de integración automática. En otros temas, coloca [taxocommerce_footer] en el área de pie de página del tema; añadirlo en una página no sustituye el pie del tema.', 'taxocommerce-templates' ); ?></p>
                <h3><?php esc_html_e( '4.4 Complementos reutilizables', 'taxocommerce-templates' ); ?></h3>
                <p><?php esc_html_e( 'Abre Complementos y elige preferencias, categorías, clústeres, hubs primarios, hubs secundarios, categorías relacionadas, Amazon o VEVOR. Selecciona mercado y dispositivo, mueve y configura los bloques con el editor compartido de cabecera y pie. En Listado dinámico ajusta título, cantidad, columnas, descripción y origen cuando esté disponible. Puedes listar todos los elementos del mercado, los relacionados con el contexto o los hijos de una página concreta.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'Guarda el borrador, revisa la vista previa y publica el complemento. Utiliza el shortcode mostrado encima del editor en la plantilla o en un bloque de shortcode. La publicación no reemplaza automáticamente ninguna plantilla anterior. Los ejemplos de vista previa se identifican como tales. Amazon y VEVOR reutilizan sus fragmentos comerciales en ES y US; su diseño interno se conserva y no se ejecutan consultas de afiliación durante la vista previa.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'Antes de activar la memoria de preferencias, informa de la finalidad y renueva el consentimiento si corresponde. Marca la autorización administrativa y publica. La primera visita con permiso guarda intereses del navegador sin mostrar recomendaciones. Sin permiso, sin datos o sin resultados, no se muestra el complemento. Puedes desactivarlo sin afectar a Customers ni a la navegación general.', 'taxocommerce-templates' ); ?></p>
                <h3><?php esc_html_e( 'Intercambio JSON', 'taxocommerce-templates' ); ?></h3>
                <p><?php esc_html_e( 'La plantilla completa incluye cabecera y pie compartidos del mercado y el cuerpo de esta plantilla. Importarla sustituye los tres borradores del mercado seleccionado, no sus publicaciones.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'La publicación del cuerpo está disponible inicialmente para la portada estática con el PHP FRONT integrado.', 'taxocommerce-templates' ); ?> <?php esc_html_e( 'Guarda el borrador para conservar los cambios.', 'taxocommerce-templates' ); ?> <?php esc_html_e( 'Publicar cuerpo', 'taxocommerce-templates' ); ?> · <?php esc_html_e( 'Recuperar composición anterior', 'taxocommerce-templates' ); ?> · <?php esc_html_e( 'Desactivar composición publicada', 'taxocommerce-templates' ); ?>.</p>
                <h3><?php esc_html_e( '4.5 Estilos generales y particulares', 'taxocommerce-templates' ); ?></h3>
                <p><?php esc_html_e( 'En Estilos, habilita las propiedades editables de texto y enlaces, botones, imágenes, formularios e integraciones y espaciadores. Define sus valores generales. Desactivar un control no elimina las configuraciones existentes.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'En Cabecera, Pie de página o Complementos, pulsa el engranaje de un bloque. Cada propiedad puede conservar el aspecto original, usar un valor particular o heredar el valor general. Aceptar guarda el borrador del mercado y dispositivo; Cancelar descarta los cambios del diálogo. Publica el borrador para aplicar cambios particulares.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'Atención: cambiar un valor general puede modificar los bloques ya publicados que lo heredan. Comprueba el resultado en ordenador y móvil. Las etiquetas H1, H2 y H3 son semánticas y solo se configuran individualmente en los bloques de texto compatibles. Los shortcodes y listados permiten personalizar su contenedor; su contenido interno mantiene su propia presentación.', 'taxocommerce-templates' ); ?></p>

                <h3><?php esc_html_e( '5. Biblioteca y editor de archivos PHP', 'taxocommerce-templates' ); ?></h3>
                <p><?php esc_html_e( 'En Diseñador de plantillas abre Biblioteca y archivos PHP para consultar archivos integrados y personalizados, descargar copias, duplicar, crear o editar una plantilla clásica. Los archivos que vienen con el plugin son de solo lectura: las modificaciones se guardan como copias nuevas.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'Los archivos propios se almacenan en wp-content/taxocommerce-templates-library, separado de la carpeta del plugin, para que una actualización no los sustituya. El editor acepta únicamente nombres PHP válidos y contenido PHP comprobado sintácticamente; el tamaño máximo es 1 MiB. Al reemplazar archivos propios se exige confirmación y se crea una copia de seguridad.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'Importante: validar la sintaxis no garantiza que una plantilla funcione. No subas PHP de terceros no fiables. Si la configuración de seguridad de WordPress prohíbe editar código, el editor puede mostrar el contenido sin permitir guardarlo.', 'taxocommerce-templates' ); ?></p>

                <h3><?php esc_html_e( '6. Roles editoriales y asociaciones existentes', 'taxocommerce-templates' ); ?></h3>
                <p><?php esc_html_e( 'El gestor conserva relaciones de páginas con roles SEO como clúster, hub primario, hub secundario y landing. En las opciones avanzadas de roles, o en el cuadro lateral de edición de páginas, es posible consultar o asignar el rol correspondiente. Las variantes para móvil y ordenador no son roles independientes.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'Antes de reasignar una página, comprueba si tiene relaciones activas en la jerarquía. El plugin puede impedir cambios que afecten a asociaciones existentes. No elimines ni recrees relaciones a ciegas.', 'taxocommerce-templates' ); ?></p>

                <h3><?php esc_html_e( '6.1 Enlazado contextual y descubrimiento', 'taxocommerce-templates' ); ?></h3>
                <p><?php esc_html_e( 'Las plantillas integradas para clúster, hub primario, hub secundario, categoría y producto muestran enlaces adicionales a contenidos relacionados de la jerarquía existente. No es necesario crear nuevos niveles, duplicar contenidos ni cambiar URLs. Se mantienen las migas de pan.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'En una página pública del mercado español, comprueba los enlaces a especializaciones, familias hermanas y categorías relacionadas. Los módulos pueden omitirse si faltan relaciones válidas. Las versiones móvil y escritorio comparten la misma selección.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'Antes de publicar una modificación, comprueba destinos, pertinencia, duplicados, mercado y tiempo de respuesta en una muestra. Estos enlaces ayudan al descubrimiento web; no certifican que un buscador o asistente recomiende el sitio.', 'taxocommerce-templates' ); ?></p>

                <h3><?php esc_html_e( '7. Auditoría de asociaciones y migración', 'taxocommerce-templates' ); ?></h3>
                <p><?php esc_html_e( 'La auditoría avanzada permite revisar asociaciones antiguas y nuevas, archivos no encontrados, variantes ausentes, roles sin registro y plantillas de correo WooCommerce. Puede exportar un CSV de asociaciones. El informe se refiere a la instalación que estás consultando y no demuestra que STAGING y producción tengan el mismo contenido.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'No utilices una operación de restauración de roles sin revisar el informe y disponer de copia de seguridad. La consulta de auditoría es distinta de las acciones correctivas que puedan aparecer en esa pantalla.', 'taxocommerce-templates' ); ?></p>

                <h3><?php esc_html_e( '8. Autocheck y JSON', 'taxocommerce-templates' ); ?></h3>
                <p><?php esc_html_e( 'Abre Autocheck y pulsa Ejecutar Autocheck cuando quieras revisar componentes, rutas, tablas, políticas y disponibilidad de servicios. El diagnóstico es manual y de solo lectura; no genera diseños, no cambia asociaciones y no activa plantillas. Descarga el JSON para conservar el resultado y los detalles de cada comprobación.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'Un resultado correcto de disponibilidad no sustituye la prueba funcional de la página pública ni demuestra que un flujo de compra, un correo o un diseño móvil se haya ejecutado correctamente.', 'taxocommerce-templates' ); ?></p>

                <h3><?php esc_html_e( '9. Procedimiento recomendado antes de publicar', 'taxocommerce-templates' ); ?></h3>
                <ol>
                    <li><?php esc_html_e( 'Guarda una copia de seguridad de los archivos personalizados, las tablas y las opciones del sitio.', 'taxocommerce-templates' ); ?></li>
                    <li><?php esc_html_e( 'Mantén las políticas desactivadas mientras revisas rutas, países, plantilla PHP y dependencias.', 'taxocommerce-templates' ); ?></li>
                    <li><?php esc_html_e( 'Ejecuta Autocheck y revisa la auditoría de asociaciones si procede.', 'taxocommerce-templates' ); ?></li>
                    <li><?php esc_html_e( 'Prueba en STAGING la URL afectada en ordenador y móvil, con el idioma y mercado esperados, incluidos errores 404, menús y enlaces.', 'taxocommerce-templates' ); ?></li>
                    <li><?php esc_html_e( 'Activa de forma explícita solo rutas probadas y comprueba que WordPress recupera su plantilla original si vuelves a suspender las políticas.', 'taxocommerce-templates' ); ?></li>
                </ol>
            </section>

            <section id="tct-manual-tecnico" aria-labelledby="tct-manual-tecnico-title">
                <h2 id="tct-manual-tecnico-title"><?php esc_html_e( 'Manual técnico', 'taxocommerce-templates' ); ?></h2>
                <h3><?php esc_html_e( 'Publicación y auditoría de cabeceras', 'taxocommerce-templates' ); ?></h3>
                <p><?php esc_html_e( 'TCT_Header_Editor conserva los borradores en tct_header_drafts_v1. TCT_Header_Publication guarda current, previous y revision en una opción no autoload por mercado, con prefijo tct_header_publication_v1_. Publicar, restaurar y desactivar requieren manage_options, nonce y revisión vigente; la escritura condicional evita perder versiones ante solicitudes simultáneas.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'TCT_Header_Renderer genera el mismo HTML escapado para web, vista previa y auditoría. Los dos dispositivos están presentes y CSS decide cuál mostrar sin variar la respuesta por agente de usuario. TCT_Header_Frontend integra los hooks de GeneratePress y Storefront, render_block_core/template-part y el shortcode taxocommerce_header. Storefront conserva su masthead, contenedores, enlaces de salto y callbacks de terceros; la composición se inserta como div sin anidar cabeceras. Las políticas suspendidas y los contextos admin, REST, AJAX, cron, feed y correo conservan el comportamiento anterior.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'El AJAX tct_header_audit es privado y de solo lectura: valida un máximo de 512 KiB, normaliza ambos dispositivos y devuelve JSON, HTML y el documento del iframe sandbox. La interfaz invalida respuestas obsoletas. Los filtros taxocommerce_templates_header_market y taxocommerce_templates_header_home_url permiten integrar mercados de otro proveedor; taxocommerce_templates_header_publication_changed permite invalidar cachés sin dependencias obligatorias.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'Destinatarios: desarrolladores y responsables de mantenimiento. Referencia comprobada frente a los archivos del plugin, no frente al monolito histórico. Los cambios de arquitectura deben actualizar también esta documentación y sus pruebas.', 'taxocommerce-templates' ); ?></p>

                <h3><?php esc_html_e( 'Publicación y auditoría del pie de página', 'taxocommerce-templates' ); ?></h3>
                <p><?php esc_html_e( 'El editor de bloques y su normalizador son compartidos, pero el pie utiliza tct_footer_drafts_v1. La publicación y el historial se almacenan independientemente en tct_footer_publication_v1_ por mercado. Ambos dispositivos se publican en una revisión atómica con nonce y permiso manage_options. La cabecera conserva todas sus opciones y su ciclo de publicación.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'TCT_Footer_Frontend integra get_footer, GeneratePress, Storefront, partes core/template-part de área footer y taxocommerce_footer. Los callbacks ajenos al contenido de pie se conservan; sin publicación o con políticas suspendidas se recupera el pie original. Los temas no reconocidos requieren integración explícita con el shortcode. El diseño no depende de TaxoCommerce Core ni de un tema concreto.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'Las pruebas del pie comparten la suite de publicación y de renderizado de cabecera y comprueban independencia de opciones, mercados, dispositivos, HTML/JSON, permisos, no duplicación de callbacks y regresiones. El endpoint de auditoría tct_footer_audit es privado, con nonce específico, y no guarda el borrador.', 'taxocommerce-templates' ); ?></p>
                <h3><?php esc_html_e( 'Complementos: persistencia, relaciones y privacidad', 'taxocommerce-templates' ); ?></h3>
                <p><?php esc_html_e( 'TCT_Complements utiliza TCT_Header_Editor y TCT_Header_Publication con partes permitidas complement_* y opciones independientes tct_complement_*_drafts_v1 y tct_complement_*_publication_v1_{market}. Los listados consultan relaciones de seo_relations, taxonomías nativas y contenidos publicados del mercado; los resultados vacíos se ocultan. Los shortcodes tienen protección contra recursión y las publicaciones mantienen su revisión atómica. No hay migración automática de Cabecera, Pie, Front o cuerpos jerárquicos.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'La memoria local tct-interests-v1-{market} guarda hasta doce identificadores de categoría y contadores acotados, con caducidad lógica de treinta días. El endpoint de lectura tct_complement_preferences comprueba consentimiento vigente mediante Insights o un filtro opcional que deniega por defecto. No escribe perfiles, identificadores, URLs visitadas, IP ni estadísticas de visitante en SQL. Las recomendaciones se consultan de forma asíncrona después de autorizar y se ocultan ante ausencia o retirada de permiso. No hay cron ni workers. El consentimiento debe cubrir expresamente la personalización.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'Amazon usa enlaces afiliados relacionados sin nuevas consultas de Creators API desde Complementos; VEVOR conserva la selección contextual y añade filtro de país en el complemento. Los fragmentos anteriores conservan sus parámetros por defecto. Ejecuta las regresiones de Cabecera/Pie y Complementos antes de desplegar; verifica la integración real con consentimiento, caché y variantes de mercado en STAGING.', 'taxocommerce-templates' ); ?></p>
                <h3><?php esc_html_e( 'Estilos: esquema, almacenamiento y resolución', 'taxocommerce-templates' ); ?></h3>
                <p><?php esc_html_e( 'TCT_Style_Model conserva el esquema v3 en la carpeta de subidas, taxocommerce-templates/styles/style-model.json. Lee y normaliza una vez por petición, migra los modelos v1 y v2, y usa los valores predeterminados si falta el archivo. La escritura usa WP_Filesystem, un directorio protegido y un archivo temporal; requiere manage_options y nonce.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'Cada bloque mantiene su identificador y un objeto style en el JSON del borrador y de la publicación. Los valores particulares prevalecen; inherit enumera las propiedades que consultan los valores generales vigentes al renderizar. Sin configuración se conserva el estilo original. El esquema limita tipos, rangos, colores y etiquetas; solo se generan variables CSS permitidas. No se admite CSS arbitrario.', 'taxocommerce-templates' ); ?></p>
                <p><code>TCT_Template_Exchange</code> · <code>tct_template_exchange</code> · <code>schema_version: 1</code> · <code>configuration.header/body/footer.desktop/mobile</code> · <code>TCT_Body_Publication</code> · <code>tct_body_publication_v1_</code> · <code>taxocommerce_templates_body_publication_changed</code></p>
                <p><?php esc_html_e( 'La importación valida ambos dispositivos y los bloques permitidos. El JSON completo guarda los borradores mediante comparación de revisiones; no cambia rutas ni publicaciones.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'El AJAX tct_style_draft_save verifica permisos, nonce y revisión del borrador antes de guardar. No publica. El cambio del modelo general se persiste mediante tct_style_model_save y puede afectar a las publicaciones que heredan valores. Incluye el archivo JSON de estilos y las opciones de borradores y publicaciones en las copias de seguridad.', 'taxocommerce-templates' ); ?></p>
                <h3><?php esc_html_e( '10. Componentes y estructura', 'taxocommerce-templates' ); ?></h3>
                <table class="widefat striped">
                    <thead><tr>
                        <th scope="col"><?php esc_html_e( 'Archivo o clase', 'taxocommerce-templates' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'Responsabilidad', 'taxocommerce-templates' ); ?></th>
                    </tr></thead>
                    <tbody>
                        <tr><td><code>taxocommerce-templates.php</code></td><td><?php esc_html_e( 'Bootstrap, activación, permisos, configuración de políticas, pestañas y registro de hooks.', 'taxocommerce-templates' ); ?></td></tr>
                        <tr><td><code>TCT_Router</code></td><td><?php esc_html_e( 'Catálogo de roles, tablas de plantillas, resolución clásica, nombres y variantes de archivos.', 'taxocommerce-templates' ); ?></td></tr>
                        <tr><td><code>TCT_Request_Registry</code></td><td><?php esc_html_e( 'Definiciones WordPress y WooCommerce, candidatas de petición y resolución de archivos públicos y fragmentos.', 'taxocommerce-templates' ); ?></td></tr>
                        <tr><td><code>TCT_Routing_Admin</code> / <code>TCT_Request_Admin</code></td><td><?php esc_html_e( 'Inventario, filtros y formularios de asignación de solicitudes.', 'taxocommerce-templates' ); ?></td></tr>
                        <tr><td><code>TCT_Unified_Manager</code> / <code>TCT_Designs</code></td><td><?php esc_html_e( 'Diseñador, instancias de plantilla, países, archivo PHP y configuración independiente por dispositivo.', 'taxocommerce-templates' ); ?></td></tr>
                        <tr><td><code>TCT_Front_Composer</code></td><td><?php esc_html_e( 'Catálogo de catorce módulos visuales, borradores FRONT y validación de composición.', 'taxocommerce-templates' ); ?></td></tr>
                        <tr><td><code>TCT_Template_Editor</code></td><td><?php esc_html_e( 'Biblioteca persistente, lectura, carga, comprobación sintáctica, edición y copias de seguridad PHP.', 'taxocommerce-templates' ); ?></td></tr>
                        <tr><td><code>TCT_Association_Audit</code></td><td><?php esc_html_e( 'Diagnóstico de relaciones, faltantes, correo y exportación CSV.', 'taxocommerce-templates' ); ?></td></tr>
                        <tr><td><code>TCT_Pilot_Router</code> / <code>TCT_Legacy_Email_Compat</code></td><td><?php esc_html_e( 'Prioridad del piloto internacional y compatibilidad de plantillas de correo preexistentes.', 'taxocommerce-templates' ); ?></td></tr>
                        <tr><td><code>TCT_Style_Model</code></td><td><?php esc_html_e( 'Catálogo compartido de estilos, herencia, validación y persistencia JSON.', 'taxocommerce-templates' ); ?></td></tr>
                        <tr><td><code>TCT_Complements</code></td><td><?php esc_html_e( 'Complementos reutilizables, colecciones relacionadas y preferencias autorizadas.', 'taxocommerce-templates' ); ?></td></tr>
                        <tr><td><code>TCT_Autocheck</code> / <code>TCT_Manual</code></td><td><?php esc_html_e( 'Diagnóstico voluntario y documentación de solo lectura.', 'taxocommerce-templates' ); ?></td></tr>
                    </tbody>
                </table>

                <h3><?php esc_html_e( '11. Ciclo de arranque y persistencia', 'taxocommerce-templates' ); ?></h3>
                <p><?php esc_html_e( 'El archivo principal registra activación y arranque en plugins_loaded (prioridad 30). La activación utiliza dbDelta para crear o ajustar las tablas con prefijo WordPress seo_nodes y seo_templates, conservando los datos compatibles. No hagas borrados destructivos durante actualizaciones.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'seo_nodes relaciona object_type y object_id con seo_role y status. seo_templates conserva template_key, template_name, template_file, is_active, template_type, assignment_mode, is_assignable, device_variants_enabled y otros metadatos. Una ruta y el archivo que contiene su código son entidades distintas.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'Las opciones principales son taxocommerce_templates_render_enabled (interruptor), taxocommerce_templates_review_consent_v1 (consentimiento tras actualización), taxocommerce_templates_custom_roles (roles personalizados), tct_template_designs_v1 (instancias y composiciones por mercado/dispositivo) y tct_front_composer_drafts_v1 (borradores FRONT). Son propias de cada instalación.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'La biblioteca personalizada persiste en wp-content/taxocommerce-templates-library; los archivos incluidos en el ZIP permanecen bajo templates y son de solo lectura. Los borradores visuales no generan por sí mismos archivos PHP ejecutables.', 'taxocommerce-templates' ); ?></p>

                <p><?php esc_html_e( 'Desde 0.4.58 se elimina la clase de reconciliación de descripciones de categorías y su acción de escritura administrativa. No se ejecutan migraciones ni se eliminan registros. Las plantillas conservan el lector de descripciones de seo_nodes y el fallback de WooCommerce; no se altera su orden ni las relaciones SEO.', 'taxocommerce-templates' ); ?></p>

                <h3><?php esc_html_e( '12. Hooks y prioridad de resolución', 'taxocommerce-templates' ); ?></h3>
                <p><?php esc_html_e( 'Mientras las políticas estén suspendidas no se registran los filtros públicos de sustitución de plantillas. Con ambos controles de autorización activados, se registran template_include (prioridad PHP_INT_MAX), comments_template (40), wc_get_template (40), wc_get_template_part (40) y woocommerce_email_classes (999). Estas integraciones no deben instalarse desde la pantalla Manual.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'La resolución respeta primero las rutas piloto especializadas y después puede seleccionar un diseño por petición y mercado. Una instancia activa debe tener un PHP existente y no solaparse con otra instancia activa del mismo rol para los mismos países. Sin coincidencia válida, se devuelve el archivo original de WordPress, WooCommerce o tema.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'El catálogo se puede ampliar mediante los filtros tct_request_definitions y tct_request_candidates. Declarar una nueva definición no garantiza que un endpoint AJAX, JSON o una acción comercial pueda resolverse por template_include: se necesita un punto de integración adecuado.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'WooCommerce distingue documentos de página completa y fragmentos PHP cargados mediante wc_get_template o wc_get_template_part. No confundas ambos contratos ni hagas sustituciones genéricas sobre solicitudes AJAX o respuestas JSON.', 'taxocommerce-templates' ); ?></p>

                <h3><?php esc_html_e( '13. Administración y controles de seguridad', 'taxocommerce-templates' ); ?></h3>
                <p><?php esc_html_e( 'La pantalla principal requiere manage_options. Los formularios que escriben utilizan admin-post y nonces, por ejemplo tct_save_route_mapping, tct_design_create, tct_design_save, tct_save_code, tct_upload_template, tct_settings, tct_assign_page y tct_unassign_page. Los datos de URL son filtros de lectura y no deben convertirse en cambios de estado.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'La edición PHP requiere además edit_plugins, que DISALLOW_FILE_EDIT no esté activo y que wp_is_file_mod_allowed permita code_edit; subir archivos exige también update_plugins. El código se valida con token_get_all y TOKEN_PARSE, con límite de 1 MiB, nombre saneado, confirmación de reemplazo y copia de seguridad. La carpeta se prepara con protecciones de acceso y un index.php vacío.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'La validación sintáctica no es una revisión de seguridad. Las plantillas PHP ejecutan código confiable del administrador y esta capacidad puede impedir la admisión del plugin en WordPress.org. No distribuyas una edición pública sin resolver la separación o retirada de esta funcionalidad.', 'taxocommerce-templates' ); ?></p>

                <h3><?php esc_html_e( '14. Administración avanzada y migración', 'taxocommerce-templates' ); ?></h3>
                <p><?php esc_html_e( 'Los enlaces antiguos ?tab=requests, ?tab=roles, ?tab=audit, ?tab=editor y ?tab=composer se mantienen por compatibilidad. Enrutamiento y Diseñador son las vistas de trabajo; la auditoría avanzada compara registros y archivos de cada instalación, incluidos correos y variantes. No se deben reutilizar rutas absolutas ni tablas de otra tienda.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'Al migrar desde un sistema anterior, conserva el contenido de seo_nodes y seo_templates, comprueba la existencia de cada archivo y detecta colisiones de país y rol. Prueba el fallback antes de habilitar políticas. No asumas que los resultados de un entorno equivalen a los de otro.', 'taxocommerce-templates' ); ?></p>

                <h3><?php esc_html_e( '14.1 Contrato de navegación contextual', 'taxocommerce-templates' ); ?></h3>
                <p><?php esc_html_e( 'TCT_Discovery_Links (templates/template-discovery-links.php) comparte los bloques HTML entre diez plantillas integradas. Utiliza seo_relations y categorías WooCommerce, con un máximo de doce orígenes, veinticuatro candidatos por consulta y seis enlaces por bloque.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'Excluye destinos no publicados o protegidos, duplicados y destinos de otros mercados cuando corresponde. Los productos omiten categorías asignadas y sus ancestros al buscar hermanas. Si no existen relaciones válidas, no se añade el bloque. La caché se limita a la petición y no se escriben relaciones, opciones ni nuevos contenidos.', 'taxocommerce-templates' ); ?></p>
                <p><?php esc_html_e( 'Conserva canonicals, migas de pan y JSON-LD existentes. No añade una dependencia obligatoria de Core ni modifica los pilotos internacionales. El smoke tests/standalone-bootstrap-smoke.php comprueba límites, exclusiones y la integración móvil/escritorio; CI y Plugin Check no sustituyen la prueba visual y de latencia real.', 'taxocommerce-templates' ); ?></p>

                <h3><?php esc_html_e( '15. Pruebas y procedimiento de mantenimiento', 'taxocommerce-templates' ); ?></h3>
                <ol>
                    <li><?php esc_html_e( 'Comprueba la sintaxis PHP de los archivos modificados y ejecuta taxocommerce-templates/tests/smoke.php en un entorno de pruebas.', 'taxocommerce-templates' ); ?></li>
                    <li><?php esc_html_e( 'Verifica en WordPress la apertura de las cuatro pestañas y la lectura de los manuales, sin producir escrituras ni ejecutar el Autocheck automáticamente.', 'taxocommerce-templates' ); ?></li>
                    <li><?php esc_html_e( 'Ejecuta manualmente Autocheck, descarga su JSON e inspecciona fallos y pruebas omitidas; no equipares un PASS de disponibilidad a UAT.', 'taxocommerce-templates' ); ?></li>
                    <li><?php esc_html_e( 'En STAGING comprueba guardado/recuperación de rutas, aislamiento de países y dispositivos, edición permitida y denegada, prioridad de piloto, WooCommerce y fallback con políticas desactivadas.', 'taxocommerce-templates' ); ?></li>
                    <li><?php esc_html_e( 'Mantén separados los datos y archivos propios de cada WordPress. Revisa la verificación del despliegue antes de declarar que la actualización llegó a ambos sitios.', 'taxocommerce-templates' ); ?></li>
                </ol>
                <p><?php esc_html_e( 'El manual forma parte del plugin pero no instala datos, no hace llamadas externas, no crea trabajos programados y no altera opciones de activación. Cualquier modificación de la lógica de enrutamiento requiere pruebas independientes.', 'taxocommerce-templates' ); ?></p>
            </section>

            <section id="tct-manual-incidencias" aria-labelledby="tct-manual-incidencias-title">
                <h2 id="tct-manual-incidencias-title"><?php esc_html_e( 'Diagnóstico y resolución de incidencias', 'taxocommerce-templates' ); ?></h2>
                <table class="widefat striped">
                    <thead><tr>
                        <th scope="col"><?php esc_html_e( 'Síntoma', 'taxocommerce-templates' ); ?></th>
                        <th scope="col"><?php esc_html_e( 'Comprobación recomendada', 'taxocommerce-templates' ); ?></th>
                    </tr></thead>
                    <tbody>
                        <tr><td><?php esc_html_e( 'La plantilla guardada no aparece en la web.', 'taxocommerce-templates' ); ?></td><td><?php esc_html_e( 'Comprueba el interruptor y consentimiento, el estado activo de la ruta, el archivo PHP, el país y la prioridad de otras reglas. Si solo existe un diseño visual, sigue siendo un borrador.', 'taxocommerce-templates' ); ?></td></tr>
                        <tr><td><?php esc_html_e( 'No puedo editar o subir archivos PHP.', 'taxocommerce-templates' ); ?></td><td><?php esc_html_e( 'Verifica permisos de usuario, DISALLOW_FILE_EDIT, permisos de modificación de WordPress, tamaño de 1 MiB, nombre válido y permisos de escritura de la biblioteca.', 'taxocommerce-templates' ); ?></td></tr>
                        <tr><td><?php esc_html_e( 'La asociación señala un archivo inexistente.', 'taxocommerce-templates' ); ?></td><td><?php esc_html_e( 'Revisa la biblioteca y el informe de auditoría. Reasigna un archivo disponible o vuelve al respaldo WordPress/Tema; no actives una ruta rota.', 'taxocommerce-templates' ); ?></td></tr>
                        <tr><td><?php esc_html_e( 'Dos diseños compiten por el mismo país.', 'taxocommerce-templates' ); ?></td><td><?php esc_html_e( 'Comprueba instancias activas del mismo rol y retira el solapamiento. El motor evita elegir una coincidencia ambigua.', 'taxocommerce-templates' ); ?></td></tr>
                        <tr><td><?php esc_html_e( 'El menú internacional o la vista móvil no coincide.', 'taxocommerce-templates' ); ?></td><td><?php esc_html_e( 'Verifica el mercado de la petición, la plantilla PHP que realmente se ejecuta y las variantes por dispositivo. Un borrador del compositor no modifica el archivo público.', 'taxocommerce-templates' ); ?></td></tr>
                        <tr><td><?php esc_html_e( 'Autocheck informa de servicios omitidos.', 'taxocommerce-templates' ); ?></td><td><?php esc_html_e( 'No conviertas omitidos en correctos. Realiza la comprobación funcional manual que corresponda en STAGING y conserva su evidencia.', 'taxocommerce-templates' ); ?></td></tr>
                    </tbody>
                </table>
            </section>
        </div>
        <?php
    }
}

