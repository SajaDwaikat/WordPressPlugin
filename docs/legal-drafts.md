# Draft: privacy policy and terms for Site Owner SEO

Drafts to publish on your website. Replace every [PLACEHOLDER]. Publish them as two public pages without sign in
(for example /privacy/ and /terms/) and give the privacy page address to Google when you request verification.
These drafts are not legal advice.

---

## Privacy policy

Last updated: [DATE]

Site Owner SEO ("the plugin") is a WordPress plugin made by Saja Dwaikat ("we", "us"). This policy explains what
the plugin and its sign in service do with information. Contact: [CONTACT EMAIL].

### What stays on your website

The plugin runs inside your WordPress website. Your SEO titles, descriptions, scan results and settings are stored
in your own WordPress database. We do not receive them and we do not have access to your website.

### Connecting Google Search Console (optional)

If you choose "Sign in with Google", the plugin asks for one permission: read only access to your Google Search
Console data (the scope https://www.googleapis.com/auth/webmasters.readonly), and it receives the email address of
the Google account you used.

What we access: the list of your Search Console properties, and search performance data for your own website:
clicks, impressions, average position, pages and search queries.

How it is used: only to show you how Google sees your website on your plugin dashboard. The plugin never changes
anything in your Google account or Search Console.

Where it is stored:
- The data is requested from Google by your website and kept on your website as a temporary saved copy (about six hours).
- A refresh token that lets your website ask Google for new access is stored on your website, encrypted.
- Our sign in service (relay) passes this token to your website once and does not keep it. It stores nothing
  permanent. It does not keep your search data, because that data goes directly between your website and Google.
- We do not sell, rent or share this information, we do not use it for advertising, and no person at our end reads it.

The plugin's use and transfer of information received from Google APIs follows the Google API Services User Data
Policy, including the Limited Use requirements.

### Ending the connection

Open Site Owner SEO, Settings, and choose "Disconnect Google". The saved token and the saved copy of the data are
deleted from your website and the token is revoked at Google. You can also remove access at any time at
https://myaccount.google.com/permissions. Deleting the plugin removes its saved data from your website.

### Page speed test (optional)

If you enter a PageSpeed Insights key, the plugin sends your public page addresses to Google's PageSpeed Insights
service to measure them. No personal data is sent.

### Security

Tokens and keys are encrypted on your website. The sign in service uses HTTPS only. Requests to it are limited to
stop abuse.

### Children

The plugin is a tool for website owners and is not directed at children.

### Changes and contact

If this policy changes we will update the date above. Questions: [CONTACT EMAIL].

---

## Terms of use

Last updated: [DATE]

1. **The plugin.** Site Owner SEO is free software released under the GPL v2 or later. These terms cover the
   optional Google sign in service operated at [RELAY ADDRESS].
2. **Your responsibility.** You may connect only Google accounts and websites that you own or are allowed to manage.
   You are responsible for what you do with the information the plugin shows.
3. **No guarantee of results.** The plugin helps you find and fix SEO problems. We cannot promise any ranking or traffic.
4. **Availability.** The sign in service is provided as is. It can change or stop, and the rest of the plugin keeps
   working without it (you can connect with a service account instead).
5. **Acceptable use.** Do not try to abuse, overload or reverse engineer the sign in service, or use it for a
   website you do not manage.
6. **Liability.** To the extent the law allows, we are not liable for indirect or lost profits or data. You should keep backups
   of your website.
7. **Ending.** You can stop at any time by disconnecting Google. We may suspend access that breaks these terms.
8. **Contact.** [CONTACT EMAIL].

---

## Notes for the Google verification request

- Domain: the privacy page must be on the same domain you list as the app's home page, and the domain must be verified in Search Console.
- Scope justification (one sentence): "The plugin shows the website owner their own Search Console performance data on their WordPress dashboard; read only."
- Demo video: show the sign in, the consent screen with the scope, and the dashboard card using the data.
