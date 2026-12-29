<?php
/*
* Author 	:	MagePeople Team
* Developer :   Ariful
* Version	:	1.0.0
*/

if ( ! defined( 'ABSPATH' ) ) {
    die;
} // Cannot access pages directly.

if ( ! class_exists( 'RBFW_BikeCarMd_Function' ) ) {
    class RBFW_BikeCarMd_Function {
        public function __construct(){
            add_action('wp_footer', array($this, 'rbfw_bike_car_md_frontend_scripts'));

            add_action('wp_ajax_rbfw_bikecarmd_ajax_price_calculation', array($this, 'rbfw_md_duration_price_calculation_ajax'));
            add_action('wp_ajax_nopriv_rbfw_bikecarmd_ajax_price_calculation', array($this,'rbfw_md_duration_price_calculation_ajax'));

            add_action('wp_ajax_rbfw_multi_items_ajax_price_calculation', array($this, 'rbfw_multi_items_ajax_price_calculation'));
            add_action('wp_ajax_nopriv_rbfw_multi_items_ajax_price_calculation', array($this,'rbfw_multi_items_ajax_price_calculation'));


            add_action('wp_ajax_rbfw_bikecarmd_ajax_min_max_and_offdays_info', array($this, 'rbfw_bikecarmd_ajax_min_max_and_offdays_info'));
            add_action('wp_ajax_nopriv_rbfw_bikecarmd_ajax_min_max_and_offdays_info', array($this,'rbfw_bikecarmd_ajax_min_max_and_offdays_info'));

            add_action('wp_ajax_rbfw_day_wise_sold_out_check', array($this, 'rbfw_day_wise_sold_out_check'));
            add_action('wp_ajax_nopriv_rbfw_day_wise_sold_out_check', array($this,'rbfw_day_wise_sold_out_check'));

            add_action('wp_ajax_rbfw_md_booked_windows', array($this, 'rbfw_md_booked_windows'));
            add_action('wp_ajax_nopriv_rbfw_md_booked_windows', array($this,'rbfw_md_booked_windows'));
        }

        /**
         * Stock and booked periods of a Multiple Day item, for the pick-up / return time
         * pickers (md_script.js rbfwMdApplyBookedTimes()).
         *
         * The time lists used to come from the schedule alone, so a time inside a booking
         * that took the last unit was still offered, and the customer only found out from
         * "No Items Available" after choosing both dates and times. The periods come from
         * rbfw_get_inventory_booked_windows(), the same rules the availability check uses.
         *
         * Only periods, quantities and the stock figure are returned — nothing about the
         * orders or customers behind them.
         */
        function rbfw_md_booked_windows(){
            check_ajax_referer( 'rbfw_bikecarmd_ajax_price_calculation_action', 'nonce' );

            $post_id   = rbfw_ajax_item_id( 'post_id' );
            $rent_type = get_post_meta( $post_id, 'rbfw_item_type', true );

            // Multiple Day style items only: resort, single day, appointment and
            // multiple items keep stock per room / slot / row.
            if ( in_array( $rent_type, array( 'resort', 'bike_car_sd', 'appointment', 'multiple_items' ), true ) ) {
                wp_send_json_success( array( 'stock' => 0, 'windows' => array() ) );
            }

            // Stock exactly as rbfw_get_multiple_date_available_qty() counts it.
            $stock = ( get_post_meta( $post_id, 'rbfw_enable_variations', true ) == 'yes' )
                ? (int) rbfw_get_variations_stock( $post_id )
                : (int) get_post_meta( $post_id, 'rbfw_item_stock_quantity', true );

            // Past periods cannot affect a future booking; keep the payload small.
            $from    = new DateTime( current_time( 'Y-m-d' ) . ' 00:00' );
            $windows = array();
            foreach ( rbfw_get_inventory_booked_windows( $post_id ) as $window ) {
                if ( $window['qty'] > 0 && $window['end'] >= $from ) {
                    $windows[] = array(
                        'start' => $window['start']->format( 'Y-m-d H:i' ),
                        'end'   => $window['end']->format( 'Y-m-d H:i' ),
                        'qty'   => (int) $window['qty'],
                    );
                }
            }

            wp_send_json_success( array( 'stock' => $stock, 'windows' => $windows ) );
        }



        public function rbfw_get_bikecarmd_service_array_reorder($product_id, $service_info){

            $main_array = [];

            if(!empty($service_info)){
                $service_info = array_column($service_info,'service_qty','service_name');
                $i = 0;
                foreach ($service_info as $key => $value):
                    $type = $key;
                    $qty = $value;
                    if($qty > 0){
                        $main_array[$i][$type] = $qty;
                    }

                    $i++;
                endforeach;
            }

            return $main_array;

        }

        function rbfw_day_wise_sold_out_check(){

            check_ajax_referer( 'rbfw_bikecarmd_ajax_price_calculation_action', 'nonce' );

            // The nonce only proves the request came from one of our own pages; it
            // says nothing about which item may be read. Authorise the ID itself,
            // otherwise anyone can page through unpublished listings' inventory.
            $post_id = rbfw_ajax_item_id( 'post_id' );
            $month   = isset( $_POST['month'] ) ? absint( wp_unslash( $_POST['month'] ) ) : 0;
            $year    = isset( $_POST['year'] ) ? absint( wp_unslash( $_POST['year'] ) ) : 0;

            if ( $month < 1 || $month > 12 || $year < 1970 || $year > 2100 ) {
                wp_send_json_error( array( 'message' => esc_html__( 'Invalid date requested.', 'booking-and-rental-manager-for-woocommerce' ) ), 400 );
            }

            $total_days_month = 30;
            if (function_exists('cal_days_in_month')) {
                $total_days_month = cal_days_in_month(CAL_GREGORIAN, $month, $year);
            }
            $day_wise_imventory = rbfw_day_wise_sold_out_check_by_month($post_id ,$year, $month , $total_days_month);

            $result = [];
            $stock  = [];

            foreach ( (array) $day_wise_imventory as $date => $value ) {
                if ($value == 0) {
                    $result[] = date('Y-m-d', strtotime($date));
                }
                if ( is_numeric( $value ) ) {
                    $stock[ date( 'Y-m-d', strtotime( $date ) ) ] = max( 0, (int) $value );
                }
            }

            // Calendars showing "N left" ask for the counts too. Only they get the object
            // shape; every other caller keeps the plain list of sold-out dates.
            if ( ! empty( $_POST['with_stock'] ) && rbfw_show_calendar_remaining_stock( $post_id ) ) {
                $result = array(
                    'sold_out' => $result,
                    'stock'    => $stock,
                );
            }

            echo wp_json_encode($result);
            wp_die();
        }



        function rbfw_md_duration_price_calculation_ajax(){

            /*if (!(isset($_POST['nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'rbfw_ajax_action'))) {
                return;
            }*/

            check_ajax_referer( 'rbfw_bikecarmd_ajax_price_calculation_action', 'nonce' );

            global $rbfw;
            $post_id = rbfw_ajax_item_id( 'post_id' );

            // Everything below works day by day, so the dates are checked and limited first.
            list( $start_date, $end_date ) = rbfw_ajax_date_range( 'pickup_date', 'dropoff_date' );
            $star_time = rbfw_ajax_clock( 'pickup_time' );
            $end_time  = rbfw_ajax_clock( 'dropoff_time' );

            $pickup_datetime = gmdate('Y-m-d H:i', strtotime($start_date . ' ' . $star_time));
            $dropoff_datetime = gmdate('Y-m-d H:i', strtotime($end_date . ' ' . $end_time));

            $item_quantity = isset($_POST['item_quantity']) ? absint($_POST['item_quantity']) : 0;

            /* "Bill base price per variation unit": the variation steppers replace the
               Quantity row, so the units rented are the sum of the chosen variation
               quantities. Same rule the add-to-cart builder applies, so the live total
               and the cart cannot disagree. */
            $variation_units_billed = 0;
            if ( isset( $_POST['rbfw_variation_qty'] ) && is_array( $_POST['rbfw_variation_qty'] ) && function_exists( 'rbfw_variations_multiply_base' ) && rbfw_variations_multiply_base( $post_id ) ) {
                $variation_units_billed = rbfw_variation_units( $post_id, wp_unslash( $_POST['rbfw_variation_qty'] ) );
                if ( $variation_units_billed > 0 ) {
                    $item_quantity = $variation_units_billed;
                }
            }

            // Price text for the summary notes: wc_price() markup flattened to "$6.00".
            $note_price = static function ( $amount ) {
                return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
            };

            // The posted service total is already price x service qty (x days); each
            // service has its own quantity, so it is not multiplied by the item quantity
            // (the cart charges it the same way).
            $rbfw_service_price = isset($_POST['rbfw_service_price']) ? floatval(sanitize_text_field(wp_unslash($_POST['rbfw_service_price']))) : 0;
            $rbfw_management_price = isset($_POST['rbfw_management_price'])?floatval(sanitize_text_field(wp_unslash($_POST['rbfw_management_price']))):0;

            $item_time_picker      = get_post_meta( $post_id, 'rbfw_enable_time_picker', true );
            $posted_time_slot      = isset( $_POST['rbfw_enable_time_slot'] ) ? sanitize_text_field( wp_unslash( $_POST['rbfw_enable_time_slot'] ) ) : '';
            $rbfw_enable_time_slot = ( 'yes' === $item_time_picker && 'no' !== $posted_time_slot ) ? 'yes' : 'no';

            /* Per-value variation surcharge for the live multi-day total. Priced
               against the booked duration units (months/weeks/days/hours) so a
               value charging per day bills per day; values with no per-duration
               price keep their single flat surcharge. Same call the add-to-cart
               path makes, so the preview and the cart cannot disagree. */
            $rbfw_variation_surcharge = 0.0;
            $variation_notes          = array();
            $variation_unit_prices    = array();
            if ( isset( $_POST['rbfw_variation_qty'] ) && is_array( $_POST['rbfw_variation_qty'] ) && function_exists( 'rbfw_get_variation_md_surcharge' ) ) {
                foreach ( wp_unslash( $_POST['rbfw_variation_qty'] ) as $field_id => $values ) {
                    if ( ! is_array( $values ) ) {
                        continue;
                    }
                    foreach ( $values as $value_name => $qty ) {
                        $value_name = sanitize_text_field( $value_name );
                        $qty        = (int) $qty;
                        if ( '' === $value_name || $qty <= 0 ) {
                            continue;
                        }
                        // Each value is priced once, however many rows of the request repeat it.
                        if ( ! isset( $variation_unit_prices[ $value_name ] ) ) {
                            $variation_unit_prices[ $value_name ] = rbfw_get_variation_md_surcharge( $post_id, $value_name, $pickup_datetime, $dropoff_datetime, $rbfw_enable_time_slot );
                        }
                        $unit_price                = $variation_unit_prices[ $value_name ];
                        $rbfw_variation_surcharge += $unit_price * $qty;
                        if ( $unit_price > 0 ) {
                            $variation_notes[] = sprintf(
                                /* translators: 1: variation value name, 2: quantity chosen, 3: price of one unit for the booked duration. */
                                __( '%1$s: %2$d × %3$s', 'booking-and-rental-manager-for-woocommerce' ),
                                $value_name,
                                $qty,
                                $note_price( $unit_price )
                            );
                        }
                    }
                }
            }

            $max_available_qty = rbfw_get_multiple_date_available_qty($post_id, $start_date, $end_date,'',$pickup_datetime,$dropoff_datetime,$rbfw_enable_time_slot);
            if ( ! is_array( $max_available_qty ) ) {
                $max_available_qty = array( 'remaining_stock' => 0, 'extra_service_instock' => array(), 'service_stock' => array(), 'variant_instock' => array() );
            }

            $duration_price_info = rbfw_md_duration_price_calculation($post_id,$pickup_datetime,$dropoff_datetime,$start_date,$end_date,$star_time,$end_time,$rbfw_enable_time_slot);


            //echo '<pre>';print_r($duration_price_info);echo '<pre>';exit;

            $duration_price_per_unit = $duration_price_info['duration_price'];
            // Use at least 1 unit for display so the Duration row always shows
            // a meaningful price after dates are picked (actual qty comes from the form).
            $effective_quantity    = max( 1, $item_quantity );
            $duration_price        = $duration_price_per_unit * $effective_quantity;
            $duration_price_display = $duration_price;

            // Shown beside "Duration Cost" only when the price really was multiplied by the variation units.
            $duration_note = '';
            if ( $variation_units_billed > 1 ) {
                $duration_note = sprintf(
                    /* translators: 1: number of units rented, 2: base price of one unit for the booked duration. */
                    _n( '(%1$d unit × %2$s each)', '(%1$d units × %2$s each)', $variation_units_billed, 'booking-and-rental-manager-for-woocommerce' ),
                    $variation_units_billed,
                    $note_price( $duration_price_per_unit )
                );
            }

            $total_days = $duration_price_info['total_days'];
            $service_cost = isset($_POST['rbfw_es_service_price'])?floatval(sanitize_text_field(wp_unslash($_POST['rbfw_es_service_price']))):0;
            /* The rental subtotal, WITHOUT management fees — the cart's definition. The
               fees are priced and added by md_script.js on top of total_price; folding the
               posted fee in here as well counted it twice in the total, and let the
               discount and a percentage deposit apply to it when the cart does not. */
            $sub_total_price = (float)$duration_price + (float)$service_cost + (float)$rbfw_service_price + (float)$rbfw_variation_surcharge;
            $security_deposit = rbfw_security_deposit($post_id,$sub_total_price,$item_quantity);

            $pricing_applied = isset( $duration_price_info['pricing_applied'] ) ? $duration_price_info['pricing_applied'] : 'No';

            $discount_amount = 0;
            $discount_number = 0;
            $discount_type = '';
            $discount_note = '';

            if(isset($duration_price_info['duration'])){
                $duration =  $duration_price_info['duration'];
            }else{
                $actual_days = $duration_price_info['actual_days'];
                $hours = $duration_price_info['hours'];
                $pricing_applied = $duration_price_info['pricing_applied'];

                if($rbfw_enable_time_slot=='no'){
                    $rbfw_count_extra_day_enable = $rbfw->get_option_trans('rbfw_count_extra_day_enable', 'rbfw_basic_gen_settings', 'on');
                    if($rbfw_count_extra_day_enable=='on'){
                        $actual_days = $actual_days + 1;
                    }
                    $hours = 0;
                }

                $duration = '';

                if ( $actual_days > 0 ) {
                    $duration .= $actual_days > 1 ? $actual_days.' '. (
                        ( $rbfw->get_option_trans( 'rbfw_text_days', 'rbfw_basic_translation_settings' ) && want_loco_translate() == 'no' )
                            ? esc_html( $rbfw->get_option_trans( 'rbfw_text_days', 'rbfw_basic_translation_settings' ) )
                            : esc_html__( 'Days', 'booking-and-rental-manager-for-woocommerce' )
                        ) . ' ' : $actual_days.' '. (
                        ( $rbfw->get_option_trans( 'rbfw_text_days', 'rbfw_basic_translation_settings' ) && want_loco_translate() == 'no' )
                            ? esc_html( $rbfw->get_option_trans( 'rbfw_text_days', 'rbfw_basic_translation_settings' ) )
                            : esc_html__( 'Day', 'booking-and-rental-manager-for-woocommerce' )
                        ) .' ';
                }
                if ( $hours > 0 ) {
                    $duration .= $hours > 1 ? $hours.' '.esc_html__('Hours','booking-and-rental-manager-for-woocommerce') : $hours.' '.esc_html__('Hour','booking-and-rental-manager-for-woocommerce');
                }

                if($actual_days == 0 && $hours == 0){
                    $actual_days = 1;
                    $duration .= $actual_days > 1 ? $actual_days.' '.esc_html__('Days','booking-and-rental-manager-for-woocommerce').' ' : $actual_days.' '.esc_html__('Day','booking-and-rental-manager-for-woocommerce').' ';
                }

            }

            if ( empty( trim( (string) $duration ) ) && ! empty( $total_days ) ) {
                $duration = $total_days . ' ' . (
                    $total_days > 1
                        ? ( ( $rbfw->get_option_trans( 'rbfw_text_days', 'rbfw_basic_translation_settings' ) && want_loco_translate() == 'no' )
                            ? esc_html( $rbfw->get_option_trans( 'rbfw_text_days', 'rbfw_basic_translation_settings' ) )
                            : esc_html__( 'Days', 'booking-and-rental-manager-for-woocommerce' ) )
                        : ( ( $rbfw->get_option_trans( 'rbfw_text_days', 'rbfw_basic_translation_settings' ) && want_loco_translate() == 'no' )
                            ? esc_html( $rbfw->get_option_trans( 'rbfw_text_days', 'rbfw_basic_translation_settings' ) )
                            : esc_html__( 'Day', 'booking-and-rental-manager-for-woocommerce' ) )
                );
            }

            if (is_plugin_active('booking-and-rental-manager-discount-over-x-days/rent-discount-over-x-days.php')){
                if(function_exists('rbfw_get_discount_array')){
                    $discount_arr = rbfw_get_discount_array($post_id, $total_days, $sub_total_price,$item_quantity);
                    $discount_amount = isset($discount_arr['discount_amount'])?$discount_arr['discount_amount']:0;
                    $discount_number = isset($discount_arr['discount_number'])?$discount_arr['discount_number']:0;
                    $discount_type = isset($discount_arr['discount_type'])?$discount_arr['discount_type']:0;
                    $discount_note = rbfw_discount_summary_note( (array) $discount_arr, $item_quantity );
                }
            }

            echo wp_json_encode( array(
                'duration_price' => $duration_price,
                'duration_price_html' => wc_price($duration_price_display),
                'duration_price_number' => $duration_price_display,
                'rbfw_service_price' => $rbfw_service_price,
                'rbfw_service_price_html' => wc_price($rbfw_service_price),
                'rbfw_management_price' => $rbfw_management_price,
                'rbfw_management_price_html' => wc_price($rbfw_management_price),
                'service_cost' => $service_cost+$rbfw_service_price,
                'service_cost_html' => wc_price($service_cost+$rbfw_service_price),
                'variation_price' => $rbfw_variation_surcharge,
                'variation_price_html' => wc_price($rbfw_variation_surcharge),
                'variation_note' => $variation_notes ? '(' . implode( '; ', $variation_notes ) . ')' : '',
                'duration_note' => $duration_note,
                'sub_total_price_html' => wc_price($sub_total_price),
                'discount' => $discount_amount,
                'discount_type' => $discount_type,
                'discount_number' => $discount_number,
                'discount_html' => wc_price((float)$discount_amount),
                'discount_note' => $discount_note,
                'security_deposit_desc' => $security_deposit['security_deposit_desc'],
                'security_deposit_amount' => $security_deposit['security_deposit_amount'],
                'total_price' => (float)$sub_total_price + (float)$security_deposit['security_deposit_amount'] - (float)$discount_amount,
                'total_price_html' => wc_price((float)$sub_total_price + (float)$security_deposit['security_deposit_amount'] -  (float)$discount_amount),
                'max_available_qty' => $max_available_qty,
                'total_days' => $total_days,
                'total_duration' => $duration,
                'ticket_item_quantity' => $item_quantity,
                'pricing_applied' => $pricing_applied,
            ));

            wp_die();
        }

        function rbfw_multi_items_ajax_price_calculation(){

            /*if (!(isset($_POST['nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'rbfw_ajax_action'))) {
                return;
            }*/
            check_ajax_referer( 'rbfw_multi_items_ajax_price_calculation_action', 'nonce' );

            $post_id = rbfw_ajax_item_id( 'post_id' );

            // This form posts the date as it is displayed, so it is read once and kept as Y-m-d.
            $start_date    = rbfw_ajax_date_text( 'pickup_date' );
            $start_date_ts = '' !== $start_date ? strtotime( $start_date ) : false;
            if ( false === $start_date_ts ) {
                rbfw_ajax_bad_dates();
            }
            $start_date = gmdate( 'Y-m-d', $start_date_ts );
            $start_time = rbfw_ajax_clock( 'pickup_time' );

            $pickup_datetime = gmdate('Y-m-d H:i', strtotime($start_date . ' ' . $start_time));
            $durationQty = isset($_POST['durationQty'])?absint(wp_unslash($_POST['durationQty'])):0;
            $durationType = isset($_POST['durationType'])?sanitize_text_field(wp_unslash($_POST['durationType'])):'';
            /*
             * Pluralising by appending a literal "s" to an already-translated word
             * produced nonsense in every non-English locale ("Diena" -> "Dienas") and
             * hard-coded English plural rules. _n() lets each locale pick the right
             * form; see rbfw_format_duration_unit() in inc/rbfw_functions.php.
             */
            $durationUnit         = ( 'hourly' === $durationType ? 'hour' : ( 'daily' === $durationType ? 'day' : ( 'weekly' === $durationType ? 'week' : 'month' ) ) );
            $durationType_display = rbfw_format_duration_unit( $durationUnit, $durationQty );

            $start_date_time = new DateTime($start_date.' '.$start_time);
            $total_hours = ($durationType == 'hourly' ? $durationQty : ($durationType == 'daily' ? $durationQty * 24 : ($durationType == 'weekly' ? $durationQty * 24 * 7 : $durationQty * 24 * 30)));
            if ( $total_hours / 24 > rbfw_max_booking_range_days() ) {
                rbfw_ajax_bad_dates( rbfw_booking_range_message() );
            }
            $formatted_start_date = $start_date_time->format('Y-m-d');
            $start_date_time->modify("+$total_hours hours");
            $end_date = $start_date_time->format('Y-m-d');
            $end_time = $start_date_time->format('H:i:s');

            $dropoff_datetime = gmdate('Y-m-d H:i', strtotime($end_date . ' ' . $end_time));

            // Create DateTime objects
            $pickup = new DateTime($pickup_datetime);
            $dropoff = new DateTime($dropoff_datetime);
            $interval = $pickup->diff($dropoff);
            $total_days = $interval->days;

            if(!$total_days){
                $total_days = 1;
            }

            $rbfw_multi_item_price = isset($_POST['rbfw_duration_price'])?floatval(sanitize_text_field(wp_unslash($_POST['rbfw_duration_price']))):'';
            $rbfw_service_category_price = isset($_POST['rbfw_service_category_price'])?floatval(sanitize_text_field(wp_unslash($_POST['rbfw_service_category_price']))):'';

            $item_time_picker      = get_post_meta( $post_id, 'rbfw_enable_time_picker', true );
            $posted_time_slot      = isset( $_POST['rbfw_enable_time_slot'] ) ? sanitize_text_field( wp_unslash( $_POST['rbfw_enable_time_slot'] ) ) : '';
            $rbfw_enable_time_slot = ( 'yes' === $item_time_picker && 'no' !== $posted_time_slot ) ? 'yes' : 'no';

            $max_available_qty = rbfw_get_multi_items_available_qty($post_id, $start_date, $end_date,'',$pickup_datetime,$dropoff_datetime,$rbfw_enable_time_slot);

            $deposit_quantity = isset( $_POST['deposit_quantity'] ) ? absint( wp_unslash( $_POST['deposit_quantity'] ) ) : 0;
            $security_deposit = rbfw_security_deposit($post_id,$rbfw_multi_item_price,$deposit_quantity);

            /* Discount Over X Days: same tier, base (items + add-ons) and per-booking
               fixed amount the cart applies (RBFW_Woocommerce, multiple_items). */
            $rental_subtotal = (float) $rbfw_multi_item_price + (float) $rbfw_service_category_price;
            $discount_arr    = rbfw_booking_discount( $post_id, $total_days, $rental_subtotal, 1 );
            $discount_amount = ! empty( $discount_arr ) ? (float) $discount_arr['discount_amount'] : 0;

            /* Per-item rates for the chosen duration/pick-up date (MDS takes precedence
               over Seasonal Pricing, then falls back to the item's base rate), keyed
               like the form's data-mi-key, so the form re-prices with what the cart
               will charge. */
            $mi_prices     = array();
            $stored_items  = get_post_meta( $post_id, 'multiple_items_info', true );
            $mds_prices    = rbfw_mi_mds_prices( $post_id, $total_days );
            $season_prices = rbfw_mi_seasonal_prices( $post_id, $start_date );
            if ( is_array( $stored_items ) ) {
                foreach ( $stored_items as $mi_key => $stored_item ) {
                    $item_name = isset( $stored_item['item_name'] ) ? (string) $stored_item['item_name'] : '';
                    foreach ( array( 'hourly', 'daily', 'weekly', 'monthly' ) as $type ) {
                        $key = $type . '_price';
                        if ( isset( $mds_prices[ $item_name ][ $key ] ) ) {
                            $mi_prices[ $mi_key ][ $type ] = $mds_prices[ $item_name ][ $key ];
                        } elseif ( isset( $season_prices[ $item_name ][ $key ] ) ) {
                            $mi_prices[ $mi_key ][ $type ] = $season_prices[ $item_name ][ $key ];
                        } else {
                            $mi_prices[ $mi_key ][ $type ] = isset( $stored_item[ $key ] ) ? (float) $stored_item[ $key ] : 0;
                        }
                    }
                }
            }

            echo wp_json_encode( array(
                'duration_price' => '',
                'duration_price_html' => '',
                'duration_price_number' => '',
                'rbfw_service_price' => $rbfw_multi_item_price,
                'rbfw_service_price_html' => wc_price($rbfw_multi_item_price),
                'service_cost' => 0,
                'service_cost_html' => wc_price(0),
                'sub_total_price_html' => wc_price($rental_subtotal),
                'discount' => $discount_amount,
                'discount_html' => wc_price($discount_amount),
                'discount_type' => ! empty( $discount_arr ) ? $discount_arr['discount_type'] : '',
                'discount_number' => ! empty( $discount_arr ) ? (float) $discount_arr['discount_number'] : 0,
                'discount_note' => ! empty( $discount_arr ) ? rbfw_discount_summary_note( $discount_arr, 1 ) : '',
                'mi_prices' => $mi_prices,
                'security_deposit_desc' => $security_deposit['security_deposit_desc'],
                'security_deposit_amount' => $security_deposit['security_deposit_amount'],
                // Includes the add-ons: the form adds only the fees on top of this.
                'total_price' => $rental_subtotal - $discount_amount + (float)$security_deposit['security_deposit_amount'],
                'total_price_html' => wc_price($rental_subtotal - $discount_amount + (float)$security_deposit['security_deposit_amount']),
                'max_available_qty' => $max_available_qty,
                'total_days' => $total_days,
                'total_duration' => $durationType_display, // Already carries the count, e.g. "3 days".
                'start_date' => date_i18n( 'M j', strtotime( $formatted_start_date ) ),
                'end_date' => date_i18n( 'M j', strtotime( $end_date ) ),
                'ticket_item_quantity' => '',
                'pricing_applied' => '',
            ));

            wp_die();
        }




        function rbfw_bikecarmd_ajax_min_max_and_offdays_info(){

           /* if (!(isset($_POST['nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'rbfw_ajax_action'))) {
                return;
            }*/
            check_ajax_referer( 'rbfw_bikecarmd_ajax_min_max_and_offdays_info_action', 'nonce' );

            $post_id = rbfw_ajax_item_id( 'post_id' );

            $rbfw_minimum_booking_day = 0;
            $rbfw_maximum_booking_day = 0;
            $rbfw_datewise_minmax     = array();
            if(rbfw_check_min_max_booking_day_active($post_id)){
                $rbfw_minimum_booking_day = (int)get_post_meta($post_id, 'rbfw_minimum_booking_day', true);
                if(get_post_meta($post_id, 'rbfw_maximum_booking_day', true)){
                    $rbfw_maximum_booking_day = '+'.get_post_meta($post_id, 'rbfw_maximum_booking_day', true).'d';
                }
                // Date-wise overrides applied on the front end based on the selected
                // pick-up date: the Min/Max addon's own rows plus anything other
                // addons contribute via rbfw_datewise_minmax_ranges.
                $rbfw_datewise_minmax = rbfw_get_datewise_minmax_ranges($post_id);
            }

            echo wp_json_encode( array(
                'rbfw_minimum_booking_day' => $rbfw_minimum_booking_day,
                'rbfw_maximum_booking_day' => $rbfw_maximum_booking_day,
                'rbfw_off_days' => rbfw_off_days($post_id),
                'rbfw_offday_range' => rbfw_off_dates($post_id),
                'rbfw_datewise_minmax' => $rbfw_datewise_minmax,

            ));

            wp_die();
        }





        public function rbfw_bike_car_md_frontend_scripts($rbfw_post_id){

            global $post;
            $post_id = !empty($post->ID) ? $post->ID : '';
            if(!empty($rbfw_post_id)){
                $post_id = $rbfw_post_id;
            }
            if(empty($post_id)){
                return;
            }
            $rent_type = get_post_meta($post_id, 'rbfw_item_type', true);
            if(($rent_type != 'bike_car_md') && ($rent_type != 'dress') && ($rent_type != 'equipment') && ($rent_type != 'others') && ( is_a( $post, 'WP_Post' ) && ! has_shortcode( $post->post_content, 'rent-add-to-cart') ) ):
                return;
            endif;
            $rbfw_enable_start_end_date  = get_post_meta( $post_id, 'rbfw_enable_start_end_date', true ) ? get_post_meta( $post_id, 'rbfw_enable_start_end_date', true ) : 'yes';

        }

        public function rbfw_bikecarmd_ticket_info($product_id, $rbfw_start_datetime = null, $rbfw_end_datetime = null, $pickup_point = null, $dropoff_point = null, $rbfw_service_info = array(), $duration_cost = null, $service_cost = null, $ticket_total_price = null, $item_quantity = null, $start_date = null,$end_date = null,$start_time = null,$end_time = null, $variation_info = array(), $discount_type = null, $discount_amount = null, $rbfw_regf_info = array()){
            global $rbfw;

            if(!empty($product_id)):

                $title = get_the_title($product_id);
                $main_array = array();
                $rbfw_rent_type 		= get_post_meta( $product_id, 'rbfw_item_type', true );
                $rbfw_extra_service_data = get_post_meta( $product_id, 'rbfw_extra_service_data', true ) ? get_post_meta( $product_id, 'rbfw_extra_service_data', true ) : '';
                if(! empty($rbfw_extra_service_data)):
                    $extra_services = array_column($rbfw_extra_service_data,'service_price','service_name');
                else:
                    $extra_services = array();
                endif;

                $rbfw_enable_extra_service_qty = get_post_meta( $product_id, 'rbfw_enable_extra_service_qty', true ) ? get_post_meta( $product_id, 'rbfw_enable_extra_service_qty', true ) : 'no';

                /* Start Tax Calculations */
                $percent = 0;

                /* End Tax Calculations */

                $main_array[0]['ticket_name'] = $title;
                $main_array[0]['ticket_price'] = $ticket_total_price;
                $main_array[0]['ticket_qty'] = 1;
                $main_array[0]['rbfw_start_date'] = $start_date;
                $main_array[0]['rbfw_start_time'] = $start_time;
                $main_array[0]['rbfw_end_date'] = $end_date;
                $main_array[0]['rbfw_end_time'] = $end_time;
                $main_array[0]['rbfw_start_datetime'] = $rbfw_start_datetime;
                $main_array[0]['rbfw_end_datetime'] = $rbfw_end_datetime;
                $main_array[0]['rbfw_pickup_point'] = $pickup_point;
                $main_array[0]['rbfw_dropoff_point'] = $dropoff_point;
                $main_array[0]['rbfw_service_info'] = [];
                $main_array[0]['rbfw_item_quantity'] = $item_quantity;
                $main_array[0]['rbfw_rent_type'] = $rbfw_rent_type;
                $main_array[0]['rbfw_id'] = $product_id;
                $main_array[0]['rbfw_variation_info'] = [];

                if(!empty($rbfw_service_info)){
                    foreach ($rbfw_service_info as $key => $value):
                        $service_name = $key; //Service name
                        if(array_key_exists($service_name, $extra_services)){ // if Service name exist in array

                            if($item_quantity > 1 && $value == 1 && $rbfw_enable_extra_service_qty != 'yes'){
                                $value = $item_quantity;
                            }

                            $main_array[0]['rbfw_service_info'][$service_name] = $value; // name = quantity
                        }
                    endforeach;
                }

                if(!empty($variation_info)){
                    $c = 0;
                    foreach ($variation_info as $key => $value):

                        $main_array[0]['rbfw_variation_info'][$c]['field_id'] = $value['field_id'] ?? '';
                        $main_array[0]['rbfw_variation_info'][$c]['field_label'] = $value['field_label'] ?? '';
                        $main_array[0]['rbfw_variation_info'][$c]['field_value'] = $value['field_value'] ?? '';
                        // Per-value qty steppers: carry the selected qty + per-value surcharge
                        // through to the order/email display and stock decrement.
                        $main_array[0]['rbfw_variation_info'][$c]['qty'] = isset( $value['qty'] ) ? (int) $value['qty'] : 0;
                        $main_array[0]['rbfw_variation_info'][$c]['price'] = isset( $value['price'] ) ? (float) $value['price'] : 0;
                        $c++;
                    endforeach;
                }

                $main_array[0]['rbfw_mps_tax'] = $percent;
                $main_array[0]['duration_cost'] = $duration_cost;
                $main_array[0]['service_cost'] = $service_cost;
                $main_array[0]['discount_type'] = $discount_type;
                $main_array[0]['discount_amount'] = $discount_amount;
                $main_array[0]['rbfw_regf_info'] = $rbfw_regf_info;
                $main_array[0]['rbfw_regf_attendees'] = ( isset( $GLOBALS['rbfw_regf_attendees'] ) && ! empty( $GLOBALS['rbfw_regf_attendees'] ) ) ? $GLOBALS['rbfw_regf_attendees'] : ( ! empty( $rbfw_regf_info ) ? array( $rbfw_regf_info ) : array() );

                return $main_array;

            else:
                return false;
            endif;
        }

        public function rbfw_get_bikecarmd_service_info($product_id, $service_info){
            $service_price = 0;
            $main_array = [];

            $rbfw_extra_service_data = get_post_meta( $product_id, 'rbfw_extra_service_data', true ) ? get_post_meta( $product_id, 'rbfw_extra_service_data', true ) : array();

            if(! empty($rbfw_extra_service_data)):
                $extra_services = array_column($rbfw_extra_service_data,'service_price','service_name');
                $extra_service_qty = array_column($rbfw_extra_service_data,'service_qty','service_name');
            else:
                $extra_services = array();
            endif;

            if(!empty($service_info)){

                foreach ($service_info as $key => $value) {
                    $service_name = $key; //Type1
                    if($value > 0){
                        if(array_key_exists($service_name, $extra_services)){ // if Type1 exist in array
                            $service_price += (float)$extra_services[$service_name] * (float)$value;// addup price
                            $main_array[$service_name] = '('.wc_price($extra_services[$service_name]) .' x '. (float)$value.') = '.wc_price((float)$extra_services[$service_name] * (float)$value); // type = quantity
                        }
                    }
                }
            }


            return $main_array;
        }
    }
    new RBFW_BikeCarMd_Function();
}
