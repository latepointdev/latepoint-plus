/**
 * Apply / remove a gift card on the booking form's summary step.
 */
jQuery(function ($) {
	function request($box, route, params) {
		var $buttons = $box.find('button').prop('disabled', true);
		var $message = $box.find('.lpgc-message').text('');
		var $form = $box.closest('.latepoint-booking-form-element');

		$.ajax({
			type: 'post',
			dataType: 'json',
			url: latepoint_timestamped_ajaxurl(),
			data: { action: latepoint_helper.route_action, route_name: route, params: params, return_format: 'json' }
		}).done(function (response) {
			if (response && response.status === 'success') {
				latepoint_reload_step($form, 'verify');
			} else {
				$message.text((response && response.message) || latepoint_helper.gift_card_error_message);
				$buttons.prop('disabled', false);
			}
		}).fail(function () {
			$message.text(latepoint_helper.gift_card_error_message);
			$buttons.prop('disabled', false);
		});
	}

	function apply($box) {
		var code = $.trim($box.find('.lpgc-code').val());
		if (!code) {
			$box.find('.lpgc-message').text(latepoint_helper.gift_card_empty_message);
			return;
		}
		request($box, latepoint_helper.gift_card_apply_route, $.param({ code: code }));
	}

	$(document).on('click', '.lpgc-apply', function (e) {
		e.preventDefault();
		apply($(this).closest('.lpgc-checkout'));
	});

	$(document).on('click', '.lpgc-use-credit', function (e) {
		e.preventDefault();
		request($(this).closest('.lpgc-checkout'), latepoint_helper.gift_card_credit_route, '');
	});

	$(document).on('click', '.lpgc-remove', function (e) {
		e.preventDefault();
		request($(this).closest('.lpgc-checkout'), latepoint_helper.gift_card_remove_route, '');
	});

	// Enter applies the code instead of submitting the booking.
	$(document).on('keydown', '.lpgc-code', function (e) {
		if (e.key === 'Enter') {
			e.preventDefault();
			e.stopPropagation();
			apply($(this).closest('.lpgc-checkout'));
		}
	});
});
