<?php
declare(strict_types=1);

// Pruebas locales y repetibles. No requieren internet, e.firma ni archivos personales.
$root = dirname(__DIR__);
foreach (['Invoice', 'Pdf', 'Sat', 'Recovery'] as $class) {
    require_once "$root/src/$class.php";
}

$count = 0;
function test(string $description, bool $ok): void
{
    global $count;
    if (!$ok) {
        fwrite(STDERR, "FALLÓ | $description\n");
        exit(1);
    }
    echo "OK | $description\n";
    ++$count;
}

function rejects(callable $function): bool
{
    try {
        $function();
    } catch (DomainException | RuntimeException) {
        return true;
    }
    return false;
}

$source = file_get_contents("$root/examples/Invoice.xml");
$xml = Invoice::xml($source);
$pdf = Pdf::read("$root/examples/Invoice.pdf");
$altered = Pdf::read("$root/examples/Mismatch.pdf");
$rows = Invoice::compare($pdf, $xml);
test('PDF y XML de ejemplo coinciden en los ocho campos', count($rows) === 8
    && array_unique(array_column($rows, 'status')) === ['match']);
$bad = array_filter(Invoice::compare($altered, $xml), fn($row) => $row['status'] === 'different');
test('El PDF alterado difiere solo en emisión y total', array_column($bad, 'key') === ['issued','total']);
test('No se confunden un subtotal y un total', Pdf::extract('Subtotal: $8,500.00')['total'] === '');
test('PDF sin texto legible', rejects(fn() => Pdf::extract('')));
test('Se conserva la precisión de seis decimales', Invoice::amount('3,912.000001') === '3912.000001');
test('No se aceptan importes ambiguos', Invoice::amount('3,14') === '' && Invoice::amount('-50') === '');
test('Lectura de días y meses', Invoice::timestamp('16/04/2026') === '2026-04-16');
test('Fecha imposible descartada', Invoice::timestamp('2026-02-29') === '');
$short = Pdf::extract("Fecha de emisión: 15/09/2026\nNeto pagado $1,450.00");
$statuses = array_column(Invoice::compare($short, $xml), 'status', 'key');
test('Una fecha sin hora no equivale a la fecha completa', $statuses['issued'] === 'partial');
test('Distingue dato ausente y discrepancia', $statuses['issuer'] === 'unknown' && $statuses['total'] === 'match');
test('No compara si falta el XML', array_unique(array_column(Invoice::compare($pdf,null),'status')) === ['single']);
test('Acepta un prefijo XML distinto', Invoice::xml(str_replace(['cfdi:', 'xmlns:cfdi'], ['x:', 'xmlns:x'], $source)) === $xml);
test('Admite CFDI 3.3', Invoice::xml(str_replace(['cfd/4','Version="4.0"'], ['cfd/3','Version="3.3"'], $source)) === $xml);
test('No acepta un XML cualquiera', rejects(fn() => Invoice::xml('<Factura/>')));
test('No acepta XML sin timbre', rejects(fn() => Invoice::xml(str_replace('TimbreFiscalDigital ', 'Otro ', $source))));
test('No expande entidades externas', rejects(fn() => Invoice::xml('<!DOCTYPE data SYSTEM "invalid"><data/>')));
test('Rechaza un folio incompleto', rejects(fn() => Invoice::forLookup(['uuid' => 'ABC'] + $xml)));
test('Conserva el RFC con ampersand', str_contains(Sat::envelope(Invoice::forLookup(
    ['issuer' => 'A&B010101AA0'] + $xml
)), 'A&amp;B010101AA0&amp;rr='));
test('Solo cuatro campos salen al consultar', count(Invoice::forLookup($xml)) === 4
    && !str_contains(Sat::envelope($xml), '2026-09'));

// Respuestas de prueba deliberadamente reducidas al contrato que interpreta la aplicación.
function response(string $code, string $state): string
{
    return '<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/"><s:Body>'
        . '<ConsultaResponse xmlns="http://tempuri.org/"><ConsultaResult><CodigoEstatus>'
        . $code . '</CodigoEstatus><Estado>' . $state
        . '</Estado></ConsultaResult></ConsultaResponse></s:Body></s:Envelope>';
}
foreach ([
    ['S - Correcto','Vigente','active'], ['S - Correcto','Cancelado','cancelled'],
    ['N - 602: Sin registro','No Encontrado','missing'], ['N - 601: Formato','', 'rejected']
] as [$code,$state,$kind]) {
    test("Respuesta SAT · $kind", Sat::parse(response($code, $state))['kind'] === $kind);
}
test('Un error de servicio no significa cancelación', rejects(fn() => Sat::parse('<html>Fallo</html>')));
test('Una respuesta contradictoria no acredita vigencia', rejects(fn() => Sat::parse(response('?', 'Vigente'))));
require_once "phar://$root/lib/download.phar/autoload.php";
test('La dependencia para descarga está disponible', class_exists(PhpCfdi\SatWsDescargaMasiva\Service::class));
test('Se rechaza la e.firma inválida antes de solicitar el XML',
    rejects(fn() => new Recovery('not a certificate', 'not a key', 'invalid', $xml)));
echo "\n$count pruebas superadas.\n";
