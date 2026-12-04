<?php

namespace App\Http\Controllers;

use App\Services\Lookup\IpInfoLookup;
use App\Support\Cloudflare;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Öffentliche Startseite (/): zeigt Besuchern ihre eigene IP-Adresse mit Standort, Provider und
 * Reverse DNS (wie früher ip.einsle.com). Nur die eigene Adresse, keine Abfrage fremder IPs;
 * gedrosselt über den Rate-Limiter „public-ip“. curl/wget bekommen nur die IP als Text,
 * Accept: application/json die Daten als JSON.
 */
class PublicIpController extends Controller
{
    /** Header, die öffentlich nie angezeigt werden (Sitzung, Tokens, interne Proxy-Infos). */
    private const HIDDEN_HEADERS = [
        'cookie', 'authorization', 'proxy-authorization', 'x-csrf-token', 'x-xsrf-token',
        'x-forwarded-for', 'x-forwarded-host', 'x-forwarded-port', 'x-forwarded-proto', 'x-forwarded-server',
        'x-forwarded-prefix', 'forwarded', 'x-real-ip', 'via', 'cdn-loop', 'cf-visitor', 'cf-ray', 'cf-worker',
    ];

    public function __invoke(Request $request, IpInfoLookup $lookup): Response
    {
        $ip = (string) Cloudflare::clientIp($request);
        $userAgent = (string) $request->userAgent();

        if (Str::startsWith(strtolower($userAgent), ['curl/', 'wget/', 'httpie/'])) {
            return response($ip."\n", 200, ['Content-Type' => 'text/plain; charset=utf-8']);
        }

        $info = $lookup->lookup(null, $ip);
        $data = $info['ips'][0] ?? ['ip' => $ip, 'version' => null, 'public' => false, 'ptr' => [], 'fcrdns' => null, 'geo' => null, 'network' => null];

        if ($request->wantsJson()) {
            return response()->json($data);
        }

        $headers = collect($request->headers->all())
            ->except(self::HIDDEN_HEADERS)
            ->map(fn (array $values) => implode(', ', $values))
            ->sortKeys()
            ->all();

        return response()
            ->view('public.ip', ['info' => $data, 'headers' => $headers, 'userAgent' => $userAgent])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
