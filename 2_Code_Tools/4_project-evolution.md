---
name: Cotejo — Design Review
description: Relación entre los objetivos de la presentación y el comportamiento comprobado.
independence: Loose
---

# Design review

El [objetivo técnico](1_archetype.md) exige distinguir el estado fiscal de la fidelidad del PDF. La [primera iteración](2_change-log.md) separa la consulta de la comparación. Las [pruebas](3_current-state.md) mostraron que el PDF de nómina identifica el total como «Neto pagado» y que otros tres campos no aparecen bajo etiquetas inequívocas.

Por eso la comparación distingue un valor diferente, uno ausente y una fecha incompleta. La pantalla permite consultar con los campos corregidos y mantiene la lectura del PDF para que siga siendo auditable. Si se recibe un formato nuevo, conviene añadir una muestra ficticia de ese formato a las pruebas antes de cambiar sus reglas de lectura.
