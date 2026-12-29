<?php
/**
 * Fee Management Helper Functions
 * @Author: Shahnur Alam
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	die;
}

/**
 * Get fee data for a specific item
 * @param int $item_id
 * @return array
 * @since 1.0.0
 */
function rbfw_get_fee_data( $item_id ) {
	static $cache = array();
	if ( isset( $cache[ $item_id ] ) ) {
		return $cache[ $item_id ];
	}
	$fee_data           = get_post_meta( $item_id, 'rbfw_fee_data', true );
	$cache[ $item_id ]  = is_array( $fee_data ) ? $fee_data : array();
	return $cache[ $item_id ];
}

/**
 * Fee data honouring the per-item master switch.
 *
 * The "Fee Configuration Settings" toggle (rbfw_enable_fee_management) is the
 * master on/off for this item's fees. When it is off we must behave as if no
 * fees are configured — on the booking form, in the cart and during price
 * calculation — even though the rows stay stored so the admin keeps them when
 * toggling back on. Use this instead of reading rbfw_fee_data directly on any
 * front-end / pricing path; the admin editor still reads the raw meta so it can
 * display and re-save the configured rows.
 *
 * @param int $item_id
 * @return array Stored fee rows when enabled, empty array when disabled.
 * @since 1.0.0
 */
function rbfw_get_enabled_fee_data( $item_id ) {
	if ( 'on' !== get_post_meta( $item_id, 'rbfw_enable_fee_management', true ) ) {
		return array();
	}
	$fee_data = get_post_meta( $item_id, 'rbfw_fee_data', true );
	return is_array( $fee_data ) ? $fee_data : array();
}

/**
 * Whether the shop marked this stored fee row as Required.
 *
 * @param mixed $fee One row of rbfw_fee_data.
 * @return bool
 */
function rbfw_fee_is_required( $fee ) {
	return is_array( $fee ) && isset( $fee['priority'] ) && 'required' === (string) $fee['priority'];
}

/**
 * The fees a resort booking is charged, as label => 'yes'.
 *
 * Built from the item's stored fees, never from the posted rows alone: a fee marked
 * Required is always included, an optional one only when the customer ticked it. Posted
 * labels that match no stored fee are dropped. The booking form posts the rows as
 * rbfw_management_info[n][label|is_checked] (resort_info.php); leaving them out, or
 * unticking a required one, must not remove the fee from the price.
 *
 * @param int   $item_id     Rental item ID.
 * @param mixed $posted_rows Posted rbfw_management_info rows (already sanitized).
 * @return array<string,string>
 */
function rbfw_resort_selected_fees( $item_id, $posted_rows ) {
	$ticked = array();
	foreach ( (array) $posted_rows as $row ) {
		if ( is_array( $row ) && isset( $row['label'], $row['is_checked'] ) && is_scalar( $row['label'] ) && 'yes' === $row['is_checked'] ) {
			$ticked[ (string) $row['label'] ] = true;
		}
	}

	$selected = array();
	foreach ( rbfw_get_enabled_fee_data( $item_id ) as $fee ) {
		if ( ! is_array( $fee ) || ! isset( $fee['label'] ) || '' === (string) $fee['label'] ) {
			continue;
		}
		$label = (string) $fee['label'];
		// The posted label went through RBFW_Function::data_sanitize(); accept that form too.
		$posted_form = class_exists( 'RBFW_Function' ) ? RBFW_Function::data_sanitize( $label ) : $label;
		if ( rbfw_fee_is_required( $fee ) || isset( $ticked[ $label ] ) || isset( $ticked[ $posted_form ] ) ) {
			$selected[ $label ] = 'yes';
		}
	}

	return $selected;
}

/**
 * Get active fees for a specific item
 * @param int $item_id
 * @return array
 * @since 1.0.0
 */
function rbfw_get_active_fees( $item_id ) {
	$all_fees = rbfw_get_fee_data( $item_id );
	$active_fees = array();
	
	foreach ( $all_fees as $fee ) {
		if ( isset( $fee['status'] ) && $fee['status'] === 'active' ) {
			$active_fees[] = $fee;
		}
	}
	
	return $active_fees;
}

/**
 * Calculate fee amount based on base price and days
 * @param array $fee_data
 * @param float $base_price
 * @param int $days
 * @return float
 * @since 1.0.0
 */
function rbfw_calculate_fee_amount( $fee_data, $base_price, $days = 1 ) {
	if ( empty( $fee_data ) || ! isset( $fee_data['amount'] ) ) {
		return 0;
	}
	
	$amount = floatval( $fee_data['amount'] );
	$calculation_type = isset( $fee_data['calculation_type'] ) ? $fee_data['calculation_type'] : 'fixed';
	$frequency = isset( $fee_data['frequency'] ) ? $fee_data['frequency'] : 'one-time';
	
	// Calculate base amount based on calculation type
	if ( $calculation_type === 'percentage' ) {
		$calculated_amount = ( $base_price * $amount ) / 100;
	} else {
		$calculated_amount = $amount;
	}
	
	// Apply frequency multiplier
	switch ( $frequency ) {
		case 'per-day':
		case 'per-night':
			$final_amount = $calculated_amount * $days;
			break;
		case 'one-time':
		default:
			$final_amount = $calculated_amount;
			break;
	}
	
	return $final_amount;
}

/**
 * Calculate total fees for booking
 * @param int $item_id
 * @param float $base_price
 * @param int $days
 * @return array
 * @since 1.0.0
 */
function rbfw_calculate_total_fees( $item_id, $base_price, $days = 1 ) {
	$fees = rbfw_get_active_fees( $item_id );
	$fee_breakdown = array();
	$total_fees = 0;
	
	foreach ( $fees as $fee ) {
		$fee_amount = rbfw_calculate_fee_amount( $fee, $base_price, $days );
		$fee_breakdown[] = array(
			'label' => $fee['label'],
			'description' => isset( $fee['description'] ) ? $fee['description'] : '',
			'amount' => $fee_amount,
			'calculation_type' => $fee['calculation_type'],
			'frequency' => $fee['frequency'],
			'refundable' => isset( $fee['refundable'] ) ? $fee['refundable'] : 'no',
			'taxable' => isset( $fee['taxable'] ) ? $fee['taxable'] : 'no'
		);
		$total_fees += $fee_amount;
	}
	
	return array(
		'fees' => $fee_breakdown,
		'total_amount' => $total_fees
	);
}

/**
 * Get refundable fees
 * @param int $item_id
 * @return array
 * @since 1.0.0
 */
function rbfw_get_refundable_fees( $item_id ) {
	$active_fees = rbfw_get_active_fees( $item_id );
	$refundable_fees = array();
	
	foreach ( $active_fees as $fee ) {
		$refundable = isset( $fee['refundable'] ) ? $fee['refundable'] : 'no';
		if ( $refundable === 'yes' ) {
			$refundable_fees[] = $fee;
		}
	}
	
	return $refundable_fees;
}

/**
 * Get taxable fees
 * @param int $item_id
 * @return array
 * @since 1.0.0
 */
function rbfw_get_taxable_fees( $item_id ) {
	$active_fees = rbfw_get_active_fees( $item_id );
	$taxable_fees = array();
	
	foreach ( $active_fees as $fee ) {
		$taxable = isset( $fee['taxable'] ) ? $fee['taxable'] : 'no';
		if ( $taxable === 'yes' ) {
			$taxable_fees[] = $fee;
		}
	}
	
	return $taxable_fees;
}

/**
 * Display fees in checkout/booking summary
 * @param int $item_id
 * @param float $base_price
 * @param int $days
 * @return string
 * @since 1.0.0
 */
function rbfw_display_fee_summary( $item_id, $base_price, $days = 1 ) {
	$fee_calculation = rbfw_calculate_total_fees( $item_id, $base_price, $days );
	
	if ( empty( $fee_calculation['fees'] ) ) {
		return '';
	}
	
	ob_start();
	?>
	<div class="rbfw-fee-summary">
		<h4><?php echo esc_html__( 'Additional Fees', 'booking-and-rental-manager-for-woocommerce' ); ?></h4>
		<div class="rbfw-fee-items">
			<?php foreach ( $fee_calculation['fees'] as $fee ) : ?>
				<div class="rbfw-fee-item">
					<span class="rbfw-fee-label"><?php echo esc_html( $fee['label'] ); ?></span>
					<?php if ( ! empty( $fee['description'] ) ) : ?>
						<span class="rbfw-fee-description"><?php echo esc_html( $fee['description'] ); ?></span>
					<?php endif; ?>
					<span class="rbfw-fee-amount"><?php echo wc_price( $fee['amount'] ); ?></span>
					<?php if ( $fee['refundable'] === 'yes' ) : ?>
						<span class="rbfw-fee-refundable"><?php echo esc_html__( '(Refundable)', 'booking-and-rental-manager-for-woocommerce' ); ?></span>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
		<div class="rbfw-fee-total">
			<strong><?php echo esc_html__( 'Total Additional Fees: ', 'booking-and-rental-manager-for-woocommerce' ); ?><?php echo wc_price( $fee_calculation['total_amount'] ); ?></strong>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Add fees to WooCommerce cart
 * @param array $cart_item_data
 * @param int $product_id
 * @param int $variation_id
 * @return array
 * @since 1.0.0
 */
function rbfw_add_fees_to_cart_item( $cart_item_data, $product_id, $variation_id = 0 ) {
	// Get rental item ID (might be different from product ID)
	$item_id = $product_id; // This might need adjustment based on your plugin structure
	
	// Get booking details from cart item data or session
	$base_price = isset( $cart_item_data['rbfw_price'] ) ? $cart_item_data['rbfw_price'] : 0;
	$days = isset( $cart_item_data['rbfw_rental_days'] ) ? $cart_item_data['rbfw_rental_days'] : 1;
	
	// Calculate fees for all active fees
	$fee_calculation = rbfw_calculate_total_fees( $item_id, $base_price, $days );
	
	if ( ! empty( $fee_calculation['fees'] ) ) {
		$cart_item_data['rbfw_fees'] = $fee_calculation['fees'];
		$cart_item_data['rbfw_total_fees'] = $fee_calculation['total_amount'];
	}
	
	return $cart_item_data;
}

/**
 * Apply fees to WooCommerce product price
 * @param float $price
 * @param object $cart_item
 * @param string $cart_item_key
 * @return float
 * @since 1.0.0
 */
function rbfw_apply_fees_to_price( $price, $cart_item, $cart_item_key ) {
	if ( isset( $cart_item['rbfw_total_fees'] ) && $cart_item['rbfw_total_fees'] > 0 ) {
		return $price + $cart_item['rbfw_total_fees'];
	}
	
	return $price;
}

/**
 * Save fee information to order meta
 *
 * Runs on woocommerce_checkout_create_order_line_item, which both the classic
 * and the block (Store API) checkout fire. The deprecated
 * woocommerce_add_order_item_meta hook passes only 3 arguments, so the old
 * 4-argument callback fatally errored whenever the order was saved.
 *
 * @param WC_Order_Item_Product $item
 * @param string $cart_item_key
 * @param array $cart_item
 * @param WC_Order $order
 * @since 1.0.0
 */
function rbfw_save_fees_to_order( $item, $cart_item_key, $cart_item, $order ) {
	if ( isset( $cart_item['rbfw_fees'] ) ) {
		$item->add_meta_data( '_rbfw_fees', $cart_item['rbfw_fees'], true );
		$item->add_meta_data( '_rbfw_total_fees', $cart_item['rbfw_total_fees'] ?? 0, true );
	}
}

/*
 * rbfw_add_fees_to_cart_item(), rbfw_apply_fees_to_price() and rbfw_save_fees_to_order()
 * are no longer hooked. They read the WooCommerce product ID as the rental item ID (the
 * rental is linked to a separate hidden product, which carries no fee rows) and only
 * changed the displayed cart price, never the totals. Fees are charged by the cart builder
 * (RBFW_Woocommerce::rbfw_add_cart_item_func()), which puts them in the line price for
 * every item type. The functions stay defined for any code that calls them directly.
 */