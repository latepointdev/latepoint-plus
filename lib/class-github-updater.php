<?php
/**
 * GitHub Updater Class
 * 
 * Enables automatic updates from GitHub releases for the plugin
 * Works with both public and private repositories
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('LatePointPlusGitHubUpdater')):

    class LatePointPlusGitHubUpdater
    {
        private $file;
        private $plugin;
        private $basename;
        private $active;
        private $username;
        private $repository;
        private $github_response;
        /** Asset file name the release must contain (exact match). */
        const ASSET_NAME = 'latepoint-plus.zip';
        const CACHE_KEY = 'latepoint_plus_github_release';

        public function __construct($file)
        {
            $this->file = $file;
            $this->plugin = plugin_basename($file);
            $this->basename = dirname($this->plugin);
            $this->active = is_plugin_active($this->plugin);

            // GitHub repository details
            $this->username = 'latepointdev';
            $this->repository = 'latepoint-plus';

            add_filter('pre_set_site_transient_update_plugins', array($this, 'modify_transient'), 10, 1);
            add_filter('plugins_api', array($this, 'plugin_popup'), 10, 3);
            add_filter('upgrader_pre_download', array($this, 'verify_download'), 10, 4);
            add_filter('upgrader_post_install', array($this, 'after_install'), 10, 3);
        }

        /**
         * Get information from GitHub API
         */
        private function get_repository_info()
        {
            if (!is_null($this->github_response)) {
                return $this->github_response;
            }

            // GitHub allows 60 unauthenticated calls an hour per IP, and this class is
            // reached on every update check and every plugin-information popup, so keep the
            // answer for a while (a failure is also kept briefly so a GitHub outage does not
            // slow every admin page).
            $cached = get_transient(self::CACHE_KEY);
            if ($cached !== false) {
                $this->github_response = ($cached === 'none') ? false : json_decode($cached);
                return $this->github_response;
            }

            $request_uri = sprintf('https://api.github.com/repos/%s/%s/releases/latest', $this->username, $this->repository);

            $args = array(
                'timeout' => 15,
                'headers' => array(
                    'Accept' => 'application/vnd.github.v3+json',
                )
            );

            // Add authentication for private repos if token is defined
            if (defined('LATEPOINT_PLUS_GITHUB_TOKEN')) {
                $args['headers']['Authorization'] = 'token ' . LATEPOINT_PLUS_GITHUB_TOKEN;
            }

            $response = wp_remote_get($request_uri, $args);

            if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
                set_transient(self::CACHE_KEY, 'none', 15 * MINUTE_IN_SECONDS);
                $this->github_response = false;
                return false;
            }

            $body = wp_remote_retrieve_body($response);
            $decoded = json_decode($body);
            if (!is_object($decoded) || empty($decoded->tag_name)) {
                set_transient(self::CACHE_KEY, 'none', 15 * MINUTE_IN_SECONDS);
                $this->github_response = false;
                return false;
            }

            set_transient(self::CACHE_KEY, $body, 6 * HOUR_IN_SECONDS);
            $this->github_response = $decoded;
            return $this->github_response;
        }

        /**
         * The release asset for this plugin: exactly latepoint-plus.zip. (The automatic
         * source zipball is not used: it is a different folder layout and not what is tested.)
         */
        private function get_release_asset($repo_info)
        {
            if (isset($repo_info->assets) && is_array($repo_info->assets)) {
                foreach ($repo_info->assets as $asset) {
                    if (isset($asset->name) && $asset->name === self::ASSET_NAME && !empty($asset->browser_download_url)) {
                        return $asset;
                    }
                }
            }
            return null;
        }

        /**
         * Modify the plugin update transient
         */
        public function modify_transient($transient)
        {
            if (empty($transient->checked)) {
                return $transient;
            }

            $repo_info = $this->get_repository_info();

            if ($repo_info === false) {
                return $transient;
            }

            // Get the latest version from GitHub
            $latest_version = isset($repo_info->tag_name) ? ltrim($repo_info->tag_name, 'v') : false;

            if (!$latest_version || !preg_match('/^\d+(\.\d+){1,3}$/', $latest_version)) {
                return $transient;
            }

            // Current plugin version (the constant avoids re-reading the plugin file)
            $current_version = defined('LATEPOINT_PLUS_VERSION') ? LATEPOINT_PLUS_VERSION : get_plugin_data($this->file)['Version'];

            // Compare versions
            $download_url = $this->get_download_url($repo_info);
            if ($download_url && version_compare($current_version, $latest_version, '<')) {
                $plugin = array(
                    'slug' => $this->basename,
                    'plugin' => $this->plugin,
                    'new_version' => $latest_version,
                    'url' => esc_url_raw($repo_info->html_url),
                    'package' => $download_url,
                    'tested' => get_bloginfo('version'),
                    'requires_php' => '7.4',
                );

                $transient->response[$this->plugin] = (object) $plugin;
            }

            return $transient;
        }

        /**
         * Get the download URL for the latest release
         */
        private function get_download_url($repo_info)
        {
            $asset = $this->get_release_asset($repo_info);
            if (!$asset) {
                return false;
            }
            $url = esc_url_raw($asset->browser_download_url, array('https'));
            $host = $url ? wp_parse_url($url, PHP_URL_HOST) : '';
            // Only ever download from GitHub.
            if (!$host || !in_array($host, array('github.com', 'objects.githubusercontent.com'), true)) {
                return false;
            }
            return $url;
        }

        /**
         * Check the downloaded package against the SHA-256 that GitHub publishes for the
         * release asset (the "digest" field), so a corrupted or swapped file is not installed.
         * If GitHub gives no digest for the asset the download proceeds unchanged.
         */
        public function verify_download($reply, $package, $upgrader, $hook_extra = array())
        {
            $repo_info = $this->get_repository_info();
            if ($repo_info === false || !$package || $package !== $this->get_download_url($repo_info)) {
                return $reply;
            }

            $asset = $this->get_release_asset($repo_info);
            $digest = ($asset && !empty($asset->digest)) ? (string) $asset->digest : '';
            if (stripos($digest, 'sha256:') !== 0) {
                return $reply;
            }

            $file = download_url($package);
            if (is_wp_error($file)) {
                return $file;
            }
            $actual = hash_file('sha256', $file);
            if (!$actual || !hash_equals(strtolower(substr($digest, 7)), strtolower($actual))) {
                @unlink($file);
                return new WP_Error('latepoint_plus_integrity', __('The downloaded LatePoint+ update did not match its published checksum and was not installed.', 'latepoint-plus'));
            }
            return $file;
        }

        /**
         * Show plugin information popup
         */
        public function plugin_popup($result, $action, $args)
        {
            if ($action !== 'plugin_information') {
                return $result;
            }

            if (!isset($args->slug) || $args->slug !== $this->basename) {
                return $result;
            }

            $repo_info = $this->get_repository_info();

            if ($repo_info === false) {
                return $result;
            }

            $notes = !empty($repo_info->body) ? wp_kses_post($this->parse_markdown(esc_html($repo_info->body))) : '';
            $plugin = array(
                'name' => 'LatePoint+',
                'slug' => $this->basename,
                'version' => ltrim($repo_info->tag_name, 'v'),
                'author' => '<a href="https://latepoint.dev">Latepoint Dev</a>',
                'homepage' => esc_url_raw($repo_info->html_url),
                'requires' => '5.0',
                'tested' => get_bloginfo('version'),
                'requires_php' => '7.4',
                'downloaded' => 0,
                'last_updated' => isset($repo_info->published_at) ? $repo_info->published_at : '',
                'sections' => array(
                    'description' => 'Unified add-on for LatePoint: bulk services, quick status and quick action buttons, courses, dynamic pricing, gift cards and Airwallex payments.',
                    'changelog' => $notes ? $notes : 'See release notes on GitHub.',
                ),
                'download_link' => $this->get_download_url($repo_info),
            );

            return (object) $plugin;
        }

        /**
         * Simple markdown to HTML converter
         */
        private function parse_markdown($text)
        {
            // Convert headers
            $text = preg_replace('/^### (.+)$/m', '<h3>$1</h3>', $text);
            $text = preg_replace('/^## (.+)$/m', '<h2>$1</h2>', $text);
            $text = preg_replace('/^# (.+)$/m', '<h1>$1</h1>', $text);

            // Convert lists
            $text = preg_replace('/^\- (.+)$/m', '<li>$1</li>', $text);
            $text = preg_replace('/(<li>.*<\/li>)/s', '<ul>$1</ul>', $text);

            // Convert line breaks
            $text = nl2br($text);

            return $text;
        }

        /**
         * Perform additional actions after installation
         */
        public function after_install($response, $hook_extra, $result)
        {
            global $wp_filesystem;

            // This runs for every plugin/theme/core install on the site: do nothing unless
            // WordPress is updating this plugin.
            if (empty($hook_extra['plugin']) || $hook_extra['plugin'] !== $this->plugin || !is_array($result) || empty($result['destination'])) {
                return $result;
            }

            // The release zip already unpacks to latepoint-plus/. Only move it if it landed
            // somewhere else (for example a folder named after the tag).
            $install_directory = untrailingslashit(plugin_dir_path($this->file));
            if (untrailingslashit($result['destination']) !== $install_directory && $wp_filesystem) {
                $wp_filesystem->move($result['destination'], $install_directory, true);
                $result['destination'] = $install_directory;
                $result['destination_name'] = basename($install_directory);
            }

            if ($this->active) {
                activate_plugin($this->plugin);
            }

            return $result;
        }
    }

endif;
