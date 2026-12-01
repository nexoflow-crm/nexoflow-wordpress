<?php

/**
 * The key inside a plugin downloaded from NexoFlow (includes/class-bundled-key.php): taken once on the first admin
 * page after activating, the site connects at once, and the file goes once NexoFlow has answered the key.
 */

if (!defined('NEXOFLOW_DIR')) {
    define('NEXOFLOW_DIR', sys_get_temp_dir() . '/nexoflow-bundled-key-' . getmypid() . '/');
}
if (!is_dir(NEXOFLOW_DIR)) {
    mkdir(NEXOFLOW_DIR, 0777, true);
}

require_once dirname(__DIR__) . '/nexoflow/includes/class-bundled-key.php';

function nexoflow_bundled_key_file($key)
{
    file_put_contents(NexoFlow_Bundled_Key::path(), "<?php\nif (!defined('ABSPATH')) {\n    exit;\n}\n\nreturn '" . $key . "';\n");
}

function nexoflow_bundled_notice_html()
{
    ob_start();
    NexoFlow_Bundled_Key::notice();

    return (string) ob_get_clean();
}

$nexoflow_bundled_saved_options = $GLOBALS['nexoflow_options'];
$nexoflow_bundled_saved_user = $GLOBALS['nexoflow_current_user'];
$GLOBALS['nexoflow_options'] = array();
$GLOBALS['nexoflow_transients'] = array();
$GLOBALS['nexoflow_users'][77] = (object) array('ID' => 77, 'caps' => array('manage_options'), 'roles' => array('administrator'), 'display_name' => 'Owner');
$GLOBALS['nexoflow_users'][78] = (object) array('ID' => 78, 'caps' => array('edit_posts'), 'roles' => array('author'), 'display_name' => 'Writer');
$nexoflow_bundled_saved_by = array();
add_action('nexoflow_site_key_saved', function ($user_id) use (&$nexoflow_bundled_saved_by) {
    $nexoflow_bundled_saved_by[] = $user_id;
});

$nexoflow_bundled_key = 'nfwp_' . str_repeat('c4', 24);
$nexoflow_bundled_other = 'nfwp_' . str_repeat('d5', 24);

// Nothing in the download: nothing happens.
@unlink(NexoFlow_Bundled_Key::path());
wp_set_current_user(77);
nexoflow_assert(NexoFlow_Bundled_Key::adopt() === false, 'Without a key file nothing is taken');
nexoflow_assert(!isset($GLOBALS['nexoflow_options']['nexoflow_site_key']), 'and no key is saved');

// A file that is not a key is never taken.
nexoflow_bundled_key_file("nfwp_'; evil(); '");
nexoflow_assert(NexoFlow_Bundled_Key::read() === '', 'A file that does not hold a key reads as no key');
nexoflow_assert(NexoFlow_Bundled_Key::adopt() === false, 'and nothing is taken from it');

// Only an administrator takes the key.
nexoflow_bundled_key_file($nexoflow_bundled_key);
wp_set_current_user(78);
nexoflow_assert(NexoFlow_Bundled_Key::adopt() === false, 'An author opening the admin takes nothing');
nexoflow_assert(!isset($GLOBALS['nexoflow_options']['nexoflow_site_key']), 'and no key is saved for them');

// An administrator after activating: the key is saved and the site connects at once.
wp_set_current_user(77);
$GLOBALS['nexoflow_api_requests'] = array();
$GLOBALS['nexoflow_api_answers'] = array(
    array('code' => 200, 'body' => '{"ok":true,"project":{"name":"Summit <b>Plumbing</b>","websiteUrl":"https://summit.example"}}'),
);
nexoflow_assert(NexoFlow_Bundled_Key::adopt() === true, 'An administrator takes the key from the download');
nexoflow_assert(($GLOBALS['nexoflow_options']['nexoflow_site_key'] ?? '') === $nexoflow_bundled_key, 'It is saved as the site connect key');
nexoflow_assert(count($GLOBALS['nexoflow_api_requests']) === 1 && strpos($GLOBALS['nexoflow_api_requests'][0]['url'], '/api/v1/wordpress-plugin/health') !== false, 'The site checks in with NexoFlow at once');
nexoflow_assert(($GLOBALS['nexoflow_api_requests'][0]['args']['headers']['Authorization'] ?? '') === 'Bearer ' . $nexoflow_bundled_key, 'with that key');
nexoflow_assert((int) ($GLOBALS['nexoflow_options']['nexoflow_connected'] ?? 0) === 1, 'The site reads as connected');
nexoflow_assert(($GLOBALS['nexoflow_options']['nexoflow_project']['name'] ?? '') !== '', 'and keeps the business it is connected to');
nexoflow_assert($nexoflow_bundled_saved_by === array(77), 'The administrator who activated it is who the team works as');
nexoflow_assert(!file_exists(NexoFlow_Bundled_Key::path()), 'The key file is deleted once NexoFlow answered the key');
$nexoflow_bundled_html = nexoflow_bundled_notice_html();
nexoflow_assert(strpos($nexoflow_bundled_html, 'notice-success') !== false && strpos($nexoflow_bundled_html, 'NexoFlow is connected for') !== false, 'The next admin page says it connected');
nexoflow_assert(strpos($nexoflow_bundled_html, '<b>') === false, 'The business name is printed as text');
nexoflow_assert(nexoflow_bundled_notice_html() === '', 'and says it once');

// The same key again (the zip uploaded a second time) is not taken twice: a key disconnected by hand stays gone.
unset($GLOBALS['nexoflow_options']['nexoflow_site_key']);
nexoflow_bundled_key_file($nexoflow_bundled_key);
$GLOBALS['nexoflow_api_requests'] = array();
nexoflow_assert(NexoFlow_Bundled_Key::adopt() === false, 'A key the site already took is not taken again');
nexoflow_assert(!isset($GLOBALS['nexoflow_options']['nexoflow_site_key']) && $GLOBALS['nexoflow_api_requests'] === array(), 'and nothing is saved or sent');

// A new key that NexoFlow refuses: saved, the reason kept, and the file stays until NexoFlow answers the key.
nexoflow_bundled_key_file($nexoflow_bundled_other);
$GLOBALS['nexoflow_api_answers'] = array(array('code' => 401, 'body' => '{"ok":false,"error":"Invalid site connect key."}'));
nexoflow_assert(NexoFlow_Bundled_Key::adopt() === true, 'A new key in a new download is taken');
nexoflow_assert(($GLOBALS['nexoflow_options']['nexoflow_site_key'] ?? '') === $nexoflow_bundled_other, 'It replaces the key the site had');
nexoflow_assert((int) ($GLOBALS['nexoflow_options']['nexoflow_connected'] ?? 1) === 0, 'A refused key does not read as connected');
nexoflow_assert(($GLOBALS['nexoflow_options']['nexoflow_last_error'] ?? '') === 'Invalid site connect key.', "NexoFlow's reason is kept");
nexoflow_assert(file_exists(NexoFlow_Bundled_Key::path()), 'The file stays while the key has not connected');
$nexoflow_bundled_html = nexoflow_bundled_notice_html();
nexoflow_assert(strpos($nexoflow_bundled_html, 'notice-error') !== false && strpos($nexoflow_bundled_html, 'Invalid site connect key.') !== false && strpos($nexoflow_bundled_html, 'Test connection') !== false, 'The next admin page says why and where to try again');

// A later call NexoFlow answers (the sync, Test connection) deletes it.
$GLOBALS['nexoflow_api_answers'] = array(array('code' => 200, 'body' => '{"ok":true,"jobs":[]}'));
$nexoflow_bundled_client = new NexoFlow_Client();
$nexoflow_bundled_client->get_jobs();
nexoflow_assert(!file_exists(NexoFlow_Bundled_Key::path()), 'The first call NexoFlow answers deletes the key file');

// Disconnecting deletes a file that is still there.
nexoflow_bundled_key_file('nfwp_' . str_repeat('e6', 24));
do_action('nexoflow_disconnected');
nexoflow_assert(file_exists(NexoFlow_Bundled_Key::path()), 'Disconnecting deletes nothing until the class is listening');
$nexoflow_bundled_class = new NexoFlow_Bundled_Key();
$nexoflow_bundled_class->register();
do_action('nexoflow_disconnected');
nexoflow_assert(!file_exists(NexoFlow_Bundled_Key::path()), 'Disconnecting deletes the key file');

// "Do it for me": NexoFlow installed the plugin with the owner's approval and hands it the key over the REST route.
NexoFlow_Bundled_Key::routes();
$nexoflow_connect_route = $GLOBALS['nexoflow_routes']['/nexoflow/v1/connect'] ?? null;
nexoflow_assert(is_array($nexoflow_connect_route) && $nexoflow_connect_route['methods'] === 'POST', 'The connect route is registered for POST');
wp_set_current_user(78);
nexoflow_assert(is_wp_error(NexoFlow_Bundled_Key::can_connect()), 'An author cannot hand the site a key');
wp_set_current_user(77);
nexoflow_assert(NexoFlow_Bundled_Key::can_connect() === true, 'An administrator can');
$GLOBALS['nexoflow_options'] = array();
$nexoflow_bad = NexoFlow_Bundled_Key::connect_from_request(new WP_REST_Request('/nexoflow/v1/connect', array('key' => 'pk_live_nope')));
nexoflow_assert(is_wp_error($nexoflow_bad) && !isset($GLOBALS['nexoflow_options']['nexoflow_site_key']), 'Anything but a site connect key is refused and nothing is saved');
$nexoflow_bundled_saved_by = array();
$GLOBALS['nexoflow_api_requests'] = array();
$GLOBALS['nexoflow_api_answers'] = array(array('code' => 200, 'body' => '{"ok":true,"project":{"name":"Summit Plumbing"}}'));
$nexoflow_handed = 'nfwp_' . str_repeat('f7', 24);
$nexoflow_answer = NexoFlow_Bundled_Key::connect_from_request(new WP_REST_Request('/nexoflow/v1/connect', array('key' => $nexoflow_handed)));
nexoflow_assert($nexoflow_answer instanceof WP_REST_Response && $nexoflow_answer->data['connected'] === true, 'A handed key is saved and the site connects at once');
nexoflow_assert(($GLOBALS['nexoflow_options']['nexoflow_site_key'] ?? '') === $nexoflow_handed && (int) $GLOBALS['nexoflow_options']['nexoflow_connected'] === 1, 'It is the site connect key, connected');
nexoflow_assert($nexoflow_bundled_saved_by === array(77), 'The administrator who approved NexoFlow is who the team works as');
$GLOBALS['nexoflow_api_answers'] = array(array('code' => 401, 'body' => '{"ok":false,"error":"Invalid site connect key."}'));
$nexoflow_answer = NexoFlow_Bundled_Key::connect_from_request(new WP_REST_Request('/nexoflow/v1/connect', array('key' => 'nfwp_' . str_repeat('a8', 24))));
nexoflow_assert($nexoflow_answer->data['connected'] === false && $nexoflow_answer->data['message'] === 'Invalid site connect key.', "A key NexoFlow refuses says so, with NexoFlow's reason");

// A download from a link the owner sent carries a one-time code: NexoFlow swaps it once for the key.
$GLOBALS['nexoflow_options'] = array();
$nexoflow_code = 'nfwc_' . str_repeat('3a', 24);
$nexoflow_swapped = 'nfwp_' . str_repeat('5c', 24);
nexoflow_bundled_key_file($nexoflow_code);
nexoflow_assert(NexoFlow_Bundled_Key::read() === $nexoflow_code, 'A one-time code in the download is read');
$nexoflow_bundled_saved_by = array();
$GLOBALS['nexoflow_api_requests'] = array();
$GLOBALS['nexoflow_api_answers'] = array(
    array('code' => 200, 'body' => '{"ok":true,"key":"' . $nexoflow_swapped . '"}'),
    array('code' => 200, 'body' => '{"ok":true,"project":{"name":"Summit Plumbing"}}'),
);
nexoflow_assert(NexoFlow_Bundled_Key::adopt() === true, 'An administrator takes the code from the download');
$nexoflow_claim = $GLOBALS['nexoflow_api_requests'][0] ?? array('url' => '', 'args' => array());
nexoflow_assert(substr($nexoflow_claim['url'], -strlen('/api/v1/wordpress-plugin/claim')) === '/api/v1/wordpress-plugin/claim' && ($nexoflow_claim['args']['method'] ?? '') === 'POST', 'The code is swapped at NexoFlow');
nexoflow_assert(($nexoflow_claim['args']['headers']['Authorization'] ?? '') === 'Bearer ' . $nexoflow_code && strpos($nexoflow_claim['url'], $nexoflow_code) === false, 'as a header, never in the address');
nexoflow_assert(($nexoflow_claim['args']['redirection'] ?? -1) === 0 && ($nexoflow_claim['args']['timeout'] ?? 0) === NexoFlow_Client::CONNECT_TIMEOUT, 'following no redirect, and waiting a few seconds at most');
nexoflow_assert(($GLOBALS['nexoflow_options']['nexoflow_site_key'] ?? '') === $nexoflow_swapped, 'The key NexoFlow handed back is saved, never the code');
nexoflow_assert((int) ($GLOBALS['nexoflow_options']['nexoflow_connected'] ?? 0) === 1, 'and the site connects at once');
nexoflow_assert(($GLOBALS['nexoflow_api_requests'][1]['args']['timeout'] ?? 0) === NexoFlow_Client::CONNECT_TIMEOUT, 'Connecting from the download waits a few seconds at most');
nexoflow_assert(!file_exists(NexoFlow_Bundled_Key::path()), 'The file goes once the code was used');

// A code NexoFlow refuses (used, or its link ended): nothing saved, the reason said, no Test connection to send them to.
$GLOBALS['nexoflow_options'] = array();
nexoflow_bundled_key_file('nfwc_' . str_repeat('4b', 24));
$GLOBALS['nexoflow_api_requests'] = array();
$GLOBALS['nexoflow_api_answers'] = array(array('code' => 401, 'body' => '{"ok":false,"error":"This download was already used, or the link it came from stopped working."}'));
nexoflow_assert(NexoFlow_Bundled_Key::adopt() === true, 'A refused code is tried');
nexoflow_assert(!isset($GLOBALS['nexoflow_options']['nexoflow_site_key']) && count($GLOBALS['nexoflow_api_requests']) === 1, 'and nothing is saved or sent after it');
nexoflow_assert(!file_exists(NexoFlow_Bundled_Key::path()), 'The file goes: the same code is never tried again');
$nexoflow_bundled_html = nexoflow_bundled_notice_html();
nexoflow_assert(strpos($nexoflow_bundled_html, 'already used') !== false && strpos($nexoflow_bundled_html, 'Test connection') === false, "The next admin page gives NexoFlow's reason, and no Test connection");
foreach (array('{"ok":true}', '{"ok":true,"key":"nfwc_' . str_repeat('1', 48) . '"}', '{"ok":true,"key":"<b>"}') as $nexoflow_odd) {
    $GLOBALS['nexoflow_options'] = array();
    nexoflow_bundled_key_file('nfwc_' . substr(hash('sha256', $nexoflow_odd), 0, 48));
    $GLOBALS['nexoflow_api_answers'] = array(array('code' => 200, 'body' => $nexoflow_odd));
    NexoFlow_Bundled_Key::adopt();
    nexoflow_assert(!isset($GLOBALS['nexoflow_options']['nexoflow_site_key']), 'An answer with no key in it saves nothing: ' . $nexoflow_odd);
}

// On a network of sites only the main site takes the download's key.
$GLOBALS['nexoflow_options'] = array();
$GLOBALS['nexoflow_multisite'] = true;
$GLOBALS['nexoflow_multisite_subsite'] = true;
nexoflow_bundled_key_file('nfwp_' . str_repeat('6d', 24));
$GLOBALS['nexoflow_api_requests'] = array();
nexoflow_assert(NexoFlow_Bundled_Key::adopt() === false, 'Another site of the network takes nothing');
nexoflow_assert(!isset($GLOBALS['nexoflow_options']['nexoflow_site_key']) && $GLOBALS['nexoflow_api_requests'] === array(), 'and saves or sends nothing');
$GLOBALS['nexoflow_multisite_subsite'] = false;
$GLOBALS['nexoflow_api_answers'] = array(array('code' => 200, 'body' => '{"ok":true,"project":{"name":"Summit Plumbing"}}'));
nexoflow_assert(NexoFlow_Bundled_Key::adopt() === true, 'The main site of the network takes it');
unset($GLOBALS['nexoflow_multisite'], $GLOBALS['nexoflow_multisite_subsite']);

@unlink(NexoFlow_Bundled_Key::path());
$GLOBALS['nexoflow_options'] = $nexoflow_bundled_saved_options;
$GLOBALS['nexoflow_current_user'] = $nexoflow_bundled_saved_user;
$GLOBALS['nexoflow_api_answers'] = array();
