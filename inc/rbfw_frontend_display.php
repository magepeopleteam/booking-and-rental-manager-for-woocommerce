<?php
/**
 * Front-end Display settings — admin-configurable text, colour and visibility
 * for the badges/heading shown on the single rental item page (hero "Best
 * Seller" badge, the booking-summary "Available Today" / "Best Seller" badges,
 * and the "Instant Booking Summary" title + subtitle).
 *
 * Storage: global option `rbfw_basic_frontend_display_settings` (one set of
 * values applied to every rental item, all rent types). Registered as a new
 * section in the plugin Global Settings via the same filters the core sections
 * use, so it saves/loads through the bundled WeDevs Settings API.
 *
 * @package booking-and-rental-manager-for-woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
|--------------------------------------------------------------------------
| Defaults — mirror the current hard-coded text and CSS colours so the page
| looks identical until the admin changes something.
|--------------------------------------------------------------------------
*/
if ( ! function_exists( 'rbfw_fd_defaults' ) ) {
	function rbfw_fd_defaults() {
		return array(
			// Hero "Best Seller" badge (single item hero overlay).
			'hero_badge_show'       => 'on',
			'hero_badge_text'       => __( 'Best Seller', 'booking-and-rental-manager-for-woocommerce' ),
			'hero_badge_bg'         => '#e03248',
			'hero_badge_color'      => '#ffffff',
			// Hero overlay text & "Book Now" anchor button.
			'hero_title_color'      => '#ffffff',
			'hero_desc_color'       => '#e2e8f0',
			'hero_price_label_color'=> '#e2e8f0',
			'hero_price_color'      => '#ffffff',
			'hero_book_btn_show'    => 'on',
			'hero_book_btn_text'    => __( 'Book Now', 'booking-and-rental-manager-for-woocommerce' ),
			'hero_book_btn_bg'      => '#ffffff',
			'hero_book_btn_color'   => '#0f172a',
			// Feature list tick icons.
			'feature_icon_color'    => '#16a34a',
			'feature_icon_bg'       => '#ecfdf3',
			// "Available Today" badge (booking summary).
			'avail_badge_show'   => 'on',
			'avail_badge_text'   => __( 'Available Today', 'booking-and-rental-manager-for-woocommerce' ),
			'avail_badge_bg'     => '#dcfce7',
			'avail_badge_color'  => '#15803d',
			// "Best Seller" badge (booking summary).
			'seller_badge_show'  => 'on',
			'seller_badge_text'  => __( 'Best Seller', 'booking-and-rental-manager-for-woocommerce' ),
			'seller_badge_bg'    => '#fff1f2',
			'seller_badge_color' => '#e11d48',
			// "Instant Booking Summary" title.
			'summary_title_show'  => 'on',
			'summary_title_text'  => __( 'Instant Booking Summary', 'booking-and-rental-manager-for-woocommerce' ),
			'summary_title_color' => '#111827',
			// Subtitle under the title.
			'summary_desc_show'  => 'on',
			'summary_desc_text'  => __( 'Select dates to see final price and availability in real time.', 'booking-and-rental-manager-for-woocommerce' ),
			'summary_desc_color' => '#6b7280',
			// Search form dropdown placeholder labels.
			'search_type_label'     => __( 'Rental Type', 'booking-and-rental-manager-for-woocommerce' ),
			'search_location_label' => __( 'Pickup Location', 'booking-and-rental-manager-for-woocommerce' ),
		);
	}
}

/**
 * Read a single Front-end Display option, falling back to its default.
 *
 * @param string $key Option key (without section prefix).
 * @return string
 */
if ( ! function_exists( 'rbfw_fd_opt' ) ) {
	function rbfw_fd_opt( $key ) {
		static $opts = null;
		if ( null === $opts ) {
			$opts = get_option( 'rbfw_basic_frontend_display_settings', array() );
			if ( ! is_array( $opts ) ) {
				$opts = array();
			}
		}
		$defaults = rbfw_fd_defaults();
		$default  = isset( $defaults[ $key ] ) ? $defaults[ $key ] : '';
		if ( isset( $opts[ $key ] ) && '' !== $opts[ $key ] ) {
			return $opts[ $key ];
		}
		return $default;
	}
}

/**
 * Whether a show/hide toggle is enabled (defaults to shown).
 *
 * @param string $key Toggle option key.
 * @return bool
 */
if ( ! function_exists( 'rbfw_fd_is_on' ) ) {
	function rbfw_fd_is_on( $key ) {
		return 'off' !== rbfw_fd_opt( $key );
	}
}

/**
 * Build an inline style string from a background and/or text colour option.
 * Only emits properties that have a value so the stylesheet stays authoritative
 * when a colour is left blank.
 *
 * @param string $bg_key    Background colour key ('' to skip).
 * @param string $color_key Text colour key ('' to skip).
 * @return string           Escaped-ready style string (may be empty).
 */
if ( ! function_exists( 'rbfw_fd_style' ) ) {
	function rbfw_fd_style( $bg_key = '', $color_key = '' ) {
		$style = '';
		if ( $bg_key ) {
			$bg = rbfw_fd_opt( $bg_key );
			if ( '' !== $bg ) {
				$style .= 'background:' . $bg . ';';
			}
		}
		if ( $color_key ) {
			$fg = rbfw_fd_opt( $color_key );
			if ( '' !== $fg ) {
				$style .= 'color:' . $fg . ';';
			}
		}
		return $style;
	}
}

/*
|--------------------------------------------------------------------------
| Render helpers — used by all single/registration templates so the markup
| stays identical everywhere and template edits are one-liners.
|--------------------------------------------------------------------------
*/

/** Hero "Best Seller" badge (single item hero overlay). */
if ( ! function_exists( 'rbfw_fd_hero_badge' ) ) {
	function rbfw_fd_hero_badge() {
		if ( ! rbfw_fd_is_on( 'hero_badge_show' ) ) {
			return;
		}
		$style = rbfw_fd_style( 'hero_badge_bg', 'hero_badge_color' );
		printf(
			'<div class="rbfw_default_hero_badge"%1$s><i class="fas fa-star"></i> %2$s</div>',
			$style ? ' style="' . esc_attr( $style ) . '"' : '',
			esc_html( rbfw_fd_opt( 'hero_badge_text' ) )
		);
	}
}

/** Hero "Book Now" jump-to-form button (single item hero overlay). */
if ( ! function_exists( 'rbfw_fd_hero_book_btn' ) ) {
	function rbfw_fd_hero_book_btn( $target = '#rbfw_default_booking_form', $layout = 'default' ) {
		if ( ! rbfw_fd_is_on( 'hero_book_btn_show' ) ) {
			return;
		}
		$bg    = rbfw_fd_opt( 'hero_book_btn_bg' );
		$fg    = rbfw_fd_opt( 'hero_book_btn_color' );
		$style = '';
		if ( '' !== $bg ) {
			$style .= 'background:' . $bg . ';border-color:' . $bg . ';';
		}
		if ( '' !== $fg ) {
			$style .= 'color:' . $fg . ';';
		}
		$label = rbfw_fd_opt( 'hero_book_btn_text' );
		if ( 'muffin' === $layout ) {
			printf(
				'<a href="%1$s" class="rbfw_muff_hero_book_btn"%2$s><i class="fas fa-calendar-check"></i> %3$s</a>',
				esc_attr( $target ),
				$style ? ' style="' . esc_attr( $style ) . '"' : '',
				esc_html( $label )
			);
			return;
		}
		printf(
			'<a href="%1$s" class="rbfw_default_hero_book_btn"%2$s>%3$s <i class="fas fa-chevron-right"></i></a>',
			esc_attr( $target ),
			$style ? ' style="' . esc_attr( $style ) . '"' : '',
			esc_html( $label )
		);
	}
}

/** Expose Front-end Display hero/feature colours as CSS custom properties. */
add_action( 'rbfw_frontend_enqueue_scripts', 'rbfw_fd_inline_styles', 20 );
if ( ! function_exists( 'rbfw_fd_inline_styles' ) ) {
	function rbfw_fd_inline_styles() {
		$vars = array(
			'--rbfw-hero-title-color'       => rbfw_fd_opt( 'hero_title_color' ),
			'--rbfw-hero-desc-color'        => rbfw_fd_opt( 'hero_desc_color' ),
			'--rbfw-hero-price-label-color' => rbfw_fd_opt( 'hero_price_label_color' ),
			'--rbfw-hero-price-color'       => rbfw_fd_opt( 'hero_price_color' ),
			'--rbfw-feature-icon-color'     => rbfw_fd_opt( 'feature_icon_color' ),
			'--rbfw-feature-icon-bg'        => rbfw_fd_opt( 'feature_icon_bg' ),
		);
		$css = ':root{';
		foreach ( $vars as $prop => $val ) {
			if ( '' !== $val ) {
				$css .= $prop . ':' . wp_strip_all_tags( $val ) . ';';
			}
		}
		$css .= '}';
		wp_add_inline_style( 'rbfw-style', $css );
	}
}

/**
 * Booking-summary badges wrapper ("Available Today" + "Best Seller").
 *
 * @param int $post_id rbfw_item id. Defaults to the current post so any existing
 *                     no-argument caller keeps working.
 */
if ( ! function_exists( 'rbfw_fd_summary_badges' ) ) {
	function rbfw_fd_summary_badges( $post_id = 0 ) {
		$post_id = $post_id ? (int) $post_id : (int) get_the_ID();

		$show_avail  = rbfw_fd_is_on( 'avail_badge_show' );
		$show_seller = rbfw_fd_is_on( 'seller_badge_show' );

		/*
		 * The badge used to be a pure settings toggle, so it announced
		 * "Available Today" even on a day the calendar had greyed out as an Off Day
		 * and refused to book. Ask the same question the datepicker asks.
		 */
		if ( $show_avail && function_exists( 'rbfw_is_off_day' ) && rbfw_is_off_day( $post_id ) ) {
			$show_avail = false;
		}
		$today = current_time( 'Y-m-d' );
		if ( $show_avail && function_exists( 'rbfw_pickup_date_error' ) && '' !== rbfw_pickup_date_error( $today, $post_id ) ) {
			$show_avail = false;
		}
		if ( $show_avail && function_exists( 'rbfw_calendar_day_stock_map' ) ) {
			$stock = rbfw_calendar_day_stock_map( $post_id, (int) substr( $today, 0, 4 ), (int) substr( $today, 5, 2 ), (int) substr( $today, 8, 2 ) );
			if ( isset( $stock[ $today ] ) && 0 === (int) $stock[ $today ]['n'] && empty( $stock[ $today ]['p'] ) ) {
				$show_avail = false;
			}
		}

		/**
		 * Filter whether the "Available Today" badge is shown.
		 *
		 * Lets a site customize the off-day, pickup-cutoff and stock checks
		 * without replacing the template.
		 *
		 * @param bool $show_avail Whether to render the badge.
		 * @param int  $post_id    rbfw_item id.
		 */
		$show_avail = (bool) apply_filters( 'rbfw_fd_show_available_today', $show_avail, $post_id );

		if ( ! $show_avail && ! $show_seller ) {
			return;
		}
		echo '<div class="rbfw-sd-rate-box-badges">';
		if ( $show_avail ) {
			$style = rbfw_fd_style( 'avail_badge_bg', 'avail_badge_color' );
			printf(
				'<span class="rbfw-sd-badge rbfw-sd-badge--available"%1$s><span class="rbfw-sd-badge-dot"></span> %2$s</span>',
				$style ? ' style="' . esc_attr( $style ) . '"' : '',
				esc_html( rbfw_fd_opt( 'avail_badge_text' ) )
			);
		}
		if ( $show_seller ) {
			$style = rbfw_fd_style( 'seller_badge_bg', 'seller_badge_color' );
			printf(
				'<span class="rbfw-sd-badge rbfw-sd-badge--seller"%1$s>%2$s</span>',
				$style ? ' style="' . esc_attr( $style ) . '"' : '',
				esc_html( rbfw_fd_opt( 'seller_badge_text' ) )
			);
		}
		echo '</div>';
	}
}

/** "Instant Booking Summary" title. */
if ( ! function_exists( 'rbfw_fd_summary_title' ) ) {
	function rbfw_fd_summary_title() {
		if ( ! rbfw_fd_is_on( 'summary_title_show' ) ) {
			return;
		}
		$style = rbfw_fd_style( '', 'summary_title_color' );
		printf(
			'<h3 class="rbfw-sd-rate-box-title"%1$s>%2$s</h3>',
			$style ? ' style="' . esc_attr( $style ) . '"' : '',
			esc_html( rbfw_fd_opt( 'summary_title_text' ) )
		);
	}
}

/** Subtitle under the booking-summary title. */
if ( ! function_exists( 'rbfw_fd_summary_desc' ) ) {
	function rbfw_fd_summary_desc() {
		if ( ! rbfw_fd_is_on( 'summary_desc_show' ) ) {
			return;
		}
		$style = rbfw_fd_style( '', 'summary_desc_color' );
		printf(
			'<p class="rbfw-sd-rate-box-desc"%1$s>%2$s</p>',
			$style ? ' style="' . esc_attr( $style ) . '"' : '',
			esc_html( rbfw_fd_opt( 'summary_desc_text' ) )
		);
	}
}

/*
|--------------------------------------------------------------------------
| Global Settings registration (WeDevs Settings API via core filters).
|--------------------------------------------------------------------------
*/

add_filter( 'rbfw_settings_sec_reg', 'rbfw_fd_register_section', 12 );
function rbfw_fd_register_section( $sections ) {
	$sections[] = array(
		'id'    => 'rbfw_basic_frontend_display_settings',
		'title' => '<i class="fas fa-eye"></i>' . esc_html__( 'Front-end Display', 'booking-and-rental-manager-for-woocommerce' ),
	);
	return $sections;
}

add_filter( 'rbfw_settings_sec_fields', 'rbfw_fd_register_fields', 12 );
function rbfw_fd_register_fields( $fields ) {
	$d = rbfw_fd_defaults();

	$fields['rbfw_basic_frontend_display_settings'] = array(
		// ── Hero "Best Seller" badge ──
		array(
			'name'    => 'hero_badge_show',
			'label'   => esc_html__( 'Hero Badge — Show', 'booking-and-rental-manager-for-woocommerce' ),
			'desc'    => esc_html__( 'Show the "Best Seller" badge on the item hero image.', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'checkbox',
			'default' => $d['hero_badge_show'],
		),
		array(
			'name'    => 'hero_badge_text',
			'label'   => esc_html__( 'Hero Badge — Text', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'text',
			'default' => $d['hero_badge_text'],
		),
		array(
			'name'    => 'hero_badge_bg',
			'label'   => esc_html__( 'Hero Badge — Background', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'color',
			'default' => $d['hero_badge_bg'],
		),
		array(
			'name'    => 'hero_badge_color',
			'label'   => esc_html__( 'Hero Badge — Text Colour', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'color',
			'default' => $d['hero_badge_color'],
		),
		// ── Hero overlay text & "Book Now" button ──
		array(
			'name'    => 'hero_title_color',
			'label'   => esc_html__( 'Hero Title — Text Colour', 'booking-and-rental-manager-for-woocommerce' ),
			'desc'    => esc_html__( 'Text colour for the item title shown over the main hero image.', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'color',
			'default' => $d['hero_title_color'],
		),
		array(
			'name'    => 'hero_desc_color',
			'label'   => esc_html__( 'Hero Subtitle — Text Colour', 'booking-and-rental-manager-for-woocommerce' ),
			'desc'    => esc_html__( 'Text colour for the subtitle shown over the main hero image.', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'color',
			'default' => $d['hero_desc_color'],
		),
		array(
			'name'    => 'hero_price_label_color',
			'label'   => esc_html__( 'Hero Price Label — Colour', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'color',
			'default' => $d['hero_price_label_color'],
		),
		array(
			'name'    => 'hero_price_color',
			'label'   => esc_html__( 'Hero Price — Colour', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'color',
			'default' => $d['hero_price_color'],
		),
		array(
			'name'    => 'hero_book_btn_show',
			'label'   => esc_html__( 'Hero Book Now Button — Show', 'booking-and-rental-manager-for-woocommerce' ),
			'desc'    => esc_html__( 'Show or hide the "Book Now" anchor button over the main hero image (scrolls to the booking form).', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'checkbox',
			'default' => $d['hero_book_btn_show'],
		),
		array(
			'name'    => 'hero_book_btn_text',
			'label'   => esc_html__( 'Hero Book Now Button — Text', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'text',
			'default' => $d['hero_book_btn_text'],
		),
		array(
			'name'    => 'hero_book_btn_bg',
			'label'   => esc_html__( 'Hero Book Now Button — Background', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'color',
			'default' => $d['hero_book_btn_bg'],
		),
		array(
			'name'    => 'hero_book_btn_color',
			'label'   => esc_html__( 'Hero Book Now Button — Text Colour', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'color',
			'default' => $d['hero_book_btn_color'],
		),
		// ── Feature tick icons ──
		array(
			'name'    => 'feature_icon_color',
			'label'   => esc_html__( 'Feature Tick Icon — Colour', 'booking-and-rental-manager-for-woocommerce' ),
			'desc'    => esc_html__( 'Colour of the tick/feature icons in the features list.', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'color',
			'default' => $d['feature_icon_color'],
		),
		array(
			'name'    => 'feature_icon_bg',
			'label'   => esc_html__( 'Feature Tick Icon — Background', 'booking-and-rental-manager-for-woocommerce' ),
			'desc'    => esc_html__( 'Circular badge background behind feature icons on the Default layout.', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'color',
			'default' => $d['feature_icon_bg'],
		),
		// ── "Available Today" badge ──
		array(
			'name'    => 'avail_badge_show',
			'label'   => esc_html__( 'Available Badge — Show', 'booking-and-rental-manager-for-woocommerce' ),
			'desc'    => esc_html__( 'Show the "Available Today" badge in the booking summary.', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'checkbox',
			'default' => $d['avail_badge_show'],
		),
		array(
			'name'    => 'avail_badge_text',
			'label'   => esc_html__( 'Available Badge — Text', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'text',
			'default' => $d['avail_badge_text'],
		),
		array(
			'name'    => 'avail_badge_bg',
			'label'   => esc_html__( 'Available Badge — Background', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'color',
			'default' => $d['avail_badge_bg'],
		),
		array(
			'name'    => 'avail_badge_color',
			'label'   => esc_html__( 'Available Badge — Text Colour', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'color',
			'default' => $d['avail_badge_color'],
		),
		// ── "Best Seller" badge (booking summary) ──
		array(
			'name'    => 'seller_badge_show',
			'label'   => esc_html__( 'Seller Badge — Show', 'booking-and-rental-manager-for-woocommerce' ),
			'desc'    => esc_html__( 'Show the "Best Seller" badge in the booking summary.', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'checkbox',
			'default' => $d['seller_badge_show'],
		),
		array(
			'name'    => 'seller_badge_text',
			'label'   => esc_html__( 'Seller Badge — Text', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'text',
			'default' => $d['seller_badge_text'],
		),
		array(
			'name'    => 'seller_badge_bg',
			'label'   => esc_html__( 'Seller Badge — Background', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'color',
			'default' => $d['seller_badge_bg'],
		),
		array(
			'name'    => 'seller_badge_color',
			'label'   => esc_html__( 'Seller Badge — Text Colour', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'color',
			'default' => $d['seller_badge_color'],
		),
		// ── "Instant Booking Summary" title ──
		array(
			'name'    => 'summary_title_show',
			'label'   => esc_html__( 'Summary Title — Show', 'booking-and-rental-manager-for-woocommerce' ),
			'desc'    => esc_html__( 'Show the booking summary title.', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'checkbox',
			'default' => $d['summary_title_show'],
		),
		array(
			'name'    => 'summary_title_text',
			'label'   => esc_html__( 'Summary Title — Text', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'text',
			'default' => $d['summary_title_text'],
		),
		array(
			'name'    => 'summary_title_color',
			'label'   => esc_html__( 'Summary Title — Colour', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'color',
			'default' => $d['summary_title_color'],
		),
		// ── Subtitle ──
		array(
			'name'    => 'summary_desc_show',
			'label'   => esc_html__( 'Summary Subtitle — Show', 'booking-and-rental-manager-for-woocommerce' ),
			'desc'    => esc_html__( 'Show the booking summary subtitle.', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'checkbox',
			'default' => $d['summary_desc_show'],
		),
		array(
			'name'    => 'summary_desc_text',
			'label'   => esc_html__( 'Summary Subtitle — Text', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'textarea',
			'default' => $d['summary_desc_text'],
		),
		array(
			'name'    => 'summary_desc_color',
			'label'   => esc_html__( 'Summary Subtitle — Colour', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'color',
			'default' => $d['summary_desc_color'],
		),
		array(
			'name'    => 'search_type_label',
			'label'   => esc_html__( 'Search: Rental Type Label', 'booking-and-rental-manager-for-woocommerce' ),
			'desc'    => esc_html__( 'Placeholder for the rent-type dropdown in the [rbfw_search] / [rbfw_search_ac] form.', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'text',
			'default' => $d['search_type_label'],
		),
		array(
			'name'    => 'search_location_label',
			'label'   => esc_html__( 'Search: Pickup Location Label', 'booking-and-rental-manager-for-woocommerce' ),
			'desc'    => esc_html__( 'Placeholder for the location dropdown in the search form.', 'booking-and-rental-manager-for-woocommerce' ),
			'type'    => 'text',
			'default' => $d['search_location_label'],
		),
	);

	return $fields;
}
