<?php
/**
 * Builds and saves the sitemap. Used by the admin button and the daily cron.
 */

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

use WHMCS\Config\Setting;
use WHMCS\Database\Capsule;

require_once __DIR__ . '/crawler.php';

const WHMCS_SITEMAP_REPORT = 'WhmcsSitemapReport';

function whmcs_sitemap_setting(string $name): string
{
    return (string) Capsule::table('tbladdonmodules')
        ->where('module', 'whmcs_sitemap')->where('setting', $name)->value('value');
}

function whmcs_sitemap_lines(string $text): array
{
    return array_values(array_filter(array_map('trim', preg_split('/\R/', $text))));
}

/** Public articles and store groups, in case something isn't linked from the website. */
function whmcs_sitemap_database_pages(string $root): array
{
    $urls = [$root . 'index.php/store'];

    foreach (Capsule::table('tblproductgroups')->where('hidden', 0)->get() as $group) {
        if (!empty($group->slug)) {
            $urls[] = $root . 'index.php/store/' . rawurlencode($group->slug);
        }
    }

    $slug = function ($title) {
        return trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $title), '-');
    };

    $articles = Capsule::table('tblknowledgebase')
        ->join('tblknowledgebaselinks', 'tblknowledgebase.id', '=', 'tblknowledgebaselinks.articleid')
        ->join('tblknowledgebasecats', 'tblknowledgebaselinks.categoryid', '=', 'tblknowledgebasecats.id')
        ->where('tblknowledgebasecats.hidden', '!=', 'on')
        ->select('tblknowledgebase.id', 'tblknowledgebase.title', 'tblknowledgebase.private')
        ->distinct()
        ->get();
    foreach ($articles as $article) {
        if ($article->private == 'on') {
            continue; // clients only
        }
        $urls[] = $root . 'index.php/knowledgebase/' . $article->id . '/' . $slug($article->title) . '.html';
    }

    $announcements = Capsule::table('tblannouncements')->where('published', 1)->where('parentid', 0)->get();
    foreach ($announcements as $item) {
        $urls[] = $root . 'index.php/announcements/' . $item->id . '/' . $slug($item->title) . '.html';
    }
    return $urls;
}

function whmcs_sitemap_file(): string
{
    $name = basename(whmcs_sitemap_setting('sitemap_filename'));
    return preg_match('/^[\w.-]+\.xml$/i', $name) ? $name : 'sitemap.xml';
}

function whmcs_sitemap_count(string $path): int
{
    return is_file($path) ? substr_count((string) file_get_contents($path), '<loc>') : 0;
}

/**
 * Crawls the site and replaces the sitemap. An existing sitemap is only replaced by a complete result.
 *
 * @return array ['ok' => bool, 'message' => string, 'time' => int, 'pages' => string[], 'broken' => array]
 */
function whmcs_sitemap_generate(int $seconds, bool $daily): array
{
    $report = ['ok' => false, 'message' => '', 'time' => time(), 'pages' => [], 'broken' => []];
    try {
        $root = rtrim(trim((string) Setting::getValue('SystemURL')), '/') . '/';
        if ($root === '/') {
            throw new RuntimeException('The WHMCS System URL is not set in General Settings.');
        }

        $extra = [];
        foreach (whmcs_sitemap_lines(whmcs_sitemap_setting('extra_pages')) as $line) {
            $extra[] = preg_match('#^https?://#i', $line) ? $line : $root . ltrim($line, '/');
        }

        $crawler = new WhmcsSitemapCrawler($root, $seconds, whmcs_sitemap_lines(whmcs_sitemap_setting('exclude_pages')));
        $crawler->run(array_merge($extra, whmcs_sitemap_database_pages($root)));
        $pages = array_keys($crawler->pages);
        $report['pages'] = $pages;
        $report['broken'] = array_slice($crawler->broken, 0, 25);

        if (!isset($crawler->pages[$root])) {
            $code = $crawler->broken[0]['code'] ?? 0;
            throw new RuntimeException('The home page could not be read' . ($code ? ' (error ' . $code . ')' : '')
                . '. If Cloudflare is blocking the check, allow your server\'s own IP address there.');
        }
        if (!$crawler->complete) {
            throw new RuntimeException('The check ran out of time before reaching every page.');
        }

        $path = ROOTDIR . DIRECTORY_SEPARATOR . whmcs_sitemap_file();
        $before = whmcs_sitemap_count($path);
        if ($daily && count($pages) < $before / 2) {
            throw new RuntimeException('Only ' . count($pages) . ' pages were found, down from ' . $before
                . '. If that is right, press Update now.');
        }

        $xml = new DOMDocument('1.0', 'UTF-8');
        $xml->formatOutput = true;
        $set = $xml->appendChild($xml->createElementNS('http://www.sitemaps.org/schemas/sitemap/0.9', 'urlset'));
        foreach ($pages as $page) {
            $entry = $set->appendChild($xml->createElement('url'));
            $entry->appendChild($xml->createElement('loc'))->appendChild($xml->createTextNode($page));
        }

        // Written beside the real file and swapped in, so Google never reads half a sitemap.
        $temp = $path . '.new';
        if (file_put_contents($temp, $xml->saveXML()) === false || !rename($temp, $path)) {
            throw new RuntimeException('Could not write ' . $path . '. Check the folder\'s permissions.');
        }
        @chmod($path, 0644);
        $report['ok'] = true;
        $report['message'] = count($pages) . ' pages listed.';
    } catch (\Exception $e) {
        $report['message'] = $e->getMessage() . ' The previous sitemap has been kept.';
    }

    Setting::setValue(WHMCS_SITEMAP_REPORT, json_encode(['pages' => count($report['pages'])] + $report));
    return $report;
}
