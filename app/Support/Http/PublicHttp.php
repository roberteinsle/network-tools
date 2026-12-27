<?php

namespace App\Support\Http;

use App\Support\Dns\DnsResolver;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * HTTP-Abrufe, deren Ziel eine überwachte (fremde) Domain bestimmt. Interne Adressen werden nie
 * aufgerufen, auch nicht nach Weiterleitungen: Der Name wird hier aufgelöst und geprüft, und die
 * Verbindung geht genau an die geprüften Adressen (kein zweites, anderes DNS-Ergebnis möglich).
 */
final class PublicHttp
{
    public function __construct(private readonly DnsResolver $dns) {}

    public static function isPublicIp(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP) !== false && ! IpUtils::isPrivateIp($ip);
    }

    /**
     * Ein einzelner GET ohne Weiterleitungen.
     *
     * @throws BlockedAddressException
     */
    public function get(string $url, ?PendingRequest $request = null): Response
    {
        $uri = new Uri($url);
        $host = rtrim(trim($uri->getHost(), '[]'), '.');
        if (! in_array($uri->getScheme(), ['http', 'https'], true) || $host === '' || $uri->getUserInfo() !== '') {
            throw new BlockedAddressException('Ungültige Adresse.');
        }

        $isIp = filter_var($host, FILTER_VALIDATE_IP) !== false;
        $ips = $isIp ? [$host] : $this->dns->ips($host);
        if ($ips === []) {
            throw new BlockedAddressException("{$host} ist nicht auflösbar.");
        }
        foreach ($ips as $ip) {
            if (! self::isPublicIp($ip)) {
                throw new BlockedAddressException("{$host} zeigt auf eine interne Adresse ({$ip}).");
            }
        }

        $request ??= Http::timeout(10);
        if (! $isIp) {
            $uri = $uri->withHost($host);
            $port = $uri->getPort() ?? ($uri->getScheme() === 'https' ? 443 : 80);
            $request = $request->withOptions(['curl' => [CURLOPT_RESOLVE => [
                "{$host}:{$port}:".implode(',', array_map(fn ($ip) => str_contains($ip, ':') ? "[{$ip}]" : $ip, $ips)),
            ]]]);
        }

        return $request->withoutRedirecting()->get((string) $uri);
    }

    /**
     * GET, das Weiterleitungen folgt und jedes Ziel einzeln prüft.
     *
     * @throws BlockedAddressException
     */
    public function follow(string $url, int $maxRedirects = 5): Response
    {
        for ($i = 0; ; $i++) {
            $response = $this->get($url);
            $location = $response->header('Location');
            if (! $response->redirect() || $location === '' || $i >= $maxRedirects) {
                return $response;
            }
            $url = (string) UriResolver::resolve(new Uri($url), new Uri($location));
        }
    }
}
