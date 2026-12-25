# WHMCS XML Sitemap Generator

A WHMCS addon module that finds every public page on your website and keeps `sitemap.xml` up to date by itself.

It starts at your home page and follows the links a logged-out visitor can see: menus, footer, store pages, knowledgebase articles, announcements and your own custom pages. New pages are added as soon as something links to them.

## Features

* **Finds your pages for you.** There is no list to maintain.
* **Updates every day** with the WHMCS cron, plus an **Update now** button.
* **Checks each page before listing it.** Errors, redirects, pages marked `noindex` and pages that need a login are left out.
* **Skips what doesn't belong in search results:** cart steps, ticket forms, tag clouds, RSS feeds, and announcement archives and page numbers.
* **Reports broken links** on your website, and where it found them.
* **Protects your current sitemap.** It is kept if the site can't be read, the check runs out of time, or a daily run finds less than half the pages it had before.
* **Extra pages** and **Leave out** settings for anything you want to add or skip.

## Requirements

* WHMCS 8 or newer
* PHP 7.2 or newer, with the cURL and DOM extensions
* **Friendly URLs** set to **Full Friendly URLs** or **Friendly index.php** in System Settings > General Settings > General
* Your server must be able to open your own website

## Installation

1. Download `whmcs_sitemap.zip` and extract it, or clone this repository.
2. Upload the `whmcs_sitemap` folder to `/modules/addons/` in your WHMCS directory. The main file should end up at `modules/addons/whmcs_sitemap/whmcs_sitemap.php`.
3. In the WHMCS admin area, open **System Settings > Addon Modules** and activate **Sitemap Generator**.
4. Click **Configure**, choose which admin roles can use it, and click **Save Changes**.
5. Open **Addons > Sitemap Generator** and press **Update now**. It can take a minute.
6. Submit `https://yourdomain.com/sitemap.xml` in Google Search Console.

## Upgrading from version 1.7

1. Replace the old `whmcs_sitemap` folder with the new one.
2. Open **System Settings > Addon Modules**, click **Configure** next to Sitemap Generator, then **Save Changes**. WHMCS only turns on the daily update after this step.
3. Press **Update now** under **Addons > Sitemap Generator**.

## Settings

| Setting | What it does |
|---|---|
| Sitemap Filename | The file written to your WHMCS root. Default: `sitemap.xml` |
| Extra pages | Pages that nothing links to, one per line, such as `special-offer.php` |
| Leave out | Skips any address containing this text, one per line |

## Troubleshooting

* **"The home page could not be read."** Your server is being blocked from opening your own site. If you use Cloudflare or another firewall, allow your server's IP address.
* **"Daily updates are not on yet."** Open **Addon Modules**, click **Configure** next to Sitemap Generator, then **Save Changes**.
* **"The check ran out of time."** The button stops after 80 seconds and the daily run after 5 minutes. On a large site, let the daily run do it.
* **A page is missing.** Check that something links to it and that it opens without logging in. Otherwise add it under **Extra pages**.

Only pages inside your WHMCS address are listed. If WHMCS is in a subfolder such as `/billing/`, pages outside that folder are not included. A sitemap can hold up to 600 pages.

## Changes

**2.2**
* Works with Full Friendly URLs as well as Friendly index.php addresses.

**2.1**
* Leaves out single product links, which open a cart step, and mistyped links ending in `.php`.

**2.0**
* Finds pages by following the links on your website instead of using a fixed list.
* Daily updates, broken link report, and the Extra pages and Leave out settings.

**1.7**
* Core pages and knowledgebase articles.
