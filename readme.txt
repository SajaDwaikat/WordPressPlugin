=== Site Owner SEO ===
Contributors: sajadwaikat
Tags: seo, multilingual, meta description, canonical, arabic
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Your SEO score and top fixes for every language of your site, with per-language titles, descriptions and canonicals. English and Arabic.

== Description ==

Site Owner SEO is made for people who own a website but are not SEO specialists. It checks your published pages, gives you one score from 0 to 100, and tells you which problems to fix first.

**Why it is different**

Most SEO plugins treat a second language as an afterthought. Site Owner SEO keeps the SEO fields of each language separate, shows which pages are missing a translation, and works with Polylang, WPML and themes that have their own built-in languages, so no translation plugin is needed. The plugin itself comes in English and Arabic (right-to-left supported), every feature is free, and there is nothing to upgrade to.

**Main features**

* One score from 0 to 100, the top 5 problems with a "Fix this" button and a plain explanation of why each one matters.
* A separate score and page speed result for each language of your site.
* Language coverage: every page with all its translations in one table, so you can see what has no version in a language.
* SEO Management form with a live search result preview, and a Bulk editor to change the titles and descriptions of many pages in one table.
* "How Google sees you": pages shown in Google, clicks, impressions and average position, read from your own Google Search Console with one Sign in with Google (read only).

**What it checks**

* Meta descriptions: missing, too short or too long.
* Page titles: missing, too short, too long or the same as another page.
* Canonical addresses: not a full web address, another website, http instead of https, or another page.
* Main heading: every page should have exactly one H1.
* Image descriptions (alt text): images in the page content should say what they show. Decorative images and tracking pixels are skipped, and the header and footer are not judged.

**What you can change**

The SEO Management form lets you pick any page, post or other public content type (for example Services or Projects) and edit its page title, meta description, page address (URL slug) and canonical address. What you save is printed on the live page. Empty fields leave WordPress's normal behaviour untouched.

**Good to know**

* The plugin is available in English and Arabic (right-to-left supported); your site can use any languages your theme or translation plugin provides.
* Editors can use the form only for pages they are already allowed to edit. You can turn this off in Settings.
* Your SEO data is kept if you uninstall the plugin, unless you tick the option to delete it.
* The heading and image checks open your own pages from your own server, like a visitor would. Nothing is sent to other websites.

== External services ==

The plugin works fully without contacting any outside service. Two features are optional and send requests to Google only after you turn them on:

* Page speed: when you enter a PageSpeed Insights key, the public address of a page is sent to Google's PageSpeed Insights API (https://developers.google.com/speed/docs/insights/v5/about) to measure it. Terms: https://policies.google.com/terms. Privacy: https://policies.google.com/privacy.
* Google Search Console: when you connect Google, your website asks the Search Console API (https://developers.google.com/webmaster-tools) for read only search data of your own website. If you use "Sign in with Google", the sign in goes through a small relay service run by the plugin author; it holds the token for up to five minutes until your website collects it, then deletes it, and keeps no search data. The relay is at https://sajamohammad.site/seo-relay and a website can use its own with the `SOS_GOOGLE_RELAY` constant. Privacy policy: https://sajamohammad.site/privacy-policy/. Terms: https://sajamohammad.site/terms/.

== Installation ==

1. Upload the `site-owner-seo` folder to `/wp-content/plugins/`, or install the zip from Plugins > Add New.
2. Activate the plugin.
3. Open **SEO Insights** in the admin menu to see your score.
4. Open **SEO Insights > SEO Management** to edit a page.

== Frequently Asked Questions ==

= Does it work with Yoast SEO or Rank Math? =

When another SEO plugin is active (Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework or SmartCrawl), Site Owner SEO stops printing titles, descriptions and canonical addresses on your live pages, so nothing appears twice, and shows a notice on its own pages. Turn the other plugin off if you want Site Owner SEO to control the live pages. Developers can override this with the `site_owner_seo_output_enabled` filter.

= Why does the dashboard say some pages could not be read? =

The heading and image checks open each page from your server, a few per visit, and keep the results for a few hours. Use "Check again now" after you fix something. If a page is slow, password protected or blocked, it is listed with the reason, and it does not lower your score.

= Where is the H1 heading set? =

By your theme or your page content, not by this plugin. The dashboard tells you which pages need a fix.

= Why do I need a Google key for page speed? =

Page speed comes from Google PageSpeed Insights, and Google expects a free key for it. Create one in Google Cloud (enable "PageSpeed Insights API", then create an API key) and paste it in Site Owner SEO > Settings. Your other results work without it. Your website must be public: Google cannot reach a website on your own computer.

= Can it show how Google sees my website? =

Yes. Connect Google Search Console in Settings by signing in with Google, or with a service account under Advanced (both read only) and the dashboard shows how many of your pages appear in Google, clicks, impressions and the searches that bring people. Your website must be public.

= What do I need for "How Google sees you"? =

A Google account that has your website in Google Search Console, with the website verified. If your website is not there yet, add and verify it at https://search.google.com/search-console, then sign in with that same Google account. If the website is not found in the account you sign in with, the dashboard says so and changes nothing in your Google account. A new website can show zeros for a few days until Google has collected data.

= Does it work on multilingual sites? =

Yes. It works with Polylang, WPML and themes that have their own language system. The dashboard lets you view results for all languages or one, and the Bulk editor edits titles and descriptions for one language at a time.

= Does it work on WordPress Multisite? =

It is built to work on each site of a network, but it has been tested on single sites only. If you use it on a network and see a problem, please report it in the support forum.

= Does it add an XML sitemap or structured data? =

No. This version focuses on titles, descriptions, canonical addresses and headings.

== Screenshots ==

1. The dashboard: one score for your site, how Google sees you, and a language chooser.
2. The top 5 issues to fix first, each with a "Fix this" button and why it matters.
3. All results by severity, grouped by the pages that need attention.
4. Language coverage: every page with all its translations in one row.
5. The SEO Management form with a live search result preview.
6. The Bulk editor: change the titles and descriptions of many pages in one table.
7. The Bulk editor in Arabic, showing a page that has no Arabic version yet.
8. Details for each check, with a link to edit what needs fixing.

== Changelog ==

= 1.0.0 =
* New: "Sign in with Google" for Search Console (read only). The sign in goes through the plugin author's relay service, which keeps nothing permanent.
* New: "How Google sees you" on the dashboard: pages shown in Google, clicks, impressions, average position and pages that did not appear.
* New: Bulk editor, language coverage table and a language chooser for Polylang, WPML and themes with their own language system.
* New: a score that weighs the home page and menu pages more, and includes page speed when it is available.
* New: page speed is measured for the home page of each language; with all languages shown the card is hidden and the score says it excludes page speed.
* Improved: the page speed card never reloads the page more than twice in a minute, so a failing test cannot use up your Google quota.
* Improved: the list of pages that did not appear in Google shows ten and counts the rest.

= 0.3.0 =
* New: H1 check with a "Check again now" button.
* New: Arabic translation.
* New: detects other SEO plugins and stops printing on live pages so nothing is doubled.
* New: image alt text check.
* New: the score now includes the H1 and alt text checks.
* Fixed: the theme could print a second meta description next to the saved one.
* Improved: safer cleanup when the plugin is deleted, and the dashboard reports why a page could not be read.

= 0.2.0 =
* SEO score with the top 5 issues, meta description, title and canonical checks, and saved values printed on live pages for every public content type.

== Upgrade Notice ==

= 1.0.0 =
First stable release: Sign in with Google, Search Console insights, Bulk editor and multilingual support.

= 0.3.0 =
Adds the H1 check and the Arabic translation.
