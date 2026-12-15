/**
 * Courses Front-End JS
 * Handles course detail view, checkout, and enrolment
 */
jQuery(function ($) {
    'use strict';

    /**
     * Show toast notification
     */
    function showToast(message, type) {
        var $toast = $('<div class="lp-course-toast ' + type + '">' + message + '</div>');
        $('body').append($toast);
        setTimeout(function () { $toast.addClass('visible'); }, 50);
        setTimeout(function () {
            $toast.removeClass('visible');
            setTimeout(function () { $toast.remove(); }, 300);
        }, 4000);
    }

    /**
     * Helper to set lightbox content while preserving exactly one native close button
     */
    function setLightboxContent(html) {
        var $closeBtn = $('.latepoint-lightbox-i .latepoint-lightbox-close').detach();
        $('.latepoint-lightbox-i').html(html);
        if ($closeBtn.length) {
            $('.latepoint-lightbox-i').append($closeBtn);
        } else {
            $('.latepoint-lightbox-i').append('<a href="#" class="latepoint-lightbox-close" tabindex="0"><i class="latepoint-icon latepoint-icon-x"></i></a>');
        }
    }

    /**
     * Open course detail modal using native LatePoint Lightbox
     */
    $(document).on('click', '.lp-course-details-btn', function (e) {
        e.preventDefault();
        var courseId = $(this).data('course-id');

        if (typeof latepoint_show_data_in_lightbox === 'function') {
            latepoint_show_data_in_lightbox('<div class="lp-modal-loading">Loading...</div>', 'lp-course-detail-lightbox');
        }

        $.ajax({
            url: lp_courses.ajax_url,
            type: 'POST',
            data: {
                action: 'lp_view_course',
                course_id: courseId,
                nonce: lp_courses.nonce
            },
            dataType: 'json',
            success: function (response) {
                if (response.success && response.data.html) {
                    setLightboxContent(response.data.html);
                } else {
                    setLightboxContent($('<div class="lp-lightbox-message"></div>').append($('<p></p>').text(response.data?.message || lp_courses.i18n.error)));
                }
            },
            error: function () {
                setLightboxContent($('<div class="lp-lightbox-message"></div>').append($('<p></p>').text(lp_courses.i18n.error)));
            }
        });
    });

    /**
     * Enrol Now → opens checkout panel in native LatePoint Lightbox
     */
    $(document).on('click', '.lp-course-enrol-btn', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var courseId = $btn.data('course-id');

        if ($btn.hasClass('is-loading')) return;

        var originalText = $btn.text();
        $btn.addClass('is-loading').text(lp_courses.i18n.loading || 'Loading...');

        if (typeof latepoint_show_data_in_lightbox === 'function') {
            latepoint_show_data_in_lightbox('<div class="lp-modal-loading">' + (lp_courses.i18n.loading || 'Loading...') + '</div>', 'lp-course-checkout-lightbox latepoint-with-summary latepoint-summary-is-open');
        }

        $.ajax({
            url: lp_courses.ajax_url,
            type: 'POST',
            data: {
                action: 'lp_course_checkout',
                course_id: courseId,
                nonce: lp_courses.nonce
            },
            dataType: 'json',
            success: function (response) {
                $btn.removeClass('is-loading').text(originalText);

                if (response.success && response.data.html) {
                    setLightboxContent(response.data.html);

                    // Explicitly ensure confirm button is visible
                    setTimeout(function () {
                        $('.latepoint-lightbox-w .lp-checkout-confirm-btn').show();
                    }, 150);

                } else {
                    if (typeof latepoint_lightbox_close === 'function') {
                        latepoint_lightbox_close();
                    }
                    var msg = response.data?.message || lp_courses.i18n.error;
                    showToast(msg, 'error');
                }
            },
            error: function () {
                $btn.removeClass('is-loading').text(originalText);
                if (typeof latepoint_lightbox_close === 'function') {
                    latepoint_lightbox_close();
                }
                showToast(lp_courses.i18n.error, 'error');
            }
        });
    });

    /**
     * Back button in checkout panel — go back to course details
     */
    $(document).on('click', '.lp-checkout-back-btn', function (e) {
        e.preventDefault();
        var courseId = $(this).closest('.lp-checkout').data('course-id');

        if (typeof latepoint_show_data_in_lightbox === 'function') {
            latepoint_show_data_in_lightbox('<div class="lp-modal-loading">Loading...</div>', 'lp-course-detail-lightbox');
        }

        $.ajax({
            url: lp_courses.ajax_url,
            type: 'POST',
            data: {
                action: 'lp_view_course',
                course_id: courseId,
                nonce: lp_courses.nonce
            },
            dataType: 'json',
            success: function (response) {
                if (response.success && response.data.html) {
                    setLightboxContent(response.data.html);
                }
            }
        });
    });

    /**
     * Apply coupon code
     */
    $(document).on('click', '.lp-checkout-coupon-apply', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var $checkout = $btn.closest('.lp-checkout');
        var courseId = $checkout.data('course-id');
        var couponCode = $checkout.find('.lp-checkout-coupon-input').val().trim();
        var $msg = $checkout.find('.lp-checkout-coupon-msg');

        if (!couponCode) {
            $msg.html('<span class="error">' + (lp_courses.i18n.error || 'Please enter a code.') + '</span>');
            return;
        }

        var originalText = $btn.text();
        $btn.prop('disabled', true).text(lp_courses.i18n.applying_coupon || 'Applying...');
        $msg.html('');

        $.ajax({
            url: lp_courses.ajax_url,
            type: 'POST',
            data: {
                action: 'lp_course_apply_coupon',
                course_id: courseId,
                coupon_code: couponCode,
                nonce: lp_courses.nonce
            },
            dataType: 'json',
            success: function (response) {
                $btn.prop('disabled', false).text(originalText);

                if (response.success) {
                    var data = response.data;

                    if (data.type === 'gift_card') {
                        // Gift card applied
                        $checkout.find('.lp-checkout-gift-card-amount').text('-' + data.credit_formatted);
                        $checkout.find('.lp-checkout-gift-card-row').show();
                        $checkout.attr('data-gift-card-code', data.gift_card_code);
                    } else {
                        // Coupon applied
                        $checkout.find('.lp-checkout-discount-amount').text('-' + data.discount_formatted);
                        $checkout.find('.lp-checkout-discount-row').show();
                        $checkout.attr('data-coupon-code', couponCode);
                    }

                    // Update total
                    $checkout.find('.lp-checkout-total').text(data.new_total_formatted);
                    $msg.html('<span class="success">' + data.message + '</span>');

                    // Disable input after success
                    $checkout.find('.lp-checkout-coupon-input').prop('disabled', true);
                    $btn.prop('disabled', true).text('✓');
                } else {
                    $msg.html('<span class="error">' + (response.data?.message || lp_courses.i18n.error) + '</span>');
                }
            },
            error: function () {
                $btn.prop('disabled', false).text(originalText);
                $msg.html('<span class="error">' + lp_courses.i18n.error + '</span>');
            }
        });
    });

    /**
     * Payment Method Change
     */
    $(document).on('change', '.latepoint-payment-method-radio', function () {
        var processor = $(this).val();
        var $form = $(this).closest('.lp-payment-options-wrap');
        var $confirmBtn = $(this).closest('.lp-checkout').find('.lp-checkout-confirm-btn');

        if (processor === 'pay_later') {
            // Pay Later — no processor dropin needed, always show confirm button
            $confirmBtn.show();
        } else {
            $form.find('[name="cart[payment_processor]"]').val(processor);
            // Let the payment SDK initialize (it may call latepoint_hide_next_btn)
            $form.trigger('latepoint:initPaymentMethod');
        }
    });

    // Provide mocked callbacks for Airwallex/Stripe integration
    // Only hide the confirm button if a real payment processor (not pay_later) is active
    window.latepoint_hide_next_btn = function ($form) {
        var selected = $form.find('input[name="payment_method"]:checked').val()
                    || $form.closest('.lp-checkout').find('input[name="payment_method"]:checked').val();
        if (selected && selected !== 'pay_later') {
            $form.closest('.lp-checkout').find('.lp-checkout-confirm-btn').hide();
        }
    };

    window.latepoint_next_step = function ($form) {
        // Airwallex completed payment successfully, let's trigger the courses confirmation
        var courseId = $form.closest('.lp-checkout').data('course-id');
        var couponCode = $form.closest('.lp-checkout').attr('data-coupon-code') || '';
        var giftCardCode = $form.closest('.lp-checkout').attr('data-gift-card-code') || '';
        var paymentMethod = $form.find('input[name="payment_method"]:checked').val() || 'pay_later';
        var intentId = $form.find('[name="cart[payment_data][airwallex_payment_intent_id]"]').val() || '';

        var $content = $('#lp-course-modal-content');

        $('.latepoint-lightbox-i').html('<div class="lp-modal-loading">' + (lp_courses.i18n.confirming || 'Confirming...') + '</div>');

        $.ajax({
            url: lp_courses.ajax_url,
            type: 'POST',
            data: {
                action: 'lp_course_confirm',
                course_id: courseId,
                coupon_code: couponCode,
                gift_card_code: giftCardCode,
                payment_method: paymentMethod,
                airwallex_payment_intent_id: intentId,
                nonce: lp_courses.nonce
            },
            dataType: 'json',
            success: function (response) {
                if (response.success) {
                    $('.latepoint-lightbox-i').html(
                        '<div class="lp-checkout-success">' +
                        '<div class="lp-checkout-success-icon">✓</div>' +
                        '<h3>' + response.data.message + '</h3>' +
                        '<button type="button" class="lp-checkout-done-btn" onclick="location.reload();">Done</button>' +
                        '</div><a href="#" class="latepoint-lightbox-close" tabindex="0"><i class="latepoint-icon latepoint-icon-x"></i></a>'
                    );
                    showToast(response.data.message, 'success');
                } else {
                    var msg = response.data?.message || lp_courses.i18n.error;
                    showToast(msg, 'error');
                }
            },
            error: function () {
                showToast(lp_courses.i18n.error, 'error');
            }
        });
    };

    /**
     * Confirm enrollment (payment)
     */
    $(document).on('click', '.lp-checkout-confirm-btn', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var $checkout = $btn.closest('.lp-checkout');
        var courseId = $checkout.data('course-id');
        var couponCode = $checkout.attr('data-coupon-code') || '';
        var giftCardCode = $checkout.attr('data-gift-card-code') || '';
        var paymentMethod = $checkout.find('input[name="payment_method"]:checked').val() || 'pay_later';

        if ($btn.hasClass('is-loading')) return;

        var originalText = $btn.text();
        $btn.addClass('is-loading').prop('disabled', true).text(lp_courses.i18n.confirming || 'Confirming...');

        $.ajax({
            url: lp_courses.ajax_url,
            type: 'POST',
            data: {
                action: 'lp_course_confirm',
                course_id: courseId,
                coupon_code: couponCode,
                gift_card_code: giftCardCode,
                payment_method: paymentMethod,
                nonce: lp_courses.nonce
            },
            dataType: 'json',
            success: function (response) {
                $btn.removeClass('is-loading').prop('disabled', false).text(originalText);

                if (response.success) {
                    // Show success in modal
                    $('.latepoint-lightbox-i').html(
                        '<div class="lp-checkout-success">' +
                        '<div class="lp-checkout-success-icon">✓</div>' +
                        '<h3>' + response.data.message + '</h3>' +
                        '<p>' + (response.data.bookings_created || 0) + ' sessions booked</p>' +
                        '<button type="button" class="lp-checkout-done-btn" onclick="location.reload();">Done</button>' +
                        '</div><a href="#" class="latepoint-lightbox-close" tabindex="0"><i class="latepoint-icon latepoint-icon-x"></i></a>'
                    );
                    showToast(response.data.message, 'success');

                    // Disable enrol buttons for this course
                    $('.lp-course-card[data-course-id="' + courseId + '"] .lp-course-enrol-btn')
                        .text('✓ ' + lp_courses.i18n.enrolled).prop('disabled', true).addClass('is-done');
                } else {
                    var msg = response.data?.message || lp_courses.i18n.error;
                    showToast(msg, 'error');
                }
            },
            error: function () {
                $btn.removeClass('is-loading').prop('disabled', false).text(originalText);
                showToast(lp_courses.i18n.error, 'error');
            }
        });
    });
});
