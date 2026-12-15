/**
 * Gift Cards admin screens.
 */
jQuery(function ($) {
	function copy(text) {
		var done = function () { latepoint_add_notification(lpgcAdmin.copied); };
		var fallback = function () {
			var $area = $('<textarea>').val(text).css({ position: 'fixed', opacity: 0 }).appendTo('body');
			$area[0].select();
			document.execCommand('copy');
			$area.remove();
			done();
		};
		if (navigator.clipboard && window.isSecureContext) {
			navigator.clipboard.writeText(text).then(done, fallback);
		} else {
			fallback();
		}
	}

	$(document).on('click', '[data-lpgc-copy]', function (e) {
		e.preventDefault();
		copy($(this).attr('data-lpgc-copy'));
	});

	$(document).on('click', '.lpgc-copy-codes', function () {
		copy($(this).closest('.lpgc-result').find('textarea').val());
	});

	$(document).on('click', '.lpgc-new-code', function () {
		var alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
		var bytes = window.crypto.getRandomValues(new Uint32Array(8));
		var code = 'GC-';
		for (var i = 0; i < bytes.length; i++) {
			code += alphabet.charAt(bytes[i] % alphabet.length);
		}
		$(this).closest('.lpgc-inline').find('.lpgc-code-input').val(code);
	});

	$(document).on('click', '.lpgc-resend', function () {
		var $button = $(this);
		var $form = $button.closest('form');
		var to = $.trim($form.find('.lpgc-resend-to').val());
		if (!to) {
			latepoint_add_notification(lpgcAdmin.needEmail, 'error');
			return;
		}
		$button.addClass('os-loading').prop('disabled', true);
		var params = $.param({ id: $button.data('lpgc-id'), email_to: to, _wpnonce: $form.find('input[name="_wpnonce"]').val() });
		$.ajax({
			type: 'post',
			dataType: 'json',
			url: latepoint_timestamped_ajaxurl(),
			data: { action: 'latepoint_route_call', route_name: $button.data('lpgc-route'), params: params, return_format: 'json' }
		}).done(function (response) {
			var ok = response && response.status === 'success';
			latepoint_add_notification((response && response.message) || lpgcAdmin.failed, ok ? 'success' : 'error');
		}).fail(function () {
			latepoint_add_notification(lpgcAdmin.failed, 'error');
		}).always(function () {
			$button.removeClass('os-loading').prop('disabled', false);
		});
	});

	// "Let buyers choose the amount": the toggler shows the custom fields itself, this hides the fixed price ones.
	$(document).on('change', '#offer_custom_amount', function () {
		$(this).closest('form').find('.lpgc-fixed-fields').toggle($(this).val() !== 'on');
	});

	$(document).on('submit', 'form.lpgc-form', function (e) {
		e.preventDefault();
		var $form = $(this);
		var $button = $form.find('button[type="submit"]').addClass('os-loading').prop('disabled', true);
		var finish = function () { $button.removeClass('os-loading').prop('disabled', false); };

		$.ajax({
			type: 'post',
			dataType: 'json',
			url: latepoint_timestamped_ajaxurl(),
			data: { action: 'latepoint_route_call', route_name: $form.data('lpgc-route'), params: $form.serialize(), return_format: 'json' }
		}).done(function (response) {
			if (!response || response.status !== 'success') {
				finish();
				latepoint_add_notification((response && response.message) || lpgcAdmin.failed, 'error');
				return;
			}
			if (response.codes) {
				// Keep the panel open so the new codes can be copied.
				$form.find('.lpgc-result').prop('hidden', false)
					.find('textarea').val(response.codes.join('\n')).end()
					.find('.lpgc-result-message').text(response.message);
				$button.removeClass('os-loading').hide();
				$form.find('.lpgc-done').prop('hidden', false);
				return;
			}
			latepoint_add_notification(response.message);
			window.location.reload();
		}).fail(function () {
			finish();
			latepoint_add_notification(lpgcAdmin.failed, 'error');
		});
	});
});
