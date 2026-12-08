# Checklist funcional — TaxoCommerce Snippets 0.1.1

- [ ] En una instalación limpia, activar el plugin sin instalar TaxoCommerce Core, Templates ni WooCommerce.
- [ ] Se ve el menú de administración y el listado de fragmentos.
- [ ] Crear un fragmento con título, nombre de shortcode propio y HTML; guardarlo como borrador.
- [ ] Probar `[codigo_para_listar_cosas_]` y la llamada antigua con ID desde páginas y plantillas.
- [ ] Evitar alias duplicados o nombres reservados de otros plugins; comprobar aviso en el editor.
- [ ] Insertar un shortcode registrado en el contenido y verificar su renderizado seguro.
- [ ] Probar que dos fragmentos que se llaman mutuamente no crean un bucle.
- [ ] Publicar y marcar Activo, comprobar el shortcode en una página.
- [ ] Insertar el shortcode en una cabecera que admita shortcodes registrados.
- [ ] Editar el HTML y confirmar nueva fecha de modificación.
- [ ] Desactivar y confirmar que deja de aparecer.
- [ ] Restablecer Activo y confirmar que vuelve.
- [ ] Enviar a la papelera, restaurar y borrar definitivamente con WordPress.
- [ ] Bloquear la interfaz a usuarios sin `manage_options`.
- [ ] Verificar que entradas PHP, `<script>` y atributos de eventos no se ejecutan.
- [ ] Comprobar shortcode inválido, ID ajeno y post en borrador: salida vacía.
- [ ] Revisar el Manual de usuario, Manual técnico y la pestaña Autocheck.
- [ ] Validar en tiendas de prueba solo si el usuario autoriza la instalación de un plugin nuevo.

Las casillas están pendientes de validación real de instalación; un resultado de CI no sustituye la comprobación en el administrador.
