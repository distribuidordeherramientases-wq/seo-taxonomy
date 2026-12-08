# Manual técnico — TaxoCommerce Snippets

**Plugin:** `taxocommerce-snippets`  
**Versión:** 0.1.4  
**Release Date:** 2026-12-08  
**WordPress:** 6.5+  
**PHP:** 7.4+  
**Licencia:** GPLv2 o posterior  
**Autor:** David Perez

## Arquitectura

- Bootstrap: `taxocommerce-snippets.php`.
- Modelo: `includes/class-tcs-snippets.php`.
- Gestión, documentación y Autocheck: `includes/class-tcs-admin.php`.
- Manuales en el administrador: `includes/manual-usuario.php` e `includes/manual-tecnico.php`.
- Tipo de contenido privado: `tcs_snippet` (sin REST, sin consultas ni enlaces públicos).
- Metadatos: `_tcs_html`, `_tcs_enabled` y `_tcs_shortcode_name`.
- No crea tablas, no precisa WooCommerce ni otros plugins TaxoCommerce.
- Navegación: al registrar el CPT, `show_in_menu` usa `taxocommerce-core` cuando la función opcional `taxocommerce_core()` está disponible; en instalaciones autónomas mantiene `true`. Las pantallas nativas no cambian de URL.
- `TCS_Admin::menu()` registra los manuales y el Autocheck como páginas internas no visibles en el menú lateral; `TCS_Admin::tabs()` ofrece cinco pestañas en el listado, editor y herramientas. `parent_file`/`submenu_file` conservan la selección «Snippets» al abrir documentación. El hook opcional `taxocommerce_core_register_modules` publica metadatos de módulo sin acoplamiento obligatorio.

## Integración

WordPress registra `taxocommerce_snippet` con `add_shortcode()`. Además, durante `wp_loaded` registra los nombres propios de los fragmentos publicados y activos sin sobrescribir shortcodes de otros plugins. Ejemplo: `[codigo_para_listar_cosas_]`.

Uso compatible:

```text
[taxocommerce_snippet id="123"]
```

El callback valida `absint`, el post, el tipo, el estado publicado, el estado activado y devuelve `wp_kses_post` sobre el contenido persistido. Interpreta shortcodes **ya registrados** contenidos en el HTML seguro mediante `do_shortcode()`, con límite de profundidad y detección de ciclos; no evalúa PHP o JS almacenado.

## Administración y seguridad

El CPT tiene permisos `manage_options` en la interfaz de WordPress. El guardado exige nonce específico, autorización, ausencia de autosave o revisiones y filtra entradas con `wp_unslash`, `sanitize_text_field` y `wp_kses_post`. Los alias válidos siguen el patrón `[a-z][a-z0-9_]{0,63}`; para reservar uno se consulta `get_posts` contra otros fragmentos y `shortcode_exists` contra WordPress/otros plugins. Los conflictos no sobrescriben el alias anterior y se señalan en la redirección de guardado.

El borrado se delega a la papelera de WordPress, sin rutas personalizadas destructivas. La desinstalación se limita a registros de `tcs_snippet` y sus metadatos. Desactivar no borra.

## Calidad y compatibilidad

- `php tests/standalone-bootstrap-smoke.php`: valida bootstrap, registro, shortcode, seguridad y estados.
- `php tests/custom-shortcodes-smoke.php`: verifica alias propios, colisiones, composición de shortcodes, estados y límites de recursión.
- Autocheck del administrador: registros y disponibilidad de las API, en modo lectura.
- CI: comprobación de sintaxis PHP, regresiones y WordPress Plugin Check.
- Manuales + `readme.txt`, `CHANGELOG.md` y `changelog.txt` deben sincronizarse con cada versión.

**Limitación deliberada:** la primera versión no proporciona un intérprete seguro de PHP/JS/CSS genérico. Una futura ampliación necesita evaluación separada, sin `eval` de entradas guardadas y sin debilitar los criterios de WordPress.org.

## Registro técnico e idioma

La integración opcional con Core registra metadatos estáticos sin gettext. El CPT privado y los shortcodes siguen disponibles en el frontend; las etiquetas administrativas solo se traducen en administración. Las regresiones se ejecutan en CI, nunca durante una visita.
