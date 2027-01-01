<?php

namespace App\Support;

/**
 * Löst aus kopierten Adressen wie https://beispiel.de/pfad den Hostnamen heraus.
 * Was sich nicht deuten lässt, bleibt unverändert und scheitert an der Validierung des Feldes.
 */
class HostInput
{
    /** Hostname oder IP-Adresse ohne Protokoll, Anmeldedaten, Port und Pfad. */
    public static function host(?string $input): string
    {
        $input = preg_replace('/^[\s\p{Z}\p{Cf}]+|[\s\p{Z}\p{Cf}]+$/u', '', (string) $input) ?? trim((string) $input);

        if (! preg_match('~^(?:(?:[a-z][a-z0-9+.-]*:)?//(?:[^/?#@\s]*@)?)?(\[[0-9a-f:.]+\]|[^/?#@:\s\[\]]+)(?::\d{1,5})?(?:[/?#].*)?$~isu', $input, $match)) {
            return $input;
        }

        $host = trim($match[1], '[]');

        // 192.0.2.0/24 ist ein Netz und keine Adresse mit Pfad
        if (filter_var($host, FILTER_VALIDATE_IP) && preg_match('~^[^/]+/\d+$~', $input)) {
            return $input;
        }

        return $host;
    }

    /**
     * Wie host(), für Felder, die eine Domain erwarten: Bei einer kopierten Webadresse
     * fällt auch das „www.“ weg. Ein eingetipptes www.beispiel.de bleibt erhalten.
     */
    public static function domain(?string $input): string
    {
        $host = self::host($input);

        return str_contains((string) $input, '//') ? (preg_replace('/^www\.(?=[^.]+\.[^.])/iu', '', $host) ?? $host) : $host;
    }
}
