@php
    /** @var array $result  IpInfoLookup::lookup() */
    $flag = fn (?string $cc) => $cc && preg_match('/^[A-Z]{2}$/', $cc)
        ? mb_chr(0x1F1E6 + ord($cc[0]) - 65).mb_chr(0x1F1E6 + ord($cc[1]) - 65)
        : '';
    $localTime = function (?string $tz) {
        try {
            return $tz ? now($tz)->format('H:i').' Uhr' : null;
        } catch (\Throwable) {
            return null;
        }
    };
    $points = collect($result['ips'])
        ->filter(fn ($i) => isset($i['geo']['lat'], $i['geo']['lng']))
        ->map(fn ($i) => [
            'lat' => $i['geo']['lat'],
            'lng' => $i['geo']['lng'],
            'label' => $i['ip'].' – '.collect([$i['geo']['city'], $i['geo']['country_name']])->filter()->implode(', '),
        ])->values()->all();
@endphp

<style>
    .nt-ip-grid { display: grid; gap: 1.5rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr)); }
    .nt-ip-hero { display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem 1rem; }
    .nt-ip-address { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.5rem; font-weight: 600; overflow-wrap: anywhere; }
    .nt-ip-address.nt-ip-own { font-size: clamp(1.75rem, 5vw, 2.75rem); line-height: 1.15; }
    .nt-ip-label { font-size: 0.875rem; font-weight: 500; color: var(--gray-500); margin-bottom: 0.25rem; }
    .nt-ip-sub { color: var(--gray-500); font-size: 0.875rem; margin-top: 0.25rem; }
    .nt-ip-badges { display: flex; flex-wrap: wrap; gap: 0.375rem; margin-top: 0.75rem; }
    .nt-ip-dl { display: grid; grid-template-columns: max-content 1fr; gap: 0.375rem 1rem; margin-top: 1rem; font-size: 0.875rem; }
    .nt-ip-dl dt { color: var(--gray-500); }
    .nt-ip-dl dd { margin: 0; overflow-wrap: anywhere; }
    .nt-ip-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
    .nt-ip-h { font-size: 0.75rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.05em; color: var(--gray-500); margin-top: 1.25rem; }
    .nt-ip-map { height: 22rem; border-radius: 0.75rem; overflow: hidden; z-index: 0; }
    .nt-ip-note { color: var(--gray-500); font-size: 0.75rem; margin-top: 0.5rem; }
    .nt-ip-link { color: var(--primary-600); text-decoration: underline; text-underline-offset: 2px; }
    .nt-ip-headers { width: 100%; font-size: 0.8125rem; border-collapse: collapse; }
    .nt-ip-headers td { padding: 0.25rem 0.5rem; vertical-align: top; border-top: 1px solid rgb(127 127 127 / 0.15); overflow-wrap: anywhere; }
    .nt-ip-headers td:first-child { white-space: nowrap; color: var(--gray-500); width: 1%; }
</style>

<div style="display: flex; flex-direction: column; gap: 1.5rem">
    @if ($result['error'])
        <x-filament::section icon="heroicon-o-exclamation-triangle" icon-color="danger">
            <x-slot name="heading">Keine Auskunft für {{ $result['query'] }}</x-slot>
            {{ $result['error'] }}
        </x-filament::section>
    @endif

    @if (($result['total'] ?? 0) > 1)
        <p class="nt-ip-sub" style="margin: 0">{{ $result['query'] }} löst auf {{ $result['total'] }} Adressen auf{{ $result['total'] > count($result['ips']) ? ' (die ersten '.count($result['ips']).' werden gezeigt)' : '' }}.</p>
    @endif

    <div class="nt-ip-grid">
        @foreach ($result['ips'] as $ip)
            @php($geo = $ip['geo'])
            @php($net = $ip['network'])
            <x-filament::section>
                @if ($result['own'])
                    <div class="nt-ip-label">Deine öffentliche IP-Adresse</div>
                @endif
                {{-- @js nur in normalem HTML: in Attributen von <x-…>-Komponenten wertet Blade Direktiven nicht aus --}}
                <div class="nt-ip-hero" x-data="{ copied: false, ip: @js($ip['ip']) }">
                    <span @class(['nt-ip-address', 'nt-ip-own' => $result['own']])>{{ $ip['ip'] }}</span>
                    <x-filament::icon-button
                        icon="heroicon-o-clipboard-document"
                        label="Adresse kopieren"
                        color="gray"
                        x-on:click="navigator.clipboard.writeText(ip); copied = true; setTimeout(() => copied = false, 1500)"
                    />
                    <span x-show="copied" x-cloak class="nt-ip-sub" style="margin: 0">kopiert</span>
                </div>

                @if ($geo)
                    <div class="nt-ip-sub" style="font-size: 1rem; color: inherit">
                        {{ $flag($geo['country']) }}
                        {{ collect([$geo['city'], $geo['region'], $geo['country_name']])->filter()->unique()->implode(', ') }}
                        @if ($time = $localTime($geo['timezone']))
                            <span class="nt-ip-sub">· Ortszeit {{ $time }}</span>
                        @endif
                    </div>
                @endif

                <div class="nt-ip-badges">
                    <x-filament::badge color="gray">IPv{{ $ip['version'] }}</x-filament::badge>
                    @if ($result['own'])
                        <x-filament::badge color="primary" icon="heroicon-m-user">Deine Adresse</x-filament::badge>
                    @endif
                    @if (! $ip['public'])
                        <x-filament::badge color="warning">Privat/reserviert (kein öffentliches Netz) – keine Geodaten</x-filament::badge>
                    @endif
                    @if ($geo['anycast'] ?? false)
                        <x-filament::badge color="info">Anycast – Standort nur ungefähr</x-filament::badge>
                    @endif
                </div>

                <div class="nt-ip-h">Provider</div>
                <dl class="nt-ip-dl">
                    <dt>Organisation</dt>
                    <dd>{{ $geo['org'] ?? '–' }}</dd>
                    <dt>ASN</dt>
                    <dd>
                        @if ($geo['asn'] ?? null)
                            <a class="nt-ip-link nt-ip-mono" href="https://bgp.he.net/{{ $geo['asn'] }}" target="_blank" rel="noopener noreferrer">{{ $geo['asn'] }}</a>
                        @else
                            –
                        @endif
                    </dd>
                    <dt>Netz</dt>
                    <dd>
                        @if ($net)
                            <span class="nt-ip-mono">{{ $net['range'] ?? '–' }}</span>
                            @if ($net['name'])
                                <span class="nt-ip-sub">({{ $net['name'] }})</span>
                            @endif
                        @else
                            –
                        @endif
                    </dd>
                    <dt>Abuse-Kontakt</dt>
                    <dd>
                        @if ($net['abuse'] ?? null)
                            <a class="nt-ip-link" href="mailto:{{ $net['abuse'] }}">{{ $net['abuse'] }}</a>
                        @else
                            –
                        @endif
                    </dd>
                    @if ($net['registry'] ?? null)
                        <dt>Registry</dt>
                        <dd>{{ $net['registry'] }}</dd>
                    @endif
                </dl>

                <div class="nt-ip-h">Standort</div>
                <dl class="nt-ip-dl">
                    <dt>Stadt</dt>
                    <dd>{{ collect([$geo['postal'] ?? null, $geo['city'] ?? null])->filter()->implode(' ') ?: '–' }}</dd>
                    <dt>Region</dt>
                    <dd>{{ $geo['region'] ?? '–' }}</dd>
                    <dt>Land</dt>
                    <dd>{{ $geo ? trim($flag($geo['country']).' '.($geo['country_name'] ?? '')) : '–' }}</dd>
                    <dt>Koordinaten</dt>
                    <dd>
                        @if (isset($geo['lat'], $geo['lng']))
                            <a class="nt-ip-link nt-ip-mono" href="https://www.openstreetmap.org/?mlat={{ $geo['lat'] }}&mlon={{ $geo['lng'] }}#map=11/{{ $geo['lat'] }}/{{ $geo['lng'] }}" target="_blank" rel="noopener noreferrer">{{ $geo['lat'] }}, {{ $geo['lng'] }}</a>
                        @else
                            –
                        @endif
                    </dd>
                    <dt>Zeitzone</dt>
                    <dd>{{ $geo['timezone'] ?? '–' }}</dd>
                </dl>

                <div class="nt-ip-h">Reverse DNS</div>
                <dl class="nt-ip-dl">
                    <dt>PTR</dt>
                    <dd class="nt-ip-mono">{{ $ip['ptr'] ? implode(', ', $ip['ptr']) : 'kein PTR-Record' }}</dd>
                    <dt>Vorwärts bestätigt</dt>
                    <dd>
                        @if ($ip['fcrdns'] === true)
                            <x-filament::badge color="success" icon="heroicon-m-check-circle" style="display: inline-flex">Ja</x-filament::badge>
                        @elseif ($ip['fcrdns'] === false)
                            <x-filament::badge color="warning" icon="heroicon-m-exclamation-triangle" style="display: inline-flex">Nein – PTR zeigt nicht zurück</x-filament::badge>
                        @else
                            –
                        @endif
                    </dd>
                </dl>
            </x-filament::section>
        @endforeach
    </div>

    @if ($points)
        <x-filament::section>
            <x-slot name="heading">Karte</x-slot>
            <div
                wire:ignore
                wire:key="ip-map-{{ md5(json_encode($points)) }}"
                class="nt-ip-map"
                x-data
                x-init="window.NetworkToolsIpMap ? window.NetworkToolsIpMap($el, @js($points)) : document.addEventListener('network-tools:ip-map', () => window.NetworkToolsIpMap($el, @js($points)), { once: true })"
            ></div>
            <p class="nt-ip-note">Der Standort stammt aus einer Geo-Datenbank und ist eine Schätzung, meist auf Stadt-Ebene. Bei Mobilfunk, VPN und großen Providern liegt er oft daneben. Karte: © OpenStreetMap-Mitwirkende.</p>
        </x-filament::section>
    @endif

    @if ($result['own'] && $connection)
        <x-filament::section collapsible collapsed>
            <x-slot name="heading">Verbindungsdetails</x-slot>
            <x-slot name="description">Proxys, Browser und HTTP-Header – was dieser Server von deinem Browser sieht.</x-slot>

            <dl class="nt-ip-dl" style="margin-top: 0">
                <dt>Deine IP-Adresse</dt>
                <dd class="nt-ip-mono">{{ $connection['ip'] ?? '–' }}</dd>
                @if ($connection['edge'] ?? null)
                    <dt>Cloudflare-Edge</dt>
                    <dd class="nt-ip-mono">{{ $connection['edge'] }} <span class="nt-ip-sub">(Proxy, nicht deine Adresse)</span></dd>
                @endif
                <dt>Direkte Gegenstelle</dt>
                <dd class="nt-ip-mono">{{ $connection['remote'] ?? '–' }}</dd>
                <dt>X-Forwarded-For</dt>
                <dd class="nt-ip-mono">{{ $connection['forwarded'] ?: '–' }}</dd>
                <dt>User-Agent</dt>
                <dd>{{ $connection['user_agent'] ?: '–' }}</dd>
            </dl>

            <dl
                class="nt-ip-dl"
                x-data="{
                    lang: navigator.languages?.join(', ') || navigator.language,
                    screen: `${screen.width} × ${screen.height} (Fenster ${innerWidth} × ${innerHeight}, Pixeldichte ${devicePixelRatio})`,
                    tz: Intl.DateTimeFormat().resolvedOptions().timeZone,
                }"
            >
                <dt>Browser-Sprache</dt>
                <dd x-text="lang"></dd>
                <dt>Bildschirm</dt>
                <dd x-text="screen"></dd>
                <dt>Zeitzone (Browser)</dt>
                <dd x-text="tz"></dd>
            </dl>

            <div class="nt-ip-h">HTTP-Header</div>
            <p class="nt-ip-note" style="margin-top: 0.25rem">Cookies und Tokens werden nicht angezeigt.</p>
            <table class="nt-ip-headers">
                @foreach ($connection['headers'] as $header => $value)
                    <tr>
                        <td class="nt-ip-mono">{{ $header }}</td>
                        <td class="nt-ip-mono">{{ $value }}</td>
                    </tr>
                @endforeach
            </table>
        </x-filament::section>
    @endif
</div>
