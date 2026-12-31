<?php
declare(strict_types=1);

/** Lee texto impreso sin enviar el PDF a Internet. Los escaneos requieren captura manual. */
final class Pdf
{
    public static function read(string $file): array
    {
        if (file_get_contents($file, false, null, 0, 5) !== '%PDF-') {
            throw new DomainException('Selecciona un archivo PDF válido.');
        }
        $binary = getenv('COTEJO_PDF') ?: 'pdftotext';
        $output = tempnam(sys_get_temp_dir(), 'cfdi');
        try {
            // El arreglo de argumentos evita que el intérprete de comandos procese nombres de archivo.
            $process = @proc_open([$binary, '-layout', '-enc', 'UTF-8', '-l', '15', $file, $output],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes,
                null, ['SystemRoot' => getenv('SystemRoot') ?: '', 'PATH' => getenv('PATH') ?: '',
                    'TEMP' => sys_get_temp_dir(), 'TMP' => sys_get_temp_dir()],
                ['bypass_shell' => true, 'create_no_window' => true]);
            if (!is_resource($process)) {
                throw new RuntimeException('No se encontró Poppler. Revisa la instalación de pdftotext.');
            }
            fclose($pipes[0]);
            $limit = microtime(true) + 9;
            do {
                usleep(20000);
                $status = proc_get_status($process);
                if (microtime(true) > $limit) {
                    proc_terminate($process);
                    break;
                }
            } while ($status['running']);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
            if ($status['exitcode'] !== 0 || filesize($output) > 2000000) {
                throw new DomainException('No se pudo leer el PDF. Prueba con una copia sin contraseña y con texto.');
            }
            $text = file_get_contents($output);
            return self::extract($text);
        } finally {
            @unlink($output);
        }
    }

    /** Solo proponemos los campos que tienen una etiqueta o un patrón reconocible. */
    public static function extract(string $text): array
    {
        $text = strtr(mb_strtoupper($text, 'UTF-8'), [
            'Á'=>'A', 'É'=>'E', 'Í'=>'I', 'Ó'=>'O', 'Ú'=>'U', "\u{00A0}"=>' ', "\r"=>'',
        ]);
        $text = preg_replace('/\bR\s*\.?\s*F\s*\.?\s*C\.?(?![A-Z])/u', 'RFC', $text);
        $first = static function (string $pattern) use ($text): string {
            return preg_match('~' . $pattern . '~mu', $text, $match) ? trim($match[1]) : '';
        };
        $uuid = Invoice::UUID;
        $rfc = Invoice::RFC;
        $sep = '[\h:.-]*';
        $date = '((?:\d{4}-\d{2}-\d{2}|\d{2}[/-]\d{2}[/-]\d{4})(?:[T ]\d{2}:\d{2}(?::\d{2})?)?)';
        $amount = '[\h:]*' . '(?:MXN\h*)?\$?\h*([0-9][0-9,]*(?:\.[0-9]+)?)(?![0-9.,])';
        $values = [];
        $values['uuid'] = $first("(?:FOLIO FISCAL|UUID)$sep\\s*($uuid)\\b");
        preg_match_all("~\\b$uuid\\b~u", $text, $ids);
        if (!$values['uuid'] && count(array_unique($ids[0])) === 1) {
            $values['uuid'] = $ids[0][0];
        }
        $values['issuer'] = $first("(?:RFC\\h*(?:DEL?\\h+)?EMISOR|EMISOR\\h*:?\\h*RFC)$sep($rfc)\\b");
        $values['receiver'] = $first("(?:RFC\\h*(?:DEL?\\h+)?RECEPTOR|RECEPTOR\\h*:?\\h*RFC)$sep($rfc)\\b");
        // Algunos recibos imprimen «RFC» dos veces, primero emisor y después receptor.
        preg_match_all("~\\bRFC$sep($rfc)\\b~u", $text, $matches);
        $pair = array_values(array_unique($matches[1]));
        if (count($pair) === 2) {
            if (!$values['issuer']) {
                $values['issuer'] = $values['receiver'] === $pair[0] ? $pair[1] : $pair[0];
            }
            if (!$values['receiver']) {
                $values['receiver'] = $values['issuer'] === $pair[0] ? $pair[1] : $pair[0];
            }
        }
        $values['issued'] = $first("(?:FECHA(?: Y HORA)? (?:DE )?(?:EMISION|EXPEDICION)|EMISION)$sep$date")
            ?: $first("\\bFECHA$sep$date");
        $values['stamped'] = $first("(?:FECHA(?: Y HORA)? (?:DE )?)?(?:CERTIFICACION|TIMBRADO)$sep$date");
        $values['currency'] = $first('\bMONEDA[\h:.-]*([A-Z]{3})\b');
        $values['subtotal'] = $first('\bSUB\h*TOTAL\b' . $amount);
        $values['discount'] = $first('\bDESCUENTOS?\b' . $amount);
        $values['total'] = $first('(?:\bNETO PAGADO|\bTOTAL A PAGAR|\bIMPORTE TOTAL)\b' . $amount)
            ?: $first('(?:^\h*|\h{2,})TOTAL\b' . $amount)
            ?: $first('(?<!SUB )\bTOTAL\b' . $amount);
        $fields = Invoice::clean($values);
        if (!array_filter($fields)) {
            throw new DomainException('No se reconocieron datos fiscales. Si el PDF es una imagen, usa la captura manual o carga el XML.');
        }
        return $fields;
    }
}
