<?php
/*
* Author 	:	MagePeople Team
* Copyright	: 	mage-people.com
* Developer :   Ariful
* Version	:	1.0.0
*/

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_filter( 'rbfw_settings_sec_reg', 'rbfw_admin_settings_sec_reg_basic', 9 );
function rbfw_admin_settings_sec_reg_basic( $default_sec ) {
	$sections = array(
		array(
			'id'    => 'rbfw_basic_gen_settings',
			'title' => '<i class="fas fa-screwdriver-wrench"></i>'.__( 'General Settings', 'booking-and-rental-manager-for-woocommerce' )
		),
		array(
			'id'    => 'rbfw_basic_style_settings',
			'title' => '<i class="fas fa-palette"></i>'.esc_html__( 'Style Settings', 'booking-and-rental-manager-for-woocommerce' )
		),
		array(
			'id'    => 'rbfw_global_off_dates_settings',
			'title' => '<i class="fa-regular fa-calendar-xmark"></i>' . esc_html__( 'Global Off Dates', 'booking-and-rental-manager-for-woocommerce' ),
		),
		array(
			'id'    => 'rbfw_extra_service_tools_settings',
			'title' => '<i class="fas fa-star"></i>' . esc_html__( 'Extra Services Cleanup', 'booking-and-rental-manager-for-woocommerce' ),
		),
        array(
            'id'    => 'rbfw_custom_style_settings',
            'title' => '<i class="fas fa-palette"></i>'.esc_html__( 'Custom CSS', 'booking-and-rental-manager-for-woocommerce' )
        ),




		array(
			'id'    => 'rbfw_basic_payment_settings',
			'title' => '<i class="fas fa-money-check-dollar"></i>'.esc_html__( 'Checkout Page', 'booking-and-rental-manager-for-woocommerce' )
		),
	);

	return array_merge( $default_sec, $sections );
}


add_filter( 'rbfw_settings_sec_fields', 'rbfw_settings_sec_fields_basic', 9 );
function rbfw_settings_sec_fields_basic( $default_fields ) {
	$settings_fields = array(

		'rbfw_basic_gen_settings' => array(
			array(
				'name' => 'rbfw_gutenburg_switch',
				'label' => esc_html__( 'On/Off Gutenburg', 'booking-and-rental-manager-for-woocommerce' ),
				'desc' => esc_html__( 'Enable/Disable gutenburg editor.', 'booking-and-rental-manager-for-woocommerce' ),
				'type' => 'select',
				'default' => 'off',
				'options' => array(
					'on' => 'On',
					'off'  => 'Off'
				)
			),
			array(
				'name'    => 'rbfw_rent_label',
				'label'   => esc_html__( 'CPT Label', 'booking-and-rental-manager-for-woocommerce' ),
				'desc'    => esc_html__( 'If you want to change the for rent custom post type label in the dashboard menu you can change here.', 'booking-and-rental-manager-for-woocommerce' ),
				'type'    => 'text',
				'default' => 'Rent'
			),
			array(
				'name'    => 'rbfw_rent_slug',
				'label'   => esc_html__( 'CPT Slug', 'booking-and-rental-manager-for-woocommerce' ),
				'desc'    => esc_html__( 'Please enter the slug name for rent custom post type. Remember after change this slug you need to flush permalink, Just go to Settings->Permalink hit the Save Settings button', 'booking-and-rental-manager-for-woocommerce' ),
				'type'    => 'text',
				'default' => 'rent'
			),
			array(
				'name'    => 'rbfw_rent_icon',
				'label'   => esc_html__( 'CPT Icon', 'booking-and-rental-manager-for-woocommerce' ),
				'desc'    => esc_html__( 'Please enter the icon class name for rent custom post type. Example: dashicons-list-view.', 'booking-and-rental-manager-for-woocommerce' ).' Find Icons: <a href="https://developer.wordpress.org/resource/dashicons/">Dashicons</a>',
				'type'    => 'text',
				'default' => 'dashicons-clipboard'
			),

			array(
				'name'    => 'rbfw_thankyou_page',
				'label'   => esc_html__( 'Thank You Page', 'booking-and-rental-manager-for-woocommerce' ),
				'desc'    => esc_html__( 'It will work when the mage payment system is enabled.', 'booking-and-rental-manager-for-woocommerce' ),
				'type'    => 'generatepage',
				'default' => '',
				'options' => rbfw_get_pages_arr()
			),
			array(
				'name'    => 'rbfw_search_page',
				'label'   => esc_html__( 'Search Page', 'booking-and-rental-manager-for-woocommerce' ),
				'desc'    => esc_html__( 'The filter form result will display on search result page.', 'booking-and-rental-manager-for-woocommerce' ),
				'type'    => 'generatepage',
				'default' => '',
				'options' => rbfw_get_pages_arr()
			),
            array(
                'name' => 'rbfw_count_extra_day_enable',
                'label' => esc_html__( 'Count Extra Day Enable', 'booking-and-rental-manager-for-woocommerce' ),
                'desc' => esc_html__( "If you don't want the extra day to count as a return day, then off it.", 'booking-and-rental-manager-for-woocommerce' ),
                'type' => 'select',
                'default' => 'on',
                'options' => array(
                    'on' => 'On',
                    'off'  => 'Off'
                )
            ),
            array(
                'name' => 'rbfw_calendar_day_mode',
                'label' => esc_html__( 'Booking Calendar Days', 'booking-and-rental-manager-for-woocommerce' ),
                'desc' => esc_html__( "What each day shows on the Booking Calendar. Chips name the customer and flag deliveries; Count only shows the previous 'View Details (n)' badge.", 'booking-and-rental-manager-for-woocommerce' ),
                'type' => 'select',
                'default' => 'chips',
                'options' => array(
                    'chips' => esc_html__( 'Customer names + delivery', 'booking-and-rental-manager-for-woocommerce' ),
                    'count' => esc_html__( 'Count only', 'booking-and-rental-manager-for-woocommerce' ),
                )
            ),
            array(
                'name' => 'rbfw_pricing_info_display',
                'label' => esc_html__( 'Pricing Info Display', 'booking-and-rental-manager-for-woocommerce' ),
                'desc' => esc_html__( "If you want to display pricing info, then yes it.", 'booking-and-rental-manager-for-woocommerce' ),
                'type' => 'select',
                'default' => 'no',
                'options' => array(
                    'yes' => 'Yes',
                    'no'  => 'No'
                )
            ),

            array(
                'name' => 'rbfw_real_time_availability_display',
                'label' => esc_html__( 'Real-time availability and Instant confirmation Display', 'booking-and-rental-manager-for-woocommerce' ),
                'desc' => esc_html__( "If you want to display Real-time availability and Instant confirmation, then yes it.", 'booking-and-rental-manager-for-woocommerce' ),
                'type' => 'select',
                'default' => 'yes',
                'options' => array(
                    'yes' => 'Yes',
                    'no'  => 'No'
                )
            ),

            array(
                'name' => 'want_loco_translate',
                'label' => esc_html__( 'Want to use loco translate', 'booking-and-rental-manager-for-woocommerce' ),
                'desc' => esc_html__( "If you want to change translation by using loco translate then yes it.", 'booking-and-rental-manager-for-woocommerce' ),
                'type' => 'select',
                'default' => 'no',
                'options' => array(
                    'yes' => 'Yes',
                    'no'  => 'No'
                )
            ),

            array(
                'name' => 'today_booking_enable',
                'label' => esc_html__( 'Same day booking enable', 'booking-and-rental-manager-for-woocommerce' ),
                'desc' => esc_html__( "If you want to enable same day booking, then yes it.", 'booking-and-rental-manager-for-woocommerce' ),
                'type' => 'select',
                'default' => 'no',
                'options' => array(
                    'yes' => 'Yes',
                    'no'  => 'No'
                )
            ),

            array(
                'name'              => 'today_booking_cutoff_time',
                'label'             => esc_html__( 'Same day booking cutoff time', 'booking-and-rental-manager-for-woocommerce' ),
                'desc'              => esc_html__( 'Optional. 24-hour time from 00:01 to 23:59 (HH:MM), e.g. 12:30. After this time (site timezone) today is no longer bookable and the earliest pickup is tomorrow. Leave empty to allow same day booking all day. Works only when same day booking is enabled; to never allow today, set same day booking to No.', 'booking-and-rental-manager-for-woocommerce' ),
                'type'              => 'text',
                'default'           => '',
                'maxlength'         => 5,
                'sanitize_callback' => 'rbfw_sanitize_cutoff_time',
            ),

            array(
                'name'    => 'inventory_managed_order_status',
                'label'   => __( 'Inventory Managed Order Status', 'booking-and-rental-manager-for-woocommerce' ),
                'desc'    => __( 'Pending, On Hold, Processing and Completed orders reserve inventory to prevent duplicate bookings.', 'booking-and-rental-manager-for-woocommerce' ),
                'type'    => 'multicheck',
                'default' => array( 'processing' => 'processing', 'completed' => 'completed' ),
                'options' => array(
                    'on-hold'    => 'On Hold',
                    'pending'    => 'Pending',
                    'processing' => 'Processing',
                    'completed'  => 'Completed'
                    // 'cancelled'     => 'Cancelled'
                )
            ),

            array(
                'name' => 'rbfw_allow_duplicate_rental_cart_item',
                'label' => esc_html__( 'Allow duplicate rental item in cart', 'booking-and-rental-manager-for-woocommerce' ),
                'desc' => esc_html__( 'If Yes, the same rental product can be added multiple times (for different variations/configurations). If No, it will work as sold individually.', 'booking-and-rental-manager-for-woocommerce' ),
                'type' => 'select',
                'default' => 'no',
                'options' => array(
                    'yes' => 'Yes',
                    'no'  => 'No'
                )
            ),




            array(
                'name' => 'rbfw_mi_shared_inventory',
                'label' => esc_html__( 'Multiple Items shared inventory', 'booking-and-rental-manager-for-woocommerce' ),
                'desc' => esc_html__( "Let a Multiple Items rental draw its stock from an existing rental item instead of a private counter. When a row is linked, both the individual rental and every package that includes it share one pool for the selected date and time. Rows left on their own inventory are unaffected.", 'booking-and-rental-manager-for-woocommerce' ),
                'type' => 'select',
                'default' => 'yes',
                'options' => array(
                    'yes' => 'Yes',
                    'no'  => 'No'
                )
            ),

            array(
                'name' => 'inventory_based_on_return',
                'label' => esc_html__( 'Inventory manage based on return', 'booking-and-rental-manager-for-woocommerce' ),
                'desc' => esc_html__( "If you want to inventory manage based on return, then yes it.", 'booking-and-rental-manager-for-woocommerce' ),
                'type' => 'select',
                'default' => 'no',
                'options' => array(
                    'yes' => 'Yes',
                    'no'  => 'No'
                )
            ),

            array(
                'name' => 'rbfw_calendar_remaining_stock',
                'label' => esc_html__( 'Show remaining stock on calendar', 'booking-and-rental-manager-for-woocommerce' ),
                'desc' => esc_html__( 'Show how many units are still available under each date of the booking calendar (for example "3 left"). Multiple Day: units left that day (with the time picker on, units free the whole day). Single Day / Appointment: all options added up. Resort: rooms left that night. Multiple Items: the item that runs out first. A day with free hours but no unit free all day is drawn split, half greyed.', 'booking-and-rental-manager-for-woocommerce' ),
                'type' => 'select',
                'default' => 'no',
                'options' => array(
                    'yes' => 'Yes',
                    'no'  => 'No'
                )
            ),

            array(
                'name' => 'rbfw_share_section_enable',
                'label' => esc_html__( 'Enable Share Section', 'booking-and-rental-manager-for-woocommerce' ),
                'desc' => esc_html__( "If you want to display the social media share section on rental item pages, then enable it.", 'booking-and-rental-manager-for-woocommerce' ),
                'type' => 'select',
                'default' => 'yes',
                'options' => array(
                    'yes' => 'Yes',
                    'no'  => 'No'
                )
            ),

            array(
                'name'    => 'rbfw_share_platforms',
                'label'   => esc_html__( 'Share Platforms', 'booking-and-rental-manager-for-woocommerce' ),
                'desc'    => esc_html__( 'Select which social platforms appear in the Share section on single rental pages.', 'booking-and-rental-manager-for-woocommerce' ),
                'type'    => 'multicheck',
                'default' => array(
                    'facebook'  => 'facebook',
                    'twitter'   => 'twitter',
                    'pinterest' => 'pinterest',
                    'linkedin'  => 'linkedin',
                ),
                'options' => array(
                    'facebook'  => esc_html__( 'Facebook', 'booking-and-rental-manager-for-woocommerce' ),
                    'twitter'   => esc_html__( 'X (Twitter)', 'booking-and-rental-manager-for-woocommerce' ),
                    'pinterest' => esc_html__( 'Pinterest', 'booking-and-rental-manager-for-woocommerce' ),
                    'linkedin'  => esc_html__( 'LinkedIn', 'booking-and-rental-manager-for-woocommerce' ),
                    'whatsapp'  => esc_html__( 'WhatsApp', 'booking-and-rental-manager-for-woocommerce' ),
                ),
            ),

            array(
                'name' => 'pricing_display_for_listing',
                'label' => esc_html__( 'Pricing display for listing', 'booking-and-rental-manager-for-woocommerce' ),
                'desc' => esc_html__( "Pricing display for listing.", 'booking-and-rental-manager-for-woocommerce' ),
                'type' => 'select',
                'default' => 'hourly',
                'options' => array(
                    'hourly' => 'Hourly',
                    'daily'  => 'Daily',
                    'weekly'  => 'Weekly',
                    'monthly'  => 'Monthly'
                )
            ),

        ),



		'rbfw_basic_style_settings' => array(
			array(
				'name'    => 'rbfw_rent_list_base_color',
				'label'   => esc_html__( 'Rent List Primary Color', 'booking-and-rental-manager-for-woocommerce' ),
				'desc'    => esc_html__( 'Select Rent List Primary Color', 'booking-and-rental-manager-for-woocommerce' ),
				'type'    => 'color',
				'default' => '#ff3726'
			),
			array(
				'name'    => 'rbfw_single_page_base_color_4',
				'label'   => esc_html__( 'Rent List Secondary Color', 'booking-and-rental-manager-for-woocommerce' ),
				'desc'    => esc_html__( 'Select Rent List Page Secondary Color', 'booking-and-rental-manager-for-woocommerce' ),
				'type'    => 'color',
				'default' => '#000000'
			),
			array(
				'name'    => 'rbfw_single_page_base_color_5',
				'label'   => esc_html__( 'Rent Booking Page Primary Color', 'booking-and-rental-manager-for-woocommerce' ),
				'desc'    => esc_html__( 'Select Booking Page Primary Color', 'booking-and-rental-manager-for-woocommerce' ),
				'type'    => 'color',
				'default' => '#ff3726'
			),
			array(
				'name'    => 'rbfw_single_page_secondary_color',
				'label'   => esc_html__( 'Rent Booking Page Secondary Color', 'booking-and-rental-manager-for-woocommerce' ),
				'desc'    => esc_html__( 'Select Booking Page Secondary Color', 'booking-and-rental-manager-for-woocommerce' ),
				'type'    => 'color',
				'default' => '#333'
			),
			array(
				'name'    => 'rbfw_booking_form_bg_color',
				'label'   => esc_html__( 'Rent Booking Page Form Background Color', 'booking-and-rental-manager-for-woocommerce' ),
				'desc'    => esc_html__( 'Select Booking Page Form Background Color', 'booking-and-rental-manager-for-woocommerce' ),
				'type'    => 'color',
				'default' => '#ddd'
			),
			array(
				'name'    => 'rbfw_single_page_base_color_1',
				'label'   => esc_html__( 'Single Page Base Color-1', 'booking-and-rental-manager-for-woocommerce' ),
				'desc'    => esc_html__( 'Select Single Page Base Color-1', 'booking-and-rental-manager-for-woocommerce' ),
				'type'    => 'color',
				'default' => '#ffcd00'
			),
			array(
				'name'    => 'rbfw_single_page_base_color_2',
				'label'   => esc_html__( 'Single Page Base Color-2', 'booking-and-rental-manager-for-woocommerce' ),
				'desc'    => esc_html__( 'Select Single Page Base Color-2', 'booking-and-rental-manager-for-woocommerce' ),
				'type'    => 'color',
				'default' => '#074836'
			),
			array(
				'name'    => 'rbfw_single_page_base_color_3',
				'label'   => esc_html__( 'Single Page Base Color-3', 'booking-and-rental-manager-for-woocommerce' ),
				'desc'    => esc_html__( 'Select Single Page Base Color-3', 'booking-and-rental-manager-for-woocommerce' ),
				'type'    => 'color',
				'default' => '#6F1E51'
			),


			array(
				'name'    => 'rbfw_single_page_base_color_6',
				'label'   => esc_html__( 'Single Page Base Color-6', 'booking-and-rental-manager-for-woocommerce' ),
				'desc'    => esc_html__( 'Select Single Page Base Color-6', 'booking-and-rental-manager-for-woocommerce' ),
				'type'    => 'color',
				'default' => '#1ABC9C'
			),

		),
		'rbfw_global_off_dates_settings' => array(
			array(
				'name'              => 'ranges',
				'label'             => esc_html__( 'Unavailable Date Ranges', 'booking-and-rental-manager-for-woocommerce' ),
				'desc'              => esc_html__( 'These dates are unavailable for every rental item. The website and all rental pages remain online.', 'booking-and-rental-manager-for-woocommerce' ),
				'type'              => 'text',
				'callback'          => 'rbfw_render_global_off_date_ranges',
				'sanitize_callback' => 'rbfw_sanitize_global_off_date_ranges',
				'default'           => array(),
			),
		),
		'rbfw_extra_service_tools_settings' => array(
			array(
				'name'     => 'rbfw_extra_service_cleanup_tool',
				'label'    => esc_html__( 'Global Extra Services Cleanup', 'booking-and-rental-manager-for-woocommerce' ),
				'desc'     => esc_html__( 'View and bulk-remove Extra Services across all rental items in both Classic and Modern editors.', 'booking-and-rental-manager-for-woocommerce' ),
				'type'     => 'text',
				'callback' => 'rbfw_render_extra_service_cleanup_tool',
				'default'  => '',
			),
		),
        'rbfw_custom_style_settings' => array(
            array(
                'name'    => 'rbfw_custom_css',
                'label'   => esc_html__( 'Write Your Custom CSS Code Here', 'booking-and-rental-manager-for-woocommerce' ),
                'type'    => 'textarea',
            ),
        )

	);

	return apply_filters('rbfw_settings_field', $settings_fields );
}

/**
 * Validate the repeatable global closure ranges before Settings API storage.
 *
 * @param mixed $ranges Submitted rows.
 * @return array<int,array{from_date:string,to_date:string}>
 */
function rbfw_sanitize_global_off_date_ranges( $ranges ) {
	$clean = array();
	$seen  = array();

	foreach ( is_array( $ranges ) ? $ranges : array() as $range ) {
		if ( ! is_array( $range ) ) {
			continue;
		}

		$from = isset( $range['from_date'] ) ? sanitize_text_field( wp_unslash( $range['from_date'] ) ) : '';
		$to   = isset( $range['to_date'] ) ? sanitize_text_field( wp_unslash( $range['to_date'] ) ) : '';
		$from = rbfw_validate_global_off_date_value( $from );
		$to   = rbfw_validate_global_off_date_value( $to );

		if ( '' === $from || '' === $to ) {
			continue;
		}
		if ( $from > $to ) {
			$temp = $from;
			$from = $to;
			$to   = $temp;
		}

		$key = $from . '|' . $to;
		if ( isset( $seen[ $key ] ) ) {
			continue;
		}

		$seen[ $key ] = true;
		$clean[]      = array(
			'from_date' => $from,
			'to_date'   => $to,
		);
	}

	return $clean;
}

/**
 * Accept only real ISO calendar dates.
 *
 * @param string $value Candidate date.
 * @return string
 */
function rbfw_validate_global_off_date_value( $value ) {
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
		return '';
	}

	$date   = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );
	$errors = DateTimeImmutable::getLastErrors();
	if ( ! $date || ( is_array( $errors ) && ( $errors['warning_count'] || $errors['error_count'] ) ) ) {
		return '';
	}

	return $date->format( 'Y-m-d' ) === $value ? $value : '';
}

/**
 * Render repeatable start/end controls on the Global Off Dates settings tab.
 *
 * @param array $args Settings API field arguments.
 * @return void
 */
function rbfw_render_global_off_date_ranges( $args ) {
	$options = get_option( $args['section'], array() );
	$ranges  = isset( $options[ $args['id'] ] ) && is_array( $options[ $args['id'] ] ) ? $options[ $args['id'] ] : array();
	if ( empty( $ranges ) ) {
		$ranges[] = array( 'from_date' => '', 'to_date' => '' );
	}
	?>
	<div class="rbfw-global-off-dates" data-section="<?php echo esc_attr( $args['section'] ); ?>" data-field="<?php echo esc_attr( $args['id'] ); ?>">
		<div class="rbfw-global-off-dates__rows">
			<?php foreach ( $ranges as $index => $range ) : ?>
				<div class="rbfw-global-off-dates__row">
					<label>
						<span><?php esc_html_e( 'Start Date', 'booking-and-rental-manager-for-woocommerce' ); ?></span>
						<input type="date" name="<?php echo esc_attr( $args['section'] ); ?>[<?php echo esc_attr( $args['id'] ); ?>][<?php echo esc_attr( $index ); ?>][from_date]" value="<?php echo esc_attr( isset( $range['from_date'] ) ? $range['from_date'] : '' ); ?>">
					</label>
					<label>
						<span><?php esc_html_e( 'End Date', 'booking-and-rental-manager-for-woocommerce' ); ?></span>
						<input type="date" name="<?php echo esc_attr( $args['section'] ); ?>[<?php echo esc_attr( $args['id'] ); ?>][<?php echo esc_attr( $index ); ?>][to_date]" value="<?php echo esc_attr( isset( $range['to_date'] ) ? $range['to_date'] : '' ); ?>">
					</label>
					<button type="button" class="button rbfw-global-off-dates__remove"><?php esc_html_e( 'Remove', 'booking-and-rental-manager-for-woocommerce' ); ?></button>
				</div>
			<?php endforeach; ?>
		</div>
		<button type="button" class="button rbfw-global-off-dates__add"><?php esc_html_e( 'Add Another Range', 'booking-and-rental-manager-for-woocommerce' ); ?></button>
		<p class="description"><?php echo esc_html( $args['desc'] ); ?></p>
	</div>
	<style>
		.rbfw-global-off-dates__row{display:flex;align-items:flex-end;gap:12px;margin:0 0 12px}.rbfw-global-off-dates__row label{display:flex;flex-direction:column;gap:4px}.rbfw-global-off-dates__remove{margin-bottom:1px!important}@media(max-width:782px){.rbfw-global-off-dates__row{align-items:stretch;flex-direction:column}.rbfw-global-off-dates__remove{align-self:flex-start}}
	</style>
	<script>
		jQuery(function($){
			$('.rbfw-global-off-dates').each(function(){
				var $wrap=$(this),$rows=$wrap.find('.rbfw-global-off-dates__rows'),nextIndex=$rows.children().length;
				$wrap.on('click','.rbfw-global-off-dates__add',function(){
					var index=nextIndex++,section=$wrap.data('section'),field=$wrap.data('field');
					var $row=$rows.children().first().clone();
					$row.find('input').val('').each(function(){
						var key=$(this).attr('name').indexOf('[from_date]')!==-1?'from_date':'to_date';
						$(this).attr('name',section+'['+field+']['+index+']['+key+']');
					});
					$rows.append($row);
				});
				$wrap.on('click','.rbfw-global-off-dates__remove',function(){
					var $row=$(this).closest('.rbfw-global-off-dates__row');
					if($rows.children().length>1){$row.remove();}else{$row.find('input').val('');}
				});
			});
		});
	</script>
	<?php
}


// For license Page
add_filter( 'rbfw_settings_sec_reg', 'rbfw_license_settings_sec', 100 );
if (!function_exists('rbfw_license_settings_sec')) {
	function rbfw_license_settings_sec( $default_sec ) {
		$sections = array(
			array(
				'id'    => 'rbfw_license_settings',
				'title' => '<i class="fa-solid fa-address-card"></i>' . __( 'License', 'booking-and-rental-manager-for-woocommerce' )
			),
		);
		return array_merge( $default_sec, $sections );
	}
}

add_action('wsa_form_bottom_rbfw_license_settings', 'rbfw_licensing_landing_page', 5);
if (!function_exists('rbfw_licensing_landing_page')) {
function rbfw_licensing_landing_page($form) {
    ?>
    <div class='mep-licensing-page'>
        <h3><?php esc_html_e( 'Booking and Rental Manager Licensing', 'booking-and-rental-manager-for-woocommerce' ); ?></h3>
        <p><?php esc_html_e( 'Thanks you for using our Booking and Rental Manager plugin. This plugin is free and no license is required. We have some additional addons to enhance features of this plugin functionality. If you have any addon you need to enter a valid license for that plugin below.', 'booking-and-rental-manager-for-woocommerce' ); ?></p>

        <div class="mep_licensae_info"></div>
        <table class='wp-list-table widefat striped posts mep-licensing-table'>
            <thead>
            <tr>
                <th><?php esc_html_e( 'Plugin Name', 'booking-and-rental-manager-for-woocommerce' ); ?></th>
                <th width=10%><?php esc_html_e( 'Order No', 'booking-and-rental-manager-for-woocommerce' ); ?></th>
                <th width=15%><?php esc_html_e( 'Expire on', 'booking-and-rental-manager-for-woocommerce' ); ?></th>
                <th width=30%><?php esc_html_e( 'License Key', 'booking-and-rental-manager-for-woocommerce' ); ?></th>
                <th width=10%><?php esc_html_e( 'Status', 'booking-and-rental-manager-for-woocommerce' ); ?></th>
                <th width=10%><?php esc_html_e( 'Action', 'booking-and-rental-manager-for-woocommerce' ); ?></th>
            </tr>
            </thead>
            <tbody>
            <?php do_action('rbfw_license_page_addon_list'); ?>
            </tbody>
        </table>
    </div>
    <?php
}
}

if (!function_exists('mep_license_expire_date')) {
    function mep_license_expire_date($date) {
        if (empty($date) || $date == 'lifetime') {
            echo esc_html($date);
        } else {
            if (strtotime(current_time('Y-m-d H:i')) < strtotime(date('Y-m-d H:i', strtotime($date)))) {
                echo rbfw_get_datetime($date, 'date-time-text');
            } else {
                esc_html_e('Expired', 'booking-and-rental-manager-for-woocommerce');
            }
        }
    }
}


// Removing functions from license hook
add_action('plugins_loaded', 'rbfw_remove_rbfw_license_action', 110);
function rbfw_remove_rbfw_license_action() {
    remove_action('wsa_form_bottom_rbfw_license_settings', 'rbfw_licensing_page', 5);
	remove_action( 'rbfw_settings_sec_reg', 'rbfw_free_settings_sec', 100 );
	remove_action( 'rbfw_settings_sec_reg', 'rbfw_freeb_settings_sec', 100 );
}

if ( ! function_exists( 'rbfw_render_extra_service_cleanup_tool' ) ) {
	/**
	 * Render the Global Extra Services Cleanup UI inside Rent -> Settings.
	 */
	function rbfw_render_extra_service_cleanup_tool() {
		$counts = class_exists( 'RBFW_Extra_Service' ) ? RBFW_Extra_Service::get_global_extra_service_counts() : array();
		$nonce  = wp_create_nonce( 'rbfw_bulk_remove_extra_services_action' );
		?>
		<div id="rbfw-extra-service-cleanup-wrap" data-nonce="<?php echo esc_attr( $nonce ); ?>">
			<?php if ( has_filter( 'rbfw_extra_service_arr_save' ) ) : ?>
				<div class="notice notice-warning inline" style="margin: 0 0 12px;">
					<p><?php esc_html_e( 'Notice: an external snippet or plugin is currently hooked into rbfw_extra_service_arr_save. If Extra Services reappear when saving an item, disable that snippet (e.g. in WPCode or your theme functions.php).', 'booking-and-rental-manager-for-woocommerce' ); ?></p>
				</div>
			<?php endif; ?>
			<div id="rbfw-es-cleanup-status" style="display:none; margin: 0 0 12px;" class="notice inline"><p></p></div>
			<div id="rbfw-es-cleanup-list">
				<?php if ( empty( $counts ) ) : ?>
					<p class="description"><?php esc_html_e( 'No Extra Services are currently stored on any rental items.', 'booking-and-rental-manager-for-woocommerce' ); ?></p>
				<?php else : ?>
					<table class="widefat striped" style="max-width: 640px; margin-bottom: 12px;">
						<thead>
							<tr>
								<th style="width: 32px;"><input type="checkbox" id="rbfw-es-select-all" /></th>
								<th><?php esc_html_e( 'Extra Service Name', 'booking-and-rental-manager-for-woocommerce' ); ?></th>
								<th style="width: 140px;"><?php esc_html_e( 'Products Using It', 'booking-and-rental-manager-for-woocommerce' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $counts as $name => $count ) : ?>
								<tr>
									<td><input type="checkbox" class="rbfw-es-cleanup-cb" value="<?php echo esc_attr( $name ); ?>" /></td>
									<td><strong><?php echo esc_html( $name ); ?></strong></td>
									<td><?php echo esc_html( (string) $count ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<p style="display: flex; gap: 8px; flex-wrap: wrap;">
						<button type="button" class="button button-primary" id="rbfw-es-remove-selected"><?php esc_html_e( 'Remove Selected from All Products', 'booking-and-rental-manager-for-woocommerce' ); ?></button>
						<button type="button" class="button button-secondary" id="rbfw-es-remove-all"><?php esc_html_e( 'Remove All Extra Services', 'booking-and-rental-manager-for-woocommerce' ); ?></button>
					</p>
				<?php endif; ?>
			</div>
		</div>
		<script>
		(function($) {
			var $wrap = $('#rbfw-extra-service-cleanup-wrap');
			if (!$wrap.length) return;

			function showStatus(msg, ok) {
				var $st = $('#rbfw-es-cleanup-status');
				$st.removeClass('notice-success notice-error').addClass(ok ? 'notice-success' : 'notice-error').show().find('p').text(msg);
			}

			function renderList(counts) {
				var keys = Object.keys(counts || {});
				var $list = $('#rbfw-es-cleanup-list').empty();
				if (!keys.length) {
					$list.append($('<p class="description"></p>').text('<?php echo esc_js( __( 'No Extra Services are currently stored on any rental items.', 'booking-and-rental-manager-for-woocommerce' ) ); ?>'));
					return;
				}
				var $table = $('<table class="widefat striped" style="max-width:640px;margin-bottom:12px;"><thead><tr><th style="width:32px;"><input type="checkbox" id="rbfw-es-select-all" /></th><th><?php echo esc_js( __( 'Extra Service Name', 'booking-and-rental-manager-for-woocommerce' ) ); ?></th><th style="width:140px;"><?php echo esc_js( __( 'Products Using It', 'booking-and-rental-manager-for-woocommerce' ) ); ?></th></tr></thead><tbody></tbody></table>');
				var $tbody = $table.find('tbody');
				keys.forEach(function(name) {
					var $tr = $('<tr></tr>');
					$tr.append($('<td></td>').append($('<input type="checkbox" class="rbfw-es-cleanup-cb" />').val(name)));
					$tr.append($('<td></td>').append($('<strong></strong>').text(name)));
					$tr.append($('<td></td>').text(counts[name]));
					$tbody.append($tr);
				});
				$list.append($table);
				$list.append('<p style="display:flex;gap:8px;flex-wrap:wrap;"><button type="button" class="button button-primary" id="rbfw-es-remove-selected"><?php echo esc_js( __( 'Remove Selected from All Products', 'booking-and-rental-manager-for-woocommerce' ) ); ?></button><button type="button" class="button button-secondary" id="rbfw-es-remove-all"><?php echo esc_js( __( 'Remove All Extra Services', 'booking-and-rental-manager-for-woocommerce' ) ); ?></button></p>');
			}

			$wrap.on('change', '#rbfw-es-select-all', function() {
				$wrap.find('.rbfw-es-cleanup-cb').prop('checked', this.checked);
			});

			function runCleanup(mode, names) {
				$.post(ajaxurl, {
					action: 'rbfw_bulk_remove_extra_services',
					nonce: $wrap.data('nonce'),
					mode: mode,
					names: names
				}, function(res) {
					if (res && res.success) {
						showStatus(res.data.message, true);
						renderList(res.data.counts);
					} else {
						showStatus((res && res.data && res.data.message) ? res.data.message : 'Error', false);
					}
				}).fail(function(xhr) {
					var msg = (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) ? xhr.responseJSON.data.message : 'Request failed';
					showStatus(msg, false);
				});
			}

			$wrap.on('click', '#rbfw-es-remove-selected', function() {
				var names = $wrap.find('.rbfw-es-cleanup-cb:checked').map(function() { return $(this).val(); }).get();
				if (!names.length) {
					showStatus('<?php echo esc_js( __( 'Please select at least one Extra Service to remove.', 'booking-and-rental-manager-for-woocommerce' ) ); ?>', false);
					return;
				}
				if (!confirm('<?php echo esc_js( __( 'Remove the selected Extra Services from all rental items?', 'booking-and-rental-manager-for-woocommerce' ) ); ?>')) return;
				runCleanup('selected', names);
			});

			$wrap.on('click', '#rbfw-es-remove-all', function() {
				if (!confirm('<?php echo esc_js( __( 'Remove ALL Extra Services from every rental item? This cannot be undone.', 'booking-and-rental-manager-for-woocommerce' ) ); ?>')) return;
				runCleanup('all', []);
			});
		})(jQuery);
		</script>
		<?php
	}
}
