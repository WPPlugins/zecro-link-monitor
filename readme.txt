=== Zecro Link Monitor ===
Contributors: zecroapp
Tags: broken links, 404, link checker, dead links, seo
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Find and fix broken links and 404s on your WordPress site.

== Description ==

Broken links frustrate visitors and make a site look neglected. Zecro Link Monitor finds them and gives you one clear list to fix. Automatic background checks stay off until you turn them on.

**Light on your server.** Zecro Link Monitor checks a few links at a time in the background, no more than two per website per run, with a short pause between requests. It never checks links while visitors load your pages, and it keeps everything in one small database table that cleans itself up.

**Fewer false alarms.** Many sites block automated checkers, so a link that works fine in your browser can look "broken" to a plugin. Zecro Link Monitor reports those as *Unverified* instead of *Broken*. Timeouts and server errors are retried on a later run before a link is reported, so a site that was down for a minute won't flood your report.

**Fix in one click.** From the report you can:

* **Edit URL**: replace the link everywhere it appears in that post or menu item.
* **Unlink**: remove the link and keep its text (posts and pages; for a menu item, use Edit URL or remove the item in Appearance > Menus).
* **Mark as fixed**: hide it from the report. It stays hidden through later scans and checks until you remove that link or recheck it.
* **Recheck**: check it again right now.

**What gets checked**

* Links in published posts, pages and public custom post types
* Custom links in your navigation menus
* Links to your own site and to other sites

With automatic checks on, links are rechecked on a schedule: working links weekly, broken links daily. Each Check now click runs one batch (up to 10 links). Editing a post rescans it straight away (that only updates the list; it does not request the linked URLs until a check runs).

**This version is free.** There are no locked features, no accounts, no ads and no tracking in this plugin. A paid Pro version is available if you want a scheduled email digest, CSV export, and broken-image checks. See the Get Pro section below. Zecro Link Monitor is made by Zecro LLC.

Built by Zecro LLC with AI assistance; reviewed and tested by us.

© 2026 Zecro LLC. Washington State governing law.

== Get Pro ==

Zecro Link Monitor Pro adds:

* A scheduled email digest of broken links (daily or weekly)
* CSV export of your scan results
* Broken image checks (the images in your post content)

Get Zecro Link Monitor Pro: https://payhip.com/b/8EryD

The plugin on WordPress.org stays free: there are no locked features, accounts, ads or tracking in this version.

== Installation ==

1. In your dashboard, go to **Plugins > Add New**, search for "Zecro Link Monitor" and click **Install Now**, then **Activate**.
2. Go to **Tools > Zecro Link Monitor**. Automatic checks are off until you turn them on. Check the box labeled **Automatically check links in the background** if you want the plugin to request the URLs linked from your site on a schedule, or click **Check now** to run a one-time check. Either action is you agreeing to those requests. Check now does not turn automatic checks on.
3. With automatic checks on, come back later to see results; large sites take longer because links are checked a few at a time on purpose. Without them, click Check now again for the next batch.

== Frequently Asked Questions ==

= Will it slow down my site? =

No. After you opt in, checks run in the background through WP-Cron, a few links per run, with a time limit on each run. Visitors never wait for a check. Nothing is scheduled, and no other sites are contacted, until you opt in.

= What does "Unverified" mean? =

The other website refused our automated check (for example with a 403 "Forbidden" or a 429 "Too many requests"). The page is probably fine. Open the link to confirm, then click **Mark as fixed** if it works.

= Why does the scan take a while? =

To protect your server and the sites you link to, Zecro Link Monitor checks up to ten links every five minutes, and no more than two per website in each run. On a site where most links point to other pages of the same site, that works out to roughly 500 to 600 checks a day. Sites that link to many different websites are checked faster.

= My site gets little traffic. Will the checks still run? =

WP-Cron runs when someone visits your site. On very quiet sites, set up a real server cron job that loads wp-cron.php, as your host's documentation describes.

= Who can see the report? =

Editors and administrators. Each person can only change links in content they are allowed to edit.

= Does it contact other websites when I activate it? =

No. Activation only creates the plugin's database table. The plugin does not schedule automatic checks or request any linked URLs until an administrator enables automatic checks or clicks Check now, or a user who can edit that content clicks Recheck on a single link.

= Does it send my data anywhere? =

No. See "Privacy and external requests" below.

= What happens when I delete the plugin? =

Deleting the plugin from the Plugins screen removes its table, settings and scheduled tasks.

= My own pages show as Unverified. Why? =

Links to your own site are checked over the web like any other link. If your site is behind a password (for example HTTP basic authentication on a staging site) or in maintenance mode, those checks are refused, so your own links show as *Unverified*. They will be checked normally once the site is open to visitors.

= Does it work on multisite? =

Yes. Each site keeps its own report and checks its own content. Deleting the plugin removes its data from every site in the network.

= What isn't checked? =

Images, comments, custom fields, widgets and redirect chains are not checked in this free version. Zecro Link Monitor Pro adds broken-image checks, plus an email digest and CSV export. See Get Pro below.

= I need help =

Email zecroapp@gmail.com.

== Privacy and external requests ==

Automatic checks are off until an administrator opts in. When a check runs (after an administrator enables automatic checks or clicks Check now, or a user who can edit that content clicks Recheck on a single link), Zecro Link Monitor sends a request from your server to the address that link points to, the same way a link checker or search engine would. The request identifies itself with a generic User-Agent string (BrokenLinkMonitor and the plugin version) and does not include your site's URL. It contacts no other service. No data about you or your visitors is sent anywhere, and all results are stored in your own WordPress database.

== Screenshots ==

1. The report: broken links with one-click Edit URL, Unlink, Mark as fixed and Recheck.
2. Unverified links are kept apart from broken ones, so blocked checks don't cause false alarms.

== Changelog ==

= 1.0.4 =
* Automatic link checks stay off until an administrator opts in. Activation no longer schedules background checks or contacts other sites.
* Manual Check now is limited to administrators and runs one batch per click. Recheck on a single link can be used by a user who can edit that content. Neither turns automatic checks on.
* The request User-Agent is now a generic BrokenLinkMonitor version string and no longer includes the site URL.
* Admin CSS and JavaScript load only on this plugin's Tools screen.

= 1.0.3 =
* Renamed the plugin to Zecro Link Monitor (slug zecro-link-monitor).

= 1.0.2 =
* Renamed the plugin to Broken Link Monitor (slug broken-link-monitor).
* Updated the short description and tags.

= 1.0.1 =
* Added a short Get Pro section and an optional link on the report screen for Broken Link Monitor Pro (email digest, CSV export, and broken-image checks).
* Set the WordPress.org contributor account to zecroapp.

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.4 =
Automatic checks stay off until you opt in. The checker no longer sends your site URL in the User-Agent.

= 1.0.3 =
Renamed to Zecro Link Monitor.

= 1.0.2 =
Renamed to Broken Link Monitor.

= 1.0.1 =
Optional Broken Link Monitor Pro mention on the report screen. The plugin stays free, with no locked features.

= 1.0.0 =
First release.
