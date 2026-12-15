<?php
/**
 * UI Updates Helper
 * 
 * Helper class for UI enhancement functions
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('OsPlusUiUpdatesHelper')):

    class OsPlusUiUpdatesHelper
    {
        /**
         * Add appointment status pill styles to customer booking list
         * 
         * @param OsCustomerModel $customer
         */
        public static function add_appointment_status_styles($customer)
        {
            // Ensure LatePoint classes are available
            if (!class_exists('OsBookingModel') || !class_exists('OsBookingHelper')) {
                return;
            }

            $bookings = $customer->get_bookings(false, true);

            if (!$bookings) {
                return;
            }

            // Define status colors matching LatePoint's design language (os-column-status from _tables.scss)
            $status_styles = [
                'approved' => [
                    'bg' => '#e5fff3',
                    'border' => '#33cb8e',
                    'text' => '#0b7b57'
                ],
                'pending' => [
                    'bg' => '#fff0c0',
                    'border' => '#cea92d',
                    'text' => '#8c5208'
                ],
                'payment_pending' => [
                    'bg' => '#eaecff',
                    'border' => '#454df1',
                    'text' => '#4441ad'
                ],
                'cancelled' => [
                    'bg' => '#ffd3d3',
                    'border' => '#dc4646',
                    'text' => '#7e1010'
                ],
                'default' => [
                    'bg' => '#f4f4f5',
                    'border' => '#d5d9de',
                    'text' => '#555'
                ]
            ];

            // Map constants to keys
            $status_map = [];
            if (defined('LATEPOINT_BOOKING_STATUS_APPROVED'))
                $status_map[LATEPOINT_BOOKING_STATUS_APPROVED] = 'approved';
            if (defined('LATEPOINT_BOOKING_STATUS_PENDING'))
                $status_map[LATEPOINT_BOOKING_STATUS_PENDING] = 'pending';
            if (defined('LATEPOINT_BOOKING_STATUS_PAYMENT_PENDING'))
                $status_map[LATEPOINT_BOOKING_STATUS_PAYMENT_PENDING] = 'payment_pending';
            if (defined('LATEPOINT_BOOKING_STATUS_CANCELLED'))
                $status_map[LATEPOINT_BOOKING_STATUS_CANCELLED] = 'cancelled';

            echo '<style>
                /* Ensure proper positioning context */
                .order-item .oi-info {
                    position: relative;
                    padding-right: 90px; /* Make space for the status pill */
                }
            ';

            foreach ($bookings as $booking) {
                $status = $booking->status;
                $nice_status = $booking->get_nice_status();

                $style_key = isset($status_map[$status]) ? $status_map[$status] : 'default';
                $style = isset($status_styles[$style_key]) ? $status_styles[$style_key] : $status_styles['default'];

                $booking_id = (int) $booking->id;

                ?>
                /* Target both exact match and match with parameters following */
                .order-item[data-os-params="booking_id=<?php echo $booking_id; ?>"] .oi-info::after,
                .order-item[data-os-params^="booking_id=<?php echo $booking_id; ?>&"] .oi-info::after {
                content: "<?php echo esc_html($nice_status); ?>";
                position: absolute;
                top: -2px; /* Slight adjustment to align with text */
                right: 0;

                /* LatePoint "Pill" Design Language */
                display: block;
                font-size: 10px;
                font-weight: 700;
                text-transform: uppercase;
                line-height: 1;
                padding: 4px 8px;
                border-radius: 4px;

                background-color: <?php echo $style['bg']; ?>;
                border: 1px solid <?php echo $style['border']; ?>;
                color: <?php echo $style['text']; ?>;
                box-shadow: 0 1px 2px rgba(0,0,0,0.05);
                }
                <?php
            }
            echo '</style>';
        }
    }

endif;
