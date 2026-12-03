<?php

namespace App\Support\Rdap;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * RDAP-Abfrage über den IANA-Bootstrap. Einige Registries (z. B. DENIC für .de)
 * veröffentlichen kein Ablaufdatum – dann liefert lookup() expiration = null.
 */
class RdapClient
{
    private const BOOTSTRAP = 'https://data.iana.org/rdap/dns.json';

    private const IP_REDIRECTOR = 'https://rdap.org/ip/';

    public function serverFor(string $domain): ?string
    {
        $map = Cache::remember('rdap.bootstrap', now()->addDay(), function () {
            $json = Http::timeout(15)->get(self::BOOTSTRAP)->throw()->json();
            $map = [];
            foreach ($json['services'] ?? [] as [$tlds, $urls]) {
                $url = collect($urls)->first(fn ($u) => str_starts_with($u, 'https://')) ?? $urls[0] ?? null;
                foreach ($tlds as $tld) {
                    $map[strtolower($tld)] = $url;
                }
            }

            return $map;
        });

        // längstes passendes Suffix (z. B. „co.uk“ vor „uk“)
        $labels = explode('.', strtolower($domain));
        for ($i = 1; $i < count($labels); $i++) {
            $suffix = implode('.', array_slice($labels, $i));
            if (isset($map[$suffix])) {
                return rtrim($map[$suffix], '/').'/';
            }
        }

        return null;
    }

    /** @return array{expiration:?string, registration:?string, registrar:?string, status:list<string>, server:string}|null */
    public function lookup(string $domain): ?array
    {
        $server = $this->serverFor($domain);
        if ($server === null) {
            return null;
        }

        $response = Http::timeout(15)->accept('application/rdap+json')->get($server.'domain/'.$domain);
        if ($response->status() === 404) {
            throw new RuntimeException('Domain bei der Registry nicht gefunden (RDAP 404).');
        }
        $response->throw();
        $data = $response->json();

        $events = collect($data['events'] ?? [])->mapWithKeys(fn ($e) => [$e['eventAction'] ?? '' => $e['eventDate'] ?? null]);
        $registrar = collect($data['entities'] ?? [])
            ->first(fn ($e) => in_array('registrar', $e['roles'] ?? [], true));
        $registrarName = null;
        foreach ($registrar['vcardArray'][1] ?? [] as $field) {
            if (($field[0] ?? null) === 'fn') {
                $registrarName = $field[3] ?? null;
            }
        }

        return [
            'expiration' => $events['expiration'] ?? null,
            'registration' => $events['registration'] ?? null,
            'registrar' => $registrarName,
            'status' => array_values($data['status'] ?? []),
            'server' => $server,
        ];
    }

    /**
     * Netzblock einer IP-Adresse bei der zuständigen Registry (RIPE, ARIN …) über den
     * rdap.org-Redirector: Netzname, Bereich, Land und Abuse-Kontakt.
     *
     * @return array{name:?string, handle:?string, range:?string, country:?string, abuse:?string, registry:?string}|null
     */
    public function ip(string $ip): ?array
    {
        $response = Http::timeout(15)->accept('application/rdap+json')->get(self::IP_REDIRECTOR.$ip);
        if ($response->status() === 404) {
            return null;
        }
        $data = $response->throw()->json();

        $range = isset($data['startAddress'], $data['endAddress']) ? $data['startAddress'].' – '.$data['endAddress'] : null;
        if ($cidr = $data['cidr0_cidrs'][0] ?? null) {
            $range = ($cidr['v4prefix'] ?? $cidr['v6prefix'] ?? '').'/'.($cidr['length'] ?? '');
        }

        return [
            'name' => $data['name'] ?? null,
            'handle' => $data['handle'] ?? null,
            'range' => $range,
            'country' => isset($data['country']) ? strtoupper($data['country']) : null,
            'abuse' => self::abuseMail($data['entities'] ?? []),
            'registry' => isset($data['port43']) ? preg_replace('/^whois\./', '', (string) $data['port43']) : null,
        ];
    }

    /** E-Mail der Entität mit Rolle „abuse“ (auch verschachtelt, wie bei ARIN). */
    private static function abuseMail(array $entities): ?string
    {
        foreach ($entities as $entity) {
            if (in_array('abuse', $entity['roles'] ?? [], true)) {
                foreach ($entity['vcardArray'][1] ?? [] as $field) {
                    if (($field[0] ?? null) === 'email' && is_string($field[3] ?? null)) {
                        return $field[3];
                    }
                }
            }
            if ($nested = self::abuseMail($entity['entities'] ?? [])) {
                return $nested;
            }
        }

        return null;
    }
}
