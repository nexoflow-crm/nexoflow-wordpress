<?php

// Archives kept out of search, by NexoFlow itself or through the SEO plugin that prints the tags. This file runs last:
// it defines the constants SEO plugins define, which cannot be taken back.

nexoflow_section('Search: archives kept out of search');

$GLOBALS['nexoflow_query'] = array();

foreach (array('is_author', 'is_year', 'is_month', 'is_day', 'is_tag', 'is_category', 'is_tax', 'is_singular', 'is_home', 'is_front_page') as $conditional) {
    if (!function_exists($conditional)) {
        eval('function ' . $conditional . '() { return !empty($GLOBALS["nexoflow_query"]["' . substr($conditional, 3) . '"]); }');
    }
}

if (!function_exists('get_queried_object_id')) {
    function get_queried_object_id()
    {
        return isset($GLOBALS['nexoflow_query']['id']) ? (int) $GLOBALS['nexoflow_query']['id'] : 0;
    }
}

$shown = function ($query) {
    $GLOBALS['nexoflow_query'] = $query;
};
$settings = function ($changes) {
    NexoFlow_SEO::forget_settings();
    delete_option(NexoFlow_SEO::SETTINGS);
    NexoFlow_SEO::forget_settings();
    NexoFlow_SEO::save_settings($changes);
};
$seo = new NexoFlow_SEO();
update_option('nexoflow_site_key', NEXOFLOW_TEST_KEY);

$settings(array());
nexoflow_assert(!NexoFlow_SEO::archive_hidden('author') && !NexoFlow_SEO::archive_hidden('term', 'category', 1), 'Nothing is kept out of search until asked');

$settings(array('noindex_author' => true, 'noindex_date' => true, 'noindex_term_ids' => array(7)));
nexoflow_assert(NexoFlow_SEO::archive_hidden('author') && NexoFlow_SEO::archive_hidden('date'), 'Author and date pages can be kept out');
nexoflow_assert(NexoFlow_SEO::archive_hidden('term', 'category', 7) && !NexoFlow_SEO::archive_hidden('term', 'category', 8), 'One category is kept out and the others are not');
nexoflow_assert(!NexoFlow_SEO::archive_hidden('post', '', 7) && !NexoFlow_SEO::archive_hidden('term', 'category', 0), 'A post or no term is never an archive kept out');

$settings(array('noindex_tag' => true));
nexoflow_assert(NexoFlow_SEO::archive_hidden('term', 'post_tag', 3) && !NexoFlow_SEO::archive_hidden('term', 'category', 3) && !NexoFlow_SEO::archive_hidden('author'), 'Every tag page, and nothing else');

$settings(array('noindex_author' => true, 'noindex_category' => true, 'noindex_term_ids' => array(7)));
$shown(array('author' => true, 'id' => 2));
nexoflow_assert(NexoFlow_SEO::shown_archive_hidden(), 'The author page being shown is kept out');
$shown(array('category' => true, 'id' => 4));
nexoflow_assert(NexoFlow_SEO::shown_archive_hidden(), 'A category page is when every category is');
$shown(array('tag' => true, 'id' => 7));
nexoflow_assert(NexoFlow_SEO::shown_archive_hidden(), 'A tag chosen by its id is');
$shown(array('tag' => true, 'id' => 9));
nexoflow_assert(!NexoFlow_SEO::shown_archive_hidden(), 'Another tag is not');
$shown(array('singular' => true, 'id' => 7));
nexoflow_assert(!NexoFlow_SEO::shown_archive_hidden(), 'A post with the same id as a hidden term is not');

nexoflow_section('Search: archives through All in One SEO');

$shown(array('author' => true, 'id' => 2));
$robots = $seo->aioseo_robots(array('noindex' => '', 'nofollow' => '', 'max-image-preview' => 'max-image-preview:large'));
nexoflow_assert($robots['noindex'] === 'noindex' && $robots['max-image-preview'] === 'max-image-preview:large', 'Its robots tag says noindex on an author page kept out');
$shown(array('category' => true, 'id' => 4));
nexoflow_assert($seo->aioseo_robots(array('noindex' => ''))['noindex'] === 'noindex', 'And on a category page');
$shown(array('front_page' => true, 'home' => true));
nexoflow_assert($seo->aioseo_robots(array('noindex' => ''))['noindex'] === '', 'The homepage is left as it was');
nexoflow_assert($seo->aioseo_robots('noindex') === 'noindex', 'Something that is not its list of values is left alone');

delete_option('nexoflow_site_key');
$shown(array('author' => true, 'id' => 2));
nexoflow_assert($seo->aioseo_robots(array('noindex' => ''))['noindex'] === '', 'A site that is not connected is not changed');
nexoflow_assert(count($seo->aioseo_sitemap_authors(array(array('loc' => 'a')))) === 1, 'Nor is its sitemap');
update_option('nexoflow_site_key', NEXOFLOW_TEST_KEY);

$indexes = array(
    array('loc' => 'https://e.example/post-sitemap.xml'),
    array('loc' => 'https://e.example/page-sitemap.xml'),
    array('loc' => 'https://e.example/category-sitemap.xml'),
    array('loc' => 'https://e.example/category-sitemap2.xml'),
    array('loc' => 'https://e.example/post_tag-sitemap.xml'),
    array('loc' => 'https://e.example/author-sitemap.xml'),
    array('loc' => 'https://e.example/date-sitemap.xml'),
);
$kept = array_column($seo->aioseo_sitemap_indexes($indexes), 'loc');
nexoflow_assert($kept === array('https://e.example/post-sitemap.xml', 'https://e.example/page-sitemap.xml', 'https://e.example/post_tag-sitemap.xml', 'https://e.example/date-sitemap.xml'), 'Its sitemap index leaves out the authors and every page of the categories, and keeps the rest');
nexoflow_assert($seo->aioseo_sitemap_authors(array(array('loc' => 'a'))) === array() && count($seo->aioseo_sitemap_dates(array(array('loc' => 'd')))) === 1, 'The author sitemap is empty; the date sitemap is not');

$settings(array('noindex_term_ids' => array(7)));
$entries = array(
    $seo->aioseo_sitemap_term(array('loc' => 'https://e.example/tag/a/'), 7, 'post_tag', 'term'),
    $seo->aioseo_sitemap_term(array('loc' => 'https://e.example/tag/b/'), 8, 'post_tag', 'term'),
);
nexoflow_assert(array_column($seo->aioseo_sitemap_terms($entries), 'loc') === array('https://e.example/tag/b/'), 'A term kept out leaves its sitemap and the others stay');
nexoflow_assert(!isset($seo->aioseo_sitemap_terms($entries)[0][NexoFlow_SEO::HIDDEN_ENTRY]), 'No mark is left on what stays');
nexoflow_assert($seo->aioseo_sitemap_indexes($indexes) === $indexes, 'With only single terms kept out, every sitemap stays listed');

nexoflow_section('Search: archives through Yoast SEO');

$settings(array('noindex_author' => true, 'noindex_tag' => true, 'noindex_term_ids' => array(7)));
$yoast = array('index' => 'index', 'follow' => 'follow', 'max-snippet' => 'max-snippet:-1', 'max-image-preview' => 'max-image-preview:large', 'max-video-preview' => 'max-video-preview:-1');
$presentation = function ($type, $sub = null, $id = 0) {
    return (object) array('model' => (object) array('object_type' => $type, 'object_sub_type' => $sub, 'object_id' => $id));
};
$shown(array());
nexoflow_assert($seo->yoast_robots($yoast, $presentation('user', null, 2)) === array('index' => 'noindex', 'follow' => 'follow'), 'An author page it describes says noindex, without the values only an indexed page has');
nexoflow_assert($seo->yoast_robots($yoast, $presentation('term', 'post_tag', 3))['index'] === 'noindex', 'So does a tag page');
nexoflow_assert($seo->yoast_robots($yoast, $presentation('term', 'category', 7))['index'] === 'noindex', 'And a category chosen by its id');
nexoflow_assert($seo->yoast_robots($yoast, $presentation('term', 'category', 8)) === $yoast, 'Another category is left as it was');
nexoflow_assert($seo->yoast_robots($yoast, $presentation('post', 'post', 7)) === $yoast, 'A post is left as it was, whatever its id');
nexoflow_assert($seo->yoast_robots($yoast, $presentation('date-archive')) === $yoast, 'Date pages are not kept out until asked');
$shown(array('author' => true, 'id' => 2));
nexoflow_assert($seo->yoast_robots($yoast, null)['index'] === 'noindex', 'Without a page from Yoast SEO, the page being shown decides');
$shown(array('front_page' => true));
nexoflow_assert($seo->yoast_robots($yoast, $presentation('user', null, 2))['index'] === 'noindex', 'The page Yoast SEO describes decides over the one being shown (its head for a headless site)');

nexoflow_assert($seo->sitemap_exclude_taxonomy(false, 'post_tag') === true && $seo->sitemap_exclude_taxonomy(false, 'category') === false, 'Its sitemap of every tag is left out, the categories stay');
nexoflow_assert($seo->sitemap_exclude_taxonomy(true, 'category') === true, 'A taxonomy it already leaves out stays out');
nexoflow_assert($seo->yoast_sitemap_term_ids(array(3, '5')) === array(3, 5, 7), 'A term chosen by its id joins the terms it leaves out');
nexoflow_assert($seo->yoast_sitemap_authors(array((object) array('ID' => 1))) === array(), 'Its author sitemap is empty');
$settings(array());
nexoflow_assert($seo->yoast_sitemap_term_ids(array(3)) === array(3) && count($seo->yoast_sitemap_authors(array((object) array('ID' => 1)))) === 1, 'With nothing kept out its sitemap is as it was');

nexoflow_section('Search: archives through Rank Math');

$settings(array('noindex_author' => true, 'noindex_category' => true, 'noindex_term_ids' => array(7)));
$rank = array('index' => 'index', 'follow' => 'follow');
$shown(array('author' => true, 'id' => 2));
nexoflow_assert($seo->rank_math_robots($rank) === array('index' => 'noindex', 'follow' => 'follow'), 'Its robots tag says noindex on an author page kept out');
$shown(array('tag' => true, 'id' => 7));
nexoflow_assert($seo->rank_math_robots($rank)['index'] === 'noindex', 'And on a tag chosen by its id');
$shown(array('tag' => true, 'id' => 9));
nexoflow_assert($seo->rank_math_robots($rank) === $rank, 'Another tag is left as it was');
$term = function ($taxonomy, $id) {
    return (object) array('taxonomy' => $taxonomy, 'term_id' => $id);
};
nexoflow_assert($seo->rank_math_sitemap_entry(array('loc' => 'a'), 'term', $term('category', 4)) === array(), 'A category leaves its sitemap');
nexoflow_assert($seo->rank_math_sitemap_entry(array('loc' => 'b'), 'term', $term('post_tag', 9)) === array('loc' => 'b'), 'Another tag stays');
nexoflow_assert($seo->rank_math_sitemap_entry(array('loc' => 'c'), 'user', (object) array('ID' => 1)) === array(), 'An author leaves it');
nexoflow_assert($seo->rank_math_sitemap_entry(array('loc' => 'd'), 'post', (object) array('ID' => 7, 'taxonomy' => 'category', 'term_id' => 7)) === array('loc' => 'd'), 'A post never does');
nexoflow_assert($seo->rank_math_sitemap_index_entry(array('loc' => 'author-sitemap.xml'), 'author') === false, 'Its index no longer lists the author sitemap');
nexoflow_assert($seo->rank_math_sitemap_index_entry(array('loc' => 'post-sitemap.xml'), 'post') === array('loc' => 'post-sitemap.xml'), 'It lists the rest');

nexoflow_section('Search: their sitemaps follow a change at once');

// Defined here, not hoisted to the top of the file, so the changes above found no copy to clear.
eval('class WPSEO_Sitemaps_Cache { public static $cleared = 0; public static function clear($types = array()) { self::$cleared++; } }');
eval('namespace RankMath\\Sitemap; class Cache { public static $cleared = 0; public static function invalidate_storage($type = null) { self::$cleared++; } }');

NexoFlow_SEO::save_settings(array('home_title' => 'Doors'));
nexoflow_assert(WPSEO_Sitemaps_Cache::$cleared === 0 && \RankMath\Sitemap\Cache::$cleared === 0, 'A change that keeps nothing out leaves their sitemaps as they are');
NexoFlow_SEO::save_settings(array('noindex_tag' => true));
nexoflow_assert(WPSEO_Sitemaps_Cache::$cleared === 1 && \RankMath\Sitemap\Cache::$cleared === 1, 'Keeping the tags out clears the copy each one keeps');
NexoFlow_SEO::save_settings(array('noindex_tag' => true));
nexoflow_assert(WPSEO_Sitemaps_Cache::$cleared === 1, 'Saving the same again clears nothing');

nexoflow_section('Search: which SEO plugin it works through');

$settings(array('noindex_author' => true));
$shown(array('author' => true, 'id' => 2));
nexoflow_assert(NexoFlow_SEO::printing() && NexoFlow_SEO::hides_archives(), 'With no SEO plugin, NexoFlow prints the tags and keeps archives out itself');
nexoflow_assert(!empty($seo->robots(array())['noindex']), 'Its own robots tag says noindex');
delete_option('nexoflow_site_key');
nexoflow_assert(!NexoFlow_SEO::hides_archives(), 'A site that is not connected keeps nothing out');
update_option('nexoflow_site_key', NEXOFLOW_TEST_KEY);

define('SEOPRESS_VERSION', '9.0');
nexoflow_assert(!NexoFlow_SEO::printing() && !NexoFlow_SEO::hides_archives(), 'Not through an SEO plugin it does not work through');
nexoflow_assert(empty($seo->robots(array())['noindex']), 'Nor does NexoFlow print a robots tag there');
nexoflow_assert(!in_array('seopress', NexoFlow_SEO::ARCHIVE_HIDING_THROUGH, true), 'It is not one of the plugins reported');

define('AIOSEO_VERSION', '4.9');
nexoflow_assert(NexoFlow_SEO::other_plugins()[0] === 'aioseo' && NexoFlow_SEO::hides_archives(), 'Through All in One SEO when it prints the tags');
define('RANK_MATH_VERSION', '1.0');
nexoflow_assert(NexoFlow_SEO::other_plugins()[0] === 'rank_math' && NexoFlow_SEO::hides_archives(), 'Through Rank Math');
define('WPSEO_VERSION', '29.0');
nexoflow_assert(NexoFlow_SEO::other_plugins()[0] === 'yoast' && NexoFlow_SEO::hides_archives(), 'Through Yoast SEO');
nexoflow_assert(NexoFlow_SEO::ARCHIVE_HIDING_THROUGH === array('aioseo', 'yoast', 'rank_math'), 'The three are the ones reported');

$wp_sitemaps = array('category' => 'c', 'post_tag' => 't');
$settings(array('noindex_author' => true, 'noindex_category' => true));
nexoflow_assert($seo->sitemap_provider('p', 'users') === false && $seo->sitemap_taxonomies($wp_sitemaps) === array('post_tag' => 't'), 'WordPress\'s own sitemap, when it is on beside one of them, leaves the same pages out');

$shown(array());
$settings(array());
delete_option('nexoflow_site_key');
