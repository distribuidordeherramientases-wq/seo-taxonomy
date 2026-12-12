# TaxoCommerce System Check

## Traducciones del simulador de compra (0.2.54)

36 cadenas adicionales del simulador de compra en castellano, inglés, francés, alemán y neerlandés. Se conservan las limitaciones explícitas del ensayo local y no se modifica el cálculo ni el checkout real.

## Traducciones administrativas (0.2.53)

53 nuevas cadenas del chequeo de código en cinco idiomas (castellano, inglés, francés, alemán y neerlandés). Los catálogos locales se cargan según el idioma de la petición de WordPress, incluido el perfil del administrador. Sin cambios de diagnóstico ni configuración.

## Coherencia automática (0.2.52)

Pulsa **Ejecutar muestra automática**. Se descubren mercados mediante menús y asignaciones públicas de Core cuando está activo; sin él se utiliza el idioma del sitio y el menú nativo identificable. La muestra acotada incluye portada, páginas, entradas, categorías y hasta dos productos no externos por mercado (máximo 42 páginas, seis mercados y una repetición). La cobertura muestra los tipos sin muestra. Se comparan identificadores de elementos del menú nativo, sus enlaces y títulos con el HTML anónimo; se señalan menús extranjeros y destinos con mercado distinto cuando existe asignación explícita. No se certifica una traducción semántica, un menú no identificable ni el aislamiento de caché. Se conserva el modo manual avanzado, el límite de peticiones y el informe JSON.

## Coherencia (0.2.51)

La pestaña Coherencia comprueba una muestra de HTML público anónimo frente a reglas explícitas de cada mercado. Configura idioma declarado, selector de menú, rutas exigidas o prohibidas, texto del menú y marcador de mercado, y destinos del selector. No deduce el mercado a partir del idioma. La ejecución es manual, hasta 20 páginas y cinco mercados, con peticiones seguras al propio sitio, sin redirecciones, límite de 1 MiB, seis segundos, exclusión de peticiones simultáneas y pausa ante errores del alojamiento. La repetición de la primera página tras otros mercados compara firmas de navegación: no acredita aislamiento de caché, renderizado visual ni JavaScript. Se guardan reglas por sitio y resultados temporales por administrador; exportación JSON protegida. Incluye los destinos del selector en la muestra para comprobar su HTML. No corrige contenidos ni requiere otros plugins.

## Procesos (0.2.38)

La pestaña Procesos incorpora un cuadro diagnóstico **de solo lectura** que muestra el evento WP-Cron más atrasado, el hook más antiguo pendiente de Action Scheduler, el último intento fallido y cuántos intentos se completaron/fallaron en la última hora. Diferencia una cola con actividad de errores recientes y evita afirmar que el ejecutor está detenido cuando los datos no lo demuestran. No mide tiempo efectivo de callback PHP. Los procesos HTTP locales muestran el tamaño real máximo de lote (1 a 8 URL), el progreso guardado y la posición aproximada de la siguiente URL pendiente, incluso si una ejecución se ha pausado. No se expone una URL sensible ni se deduce que la reanudación ocurrirá automáticamente. Ningún cambio en permisos, botones, algoritmos de cancelación o solapes con Sistema.

### Inventario y controles existentes

La pestaña **Procesos** muestra el inventario acotado de Action Scheduler y WP-Cron y el estado lógico de workers compatibles, sin permisos shell y sin depender de Core. Las acciones requieren `manage_options`, nonce y revisión del estado. Solo se ofrece cancelación de tareas de aplicación consideradas no críticas. Para detener trabajos largos, la detención es cooperativa: se impiden nuevos lotes pero **no** se mata una petición PHP ya ejecutándose. El botón global no borra pagos, tareas internas de WooCommerce ni trabajos del sistema operativo.

Desde la versión 0.2.67, **Ejecuciones PHP observadas** muestra, con un marcador ligero por solicitud, trabajos TaxoCommerce de AJAX/admin-post, Action Scheduler y WP-Cron que han entrado en su callback y no han registrado su final. Esto no es una lista de PIDs del alojamiento ni un medidor de CPU; un marcador sin cierre tras una interrupción puede ser obsoleto. Los registros no incluyen argumentos, URLs, respuestas ni credenciales. Se consultan de forma acotada al abrir Procesos.

**Trabajos y escaneos registrados** sigue siendo una vista distinta de estados lógicos: incorpora sincronizaciones Suppliers, trabajos de Images y la auditoría de código sin uso, además de los adaptadores anteriores. `running` guardado por el plugin no prueba que exista un PHP ejecutándose. Para Suppliers e Images se usa el contrato nativo de parada del módulo, con comprobación de identidad del trabajo. Los escaneos de código sin uso se pausan mediante su siguiente checkpoint. Los trabajos sin API de cancelación segura aparecen en modo solo lectura; cancelar una acción pendiente no garantiza detener el proceso propietario.

La parada de emergencia en un alojamiento sin SSH **no mata solicitudes PHP arbitrarias**: impide la continuación cuando el módulo respeta su estado de parada. Los plugins deben proporcionar adaptadores nativos para una cancelación más fuerte y segura; no se modifican pagos ni tareas críticas de WordPress/WooCommerce.

La lista de tareas está acotada para evitar costes excesivos. Los filtros `taxocommerce_system_check_process_workers`, `taxocommerce_system_check_stop_worker` y `taxocommerce_system_check_can_cancel_action` permiten integrar trabajos de terceros sin dependencia comercial ni técnica obligatoria.


Plugin WordPress independiente en `taxocommerce-system-check/`.

## Alcance inicial

Se copian los dos chequeos del monolito TaxoCommerce SEO sin redisenar sus
algoritmos: Server Status y Plugin Validation. Se incluyen sus modulos
auxiliares, historial y el motor de informes PDF/JSON y correos.

`seo-health-scan.php` se reutiliza como fuente de inventarios y tablas de
resultados. El nuevo ejecutor PHP local procesa lotes de hasta cinco URL mediante
Action Scheduler (cuando existe) o WP-Cron. No se requieren tokens GitHub.
El disparador de trabajos exige un WP-Cron o cron real operativo para progresar
sin visitantes. La recuperacion programada revisa ejecuciones interrumpidas.

## Autocheck independiente (0.2.17)

La pestaña **Autocheck** ejecuta verificaciones locales de solo lectura: datos y
estados del diagnóstico PHP, coherencia de los módulos registrados, rutas de
administración, hooks y programación del auditor HTTP y capacidad real de
serialización JSON. Cada prueba incluye un resultado `pass`, `fail` o `skip`,
explicación, evidencias estructuradas y un resumen de cobertura que **no** suma
las omitidas como superadas.

El histórico del servidor se consulta sin iniciar un nuevo diagnóstico:
si no existe o tiene más de 24 horas se marca `skip`; si contiene datos
estructuralmente inválidos, `fail`. Los avisos técnicos del entorno pueden
existir dentro de un informe válido sin significar que el motor del plugin
haya dejado de funcionar. Las pruebas de HTTP externo, correos, tareas,
cobros o escrituras se dejan para pruebas explícitas independientes.

El JSON se conserva temporalmente por usuario y sitio (una hora) para
descargarlo sin repetir las pruebas. La descarga exige `manage_options`
y nonce de WordPress. El Autocheck **no equivale** al Plugin Check oficial.

**Aviso de alcance:** informes históricos provenientes del monolito pueden
comprobar archivos, clases y plantillas no instaladas en un WooCommerce
modular. Esos resultados no se deben presentar como fallos del Autocheck
independiente; la auditoría heredada profunda permanece separada.

## Compatibilidad con el plugin original

Las implementaciones existentes tienen funciones globales `seo_*`.
Mientras TaxoCommerce SEO siga activo, System Check reutiliza el motor ya
cargado y solo aporta su menu independiente, evitando errores fatales de
redeclaracion. Sin TaxoCommerce SEO, se carga la copia contenida en este
plugin. TaxoCommerce Core no es necesario.

La independencia de instalacion **no implica aun independencia funcional
total**: Plugin Validation contiene chequeos especificos de la plataforma
SEO. En un WordPress generico pueden dar avisos o figurar como no evaluables.
Se corregira al desarrollar la inspeccion por plugin seleccionado.

## Correo y privacidad

En modo independiente el destinatario es por defecto el correo del
administrador de WordPress; no se transporta la direccion privada del
desarrollador. El consentimiento y las opciones del nuevo sistema de correo
utilizan claves propias, independientes de las del monolito. La programacion
requiere activacion expresa.

No se implementan en esta entrega pagos, tarifas ni suscripciones.

## Validacion e instalacion

El workflow `.github/workflows/taxocommerce-system-check.yml` ejecuta lint
PHP 7.4, genera un ZIP independiente como artefacto de Actions y despliega
a STAGING desde la rama staging.

## Segunda fase

1. Chequeo individual de cada plugin WordPress instalado.
2. Marcar verificaciones especificas de TaxoCommerce como no aplicables si
   el modulo no existe, evitando falsos errores.
3. Extraer el motor a clases y namespaces propios para eliminar la
   dependencia de simbolos `seo_*`.
4. Configuracion completa de destinatarios, periodicidad y alertas.
5. Integracion opcional del sistema de suscripciones.

## Chequeos HTTP local: version 0.2.0

- Pestañas: **Páginas, Posts, Imágenes y Productos**.
- KPIs: URL activas, comprobadas, correctas, avisos, errores, pendientes, cobertura;
  última ejecución con promedio, p95, HTTP 429 y HTTP 5xx.
- Detalle por URL: HTTP inicial/final, duración, incidencias, filtros y búsqueda.
- Motor HTTP: `wp_safe_remote_get`, valida URL pública contra SSRF, verifica
  HTTPS, sigue hasta tres redirecciones explícitamente, con cuerpo de máximo 2 KB.
- Ejecución manual en tandas de cinco URL, con pausas de 10 segundos;
  bloqueo para no lanzar varios escaneos a la vez; cancelar/reanudar; vigilancia
  periódica si una ejecución queda detenida.
- Conserva `seo_health_runs` y `seo_health_items`, sin crear un segundo registro
  para la misma URL. Para imágenes añade Media de WordPress al inventario
  histórico; para productos utiliza publicaciones WooCommerce.
- No se debe interpretar como una monitorización externa: si DNS, firewall o
  rutas del proveedor bloquean las solicitudes desde el propio hosting,
  el chequeo local puede fallar aunque los visitantes sí tengan acceso.

## Interfaz 0.2.1

Una sola entrada visible System Check. Pestañas: Sistema, Plugin Validation y HTTP. En HTTP permanecen las cuatro subpestañas: Páginas, Posts, Imágenes y Productos. Las rutas administrativas antiguas siguen disponibles de forma oculta; los enlaces y los formularios del auditor HTTP apuntan a la pantalla unificada.


## Simulador de compra: diagnóstico inicial (0.2.46)

Prechequeo exclusivamente local y manual. Comprueba WooCommerce, páginas, moneda, HTTPS, ajustes de checkout y envío y un producto opcional por ID. No crea sesiones, carritos, pagos ni eventos analíticos. Distingue configuración y recorrido real no ejecutado. El JSON temporal queda aislado por usuario y sitio durante una hora. No se trata todavía de una simulación integral.


## Ensayo local de cesta (0.2.47)

Junto al diagnóstico inicial, selecciona un producto simple publicado, cantidad y destino ficticio. El motor lee el precio almacenado, stock, países autorizados, impuestos y zonas nativas de WooCommerce. Estima portes fijos inequívocos y envío gratuito sin requisitos; no calcula transportistas externos, fórmulas, cupones, recargos, descuentos o reglas dinámicas. La lista de pagos es un inventario parcial de opciones guardadas, no una prueba de disponibilidad. El informe no contiene dirección personal, credenciales ni identificadores de clientes. No se abre ninguna sesión ni carrito real, ni se llaman pasarelas o se envían eventos. Bloqueo HTTP de WordPress únicamente durante la petición del ensayo, no un firewall de extensiones. El recorrido real y aislamiento de Analytics siguen pendientes de una prueba integral en un entorno independiente.


## Diagnóstico adaptativo (0.2.48)

Los países y provincias se obtienen de WooCommerce y los nombres de provincia inequívocos se normalizan al código configurado. El producto virtual no requiere envío, aunque sí puede necesitar datos fiscales de facturación; el descargable informa del número de archivos registrados sin exponer URLs. Peso, dimensiones y clase de envío se comprueban como requisitos potenciales, no como un fallo automático si faltan. Los estados No aplicable y No configurado se distinguen de No ejecutado. La lista de pagos muestra los títulos guardados y continúa siendo parcial. El esquema JSON 2 identifica el host y conserva ambos informes de forma independiente durante una hora por administrador y sitio. No se ejecuta el checkout, ni se efectúan pagos o se generan estadísticas.


## Disponibilidad externa (0.2.49 y posteriores)

Sistema > Disponibilidad y rendimiento presenta únicamente las muestras guardadas de las sondas externas: HTTP, TTFB, DNS, conexión, TLS, cobertura y episodios observados en 24h/7d/30d. El productor opcional se autoriza explícitamente; el endpoint `seo-system/v1/external-monitor` exige autenticación HMAC. El histórico nuevo se particiona por día UTC sin autoload y la ingestión es idempotente. Las sondas son secuenciales, con backoff y reenvío acotado. La vista no activa el monitor ni lanza chequeos. El smoke `tests/external-monitor-smoke.php` comprueba el contrato sintético, no la recepción real. Un HTTP correcto para la sonda no certifica el acceso de rastreadores ni el éxito de un checkout. Issues #3096 y #3155.
