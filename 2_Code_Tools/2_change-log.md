---
name: Cotejo — Change Log
description: Historial de implementación del cliente PHP.
independence: Loose
---

# Change log

## Iteration (2026-12-30 / 1.0.0)

### Objective

Detectar diferencias entre la representación impresa y el CFDI, consultar la vigencia y recuperar el XML original por folio.

### Tasks

Implementar y probar una demostración de escritorio local que pueda explicarse en una entrevista de nivel inicial.

### Changes

1. Se implementó la consulta SOAP por HTTPS y la recuperación con e.firma mediante PhpCfdi.
2. Se incorporaron el lector de PDF con Poppler, la lectura de XML 3.3 y 4.0 y la comparación de fechas, RFC, folio e importes.
3. Se creó la pantalla local con ejemplos, captura manual, consulta protegida, seguimiento de solicitudes e impresión.
4. Se añadió el lanzador de Windows, el informe de ejemplo y la guía de estudio. Se separaron los documentos personales de la entrega compartible.

### Notes

Consulta [el estado técnico](3_current-state.md) para ver el alcance de las pruebas. Los datos ficticios no acreditan vigencia fiscal.
