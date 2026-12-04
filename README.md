<div align="center">
<img src="docs/og.png" alt="network-tools – watches your domains and emails you when something breaks"/>

# network-tools
### The self-hosted domain monitor for DNS, mail and TLS

[![Website](https://img.shields.io/badge/Website-network--tools.einsle.app-f59e0b)](https://network-tools.einsle.app)
[![Wiki](https://img.shields.io/badge/Docs-Wiki-111827)](https://github.com/roberteinsle/network-tools/wiki)
[![Build](https://img.shields.io/github/actions/workflow/status/roberteinsle/network-tools/build.yml?branch=main&label=Build)](https://github.com/roberteinsle/network-tools/actions/workflows/build.yml)
[![Release](https://img.shields.io/github/v/release/roberteinsle/network-tools?label=Version)](https://github.com/roberteinsle/network-tools/releases)

</div>

---

network-tools (the backend is called **Network-Tools**) watches your domains around the clock: MX, SPF, DKIM, DMARC, MTA-STS, TLS-RPT, BIMI, DNSSEC, name servers, CAA, SRV, TLS certificates, HTTPS/HSTS, DANE, domain expiry and blacklists. It keeps a history of every check and emails you when something breaks or changes, such as a new SPF record, an expiring certificate or a blacklist listing. It runs on your own server, logs in with passkeys and has no passwords.

## Installation & quick start

network-tools ships as a ready-made Docker image (`ghcr.io/roberteinsle/network-tools`) with a PostgreSQL database. A small server, a domain for the backend and an SMTP mailbox for alerts are all you need.

1. In **Coolify**, create a **PostgreSQL** database and enable backups.
2. Create a *Docker Compose (Empty)* resource with [`deploy/docker-compose.coolify.yml`](deploy/docker-compose.coolify.yml) and set `APP_KEY`, `APP_URL` and the `DB_*` variables ([Configuration](https://github.com/roberteinsle/network-tools/wiki/Configuration)).
3. Add your domain with port `8080` to the `app` service and deploy.
4. In the container terminal, run `php artisan app:user you@example.com`. It prints a login link right away.
5. Register a passkey, enter your SMTP server under *Settings* and add your domains.

The **[installation guide in the wiki](https://github.com/roberteinsle/network-tools/wiki/Installation)** covers every step, updates and local development.

## How it works

A scheduler queues due domains every five minutes, and a worker runs all enabled checks. Each run is stored with its full results and compared with the previous one.

- **Alerts on real changes only:** a mail goes out when a check gets worse, is fixed or its records change. Timeouts and resolver hiccups never trigger an alert.
- **Built for many domains:** group domains by customer, inherit DKIM providers, and send alerts to global, customer and domain recipients, with a mail level per customer (all changes, from warning, errors only, none).
- **AI copilot:** recommendations for every error, warning and hint from Claude, ChatGPT, Gemini, OpenRouter or a self-hosted model – or export the current state for any AI chat.
- **IP info:** a public start page that shows visitors their own IP (also `curl`-friendly), and a backend tool for any IP/host name: location on an OpenStreetMap map, provider and ASN, network block with abuse contact, reverse DNS.
- **Tools on demand:** DNS records (MX, IP, name servers, SOA, CNAME, TXT, CAA, SRV), mail security (SPF, DMARC, DKIM, MTA-STS, TLS-RPT, DANE), reverse DNS and troubleshooting (trace from the root servers, RRSIG signatures, DS) for any name, without adding it.
- **Everything in the backend:** SMTP, recipients, thresholds, intervals, resolvers and the Spamhaus DQS key are configured in the UI. Secrets are stored encrypted.

## Checks

| Check | What it covers |
|---|---|
| [MX](https://github.com/roberteinsle/network-tools/wiki/Checks#mx) | Records, null MX, A/AAAA of MX hosts, CNAME and IP mistakes |
| [A / AAAA](https://github.com/roberteinsle/network-tools/wiki/Checks#a--aaaa) | Domain and `www.` (or your own web hosts), private addresses |
| [PTR](https://github.com/roberteinsle/network-tools/wiki/Checks#ptr-reverse-dns) | Reverse DNS of MX and outgoing IPs, including FCrDNS |
| [SPF](https://github.com/roberteinsle/network-tools/wiki/Checks#spf) | Syntax, duplicates, `all` qualifier, recursive **10-lookup counter** and void lookups |
| [DKIM](https://github.com/roberteinsle/network-tools/wiki/Checks#dkim) | Known selectors per provider (Microsoft 365, Google, Mailchimp, SendGrid, Mailcow …), custom selectors, AWS SES rotation tokens, key length |
| [DMARC](https://github.com/roberteinsle/network-tools/wiki/Checks#dmarc) | Policy, `pct`, `sp`, `rua` including authorization of external report receivers |
| [MTA-STS](https://github.com/roberteinsle/network-tools/wiki/Checks#mta-sts) | TXT record, policy over HTTPS, mode, match with the MX hosts |
| [TLS-RPT](https://github.com/roberteinsle/network-tools/wiki/Checks#tls-rpt) | Record and report targets |
| [BIMI](https://github.com/roberteinsle/network-tools/wiki/Checks#bimi) | Record, SVG Tiny PS logo, DMARC requirement, VMC |
| [DNSSEC](https://github.com/roberteinsle/network-tools/wiki/Checks#dnssec) | DS at the registrar, DNSKEY, validation via the AD flag |
| [Name servers](https://github.com/roberteinsle/network-tools/wiki/Checks#nameservers-ns--soa) | Delegation and glue at the registry, lame delegation, response times, SOA serial on every server, SOA values |
| [CAA](https://github.com/roberteinsle/network-tools/wiki/Checks#caa) | Allowed certificate authorities, inherited records, critical tags, iodef |
| [SRV](https://github.com/roberteinsle/network-tools/wiki/Checks#srv-services) | Known services (Autodiscover, IMAP, submission, CalDAV, XMPP …) and expected services per domain: target resolvable, no CNAME, port, with fix suggestions |
| [TLS certificates](https://github.com/roberteinsle/network-tools/wiki/Checks#tls-certificate-https) | HTTPS (domain, www, mta-sts) and optional MX STARTTLS on port 25: trust, host name, expiry |
| [HTTP → HTTPS / HSTS](https://github.com/roberteinsle/network-tools/wiki/Checks#http--https--hsts) | Redirect from HTTP to HTTPS, HSTS header with max-age, includeSubDomains and preload |
| [DANE](https://github.com/roberteinsle/network-tools/wiki/Checks#dane-tlsa) | TLSA records of the MX hosts, DNSSEC, and a match against the MX certificate |
| [Domain expiry](https://github.com/roberteinsle/network-tools/wiki/Checks#domain-expiry) | RDAP via IANA bootstrap |
| [Blacklists](https://github.com/roberteinsle/network-tools/wiki/Checks#blacklists) | A small set of free RBLs; **Spamhaus only via DQS** with your own key |

Everything else – every field, setting and alert rule – is in the **[wiki](https://github.com/roberteinsle/network-tools/wiki)**.

## Privacy & security

network-tools runs on your server and only contacts the resolvers, registries, blacklists and hosts the checks need (the IP info tool also asks ipinfo.io and RDAP for the address you look up, and the map loads OpenStreetMap tiles in your browser). There is no telemetry, and the optional AI copilot only sends a domain's results to the AI provider you chose when you ask it. The SMTP password and the DQS key are encrypted with `APP_KEY`. Login works with passkeys or a one-time magic link; there are no passwords.

Please report vulnerabilities privately via [GitHub security advisories](https://github.com/roberteinsle/network-tools/security/advisories/new).

## Contributing

Ideas, feature requests and bug reports are welcome as [issues](https://github.com/roberteinsle/network-tools/issues).

**For developers:** PHP 8.5, Laravel 13, Filament 5, PostgreSQL, tests with PHPUnit. The repository opens ready to use in the dev container or GitHub Codespaces; `php artisan test` runs the tests. Architecture notes are in [CLAUDE.md](CLAUDE.md), and the full documentation is in the [handbook](handbuch/), from which the wiki is generated.

## Links

- **Website:** [network-tools.einsle.app](https://network-tools.einsle.app)
- **Wiki:** [Documentation and installation guide](https://github.com/roberteinsle/network-tools/wiki)
- **Versions:** [Releases](https://github.com/roberteinsle/network-tools/releases)
