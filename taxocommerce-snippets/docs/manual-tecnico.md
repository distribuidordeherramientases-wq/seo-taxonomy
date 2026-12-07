# Manual técnico — TaxoCommerce Snippets

**Plugin:** `taxocommerce-snippets`  
**Versión:** 0.1.0  
**Release Date:** 2026-12-07  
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
- Metadatos: `_tcs_html` y `_tcs_enabled`.
- No crea tablas, no precisa WooCommerce ni otros plugins TaxoCommerce.

## Integración

WordPress registra `taxocommerce_snippet` con `add_shortcode()`. Uso:

```text
[taxocommerce_snippet id="123"]
```

El callback valida `absint`, el post, el tipo, el estado publicado, el estado activado y devuelve `wp_kses_post` sobre el contenido persistido. No interpreta shortcodes anidados ni evalúa PHP.

## Administración y seguridad

El CPT tiene permisos `manage_options` en la interfaz de WordPress. El guardado exige nonce específico, autorización, ausencia de autosave o revisiones y filtra entradas con `wp_unslash`, `sanitize_text_field` y `wp_kses_post`.

El borrado se delega a la papelera de WordPress, sin rutas personalizadas destructivas. La desinstalación se limita a registros de `tcs_snippet` y sus metadatos. Desactivar no borra.

## Calidad y compatibilidad

- `php tests/standalone-bootstrap-smoke.php`: valida bootstrap, registro, shortcode, seguridad y estados.
- Autocheck del administrador: registros y disponibilidad de las API, en modo lectura.
- CI: comprobación de sintaxis PHP, regresiones y WordPress Plugin Check.
- Manuales + `readme.txt`, `CHANGELOG.md` y `changelog.txt` deben sincronizarse con cada versión.

**Limitación deliberada:** la primera versión no proporciona un intérprete seguro de PHP/JS/CSS genérico. Una futura ampliación necesita evaluación separada, sin `eval` de entradas guardadas y sin debilitar los criterios de WordPress.org.
