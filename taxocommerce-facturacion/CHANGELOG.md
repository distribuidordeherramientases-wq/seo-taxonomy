## [0.1.33] — 2026-12-25 — Rectificativas por sustitución sin huecos de numeración

- La reserva del número, la generación del HTML y el alta de la rectificativa por sustitución se hacen en una sola transacción. Si algo falla antes de guardar, o dos personas rectifican a la vez la misma factura, no se pierde ningún número de la serie.
- Anulaciones, devoluciones y sustituciones comparten serie y ahora bloquean el contador al empezar. Antes, con `innodb_snapshot_isolation` activo en MariaDB, dos rectificativas simultáneas de facturas distintas podían acabar con una de ellas en error.
- No modifica documentos ya emitidos ni rellena huecos anteriores.

## [0.1.32] — 2026-12-25 — Facturas y proformas sin huecos de numeración

- La reserva del número, la generación del HTML y el alta de la factura o proforma se hacen en una sola transacción. Si algo falla antes de guardar, o dos peticiones emiten a la vez el mismo pedido, no se pierde ningún número de la serie.
- El contador de cada serie se crea antes de la transacción, para que dos primeras facturas simultáneas del año no obtengan el mismo número.
- No modifica documentos ya emitidos ni rellena huecos anteriores.

## [0.1.31] — 2026-12-25 — Devoluciones sobre facturas anuladas y numeración sin huecos al validar (#3782)

- Una factura que ya tiene una anulación total no admite además una rectificativa por devolución: no se crea el borrador al reembolsar ni al abrir el registro, y un borrador que ya existiera no se puede emitir.
- «Revisar y emitir» reserva el número, genera el HTML y cambia el estado dentro de una transacción que bloquea la factura original. Si algo falla antes de confirmar, o dos personas validan a la vez, no se pierde ningún número de la serie.
- No modifica documentos ya emitidos ni elimina borradores existentes.

## [0.1.30] — 2026-12-25 — Emisión atómica y numeración sin huecos en anulaciones (#3788)

- La anulación bloquea la factura original y vuelve a comprobar anulaciones, sustituciones y rectificativas por devolución antes de emitir, evitando duplicidades concurrentes.
- La reserva de numeración, la generación del HTML y el alta del documento se ejecutan dentro de una transacción. Si falla la validación final, el renderizado o el guardado, se revierte también el incremento de la serie.
- Conserva la reconstrucción fiscal de 0.1.29: productos, portes, cargos y línea explícita de conciliación para snapshots históricos, sin alterar pedido, reembolso ni factura original.

## [0.1.29] — 2026-12-25 — Anulación completa con portes, cargos y reembolso WooCommerce preexistente (#3788)

- La opción de anulación total incorpora las líneas originales de productos, transporte y cargos; conserva exactamente base, IVA y total del snapshot inmutable.
- Los snapshots históricos con desglose auxiliar incompleto incluyen una línea expresa de conciliación para que no se pierdan importes fiscales. La numeración RECT se reserva después de reconstruir y validar el documento.
- Permite que WooCommerce ya tenga registrado el reembolso total, sin crear otro ni modificar el pedido, el reembolso o tesorería. Los reembolsos parciales y las rectificativas fiscales previas (incluidos borradores pendientes) siguen bloqueados para evitar duplicidades.

## [0.1.28] — 2026-12-25 — Rectificativas automáticas en borrador por reembolso (#3782)

- Al registrar WooCommerce un reembolso, crea una rectificativa negativa en borrador vinculada al reembolso y a la factura original. También reconcilia de forma idempotente reembolsos históricos al consultar el registro documental.
- El borrador no reserva numeración fiscal ni genera PDF emitido. La numeración definitiva y el PDF se crean únicamente al pulsar «Revisar y emitir».
- Mantiene la factura original y los movimientos de WooCommerce/tesorería intactos; conserva el límite acumulado de reembolsos, la idempotencia por refund ID y la revisión de líneas e impuestos.
- Amplía el esquema para permitir borradores sin número ni fecha de emisión. Issue #3782.

## [0.1.27] — 2026-12-24 — Anulación total por pedido cancelado (#3788)

- Añade una rectificativa negativa independiente para facturas emitidas cuyo pedido WooCommerce esté cancelado, sin exigir un objeto de reembolso individual. Copia exactamente base, IVA y total de la instantánea original con signo negativo, exige que el desglose de líneas concilie, enlaza factura/pedido y exige motivo y confirmación.
- Mantiene intacta la factura original, bloquea duplicados y conflictos con rectificativas de sustitución o devoluciones ya emitidas. No crea ni modifica reembolsos, pedidos, pagos o tesorería.
- Añade tabla propia, acción administrativa y flujo de PDF reintentable. Issue #3788.

## [0.1.26] — 2026-12-24 — Detección visible de devoluciones WooCommerce (#3782)

- La fila de factura emitida muestra siempre el apartado de devoluciones, aunque WooCommerce no exponga reembolsos individuales; diferencia entre ausencia de reembolso, devolución ya procesada y total reembolsado sin registro individual verificable.
- Normaliza resultados de `get_refunds()` tanto si llegan como objetos `WC_Order_Refund` como si llegan como identificadores, y verifica que cada reembolso pertenece al pedido facturado antes de ofrecer su rectificativa negativa.
- Mantiene la emisión manual y segura por cada reembolso individual; no inventa una rectificativa a partir del estado Cancelado o del total agregado, ni altera pedido, pagos o tesorería.
- Conserva la factura original y admite el flujo existente de devoluciones parciales y sucesivas, con idempotencia y límites acumulados. Issue #3782.

## [0.1.25] — 2026-12-24 — Rectificativas por devoluciones WooCommerce (#3782)

- Añade una rectificativa negativa independiente por cada reembolso real de WooCommerce, con referencia al pedido, reembolso y factura original. Permite devoluciones parciales y sucesivas; impide reprocesar un mismo reembolso y limita la suma al importe original.
- Conserva la factura original, su snapshot y PDF. La nueva rectificativa tiene numeración propia y PDF específico. No crea ni modifica reembolsos, pedidos ni movimientos de tesorería.
- Enlaza la rectificativa con el registro de reembolso ya importado por TaxoCommerce Accounting, sin duplicar el asiento. El reembolso sigue pendiente de validación y conciliación real en Tesorería.
- Desglosa productos, portes y cargos devueltos a partir de las líneas reales del reembolso; exige que base e IVA cuadren con el importe de WooCommerce. Rechaza múltiples tipos de IVA o líneas que no concilien para revisión manual. Issue #3782.

## [0.1.24] — 2026-12-03 — Traducciones de facturas rectificativas (#3229)

- Incorpora tres claves gettext por idioma (15 entradas ES/EN/FR/DE/NL): Autocheck y avisos de emisión y envío de factura rectificativa. Conserva las 150 claves anteriores y regenera los cinco MO. 153 claves por idioma, sin entradas vacías. Sin cambios de lógica ni datos.

## [0.1.23] — 2026-12-03 — Traducciones administrativas (#3218)

- 82 nuevas cadenas por idioma (410 traducciones ES/EN/FR/DE/NL): chequeo de código, cabeceras, enlace oficial y Autocheck. Conserva las 68 claves anteriores, recompila los cinco MO y verifica la paridad POT/PO/MO. Sin cambios en facturas, presupuestos, fiscalidad, PDF, configuración ni datos.

## [0.1.22] — 2026-11-21 — Safe gross-amount rectifying invoices (#2926)

- Extend issued invoice rectification by substitution to corrected net product amounts, with server-calculated VAT and grand total, preserving the existing VAT-only mode.
- Preserve original issued invoice/PDF and WooCommerce order; create a separately numbered RECT PDF linked to the original and display the change in gross. No automatic payment, refund, order edit or receipt duplication.
- Validate every product line, uniform supported VAT rates, mandatory reason, original document and fiscal quarter; reject shipping/fees/discounts and ambiguous mixed VAT.
- Notify optional Accounting consumers via the established filter and action; original payment remains linked and any additional due is tracked there.
- Regression tests cover amount corrections, multiple lines, VAT-only and invalid amounts. STAGING and Focazul only; never PRO.

### Entrega de emergencia — 2026-11-20 — #2864

- STAGING y Asociación Focazul tenían una instalación incompleta de Billing: faltaba `includes/class-seo-facturas-special-rates.php` y fallaba el arranque de WordPress.
- Una entrega de Billing reconcilia todos sus archivos instalables contra Git por SHA-256, subiendo solo los ausentes o diferentes; no instala plugins faltantes, no toca otros módulos ni despliega a producción.
- Sin modificaciones funcionales en la facturación ni en los documentos emitidos.

## [0.1.21] — 2026-11-20 — Immutable VAT rectifying invoices by substitution (#2860)

- Issue independent numbered RECT fiscal documents with a mandatory justification, original invoice number/date, old and corrected base/VAT/total, and a permanently linked, downloadable PDF; unchanged gross means no extra charge to the customer.
- Limit the initial correction workflow to a single applicable 0/4/10/21% VAT rate and unchanged gross; reject fees, charged shipping, discounts, and repeated rectifications rather than invent line-specific values. Preserve original PDF, order, payments and seller snapshot.
- Add a nonce- and capability-guarded control in the issued invoice register, a separate rectification register, manual PDF retry and customer email. A read-only optional WordPress filter exposes the effective issued correction to other plugins without a hard dependency.
- Add a separate rectifications table and upgrade DB schema to 0.2.0; first issue uses independent RECT numbering. Never auto-correct historic fiscal documents.

## [0.1.20] — 2026-11-17 — Comunicación de factura emitida a contabilidad (#2778)

- Tras completar el PDF y guardar el snapshot fiscal inmutable de una factura emitida, dispara la acción opcional `taxocommerce_billing_invoice_issued` con identificador de pedido y documento emitido.
- Cualquier plugin puede suscribirse sin que Billing dependa de Accounting ni se modifiquen pedidos, PDFs o documentos históricos.
- No duplica eventos para una factura previamente emitida; Accounting recibe la nueva emisión y conserva una revisión fiscal previa a la aprobación.

## [0.1.19] — 2026-11-17 — Transporte calculado en presupuestos y proformas

- Recalcula el transporte usando el destino introducido en el formulario de carrito, resuelve provincia española a codigo WooCommerce y restaura la direccion original de sesion.
- Detecta envio calculado desde WC_Cart y la tarifa seleccionada, en lugar de confundirlo con el indicador de WC_Customer.
- Muestra coste de transporte sin IVA y, cuando aplica, total del transporte con IVA incluido para evitar confusion con el total del documento.
- Si un producto requiere envio y no hay tarifa para la direccion completa, impide emitir el PDF con coste ficticio. No modifica tarifas, pedidos ni pesos/dimensiones de productos.
- Normaliza Stable tag de readme.txt a la version publicada.

## [0.1.18] — 2026-11-17 — Catálogo completo IGIC e IPSI (#2762)

- Añade tipos IGIC Canarias (0 / 3 / 7 / 9,5 / 15 / 20 %) y IPSI Ceuta/Melilla (0 / 0,5 / 1 / 2 / 4 / 8 / 10 %), editables.
- Registra clases fiscales WooCommerce (`igic-*`, `ipsi-*`) y aplica el tipo según la clase del producto y el destino.
- Sin clase específica en Canarias/Ceuta/Melilla se usa el tipo general. Sigue fuera del flujo VIES/ISP.
- Los porcentajes son orientativos; el comercio/asesor debe confirmar la normativa vigente.

## [0.1.17] — 2026-11-17 — B2B UE (VIES/ISP) + etiquetas IGIC/IPSI (#2761 #2762)

- Añade validación VIES opcional e inversión del sujeto pasivo (IVA 0 %) para empresas de otro Estado UE, con mención legal en PDF y metadatos de pedido.
- Canarias se etiqueta como IGIC y Ceuta/Melilla como IPSI (tipos configurables); quedan fuera del flujo VIES/ISP.
- Accounting importa pedidos con régimen ISP como `treatment=intra` (draft) copiando el NIF-IVA.
- Fuera de alcance: OSS, IOSS, SII/Verifactu, presentación oficial 303/349, catálogo completo de tipos IGIC/IPSI.

## [0.1.16] — 2026-11-16 — IVA incluido en los tres documentos comerciales

- Repara una sola vez la configuración fiscal para tiendas con PVP IVA incluido cuando WooCommerce no dispone de una tasa española aplicable, sin modificar precios ni pedidos previos.
- Presupuesto y proforma del carrito calculan el IVA según la dirección introducida por el comprador; se restauran los datos de sesión después del cálculo.
- Factura y proforma asociadas a pedidos se alimentan de los impuestos originales de WooCommerce. Si falta el IVA esperado para un producto ordinario sujeto a impuesto, se rechaza emitir un documento nuevo y se muestra un error explícito en vez de certificar una base falsa.
- Conserva las clases fiscales especiales y los documentos ya emitidos. El transporte sigue las tasas configuradas en WooCommerce.

## [0.1.15] — 2026-11-13 — Code Check equiparado a Core 0.4.82 (#2626)

- Code Check equiparado a Core 0.4.82: reglas autónomas PHP/WordPress/seguridad, clasificación por gravedad, detalles de archivos y recomendaciones, resumen y JSON; sin modificar el Autotest funcional. Issue #2626.
- Continúa siendo una revisión estática independiente del Plugin Check oficial, con ejecución por bloques y control de CPU.

## [0.1.14] — 2026-11-10 — Cabecera en tres zonas sin contenido duplicado (#2521)

- Izquierda: nombre, descripción local del plugin y un único enlace estático `Plugin URI` bajo el texto.
- Centro: desplegable más ancho con el historial local `CHANGELOG.md`, cerrado inicialmente.
- Derecha: versión y fecha reales del propio plugin.
- Se retira la segunda caja «Información del plugin», sin cambios en servicios, menús ni consultas externas.

## [0.1.13] — 2026-11-10 — Descripción visible desde el plugin (#2494)

- La descripción inmediatamente debajo del título administrativo procede de `Description:` del archivo principal, sin textos duplicados ni consultas externas.
- Se mantienen el enlace estático `Plugin URI`, el historial local y las funcionalidades anteriores.

## [0.1.12] — 2026-11-10 — Ficha local en el encabezado (#2494)

- Elimina consultas REST/caché del extracto y usa `Description` y `Plugin URI` locales.
- Conserva el enlace oficial y el historial, sin alterar servicios existentes.

## [0.1.11] - 2026-11-10 - Resiliencia del extracto oficial (#2489)

- Consulta exclusivamente la API REST pública de la página indicada en Plugin URI (autor del plugin), nunca páginas de la tienda del cliente.
- Conserva el último extracto oficial comprobado; los fallos de red no borran el texto. Caché de errores reducida a 5 minutos y versión nueva de clave para ignorar fallos antiguos cacheados.
- Si nunca se ha obtenido un extracto, muestra provisionalmente la Description incluida por el autor en el plugin; permite abrir la ficha oficial. No cambia operaciones comerciales ni requiere Core.
- Pruebas para recuperación tras fallos HTTP, JSON inválido y caché negativa; compatibles con la familia completa.

## [0.1.10] — 2026-11-09 — Ficha oficial del desarrollador y cabecera centrada en tres zonas (#2476)

- La cabecera distribuye identificación a la izquierda, dos desplegables alineados y centrados (extracto oficial a la izquierda e historial local a la derecha), y versión y fecha a la derecha; distribución adaptable a móvil.
- El enlace oficial se obtiene exclusivamente de Plugin URI, definido por el autor del plugin. Eliminados el formulario de URL y su acción de guardado; los ajustes antiguos de la tienda no pueden sobrescribirlo.
- El historial se lee del CHANGELOG.md incluido, plegado de inicio. Sin dependencias obligatorias entre plugins ni cambios en productos, pedidos, datos o funcionalidades existentes.

## [0.1.9] — 2026-11-08 — Información dinámica desde ficha oficial (#2443)

- El desplegable izquierdo consulta el excerpt publicado en la página Plugin URI, con caché y configuración independiente.
- Formulario sanitizado; soporte para desactivación y funcionamiento sin servicios externos. Historial local sin cambios.

## [0.1.8] — 2026-11-08 — Extracto público remoto opcional (#2443)

- Consulta opcional por HTTPS del excerpt REST de una ficha oficial configurada; muestra el enlace a esa página en un panel izquierdo plegado.
- Mantiene el historial propio en el panel derecho. Caché, permisos y escape de salida; sin servicios obligatorios ni cambios en datos.

## [0.1.7] - 2026-11-08 - Autotest funcional y de codigo (#2401)

- Conserva autotest funcional y JSON; nuevo Code Check independiente del propio plugin: PHP, WordPress, seguridad. Cinco velocidades, lotes y JSON separado. Sin PCP ni Core obligatorio.

## [0.1.6] — 2026-11-08 — Historial plegable en cabecera (#2382)

- Desplegable cerrado por defecto inmediatamente debajo del título, con el historial propio de `CHANGELOG.md`; sin nueva pestaña ni dependencia de otros plugins.
- Textos del título preparados para ES/EN/FR/DE/NL, salida escapada, desplazamiento vertical y mantenimiento de menús y funciones existentes.
- El paquete instalable y la subida incremental incluyen únicamente el historial raíz necesario. Sin cambios en base de datos ni servicios.

## [0.1.5] — 2026-11-07 — Cabecera administrativa de versión y fecha (#2336)

- Muestra título, versión activa y fecha de publicación en el administrador mediante Release Date.
- La fecha no depende de la hora de consulta ni del momento de copia por FTP. Sin cambios en servicios, datos, menús ni permisos.

## [Unreleased] — Catálogos i18n completos de Billing (#2276)

- Traducidas las 68 entradas gettext actuales a español, inglés, francés, alemán y neerlandés, incluidos Autotest y manual de usuario/técnico.
- PO y MO compilados en la carpeta languages del propio plugin; se mantienen el dominio nativo de WordPress y las rutas técnicas originales.
- Sin modificar facturas, proformas, presupuestos, datos fiscales, PDF, permisos ni WooCommerce.
- Pendiente la revisión de todos los textos de código fuera de gettext, calidad visual y selección de idioma en WordPress real.

## [Unreleased] — Regional WordPress locale fallback (#2295)

- Respeta primero los paquetes oficiales de WordPress .mo y .l10n.php para el locale exacto.
- Si falta un catálogo local regional, usa el catálogo existente del mismo idioma (es_ES, en_US, fr_FR, de_DE o nl_NL); no cambia la configuración ni el idioma del usuario.
- Sin cambios en lógica, datos, menús o dependencias del plugin. Las traducciones de contenido incompletas siguen abiertas en #2062.

## Unreleased - Familia i18n #2062


## [0.1.4] — 2026-11-03

- Unifica «Autocheck» y permite descargar JSON autenticado de los resultados de la última ejecución, sin modificar servicios ni contenidos.
- Issue #2150, PR #2151; rutas de pestaña y acciones previas conservadas.

- Dominio gettext, carga de catalogos locales, etiquetas de menús y textos HTML de salida estáticos; catálogos PO/MO sincronizados con el texto fuente.

# CHANGELOG — TaxoCommerce Billing

## [0.1.3] — 2026-11-03

- Cabecera visual común basada en Core: nombre, icono, descripción, versión y diseño adaptable.
- Lógica funcional, pestañas y permisos intactos; sin dependencia de Core. Issue #2137.

> Historial de las versiones del plugin **independiente**. Las funciones anteriores a su separación están documentadas en [`changelog.txt`](changelog.txt).
> Fuente inicial: entradas verificadas del `readme.txt` en GitHub. Solo se atribuye una fecha si la fuente la acredita.

## [Unreleased]

- Inicio de internacionalización WordPress mediante gettext (`Domain Path: /languages`), catálogos por idioma y traducción de etiquetas del menú, sin cambios funcionales. Seguimiento: #2038 (plan global #2036). Cobertura restante de interfaz, Autotest y manuales pendiente de revisión por idioma.


- Normalizadas con prefijo `taxocommerce_billing_` las variables locales de las plantillas PDF de presupuesto y factura, sin alterar claves de snapshots ni estructura de salida.
- Parametrizada también la consulta de tasas de WooCommerce (`%i`) y justificados localmente los accesos directos a tablas propias/legadas, la lectura sin caché de snapshots y las escrituras que deben ser inmediatas. Issue #1546.
- Se conserva la comprobación de firma y caducidad de enlaces de descarga, los nonces administrativos, las series fiscales y la generación de PDF. Validación de Plugin Check y regresión en CI pendiente.

- Se parametrizan los identificadores de tablas SQL con `%i` en Documents y Snapshot (requiere WordPress 6.2 o superior); valores de consulta continúan enlazados con `prepare()`.
- Documentadas con exclusiones PHPCS individualizadas las lecturas GET sin efectos secundarios en administración y los enlaces temporales HMAC de descarga del cliente; se mantienen las verificaciones de capacidad y nonce existentes en acciones administrativas.
- Correcciones parciales de la auditoría Plugin Check #1546: pendientes la revisión de consultas directas y caché, y la validación funcional y del ZIP antes de fusionar.

## [0.1.2]

- Corregida la identidad administrativa del plugin independiente: ruta propia `admin.php?page=taxocommerce-facturacion` y ocho pestañas visibles, incluidas Manual y Autotest, sin depender de `page=seo-facturas` del monolito.
- Conservada la lógica documental existente sin nuevos handlers ni cambios en las clases del monolito. Se oculta exclusivamente la navegación duplicada del controlador heredado al mostrar las pestañas de Billing.
- Añadida una regresión que simula la carga previa de la clase legada y comprueba la navegación, la compatibilidad y la visualización de Manual/Autotest. Relacionado con #1970.

## [0.1.1]

- Añadida pestaña Manual en Billing con guía de usuario y referencia técnica de los flujos existentes de empresa, fiscalidad, facturas, proformas, presupuestos y documentos, WooCommerce, Dompdf y solución de incidencias.
- Añadida pestaña Autotest manual de solo lectura, protegida por permisos administrativos y nonce. Comprueba componentes, hooks, opciones, tabla documental y disponibilidad del motor PDF, sin generar facturas, modificar pedidos ni enviar correos.
- Añadida regresión aislada en CI sin acceso a servicios externos. Scripts `tests/` excluidos del ZIP. Issue #1970.


## [0.1.0]

* Migrated the existing document module into an independent TaxoCommerce plugin.

## Referencias

- [Origen monolítico y transición](changelog.txt)
- [Índice de evidencias de los 20 plugins](../docs/PLUGIN-HISTORY-SOURCES.md)

## Mantenimiento

Este es el historial maestro que se actualiza al introducir novedades. Antes de publicar cada versión en WordPress.org, su resumen debe trasladarse al apartado `== Changelog ==` de `readme.txt`; WordPress.org no presenta este Markdown automáticamente.
