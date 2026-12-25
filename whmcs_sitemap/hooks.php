<?php

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

// Also tells the admin page that WHMCS has loaded this file.
const WHMCS_SITEMAP_DAILY = true;

add_hook('DailyCronJob', 1, function () {
    require_once __DIR__ . '/lib/build.php';
    $report = whmcs_sitemap_generate(300, true);
    logActivity('Sitemap Generator: ' . $report['message']);
});
