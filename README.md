# Site Owner SEO

WordPress plugin for site owners: SEO Insights Dashboard, SEO Management Form, Bulk editor and Google Search Console insights.

- Version: 1.0.0
- Target release v1.0: March 15, 2027
- Default language: English. Bundled translation: Arabic.
- Requires WordPress 6.8+ and PHP 8.3+. Tested on WordPress 6.8, 6.9, 7.0 and 7.1.

The earlier SEO Pilot plugin was removed from this repository. Its full history stays in git (see commits before the "Replace SEO Pilot with Site Owner SEO" commit).

Changes are listed in [CHANGELOG.md](CHANGELOG.md). The WordPress.org description is in `readme.txt`.

## What is in this repository

| Folder or file | What it is |
| --- | --- |
| `site-owner-seo.php`, `includes/`, `assets/`, `languages/` | The plugin (this is what ships) |
| `tests/` | Unit tests (`php tests/<name>-test.php`) |
| `relay/` | Sign in relay for "Sign in with Google". A separate small PHP service, not part of the plugin zip. See [relay/README.md](relay/README.md) |
| `bin/build-zip.sh` | Builds the release zip without development files (uses `.distignore`) |
| `docs/legal-drafts.md` | Draft privacy policy and terms to publish on the author's website |
| `.wordpress-org/` | Banner and icon for the WordPress.org page |

## Development

- Run all tests: `for t in tests/*.php; do php "$t" | tail -1; done`
- Code style: WordPress Coding Standards with PHPCompatibilityWP. The WordPress "Plugin Check" plugin reports no problems.
- Translations: edit the Arabic list, then regenerate `languages/site-owner-seo.pot`, `-ar.po` and `-ar.mo`.
- Build a release: set the version in the plugin header and in `readme.txt` (Stable tag), then `bash bin/build-zip.sh`.

## Google connection

Search Console data is read through the REST API with `wp_remote_request`; no Google library is used. Two ways to connect:

1. **Sign in with Google** (uses the author's relay at `https://sajamohammad.site/seo-relay` by default; override it with `SOS_GOOGLE_RELAY` or the `site_owner_seo_google_relay` filter).
2. **Service account** (under Advanced in Settings).

Both are read only. Keys and tokens are stored encrypted and removed on disconnect and on uninstall.
