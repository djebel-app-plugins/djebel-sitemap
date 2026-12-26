# Djebel Sitemap

Serve `sitemap.xml` at the root of a Djebel site, so search engines find every published page and post, and show the same list to people on a page of the site. The plugin writes nothing.

## Install

Place `djebel-sitemap` under `.ht_djebel/app/plugins/` in a site that loads non-public plugins, and route requests for `/sitemap.xml` to Djebel. A `sitemap.xml` file in the web root is sent by the web server before Djebel runs.

There is nothing to set. The addresses come from the content plugins: Djebel Static Content gives its published pages, its collections and their posts, never a draft. The scheme and host are the site's own, from Djebel's `site_url` setting or the request.

A comment at the top of the file says what made it, with a link to [its page on djebel.com](https://djebel.com/en/plugins/djebel-sitemap). The `app.plugin.sitemap.xml` filter can take it out.

## robots.txt

With Djebel Robots on the site, `/robots.txt` gets the line that tells search engines where the sitemap is:

```
Sitemap: https://example.com/sitemap.xml
```

## A sitemap page for people

Put the shortcode on any page:

```
[djebel_sitemap pages_title="Pages" posts_title="Blog"]
```

It lists the pages, then the posts, by their titles. Leave a title out, and that list has no heading.

## Hooks

- `app.plugin.sitemap.urls` receives the records, each with `url`, `title` and `type` (`page` or `post`). Another plugin adds its addresses here, from the domain's root or in full. An address on another site is dropped, and each one is kept once.
- `app.plugin.sitemap.xml` receives the whole XML, with `$ctx['urls']`. A listener that returns no text leaves the plugin's own.
- `app.plugin.sitemap.html` receives the HTML of the shortcode, with `$ctx['urls']` and `$ctx['params']`.

```php
Dj_App_Hooks::addFilter('app.plugin.sitemap.urls', [$this, 'addProducts']);

public function addProducts($url_recs, $ctx = [])
{
    $url_recs[] = [ 'url' => '/shop/red-shoes', 'title' => 'Red shoes', 'type' => 'page', ];

    return $url_recs;
}
```

## Limits

- One file holds 50,000 addresses, the most the [protocol](https://www.sitemaps.org/protocol.html) allows. The rest are left out, and the log says so.
- It carries no last-changed dates.

## HTTP behavior

GET and HEAD get `application/xml`. Other methods get a 405 with `Allow: GET, HEAD`. An address such as `/docs/sitemap.xml` is left alone. On a site with Djebel Lang, `/sitemap.xml` stays at the root, which needs a Djebel Lang with the `app.plugins.lang.should_redirect` filter.

From the framework checkout, run the tests with `php tools/testing/run.php /path/to/djebel-sitemap`.
