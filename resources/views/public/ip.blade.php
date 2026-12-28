@php
    /** @var array $info  ein Eintrag aus IpInfoLookup::lookup()['ips'] */
    $geo = $info['geo'];
    $net = $info['network'];
    $flag = fn (?string $cc) => $cc && preg_match('/^[A-Z]{2}$/', $cc)
        ? mb_chr(0x1F1E6 + ord($cc[0]) - 65).mb_chr(0x1F1E6 + ord($cc[1]) - 65)
        : '';
    try {
        $localTime = ($geo['timezone'] ?? null) ? now($geo['timezone'])->format('H:i') : null;
    } catch (\Throwable) {
        $localTime = null;
    }
    $place = $geo ? collect([$geo['city'], $geo['region'], $geo['country_name']])->filter()->unique()->implode(', ') : null;
    $hasMap = isset($geo['lat'], $geo['lng']);
@endphp
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $info['ip'] }} · Meine IP-Adresse</title>
    <meta name="description" content="Deine öffentliche IP-Adresse mit Standort, Provider (ASN) und Reverse DNS.">
    @if ($hasMap)
        @vite('resources/js/ip-map.js')
    @endif
    <style>
        :root {
            --bg: #f6f7f9; --card: #ffffff; --text: #111827; --muted: #6b7280; --line: #e5e7eb;
            --accent: #d97706; --accent-soft: #fef3c7; --ok: #047857; --warn: #b45309;
        }
        @media (prefers-color-scheme: dark) {
            :root { --bg: #0b0f17; --card: #131a26; --text: #e5e7eb; --muted: #9ca3af; --line: #253042; --accent: #f59e0b; --accent-soft: #3a2a07; --ok: #34d399; --warn: #fbbf24; }
        }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--text); font: 15px/1.5 system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; }
        main { max-width: 64rem; margin: 0 auto; padding: 2rem 1rem 3rem; }
        .mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
        .muted { color: var(--muted); }
        .hero { text-align: center; padding: 2rem 1rem 1.5rem; }
        .hero .label { color: var(--muted); font-size: 0.95rem; }
        .hero .ip { font-size: clamp(2rem, 8vw, 3.75rem); font-weight: 700; line-height: 1.1; margin: 0.35rem 0; overflow-wrap: anywhere; }
        .hero .place { font-size: 1.1rem; }
        .copy { margin-top: 0.75rem; border: 1px solid var(--line); background: var(--card); color: var(--text); border-radius: 999px; padding: 0.35rem 0.9rem; font: inherit; cursor: pointer; }
        .copy:hover { border-color: var(--accent); }
        .badges { display: flex; flex-wrap: wrap; justify-content: center; gap: 0.4rem; margin-top: 0.75rem; }
        .badge { background: var(--accent-soft); color: var(--text); border-radius: 999px; padding: 0.1rem 0.6rem; font-size: 0.8rem; }
        .grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(min(100%, 18rem), 1fr)); margin-top: 1rem; }
        .card { background: var(--card); border: 1px solid var(--line); border-radius: 0.9rem; padding: 1.1rem 1.25rem; }
        .card h2 { margin: 0 0 0.6rem; font-size: 0.8rem; letter-spacing: 0.06em; text-transform: uppercase; color: var(--muted); }
        dl { display: grid; grid-template-columns: max-content 1fr; gap: 0.3rem 1rem; margin: 0; }
        dt { color: var(--muted); }
        dd { margin: 0; overflow-wrap: anywhere; }
        a { color: var(--accent); }
        .map { height: 22rem; border-radius: 0.9rem; overflow: hidden; border: 1px solid var(--line); margin-top: 1rem; z-index: 0; }
        .note { font-size: 0.8rem; color: var(--muted); margin: 0.5rem 0 0; }
        details { margin-top: 1rem; }
        summary { cursor: pointer; font-weight: 600; }
        table { width: 100%; border-collapse: collapse; font-size: 0.85rem; margin-top: 0.75rem; }
        td { padding: 0.3rem 0.5rem; border-top: 1px solid var(--line); vertical-align: top; overflow-wrap: anywhere; }
        td:first-child { color: var(--muted); white-space: nowrap; width: 1%; }
        footer { margin-top: 2rem; text-align: center; font-size: 0.8rem; color: var(--muted); }
        footer code { background: var(--card); border: 1px solid var(--line); border-radius: 0.4rem; padding: 0.1rem 0.4rem; }
    </style>
</head>
<body>
<main>
    <section class="hero">
        <div class="label">Deine öffentliche IP-Adresse</div>
        <div class="ip mono" id="ip">{{ $info['ip'] }}</div>
        @if ($place)
            <div class="place">{{ $flag($geo['country']) }} {{ $place }}@if ($localTime) <span class="muted">· Ortszeit {{ $localTime }} Uhr</span>@endif</div>
        @endif
        <button type="button" class="copy" onclick="navigator.clipboard.writeText(@js($info['ip'])).then(() => { this.textContent = 'Kopiert ✓'; setTimeout(() => this.textContent = 'IP kopieren', 1500); })">IP kopieren</button>
        <div class="badges">
            @if ($info['version'])
                <span class="badge">IPv{{ $info['version'] }}</span>
            @endif
            @if (! $info['public'])
                <span class="badge">Privates/reserviertes Netz – keine Geodaten</span>
            @endif
            @if ($geo['anycast'] ?? false)
                <span class="badge">Anycast</span>
            @endif
        </div>
    </section>

    <div class="grid">
        <section class="card">
            <h2>Provider</h2>
            <dl>
                <dt>Organisation</dt>
                <dd>{{ $geo['org'] ?? '–' }}</dd>
                <dt>ASN</dt>
                <dd>
                    @if ($geo['asn'] ?? null)
                        <a class="mono" href="https://bgp.he.net/{{ $geo['asn'] }}" target="_blank" rel="noopener noreferrer">{{ $geo['asn'] }}</a>
                    @else
                        –
                    @endif
                </dd>
                <dt>Netz</dt>
                <dd><span class="mono">{{ $net['range'] ?? '–' }}</span>@if ($net['name'] ?? null) <span class="muted">({{ $net['name'] }})</span>@endif</dd>
                <dt>Abuse</dt>
                <dd>{{ $net['abuse'] ?? '–' }}</dd>
            </dl>
        </section>

        <section class="card">
            <h2>Standort</h2>
            <dl>
                <dt>Stadt</dt>
                <dd>{{ collect([$geo['postal'] ?? null, $geo['city'] ?? null])->filter()->implode(' ') ?: '–' }}</dd>
                <dt>Region</dt>
                <dd>{{ $geo['region'] ?? '–' }}</dd>
                <dt>Land</dt>
                <dd>{{ $geo ? trim($flag($geo['country']).' '.($geo['country_name'] ?? '')) : '–' }}</dd>
                <dt>Koordinaten</dt>
                <dd class="mono">{{ $hasMap ? $geo['lat'].', '.$geo['lng'] : '–' }}</dd>
                <dt>Zeitzone</dt>
                <dd>{{ $geo['timezone'] ?? '–' }}</dd>
            </dl>
        </section>

        <section class="card">
            <h2>Reverse DNS</h2>
            <dl>
                <dt>Hostname</dt>
                <dd class="mono">{{ $info['ptr'] ? implode(', ', $info['ptr']) : 'kein PTR-Record' }}</dd>
                <dt>Bestätigt</dt>
                <dd>
                    @if ($info['fcrdns'] === true)
                        <span style="color: var(--ok)">✓ zeigt zurück auf die IP</span>
                    @elseif ($info['fcrdns'] === false)
                        <span style="color: var(--warn)">✗ zeigt nicht zurück</span>
                    @else
                        –
                    @endif
                </dd>
            </dl>
        </section>

        <section class="card">
            <h2>Browser</h2>
            <dl>
                <dt>Sprache</dt>
                <dd id="b-lang">–</dd>
                <dt>Bildschirm</dt>
                <dd id="b-screen">–</dd>
                <dt>Zeitzone</dt>
                <dd id="b-tz">–</dd>
                <dt>User-Agent</dt>
                <dd style="font-size: 0.85rem">{{ $userAgent ?: '–' }}</dd>
            </dl>
        </section>
    </div>

    @if ($hasMap)
        <div
            class="map"
            id="map"
            data-points="{{ json_encode([['lat' => $geo['lat'], 'lng' => $geo['lng'], 'label' => $info['ip'].($place ? ' – '.$place : '')]]) }}"
        ></div>
        <p class="note">Der Standort stammt aus einer Geo-Datenbank und ist eine Schätzung, meist auf Stadt-Ebene. Bei Mobilfunk, VPN und großen Providern liegt er oft daneben.</p>
    @endif

    <details class="card">
        <summary>HTTP-Header, die dein Browser sendet</summary>
        <table>
            @foreach ($headers as $name => $value)
                <tr><td class="mono">{{ $name }}</td><td class="mono">{{ $value }}</td></tr>
            @endforeach
        </table>
    </details>

    <footer>
        <p>Im Terminal: <code class="mono">curl {{ preg_replace('#^https?://#', '', rtrim(url('/'), '/')) }}</code></p>
        <p>Geodaten: ipinfo.io · Netz: RDAP · Karte: © OpenStreetMap-Mitwirkende · <a href="{{ url('/admin') }}">Anmelden</a></p>
        @include('public.privacy-links')
    </footer>
</main>

<script>
    document.getElementById('b-lang').textContent = (navigator.languages || [navigator.language]).join(', ');
    document.getElementById('b-screen').textContent = `${screen.width} × ${screen.height} (Fenster ${innerWidth} × ${innerHeight}, Pixeldichte ${devicePixelRatio})`;
    document.getElementById('b-tz').textContent = Intl.DateTimeFormat().resolvedOptions().timeZone;

    const map = document.getElementById('map');
    if (map) {
        const draw = () => window.NetworkToolsIpMap(map, JSON.parse(map.dataset.points));
        window.NetworkToolsIpMap ? draw() : document.addEventListener('network-tools:ip-map', draw, { once: true });
    }
</script>
</body>
</html>
