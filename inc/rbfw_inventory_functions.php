<?php

add_action('wp_ajax_rbfw_get_stock_details', 'rbfw_get_stock_details');
add_action('wp_ajax_rbfw_get_stock_by_filter', 'rbfw_get_stock_by_filter');
add_action('wp_ajax_rbfw_get_stock_edit_form', 'rbfw_get_stock_edit_form');
add_action('wp_ajax_rbfw_update_inventory_stock', 'rbfw_update_inventory_stock');


function rbfw_add_order_meta_data($meta_data = array(), $ticket_info = array()) {

    $title = $meta_data['rbfw_billing_name'];
    $cpt_name = 'rbfw_order_meta';

        $wc_order_id = intval($meta_data['rbfw_order_id']);
        $ticket_info = $meta_data['rbfw_ticket_info'];
        // Order API, not postmeta: under HPOS the order is not in postmeta at all, so the
        // old _order_tax read returned nothing and no booking ever recorded its tax.
        $order_tax = rbfw_wc_order_tax_total($wc_order_id);
        $wc_order = function_exists('wc_get_order') ? wc_get_order($wc_order_id) : false;
        $total_cost = $wc_order ? $wc_order->get_total() : get_post_meta($wc_order_id, '_order_total', true);
        $rbfw_link_order_id = get_post_meta($wc_order_id, '_rbfw_link_order_id', true);
        $rbfw_pin = get_post_meta($rbfw_link_order_id, 'rbfw_pin', true);

        /* If Order not exist, create the order */
        $args = array(
            'post_title' => $title,
            'post_content' => '',
            'post_status' => 'publish',
            'post_type' => $cpt_name
        );
        $post_id = wp_insert_post($args);
        if (sizeof($meta_data) > 0) {
            foreach ($meta_data as $key => $value) {
                if($key != 'rbfw_ticket_info'){
                    update_post_meta($post_id, $key, $value);
                }
            }
            if(!empty($ticket_info)){
                foreach ($ticket_info as $key =>$item) {
                    $rbfw_id = $item['rbfw_id'];
                    foreach ($item as $key => $value) {
                        if ($key == 'rbfw_start_date' || $key == 'rbfw_end_date') {
                            $value = gmdate('Y-m-d', strtotime($value));
                        }
                        if ($key == 'rbfw_start_datetime' || $key == 'rbfw_end_datetime') {
                            $value = gmdate('Y-m-d h:i A', strtotime($value));
                        }
                        update_post_meta($post_id, $key, $value);
                    }
                    rbfw_create_inventory_meta($item, $rbfw_id, $wc_order_id);
                }
            }
            wp_update_post(array('ID' => $post_id, 'post_title' => '#'.$wc_order_id.' '.$title));
        }

        update_post_meta($post_id, 'rbfw_pin', $rbfw_pin);

        // Written unconditionally: guarding on non-empty left a stale figure behind when an
        // order's tax was later removed.
        update_post_meta($post_id, 'rbfw_order_tax', $order_tax);

        update_post_meta($post_id, 'rbfw_ticket_total_price', $total_cost);
        update_post_meta($post_id, 'rbfw_link_order_id', $wc_order_id);
        /* End */

        rbfw_update_inventory( $wc_order_id, 'processing');


    return $post_id;
}


function rbfw_create_inventory_meta($ticket_info, $rbfw_id, $order_id, $order_status = null){

    global $rbfw;
    $rbfw_item_type = !empty(get_post_meta($rbfw_id, 'rbfw_item_type', true)) ? get_post_meta($rbfw_id, 'rbfw_item_type', true) : '';
    $rbfw_inventory_info = !empty(get_post_meta($rbfw_id, 'rbfw_inventory', true)) ? get_post_meta($rbfw_id, 'rbfw_inventory', true) : [];

    if(!is_array($rbfw_inventory_info)){
        $rbfw_inventory_info = [];
    }

    // When an explicit status is supplied (native/standalone booking) use it; otherwise
    // resolve it from the WooCommerce order. This lets the inventory writer be reused
    // without WooCommerce.
    if ( $order_status !== null ) {
        $rbfw_order_status = $order_status;
    } else {
        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return false;
        }
        $rbfw_order_status = $order->get_status();
    }

    $start_date = !empty($ticket_info['rbfw_start_date']) ? $ticket_info['rbfw_start_date'] : '';
    $end_date = !empty($ticket_info['rbfw_end_date']) ? $ticket_info['rbfw_end_date'] : '';
    $start_time = !empty($ticket_info['rbfw_start_time']) ? $ticket_info['rbfw_start_time'] : '';
    $end_time = !empty($ticket_info['rbfw_end_time']) ? $ticket_info['rbfw_end_time'] : '';

    $rbfw_item_quantity = !empty($ticket_info['rbfw_item_quantity']) ? $ticket_info['rbfw_item_quantity'] : 0;
    $rbfw_type_info = !empty($ticket_info['rbfw_type_info']) ? $ticket_info['rbfw_type_info'] : [];
    $rbfw_variation_info = !empty($ticket_info['rbfw_variation_info']) ? $ticket_info['rbfw_variation_info'] : [];

    $rbfw_service_info = !empty($ticket_info['rbfw_service_info']) ? $ticket_info['rbfw_service_info'] : [];
    $rbfw_service_infos = !empty($ticket_info['rbfw_service_infos']) ? $ticket_info['rbfw_service_infos'] : [];


    if($rbfw_item_type == 'multiple_items'){
        $rbfw_service_info = !empty($ticket_info['multiple_items_info']) ? $ticket_info['multiple_items_info'] : [];
        $rbfw_service_infos = !empty($ticket_info['rbfw_category_wise_info']) ? $ticket_info['rbfw_category_wise_info'] : [];
    }

    $date_range = [];





    if( ($rbfw_item_type == 'bike_car_md') || ($rbfw_item_type == 'dress') || ($rbfw_item_type == 'equipment') || ($rbfw_item_type == 'others') ){

        // Start: Date Time Calculation
        $start_datetime  = gmdate( 'Y-m-d H:i', strtotime( $start_date . ' ' . $start_time ) );
        $end_datetime = gmdate( 'Y-m-d H:i', strtotime( $end_date . ' ' . $end_time ) );
        $start_datetime  = new DateTime( $start_datetime );
        $end_datetime = new DateTime( $end_datetime );

        $diff = date_diff( $start_datetime, $end_datetime );
        $days = 0;
        $hours = 0;

        $start_date = strtotime($start_date);
        $end_date = strtotime($end_date);

        if ( $diff ) {
            $days    = $diff->days;
            $hours   += $diff->h;



            if ( ($hours > 0)  || ($start_time == '' && $end_time == '') ) {

                $rbfw_count_extra_day_enable = $rbfw->get_option_trans('rbfw_count_extra_day_enable', 'rbfw_basic_gen_settings', 'on');

                if($rbfw_count_extra_day_enable=='on'){
                    for ($currentDate = $start_date; $currentDate <= $end_date; $currentDate += (86400)) {
                        $date = gmdate('d-m-Y', $currentDate);
                        $date_range[] = $date;
                    }
                }else{
                    for ($currentDate = $start_date; $currentDate < $end_date; $currentDate += (86400)) {
                        $date = gmdate('d-m-Y', $currentDate);
                        $date_range[] = $date;
                    }
                }
            } else {

                for ($currentDate = $start_date; $currentDate <= $end_date; $currentDate += (86400)) {
                    $date = gmdate('d-m-Y', $currentDate);
                    $date_range[] = $date;
                }
            }
        }
        // End: Date Time Calculation

    } elseif($rbfw_item_type=='bike_car_sd'){
        $start_date = strtotime($start_date);
        $end_date = strtotime($end_date);
        for ($currentDate = $start_date; $currentDate <= $end_date; $currentDate += (86400)) {
            $date = gmdate('d-m-Y', $currentDate);
            $date_range[] = $date;
        }
    } else{

        $start_date = strtotime($start_date);
        $end_date = strtotime($end_date);
        for ($currentDate = $start_date; $currentDate <= $end_date; $currentDate += (86400)) {
            $date = gmdate('d-m-Y', $currentDate);
            $date_range[] = $date;
        }
    }


    $order_array = [];

    $order_array['rbfw_start_date_ymd'] = !empty($ticket_info['rbfw_start_date']) ? $ticket_info['rbfw_start_date'] : '';
    $order_array['rbfw_end_date_ymd'] = !empty($ticket_info['rbfw_end_date']) ? $ticket_info['rbfw_end_date'] : '';
    $order_array['rbfw_start_time_24'] = !empty($ticket_info['rbfw_start_time']) ? $ticket_info['rbfw_start_time'] : '';
    $order_array['rbfw_end_time_24'] = !empty($ticket_info['rbfw_end_time']) ? $ticket_info['rbfw_end_time'] : '';


    $order_array['booked_dates'] = $date_range;
    $order_array['rbfw_start_time'] = $start_time;
    $order_array['rbfw_end_time'] = $end_time;

    $order_array['rbfw_type_info'] = $rbfw_type_info;
    $order_array['rbfw_variation_info'] = $rbfw_variation_info;
    $order_array['rbfw_service_info'] = $rbfw_service_info;
    $order_array['rbfw_service_infos'] = $rbfw_service_infos;
    $order_array['rbfw_item_quantity'] = $rbfw_item_quantity;
    $order_array['rbfw_order_status'] = $rbfw_order_status;
    /* Pickup location — lets rbfw_location_sold_qty() track location-wise stock. */
    $order_array['rbfw_pickup_point'] = !empty($ticket_info['rbfw_pickup_point']) ? $ticket_info['rbfw_pickup_point'] : '';

    $rbfw_inventory_info[$order_id] = $order_array;


    update_post_meta($rbfw_id, 'rbfw_inventory', $rbfw_inventory_info);

    return true;
}


function rbfw_update_inventory($order_id, $current_status = null) {



    // Retrieve the WooCommerce order object.
    $order = wc_get_order($order_id);

    if (!$order) {
        return; // Exit if the order doesn't exist.
    }

    // Loop through each item in the order.
    foreach ($order->get_items() as $item_id => $item) {
        // Get the custom meta '_rbfw_id' for the order item.
        $rbfw_id = $item->get_meta('_rbfw_id', true);

        if ($rbfw_id) {
            // Retrieve the inventory data for the associated product.
            $inventory = get_post_meta($rbfw_id, 'rbfw_inventory', true);

            // Check if the inventory exists and contains the order ID.
            if (!empty($inventory) && is_array($inventory) && array_key_exists($order_id, $inventory)) {
                // Update the order status in the inventory data.
                $inventory[$order_id]['rbfw_order_status'] = $current_status;

                // Save the updated inventory back to the post meta.
                update_post_meta($rbfw_id, 'rbfw_inventory', $inventory);
            }
        }
    }
}

/**
 * Remaining units for a service row whose stock field may never have been filled in.
 *
 * The Stock / Qty inputs on the Extra Service screens are optional and save as an
 * empty string when left blank, which the old `(int) $raw - $booked` arithmetic
 * collapsed to 0 — indistinguishable from a genuinely sold-out row. Everything
 * downstream then treated an untracked service as unavailable: the front end wrote
 * max="0" onto its quantity input and the browser refused the whole booking form.
 *
 * Returning null for "no stock configured" keeps that case distinct all the way out
 * to the callers: isset() is false for it in PHP, `null == 0` is false in JS, and
 * jQuery's .attr('max', null) removes the attribute instead of writing a cap.
 *
 * @param mixed $raw    Configured stock as stored in post meta.
 * @param int   $booked Units already taken for the requested dates.
 * @return int|null Remaining units, or null when the row does not track stock.
 */
function rbfw_service_remaining_stock( $raw, $booked ) {
	if ( is_array( $raw ) || null === $raw || '' === trim( (string) $raw ) ) {
		return null;
	}

	return (int) $raw - (int) $booked;
}

/**
 * The periods a rental item's own inventory is out, under the rules the availability
 * engine applies: only inventory-holding order statuses (plus picked, and returned when
 * stock is held until return), deposit-only orders skipped when stock is reduced on the
 * full payment, "buffer time after" added to the end, and — without a buffer — the
 * return date released when the item does not hold stock on its return date.
 *
 * One source for rbfw_get_multiple_date_available_qty() and the Multiple Day time
 * pickers, so a time the picker offers is one the price check will accept.
 *
 * @param int        $post_id   Rental item.
 * @param array|null $inventory rbfw_inventory meta, when the caller already has it.
 * @return array[] { start: DateTime, end: DateTime, qty: int, type_info: array }
 */
function rbfw_get_inventory_booked_windows( $post_id, $inventory = null ) {
    $inventory = is_array( $inventory ) ? $inventory : get_post_meta( $post_id, 'rbfw_inventory', true );
    if ( ! is_array( $inventory ) || empty( $inventory ) ) {
        return array();
    }

    $stock_manage_on_return_date_raw = get_post_meta( $post_id, 'stock_manage_on_return_date', true );
    $stock_manage_on_return_date     = $stock_manage_on_return_date_raw ? $stock_manage_on_return_date_raw : 'no';
    $rbfw_buffer_time_after_raw      = get_post_meta( $post_id, 'rbfw_buffer_time_after', true );
    $rbfw_buffer_time_after          = $rbfw_buffer_time_after_raw ? $rbfw_buffer_time_after_raw : 0;
    $mepp_reduce_stock_multi         = get_option( 'mepp_reduce_stock', 'full' );
    // Same statuses the booking gate counts, so an on-hold or pending order keeps its units.
    $blocking_statuses               = rbfw_get_blocking_order_statuses();

    $windows = array();
    foreach ( $inventory as $wc_order_id => $entry ) {
        if ( ! is_array( $entry ) || empty( $entry['rbfw_start_date_ymd'] ) || empty( $entry['rbfw_end_date_ymd'] ) ) {
            continue;
        }

        /* Native (non-WooCommerce) bookings are keyed by their rbfw_booking id, which is
           not an order: cancelling one removes its entry, so a present entry is live. */
        if ( 'rbfw_booking' !== get_post_type( $wc_order_id ) ) {
            $order = wc_get_order( $wc_order_id );
            if ( ! $order || $order->get_status() == 'trash' || $order->get_status() == 'cancelled' ) {
                continue;
            }
        }

        $status = isset( $entry['rbfw_order_status'] ) ? $entry['rbfw_order_status'] : '';
        if ( $status == 'partially-paid' && $mepp_reduce_stock_multi == 'deposit' ) {
            continue;
        }
        if ( ! in_array( $status, $blocking_statuses, true ) ) {
            continue;
        }

        $inventory_start_date = $entry['rbfw_start_date_ymd'];
        $inventory_end_date   = $entry['rbfw_end_date_ymd'];
        $inventory_start_time = isset( $entry['rbfw_start_time_24'] ) ? $entry['rbfw_start_time_24'] : '';
        $inventory_end_time   = isset( $entry['rbfw_end_time_24'] ) ? $entry['rbfw_end_time_24'] : '';

        try {
            if ( $rbfw_buffer_time_after ) {
                $datetime = new DateTime( "$inventory_end_date $inventory_end_time" );
                $datetime->modify( '+' . $rbfw_buffer_time_after . ' hours' );
                $inventory_end_date = $datetime->format( 'Y-m-d' );
                $inventory_end_time = $datetime->format( 'H:i' );
            } elseif ( $stock_manage_on_return_date == 'no' ) {
                $date = new DateTime( $inventory_end_date );
                $date->modify( '-1 day' );
                $adjusted_end_date = $date->format( 'Y-m-d' );
                /* Freeing the return date must never push the end before the
                   start: on a same-day booking (start === end) that produces an
                   inverted range which overlaps nothing, so the unit reads as
                   free on the very day it is rented out. Clamp to the start. */
                $inventory_end_date = ( $adjusted_end_date < $inventory_start_date ) ? $inventory_start_date : $adjusted_end_date;
            }

            $windows[] = array(
                'start'     => new DateTime( $inventory_start_date . ' ' . $inventory_start_time ),
                'end'       => new DateTime( $inventory_end_date . ' ' . $inventory_end_time ),
                'qty'       => ! empty( $entry['rbfw_item_quantity'] ) ? (int) $entry['rbfw_item_quantity'] : 0,
                'type_info' => ! empty( $entry['rbfw_type_info'] ) && is_array( $entry['rbfw_type_info'] ) ? $entry['rbfw_type_info'] : array(),
            );
        } catch ( Exception $e ) {
            continue; // Unparseable dates block nothing, as before.
        }
    }

    return $windows;
}

/**
 * Fewest units the booked periods hold at any minute of one day.
 *
 * Time-slot items are booked by the minute, so a day a booking only starts or ends on
 * still has free hours. The day counts as sold out only when no minute of it has a unit
 * left. The count can only drop just after a period ends, so the day's start plus each
 * minute after an end that falls inside the day covers every case. Same inclusive
 * overlap rule as rbfw_get_multiple_date_available_qty() and the time pickers.
 *
 * @param array[] $windows  From rbfw_get_inventory_booked_windows().
 * @param string  $date_ymd Day to test, Y-m-d.
 * @return int Units booked at the day's least-booked minute.
 */
function rbfw_md_day_min_booked( $windows, $date_ymd ) {
    if ( empty( $windows ) ) {
        return 0;
    }
    $day_start = new DateTime( $date_ymd . ' 00:00' );
    $day_end   = new DateTime( $date_ymd . ' 23:59' );

    $points = array( $day_start );
    foreach ( $windows as $window ) {
        $after = clone $window['end'];
        $after->modify( '+1 minute' );
        if ( $after > $day_start && $after <= $day_end ) {
            $points[] = $after;
        }
    }

    $min_booked = null;
    foreach ( $points as $point ) {
        $booked = 0;
        foreach ( $windows as $window ) {
            if ( $window['start'] <= $point && $point <= $window['end'] ) {
                $booked += $window['qty'];
            }
        }
        $min_booked = ( null === $min_booked ) ? $booked : min( $min_booked, $booked );
        if ( 0 === $min_booked ) {
            break;
        }
    }

    return (int) $min_booked;
}

function rbfw_get_multiple_date_available_qty($post_id, $start_date, $end_date, $type = null,$pickup_datetime=null,$dropoff_datetime=null,$rbfw_enable_time_slot='off'){


    if (empty($post_id) || empty($start_date) || empty($end_date)) {
        return;
    }

    // Longer than a booking may last: nothing to offer, and too long to walk day by day.
    if ( rbfw_booking_range_too_long( $start_date, $end_date ) ) {
        return array( 'remaining_stock' => 0, 'extra_service_instock' => array(), 'service_stock' => array(), 'variant_instock' => array() );
    }

    $rbfw_enable_variations_raw = get_post_meta( $post_id, 'rbfw_enable_variations', true );
    $rbfw_enable_variations = $rbfw_enable_variations_raw ? $rbfw_enable_variations_raw : 'no';
    $rbfw_variations_stock = rbfw_get_variations_stock($post_id);
    $rbfw_variations_data_raw = get_post_meta( $post_id, 'rbfw_variations_data', true );
    $rbfw_variations_data = $rbfw_variations_data_raw ? $rbfw_variations_data_raw : [];

    $rent_type = get_post_meta($post_id, 'rbfw_item_type', true);
    $rbfw_inventory = get_post_meta($post_id, 'rbfw_inventory', true);
    $total_stock = 0;
    $total_booked = 0;


    $date_range = [];
    $range_end  = strtotime($end_date);

    for ($currentDate = strtotime($start_date); $currentDate <= $range_end; $currentDate += (86400)) {
        $date = gmdate('d-m-Y', $currentDate);
        $date_range[] = $date;
    }

    // End: Get Date Range

    if ($rent_type == 'resort') {
        $rbfw_resort_room_data = get_post_meta($post_id, 'rbfw_resort_room_data', true);
        if (!empty($rbfw_resort_room_data)) {
            foreach ($rbfw_resort_room_data as $key => $resort_room_data) {
                if($resort_room_data['room_type'] == $type){
                    $total_stock += !empty($resort_room_data['rbfw_room_available_qty']) ? $resort_room_data['rbfw_room_available_qty'] : 0;
                }
            }
        }
    } else {
        // For Bike/car Multiple Day Type
        if($rbfw_enable_variations == 'yes'){
            $total_stock += $rbfw_variations_stock;
        } else {
            $total_stock += (int)get_post_meta($post_id, 'rbfw_item_stock_quantity', true);
        }
        // End Bike/car Multiple Day Type
    }

    $inventory_based_on_return       = rbfw_get_option( 'inventory_based_on_return', 'rbfw_basic_gen_settings' );

    // Same windows the Multiple Day time pickers grey out (rbfw_get_inventory_booked_windows()).
    if ( $rent_type == 'resort' ) {
        $start_date_time = new DateTime( $start_date );
        $end_date_time   = new DateTime( $end_date );
    } else {
        $start_date_time = new DateTime( (string) $pickup_datetime );
        $end_date_time   = new DateTime( (string) $dropoff_datetime );
    }
    $hits = array();
    foreach ( rbfw_get_inventory_booked_windows( $post_id, $rbfw_inventory ) as $window ) {
        if ( $window['start'] <= $end_date_time && $start_date_time <= $window['end'] ) {
            $qty = 0;
            if ( $rent_type == 'resort' ) {
                foreach ( $window['type_info'] as $type_name => $type_qty ) {
                    if ( $type_name == $type ) {
                        $qty += (int) $type_qty;
                    }
                }
            } else {
                $qty = (int) $window['qty'];
            }
            if ( $qty > 0 ) {
                $hits[] = array( 'start' => $window['start']->getTimestamp(), 'end' => $window['end']->getTimestamp(), 'qty' => $qty );
            }
        }
    }
    // Units out at the busiest moment, not every overlapping booking added up
    // (see rbfw_overlap_peak_qty()).
    $total_booked = rbfw_overlap_peak_qty( $hits, $start_date_time->getTimestamp(), $end_date_time->getTimestamp() );



    $remaining_stock = $total_stock - $total_booked;


    /*start service inventory*/
    $service_stock = [];

    if ($rent_type != 'resort'){

        $rbfw_service_category_price = get_post_meta($post_id, 'rbfw_service_category_price', true);
        if(!is_array($rbfw_service_category_price)){
            $rbfw_service_category_price = json_decode($rbfw_service_category_price, true);
        }



        if (!empty($rbfw_service_category_price)) {
            foreach($rbfw_service_category_price as $key=>$item1){
                $cat_title = $item1['cat_title'];
                foreach ($item1['cat_services'] as $key1=>$single){
                    if($single['title']){
                        $service_q = [];
                        foreach($date_range as $date){
                            $service_q[] = array('date'=>$date,$single['title']=>total_service_quantity($cat_title,$single['title'],$date,$rbfw_inventory,$inventory_based_on_return));
                        }
                        $service_stock[] = rbfw_service_remaining_stock(
                            isset($single['stock_quantity']) ? $single['stock_quantity'] : '',
                            max(array_column($service_q, $single['title']))
                        );
                    }
                }
            }
        }
    }





    /*end service inventory*/

    /*start variation inventory*/
    $variant_instock = [];

    if(($rbfw_enable_variations=='yes') && !empty($rbfw_variations_data)){
        $variant_q = [];
        foreach($rbfw_variations_data as $key=>$item1){
            $field_label = isset($item1['field_label']) ? $item1['field_label'] : '';
            if($field_label && !empty($item1['value']) && is_array($item1['value'])){
                foreach ($item1['value'] as $key1=>$single){
                    if(!empty($single['name'])){
                        foreach($date_range as $date){
                            $variant_q[] = array('date'=>$date,$single['name']=>total_variant_quantity($field_label,$single['name'],$date,$rbfw_inventory,$inventory_based_on_return));
                        }
                        $booked_quantity = array_column($variant_q, $single['name']);
                        if(isset($single['quantity'])){
                            $variant_instock[] = $single['quantity'] - max($booked_quantity);
                        }
                    }
                }
            }
        }
        /* Headline figure for the whole requested range is the best-stocked size; per-size
           limits are enforced at add-to-cart by rbfw_check_rental_availability(). Guarded
           because max() throws on an empty array in PHP 8 — reachable when variations are
           enabled but every configured row is missing its label, values or quantity. */
        if ( ! empty( $variant_instock ) ) {
            $remaining_stock = max($variant_instock);
        }
    }

    /*end variation inventory*/

    /* Multiple Items packages that share this item's stock hold units too, so a
       package booking has to shrink what the individual rental can still sell. */
    if ( function_exists( 'rbfw_mi_bundle_booked_units' ) ) {
        $shared_start = $pickup_datetime ? $pickup_datetime : $start_date;
        $shared_end   = $dropoff_datetime ? $dropoff_datetime : $end_date;
        $remaining_stock -= rbfw_mi_bundle_booked_units( $post_id, $shared_start, $shared_end );
        $remaining_stock  = max( 0, $remaining_stock );
    }

    /*start extra service inventory*/

    $extra_service_instock = [];
    $rbfw_extra_service_info = get_post_meta($post_id, 'rbfw_extra_service_data', true);

    if (!empty($rbfw_extra_service_info)) {
        foreach ($rbfw_extra_service_info as $service => $es) {
            $service_q = [];

            foreach ($date_range as $date) {
                $qty = total_extra_service_quantity($es['service_name'], $date, $rbfw_inventory, $inventory_based_on_return);
                $service_q[] = $qty;
            }

            $max_qty = !empty($service_q) ? max($service_q) : 0;
            $extra_service_instock[$service] = rbfw_service_remaining_stock(
                isset($es['service_qty']) ? $es['service_qty'] : '',
                $max_qty
            );
        }
    }


    /*end extra service inventory*/

    return array('remaining_stock'=>$remaining_stock,
        'extra_service_instock'=>$extra_service_instock,
        'service_stock'=>$service_stock,
        'variant_instock'=>$variant_instock,
    );
}



function rbfw_get_multi_items_available_qty($post_id, $start_date, $end_date, $type = null,$pickup_datetime=null,$dropoff_datetime=null,$rbfw_enable_time_slot='off'){


    if (empty($post_id) || empty($start_date) || empty($end_date)) {
        return;
    }

    // Longer than a booking may last: nothing to offer, and too long to walk day by day.
    if ( rbfw_booking_range_too_long( $start_date, $end_date ) ) {
        return array( 'extra_service_instock' => array(), 'service_stock' => array() );
    }

    $rbfw_inventory = get_post_meta($post_id, 'rbfw_inventory', true);
    $date_range = [];
    $range_end  = strtotime($end_date);

    for ($currentDate = strtotime($start_date); $currentDate <= $range_end; $currentDate += (86400)) {
        $date = gmdate('d-m-Y', $currentDate);
        $date_range[] = $date;
    }

    $inventory_based_on_return = rbfw_get_option('inventory_based_on_return','rbfw_basic_gen_settings');


    /*start extra service inventory*/

    /* Initialised up front: it is returned unconditionally, and an item with no
       rows configured previously returned an undefined variable. */
    $extra_service_instock = [];
    $multiple_items_info = get_post_meta($post_id, 'multiple_items_info', true);

    if (!empty($multiple_items_info)) {
        foreach ($multiple_items_info as $service => $es) {
            /* Rows linked to an existing rental item read their remaining units from
               that shared pool (individual bookings + every package that draws on it)
               instead of this package's private per-row counter. */
            $shared_remaining = null;
            if ( function_exists( 'rbfw_mi_row_available_qty' ) ) {
                $shared_remaining = rbfw_mi_row_available_qty(
                    $post_id,
                    $es,
                    $pickup_datetime ? $pickup_datetime : $start_date,
                    $dropoff_datetime ? $dropoff_datetime : $end_date
                );
            }
            if ( null !== $shared_remaining ) {
                $extra_service_instock[$service] = max( 0, (int) $shared_remaining );
                continue;
            }

            $service_q = [];
            foreach ($date_range as $date) {
                $qty = total_multi_items_quantity($es['item_name'], $date, $rbfw_inventory, $inventory_based_on_return);
                $service_q[] = $qty;
            }
            $max_qty = !empty($service_q) ? max($service_q) : 0;
            $extra_service_instock[$service] = rbfw_service_remaining_stock(
                isset($es['available_qty']) ? $es['available_qty'] : '',
                $max_qty
            );
        }
    }
    /*end extra service inventory*/

    /*start service inventory*/


    $rbfw_service_category_price = get_post_meta($post_id, 'rbfw_service_category_price', true);
    if(!is_array($rbfw_service_category_price)){
        $rbfw_service_category_price = json_decode($rbfw_service_category_price, true);
    }

    $service_stock = [];
    if (!empty($rbfw_service_category_price)) {
        foreach($rbfw_service_category_price as $key=>$item1){
            $cat_title = $item1['cat_title'];

            foreach ($item1['cat_services'] as $key1=>$single){
                if($single['title']){
                    $service_q = [];
                    foreach($date_range as $date){
                        $service_q[] = array('date'=>$date,$single['title']=>total_service_quantity($cat_title,$single['title'],$date,$rbfw_inventory,$inventory_based_on_return));
                    }
                    $service_stock[] = rbfw_service_remaining_stock(
                        isset($single['stock_quantity']) ? $single['stock_quantity'] : '',
                        max(array_column($service_q, $single['title']))
                    );
                }
            }
        }
    }
    /*end service inventory*/

    return array(
        'extra_service_instock' => $extra_service_instock,
        'service_stock' => $service_stock,
    );
}


function total_multi_items_quantity($service,$date,$inventory,$inventory_based_on_return){
    $total_single_service = 0;
    if(!empty($inventory)){
        foreach($inventory as $item){
            //echo '<pre>';print_r($item['rbfw_service_info']);echo '<pre>';
            if(in_array($date,$item['booked_dates']) ){
                //$total_single_service += $item['rbfw_service_info'][$service];


                foreach ($item['rbfw_service_info'] as $single) {

                    if ($single['item_name'] == $service) {
                        $total_single_service += $single['item_qty'];
                    }
                }
            }
        }
    }
    return $total_single_service;
}


/**
 * Get the best available quantity among a Multiple Items rental's sub-items.
 *
 * Multiple Items rentals do not use the parent `rbfw_item_stock_quantity` value.
 * Each configured row has its own private quantity or draws from a linked rental
 * item's shared inventory. The month calendar therefore remains bookable while
 * at least one selectable row has stock.
 *
 * @param int    $post_id                   Rental item ID.
 * @param string $date                      Calendar date in d-m-Y format.
 * @param array  $multiple_items_info       Configured Multiple Items rows.
 * @param array  $rbfw_inventory            Stored rental inventory.
 * @param string $inventory_based_on_return Inventory return setting.
 * @return int Positive when the date is bookable, otherwise zero.
 */
function rbfw_multi_items_day_available_qty( $post_id, $date, $multiple_items_info, $rbfw_inventory, $inventory_based_on_return ) {
    if ( empty( $multiple_items_info ) || ! is_array( $multiple_items_info ) ) {
        // Incomplete configuration must not make the whole calendar unusable.
        return 1;
    }

    $calendar_date = DateTime::createFromFormat( '!d-m-Y', $date );
    $date_ymd      = $calendar_date ? $calendar_date->format( 'Y-m-d' ) : '';
    $best_stock    = 0;
    $has_valid_row = false;

    foreach ( $multiple_items_info as $row ) {
        if ( ! is_array( $row ) || empty( $row['item_name'] ) ) {
            continue;
        }

        $has_valid_row = true;
        $remaining     = null;

        if ( $date_ymd && function_exists( 'rbfw_mi_row_available_qty' ) ) {
            $remaining = rbfw_mi_row_available_qty(
                $post_id,
                $row,
                $date_ymd . ' 00:00',
                $date_ymd . ' 23:59'
            );
        }

        if ( null === $remaining ) {
            $booked    = total_multi_items_quantity( $row['item_name'], $date, $rbfw_inventory, $inventory_based_on_return );
            $remaining = rbfw_service_remaining_stock(
                isset( $row['available_qty'] ) ? $row['available_qty'] : '',
                $booked
            );
        }

        // A blank quantity means this row does not track stock and stays bookable.
        if ( null === $remaining ) {
            return 1;
        }

        $best_stock = max( $best_stock, (int) $remaining );
    }

    return $has_valid_row ? max( 0, $best_stock ) : 1;
}






/**
 * Whether the booking calendar shows each day's remaining units ("3 left").
 *
 * Global setting rbfw_calendar_remaining_stock; every rent type. What a day's number
 * means per type is documented on rbfw_calendar_day_stock_map().
 *
 * @param int $post_id Rental item ID.
 * @return bool
 */
function rbfw_show_calendar_remaining_stock( $post_id ) {
    if ( 'yes' !== rbfw_get_option( 'rbfw_calendar_remaining_stock', 'rbfw_basic_gen_settings', 'no' ) ) {
        return false;
    }
    return in_array(
        get_post_meta( $post_id, 'rbfw_item_type', true ),
        array( 'bike_car_md', 'dress', 'equipment', 'others', 'bike_car_sd', 'appointment', 'resort', 'multiple_items' ),
        true
    );
}

add_action( 'wp_ajax_rbfw_calendar_day_stock', 'rbfw_calendar_day_stock_ajax' );
add_action( 'wp_ajax_nopriv_rbfw_calendar_day_stock', 'rbfw_calendar_day_stock_ajax' );

/**
 * One month of rbfw_calendar_day_stock_map() for the booking calendars.
 * Empty when the setting is off, so no stock figures leave the server then.
 */
function rbfw_calendar_day_stock_ajax() {
    check_ajax_referer( 'rbfw_bikecarmd_ajax_price_calculation_action', 'nonce' );

    // The nonce only proves the request came from one of our pages; authorise the item itself.
    $post_id = rbfw_ajax_item_id( 'post_id' );
    $month   = isset( $_POST['month'] ) ? absint( wp_unslash( $_POST['month'] ) ) : 0;
    $year    = isset( $_POST['year'] ) ? absint( wp_unslash( $_POST['year'] ) ) : 0;
    if ( $month < 1 || $month > 12 || $year < 1970 || $year > 2100 ) {
        wp_send_json_error( array( 'message' => esc_html__( 'Invalid date requested.', 'booking-and-rental-manager-for-woocommerce' ) ), 400 );
    }
    if ( ! rbfw_show_calendar_remaining_stock( $post_id ) ) {
        wp_send_json_success( new stdClass() );
    }
    wp_send_json_success( (object) rbfw_calendar_day_stock_map( $post_id, $year, $month ) );
}

/**
 * Whether an inventory entry holds stock, by the rules the availability checks use:
 * the booking gate's statuses (rbfw_get_blocking_order_statuses(): Inventory Managed
 * Order Statuses, picked, on-hold and pending), returned when stock is held until
 * return, deposit-only orders skipped when stock is reduced on the full payment, and a
 * Woo order that is gone, trashed or cancelled holds nothing.
 */
function rbfw_calendar_entry_holds( $booking_id, $entry ) {
    static $rules = null;
    if ( null === $rules ) {
        // Raw option: rbfw_get_option() returns nothing under WP-CLI.
        $gen     = get_option( 'rbfw_basic_gen_settings', array() );
        $managed = ( is_array( $gen ) && ! empty( $gen['inventory_managed_order_status'] ) && is_array( $gen['inventory_managed_order_status'] ) )
            ? $gen['inventory_managed_order_status']
            : array( 'processing' => 'processing', 'completed' => 'completed' );
        $rules   = array(
            'managed'  => $managed,
            'blocking' => rbfw_get_blocking_order_statuses(),
            'return'   => is_array( $gen ) && isset( $gen['inventory_based_on_return'] ) && 'yes' === $gen['inventory_based_on_return'],
            'deposit'  => 'deposit' === get_option( 'mepp_reduce_stock', 'full' ),
        );
    }
    if ( ! is_array( $entry ) ) {
        return false;
    }
    $status = isset( $entry['rbfw_order_status'] ) ? (string) $entry['rbfw_order_status'] : '';
    if ( 'partially-paid' === $status && $rules['deposit'] ) {
        return false;
    }
    if ( ! ( in_array( $status, $rules['blocking'], true ) || in_array( $status, $rules['managed'], true ) || ( $rules['return'] && 'returned' === $status ) ) ) {
        return false;
    }
    if ( 'rbfw_booking' !== get_post_type( $booking_id ) && function_exists( 'wc_get_order' ) ) {
        $order = wc_get_order( $booking_id );
        if ( ! $order || in_array( $order->get_status(), array( 'trash', 'cancelled' ), true ) ) {
            return false;
        }
    }
    return true;
}

/**
 * Fewest and most units booked at any minute of [from, to] (Unix seconds).
 *
 * Windows are inclusive at both ends, like the availability checks. The count can
 * only rise at a window's start and only fall just after a window's end, so those
 * minutes plus the range start cover every case.
 *
 * @param array[] $windows { start:int, end:int, qty:int }
 * @return int[] [ min, max ]
 */
function rbfw_calendar_booked_extremes( $windows, $from, $to ) {
    if ( $from > $to ) {
        $tmp  = $from;
        $from = $to;
        $to   = $tmp;
    }
    $rise = array( $from );
    $fall = array( $from );
    $live = array();
    foreach ( $windows as $w ) {
        if ( $w['end'] < $from || $w['start'] > $to ) {
            continue;
        }
        $live[] = $w;
        if ( $w['start'] > $from ) {
            $rise[] = $w['start'];
        }
        if ( $w['end'] + 60 <= $to ) {
            $fall[] = $w['end'] + 60;
        }
    }
    if ( ! $live ) {
        return array( 0, 0 );
    }
    $at = static function ( $t ) use ( $live ) {
        $n = 0;
        foreach ( $live as $w ) {
            if ( $w['start'] <= $t && $t <= $w['end'] ) {
                $n += $w['qty'];
            }
        }
        return $n;
    };
    return array( min( array_map( $at, $fall ) ), max( array_map( $at, $rise ) ) );
}

/**
 * A day's figures from timed bookings.
 *
 * n — units free the whole day (summed over the pools, e.g. several options).
 * p — only when n is 0 but some time is still free: which half of the day is taken.
 *     'pm' = only the morning has fully booked time (the afternoon is free),
 *     'am' = only the afternoon has, 'mid' = both halves have some. Measured as time
 *     during which no pool has a free unit, so the empty hours around a booking
 *     (e.g. before opening) do not make an 08:00–11:00 booking look like "midday".
 *
 * @param array[] $pools [ { stock:int, windows:array[] } ]
 * @return array{n:int,p:string}
 */
function rbfw_calendar_timed_day( $pools, $date_ymd ) {
    $day   = strtotime( $date_ymd . ' 00:00' );
    $noon  = $day + 12 * HOUR_IN_SECONDS;
    $stop  = $day + DAY_IN_SECONDS; // Exclusive.
    $whole = 0;
    $cuts  = array( $day, $noon, $stop );
    foreach ( $pools as $pool ) {
        list( , $max ) = rbfw_calendar_booked_extremes( $pool['windows'], $day, $stop - 60 );
        $whole        += max( 0, $pool['stock'] - $max );
        foreach ( $pool['windows'] as $w ) {
            foreach ( array( $w['start'], $w['end'] + 60 ) as $t ) { // Windows are inclusive to the minute.
                if ( $t > $day && $t < $stop ) {
                    $cuts[] = $t;
                }
            }
        }
    }
    if ( $whole > 0 ) {
        return array( 'n' => $whole, 'p' => '' );
    }

    // Between two cut points the bookings do not change, so test each stretch once.
    $cuts = array_values( array_unique( $cuts ) );
    sort( $cuts );
    $taken = array( 'am' => 0, 'pm' => 0 );
    $free  = false;
    for ( $i = 0, $last = count( $cuts ) - 1; $i < $last; $i++ ) {
        $t    = $cuts[ $i ];
        $full = true;
        foreach ( $pools as $pool ) {
            $booked = 0;
            foreach ( $pool['windows'] as $w ) {
                if ( $w['start'] <= $t && $t <= $w['end'] ) {
                    $booked += $w['qty'];
                }
            }
            if ( $booked < $pool['stock'] ) {
                $full = false;
                break;
            }
        }
        if ( $full ) {
            $taken[ $t < $noon ? 'am' : 'pm' ] += $cuts[ $i + 1 ] - $t;
        } else {
            $free = true;
        }
    }
    if ( ! $free ) {
        return array( 'n' => 0, 'p' => '' ); // Fully booked: the sold-out mark covers it.
    }
    $part = ( $taken['am'] && $taken['pm'] ) ? 'mid' : ( $taken['am'] ? 'pm' : 'am' );
    return array( 'n' => 0, 'p' => $part );
}

/**
 * Per-day figures for the booking calendar of one month.
 *
 *  Multiple Day (date only)     units left that day — the figure the sold-out marks use.
 *  Multiple Day (time picker)   units free the whole day; a day with free hours but no
 *                               unit free all day is marked part-booked ('p').
 *  Single Day / Appointment     shared physical stock in timely mode, otherwise
 *                               all options added up; part-booked days as above.
 *  Resort                       rooms of all types left for that night.
 *  Multiple Items               the bundle item that runs out first.
 *
 * Days without a figure (nothing tracks stock) are left out.
 *
 * @param int $only_day Optional day of month for a single-day summary.
 * @return array<string,array{n:int,p:string}> Keyed Y-m-d.
 */
function rbfw_calendar_day_stock_map( $post_id, $year, $month, $only_day = 0 ) {
    $type   = (string) get_post_meta( $post_id, 'rbfw_item_type', true );
    $days   = function_exists( 'cal_days_in_month' ) ? cal_days_in_month( CAL_GREGORIAN, $month, $year ) : (int) gmdate( 't', mktime( 0, 0, 0, $month, 1, $year ) );
    $only_day = (int) $only_day;
    $first_day = $only_day > 0 && $only_day <= $days ? $only_day : 1;
    $last_day  = $only_day > 0 && $only_day <= $days ? $only_day : $days;
    $prefix = $year . '-' . str_pad( $month, 2, '0', STR_PAD_LEFT ) . '-';
    $inv    = get_post_meta( $post_id, 'rbfw_inventory', true );
    $inv    = is_array( $inv ) ? $inv : array();
    $map    = array();

    $bundles = static function ( $ymd ) use ( $post_id ) {
        return function_exists( 'rbfw_mi_bundle_units_on_date' ) ? (int) rbfw_mi_bundle_units_on_date( $post_id, $ymd ) : 0;
    };

    if ( in_array( $type, array( 'bike_car_md', 'dress', 'equipment', 'others' ), true ) ) {
        if ( 'yes' !== get_post_meta( $post_id, 'rbfw_enable_time_picker', true ) ) {
            foreach ( (array) rbfw_day_wise_sold_out_check_by_month( $post_id, $year, $month, $days ) as $dmy => $left ) {
                if ( is_numeric( $left ) && ( $first_day === 1 && $last_day === $days || (int) gmdate( 'j', strtotime( $dmy ) ) === $first_day ) ) {
                    $map[ gmdate( 'Y-m-d', strtotime( $dmy ) ) ] = array( 'n' => max( 0, (int) $left ), 'p' => '' );
                }
            }
            return $map;
        }
        $stock = ( 'yes' === get_post_meta( $post_id, 'rbfw_enable_variations', true ) ) ? (int) rbfw_get_variations_stock( $post_id ) : (int) get_post_meta( $post_id, 'rbfw_item_stock_quantity', true );
        $win   = array();
        foreach ( rbfw_get_inventory_booked_windows( $post_id, $inv ) as $w ) {
            $win[] = array( 'start' => $w['start']->getTimestamp(), 'end' => $w['end']->getTimestamp(), 'qty' => (int) $w['qty'] );
        }
        // Both sides read the stored local times in PHP's default zone (UTC under
        // WordPress), so these timestamps line up with strtotime() below.
        for ( $i = $first_day; $i <= $last_day; $i++ ) {
            $ymd         = $prefix . str_pad( $i, 2, '0', STR_PAD_LEFT );
            $map[ $ymd ] = rbfw_calendar_timed_day( array( array( 'stock' => max( 0, $stock - $bundles( $ymd ) ), 'windows' => $win ) ), $ymd );
        }
        return $map;
    }

    if ( 'bike_car_sd' === $type || 'appointment' === $type ) {
        $timely = 'on' === get_post_meta( $post_id, 'manage_inventory_as_timely', true );
        $timely_buffer = max( 0, (int) get_post_meta( $post_id, 'rbfw_buffer_time_after', true ) );
        $pools = array();
        $rows  = get_post_meta( $post_id, 'rbfw_bike_car_sd_data', true );
        foreach ( is_array( $rows ) ? $rows : array() as $row ) {
            $name = isset( $row['rent_type'] ) ? (string) $row['rent_type'] : '';
            $qty  = isset( $row['qty'] ) ? trim( (string) $row['qty'] ) : '';
            if ( '' !== $name && '' !== $qty ) { // A blank quantity does not track stock.
                $pools[ $name ] = array( 'stock' => max( 0, (int) $qty ), 'windows' => array() );
            }
        }
        if ( $timely ) {
            // Duration choices draw from one physical pool, not one pool per rate.
            $pools = array( 'timely' => array( 'stock' => max( 0, (int) get_post_meta( $post_id, 'rbfw_item_stock_quantity_timely', true ) ), 'windows' => array() ) );
        }
        if ( ! $pools ) {
            return $map;
        }
        foreach ( $inv as $booking_id => $entry ) {
            if ( empty( $entry['rbfw_start_date_ymd'] ) || ( ! $timely && ( empty( $entry['rbfw_type_info'] ) || ! is_array( $entry['rbfw_type_info'] ) ) ) || ! rbfw_calendar_entry_holds( $booking_id, $entry ) ) {
                continue;
            }
            $s_date = substr( $entry['rbfw_start_date_ymd'], 0, 10 );
            $e_date = ! empty( $entry['rbfw_end_date_ymd'] ) ? substr( $entry['rbfw_end_date_ymd'], 0, 10 ) : $s_date;
            $s_time = ! empty( $entry['rbfw_start_time_24'] ) ? $entry['rbfw_start_time_24'] : ( ! empty( $entry['rbfw_start_time'] ) ? $entry['rbfw_start_time'] : '' );
            $e_time = ! empty( $entry['rbfw_end_time_24'] ) ? $entry['rbfw_end_time_24'] : ( ! empty( $entry['rbfw_end_time'] ) ? $entry['rbfw_end_time'] : '' );
            $start  = strtotime( $s_date . ' ' . ( '' !== $s_time ? $s_time : '00:00' ) );
            // No end time: a slot records only its start; a date-only booking takes the whole day.
            $end    = '' !== $e_time ? strtotime( $e_date . ' ' . $e_time ) : ( '' !== $s_time ? $start : strtotime( $e_date . ' 23:59' ) );
            if ( ! $start || ! $end ) {
                continue;
            }
            if ( $timely ) {
                // The calendar uses inclusive minute windows; timely rentals use [start, end).
                $end += $timely_buffer * HOUR_IN_SECONDS - MINUTE_IN_SECONDS;
                if ( $end >= $start ) {
                    $pools['timely']['windows'][] = array( 'start' => $start, 'end' => $end, 'qty' => max( 0, (int) ( $entry['rbfw_item_quantity'] ?? 0 ) ) );
                }
                continue;
            }
            foreach ( $entry['rbfw_type_info'] as $name => $qty ) {
                if ( isset( $pools[ $name ] ) && (int) $qty > 0 ) {
                    $pools[ $name ]['windows'][] = array( 'start' => $start, 'end' => max( $start, $end ), 'qty' => (int) $qty );
                }
            }
        }
        for ( $i = $first_day; $i <= $last_day; $i++ ) {
            $ymd         = $prefix . str_pad( $i, 2, '0', STR_PAD_LEFT );
            $day_pools   = $pools;
            if ( $timely ) {
                $day_pools['timely']['stock'] = max( 0, $day_pools['timely']['stock'] - $bundles( $ymd ) );
            }
            $map[ $ymd ] = rbfw_calendar_timed_day( array_values( $day_pools ), $ymd );
        }
        return $map;
    }

    if ( 'resort' === $type ) {
        $rooms = array();
        $rows  = get_post_meta( $post_id, 'rbfw_resort_room_data', true );
        foreach ( is_array( $rows ) ? $rows : array() as $row ) {
            if ( ! empty( $row['room_type'] ) && '' !== trim( (string) ( isset( $row['rbfw_room_available_qty'] ) ? $row['rbfw_room_available_qty'] : '' ) ) ) {
                $rooms[ (string) $row['room_type'] ] = max( 0, (int) $row['rbfw_room_available_qty'] );
            }
        }
        if ( ! $rooms ) {
            return $map;
        }
        $stays = array();
        foreach ( $inv as $booking_id => $entry ) {
            if ( ! empty( $entry['rbfw_start_date_ymd'] ) && ! empty( $entry['rbfw_type_info'] ) && is_array( $entry['rbfw_type_info'] ) && rbfw_calendar_entry_holds( $booking_id, $entry ) ) {
                $stays[] = $entry;
            }
        }
        for ( $i = $first_day; $i <= $last_day; $i++ ) {
            $ymd  = $prefix . str_pad( $i, 2, '0', STR_PAD_LEFT );
            $left = 0;
            foreach ( $rooms as $room => $qty ) {
                $taken = 0;
                foreach ( $stays as $stay ) {
                    $in  = substr( $stay['rbfw_start_date_ymd'], 0, 10 );
                    $out = ! empty( $stay['rbfw_end_date_ymd'] ) ? substr( $stay['rbfw_end_date_ymd'], 0, 10 ) : $in;
                    // A stay holds the nights from check-in up to (not including) check-out; a day-long stay holds its own day.
                    $holds = ( $in === $out ) ? ( $ymd === $in ) : ( $in <= $ymd && $ymd < $out );
                    if ( $holds && isset( $stay['rbfw_type_info'][ $room ] ) ) {
                        $taken += (int) $stay['rbfw_type_info'][ $room ];
                    }
                }
                $left += max( 0, $qty - $taken );
            }
            $map[ $ymd ] = array( 'n' => $left, 'p' => '' );
        }
        return $map;
    }

    if ( 'multiple_items' === $type ) {
        $rows   = get_post_meta( $post_id, 'multiple_items_info', true );
        $rows   = is_array( $rows ) ? $rows : array();
        $return = rbfw_get_option( 'inventory_based_on_return', 'rbfw_basic_gen_settings' );
        for ( $i = $first_day; $i <= $last_day; $i++ ) {
            $ymd    = $prefix . str_pad( $i, 2, '0', STR_PAD_LEFT );
            $lowest = null;
            foreach ( $rows as $row ) {
                if ( ! is_array( $row ) || empty( $row['item_name'] ) ) {
                    continue;
                }
                // Same per-row figure as rbfw_multi_items_day_available_qty(), which keeps the best row.
                $left = function_exists( 'rbfw_mi_row_available_qty' ) ? rbfw_mi_row_available_qty( $post_id, $row, $ymd . ' 00:00', $ymd . ' 23:59' ) : null;
                if ( null === $left ) {
                    $left = rbfw_service_remaining_stock(
                        isset( $row['available_qty'] ) ? $row['available_qty'] : '',
                        total_multi_items_quantity( $row['item_name'], gmdate( 'd-m-Y', strtotime( $ymd ) ), $inv, $return )
                    );
                }
                if ( null !== $left ) {
                    $lowest = null === $lowest ? (int) $left : min( $lowest, (int) $left );
                }
            }
            if ( null !== $lowest ) {
                $map[ $ymd ] = array( 'n' => max( 0, $lowest ), 'p' => '' );
            }
        }
    }

    return $map;
}

function rbfw_day_wise_sold_out_check_by_month($post_id, $year,  $month, $total_days){



    if (empty($post_id) || empty($year)  || empty($month) ) {
        return;
    }





    $rbfw_enable_variations_raw = get_post_meta( $post_id, 'rbfw_enable_variations', true );
    $rbfw_enable_variations = $rbfw_enable_variations_raw ? $rbfw_enable_variations_raw : 'no';
    $rbfw_variations_stock = rbfw_get_variations_stock($post_id);

    $rent_type = get_post_meta($post_id, 'rbfw_item_type', true);
    $rbfw_inventory = get_post_meta($post_id, 'rbfw_inventory', true);

    // --- Hoist: fetch once per call, not once per day ---
    $rbfw_resort_room_data          = get_post_meta( $post_id, 'rbfw_resort_room_data', true );
    $rbfw_item_stock_quantity        = (int) get_post_meta( $post_id, 'rbfw_item_stock_quantity', true );
    $inventory_based_on_return       = rbfw_get_option( 'inventory_based_on_return', 'rbfw_basic_gen_settings' );
    $stock_manage_on_return_date_raw = get_post_meta( $post_id, 'stock_manage_on_return_date', true );
    $stock_manage_on_return_date     = $stock_manage_on_return_date_raw ? $stock_manage_on_return_date_raw : 'no';
    $mepp_reduce_stock               = get_option( 'mepp_reduce_stock', 'full' );
    // Same statuses the booking gate counts, so an on-hold or pending order keeps the day booked.
    $blocking_statuses               = rbfw_get_blocking_order_statuses();
    $rbfw_variations_data_raw = get_post_meta( $post_id, 'rbfw_variations_data', true );
    $rbfw_variations_data     = $rbfw_variations_data_raw ? $rbfw_variations_data_raw : [];
    $multiple_items_info      = ( 'multiple_items' === $rent_type ) ? get_post_meta( $post_id, 'multiple_items_info', true ) : [];

    /* Time-slot Multiple Day items: every date a booking touched used to count as fully
       booked, so the pick-up and return days of a booking showed "Sold Out" although
       their other hours were free (and the return calendar then closed every later day
       too). Use the booked periods instead; the time pickers grey out the booked hours. */
    $md_booked_windows = null;
    if ( 'yes' === get_post_meta( $post_id, 'rbfw_enable_time_picker', true )
        && ! in_array( $rent_type, array( 'resort', 'bike_car_sd', 'appointment', 'multiple_items' ), true ) ) {
        $md_booked_windows = rbfw_get_inventory_booked_windows( $post_id, is_array( $rbfw_inventory ) ? $rbfw_inventory : null );
    }

    // Pre-compute base stock (same value for every day in the month)
    $base_total_stock = 0;
    if ( $rent_type == 'resort' ) {
        if ( ! empty( $rbfw_resort_room_data ) ) {
            foreach ( $rbfw_resort_room_data as $resort_room_data ) {
                if ( $resort_room_data['room_type'] == $rent_type ) {
                    $base_total_stock += ! empty( $resort_room_data['rbfw_room_available_qty'] ) ? $resort_room_data['rbfw_room_available_qty'] : 0;
                }
            }
        }
    } else {
        if ( $rbfw_enable_variations == 'yes' ) {
            $base_total_stock += $rbfw_variations_stock;
        } else {
            $base_total_stock += $rbfw_item_stock_quantity;
        }
    }
    // --- End hoist ---


    $date_range = [];

    $day_wise_inventory = [];

    for($i=1;$i<=$total_days;$i++){

        $total_stock = $base_total_stock;
        $date = str_pad($i, 2, '0', STR_PAD_LEFT).'-'.str_pad($month, 2, '0', STR_PAD_LEFT).'-'.$year;
        $date_range[] = $date;


        if ( 'multiple_items' === $rent_type ) {
            $day_wise_inventory[ $date ] = rbfw_multi_items_day_available_qty(
                $post_id,
                $date,
                $multiple_items_info,
                is_array( $rbfw_inventory ) ? $rbfw_inventory : [],
                $inventory_based_on_return
            );
            continue;
        }



        $total_booked = 0;



        if ( null !== $md_booked_windows ) {
            $total_booked = rbfw_md_day_min_booked( $md_booked_windows, $year . '-' . str_pad( $month, 2, '0', STR_PAD_LEFT ) . '-' . str_pad( $i, 2, '0', STR_PAD_LEFT ) );
        } elseif(is_array($rbfw_inventory)){
            foreach ($rbfw_inventory as $wc_order_id => $inventory) {

                // Native bookings are keyed by their rbfw_booking id, not by a WooCommerce order.
                $order = ( 'rbfw_booking' === get_post_type( $wc_order_id ) ) ? true : wc_get_order($wc_order_id);

                if($order){
                    $rbfw_item_quantity = !empty($inventory['rbfw_item_quantity']) ? $inventory['rbfw_item_quantity'] : 0;

                    $partial_stock = true;
                    if($inventory['rbfw_order_status'] == 'partially-paid' && $mepp_reduce_stock=='deposit'){
                        $partial_stock = false;
                    }

                    $checkValues = $inventory['rbfw_order_status'];

                    if ( in_array( $checkValues, $blocking_statuses, true ) && $partial_stock ) {


                        $booked_dates = is_array($inventory['booked_dates']) ? $inventory['booked_dates'] : [];
                        /* Dropping the return date must never empty the list: a same-day
                           booking holds exactly one date, and popping it would leave the
                           unit showing as available on the day it is actually rented out. */
                        if($stock_manage_on_return_date=='no' && count($booked_dates) > 1){
                            array_pop($booked_dates);
                        }
                        if (in_array($date,$booked_dates)) {
                            $total_booked += $rbfw_item_quantity;
                        }
                    }
                }



            }

        }



        $remaining_stock = $total_stock - $total_booked;




        /*start variation inventory*/
        $variant_instock = [];

        if(($rbfw_enable_variations=='yes') && !empty($rbfw_variations_data)){
            foreach($rbfw_variations_data as $key=>$item1){
                $field_label = isset($item1['field_label']) ? $item1['field_label'] : '';
                if($field_label && !empty($item1['value']) && is_array($item1['value'])){
                    foreach ($item1['value'] as $key1=>$single){
                        if(!empty($single['name']) && isset($single['quantity'])){
                            /* This function already runs once per $date, so the booked count is
                               for that single day. The previous code looped the whole date range
                               here while still passing $date, recomputing one identical value
                               once per day in the range before taking its max() — same result,
                               O(days) wasted work per size per day. */
                            $booked = total_variant_quantity($field_label,$single['name'],$date,$rbfw_inventory,$inventory_based_on_return);
                            $variant_instock[] = $single['quantity'] - $booked;
                        }
                    }
                }
            }
            /* A date counts as sold out only when EVERY size is gone, so the day's headline
               figure is the best-stocked size. Per-size limits are enforced at add-to-cart by
               rbfw_check_rental_availability(); this value only drives calendar display.
               Guarded because max() throws on an empty array in PHP 8. */
            if ( ! empty( $variant_instock ) ) {
                $remaining_stock = max($variant_instock);
            }
        }

        /* Same deduction for the month calendar: a day is only bookable once the
           packages sharing this item's stock have taken their units. $date is
           d-m-Y here, while the shared engine works on datetimes. */
        if ( function_exists( 'rbfw_mi_bundle_units_on_date' ) ) {
            $shared_day_ymd = $year . '-' . str_pad( $month, 2, '0', STR_PAD_LEFT ) . '-' . str_pad( $i, 2, '0', STR_PAD_LEFT );
            $remaining_stock -= rbfw_mi_bundle_units_on_date( $post_id, $shared_day_ymd );
            $remaining_stock  = max( 0, $remaining_stock );
        }

        $day_wise_inventory[$date] = $remaining_stock;
    }

    return $day_wise_inventory;

}
/**
 * Single-day (bike_car_sd / appointment) fully-sold-out dates.
 *
 * Unlike multi-day (one shared stock), a single-day item has per-option stock,
 * so a date is sold out only when EVERY rental option has zero remaining
 * quantity. Only dates that actually have bookings can be sold out, so we test
 * just those rather than a full calendar. Date-based inventory uses the normal
 * per-option counter; timely inventory evaluates every configured pickup window
 * against the same overlap engine used by the booking form.
 *
 * @param int $post_id Rental item ID.
 * @return array<string,int> Map of sold-out dates ( value 0 ), keyed 'd-m-Y' to
 *                           match the datepicker's date_in.
 */
function rbfw_sd_sold_out_dates( $post_id ) {
    if ( empty( $post_id ) ) {
        return [];
    }
    $sd_data = get_post_meta( $post_id, 'rbfw_bike_car_sd_data', true );
    if ( empty( $sd_data ) || ! is_array( $sd_data ) ) {
        return [];
    }
    $types = array_filter( array_column( $sd_data, 'rent_type' ) );
    if ( empty( $types ) ) {
        return [];
    }
    $inventory = get_post_meta( $post_id, 'rbfw_inventory', true );
    if ( empty( $inventory ) || ! is_array( $inventory ) ) {
        return [];
    }

    // Candidate dates = every booked date; a date with no bookings can't be sold out.
    $candidates = [];
    foreach ( $inventory as $inv ) {
        if ( ! empty( $inv['booked_dates'] ) && is_array( $inv['booked_dates'] ) ) {
            foreach ( $inv['booked_dates'] as $d ) {
                $candidates[ $d ] = true;
            }
        }
    }

    // With item variations enabled, a date is also fully sold out when every size is
    // exhausted (no size can be booked, regardless of rate availability).
    $variations_enabled = ( get_post_meta( $post_id, 'rbfw_enable_variations', true ) === 'yes' );
    $variation_values   = array();
    if ( $variations_enabled ) {
        $vdata = get_post_meta( $post_id, 'rbfw_variations_data', true );
        if ( is_array( $vdata ) ) {
            foreach ( $vdata as $grp ) {
                if ( ! empty( $grp['value'] ) && is_array( $grp['value'] ) ) {
                    foreach ( $grp['value'] as $val ) {
                        if ( ! empty( $val['name'] ) ) {
                            $variation_values[] = (string) $val['name'];
                        }
                    }
                }
            }
        }
        $variation_values = array_values( array_unique( $variation_values ) );
    }

    $manage_inventory_as_timely = get_post_meta( $post_id, 'manage_inventory_as_timely', true );
    $sold_out = [];
    foreach ( array_keys( $candidates ) as $date_dmy ) {
        $dt = DateTime::createFromFormat( 'd-m-Y', $date_dmy );
        if ( ! $dt ) {
            continue;
        }
        $date_ymd = $dt->format( 'Y-m-d' );

        if ( 'on' === $manage_inventory_as_timely ) {
            // Hourly inventory is shared across rental options and must be checked
            // against their real time windows. A booking that exhausts 08:00-10:00
            // must not make the whole date unavailable when a later window is free.
            $all_sold_out = ! rbfw_sd_timely_date_has_availability( $post_id, $date_ymd, $sd_data );
        } else {
            $all_sold_out = true;
            foreach ( $types as $type ) {
                if ( (int) rbfw_get_bike_car_sd_available_qty( $post_id, $date_ymd, $type, '' ) > 0 ) {
                    $all_sold_out = false;
                    break;
                }
            }
        }
        if ( ! $all_sold_out && $variations_enabled && ! empty( $variation_values ) && function_exists( 'rbfw_sd_variation_remaining_stock' ) ) {
            $any_size_available = false;
            foreach ( $variation_values as $vv ) {
                $rem = rbfw_sd_variation_remaining_stock( $post_id, array( $date_dmy ), $vv );
                if ( null === $rem || $rem > 0 ) {
                    $any_size_available = true;
                    break;
                }
            }
            if ( ! $any_size_available ) {
                $all_sold_out = true;
            }
        }
        if ( $all_sold_out ) {
            $sold_out[ $date_dmy ] = 0;
        }
    }

    return $sold_out;
}

/**
 * Determine whether a timely single-day item has at least one bookable window.
 *
 * @param int    $post_id Rental item ID.
 * @param string $date_ymd Date in Y-m-d format.
 * @param array  $sd_data Configured rental option rows.
 * @return bool
 */
function rbfw_sd_timely_date_has_availability( $post_id, $date_ymd, $sd_data ) {
    $specific_duration = 'on' === get_post_meta( $post_id, 'enable_specific_duration', true );
    $time_picker       = 'yes' === get_post_meta( $post_id, 'rbfw_enable_time_picker', true );
    $start_times       = [];

    if ( ! $specific_duration ) {
        if ( $time_picker ) {
            $available_times = get_post_meta( $post_id, 'rdfw_available_time', true );
            $available_times = is_array( $available_times ) ? $available_times : [];
            $particulars     = get_post_meta( $post_id, 'rbfw_particulars_data', true );
            $particulars     = is_array( $particulars ) ? $particulars : [];

            if ( 'on' === get_post_meta( $post_id, 'rbfw_particular_switch', true ) ) {
                foreach ( $particulars as $particular ) {
                    $range_start = isset( $particular['start_date'] ) ? strtotime( $particular['start_date'] ) : false;
                    $range_end   = isset( $particular['end_date'] ) ? strtotime( $particular['end_date'] ) : false;
                    $date        = strtotime( $date_ymd );
                    if ( $date && $range_start && $range_end && $date >= $range_start && $date <= $range_end ) {
                        $available_times = isset( $particular['available_time'] ) && is_array( $particular['available_time'] ) ? $particular['available_time'] : [];
                        break;
                    }
                }
            }

            foreach ( $available_times as $time ) {
                if ( is_array( $time ) ) {
                    if ( isset( $time['status'] ) && 'enabled' !== $time['status'] ) {
                        continue;
                    }
                    $time = isset( $time['time'] ) ? $time['time'] : '';
                }
                if ( '' !== $time ) {
                    $start_times[] = $time;
                }
            }
        } else {
            $start_times[] = '00:00';
        }
    }

    foreach ( $sd_data as $row ) {
        if ( $specific_duration ) {
            $start_time = isset( $row['start_time'] ) ? $row['start_time'] : '';
            $end_time   = isset( $row['end_time'] ) ? $row['end_time'] : '';
            if ( '' === $start_time || '' === $end_time ) {
                continue;
            }
            $end_date = $date_ymd;
            if ( strtotime( $date_ymd . ' ' . $end_time ) <= strtotime( $date_ymd . ' ' . $start_time ) ) {
                $end_date = gmdate( 'Y-m-d', strtotime( $date_ymd . ' +1 day' ) );
            }
            if ( rbfw_timely_available_quantity_updated( $post_id, $date_ymd, $start_time, $end_date, $end_time ) > 0 ) {
                return true;
            }
            continue;
        }

        $duration = isset( $row['duration'] ) ? (int) $row['duration'] : 0;
        $d_type   = isset( $row['d_type'] ) ? $row['d_type'] : 'Hours';
        if ( $duration <= 0 ) {
            continue;
        }
        $total_hours = ( 'Hours' === $d_type ? $duration : ( 'Days' === $d_type ? $duration * 24 : ( 'Weeks' === $d_type ? $duration * 24 * 7 : $duration * 24 * 30 ) ) );
        foreach ( $start_times as $start_time ) {
            try {
                $end = new DateTime( $date_ymd . ' ' . $start_time );
            } catch ( Exception $e ) {
                continue;
            }
            $end->modify( '+' . $total_hours . ' hours' );
            if ( rbfw_timely_available_quantity_updated( $post_id, $date_ymd, $start_time, $end->format( 'Y-m-d' ), $end->format( 'H:i:s' ) ) > 0 ) {
                return true;
            }
        }
    }

    return false;
}
function total_service_quantity($paraent,$service,$date,$inventory,$inventory_based_on_return,$start_time = null, $end_time = null){
    $total_single_service = 0;
    // Same statuses the booking gate counts (incl. on-hold / pending orders).
    $blocking_statuses = rbfw_get_blocking_order_statuses();

    if(is_array($inventory)){
        foreach($inventory as $item){

            $booked_dates = !empty($item['booked_dates']) ? $item['booked_dates'] : [];

            if(in_array($date,$item['booked_dates']) && array_key_exists($paraent,$item['rbfw_service_infos']) && ( in_array( $item['rbfw_order_status'], $blocking_statuses, true ) || ( 'yes' === $inventory_based_on_return && 'returned' === $item['rbfw_order_status'] ) )){
                $inventory_start_date = $booked_dates[0];
                $inventory_end_date = end($booked_dates);
                $inventory_start_time = $item['rbfw_start_time'];
                $inventory_end_time = $item['rbfw_end_time'];
                $inventory_start_datetime = strtotime($inventory_start_date . ' ' . $inventory_start_time);
                $inventory_end_datetime =  strtotime($inventory_end_date . ' ' . $inventory_end_time);
                if($start_time && $end_time){
                    $pickup_datetime = strtotime($date . ' ' . $start_time);
                    $dropoff_datetime = strtotime($date . ' ' . $end_time);
                    if(!(($inventory_start_datetime>$pickup_datetime && $inventory_start_datetime>$dropoff_datetime) || ($inventory_end_datetime<$pickup_datetime && $inventory_end_datetime<$dropoff_datetime))){
                        foreach ($item['rbfw_service_infos'] as $key=>$single){
                            foreach ($single as $basic_item){
                                if(in_array($service,$basic_item)){
                                    $total_single_service += $basic_item['quantity'];
                                }
                            }
                        }
                    }
                }else{
                    foreach ($item['rbfw_service_infos'] as $key=>$single){
                        foreach ($single as $basic_item){
                            if(in_array($service,$basic_item)){
                                $total_single_service += $basic_item['quantity'];
                            }
                        }
                    }
                }
            }
        }
    }


    return $total_single_service;
}


function total_extra_service_quantity($service,$date,$inventory,$inventory_based_on_return){
    $total_single_service = 0;
    // Same statuses the booking gate counts (incl. on-hold / pending orders).
    $blocking_statuses = rbfw_get_blocking_order_statuses();
    if(!empty($inventory)){
        foreach($inventory as $item){
            if(in_array($date,$item['booked_dates'])  && ( in_array( $item['rbfw_order_status'], $blocking_statuses, true ) || ( 'yes' === $inventory_based_on_return && 'returned' === $item['rbfw_order_status'] ) ) && isset($item['rbfw_service_info'][$service])){
                $total_single_service += $item['rbfw_service_info'][$service];
            }
        }
    }
    return $total_single_service;
}


function total_variant_quantity($field_label,$variation,$date,$inventory,$inventory_based_on_return){

    $total_single_service = 0;
    // Same statuses the booking gate counts (incl. on-hold / pending orders).
    $blocking_statuses = rbfw_get_blocking_order_statuses();
    if(is_array($inventory)){
        foreach($inventory as $item){
            if(!empty($item['rbfw_variation_info'])){
                foreach ($item['rbfw_variation_info'] as $key=>$single){
                    if(in_array($date,$item['booked_dates']) && in_array($variation,$single) && ( in_array( $item['rbfw_order_status'], $blocking_statuses, true ) || ( 'yes' === $inventory_based_on_return && 'returned' === $item['rbfw_order_status'] ) )){
                        $total_single_service += $item['rbfw_item_quantity'];
                    }
                }
            }
        }
    }

    return $total_single_service;
}


/**
 * Compute an rbfw_item's total purchasable stock and total extra-service stock.
 *
 * This mirrors the totals logic used by the inventory table so the summary cards
 * and each table row stay in sync. It is read-only (no side effects).
 *
 * @param int $post_id rbfw_item post ID.
 * @return array{rent_type:string, item_stock:float, es_qty:float}
 */
function rbfw_inventory_item_stock_totals( $post_id ) {

    $rent_type = get_post_meta( $post_id, 'rbfw_item_type', true );
    $rent_type = ! empty( $rent_type ) ? $rent_type : '';

    $rbfw_enable_variations = get_post_meta( $post_id, 'rbfw_enable_variations', true );
    $rbfw_enable_variations = ! empty( $rbfw_enable_variations ) ? $rbfw_enable_variations : 'no';

    $rbfw_variations_data = get_post_meta( $post_id, 'rbfw_variations_data', true );
    $rbfw_variations_data = ! empty( $rbfw_variations_data ) ? $rbfw_variations_data : array();

    $rbfw_resort_room_data = get_post_meta( $post_id, 'rbfw_resort_room_data', true );
    $rbfw_resort_room_data = ! empty( $rbfw_resort_room_data ) ? $rbfw_resort_room_data : array();

    $rbfw_bike_car_sd_data = get_post_meta( $post_id, 'rbfw_bike_car_sd_data', true );
    $rbfw_bike_car_sd_data = ! empty( $rbfw_bike_car_sd_data ) ? $rbfw_bike_car_sd_data : array();

    $manage_inventory_as_timely = get_post_meta( $post_id, 'manage_inventory_as_timely', true );
    $manage_inventory_as_timely = ! empty( $manage_inventory_as_timely ) ? $manage_inventory_as_timely : '';

    $rbfw_extra_service_data = get_post_meta( $post_id, 'rbfw_extra_service_data', true );
    $rbfw_extra_service_data = ! empty( $rbfw_extra_service_data ) ? $rbfw_extra_service_data : array();

    $es_qty = 0;
    foreach ( $rbfw_extra_service_data as $value ) {
        $es_qty += ! empty( $value['service_qty'] ) ? $value['service_qty'] : 0;
    }

    $item_stock = 0;
    if ( 'multiple_items' === $rent_type ) {
        /* A package has no stock of its own — rbfw_item_stock_quantity is often a
           leftover from a rent-type change. Its real capacity is the sum of what
           each sub-item row can offer: a private counter, or the linked item's
           pool capped by the row's Qty. */
        $mi_rows = get_post_meta( $post_id, 'multiple_items_info', true );
        foreach ( (array) $mi_rows as $mi_row ) {
            if ( ! is_array( $mi_row ) ) {
                continue;
            }
            $item_stock += function_exists( 'rbfw_mi_row_display_stock' )
                ? (int) rbfw_mi_row_display_stock( $mi_row )
                : (int) ( $mi_row['available_qty'] ?? 0 );
        }
    } elseif ( $rent_type == 'bike_car_sd' || $rent_type == 'appointment' ) {
        if ( $manage_inventory_as_timely == 'on' ) {
            $timely     = get_post_meta( $post_id, 'rbfw_item_stock_quantity_timely', true );
            $item_stock = ! empty( $timely ) ? $timely : 0;
        } else {
            foreach ( $rbfw_bike_car_sd_data as $bike_car_sd_data ) {
                $item_stock += ! empty( $bike_car_sd_data['qty'] ) ? $bike_car_sd_data['qty'] : 0;
            }
        }
    } elseif ( $rent_type == 'resort' ) {
        foreach ( $rbfw_resort_room_data as $resort_room_data ) {
            $item_stock += ! empty( $resort_room_data['rbfw_room_available_qty'] ) ? $resort_room_data['rbfw_room_available_qty'] : 0;
        }
    } else {
        if ( $rbfw_enable_variations == 'yes' ) {
            foreach ( $rbfw_variations_data as $_variations_data ) {
                if ( ! empty( $_variations_data['value'] ) ) {
                    foreach ( $_variations_data['value'] as $value ) {
                        if ( ! ( empty( $value['quantity'] ) || $value['quantity'] <= 0 ) ) {
                            $item_stock = $value['quantity'] + $item_stock;
                        }
                    }
                }
            }
        } else {
            $stock      = get_post_meta( $post_id, 'rbfw_item_stock_quantity', true );
            $item_stock = ! empty( $stock ) ? $stock : 0;
        }
    }

    return array(
        'rent_type'  => $rent_type,
        'item_stock' => (float) $item_stock,
        'es_qty'     => (float) $es_qty,
    );
}

/**
 * Describe HOW an item's stock is managed, for display on the Inventory page.
 *
 * The page lists every rental type in one table, but "12/20" does not mean the
 * same thing on every row: single-day stock lives on each pricing rate row,
 * single-day in timely mode uses one shared pool allocated by time overlap,
 * multi-day holds one pool across the whole date range, resort is per room type
 * and variations are per value. Naming the model next to the numbers stops the
 * columns being read as one comparable figure.
 *
 * Read-only — this reports on existing meta, it never changes availability math.
 *
 * @param int $post_id rbfw_item post ID.
 * @return array{key:string,label:string,title:string,extra:string}
 */
function rbfw_inventory_stock_model( $post_id ) {
    $rent_type  = get_post_meta( $post_id, 'rbfw_item_type', true );
    $rent_type  = ! empty( $rent_type ) ? $rent_type : '';
    $variations = ( get_post_meta( $post_id, 'rbfw_enable_variations', true ) === 'yes' );
    $timely     = ( get_post_meta( $post_id, 'manage_inventory_as_timely', true ) === 'on' );

    $extra = '';

    if ( 'resort' === $rent_type ) {
        $key   = 'resort';
        $label = __( 'Resort · per room type', 'booking-and-rental-manager-for-woocommerce' );
        $title = __( 'Each room type carries its own available quantity. The total shown is the sum of every room type.', 'booking-and-rental-manager-for-woocommerce' );
    } elseif ( 'multiple_items' === $rent_type ) {
        $key   = 'multi_items';
        $label = __( 'Multiple Items · per sub-item', 'booking-and-rental-manager-for-woocommerce' );
        $title = __( 'Each sub-item carries its own quantity and is booked independently.', 'booking-and-rental-manager-for-woocommerce' );

        /* Rows linked to an existing rental item no longer hold private stock, so
           saying they are booked independently would be wrong for those. */
        $mi_rows   = get_post_meta( $post_id, 'multiple_items_info', true );
        $mi_shared = array();
        if ( is_array( $mi_rows ) && function_exists( 'rbfw_mi_row_source_id' ) ) {
            foreach ( $mi_rows as $mi_row ) {
                $mi_source = rbfw_mi_row_source_id( $mi_row );
                if ( $mi_source ) {
                    $mi_shared[ $mi_source ] = rbfw_mi_source_title( $mi_source );
                }
            }
        }
        if ( ! empty( $mi_shared ) ) {
            $label = __( 'Multiple Items · shared inventory', 'booking-and-rental-manager-for-woocommerce' );
            $title = sprintf(
                /* translators: %s: comma-separated list of linked rental item names. */
                __( 'Some sub-items draw their stock from an existing rental item (%s) instead of a private counter, so bookings made here and on that item reduce the same pool.', 'booking-and-rental-manager-for-woocommerce' ),
                implode( ', ', array_filter( $mi_shared ) )
            );
        }
    } elseif ( 'bike_car_sd' === $rent_type || 'appointment' === $rent_type ) {
        $type_name = ( 'appointment' === $rent_type )
            ? __( 'Appointment', 'booking-and-rental-manager-for-woocommerce' )
            : __( 'Single Day', 'booking-and-rental-manager-for-woocommerce' );

        /* Matches rbfw_inventory_item_stock_totals(), which honours the timely
           pool for both types — badge, table total and modal must not disagree. */
        if ( $timely ) {
            $key   = 'sd_timely';
            /* translators: %s: rental type name (Single Day). */
            $label = sprintf( __( '%s · timely pool', 'booking-and-rental-manager-for-woocommerce' ), $type_name );
            $title = __( 'One shared pool (Pricing → Stock Quantity) allocated by pickup/drop-off time overlap, not per rental option.', 'booking-and-rental-manager-for-woocommerce' );
        } else {
            $key   = 'sd_rate';
            /* translators: %s: rental type name (Single Day / Appointment). */
            $label = sprintf( __( '%s · per rate', 'booking-and-rental-manager-for-woocommerce' ), $type_name );
            $title = __( 'Every rental option row carries its own Stock/Day on the Pricing tab. The total shown is the sum of those rows, and a date is sold out only when every option reaches zero.', 'booking-and-rental-manager-for-woocommerce' );
        }

        if ( $variations && 'appointment' !== $rent_type ) {
            $extra = __( '+ per size', 'booking-and-rental-manager-for-woocommerce' );
        }
    } elseif ( $variations ) {
        $key   = 'md_size';
        $label = __( 'Multi-Day · per size', 'booking-and-rental-manager-for-woocommerce' );
        $title = __( 'Each variation value holds its own stock for the whole booked date range. The total shown is the sum of every value.', 'booking-and-rental-manager-for-woocommerce' );
    } else {
        $key   = 'md_pool';
        $label = __( 'Multi-Day · shared pool', 'booking-and-rental-manager-for-woocommerce' );
        $title = __( 'One stock quantity (Inventory tab) held on every date of a booking until it is released.', 'booking-and-rental-manager-for-woocommerce' );
    }

    return array(
        'key'   => $key,
        'label' => $label,
        'title' => $title,
        'extra' => $extra,
    );
}

/**
 * Visual state for a stock pill: 'full' (green), 'zero' (red) or '' (neutral).
 *
 * @param float $remain Remaining/available quantity.
 * @param float $total  Total quantity.
 * @return string
 */
function rbfw_inv_stock_state( $remain, $total ) {
    $remain = (float) $remain;
    $total  = (float) $total;
    if ( $total <= 0 || $remain <= 0 ) {
        return 'zero';
    }
    if ( $remain >= $total ) {
        return 'full';
    }
    return '';
}

/**
 * Return an inline SVG icon (self-contained — no icon font / CDN dependency).
 *
 * The plugin's bundled Font Awesome ships without its webfont files, so icon
 * fonts do not render in this admin. Inline SVG removes that dependency
 * entirely. Icons inherit colour via `currentColor` and size via `1em`.
 *
 * @param string $name        Icon key.
 * @param string $extra_class Optional extra class on the <svg>.
 * @return string Safe, static SVG markup.
 */
function rbfw_inv_icon( $name, $extra_class = '' ) {
    $paths = array(
        'box'      => '<path d="M12 3l8 4.5v9L12 21l-8-4.5v-9z"/><path d="M12 12l8-4.5"/><path d="M12 12v9"/><path d="M12 12L4 7.5"/>',
        'filter'   => '<path d="M4 5h16l-6.5 8v5.5l-3 1.5V13z"/>',
        'x'        => '<path d="M18 6L6 18"/><path d="M6 6l12 12"/>',
        'refresh'  => '<path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 4v5h-5"/>',
        'layers'   => '<path d="M12 3l9 5-9 5-9-5z"/><path d="M3 13l9 5 9-5"/>',
        'sparkles' => '<path d="M12 3l1.7 4.6L18 9l-4.3 1.4L12 15l-1.7-4.6L6 9l4.3-1.4z"/><path d="M18 14l.8 2.2L21 17l-2.2.8L18 20l-.8-2.2L15 17l2.2-.8z"/>',
        'tag'      => '<path d="M3 4h8l9 9-7 7-9-9z"/><circle cx="7.5" cy="8.5" r="1.5"/>',
        'bed'      => '<path d="M3 7v12"/><path d="M3 13h18v6"/><path d="M21 13v-1a3 3 0 0 0-3-3H8v4"/><circle cx="6.5" cy="10.5" r="1.5"/>',
        'car'      => '<path d="M5 13l1.6-4.4A2 2 0 0 1 8.5 7h7a2 2 0 0 1 1.9 1.6L19 13"/><path d="M4 13h16v4H4z"/><circle cx="7.5" cy="17.5" r="1.5"/><circle cx="16.5" cy="17.5" r="1.5"/>',
        'clone'    => '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M4 16V6a2 2 0 0 1 2-2h10"/>',
        'chev_l'   => '<path d="M15 6l-6 6 6 6"/>',
        'chev_r'   => '<path d="M9 6l6 6-6 6"/>',
        'clock'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7.5V12l3 2"/>',
        'plus'     => '<path d="M12 5v14"/><path d="M5 12h14"/>',
        'pencil'   => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13.5 6.5l4 4"/>',
        'lock'     => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'trash'    => '<path d="M4 7h16"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M6 7l1 13h10l1-13"/><path d="M9 7V4h6v3"/>',
        'check'    => '<path d="M5 12l5 5 9-11"/>',
        'clipboard' => '<rect x="8" y="3.5" width="8" height="4" rx="1.5"/><path d="M9 5.5H6.5A1.5 1.5 0 0 0 5 7v12.5A1.5 1.5 0 0 0 6.5 21h11a1.5 1.5 0 0 0 1.5-1.5V7a1.5 1.5 0 0 0-1.5-1.5H15"/><path d="M8.5 12h7"/><path d="M8.5 16h5"/>',
        'file'     => '<path d="M14 3v5h5"/><path d="M14 3H6.5A1.5 1.5 0 0 0 5 4.5v15A1.5 1.5 0 0 0 6.5 21h11a1.5 1.5 0 0 0 1.5-1.5V8z"/><path d="M9 13h6"/><path d="M9 17h5"/>',
        'search'   => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>',
        'eye'      => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/>',
        'calendar' => '<rect x="4" y="5" width="16" height="16" rx="2"/><path d="M4 10h16"/><path d="M8 3v4"/><path d="M16 3v4"/>',
        'receipt'  => '<path d="M6 3h12v18l-2.2-1.5L13.5 21 12 19.5 10.5 21 8.2 19.5 6 21z"/><path d="M9 8h6"/><path d="M9 12h6"/>',
        'calculator' => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 7h6"/><path d="M8.5 12h.01"/><path d="M12 12h.01"/><path d="M15.5 12h.01"/><path d="M8.5 16h.01"/><path d="M12 16h.01"/><path d="M15.5 16h.01"/>',
        'download' => '<path d="M12 4v11"/><path d="M7 11l5 5 5-5"/><path d="M5 20h14"/>',
        'file_csv' => '<path d="M14 3v5h5"/><path d="M14 3H6.5A1.5 1.5 0 0 0 5 4.5v15A1.5 1.5 0 0 0 6.5 21h11a1.5 1.5 0 0 0 1.5-1.5V8z"/><path d="M8.5 14h2"/><path d="M13.5 14h2"/><path d="M8.5 17h2"/><path d="M13.5 17h2"/>',
        'file_pdf' => '<path d="M14 3v5h5"/><path d="M14 3H6.5A1.5 1.5 0 0 0 5 4.5v15A1.5 1.5 0 0 0 6.5 21h11a1.5 1.5 0 0 0 1.5-1.5V8z"/><path d="M8.5 13v4"/><path d="M8.5 13h1.2a1.2 1.2 0 0 1 0 2.4H8.5"/><path d="M13 13v4h1a1.5 1.5 0 0 0 1.5-1.5v-1A1.5 1.5 0 0 0 14 13z"/>',
        'sliders'  => '<path d="M4 6h10"/><path d="M18 6h2"/><circle cx="16" cy="6" r="2"/><path d="M4 12h2"/><path d="M10 12h10"/><circle cx="8" cy="12" r="2"/><path d="M4 18h10"/><path d="M18 18h2"/><circle cx="16" cy="18" r="2"/>',
        'chevron_down' => '<path d="M6 9l6 6 6-6"/>',
    );

    if ( ! isset( $paths[ $name ] ) ) {
        return '';
    }

    $class = 'rbfw_inv_ic' . ( $extra_class ? ' ' . $extra_class : '' );

    return '<svg class="' . esc_attr( $class ) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
}

function rbfw_inventory_page(){
    $args = array(
        'post_type'              => 'rbfw_item',
        'order'                  => 'DESC',
        'posts_per_page'         => -1,
        'update_post_meta_cache' => true,
        'update_term_meta_cache' => true,
    );
    $query = new WP_Query( $args );
    $total_items = (int) $query->found_posts;

    /* Summary stats for the cards (read-only). */
    $in_stock     = 0;
    $out_of_stock = 0;
    $with_extra   = 0;
    if ( ! empty( $query->posts ) ) {
        foreach ( $query->posts as $inv_post ) {
            $totals = rbfw_inventory_item_stock_totals( $inv_post->ID );
            if ( $totals['item_stock'] > 0 ) {
                $in_stock++;
            } else {
                $out_of_stock++;
            }
            if ( $totals['es_qty'] > 0 ) {
                $with_extra++;
            }
        }
    }
    ?>
    <div class="rbfw_inv rbfw_inventory_page_wrap wrap">

        <!-- Header -->
        <div class="rbfw_inv_header">
            <div class="rbfw_inv_title">
                <?php echo rbfw_inv_icon('box'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?>
                <h1><?php esc_html_e('Inventory','booking-and-rental-manager-for-woocommerce'); ?></h1>
                <span class="rbfw_inv_badge"><?php
                    /* translators: %s: number of inventory items. */
                    echo esc_html( sprintf( _n( '%s Item', '%s Items', $total_items, 'booking-and-rental-manager-for-woocommerce' ), number_format_i18n( $total_items ) ) );
                ?></span>
            </div>
        </div>
        <hr class="wp-header-end">

        <!-- Stat cards -->
        <div class="rbfw_inv_stats">
            <div class="rbfw_inv_stat_card">
                <div class="rbfw_inv_stat_label"><?php esc_html_e('Total Items','booking-and-rental-manager-for-woocommerce'); ?></div>
                <div class="rbfw_inv_stat_value"><?php echo esc_html( number_format_i18n( $total_items ) ); ?></div>
                <div class="rbfw_inv_stat_sub"><?php esc_html_e('As of today','booking-and-rental-manager-for-woocommerce'); ?></div>
            </div>
            <div class="rbfw_inv_stat_card rbfw_inv_green">
                <div class="rbfw_inv_stat_label"><?php esc_html_e('In Stock','booking-and-rental-manager-for-woocommerce'); ?></div>
                <div class="rbfw_inv_stat_value"><?php echo esc_html( number_format_i18n( $in_stock ) ); ?></div>
                <div class="rbfw_inv_stat_sub"><?php esc_html_e('Items available','booking-and-rental-manager-for-woocommerce'); ?></div>
            </div>
            <div class="rbfw_inv_stat_card">
                <div class="rbfw_inv_stat_label"><?php esc_html_e('Out of Stock','booking-and-rental-manager-for-woocommerce'); ?></div>
                <div class="rbfw_inv_stat_value"><?php echo esc_html( number_format_i18n( $out_of_stock ) ); ?></div>
                <div class="rbfw_inv_stat_sub"><?php esc_html_e('Needs restock','booking-and-rental-manager-for-woocommerce'); ?></div>
            </div>
            <div class="rbfw_inv_stat_card rbfw_inv_blue">
                <div class="rbfw_inv_stat_label"><?php esc_html_e('Extra Services','booking-and-rental-manager-for-woocommerce'); ?></div>
                <div class="rbfw_inv_stat_value"><?php echo esc_html( number_format_i18n( $with_extra ) ); ?></div>
                <div class="rbfw_inv_stat_sub"><?php esc_html_e('With extra stock','booking-and-rental-manager-for-woocommerce'); ?></div>
            </div>
        </div>

        <?php
        /* Remember the chosen tab across reloads: the JS mirrors the selection
         * into the ?inv_tab= query param, which we honour here so the page
         * re-renders on the same tab (no flash of the wrong panel). */
        $rbfw_inv_active_tab = ( isset( $_GET['inv_tab'] ) && 'location' === sanitize_key( wp_unslash( $_GET['inv_tab'] ) ) ) ? 'location' : 'item';
        ?>
        <!-- Tab switcher: By Item (existing table) / By Location -->
        <div class="rbfw_inv_tabs">
            <button type="button" class="rbfw_inv_tab <?php echo 'item' === $rbfw_inv_active_tab ? 'active' : ''; ?>" data-tab="item"><?php esc_html_e( 'By Item', 'booking-and-rental-manager-for-woocommerce' ); ?></button>
            <button type="button" class="rbfw_inv_tab <?php echo 'location' === $rbfw_inv_active_tab ? 'active' : ''; ?>" data-tab="location"><?php esc_html_e( 'By Location', 'booking-and-rental-manager-for-woocommerce' ); ?></button>
        </div>

        <!-- By Item panel -->
        <div class="rbfw_inv_tab_panel <?php echo 'item' === $rbfw_inv_active_tab ? '' : 'rbfw_inv_hidden'; ?>" data-panel="item">

        <!-- Filter bar -->
        <div class="rbfw_inv_filters rbfw_inventory_page_filter">
            <div class="rbfw_inv_filter_group rbfw_inventory_filter_input_group">
                <label><?php esc_html_e('Date','booking-and-rental-manager-for-woocommerce'); ?></label>
                <input type="text" class="rbfw_inventory_filter_date" placeholder="dd-mm-yyyy"/>
            </div>
            <div class="rbfw_inv_filter_group rbfw_inventory_filter_input_group">
                <label><?php esc_html_e('Start Time','booking-and-rental-manager-for-woocommerce'); ?></label>
                <input type="time" id="rbfw_inventory_event_start_time" value="">
            </div>
            <div class="rbfw_inv_filter_group rbfw_inventory_filter_input_group">
                <label><?php esc_html_e('End Time','booking-and-rental-manager-for-woocommerce'); ?></label>
                <input type="time" id="rbfw_inventory_event_end_time" value="">
            </div>
            <div class="rbfw_inv_filter_actions">
                <button type="button" class="rbfw_inv_btn rbfw_inv_btn_primary rbfw_inventory_filter_btn">
                    <?php echo rbfw_inv_icon('filter'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?> <?php esc_html_e('Filter','booking-and-rental-manager-for-woocommerce'); ?>
                </button>
                <button type="button" class="rbfw_inv_btn rbfw_inv_btn_reset rbfw_inventory_reset_btn">
                    <?php echo rbfw_inv_icon('x'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?> <?php esc_html_e('Reset','booking-and-rental-manager-for-woocommerce'); ?>
                </button>
                <button type="button" class="rbfw_inv_btn rbfw_inv_btn_refresh rbfw_inventory_refresh_btn">
                    <?php echo rbfw_inv_icon('refresh'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?> <?php esc_html_e('Refresh','booking-and-rental-manager-for-woocommerce'); ?>
                </button>
            </div>
        </div>

        <!-- Table card -->
        <div class="rbfw_inv_card">
            <div class="rbfw_inv_table_scroll">
                <div class="rbfw_inventory_page_table_wrap">
                    <?php echo wp_kses(rbfw_inventory_page_table($query),rbfw_allowed_html()); ?>
                </div>
            </div>
            <div class="rbfw_inv_footer">
                <span class="rbfw_inv_row_info"></span>
                <div class="rbfw_inv_pager"></div>
            </div>
        </div>
        </div><!-- /By Item panel -->

        <!-- By Location panel -->
        <div class="rbfw_inv_tab_panel <?php echo 'location' === $rbfw_inv_active_tab ? '' : 'rbfw_inv_hidden'; ?>" data-panel="location">
            <div class="rbfw_inv_filters rbfw_inv_loc_filters">
                <div class="rbfw_inv_filter_group">
                    <label><?php esc_html_e( 'Date', 'booking-and-rental-manager-for-woocommerce' ); ?></label>
                    <input type="date" class="rbfw_inv_loc_date" value="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>">
                </div>
                <div class="rbfw_inv_filter_group">
                    <label><?php esc_html_e( 'End Date (optional)', 'booking-and-rental-manager-for-woocommerce' ); ?></label>
                    <input type="date" class="rbfw_inv_loc_end_date" value="">
                </div>
                <div class="rbfw_inv_filter_actions">
                    <button type="button" class="rbfw_inv_btn rbfw_inv_btn_primary rbfw_inv_loc_filter_btn">
                        <?php echo rbfw_inv_icon( 'filter' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?> <?php esc_html_e( 'Filter', 'booking-and-rental-manager-for-woocommerce' ); ?>
                    </button>
                    <button type="button" class="rbfw_inv_btn rbfw_inv_btn_reset rbfw_inv_loc_reset_btn">
                        <?php echo rbfw_inv_icon( 'x' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?> <?php esc_html_e( 'Reset', 'booking-and-rental-manager-for-woocommerce' ); ?>
                    </button>
                </div>
            </div>
            <div class="rbfw_inv_card">
                <div class="rbfw_inv_loc_table_wrap">
                    <?php echo wp_kses( rbfw_inventory_location_table( $query ), rbfw_allowed_html() ); ?>
                </div>
            </div>
        </div>
    </div>
    <div id="rbfw_stock_view_result_wrap">
        <div id="rbfw_stock_view_result_inner_wrap"></div>
    </div>
    <div class="rbfw-inventory-page-ph">
        <div class="rbfw-ph-item">
            <div class="rbfw-ph-col-12">
                <div class="rbfw-ph-row">
                    <div class="rbfw-ph-col-12 big"></div>
                </div>
                <div class="rbfw-ph-row">
                    <?php for ($i=0; $i < $total_items; $i++) { ?>
                        <div class="rbfw-ph-col-12"></div>
                    <?php } ?>
                </div>
            </div>
        </div>
    </div>
    <?php
}

/**
 * Location-wise inventory table for the Inventory page's "By Location" tab.
 *
 * Groups every rental item that has Location Inventory & Price enabled by its
 * pickup location and shows, per location, each item's configured stock, the
 * units booked in the selected date/range, and remaining availability. Reuses
 * the same helpers the booking form uses so the numbers match what customers
 * see: rbfw_get_location_inventory() (configured stock) and
 * rbfw_location_sold_qty() (peak booked units in the window).
 *
 * @param WP_Query    $query All rbfw_item posts.
 * @param string|null $date  Selected date (d-m-Y or Y-m-d); defaults to today.
 * @param string|null $start Optional range start (used with $end).
 * @param string|null $end   Optional range end.
 * @return string HTML (safe for wp_kses( ..., rbfw_allowed_html() )).
 */
function rbfw_inventory_location_table( $query, $date = null, $start = null, $end = null ) {
    $norm = static function ( $s ) {
        $s = is_string( $s ) ? trim( $s ) : '';
        if ( '' === $s ) {
            return '';
        }
        $ts = strtotime( $s );
        return $ts ? gmdate( 'Y-m-d', $ts ) : '';
    };

    $start_ymd = $norm( $start );
    $end_ymd   = $norm( $end );
    if ( '' === $start_ymd || '' === $end_ymd ) {
        $single    = $norm( $date );
        $single    = '' !== $single ? $single : current_time( 'Y-m-d' );
        $start_ymd = $single;
        $end_ymd   = $single;
    }
    if ( strtotime( $end_ymd ) < strtotime( $start_ymd ) ) {
        $end_ymd = $start_ymd;
    }

    /* Location slug => display name. */
    $loc_names = array();
    $terms     = get_terms( array( 'taxonomy' => 'rbfw_item_location', 'hide_empty' => false ) );
    if ( ! is_wp_error( $terms ) && $terms ) {
        foreach ( $terms as $t ) {
            /* Key by both the term slug and sanitize_title(name): location
             * inventory rows are keyed by the sanitized name, which usually —
             * but not always — equals the term slug. */
            $loc_names[ $t->slug ]                    = $t->name;
            $loc_names[ sanitize_title( $t->name ) ]  = $t->name;
        }
    }

    /* Group items under each location they offer. Read $query->posts directly
     * (not the have_posts() loop pointer, which the item table already consumed
     * on initial page render). */
    $by_location = array();
    $items       = ( $query instanceof WP_Query ) ? (array) $query->posts : array();
    if ( ! empty( $items ) ) {
        foreach ( $items as $item ) {
            $item_id = (int) $item->ID;
            $conf    = function_exists( 'rbfw_get_location_inventory' ) ? rbfw_get_location_inventory( $item_id ) : array();
            if ( empty( $conf ) ) {
                continue;
            }
            foreach ( $conf as $slug => $row ) {
                $stock  = (int) ( isset( $row['stock'] ) ? $row['stock'] : 0 );
                $booked = function_exists( 'rbfw_location_sold_qty' ) ? (int) rbfw_location_sold_qty( $item_id, $slug, $start_ymd, $end_ymd ) : 0;
                $by_location[ $slug ][] = array(
                    'name'   => get_the_title( $item_id ),
                    'stock'  => $stock,
                    'booked' => $booked,
                    'avail'  => max( 0, $stock - $booked ),
                );
            }
        }
    }

    ob_start();

    if ( empty( $by_location ) ) {
        ?>
        <div class="rbfw_inv_loc_empty">
            <p><?php esc_html_e( 'No items have Location Inventory & Price enabled yet. Turn it on for an item (Location tab) and set per-location stock to see it here.', 'booking-and-rental-manager-for-woocommerce' ); ?></p>
        </div>
        <?php
        return ob_get_clean();
    }

    /* Stable, name-sorted location order. */
    uksort( $by_location, static function ( $a, $b ) use ( $loc_names ) {
        return strcasecmp( isset( $loc_names[ $a ] ) ? $loc_names[ $a ] : $a, isset( $loc_names[ $b ] ) ? $loc_names[ $b ] : $b );
    } );

    foreach ( $by_location as $slug => $rows ) {
        $loc_name  = isset( $loc_names[ $slug ] ) ? $loc_names[ $slug ] : $slug;
        $tot_stock = 0;
        $tot_book  = 0;
        $tot_avail = 0;
        foreach ( $rows as $r ) {
            $tot_stock += $r['stock'];
            $tot_book  += $r['booked'];
            $tot_avail += $r['avail'];
        }
        ?>
        <div class="rbfw_inv_loc_group">
            <div class="rbfw_inv_loc_head">
                <div class="rbfw_inv_loc_head_main">
                    <span class="rbfw_inv_loc_title"><?php echo esc_html( $loc_name ); ?></span>
                    <span class="rbfw_inv_loc_count"><?php echo esc_html( sprintf( _n( '%s item', '%s items', count( $rows ), 'booking-and-rental-manager-for-woocommerce' ), number_format_i18n( count( $rows ) ) ) ); ?></span>
                </div>
                <div class="rbfw_inv_loc_head_stats">
                    <span class="rbfw_inv_loc_stat"><?php esc_html_e( 'Stock', 'booking-and-rental-manager-for-woocommerce' ); ?> <span class="rbfw_inv_loc_num"><?php echo esc_html( number_format_i18n( $tot_stock ) ); ?></span></span>
                    <span class="rbfw_inv_loc_stat"><?php esc_html_e( 'Booked', 'booking-and-rental-manager-for-woocommerce' ); ?> <span class="rbfw_inv_loc_num"><?php echo esc_html( number_format_i18n( $tot_book ) ); ?></span></span>
                    <span class="rbfw_inv_loc_stat"><?php esc_html_e( 'Available', 'booking-and-rental-manager-for-woocommerce' ); ?> <span class="rbfw_inv_loc_num"><?php echo esc_html( number_format_i18n( $tot_avail ) ); ?></span></span>
                </div>
            </div>
            <table class="rbfw_inv_table rbfw_inv_loc_table">
                <thead class="rbfw_inv_thead">
                <tr class="rbfw_inv_thead_row">
                    <th class="rbfw_inv_th_left"><?php esc_html_e( 'Item Name', 'booking-and-rental-manager-for-woocommerce' ); ?></th>
                    <th class="rbfw_text_center"><?php esc_html_e( 'Stock', 'booking-and-rental-manager-for-woocommerce' ); ?></th>
                    <th class="rbfw_text_center"><?php esc_html_e( 'Booked', 'booking-and-rental-manager-for-woocommerce' ); ?></th>
                    <th class="rbfw_text_center"><?php esc_html_e( 'Available', 'booking-and-rental-manager-for-woocommerce' ); ?></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ( $rows as $r ) : ?>
                    <tr>
                        <td class="rbfw_inv_th_left"><?php echo esc_html( $r['name'] ); ?></td>
                        <td class="rbfw_text_center"><?php echo esc_html( number_format_i18n( $r['stock'] ) ); ?></td>
                        <td class="rbfw_text_center"><?php echo esc_html( number_format_i18n( $r['booked'] ) ); ?></td>
                        <td class="rbfw_text_center"><span class="rbfw_inv_avail_badge <?php echo $r['avail'] > 0 ? 'is_in' : 'is_out'; ?>"><?php echo esc_html( number_format_i18n( $r['avail'] ) ); ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    return ob_get_clean();
}

/* AJAX: re-render the "By Location" table for a chosen date / range. */
add_action( 'wp_ajax_rbfw_get_location_stock_by_filter', 'rbfw_get_location_stock_by_filter' );
function rbfw_get_location_stock_by_filter() {
    check_ajax_referer( 'rbfw_get_location_stock_action', 'nonce' );
    if ( ! current_user_can( 'edit_posts' ) ) {
        wp_send_json_error( 'Unauthorized access', 403 );
    }
    $selected_date = isset( $_POST['selected_date'] ) ? sanitize_text_field( wp_unslash( $_POST['selected_date'] ) ) : '';
    $start_date    = isset( $_POST['start_date'] ) ? sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) : '';
    $end_date      = isset( $_POST['end_date'] ) ? sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) : '';
    $query         = new WP_Query( array(
        'post_type'              => 'rbfw_item',
        'order'                  => 'DESC',
        'posts_per_page'         => -1,
        'update_post_meta_cache' => true,
        'update_term_meta_cache' => true,
    ) );
    echo wp_kses( rbfw_inventory_location_table( $query, $selected_date, $start_date, $end_date ), rbfw_allowed_html() );
    wp_die();
}

function rbfw_check_available_by_specific_date_md($post_id, $specific_date = null){

    $rbfw_enable_variations_raw = get_post_meta( $post_id, 'rbfw_enable_variations', true );
    $rbfw_enable_variations     = ! empty( $rbfw_enable_variations_raw ) ? $rbfw_enable_variations_raw : 'no';
    $rbfw_variations_data_raw   = get_post_meta( $post_id, 'rbfw_variations_data', true );
    $rbfw_variations_data       = ! empty( $rbfw_variations_data_raw ) ? $rbfw_variations_data_raw : [];

    $rbfw_item_stock_quantity = 0;

    if($rbfw_enable_variations=='yes'){
        foreach ($rbfw_variations_data as $_variations_data) {
            if(!empty($_variations_data['value'])){
                foreach ($_variations_data['value'] as $value) {
                    if(empty($value['quantity']) || $value['quantity'] <= 0){
                        ////
                    } else{
                        $rbfw_item_stock_quantity =  $value['quantity'] + $rbfw_item_stock_quantity;
                    }
                }
            }
        }
    }else{
        $rbfw_item_stock_quantity_raw = get_post_meta( $post_id, 'rbfw_item_stock_quantity', true );
        $rbfw_item_stock_quantity     = ! empty( $rbfw_item_stock_quantity_raw ) ? $rbfw_item_stock_quantity_raw : 0;
    }

    $rbfw_inventory_raw = get_post_meta( $post_id, 'rbfw_inventory', true );
    $rbfw_inventory     = ! empty( $rbfw_inventory_raw ) ? $rbfw_inventory_raw : [];

    $inventory_based_on_return      = rbfw_get_option( 'inventory_based_on_return', 'rbfw_basic_gen_settings' );
    $mepp_reduce_stock_md           = get_option( 'mepp_reduce_stock', 'full' );
    $inventory_managed_order_status = rbfw_get_option( 'inventory_managed_order_status', 'rbfw_basic_gen_settings' );
    $inventory_managed_order_status = is_array( $inventory_managed_order_status ) ? $inventory_managed_order_status : [
        'processing' => 'processing',
        'completed'  => 'completed',
    ];
    // Plus the statuses the booking gate counts (on-hold / pending), so this matches it.
    $inventory_managed_order_status = array_merge( array_values( $inventory_managed_order_status ), rbfw_get_blocking_order_statuses() );

    $remaining_item_stock = $rbfw_item_stock_quantity;
    $sold_item_qty = 0;

    if(!empty($rbfw_inventory)){
        foreach ($rbfw_inventory as $key => $inventory) {
            $booked_dates = !empty($inventory['booked_dates']) ? $inventory['booked_dates'] : [];

            $partial_stock = true;
            if($inventory['rbfw_order_status'] == 'partially-paid' && $mepp_reduce_stock_md=='deposit'){
                $partial_stock = false;
            }

            $checkValues = $inventory['rbfw_order_status'];

            if ( in_array($specific_date, $booked_dates) && (in_array($checkValues, $inventory_managed_order_status) || $inventory['rbfw_order_status'] == 'picked' || (($inventory_based_on_return=='yes')?$inventory['rbfw_order_status'] == 'returned':'')) && $partial_stock ){
                $rbfw_item_quantity = !empty($inventory['rbfw_item_quantity']) ? $inventory['rbfw_item_quantity'] : 0;
                $sold_item_qty += $rbfw_item_quantity;
            }
        }
        $remaining_item_stock = $rbfw_item_stock_quantity - (int)$sold_item_qty;

    }

    return $remaining_item_stock;
}



function rbfw_inventory_page_table($query, $date = null, $start_time = null, $end_time = null){

    ob_start();
    $inventory_based_on_return = rbfw_get_option('inventory_based_on_pickup_return','rbfw_basic_gen_settings');
    ?>
    <table class="rbfw_inv_table">
        <thead  class="rbfw_inv_thead">
        <tr class="rbfw_inv_thead_row">
            <th><?php esc_html_e('Date','booking-and-rental-manager-for-woocommerce'); ?></th>
            <th class="rbfw_inv_th_left"><?php esc_html_e('Item Name','booking-and-rental-manager-for-woocommerce'); ?></th>
            <th class="rbfw_text_center"><?php esc_html_e('Item Stock','booking-and-rental-manager-for-woocommerce'); ?></th>
            <th class="rbfw_text_center"><?php esc_html_e('Item Sold Qty','booking-and-rental-manager-for-woocommerce'); ?></th>
            <th class="rbfw_text_center"><?php esc_html_e('Extra Service Stock','booking-and-rental-manager-for-woocommerce'); ?></th>
            <th class="rbfw_text_center"><?php esc_html_e('Extra Service Sold Qty','booking-and-rental-manager-for-woocommerce'); ?></th>
            <th class="rbfw_text_center"><?php esc_html_e('Category Service','booking-and-rental-manager-for-woocommerce'); ?></th>
            <th class="rbfw_text_center"><?php esc_html_e('Category Service Sold Qty','booking-and-rental-manager-for-woocommerce'); ?></th>
        </tr>
        </thead>
        <tbody>
        <?php
        $tbl_inventory_based_on_return = rbfw_get_option( 'inventory_based_on_return', 'rbfw_basic_gen_settings' );
        $tbl_mepp_reduce_stock         = get_option( 'mepp_reduce_stock', 'full' );
        $tbl_inv_managed_order_status  = rbfw_get_option( 'inventory_managed_order_status', 'rbfw_basic_gen_settings' );
        $tbl_inv_managed_order_status  = is_array( $tbl_inv_managed_order_status ) ? $tbl_inv_managed_order_status : [
            'processing' => 'processing',
            'completed'  => 'completed',
        ];
        // Plus the statuses the booking gate counts (on-hold / pending), so this matches it.
        $tbl_inv_managed_order_status  = array_merge( array_values( $tbl_inv_managed_order_status ), rbfw_get_blocking_order_statuses() );
        if ( $query->have_posts() ) {
            while ( $query->have_posts() ) {
                $query->the_post();
                global $post;
                $post_id = $post->ID;

                /* Total item stock + total extra-service stock (shared with the summary cards). */
                $stock_totals             = rbfw_inventory_item_stock_totals( $post_id );
                $rent_type                = $stock_totals['rent_type'];
                $rbfw_item_stock_quantity = $stock_totals['item_stock'];
                $total_es_qty             = $stock_totals['es_qty'];

                /* How this row's stock is managed — the Item Stock column means a
                   different thing per rental type, so label it inline. */
                $stock_model = rbfw_inventory_stock_model( $post_id );

                if ( !empty($date) ){
                    $current_date = $date;
                } else {
                    $current_date = date_i18n('d-m-Y');
                }

                $rbfw_inventory_raw = get_post_meta( $post_id, 'rbfw_inventory', true );
                $rbfw_inventory     = ! empty( $rbfw_inventory_raw ) ? $rbfw_inventory_raw : [];

                $inventory_based_on_return      = $tbl_inventory_based_on_return;
                $mepp_reduce_stock_table        = $tbl_mepp_reduce_stock;
                $inv_managed_order_status_table = $tbl_inv_managed_order_status;

                $remaining_item_stock = $rbfw_item_stock_quantity;
                $remaining_es_stock = $total_es_qty;
                $sold_item_qty = 0;
                $sold_es_qty = 0;

                if(!empty($rbfw_inventory)){
                    foreach ($rbfw_inventory as $key => $inventory) {
                        $booked_dates = !empty($inventory['booked_dates']) ? $inventory['booked_dates'] : [];

                        $partial_stock = true;
                        if($inventory['rbfw_order_status'] == 'partially-paid' && $mepp_reduce_stock_table=='deposit'){
                            $partial_stock = false;
                        }

                        $inventory_managed_order_status = $inv_managed_order_status_table;
                        $checkValues = $inventory['rbfw_order_status'];

                        if ( in_array($current_date, $booked_dates) && (in_array($checkValues, $inventory_managed_order_status) || $inventory['rbfw_order_status'] == 'picked' || (($inventory_based_on_return=='yes')?$inventory['rbfw_order_status'] == 'returned':'')) && $partial_stock ){
                            $rbfw_type_info = !empty($inventory['rbfw_type_info']) ? $inventory['rbfw_type_info'] : [];
                            $rbfw_variation_info = !empty($inventory['rbfw_variation_info']) ? $inventory['rbfw_variation_info'] : [];
                            $rbfw_service_info = !empty($inventory['rbfw_service_info']) ? $inventory['rbfw_service_info'] : [];
                            $rbfw_item_quantity = !empty($inventory['rbfw_item_quantity']) ? $inventory['rbfw_item_quantity'] : 0;

                            if( $rent_type == 'multiple_items' ) {
                                /* Package bookings record their chosen sub-items under
                                   rbfw_service_info as { item_name, item_qty }; the line's
                                   rbfw_item_quantity is always 1 and would undercount. */
                                if ( ! empty( $rbfw_service_info ) ) {
                                    foreach ( $rbfw_service_info as $mi_line ) {
                                        if ( is_array( $mi_line ) && isset( $mi_line['item_qty'] ) ) {
                                            $sold_item_qty += max( 0, (int) $mi_line['item_qty'] );
                                        }
                                    }
                                }
                            } elseif($rent_type == 'bike_car_sd' || $rent_type == 'appointment' || $rent_type == 'resort') {
                                if (!empty($rbfw_type_info)) {
                                    foreach ($rbfw_type_info as $key => $type_info) {
                                        $sold_item_qty += $type_info;
                                    }
                                }
                                if (!empty($rbfw_service_info)) {
                                    foreach ($rbfw_service_info as $key => $service_info) {
                                        $sold_es_qty += $service_info;
                                    }
                                }
                            }else {
                                $inventory_start_date = $booked_dates[0];
                                $inventory_end_date = end($booked_dates);
                                $inventory_start_time = $inventory['rbfw_start_time'];
                                $inventory_end_time = $inventory['rbfw_end_time'];
                                $inventory_start_datetime = strtotime($inventory_start_date . ' ' . $inventory_start_time);
                                $inventory_end_datetime =  strtotime($inventory_end_date . ' ' . $inventory_end_time);
                                if($start_time && $end_time){
                                    $pickup_datetime = strtotime($date . ' ' . $start_time);
                                    $dropoff_datetime = strtotime($date . ' ' . $end_time);
                                    if(!(($inventory_start_datetime>$pickup_datetime && $inventory_start_datetime>$dropoff_datetime) || ($inventory_end_datetime<$pickup_datetime && $inventory_end_datetime<$dropoff_datetime))){
                                        $sold_item_qty += $rbfw_item_quantity;
                                        if (!empty($rbfw_service_info)) {
                                            foreach ($rbfw_service_info as $key => $service_info) {
                                                $sold_es_qty += $service_info;
                                            }
                                        }
                                    }
                                }else{
                                    $sold_item_qty += $rbfw_item_quantity;
                                    if (!empty($rbfw_service_info)) {
                                        foreach ($rbfw_service_info as $key => $service_info) {
                                            $sold_es_qty += (int)$service_info;
                                        }
                                    }
                                }
                            }
                        }
                    }
                    $remaining_item_stock = $rbfw_item_stock_quantity - (int)$sold_item_qty;
                    $remaining_es_stock = $total_es_qty - $sold_es_qty;
                }

                /* Units of this item held by Multiple Items packages that share its
                   stock. Those bookings live on the package's post, not this one, so
                   without this the row would report them as still available. */
                $mi_shared_sold = 0;
                if ( 'multiple_items' !== $rent_type && function_exists( 'rbfw_mi_bundle_units_on_date' ) ) {
                    $mi_day_ts = strtotime( str_replace( '/', '-', $current_date ) );
                    if ( $mi_day_ts ) {
                        $mi_shared_sold = (int) rbfw_mi_bundle_units_on_date( $post_id, gmdate( 'Y-m-d', $mi_day_ts ) );
                    }
                }
                if ( $mi_shared_sold > 0 ) {
                    $sold_item_qty        += $mi_shared_sold;
                    $remaining_item_stock  = $rbfw_item_stock_quantity - (int) $sold_item_qty;
                }


                $rbfw_service_category_price = get_post_meta($post_id, 'rbfw_service_category_price', true);
                if(!is_array($rbfw_service_category_price)){
                    $rbfw_service_category_price = json_decode($rbfw_service_category_price, true);
                }

                $service_quantity = [];
                $service_stock = [];
                if (!empty($rbfw_service_category_price)) {
                    foreach($rbfw_service_category_price as $key=>$item1){
                        $cat_title = $item1['cat_title'];
                        $service_q = [];
                        foreach ($item1['cat_services'] as $key1=>$single){
                            if($single['title']){
                                $service_quantity[] = esc_html($single['stock_quantity']);
                                $service_q[] = array('date'=>$date,$single['title']=>total_service_quantity($cat_title,$single['title'],$date,$rbfw_inventory,$inventory_based_on_return,$start_time , $end_time ));
                                $service_stock[] = (int)$single['stock_quantity'] - max(array_column($service_q, $single['title']));
                            }
                        }
                    }
                }


                $cat_total = (float) array_sum( $service_quantity );
                $cat_stock = (float) array_sum( $service_stock );
                $cat_sold  = $cat_total - $cat_stock;

                $item_state = rbfw_inv_stock_state( $remaining_item_stock, $rbfw_item_stock_quantity );
                $es_state   = rbfw_inv_stock_state( $remaining_es_stock, $total_es_qty );
                /* Category column stays neutral when no category stock is configured. */
                $cat_state  = $cat_total > 0 ? rbfw_inv_stock_state( $cat_stock, $cat_total ) : '';
                ?>
                <tr class="rbfw_inv_row">
                    <td class="rbfw_inv_td_date" data-th="<?php esc_attr_e('Date','booking-and-rental-manager-for-woocommerce'); ?>"><?php echo esc_html(gmdate(get_option('date_format'),strtotime($current_date))); ?></td>

                    <td class="rbfw_inv_td_name" data-th="<?php esc_attr_e('Item Name','booking-and-rental-manager-for-woocommerce'); ?>">
                        <a href="<?php echo esc_url(admin_url('post.php?post='.$post_id.'&action=edit')); ?>" class="rbfw_item_title"><?php echo esc_html(get_the_title()); ?></a>
                        <span class="rbfw_inv_model_row">
                            <span class="rbfw_inv_model_badge rbfw_inv_model_<?php echo esc_attr( $stock_model['key'] ); ?>" title="<?php echo esc_attr( $stock_model['title'] ); ?>"><?php echo esc_html( $stock_model['label'] ); ?></span>
                            <?php if ( ! empty( $stock_model['extra'] ) ) { ?>
                                <span class="rbfw_inv_model_badge rbfw_inv_model_size" title="<?php esc_attr_e( 'Item variations are on: every value also holds its own stock, checked on top of the model above.', 'booking-and-rental-manager-for-woocommerce' ); ?>"><?php echo esc_html( $stock_model['extra'] ); ?></span>
                            <?php } ?>
                        </span>
                    </td>

                    <td class="rbfw_text_center" data-th="<?php esc_attr_e('Item Stock','booking-and-rental-manager-for-woocommerce'); ?>">
                        <span class="rbfw_inv_stock_wrap">
                            <span class="rbfw_inv_pill <?php echo esc_attr( $item_state ); ?>"><?php echo esc_html( $remaining_item_stock ); ?>/<?php echo esc_html( $rbfw_item_stock_quantity ); ?></span>
                            <span class="rbfw_inv_stock_actions">
                                <a
                                    class="rbfw_inv_view_btn rbfw_inv_icon_btn rbfw_stock_view_details"
                                    href="#"
                                    title="<?php esc_attr_e( 'View Details', 'booking-and-rental-manager-for-woocommerce' ); ?>"
                                    aria-label="<?php esc_attr_e( 'View Details', 'booking-and-rental-manager-for-woocommerce' ); ?>"
                                    data-request="closing"
                                    data-date="<?php echo esc_attr( $current_date ); ?>"
                                    data-id="<?php echo esc_attr( get_the_ID() ); ?>"
                                >
                                    <?php echo rbfw_inv_icon( 'eye' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?>
                                </a>
                                <?php if ( function_exists( 'rbfw_check_pro_active' ) && rbfw_check_pro_active() ) : ?>
                                    <a
                                        class="rbfw_inv_view_btn rbfw_inv_edit_btn rbfw_inv_icon_btn rbfw_stock_edit_details"
                                        href="#"
                                        title="<?php esc_attr_e( 'Edit Stock', 'booking-and-rental-manager-for-woocommerce' ); ?>"
                                        aria-label="<?php esc_attr_e( 'Edit Stock', 'booking-and-rental-manager-for-woocommerce' ); ?>"
                                        data-id="<?php echo esc_attr( get_the_ID() ); ?>"
                                    >
                                        <?php echo rbfw_inv_icon('pencil'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?>
                                    </a>
                                <?php else : ?>
                                    <a
                                        class="rbfw_inv_view_btn rbfw_inv_edit_btn rbfw_inv_icon_btn rbfw_inv_pro_lock"
                                        href="<?php echo esc_url( admin_url( 'edit.php?post_type=rbfw_item&page=rbfw_go_pro_page' ) ); ?>"
                                        title="<?php esc_attr_e( 'Edit Stock is a Pro feature — click to upgrade', 'booking-and-rental-manager-for-woocommerce' ); ?>"
                                        aria-label="<?php esc_attr_e( 'Edit Stock is a Pro feature — click to upgrade', 'booking-and-rental-manager-for-woocommerce' ); ?>"
                                    >
                                        <?php echo rbfw_inv_icon('lock'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?>
                                        <span class="rbfw_inv_pro_lock_badge"><?php esc_html_e( 'PRO', 'booking-and-rental-manager-for-woocommerce' ); ?></span>
                                    </a>
                                <?php endif; ?>
                            </span>
                        </span>
                    </td>


                    <td class="rbfw_text_center" data-th="<?php esc_attr_e('Item Sold Qty','booking-and-rental-manager-for-woocommerce'); ?>">
                        <span class="rbfw_inv_qty_badge <?php echo esc_attr( $sold_item_qty > 0 ? 'rbfw_inv_qty_pos' : 'rbfw_inv_qty_zero' ); ?>"><?php echo esc_html($sold_item_qty); ?></span>
                        <?php if ( $mi_shared_sold > 0 ) : ?>
                            <span class="rbfw_inv_shared_note" title="<?php
                                printf(
                                    /* translators: %d: units booked through Multiple Items packages. */
                                    esc_attr__( '%d of these are booked through Multiple Items packages that share this item\'s stock.', 'booking-and-rental-manager-for-woocommerce' ),
                                    esc_attr( $mi_shared_sold )
                                );
                            ?>"><?php
                                printf(
                                    /* translators: %d: units booked through Multiple Items packages. */
                                    esc_html__( 'incl. %d shared', 'booking-and-rental-manager-for-woocommerce' ),
                                    esc_html( $mi_shared_sold )
                                );
                            ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="rbfw_text_center rbfw_inv_td_es_stock" data-th="<?php esc_attr_e('Extra Service Stock','booking-and-rental-manager-for-woocommerce'); ?>"><span class="rbfw_inv_pill <?php echo esc_attr( $es_state ); ?>"><?php echo esc_html($remaining_es_stock); ?>/<?php echo esc_html($total_es_qty); ?></span></td>
                    <td class="rbfw_text_center rbfw_inv_td_es_sold" data-th="<?php esc_attr_e('Extra Service Sold Qty','booking-and-rental-manager-for-woocommerce'); ?>"><span class="rbfw_inv_qty_badge <?php echo esc_attr( $sold_es_qty > 0 ? 'rbfw_inv_qty_pos' : 'rbfw_inv_qty_zero' ); ?>"><?php echo esc_html($sold_es_qty); ?></span></td>
                    <td class="rbfw_text_center" data-th="<?php esc_attr_e('Category Service','booking-and-rental-manager-for-woocommerce'); ?>"><span class="rbfw_inv_pill <?php echo esc_attr( $cat_state ); ?>"><?php echo esc_html( $cat_stock ); ?>/<?php echo esc_html( $cat_total ); ?></span></td>
                    <td class="rbfw_text_center" data-th="<?php esc_attr_e('Category Service Sold Qty','booking-and-rental-manager-for-woocommerce'); ?>"><span class="rbfw_inv_qty_badge <?php echo esc_attr( $cat_sold > 0 ? 'rbfw_inv_qty_pos' : 'rbfw_inv_qty_zero' ); ?>"><?php echo esc_html( $cat_sold ); ?></span></td>
                </tr>
                <?php
            }
        }else{
            ?>
            <tr class="rbfw_inv_empty_tr">
                <td colspan="20" class="rbfw_inv_empty_cell"><?php esc_html_e( 'Sorry, No data found!', 'booking-and-rental-manager-for-woocommerce' ); ?></td>
            </tr>
            <?php
        }
        wp_reset_postdata();
        ?>
        </tbody>
    </table>
    <?php
    $content = ob_get_clean();
    return $content;
}



function rbfw_get_stock_by_filter(){

    check_ajax_referer( 'rbfw_get_stock_by_filter_action', 'nonce' );

    if ( ! current_user_can( 'edit_posts' ) ) {
        wp_send_json_error( 'Unauthorized access', 403 );
    }

        $selected_date = isset($_POST['selected_date'])?sanitize_text_field(wp_unslash($_POST['selected_date'])):'';
        $start_date = isset($_POST['start_date'])?sanitize_text_field(wp_unslash($_POST['start_date'])):'';
        $end_date = isset($_POST['end_date'])?sanitize_text_field(wp_unslash($_POST['end_date'])):'';

        $args = array(
            'post_type'              => 'rbfw_item',
            'order'                  => 'DESC',
            'posts_per_page'         => -1,
            'update_post_meta_cache' => true,
            'update_term_meta_cache' => true,
        );
        $query = new WP_Query( $args );
        $content = rbfw_inventory_page_table($query, $selected_date,$start_date,$end_date);
        echo wp_kses($content,rbfw_allowed_html());
        wp_die();

}

function rbfw_get_stock_details(){

    /*if (!(isset($_POST['nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'rbfw_ajax_action'))) {
        return;
    }*/

    check_ajax_referer( 'rbfw_get_stock_details_action', 'nonce' );

    if ( ! current_user_can( 'edit_posts' ) ) {
        wp_send_json_error( 'Unauthorized access', 403 );
    }

            $data_request = isset($_POST['data_request'])?sanitize_text_field(wp_unslash($_POST['data_request'])):'';
            $data_date = isset($_POST['data_date'])?sanitize_text_field(wp_unslash($_POST['data_date'])):'';
            $data_id = isset($_POST['data_id'])?sanitize_text_field(wp_unslash($_POST['data_id'])):'';
            $inventory_based_on_return = rbfw_get_option('inventory_based_on_pickup_return','rbfw_basic_gen_settings');
            $_raw = get_post_meta( $data_id, 'rbfw_item_type', true );
            $rent_type = ! empty( $_raw ) ? $_raw : '';
            $_raw = get_post_meta( $data_id, 'rbfw_enable_variations', true );
            $rbfw_enable_variations = ! empty( $_raw ) ? $_raw : 'no';
            $_raw = get_post_meta( $data_id, 'rbfw_variations_data', true );
            $rbfw_variations_data = ! empty( $_raw ) ? $_raw : [];
            $_raw = get_post_meta( $data_id, 'rbfw_resort_room_data', true );
            $rbfw_resort_room_data = ! empty( $_raw ) ? $_raw : [];
            $_raw = get_post_meta( $data_id, 'rbfw_bike_car_sd_data', true );
            $rbfw_bike_car_sd_data = ! empty( $_raw ) ? $_raw : [];
            $_raw = get_post_meta( $data_id, 'rbfw_extra_service_data', true );
            $rbfw_extra_service_data = ! empty( $_raw ) ? $_raw : [];
            $total_es_qty = 0;


            foreach ($rbfw_extra_service_data as $key => $extra_service_data) {

                $total_es_qty += !empty($extra_service_data['service_qty']) ? $extra_service_data['service_qty'] : 0;
            }

            /* Total configured stock. Shared with the Inventory table and the summary
               cards so the modal hero can never disagree with the row it was opened
               from — it also honours timely mode, which the old inline copy of this
               calculation did not (it summed the per-rate quantities even when the
               shared timely pool was the real stock source). */
            $modal_totals             = rbfw_inventory_item_stock_totals( $data_id );
            $rbfw_item_stock_quantity = $modal_totals['item_stock'];

            $manage_inventory_as_timely = ( get_post_meta( $data_id, 'manage_inventory_as_timely', true ) === 'on' );
            $stock_model                = rbfw_inventory_stock_model( $data_id );

            /* Fetched once, up front: the multi-day and category-service sections
               below read this too, and previously only the 'closing' branch defined
               it (an undefined variable on any other request). */
            $rbfw_inventory = get_post_meta( $data_id, 'rbfw_inventory', true );
            $rbfw_inventory = ! empty( $rbfw_inventory ) ? $rbfw_inventory : [];

            $remaining_item_stock = $rbfw_item_stock_quantity;
            $sold_item_qty = 0;

            if($data_request == 'closing'){

                if(!empty($rbfw_inventory)){

                    $rbfw_resort_room_data_closing = $rbfw_resort_room_data;
                    $rbfw_bike_car_sd_data_closing = $rbfw_bike_car_sd_data;
                    $rbfw_extra_service_data_closing = $rbfw_extra_service_data;
                    $rbfw_variations_data_closing = $rbfw_variations_data;
                    $mepp_reduce_stock_closing        = get_option( 'mepp_reduce_stock', 'full' );
                    $inv_managed_order_status_closing = rbfw_get_option( 'inventory_managed_order_status', 'rbfw_basic_gen_settings' );
                    $inv_managed_order_status_closing = is_array( $inv_managed_order_status_closing ) ? $inv_managed_order_status_closing : [
                        'processing' => 'processing',
                        'completed'  => 'completed',
                    ];
                    // Plus the statuses the booking gate counts (on-hold / pending), so this matches it.
                    $inv_managed_order_status_closing = array_merge( array_values( $inv_managed_order_status_closing ), rbfw_get_blocking_order_statuses() );

                    foreach ($rbfw_inventory as $key => $inventory) {

                        $partial_stock = true;
                        if($inventory['rbfw_order_status'] == 'partially-paid' && $mepp_reduce_stock_closing=='deposit'){
                            $partial_stock = false;
                        }

                        $inventory_managed_order_status = $inv_managed_order_status_closing;
                        $checkValues = $inventory['rbfw_order_status'];

                        if ( in_array($data_date, $inventory['booked_dates']) && (in_array($checkValues, $inventory_managed_order_status) || $inventory['rbfw_order_status'] == 'picked') && $partial_stock ){

                            $rbfw_type_info = !empty($inventory['rbfw_type_info']) ? $inventory['rbfw_type_info'] : [];
                            $rbfw_variation_info = !empty($inventory['rbfw_variation_info']) ? $inventory['rbfw_variation_info'] : [];
                            $rbfw_service_info = !empty($inventory['rbfw_service_info']) ? $inventory['rbfw_service_info'] : [];
                            $rbfw_item_quantity = !empty($inventory['rbfw_item_quantity']) ? $inventory['rbfw_item_quantity'] : 0;

                            if( $rent_type == 'multiple_items' ) {
                                /* Package bookings record their chosen sub-items under
                                   rbfw_service_info as { item_name, item_qty }; the line's
                                   rbfw_item_quantity is always 1 and would undercount. */
                                if ( ! empty( $rbfw_service_info ) ) {
                                    foreach ( $rbfw_service_info as $mi_line ) {
                                        if ( is_array( $mi_line ) && isset( $mi_line['item_qty'] ) ) {
                                            $sold_item_qty += max( 0, (int) $mi_line['item_qty'] );
                                        }
                                    }
                                }
                            } elseif($rent_type == 'bike_car_sd' || $rent_type == 'appointment' || $rent_type == 'resort') {
                                if (!empty($rbfw_type_info)) {
                                    foreach ($rbfw_type_info as $name => $qty) {
                                        $sold_item_qty += $qty;
                                    }
                                }
                                $i = 0;
                                foreach ($rbfw_resort_room_data_closing as $key => $resort_room_data) {
                                    $type_name = $rbfw_resort_room_data_closing[$i]['room_type'];
                                    $type_qty =$rbfw_resort_room_data_closing[$i]['rbfw_room_available_qty'];
                                    if (!empty($rbfw_type_info)) {
                                        foreach ($rbfw_type_info as $name => $qty) {
                                            if ($name == $type_name) {
                                                $rbfw_resort_room_data_closing[$i]['rbfw_room_available_qty'] = $type_qty - $qty;
                                            }
                                        }
                                    }
                                    $i++;
                                }
                                $c = 0;
                                foreach ($rbfw_bike_car_sd_data_closing as $key => $bike_car_sd_data) {
                                    $type_name = $rbfw_bike_car_sd_data_closing[$c]['rent_type'];
                                    $type_qty =$rbfw_bike_car_sd_data_closing[$c]['qty'];
                                    if (!empty($rbfw_type_info)) {
                                        foreach ($rbfw_type_info as $name => $qty) {
                                            if ($name == $type_name) {
                                                $rbfw_bike_car_sd_data_closing[$c]['qty'] = $type_qty - $qty;
                                            }
                                        }
                                    }
                                    $c++;
                                }

                                // Single Day item variations: also decrement per-size stock so the
                                // closing-stock report reflects variation availability. Units = sum of
                                // per-rate qty (single-day's real unit count), matching the booking gate.
                                if ( $rent_type == 'bike_car_sd' && $rbfw_enable_variations == 'yes' && ! empty( $rbfw_variation_info ) ) {
                                    $sd_units = array_sum( array_map( 'intval', $rbfw_type_info ) );
                                    $f = 0;
                                    foreach ( $rbfw_variations_data_closing as $key => $v_data ) {
                                        $field_id    = isset( $rbfw_variations_data_closing[ $f ]['field_id'] ) ? $rbfw_variations_data_closing[ $f ]['field_id'] : '';
                                        $field_value = ( isset( $rbfw_variations_data_closing[ $f ]['value'] ) && is_array( $rbfw_variations_data_closing[ $f ]['value'] ) ) ? $rbfw_variations_data_closing[ $f ]['value'] : array();
                                        foreach ( $rbfw_variation_info as $key => $v_info ) {
                                            $s_field_id    = $v_info['field_id'] ?? '';
                                            $s_field_value = $v_info['field_value'] ?? '';
                                            if ( $s_field_id == $field_id ) {
                                                $g = 0;
                                                foreach ( $field_value as $key => $f_value ) {
                                                    $fv_name = $f_value['name'] ?? '';
                                                    $fv_qty  = $f_value['quantity'] ?? '';
                                                    if ( $s_field_value == $fv_name ) {
                                                        // Per-value qty steppers: decrement this size by its own
                                                        // selected qty; fall back to the whole-line total for
                                                        // legacy single-value lines that carry no per-row qty.
                                                        $sel_units = ( isset( $v_info['qty'] ) && (int) $v_info['qty'] > 0 ) ? (int) $v_info['qty'] : $sd_units;
                                                        $rbfw_variations_data_closing[ $f ]['value'][ $g ]['quantity'] = $fv_qty - $sel_units;
                                                    }
                                                    $g++;
                                                }
                                            }
                                        }
                                        $f++;
                                    }
                                }
                            } else {

                                $sold_item_qty += $rbfw_item_quantity;
                                $f = 0;
                                foreach ($rbfw_variations_data_closing as $key => $v_data) {
                                    $field_id = isset($rbfw_variations_data_closing[$f]['field_id']) ? $rbfw_variations_data_closing[$f]['field_id'] : '';
                                    $field_label = isset($rbfw_variations_data_closing[$f]['field_label']) ? $rbfw_variations_data_closing[$f]['field_label'] : '';
                                    $field_value = ( isset($rbfw_variations_data_closing[$f]['value']) && is_array($rbfw_variations_data_closing[$f]['value']) ) ? $rbfw_variations_data_closing[$f]['value'] : array();

                                    if(!empty($rbfw_variation_info)){
                                        foreach ($rbfw_variation_info as $key => $v_info) {
                                            $s_field_id = $v_info['field_id'] ?? '';
                                            $s_field_label = $v_info['field_label'] ?? '';
                                            $s_field_value = $v_info['field_value'] ?? '';
                                            if($s_field_id == $field_id){
                                                $g = 0;
                                                foreach ($field_value as $key => $f_value) {

                                                    $fv_name = $f_value['name'] ?? '';
                                                    $fv_qty = $f_value['quantity'] ?? '';

                                                    if ($s_field_value == $fv_name) {
                                                        $rbfw_variations_data_closing[$f]['value'][$g]['quantity'] = $fv_qty - $rbfw_item_quantity;
                                                    }
                                                    $g++;
                                                }
                                            }
                                        }
                                    }
                                    $f++;
                                }
                            }
                            $d = 0;
                            foreach ($rbfw_extra_service_data_closing as $key => $extra_service_data) {
                                $es_name = $rbfw_extra_service_data_closing[$d]['service_name'];
                                $es_qty =$rbfw_extra_service_data_closing[$d]['service_qty'];
                                if (!empty($rbfw_service_info)) {
                                    foreach ($rbfw_service_info as $name => $qty) {
                                        if ($name == $es_name) {
                                            $rbfw_extra_service_data_closing[$d]['service_qty'] = $es_qty - $qty;
                                        }
                                    }
                                }
                                $d++;
                            }
                        }
                    }



                    /* Units held by Multiple Items packages sharing this item's stock —
                       booked on the package's post, so absent from the loop above. Keeps
                       the modal hero agreeing with the table row it was opened from. */
                    if ( 'multiple_items' !== $rent_type && function_exists( 'rbfw_mi_bundle_units_on_date' ) ) {
                        $mi_hero_ts = strtotime( str_replace( '/', '-', $data_date ) );
                        if ( $mi_hero_ts ) {
                            $sold_item_qty += (int) rbfw_mi_bundle_units_on_date( $data_id, gmdate( 'Y-m-d', $mi_hero_ts ) );
                        }
                    }

                    $remaining_item_stock = (float)$rbfw_item_stock_quantity - (float)$sold_item_qty;
                    $rbfw_resort_room_data = $rbfw_resort_room_data_closing;
                    $rbfw_bike_car_sd_data = $rbfw_bike_car_sd_data_closing;
                    $rbfw_extra_service_data = $rbfw_extra_service_data_closing;
                    $rbfw_variations_data = $rbfw_variations_data_closing;
                }


            }

            $modal_title    = get_the_title( $data_id );
            $modal_date_fmt = $data_date ? gmdate( get_option( 'date_format' ), strtotime( $data_date ) ) : '';
            $avail_zero     = ( empty( $remaining_item_stock ) || $remaining_item_stock <= 0 );
            ?>
            <div class="rbfw_inv_modal">
                <div class="rbfw_inv_modal_head">
                    <div class="rbfw_inv_modal_icon"><?php echo rbfw_inv_icon('box'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?></div>
                    <div class="rbfw_inv_modal_title_wrap">
                        <div class="rbfw_inv_modal_title"><?php echo esc_html( $modal_title ); ?></div>
                        <div class="rbfw_inv_modal_sub">
                            <?php if ( $modal_date_fmt ) { ?>
                                <span><?php echo esc_html( $modal_date_fmt ); ?></span>
                            <?php } ?>
                            <span class="rbfw_inv_model_badge rbfw_inv_model_<?php echo esc_attr( $stock_model['key'] ); ?>" title="<?php echo esc_attr( $stock_model['title'] ); ?>"><?php echo esc_html( $stock_model['label'] ); ?></span>
                            <?php if ( ! empty( $stock_model['extra'] ) ) { ?>
                                <span class="rbfw_inv_model_badge rbfw_inv_model_size"><?php echo esc_html( $stock_model['extra'] ); ?></span>
                            <?php } ?>
                        </div>
                    </div>
                    <a href="#" class="rbfw_inv_modal_close" aria-label="<?php esc_attr_e( 'Close', 'booking-and-rental-manager-for-woocommerce' ); ?>"><?php echo rbfw_inv_icon('x'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?></a>
                </div>

                <div class="rbfw_inv_modal_body">

                    <!-- Available qty hero -->
                    <div class="rbfw_inv_avail_hero">
                        <div>
                            <div class="rbfw_inv_avail_label"><?php esc_html_e('Available Quantity','booking-and-rental-manager-for-woocommerce'); ?></div>
                            <div class="rbfw_inv_avail_qty <?php echo esc_attr( $avail_zero ? 'rbfw_inv_avail_zero' : '' ); ?>"><?php echo esc_html( $remaining_item_stock ); ?></div>
                        </div>
                        <?php echo rbfw_inv_icon('layers','rbfw_inv_avail_icon'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?>
                    </div>

                    <?php
                    /* Multiple Items: one line per sub-item, showing where its stock comes
                       from and what is actually left for the selected date. */
                    $mi_detail_rows = ( 'multiple_items' === $rent_type ) ? get_post_meta( $data_id, 'multiple_items_info', true ) : [];
                    $mi_detail_rows = is_array( $mi_detail_rows ) ? $mi_detail_rows : [];
                    if ( ! empty( $mi_detail_rows ) ) :
                        $mi_day_ts  = strtotime( str_replace( '/', '-', $data_date ) );
                        $mi_day_ymd = $mi_day_ts ? gmdate( 'Y-m-d', $mi_day_ts ) : gmdate( 'Y-m-d' );
                        ?>
                        <div class="rbfw_inv_modal_section">
                            <div class="rbfw_inv_section_label"><?php echo rbfw_inv_icon('box'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?> <?php esc_html_e('Sub-item Info','booking-and-rental-manager-for-woocommerce'); ?></div>
                            <table class="rbfw_inv_mini_table">
                                <thead>
                                    <tr>
                                        <th><?php esc_html_e('Item','booking-and-rental-manager-for-woocommerce'); ?></th>
                                        <th><?php esc_html_e('Inventory Source','booking-and-rental-manager-for-woocommerce'); ?></th>
                                        <th class="rbfw_inv_ta_r"><?php esc_html_e('Cap','booking-and-rental-manager-for-woocommerce'); ?></th>
                                        <th class="rbfw_inv_ta_r"><?php esc_html_e('Available Qty','booking-and-rental-manager-for-woocommerce'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ( $mi_detail_rows as $mi_row ) :
                                    if ( ! is_array( $mi_row ) ) {
                                        continue;
                                    }
                                    $mi_src   = function_exists( 'rbfw_mi_row_source_id' ) ? rbfw_mi_row_source_id( $mi_row ) : 0;
                                    $mi_cap   = (int) ( $mi_row['available_qty'] ?? 0 );
                                    $mi_avail = $mi_src
                                        ? (int) rbfw_mi_row_available_qty( $data_id, $mi_row, $mi_day_ymd . ' 00:00', $mi_day_ymd . ' 23:59' )
                                        : max( 0, $mi_cap - (int) total_multi_items_quantity( $mi_row['item_name'] ?? '', $data_date, get_post_meta( $data_id, 'rbfw_inventory', true ), $inventory_based_on_return ) );
                                    ?>
                                    <tr>
                                        <td><?php echo esc_html( $mi_row['item_name'] ?? '' ); ?></td>
                                        <td>
                                            <?php if ( $mi_src ) : ?>
                                                <a href="<?php echo esc_url( admin_url( 'post.php?post=' . $mi_src . '&action=edit' ) ); ?>" class="rbfw_inv_shared_link"><?php echo esc_html( rbfw_mi_source_title( $mi_src ) ); ?></a>
                                                <span class="rbfw_inv_shared_pool"><?php
                                                    printf(
                                                        /* translators: %d: units of stock on the linked rental item. */
                                                        esc_html__( 'shared pool: %d', 'booking-and-rental-manager-for-woocommerce' ),
                                                        esc_html( rbfw_mi_source_stock( $mi_src ) )
                                                    );
                                                ?></span>
                                            <?php else : ?>
                                                <span class="rbfw_inv_shared_pool"><?php esc_html_e('Own inventory','booking-and-rental-manager-for-woocommerce'); ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="rbfw_inv_qty_cell"><?php echo esc_html( $mi_cap > 0 ? $mi_cap : esc_html__( 'all', 'booking-and-rental-manager-for-woocommerce' ) ); ?></td>
                                        <td class="rbfw_inv_qty_cell"><span class="rbfw_inv_pill <?php echo esc_attr( $mi_avail > 0 ? 'rbfw_inv_ok' : 'rbfw_inv_out' ); ?>"><?php echo esc_html( $mi_avail ); ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>

                    <?php
                    /* The other side of the link: packages drawing on THIS item's stock. */
                    $mi_consumers = ( 'multiple_items' !== $rent_type && function_exists( 'rbfw_mi_get_source_parents' ) )
                        ? rbfw_mi_get_source_parents( $data_id )
                        : [];
                    if ( ! empty( $mi_consumers ) ) :
                        $mi_day_ts2  = strtotime( str_replace( '/', '-', $data_date ) );
                        $mi_day_ymd2 = $mi_day_ts2 ? gmdate( 'Y-m-d', $mi_day_ts2 ) : gmdate( 'Y-m-d' );
                        ?>
                        <div class="rbfw_inv_modal_section">
                            <div class="rbfw_inv_section_label"><?php echo rbfw_inv_icon('clone'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?> <?php esc_html_e('Shared With Packages','booking-and-rental-manager-for-woocommerce'); ?></div>
                            <table class="rbfw_inv_mini_table">
                                <thead>
                                    <tr>
                                        <th><?php esc_html_e('Package','booking-and-rental-manager-for-woocommerce'); ?></th>
                                        <th class="rbfw_inv_ta_r"><?php esc_html_e('Booked From This Item','booking-and-rental-manager-for-woocommerce'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php
                                $mi_consumer_shown = 0;
                                foreach ( $mi_consumers as $mi_parent ) {
                                    if ( get_post_type( $mi_parent ) !== 'rbfw_item' ) {
                                        continue;
                                    }
                                    $mi_consumer_shown++;
                                    /* Per-package figure: temporarily narrow the index to this
                                       one parent so the shared counter reports its share alone. */
                                    $mi_parent_rows = get_post_meta( $mi_parent, 'multiple_items_info', true );
                                    $mi_parent_used = 0;
                                    $mi_parent_inv  = get_post_meta( $mi_parent, 'rbfw_inventory', true );
                                    if ( is_array( $mi_parent_rows ) && is_array( $mi_parent_inv ) ) {
                                        $mi_names = [];
                                        foreach ( $mi_parent_rows as $mi_pr ) {
                                            if ( is_array( $mi_pr ) && isset( $mi_pr['source_id'] ) && (int) $mi_pr['source_id'] === (int) $data_id && ! empty( $mi_pr['item_name'] ) ) {
                                                $mi_names[] = (string) $mi_pr['item_name'];
                                            }
                                        }
                                        foreach ( $mi_parent_inv as $mi_entry ) {
                                            if ( ! is_array( $mi_entry ) || empty( $mi_entry['booked_dates'] ) || ! in_array( $data_date, (array) $mi_entry['booked_dates'], true ) ) {
                                                continue;
                                            }
                                            if ( ! in_array( $mi_entry['rbfw_order_status'] ?? '', rbfw_get_blocking_order_statuses(), true ) ) {
                                                continue;
                                            }
                                            $mi_parent_used += rbfw_mi_entry_units_for_source( $mi_entry, $data_id, $mi_names );
                                        }
                                    }
                                    ?>
                                    <tr>
                                        <td><a href="<?php echo esc_url( admin_url( 'post.php?post=' . $mi_parent . '&action=edit' ) ); ?>" class="rbfw_inv_shared_link"><?php echo esc_html( rbfw_mi_source_title( $mi_parent ) ); ?></a></td>
                                        <td class="rbfw_inv_qty_cell"><span class="rbfw_inv_qty_badge <?php echo esc_attr( $mi_parent_used > 0 ? 'rbfw_inv_qty_pos' : 'rbfw_inv_qty_zero' ); ?>"><?php echo esc_html( $mi_parent_used ); ?></span></td>
                                    </tr>
                                <?php } ?>
                                <?php if ( ! $mi_consumer_shown ) { ?>
                                    <tr><td colspan="2"><?php esc_html_e('No packages currently draw on this item.','booking-and-rental-manager-for-woocommerce'); ?></td></tr>
                                <?php } ?>
                                </tbody>
                            </table>
                            <p class="rbfw_inv_modal_hint"><?php esc_html_e('These packages share this item\'s stock, so their bookings are already counted in the Available Quantity above.','booking-and-rental-manager-for-woocommerce'); ?></p>
                        </div>
                    <?php endif; ?>

                    <?php if(!empty($rbfw_resort_room_data) && $rent_type == 'resort'){ ?>
                    <div class="rbfw_inv_modal_section">
                        <div class="rbfw_inv_section_label"><?php echo rbfw_inv_icon('bed'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?> <?php esc_html_e('Room Info','booking-and-rental-manager-for-woocommerce'); ?></div>
                        <table class="rbfw_inv_mini_table">
                            <thead><tr><th><?php esc_html_e('Room Type','booking-and-rental-manager-for-woocommerce'); ?></th><th class="rbfw_inv_ta_r"><?php esc_html_e('Available Qty','booking-and-rental-manager-for-woocommerce'); ?></th></tr></thead>
                            <tbody>
                            <?php foreach ($rbfw_resort_room_data as $resort_room_data) { ?>
                                <tr><td><?php echo esc_html($resort_room_data['room_type']); ?></td><td class="rbfw_inv_qty_cell"><?php echo esc_html($resort_room_data['rbfw_room_available_qty']); ?></td></tr>
                            <?php } ?>
                            </tbody>
                        </table>
                    </div>
                    <?php } ?>

                    <?php
                    /* Single Day / Appointment, rate-wise inventory: each pricing row
                       carries its own Stock/Day. Suppressed in timely mode, where those
                       quantities are not the stock source at all — the shared pool below
                       is, and printing the rate column there was actively misleading. */
                    if(!empty($rbfw_bike_car_sd_data) && ($rent_type == 'bike_car_sd' || $rent_type == 'appointment') && ! $manage_inventory_as_timely){ ?>
                    <div class="rbfw_inv_modal_section">
                        <div class="rbfw_inv_section_label"><?php echo rbfw_inv_icon('car'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?> <?php esc_html_e('Rent Info','booking-and-rental-manager-for-woocommerce'); ?></div>
                        <table class="rbfw_inv_mini_table">
                            <thead><tr><th><?php esc_html_e('Rent Type','booking-and-rental-manager-for-woocommerce'); ?></th><th class="rbfw_inv_ta_r"><?php esc_html_e('Available Qty','booking-and-rental-manager-for-woocommerce'); ?></th></tr></thead>
                            <tbody>
                            <?php foreach ($rbfw_bike_car_sd_data as $bike_car_sd_data) {
                                $rate_zero = ( ! isset( $bike_car_sd_data['qty'] ) || $bike_car_sd_data['qty'] <= 0 ); ?>
                                <tr><td><?php echo esc_html($bike_car_sd_data['rent_type']); ?></td><td class="rbfw_inv_qty_cell <?php echo esc_attr( $rate_zero ? 'rbfw_inv_qty_cell_zero' : '' ); ?>"><?php echo esc_html($bike_car_sd_data['qty']); ?></td></tr>
                            <?php } ?>
                            </tbody>
                        </table>
                        <div class="rbfw_inv_model_note"><?php esc_html_e( 'Stock is held per rental option. This date is only sold out when every option above reaches zero.', 'booking-and-rental-manager-for-woocommerce' ); ?></div>
                    </div>
                    <?php } ?>

                    <?php
                    /* Single Day, timely inventory: one shared pool allocated by
                       pickup/drop-off overlap. Availability is a property of the time
                       window, not of the rental option, so each configured window is
                       evaluated through the same helper the booking form uses. */
                    if ( $manage_inventory_as_timely && ( $rent_type == 'bike_car_sd' || $rent_type == 'appointment' ) ) {
                        $timely_pool = (int) get_post_meta( $data_id, 'rbfw_item_stock_quantity_timely', true );
                        $timely_ymd  = $data_date ? gmdate( 'Y-m-d', strtotime( $data_date ) ) : '';
                        $timely_dur  = ( get_post_meta( $data_id, 'enable_specific_duration', true ) === 'on' );

                        /* Units held anywhere in the selected day = pool minus what is
                           still free across the whole day. */
                        $timely_day_free = ( $timely_ymd && function_exists( 'rbfw_timely_available_quantity_updated' ) )
                            ? (int) rbfw_timely_available_quantity_updated( $data_id, $timely_ymd, '00:00', $timely_ymd, '23:59' )
                            : $timely_pool;
                        $timely_booked = max( 0, $timely_pool - $timely_day_free );
                        ?>
                        <div class="rbfw_inv_modal_section">
                            <div class="rbfw_inv_section_label"><?php echo rbfw_inv_icon('clock'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?> <?php esc_html_e('Timely Inventory','booking-and-rental-manager-for-woocommerce'); ?></div>
                            <div class="rbfw_inv_sum_grid">
                                <div class="rbfw_inv_sum_tile">
                                    <div class="rbfw_inv_sum_label"><?php esc_html_e('Shared Pool','booking-and-rental-manager-for-woocommerce'); ?></div>
                                    <div class="rbfw_inv_sum_value"><?php echo esc_html( $timely_pool ); ?></div>
                                </div>
                                <div class="rbfw_inv_sum_tile">
                                    <div class="rbfw_inv_sum_label"><?php esc_html_e('Booked This Date','booking-and-rental-manager-for-woocommerce'); ?></div>
                                    <div class="rbfw_inv_sum_value"><?php echo esc_html( $timely_booked ); ?></div>
                                </div>
                                <div class="rbfw_inv_sum_tile">
                                    <div class="rbfw_inv_sum_label"><?php esc_html_e('Free All Day','booking-and-rental-manager-for-woocommerce'); ?></div>
                                    <div class="rbfw_inv_sum_value <?php echo esc_attr( $timely_day_free <= 0 ? 'rbfw_inv_sum_zero' : '' ); ?>"><?php echo esc_html( $timely_day_free ); ?></div>
                                </div>
                            </div>
                            <?php if ( ! empty( $rbfw_bike_car_sd_data ) ) { ?>
                                <table class="rbfw_inv_mini_table">
                                    <thead><tr><th><?php esc_html_e('Rental Option','booking-and-rental-manager-for-woocommerce'); ?></th><th><?php echo $timely_dur ? esc_html__('Duration','booking-and-rental-manager-for-woocommerce') : esc_html__('Window','booking-and-rental-manager-for-woocommerce'); ?></th><th class="rbfw_inv_ta_r"><?php esc_html_e('Available Qty','booking-and-rental-manager-for-woocommerce'); ?></th></tr></thead>
                                    <tbody>
                                    <?php foreach ( $rbfw_bike_car_sd_data as $timely_row ) {
                                        $t_name  = isset( $timely_row['rent_type'] ) ? $timely_row['rent_type'] : '';
                                        $t_start = isset( $timely_row['start_time'] ) ? $timely_row['start_time'] : '';
                                        $t_end   = isset( $timely_row['end_time'] ) ? $timely_row['end_time'] : '';

                                        if ( $timely_dur ) {
                                            /* Duration-based options have no fixed window: the
                                               customer's chosen pickup time decides the overlap,
                                               so there is no single figure to report here. */
                                            $t_window = trim( ( isset( $timely_row['duration'] ) ? $timely_row['duration'] : '' ) . ' ' . ( isset( $timely_row['d_type'] ) ? $timely_row['d_type'] : '' ) );
                                            $t_avail  = '—';
                                            $t_zero   = false;
                                        } elseif ( '' !== $t_start && '' !== $t_end && $timely_ymd && function_exists( 'rbfw_timely_available_quantity_updated' ) ) {
                                            $t_window = $t_start . ' – ' . $t_end;
                                            $t_num    = (int) rbfw_timely_available_quantity_updated( $data_id, $timely_ymd, $t_start, $timely_ymd, $t_end );
                                            $t_avail  = $t_num;
                                            $t_zero   = ( $t_num <= 0 );
                                        } else {
                                            $t_window = '—';
                                            $t_avail  = '—';
                                            $t_zero   = false;
                                        }
                                        ?>
                                        <tr>
                                            <td><?php echo esc_html( $t_name ); ?></td>
                                            <td><?php echo esc_html( $t_window ); ?></td>
                                            <td class="rbfw_inv_qty_cell <?php echo esc_attr( $t_zero ? 'rbfw_inv_qty_cell_zero' : '' ); ?>"><?php echo esc_html( $t_avail ); ?></td>
                                        </tr>
                                    <?php } ?>
                                    </tbody>
                                </table>
                            <?php } ?>
                            <div class="rbfw_inv_model_note">
                                <?php if ( $timely_dur ) {
                                    esc_html_e( 'Duration-based options have no fixed window — availability depends on the pickup time the customer picks, so only the shared pool is reported.', 'booking-and-rental-manager-for-woocommerce' );
                                } else {
                                    esc_html_e( 'Every window draws on the same pool. Overlapping windows therefore compete for the same units.', 'booking-and-rental-manager-for-woocommerce' );
                                } ?>
                            </div>
                        </div>
                    <?php } ?>

                    <?php
                    /* Multi-day types: one pool held on every date of a booking. The
                       page previously showed nothing but the hero number for these, so
                       there was no way to see what was consuming the stock or when it
                       comes back.

                       The rows below deliberately reuse this modal's OWN closing-stock
                       filter (managed statuses + picked, minus deposit-only partials)
                       rather than the availability engine's wider set, so the listed
                       orders always add up to the "Booked This Date" tile — which is
                       $sold_item_qty, computed by that same filter above. */
                    $rbfw_md_types = apply_filters( 'rbfw_inventory_md_types', array( 'bike_car_md', 'dress', 'equipment', 'others' ) );
                    if ( in_array( $rent_type, $rbfw_md_types, true ) ) {
                        /* Mirrors the availability engine: a buffer overrides everything,
                           otherwise 'no' drops the last booked date (return date freed)
                           and 'yes' keeps holding it. */
                        $md_hold_return_date = ( get_post_meta( $data_id, 'stock_manage_on_return_date', true ) === 'yes' );
                        $md_buffer_after     = (int) get_post_meta( $data_id, 'rbfw_buffer_time_after', true );

                        $md_managed = rbfw_get_option( 'inventory_managed_order_status', 'rbfw_basic_gen_settings' );
                        $md_managed = is_array( $md_managed ) ? $md_managed : array( 'processing' => 'processing', 'completed' => 'completed' );
                        // Plus the statuses the booking gate counts (on-hold / pending), so this matches it.
                        $md_managed = array_merge( array_values( $md_managed ), rbfw_get_blocking_order_statuses() );
                        $md_reduce_stock = get_option( 'mepp_reduce_stock', 'full' );

                        $md_rows = array();
                        /* Only the closing-stock request computes $sold_item_qty; listing
                           holders against untouched totals would not reconcile. */
                        $md_entries = ( 'closing' === $data_request ) ? $rbfw_inventory : array();
                        foreach ( $md_entries as $md_order_id => $md_entry ) {
                            if ( ! is_array( $md_entry ) ) {
                                continue;
                            }
                            $md_dates = ! empty( $md_entry['booked_dates'] ) ? (array) $md_entry['booked_dates'] : array();
                            if ( empty( $md_dates ) || ! in_array( $data_date, $md_dates ) ) {
                                continue;
                            }
                            $md_status = isset( $md_entry['rbfw_order_status'] ) ? $md_entry['rbfw_order_status'] : '';
                            if ( 'partially-paid' === $md_status && 'deposit' === $md_reduce_stock ) {
                                continue;
                            }
                            if ( ! in_array( $md_status, $md_managed ) && 'picked' !== $md_status ) {
                                continue;
                            }
                            $md_rows[] = array(
                                'order_id' => (int) $md_order_id,
                                'from'     => reset( $md_dates ),
                                'to'       => end( $md_dates ),
                                'qty'      => ! empty( $md_entry['rbfw_item_quantity'] ) ? (int) $md_entry['rbfw_item_quantity'] : 0,
                                'status'   => $md_status,
                            );
                        }
                        ?>
                        <div class="rbfw_inv_modal_section">
                            <div class="rbfw_inv_section_label"><?php echo rbfw_inv_icon('calendar'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?> <?php esc_html_e('Multi-Day Stock','booking-and-rental-manager-for-woocommerce'); ?></div>
                            <div class="rbfw_inv_sum_grid">
                                <div class="rbfw_inv_sum_tile">
                                    <div class="rbfw_inv_sum_label"><?php esc_html_e('Total Stock','booking-and-rental-manager-for-woocommerce'); ?></div>
                                    <div class="rbfw_inv_sum_value"><?php echo esc_html( $rbfw_item_stock_quantity ); ?></div>
                                </div>
                                <div class="rbfw_inv_sum_tile">
                                    <div class="rbfw_inv_sum_label"><?php esc_html_e('Booked This Date','booking-and-rental-manager-for-woocommerce'); ?></div>
                                    <div class="rbfw_inv_sum_value"><?php echo esc_html( $sold_item_qty ); ?></div>
                                </div>
                                <div class="rbfw_inv_sum_tile">
                                    <div class="rbfw_inv_sum_label"><?php esc_html_e('Remaining','booking-and-rental-manager-for-woocommerce'); ?></div>
                                    <div class="rbfw_inv_sum_value <?php echo esc_attr( $remaining_item_stock <= 0 ? 'rbfw_inv_sum_zero' : '' ); ?>"><?php echo esc_html( $remaining_item_stock ); ?></div>
                                </div>
                            </div>
                            <table class="rbfw_inv_mini_table">
                                <thead><tr><th><?php esc_html_e('Order','booking-and-rental-manager-for-woocommerce'); ?></th><th><?php esc_html_e('Held For','booking-and-rental-manager-for-woocommerce'); ?></th><th class="rbfw_inv_ta_r"><?php esc_html_e('Qty','booking-and-rental-manager-for-woocommerce'); ?></th></tr></thead>
                                <tbody>
                                <?php if ( ! empty( $md_rows ) ) {
                                    foreach ( $md_rows as $md_row ) {
                                        $md_status_name = function_exists( 'wc_get_order_status_name' ) ? wc_get_order_status_name( $md_row['status'] ) : $md_row['status'];
                                        ?>
                                        <tr>
                                            <td>#<?php echo esc_html( $md_row['order_id'] ); ?> <span class="rbfw_inv_md_status"><?php echo esc_html( $md_status_name ); ?></span></td>
                                            <td><?php echo esc_html( $md_row['from'] . ' → ' . $md_row['to'] ); ?></td>
                                            <td class="rbfw_inv_qty_cell"><?php echo esc_html( $md_row['qty'] ); ?></td>
                                        </tr>
                                    <?php }
                                } else { ?>
                                    <tr><td colspan="3" class="rbfw_inv_empty_modal"><?php esc_html_e('Nothing is holding stock on this date','booking-and-rental-manager-for-woocommerce'); ?></td></tr>
                                <?php } ?>
                                </tbody>
                            </table>
                            <div class="rbfw_inv_model_note">
                                <?php
                                if ( $md_buffer_after > 0 ) {
                                    /* translators: %d: buffer hours configured after drop-off. */
                                    echo esc_html( sprintf( _n( 'Released %d hour after drop-off (buffer time).', 'Released %d hours after drop-off (buffer time).', $md_buffer_after, 'booking-and-rental-manager-for-woocommerce' ), $md_buffer_after ) );
                                } elseif ( $md_hold_return_date ) {
                                    esc_html_e( 'Held through the return date itself — the drop-off day is not resold.', 'booking-and-rental-manager-for-woocommerce' );
                                } else {
                                    esc_html_e( 'Held up to the day before drop-off — the return date is bookable again.', 'booking-and-rental-manager-for-woocommerce' );
                                }
                                ?>
                                <?php echo ' ' . esc_html( $stock_model['title'] ); ?>
                            </div>
                        </div>
                    <?php } ?>

                    <?php
                    /* Per-value stock. Single Day is included here: its closing-stock
                       decrement is computed above but the table was never rendered, so
                       sold-out sizes on a single-day item were invisible on this page.
                       Resort has no variations UI, and Appointment hides the Inventory
                       tab entirely, so neither can produce meaningful rows. */
                    if($rbfw_enable_variations == 'yes' && !empty($rbfw_variations_data) && $rent_type != 'resort' && $rent_type != 'appointment'){ ?>
                        <?php foreach ($rbfw_variations_data as $_variations_data) { ?>
                        <div class="rbfw_inv_modal_section">
                            <div class="rbfw_inv_section_label"><?php echo rbfw_inv_icon('clone'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?> <?php echo esc_html( $_variations_data['field_label'] ?? '' ); ?></div>
                            <?php if(!empty($_variations_data['value'])){ ?>
                            <table class="rbfw_inv_mini_table">
                                <thead><tr><th><?php esc_html_e('Name','booking-and-rental-manager-for-woocommerce'); ?></th><th class="rbfw_inv_ta_r"><?php esc_html_e('Available Qty','booking-and-rental-manager-for-woocommerce'); ?></th></tr></thead>
                                <tbody>
                                <?php foreach ($_variations_data['value'] as $value) {
                                    $v_zero = ( empty( $value['quantity'] ) || $value['quantity'] <= 0 ); ?>
                                    <tr><td><?php echo esc_html($value['name']); ?></td><td class="rbfw_inv_qty_cell <?php echo esc_attr( $v_zero ? 'rbfw_inv_qty_cell_zero' : '' ); ?>"><?php echo esc_html( $value['quantity'] ); ?></td></tr>
                                <?php } ?>
                                </tbody>
                            </table>
                            <?php } ?>
                        </div>
                        <?php } ?>
                    <?php } ?>

                    <!-- Extra services -->
                    <div class="rbfw_inv_modal_section">
                        <div class="rbfw_inv_section_label"><?php echo rbfw_inv_icon('sparkles'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?> <?php esc_html_e('Extra Services','booking-and-rental-manager-for-woocommerce'); ?></div>
                        <table class="rbfw_inv_mini_table">
                            <thead><tr><th><?php esc_html_e('Service Name','booking-and-rental-manager-for-woocommerce'); ?></th><th class="rbfw_inv_ta_r"><?php esc_html_e('Available Qty','booking-and-rental-manager-for-woocommerce'); ?></th></tr></thead>
                            <tbody>
                            <?php if(!empty($rbfw_extra_service_data)){
                                foreach ($rbfw_extra_service_data as $extra_service_data) { ?>
                                <tr><td><?php echo esc_html($extra_service_data['service_name']); ?></td><td class="rbfw_inv_qty_cell"><?php echo esc_html($extra_service_data['service_qty']); ?></td></tr>
                            <?php }
                            } else { ?>
                                <tr><td colspan="2" class="rbfw_inv_empty_modal"><?php esc_html_e('No extra services available','booking-and-rental-manager-for-woocommerce'); ?></td></tr>
                            <?php } ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Category wise -->
                    <?php
                    $rbfw_service_category_price = get_post_meta($data_id, 'rbfw_service_category_price', true);
                    if(!is_array($rbfw_service_category_price)){
                        $rbfw_service_category_price = json_decode($rbfw_service_category_price, true);
                    }
                    ?>
                    <div class="rbfw_inv_modal_section">
                        <div class="rbfw_inv_section_label"><?php echo rbfw_inv_icon('tag'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?> <?php esc_html_e('Category Wise Service','booking-and-rental-manager-for-woocommerce'); ?></div>
                        <?php if (!empty($rbfw_service_category_price)) {
                            foreach($rbfw_service_category_price as $key=>$item1){
                                $cat_title = $item1['cat_title'];
                                ?>
                                <div class="rbfw_inv_cat_block">
                                    <div class="rbfw_inv_cat_title"><?php echo rbfw_inv_icon('tag'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?> <?php echo esc_html($cat_title); ?></div>
                                    <table class="rbfw_inv_mini_table">
                                        <tbody>
                                        <?php
                                        $service_q = [];
                                        foreach ($item1['cat_services'] as $key1=>$single){
                                            if($single['title']){
                                                $service_q[] = array('date'=>$data_date,$single['title']=>total_service_quantity($cat_title,$single['title'],$data_date,$rbfw_inventory,$inventory_based_on_return));
                                                ?>
                                                <tr><td><?php echo esc_html($single['title']); ?></td><td class="rbfw_inv_qty_cell"><?php echo esc_html($single['stock_quantity'] - max(array_column($service_q, $single['title']))); ?></td></tr>
                                                <?php
                                            }
                                        }
                                        ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php }
                        } else { ?>
                            <div class="rbfw_inv_empty_modal_note"><?php esc_html_e('No category services configured','booking-and-rental-manager-for-woocommerce'); ?></div>
                        <?php } ?>
                    </div>

                </div><!-- /.rbfw_inv_modal_body -->
            </div><!-- /.rbfw_inv_modal -->
            <?php
            wp_die();
        }

/**
 * Sanitize a posted stock-quantity value.
 *
 * Mirrors what the classic item editor accepts (plain sanitize_text_field,
 * no forced int-cast — rbfw_resort_room_data's qty field ships with
 * step=".01", so it can legitimately be a decimal). Non-numeric input and
 * negative numbers are clamped to 0.
 *
 * @param mixed $value Raw posted value.
 * @return int|float
 */
function rbfw_inv_sanitize_qty( $value ) {
    $value = sanitize_text_field( wp_unslash( (string) $value ) );
    if ( ! is_numeric( $value ) ) {
        return 0;
    }
    $number = $value + 0; // Numeric string -> int or float, matching its precision.
    return $number < 0 ? 0 : $number;
}

/**
 * AJAX: render the "Edit Stock" form for the Inventory admin page.
 *
 * The Item Stock column shows one merged number, but the underlying meta
 * shape differs per rent type (a single flat quantity, a per-variation-value
 * quantity, a per-rent-type quantity for bike_car_sd/appointment, or a
 * per-room quantity for resort). This renders the correct editable shape for
 * the item so saving here writes to the exact same meta keys/indexes the
 * classic + modern item editors read — the item editor and this page never
 * fall out of sync.
 */
function rbfw_get_stock_edit_form() {

    check_ajax_referer( 'rbfw_get_stock_edit_form_action', 'nonce' );

    if ( ! current_user_can( 'edit_posts' ) ) {
        wp_send_json_error( 'Unauthorized access', 403 );
    }

    // Edit Stock is a Pro feature. The button is hidden client-side for
    // free-plugin users, but that alone isn't enforcement — someone could
    // still POST directly to this action, so gate it here too.
    if ( ! function_exists( 'rbfw_check_pro_active' ) || ! rbfw_check_pro_active() ) {
        wp_send_json_error( __( 'Editing stock from the Inventory page is a Pro feature.', 'booking-and-rental-manager-for-woocommerce' ), 403 );
    }

    $post_id = isset( $_POST['data_id'] ) ? absint( $_POST['data_id'] ) : 0;

    if ( ! $post_id || get_post_type( $post_id ) !== 'rbfw_item' || ! current_user_can( 'edit_post', $post_id ) ) {
        wp_send_json_error( 'Unauthorized access', 403 );
    }

    $rent_type = get_post_meta( $post_id, 'rbfw_item_type', true );
    $rent_type = ! empty( $rent_type ) ? $rent_type : '';

    $rbfw_enable_variations = get_post_meta( $post_id, 'rbfw_enable_variations', true );
    $rbfw_enable_variations = ! empty( $rbfw_enable_variations ) ? $rbfw_enable_variations : 'no';

    $manage_inventory_as_timely = get_post_meta( $post_id, 'manage_inventory_as_timely', true );
    $manage_inventory_as_timely = ! empty( $manage_inventory_as_timely ) ? $manage_inventory_as_timely : 'off';

    $rbfw_variations_data = get_post_meta( $post_id, 'rbfw_variations_data', true );
    $rbfw_variations_data = ! empty( $rbfw_variations_data ) ? $rbfw_variations_data : [];

    $rbfw_resort_room_data = get_post_meta( $post_id, 'rbfw_resort_room_data', true );
    $rbfw_resort_room_data = ! empty( $rbfw_resort_room_data ) ? $rbfw_resort_room_data : [];

    $rbfw_bike_car_sd_data = get_post_meta( $post_id, 'rbfw_bike_car_sd_data', true );
    $rbfw_bike_car_sd_data = ! empty( $rbfw_bike_car_sd_data ) ? $rbfw_bike_car_sd_data : [];

    $rbfw_item_stock_quantity = get_post_meta( $post_id, 'rbfw_item_stock_quantity', true );
    $rbfw_item_stock_quantity = ( $rbfw_item_stock_quantity !== '' && $rbfw_item_stock_quantity !== false ) ? $rbfw_item_stock_quantity : 0;

    $rbfw_item_stock_quantity_timely = get_post_meta( $post_id, 'rbfw_item_stock_quantity_timely', true );
    $rbfw_item_stock_quantity_timely = ( $rbfw_item_stock_quantity_timely !== '' && $rbfw_item_stock_quantity_timely !== false ) ? $rbfw_item_stock_quantity_timely : 0;

    $rbfw_extra_service_data = get_post_meta( $post_id, 'rbfw_extra_service_data', true );
    $rbfw_extra_service_data = ! empty( $rbfw_extra_service_data ) ? $rbfw_extra_service_data : [];

    $modal_title = get_the_title( $post_id );
    ?>
    <div class="rbfw_inv_modal">
        <div class="rbfw_inv_modal_head">
            <div class="rbfw_inv_modal_icon"><?php echo rbfw_inv_icon('pencil'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?></div>
            <div class="rbfw_inv_modal_title_wrap">
                <div class="rbfw_inv_modal_title"><?php echo esc_html( $modal_title ); ?></div>
                <div class="rbfw_inv_modal_sub"><?php esc_html_e( 'Edit Stock', 'booking-and-rental-manager-for-woocommerce' ); ?></div>
            </div>
            <a href="#" class="rbfw_inv_modal_close" aria-label="<?php esc_attr_e( 'Close', 'booking-and-rental-manager-for-woocommerce' ); ?>"><?php echo rbfw_inv_icon('x'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?></a>
        </div>

        <form class="rbfw_inv_edit_stock_form" data-post-id="<?php echo esc_attr( $post_id ); ?>">
            <div class="rbfw_inv_modal_body">

                <?php if ( $rent_type === 'multiple_items' ) : ?>

                    <?php
                    $mi_rows = get_post_meta( $post_id, 'multiple_items_info', true );
                    $mi_rows = is_array( $mi_rows ) ? $mi_rows : [];
                    ?>
                    <div class="rbfw_inv_modal_section">
                        <div class="rbfw_inv_section_label"><?php echo rbfw_inv_icon('box'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?> <?php esc_html_e( 'Sub-item Stock', 'booking-and-rental-manager-for-woocommerce' ); ?></div>
                        <?php if ( ! empty( $mi_rows ) ) : ?>
                            <table class="rbfw_inv_mini_table">
                                <thead>
                                    <tr>
                                        <th><?php esc_html_e( 'Item', 'booking-and-rental-manager-for-woocommerce' ); ?></th>
                                        <th><?php esc_html_e( 'Inventory Source', 'booking-and-rental-manager-for-woocommerce' ); ?></th>
                                        <th class="rbfw_inv_ta_r"><?php esc_html_e( 'Qty', 'booking-and-rental-manager-for-woocommerce' ); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ( $mi_rows as $mi_i => $mi_row ) :
                                    $mi_src = function_exists( 'rbfw_mi_row_source_id' ) ? rbfw_mi_row_source_id( $mi_row ) : 0;
                                    ?>
                                    <tr>
                                        <td><?php echo esc_html( $mi_row['item_name'] ?? '' ); ?></td>
                                        <td>
                                            <?php if ( $mi_src ) : ?>
                                                <a href="<?php echo esc_url( admin_url( 'post.php?post=' . $mi_src . '&action=edit' ) ); ?>" class="rbfw_inv_shared_link">
                                                    <?php echo esc_html( rbfw_mi_source_title( $mi_src ) ); ?>
                                                </a>
                                                <span class="rbfw_inv_shared_pool"><?php
                                                    printf(
                                                        /* translators: %d: units of stock on the linked rental item. */
                                                        esc_html__( 'shared pool: %d', 'booking-and-rental-manager-for-woocommerce' ),
                                                        esc_html( rbfw_mi_source_stock( $mi_src ) )
                                                    );
                                                ?></span>
                                            <?php else : ?>
                                                <span class="rbfw_inv_shared_pool"><?php esc_html_e( 'Own inventory', 'booking-and-rental-manager-for-woocommerce' ); ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="rbfw_inv_qty_cell"><input type="number" min="0" step="1" class="rbfw_inv_qty_input" name="qty[mi][<?php echo esc_attr( $mi_i ); ?>]" value="<?php echo esc_attr( $mi_row['available_qty'] ?? 0 ); ?>"></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                            <p class="rbfw_inv_modal_hint">
                                <?php esc_html_e( 'For a linked row, Qty is a cap on the shared pool — set 0 to offer the linked item\'s full stock. Change the pool itself on that item. For an "Own inventory" row, Qty is its private stock.', 'booking-and-rental-manager-for-woocommerce' ); ?>
                            </p>
                        <?php else : ?>
                            <div class="rbfw_inv_empty_modal_note"><?php esc_html_e( 'No sub-items configured. Add them on the item\'s Pricing tab first.', 'booking-and-rental-manager-for-woocommerce' ); ?></div>
                        <?php endif; ?>
                    </div>

                <?php elseif ( $rent_type === 'resort' ) : ?>

                    <div class="rbfw_inv_modal_section">
                        <div class="rbfw_inv_section_label"><?php echo rbfw_inv_icon('bed'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?> <?php esc_html_e( 'Room Stock', 'booking-and-rental-manager-for-woocommerce' ); ?></div>
                        <?php if ( ! empty( $rbfw_resort_room_data ) ) : ?>
                            <table class="rbfw_inv_mini_table">
                                <thead><tr><th><?php esc_html_e( 'Room Type', 'booking-and-rental-manager-for-woocommerce' ); ?></th><th class="rbfw_inv_ta_r"><?php esc_html_e( 'Stock Qty', 'booking-and-rental-manager-for-woocommerce' ); ?></th></tr></thead>
                                <tbody>
                                <?php foreach ( $rbfw_resort_room_data as $i => $room ) : ?>
                                    <tr>
                                        <td><?php echo esc_html( $room['room_type'] ?? '' ); ?></td>
                                        <td class="rbfw_inv_qty_cell"><input type="number" min="0" step="any" class="rbfw_inv_qty_input" name="qty[room][<?php echo esc_attr( $i ); ?>]" value="<?php echo esc_attr( $room['rbfw_room_available_qty'] ?? 0 ); ?>"></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php else : ?>
                            <div class="rbfw_inv_empty_modal_note"><?php esc_html_e( 'No rooms configured. Add rooms in the item editor first.', 'booking-and-rental-manager-for-woocommerce' ); ?></div>
                        <?php endif; ?>
                    </div>

                <?php elseif ( $rent_type === 'bike_car_sd' || $rent_type === 'appointment' ) : ?>

                    <?php if ( $manage_inventory_as_timely === 'on' ) : ?>
                        <div class="rbfw_inv_modal_section">
                            <div class="rbfw_inv_section_label"><?php echo rbfw_inv_icon('clock'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?> <?php esc_html_e( 'Timely Stock', 'booking-and-rental-manager-for-woocommerce' ); ?></div>
                            <input type="number" min="0" step="any" class="rbfw_inv_qty_input rbfw_inv_qty_input_flat" name="qty[timely]" value="<?php echo esc_attr( $rbfw_item_stock_quantity_timely ); ?>">
                        </div>
                    <?php else : ?>
                        <div class="rbfw_inv_modal_section">
                            <div class="rbfw_inv_section_label"><?php echo rbfw_inv_icon('car'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?> <?php esc_html_e( 'Rent Type Stock', 'booking-and-rental-manager-for-woocommerce' ); ?></div>
                            <?php if ( ! empty( $rbfw_bike_car_sd_data ) ) : ?>
                                <table class="rbfw_inv_mini_table">
                                    <thead><tr><th><?php esc_html_e( 'Rent Type', 'booking-and-rental-manager-for-woocommerce' ); ?></th><th class="rbfw_inv_ta_r"><?php esc_html_e( 'Stock Qty', 'booking-and-rental-manager-for-woocommerce' ); ?></th></tr></thead>
                                    <tbody>
                                    <?php foreach ( $rbfw_bike_car_sd_data as $i => $sd ) : ?>
                                        <tr>
                                            <td><?php echo esc_html( $sd['rent_type'] ?? '' ); ?></td>
                                            <td class="rbfw_inv_qty_cell"><input type="number" min="0" step="any" class="rbfw_inv_qty_input" name="qty[sd][<?php echo esc_attr( $i ); ?>]" value="<?php echo esc_attr( $sd['qty'] ?? 0 ); ?>"></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php else : ?>
                                <div class="rbfw_inv_empty_modal_note"><?php esc_html_e( 'No rent types configured. Add them in the item editor first.', 'booking-and-rental-manager-for-woocommerce' ); ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                <?php elseif ( $rbfw_enable_variations === 'yes' ) : ?>

                    <?php if ( ! empty( $rbfw_variations_data ) ) : ?>
                        <?php foreach ( $rbfw_variations_data as $field_i => $group ) : ?>
                            <div class="rbfw_inv_modal_section">
                                <div class="rbfw_inv_section_label"><?php echo rbfw_inv_icon('clone'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?> <?php echo esc_html( $group['field_label'] ?? '' ); ?></div>
                                <?php if ( ! empty( $group['value'] ) ) : ?>
                                    <table class="rbfw_inv_mini_table">
                                        <thead><tr><th><?php esc_html_e( 'Name', 'booking-and-rental-manager-for-woocommerce' ); ?></th><th class="rbfw_inv_ta_r"><?php esc_html_e( 'Stock Qty', 'booking-and-rental-manager-for-woocommerce' ); ?></th></tr></thead>
                                        <tbody>
                                        <?php foreach ( $group['value'] as $value_i => $value ) : ?>
                                            <tr>
                                                <td><?php echo esc_html( $value['name'] ?? '' ); ?></td>
                                                <td class="rbfw_inv_qty_cell"><input type="number" min="0" step="any" class="rbfw_inv_qty_input" name="qty[variation][<?php echo esc_attr( $field_i ); ?>][<?php echo esc_attr( $value_i ); ?>]" value="<?php echo esc_attr( $value['quantity'] ?? 0 ); ?>"></td>
                                            </tr>
                                        <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php else : ?>
                        <div class="rbfw_inv_empty_modal_note"><?php esc_html_e( 'No variations configured. Add them in the item editor first.', 'booking-and-rental-manager-for-woocommerce' ); ?></div>
                    <?php endif; ?>

                <?php else : ?>

                    <div class="rbfw_inv_modal_section">
                        <div class="rbfw_inv_section_label"><?php echo rbfw_inv_icon('box'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?> <?php esc_html_e( 'Stock Quantity', 'booking-and-rental-manager-for-woocommerce' ); ?></div>
                        <input type="number" min="0" step="any" class="rbfw_inv_qty_input rbfw_inv_qty_input_flat" name="qty[flat]" value="<?php echo esc_attr( $rbfw_item_stock_quantity ); ?>">
                    </div>

                <?php endif; ?>

                <?php if ( ! empty( $rbfw_extra_service_data ) ) : ?>
                    <div class="rbfw_inv_modal_section">
                        <div class="rbfw_inv_section_label"><?php echo rbfw_inv_icon('sparkles'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?> <?php esc_html_e( 'Extra Services', 'booking-and-rental-manager-for-woocommerce' ); ?></div>
                        <table class="rbfw_inv_mini_table">
                            <thead><tr><th><?php esc_html_e( 'Service Name', 'booking-and-rental-manager-for-woocommerce' ); ?></th><th class="rbfw_inv_ta_r"><?php esc_html_e( 'Stock Qty', 'booking-and-rental-manager-for-woocommerce' ); ?></th></tr></thead>
                            <tbody>
                            <?php foreach ( $rbfw_extra_service_data as $i => $service ) : ?>
                                <tr>
                                    <td><?php echo esc_html( $service['service_name'] ?? '' ); ?></td>
                                    <td class="rbfw_inv_qty_cell"><input type="number" min="0" step="any" class="rbfw_inv_qty_input" name="qty[extra_service][<?php echo esc_attr( $i ); ?>]" value="<?php echo esc_attr( $service['service_qty'] ?? 0 ); ?>"></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <p class="rbfw_inv_edit_stock_msg" role="alert" aria-live="polite"></p>
            </div>
            <div class="rbfw_inv_modal_foot">
                <button type="button" class="rbfw_inv_modal_btn rbfw_inv_modal_btn_ghost rbfw_inv_modal_close"><?php esc_html_e( 'Cancel', 'booking-and-rental-manager-for-woocommerce' ); ?></button>
                <button type="submit" class="rbfw_inv_modal_btn rbfw_inv_modal_btn_primary rbfw_inv_edit_stock_save"><?php echo rbfw_inv_icon('check'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG ?> <?php esc_html_e( 'Save Changes', 'booking-and-rental-manager-for-woocommerce' ); ?></button>
            </div>
        </form>
    </div>
    <?php
    wp_die();
}

/**
 * AJAX: persist stock quantities edited from the Inventory admin page.
 *
 * Re-derives the rent type / variations / timely flags from post meta
 * (never trusts the client for that), then writes only the quantity field
 * inside the existing stored row for that shape — every other field on the
 * row (rent_type, price, room description, variation name, etc.) is left
 * untouched, so this can never corrupt data the item editor owns. This keeps
 * the Inventory page and the item editor reading/writing the exact same
 * meta, so a change here always reflects on the item and vice versa.
 */
function rbfw_update_inventory_stock() {

    check_ajax_referer( 'rbfw_update_inventory_stock_action', 'nonce' );

    if ( ! current_user_can( 'edit_posts' ) ) {
        wp_send_json_error( 'Unauthorized access', 403 );
    }

    // Same Pro gate as rbfw_get_stock_edit_form() — enforced here too so the
    // save endpoint can't be hit directly, bypassing the hidden UI.
    if ( ! function_exists( 'rbfw_check_pro_active' ) || ! rbfw_check_pro_active() ) {
        wp_send_json_error( __( 'Editing stock from the Inventory page is a Pro feature.', 'booking-and-rental-manager-for-woocommerce' ), 403 );
    }

    $post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;

    if ( ! $post_id || get_post_type( $post_id ) !== 'rbfw_item' || ! current_user_can( 'edit_post', $post_id ) ) {
        wp_send_json_error( 'Unauthorized access', 403 );
    }

    $rent_type = get_post_meta( $post_id, 'rbfw_item_type', true );
    $rent_type = ! empty( $rent_type ) ? $rent_type : '';

    $rbfw_enable_variations = get_post_meta( $post_id, 'rbfw_enable_variations', true );
    $rbfw_enable_variations = ! empty( $rbfw_enable_variations ) ? $rbfw_enable_variations : 'no';

    $manage_inventory_as_timely = get_post_meta( $post_id, 'manage_inventory_as_timely', true );
    $manage_inventory_as_timely = ! empty( $manage_inventory_as_timely ) ? $manage_inventory_as_timely : 'off';

    $qty = isset( $_POST['qty'] ) && is_array( $_POST['qty'] ) ? $_POST['qty'] : [];

    if ( $rent_type === 'multiple_items' ) {

        /* A package's stock lives on its sub-item rows. Writing the flat
           rbfw_item_stock_quantity here (the old fall-through) changed nothing a
           package actually reads. */
        $mi_rows = get_post_meta( $post_id, 'multiple_items_info', true );
        $mi_rows = is_array( $mi_rows ) ? $mi_rows : [];
        $posted  = isset( $qty['mi'] ) && is_array( $qty['mi'] ) ? $qty['mi'] : [];

        foreach ( $posted as $i => $value ) {
            $i = absint( $i );
            if ( isset( $mi_rows[ $i ] ) && is_array( $mi_rows[ $i ] ) ) {
                $mi_rows[ $i ]['available_qty'] = (int) rbfw_inv_sanitize_qty( $value );
            }
        }
        update_post_meta( $post_id, 'multiple_items_info', $mi_rows );

    } elseif ( $rent_type === 'resort' ) {

        $room_data = get_post_meta( $post_id, 'rbfw_resort_room_data', true );
        $room_data = is_array( $room_data ) ? $room_data : [];
        $posted    = isset( $qty['room'] ) && is_array( $qty['room'] ) ? $qty['room'] : [];

        foreach ( $posted as $i => $value ) {
            $i = absint( $i );
            if ( isset( $room_data[ $i ] ) ) {
                $room_data[ $i ]['rbfw_room_available_qty'] = rbfw_inv_sanitize_qty( $value );
            }
        }
        update_post_meta( $post_id, 'rbfw_resort_room_data', $room_data );

    } elseif ( $rent_type === 'bike_car_sd' || $rent_type === 'appointment' ) {

        if ( $manage_inventory_as_timely === 'on' ) {
            $timely = isset( $qty['timely'] ) ? rbfw_inv_sanitize_qty( $qty['timely'] ) : 0;
            update_post_meta( $post_id, 'rbfw_item_stock_quantity_timely', $timely );
        } else {
            $sd_data = get_post_meta( $post_id, 'rbfw_bike_car_sd_data', true );
            $sd_data = is_array( $sd_data ) ? $sd_data : [];
            $posted  = isset( $qty['sd'] ) && is_array( $qty['sd'] ) ? $qty['sd'] : [];

            foreach ( $posted as $i => $value ) {
                $i = absint( $i );
                if ( isset( $sd_data[ $i ] ) ) {
                    $sd_data[ $i ]['qty'] = rbfw_inv_sanitize_qty( $value );
                }
            }
            update_post_meta( $post_id, 'rbfw_bike_car_sd_data', $sd_data );
        }
    } elseif ( $rbfw_enable_variations === 'yes' ) {

        $variations_data = get_post_meta( $post_id, 'rbfw_variations_data', true );
        $variations_data = is_array( $variations_data ) ? $variations_data : [];
        $posted          = isset( $qty['variation'] ) && is_array( $qty['variation'] ) ? $qty['variation'] : [];

        foreach ( $posted as $field_i => $values ) {
            $field_i = absint( $field_i );
            if ( ! is_array( $values ) || ! isset( $variations_data[ $field_i ]['value'] ) || ! is_array( $variations_data[ $field_i ]['value'] ) ) {
                continue;
            }
            foreach ( $values as $value_i => $value ) {
                $value_i = absint( $value_i );
                if ( isset( $variations_data[ $field_i ]['value'][ $value_i ] ) ) {
                    $variations_data[ $field_i ]['value'][ $value_i ]['quantity'] = rbfw_inv_sanitize_qty( $value );
                }
            }
        }
        update_post_meta( $post_id, 'rbfw_variations_data', $variations_data );

    } else {
        $flat = isset( $qty['flat'] ) ? rbfw_inv_sanitize_qty( $qty['flat'] ) : 0;
        update_post_meta( $post_id, 'rbfw_item_stock_quantity', $flat );
    }

    /* Extra services are a flat, rent-type-independent list, so this always
     * runs alongside whichever item-stock shape applied above. */
    if ( isset( $qty['extra_service'] ) && is_array( $qty['extra_service'] ) ) {
        $extra_service_data = get_post_meta( $post_id, 'rbfw_extra_service_data', true );
        $extra_service_data = is_array( $extra_service_data ) ? $extra_service_data : [];

        foreach ( $qty['extra_service'] as $i => $value ) {
            $i = absint( $i );
            if ( isset( $extra_service_data[ $i ] ) ) {
                $extra_service_data[ $i ]['service_qty'] = rbfw_inv_sanitize_qty( $value );
            }
        }
        update_post_meta( $post_id, 'rbfw_extra_service_data', $extra_service_data );
    }

    $totals = rbfw_inventory_item_stock_totals( $post_id );

    wp_send_json_success( array(
        'total'    => $totals['item_stock'],
        'es_total' => $totals['es_qty'],
    ) );
}

/* =====================================================================
 * Server-side availability validation (prevents double-booking).
 *
 * The pricing/availability engine above is only consumed by the AJAX
 * price-calculation endpoints to *draw* the booking form; nothing on the
 * server re-checked availability when an item was added to the cart or when
 * the order was placed, so an overlapping booking could still be completed
 * (race, stale cart, bypassed JS, or an item with no stock configured).
 *
 * The helpers below add the missing server-side gate. They reuse the exact
 * same interval-overlap + buffer + return-date model as
 * rbfw_get_multiple_date_available_qty(), so a booking the form shows as
 * available stays bookable — only genuine over-capacity overlaps are blocked.
 * ===================================================================== */

/**
 * Order statuses that occupy a rental slot for *server-side validation*.
 *
 * Starts from the admin-configured managed statuses
 * (rbfw_basic_gen_settings → inventory_managed_order_status, default
 * processing + completed), always includes picked, and — per the configured
 * overbooking policy — also pending + on-hold, so an unpaid reservation still
 * holds its dates during checkout. Honors "inventory based on return".
 *
 * @return string[] Status slugs (without the wc- prefix).
 */
function rbfw_get_blocking_order_statuses() {
	$managed = rbfw_get_option( 'inventory_managed_order_status', 'rbfw_basic_gen_settings' );
	$managed = is_array( $managed ) ? array_values( $managed ) : array( 'processing', 'completed' );

	$blocking = array_merge( $managed, array( 'processing', 'completed', 'picked', 'pending', 'on-hold' ) );

	if ( rbfw_get_option( 'inventory_based_on_return', 'rbfw_basic_gen_settings' ) === 'yes' ) {
		$blocking[] = 'returned';
	}

	/**
	 * Filter the order statuses that reserve a rental slot during validation.
	 *
	 * @param string[] $blocking Status slugs.
	 */
	return apply_filters( 'rbfw_blocking_order_statuses', array_values( array_unique( $blocking ) ) );
}

/**
 * Effective main stock for a rental item.
 *
 * An item with a blank/unset stock quantity is treated as a single unit (1),
 * so a forgotten stock field can never silently allow double-booking. A value
 * the admin explicitly set (including 0) is respected as-is.
 *
 * @param int $post_id rbfw_item id.
 * @return int
 */
function rbfw_get_effective_item_stock( $post_id ) {
	$raw = get_post_meta( $post_id, 'rbfw_item_stock_quantity', true );
	if ( '' === $raw || null === $raw || false === $raw ) {
		return 1;
	}
	return max( 0, (int) $raw );
}

/**
 * Stock configured for a single variation value (e.g. "Red", "Large").
 *
 * @param int    $post_id rbfw_item id.
 * @param string $value   Variation value name.
 * @return int|null Quantity, or null when the value can't be resolved (caller fails open).
 */
function rbfw_get_variation_stock_for_value( $post_id, $value ) {
	$data = get_post_meta( $post_id, 'rbfw_variations_data', true );
	if ( empty( $data ) || ! is_array( $data ) ) {
		return null;
	}
	foreach ( $data as $row ) {
		if ( empty( $row['value'] ) || ! is_array( $row['value'] ) ) {
			continue;
		}
		foreach ( $row['value'] as $single ) {
			if ( isset( $single['name'] ) && (string) $single['name'] === (string) $value ) {
				return isset( $single['quantity'] ) ? max( 0, (int) $single['quantity'] ) : null;
			}
		}
	}
	return null;
}

/**
 * A single representative per-unit surcharge for a variation value.
 *
 * Variations are free by default; the price is an optional surcharge added on
 * top of the duration price (line = qty x (duration_price + variation_price)).
 *
 * Booking flows price a value against the duration actually booked — see
 * rbfw_calc_variation_surcharge() (Single Day) and
 * rbfw_get_variation_md_surcharge() (multi-day). This one stays for callers
 * that have no booked duration to price against (e.g. the Pro booking editor
 * listing what a value costs): it returns the flat "Any duration" price when
 * set, otherwise the value's daily rate, otherwise its first configured
 * duration price — so a value priced only per duration never reads as free.
 *
 * @param int    $post_id rbfw_item id.
 * @param string $value   Variation value name.
 * @return float Surcharge amount ( >= 0 ).
 */
function rbfw_get_variation_price_for_value( $post_id, $value ) {
	$config = rbfw_get_variation_value_prices( $post_id, $value );

	if ( $config['flat'] > 0 ) {
		return $config['flat'];
	}
	if ( empty( $config['prices'] ) ) {
		return 0.0;
	}
	if ( isset( $config['prices']['daily'] ) && $config['prices']['daily'] > 0 ) {
		return (float) $config['prices']['daily'];
	}
	foreach ( $config['prices'] as $duration_price ) {
		if ( $duration_price > 0 ) {
			return (float) $duration_price;
		}
	}

	return 0.0;
}

/**
 * The duration options a variation value can be priced against, for one item.
 *
 * Variations are only offered for Single Day / Appointment (which price per
 * configured rent type) and for the multi-day family (which price per enabled
 * rate type), so the returned key => label map mirrors whichever pricing UI
 * that item actually uses. An empty array means "no duration options" — the
 * value then keeps its single flat surcharge.
 *
 * Keys are what rbfw_calc_variation_surcharge() looks up:
 *  - Single Day / Appointment: the rent_type string itself ("Full Day"), which
 *    is also the key the booking form posts quantities under.
 *  - Multi-day family: hourly | half_day | daily | weekly | monthly.
 *
 * @param int $post_id rbfw_item id.
 * @return array<string,string> key => translated label, in display order.
 */
function rbfw_get_variation_price_options( $post_id ) {
	$item_type = get_post_meta( $post_id, 'rbfw_item_type', true );
	$item_type = $item_type ? $item_type : 'bike_car_sd';
	$options   = array();

	if ( in_array( $item_type, array( 'bike_car_sd', 'appointment' ), true ) ) {
		$rows = get_post_meta( $post_id, 'rbfw_bike_car_sd_data', true );
		if ( ! empty( $rows ) && is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$rent_type = ( is_array( $row ) && isset( $row['rent_type'] ) ) ? trim( (string) $row['rent_type'] ) : '';
				if ( '' !== $rent_type && ! isset( $options[ $rent_type ] ) ) {
					$options[ $rent_type ] = $rent_type;
				}
			}
		}

		return $options;
	}

	if ( in_array( $item_type, array( 'bike_car_md', 'dress', 'equipment', 'others' ), true ) ) {
		// Same order the pricing tab lists them in, and the same enable flags
		// (daily is the one that defaults to on when never saved).
		$rate_types = array(
			'hourly'   => array( 'rbfw_enable_hourly_rate', 'no', __( 'Hourly', 'booking-and-rental-manager-for-woocommerce' ) ),
			'half_day' => array( 'rbfw_enable_half_day_rate', 'no', __( 'Half Day', 'booking-and-rental-manager-for-woocommerce' ) ),
			'daily'    => array( 'rbfw_enable_daily_rate', 'yes', __( 'Daily', 'booking-and-rental-manager-for-woocommerce' ) ),
			'weekly'   => array( 'rbfw_enable_weekly_rate', 'no', __( 'Weekly', 'booking-and-rental-manager-for-woocommerce' ) ),
			'monthly'  => array( 'rbfw_enable_monthly_rate', 'no', __( 'Monthly', 'booking-and-rental-manager-for-woocommerce' ) ),
		);
		foreach ( $rate_types as $key => $conf ) {
			list( $meta_key, $default, $label ) = $conf;
			$enabled = get_post_meta( $post_id, $meta_key, true );
			$enabled = ( '' === $enabled || null === $enabled ) ? $default : $enabled;
			if ( 'yes' === $enabled ) {
				$options[ $key ] = $label;
			}
		}
	}

	return $options;
}

/**
 * The configured surcharges for one variation value.
 *
 * @param int    $post_id rbfw_item id.
 * @param string $value   Variation value name.
 * @return array{flat:float,prices:array<string,float>} `flat` is the legacy
 *         single Price field (charged once per unit); `prices` holds the
 *         per-duration surcharges keyed as rbfw_get_variation_price_options().
 */
function rbfw_get_variation_value_prices( $post_id, $value ) {
	$empty = array(
		'flat'   => 0.0,
		'prices' => array(),
	);

	$data = get_post_meta( $post_id, 'rbfw_variations_data', true );
	if ( empty( $data ) || ! is_array( $data ) ) {
		return $empty;
	}

	foreach ( $data as $row ) {
		if ( empty( $row['value'] ) || ! is_array( $row['value'] ) ) {
			continue;
		}
		foreach ( $row['value'] as $single ) {
			if ( ! isset( $single['name'] ) || (string) $single['name'] !== (string) $value ) {
				continue;
			}

			$prices = array();
			if ( ! empty( $single['prices'] ) && is_array( $single['prices'] ) ) {
				foreach ( $single['prices'] as $key => $price ) {
					if ( '' === $price || null === $price ) {
						continue;
					}
					$prices[ (string) $key ] = max( 0, (float) $price );
				}
			}

			return array(
				'flat'   => ( isset( $single['price'] ) && '' !== $single['price'] ) ? max( 0, (float) $single['price'] ) : 0.0,
				'prices' => $prices,
			);
		}
	}

	return $empty;
}

/**
 * Per-unit surcharge for one variation value against a billed duration.
 *
 * Variation prices are always an EXTRA on top of the item's own duration
 * price. A value priced per duration is billed per unit of that duration
 * (2 full days x 1000 = 2000); a value with no per-duration price at all falls
 * back to the legacy flat Price, charged once per unit exactly as before — so
 * sites that only ever set the single Price field keep their current totals.
 *
 * @param int                 $post_id rbfw_item id.
 * @param string              $value   Variation value name.
 * @param array<string,float> $units   Billed units keyed as rbfw_get_variation_price_options()
 *                                     (e.g. ['daily'=>3,'hourly'=>2] or ['Full Day'=>2]).
 * @return float Surcharge for ONE unit of this value ( >= 0 ).
 */
function rbfw_calc_variation_surcharge( $post_id, $value, $units = array() ) {
	$config = rbfw_get_variation_value_prices( $post_id, $value );

	if ( empty( $config['prices'] ) ) {
		return $config['flat'];
	}

	$total = 0.0;
	foreach ( $config['prices'] as $key => $price ) {
		$count = isset( $units[ $key ] ) ? (float) $units[ $key ] : 0.0;
		if ( $count > 0 && $price > 0 ) {
			$total += $price * $count;
		}
	}

	return max( 0, $total );
}

/**
 * Convert Single Day booked option quantities into per-unit duration weights.
 *
 * In Single Day bookings, $type_info maps rent_type => booked_item_qty. The
 * cart builder multiplies rbfw_calc_variation_surcharge() by each variation's
 * chosen_qty, so passing raw item quantities caused a quadratic (qty * qty)
 * surcharge whenever more than one unit was rented. Normalising by total units
 * gives the per-unit surcharge for one item (exact rate when one option is
 * picked, weighted average when multiple options are mixed).
 *
 * @param array<string,int|float> $type_info rent_type => quantity.
 * @return array<string,float>
 */
function rbfw_sd_variation_duration_units( $type_info ) {
	if ( empty( $type_info ) || ! is_array( $type_info ) ) {
		return array();
	}

	$total_units = 0.0;
	$clean       = array();
	foreach ( $type_info as $rent_type => $qty ) {
		$q = (float) $qty;
		if ( '' === (string) $rent_type || $q <= 0 ) {
			continue;
		}
		$clean[ (string) $rent_type ] = $q;
		$total_units                 += $q;
	}

	if ( $total_units <= 0 ) {
		return array();
	}

	$weights = array();
	foreach ( $clean as $rent_type => $q ) {
		$weights[ $rent_type ] = $q / $total_units;
	}

	return $weights;
}

/**
 * Duration in hours for a single Single Day rental option row.
 *
 * Mirrors the duration resolution in RBFW_Woocommerce / RBFW_BikeCarSd_Function:
 * fixed start/end slots when enable_specific_duration is 'on', otherwise the
 * row's duration + d_type (Hours, Days, Weeks, Months).
 *
 * @param int   $post_id    rbfw_item id.
 * @param array $option_row Row from rbfw_bike_car_sd_data.
 * @return float Hours (>= 0).
 */
function rbfw_sd_option_hours( $post_id, $option_row ) {
	if ( ! is_array( $option_row ) ) {
		return 0.0;
	}

	$specific = 'on' === get_post_meta( $post_id, 'enable_specific_duration', true );
	if ( $specific ) {
		$start = isset( $option_row['start_time'] ) ? trim( (string) $option_row['start_time'] ) : '';
		$end   = isset( $option_row['end_time'] ) ? trim( (string) $option_row['end_time'] ) : '';
		if ( '' === $start || '' === $end ) {
			return 0.0;
		}
		$start_ts = strtotime( '1970-01-01 ' . $start );
		$end_ts   = strtotime( '1970-01-01 ' . $end );
		if ( false === $start_ts || false === $end_ts ) {
			return 0.0;
		}
		if ( $end_ts < $start_ts ) {
			$end_ts += DAY_IN_SECONDS;
		}
		$hours = ( $end_ts - $start_ts ) / HOUR_IN_SECONDS;
		return $hours > 0 ? round( $hours, 4 ) : 0.0;
	}

	$duration = isset( $option_row['duration'] ) && is_numeric( $option_row['duration'] ) ? (float) $option_row['duration'] : 0.0;
	if ( $duration <= 0 ) {
		return 0.0;
	}

	$d_type = ! empty( $option_row['d_type'] ) ? (string) $option_row['d_type'] : 'Hours';
	if ( 'Days' === $d_type ) {
		return $duration * 24.0;
	}
	if ( 'Weeks' === $d_type ) {
		return $duration * 24.0 * 7.0;
	}
	if ( 'Months' === $d_type ) {
		return $duration * 24.0 * 30.0;
	}

	return $duration;
}

/**
 * Supported pricing modes for Single Day extra services.
 *
 * @return array<string,string>
 */
function rbfw_sd_extra_service_price_types() {
	return array(
		'fixed'      => __( 'Fixed', 'booking-and-rental-manager-for-woocommerce' ),
		'per_hour'   => __( 'Per Hour', 'booking-and-rental-manager-for-woocommerce' ),
		'per_option' => __( 'Per Rental Option', 'booking-and-rental-manager-for-woocommerce' ),
	);
}

/**
 * Normalize a Single Day extra service pricing mode to an allowlisted key.
 *
 * @param mixed $type Raw pricing mode.
 * @return string 'fixed' | 'per_hour' | 'per_option'
 */
function rbfw_normalize_sd_extra_service_price_type( $type ) {
	$type = is_scalar( $type ) ? sanitize_key( (string) $type ) : 'fixed';
	$all  = rbfw_sd_extra_service_price_types();
	return isset( $all[ $type ] ) ? $type : 'fixed';
}

/**
 * Authoritative unit price for one Single Day extra service row against booked options.
 *
 * - 'fixed' (default): flat service_price per unit, unchanged legacy behaviour.
 * - 'per_hour': service_price multiplied by the chosen option's hours (falls back
 *   to service_price when no option is chosen or hours cannot be determined).
 * - 'per_option': option-specific rate from service_prices[rent_type] (falls back
 *   to service_price when no option is chosen or that option has no custom rate).
 *
 * @param int                     $post_id     rbfw_item id.
 * @param array                   $service_row Row from rbfw_extra_service_data.
 * @param array<string,int|float> $type_info   rent_type => qty chosen.
 * @return float Unit price (>= 0).
 */
function rbfw_calc_sd_extra_service_unit_price( $post_id, $service_row, $type_info = array() ) {
	if ( ! is_array( $service_row ) ) {
		return 0.0;
	}

	$base_price = ( isset( $service_row['service_price'] ) && '' !== $service_row['service_price'] && is_numeric( $service_row['service_price'] ) )
		? max( 0.0, (float) $service_row['service_price'] )
		: 0.0;

	$price_type = rbfw_normalize_sd_extra_service_price_type( $service_row['service_price_type'] ?? 'fixed' );
	if ( 'fixed' === $price_type || empty( $type_info ) || ! is_array( $type_info ) ) {
		return $base_price;
	}

	$sd_data = get_post_meta( $post_id, 'rbfw_bike_car_sd_data', true );
	if ( empty( $sd_data ) || ! is_array( $sd_data ) ) {
		return $base_price;
	}

	$sd_by_type = array();
	foreach ( $sd_data as $row ) {
		if ( is_array( $row ) && isset( $row['rent_type'] ) && '' !== trim( (string) $row['rent_type'] ) ) {
			$sd_by_type[ trim( (string) $row['rent_type'] ) ] = $row;
		}
	}

	$option_prices = ( isset( $service_row['service_prices'] ) && is_array( $service_row['service_prices'] ) )
		? $service_row['service_prices']
		: array();

	$weighted_sum = 0.0;
	$total_units  = 0.0;

	foreach ( $type_info as $rent_type => $qty ) {
		$rt = trim( (string) $rent_type );
		$q  = (float) $qty;
		if ( '' === $rt || $q <= 0 || ! isset( $sd_by_type[ $rt ] ) ) {
			continue;
		}

		if ( 'per_option' === $price_type ) {
			$rt_price = ( isset( $option_prices[ $rt ] ) && '' !== $option_prices[ $rt ] && is_numeric( $option_prices[ $rt ] ) )
				? max( 0.0, (float) $option_prices[ $rt ] )
				: $base_price;
		} else {
			$hours    = rbfw_sd_option_hours( $post_id, $sd_by_type[ $rt ] );
			$rt_price = ( $hours > 0 ) ? ( $base_price * $hours ) : $base_price;
		}

		$weighted_sum += $rt_price * $q;
		$total_units  += $q;
	}

	if ( $total_units <= 0 ) {
		return $base_price;
	}

	return max( 0.0, $weighted_sum / $total_units );
}

/**
 * Map of extra service_name => resolved unit price for a Single Day booking.
 *
 * @param int                     $post_id   rbfw_item id.
 * @param array<string,int|float> $type_info rent_type => qty chosen.
 * @return array<string,float>
 */
function rbfw_get_sd_extra_service_prices_map( $post_id, $type_info = array() ) {
	$rows = get_post_meta( $post_id, 'rbfw_extra_service_data', true );
	if ( empty( $rows ) || ! is_array( $rows ) ) {
		return array();
	}

	$map = array();
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) || empty( $row['service_name'] ) ) {
			continue;
		}
		$name         = (string) $row['service_name'];
		$map[ $name ] = rbfw_calc_sd_extra_service_unit_price( $post_id, $row, $type_info );
	}

	return $map;
}

/**
 * Surcharge for ONE unit of a variation value on a multi-day booking.
 *
 * Prices the variation THROUGH the item's own duration engine
 * (rbfw_md_duration_price_calculation()) with the value's rates swapped in, so
 * the extra follows exactly the same rules as the base price — month/week/day
 * split, hourly vs half-day part days, hourly/day thresholds, count-extra-day,
 * day-wise weekday rates. Mirroring that arithmetic by hand drifted (a same-day
 * 4-hour booking bills hourly, but a hand-rolled split also added a full day).
 *
 * Rate-modifier add-ons (seasonal, tiered, multi-day saver) are neutralised for
 * this pass: they discount the ITEM's own rate, and re-applying them to the
 * surcharge would silently re-price the extra too.
 *
 * Values with no per-duration price keep the legacy flat surcharge.
 *
 * @param int    $post_id           rbfw_item id.
 * @param string $value             Variation value name.
 * @param string $pickup_datetime   Y-m-d H:i.
 * @param string $dropoff_datetime  Y-m-d H:i.
 * @param string $enable_time_slot  'yes' when the item books by time slot.
 * @return float Surcharge for one unit ( >= 0 ).
 */
function rbfw_get_variation_md_surcharge( $post_id, $value, $pickup_datetime, $dropoff_datetime, $enable_time_slot = 'no' ) {
	$config = rbfw_get_variation_value_prices( $post_id, $value );

	if ( empty( $config['prices'] ) ) {
		return $config['flat'];
	}
	if ( empty( $pickup_datetime ) || empty( $dropoff_datetime ) || ! function_exists( 'rbfw_md_duration_price_calculation' ) ) {
		return 0.0;
	}

	$rates     = $config['prices'];
	$daily     = isset( $rates['daily'] ) ? (float) $rates['daily'] : 0;
	$hourly    = isset( $rates['hourly'] ) ? (float) $rates['hourly'] : 0;
	$half_day  = isset( $rates['half_day'] ) ? (float) $rates['half_day'] : 0;
	$overrides = array(
		'rbfw_daily_rate'    => $daily,
		'rbfw_hourly_rate'   => $hourly,
		'rbfw_half_day_rate' => $half_day,
		'rbfw_weekly_rate'   => isset( $rates['weekly'] ) ? (float) $rates['weekly'] : 0,
		'rbfw_monthly_rate'  => isset( $rates['monthly'] ) ? (float) $rates['monthly'] : 0,
		// Add-on rate modifiers price the item, not the extra.
		'rbfw_seasonal_prices' => '',
		'rbfw_tiered_pricing'  => '',
		'rbfw_md_data_mds'     => array(),
	);
	// Day-wise pricing reads a rate per weekday; the variation has one rate, so
	// every weekday gets it (and the enable flags stay the item's, keeping the
	// engine on the same branch).
	foreach ( array( 'sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri' ) as $day_slug ) {
		$overrides[ 'rbfw_' . $day_slug . '_daily_rate' ]    = $daily;
		$overrides[ 'rbfw_' . $day_slug . '_hourly_rate' ]   = $hourly;
		$overrides[ 'rbfw_' . $day_slug . '_half_day_rate' ] = $half_day;
	}

	$filter = static function ( $check, $object_id, $meta_key, $single ) use ( $post_id, $overrides ) {
		if ( (int) $object_id !== (int) $post_id || ! array_key_exists( $meta_key, $overrides ) ) {
			return $check;
		}
		$value = $overrides[ $meta_key ];

		return $single ? $value : array( $value );
	};

	// The engine records which add-on last priced an item; this pass must not
	// leave its own mark behind for the real price line to read.
	$pricing_applied = get_transient( 'pricing_applied' );

	add_filter( 'get_post_metadata', $filter, 10, 4 );
	$result = rbfw_md_duration_price_calculation(
		$post_id,
		$pickup_datetime,
		$dropoff_datetime,
		gmdate( 'Y-m-d', strtotime( $pickup_datetime ) ),
		gmdate( 'Y-m-d', strtotime( $dropoff_datetime ) ),
		gmdate( 'H:i', strtotime( $pickup_datetime ) ),
		gmdate( 'H:i', strtotime( $dropoff_datetime ) ),
		$enable_time_slot
	);
	remove_filter( 'get_post_metadata', $filter, 10 );

	if ( false === $pricing_applied ) {
		delete_transient( 'pricing_applied' );
	} else {
		set_transient( 'pricing_applied', $pricing_applied, 3600 );
	}

	return isset( $result['duration_price'] ) ? max( 0, (float) $result['duration_price'] ) : 0.0;
}

/**
 * Whether a multi-day item bills its base price once per booked variation unit.
 *
 * Off (the default, and what every existing item does): the base duration price
 * is charged once and each variation value is only a per-unit surcharge on top.
 * On: the variation steppers ARE the quantity selector (the form hides the
 * standalone Quantity row while they show), so the base price — and everything
 * that scales with the item quantity — is multiplied by the total number of
 * variation units chosen, the way the single-day form already bills them.
 *
 * @param int $post_id rbfw_item id.
 * @return bool
 */
function rbfw_variations_multiply_base( $post_id ) {
	return 'yes' === get_post_meta( $post_id, 'rbfw_enable_variations', true )
		&& 'yes' === get_post_meta( $post_id, 'rbfw_variation_multiply_base', true );
}

/**
 * How the booking form sets the quantity of an item with variations, when the
 * form also has a Quantity selector (the Single Day time-based form always has
 * one; Multiple Day has one when its Quantity dropdown is on).
 *
 * 'variations': the customer picks variation values and the quantity is their
 * total. The Quantity selector is hidden and follows the steppers. This is how
 * variations worked up to 2.8.0.
 * 'quantity': the customer chooses a Quantity first, then assigns every unit to
 * a variation value. The steppers stay locked until a quantity is chosen (2.8.1).
 *
 * Items saved before this setting existed keep a default that matches what they
 * were built for: Multiple Day items with the Quantity dropdown on stay
 * quantity-first, the case 2.8.1 was written for. Everything else, including the
 * Single Day form, whose always-present Quantity row 2.8.1 swept in by accident,
 * lets the variations set the quantity.
 *
 * @param int $post_id rbfw_item id.
 * @return string 'variations' or 'quantity'.
 */
function rbfw_variation_qty_mode( $post_id ) {
	$mode = get_post_meta( $post_id, 'rbfw_variation_qty_mode', true );
	if ( ! in_array( $mode, array( 'variations', 'quantity' ), true ) ) {
		$type = get_post_meta( $post_id, 'rbfw_item_type', true );
		$mode = ( in_array( $type, array( 'bike_car_md', 'dress', 'equipment', 'others' ), true )
			&& 'yes' === get_post_meta( $post_id, 'rbfw_enable_md_type_item_qty', true ) ) ? 'quantity' : 'variations';
	}

	/**
	 * Filters how an item's booking form sets its quantity when it has variations.
	 *
	 * @param string $mode    'variations' or 'quantity'.
	 * @param int    $post_id rbfw_item id.
	 */
	$mode = apply_filters( 'rbfw_variation_qty_mode', $mode, $post_id );

	return 'quantity' === $mode ? 'quantity' : 'variations';
}

/**
 * Units chosen in each of an item's variation groups.
 *
 * Every group (Size, Colour, ...) re-describes the SAME units, so the groups are
 * never added together: two dresses are "Red x2" for Colour AND "Small x2" for
 * Size. Only groups with at least one named value are returned, and only values
 * that exist in the item's own variation set are counted.
 *
 * @param int   $post_id rbfw_item id.
 * @param mixed $posted  Posted rbfw_variation_qty[ field_id ][ value_name ] => qty.
 * @return array<string,int> field_id => units chosen in that group.
 */
function rbfw_variation_group_totals( $post_id, $posted ) {
	$variation_data = get_post_meta( $post_id, 'rbfw_variations_data', true );
	if ( ! is_array( $variation_data ) ) {
		return array();
	}
	$posted = is_array( $posted ) ? $posted : array();

	$totals = array();
	foreach ( $variation_data as $field ) {
		if ( ! is_array( $field ) || empty( $field['field_id'] ) || empty( $field['value'] ) || ! is_array( $field['value'] ) ) {
			continue;
		}
		$qty_map = ( isset( $posted[ $field['field_id'] ] ) && is_array( $posted[ $field['field_id'] ] ) ) ? $posted[ $field['field_id'] ] : array();
		$named   = false;
		$units   = 0;
		foreach ( $field['value'] as $value ) {
			$name = ( is_array( $value ) && isset( $value['name'] ) ) ? (string) $value['name'] : '';
			if ( '' === $name ) {
				continue;
			}
			$named = true;
			if ( isset( $qty_map[ $name ] ) ) {
				$units += max( 0, (int) $qty_map[ $name ] );
			}
		}
		if ( $named ) {
			$totals[ (string) $field['field_id'] ] = $units;
		}
	}

	return $totals;
}

/**
 * Units chosen through an item's variation values.
 *
 * The first variation group's total, as the booking form counts it: groups are
 * not added together (see rbfw_variation_group_totals()). Only values that exist
 * in the item's own variation set are counted, so a posted key that is not
 * configured cannot inflate the unit count.
 *
 * @param int   $post_id rbfw_item id.
 * @param mixed $posted  Posted rbfw_variation_qty[ field_id ][ value_name ] => qty.
 * @return int
 */
function rbfw_variation_units( $post_id, $posted ) {
	if ( ! is_array( $posted ) ) {
		return 0;
	}
	$totals = rbfw_variation_group_totals( $post_id, $posted );

	return $totals ? (int) reset( $totals ) : 0;
}

/**
 * Whether a stored inventory entry booked a given variation value.
 *
 * @param array  $inventory Single rbfw_inventory entry.
 * @param string $value     Variation value name.
 * @return bool
 */
function rbfw_inventory_entry_matches_variation( $inventory, $value ) {
	$vinfo = isset( $inventory['rbfw_variation_info'] ) ? $inventory['rbfw_variation_info'] : array();
	if ( empty( $vinfo ) || ! is_array( $vinfo ) ) {
		return false;
	}
	foreach ( $vinfo as $r ) {
		if ( is_array( $r ) && isset( $r['field_value'] ) && (string) $r['field_value'] === (string) $value ) {
			return true;
		}
	}
	return false;
}

/**
 * Per-value booked quantity for a variation value within a stored inventory entry.
 *
 * With per-value quantity steppers a single line can book several sizes at once
 * (e.g. Small×2 + Medium×3). Each rbfw_variation_info row carries its own 'qty',
 * so a value's booked count is that row's qty — NOT the whole-line item quantity.
 * Legacy single-select entries carried no per-row 'qty'; for those we fall back
 * to the line's rbfw_item_quantity so historical bookings still count correctly.
 *
 * @param array  $inventory Stored inventory entry.
 * @param string $value     Variation field value to match.
 * @return int              Units of this value booked by the entry.
 */
function rbfw_inventory_entry_variation_qty( $inventory, $value ) {
	$vinfo = isset( $inventory['rbfw_variation_info'] ) && is_array( $inventory['rbfw_variation_info'] ) ? $inventory['rbfw_variation_info'] : array();
	$sum   = 0;
	$found = false;
	foreach ( $vinfo as $r ) {
		if ( ! is_array( $r ) || ! isset( $r['field_value'] ) || (string) $r['field_value'] !== (string) $value ) {
			continue;
		}
		$found = true;
		if ( isset( $r['qty'] ) && (int) $r['qty'] > 0 ) {
			$sum += (int) $r['qty'];
		}
	}
	if ( $found && $sum > 0 ) {
		return $sum;
	}
	// Matched but no per-row qty (legacy entry) -> the whole line was that value.
	return isset( $inventory['rbfw_item_quantity'] ) ? max( 0, (int) $inventory['rbfw_item_quantity'] ) : 0;
}

/**
 * Count units already booked (from existing orders) that overlap a datetime range.
 *
 * Mirrors the interval-overlap + buffer-time + return-date handling used by
 * rbfw_get_multiple_date_available_qty(), but counts across the blocking status
 * set and can be filtered to a single variation value or a rbfw_type_info key
 * (room type / single-day type).
 *
 * @param int    $post_id            rbfw_item id.
 * @param string $req_start_datetime Requested pickup (strtotime-parsable).
 * @param string $req_end_datetime   Requested dropoff.
 * @param array  $args {
 *     @type string $variation_value  Only count bookings of this variation value.
 *     @type string $type_key         Only count bookings of this rbfw_type_info key.
 *     @type int    $exclude_order_id Skip this WC order id.
 * }
 * @return int Booked quantity overlapping the requested range.
 */
function rbfw_count_overlapping_booked_qty( $post_id, $req_start_datetime, $req_end_datetime, $args = array() ) {
	$inventory = get_post_meta( $post_id, 'rbfw_inventory', true );
	$inventory = is_array( $inventory ) ? $inventory : array();

	$variation_value  = isset( $args['variation_value'] ) ? (string) $args['variation_value'] : '';
	$type_key         = isset( $args['type_key'] ) ? (string) $args['type_key'] : '';
	$exclude_order_id = isset( $args['exclude_order_id'] ) ? (int) $args['exclude_order_id'] : 0;
	/* Units this item has committed through Multiple Items packages that share its
	   stock. Skipped when the caller already counts them separately (the shared
	   engine itself), and when a per-room / per-size filter is in play — a package
	   books whole units and cannot target a room type or a size. */
	$shared_booked = 0;
	if ( empty( $args['skip_shared'] ) && '' === $variation_value && '' === $type_key
		&& function_exists( 'rbfw_mi_bundle_booked_units' ) ) {
		$shared_booked = rbfw_mi_bundle_booked_units(
			$post_id,
			$req_start_datetime,
			$req_end_datetime,
			array( 'exclude_order_id' => $exclude_order_id )
		);
	}

	$blocking          = rbfw_get_blocking_order_statuses();
	$mepp_reduce_stock = get_option( 'mepp_reduce_stock', 'full' );

	$stock_manage_on_return_date = get_post_meta( $post_id, 'stock_manage_on_return_date', true );
	$stock_manage_on_return_date = $stock_manage_on_return_date ? $stock_manage_on_return_date : 'no';
	$buffer_after                = (int) get_post_meta( $post_id, 'rbfw_buffer_time_after', true );

	try {
		$req_start = new DateTime( $req_start_datetime );
		$req_end   = new DateTime( $req_end_datetime );
	} catch ( Exception $e ) {
		return 0;
	}

	if ( $req_start > $req_end ) {
		$tmp       = $req_start;
		$req_start = $req_end;
		$req_end   = $tmp;
	}

	$total_booked = 0;
	$hits         = array();

	foreach ( $inventory as $order_id => $entry ) {
		if ( ! is_array( $entry ) ) {
			continue;
		}
		if ( $exclude_order_id && (int) $order_id === $exclude_order_id ) {
			continue;
		}

		$status = isset( $entry['rbfw_order_status'] ) ? $entry['rbfw_order_status'] : '';
		if ( ! in_array( $status, $blocking, true ) ) {
			continue;
		}
		if ( 'partially-paid' === $status && 'deposit' === $mepp_reduce_stock ) {
			continue;
		}

		if ( '' !== $variation_value && ! rbfw_inventory_entry_matches_variation( $entry, $variation_value ) ) {
			continue;
		}

		$inv_start_date = isset( $entry['rbfw_start_date_ymd'] ) ? $entry['rbfw_start_date_ymd'] : '';
		$inv_end_date   = isset( $entry['rbfw_end_date_ymd'] ) ? $entry['rbfw_end_date_ymd'] : '';
		$inv_start_time = isset( $entry['rbfw_start_time_24'] ) ? $entry['rbfw_start_time_24'] : '';
		$inv_end_time   = isset( $entry['rbfw_end_time_24'] ) ? $entry['rbfw_end_time_24'] : '';

		if ( empty( $inv_start_date ) || empty( $inv_end_date ) ) {
			continue;
		}
		if ( false !== strpos( $inv_start_date . $inv_end_date . $inv_start_time . $inv_end_time, 'NaN' ) ) {
			continue;
		}

		// Buffer / return-date end adjustment — identical to the display engine.
		if ( $buffer_after ) {
			try {
				$dt = new DateTime( $inv_end_date . ' ' . $inv_end_time );
				$dt->modify( '+' . $buffer_after . ' hours' );
				$inv_end_date = $dt->format( 'Y-m-d' );
				$inv_end_time = $dt->format( 'H:i' );
			} catch ( Exception $e ) {
				continue;
			}
		} elseif ( 'no' === $stock_manage_on_return_date ) {
			try {
				$dt = new DateTime( $inv_end_date );
				$dt->modify( '-1 day' );
				$adjusted_end = $dt->format( 'Y-m-d' );
				/* Never let the freed return date move the end before the start.
				   A same-day booking (start === end) would otherwise become an
				   inverted range that overlaps nothing, so the already-booked unit
				   passes this gate and gets double-booked. */
				$inv_end_date = ( $adjusted_end < $inv_start_date ) ? $inv_start_date : $adjusted_end;
			} catch ( Exception $e ) {
				continue;
			}
		}

		try {
			$inv_start = new DateTime( $inv_start_date . ' ' . $inv_start_time );
			$inv_end   = new DateTime( $inv_end_date . ' ' . $inv_end_time );
		} catch ( Exception $e ) {
			continue;
		}

		if ( $inv_start <= $req_end && $req_start <= $inv_end ) {
			if ( '' !== $type_key ) {
				$type_info = isset( $entry['rbfw_type_info'] ) && is_array( $entry['rbfw_type_info'] ) ? $entry['rbfw_type_info'] : array();
				$qty       = isset( $type_info[ $type_key ] ) ? (int) $type_info[ $type_key ] : 0;
			} elseif ( '' !== $variation_value ) {
				// Per-value qty steppers: count only this size's units, not the whole line.
				$qty = (int) rbfw_inventory_entry_variation_qty( $entry, $variation_value );
			} else {
				$qty = isset( $entry['rbfw_item_quantity'] ) ? (int) $entry['rbfw_item_quantity'] : 0;
			}
			if ( $qty > 0 ) {
				$hits[] = array( 'start' => $inv_start->getTimestamp(), 'end' => $inv_end->getTimestamp(), 'qty' => $qty );
			}
		}
	}

	// Units out at the busiest moment of the request, not every booking touching it
	// added up: three one-unit bookings on different days leave a 3-unit item with a
	// unit free for the whole week.
	$total_booked = rbfw_overlap_peak_qty( $hits, $req_start->getTimestamp(), $req_end->getTimestamp() );

	return $total_booked + $shared_booked;
}

/**
 * Most units booked at any one moment of [from, to] (Unix seconds).
 *
 * A stretch is bookable when its busiest moment leaves enough units: units are
 * interchangeable, so bookings that never overlap each other can share one unit.
 *
 * @param array[] $hits { start:int, end:int, qty:int } Inclusive windows.
 * @return int
 */
function rbfw_overlap_peak_qty( $hits, $from, $to ) {
    if ( empty( $hits ) ) {
        return 0;
    }
    list( , $peak ) = rbfw_calendar_booked_extremes( $hits, $from, $to );
    return (int) $peak;
}

/**
 * Count units booked by OTHER cart lines of the same item that overlap a range.
 *
 * Lets checkout validation account for several cart lines competing for the
 * same finite stock, in a date-aware way (non-overlapping lines don't compete).
 *
 * @param array  $sibling_lines     List of cart-item value arrays (excluding the current line).
 * @param string $req_start_datetime Requested pickup.
 * @param string $req_end_datetime   Requested dropoff.
 * @param array  $args               'variation_value' / 'type_key' filters (see counter above).
 * @return int
 */
function rbfw_count_overlapping_cart_qty( $sibling_lines, $req_start_datetime, $req_end_datetime, $args = array() ) {
	if ( empty( $sibling_lines ) || ! is_array( $sibling_lines ) ) {
		return 0;
	}
	$variation_value = isset( $args['variation_value'] ) ? (string) $args['variation_value'] : '';
	$type_key        = isset( $args['type_key'] ) ? (string) $args['type_key'] : '';

	try {
		$req_start = new DateTime( $req_start_datetime );
		$req_end   = new DateTime( $req_end_datetime );
	} catch ( Exception $e ) {
		return 0;
	}

	if ( $req_start > $req_end ) {
		$tmp       = $req_start;
		$req_start = $req_end;
		$req_end   = $tmp;
	}

	$used = 0;
	foreach ( $sibling_lines as $line ) {
		if ( ! is_array( $line ) ) {
			continue;
		}
		$ls = ! empty( $line['rbfw_start_datetime'] ) ? $line['rbfw_start_datetime'] : '';
		$le = ! empty( $line['rbfw_end_datetime'] ) ? $line['rbfw_end_datetime'] : '';
		if ( empty( $ls ) || empty( $le ) ) {
			continue;
		}
		try {
			$lstart = new DateTime( $ls );
			$lend   = new DateTime( $le );
		} catch ( Exception $e ) {
			continue;
		}
		if ( ! ( $lstart <= $req_end && $req_start <= $lend ) ) {
			continue; // sibling does not overlap this request
		}

		if ( '' !== $variation_value ) {
			if ( ! rbfw_inventory_entry_matches_variation( $line, $variation_value ) ) {
				continue;
			}
			// Per-value qty steppers: count only this size's units, not the whole line.
			$used += rbfw_inventory_entry_variation_qty( $line, $variation_value );
		} elseif ( '' !== $type_key ) {
			$ti = isset( $line['rbfw_type_info'] ) && is_array( $line['rbfw_type_info'] ) ? $line['rbfw_type_info'] : array();
			if ( isset( $ti[ $type_key ] ) ) {
				$used += max( 0, (int) $ti[ $type_key ] );
			}
		} else {
			$used += max( 1, isset( $line['rbfw_item_quantity'] ) ? (int) $line['rbfw_item_quantity'] : 1 );
		}
	}
	return $used;
}

/**
 * Remaining stock for a single-day item's variation value across a set of dates.
 *
 * Single-day availability is date-membership based (mirrors
 * rbfw_get_bike_car_sd_available_qty() / total_variant_quantity()), NOT the datetime
 * interval-overlap model used by rbfw_count_overlapping_booked_qty() — the latter
 * applies a return-date "-1 day" adjustment that would mis-handle same-day bookings.
 * Units are counted by summing rbfw_type_info (single-day's real unit count, since
 * rbfw_item_quantity is not a reliable count for single-day), and both committed
 * orders and competing cart lines are included.
 *
 * @param int      $post_id         rbfw_item id.
 * @param string[] $date_range_dmy  Requested booking dates in 'd-m-Y'.
 * @param string   $variation_value Variation value name (e.g. "M").
 * @param array[]  $sibling_lines   Other cart lines for the same item.
 * @return int|null Minimum remaining across the dates, or null if size stock unknown.
 */
function rbfw_sd_variation_remaining_stock( $post_id, $date_range_dmy, $variation_value, $sibling_lines = array() ) {
	$stock = rbfw_get_variation_stock_for_value( $post_id, $variation_value );
	if ( null === $stock ) {
		return null;
	}
	if ( empty( $date_range_dmy ) || ! is_array( $date_range_dmy ) ) {
		return $stock;
	}
	$inventory         = get_post_meta( $post_id, 'rbfw_inventory', true );
	$inventory         = is_array( $inventory ) ? $inventory : array();
	$blocking          = rbfw_get_blocking_order_statuses();
	$mepp_reduce_stock = get_option( 'mepp_reduce_stock', 'full' );

	// Pre-compute each competing cart line's per-date size units once.
	$sibling_dates = array();
	if ( ! empty( $sibling_lines ) && is_array( $sibling_lines ) ) {
		foreach ( $sibling_lines as $line ) {
			if ( ! is_array( $line ) || ! rbfw_inventory_entry_matches_variation( $line, $variation_value ) ) {
				continue;
			}
			$s = ! empty( $line['rbfw_start_date'] ) ? $line['rbfw_start_date'] : '';
			$e = ! empty( $line['rbfw_end_date'] ) ? $line['rbfw_end_date'] : $s;
			if ( '' === $s ) {
				continue;
			}
			// Per-value qty steppers: count only this size's units on this line.
			$units  = rbfw_inventory_entry_variation_qty( $line, $variation_value );
			$ts_end = strtotime( $e );
			for ( $ts = strtotime( $s ); $ts && $ts_end && $ts <= $ts_end; $ts += DAY_IN_SECONDS ) {
				$d                   = gmdate( 'd-m-Y', $ts );
				$sibling_dates[ $d ] = ( isset( $sibling_dates[ $d ] ) ? $sibling_dates[ $d ] : 0 ) + $units;
			}
		}
	}

	$min_remaining = $stock;
	foreach ( $date_range_dmy as $date ) {
		$booked = 0;
		foreach ( $inventory as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$status = isset( $entry['rbfw_order_status'] ) ? $entry['rbfw_order_status'] : '';
			if ( ! in_array( $status, $blocking, true ) ) {
				continue;
			}
			if ( 'partially-paid' === $status && 'deposit' === $mepp_reduce_stock ) {
				continue;
			}
			$bdates = isset( $entry['booked_dates'] ) && is_array( $entry['booked_dates'] ) ? $entry['booked_dates'] : array();
			if ( ! in_array( $date, $bdates, true ) ) {
				continue;
			}
			if ( ! rbfw_inventory_entry_matches_variation( $entry, $variation_value ) ) {
				continue;
			}
			// Per-value qty steppers: count only this size's units on this entry.
			$booked += rbfw_inventory_entry_variation_qty( $entry, $variation_value );
		}
		if ( isset( $sibling_dates[ $date ] ) ) {
			$booked += $sibling_dates[ $date ];
		}
		$remaining = $stock - $booked;
		if ( $remaining < $min_remaining ) {
			$min_remaining = $remaining;
		}
	}
	return $min_remaining;
}

/**
 * Render the single-day item-variation selector(s) as server-side markup, with the
 * per-variation remaining stock ("N left" / "Sold out") for a given date.
 *
 * Single source of truth for the variation <select> used by both the booking form
 * (templates/forms/single-day-registration.php) and the date-change AJAX refresh
 * (RBFW_BikeCarSd_Function::rbfw_service_type_timely_stock()). The count is computed
 * on the server via rbfw_sd_variation_remaining_stock() — never in the browser.
 *
 * @param int    $post_id           Rental item ID.
 * @param array  $variations_data   The 'rbfw_variations_data' meta array.
 * @param string $selected_date_dmy Selected date in d-m-Y. Empty = base configured stock.
 * @param array  $selected_values   Map of field_id => currently selected value (preserves UI state on refresh).
 * @return string HTML for the .rbfw-variations-content-wrapper element (empty string when no variations).
 */
function rbfw_render_sd_variation_field( $post_id, $variations_data, $selected_date_dmy = '', $selected_values = array() ) {
	if ( empty( $variations_data ) || ! is_array( $variations_data ) ) {
		return '';
	}
	$date_range      = ( '' !== $selected_date_dmy ) ? array( $selected_date_dmy ) : array();
	$selected_values = is_array( $selected_values ) ? $selected_values : array();

	/* data-qty-mode tells rbfw_script.js whether the steppers set the quantity
	   ('variations') or distribute a Quantity chosen first ('quantity'). */
	$qty_mode    = function_exists( 'rbfw_variation_qty_mode' ) ? rbfw_variation_qty_mode( $post_id ) : 'variations';
	$locked_hint = __( 'Choose a quantity first', 'booking-and-rental-manager-for-woocommerce' );

	ob_start();
	?>
	<div class="rbfw-variations-content-wrapper rbfw-bikecarsd-variations" data-qty-mode="<?php echo esc_attr( $qty_mode ); ?>">
		<?php foreach ( $variations_data as $data_arr_one ) {
			$field_label  = isset( $data_arr_one['field_label'] ) ? $data_arr_one['field_label'] : '';
			$field_id     = isset( $data_arr_one['field_id'] ) ? $data_arr_one['field_id'] : '';
			$field_values = ( ! empty( $data_arr_one['value'] ) && is_array( $data_arr_one['value'] ) ) ? $data_arr_one['value'] : array();

			// Preserve entered per-value quantities across an AJAX (date-change) refresh.
			// $selected_values[$field_id] may be a value=>qty map (new stepper form) or a
			// legacy scalar select value (treated as qty 1 for backward compatibility).
			$qty_map = array();
			if ( isset( $selected_values[ $field_id ] ) ) {
				if ( is_array( $selected_values[ $field_id ] ) ) {
					$qty_map = $selected_values[ $field_id ];
				} elseif ( '' !== $selected_values[ $field_id ] ) {
					$qty_map = array( (string) $selected_values[ $field_id ] => 1 );
				}
			}
			if ( empty( $qty_map ) && ! empty( $data_arr_one['selected_value'] ) ) {
				$qty_map = array( (string) $data_arr_one['selected_value'] => 1 );
			}
			?>
			<div class="item rbfw-variation-group" data-field-id="<?php echo esc_attr( $field_id ); ?>" data-field-label="<?php echo esc_attr( $field_label ); ?>">
				<div class="rbfw-single-right-heading"><?php esc_html_e( 'Item Variation', 'booking-and-rental-manager-for-woocommerce' ); ?></div>
				<div class="item-content rbfw-p-relative rbfw-variation-steppers" data-locked-hint="<?php echo esc_attr( $locked_hint ); ?>">
					<?php if ( ! empty( $field_values ) ) {
						foreach ( $field_values as $data_arr_two ) {
							$variant_name = isset( $data_arr_two['name'] ) ? $data_arr_two['name'] : '';
							if ( '' === $variant_name ) {
								continue;
							}
							// Date-aware remaining count (base configured stock when no date yet). null = unlimited/unconfigured.
							$remaining = function_exists( 'rbfw_sd_variation_remaining_stock' )
								? rbfw_sd_variation_remaining_stock( $post_id, $date_range, $variant_name )
								: null;
							$is_unlimited = ( null === $remaining );
							$is_sold_out  = ( ! $is_unlimited && (int) $remaining <= 0 );
							/* Flat surcharge plus any per-duration surcharges, so the
							   stepper can price itself live against the rent types the
							   customer picks (sd_script.js). */
							$price_config     = function_exists( 'rbfw_get_variation_value_prices' )
								? rbfw_get_variation_value_prices( $post_id, $variant_name )
								: array( 'flat' => 0.0, 'prices' => array() );
							$price            = (float) $price_config['flat'];
							$duration_prices  = is_array( $price_config['prices'] ) ? $price_config['prices'] : array();
							$duration_labels  = function_exists( 'rbfw_get_variation_price_options' ) ? rbfw_get_variation_price_options( $post_id ) : array();
							$duration_json    = wp_json_encode( (object) $duration_prices );

							// Clamp any preserved quantity to what is actually still available.
							$cur_qty = isset( $qty_map[ $variant_name ] ) ? (int) $qty_map[ $variant_name ] : 0;
							if ( $cur_qty < 0 ) {
								$cur_qty = 0;
							}
							if ( $is_sold_out ) {
								$cur_qty = 0;
							} elseif ( ! $is_unlimited && $cur_qty > (int) $remaining ) {
								$cur_qty = (int) $remaining;
							}
							?>
							<div class="rbfw-variation-row<?php echo $is_sold_out ? ' rbfw-variation-soldout' : ''; ?>" data-value="<?php echo esc_attr( $variant_name ); ?>" data-price="<?php echo esc_attr( $price ); ?>" data-prices="<?php echo esc_attr( $duration_json ); ?>" data-remaining="<?php echo esc_attr( $is_unlimited ? '' : (int) $remaining ); ?>">
								<span class="rbfw-variation-label"><?php echo esc_html( $variant_name ); ?></span>
								<span class="rbfw-variation-meta">
									<?php if ( ! empty( $duration_prices ) ) { ?>
										<?php foreach ( $duration_prices as $duration_key => $duration_price ) {
											if ( $duration_price <= 0 ) {
												continue;
											}
											$duration_label = isset( $duration_labels[ $duration_key ] ) ? $duration_labels[ $duration_key ] : $duration_key;
											?>
											<span class="rbfw-variation-price">+<?php echo wp_kses_post( wc_price( $duration_price ) ); ?> / <?php echo esc_html( $duration_label ); ?></span>
										<?php } ?>
									<?php } elseif ( $price > 0 ) { ?>
										<span class="rbfw-variation-price">+<?php echo wp_kses_post( wc_price( $price ) ); ?></span>
									<?php } ?>
									<?php if ( $is_sold_out ) { ?>
										<span class="rbfw-variation-stock rbfw-variation-stock-out"><?php esc_html_e( 'Sold out', 'booking-and-rental-manager-for-woocommerce' ); ?></span>
									<?php } elseif ( ! $is_unlimited ) { ?>
										<?php /* translators: %d: number of units left in stock for this variation on the selected date. */ ?>
										<span class="rbfw-variation-stock"><?php printf( esc_html( _n( '%d left', '%d left', (int) $remaining, 'booking-and-rental-manager-for-woocommerce' ) ), (int) $remaining ); ?></span>
									<?php } ?>
								</span>
								<span class="rbfw-variation-stepper">
									<button type="button" class="rbfw-qty-minus" tabindex="-1" aria-label="<?php esc_attr_e( 'Decrease', 'booking-and-rental-manager-for-woocommerce' ); ?>" <?php disabled( $is_sold_out ); ?>>&minus;</button>
									<input type="number" class="rbfw-variation-qty-input" name="rbfw_variation_qty[<?php echo esc_attr( $field_id ); ?>][<?php echo esc_attr( $variant_name ); ?>]" value="<?php echo esc_attr( $cur_qty ); ?>" min="0"<?php echo $is_unlimited ? '' : ' max="' . esc_attr( (int) $remaining ) . '"'; ?> data-price="<?php echo esc_attr( $price ); ?>" data-prices="<?php echo esc_attr( $duration_json ); ?>" data-field-id="<?php echo esc_attr( $field_id ); ?>" data-value="<?php echo esc_attr( $variant_name ); ?>" <?php disabled( $is_sold_out ); ?> readonly>
									<button type="button" class="rbfw-qty-plus" tabindex="-1" aria-label="<?php esc_attr_e( 'Increase', 'booking-and-rental-manager-for-woocommerce' ); ?>" <?php disabled( $is_sold_out ); ?>>+</button>
								</span>
							</div>
							<?php
						}
					} ?>
				</div>
			</div>
		<?php } ?>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Per-option stock checks for a single-day or appointment booking line.
 *
 * Each requested rental option is measured against its remaining stock on the booking
 * date (for an appointment: in the booked session) minus the same option in other cart
 * lines for that date (and session).
 *
 * @param int    $rbfw_id       Rental item id.
 * @param array  $values        Booking line (rbfw_type_info, rbfw_start_date, rbfw_start_time).
 * @param array  $sibling_lines Other cart lines for the same item.
 * @param string $start_dt      Booking start, used when rbfw_start_date is missing.
 * @return array|null Checks in the rbfw_check_rental_availability() shape, or null when the
 *                    line requests no option.
 */
function rbfw_sd_rate_option_checks( $rbfw_id, $values, $sibling_lines, $start_dt ) {
	$sd_opt_req = isset( $values['rbfw_type_info'] ) && is_array( $values['rbfw_type_info'] ) ? $values['rbfw_type_info'] : array();
	$sd_opt_req = array_filter( array_map( 'intval', $sd_opt_req ) );
	if ( empty( $sd_opt_req ) ) {
		return null;
	}

	$checks         = array();
	$item_name      = get_the_title( $rbfw_id );
	$is_appointment = 'appointment' === get_post_meta( $rbfw_id, 'rbfw_item_type', true );
	$sd_start_date  = ! empty( $values['rbfw_start_date'] ) ? $values['rbfw_start_date'] : gmdate( 'Y-m-d', strtotime( $start_dt ) );
	$sd_start_time  = isset( $values['rbfw_start_time'] ) ? $values['rbfw_start_time'] : '';
	$sd_date_dmy    = gmdate( 'd-m-Y', strtotime( $sd_start_date ) );
	$show_opt_label = count( $sd_opt_req ) > 1;

	foreach ( $sd_opt_req as $opt_type => $req_qty ) {
		if ( $req_qty < 1 ) {
			continue;
		}
		$remaining = rbfw_get_bike_car_sd_available_qty( $rbfw_id, $sd_start_date, $opt_type, $sd_start_time );
		if ( null === $remaining ) {
			continue; // unknown option -> fail open
		}

		// Other cart lines requesting the same option on the same date (appointment: same session).
		$cart_used = 0;
		foreach ( $sibling_lines as $line ) {
			if ( ! is_array( $line ) || empty( $line['rbfw_type_info'] ) || ! is_array( $line['rbfw_type_info'] ) ) {
				continue;
			}
			if ( ! isset( $line['rbfw_type_info'][ $opt_type ] ) ) {
				continue;
			}
			$line_date = ! empty( $line['rbfw_start_date'] ) ? $line['rbfw_start_date'] : '';
			if ( '' === $line_date || gmdate( 'd-m-Y', strtotime( $line_date ) ) !== $sd_date_dmy ) {
				continue;
			}
			if ( $is_appointment && ( isset( $line['rbfw_start_time'] ) ? $line['rbfw_start_time'] : '' ) !== $sd_start_time ) {
				continue;
			}
			$cart_used += max( 0, (int) $line['rbfw_type_info'][ $opt_type ] );
		}

		$available = max( 0, (int) $remaining - $cart_used );
		$checks[]  = array(
			'ok'        => ( $req_qty <= $available ),
			'requested' => $req_qty,
			'available' => $available,
			'label'     => $show_opt_label ? $item_name . ' (' . $opt_type . ')' : $item_name,
		);
	}

	return $checks;
}

/**
 * Evaluate availability for one rental request (cart line or add-to-cart POST).
 *
 * Returns a list of per-resource checks. Each check is:
 *   array( 'ok' => bool, 'requested' => int, 'available' => int, 'label' => string )
 * An empty list means "nothing to enforce" (fail-open) — e.g. dates missing or
 * an unsupported configuration, so a valid booking is never wrongly blocked.
 *
 * @param int   $rbfw_id       rbfw_item id.
 * @param array $values        Cart-item value array (rbfw_start_datetime, rbfw_item_quantity, …).
 * @param array $sibling_lines Other cart lines competing for the same stock.
 * @return array[]
 */
function rbfw_check_rental_availability( $rbfw_id, $values, $sibling_lines = array(), $cart_lines = null ) {
	$checks    = array();
	$rent_type = get_post_meta( $rbfw_id, 'rbfw_item_type', true );

	/* Cart lines competing for a SHARED pool can belong to a different item than
	   $rbfw_id (an individual rental vs a package that includes it), so they are
	   passed separately from $sibling_lines, which is same-item only. Null means
	   the caller has no cart context — nothing extra is counted. */
	$shared_args = is_array( $cart_lines ) ? array( 'cart_lines' => $cart_lines ) : array();

	$start_dt = ! empty( $values['rbfw_start_datetime'] ) ? $values['rbfw_start_datetime'] : '';
	$end_dt   = ! empty( $values['rbfw_end_datetime'] ) ? $values['rbfw_end_datetime'] : '';
	if ( empty( $start_dt ) || empty( $end_dt ) ) {
		return $checks; // can't evaluate -> fail open
	}

	$ts_start = strtotime( $start_dt );
	$ts_end   = strtotime( $end_dt );
	if ( false === $ts_start || false === $ts_end || $ts_start > $ts_end ) {
		$checks[] = array(
			'ok'        => false,
			'requested' => 1,
			'available' => 0,
			'label'     => get_the_title( $rbfw_id ),
			'message'   => __( 'Return date/time cannot be earlier than pickup date/time.', 'booking-and-rental-manager-for-woocommerce' ),
		);
		return $checks;
	}
	$s_date = ! empty( $values['rbfw_start_date'] ) ? $values['rbfw_start_date'] : '';
	$e_date = ! empty( $values['rbfw_end_date'] ) ? $values['rbfw_end_date'] : '';
	if ( ! empty( $s_date ) && ! empty( $e_date ) ) {
		$ts_sdate = strtotime( $s_date );
		$ts_edate = strtotime( $e_date );
		if ( false === $ts_sdate || false === $ts_edate || $ts_sdate > $ts_edate ) {
			$checks[] = array(
				'ok'        => false,
				'requested' => 1,
				'available' => 0,
				'label'     => get_the_title( $rbfw_id ),
				'message'   => __( 'Return date/time cannot be earlier than pickup date/time.', 'booking-and-rental-manager-for-woocommerce' ),
			);
			return $checks;
		}
	}

	$exclude_order_id = ! empty( $values['exclude_order_id'] ) ? (int) $values['exclude_order_id'] : ( ! empty( $values['rbfw_order_id'] ) ? (int) $values['rbfw_order_id'] : 0 );
	if ( $exclude_order_id ) {
		$shared_args['exclude_order_id'] = $exclude_order_id;
	}

	$item_name = get_the_title( $rbfw_id );
	if ( function_exists( 'rbfw_global_off_dates_overlap' ) && rbfw_global_off_dates_overlap( $start_dt, $end_dt ) ) {
		$checks[] = array(
			'ok'        => false,
			'requested' => 1,
			'available' => 0,
			'label'     => $item_name,
			'message'   => __( 'The selected dates include a global off date. Please choose different dates.', 'booking-and-rental-manager-for-woocommerce' ),
		);

		return $checks;
	}

	// The item's own Off Days (and Appointment days): enforced here, not only in the calendar.
	$off_day_error = function_exists( 'rbfw_booking_off_day_error' ) ? rbfw_booking_off_day_error( $rbfw_id, $values ) : '';
	if ( '' !== $off_day_error ) {
		$checks[] = array(
			'ok'        => false,
			'requested' => 1,
			'available' => 0,
			'label'     => $item_name,
			'message'   => $off_day_error,
		);

		return $checks;
	}

	/* ---- Single-day timely inventory: validate the exact requested window. ---- */
	if ( 'bike_car_sd' === $rent_type && 'on' === get_post_meta( $rbfw_id, 'manage_inventory_as_timely', true ) ) {
		$start_date = isset( $values['rbfw_start_date'] ) ? $values['rbfw_start_date'] : '';
		$start_time = isset( $values['rbfw_start_time'] ) ? $values['rbfw_start_time'] : '';
		$end_date   = isset( $values['rbfw_end_date'] ) ? $values['rbfw_end_date'] : '';
		$end_time   = isset( $values['rbfw_end_time'] ) ? $values['rbfw_end_time'] : '';
		$requested  = isset( $values['rbfw_item_quantity'] ) ? max( 1, (int) $values['rbfw_item_quantity'] ) : 1;

		if ( '' !== $start_date && '' !== $end_date && '' !== $end_time ) {
			$remaining = (int) rbfw_timely_available_quantity_updated( $rbfw_id, $start_date, $start_time, $end_date, $end_time, $exclude_order_id );
			try {
				$req_start = new DateTime( $start_date . ' ' . $start_time );
				$req_end   = new DateTime( $end_date . ' ' . $end_time );
			} catch ( Exception $e ) {
				return $checks;
			}
			$cart_used = 0;

			/* Same Buffer Time After rule as the committed-order count above: a line
			   blocks the unit until its end + buffer, in either direction. */
			$buffer_after = (int) get_post_meta( $rbfw_id, 'rbfw_buffer_time_after', true );
			$req_end_buffered = clone $req_end;
			if ( $buffer_after > 0 ) {
				$req_end_buffered->modify( '+' . $buffer_after . ' hours' );
			}

			foreach ( $sibling_lines as $line ) {
				if ( ! is_array( $line ) ) {
					continue;
				}
				$line_start_date = isset( $line['rbfw_start_date'] ) ? $line['rbfw_start_date'] : '';
				$line_start_time = isset( $line['rbfw_start_time'] ) ? $line['rbfw_start_time'] : '';
				$line_end_date   = isset( $line['rbfw_end_date'] ) ? $line['rbfw_end_date'] : '';
				$line_end_time   = isset( $line['rbfw_end_time'] ) ? $line['rbfw_end_time'] : '';
				if ( '' === $line_start_date || '' === $line_end_date || '' === $line_end_time ) {
					continue;
				}
				try {
					$line_start = new DateTime( $line_start_date . ' ' . $line_start_time );
					$line_end   = new DateTime( $line_end_date . ' ' . $line_end_time );
				} catch ( Exception $e ) {
					continue;
				}
				if ( $buffer_after > 0 ) {
					$line_end->modify( '+' . $buffer_after . ' hours' );
				}
				if ( $line_start < $req_end_buffered && $req_start < $line_end ) {
					$cart_used += isset( $line['rbfw_item_quantity'] ) ? max( 1, (int) $line['rbfw_item_quantity'] ) : 1;
				}
			}

			/* Packages sharing this item's stock: their committed orders are already
			   folded into $remaining, so only their pending cart lines are added here. */
			if ( is_array( $cart_lines ) && function_exists( 'rbfw_mi_cart_bundle_units' ) ) {
				$cart_used += rbfw_mi_cart_bundle_units( $rbfw_id, $cart_lines, $start_dt, $end_dt );
			}

			$available = max( 0, $remaining - $cart_used );
			$checks[]  = array(
				'ok'        => ( $requested <= $available ),
				'requested' => $requested,
				'available' => $available,
				'label'     => $item_name,
			);
		}
	}

	/* ---- Resort: one check per booked room type ---- */
	if ( 'resort' === $rent_type ) {
		$room_info = isset( $values['rbfw_room_info'] ) && is_array( $values['rbfw_room_info'] ) ? $values['rbfw_room_info'] : array();
		if ( empty( $room_info ) && isset( $values['rbfw_type_info'] ) && is_array( $values['rbfw_type_info'] ) ) {
			$room_info = $values['rbfw_type_info'];
		}
		$room_data = get_post_meta( $rbfw_id, 'rbfw_resort_room_data', true );
		$room_data = is_array( $room_data ) ? $room_data : array();
		$stock_map = array();
		foreach ( $room_data as $rd ) {
			if ( isset( $rd['room_type'] ) ) {
				$stock_map[ $rd['room_type'] ] = isset( $rd['rbfw_room_available_qty'] ) ? (int) $rd['rbfw_room_available_qty'] : 0;
			}
		}
		foreach ( $room_info as $room_type => $req_qty ) {
			$req_qty = (int) $req_qty;
			if ( $req_qty < 1 || ! isset( $stock_map[ $room_type ] ) ) {
				continue;
			}
			$booked    = rbfw_count_overlapping_booked_qty( $rbfw_id, $start_dt, $end_dt, array( 'type_key' => $room_type, 'exclude_order_id' => $exclude_order_id ) );
			$used      = rbfw_count_overlapping_cart_qty( $sibling_lines, $start_dt, $end_dt, array( 'type_key' => $room_type ) );
			$available = $stock_map[ $room_type ] - $booked - $used;
			$checks[]  = array(
				'ok'        => ( $req_qty <= $available ),
				'requested' => $req_qty,
				'available' => max( 0, $available ),
				'label'     => $item_name . ' (' . $room_type . ')',
			);
		}
		return $checks;
	}

	/* ---- Multiple items: one check per chosen item ---- */
	if ( 'multiple_items' === $rent_type ) {
		$lines = isset( $values['multiple_items_info'] ) && is_array( $values['multiple_items_info'] ) ? $values['multiple_items_info'] : array();
		/* Units this same booking has already claimed from each shared pool. Two rows
		   of one package may point at the same rental item, and each must be measured
		   against what the earlier rows left rather than the full pool. */
		$shared_claimed = array();
		foreach ( $lines as $li ) {
			if ( ! is_array( $li ) || empty( $li['item_name'] ) ) {
				continue;
			}
			$req_qty = isset( $li['item_qty'] ) ? (int) $li['item_qty'] : 0;
			if ( $req_qty < 1 ) {
				continue;
			}
			/* Linked rows are validated against the shared pool: the source item's
			   stock minus its own bookings, minus every package that draws on it,
			   minus the competing cart lines. Unlinked rows keep the private counter. */
			$shared_available = function_exists( 'rbfw_mi_row_available_qty' )
				? rbfw_mi_row_available_qty( $rbfw_id, $li, $start_dt, $end_dt, $shared_args )
				: null;

			if ( null !== $shared_available ) {
				$li_source                    = rbfw_mi_row_source_id( $li );
				$already                      = isset( $shared_claimed[ $li_source ] ) ? (int) $shared_claimed[ $li_source ] : 0;
				$available                    = (int) $shared_available - $already;
				$shared_claimed[ $li_source ] = $already + $req_qty;
			} else {
				$stock = isset( $li['available_qty'] ) ? (int) $li['available_qty'] : null;
				if ( null === $stock ) {
					continue; // unknown -> fail open
				}
				$booked    = rbfw_count_overlapping_multi_item_qty( $rbfw_id, $start_dt, $end_dt, $li['item_name'], $exclude_order_id );
				$available = $stock - $booked;
			}

			$checks[]  = array(
				'ok'        => ( $req_qty <= $available ),
				'requested' => $req_qty,
				'available' => max( 0, $available ),
				'label'     => $item_name . ' (' . $li['item_name'] . ')',
			);
		}
		return $checks;
	}

	/*
	 * Single-day with item variations: enforce per-size stock as an ADDITIONAL
	 * constraint on top of the existing per-rate availability (which is handled by
	 * rbfw_get_bike_car_sd_available_qty in the booking step). Reuses the same
	 * per-value counters as the multi-day variation path below, but counts units by
	 * summing rbfw_type_info (single-day's real unit count) instead of
	 * rbfw_item_quantity. When variations are off we fall through to the type-filter
	 * gate, which leaves single-day to its existing handling.
	 */
	if ( 'bike_car_sd' === $rent_type && get_post_meta( $rbfw_id, 'rbfw_enable_variations', true ) === 'yes' ) {
		/* Per-size stock is IN ADDITION to the per-option stock, not instead of it, and the
		   per-option stock applies whether or not a size was chosen. */
		if ( 'on' !== get_post_meta( $rbfw_id, 'manage_inventory_as_timely', true ) ) {
			$option_checks = rbfw_sd_rate_option_checks( $rbfw_id, $values, $sibling_lines, $start_dt );
			if ( is_array( $option_checks ) ) {
				$checks = array_merge( $checks, $option_checks );
			}
		}
		// Per-value quantity steppers: each rbfw_variation_info entry carries its own
		// requested qty. Sum by value name so every size is validated against its own
		// remaining stock (anti-oversell), not the whole-line quantity. Legacy
		// single-select entries (no 'qty') fall back to the line's unit count.
		$sd_type_info    = isset( $values['rbfw_type_info'] ) && is_array( $values['rbfw_type_info'] ) ? $values['rbfw_type_info'] : array();
		$sd_line_units   = array_sum( array_map( 'intval', $sd_type_info ) );
		if ( $sd_line_units < 1 ) {
			$sd_line_units = 1;
		}
		$sd_req_map = array();
		$sd_vinfo   = isset( $values['rbfw_variation_info'] ) && is_array( $values['rbfw_variation_info'] ) ? $values['rbfw_variation_info'] : array();
		foreach ( $sd_vinfo as $r ) {
			if ( ! is_array( $r ) || empty( $r['field_value'] ) ) {
				continue;
			}
			$vv = (string) $r['field_value'];
			$rq = isset( $r['qty'] ) ? (int) $r['qty'] : 0;
			if ( $rq < 1 ) {
				$rq = $sd_line_units; // legacy single-select entry carried no per-value qty
			}
			$sd_req_map[ $vv ] = isset( $sd_req_map[ $vv ] ) ? $sd_req_map[ $vv ] + $rq : $rq;
		}
		// No size chosen: only the per-option stock above applies (time-based stock items
		// were checked in the timely block); never block a valid booking on size alone.
		if ( empty( $sd_req_map ) ) {
			return $checks;
		}
		// Build the requested booking dates (d-m-Y) the same way single-day inventory is keyed.
		$sd_start_ymd = ! empty( $values['rbfw_start_date'] ) ? $values['rbfw_start_date'] : gmdate( 'Y-m-d', strtotime( $start_dt ) );
		$sd_end_ymd   = ! empty( $values['rbfw_end_date'] ) ? $values['rbfw_end_date'] : gmdate( 'Y-m-d', strtotime( $end_dt ) );
		$sd_dates     = array();
		$sd_ts_start  = strtotime( $sd_start_ymd );
		$sd_ts_end    = strtotime( $sd_end_ymd );
		if ( $sd_ts_start && $sd_ts_end && $sd_ts_end >= $sd_ts_start ) {
			for ( $ts = $sd_ts_start; $ts <= $sd_ts_end; $ts += DAY_IN_SECONDS ) {
				$sd_dates[] = gmdate( 'd-m-Y', $ts );
			}
		} elseif ( $sd_ts_start ) {
			$sd_dates[] = gmdate( 'd-m-Y', $sd_ts_start );
		}
		foreach ( $sd_req_map as $vv => $req_qty ) {
			$available = rbfw_sd_variation_remaining_stock( $rbfw_id, $sd_dates, $vv, $sibling_lines );
			if ( null === $available ) {
				continue; // unknown variation stock -> fail open for this value
			}
			$checks[] = array(
				'ok'        => ( $req_qty <= $available ),
				'requested' => $req_qty,
				'available' => max( 0, $available ),
				'label'     => $item_name . ' (' . $vv . ')',
			);
		}
		return $checks;
	}

	/*
	 * Single-day plain Rental Options (no Timely Inventory, no Item Variations) and
	 * Appointment items: enforce the per-option stock (an appointment's per-session cap)
	 * with rbfw_get_bike_car_sd_available_qty(), the same remaining-stock math that
	 * renders the quantity steppers / "Sold Out" state (for appointments, per session).
	 */
	if ( ( 'bike_car_sd' === $rent_type
		&& 'on' !== get_post_meta( $rbfw_id, 'manage_inventory_as_timely', true )
		&& get_post_meta( $rbfw_id, 'rbfw_enable_variations', true ) !== 'yes' )
		|| 'appointment' === $rent_type
	) {
		$option_checks = rbfw_sd_rate_option_checks( $rbfw_id, $values, $sibling_lines, $start_dt );
		if ( is_array( $option_checks ) ) {
			return array_merge( $checks, $option_checks );
		}
	}

	/*
	 * Main single-unit date-range types: bike_car_md / dress / equipment / others.
	 * Single-day and appointment items are checked above (per option / per session).
	 */
	$supported_main_types = apply_filters(
		'rbfw_availability_main_unit_types',
		array( 'bike_car_md', 'dress', 'equipment', 'others' )
	);
	if ( ! in_array( $rent_type, $supported_main_types, true ) ) {
		return $checks; // unsupported type -> fail open
	}

	$requested = isset( $values['rbfw_item_quantity'] ) ? (int) $values['rbfw_item_quantity'] : 1;
	if ( $requested < 1 ) {
		$requested = 1;
	}

	$variations_enabled = ( get_post_meta( $rbfw_id, 'rbfw_enable_variations', true ) === 'yes' );
	$variation_req_map  = array();
	if ( $variations_enabled ) {
		// Per-value quantity steppers: each rbfw_variation_info entry carries its own
		// requested qty. Sum by value name so every size is validated against its own
		// remaining stock (anti-oversell), not the whole-line quantity. Legacy
		// single-select entries (no 'qty') fall back to the line's unit count.
		$vinfo = isset( $values['rbfw_variation_info'] ) && is_array( $values['rbfw_variation_info'] ) ? $values['rbfw_variation_info'] : array();
		foreach ( $vinfo as $r ) {
			if ( ! is_array( $r ) || empty( $r['field_value'] ) ) {
				continue;
			}
			$vv = (string) $r['field_value'];
			$rq = isset( $r['qty'] ) ? (int) $r['qty'] : 0;
			if ( $rq < 1 ) {
				$rq = $requested; // legacy single-select entry carried no per-value qty
			}
			$variation_req_map[ $vv ] = isset( $variation_req_map[ $vv ] ) ? $variation_req_map[ $vv ] + $rq : $rq;
		}
		// Variations on but the selection couldn't be resolved: fail open so a
		// valid variation booking is never blocked by the plain single-unit path.
		if ( empty( $variation_req_map ) ) {
			return $checks;
		}
	}

	if ( ! empty( $variation_req_map ) ) {
		foreach ( $variation_req_map as $vv => $req_qty ) {
			$stock = rbfw_get_variation_stock_for_value( $rbfw_id, $vv );
			if ( null === $stock ) {
				continue; // unknown variation stock -> fail open for this value
			}
			$booked    = rbfw_count_overlapping_booked_qty( $rbfw_id, $start_dt, $end_dt, array( 'variation_value' => $vv, 'exclude_order_id' => $exclude_order_id ) );
			$used      = rbfw_count_overlapping_cart_qty( $sibling_lines, $start_dt, $end_dt, array( 'variation_value' => $vv ) );
			$available = $stock - $booked - $used;
			$checks[]  = array(
				'ok'        => ( $req_qty <= $available ),
				'requested' => $req_qty,
				'available' => max( 0, $available ),
				'label'     => $item_name . ' (' . $vv . ')',
			);
		}
		return $checks;
	}

	// Plain single-unit stock (blank treated as 1).
	$stock     = rbfw_get_effective_item_stock( $rbfw_id );
	$booked    = rbfw_count_overlapping_booked_qty( $rbfw_id, $start_dt, $end_dt, array( 'exclude_order_id' => $exclude_order_id ) );
	$used      = rbfw_count_overlapping_cart_qty( $sibling_lines, $start_dt, $end_dt );
	/* Packages sharing this item's stock: $booked already covers their orders,
	   so only their still-pending cart lines are added. */
	if ( is_array( $cart_lines ) && function_exists( 'rbfw_mi_cart_bundle_units' ) ) {
		$used += rbfw_mi_cart_bundle_units( $rbfw_id, $cart_lines, $start_dt, $end_dt );
	}
	$available = $stock - $booked - $used;
	$checks[]  = array(
		'ok'        => ( $requested <= $available ),
		'requested' => $requested,
		'available' => max( 0, $available ),
		'label'     => $item_name,
	);

	return $checks;
}

/**
 * Count booked quantity of a single "multiple items" sub-item overlapping a range.
 *
 * Multiple-items inventory stores each chosen item under rbfw_service_info as
 * { item_name, item_qty } against the booking's date list; this mirrors
 * total_multi_items_quantity() but restricted to the blocking status set and a
 * datetime overlap with the requested range.
 *
 * @param int    $post_id   rbfw_item id.
 * @param string $start_dt  Requested pickup.
 * @param string $end_dt    Requested dropoff.
 * @param string $item_name Sub-item name.
 * @return int
 */
function rbfw_count_overlapping_multi_item_qty( $post_id, $start_dt, $end_dt, $item_name, $exclude_order_id = 0 ) {
	$inventory = get_post_meta( $post_id, 'rbfw_inventory', true );
	if ( empty( $inventory ) || ! is_array( $inventory ) ) {
		return 0;
	}
	$blocking = rbfw_get_blocking_order_statuses();

	try {
		$req_start = new DateTime( $start_dt );
		$req_end   = new DateTime( $end_dt );
	} catch ( Exception $e ) {
		return 0;
	}

	if ( $req_start > $req_end ) {
		$tmp       = $req_start;
		$req_start = $req_end;
		$req_end   = $tmp;
	}

	$booked = 0;
	foreach ( $inventory as $order_id => $entry ) {
		if ( ! is_array( $entry ) ) {
			continue;
		}
		if ( $exclude_order_id && (int) $order_id === (int) $exclude_order_id ) {
			continue;
		}
		$status = isset( $entry['rbfw_order_status'] ) ? $entry['rbfw_order_status'] : '';
		if ( ! in_array( $status, $blocking, true ) ) {
			continue;
		}
		$is = isset( $entry['rbfw_start_date_ymd'] ) ? $entry['rbfw_start_date_ymd'] : '';
		$ie = isset( $entry['rbfw_end_date_ymd'] ) ? $entry['rbfw_end_date_ymd'] : '';
		$it = isset( $entry['rbfw_start_time_24'] ) ? $entry['rbfw_start_time_24'] : '';
		$et = isset( $entry['rbfw_end_time_24'] ) ? $entry['rbfw_end_time_24'] : '';
		if ( empty( $is ) || empty( $ie ) ) {
			continue;
		}
		try {
			$inv_start = new DateTime( $is . ' ' . $it );
			$inv_end   = new DateTime( $ie . ' ' . $et );
		} catch ( Exception $e ) {
			continue;
		}
		if ( ! ( $inv_start <= $req_end && $req_start <= $inv_end ) ) {
			continue;
		}
		$items = isset( $entry['rbfw_service_info'] ) && is_array( $entry['rbfw_service_info'] ) ? $entry['rbfw_service_info'] : array();
		foreach ( $items as $single ) {
			if ( is_array( $single ) && isset( $single['item_name'] ) && (string) $single['item_name'] === (string) $item_name ) {
				$booked += isset( $single['item_qty'] ) ? max( 0, (int) $single['item_qty'] ) : 0;
			}
		}
	}
	return $booked;
}
