# Security Policy

## Reporting a Vulnerability

If you find a security issue in this plugin, please do not open a public issue. Send the details privately to the maintainer instead.

**Contact:** open a private security advisory at https://github.com/revamped-gy/wc-thermal-print-invoice/security/advisories/new

Or email **support@revamped.gy** with `[SECURITY] wc-thermal-print-invoice` in the subject line.

Please include:

- A description of the issue
- The plugin version where you saw it
- Steps to reproduce
- The impact you observed (data exposure, privilege escalation, denial of service, etc.)
- Any proof of concept code or screenshots if available

You should expect an acknowledgement within 5 working days.

## Scope

In scope for security reports:

- The receipt rendering endpoint (`admin-post.php?action=wc_tpi_print_receipt`)
- The HMAC token signing and verification
- The settings page input handling
- The WebUSB ESC/POS direct print path
- The auto updater (HTTP calls to GitHub, ZIP extraction)

Out of scope:

- Vulnerabilities in WordPress or WooCommerce themselves. Report those upstream.
- Vulnerabilities that require a privileged WordPress role (Administrator, Shop Manager) to exploit and produce no privilege escalation
- Self XSS that requires the user to paste payload into their own settings

## Supported Versions

The latest minor release receives security fixes. Older releases do not.

| Version | Supported |
|---|---|
| 2.3.x | Yes |
| 2.2.x | No |
| < 2.2 | No |

## Security Practices

This plugin tries to follow these practices. If you find a place where it does not, that is itself worth reporting:

- Receipt URLs are signed with an HMAC tied to the order ID and a 15 minute expiry
- The receipt endpoint is registered for logged in users only (no `admin_post_nopriv_*`)
- Order data injected into JavaScript is encoded with `JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP` to block context break out
- The receipt page sends `Referrer-Policy: no-referrer`, `X-Robots-Tag: noindex, nofollow, noarchive`, `X-Content-Type-Options: nosniff` on every render
- All user supplied settings are sanitised through WordPress core sanitisers before save
- The auto updater verifies new releases against the configured GitHub repository over HTTPS
