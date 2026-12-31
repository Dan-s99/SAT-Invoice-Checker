<?php
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; object-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'; img-src 'self' data:");
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
?>
<!doctype html>
<html lang="es-MX">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Cotejo · Verificación de CFDI</title>
  <link rel="icon" href="mark.svg" type="image/svg+xml">
  <link rel="stylesheet" href="app.css">
  <script src="app.js" defer></script>
</head>
<body>
<svg class="symbols" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
  <symbol id="arrow" viewBox="0 0 24 24"><path d="M4 12h16m-7-7 7 7-7 7"/></symbol>
  <symbol id="back" viewBox="0 0 24 24"><path d="M20 12H4m7-7-7 7 7 7"/></symbol>
  <symbol id="guide" viewBox="0 0 24 24"><path d="M12 6Q7 3 2 5v14q5-2 10 1 5-3 10-1V5q-5-2-10 1v14"/></symbol>
  <symbol id="lock" viewBox="0 0 24 24"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 1 1 8 0v3m-4 5v2"/></symbol>
  <symbol id="check" viewBox="0 0 24 24"><path d="m5 12 4 4L19 6"/><circle cx="12" cy="12" r="10"/></symbol>
  <symbol id="alert" viewBox="0 0 24 24"><path d="M12 7v6m0 4v.1"/><circle cx="12" cy="12" r="10"/></symbol>
  <symbol id="globe" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><ellipse cx="12" cy="12" rx="4.5" ry="10"/><path d="M2 12h20"/></symbol>
  <symbol id="edit" viewBox="0 0 24 24"><path d="m4 16 12-12 4 4-12 12H4zM14 6l4 4"/></symbol>
  <symbol id="plus" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></symbol>
  <symbol id="file" viewBox="0 0 24 24"><path d="M14 2H5v20h14V7zM14 2v6h5M9 13h6M9 17h4"/></symbol>
  <symbol id="close" viewBox="0 0 24 24"><path d="m6 6 12 12M6 18 18 6"/></symbol>
  <symbol id="save" viewBox="0 0 24 24"><path d="M4 15v5h16v-5m-8-12v13m-5-5 5 5 5-5"/></symbol>
</svg>
<header><div class="wrap bar">
  <a href="./" class="brand"><img src="mark.svg" alt="" width="36" height="36">Cotejo</a>
  <span class="tagline">Verificación de CFDI</span>
  <button id="help" class="link"><svg><use href="#guide"/></svg>Guía rápida</button>
</div></header>
<main class="wrap">
  <section id="home">
    <h1>Revisa una factura</h1>
    <p class="intro">Compara el PDF con su XML y consulta la vigencia del comprobante ante el SAT.</p>
    <div class="layout">
      <section class="card upload">
        <h2>Archivos de la factura</h2>
        <p>Agrega uno para consultar o los dos para comparar.</p>
        <div class="drops">
          <?php foreach (['pdf' => 'PDF', 'xml' => 'XML'] as $type => $format): ?>
          <div class="zone <?= $type ?>" id="<?= $type ?>Zone">
            <input type="file" id="<?= $type ?>" accept=".<?= $type ?>" aria-label="Seleccionar <?= $format ?>">
            <div class="sheet"><svg><use href="#file"/></svg><b><?= $format ?></b></div>
            <strong>Agregar <?= $format ?></strong>
            <span>o arrástralo aquí</span>
            <small>Hasta <?= $type === 'pdf' ? 10 : 5 ?> MB</small>
            <button type="button" class="remove" hidden aria-label="Quitar <?= $format ?>"><svg><use href="#close"/></svg></button>
          </div>
          <?php endforeach ?>
        </div>
        <div class="actions">
          <button class="primary" id="inspect">Revisar archivos<svg><use href="#arrow"/></svg></button>
          <button class="link" id="manual"><svg><use href="#edit"/></svg>Capturar datos</button>
        </div>
      </section>
      <aside class="demo">
        <img class="art" src="papers.svg" width="154" height="126" alt="">
        <h2>Prueba con<br>un ejemplo</h2>
        <p>Dos casos con datos ficticios. No necesitas archivos.</p>
        <button data-example="Invoice"><svg><use href="#check"/></svg>Datos coincidentes<svg><use href="#arrow"/></svg></button>
        <button data-example="Mismatch"><svg><use href="#alert"/></svg>Factura con diferencias<svg><use href="#arrow"/></svg></button>
        <div class="live" <?= getenv('COTEJO_SAMPLE') ? '' : 'hidden' ?>>
          <button id="live"><svg><use href="#globe"/></svg>Consulta real al SAT<svg><use href="#arrow"/></svg></button>
          <small>Usa tu comprobante con los datos ocultos.</small>
        </div>
      </aside>
    </div>
    <p class="privacy"><svg><use href="#lock"/></svg>La comparación es local. Al consultar el SAT se envían el folio, los dos RFC y el total.</p>
  </section>

  <section id="review" hidden>
    <div class="row"><button class="link" id="reset"><svg><use href="#back"/></svg>Nueva revisión</button>
      <span class="badge" id="source"></span></div>
    <h1 id="title"></h1><p id="summary" class="intro"></p>
    <div class="layout results">
      <section id="comparison" class="card table-card">
        <div class="row"><h2>Datos del comprobante</h2><button id="print" class="link">Imprimir informe</button></div>
        <div id="table"></div>
        <div class="actions" id="fileLinks"></div>
        <div id="addBox" hidden><label class="link" for="addFile"><svg><use href="#plus"/></svg><span></span></label>
          <input type="file" id="addFile" hidden></div>
      </section>
      <section class="card" id="lookup">
        <div class="section-title"><svg><use href="#globe"/></svg><h2>Estado ante el SAT</h2></div>
        <p id="which"></p>
        <form id="fields" method="post" autocomplete="off">
          <label>Folio fiscal (UUID)<input name="uuid" maxlength="36" placeholder="00000000-0000-0000-0000-000000000000" required></label>
          <div class="pair"><label>RFC emisor<input name="issuer" maxlength="13" required></label>
          <label>RFC receptor<input name="receiver" maxlength="13" required></label></div>
          <label>Total<input name="total" inputmode="decimal" placeholder="1450.00" required></label>
          <button class="primary">Consultar al SAT<svg><use href="#arrow"/></svg></button>
        </form>
        <div id="sat" role="status" hidden></div>
        <p class="print-only" id="queryNote">Sin consulta al SAT.</p>
        <details id="recovery" hidden>
          <summary>Recuperar XML con e.firma</summary>
          <p>El emisor o receptor puede solicitar el original por folio. La firma se genera localmente. La app no guarda las claves.</p>
          <form id="signature" method="post" autocomplete="off">
            <label>Certificado (.cer)<input name="cert" type="file" accept=".cer" required></label>
            <label>Llave privada (.key)<input name="key" type="file" accept=".key" required></label>
            <label>Contraseña de e.firma<input name="password" type="password" autocomplete="new-password" required></label>
            <label>Número de solicitud, si ya lo tienes<input name="id" spellcheck="false" placeholder="Vacío para una solicitud nueva"></label>
            <button class="primary">Solicitar XML</button>
          </form>
          <p role="status" id="progress"></p>
        </details>
      </section>
    </div>
  </section>
  <p id="error" role="alert" hidden></p>
</main>
<footer class="wrap"><span>Cotejo</span><span>CFDI 3.3 y 4.0</span></footer>
<dialog id="guideDialog">
  <button class="remove" aria-label="Cerrar"><svg><use href="#close"/></svg></button>
  <h2>Guía rápida</h2>
  <h3>1. Carga la factura</h3><p>Usa un PDF con texto seleccionable, el XML timbrado o ambos. Si el PDF es un escaneo, usa «Capturar datos».</p>
  <h3>2. Compara los datos</h3><p>Las filas ámbar indican diferencias. «Sin dato» significa que un valor no se pudo leer. Revisa los RFC y el total, especialmente cuando el PDF no identifica al emisor.</p>
  <h3>3. Consulta al SAT</h3><p>El SAT informa el estado para el folio, los RFC y el total consultados. La vigencia por sí sola no comprueba las fechas ni autentica todo el PDF.</p>
  <h3>4. Recupera el original si lo necesitas</h3><p>Abre «Recuperar XML con e.firma» aun si el total impreso impidió encontrar el comprobante. Conserva el número para revisar la solicitud después. Cuando el XML esté listo, podrás compararlo y guardarlo.</p>
</dialog>
<dialog id="liveDialog">
  <button class="remove" aria-label="Cerrar"><svg><use href="#close"/></svg></button>
  <h2>Consulta real al SAT</h2>
  <p>Se consultó un comprobante personal. Sus datos permanecen ocultos durante la presentación.</p>
  <div id="liveResult"></div>
</dialog>
<div id="busy" hidden role="status"><span></span><b></b></div>
</body></html>
