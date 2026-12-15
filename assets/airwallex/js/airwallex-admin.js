/**
 * Airwallex Admin JavaScript
 */

(function ($) {
    'use strict';

    $(document).ready(function () {
        // Test connection button
        $(document).on('click', '.lp-airwallex-test-connection', function (e) {
            e.preventDefault();

            var $button = $(this);
            var $status = $('.lp-airwallex-connection-status');

            $button.prop('disabled', true);
            $status.removeClass('success error').addClass('loading').text('Testing...');

            // Resolve nonce — LatePoint localises it as latepoint_helper.nonce or under nonces object
            var nonce = '';
            if (typeof latepoint_helper !== 'undefined') {
                if (latepoint_helper.nonce) {
                    nonce = latepoint_helper.nonce;
                } else if (latepoint_helper.nonces && latepoint_helper.nonces.backend) {
                    nonce = latepoint_helper.nonces.backend;
                }
            }

            $.ajax({
                url: (typeof latepoint_helper !== 'undefined') ? latepoint_helper.ajaxurl : ajaxurl,
                type: 'POST',
                data: {
                    action: 'latepoint_airwallex_test_connection',
                    nonce: nonce
                },
                success: function (response) {
                    $button.prop('disabled', false);

                    if (response.success) {
                        $status.removeClass('loading error').addClass('success')
                            .text(response.data.message || 'Connected successfully.');
                    } else {
                        $status.removeClass('loading success').addClass('error')
                            .text(response.data.message || 'Connection failed.');
                    }
                },
                error: function () {
                    $button.prop('disabled', false);
                    $status.removeClass('loading success').addClass('error').text('Connection test failed.');
                }
            });
        });
    });

})(jQuery);
