<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Invoice.php';
require_once __DIR__ . '/../src/Pdf.php';
require_once __DIR__ . '/../src/Sat.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

// Rechaza llamadas de otra web, incluso si conoce el puerto local.
$local = '127.0.0.1:' . $_SERVER['SERVER_PORT'];
if ($_SERVER['REMOTE_ADDR'] !== '127.0.0.1' || $_SERVER['HTTP_HOST'] !== $local
    || $_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_COTEJO'] ?? '') !== '1'
    || (isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN'] !== "http://$local")) {
    http_response_code(403);
    exit('{"error":"Usa la aplicación local para realizar esta operación."}');
}

function answer(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function upload(string $field, int $limit, bool $required = false): ?string
{
    $file = $_FILES[$field] ?? null;
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        if ($required) {
            throw new DomainException('Selecciona el certificado y la llave privada de la e.firma.');
        }
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])
        || !$file['size'] || $file['size'] > $limit) {
        throw new DomainException('Archivo vacío, incompleto o demasiado grande. El máximo es 10 MB por PDF y 5 MB por XML.');
    }
    return $file['tmp_name'];
}

try {
    $action = $_POST['action'] ?? '';
    if ($action === 'inspect') {
        $pdfFile = upload('pdf', 10000000);
        $xmlFile = upload('xml', 5000000);
        if (!$pdfFile && !$xmlFile) {
            throw new DomainException('Elige un PDF, un XML o ambos archivos.');
        }
        $pdf = $pdfFile ? Pdf::read($pdfFile) : null;
        $xml = $xmlFile ? Invoice::xml(file_get_contents($xmlFile)) : null;
        answer(['rows' => Invoice::compare($pdf, $xml), 'values' => $xml ?? $pdf]);
    }

    // El ejemplo personal devuelve únicamente la respuesta de estado, jamás sus parámetros.
    if ($action === 'private') {
        $sample = json_decode(getenv('COTEJO_SAMPLE') ?: 'null', true);
        if (!is_array($sample)) {
            throw new DomainException('Este ejemplo solo está disponible en el perfil original de Windows.');
        }
        answer(Sat::lookup(Invoice::forLookup($sample)));
    }

    $invoice = Invoice::forLookup($_POST);
    if ($action === 'lookup') {
        answer(Sat::lookup($invoice));
    }
    if (in_array($action, ['request', 'retrieve'], true)) {
        $cert = upload('cert', 100000, true);
        $key = upload('key', 100000, true);
        require_once 'phar://' . dirname(__DIR__) . '/lib/download.phar/autoload.php';
        require_once __DIR__ . '/../src/Recovery.php';
        $recovery = new Recovery(file_get_contents($cert), file_get_contents($key), $_POST['password'] ?? '', $invoice);
        unset($_POST['password']);
        if ($action === 'request') {
            answer(['id' => $recovery->request($invoice['uuid'])]);
        }
        $id = $_POST['id'] ?? '';
        if (!is_string($id) || !preg_match('/^[a-zA-Z0-9_-]{8,100}$/D', $id)) {
            throw new DomainException('Revisa el número de solicitud que te entregó el SAT.');
        }
        $xml = $recovery->retrieve($id, $invoice['uuid']);
        if ($xml === null) {
            answer(['pending' => true]);
        }
        $original = Invoice::xml($xml);
        if ($original['uuid'] !== $invoice['uuid']) {
            throw new DomainException('El XML recuperado pertenece a otro folio.');
        }
        answer(['xml' => base64_encode($xml)]);
    }
    answer(['error' => 'Acción desconocida.'], 400);
} catch (DomainException $e) {
    answer(['error' => $e->getMessage()], 422);
} catch (Throwable $e) {
    // Nunca trasladamos al navegador el XML firmado, el token ni la traza de una excepción.
    $safe = get_class($e) === RuntimeException && in_array(basename($e->getFile()), ['Sat.php','Pdf.php'], true);
    answer(['error' => $safe ? $e->getMessage() :
        'No se completó la operación. Revisa la conexión y los archivos, y vuelve a intentarlo.'], 502);
}
