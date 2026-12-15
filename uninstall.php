<?php
/**
 * Runs when LatePoint+ is deleted from the Plugins screen.
 *
 * Settings and temporary data are removed. Gift card tables and course data are
 * financial / customer records, so they are KEPT unless the site owner opts in by adding
 *   define('LATEPOINT_PLUS_REMOVE_ALL_DATA', true);
 * to wp-config.php before deleting the plugin.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

global $wpdb;

delete_option('latepoint_plus_active_modules');
delete_option('latepoint_plus_beta_enabled');
delete_option('latepoint_plus_gift_cards_reminder_days');
delete_option('latepoint_plus_cashback_percent');
delete_option('latepoint_courses_default_workflows_version');
delete_transient('latepoint_plus_third_party_addons');
delete_transient('latepoint_plus_github_release');
wp_clear_scheduled_hook('latepoint_plus_gift_cards_maintenance');
wp_clear_scheduled_hook('latepoint_plus_email_templates_maintenance');
delete_option('latepoint_plus_agent_digest_last_run');

// Short-lived gift card reservations and Airwallex used-payment markers.
$wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_lp\_gc\_resv\_%' OR option_name LIKE '\_transient\_timeout\_lp\_gc\_resv\_%' OR option_name LIKE 'lp\_awx\_used\_%' OR option_name LIKE '\_transient\_lp\_awx\_thr\_%' OR option_name LIKE '\_transient\_timeout\_lp\_awx\_thr\_%'");

if (defined('LATEPOINT_PLUS_REMOVE_ALL_DATA') && LATEPOINT_PLUS_REMOVE_ALL_DATA) {
    $tables = $wpdb->get_col("SHOW TABLES LIKE '" . $wpdb->esc_like($wpdb->prefix) . "latepoint\_gift\_card%'");
    foreach ((array) $tables as $table) {
        $wpdb->query("DROP TABLE IF EXISTS `" . esc_sql($table) . "`");
    }
    delete_option('latepoint_plus_gift_cards_db_version');
    delete_option('latepoint_courses_default_workflows_created');
}
