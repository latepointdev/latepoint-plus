/**
 * Airwallex Frontend JavaScript
 * 
 * Handles Airwallex Drop-in UI and redirect checkout integration with LatePoint.
 */

(function ($) {
    'use strict';

    var LatePointAirwallex = {

        initialized: false,
        airwallexElements: null,

        init: function () {
            if (this.initialized) return;

            // Check if Airwallex is the selected processor
            if (typeof latepoint_airwallex_params === 'undefined') {
                return;
            }

            // Hook into LatePoint payment processing - V5 uses latepoint:initPaymentMethod
            $(document).on('latepoint:initPaymentMethod', '.latepoint-booking-form-element', this.onInitPaymentMethod.bind(this));

            // LatePoint's invoice payment form (gift cards, balances due): it asks each processor for
            // an action to run once its payment step is shown.
            $(document).on('latepoint:initOrderPaymentMethod', '.latepoint-transaction-payment-form', this.onInitTransactionPayment.bind(this));

            this.initialized = true;
        },

        onInitPaymentMethod: function (e, data) {
            var self = this;
            var $form = $(e.currentTarget); // .latepoint-booking-form-element
            var processor = $form.find('[name="cart[payment_processor]"]').val();

            if (processor !== 'airwallex') {
                return;
            }

            // Hide the default LatePoint "Next" button because Airwallex drop-in has its own "Pay" button
            if (typeof latepoint_hide_next_btn === 'function') {
                latepoint_hide_next_btn($form);
            }

            // Show the container using LatePoint's display system
            $('.lp-payment-method-content').hide();
            $('.lp-payment-method-content[data-processor="airwallex"]').show();

            var $container = $('.lp-airwallex-dropin-container');
            if ($container.length === 0) {
                self.showError('Airwallex container not found. Please contact support.');
                return;
            }

            if ($container.hasClass('is-loaded')) {
                return;
            }
            $container.addClass('is-loaded');

            // Initialize payment intent
            self.createPaymentIntent($form);
        },

        onInitTransactionPayment: function (e, data) {
            var self = this;
            if (!data || data.payment_processor !== 'airwallex' || typeof latepoint_add_action !== 'function') {
                return;
            }
            var $form = $(e.currentTarget);
            latepoint_add_action(data.callbacks_list, async function () {
                await self.startTransactionPayment($form);
            });
        },

        startTransactionPayment: function ($form) {
            var self = this;
            var $container = $form.find('.lp-airwallex-dropin-container');
            if (!$container.length) {
                throw new Error('Airwallex container not found.');
            }
            // The drop-in has its own Pay button.
            $form.find('.latepoint-lightbox-footer, .clean-layout-content-footer').find('button[type="submit"]').hide();

            return $.ajax({
                url: latepoint_airwallex_params.ajax_url,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: (typeof latepoint_helper !== 'undefined' && latepoint_helper.airwallex_create_intent_action) || 'latepoint_airwallex_create_intent',
                    lp_invoice_key: $form.find('input[name="key"]').val()
                }
            }).then(function (response) {
                if (!response || !response.success) {
                    throw new Error((response && response.data && response.data.message) || 'Failed to initialize payment.');
                }
                // LatePoint hides the payment area while it runs these actions; mount once it is visible again
                // so the drop-in can measure itself.
                setTimeout(function () {
                    self.mountDropin(response.data, $container, function () {
                        // LatePoint checks the payment with Airwallex on the server and records it.
                        $form.find('input[name="payment_token"]').val(response.data.payment_intent_id);
                        $form.trigger('submit');
                    });
                }, 150);
            }, function () {
                throw new Error('Failed to connect to payment service.');
            });
        },

        // Mount the Airwallex drop-in into a container and call onSuccess when it reports a payment.
        mountDropin: function (intentData, $container, onSuccess) {
            var self = this;
            if (typeof Airwallex === 'undefined') {
                self.showError('Airwallex SDK not loaded.');
                return;
            }
            Airwallex.init({
                env: latepoint_airwallex_params.environment === 'production' ? 'prod' : 'demo',
                origin: window.location.origin,
            });
            $container.html('');
            var dropIn = Airwallex.createElement('dropIn', {
                intent_id: intentData.payment_intent_id,
                client_secret: intentData.client_secret,
            });
            dropIn.mount($container[0]);
            dropIn.on('success', onSuccess);
            dropIn.on('error', function (event) {
                self.showError(event.detail ? event.detail.message : 'Payment failed.');
            });
        },

        // Inside a course checkout, tell the server which course (and codes) the payment is for.
        courseParams: function ($form) {
            var $checkout = $form.closest('.lp-checkout');
            if (!$checkout.length || !$checkout.data('course-id')) {
                return '';
            }
            return '&lp_course_id=' + encodeURIComponent($checkout.data('course-id')) +
                '&coupon_code=' + encodeURIComponent($checkout.attr('data-coupon-code') || '') +
                '&gift_card_code=' + encodeURIComponent($checkout.attr('data-gift-card-code') || '');
        },

        createPaymentIntent: function ($form) {
            var self = this;

            $.ajax({
                url: latepoint_airwallex_params.ajax_url,
                type: 'POST',
                data: $form.serialize() + self.courseParams($form) + '&action=' + (latepoint_helper.airwallex_create_intent_action || 'latepoint_airwallex_create_intent'),
                success: function (response) {
                    if (response.success) {
                        self.initializeCheckout(response.data, $form);
                    } else {
                        self.showError(response.data.message || 'Failed to initialize payment.');
                    }
                },
                error: function () {
                    self.showError('Failed to connect to payment service.');
                }
            });
        },

        initializeCheckout: function (intentData, $form) {
            var self = this;
            var checkoutMode = latepoint_airwallex_params.checkout_mode || 'dropin';

            if (checkoutMode === 'redirect') {
                self.initRedirectCheckout(intentData, $form);
            } else {
                self.initDropinCheckout(intentData, $form);
            }
        },

        initDropinCheckout: function (intentData, $form) {
            var self = this;
            var $container = $('.lp-airwallex-dropin-container');

            if (typeof Airwallex === 'undefined') {
                self.showError('Airwallex SDK not loaded.');
                return;
            }

            // Initialize Airwallex
            Airwallex.init({
                env: latepoint_airwallex_params.environment === 'production' ? 'prod' : 'demo',
                origin: window.location.origin,
            });

            // Add a small delay to ensure the container holds physical dimensions before mounting the Airwallex iframes
            setTimeout(function () {
                // Create and mount drop-in element
                var dropIn = Airwallex.createElement('dropIn', {
                    intent_id: intentData.payment_intent_id,
                    client_secret: intentData.client_secret,
                });

                $container.html('');
                dropIn.mount($container[0]);

                // Handle success
                dropIn.on('success', function (event) {
                    // Store payment intent ID and submit form
                    $form.find('[name="cart[payment_data][airwallex_payment_intent_id]"]').remove();
                    $form.append('<input type="hidden" name="cart[payment_data][airwallex_payment_intent_id]" value="' + intentData.payment_intent_id + '">');

                    // V5 submission: force the form to submit to the next step programmatically
                    if (typeof latepoint_next_step === 'function') {
                        latepoint_next_step($form);
                    } else if (typeof latepoint_submit_booking_form === 'function') {
                        latepoint_submit_booking_form($form);
                    } else {
                        $form.submit();
                    }
                });

                // Handle errors
                dropIn.on('error', function (event) {
                    self.showError(event.detail ? event.detail.message : 'Payment failed.');
                });
            }, 100);
        },

        initRedirectCheckout: function (intentData, $form) {
            // For redirect mode, we'll redirect to Airwallex hosted page
            // This requires creating a payment link first
            var redirectUrl = 'https://checkout.airwallex.com/pay/' + intentData.payment_intent_id;

            if (latepoint_airwallex_params.environment !== 'production') {
                redirectUrl = 'https://checkout-demo.airwallex.com/pay/' + intentData.payment_intent_id;
            }

            window.location.href = redirectUrl;
        },

        showError: function (message) {
            var $container = $('.lp-airwallex-dropin-container');
            $container.html('<div class="lp-airwallex-error">' + message + '</div>');
        }
    };

    $(document).ready(function () {
        LatePointAirwallex.init();
    });

})(jQuery);
