<?php
declare(strict_types=1);

/** Modelo compartido por la lectura del PDF, el CFDI y la captura manual. */
final class Invoice
{
    public const LABELS = [
        'uuid' => 'Folio fiscal (UUID)', 'issuer' => 'RFC del emisor', 'receiver' => 'RFC del receptor',
        'issued' => 'Fecha de emisión', 'stamped' => 'Fecha de timbrado', 'currency' => 'Moneda',
        'subtotal' => 'Subtotal', 'discount' => 'Descuento', 'total' => 'Total',
    ];
    public const RFC = '[A-ZÑ&]{3,4}[0-9]{6}[A-Z0-9]{3}';
    public const UUID = '[A-F0-9]{8}(?:-[A-F0-9]{4}){3}-[A-F0-9]{12}';
    public const CORE = ['uuid', 'issuer', 'receiver', 'total'];
    public const MONEY = ['subtotal', 'discount', 'total'];

    /** Mantiene el importe como texto para comparar los centavos sin redondeos binarios. */
    public static function amount(string $value): string
    {
        $value = trim($value);
        if (!preg_match('/^(?:[0-9]{1,18}|[0-9]{1,3}(?:,[0-9]{3}){1,5})(?:\.[0-9]{1,6})?$/D', $value)) {
            return '';
        }
        [$units, $fraction] = array_pad(explode('.', str_replace(',', '', $value)), 2, '');
        $units = ltrim($units, '0') ?: '0';
        return $units . '.' . str_pad(rtrim($fraction, '0'), 2, '0');
    }

    public static function timestamp(string $value): string
    {
        $value = str_replace('T', ' ', trim($value));
        foreach (['Y-m-d H:i:s', 'd/m/Y H:i:s', 'd-m-Y H:i:s', 'Y-m-d H:i', 'd/m/Y H:i',
            'Y-m-d', 'd/m/Y', 'd-m-Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!' . $format, $value);
            if ($date && $date->format($format) === $value) {
                $output = str_contains($format, 's') ? 'Y-m-d H:i:s' :
                    (str_contains($format, 'i') ? 'Y-m-d H:i' : 'Y-m-d');
                return $date->format($output);
            }
        }
        return '';
    }

    public static function clean(array $values): array
    {
        $result = [];
        foreach (self::LABELS as $key => $label) {
            $v = $values[$key] ?? '';
            $v = is_string($v) && strlen($v) < 80 ? mb_strtoupper(trim($v), 'UTF-8') : '';
            $result[$key] = match ($key) {
                'issuer', 'receiver' => preg_match('/^' . self::RFC . '$/uD', $v) ? $v : '',
                'uuid' => preg_match('/^' . self::UUID . '$/D', $v) ? $v : '',
                'currency' => preg_match('/^[A-Z]{3}$/D', $v) ? $v : '',
                'issued', 'stamped' => self::timestamp($v),
                default => self::amount($v),
            };
        }
        return $result;
    }

    public static function forLookup(array $values): array
    {
        $data = self::clean($values);
        foreach (self::CORE as $key) {
            if ($data[$key] === '') {
                throw new DomainException('Revisa el campo «' . self::LABELS[$key] . '» antes de consultar.');
            }
        }
        return array_intersect_key($data, array_flip(self::CORE));
    }

    /** Acepta prefijos XML arbitrarios, pero exige la estructura y los espacios de nombres del SAT. */
    public static function xml(string $xml): array
    {
        $doc = new DOMDocument();
        if ($xml === '' || strlen($xml) > 5000000 || str_contains($xml, "\0")
            || stripos($xml, '<!DOCTYPE') !== false || !@$doc->loadXML($xml, LIBXML_NONET) || $doc->doctype) {
            throw new DomainException('El archivo XML está dañado o no se puede leer de forma segura.');
        }
        $root = $doc->documentElement;
        $ns = ['3.3' => 'http://www.sat.gob.mx/cfd/3', '4.0' => 'http://www.sat.gob.mx/cfd/4'];
        $version = $root->getAttribute('Version');
        if ($root->localName !== 'Comprobante' || !isset($ns[$version]) || $root->namespaceURI !== $ns[$version]) {
            throw new DomainException('Selecciona el XML de un CFDI 3.3 o 4.0.');
        }
        $path = new DOMXPath($doc);
        $path->registerNamespace('c', $ns[$version]);
        $path->registerNamespace('t', 'http://www.sat.gob.mx/TimbreFiscalDigital');
        $one = static function (string $query) use ($path): DOMElement {
            $nodes = $path->query('/c:Comprobante/' . $query, null, false);
            if ($nodes->length !== 1) {
                throw new DomainException('Se requiere un único emisor, receptor y timbre fiscal dentro del CFDI.');
            }
            return $nodes->item(0);
        };
        $stamp = $one('c:Complemento/t:TimbreFiscalDigital');
        $values = self::clean([
            'uuid' => $stamp->getAttribute('UUID'),
            'issuer' => $one('c:Emisor')->getAttribute('Rfc'),
            'receiver' => $one('c:Receptor')->getAttribute('Rfc'),
            'issued' => $root->getAttribute('Fecha'), 'stamped' => $stamp->getAttribute('FechaTimbrado'),
            'currency' => $root->getAttribute('Moneda'), 'subtotal' => $root->getAttribute('SubTotal'),
            'discount' => $root->getAttribute('Descuento'), 'total' => $root->getAttribute('Total'),
        ]);
        foreach (self::LABELS as $key => $label) {
            if ($key === 'discount' && !$root->hasAttribute('Descuento')) {
                continue;
            }
            if ($values[$key] === '' || (in_array($key, ['issued', 'stamped'], true) && strlen($values[$key]) !== 19)) {
                throw new DomainException("Falta un valor válido en el XML para «$label».");
            }
        }
        return $values;
    }

    public static function compare(?array $pdf, ?array $xml): array
    {
        $rows = [];
        foreach (self::LABELS as $key => $label) {
            $a = $pdf[$key] ?? '';
            $b = $xml[$key] ?? '';
            if ($key === 'discount' && $a === '' && $b === '') {
                continue;
            }
            $status = match (true) {
                !$pdf || !$xml => 'single',
                $a === '' || $b === '' => 'unknown',
                $a === $b => 'match',
                in_array($key, ['issued', 'stamped'], true) && str_starts_with($b, $a) => 'partial',
                default => 'different',
            };
            $rows[] = compact('key', 'label', 'a', 'b', 'status');
        }
        return $rows;
    }
}
