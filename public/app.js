'use strict';

// Los archivos viven en la pestaña. PHP realiza la lectura, las comparaciones y las peticiones al SAT.
const $ = id => document.getElementById(id);
const core = ['uuid', 'issuer', 'receiver', 'total'];
const chosen = {pdf: null, xml: null};
const fields = $('fields');
const signature = $('signature');
let current = {};
let links = [];

function element(tag, text, style = '') {
  const node = document.createElement(tag);
  node.textContent = text;
  node.className = style;
  return node;
}

function error(message) {
  $('error').textContent = message;
  $('error').hidden = !message;
  if (message) $('error').scrollIntoView({block: 'nearest'});
}

async function run(message, operation) {
  if (!$('busy').hidden) return;
  error('');
  $('busy').querySelector('b').textContent = message;
  $('busy').hidden = false;
  document.querySelector('main').inert = true;
  try {
    await operation();
  } catch (e) {
    error(e.message);
  } finally {
    document.querySelector('main').inert = false;
    $('busy').hidden = true;
  }
}

async function api(action, form = new FormData()) {
  form.set('action', action);
  let result;
  try {
    const response = await fetch('api.php', {
      method: 'POST', headers: {'X-Cotejo': '1'}, body: form, signal: AbortSignal.timeout(80000)
    });
    result = await response.json();
  } catch {
    throw new Error('No se obtuvo respuesta. Comprueba que Cotejo siga abierto y vuelve a intentar.');
  }
  if (result.error) throw new Error(result.error);
  return result;
}

function selectFile(type, file) {
  const zone = $(type + 'Zone');
  if (file && !file.name.toLowerCase().endsWith('.' + type)) {
    return error('Elige un archivo .' + type + ' para esta casilla.');
  }
  const limit = type === 'pdf' ? 10 : 5;
  if (file && file.size > limit * 1000000) return error('El máximo es ' + limit + ' MB.');
  error('');
  chosen[type] = file;
  zone.classList.toggle('selected', !!file);
  zone.querySelector('strong').textContent = file ? file.name : 'Agregar ' + type.toUpperCase();
  zone.querySelector('span').textContent = file ? 'Cambiar archivo' : 'o arrástralo aquí';
  zone.querySelector('small').textContent = file ? Math.ceil(file.size/1000) + ' KB' : 'Hasta ' + limit + ' MB';
  zone.querySelector('.remove').hidden = !file;
}

for (const type of ['pdf', 'xml']) {
  const zone = $(type + 'Zone');
  $(type).onchange = e => {
    if (e.target.files.length) selectFile(type, e.target.files[0]);
    e.target.value = '';
  };
  zone.querySelector('.remove').onclick = () => selectFile(type, null);
  zone.ondragover = e => { e.preventDefault(); zone.classList.add('drag'); };
  zone.ondragleave = () => zone.classList.remove('drag');
  zone.ondrop = e => {
    e.preventDefault();
    zone.classList.remove('drag');
    if (e.dataTransfer.files.length === 1) selectFile(type, e.dataTransfer.files[0]);
    else error('Arrastra un solo archivo a cada casilla.');
  };
}

function addDownload(file, name) {
  const anchor = element('a', 'Descargar ' + name, 'link');
  // Descargar como archivo evita interpretar XML aportado por terceros como una página propia.
  anchor.href = URL.createObjectURL(new Blob([file], {type: 'application/octet-stream'}));
  links.push(anchor.href);
  anchor.download = file.name;
  $('fileLinks').append(anchor);
}

function tableOf(rows) {
  const table = document.createElement('table');
  const header = table.createTHead().insertRow();
  const both = current.pdf && current.xml;
  const columns = ['Campo'];
  if (current.pdf) columns.push('PDF');
  if (current.xml) columns.push('XML');
  if (both) columns.push('Comparación');
  for (const label of columns) header.append(element('th', label));
  const body = table.createTBody();
  const labels = {match:'Coincide', different:'Diferente', unknown:'Sin dato', partial:'Fecha parcial'};
  for (const item of rows) {
    const tr = body.insertRow();
    tr.className = item.status;
    tr.append(element('td', item.label));
    for (const [file, value] of [['pdf', item.a], ['xml',item.b]]) {
      if (!current[file]) continue;
      const cell = element('td', value || 'Sin dato');
      cell.dataset.label = file.toUpperCase();
      tr.append(cell);
    }
    if (both) {
      const status = element('td', '', 'status');
      status.append(element('span', labels[item.status], 'badge'));
      tr.append(status);
    }
  }
  $('table').replaceChildren(table);
}

function clearSat() {
  $('sat').hidden = $('recovery').hidden = true;
  $('queryNote').textContent = 'Sin consulta al SAT.';
  $('recovery').open = false;
  $('progress').textContent = '';
  signature.reset();
  updateRequest();
}

function showReview(files, data, example = false, original = false) {
  links.forEach(link => URL.revokeObjectURL(link));
  links = [];
  current = {...files, example};
  const manual = !data;
  const both = files.pdf && files.xml;
  $('home').hidden = true;
  $('review').hidden = false;
  $('comparison').hidden = manual;
  $('review').querySelector('.results').classList.toggle('solo', manual);
  $('source').textContent = example ? 'Ejemplo ficticio' : manual ? 'Captura manual' :
    original ? 'XML recuperado del SAT' : both ? 'PDF + XML' : files.pdf ? 'Solo PDF' : 'Solo XML';
  $('title').textContent = manual ? 'Consulta un comprobante' : 'Revisa los datos';
  $('summary').textContent = manual ? 'Escribe los cuatro datos que aparecen en la factura.' :
    'Agrega el otro archivo para comparar los datos de la factura.';
  if (both) {
    const count = flag => data.rows.filter(row => row.status === flag).length;
    const different = count('different');
    const unknown = count('unknown') + count('partial');
    $('title').textContent = different ? (different === 1 ? 'Hay una diferencia' : 'Hay ' + different + ' diferencias') :
      unknown ? 'Comparación parcial' : 'Los datos coinciden';
    $('summary').textContent = count('match') + ' de ' + data.rows.length + ' campos coinciden.' +
      (unknown ? ' Faltan datos para comparar ' + unknown + '.' : '') +
      (different ? ' Revisa las filas resaltadas antes de aceptar el PDF.' : '');
  }
  $('fileLinks').replaceChildren();
  if (data) tableOf(data.rows);
  if (files.pdf) addDownload(files.pdf, 'PDF');
  if (files.xml) addDownload(files.xml, 'XML');
  $('addBox').hidden = manual || !!both;
  $('addFile').accept = files.pdf ? '.xml' : '.pdf';
  $('addBox').querySelector('span').textContent = files.pdf ? 'Agregar XML' : 'Agregar PDF';
  for (const key of core) {
    fields.elements[key].value = data?.values[key] || '';
    fields.elements[key].readOnly = !!files.xml;
  }
  $('which').textContent = example ? 'El ejemplo es ficticio. Si consultas, se espera «No encontrado». Para ver un caso real, vuelve al inicio.' :
    files.xml ? 'Se consultan los datos del XML. Las fechas se comparan entre los archivos.' :
    manual ? 'La consulta pública no necesita e.firma.' : 'Confirma el orden de los RFC y el total del PDF. Puedes corregir lo necesario para la consulta.';
  clearSat();
  window.scrollTo(0, 0);
}

async function inspect(files, example = false, original = false) {
  const form = new FormData();
  if (files.pdf) form.set('pdf', files.pdf);
  if (files.xml) form.set('xml', files.xml);
  const data = await api('inspect', form);
  showReview(files, data, example, original);
}

$('inspect').onclick = () => run('Leyendo archivos…', () => inspect(chosen));
$('manual').onclick = () => { error(''); showReview({}, null); };
$('reset').onclick = () => location.replace('./');
$('print').onclick = () => window.print();
$('addFile').onchange = event => {
  const file = event.target.files[0];
  event.target.value = '';
  if (file) run('Comparando archivos…', () => inspect({...current, [current.pdf?'xml':'pdf']: file}));
};

async function exampleFile(name) {
  const response = await fetch('example.php?name=' + name);
  if (!response.ok) throw new Error('No se pudo abrir el ejemplo.');
  return new File([await response.blob()], name);
}

for (const button of document.querySelectorAll('[data-example]')) {
  button.onclick = () => run('Comparando archivos…', async () => {
    const pdf = await exampleFile(button.dataset.example + '.pdf');
    const xml = await exampleFile('Invoice.xml');
    await inspect({pdf, xml}, true);
  });
}

function renderSat(target, result) {
  const states = {active:'Vigente', cancelled:'Cancelado', missing:'No encontrado', rejected:'Datos rechazados'};
  target.className = result.kind;
  target.replaceChildren(element('strong', states[result.kind]), element('span', result.code));
  if (result.cancelable) target.append(element('p', result.cancelable));
  if (result.cancellation) target.append(element('p', 'Cancelación · ' + result.cancellation));
  if (result.kind === 'missing') target.append(element('p', 'Revisa el folio, los RFC y el total. Este resultado no demuestra una cancelación.'));
  target.append(element('small', 'Consultado el ' + result.checked + ' · Centro de México'));
  target.hidden = false;
}

$('live').onclick = () => run('Consultando al SAT…', async () => {
  renderSat($('liveResult'), await api('private'));
  $('liveDialog').showModal();
});

fields.oninput = clearSat;
fields.onsubmit = event => {
  event.preventDefault();
  run('Consultando al SAT…', async () => {
    $('sat').hidden = true;
    $('queryNote').textContent = 'Sin consulta confirmada.';
    const params = new FormData(fields);
    const result = await api('lookup', params);
    renderSat($('sat'), result);
    $('queryNote').textContent = 'Consulta con ' + (current.xml ? 'los datos del XML.' :
      'folio ' + params.get('uuid') + ', RFC ' + params.get('issuer') + ' y ' + params.get('receiver') +
      ', total ' + params.get('total') + '.');
    $('recovery').hidden = !['active', 'missing'].includes(result.kind) || current.example;
    $('sat').scrollIntoView({block:'nearest'});
  });
};

// Un folio de solicitud existente se revisa en lugar de crear una descarga duplicada.
function updateRequest() {
  signature.querySelector('button').textContent =
    signature.elements.id.value.trim() ? 'Revisar solicitud' : 'Solicitar XML';
}
signature.elements.id.oninput = updateRequest;
signature.onsubmit = event => {
  event.preventDefault();
  run('Contactando al servicio de descarga…', async () => {
    const form = new FormData(signature);
    for (const [key, value] of new FormData(fields)) form.set(key, value);
    const id = signature.elements.id.value.trim();
    $('progress').textContent = '';
    try {
      if (!id) {
        const result = await api('request', form);
        signature.elements.id.value = result.id;
        updateRequest();
        $('progress').textContent = 'Solicitud aceptada. Copia el número antes de salir. En unos momentos pulsa «Revisar solicitud» con tu contraseña.';
      } else {
        form.set('id', id);
        const response = await api('retrieve', form);
        if (response.pending) {
          $('progress').textContent = 'El SAT sigue preparando el archivo. Conserva el número y revisa más tarde.';
        } else {
          const bytes = Uint8Array.from(atob(response.xml), c => c.charCodeAt(0));
          const xml = new File([bytes], fields.elements.uuid.value + '.xml', {type:'application/xml'});
          const verified = $('sat').cloneNode(true);
          await inspect({pdf: current.pdf, xml}, false, true);
          $('summary').append(' Ya puedes descargar el XML original.');
          if (core.every(key => fields.elements[key].value === form.get(key))) {
            $('sat').replaceWith(verified);
            $('queryNote').textContent = 'Consulta con los datos del XML.';
          } else {
            $('summary').append(' Consulta de nuevo con los datos del XML.');
          }
        }
      }
    } finally {
      signature.elements.password.value = '';
      form.delete('password');
    }
    if ($('progress').textContent) $('progress').scrollIntoView({block:'nearest'});
  });
};
$('help').onclick = () => $('guideDialog').showModal();
for (const dialog of document.querySelectorAll('dialog')) {
  dialog.querySelector('button').onclick = () => dialog.close();
}
