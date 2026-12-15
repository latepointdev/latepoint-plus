/**
 * LatePoint Gift Cards - Frontend JavaScript
 *
 * Hooks into LatePoint's coupon apply AJAX flow to show a
 * "GIFT CARD APPLIED" badge when a gift card code is submitted
 * via the standard coupon input (booking form + courses checkout).
 *
 * @package LatePointGiftCards
 */

(function ($) {
	'use strict';

	var LPGiftCards = {

		bound: false,

		init: function () {
			// Delegated handlers only need binding once; binding again on every step load
			// would run each handler several times.
			if (LPGiftCards.bound) return;
			LPGiftCards.bound = true;
			this.bindEvents();
		},

		bindEvents: function () {
			// Listen for all successful AJAX calls to detect gift card responses.
			// LatePoint fires these as wp_ajax_latepoint_route_call.
			$(document).on('ajaxSuccess', function (event, xhr, settings, data) {
				LPGiftCards.onAjaxSuccess(data);
			});

			// Remove gift card button (on badge that appears before step reload).
			$(document).on('click', '.lp-gift-card-applied .gift-card-remove', LPGiftCards.removeGiftCardBadge);
		},

		/**
		 * Inspect every AJAX success response.
		 * If the server says is_gift_card:true we show the applied badge.
		 */
		onAjaxSuccess: function (data) {
			if (typeof data === 'string') {
				try { data = JSON.parse(data); } catch (e) { return; }
			}
			if (!data || typeof data !== 'object') return;
			if (!data.is_gift_card) return;

			if (data.status === 'success' || data.status === 'ok') {
				LPGiftCards.showGiftCardApplied(data);
			}
		},

		/**
		 * Render the green "GIFT CARD APPLIED" badge near the coupon input.
		 * Works for both the standard booking form and courses checkout.
		 */
		showGiftCardApplied: function (response) {
			var code = response.gift_card_code || '';
			var balance = response.gift_card_balance_formatted || response.message || '';
			var applied_label = (typeof latepoint_helper !== 'undefined' && latepoint_helper.gift_card_applied_message)
				? latepoint_helper.gift_card_applied_message
				: 'Gift Card Applied';

			var removeLabel = (typeof latepoint_helper !== 'undefined' && latepoint_helper.gift_card_remove_label)
				? latepoint_helper.gift_card_remove_label
				: 'Remove';

			var html =
				'<div class="lp-gift-card-applied just-applied">' +
				'<div class="gift-card-info">' +
				'<span class="gift-card-icon">&#127873;</span>' +
				'<div class="gift-card-details">' +
				'<span class="gift-card-label">' + LPGiftCards.esc(applied_label) + '</span>' +
				(code ? '<span class="gift-card-code">' + LPGiftCards.esc(code) + '</span>' : '') +
				(balance ? '<span class="gift-card-balance">' + 'Credit: ' + LPGiftCards.esc(balance) + '</span>' : '') +
				'</div>' +
				'</div>' +
				'<button type="button" class="gift-card-remove" title="' + LPGiftCards.esc(removeLabel) + '">&times;</button>' +
				'</div>';

			// Remove any pre-existing badge (avoid duplicates on fast clicks).
			$('.lp-gift-card-applied').remove();

			// Try to insert after the coupon input wrapper.
			// LatePoint standard booking form uses .coupon-code-input-w
			// Courses checkout may use .os-coupon-form or similar.
			var $anchor = $('.coupon-code-input-w, .os-coupon-form, .coupon-code-trigger-w').first();
			if ($anchor.length) {
				$anchor.closest('.payment-total-info, .coupon-form-wrapper, form').prepend(html);
				// Fallback: insert right after anchor if no wrapper found.
				if (!$('.lp-gift-card-applied').length) {
					$anchor.after(html);
				}
			} else {
				// Broader fallback – insert before price breakdown.
				var $breakdown = $('.os-price-breakdown, .lp-price-breakdown, .lp-summary-price-breakdown').first();
				if ($breakdown.length) {
					$breakdown.before(html);
				}
			}

			// Remove the animation class once the CSS animation completes.
			setTimeout(function () {
				$('.lp-gift-card-applied').removeClass('just-applied');
			}, 600);
		},

		/**
		 * Remove the gift card: tell the server first (so the credit really stops being
		 * applied to the cart), then remove the badge and the credit row from the page.
		 */
		removeGiftCardBadge: function (e) {
			e.preventDefault();
			var $badge = $(this).closest('.lp-gift-card-applied');
			var $button = $(this).prop('disabled', true);

			if (typeof latepoint_helper === 'undefined' || !latepoint_helper.gift_card_remove_route || !latepoint_helper.ajaxurl) {
				// Cannot reach the server: leave the card in place rather than pretend.
				$button.prop('disabled', false);
				return;
			}

			$.ajax({
				type: 'post',
				dataType: 'json',
				url: latepoint_helper.ajaxurl,
				data: {
					action: 'latepoint_route_call',
					route_name: latepoint_helper.gift_card_remove_route,
					params: '',
					return_format: 'json'
				}
			}).done(function (response) {
				if (response && (response.status === 'success' || response.status === 'ok')) {
					$badge.slideUp(200, function () { $(this).remove(); });
					$('.gift-card-credit').remove();
					$(document).trigger('latepoint:giftCardRemoved');
				} else {
					$button.prop('disabled', false);
				}
			}).fail(function () {
				$button.prop('disabled', false);
			});
		},

		/** Simple HTML escaper to avoid XSS in the badge. */
		esc: function (str) {
			return $('<span>').text(str).html();
		}
	};

	// Boot on DOM ready.
	$(document).ready(function () { LPGiftCards.init(); });

	// Also re-init after LatePoint loads a new step (preserves badge on step transitions).
	$(document).on('latepoint:stepLoaded latepoint:init latepoint_step_loaded', function () {
		// init() binds only once (event delegation), so this is safe to repeat.
		LPGiftCards.init();
	});

})(jQuery);
