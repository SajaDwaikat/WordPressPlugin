# Sign in relay for Site Owner SEO

A small PHP service that makes "Sign in with Google" work for every website that uses the plugin.

**Why it exists.** Google only sends people back to addresses registered in advance, and each website has a
different address. The relay is the one registered address. It also keeps the Google app secret, so the secret
never ships inside the plugin.

**What it stores.** Nothing permanent. Short lived files (10 to 15 minutes) hold the sign in in progress. The
refresh token passes through once, to the website that asked for it, and is not kept.

## Setup

1. In Google Cloud create an OAuth client of type **Web application**. Add `https://<your relay>/callback` as an
   Authorized redirect URI. Enable the Google Search Console API in the same project.
2. Put this folder on any PHP 7.4+ host with HTTPS and the curl extension.
3. Copy `config.sample.php` to `config.php` and fill in `client_id`, `client_secret`, `public_url` and a `storage`
   folder outside the web root that PHP can write to.
4. The plugin uses `OAuthFlow::DEFAULT_RELAY` (the author's relay). To use your own, define
   `SOS_GOOGLE_RELAY` or use the `site_owner_seo_google_relay` filter. If the filter returns an empty string the
   plugin hides the sign in button and shows the service account option only.

## Endpoints

| Endpoint | Used by | What it does |
| --- | --- | --- |
| `GET /start?return&state` | the owner's browser | Checks the return address, shows which website asks, links to Google |
| `GET /callback` | Google | Exchanges Google's code, makes a one time code, sends the owner back to the website |
| `POST /exchange` | the website | Trades the one time code for the refresh token (works once, 5 minutes) |
| `POST /refresh` | the website | Trades the refresh token for a short access token |
| `POST /revoke` | the website | Asks Google to cancel the refresh token |

## Safety notes

- Return addresses must be `https://…/wp-admin/admin-post.php?action=sos_google_oauth_return`.
- The consent page names the website that asked, so a forged link is visible to the owner.
- Each website checks its own random `state` before it accepts the return.
- Requests are limited to about 30 per minute per address. Keep access logs free of request bodies.
- Only the read only Search Console scope is requested, plus the account email.

## Testing

`tests/` in the plugin folder has unit tests. For a full run, point `auth_url`, `token_url`, `revoke_url` at a fake
Google, set `allow_local` to true and run `SOS_RELAY_CONFIG=/path/config.php php -S 127.0.0.1:8201 index.php`.
