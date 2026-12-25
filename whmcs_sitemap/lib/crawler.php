<?php
/**
 * Visits the public website as a logged-out visitor and collects every page worth listing.
 * It only ever opens links; it never submits forms or follows links that change anything.
 */

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

class WhmcsSitemapCrawler
{
    const MAX_PAGES = 600;
    const PARALLEL = 4;

    /** Scripts that are private, or that do something when opened. */
    const SKIP_FILES = [
        'clientarea.php', 'affiliates.php', 'login.php', 'dologin.php', 'logout.php', 'register.php', 'pwreset.php',
        'supporttickets.php', 'submitticket.php', 'viewticket.php', 'viewinvoice.php', 'viewquote.php', 'viewemail.php',
        'dl.php', 'upgrade.php', 'creditcard.php', 'oauth', 'announcementsrss.php', 'networkissuesrss.php', 'cron.php',
    ];

    /**
     * Friendly addresses that are private, duplicates, or not pages.
     * store/group/product is the first step of the cart, and one ending in .php is a mistyped link.
     */
    const SKIP_PATHS = '#^(index\.php/)?((login|logout|register|password|account|user|invoice|clientarea|auth|cart)(/|$)'
        . '|knowledgebase/(tag|search)|announcements/(view|page|rss)|download/\d|store/[^/]+/.'
        . '|(knowledgebase|announcements|store|download)/.*\.php$)#i';

    private $root;
    private $host;
    private $basePath;
    private $deadline;
    private $exclude;
    private $queue = [];
    private $seen = [];
    private $foundOn = [];

    public $pages = [];
    public $broken = [];
    public $complete = true;

    public function __construct(string $root, int $seconds, array $exclude = [])
    {
        $this->root = rtrim($root, '/') . '/';
        $this->host = $this->plainHost((string) parse_url($this->root, PHP_URL_HOST));
        $this->basePath = (string) (parse_url($this->root, PHP_URL_PATH) ?: '/');
        $this->deadline = time() + $seconds;
        $this->exclude = $exclude;
    }

    /** @param string[] $extra addresses to check that may not be linked anywhere */
    public function run(array $extra): void
    {
        $this->add($this->root, 'the start page');
        $this->work();
        // Afterwards, so an address used by a real link wins over one built here.
        foreach ($extra as $url) {
            if ($this->usesFullFriendlyUrls()) {
                $url = str_replace($this->root . 'index.php/', $this->root, $url);
            }
            $this->add($url, 'the WHMCS database or settings');
        }
        $this->work();
        ksort($this->pages);
    }

    /** WHMCS can leave index.php out of its addresses. The links on the website show which form it uses. */
    private function usesFullFriendlyUrls(): bool
    {
        foreach (array_keys($this->pages) as $page) {
            if (preg_match('#^' . preg_quote($this->root, '#') . '(store|knowledgebase|announcements)(/|$)#i', $page)) {
                return true;
            }
        }
        return false;
    }

    private function plainHost(string $host): string
    {
        return preg_replace('/^www\./', '', strtolower($host));
    }

    /** Turns a link into its one standard address, or '' if it should not be visited. */
    public function clean(string $link, string $base): string
    {
        $link = trim(html_entity_decode($link, ENT_QUOTES, 'UTF-8'));
        $link = preg_replace('/#.*$/s', '', $link);
        if ($link === '' || preg_match('#^(?!https?:)[a-z][a-z0-9+.-]*:#i', $link)) {
            return '';
        }

        if (strpos($link, '//') === 0) {
            $link = parse_url($base, PHP_URL_SCHEME) . ':' . $link;
        } elseif (!preg_match('#^https?://#i', $link)) {
            $path = (string) (parse_url($base, PHP_URL_PATH) ?: '/');
            if ($link[0] === '/') {
                $path = $link;
            } elseif ($link[0] === '?') {
                $path .= $link;
            } else {
                $path = substr($path, 0, strrpos($path, '/') + 1) . $link;
            }
            $link = parse_url($base, PHP_URL_SCHEME) . '://' . parse_url($base, PHP_URL_HOST) . $path;
        }

        $parts = parse_url($link);
        if (!$parts || $this->plainHost($parts['host'] ?? '') !== $this->host) {
            return '';
        }
        $path = $parts['path'] ?? '/';
        $path = preg_replace('#/(\./)+#', '/', $path);
        while (preg_match('#/(?!\.\./)[^/]+/\.\./#', $path)) {
            $path = preg_replace('#/(?!\.\./)[^/]+/\.\./#', '/', $path, 1);
        }
        if (strpos($path . '/', $this->basePath) !== 0) {
            return '';
        }
        $path = ltrim(substr($path, strlen($this->basePath)), '/');
        parse_str($parts['query'] ?? '', $query);

        // WHMCS also writes index.php/store as index.php?rp=/store.
        if ($path === 'index.php' || $path === '') {
            if (!empty($query['rp']) && is_string($query['rp'])) {
                $path = 'index.php/' . trim($query['rp'], '/');
                unset($query['rp']);
            } elseif ($path === 'index.php') {
                $path = isset($query['m']) ? $path : '';
            }
        }
        $path = rtrim($path, '/');

        return $this->allowed($path, $query)
            ? $this->root . $path . ($query ? '?' . http_build_query($query) : '')
            : '';
    }

    private function allowed(string $path, array $query): bool
    {
        $file = strtolower(strtok($path, '/') ?: '');
        if (in_array($file, self::SKIP_FILES, true) || preg_match(self::SKIP_PATHS, $path)) {
            return false;
        }
        if (preg_match('#^(cdn-cgi|admin|modules|assets|templates|includes|\.well-known)(/|$)#i', $path)
            || preg_match('/\.(?!php$|html?$)[a-z0-9]{2,5}$/i', $path) && strpos($path, 'index.php/') !== 0) {
            return false;
        }

        // A query string is usually a duplicate or an action. These are the real pages that need one.
        ksort($query);
        if ($query) {
            $isAddon = $path === 'index.php' && array_keys($query) === ['m'];
            $isDomainSearch = $path === 'cart.php' && ($query === ['a' => 'add', 'domain' => 'register']
                || $query === ['a' => 'add', 'domain' => 'transfer']);
            if (!$isAddon && !$isDomainSearch) {
                return false;
            }
        } elseif ($file === 'cart.php') {
            return false;
        }

        $address = $path . ($query ? '?' . http_build_query($query) : '');
        foreach ($this->exclude as $rule) {
            if (stripos($address, $rule) !== false) {
                return false;
            }
        }
        return true;
    }

    /** Articles are the same page whatever their title part says, so they are matched by number. */
    private function key(string $url): string
    {
        return preg_match('#/(knowledgebase|announcements)/(\d+)/[^/]*\.html$#i', $url, $m)
            ? strtolower($m[1]) . ' article ' . $m[2]
            : $url;
    }

    private function add(string $link, string $base): void
    {
        $url = $this->clean($link, preg_match('#^https?://#', $base) ? $base : $this->root);
        $key = $this->key($url);
        if ($url !== '' && !isset($this->seen[$key])) {
            $this->seen[$key] = true;
            $this->foundOn[$url] = $base;
            $this->queue[] = $url;
        }
    }

    private function work(): void
    {
        while ($this->queue) {
            if (time() >= $this->deadline || count($this->seen) - count($this->queue) >= self::MAX_PAGES) {
                $this->complete = false;
                $this->queue = [];
                return;
            }
            $batch = array_splice($this->queue, 0, self::PARALLEL);
            $replies = $this->fetch($batch);

            $retry = [];
            foreach ($replies as $url => $reply) {
                if ($reply['code'] === 0 || $reply['code'] === 429 || $reply['code'] >= 500) {
                    $retry[] = $url;
                }
            }
            if ($retry) {
                sleep(1);
                $replies = array_merge($replies, $this->fetch($retry));
            }
            foreach ($replies as $url => $reply) {
                $this->read((string) $url, $reply);
            }
        }
    }

    private function fetch(array $urls): array
    {
        $multi = curl_multi_init();
        $handles = [];
        foreach ($urls as $url) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_ENCODING => '',
                CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; WhmcsSitemap/2.2; +' . $this->root . ')',
            ]);
            curl_multi_add_handle($multi, $ch);
            $handles[$url] = $ch;
        }
        do {
            $status = curl_multi_exec($multi, $running);
            if ($running) {
                curl_multi_select($multi, 1.0);
            }
        } while ($running && $status === CURLM_OK);

        $replies = [];
        foreach ($handles as $url => $ch) {
            $replies[$url] = [
                'code' => (int) curl_getinfo($ch, CURLINFO_HTTP_CODE),
                'type' => (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE),
                'location' => (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL),
                'body' => (string) curl_multi_getcontent($ch),
            ];
            curl_multi_remove_handle($multi, $ch);
            curl_close($ch);
        }
        curl_multi_close($multi);
        return $replies;
    }

    private function read(string $url, array $reply): void
    {
        if ($reply['code'] >= 300 && $reply['code'] < 400) {
            // The page it leads to is listed instead.
            $target = $this->clean($reply['location'], $url);
            if ($target !== '' && $target !== $url && $this->key($target) === $this->key($url)) {
                unset($this->seen[$this->key($url)]);
            }
            $this->add($reply['location'], $url);
            return;
        }
        if ($reply['code'] !== 200) {
            $this->broken[] = ['url' => $url, 'code' => $reply['code'], 'from' => $this->foundOn[$url]];
            return;
        }
        if (stripos($reply['type'], 'text/html') === false || $reply['body'] === '') {
            return;
        }

        $dom = new DOMDocument();
        $old = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $reply['body']);
        libxml_clear_errors();
        libxml_use_internal_errors($old);
        $xpath = new DOMXPath($dom);

        // Pages that need a login show the login form at their own address.
        if ($xpath->query('//input[@type="password"]')->length) {
            return;
        }

        $base = $url;
        foreach ($xpath->query('//base[@href]') as $node) {
            $base = $node->getAttribute('href');
        }
        foreach ($xpath->query('//a[@href]') as $node) {
            $this->add($node->getAttribute('href'), $base);
        }

        foreach ($xpath->query('//meta[@name="robots" or @name="googlebot"]/@content') as $node) {
            if (preg_match('/noindex|none/i', $node->nodeValue)) {
                return;
            }
        }
        foreach ($xpath->query('//link[@rel="canonical"]/@href') as $node) {
            $canonical = $this->clean($node->nodeValue, $base);
            if ($canonical !== '' && $canonical !== $url) {
                $this->add($canonical, $url);
                return;
            }
        }
        $this->pages[$url] = true;
    }
}
