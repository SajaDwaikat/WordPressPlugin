# Changelog

## 1.0.0 (2026-12-10)
- First stable release. Includes everything from 0.3.0.
- New: page speed is measured for the home page of each language (the card follows the chosen language). With all languages shown there is no single page to measure, so the card is hidden and the score says "Score excludes page speed".
- Improved: the saved PageSpeed result is read safely when its value is not a number, and the speed card stops reloading the page after two automatic reloads in a minute.
- Improved: "Pages that did not appear in Google" lists ten pages and says how many more there are (translated to Arabic).
- Changed: the relay and the readme now state that the relay holds the refresh token for up to five minutes until the website collects it, then deletes it.
- Google: the app's branding is verified and the app is published, so any site owner can sign in without the unverified app warning.

## 0.3.0 (2026-11-30)
- New: "Sign in with Google" for Search Console. The owner signs in with a Google account and the website keeps only an encrypted, read only refresh token; the app secret stays on a small relay service (`relay/`, not part of the plugin zip). The button uses the author's relay by default; a website can use its own with `SOS_GOOGLE_RELAY` or the `site_owner_seo_google_relay` filter. The service account option moved under "Advanced". Disconnecting also asks Google to cancel the token.
- New: "How Google sees you" card on the dashboard (pages shown in Google, clicks, impressions, average position, pages that did not appear, top searches) from Google Search Console, kept separate from the score. Settings has a new Google Search Console section: paste the file of a service account (read only). The private key is stored encrypted and never shown again, and is removed on disconnect and on uninstall. No Google library is used.
- Changed: the filters for developers now start with `site_owner_seo_` (`site_owner_seo_output_enabled`, `site_owner_seo_post_types`, `site_owner_seo_site_languages`, `site_owner_seo_default_language`, `site_owner_seo_post_language`, `site_owner_seo_post_translation`, `site_owner_seo_language_home`), and the global functions use the same prefix. Update any custom code that used the old `sos_` names.
- Changed: the first-run welcome card is short: why search engines need clear titles and descriptions, three things the plugin does, "Nothing on your site changes until you press Save", and "Get started" or "Skip for now". A skipped welcome leaves a small "Not scanned yet" box with a Run first scan button, and Settings has a link to see the welcome again.
- New: a "Language coverage" table at the end of the dashboard (when all languages are shown): every page with all its translations in one row, each language marked Complete or Needs attention with the page's own title there, "No version yet" where a language lacks it, and how many pages are complete in every language.
- New: the dashboard language chooser is a list with the number of problems beside each language (and for all languages), a search box when there are many languages, and a note on which language is shown and where the languages come from. The overall score says which pages it covers.
- New: Bulk editor page (SEO Insights > Bulk editor). Edit the SEO title and description of many pages in one table, one language at a time, with a live length counter, a status for each page, a hint of what the site uses today in empty boxes, search, a "Needs attention / Complete" filter and paging. Pages that have no version in the chosen language are listed with a link to add it. Changes are kept in the browser while you switch language, search or change page, and one bar saves them all; each value is stored on the page of its own language.
- Changed: on a multilingual site, the translation of the home page and of each main-menu page counts as important as the original in every language.
- Changed: the overall score now follows the weighted formula of the plan: the home page counts 3 times and main-menu pages 2 times as much as other pages, each page's worst check in a category decides its value (pass 1, warning half, critical 0), and the categories are weighted. Canonical now weighs as much as titles and descriptions. Page speed joins the score when a PageSpeed result is saved; otherwise the dashboard says "Score excludes page speed".
- New: a theme or small plugin can describe its own languages through the filters `sos_site_languages`, `sos_default_language`, `sos_post_language`, `sos_post_translation` and `sos_language_home`, so sites without Polylang or WPML can use the language controls.
- New: multilingual support for Polylang and WPML. A language chooser on the dashboard (with "All languages") and the form; the form edits the page of the chosen language, lists only that language's pages and shows "No <language> version yet" with a link when a translation is missing; the dashboard scores one language at a time, labels each page with its language when all are shown, and counts duplicate titles only inside one language; a warning and a confirmation appear before a canonical address points to another language; an unsupported translation plugin (TranslatePress, Weglot) gets a notice and the site is treated as single-language. No hreflang tags are printed.
- New: a "Check this page again" link next to a page that could not be read, which reads only that page and returns to the dashboard.
- Changed: suggested values now read the paragraphs of the page (and, for page-builder pages, the page as a visitor sees it) and skip menus, footers and scripts.
- Fixed: the SEO Management page script was not loading, so "Reset to default", "Restore previous value", the page search and the unsaved-changes warning did nothing. Scripts now also change their version when the file changes, so a browser never keeps an old copy.
- Changed: "Reset to default" now fills in suggested values built from the page itself (title with the site name, a description taken from the page text, and the page address as the canonical address) instead of emptying the field.
- Changed: SEO Management follows the new design: sticky search preview beside the fields, "You came here to fix" banner from the dashboard, full address under the page address, warnings for a long title or a live page address change, a confirmation step before changing a live address, "View page" after saving, and a bottom action bar.
- New: H1 check on the dashboard, with a "Check again now" button and the reason for any page that could not be read.
- New: Arabic translation and refreshed translation template.
- New: detects other SEO plugins (Yoast, Rank Math, All in One SEO, SEOPress, The SEO Framework, SmartCrawl); while one is active, nothing is printed on live pages and a notice explains why. Filter: `sos_output_enabled`.
- New: image alt text check (main content only; decorative images, tracking pixels, header and footer are skipped).
- New: the score includes the H1 and alt text checks. Both read each page once and share the saved result.
- Faster: the dashboard opens at once. Pages are read in the background, two at a time, with a progress bar, and the page reloads with the results when done. A page that fails is left alone for five minutes instead of being tried again on every visit.
- Fixed: the form said the images of a page had not been checked even when the dashboard had checked them. The form now has a button that checks just that page.
- Faster: the page list and the saved titles, descriptions and canonicals are loaded with a few database questions instead of three per page.
- New: image descriptions can be written in the SEO Management form. They are saved on the media library image and, where the image is written in the page content, in the content too (the page editor keeps the description there). Images are found by file name, so a website address from before a move is no problem.
- Improved: the alt text card links to that form.
- New: "Visible to search engines" check: finds pages that carry noindex (robots meta tag or X-Robots-Tag header) and warns when WordPress discourages search engines for the whole site. It is the sixth test in the score and reads no extra pages.
- New: live Google-style preview and character counters (title and description) in the SEO Management form.
- Improved: the alt text card shows the file names of images without a description and explains that images from the theme or template are not in the page editor.
- Fixed: image descriptions typed in the SEO Management form are saved even when the title or description has a problem, and the form says when they were saved.
- Improved: slow pages get 20 seconds to answer, are read one at a time so a small server is not overloaded, and show a clear message instead of a technical error.
- Fixed: the theme could print a second meta description next to the saved one.
- Changed: results are always fresh. Nothing old is kept or shown as current: a page's result is reused for only five minutes, and a page you edit is read again at once. A page that cannot be read says so instead of showing an earlier answer.
- New design: the dashboard now has a score ring (Good, Needs work, Poor), a summary of problems by severity (always an icon plus a word), the issues to fix first with a "Fix this" button, "last checked" time, and card styling that matches the plugin design.
- New design: SEO Management has a searchable list of pages (with a state icon and word for each), fields stacked with their counters beside the label, "Reset to default" and "Restore previous value" for each field, and a warning before leaving with unsaved changes.
- New design: first-run welcome card, "Top 5 issues to fix first" ranked by severity, page importance (home page, menu pages) and check weight, at most 2 issues per page and one grouped line when more than 5 pages share a problem; each issue says why it matters. "Results by severity" cards that filter the list, and collapsible recommendations. The button is now called "Scan now".
- New: page speed card (Google PageSpeed, phones and computers, kept for 24 hours, loaded in the background). An optional free Google key can be added in Settings; it is stored on your website, never shown again and sent only to Google. Any failure shows a plain message with a Retry button.
- Improved: page speed says plainly when Google cannot open the website (for example a website on your own computer) and tells apart a wrong key, a busy Google and an unreachable page.
- New: "Pages that need attention" lists every page with its problems (each with a Fix this link) and every page that could not be read yet, with the reason. The Passed card says how many checks were run.
- New design: Settings page grouped into Access, Page speed and Your data.
- Improved: temporary results are cleared when the plugin is deleted.

## 0.2.0
- SEO score and top 5 issues, meta description / title / canonical checks, saved values printed on live pages, all public content types.

## Planned for 1.0 (target March 15, 2027)
- Image alt-text check, compatibility testing, release packaging. See the Trello board.
