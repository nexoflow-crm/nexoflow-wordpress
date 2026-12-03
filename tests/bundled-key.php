<?php

/**
 * The one-time code inside a plugin downloaded from NexoFlow (includes/class-bundled-key.php): traded once for the
 * site connect key on the first admin page after activating, the site connects at once, and the file goes. A code
 * NexoFlow refuses says so in plain words; NexoFlow out of reach keeps the code for a later try; a key in the file is
 * never taken. And the route NexoFlow's Do it for me hands a key to.
 */

if (!defined('NEXOFLOW_DIR')) {
    define('NEXOFLOW_DIR', sys_get_temp_dir() . '/nexoflow-bundled-key-' . getmypid() . '/');
}
if (!is_dir(NEXOFLOW_DIR)) {
    mkdir(NEXOFLOW_DIR, 0777, true);
}

require_once dirname(__DIR__) . '/nexoflow/includes/class-bundled-key.php';

function nexoflow_bundled_key_file($value)
{
    file_put_contents(NexoFlow_Bundled_Key::path(), "<?php\nif (!defined('ABSPATH')) {\n    exit;\n}\n\nreturn '" . $value . "';\n");
}

function nexoflow_bundled_notice_html()
{
    ob_start();
    NexoFlow_Bundled_Key::notice();

    return (string) ob_get_clean();
}

function nexoflow_bundled_code($fill)
{
    return 'nfwc_' . str_repeat($fill, 32);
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

$nexoflow_code = nexoflow_bundled_code('3a');
$nexoflow_key = 'nfwp_' . str_repeat('5c', 24);
$nexoflow_refused_words = 'This NexoFlow download no longer works: it was already used, or it expired or was turned off. Download the plugin again from NexoFlow, or ask whoever sent you the link for a new one.';

// Nothing in the download: nothing happens.
@unlink(NexoFlow_Bundled_Key::path());
wp_set_current_user(77);
nexoflow_assert(NexoFlow_Bundled_Key::adopt() === false, 'Without a file nothing is taken');
nexoflow_assert(!isset($GLOBALS['nexoflow_options']['nexoflow_site_key']), 'and no key is saved');

// A file that is not a code is never taken, and goes.
nexoflow_bundled_key_file("nfwc_'; evil(); '");
nexoflow_assert(NexoFlow_Bundled_Key::read() === '', 'A file that does not hold a code reads as nothing');
$GLOBALS['nexoflow_api_requests'] = array();
nexoflow_assert(NexoFlow_Bundled_Key::adopt() === false, 'and nothing is taken from it');
nexoflow_assert($GLOBALS['nexoflow_api_requests'] === array() && !file_exists(NexoFlow_Bundled_Key::path()), 'nothing is sent, and the file goes');

// The download never carries the site connect key: one found in the file is never taken.
nexoflow_bundled_key_file('nfwp_' . str_repeat('c4', 24));
nexoflow_assert(NexoFlow_Bundled_Key::read() === '', 'A site connect key in the file reads as nothing');
$GLOBALS['nexoflow_api_requests'] = array();
nexoflow_assert(NexoFlow_Bundled_Key::adopt() === false, 'A key in the file is never taken');
nexoflow_assert(!isset($GLOBALS['nexoflow_options']['nexoflow_site_key']) && $GLOBALS['nexoflow_api_requests'] === array(), 'nothing is saved or sent');
nexoflow_assert(!file_exists(NexoFlow_Bundled_Key::path()), 'and the file goes');
nexoflow_assert(NexoFlow_Bundled_Key::is_code(nexoflow_bundled_code('ab')) && !NexoFlow_Bundled_Key::is_code('nfwc_' . str_repeat('ab', 24)), 'A code is nfwc_ and 64 hex characters');

// Only an administrator trades the code.
nexoflow_bundled_key_file($nexoflow_code);
wp_set_current_user(78);
$GLOBALS['nexoflow_api_requests'] = array();
nexoflow_assert(NexoFlow_Bundled_Key::adopt() === false, 'An author opening the admin takes nothing');
nexoflow_assert($GLOBALS['nexoflow_api_requests'] === array() && file_exists(NexoFlow_Bundled_Key::path()), 'sends nothing, and the file stays');

// An administrator after activating: the code is traded for the key, and the site connects at once.
wp_set_current_user(77);
$GLOBALS['nexoflow_api_requests'] = array();
$GLOBALS['nexoflow_api_answers'] = array(
    array('code' => 200, 'body' => '{"ok":true,"key":"' . $nexoflow_key . '"}'),
    array('code' => 200, 'body' => '{"ok":true,"project":{"name":"Summit <b>Plumbing</b>","websiteUrl":"https://summit.example"}}'),
);
nexoflow_assert(NexoFlow_Bundled_Key::adopt() === true, 'An administrator takes the code from the download');
$nexoflow_claim = $GLOBALS['nexoflow_api_requests'][0] ?? array('url' => '', 'args' => array());
nexoflow_assert(substr($nexoflow_claim['url'], -strlen('/api/v1/wordpress-plugin/claim')) === '/api/v1/wordpress-plugin/claim' && ($nexoflow_claim['args']['method'] ?? '') === 'POST', 'The code is traded at NexoFlow');
nexoflow_assert(($nexoflow_claim['args']['headers']['Authorization'] ?? '') === 'Bearer ' . $nexoflow_code && strpos($nexoflow_claim['url'], $nexoflow_code) === false, 'as a header, never in the address');
nexoflow_assert(($nexoflow_claim['args']['redirection'] ?? -1) === 0 && ($nexoflow_claim['args']['timeout'] ?? 0) === NexoFlow_Client::CONNECT_TIMEOUT, 'following no redirect, and waiting a few seconds at most');
nexoflow_assert(($GLOBALS['nexoflow_options']['nexoflow_site_key'] ?? '') === $nexoflow_key, 'The key NexoFlow handed back is saved, never the code');
nexoflow_assert(count($GLOBALS['nexoflow_api_requests']) === 2 && strpos($GLOBALS['nexoflow_api_requests'][1]['url'], '/api/v1/wordpress-plugin/health') !== false, 'The site checks in with NexoFlow at once');
nexoflow_assert(($GLOBALS['nexoflow_api_requests'][1]['args']['headers']['Authorization'] ?? '') === 'Bearer ' . $nexoflow_key, 'with that key');
nexoflow_assert(($GLOBALS['nexoflow_api_requests'][1]['args']['timeout'] ?? 0) === NexoFlow_Client::CONNECT_TIMEOUT, 'waiting a few seconds at most there too');
nexoflow_assert((int) ($GLOBALS['nexoflow_options']['nexoflow_connected'] ?? 0) === 1, 'The site reads as connected');
nexoflow_assert(($GLOBALS['nexoflow_options']['nexoflow_project']['name'] ?? '') !== '', 'and keeps the business it is connected to');
nexoflow_assert($nexoflow_bundled_saved_by === array(77), 'The administrator who activated it is who the team works as');
nexoflow_assert(!file_exists(NexoFlow_Bundled_Key::path()), 'The file goes once the code was traded');
$nexoflow_bundled_html = nexoflow_bundled_notice_html();
nexoflow_assert(strpos($nexoflow_bundled_html, 'notice-success') !== false && strpos($nexoflow_bundled_html, 'NexoFlow is connected for') !== false, 'The next admin page says it connected');
nexoflow_assert(strpos($nexoflow_bundled_html, '<b>') === false, 'The business name is printed as text');
nexoflow_assert(nexoflow_bundled_notice_html() === '', 'and says it once');

// The same download again, with the key it gave still saved: not tried again, nothing said.
nexoflow_bundled_key_file($nexoflow_code);
$GLOBALS['nexoflow_api_requests'] = array();
nexoflow_assert(NexoFlow_Bundled_Key::adopt() === false, 'A code the site already traded is not tried again');
nexoflow_assert($GLOBALS['nexoflow_api_requests'] === array() && !file_exists(NexoFlow_Bundled_Key::path()), 'nothing is sent, and the file goes');
nexoflow_assert(nexoflow_bundled_notice_html() === '', 'and nothing is said: the site is connected');

// The same download again after the key was removed by hand: not tried again, and the download is said to be spent.
unset($GLOBALS['nexoflow_options']['nexoflow_site_key']);
nexoflow_bundled_key_file($nexoflow_code);
$GLOBALS['nexoflow_api_requests'] = array();
nexoflow_assert(NexoFlow_Bundled_Key::adopt() === true && $GLOBALS['nexoflow_api_requests'] === array(), 'A used download is not tried again');
nexoflow_assert(!isset($GLOBALS['nexoflow_options']['nexoflow_site_key']), 'and a key removed by hand stays removed');
nexoflow_assert(strpos(nexoflow_bundled_notice_html(), 'This NexoFlow download no longer works') !== false, 'The next admin page says the download no longer works');

// A used, expired or turned-off code: NexoFlow refuses them all the same way. Nothing saved, plain words, no Test connection.
foreach (array(401, 403, 404, 410) as $nexoflow_status) {
    $GLOBALS['nexoflow_options'] = array();
    nexoflow_bundled_key_file(nexoflow_bundled_code(dechex($nexoflow_status)[0] . 'e'));
    $GLOBALS['nexoflow_api_requests'] = array();
    $GLOBALS['nexoflow_api_answers'] = array(array('code' => $nexoflow_status, 'body' => '{"ok":false,"error":"This download no longer works. Get a new one from NexoFlow."}'));
    nexoflow_assert(NexoFlow_Bundled_Key::adopt() === true, 'A refused code is tried once (' . $nexoflow_status . ')');
    nexoflow_assert(!isset($GLOBALS['nexoflow_options']['nexoflow_site_key']) && count($GLOBALS['nexoflow_api_requests']) === 1, 'nothing is saved or sent after it (' . $nexoflow_status . ')');
    nexoflow_assert(!file_exists(NexoFlow_Bundled_Key::path()), 'the file goes: the same code is never tried again (' . $nexoflow_status . ')');
    $nexoflow_bundled_html = nexoflow_bundled_notice_html();
    nexoflow_assert(strpos($nexoflow_bundled_html, esc_html($nexoflow_refused_words)) !== false, 'the notice says the download no longer works and where a new one comes from (' . $nexoflow_status . ')');
    nexoflow_assert(strpos($nexoflow_bundled_html, 'Test connection') === false && strpos($nexoflow_bundled_html, 'notice-error') !== false, 'with no Test connection to send them to (' . $nexoflow_status . ')');
}

// NexoFlow out of reach, busy, or answering without a key: the code still works, so the file stays for a later try.
foreach (array(
    array('answer' => array('error' => 'cURL error 28: Operation timed out'), 'said' => 'cURL error 28: Operation timed out.'),
    array('answer' => array('code' => 503, 'body' => '{"ok":false}'), 'said' => 'NexoFlow answered 503.'),
    array('answer' => array('code' => 429, 'body' => '{"ok":false}'), 'said' => 'NexoFlow answered 429.'),
    array('answer' => array('code' => 200, 'body' => '{"ok":true}'), 'said' => 'NexoFlow sent no key.'),
    array('answer' => array('code' => 200, 'body' => '{"ok":true,"key":"' . nexoflow_bundled_code('11') . '"}'), 'said' => 'NexoFlow sent no key.'),
    array('answer' => array('code' => 200, 'body' => '{"ok":true,"key":"<b>"}'), 'said' => 'NexoFlow sent no key.'),
) as $nexoflow_case) {
    $GLOBALS['nexoflow_options'] = array();
    $GLOBALS['nexoflow_transients'] = array();
    nexoflow_bundled_key_file($nexoflow_code);
    $GLOBALS['nexoflow_api_requests'] = array();
    $GLOBALS['nexoflow_api_answers'] = array($nexoflow_case['answer']);
    nexoflow_assert(NexoFlow_Bundled_Key::adopt() === true, 'Not answered with a key is reported: ' . $nexoflow_case['said']);
    nexoflow_assert(!isset($GLOBALS['nexoflow_options']['nexoflow_site_key']), 'and saves nothing: ' . $nexoflow_case['said']);
    nexoflow_assert(file_exists(NexoFlow_Bundled_Key::path()) && !isset($GLOBALS['nexoflow_options'][NexoFlow_Bundled_Key::USED_OPTION]), 'the code is kept for another try: ' . $nexoflow_case['said']);
    $nexoflow_bundled_html = nexoflow_bundled_notice_html();
    nexoflow_assert(strpos($nexoflow_bundled_html, esc_html($nexoflow_case['said'])) !== false && strpos($nexoflow_bundled_html, 'It tries again by itself in a few minutes.') !== false, 'the notice says what happened and that it tries again: ' . $nexoflow_case['said']);
    nexoflow_assert(strpos($nexoflow_bundled_html, 'no longer works') === false && strpos($nexoflow_bundled_html, 'Test connection') === false, 'never that the download is spent, nor Test connection: ' . $nexoflow_case['said']);
}
// Inside the wait, admin pages send nothing; once it is over, the code is tried again and connects.
$GLOBALS['nexoflow_api_requests'] = array();
nexoflow_assert(NexoFlow_Bundled_Key::adopt() === false && $GLOBALS['nexoflow_api_requests'] === array(), 'Inside the wait nothing is sent');
delete_transient(NexoFlow_Bundled_Key::RETRY_TRANSIENT);
$GLOBALS['nexoflow_api_answers'] = array(
    array('code' => 200, 'body' => '{"ok":true,"key":"' . $nexoflow_key . '"}'),
    array('code' => 200, 'body' => '{"ok":true,"project":{"name":"Summit Plumbing"}}'),
);
nexoflow_assert(NexoFlow_Bundled_Key::adopt() === true && ($GLOBALS['nexoflow_options']['nexoflow_site_key'] ?? '') === $nexoflow_key, 'After the wait the same code is traded and the site connects');
nexoflow_assert(!file_exists(NexoFlow_Bundled_Key::path()), 'and the file goes');

// A traded key NexoFlow then refuses at the check-in: saved, the reason kept, and Test connection offered.
$GLOBALS['nexoflow_options'] = array();
nexoflow_bundled_key_file(nexoflow_bundled_code('7f'));
$GLOBALS['nexoflow_api_answers'] = array(
    array('code' => 200, 'body' => '{"ok":true,"key":"' . $nexoflow_key . '"}'),
    array('code' => 401, 'body' => '{"ok":false,"error":"Invalid site connect key."}'),
);
nexoflow_assert(NexoFlow_Bundled_Key::adopt() === true && ($GLOBALS['nexoflow_options']['nexoflow_site_key'] ?? '') === $nexoflow_key, 'A traded key is saved');
nexoflow_assert((int) ($GLOBALS['nexoflow_options']['nexoflow_connected'] ?? 1) === 0 && ($GLOBALS['nexoflow_options']['nexoflow_last_error'] ?? '') === 'Invalid site connect key.', "A refused check-in is not connected, with NexoFlow's reason kept");
$nexoflow_bundled_html = nexoflow_bundled_notice_html();
nexoflow_assert(strpos($nexoflow_bundled_html, 'Invalid site connect key.') !== false && strpos($nexoflow_bundled_html, 'Test connection') !== false, 'The next admin page says why and where to try again');

// A later call NexoFlow answers (the sync, Test connection) deletes a file still there.
nexoflow_bundled_key_file(nexoflow_bundled_code('8e'));
$GLOBALS['nexoflow_api_answers'] = array(array('code' => 200, 'body' => '{"ok":true,"jobs":[]}'));
$nexoflow_bundled_client = new NexoFlow_Client();
$nexoflow_bundled_client->get_jobs();
nexoflow_assert(!file_exists(NexoFlow_Bundled_Key::path()), 'The first call NexoFlow answers with a saved key deletes the file');

// Disconnecting deletes a file that is still there.
nexoflow_bundled_key_file(nexoflow_bundled_code('9d'));
do_action('nexoflow_disconnected');
nexoflow_assert(file_exists(NexoFlow_Bundled_Key::path()), 'Disconnecting deletes nothing until the class is listening');
$nexoflow_bundled_class = new NexoFlow_Bundled_Key();
$nexoflow_bundled_class->register();
do_action('nexoflow_disconnected');
nexoflow_assert(!file_exists(NexoFlow_Bundled_Key::path()), 'Disconnecting deletes the file');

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
$nexoflow_bad = NexoFlow_Bundled_Key::connect_from_request(new WP_REST_Request('/nexoflow/v1/connect', array('key' => $nexoflow_code)));
nexoflow_assert(is_wp_error($nexoflow_bad) && !isset($GLOBALS['nexoflow_options']['nexoflow_site_key']), 'A one-time code is not a key there either');
$nexoflow_bundled_saved_by = array();
$GLOBALS['nexoflow_api_requests'] = array();
$GLOBALS['nexoflow_api_answers'] = array(array('code' => 200, 'body' => '{"ok":true,"project":{"name":"Summit Plumbing"}}'));
$nexoflow_handed = 'nfwp_' . str_repeat('f7', 24);
$nexoflow_answer = NexoFlow_Bundled_Key::connect_from_request(new WP_REST_Request('/nexoflow/v1/connect', array('key' => $nexoflow_handed)));
nexoflow_assert($nexoflow_answer instanceof WP_REST_Response && $nexoflow_answer->data['connected'] === true, 'A handed key is saved and the site connects at once');
nexoflow_assert(($GLOBALS['nexoflow_options']['nexoflow_site_key'] ?? '') === $nexoflow_handed && (int) $GLOBALS['nexoflow_options']['nexoflow_connected'] === 1, 'It is the site connect key, connected');
nexoflow_assert($nexoflow_bundled_saved_by === array(77), 'The administrator who approved NexoFlow is who the team works as');
nexoflow_assert(($GLOBALS['nexoflow_api_requests'][0]['args']['timeout'] ?? 0) === NexoFlow_Client::CONNECT_TIMEOUT, 'Its check-in waits a few seconds at most');
$GLOBALS['nexoflow_api_answers'] = array(array('code' => 401, 'body' => '{"ok":false,"error":"Invalid site connect key."}'));
$nexoflow_answer = NexoFlow_Bundled_Key::connect_from_request(new WP_REST_Request('/nexoflow/v1/connect', array('key' => 'nfwp_' . str_repeat('a8', 24))));
nexoflow_assert($nexoflow_answer->data['connected'] === false && $nexoflow_answer->data['message'] === 'Invalid site connect key.', "A key NexoFlow refuses says so, with NexoFlow's reason");

// On a network of sites only the main site takes the download's code.
$GLOBALS['nexoflow_options'] = array();
$GLOBALS['nexoflow_transients'] = array();
$GLOBALS['nexoflow_multisite'] = true;
$GLOBALS['nexoflow_multisite_subsite'] = true;
nexoflow_bundled_key_file(nexoflow_bundled_code('6d'));
$GLOBALS['nexoflow_api_requests'] = array();
nexoflow_assert(NexoFlow_Bundled_Key::adopt() === false, 'Another site of the network takes nothing');
nexoflow_assert(!isset($GLOBALS['nexoflow_options']['nexoflow_site_key']) && $GLOBALS['nexoflow_api_requests'] === array(), 'and saves or sends nothing');
$GLOBALS['nexoflow_multisite_subsite'] = false;
$GLOBALS['nexoflow_api_answers'] = array(
    array('code' => 200, 'body' => '{"ok":true,"key":"' . $nexoflow_key . '"}'),
    array('code' => 200, 'body' => '{"ok":true,"project":{"name":"Summit Plumbing"}}'),
);
nexoflow_assert(NexoFlow_Bundled_Key::adopt() === true && ($GLOBALS['nexoflow_options']['nexoflow_site_key'] ?? '') === $nexoflow_key, 'The main site of the network takes it');
unset($GLOBALS['nexoflow_multisite'], $GLOBALS['nexoflow_multisite_subsite']);

@unlink(NexoFlow_Bundled_Key::path());
$GLOBALS['nexoflow_options'] = $nexoflow_bundled_saved_options;
$GLOBALS['nexoflow_current_user'] = $nexoflow_bundled_saved_user;
$GLOBALS['nexoflow_api_answers'] = array();
