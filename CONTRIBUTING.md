# Contributing

Thanks for your interest in contributing to WooCommerce Thermal Print Invoice.

## Before you start

The plugin is in active production use by a real shop and is tuned hard for one specific hardware setup (JP-58H thermal printer over Bluetooth from an Android tablet). Before you propose a code change, read the plugin source. A lot of the layout choices come from print hardware quirks that are not obvious until you see them on the printer.

## Reporting a bug

Open a [GitHub issue](https://github.com/revamped-gy/wc-thermal-print-invoice/issues) with:

- The plugin version (top of `wc-thermal-print-invoice.php`)
- WordPress and WooCommerce versions
- The browser and device used to print (Chrome on an Android tablet, Firefox on Windows, etc.)
- The thermal printer model and how it connects (USB, Bluetooth, Wi Fi)
- A photo of the printed receipt where the bug shows. Photos are essential for print issues. The print pipeline has surprised us multiple times and a photo grounds the diagnosis.
- Steps to reproduce

If the bug is a security issue, do not open a public issue. See [SECURITY.md](SECURITY.md).

## Suggesting a feature

Open an issue first, before writing code. Describe the use case, not the implementation. Many feature requests turn out to be solvable with existing settings or with a small CSS tweak that the maintainer can make in one line.

## Code contributions

### Setup

1. Fork the repository
2. Clone your fork
3. Copy `wc-thermal-print-invoice.php` into your WordPress test site at `wp-content/plugins/wc-thermal-print-invoice/`
4. Activate the plugin
5. Make changes, test in a real WooCommerce environment, print a real receipt

There is no build step. The plugin is a single PHP file with inline JavaScript and CSS. Edit and reload.

### Code style

- **PHP:** WordPress coding standards. Tabs for indentation, escape all output (`esc_html`, `esc_attr`, `esc_url`).
- **JavaScript:** ES5 syntax with `var`. No `let` or `const`. No arrow functions. The receipt page must work in older Android Chrome versions found on cheap thermal printer tablets.
- **CSS:** All inline in the render function. Do not move to a separate stylesheet. Use `@media print { ... }` for print only rules.
- **UK English** in all human readable text (settings page, error messages, comments)
- **No em dashes.** Use full stops, colons or restructure.
- **No Oxford commas.** Write `name, phone and address`, not `name, phone, and address`.
- **No fake marketing language.** No "revolutionary", "cutting edge", "seamless".
- **Specific commit messages.** No "update", "fix" or "changes". Say what you changed and why.

### Pull request checklist

- [ ] Code change tested by printing a real receipt on a real 58 mm thermal printer
- [ ] Plugin header version bumped if shipping a release worthy change
- [ ] CHANGELOG.md updated with a new dated section describing what changed
- [ ] No new build dependencies added (the project is intentionally dependency free)
- [ ] No private values, customer data or local machine details committed

### Sending the PR

1. Push your branch to your fork
2. Open a pull request against `main`
3. Describe the change in plain language. Photos of before and after print are very welcome.
4. Wait for review. The maintainer prints the receipt locally before merging.

## Releasing

Releases are cut by the maintainer only.

1. Bump the version in `wc-thermal-print-invoice.php` (the `Version:` line in the docblock)
2. Update CHANGELOG.md
3. Commit with a message like `Prepare release v2.4.0`
4. Tag: `git tag v2.4.0`
5. Push: `git push && git push --tags`
6. The release workflow at `.github/workflows/release.yml` builds the plugin ZIP and attaches it to the GitHub release
7. The plugin's built in updater picks up the new release within 12 hours and offers it through the standard WordPress update flow

## Questions

Open a GitHub Discussion or contact [Revamped GY](https://revamped.gy).
