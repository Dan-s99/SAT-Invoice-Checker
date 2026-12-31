---
name: Cotejo — Quick Start
description: Cómo presentar la revisión de una factura mexicana desde Windows.
independence: Encapsulated
---

# Quick start

Abre **Start.cmd** con doble clic. Cuando aparezca Cotejo en el navegador, deja abierta la ventana de la terminal. Al terminar, presiona **Ctrl+C** en esa ventana. Si el navegador no se abre, usa la dirección local que aparece en la terminal.

Cotejo compara una representación impresa en PDF con un Comprobante Fiscal Digital por Internet (CFDI) en XML. También consulta el estado de un comprobante en el Servicio de Administración Tributaria (SAT) y permite solicitar el XML original con e.firma.

# One-minute demo

1. Pulsa **Datos coincidentes**. Se procesan dos archivos de prueba y coinciden los ocho campos. Descarga el PDF desde la tabla si quieres enseñar la factura.
2. Vuelve a **Nueva revisión** y pulsa **Factura con diferencias**. El PDF dice 14 de septiembre y $1,540.00. El XML dice 15 de septiembre y $1,450.00. La aplicación marca esas dos filas. Pulsa **Imprimir informe** para imprimir o guardar como PDF.
3. Desde el inicio, usa **Consulta real al SAT** si aparece en tu perfil de Windows. El estado y la hora se obtienen en ese momento. Los datos de consulta permanecen ocultos. Si presentas desde otro equipo, puedes cargar un CFDI propio o usar la captura manual.

Puedes explicarlo así en la entrevista.

> El problema es que el PDF puede estar mal generado. PHP extrae los datos impresos y los coteja con el XML. Después pregunta al SAT por el estado del folio. Una factura puede estar vigente y tener un dato incorrecto en su representación impresa.

Los dos ejemplos son ficticios y funcionan sin internet. Si los consultas ante el SAT, lo esperado es «No encontrado». El [informe de ejemplo](3_Files/Comparison-Example.pdf) permite enseñar la diferencia sin conexión.

# Real documents

- Con **PDF** puedes corregir los campos propuestos para la consulta. Comprueba el orden de los RFC cuando la factura no distingue al emisor del receptor. La tabla conserva la lectura inicial.
- Con **XML** se toman los valores del comprobante timbrado. Con ambos archivos, la consulta usa el XML y cada diferencia permanece visible en la tabla.
- Para recuperar el original, consulta el folio y abre **Recuperar XML con e.firma**. Selecciona el certificado, la llave y la contraseña del emisor o receptor. Pulsa **Solicitar XML** una sola vez.
- Conserva el número de solicitud. Vuelve a introducir la contraseña y pulsa **Revisar solicitud**. Si cerraste la aplicación, repite la consulta, selecciona los archivos de la e.firma e introduce el número antes de pulsar el botón. El tiempo depende del SAT.
- Cuando termine la descarga, la aplicación compara el XML con el PDF disponible. Usa **Descargar XML** antes de salir. La aplicación no mantiene un historial de los documentos.
- Si el SAT no encuentra el comprobante, verifica primero el folio, ambos RFC y el total. Un error de conexión deja la vigencia sin confirmar.

# Requirements and limits

Windows con PHP 8.4 y Poppler disponibles en la terminal. Se probaron con PHP 8.4.29. El lanzador activa las extensiones para esta ejecución y limita el acceso a la propia computadora. Si vas a presentar desde otro equipo, verifica que estén instalados antes de salir. El archivo comprimido incluye las bibliotecas de descarga, no incluye los ejecutables del sistema.

Se aceptan XML timbrados 3.3 y 4.0 de hasta 5 MB y PDF de hasta 10 MB con texto seleccionable. Se leen las primeras 15 páginas. El formato impreso varía entre proveedores. «Sin dato» requiere revisión. Si es una imagen, usa **Capturar datos** o carga el XML. El cotejo no verifica criptográficamente los sellos ni sustituye una validación fiscal integral.

# Study and tests

Lee la [guía de estudio](Study-Guide.md) para seguir un caso desde el navegador hasta el SAT. Para repetir las pruebas locales, abre una terminal de PowerShell en esta carpeta y ejecuta lo siguiente.

```powershell
# Ejecuta el verificador de pruebas sin abrir el navegador.
.\Start.cmd -Test
```

El prefijo `.\` indica la carpeta actual. La opción `-Test` ejecuta las pruebas en lugar de iniciar el servidor. Verás una línea por comprobación y el total al final. No se envían solicitudes al SAT.
