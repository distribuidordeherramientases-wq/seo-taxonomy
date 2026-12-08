# Manual de usuario — TaxoCommerce Snippets

Versión: 0.1.3 · Publicación: 8 de diciembre de 2026

## Finalidad

Crear fragmentos HTML seguros reutilizables en WordPress y en otros plugins que admitan shortcodes. Un fragmento no necesita pertenecer a una tienda, producto o proveedor concreto.

## Crear y activar

1. Con Core activo, abre **TaxoCommerce Core → Snippets** y selecciona la pestaña **Añadir**. Si Core no está instalado, utiliza el menú independiente **TaxoCommerce Snippets** y selecciona **Añadir**.
2. Escribe el título descriptivo.
3. Asigna un **identificador único del shortcode**, por ejemplo `codigo_para_listar_cosas_`. El resultado será `[codigo_para_listar_cosas_]`. Usa minúsculas, dígitos o `_` y empieza por una letra.
4. Introduce HTML permitido (por ejemplo `<p>Atención telefónica de lunes a viernes</p>`).
5. Marca **Activo** y pulsa **Publicar**. Para conservarlo sin mostrarlo, selecciona **Guardar borrador**.
6. Copia el shortcode generado en la ficha o en el listado.

En el menú de Core solo aparece **Snippets**. Dentro encontrarás las pestañas **Fragmentos, Añadir, Manual de usuario, Manual técnico y Autocheck**. El editor y el listado nativos conservan sus direcciones y funciones de WordPress.

## Compartir

Inserta el shortcode con nombre propio en cualquier editor de WordPress o plantilla que procese shortcodes:

```text
[codigo_para_listar_cosas_]
```

La llamada antigua por ID sigue funcionando, si ya la utilizabas:

```text
[taxocommerce_snippet id="123"]
```

Sustituye 123 por el ID real del fragmento. Los nombres de shortcode no pueden estar repetidos ni coincidir con uno registrado por otro plugin; si se detecta un conflicto, se conserva el identificador anterior y aparece un aviso. El bloque **Shortcode externo** del diseñador de cabecera de TaxoCommerce Templates podrá utilizarlo cuando se encuentre disponible; el plugin Snippets no requiere Templates.

## Editar, ocultar y borrar

- **Editar / Actualizar:** modifica el código y guarda.
- **Desactivar:** desmarca Activo; se conserva el contenido y deja de aparecer en el sitio.
- **Borrador:** WordPress oculta los fragmentos no publicados.
- **Papelera:** permite retirar y restaurar mediante la interfaz estándar de WordPress.
- El listado muestra las fechas de creación y modificación.

## Limitaciones

La versión 0.1.1 acepta **HTML seguro y shortcodes WordPress registrados**. Por ejemplo, puedes introducir `[products limit="4"]` en el contenido cuando WooCommerce esté activo. Se evita la recursión entre fragmentos. Cambiar un identificador ya utilizado obliga a actualizar las referencias en las plantillas.

La versión 0.1.1 acepta únicamente **HTML seguro como código editable**, no scripts ejecutables. WordPress elimina etiquetas no permitidas, scripts y eventos JavaScript. No se ejecutan fragmentos PHP ni archivos JavaScript. No incluyas contraseñas ni información privada: el HTML activado se entrega públicamente.
