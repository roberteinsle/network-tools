@php
    /** @var \App\Models\AppSetting $settings */
    /** @var list<string> $aiProviders */
    $sessionHours = rtrim(rtrim(number_format(config('session.lifetime') / 60, 1, ',', ''), '0'), ',');
@endphp
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Datenschutzerklärung · {{ config('app.name') }}</title>
    <style>
        :root { color-scheme: light dark; --bg: #f6f7f9; --card: #ffffff; --text: #111827; --muted: #6b7280; --line: #e5e7eb; --accent: #b45309; }
        @media (prefers-color-scheme: dark) { :root { --bg: #0b0f17; --card: #131a26; --text: #e5e7eb; --muted: #9ca3af; --line: #253042; --accent: #f59e0b; } }
        * { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--text); font: 16px/1.6 system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; }
        main { max-width: 46rem; margin: 0 auto; padding: 2rem 1rem 3rem; }
        article { background: var(--card); border: 1px solid var(--line); border-radius: 0.9rem; padding: 1.5rem 1.25rem; overflow-wrap: anywhere; }
        h1 { font-size: clamp(1.5rem, 6vw, 2rem); line-height: 1.2; margin: 0 0 1rem; }
        h2 { font-size: 1.1rem; margin: 1.75rem 0 0.5rem; }
        p, ul { margin: 0 0 0.75rem; }
        ul { padding-left: 1.25rem; }
        li { margin-bottom: 0.4rem; }
        a { color: var(--accent); }
        .muted { color: var(--muted); font-size: 0.9rem; }
    </style>
</head>
<body>
<main>
    <p><a href="{{ route('public-ip') }}">← Zur Startseite</a></p>
    <article>
        <h1>Datenschutzerklärung</h1>

        <h2>1. Verantwortlicher</h2>
        <p>
            {{ $settings->operator_name }}<br>
            {!! nl2br(e($settings->operator_address)) !!}
        </p>
        <p>
            E-Mail: <a href="mailto:{{ $settings->operator_email }}">{{ $settings->operator_email }}</a>
            @if ($settings->operator_phone)
                <br>Telefon: {{ $settings->operator_phone }}
            @endif
        </p>
        @if ($settings->imprint_url)
            <p><a href="{{ $settings->imprint_url }}" rel="noopener noreferrer">Impressum</a></p>
        @endif

        <h2>2. Hosting</h2>
        <p>Diese Anwendung wird bei folgendem Anbieter betrieben:</p>
        <p>{!! nl2br(e($settings->operator_hosting)) !!}</p>
        <p>Beim Aufruf verarbeitet der Server technisch notwendige Daten: IP-Adresse, Datum und Uhrzeit, aufgerufene Adresse, Statuscode sowie Angaben zu Browser und Betriebssystem. Das dient der Auslieferung und der Abwehr von Angriffen. Rechtsgrundlage ist unser berechtigtes Interesse an einem sicheren Betrieb (Art. 6 Abs. 1 lit. f DSGVO). Die Daten werden gelöscht, sobald sie dafür nicht mehr nötig sind.</p>
        @if ($settings->uses_cloudflare)
            <p>Alle Aufrufe laufen über das Netzwerk der Cloudflare, Inc., 101 Townsend St., San Francisco, CA 94107, USA. Cloudflare wehrt Angriffe ab und verarbeitet dabei Ihre IP-Adresse, die aufgerufene Adresse sowie Angaben zu Browser und Gerät, auch in den USA. Weil die verschlüsselte Verbindung bei Cloudflare endet und zu unserem Server neu aufgebaut wird, laufen auch Ihre Eingaben durch dieses Netzwerk. Zur Abwehr automatisierter Zugriffe kann Cloudflare technisch notwendige Cookies setzen. Rechtsgrundlage ist unser berechtigtes Interesse an einem sicheren Betrieb (Art. 6 Abs. 1 lit. f DSGVO). Mehr dazu: <a href="https://www.cloudflare.com/privacypolicy/" rel="noopener noreferrer">Datenschutzerklärung von Cloudflare</a>.</p>
        @endif

        <h2>3. Startseite: Ihre IP-Adresse</h2>
        <p>Die Startseite zeigt Ihnen Ihre eigene IP-Adresse mit ungefährem Standort, Anbieter und Hostnamen. Dafür fragt unser Server bei jedem Aufruf mit Ihrer IP-Adresse folgende Stellen ab, sofern das Ergebnis nicht schon zwischengespeichert ist:</p>
        <ul>
            <li><strong>ipinfo.io</strong> (USA): ungefährer Standort und Anbieter. <a href="https://ipinfo.io/privacy-policy" rel="noopener noreferrer">Datenschutzerklärung</a></li>
            <li><strong>rdap.org</strong> und die für Ihre Adresse zuständige Registrierungsstelle (zum Beispiel RIPE NCC): Netz und Missbrauchskontakt</li>
            <li><strong>DNS-Server</strong> ({{ implode(', ', $settings->dnsResolvers()) }}): Hostname zu Ihrer Adresse</li>
        </ul>
        <p>Die Antworten von ipinfo.io und der Registrierungsstelle speichern wir einen Tag lang zusammen mit der IP-Adresse zwischen. Sprache, Bildschirmgröße und Zeitzone liest nur Ihr Browser aus; diese Angaben werden nicht an uns gesendet.</p>
        <p>Die Karte lädt Ihr Browser direkt von den Servern der <strong>OpenStreetMap Foundation</strong> (Großbritannien). Sie erhält dabei Ihre IP-Adresse, Angaben zu Ihrem Browser und den angezeigten Kartenausschnitt. <a href="https://osmfoundation.org/wiki/Privacy_Policy" rel="noopener noreferrer">Datenschutzerklärung</a></p>
        <p>Rechtsgrundlage ist unser berechtigtes Interesse daran, die aufgerufene Auskunft anzuzeigen (Art. 6 Abs. 1 lit. f DSGVO).</p>

        <h2>4. Cookies</h2>
        <p>Die Anwendung setzt nur technisch notwendige Cookies (§ 25 Abs. 2 Nr. 2 TDDDG): ein Sitzungs-Cookie und ein Cookie zum Schutz von Formularen, die beide nach {{ $sessionHours }} Stunden ohne Aufruf ablaufen, und nach der Anmeldung ein Cookie, das Sie angemeldet hält. Zur Sitzung speichern wir IP-Adresse, Browserkennung und Zeitpunkt des letzten Aufrufs. Abgelaufene Sitzungen werden automatisch gelöscht.</p>

        @if ($settings->uses_web_analytics)
            <h2>5. Statistik</h2>
            <p>Um Aufrufe und Ladezeiten zu messen, nutzen wir <strong>Cloudflare Web Analytics</strong> der Cloudflare, Inc., 101 Townsend St., San Francisco, CA 94107, USA. Ihr Browser lädt dafür ein Skript von static.cloudflareinsights.com und sendet an Cloudflare die aufgerufene Adresse, die verweisende Seite, Angaben zu Browser und Gerät sowie Messwerte zur Ladezeit. Technisch bedingt erhält Cloudflare dabei auch Ihre IP-Adresse, speichert sie nach eigenen Angaben für die Statistik aber nicht. Das Skript setzt keine Cookies und speichert nichts auf Ihrem Gerät. Die Daten können in den USA verarbeitet werden.</p>
            <p>Rechtsgrundlage ist unser berechtigtes Interesse an einer zuverlässigen und schnellen Anwendung (Art. 6 Abs. 1 lit. f DSGVO). Sie können widersprechen (siehe „Ihre Rechte“) oder das Skript mit einem Werbe- oder Skriptblocker verhindern.</p>
        @endif

        <h2>{{ $settings->uses_web_analytics ? 6 : 5 }}. Anmeldung und Backend</h2>
        <p>Konten legt nur der Betreiber an; eine öffentliche Registrierung gibt es nicht. Zu einem Konto speichern wir Name, E-Mail-Adresse und die öffentlichen Schlüssel der eingerichteten Passkeys. Fingerabdruck oder Gesichtsdaten verlassen Ihr Gerät nicht. Anmeldelinks verschicken wir per E-Mail über den eingerichteten Mailserver; sie gelten {{ \App\Services\Auth\MagicLink::MINUTES }} Minuten.</p>
        <p>Im Backend stehen außerdem Kontaktdaten und Empfängeradressen von Kunden sowie Prüfergebnisse zu ihren Domains. Prüfergebnisse löschen wir nach {{ $settings->retention_days }} Tagen, das jeweils letzte Ergebnis einer Domain bleibt erhalten. Konten und Kundendaten bleiben gespeichert, bis sie gelöscht werden.</p>
        <p>Angemeldete Benutzer: Für das Profilbild lädt der Browser ein Bild von <strong>ui-avatars.com</strong>, das dabei IP-Adresse und Initialen erhält.</p>
        @if ($aiProviders)
            <p>Fordert ein angemeldeter Benutzer eine KI-Empfehlung an, gehen die Prüfergebnisse der Domain und der Name des Kunden an den ausgewählten KI-Anbieter ({{ implode(', ', $aiProviders) }}). Ohne diesen Klick wird nichts übertragen.</p>
        @endif
        <p>Rechtsgrundlage ist die Durchführung des Vertrags (Art. 6 Abs. 1 lit. b DSGVO) und im Übrigen unser berechtigtes Interesse an der Überwachung der Domains (Art. 6 Abs. 1 lit. f DSGVO).</p>

        <h2>{{ $settings->uses_web_analytics ? 7 : 6 }}. Ihre Rechte</h2>
        <p>Sie haben das Recht auf Auskunft (Art. 15 DSGVO), Berichtigung (Art. 16), Löschung (Art. 17), Einschränkung der Verarbeitung (Art. 18) und Datenübertragbarkeit (Art. 20). Eine formlose E-Mail an die oben genannte Adresse genügt, auch wenn Ihr Konto gelöscht werden soll.</p>
        <p><strong>Widerspruchsrecht (Art. 21 DSGVO):</strong> Verarbeiten wir Daten auf Grundlage unseres berechtigten Interesses, können Sie dem aus Gründen, die sich aus Ihrer besonderen Situation ergeben, jederzeit widersprechen.</p>
        <p>Sie können sich außerdem bei einer Datenschutz-Aufsichtsbehörde beschweren (Art. 77 DSGVO).</p>

        <p class="muted">Stand: Dezember 2026</p>
    </article>
</main>
</body>
</html>
