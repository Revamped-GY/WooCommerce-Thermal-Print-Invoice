# Changelog

All notable changes to WooCommerce Thermal Print Invoice are documented here.

The format follows [Keep a Changelog](https://keepachangelog.com/) and the project uses [Semantic Versioning](https://semver.org/).

## [2.3.8] - 2026-05-03

### Added

- Customer shipping address printed on the receipt under the phone number, capped at two lines, for fast delivery sorting
- New `build_compact_address()` PHP helper that prefers the shipping address and falls back to billing
- 1.6x contrast boost on the logo before Floyd Steinberg dithering, plus 2x source resolution, for crisper print
- Strict two visual line cap on address rendering in the canvas renderer so a long city name cannot push it onto a third line

### Removed

- "Status" row in the order meta block. Saves a line of paper.
- Customer email line. Replaced with the shipping address.

## [2.3.7] - 2026-05-02

### Fixed

- Receipt printing twice with the header repeated. Root cause was the print pipeline interpreting `@page size: 58mm auto` as the dialog page height, then splitting any taller canvas across two pages. Replaced by injecting a dynamic `@page` rule with the canvas's exact rendered height in millimetres, plus converting the canvas to a PNG `<img>` so the print pipeline cannot slice it.

## [2.3.6] - 2026-05-02

### Fixed

- "TOTAL" wrapping mid character to "TOTA" then "L" when the order amount was wide. Rewrote `addTwoCol` with three cases: side by side when both fit, stacked when the label fits but does not fit alongside the amount, wrapped only when the label itself is wider than the content area.
- Multi-page split caused by the previous `@page` change. Reverted to `58mm auto` and added `page-break-inside: avoid` on the canvas as a defensive measure.

## [2.3.5] - 2026-05-02

### Changed

- Locked three settings out of the UI: paper width is forced to 58 mm, print engine is forced to browser print dialog, print format is forced to image. These produced the best output across the user's hardware setup and were locked to avoid accidental changes.
- Settings page rewritten with grouped sections and friendly descriptions for non technical users
- Logo can now fill up to 95% of the receipt width and 760 pixels tall, up from 85% and 600 pixels

### Notes

- The previous `@page size: 58mm 210mm` change was an attempt to pre fill the print dialog. It did not work reliably and was reverted in 2.3.6.

## [2.3.4] - 2026-05-02

### Changed

- Bumped fonts hard for "much bigger and bolder" print output. Body 104px, store name 132px, TOTAL 168px Arial Black.

## [2.3.3] - 2026-05-02

### Changed

- Bumped fonts again. Body 88px, store name 110px, TOTAL 130px.

## [2.3.2] - 2026-05-02

### Changed

- Switched body font from Consolas mono to Helvetica/Arial Bold sans serif. Headers use Arial Black.
- Increased canvas resolution from 768 to 1024 pixels wide for 58 mm, giving cleaner downsamples by the print pipeline.

## [2.3.1] - 2026-05-02

### Changed

- Doubled canvas resolution to 768 pixels wide for sharper print. Bumped fonts ~30% to compensate for print pipeline shrinkage.

## [2.3.0] - 2026-05-01

### Added

- New canvas image render mode (`print_format = 'image'`) that draws the entire receipt onto a single bitmap before printing. Bypasses the HTML print pipeline's mid word breaks and squished tables.
- Smart `addTwoCol` two column layout helper used by the canvas renderer

### Changed

- HTML render mode kept available as a fallback but no longer the default

## [2.2.1] - 2026-04-30

### Fixed

- Mid word breaks ("Glycin / ate") and squished totals ("Subtotal$5,400") in the HTML render path on Android Bluetooth print pipelines

## [2.2.0] - 2026-04-30

### Added

- Synthetic sample receipt for the Preview and Test Print buttons on the settings page. No real order required.
- HTML side logo dithering when in HTML render mode
- HTML side CODE128 SVG barcode of the order number
- `WC_TPI_Updater` class that watches GitHub Releases and offers the new version through the standard WordPress plugin update flow
- Override constants `WC_TPI_GITHUB_REPO` and `WC_TPI_DISABLE_UPDATER` in `wp-config.php`

### Changed

- HTML body refactored to use `$order_data` array everywhere instead of direct `$order` method calls. Lets sample mode reuse the same render path.

## [2.1.0] - 2026-04-29

### Added

- CP437 character map for the ESC/POS encoder. Common accented Latin characters and currency symbols (£, ¥, ¢) now print correctly in WebUSB mode.
- Floyd Steinberg dithered logo rasteriser for ESC/POS direct print mode
- CODE128 barcode of the order number in the ESC/POS output
- Country code resolution to country name in the receipt header
- Tax display setting respected from `woocommerce_tax_display_cart`. Items show inc tax when set.

### Security

- Order data injection hardened with `JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP`. A customer name containing `</script>` can no longer break out of the JS context.

## [2.0.0] - 2026-04-29

### Added

- HPOS (High Performance Order Storage) compatibility declaration and column hooks
- HMAC signed receipt URLs with a 15 minute expiry. Replaces the long lived WordPress nonce.
- Security headers on the receipt page: `Referrer-Policy: no-referrer`, `X-Robots-Tag: noindex, nofollow, noarchive`, `X-Content-Type-Options: nosniff`
- Variation and addon meta rendered under each line item via `wc_display_item_meta()`
- Fees and refunds rendered as their own rows in the totals table
- Print engine setting: browser print dialog (default) or direct ESC/POS over WebUSB

### Removed

- Unauthenticated access to the receipt endpoint. The `admin_post_nopriv_*` registration is gone.

### Changed

- Author and rebrand: now published by Revamped GY (https://revamped.gy)

## [1.x] - pre April 2026

Internal iteration. Not published as releases.
