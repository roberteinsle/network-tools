<laravel-boost-guidelines>
# Laravel Application

This repository contains a Laravel application. Complete the following setup before working on the user's request.

## Prerequisites

Verify that PHP and Composer are available:

```sh
php -v
composer -V
```

If either command is unavailable, detect the user's operating system and install the prerequisites with the appropriate command:

macOS:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/mac/8.5)"
```

Windows PowerShell:

```powershell
Set-ExecutionPolicy Bypass -Scope Process -Force; [System.Net.ServicePointManager]::SecurityProtocol = [System.Net.ServicePointManager]::SecurityProtocol -bor 3072; iex ((New-Object System.Net.WebClient).DownloadString('https://php.new/install/windows/8.5'))
```

Linux:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/linux/8.5)"
```

After installation, ask the user to restart their terminal. If the agent needs the restarted shell to continue, ask the user to reopen their terminal and rerun their original prompt.

## Agent Setup

Install Laravel Boost from the application root before making application changes:

```sh
composer require laravel/boost --dev
php artisan boost:install
```

Boost replaces these bootstrap instructions with guidelines tailored to the application. After installation, read `AGENTS.md` again and continue with the user's original request using the generated guidelines.
</laravel-boost-guidelines>

# Project: network-tools (backend name: Network-Tools)

Self-hosted domain monitor: Laravel 13 + Filament 5 on PHP 8.5, PostgreSQL in production, SQLite for tests. The backend UI is German; all public documents (README, handbuch/, wiki, website, CLAUDE.md) are English.

## Architecture

- Each check is a class in `app/Checks` implementing `App\Checks\Check` (`type()`, `run(CheckContext): CheckOutcome`).
- Checks are registered only in `App\Services\CheckRegistry` (plus a case in `App\Enums\CheckType`). `DomainChecker` runs whatever the registry returns; `ChangeDetector` compares runs; `AlertNotifier` sends mails. New features plug in through the registries, never through direct calls between checks or services.
- `DomainChecker::evaluate(Domain, ?types)` runs the registry without persisting; `run()` adds storage, change detection and alerts. Tools in the menu (*Werkzeuge*, *Mail-Sicherheit*, *Reverse-DNS*, *Fehlersuche*) are registered only in the `App\Enums\DnsTool` enum; `AdminPanelProvider` builds their menu entries from it and one page (`App\Filament\Pages\Tool`, `/admin/tools/{tool}`) serves all. `App\Services\Lookup\ToolRunner` runs a tool: tools with a `checkType()` (mail security, SRV) via `DomainChecker::evaluate()` on an unsaved `Domain` (the registered checks), all others via the services in `App\Services\Lookup` (`RecordLookup`, `ReverseLookup`, `DnsTrace`, `DnssecLookup`, `DnsLookup`), which return `ToolTable` arrays; IP-Info goes through `IpInfoLookup` (ipinfo.io + RDAP, cached a day) and has its own view with a Leaflet/OpenStreetMap map (`resources/js/ip-map.js`). Public resolvers of the IP tool are registered in `App\Enums\PublicResolver`, the known services of `SrvCheck` in `App\Enums\SrvService`, DNS providers (detected from NS records for the domain overview) in `App\Enums\DnsProvider`.
- Results several checks need (e.g. the STARTTLS certificate for `TlsMxCheck` and `DaneCheck`) go through `CheckContext::cached()`; the registry order decides who fetches first. Direct queries to authoritative name servers go through `App\Support\Dns\NameserverProbe` so tests can fake them.
- AI copilot: providers are registered only in `App\Services\Ai\AiProviderRegistry` (provider in `App\Enums\AiProvider` + client implementing `AiClient`); Anthropic goes through the official `anthropic-ai/sdk`. `App\Services\Copilot\CopilotPrompt` builds prompt and export from result arrays, `Copilot` caches answers, `App\Livewire\Copilot` is embedded via `ResultSchema::copilot()` / `copilotActions()`. Render model output only through `Str::markdown` with `html_input => escape` and `NoImagesExtension`.
- `scheduler` runs `domains:check-due` every 5 minutes, `worker` runs `CheckDomainJob` (timeout 300 s, `DB_QUEUE_RETRY_AFTER` must be larger), `model:prune` runs nightly.
- Alert recipients are resolved in `Domain::recipientsFor()`: global and domain addresses always, customer addresses only if the customer's `App\Enums\NotifyLevel` covers the changes.
- Build info (release, commit, commit date) comes from the build args `APP_VERSION`, `APP_COMMIT`, `APP_COMMIT_DATE` (set in `.github/workflows/build.yml`) and is shown below the title (brand logo view `filament.brand`) via `App\Support\BuildInfo`.
- Privacy policy (`/datenschutz`, `PrivacyController`, `resources/views/public/privacy.blade.php`): operator details come only from `AppSetting`; without them the page is a 404 and `public.privacy-links` renders nothing. Whenever a feature sends personal data to a new service, sets a cookie or stores new personal data, update the text there.
- Settings live in the single-row `app_settings` table (`AppSetting::current()`); secrets are encrypted with `APP_KEY`.

## Rules

- No personal data of the maintainer in the repository (code, docs, handbuch/, wiki, commits, issues).
- Spamhaus only via DQS with the user's key; public Spamhaus zones are never queried.
- HTTP requests whose target a monitored domain decides (web hosts, MTA-STS policy, BIMI logo) go through `App\Support\Http\PublicHttp`, never directly through `Http::`: it refuses internal addresses, also after redirects.
- Host and domain inputs accept copied URLs: extract the name only through `App\Support\HostInput` (`host()`, `domain()`).
- Never trust `X-Forwarded-Host`/`X-Forwarded-Prefix` (`bootstrap/app.php`); in production all links are built from `APP_URL`.
- "Not checkable" (`CheckStatus::Unknown`) must never trigger an alert.
- "Not relevant" (`CheckStatus::NotApplicable`, e.g. MTA-STS for a domain without MX) is never a problem. The overall domain status comes from `CheckStatus::overall()`: info and not relevant count as OK.
- Cloudflare proxy IP ranges and name server detection live only in `App\Support\Cloudflare`. Mail-related facts several checks need (`receivesMail()`, `sendsMail()`, `dnssecValidated()`, `tlsa()`) live in `CheckContext`.

## Documentation

- `handbuch/<Page>.md`: full details, one file per wiki page; the source of the wiki. Link other pages as `Page.md#anchor`, repository files as `../path`.
- `README.md`: short overview; only update for a new check/module or a changed quick start.
- `docs/`: website at https://network-tools.einsle.com (GitHub Pages via `.github/workflows/pages.yml`), English, overview of all features, keep SEO/GEO metadata (`index.html` JSON-LD, `llms.txt`, `sitemap.xml`) in sync. `docs/og.png` (1200×630) is the social preview.
- Wiki: never edit by hand. `.github/workflows/wiki.yml` regenerates it from `handbuch/` with `scripts/build-wiki.py` after every change on `main` and fails on broken links.
