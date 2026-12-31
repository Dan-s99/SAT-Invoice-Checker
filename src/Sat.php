<?php
declare(strict_types=1);

/** Consulta pública de un solo comprobante. El PDF y el XML se quedan en el equipo. */
final class Sat
{
    private const URL = 'https://consultaqr.facturaelectronica.sat.gob.mx/ConsultaCFDIService.svc';
    private const NS = 'http://tempuri.org/';

    public static function envelope(array $data): string
    {
        // SOAP espera una cadena de parámetros dentro de XML. Se escapa una sola vez.
        $query = '?re=' . $data['issuer'] . '&rr=' . $data['receiver']
            . '&tt=' . $data['total'] . '&id=' . $data['uuid'];
        $escaped = htmlspecialchars($query, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        return '<?xml version="1.0" encoding="utf-8"?>'
            . '<s:Envelope xmlns:s="http://schemas.xmlsoap.org/soap/envelope/">'
            . '<s:Body><Consulta xmlns="' . self::NS . '"><expresionImpresa>'
            . $escaped . '</expresionImpresa></Consulta></s:Body></s:Envelope>';
    }

    public static function lookup(array $data): array
    {
        if (!extension_loaded('curl')) {
            throw new RuntimeException('Abre la aplicación con Start.cmd para activar la conexión al SAT.');
        }
        $curl = curl_init(self::URL);
        $options = [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => self::envelope($data),
            CURLOPT_HTTPHEADER => [
                'Content-Type: text/xml; charset=utf-8',
                'SOAPAction: "http://tempuri.org/IConsultaCFDIService/Consulta"',
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 16,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            $options[CURLOPT_SSL_OPTIONS] = CURLSSLOPT_NATIVE_CA;
        }
        curl_setopt_array($curl, $options);
        $body = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        if (!is_string($body) || $status !== 200) {
            $detail = $status ? "HTTP $status" : 'conexión ' . curl_errno($curl);
            throw new RuntimeException("No se pudo consultar el SAT ($detail). Reintenta en unos minutos.");
        }
        return self::parse($body);
    }

    public static function parse(string $body): array
    {
        $invalid = 'No se pudo interpretar la respuesta del SAT. Vuelve a consultar.';
        $doc = new DOMDocument();
        if ($body === '' || strlen($body) > 100000 || stripos($body, '<!DOCTYPE') !== false
            || !@$doc->loadXML($body, LIBXML_NONET) || $doc->doctype) {
            throw new RuntimeException($invalid);
        }
        $xpath = new DOMXPath($doc);
        $xpath->registerNamespace('s', 'http://schemas.xmlsoap.org/soap/envelope/');
        $xpath->registerNamespace('t', self::NS);
        $node = $xpath->query('/s:Envelope/s:Body/t:ConsultaResponse/t:ConsultaResult')->item(0);
        if (!$node) {
            throw new RuntimeException($invalid);
        }
        $get = static fn(string $name): string => trim($xpath->evaluate(
            'string(./*[local-name()="' . $name . '"])', $node
        ));
        $code = $get('CodigoEstatus');
        $state = $get('Estado');
        // Un error de red o un rechazo de formato nunca son evidencia de cancelación.
        $kind = match (true) {
            preg_match('/^S\s*-/i', $code) && strcasecmp($state, 'Vigente') === 0 => 'active',
            preg_match('/^S\s*-/i', $code) && strcasecmp($state, 'Cancelado') === 0 => 'cancelled',
            preg_match('/^N\s*-\s*602\b/i', $code) === 1 => 'missing',
            preg_match('/^N\s*-\s*601\b/i', $code) === 1 => 'rejected',
            default => throw new RuntimeException($invalid),
        };
        return [
            'kind' => $kind, 'code' => $code, 'state' => $state,
            'cancelable' => $get('EsCancelable'), 'cancellation' => $get('EstatusCancelacion'),
            'checked' => date('d/m/Y H:i:s'),
        ];
    }
}
