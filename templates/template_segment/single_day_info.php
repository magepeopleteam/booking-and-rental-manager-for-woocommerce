<?php
global $rbfw;

/*if (!(isset($_POST['nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'rbfw_ajax_action'))) {
    return;
}*/

check_ajax_referer( $ajax_action, 'nonce' );

if(isset($_POST['post_id'])){
    // The nonce proves the request came from one of our pages, not that this
    // particular item may be read. Authorise the ID before touching its meta.
    $id = rbfw_ajax_item_id( 'post_id' );

    $selected_time = isset($_POST['selected_time']) ? sanitize_text_field(wp_unslash($_POST['selected_time'])) : '';

    $is_muffin_template = isset($_POST['is_muffin_template']) ? sanitize_text_field(wp_unslash($_POST['is_muffin_template'])) : '';

    $rbfw_bike_car_sd_data = get_post_meta($id, 'rbfw_bike_car_sd_data', true) ? get_post_meta($id, 'rbfw_bike_car_sd_data', true) : [];
    $rbfw_extra_service_data = get_post_meta($id, 'rbfw_extra_service_data', true) ? get_post_meta($id, 'rbfw_extra_service_data', true) : [];



    $rbfw_product_id = get_post_meta($id, 'link_wc_product', true) ? get_post_meta($id, 'link_wc_product', true) : $id;

    $selected_date = isset($_POST['selected_date']) ? sanitize_text_field(wp_unslash($_POST['selected_date'])) : '';

    // Selected item variation values (Single Day) posted from the booking form; used to
    // cap each rate's available quantity by the chosen size. Nonce is verified above.
    $rbfw_selected_variations = array();
    if ( isset( $_POST['rbfw_selected_variations'] ) && is_array( $_POST['rbfw_selected_variations'] ) ) {
        $rbfw_selected_variations = array_map( 'sanitize_text_field', wp_unslash( $_POST['rbfw_selected_variations'] ) );
        $rbfw_selected_variations = array_values( array_filter( $rbfw_selected_variations, static function ( $v ) { return '' !== $v; } ) );
    }
    // Per-value quantities posted from the stepper form (new model); used to preserve the
    // visitor's entered quantities across the date-change AJAX reload, and (below) to also
    // seed $rbfw_selected_variations so rate-quantity capping still sees the chosen sizes.
    $rbfw_selected_qty_map = array();
    if ( isset( $_POST['rbfw_variation_qty'] ) && is_array( $_POST['rbfw_variation_qty'] ) ) {
        foreach ( wp_unslash( $_POST['rbfw_variation_qty'] ) as $rbfw_fid => $rbfw_vals ) {
            if ( ! is_array( $rbfw_vals ) ) {
                continue;
            }
            $rbfw_fid = sanitize_text_field( $rbfw_fid );
            foreach ( $rbfw_vals as $rbfw_vname => $rbfw_vqty ) {
                $rbfw_vname = sanitize_text_field( $rbfw_vname );
                $rbfw_vqty  = (int) $rbfw_vqty;
                if ( '' !== $rbfw_vname && $rbfw_vqty > 0 ) {
                    $rbfw_selected_qty_map[ $rbfw_fid ][ $rbfw_vname ] = $rbfw_vqty;
                    if ( ! in_array( $rbfw_vname, $rbfw_selected_variations, true ) ) {
                        $rbfw_selected_variations[] = $rbfw_vname;
                    }
                }
            }
        }
    }
    // Resolve, per variation group, which size is effective for the selected date and
    // which values are sold out, so (a) rate quantities are capped by an AVAILABLE size,
    // and (b) the selector rendered under the price table disables sold-out values.
    // Resolution order: customer's posted choice (if available) > default (if available)
    // > first available value.
    $rbfw_selected_date_dmy    = $selected_date ? gmdate( 'd-m-Y', strtotime( $selected_date ) ) : '';
    $rbfw_variation_soldout    = array(); // "field_id::name" => bool
    $rbfw_variation_remaining  = array(); // "field_id::name" => int|null remaining qty for the selected date
    $rbfw_resolved_variation   = array(); // field_id => resolved value name
    $rbfw_effective_variations = array();
    $rbfw_vdata_sd             = get_post_meta( $id, 'rbfw_variations_data', true );
    if ( is_array( $rbfw_vdata_sd ) ) {
        foreach ( $rbfw_vdata_sd as $grp ) {
            $fid             = isset( $grp['field_id'] ) ? (string) $grp['field_id'] : '';
            $vals            = ( ! empty( $grp['value'] ) && is_array( $grp['value'] ) ) ? $grp['value'] : array();
            $def             = ! empty( $grp['selected_value'] ) ? (string) $grp['selected_value'] : '';
            $posted          = '';
            $first_available = '';
            foreach ( $vals as $v ) {
                $nm = isset( $v['name'] ) ? (string) $v['name'] : '';
                if ( '' === $nm ) {
                    continue;
                }
                $rem  = ( $rbfw_selected_date_dmy && function_exists( 'rbfw_sd_variation_remaining_stock' ) )
                    ? rbfw_sd_variation_remaining_stock( $id, array( $rbfw_selected_date_dmy ), $nm )
                    : null;
                $sold = ( null !== $rem && $rem <= 0 );
                $rbfw_variation_soldout[ $fid . '::' . $nm ]   = $sold;
                $rbfw_variation_remaining[ $fid . '::' . $nm ] = $rem;
                if ( ! $sold ) {
                    if ( '' === $first_available ) {
                        $first_available = $nm;
                    }
                    if ( in_array( $nm, $rbfw_selected_variations, true ) ) {
                        $posted = $nm;
                    }
                }
            }
            if ( '' !== $posted ) {
                $resolved = $posted;
            } elseif ( '' !== $def && empty( $rbfw_variation_soldout[ $fid . '::' . $def ] ) ) {
                $resolved = $def;
            } else {
                $resolved = $first_available;
            }
            $rbfw_resolved_variation[ $fid ] = $resolved;
            if ( '' !== $resolved ) {
                $rbfw_effective_variations[] = $resolved;
            }
        }
    }
    // Variations enabled but no value is available for this date -> nothing is bookable;
    // the rate quantities below are forced to sold-out.
    $rbfw_variations_all_soldout = ( get_post_meta( $id, 'rbfw_enable_variations', true ) === 'yes' && ! empty( $rbfw_vdata_sd ) && empty( $rbfw_effective_variations ) );

    $default_timezone = wp_timezone_string();
    $date = new DateTime("now", new DateTimeZone($default_timezone));
    $nowTime  = $date->format('H:i');
    $nowDate  = $date->format('Y-m-d');

    $date_to_string = new DateTime($selected_date);
    $result = $date_to_string->format(get_option('date_format'));

    $available_qty_info_switch = get_post_meta($id, 'rbfw_available_qty_info_switch', true) ? get_post_meta($id, 'rbfw_available_qty_info_switch', true) : 'no';
    $enable_service_price_sd = get_post_meta($id, 'rbfw_enable_category_service_price_sd', true) ? get_post_meta($id, 'rbfw_enable_category_service_price_sd', true) : 'off';

    $rbfw_enable_extra_service_qty = get_post_meta( $id, 'rbfw_enable_extra_service_qty', true ) ? get_post_meta( $id, 'rbfw_enable_extra_service_qty', true ) : 'no';

    $manage_inventory_as_timely =  get_post_meta($id, 'manage_inventory_as_timely', true) ? get_post_meta($id, 'manage_inventory_as_timely', true) : 'off';
    $enable_specific_duration =  get_post_meta($id, 'enable_specific_duration', true) ? get_post_meta($id, 'enable_specific_duration', true) : 'off';
    $rbfw_time_slot_switch = !empty(get_post_meta($id,'rbfw_time_slot_switch',true)) ? get_post_meta($id,'rbfw_time_slot_switch',true) : 'off';
    $available_times = get_post_meta($id, 'rdfw_available_time', true) ? rbfw_safe_unserialize(get_post_meta($id, 'rdfw_available_time', true)) : [];


    if($rbfw_time_slot_switch == 'on' && !empty($available_times) && ($manage_inventory_as_timely=='on' && $enable_specific_duration =='off') ){
        update_post_meta($id,'rbfw_enable_time_picker','yes');
    }

    ?>


    <div class="rbfw_bikecarsd_pricing_table_container rbfw-bikecarsd-step" data-step="3">
        <a class="rbfw_back_step_btn" back-step="2" data-step="3"><i class="fas fa-arrow-left"></i>
           <?php echo esc_html__( 'Back to Previous Step','booking-and-rental-manager-for-woocommerce' );  ?>
        </a>

        <?php


        $datetime_string = $result . ' ' . $selected_time;
        $timestamp = strtotime($datetime_string);

        // Day-wise rentals carry no meaningful time — omit it so the summary
        // doesn't show a misleading "12:00 am" when no time was actually picked.
        $rbfw_selected_format = rbfw_booking_has_time( $selected_time )
            ? get_option('date_format') . ' ' . get_option('time_format')
            : get_option('date_format');

        $wp_datetime = date_i18n( $rbfw_selected_format, $timestamp );




        ?>


            <div class="rbfw_step_selected_date" data-time="<?php echo esc_attr($selected_time); ?>">
                <i class="fas fa-calendar-check"></i>
                <?php echo esc_html__( 'You selected','booking-and-rental-manager-for-woocommerce' ) ?>: <?php echo esc_html($wp_datetime); ?>
            </div>




        <div class="">
            <table class="rbfw_bikecarsd_price_table rbfw_bikecarsd_rt_price_table">
                <thead>
                            <tr>
                                <th class="w_50_pc">
                                    <?php echo esc_html__( 'Type','booking-and-rental-manager-for-woocommerce' ); ?>
                                </th>
                                <th class="w_30_pc">
                                    <?php echo esc_html__( 'Price','booking-and-rental-manager-for-woocommerce' ); ?>
                                </th>

                                <?php if($rbfw_enable_extra_service_qty=='yes'){ ?>
                                    <th data-booked_message="<?php echo esc_attr__( 'Available Quantity is ', 'booking-and-rental-manager-for-woocommerce' ) ?>" class="w_20_pc">
                                        <?php echo esc_html__( 'Quantity','booking-and-rental-manager-for-woocommerce' ); ?>
                                    </th>
                                <?php }else{ ?>
                                    <th data-booked_message="<?php echo esc_attr__( 'Available Quantity is ', 'booking-and-rental-manager-for-woocommerce' ) ?>" class="w_20_pc">
                                        <?php echo esc_html_e('Enable/Disable','booking-and-rental-manager-for-woocommerce'); ?>
                                    </th>
                                <?php } ?>
                            </tr>
                            </thead>
                            <tbody>

                            <?php

                            $i = 1;
                            foreach ($rbfw_bike_car_sd_data as $value) {
                                $max_available_qty = rbfw_get_bike_car_sd_available_qty($id, $selected_date, $value['rent_type'], $selected_time, $rbfw_effective_variations);
                                if ( ! empty( $rbfw_variations_all_soldout ) ) { $max_available_qty = 0; }
                                if( isset($value['qty']) && $value['qty'] > 0 ){

                                    $sp_price = '';
                                    if ( is_plugin_active( 'booking-and-rental-manager-seasonal-pricing/rent-seasonal-pricing.php' ) ) {
                                        $rbfw_sp_prices = get_post_meta( $id, 'rbfw_bike_car_sd_data_sp', true );
                                        if ( isset( $rbfw_sp_prices ) && $rbfw_sp_prices  ) {
                                            $sp_price = check_seasonal_price_sd( $selected_date, $rbfw_sp_prices, $value['rent_type'] );
                                        }
                                    }
                                    $type_price = (isset($sp_price) and $sp_price)?$sp_price:$value['price'];
                                    // Lets the booking summary flag "Sessional pricing applied" (sd_script.js).
                                    $rbfw_is_seasonal = $sp_price ? '1' : '0';


                                    ?>
                                    <tr>
                                        <td class="w_50_pc">
                                            <span class="rbfw_bikecarsd_type_title"><?php echo esc_html($value['rent_type']); ?></span>
                                            <small class="rbfw_bikecarsd_type_desc"><?php echo esc_html($value['short_desc']); ?></small>
                                            <?php  if($available_qty_info_switch == 'yes'){ ?>
                                                <small class="rbfw_available_qty_notice"><?php echo esc_html__( 'Available:','booking-and-rental-manager-for-woocommerce' ) . esc_html($max_available_qty); ?></small>
                                            <?php } ?>
                                            <input type="hidden" name="rbfw_bikecarsd_info[<?php echo esc_attr($i); ?>][rent_type]" value="<?php echo esc_attr($value['rent_type']); ?>"/>
                                            <input type="hidden" name="rbfw_bikecarsd_info[<?php echo esc_attr($i); ?>][short_desc]" value="<?php echo esc_attr($value['short_desc']); ?>"/>
                                        </td>

                                        <td class="w_30_pc">
                                            <span class="rbfw_bikecarsd_type_price"><?php echo wp_kses(wc_price($type_price),rbfw_allowed_html()); ?></span>
                                        </td>

                                        <input type="hidden" name="rbfw_bikecarsd_info[<?php echo esc_html($i); ?>][price]" value="<?php echo esc_attr($type_price); ?>"/>

                                        <td class="w_20_pc">
                                            <div class="rbfw_service_price_wrap">
                                                <div class="rbfw_qty_input">
                                                    <?php if($max_available_qty){ ?>
                                                        <?php $rbfw_opt_hours = function_exists( 'rbfw_sd_option_hours' ) ? rbfw_sd_option_hours( $id, $value ) : 0; ?>
                                                        <?php if($rbfw_enable_extra_service_qty=='yes'){ ?>
                                                            <a class="rbfw_qty_minus rbfw_bikecarsd_qty_minus"><i class="fas fa-minus"></i></a>
                                                            <input type="number" min="0" max="<?php echo esc_attr($max_available_qty); ?>" value="0" name="rbfw_bikecarsd_info[<?php echo esc_attr($i) ?>][qty]" class="rbfw_bikecarsd_qty" data-price="<?php echo esc_attr($type_price); ?>" data-hours="<?php echo esc_attr($rbfw_opt_hours); ?>" data-seasonal="<?php echo esc_attr( $rbfw_is_seasonal ); ?>" data-type="<?php echo esc_attr($value['rent_type']); ?>" data-cat="bikecarsd" />
                                                            <a class="rbfw_qty_plus rbfw_bikecarsd_qty_plus"><i class="fas fa-plus"></i></a>
                                                        <?php }else{ ?>
                                                            <label class="switch">
                                                                <input type="checkbox" class="rbfw_bikecarsd_checkbox" data-quantity_fixed="checkbox">
                                                                <span class="slider round"></span>
                                                                <input style="display:none" type="number" min="0" max="<?php echo esc_attr($max_available_qty); ?>" value="0" name="rbfw_bikecarsd_info[<?php echo esc_attr($i) ?>][qty]" class="rbfw_bikecarsd_qty" data-price="<?php echo esc_attr($type_price); ?>" data-hours="<?php echo esc_attr($rbfw_opt_hours); ?>" data-seasonal="<?php echo esc_attr( $rbfw_is_seasonal ); ?>" data-type="<?php echo esc_attr($value['rent_type']); ?>" data-cat="bikecarsd" />
                                                            </label>
                                                        <?php } ?>
                                                    <?php }else{ ?>
                                                        <div class="rbfw_sold_out" style="width: 120px"><?php esc_html_e('Sold Out','booking-and-rental-manager-for-woocommerce'); ?></div>
                                                    <?php } ?>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php $i++;
                                }
                            } ?>
                            </tbody>
                        </table>

            <?php
            /* Item Variations (Single Day): the chosen size caps each rate's available
               quantity above and is enforced at add-to-cart. Rendered directly under the
               rate price table; the selection is preserved across AJAX reloads via the
               posted rbfw_selected_variations (see rbfw_script.js), and changing it reloads
               this table so the per-rate quantities reflect the new size. */
            $rbfw_sd_variations_data   = get_post_meta( $id, 'rbfw_variations_data', true );
            $rbfw_sd_enable_variations = get_post_meta( $id, 'rbfw_enable_variations', true ) ? get_post_meta( $id, 'rbfw_enable_variations', true ) : 'no';
            $rbfw_sd_rent_type         = get_post_meta( $id, 'rbfw_item_type', true );
            if ( $rbfw_sd_rent_type == 'bike_car_sd' && $rbfw_sd_enable_variations == 'yes' && ! empty( $rbfw_sd_variations_data ) && function_exists( 'rbfw_render_sd_variation_field' ) ) {
                // Per-value quantity steppers (label + N left + surcharge + −[n]+), date-aware
                // for the selected date and preserving the visitor's entered quantities across
                // this AJAX reload. phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo rbfw_render_sd_variation_field( $id, $rbfw_sd_variations_data, $rbfw_selected_date_dmy, $rbfw_selected_qty_map );
            } ?>

            <?php if(!empty($rbfw_extra_service_data)){  ?>

                    <div class="rbfw_bikecarsd_es_price_table">
                        <div class="rbfw-single-right-heading">
                            <?php esc_html_e('Optional Add-ons','booking-and-rental-manager-for-woocommerce'); ?>
                        </div>
                        <table class="rbfw_bikecarsd_price_table">
                            <thead>
                            <tr>
                                <th class="w_50_pc"><?php echo esc_html__( 'Service Name','booking-and-rental-manager-for-woocommerce' ); ?></th>
                                <th class="w_30_pc"><?php echo esc_html__( 'Price','booking-and-rental-manager-for-woocommerce' ); ?></th>
                                <?php if($rbfw_enable_extra_service_qty=='yes'){ ?>
                                    <th class="w_20_pc"><?php echo esc_html__( 'Quantity','booking-and-rental-manager-for-woocommerce' ); ?></th>
                                <?php }else{ ?>
                                    <th class="w_20_pc"><?php esc_html_e('Enable/Disable','booking-and-rental-manager-for-woocommerce'); ?></th>
                                <?php } ?>
                            </tr>
                            </thead>
                            <tbody>
                            <?php
                            $c = 0;
                            foreach ($rbfw_extra_service_data as $value) {
                                $img_url = !empty($value['service_img']) ? wp_get_attachment_url($value['service_img']) : '';
                                $uniq_id = wp_rand();
                                $img = '';
                                if ($img_url) {
                                    $img  = '<a href="#rbfw_service_img_'.$uniq_id.'" rel="mage_modal:open"><img src="' . esc_url($img_url) . '"/></a>';
                                    // Concatenated: the literal PHP tag left the popup image with no src.
                                    $img .= '<div id="rbfw_service_img_' . $uniq_id . '" class="mage_modal"><img src="' . esc_url($img_url) . '"/></div>';
                                }

                                $max_es_available_qty = rbfw_get_bike_car_sd_es_available_qty($id, $selected_date, $value['service_name']);

                                if(isset($value['service_qty']) && ($value['service_qty'] > 0)){
                                    $es_base_price    = isset( $value['service_price'] ) && '' !== $value['service_price'] ? (float) $value['service_price'] : 0.0;
                                    $es_price_type    = function_exists( 'rbfw_normalize_sd_extra_service_price_type' ) ? rbfw_normalize_sd_extra_service_price_type( $value['service_price_type'] ?? 'fixed' ) : 'fixed';
                                    $es_option_prices = ( isset( $value['service_prices'] ) && is_array( $value['service_prices'] ) ) ? $value['service_prices'] : array();
                                    $es_init_price    = function_exists( 'rbfw_calc_sd_extra_service_unit_price' ) ? rbfw_calc_sd_extra_service_unit_price( $id, $value, array() ) : $es_base_price;
                                    if ( 'per_option' === $es_price_type && $es_init_price <= 0 && ! empty( $es_option_prices ) ) {
                                        $es_init_price = (float) min( array_map( 'floatval', $es_option_prices ) );
                                    }
                                    $es_option_json   = wp_json_encode( (object) $es_option_prices );
                                    ?>
                                    <tr>
                                        <?php
                                        // rbfw-es-has-img drives the round select/check marker in
                                        // assets/mp_style/mp_style.css. Services with no image show neither the
                                        // image nor that marker — the row's own highlight already says "selected".
                                        ?>
                                        <td class="w_50_pc<?php echo $img ? ' rbfw-es-has-img' : ''; ?>">
                                            <?php // Only render the image cell content when there actually is an image. ?>
                                            <?php if ($img) { ?>
                                                <div>
                                                    <?php echo wp_kses($img,rbfw_allowed_html()); ?>
                                                </div>
                                            <?php } ?>
                                            <div>
                                                <span class="rbfw_bikecarsd_type_title"><?php echo esc_html($value['service_name']); ?></span>
                                                <?php if(!empty($value['service_desc'])){ ?>
                                                    <small class="rbfw_bikecarsd_type_desc"><?php echo esc_html($value['service_desc']); ?></small>
                                                <?php } ?>
                                                <?php if($available_qty_info_switch == 'yes'){ ?>
                                                    <small class="rbfw_available_qty_notice"><?php echo esc_html__( 'Available:','booking-and-rental-manager-for-woocommerce' ) . esc_html($max_es_available_qty); ?></small>
                                                <?php } ?>
                                                <input type="hidden" name="rbfw_service_info[<?php echo esc_attr($c) ?>][service_name]" value="<?php echo esc_attr($value['service_name']); ?>"/>
                                            </div>
                                        </td>
                                        <td class="w_30_pc rbfw-es-row-price">
                                            <?php echo wp_kses(wc_price($es_init_price),rbfw_allowed_html()); ?><?php if ( 'per_hour' === $es_price_type ) { echo ' <small>' . esc_html__( '/ hr', 'booking-and-rental-manager-for-woocommerce' ) . '</small>'; } ?>
                                        </td>
                                        <td class="w_20_pc">
                                            <div class="rbfw_service_price_wrap">
                                                <input type="hidden" name="rbfw_service_info[<?php echo esc_attr($c) ?>][service_price]" value="<?php echo esc_attr($es_init_price); ?>"/>
                                                <div class="rbfw_qty_input">
                                                    <?php if($max_es_available_qty){ ?>
                                                        <?php if($rbfw_enable_extra_service_qty=='yes'){ ?>
                                                            <a class="rbfw_qty_minus rbfw_servicesd_qty_minus"><i class="fas fa-minus"></i></a>
                                                            <input type="number" min="0" max="<?php echo esc_attr($max_es_available_qty) ?>" value="0" name="rbfw_service_info[<?php echo esc_attr($c) ?>][service_qty]" class="rbfw_servicesd_qty" data-price="<?php echo esc_attr($es_init_price); ?>" data-base-price="<?php echo esc_attr($es_base_price); ?>" data-price-type="<?php echo esc_attr($es_price_type); ?>" data-prices="<?php echo esc_attr($es_option_json); ?>" data-type="<?php echo esc_attr($value['service_name']); ?>" data-cat="service"/>
                                                            <a class="rbfw_qty_plus rbfw_servicesd_qty_plus"><i class="fas fa-plus"></i></a>
                                                        <?php }else{ ?>
                                                            <label class="switch">
                                                                <input type="checkbox" class="rbfw_extra_service_sd_checkbox"  data-quantity_fixed="checkbox">
                                                                <span class="slider round"></span>
                                                                <input style="display: none" type="number" min="0" max="<?php echo esc_attr($max_es_available_qty) ?>" value="0" name="rbfw_service_info[<?php echo esc_attr($c)?>][service_qty]" class="rbfw_servicesd_qty" data-price="<?php echo esc_attr($es_init_price); ?>" data-base-price="<?php echo esc_attr($es_base_price); ?>" data-price-type="<?php echo esc_attr($es_price_type); ?>" data-prices="<?php echo esc_attr($es_option_json); ?>" data-type="<?php echo esc_attr($value['service_name']); ?>" data-cat="service"/>
                                                            </label>
                                                        <?php } ?>
                                                    <?php }else{ ?>
                                                        <div class="rbfw_sold_out" style="width: 120px"><?php esc_html_e('Sold Out','booking-and-rental-manager-for-woocommerce'); ?></div>
                                                    <?php } ?>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php
                                }
                                $c++;
                            }
                            ?>
                            </tbody>
                        </table>
                    </div>
            <?php } ?>


            <?php
            $rbfw_fee_data = rbfw_get_enabled_fee_data( $id );
            $fee_management_cost_enable = false;
            ?>

            <?php if(!empty($rbfw_fee_data)){ ?>
                <div class="item rbfw_resourse_md">
                    <div class="rbfw-single-right-heading">
                        <?php esc_html_e('Fee Management','booking-and-rental-manager-for-woocommerce'); ?>
                    </div>
                    <div class="item-content rbfw-resource">
                        <table class="rbfw_bikecarmd_es_table">
                            <tbody>
                            <?php
                            $c = 0;
                            $rbfw_management_price = 0;
                            $rbfw_management_price = 0;
                            foreach ($rbfw_fee_data as $key=>$fee) { $fee_management_cost_enable = true; ?>
                                <?php if(isset($fee['label'])){  ?>
                                    <tr>
                                        <td class="w_20 rbfw_bikecarmd_es_hidden_input_box">
                                            <div class="label rbfw-checkbox">
                                                <input type="hidden" name="rbfw_management_info[<?php echo esc_attr($c); ?>][label]" value="<?php echo esc_attr($fee['label']); ?>">
                                                <input type="hidden" name="rbfw_management_info[<?php echo esc_attr($c); ?>][is_checked]" class="rbfw-management-qty" value="<?php echo (esc_attr($fee['priority'])=='required')?'yes':'' ?>">
                                                <input type="hidden" name="rbfw_management_info[<?php echo esc_attr($c); ?>][amount]"  value="<?php echo esc_attr($fee['amount']); ?>">
                                                <input type="hidden" name="rbfw_management_info[<?php echo esc_attr($c); ?>][calculation_type]"  value="<?php echo esc_attr($fee['calculation_type']); ?>">
                                                <input type="hidden" name="rbfw_management_info[<?php echo esc_attr($c); ?>][frequency]"  value="<?php echo esc_attr($fee['frequency']); ?>">
                                                <input type="hidden" name="rbfw_management_info[<?php echo esc_attr($c); ?>][refundable]"  value="<?php echo esc_attr($fee['refundable']); ?>">
                                                <label class="switch">
                                                    <input type="checkbox" <?php echo (esc_attr($fee['priority'])=='required')?'checked':'' ?>   class="rbfw-management-price <?php echo (esc_attr($fee['priority'])=='required')?'rbfw-fee-required':'' ?> rbfw-resource-price-multiple-qty key_value_<?php echo esc_attr($key+1); ?>"   data-price="<?php echo esc_attr($fee['amount']); ?>" data-name="<?php echo esc_attr($fee['label']); ?>" data-price_type="<?php echo esc_attr($fee['calculation_type']); ?>" data-frequency="<?php echo esc_attr($fee['frequency']); ?>">
                                                    <span class="slider round"></span>
                                                </label>
                                            </div>
                                        </td>
                                        <td class="resource-title-qty">
                                            <?php echo esc_html($fee['label']); ?>
                                            <span class="rbfw-refundable">
                                                <?php
                                                if($fee['refundable']=='yes'){
                                                    esc_html_e('Refundable','booking-and-rental-manager-for-woocommerce');
                                                }else{
                                                    esc_html_e('Non refundable','booking-and-rental-manager-for-woocommerce');
                                                }
                                                ?>
                                            </span>
                                        </td>
                                        <td class="w_20">
                                            <?php if($fee['calculation_type']=='fixed'){
                                                echo wp_kses(wc_price($fee['amount']),rbfw_allowed_html());
                                            }else{
                                                echo $fee['amount'].'%';
                                            }
                                            ?>
                                        </td>
                                        <?php
                                        if(esc_attr($fee['priority'])=='required'){
                                            $rbfw_management_price +=  $fee['amount'];
                                        }
                                        ?>
                                    </tr>
                                <?php } ?>
                                <?php $c++; } ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php } ?>


            <?php
            /* Include Custom Registration Form */
            if(class_exists('Rbfw_Reg_Form')){
                $reg_form = new Rbfw_Reg_Form();
                echo wp_kses($reg_form->rbfw_generate_regf_fields($id),rbfw_allowed_html());
            }
            /* End: Include Custom Registration Form */
            ?>



            <?php
            /* Delivery & Collection.
             *
             * This panel is what the customer sees AFTER choosing a date and duration, which
             * is exactly where the delivery question belongs — and it is rendered over AJAX,
             * which is why placing the block in the static booking form never showed it on
             * items using this step flow.
             *
             * $id is the rental item in this segment's scope. */
            $rbfw_id = isset( $id ) ? $id : ( isset( $rbfw_id ) ? $rbfw_id : 0 );
            include RBFW_Function::get_template_path( 'forms/delivery-collection.php' );
            ?>

            <div class="item rbfw_bikecarsd_price_summary">
                <div class="item-content rbfw-costing">
                    <ul class="rbfw-ul">
                        <li class="duration-costing rbfw-cond">
                            <?php echo esc_html__( 'Duration Cost','booking-and-rental-manager-for-woocommerce' ); ?>
                            <small class="rbfw_pricing_applied sessional" style="display:none">(<?php esc_html_e( 'Sessional pricing applied', 'booking-and-rental-manager-for-woocommerce' ); ?>)</small>
                            <span class="price-figure">
                                <?php echo wp_kses(wc_price(0),rbfw_allowed_html()); ?>
                            </span>
                        </li>

                        <?php
                        /* Delivery and collection are billed as two separate legs and can be
                           priced by different band tables, so they get a line each. Merging
                           them hid the fact that a return leg on its own bands can cost a
                           very different amount from the outbound one. Both start hidden;
                           the delivery script reveals and fills whichever apply. */
                        if ( function_exists( 'rbfw_delivery_enabled_for_item' ) && rbfw_delivery_enabled_for_item( $rbfw_id ) ) :
                            $rbfw_delivery_labels = rbfw_delivery_settings();
                            ?>
                            <li class="rbfw-delivery-costing" style="display:none;">
                                <?php echo esc_html( $rbfw_delivery_labels['delivery_label'] ); ?>
                                <span class="rbfw-delivery-cost-value"><?php echo wp_kses( wc_price( 0 ), rbfw_allowed_html() ); ?></span>
                            </li>
                            <li class="rbfw-collection-costing" style="display:none;">
                                <?php echo esc_html( $rbfw_delivery_labels['collection_label'] ); ?>
                                <span class="rbfw-collection-cost-value"><?php echo wp_kses( wc_price( 0 ), rbfw_allowed_html() ); ?></span>
                            </li>
                        <?php endif; ?>

                        <?php if(!empty($rbfw_extra_service_data)){ ?>
                            <?php // Carries both class names: different scripts target this row by each of them. ?>
                            <li class="resource-costing extra_service_cost rbfw-cond" style="display: none">
                                <?php echo esc_html__( 'Resource Cost','booking-and-rental-manager-for-woocommerce' ); ?>
                                <span class="price-figure">
                                    <?php echo wp_kses(wc_price(0),rbfw_allowed_html()); ?>
                                </span>
                            </li>
                        <?php } ?>

                        <li class="variation-costing rbfw-cond" style="display: none">
                            <?php echo esc_html__( 'Variations','booking-and-rental-manager-for-woocommerce' ); ?>
                            <span class="price-figure">
                                <?php echo wp_kses(wc_price(0),rbfw_allowed_html()); ?>
                            </span>
                        </li>

                        <li class="subtotal">
                            <?php echo esc_html__( 'Subtotal','booking-and-rental-manager-for-woocommerce' ); ?>
                            <span class="price-figure">
                                <?php echo wp_kses(wc_price(0),rbfw_allowed_html()); ?>
                            </span>
                        </li>

                        <?php // Tax the item is configured for, as WooCommerce will charge it. ?>
                        <?php rbfw_tax_summary_row( $id ); ?>

                        <?php if($fee_management_cost_enable){ ?>
                            <li class="management-costing rbfw-cond">
                                <?php esc_html_e('Management Cost','booking-and-rental-manager-for-woocommerce'); ?>
                                <span class="price-figure" data-price="">
                                <?php echo wp_kses(wc_price(0),rbfw_allowed_html()); ?>
                                </span>
                            </li>
                        <?php } ?>



                        <li class="security_deposit" style="display:none;">
                            <?php echo esc_html((!empty(get_post_meta($id, 'rbfw_security_deposit_label', true)) ? get_post_meta($id, 'rbfw_security_deposit_label', true) : __('Security Deposit','booking-and-rental-manager-for-woocommerce'))); ?>
                            <span></span>
                        </li>

                        <li class="total">
                            <strong><?php echo esc_html__( 'Total','booking-and-rental-manager-for-woocommerce' ); ?></strong>
                            <span class="price-figure" data-price="">
                                <?php echo wp_kses(wc_price(0),rbfw_allowed_html()); ?>
                            </span>
                        </li>
                    </ul>
                    <span class="rbfw-loader"><i class="fas fa-spinner fa-spin"></i></span>
                </div>
            </div>
        </div>


    </div>
<?php } ?>
