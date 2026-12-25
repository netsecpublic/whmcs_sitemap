<?php
/**
 * WHMCS XML Sitemap Generator
 * Finds every public page on the website and keeps sitemap.xml up to date.
 */

if (!defined("WHMCS")) {
    die("This file cannot be accessed directly");
}

require_once __DIR__ . '/lib/build.php';

function whmcs_sitemap_config() {
    return array(
        'name' => 'Sitemap Generator',
        'description' => 'Finds every public page on your website and updates sitemap.xml every day.',
        'author' => '<a href="https://hostingbarn.africa" target="_blank" rel="noopener">HostingBarn</a>',
        'language' => 'english',
        'version' => '2.2',
        'fields' => array(
            'sitemap_filename' => array(
                'FriendlyName' => 'Sitemap Filename',
                'Type' => 'text',
                'Size' => '25',
                'Default' => 'sitemap.xml',
                'Description' => 'The name of the file to be generated in your WHMCS root.',
            ),
            'extra_pages' => array(
                'FriendlyName' => 'Extra pages',
                'Type' => 'textarea',
                'Rows' => '4',
                'Cols' => '60',
                'Description' => 'Optional. Pages that nothing links to, one per line, such as special-offer.php',
            ),
            'exclude_pages' => array(
                'FriendlyName' => 'Leave out',
                'Type' => 'textarea',
                'Rows' => '4',
                'Cols' => '60',
                'Description' => 'Optional. Any address containing one of these is skipped, one per line.',
            ),
        )
    );
}

function whmcs_sitemap_activate() {
    return array('status' => 'success', 'description' => 'Sitemap Generator is active and will update every day.');
}

function whmcs_sitemap_deactivate() {
    return array('status' => 'success', 'description' => 'Sitemap Generator is off. The last sitemap has been left in place.');
}

function whmcs_sitemap_output($vars) {
    $e = function ($text) {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    };
    $fresh = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_sitemap'])) {
        check_token('WHMCS.admin.default');
        @set_time_limit(120);
        $fresh = whmcs_sitemap_generate(80, false);
    }
    $report = $fresh ?: json_decode((string) \WHMCS\Config\Setting::getValue(WHMCS_SITEMAP_REPORT), true);
    $url = rtrim(\WHMCS\Config\Setting::getValue('SystemURL'), '/') . '/' . whmcs_sitemap_file();

    if (!defined('WHMCS_SITEMAP_DAILY')) {
        echo '<div class="alert alert-warning"><strong>Daily updates are not on yet.</strong> Open System Settings &gt; Addon Modules, '
            . 'click Configure next to Sitemap Generator, then Save Changes.</div>';
    }
    if ($report) {
        echo '<div class="alert alert-' . ($report['ok'] ? 'success' : 'danger') . '">' . $e($report['message'])
            . ' <small>Last run ' . date('j M Y, H:i', (int) $report['time']) . '</small></div>';
    }

    echo '<p>Your sitemap: <a href="' . $e($url) . '" target="_blank">' . $e($url) . '</a></p>';
    echo '<p>It updates every day with the WHMCS cron. Press the button to update it straight away. This can take a minute.</p>';
    echo '<form method="post" action="' . $e($vars['modulelink']) . '">' . generate_token('form')
        . '<input type="hidden" name="generate_sitemap" value="1">'
        . '<button type="submit" class="btn btn-primary">Update now</button></form>';

    if ($report && $report['broken']) {
        echo '<h3 style="margin-top:25px">Links on your website that don\'t work</h3>'
            . '<table class="datatable" width="100%" cellspacing="1" cellpadding="3"><tr><th>Link</th><th>Error</th><th>Found on</th></tr>';
        foreach ($report['broken'] as $link) {
            echo '<tr><td>' . $e($link['url']) . '</td><td>' . ($link['code'] ? (int) $link['code'] : 'No reply') . '</td><td>'
                . $e($link['from']) . '</td></tr>';
        }
        echo '</table>';
    }
    if ($fresh && $fresh['pages']) {
        echo '<h3 style="margin-top:25px">Pages found</h3><ul>';
        foreach ($fresh['pages'] as $page) {
            echo '<li><a href="' . $e($page) . '" target="_blank">' . $e($page) . '</a></li>';
        }
        echo '</ul>';
    }
}
