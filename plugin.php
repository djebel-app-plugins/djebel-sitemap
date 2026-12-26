<?php
/*
dj_plugin_name: Djebel Sitemap
dj_description: Serve sitemap.xml at the root of the site for search engines, and the same list on a page for people
dj_version: 1.0.0
dj_license: GPL-2.0-or-later
*/

$obj = Djebel_Plugin_Sitemap::getInstance();
Dj_App_Hooks::addAction('app.core.plugins.loaded', [$obj, 'registerRoute']);
Dj_App_Hooks::addAction('app.core.init', [$obj, 'init']);
Dj_App_Hooks::addFilter('app.plugin.robots.lines', [$obj, 'addRobotsLine']);

class Djebel_Plugin_Sitemap
{
    // The most one file may hold: https://www.sitemaps.org/protocol.html
    const MAX_URLS = 50000;

    public function init()
    {
        $shortcode_obj = Dj_App_Shortcode::getInstance();
        $shortcode_obj->addShortcode('djebel_sitemap', [$this, 'renderSitemap']);
    }

    /**
     * Claims the request only for sitemap.xml at the site root, so /docs/sitemap.xml stays an
     * ordinary page.
     * @param array $ctx
     * @return void
     */
    public function registerRoute($ctx = [])
    {
        $req_obj = Dj_App_Request::getInstance();
        $rel_url = $req_obj->getRelWebPath();
        $rel_url = Dj_App_String_Util::trim($rel_url, '/');

        if ($rel_url != 'sitemap.xml') {
            return;
        }

        Dj_App_Hooks::addFilter('app.plugins.lang.should_redirect', [$this, 'skipLanguageRedirect']);

        // After the default priority, so a plugin that adds its addresses from its own init is included
        Dj_App_Hooks::addAction('app.core.init', [$this, 'serve'], 30);
    }

    /**
     * Keep the sitemap at the site root whatever the default language.
     * @return bool
     */
    public function skipLanguageRedirect()
    {
        return false;
    }

    /**
     * Send the sitemap through the normal response and cache hooks.
     * @param array $ctx
     * @return void
     */
    public function serve($ctx = [])
    {
        $req_obj = Dj_App_Request::getInstance();

        if ($req_obj->isGet() || $req_obj->isHead()) {
            $req_obj->setHeader('Content-Type', 'application/xml; charset=UTF-8');
            $content = $this->getXml();
        } else {
            $req_obj->setResponseCode(405);
            $req_obj->setHeader('Allow', 'GET, HEAD');
            $req_obj->setHeader('Content-Type', 'text/plain; charset=UTF-8');
            $content = "Method not allowed.\n";
        }

        $req_obj->setContent($content);
        $req_obj->outputContent();
        Dj_App::exit();
    }

    /**
     * The whole sitemap.xml. A listener that returns no text leaves the plugin's own.
     * @return string
     */
    public function getXml()
    {
        $url_recs = $this->getUrls();
        $lines = [];
        $lines[] = '<?xml version="1.0" encoding="UTF-8"?>';
        $lines[] = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';

        foreach ($url_recs as $url_rec) {
            $url_esc = htmlspecialchars($url_rec['url'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $lines[] = '  <url><loc>' . $url_esc . '</loc></url>';
        }

        $lines[] = '</urlset>';
        $own_xml = implode("\n", $lines) . "\n";
        $ctx = [ 'urls' => $url_recs, ];
        $xml = Dj_App_Hooks::applyFilter('app.plugin.sitemap.xml', $own_xml, $ctx);

        if (empty($xml) || !is_string($xml)) {
            return $own_xml;
        }

        return $xml;
    }

    /**
     * Every address of the sitemap, in full. Content plugins give them, each as a record with url,
     * title and type. An address on another site is dropped, and each one is kept once.
     * @return array
     */
    public function getUrls()
    {
        $url_recs = Dj_App_Hooks::applyFilter('app.plugin.static_content.published_urls', []);
        $url_recs = Dj_App_Hooks::applyFilter('app.plugin.sitemap.urls', $url_recs);

        if (empty($url_recs) || !is_array($url_recs)) {
            return [];
        }

        $clean_recs = [];

        foreach ($url_recs as $url_rec) {
            $url = empty($url_rec['url']) ? '' : $url_rec['url'];
            $url = $this->getFullUrl($url);

            if (empty($url) || isset($clean_recs[$url])) {
                continue;
            }

            $clean_recs[$url] = [
                'url' => $url,
                'title' => empty($url_rec['title']) ? $url : $url_rec['title'],
                'type' => empty($url_rec['type']) ? 'page' : $url_rec['type'],
            ];
        }

        $url_count = count($clean_recs);

        if ($url_count > self::MAX_URLS) {
            Dj_App_Log::warn("The sitemap holds " . self::MAX_URLS . " addresses of $url_count, the most one file may have", __METHOD__);
            $clean_recs = array_slice($clean_recs, 0, self::MAX_URLS);
        }

        $clean_recs = array_values($clean_recs);

        return $clean_recs;
    }

    /**
     * An address with the site's scheme and host, in the characters a sitemap may hold.
     * @param string $url from the domain's root, or already in full
     * @return string empty for an address that is not on this site
     */
    public function getFullUrl($url)
    {
        if (empty($url) || !is_string($url)) {
            return '';
        }

        $req_obj = Dj_App_Request::getInstance();
        $site_url = $req_obj->getSiteUrl();
        $site_url = Dj_App_Util::removeSlash($site_url);

        if (empty($site_url)) {
            return '';
        }

        // "/about" is on this site; "//example.com/about" names another host
        $is_site_path = (strpos($url, '/') === 0) && (strpos($url, '//') !== 0);

        if ($is_site_path) {
            $web_path = $req_obj->getWebPath();
            $web_path = Dj_App_Util::removeSlash($web_path);

            // On a site in a folder both the address and the site's URL start with that folder
            if (!empty($web_path) && (strpos($url, $web_path . '/') === 0)) {
                $web_path_len = strlen($web_path);
                $url = substr($url, $web_path_len);
            }

            $url = $site_url . $url;
        } elseif (strpos($url, $site_url . '/') !== 0) {
            return '';
        }

        // Anything outside plain visible ASCII, such as Cyrillic or a space, goes as %D0%BF
        $url = preg_replace_callback('#[^\x21-\x7e]+#', [$this, 'encodeMatch'], $url);

        return $url;
    }

    /**
     * @param array $matches
     * @return string
     */
    public function encodeMatch($matches)
    {
        $encoded = rawurlencode($matches[0]);

        return $encoded;
    }

    /**
     * Announces the sitemap in robots.txt, where every search engine looks for it.
     * @param array $lines
     * @param array $ctx
     * @return array
     */
    public function addRobotsLine($lines, $ctx = [])
    {
        $req_obj = Dj_App_Request::getInstance();
        $sitemap_url = $req_obj->url('/sitemap.xml');
        $sitemap_url = $this->getFullUrl($sitemap_url);

        if (empty($sitemap_url) || !is_array($lines)) {
            return $lines;
        }

        $lines[] = '';
        $lines[] = 'Sitemap: ' . $sitemap_url;

        return $lines;
    }

    /**
     * The same list for people, for the [djebel_sitemap] shortcode: the pages, then the posts.
     * @param array $params pages_title, posts_title: a heading over each list, none when left out
     * @return string
     */
    public function renderSitemap($params = [])
    {
        $url_recs = $this->getUrls();
        $items = [ 'page' => '', 'post' => '', ];

        foreach ($url_recs as $url_rec) {
            $type = $url_rec['type'] == 'post' ? 'post' : 'page';
            $url_esc = Dj_App_HTML::escUrl($url_rec['url']);
            $title_esc = Dj_App_HTML::encodeEntities($url_rec['title']);
            $items[$type] .= '<li><a href="' . $url_esc . '">' . $title_esc . '</a></li>' . "\n";
        }

        $titles = [
            'page' => empty($params['pages_title']) ? '' : $params['pages_title'],
            'post' => empty($params['posts_title']) ? '' : $params['posts_title'],
        ];

        $html = '';

        foreach ($items as $type => $items_html) {
            if (empty($items_html)) {
                continue;
            }

            if (!empty($titles[$type])) {
                $title_esc = Dj_App_HTML::encodeEntities($titles[$type]);
                $html .= '<h2 class="djebel-plugin-sitemap-title">' . $title_esc . '</h2>' . "\n";
            }

            $html .= '<ul class="djebel-plugin-sitemap-list">' . "\n" . $items_html . '</ul>' . "\n";
        }

        $ctx = [ 'urls' => $url_recs, 'params' => $params, ];
        $html = Dj_App_Hooks::applyFilter('app.plugin.sitemap.html', $html, $ctx);

        return $html;
    }

    /**
     * @return static
     */
    public static function getInstance()
    {
        static $instance = null;

        if (is_null($instance)) {
            $instance = new static();
        }

        return $instance;
    }
}
