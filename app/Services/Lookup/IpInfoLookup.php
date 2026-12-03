<?php

namespace App\Services\Lookup;

use App\Support\Dns\DnsException;
use App\Support\Dns\DnsResolver;
use App\Support\Dns\NameserverProbe;
use App\Support\Rdap\RdapClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Locale;
use Throwable;

/**
 * IP-Info: Standort, Provider (ASN), Netzblock mit Abuse-Kontakt und Reverse DNS einer IP-Adresse
 * (oder aller Adressen eines Hostnamens; ohne Eingabe die eigene Adresse).
 * Geodaten von ipinfo.io (ohne Schlüssel nutzbar, optional IPINFO_TOKEN), Netzblock per RDAP.
 * Antworten werden einen Tag zwischengespeichert, um das freie Kontingent zu schonen.
 */
class IpInfoLookup
{
    /** Höchstens so viele Adressen eines Hostnamens werden nachgeschlagen. */
    public const MAX_IPS = 6;

    public function __construct(
        private readonly NameserverProbe $probe,
        private readonly RdapClient $rdap,
    ) {}

    /**
     * @return array{query:string, own:bool, error:?string, total?:int, ips:list<array>}
     */
    public function lookup(?string $input, ?string $clientIp): array
    {
        $own = $input === null || $input === '';
        $query = $own ? (string) $clientIp : $input;
        $dns = $this->probe->configured();

        if (filter_var($query, FILTER_VALIDATE_IP)) {
            $ips = [$query];
        } else {
            try {
                $ips = $dns->ips($query);
            } catch (DnsException $e) {
                return ['query' => $query, 'own' => false, 'error' => DnsLookup::shortError($e), 'ips' => []];
            }
            if ($ips === []) {
                return ['query' => $query, 'own' => false, 'error' => "Zu {$query} wurden keine IP-Adressen gefunden.", 'ips' => []];
            }
        }

        return [
            'query' => $query,
            'own' => $own,
            'error' => null,
            'total' => count($ips),
            'ips' => array_map(fn (string $ip) => $this->ip($dns, $ip), array_slice($ips, 0, self::MAX_IPS)),
        ];
    }

    private function ip(DnsResolver $dns, string $ip): array
    {
        $public = (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE);
        [$ptr, $fcrdns] = $this->reverse($dns, $ip);

        return [
            'ip' => $ip,
            'version' => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ? 6 : 4,
            'public' => $public,
            'ptr' => $ptr,
            'fcrdns' => $fcrdns,
            'geo' => $public ? $this->geo($ip) : null,
            'network' => $public ? $this->network($ip) : null,
        ];
    }

    /** @return array{0:list<string>, 1:?bool} PTR-Namen und ob einer davon wieder auf die IP zeigt */
    private function reverse(DnsResolver $dns, string $ip): array
    {
        try {
            $ptrs = $dns->ptr($ip);
        } catch (DnsException) {
            return [[], null];
        }

        foreach ($ptrs as $ptr) {
            try {
                $back = array_map(fn ($b) => @inet_pton($b), $dns->ips($ptr));
            } catch (DnsException) {
                continue;
            }
            if (in_array(inet_pton($ip), $back, true)) {
                return [$ptrs, true];
            }
        }

        return [$ptrs, $ptrs === [] ? null : false];
    }

    /** Standort und Provider laut ipinfo.io, null wenn nicht abrufbar. */
    private function geo(string $ip): ?array
    {
        return Cache::remember("ipinfo.geo.{$ip}", now()->addDay(), function () use ($ip) {
            try {
                $request = Http::timeout(10)->acceptJson();
                if ($token = config('services.ipinfo.token')) {
                    $request = $request->withToken($token);
                }
                $data = $request->get("https://ipinfo.io/{$ip}/json")->throw()->json();
            } catch (Throwable) {
                return null;
            }
            if (! is_array($data) || ! empty($data['bogon'])) {
                return null;
            }

            [$lat, $lng] = array_map('floatval', explode(',', (string) ($data['loc'] ?? '')) + [null, null]);
            preg_match('/^(AS\d+)\s*(.*)$/', (string) ($data['org'] ?? ''), $org);
            $country = isset($data['country']) ? strtoupper((string) $data['country']) : null;

            return [
                'city' => $data['city'] ?? null,
                'postal' => $data['postal'] ?? null,
                'region' => $data['region'] ?? null,
                'country' => $country,
                'country_name' => $country ? (Locale::getDisplayRegion('-'.$country, 'de') ?: $country) : null,
                'lat' => isset($data['loc']) ? $lat : null,
                'lng' => isset($data['loc']) ? $lng : null,
                'timezone' => $data['timezone'] ?? null,
                'asn' => $org[1] ?? null,
                'org' => ($org[2] ?? '') !== '' ? $org[2] : ($data['org'] ?? null),
                'anycast' => (bool) ($data['anycast'] ?? false),
            ];
        });
    }

    /** Netzblock laut RDAP, null wenn nicht abrufbar. */
    private function network(string $ip): ?array
    {
        return Cache::remember("ipinfo.rdap.{$ip}", now()->addDay(), function () use ($ip) {
            try {
                return $this->rdap->ip($ip);
            } catch (Throwable) {
                return null;
            }
        });
    }
}
