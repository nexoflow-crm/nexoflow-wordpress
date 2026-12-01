<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * What a plugin downloaded from NexoFlow carries to connect the site: site-connect-key.php in the plugin's folder, a
 * PHP file that returns it, so a request for it from the web prints nothing. The owner's own download carries the site
 * connect key; a download from a link the owner sent to whoever runs the site carries a one-time connect code, which
 * NexoFlow swaps once for the key. On the first admin page after the plugin is activated (every hook is in place
 * there, which it is not while activating), the key is saved the way a pasted key is saved and the site connects at
 * once, with nothing to paste. The file is deleted once NexoFlow has answered the key, once a code was tried, and when
 * the site is disconnected.
 *
 * What the file holds is taken once: its hash is kept, and what the site took is never taken again, so a key the owner
 * changed or disconnected by hand stays as they left it. On a network of sites only the main site takes it. A plugin
 * installed from anywhere else has no file and asks for the key.
 */
class NexoFlow_Bundled_Key
{
    const FILE = 'site-connect-key.php';

    const CODE_PATTERN = '/^nfwc_[0-9a-f]{48}$/';

    const USED_OPTION = 'nexoflow_bundled_key_used';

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

    /** The key or one-time code the download carries, or '' when there is none (or what is there is neither). */
    public static function read()
    {
        $path = self::path();

        if (!file_exists($path)) {
            return '';
        }

        $value = include $path;
        $value = is_string($value) ? trim($value) : '';

        return NexoFlow_Client::is_valid_site_key($value) || self::is_code($value) ? $value : '';
    }

    public static function is_code($value)
    {
        return is_string($value) && preg_match(self::CODE_PATTERN, $value) === 1;
    }

    /**
     * Swaps a link's one-time connect code for the site connect key at NexoFlow, once. The code goes as a header, never
     * in the address, and no redirect is followed. The key, or a WP_Error with NexoFlow's reason.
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
            return new WP_Error('nexoflow_http', __('Could not reach NexoFlow.', 'nexoflow'));
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $decoded = json_decode((string) wp_remote_retrieve_body($response), true);
        $key = is_array($decoded) && isset($decoded['key']) && is_string($decoded['key']) ? trim($decoded['key']) : '';

        if ($status >= 200 && $status < 300 && !empty($decoded['ok']) && NexoFlow_Client::is_valid_site_key($key)) {
            return $key;
        }

        $error = is_array($decoded) && isset($decoded['error']) && is_string($decoded['error']) && trim($decoded['error']) !== '' && strlen($decoded['error']) <= 300
            ? trim($decoded['error'])
            : __('NexoFlow did not take this download.', 'nexoflow');

        return new WP_Error('nexoflow_code', $error);
    }

    public static function forget_file()
    {
        $path = self::path();

        if (file_exists($path)) {
            wp_delete_file($path);
        }
    }

    /**
     * Saves the download's key, once, and connects. True when it took a key (connected or not: the notice says
     * which), false when there was nothing to take.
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

        $carried = self::read();

        if ($carried === '') {
            return false;
        }

        $hash = hash('sha256', $carried);

        if (get_option(self::USED_OPTION, '') === $hash) {
            return false;
        }

        update_option(self::USED_OPTION, $hash, false);
        $key = $carried;

        if (self::is_code($carried)) {
            $claimed = self::claim($carried);
            // A code is tried once: whatever NexoFlow answered, the file has done its work.
            self::forget_file();

            if (is_wp_error($claimed)) {
                // No key was saved, so Test connection cannot help: the plugin is downloaded again from the link.
                set_transient(self::notice_name(), array('ok' => false, 'message' => $claimed->get_error_message(), 'test' => false), 600);

                return true;
            }

            $key = $claimed;
        }

        $result = self::save_and_connect($key);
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

    /** Once, after the plugin took the download's key: connected, or what stopped it and where to try again. */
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
