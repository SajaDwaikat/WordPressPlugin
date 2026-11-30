=== Site Owner SEO ===
Contributors: sajadwaikat
Tags: seo, meta description, canonical, page title, arabic
Requires at least: 6.8
Tested up to: 7.1
Requires PHP: 8.3
Stable tag: 0.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See your SEO score, fix the top 5 problems, and edit each page's title, description and canonical address. English and Arabic.

== Description ==

Site Owner SEO is made for people who own a website but are not SEO specialists. It checks your published pages, gives you one score from 0 to 100, and tells you which problems to fix first.

**What it checks**

* Meta descriptions: missing, too short or too long.
* Page titles: missing, too short, too long or the same as another page.
* Canonical addresses: not a full web address, another website, http instead of https, or another page.
* Main heading: every page should have exactly one H1.
* Image descriptions (alt text): images in the page content should say what they show. Decorative images and tracking pixels are skipped, and the header and footer are not judged.

**What you can change**

The SEO Management form lets you pick any page, post or other public content type (for example Services or Projects) and edit its page title, meta description, page address (URL slug) and canonical address. What you save is printed on the live page. Empty fields leave WordPress's normal behaviour untouched.

**Good to know**

* Works in English and Arabic (right-to-left supported).
* Editors can use the form only for pages they are already allowed to edit. You can turn this off in Settings.
* Your SEO data is kept if you uninstall the plugin, unless you tick the option to delete it.
* The heading and image checks open your own pages from your own server, like a visitor would. Nothing is sent to other websites.

== Installation ==

1. Upload the `site-owner-seo` folder to `/wp-content/plugins/`, or install the zip from Plugins > Add New.
2. Activate the plugin.
3. Open **SEO Insights** in the admin menu to see your score.
4. Open **SEO Insights > SEO Management** to edit a page.

== Frequently Asked Questions ==

= Does it work with Yoast SEO or Rank Math? =

When another SEO plugin is active (Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework or SmartCrawl), Site Owner SEO stops printing titles, descriptions and canonical addresses on your live pages, so nothing appears twice, and shows a notice on its own pages. Turn the other plugin off if you want Site Owner SEO to control the live pages. Developers can override this with the `sos_output_enabled` filter.

= Why does the dashboard say some pages could not be read? =

The heading and image checks open each page from your server, a few per visit, and keep the results for a few hours. Use "Check again now" after you fix something. If a page is slow, password protected or blocked, it is listed with the reason, and it does not lower your score.

= Where is the H1 heading set? =

By your theme or your page content, not by this plugin. The dashboard tells you which pages need a fix.

= Does it add an XML sitemap or structured data? =

No. This version focuses on titles, descriptions, canonical addresses and headings.

== Changelog ==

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

= 0.3.0 =
Adds the H1 check and the Arabic translation.
