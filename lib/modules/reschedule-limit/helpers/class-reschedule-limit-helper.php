<?php
/**
 * Limit how many times a customer can reschedule a booking.
 *
 * LatePoint decides whether the Reschedule button and the reschedule request are allowed in
 * OsCustomerHelper::can_reschedule_booking(), which has one filter that carries no booking:
 * latepoint_is_feature_reschedule_available. When that filter runs from inside
 * can_reschedule_booking() we read the booking from the calling frame, so one check hides the
 * button and also refuses a hand-made request. Anywhere else the filter is left alone.
 *
 * Only reschedules made by the customer count. A change made in the admin, or through an
 * agent's manage link, is never counted and never blocked.
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('OsPlusRescheduleLimitHelper')):

    class OsPlusRescheduleLimitHelper
    {
        const SETTING = 'lpplus_max_reschedules';
        const META = 'lpplus_reschedule_count';

        public static function init_hooks()
        {
            add_filter('latepoint_customer_reschedule_settings', array(__CLASS__, 'add_setting'), 20, 1);
            add_filter('latepoint_is_feature_reschedule_available', array(__CLASS__, 'filter_available'), 20, 1);
            add_action('latepoint_booking_updated', array(__CLASS__, 'count_reschedule'), 20, 2);
        }

        /** 0 means no limit. */
        public static function get_limit()
        {
            return max(0, min(99, (int) OsSettingsHelper::get_settings_value(self::SETTING, 0)));
        }

        public static function get_count($booking)
        {
            if (!is_object($booking) || empty($booking->id)) {
                return 0;
            }
            return max(0, (int) $booking->get_meta_by_key(self::META, 0));
        }

        public static function limit_reached($booking)
        {
            $limit = self::get_limit();
            return $limit > 0 && self::get_count($booking) >= $limit;
        }

        /**
         * Add the number field below LatePoint's own reschedule settings (only shown when
         * LatePoint itself offers rescheduling).
         */
        public static function add_setting($html)
        {
            if (!apply_filters('latepoint_is_feature_reschedule_available', false)) {
                return $html;
            }
            ob_start();
            ?>
            <div class="os-mb-2">
                <?php
                echo OsFormHelper::text_field(
                    'settings[' . self::SETTING . ']',
                    __('Most times a customer can reschedule one booking (0 = no limit)', 'latepoint-plus'),
                    self::get_limit(),
                    array('type' => 'number', 'min' => 0, 'max' => 99, 'theme' => 'simple')
                );
                ?>
                <p class="description"><?php esc_html_e('After that, the customer can only cancel. Changes you make in the admin are not counted.', 'latepoint-plus'); ?></p>
            </div>
            <?php
            return $html . ob_get_clean();
        }

        /**
         * Runs inside can_reschedule_booking(): say "not available" for a booking at its limit.
         */
        public static function filter_available($available)
        {
            if (!$available || self::get_limit() < 1) {
                return $available;
            }
            $booking = self::booking_from_caller();
            if ($booking && self::limit_reached($booking)) {
                return false;
            }
            return $available;
        }

        /** The booking passed to OsCustomerHelper::can_reschedule_booking(), if that is who is asking. */
        private static function booking_from_caller()
        {
            $trace = debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 8); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
            foreach ($trace as $frame) {
                if (isset($frame['function'], $frame['class']) && 'can_reschedule_booking' === $frame['function'] && 'OsCustomerHelper' === $frame['class']) {
                    if (!empty($frame['args'][0]) && is_object($frame['args'][0])) {
                        return $frame['args'][0];
                    }
                    return null;
                }
            }
            return null;
        }

        /**
         * Count a reschedule the customer made.
         *
         * @param OsBookingModel $booking     Booking after the change.
         * @param OsBookingModel $old_booking Booking before the change.
         */
        public static function count_reschedule($booking, $old_booking = null)
        {
            if (!is_object($booking) || !is_object($old_booking) || empty($booking->id)) {
                return;
            }
            $moved = (string) $booking->start_date !== (string) $old_booking->start_date
                || (string) $booking->start_time !== (string) $old_booking->start_time;
            if (!$moved) {
                return;
            }

            $route = (string) OsRouterHelper::get_request_param('route_name', '');
            $key = (string) OsRouterHelper::get_request_param('key', '');
            if (!self::is_customer_reschedule($route, $key)) {
                return;
            }

            $booking->save_meta_by_key(self::META, self::get_count($booking) + 1);
        }

        /**
         * Is this request a customer rescheduling (from their account or from their manage link)?
         */
        public static function is_customer_reschedule($route, $key = '')
        {
            if ('customer_cabinet__process_reschedule_request' === $route) {
                return true;
            }
            if ('manage_booking_by_key__process_reschedule_request' === $route && '' !== $key) {
                $data = OsBookingHelper::get_booking_id_and_manage_ability_by_key($key);
                return is_array($data) && isset($data['for']) && 'customer' === $data['for'];
            }
            return false;
        }
    }

endif;
