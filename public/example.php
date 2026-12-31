<?php
// Únicamente se sirven las tres muestras sintéticas.
$name = $_GET['name'] ?? '';
if (!in_array($name, ['Invoice.pdf', 'Mismatch.pdf', 'Invoice.xml'], true)) {
    http_response_code(404);
    exit;
}
header('Content-Type: ' . (str_ends_with($name, '.pdf') ? 'application/pdf' : 'application/xml'));
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: attachment; filename="' . $name . '"');
readfile(__DIR__ . '/../examples/' . $name);
