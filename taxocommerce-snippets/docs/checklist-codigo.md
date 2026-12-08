# Checklist de código — TaxoCommerce Snippets 0.1.2

- [x] Encabezado estándar de WordPress, versión, requisitos, autor, licencia y text domain.
- [x] Hooks nativos de WordPress; bootstrap independiente de otros plugins.
- [x] Menú familiar opcional, con alternativa autónoma y pruebas de ambas configuraciones.
- [x] Registro informativo opcional en Core sin dependencia inversa.
- [x] Tipo de post privado y capacidades limitadas a administración.
- [x] Formulario con nonce y control de permisos.
- [x] Guardado con filtrado `wp_kses_post`, sin ejecución PHP/JS desde base de datos.
- [x] Shortcode nativo parametrizado, con validación de ID, estado publicado y activado.
- [x] Alias personalizados, validación de sintaxis y conflictos, sin sobrescribir shortcodes existentes.
- [x] HTML permitido y composición con shortcodes registrados; límite de profundidad y ciclos.
- [x] Compatibilidad con shortcodes anteriores identificados por ID.
- [x] Solo una entrada TaxoCommerce Core y pestañas internas, manteniendo el CPT y las rutas nativas.
- [x] Prueba de regresión propia para nombres, estados y recursión.
- [x] Textos del administrador envueltos con funciones gettext y salida escapada.
- [x] Documentos y changelog separados de la lógica.
- [x] Prueba de regresión independiente agregada.
- [ ] Ejecutar sintaxis PHP en CI para todos los archivos.
- [ ] Superar WordPress Plugin Check oficial sin errores ni avisos bloqueantes.
- [ ] PR, revisión, merge y validación de workflow.
- [ ] Validación funcional en dos tiendas, solo cuando se autorice instalar el nuevo plugin.
- [ ] Revisión de traducciones con catálogos .po/.mo para idiomas habilitados antes de publicar en WordPress.org.

No se marcan pruebas como superadas hasta tener evidencias de CI/despliegue.
