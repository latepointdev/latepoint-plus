<?php
/**
 * Airwallex Settings View
 *
 * Admin settings form for Airwallex payment processor.
 */

if (!defined('ABSPATH')) {
    exit;
}

$has_credentials = OsPlusAirwallexModule::has_credentials();
$client_id = OsSettingsHelper::get_settings_value('airwallex_client_id', '');
$api_key = OsSettingsHelper::get_settings_value('airwallex_api_key', '');
$environment = OsSettingsHelper::get_settings_value('airwallex_environment', 'sandbox');
$checkout_mode = OsSettingsHelper::get_settings_value('airwallex_checkout_mode', 'dropin');
?>

<div class="lp-airwallex-settings">
    <?php if (!$has_credentials): ?>
        <div class="lp-airwallex-signup-notice">
            <div class="notice-content">
                <h4>
                    <?php esc_html_e('Get Started with Airwallex', 'latepoint-plus'); ?>
                </h4>
                <p>
                    <?php esc_html_e('Airwallex enables you to accept payments globally with competitive rates. Sign up to get your API credentials.', 'latepoint-plus'); ?>
                </p>
                <a href="<?php echo esc_url(OsPlusAirwallexModule::SIGNUP_URL); ?>" target="_blank"
                    class="latepoint-btn latepoint-btn-primary">
                    <i class="latepoint-icon latepoint-icon-external-link"></i>
                    <?php esc_html_e('Sign Up for Airwallex', 'latepoint-plus'); ?>
                </a>
            </div>
        </div>
    <?php endif; ?>

    <div class="os-row">
        <div class="os-col-lg-6">
            <?php echo OsFormHelper::text_field('settings[airwallex_client_id]', __('Client ID', 'latepoint-plus'), $client_id, array(
                'theme' => 'simple',
                'placeholder' => __('Enter your Airwallex Client ID', 'latepoint-plus'),
            )); ?>
        </div>
        <div class="os-col-lg-6">
            <?php echo OsFormHelper::password_field('settings[airwallex_api_key]', __('API Key', 'latepoint-plus'), $api_key, array(
                'theme' => 'simple',
                'placeholder' => __('Enter your Airwallex API Key', 'latepoint-plus'),
            )); ?>
        </div>
    </div>

    <div class="os-row">
        <div class="os-col-lg-6">
            <?php echo OsFormHelper::select_field('settings[airwallex_environment]', __('Environment', 'latepoint-plus'), array(
                'sandbox' => __('Sandbox (Testing)', 'latepoint-plus'),
                'production' => __('Production (Live)', 'latepoint-plus'),
            ), $environment, array('theme' => 'simple')); ?>
        </div>
        <div class="os-col-lg-6">
            <?php echo OsFormHelper::select_field('settings[airwallex_checkout_mode]', __('Checkout Mode', 'latepoint-plus'), array(
                'dropin' => __('Embedded Drop-in UI', 'latepoint-plus'),
                'redirect' => __('Redirect to Airwallex', 'latepoint-plus'),
            ), $checkout_mode, array('theme' => 'simple')); ?>
        </div>
    </div>

    <?php if ($has_credentials): ?>
        <?php
        $connection_result = OsAirwallexApiHelper::test_connection();
        $connection_status_class = $connection_result['success'] ? 'success' : 'error';
        $connection_status_icon = $connection_result['success'] ? 'latepoint-icon-check' : 'latepoint-icon-x';
        $connection_status_text = $connection_result['success'] ? __('Connected', 'latepoint-plus') : __('Connection Error', 'latepoint-plus');
        ?>
        <div class="os-row">
            <div class="os-col-12">
                <div class="lp-airwallex-status-badge <?php echo esc_attr($connection_status_class); ?>">
                    <i class="latepoint-icon <?php echo esc_attr($connection_status_icon); ?>"></i>
                    <span class="status-text"><?php echo esc_html($connection_status_text); ?></span>
                    <?php if (!$connection_result['success']): ?>
                        <span class="error-message">- <?php echo esc_html($connection_result['message']); ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="os-row" style="margin-top: 15px;">
            <div class="os-col-12">
                <button type="button" class="latepoint-btn latepoint-btn-outline lp-airwallex-test-connection">
                    <i class="latepoint-icon latepoint-icon-refresh-cw"></i>
                    <?php esc_html_e('Test Connection Again', 'latepoint-plus'); ?>
                </button>
                <span class="lp-airwallex-connection-status"></span>
            </div>
        </div>
    <?php endif; ?>
</div>