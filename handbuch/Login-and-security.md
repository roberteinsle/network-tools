# Login and security

## Login without passwords

network-tools has no passwords.

- **Passkey** (recommended): register one or more passkeys under *Settings → Passkeys* (fingerprint, face ID, security key or password manager). Afterwards, log in with a single click.
- **Magic link** (fallback): enter your email on the login page and you receive a link. It is valid for **15 minutes** and works only once. At most five links per address are sent within 15 minutes and at most 20 within 24 hours; passkeys keep working when that limit is reached, and `php artisan app:user <email>` on the console always prints a new link; the page always answers the same way and sends the mail after the response, so it does not reveal whether an account exists.
- The first user is created on the console with `php artisan app:user`, which prints a login link directly, so no SMTP is needed for the first login.

## Protection against misuse

- Login links always point to `APP_URL`. The headers `X-Forwarded-Host` and `X-Forwarded-Prefix` are ignored, so nobody can redirect a link to another site.
- The HTTP/HSTS, MTA-STS and BIMI checks never request internal addresses (private networks, localhost, cloud metadata), not even after a redirect. A monitored domain cannot use the server to reach your internal network.
- Login attempts are limited per visitor. Behind Cloudflare the visitor's real address counts, not the Cloudflare server.
- Alert mails show values from foreign DNS records as plain text, so a monitored domain cannot place links or images in them.

## Data protection

- network-tools runs on your own server. It only contacts the DNS resolvers, RDAP servers, blacklists and hosts that the checks need. There is no telemetry.
- A public [privacy policy](Configuration.md#privacy-policy-datenschutz) with your details as the operator can be switched on in the settings.
- The optional [AI copilot](AI-copilot.md) sends a domain's results to the selected AI provider only when you ask it. API keys of AI models are stored encrypted as well.
- The SMTP password and the Spamhaus DQS key are stored encrypted with `APP_KEY` and never shown again in the backend.
- Spamhaus is only used through DQS with your own key, in line with the Spamhaus terms of use.

## Reporting vulnerabilities

Please report security issues privately through [GitHub security advisories](https://github.com/roberteinsle/network-tools/security/advisories/new) instead of a public issue.
