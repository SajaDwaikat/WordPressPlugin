# Changelog

## 0.3.0 (2026-11-30)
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
