# Manual de usuario — TaxoCommerce Snippets

Versión: 0.1.0 · Publicación: 7 de diciembre de 2026

## Finalidad

Crear fragmentos HTML seguros reutilizables en WordPress y en otros plugins que admitan shortcodes. Un fragmento no necesita pertenecer a una tienda, producto o proveedor concreto.

## Crear y activar

1. En el menú **TaxoCommerce Snippets**, selecciona **Añadir**.
2. Escribe el título descriptivo.
3. Introduce HTML permitido (por ejemplo `<p>Atención telefónica de lunes a viernes</p>`).
4. Marca **Activo** y pulsa **Publicar**. Para conservarlo sin mostrarlo, selecciona **Guardar borrador**.
5. Copia el shortcode generado en la ficha o en el listado.

## Compartir

Inserta el shortcode en cualquier editor de WordPress que procese shortcodes:

```text
[taxocommerce_snippet id="123"]
```

Sustituye 123 por el ID real del fragmento. El bloque **Shortcode externo** del diseñador de cabecera de TaxoCommerce Templates podrá utilizarlo cuando se encuentre disponible; el plugin Snippets no requiere Templates.

## Editar, ocultar y borrar

- **Editar / Actualizar:** modifica el código y guarda.
- **Desactivar:** desmarca Activo; se conserva el contenido y deja de aparecer en el sitio.
- **Borrador:** WordPress oculta los fragmentos no publicados.
- **Papelera:** permite retirar y restaurar mediante la interfaz estándar de WordPress.
- El listado muestra las fechas de creación y modificación.

## Limitaciones

La versión 0.1.0 acepta únicamente **HTML seguro**. WordPress elimina etiquetas no permitidas, scripts y eventos JavaScript. No se ejecutan fragmentos PHP ni archivos JavaScript. No incluyas contraseñas ni información privada: el HTML activado se entrega públicamente.
