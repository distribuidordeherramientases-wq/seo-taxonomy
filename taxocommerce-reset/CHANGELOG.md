# TaxoCommerce Reset

## [0.2.0] — 2026-12-14 (#3646)
- Modo rápido explícito: SQL transaccional por lotes de hasta 4.000 contenidos, dependencias nativas, índices WooCommerce, hasta 2.000 archivos y 50.000 filas auxiliares por lote según CPU.
- Archivos convencionales antes de registros Media; adjuntos no estándar y grupos parciales conservan API nativa.
- Protege configuraciones conocidas, permite cambiar modo de ejecución pausada sin perder selección ni avance.
- TRUNCATE auxiliar opcional con detección de restricciones y fallback DELETE; estadísticas visuales por lote y pruebas SQL reales sobre BBDD aislada.

## [0.1.1] — 2026-12-14 (#3642)
- Evita traducciones antes de init en el registro opcional de Core.
- Reanudar recupera una ejecución running, paused o error del administrador original sin perder selección ni resultados. Expone último y próximo lote.

## [0.1.0] — 2026-12-14 (#3638)
- Inventario dinámico de tablas, contenidos y taxonomías de la instalación.
- Vaciado selectivo, confirmación de copia y URL, entorno de pruebas, preservación de tablas esenciales, sin DROP.
- Lotes adaptativos 1–5, cursor persistente, pausa/reanudación y recuperación de servidor.
- Manuales, chequeo funcional y estático local, pruebas independientes.
