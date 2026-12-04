<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * What a plugin downloaded from NexoFlow carries to connect the site: site-connect-key.php in the plugin's folder, a
 * PHP file that returns a one-time connect code, so a request for it from the web prints nothing. The download never
 * carries the site connect key itself. On the first admin page after the plugin is activated (every hook is in place
 * there, which it is not while activating), the code is traded once, server to server, for the business's key at
 * NexoFlow; the key is saved the way a pasted key is saved, and the site connects at once, with nothing to paste.
 *
 * A code works once, and only while what it came from does: one that was used, expired or turned off is refused, and
 * the notice says in plain words that the download no longer works and that it can be downloaded again from the same
 * link. Refused or traded, the file goes and that code is never tried again (its hash is kept). Only NexoFlow's own
 * refusal counts: when NexoFlow cannot be reached, or something else answers (a firewall's or a proxy's page), the file
 * stays and the code is tried again a few minutes later. A spent download on a site that is connected with its key
 * anyway says nothing. A file that holds anything but a code (a key included) is never taken. On a network of sites
 * only the main site takes it. A plugin installed from anywhere else has no file and asks for the key.
 */
class NexoFlow_Bundled_Key
{
    const FILE = 'site-connect-key.php';

    const CODE_PATTERN = '/^nfwc_[0-9a-f]{64}$/';

    const USED_OPTION = 'nexoflow_bundled_key_used';

    /** Set while NexoFlow could not be reached: the code is tried again when it ends, not on every admin page. */
    const RETRY_TRANSIENT = 'nexoflow_bundled_retry';

    const RETRY_AFTER = 300;

    /**
     * What connecting said, shown once on the next admin page, to the administrator who activated the plugin. Under the
     * settings page's own prefix, so uninstalling removes it with the others.
     */
    const NOTICE_PREFIX = 'nexoflow_admin_notice_bundled_';

    public function register()
    {
        add_action('admin_init', array(__CLASS__, 'adopt'), 20);
        add_action('admin_notices', array(__CLASS__, 'notice'));
        add_action('nexoflow_disconnected', array(__CLASS__, 'forget_file'));
        add_action('rest_api_init', array(__CLASS__, 'routes'));
    }

    /**
     * "Do it for me" in NexoFlow: after the owner approved NexoFlow in WordPress (an application password), NexoFlow
     * installs this plugin and hands it the key here. Only an administrator's request is taken, and only a key.
     */
    public static function routes()
    {
        register_rest_route(
            NexoFlow_Rest::NS,
            '/connect',
            array(
                'methods' => 'POST',
                'callback' => array(__CLASS__, 'connect_from_request'),
                'permission_callback' => array(__CLASS__, 'can_connect'),
                'args' => array(
                    'key' => array(
                        'type' => 'string',
                        'required' => true,
                    ),
                ),
            )
        );
    }

    public static function can_connect()
    {
        if (current_user_can('manage_options')) {
            return true;
        }

        return new WP_Error('nexoflow_connect', __('Only an administrator can connect this site to NexoFlow.', 'nexoflow'), array('status' => 403));
    }

    public static function connect_from_request($request)
    {
        // NexoFlow sends the key as JSON.
        $params = $request->get_json_params();
        $key = is_array($params) && isset($params['key']) && is_string($params['key']) ? trim($params['key']) : '';

        if (!NexoFlow_Client::is_valid_site_key($key)) {
            return new WP_Error('nexoflow_connect', NexoFlow_Client::site_key_error($key), array('status' => 400));
        }

        $result = self::save_and_connect($key);

        return new WP_REST_Response(array(
            'ok' => true,
            'connected' => $result['ok'],
            'message' => $result['message'],
        ));
    }

    public static function path()
    {
        return NEXOFLOW_DIR . self::FILE;
    }

    /** The one-time code the download carries, or '' when there is none (or what is there is not a code). */
    public static function read()
    {
        $path = self::path();

        if (!file_exists($path)) {
            return '';
        }

        $value = include $path;
        $value = is_string($value) ? trim($value) : '';

        return self::is_code($value) ? $value : '';
    }

    public static function is_code($value)
    {
        return is_string($value) && preg_match(self::CODE_PATTERN, $value) === 1;
    }

    /** What the notice says for a download whose code NexoFlow refused: plain words, and where a new one comes from. */
    public static function refused_text()
    {
        return __('This NexoFlow download has already been used, or it expired or was turned off. Download the plugin again from the same link or from NexoFlow, and upload it again. If the link no longer works, ask whoever sent it for a new one.', 'nexoflow');
    }

    /** What the notice says while NexoFlow could not be reached: plain words, never the connection's own message. */
    public static function retry_text()
    {
        return __('This site could not reach NexoFlow to connect yet. It tries again by itself in a few minutes.', 'nexoflow');
    }

    /** What the notice says when NexoFlow answered busy (too many tries, or a moment of trouble on its side). */
    public static function busy_text()
    {
        return __('NexoFlow is busy right now. The plugin tries again by itself in a few minutes.', 'nexoflow');
    }

    /** The site is connected to NexoFlow with the key it has: a spent download then needs no word. */
    public static function connected_with_saved_key()
    {
        return NexoFlow_Client::site_key() !== '' && (int) get_option('nexoflow_connected', 0) === 1;
    }

    /**
     * Trades the download's one-time connect code for the site connect key at NexoFlow, once. The code goes as a
     * header, never in the address, and no redirect is followed. The key; a WP_Error 'nexoflow_code_refused' only for
     * NexoFlow's own refusal, a 401 whose JSON says ok: false (the code never works again); any other WP_Error when
     * NexoFlow could not be reached, something else answered (a firewall's or a proxy's page), or the answer held no
     * key, and the code is tried again later.
     */
    public static function claim($code)
    {
        $response = wp_remote_request(NexoFlow_Client::api_base() . '/api/v1/wordpress-plugin/claim', array(
            'method' => 'POST',
            'timeout' => NexoFlow_Client::CONNECT_TIMEOUT,
            'redirection' => NexoFlow_Client::REDIRECTION,
            'headers' => array(
                'Authorization' => 'Bearer ' . $code,
                'Accept' => 'application/json',
            ),
            'user-agent' => 'NexoFlow-WordPress/' . NEXOFLOW_VERSION,
        ));

        if (is_wp_error($response)) {
            return new WP_Error('nexoflow_http', $response->get_error_message());
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $decoded = json_decode((string) wp_remote_retrieve_body($response), true);
        $key = is_array($decoded) && isset($decoded['key']) && is_string($decoded['key']) ? trim($decoded['key']) : '';

        if ($status >= 200 && $status < 300 && !empty($decoded['ok']) && NexoFlow_Client::is_valid_site_key($key)) {
            return $key;
        }

        // NexoFlow answers every code that does not work the same way (used, expired, turned off or never made): a 401
        // with its own JSON. Anything else did not come from NexoFlow's answer to this code.
        if ($status === 401 && is_array($decoded) && array_key_exists('ok', $decoded) && $decoded['ok'] === false) {
            return new WP_Error('nexoflow_code_refused', self::refused_text());
        }

        // Too many tries, or NexoFlow having a moment: busy, not out of reach.
        if ($status === 429 || $status >= 500) {
            return new WP_Error(
                'nexoflow_busy',
                /* translators: %d: the HTTP status NexoFlow answered with */
                sprintf(__('NexoFlow answered %d.', 'nexoflow'), $status)
            );
        }

        if ($status >= 200 && $status < 300) {
            return new WP_Error('nexoflow_no_key', __('NexoFlow sent no key.', 'nexoflow'));
        }

        return new WP_Error(
            'nexoflow_unanswered',
            /* translators: %d: the HTTP status NexoFlow answered with */
            sprintf(__('NexoFlow answered %d.', 'nexoflow'), $status)
        );
    }

    public static function forget_file()
    {
        $path = self::path();

        if (file_exists($path)) {
            wp_delete_file($path);
        }
    }

    /**
     * Trades the download's code for the key, once, and connects. True when it did something the next admin page
     * reports (connected, refused, or NexoFlow out of reach), false when there was nothing to take.
     */
    public static function adopt()
    {
        if (!current_user_can('manage_options')) {
            return false;
        }

        // On a network of sites, only the main site connects from the download: every other site asks for its own key.
        if (is_multisite() && !is_main_site()) {
            return false;
        }

        if (!file_exists(self::path())) {
            return false;
        }

        $code = self::read();

        if ($code === '') {
            // Not a code (a site connect key included, which no download carries): never taken.
            self::forget_file();

            return false;
        }

        $hash = hash('sha256', $code);

        if (get_option(self::USED_OPTION, '') === $hash) {
            // The same download again: its code was tried already. On a site connected anyway, nothing to say.
            self::forget_file();

            if (self::connected_with_saved_key()) {
                return false;
            }

            set_transient(self::notice_name(), array('ok' => false, 'refused' => true), 600);

            return true;
        }

        if (get_transient(self::RETRY_TRANSIENT)) {
            return false;
        }

        $claimed = self::claim($code);

        if (is_wp_error($claimed) && $claimed->get_error_code() !== 'nexoflow_code_refused') {
            // Not refused, only not answered: the code still works, so the file stays and it is tried again later. The
            // notice is plain words only; the connection's own message never reaches it.
            set_transient(self::RETRY_TRANSIENT, 1, self::RETRY_AFTER);
            set_transient(self::notice_name(), array('ok' => false, 'retry' => true, 'busy' => $claimed->get_error_code() === 'nexoflow_busy'), 600);

            return true;
        }

        update_option(self::USED_OPTION, $hash, false);
        self::forget_file();

        if (is_wp_error($claimed)) {
            // No key was saved, so Test connection has nothing to try; a site connected anyway hears nothing.
            if (self::connected_with_saved_key()) {
                return false;
            }

            set_transient(self::notice_name(), array('ok' => false, 'refused' => true), 600);

            return true;
        }

        $result = self::save_and_connect($claimed);
        set_transient(
            self::notice_name(),
            $result['ok'] ? array('ok' => true, 'name' => $result['name']) : array('ok' => false, 'message' => $result['message']),
            600
        );

        return true;
    }

    /**
     * Saves a key the way a pasted one is saved, by the administrator of this request, and checks in with NexoFlow
     * at once. The answer says whether NexoFlow took it, and why not.
     */
    public static function save_and_connect($key)
    {
        update_option('nexoflow_site_key', $key, false);
        delete_option(NexoFlow_Client::LEGACY_KEY_OPTION);
        delete_option(NexoFlow_Client::REVOKED_KEY_OPTION);
        do_action('nexoflow_site_key_saved', get_current_user_id());

        $client = new NexoFlow_Client();
        $result = $client->health(NexoFlow_Client::CONNECT_TIMEOUT);

        if (is_wp_error($result) || !is_array($result) || empty($result['ok'])) {
            $message = is_wp_error($result) ? $result->get_error_message() : __('Could not reach NexoFlow.', 'nexoflow');
            update_option('nexoflow_connected', 0, false);
            update_option('nexoflow_last_error', $message, false);
            update_option('nexoflow_project', array(), false);

            return array('ok' => false, 'message' => $message, 'name' => '');
        }

        $project = NexoFlow_Client::project_from_health($result);
        update_option('nexoflow_connected', 1, false);
        update_option('nexoflow_last_error', '', false);
        update_option('nexoflow_project', $project, false);

        return array('ok' => true, 'message' => '', 'name' => isset($project['name']) ? $project['name'] : '');
    }

    /** Once, after the plugin tried the download's code: connected, refused, or what stopped it and what happens next. */
    public static function notice()
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $name = self::notice_name();
        $notice = get_transient($name);

        if (!is_array($notice)) {
            return;
        }

        delete_transient($name);

        if (!empty($notice['ok'])) {
            $business = isset($notice['name']) && is_string($notice['name']) ? $notice['name'] : '';
            $text = $business !== ''
                /* translators: %s: the business's name in NexoFlow */
                ? sprintf(__('NexoFlow is connected for %s. There is nothing more to do here.', 'nexoflow'), $business)
                : __('NexoFlow is connected. There is nothing more to do here.', 'nexoflow');
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($text) . '</p></div>';

            return;
        }

        if (!empty($notice['refused'])) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html(self::refused_text()) . '</p></div>';

            return;
        }

        // Amber while it tries again by itself, the same as the plugin NexoFlow's own download carries.
        if (!empty($notice['retry'])) {
            echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html(!empty($notice['busy']) ? self::busy_text() : self::retry_text()) . '</p></div>';

            return;
        }

        $message = isset($notice['message']) && is_string($notice['message']) ? rtrim($notice['message']) : '';

        // A reason from the connection (a cURL error, say) may not end a sentence.
        if ($message !== '' && !preg_match('/[.!?]$/', $message)) {
            $message .= '.';
        }

        echo '<div class="notice notice-error is-dismissible"><p>'
            . esc_html(sprintf(
                /* translators: %s: why the site could not connect */
                __('NexoFlow could not connect this site yet: %s', 'nexoflow'),
                $message
            ));

        // A download's code that did not work saved no key: Test connection has nothing to try.
        if (!isset($notice['test']) || $notice['test'] !== false) {
            echo ' <a href="' . esc_url(admin_url('admin.php?page=' . NexoFlow_Settings::PAGE)) . '">'
                . esc_html__('Open NexoFlow and choose Test connection', 'nexoflow')
                . '</a>';
        }

        echo '</p></div>';
    }

    private static function notice_name()
    {
        return self::NOTICE_PREFIX . (int) get_current_user_id();
    }
}
