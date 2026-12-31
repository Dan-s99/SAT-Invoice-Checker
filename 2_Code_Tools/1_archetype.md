---
name: Cotejo — Technical Goals
description: Criterios de diseño del cliente local de SAT.
independence: Loose
---

# Purpose

Una persona que recibe una factura debe poder contrastar el PDF con un XML timbrado, consultar la vigencia y, cuando le corresponda, recuperar el original. La demostración debe poder repetirse en Windows sin exponer datos fiscales personales.

# Design

- PHP concentra las reglas. El navegador presenta resultados y reúne los archivos.
- Una diferencia, un campo ausente y una consulta sin respuesta significan cosas distintas.
- Las muestras ficticias recorren el mismo flujo que un archivo real. El modo de consulta privada protege los parámetros y muestra la respuesta efectiva.
- La prueba básica funciona sin internet. El estado vigente se obtiene exclusivamente del SAT.
- El programa es local, para un usuario, con nombres técnicos en inglés y textos de la interfaz en español.
