---
name: Cotejo — Study Guide
description: Recorrido del código PHP con un caso de prueba y preguntas de entrevista.
independence: Encapsulated
---

# The problem

Una empresa recibe un PDF por **$1,540**. El XML de ese folio dice **$1,450**. ¿Qué debería hacer el sistema?

Cotejo señala la diferencia de **$90** y deja visibles las dos cantidades. Si el XML corresponde a un comprobante vigente, la representación impresa todavía necesita corrección. Hay dos preguntas distintas. ¿Coinciden los archivos? ¿Qué estado devuelve el SAT para los datos consultados?

Prueba **Factura con diferencias** antes de abrir el código. También encontrarás una fecha de emisión distinta. Las muestras se crearon deliberadamente para ensayar el problema.

# Follow one request

| Paso | Dónde mirar | Qué ocurre |
| --- | --- | --- |
| 1 | [Start.ps1](Start.ps1) | Windows inicia PHP y le indica que solo debe servir la carpeta pública en este equipo. |
| 2 | [public/index.php](public/index.php) | El navegador recibe el formulario, los botones y la tabla vacía. |
| 3 | [public/app.js](public/app.js), función `inspect` | JavaScript reúne los archivos y pide a PHP que los lea. Las muestras pasan por el mismo lector que los documentos reales. |
| 4 | [public/api.php](public/api.php), acción `inspect` | PHP verifica los archivos y dirige cada uno al lector correcto. |
| 5 | [src/Pdf.php](src/Pdf.php), métodos `read` y `extract` | Poppler convierte el PDF a texto. PHP reconoce etiquetas como «Folio fiscal» o «Total» y limpia los datos. |
| 6 | [src/Invoice.php](src/Invoice.php), métodos `xml` y `compare` | PHP localiza emisor, receptor, comprobante y timbre, y compara ambos conjuntos campo por campo. |
| 7 | [public/app.js](public/app.js), funciones `showReview` y `tableOf` | El navegador recibe datos estructurados en JSON y dibuja una fila por campo. |
| 8 | [src/Sat.php](src/Sat.php), método `lookup` | Al pulsar «Consultar al SAT», PHP actúa como cliente del servicio externo. |

## Two roles for PHP

El navegador habla con un servidor PHP en tu propia computadora. Ese servidor recibe el archivo y procesa la solicitud. Si pulsas el botón de consulta, el mismo código PHP se convierte en cliente del servidor del SAT. Para mostrar el proyecto no necesitas contratar alojamiento.

**Navegador → PHP local → SAT → PHP local → navegador**

El primer botón de revisión funciona sin internet. El botón de consulta sí necesita conexión. Cada interacción empieza con una petición del navegador y termina con una respuesta.

# Read the PHP

En el controlador encontrarás este fragmento.

```php
// Si hay un PDF, léelo. Si no hay archivo, conserva la ausencia como null.
$pdf = $pdfFile ? Pdf::read($pdfFile) : null;
```

- En PHP, `$` introduce una variable. `$pdfFile` contiene la ubicación temporal del archivo recibido.
- `?` y `:` forman una condición abreviada. Si hay archivo se ejecuta la primera opción. Si falta, se usa `null`.
- `Pdf::read(...)` llama a una función de la clase `Pdf`. El resultado es un conjunto de campos, por ejemplo el folio, los RFC y el total.
- El signo `=` asigna el resultado a la variable `$pdf`. El punto y coma termina la instrucción.

Sigue después esta línea del mismo archivo.

```php
// La tabla compara ambas fuentes. El formulario de consulta prefiere los valores del XML.
answer(['rows' => Invoice::compare($pdf, $xml), 'values' => $xml ?? $pdf]);
```

Los corchetes agrupan datos. `=>` relaciona una clave con su valor. `rows` contiene las filas y `values` llena el formulario. El operador `??` usa el valor de la derecha solo cuando falta el de la izquierda o vale `null`. Así se evita consultar con el total mal impreso cuando ya tienes el XML. `answer` convierte la estructura a JSON y envía la respuesta al navegador.

## Why the values are normalized

El PDF puede imprimir `1,450.00` y el XML guardar `1450.000000`. Ambos representan el mismo importe. `Invoice::amount` comprueba los separadores, quita las comas de miles y conserva la precisión decimal sin convertir a números binarios de punto flotante. Un monto como `1450.000001` sí cuenta como diferente.

Un valor ausente se informa como **Sin dato**. Si el PDF solo imprime el día y el XML incluye hora, el resultado puede ser **Fecha parcial**. Ninguno de esos resultados cuenta como coincidencia completa.

# Ask the SAT

El **Registro Federal de Contribuyentes (RFC)** identifica al emisor y al receptor. El **UUID** es el identificador único universal usado como folio fiscal. El cliente arma una consulta con el folio, los dos RFC y el total.

`Sat::envelope` construye el mensaje SOAP, un protocolo que organiza solicitudes en XML. `Sat::lookup` lo envía por HTTPS mediante cURL y `Sat::parse` interpreta la respuesta. La consulta no envía los archivos completos.

| Respuesta | Qué puedes decir |
| --- | --- |
| Vigente | El SAT reconoce el comprobante consultado y lo reporta vigente en ese momento. |
| Cancelado | El SAT lo encontró y reporta cancelación. |
| No encontrado | Revisa el folio, ambos RFC y el total. No se puede concluir que esté cancelado. |
| Datos rechazados | La consulta no cumplió el formato esperado. |
| Sin conexión o respuesta ilegible | No hay un estado confirmado. Conserva el cotejo local y vuelve a consultar. |

## Recover the original

La consulta pública no devuelve las fechas ni el archivo completo. Para obtenerlo, [src/Recovery.php](src/Recovery.php) utiliza la biblioteca de PhpCfdi. La e.firma acredita al emisor o al receptor. La llave y su contraseña se utilizan localmente para firmar la solicitud.

1. `request` pide un XML por UUID. El SAT devuelve un número de solicitud.
2. `retrieve` consulta ese número. Si el SAT aún trabaja, devuelve `null` y se puede reintentar después.
3. Cuando el paquete está listo, PHP extrae el XML del folio pedido. El controlador comprueba el UUID interno. El navegador vuelve a comparar los documentos y ofrece la descarga del archivo original.

El número de solicitud identifica el trámite de descarga. Es distinto del folio fiscal que identifica la factura. Guarda ese número si vas a cerrar la pestaña.

# Interview practice

**¿Qué parte hiciste con agentes?** Puedes contestar «Definí el problema y el criterio de éxito. Usé un agente para implementar el cliente en PHP y probar la integración. Puedo enseñar cómo detecta una discrepancia y cómo separa ese resultado de la respuesta del SAT».

**¿Qué pasa si solo recibes una imagen escaneada?** El lector usa texto seleccionable. Puedes capturar los cuatro datos o usar el XML. Para automatizar escaneos se necesitaría reconocimiento óptico de caracteres.

**¿Qué cambiarías para operar en una empresa?** Esta versión está pensada para una sola computadora. Para un servicio multiusuario revisaría autenticación, permisos, tratamiento de documentos y aislamiento de cada sesión antes de desplegarlo.

**¿Dónde probarías un error?** En [tests/run.php](tests/run.php) hay ejemplos para un total distinto, XML sin timbre, folio incompleto y respuestas fallidas del servicio. Ejecuta las pruebas siguiendo [Quick Start](README.md). Prueba también capturar los datos de la muestra ficticia y explica por qué dos archivos coincidentes pueden devolver «No encontrado».
