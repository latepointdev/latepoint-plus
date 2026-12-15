<?php
if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

if (!class_exists('OsAddonsManagerController')):

    class OsAddonsManagerController extends OsController
    {
        function __construct()
        {
            parent::__construct();

            $this->views_folder = LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/addons-manager/views/';
            $this->vars['page_header'] = __('Addons Manager', 'latepoint-plus');
            $this->vars['breadcrumbs'][] = array(
                'label' => __('Addons+', 'latepoint-plus'),
                'link' => false
            );
        }

        /**
         * Index action - List modules
         */
        public function index()
        {
            // Get available modules from main class
            $modules = $GLOBALS['LATEPOINT_PLUS']->get_available_modules();

            // Get active status
            $active_modules = get_option('latepoint_plus_active_modules', false);

            // Get beta toggle status
            $beta_enabled = get_option('latepoint_plus_beta_enabled', false);

            $this->vars['modules'] = $modules;
            $this->vars['active_modules'] = $active_modules;
            $this->vars['beta_enabled'] = $beta_enabled;
            $this->vars['pro_features_active'] = $GLOBALS['LATEPOINT_PLUS']->is_pro_features_active();

            // Load feed URLs from the static config file
            $feeds_config = require LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/addons-manager/third-party-feeds.php';
            $this->vars['third_party_feed_urls'] = array_column((array) $feeds_config, 'url');

            // Check for updates
            $update_available = false;
            $new_version = '';
            $update_url = '';

            $plugin_basename = plugin_basename(LATEPOINT_PLUS_PLUGIN_FILE);

            $update_plugins = get_site_transient('update_plugins');
            if (isset($update_plugins->response[$plugin_basename])) {
                $update_available = true;
                $new_version = $update_plugins->response[$plugin_basename]->new_version;
                $update_url = self_admin_url('plugins.php');
            }

            $this->vars['update_available'] = $update_available;
            $this->vars['new_version'] = $new_version;
            $this->vars['update_url'] = $update_url;

            $this->format_render(__FUNCTION__);
        }

        /**
         * AJAX: Fetch third-party addon feeds from config file and return merged JSON.
         */
        public function get_third_party_addons()
        {
            // Serve a cached copy when we have one, so opening the tab never fans out
            // to every feed (the cache is cleared whenever the feed list changes).
            $cached = get_transient('latepoint_plus_third_party_addons');
            if (is_array($cached)) {
                $this->send_json([
                    'status' => LATEPOINT_STATUS_SUCCESS,
                    'addons' => $this->flag_active_addons($cached),
                ]);
                return;
            }

            // Load feeds from the static config file
            $feeds_config = require LATEPOINT_PLUS_PLUGIN_PATH . 'lib/modules/addons-manager/third-party-feeds.php';

            $all_addons = [];
            foreach ((array) $feeds_config as $feed) {

                // --- 1. Validate the URL exists in the config and is https ---
                $url = esc_url_raw($feed['url'] ?? '', ['https']);
                if (!$url) continue;

                // --- 2. Attempt the remote request (TLS verification stays on) ---
                $response = wp_remote_get($url, [
                    'timeout'   => 8,
                    'headers'   => ['Accept' => 'application/json'],
                ]);

                // --- 3. Skip on WP-level errors (DNS, timeout, SSL, etc.) ---
                if (is_wp_error($response)) continue;

                // --- 4. Skip on non-2xx HTTP status codes (404, 500, etc.) ---
                $http_code = (int) wp_remote_retrieve_response_code($response);
                if ($http_code < 200 || $http_code >= 300) continue;

                // --- 5. Skip empty bodies ---
                $body = wp_remote_retrieve_body($response);
                if (empty($body)) continue;

                // --- 6. Skip invalid / non-array JSON ---
                $data = json_decode($body, true);
                if (!is_array($data)) continue;

                // --- 7. Support both { "addons": [...] } and a root-level array ---
                $items = isset($data['addons']) ? $data['addons'] : $data;

                // --- 8. Guard: ensure $items is actually iterable ---
                if (!is_array($items)) continue;

                // --- 9. Process each addon entry, keeping only known, sanitised fields ---
                foreach ($items as $addon) {
                    if (!is_array($addon) || empty($addon['title'])) continue;
                    $all_addons[] = [
                        'title'          => wp_strip_all_tags((string) $addon['title']),
                        'description'    => wp_strip_all_tags((string) ($addon['description'] ?? '')),
                        'developer_name' => wp_strip_all_tags((string) ($addon['developer_name'] ?? '')),
                        'price'          => wp_strip_all_tags((string) ($addon['price'] ?? '')),
                        'badge'          => wp_strip_all_tags((string) ($addon['badge'] ?? '')),
                        'plugin_slug'    => sanitize_text_field((string) ($addon['plugin_slug'] ?? '')),
                        'buy_url'        => esc_url_raw((string) ($addon['buy_url'] ?? ($addon['url'] ?? '')), ['http', 'https']),
                        'image_url'      => esc_url_raw((string) ($addon['image_url'] ?? ''), ['http', 'https']),
                        '_feed_name'     => sanitize_text_field((string) ($feed['name'] ?? '')),
                    ];
                }
            }

            set_transient('latepoint_plus_third_party_addons', $all_addons, 12 * HOUR_IN_SECONDS);

            // Always return success — an empty list simply means no feeds responded
            $this->send_json([
                'status' => LATEPOINT_STATUS_SUCCESS,
                'addons' => $this->flag_active_addons($all_addons),
            ]);
        }

        /**
         * Mark which third-party addons are installed and active (never cached).
         */
        private function flag_active_addons(array $addons)
        {
            $active_plugins = (array) get_option('active_plugins', []);
            foreach ($addons as &$addon) {
                $slug = $addon['plugin_slug'] ?? '';
                $addon['is_active'] = $slug && in_array($slug, $active_plugins, true);
            }
            unset($addon);
            return $addons;
        }

        /**
         * Save settings
         */
        public function save()
        {
            $active_modules = $this->params['active_modules'] ?? [];

            // Persist the beta toggle
            $beta_enabled = isset($this->params['beta_enabled']) && ($this->params['beta_enabled'] === 'on' || $this->params['beta_enabled'] === 'true' || $this->params['beta_enabled'] === true);
            update_option('latepoint_plus_beta_enabled', $beta_enabled);

            // Sanitize input
            $sanitized_modules = array();
            if (is_array($active_modules)) {
                foreach ($active_modules as $key => $value) {
                    $sanitized_modules[sanitize_key($key)] = ($value === 'on' || $value === 'true' || $value === true);
                }
            }

            // Save option
            update_option('latepoint_plus_active_modules', $sanitized_modules);

            if ($this->get_return_format() == 'json') {
                $this->send_json(array(
                    'status' => LATEPOINT_STATUS_SUCCESS,
                    'message' => __('Settings saved successfully.', 'latepoint-plus')
                ));
            }
        }
    }

endif;
