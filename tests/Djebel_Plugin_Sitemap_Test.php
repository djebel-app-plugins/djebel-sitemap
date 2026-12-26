<?php
/**
 * Unit tests for Djebel_Plugin_Sitemap. The shared test bootstrap loads the framework and the plugin,
 * so this file loads nothing.
 *
 * The site here runs in a folder, https://example.com/my-site, and every test uses that one address:
 * the framework works the site's URL out once per run.
 */

use PHPUnit\Framework\TestCase;

class Djebel_Plugin_Sitemap_Test extends TestCase
{
    private $plugin_obj;

    protected function setUp(): void
    {
        $this->plugin_obj = Djebel_Plugin_Sitemap::getInstance();
        Dj_App_Hooks::addFilter('app.core.site.site_url', ['Djebel_Plugin_Sitemap_Test', 'filterSiteUrl']);
        Dj_App_Hooks::addFilter('app.core.request.web_path', ['Djebel_Plugin_Sitemap_Test', 'filterWebPath']);
        Dj_App_Hooks::addFilter('app.plugin.static_content.published_urls', ['Djebel_Plugin_Sitemap_Test', 'filterPublishedUrls']);
    }

    protected function tearDown(): void
    {
        $is_url_removed = Dj_App_Hooks::removeFilter('app.core.site.site_url', ['Djebel_Plugin_Sitemap_Test', 'filterSiteUrl']);
        $is_path_removed = Dj_App_Hooks::removeFilter('app.core.request.web_path', ['Djebel_Plugin_Sitemap_Test', 'filterWebPath']);
        $is_list_removed = Dj_App_Hooks::removeFilter('app.plugin.static_content.published_urls', ['Djebel_Plugin_Sitemap_Test', 'filterPublishedUrls']);

        $this->assertTrue($is_url_removed && $is_path_removed && $is_list_removed);
    }

    /**
     * @param string $site_url
     * @return string
     */
    public static function filterSiteUrl($site_url)
    {
        return 'https://example.com/my-site';
    }

    /**
     * @param string $web_path
     * @return string
     */
    public static function filterWebPath($web_path)
    {
        return '/my-site';
    }

    /**
     * A site at the domain's root, where the framework answers '/'.
     * @param string $web_path
     * @return string
     */
    public static function filterRootWebPath($web_path)
    {
        return '/';
    }

    /**
     * Stands in for the content plugin.
     * @param array $url_recs
     * @return array
     */
    public static function filterPublishedUrls($url_recs)
    {
        $url_recs[] = [ 'url' => '/my-site/', 'title' => 'Home', 'type' => 'page', ];
        $url_recs[] = [ 'url' => '/my-site/about', 'title' => 'About <us>', 'type' => 'page', ];
        $url_recs[] = [ 'url' => '/my-site/blog/first-dj-abc123def456', 'title' => 'First', 'type' => 'post', ];

        return $url_recs;
    }

    /**
     * Stands in for another plugin with addresses of its own, some of which must not get in.
     * @param array $url_recs
     * @return array
     */
    public static function filterMoreUrls($url_recs)
    {
        $url_recs[] = [ 'url' => 'https://example.com/my-site/shop?a=1&b=2', 'title' => 'Shop', ];
        $url_recs[] = [ 'url' => '/my-site/за-нас', 'title' => 'За нас', ];
        $url_recs[] = [ 'url' => '/my-site/about', 'title' => 'Again', ];
        $url_recs[] = [ 'url' => 'https://other.com/x', 'title' => 'Other site', ];
        $url_recs[] = [ 'url' => 'https://example.com.other.com/my-site/x', 'title' => 'Lookalike', ];
        $url_recs[] = [ 'url' => '//other.com/x', 'title' => 'Other host', ];
        $url_recs[] = [ 'url' => 'javascript:alert(1)', 'title' => 'Script', ];
        $url_recs[] = [ 'url' => [ '/list', ], 'title' => 'Not text', ];
        $url_recs[] = 'not a record';

        return $url_recs;
    }

    /**
     * Stands in for a listener that forgets to return.
     * @return null
     */
    public static function filterNothing()
    {
        return null;
    }

    /**
     * The addresses a sitemap holds, read as a search engine reads them.
     * @param string $xml
     * @return array
     */
    public function readAddresses($xml)
    {
        $xml_obj = simplexml_load_string($xml);
        $this->assertNotFalse($xml_obj, 'the sitemap is well-formed');
        $addresses = [];

        foreach ($xml_obj->url as $url_obj) {
            $address = (string) $url_obj->loc;
            $addresses[] = $address;
        }

        return $addresses;
    }

    /**
     * Pins that the sitemap is well-formed and holds each address in full, with the site's folder in
     * it once.
     */
    public function testGetXmlListsTheFullAddresses()
    {
        $xml = $this->plugin_obj->getXml();
        $addresses = $this->readAddresses($xml);

        $expected_addresses = [
            'https://example.com/my-site/',
            'https://example.com/my-site/about',
            'https://example.com/my-site/blog/first-dj-abc123def456',
        ];

        $this->assertSame($expected_addresses, $addresses);
    }

    /**
     * Pins the comment for whoever opens the file: what made it, with the link. It comes after the
     * XML declaration, which has to be the first thing.
     */
    public function testGetXmlSaysWhatMadeIt()
    {
        $xml = $this->plugin_obj->getXml();

        $this->assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>', $xml);
        $this->assertStringContainsString('<!-- Sitemap generated by Djebel Sitemap: https://djebel.com/en/plugins/djebel-sitemap -->', $xml);
    }

    /**
     * Pins that only the whole folder name is taken for the site's folder, and that a site at the
     * domain's root has nothing to take off.
     */
    public function testGetFullUrlTakesOffOnlyTheSiteFolder()
    {
        $similar_url = $this->plugin_obj->getFullUrl('/my-site-news');
        $this->assertSame('https://example.com/my-site/my-site-news', $similar_url);

        Dj_App_Hooks::addFilter('app.core.request.web_path', ['Djebel_Plugin_Sitemap_Test', 'filterRootWebPath'], 100);
        $root_url = $this->plugin_obj->getFullUrl('/about');
        $is_path_removed = Dj_App_Hooks::removeFilter('app.core.request.web_path', ['Djebel_Plugin_Sitemap_Test', 'filterRootWebPath'], 100);

        $this->assertTrue($is_path_removed);
        $this->assertSame('https://example.com/my-site/about', $root_url);
    }

    /**
     * Pins what another plugin may add: addresses on this site, once each. Cyrillic goes encoded.
     */
    public function testGetUrlsKeepsOnlyThisSite()
    {
        Dj_App_Hooks::addFilter('app.plugin.sitemap.urls', ['Djebel_Plugin_Sitemap_Test', 'filterMoreUrls']);
        $xml = $this->plugin_obj->getXml();
        $is_filter_removed = Dj_App_Hooks::removeFilter('app.plugin.sitemap.urls', ['Djebel_Plugin_Sitemap_Test', 'filterMoreUrls']);

        $this->assertTrue($is_filter_removed);
        $addresses = $this->readAddresses($xml);

        $expected_addresses = [
            'https://example.com/my-site/',
            'https://example.com/my-site/about',
            'https://example.com/my-site/blog/first-dj-abc123def456',
            'https://example.com/my-site/shop?a=1&b=2',
            'https://example.com/my-site/%D0%B7%D0%B0-%D0%BD%D0%B0%D1%81',
        ];

        $this->assertSame($expected_addresses, $addresses);
        $this->assertStringContainsString('<loc>https://example.com/my-site/shop?a=1&amp;b=2</loc>', $xml);
    }

    /**
     * Pins that a broken listener never breaks the answer: no list gives an empty sitemap, and no
     * text leaves the plugin's own.
     */
    public function testGetXmlSurvivesABrokenListener()
    {
        Dj_App_Hooks::addFilter('app.plugin.sitemap.urls', ['Djebel_Plugin_Sitemap_Test', 'filterNothing']);
        $empty_xml = $this->plugin_obj->getXml();
        $is_urls_removed = Dj_App_Hooks::removeFilter('app.plugin.sitemap.urls', ['Djebel_Plugin_Sitemap_Test', 'filterNothing']);

        Dj_App_Hooks::addFilter('app.plugin.sitemap.xml', ['Djebel_Plugin_Sitemap_Test', 'filterNothing']);
        $own_xml = $this->plugin_obj->getXml();
        $is_xml_removed = Dj_App_Hooks::removeFilter('app.plugin.sitemap.xml', ['Djebel_Plugin_Sitemap_Test', 'filterNothing']);

        $this->assertTrue($is_urls_removed && $is_xml_removed);
        $empty_addresses = $this->readAddresses($empty_xml);
        $own_addresses = $this->readAddresses($own_xml);
        $this->assertEmpty($empty_addresses);
        $this->assertCount(3, $own_addresses);
    }

    /**
     * Pins the line search engines read, after the rules that are already there.
     */
    public function testAddRobotsLineNamesTheSitemap()
    {
        $rules = [ 'User-agent: *', 'Allow: /', ];
        $lines = Dj_App_Hooks::applyFilter('app.plugin.robots.lines', $rules);
        $expected_lines = [ 'User-agent: *', 'Allow: /', '', 'Sitemap: https://example.com/my-site/sitemap.xml', ];

        $this->assertSame($expected_lines, $lines);
    }

    /**
     * Pins the list for people: pages and posts apart, each heading only when it is given, and a
     * title that can't add tags to the page.
     */
    public function testRenderSitemapListsPagesBeforePosts()
    {
        $params = [ 'posts_title' => 'Blog', ];
        $html = $this->plugin_obj->renderSitemap($params);
        $page_pos = strpos($html, 'https://example.com/my-site/about');
        $heading_pos = strpos($html, '>Blog</h2>');
        $post_pos = strpos($html, 'https://example.com/my-site/blog/first-dj-abc123def456');
        $heading_count = substr_count($html, '<h2');

        $this->assertNotFalse($page_pos);
        $this->assertGreaterThan($page_pos, $heading_pos);
        $this->assertGreaterThan($heading_pos, $post_pos);
        $this->assertSame(1, $heading_count);
        $this->assertStringNotContainsString('<us>', $html);
    }

    /**
     * Pins the last word over the HTML.
     */
    public function testRenderSitemapGoesThroughItsFilter()
    {
        Dj_App_Hooks::addFilter('app.plugin.sitemap.html', ['Djebel_Plugin_Sitemap_Test', 'filterSiteUrl']);
        $html = $this->plugin_obj->renderSitemap();
        $is_filter_removed = Dj_App_Hooks::removeFilter('app.plugin.sitemap.html', ['Djebel_Plugin_Sitemap_Test', 'filterSiteUrl']);

        $this->assertTrue($is_filter_removed);
        $this->assertSame('https://example.com/my-site', $html);
    }
}
