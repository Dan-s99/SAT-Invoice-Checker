---
name: Cotejo — Validation Record
description: Resultados observados y límites de la versión local.
independence: Loose
---

# Verified behavior

Pruebas realizadas el 30 de diciembre de 2026 en Windows con PHP 8.4.29 y Poppler. La fecha de la consulta en vivo se muestra en hora del centro de México.

| Prueba | Resultado observado |
| --- | --- |
| Ejemplo coincidente | 8 de 8 campos iguales. |
| Ejemplo alterado | 6 iguales. Se detectaron dos cambios, día de emisión y total. |
| SAT con el ejemplo ficticio | Código N-602, comprobante no encontrado. |
| Dos comprobantes personales | Ambos reportados vigentes por el SAT. La lectura de cada PDF coincidió con el XML en folio, RFC de ambas partes, emisión, timbrado y total. Moneda, subtotal y descuento quedaron sin lectura inequívoca en los PDF. |
| Descarga autenticada | El SAT aceptó dos solicitudes por folio. Se recuperaron ambos XML con la e.firma del receptor. No se utilizaron credenciales de clientes. |
| Descarga desde el navegador | Se observó la solicitud en proceso, se retomó el número y se comparó el XML recibido con el PDF. El archivo descargado desde la aplicación fue idéntico byte por byte al recibido del servicio en ese recorrido. |
| XML del correo frente al del SAT | En el primero no eran archivos idénticos byte por byte. Coincidieron los nueve valores del modelo y los sellos comparados. No se atribuyó una causa a la diferencia de serialización. |
| Interfaz | Chrome con ventana amplia y ancho de 390 píxeles, carga en ambos órdenes, captura manual, archivo inválido, ayudas, consulta en vivo sin revelar valores e impresión A4 de una página. |
| Pruebas repetibles | 27 comprobaciones locales en [tests/run.php](../tests/run.php). Los casos de cancelación, rechazo e interrupción de respuesta usan entradas de prueba. |

# Implementation

La entrada es [Start.cmd](../Start.cmd). El lanzador usa las extensiones de PHP instaladas sin cambiar la configuración global y publica solo `public` en la interfaz de bucle local. Los archivos de ejemplo viven en `examples`. Las capturas y el informe de respaldo están en `3_Files` en la entrega original.

La biblioteca incluida en `lib/download.phar` empaqueta los archivos de dependencias y las licencias instaladas por Composer según `lib/composer.lock`. PhpCfdi 1.1.4 implementa la descarga autenticada y Guzzle 8.9.1 el transporte. No se necesita ejecutar Composer al abrir la aplicación.

# Limits

La comparación no valida el esquema completo, la autenticidad del sello ni todos los conceptos e impuestos. Un PDF escaneado o una plantilla desconocida pueden exigir captura manual. Una respuesta «Vigente» aplica a los cuatro datos consultados y al instante indicado. Si el SAT tarda, se conserva el número de solicitud en la pantalla para que el usuario pueda copiarlo.

# Technical references

El contrato de consulta del SAT (2020, secciones 2 y 3)[^query] describe la operación y los códigos. El portal de recuperación del SAT (sin fecha, sección «Objetivo»)[^recovery] documenta el acceso con e.firma. La guía de PhpCfdi (sin fecha, sección «Ejemplo de consulta por UUID»)[^library] describe el filtro por folio.

# Referencias

[^query]: Servicio de Administración Tributaria. Documentación del Servicio de Consulta de CFDI, versión 1.3. https://www.sat.gob.mx/minisitio/Factura/documentos/cancelacion/ar_consulta_cfdi.pdf
[^recovery]: Servicio de Administración Tributaria. Consulta y recuperación de comprobantes. https://wwwmat.sat.gob.mx/consultas/42968/consulta-y-recuperacion-de-comprobantes-(nuevo)
[^library]: PhpCfdi. SAT WS Descarga Masiva. https://github.com/phpcfdi/sat-ws-descarga-masiva
