<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The site connect key inside a plugin downloaded from NexoFlow: site-connect-key.php in the plugin's folder, a PHP
 * file that returns the key, so a request for it from the web prints nothing. On the first admin page after the
 * plugin is activated (every hook is in place there, which it is not while activating), the key is saved the way a
 * pasted key is saved and the site connects at once, with nothing to paste. The file is deleted once NexoFlow has
 * answered the key, and when the site is disconnected.
 *
 * A key is taken once: its hash is kept, and a key the site took is never taken again, so a key the owner changed or
 * disconnected by hand stays as they left it. A plugin installed from anywhere else has no file and asks for the key.
 */
class NexoFlow_Bundled_Key
{
    const FILE = 'site-connect-key.php';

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

    /** The key the download carries, or '' when there is none (or what is there is not a key). */
    public static function read()
    {
        $path = self::path();

        if (!file_exists($path)) {
            return '';
        }

        $key = include $path;
        $key = is_string($key) ? trim($key) : '';

        return NexoFlow_Client::is_valid_site_key($key) ? $key : '';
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

        $key = self::read();

        if ($key === '') {
            return false;
        }

        $hash = hash('sha256', $key);

        if (get_option(self::USED_OPTION, '') === $hash) {
            return false;
        }

        update_option(self::USED_OPTION, $hash, false);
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
        $result = $client->health();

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
            ))
            . ' <a href="' . esc_url(admin_url('admin.php?page=' . NexoFlow_Settings::PAGE)) . '">'
            . esc_html__('Open NexoFlow and choose Test connection', 'nexoflow')
            . '</a></p></div>';
    }

    private static function notice_name()
    {
        return self::NOTICE_PREFIX . (int) get_current_user_id();
    }
}
