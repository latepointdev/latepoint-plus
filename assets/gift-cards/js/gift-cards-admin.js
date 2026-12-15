/**
 * LatePoint Gift Cards - Admin JavaScript
 *
 * @package LatePointGiftCards
 */

(function($) {
	'use strict';

	/**
	 * Gift Cards Admin Handler
	 */
	var LPGiftCardsAdmin = {
		/**
		 * Initialize
		 */
		init: function() {
			this.bindEvents();
		},

		/**
		 * Bind events
		 */
		bindEvents: function() {
			// Generate code button
			$(document).on('click', '#generate-code-btn', this.generateCode);

			// Sync initial and current balance for new cards
			$(document).on('change', '#gift_card_initial_balance', this.syncBalance);

			// Bulk generate preview update
			$(document).on('input', '#bulk_quantity, #bulk_balance', this.updateBulkPreview);

			// Copy codes button
			$(document).on('click', '#copy-codes-btn', this.copyCodes);
		},

		/**
		 * Generate new unique code
		 */
		generateCode: function(e) {
			e.preventDefault();

			var $btn = $(this);
			var $input = $('#gift_card_code');
			var prefix = 'GC';

			// Generate random 8 character code
			var chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
			var code = '';
			for (var i = 0; i < 8; i++) {
				code += chars.charAt(Math.floor(Math.random() * chars.length));
			}

			$input.val(prefix + '-' + code);

			// Visual feedback
			$btn.find('i').addClass('spin');
			setTimeout(function() {
				$btn.find('i').removeClass('spin');
			}, 300);
		},

		/**
		 * Sync current balance with initial balance for new cards
		 */
		syncBalance: function() {
			var $initialBalance = $(this);
			var $currentBalance = $('#gift_card_current_balance');

			// Only sync if current balance is empty or matches initial
			if (!$currentBalance.val() || $currentBalance.data('synced')) {
				$currentBalance.val($initialBalance.val());
				$currentBalance.data('synced', true);
			}
		},

		/**
		 * Update bulk generate preview
		 */
		updateBulkPreview: function() {
			var quantity = parseInt($('#bulk_quantity').val()) || 0;
			var balance = parseFloat($('#bulk_balance').val()) || 0;
			var total = quantity * balance;

			// Get currency symbol
			var currencySymbol = $('.os-input-currency .currency-symbol').first().text() || '$';

			$('#preview-quantity').text(quantity);
			$('#preview-balance').text(currencySymbol + balance.toFixed(2));
			$('#preview-total').text(currencySymbol + total.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ','));
		},

		/**
		 * Copy codes to clipboard
		 */
		copyCodes: function(e) {
			e.preventDefault();

			var $textarea = $('#generated-codes');
			$textarea.select();

			try {
				document.execCommand('copy');

				var $btn = $(this);
				var originalText = $btn.html();
				$btn.html('<i class="latepoint-icon latepoint-icon-check"></i> Copied!');

				setTimeout(function() {
					$btn.html(originalText);
				}, 2000);
			} catch (err) {
				console.error('Failed to copy codes:', err);
			}
		}
	};

	/**
	 * Callback after gift card saved
	 */
	window.latepoint_gift_card_saved = function(response) {
		if (response.status === 'success') {
			// Close side panel
			latepoint_close_side_panel();

			// Reload gift cards list
			if ($('.os-gift-cards-table-wrapper').length) {
				latepoint_reload_main_content();
			}

			// Show success message
			latepoint_show_message(response.message, 'success');
		} else {
			latepoint_show_message(response.message, 'error');
		}
	};

	/**
	 * Callback after gift card deleted
	 */
	window.latepoint_gift_card_deleted = function(response) {
		if (response.status === 'success') {
			// Remove row from table
			var $row = $('.os-gift-card-row[data-id="' + response.id + '"]');
			$row.fadeOut(300, function() {
				$(this).remove();

				// Check if table is empty
				if ($('.os-gift-card-row').length === 0) {
					latepoint_reload_main_content();
				}
			});

			latepoint_show_message(response.message, 'success');
		} else {
			latepoint_show_message(response.message, 'error');
		}
	};

	/**
	 * Callback after bulk generation
	 */
	window.latepoint_gift_cards_bulk_generated = function(response) {
		if (response.status === 'success') {
			// Hide form, show results
			$('.os-bulk-generate-form').hide();
			$('.os-bulk-results').show();

			// Show message
			$('.os-bulk-results .results-message').text(response.message);

			// Populate codes
			if (response.codes && response.codes.length) {
				$('#generated-codes').val(response.codes.join('\n'));
			}
		} else {
			latepoint_show_message(response.message, 'error');
		}
	};

	/**
	 * Initialize gift cards UI
	 */
	window.latepoint_init_gift_cards = function() {
		LPGiftCardsAdmin.init();
	};

	// Initialize on document ready
	$(document).ready(function() {
		LPGiftCardsAdmin.init();
	});

	// Reinitialize on LatePoint panel load
	$(document).on('latepoint:panelLoaded latepoint:init', function() {
		LPGiftCardsAdmin.init();
	});

	// CSS for spin animation
	$('<style>')
		.text('@keyframes lp-spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } } .spin { animation: lp-spin 0.3s ease-in-out; }')
		.appendTo('head');

})(jQuery);
