<?php
/**
 * Bulk Services Module
 * 
 * Adds bulk service selection to order forms
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

if (!class_exists('OsPlusBulkServicesModule')):

    /**
     * Bulk Services Module Class
     */
    class OsPlusBulkServicesModule extends OsPlusModuleBase
    {

        /**
         * Module name
         */
        protected static $module_name = 'bulk-services';

        /**
         * Initialize the module
         */
        public static function init()
        {
            // NOTE: The latepoint_order_quick_edit_form_content_after hook is registered
            // in the main plugin class (LatePointPlus::init_hooks) to ensure proper timing.
            // We only register the asset enqueue hook here.

            // Enqueue admin assets
            add_action('latepoint_plus_enqueue_admin_assets', array(__CLASS__, 'enqueue_admin_assets'));
        }

        /**
         * Enqueue admin scripts and styles
         */
        public static function enqueue_admin_assets()
        {
            // Enqueue stylesheet
            self::enqueue_style('bulk-services-admin', 'bulk-services-admin.css');

            // All behaviour is in the inline script printed with the form (it needs the order id).
        }

        /**
         * Add bulk services interface to order form
         */
        public static function add_bulk_services_to_order_form($order)
        {
            // Ensure helper is loaded
            if (!class_exists('OsPlusBulkServicesHelper')) {
                return;
            }

            // Check if bulk services can be added
            if (!OsPlusBulkServicesHelper::can_add_bulk_services($order)) {
                return;
            }

            // Get available services and categories for the bulk add interface
            $services = OsPlusBulkServicesHelper::get_available_services();
            $categories = OsPlusBulkServicesHelper::get_service_categories();

            if (empty($services)) {
                return; // No services available
            }
            ?>
            <!-- Bulk services interface embedded directly in Order Items section -->
            <div class="bulk-services-wrapper">
                <div class="os-form-sub-header">
                    <h3><?php esc_html_e('Bulk Add Services', 'latepoint-plus'); ?></h3>
                    <div class="os-form-sub-header-actions">
                        <a href="#" class="latepoint-btn latepoint-btn-sm latepoint-btn-link bulk-services-cancel-btn">
                            <span><?php esc_html_e('Cancel', 'latepoint-plus'); ?></span>
                        </a>
                    </div>
                </div>
                <?php if (count($categories) > 1): ?>
                    <div class="bulk-services-category-filter">
                        <?php
                        $bulk_category_options = array();
                        foreach ($categories as $category) {
                            $bulk_category_options[$category['id']] = $category['name'];
                        }
                        echo OsFormHelper::select_field(
                            'bulk_services_category',
                            __('Filter by Category', 'latepoint-plus'),
                            $bulk_category_options,
                            '',
                            array('id' => 'bulk-services-category-select', 'class' => 'bulk-services-category-select', 'theme' => 'simple')
                        );
                        ?>
                    </div>
                <?php endif; ?>
                <div class="os-complex-connections-selector bulk-services-selector">
                    <?php foreach ($services as $service): ?>
                        <div class="connection bulk-service-connection" data-service-id="<?php echo esc_attr($service['id']); ?>"
                            data-category-id="<?php echo esc_attr($service['category_id']); ?>">
                            <div class="connection-i selector-trigger">
                                <h3 class="connection-name"><?php echo esc_html($service['name']); ?> • </h3>
                                <div class="connection-details">
                                    <?php echo esc_html($service['duration']); ?>                 <?php esc_html_e('min', 'latepoint-plus'); ?> •
                                    <?php echo esc_html($service['price_formatted']); ?>
                                    <?php if (!empty($service['category_name'])): ?>
                                        <span class="service-category"> • <?php echo esc_html($service['category_name']); ?></span>
                                    <?php endif; ?>
                                </div>
                                <input type="hidden" class="connection-child-is-connected" value="no">
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="bulk-services-actions">
                    <button type="button" class="latepoint-btn latepoint-btn-primary bulk-add-selected-services-btn">
                        <i class="latepoint-icon latepoint-icon-plus"></i>
                        <span><?php esc_html_e('Add Selected Services', 'latepoint-plus'); ?></span>
                    </button>
                </div>
            </div>

            <script type="text/javascript">
                jQuery(document).ready(function ($) {
                    var i18n = <?php echo wp_json_encode(array(
                        'bulk_add' => __('Bulk Add', 'latepoint-plus'),
                        'select_one' => __('Please select at least one service', 'latepoint-plus'),
                        'adding' => __('Adding...', 'latepoint-plus'),
                        'error' => __('Error adding service', 'latepoint-plus'),
                    )); ?>;
                    var routeName = <?php echo wp_json_encode(OsRouterHelper::build_route_name('orders', 'generate_booking_order_item_block')); ?>;
                    var orderId = <?php echo wp_json_encode((string) $order->id); ?>;
                    var customerId = <?php echo wp_json_encode((string) $order->customer_id); ?>;
                    var NS = '.lpBulk';

                    // This script is printed every time the order form is loaded in the quick-edit
                    // panel. Handlers are on the document, so remove the ones from earlier loads
                    // first; otherwise one click would add every service once per earlier load.
                    $(document).off(NS);

                    // Find the Order Items section and add our bulk add button to the header actions
                    var $orderItemsHeader = $('.order-items-info-w .os-form-sub-header-actions');
                    var $addItemBtn = $('.order-form-add-item-btn');

                    if ($orderItemsHeader.length && $addItemBtn.length && !$('.bulk-services-trigger-btn').length) {
                        var $bulkButton = $('<a href="#" class="latepoint-btn latepoint-btn-sm latepoint-btn-link bulk-services-trigger-btn"></a>')
                            .append('<i class="latepoint-icon latepoint-icon-layers"></i>')
                            .append($('<span></span>').text(i18n.bulk_add));

                        // Insert bulk button right after the "Add Another Item" button in the header actions
                        $addItemBtn.after($bulkButton).after(' ');

                        // Move the bulk interface to be right after the order items list
                        var $bulkWrapper = $('.bulk-services-wrapper');
                        var $orderItemsList = $('.order-items-list');

                        if ($bulkWrapper.length && $orderItemsList.length) {
                            $orderItemsList.after($bulkWrapper);
                        }
                    }

                    function resetSelection() {
                        $('.bulk-service-connection').removeClass('active').show();
                        $('.connection-child-is-connected').val('no');
                        $('.bulk-services-category-select').val('all');
                    }

                    $(document).on('click' + NS, '.bulk-services-trigger-btn', function (e) {
                        e.preventDefault();
                        $('.bulk-services-wrapper').slideDown();
                        $(this).addClass('disabled');
                    });

                    $(document).on('click' + NS, '.bulk-services-cancel-btn', function (e) {
                        e.preventDefault();
                        $('.bulk-services-wrapper').slideUp();
                        $('.bulk-services-trigger-btn').removeClass('disabled');
                        resetSelection();
                    });

                    $(document).on('change' + NS, '.bulk-services-category-select', function () {
                        var selectedCategory = String($(this).val());
                        var $connections = $('.bulk-service-connection');

                        if (selectedCategory === 'all') {
                            $connections.show();
                        } else {
                            $connections.hide();
                            $connections.filter(function () {
                                return String($(this).attr('data-category-id')) === selectedCategory;
                            }).show();
                        }
                    });

                    // Service selection
                    $(document).on('click' + NS, '.bulk-service-connection .selector-trigger', function () {
                        var $connection = $(this).closest('.connection');
                        var $hiddenField = $connection.find('.connection-child-is-connected');

                        if ($connection.hasClass('active')) {
                            $connection.removeClass('active');
                            $hiddenField.val('no');
                        } else {
                            $connection.addClass('active');
                            $hiddenField.val('yes');
                        }
                    });

                    // Add selected services
                    $(document).on('click' + NS, '.bulk-add-selected-services-btn', function (e) {
                        e.preventDefault();

                        var $submitBtn = $(this);
                        if ($submitBtn.prop('disabled')) {
                            return;
                        }

                        var selectedServices = [];
                        $('.bulk-service-connection.active').each(function () {
                            selectedServices.push($(this).attr('data-service-id'));
                        });

                        if (selectedServices.length === 0) {
                            alert(i18n.select_one);
                            return;
                        }

                        var originalText = $submitBtn.find('span').text();
                        $submitBtn.prop('disabled', true).find('span').text(i18n.adding);

                        var finished = 0;
                        var failed = 0;
                        var added = [];
                        var total = selectedServices.length;

                        function finishOne() {
                            finished++;
                            if (finished < total) {
                                return;
                            }
                            // Everything has answered: success or not, give the button back.
                            $submitBtn.prop('disabled', false).find('span').text(originalText);

                            if (added.length) {
                                $('.order-items-list .no-results').remove();
                                // Keep the order the services were selected in.
                                for (var k = added.length - 1; k >= 0; k--) {
                                    if (added[k] !== undefined) {
                                        $('.order-items-list').prepend(added[k]);
                                    }
                                }
                                if (typeof latepoint_init_booking_form_fields === 'function') {
                                    latepoint_init_booking_form_fields();
                                }
                                if (typeof latepoint_reload_price_breakdown === 'function') {
                                    latepoint_reload_price_breakdown();
                                }
                            }
                            if (failed === 0) {
                                $('.bulk-services-wrapper').slideUp();
                                $('.bulk-services-trigger-btn').removeClass('disabled');
                                resetSelection();
                            } else {
                                alert(i18n.error + ' (' + failed + ')');
                            }
                        }

                        selectedServices.forEach(function (serviceId, index) {
                            var data = {
                                action: latepoint_helper.route_action,
                                route_name: routeName,
                                params: {
                                    service_id: serviceId,
                                    order_id: orderId,
                                    customer_id: customerId
                                },
                                return_format: 'json'
                            };

                            $.post(latepoint_helper.ajaxurl, data, function (response) {
                                if (response && response.status === 'success') {
                                    added[index] = response.message;
                                } else {
                                    failed++;
                                }
                            }).fail(function () {
                                failed++;
                            }).always(finishOne);
                        });
                    });
                });
            </script>
            <?php
        }
    }

endif;
