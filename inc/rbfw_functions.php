<?php
	if ( ! defined( 'ABSPATH' ) ) {
		exit;
	}

	if ( ! function_exists( 'rbfw_faq_allowed_html' ) ) {
		/**
		 * HTML allowed in an item's FAQ answer: the post allow-list without
		 * class and data-* attributes. The admin scripts act on elements by
		 * class and read data-* values (for example .dependency-field and its
		 * data-depends JSON), so FAQ text written by a Contributor must not be
		 * able to carry them into the edit screen.
		 *
		 * @return array
		 */
		function rbfw_faq_allowed_html() {
			$allowed = wp_kses_allowed_html( 'post' );
			foreach ( $allowed as $tag => $attributes ) {
				if ( ! is_array( $attributes ) ) {
					continue;
				}
				foreach ( array_keys( $attributes ) as $attribute ) {
					if ( 'class' === $attribute || 0 === strpos( $attribute, 'data-' ) ) {
						unset( $attributes[ $attribute ] );
					}
				}
				$allowed[ $tag ] = $attributes;
			}
			return $allowed;
		}
	}

	if ( ! function_exists( 'rbfw_faq_kses' ) ) {
		/**
		 * Filter FAQ answer HTML on save and on output (stored answers from
		 * older versions are filtered when they are printed).
		 *
		 * @param mixed $content FAQ answer.
		 * @return string
		 */
		function rbfw_faq_kses( $content ) {
			return wp_kses( is_scalar( $content ) ? (string) $content : '', rbfw_faq_allowed_html() );
		}
	}

	if ( ! function_exists( 'rbfw_regf_attendees_list' ) ) {
		/**
		 * Normalise a ticket/order-meta entry into a 0-indexed list of attendee
		 * registration-info arrays.
		 *
		 * Prefers the per-unit `rbfw_regf_attendees` list; falls back to the
		 * legacy flat `rbfw_regf_info` so existing orders keep rendering. Each
		 * returned item is a flat array of field => array( 'label', 'value' ).
		 *
		 * @param array $data Ticket_info entry or attendee meta array.
		 * @return array[] List of attendee info arrays.
		 */
		function rbfw_regf_attendees_list( $data ) {
			if ( ! is_array( $data ) ) {
				return array();
			}
			if ( ! empty( $data['rbfw_regf_attendees'] ) && is_array( $data['rbfw_regf_attendees'] ) ) {
				$list = array();
				foreach ( $data['rbfw_regf_attendees'] as $att ) {
					if ( ! empty( $att ) && is_array( $att ) ) {
						$list[] = $att;
					}
				}
				if ( ! empty( $list ) ) {
					return $list;
				}
			}
			if ( ! empty( $data['rbfw_regf_info'] ) && is_array( $data['rbfw_regf_info'] ) ) {
				return array( $data['rbfw_regf_info'] );
			}
			return array();
		}
	}

	if ( ! function_exists( 'rbfw_regf_attendee_heading' ) ) {
		/**
		 * Heading text for an attendee block, e.g. "Attendee 2".
		 * Returns an empty string when there is only one attendee, so single
		 * bookings look exactly as they did before.
		 *
		 * @param int $index Zero-based attendee index.
		 * @param int $total Total attendees in the ticket.
		 * @return string
		 */
		function rbfw_regf_attendee_heading( $index, $total ) {
			if ( (int) $total <= 1 ) {
				return '';
			}
			$label = function_exists( 'rbfw_string_return' )
				? rbfw_string_return( 'rbfw_text_attendee', __( 'Attendee', 'booking-and-rental-manager-for-woocommerce' ) )
				: __( 'Attendee', 'booking-and-rental-manager-for-woocommerce' );
			return $label . ' ' . ( (int) $index + 1 );
		}
	}

	if ( ! function_exists( 'rbfw_regf_display_rows' ) ) {
		/**
		 * Flatten one ticket/order-meta entry into display rows for the existing
		 * "label: value" renderers, so no display loop needs restructuring.
		 *
		 * With a single attendee the output is byte-identical to the legacy flat
		 * list. With multiple attendees each field's label is prefixed with the
		 * attendee heading (e.g. "Attendee 2 — Full Name") so every surface
		 * (thank-you, emails, PDFs, admin, calendar) labels the attendees without
		 * any structural change.
		 *
		 * Accepts either a container (ticket_info / attendee meta with the
		 * rbfw_regf_* keys) or an already-flat single-attendee array.
		 *
		 * @param array $data Container or flat attendee array.
		 * @return array[] List of array( 'label' => string, 'value' => mixed ).
		 */
		function rbfw_regf_display_rows( $data ) {
			if ( ! is_array( $data ) ) {
				return array();
			}
			if ( isset( $data['rbfw_regf_attendees'] ) || isset( $data['rbfw_regf_info'] ) ) {
				$attendees = rbfw_regf_attendees_list( $data );
			} elseif ( ! empty( $data ) ) {
				$attendees = array( $data ); // already a flat single-attendee array
			} else {
				$attendees = array();
			}

			$total = count( $attendees );
			$rows  = array();
			foreach ( $attendees as $i => $att ) {
				if ( ! is_array( $att ) ) {
					continue;
				}
				// With more than one attendee, precede each block with a heading row.
				if ( $total > 1 ) {
					$rows[] = array(
						'label'   => rbfw_regf_attendee_heading( $i, $total ),
						'value'   => '',
						'heading' => true,
					);
				}
				foreach ( $att as $info ) {
					if ( ! is_array( $info ) ) {
						continue;
					}
					$rows[] = array(
						'label' => isset( $info['label'] ) ? $info['label'] : '',
						'value' => isset( $info['value'] ) ? $info['value'] : '',
					);
				}
			}
			return $rows;
		}
	}

	/**
	 * Capability required to view/manage the booking admin screens
	 * (Order List, Bookings, Booking Orders, Booking Calendar, Reports and their
	 * order actions). Defaults to 'manage_options' so behaviour is unchanged out of
	 * the box; filter it to delegate these screens to a non-admin role WITHOUT
	 * granting full admin rights, e.g.:
	 *
	 *     add_filter( 'rbfw_bookings_capability', function () { return 'manage_woocommerce'; } );
	 *     // or a dedicated capability granted to a custom role via a role editor:
	 *     add_filter( 'rbfw_bookings_capability', function () { return 'rbfw_manage_bookings'; } );
	 *
	 * Note: the plugin's Settings/Status/Payment screens intentionally keep
	 * 'manage_options', so a delegated user gets bookings/calendar/reports only.
	 *
	 * @return string A WordPress capability.
	 */
	if ( ! function_exists( 'rbfw_bookings_capability' ) ) {
		function rbfw_bookings_capability() {
			$cap = apply_filters( 'rbfw_bookings_capability', 'manage_options' );

			return ( is_string( $cap ) && '' !== $cap ) ? $cap : 'manage_options';
		}
	}

	if ( ! function_exists( 'rbfw_mi_pricing_type_keys' ) ) {
		/**
		 * The duration types a Multiple Items rental can be priced by.
		 *
		 * @return string[]
		 */
		function rbfw_mi_pricing_type_keys() {
			return array( 'hourly', 'daily', 'weekly', 'monthly' );
		}
	}

	if ( ! function_exists( 'rbfw_mi_enabled_pricing_types' ) ) {
		/**
		 * Duration types the shop switched on for a Multiple Items rental.
		 *
		 * Same rule as the booking form: a type is offered only when its key is stored
		 * as 'on'. A missing key, '' or 'off' all mean "switched off".
		 *
		 * @param int $item_id rbfw_item id.
		 * @return string[] Enabled types, in hourly/daily/weekly/monthly order.
		 */
		function rbfw_mi_enabled_pricing_types( $item_id ) {
			$stored  = get_post_meta( $item_id, 'pricing_types', true );
			$stored  = is_array( $stored ) ? $stored : array();
			$enabled = array();
			foreach ( rbfw_mi_pricing_type_keys() as $type ) {
				if ( isset( $stored[ $type ] ) && 'on' === $stored[ $type ] ) {
					$enabled[] = $type;
				}
			}

			return $enabled;
		}
	}

	if ( ! function_exists( 'rbfw_normalize_pricing_types' ) ) {
		/**
		 * Turn the posted "Enable Price Types" checkboxes into the stored map.
		 *
		 * Every type is written explicitly as 'on' or 'off', so a missing key never has
		 * to be interpreted, and `_initialized` marks the map as saved by an editor.
		 *
		 * @param mixed $posted Posted pricing_types value.
		 * @return array<string,string>
		 */
		function rbfw_normalize_pricing_types( $posted ) {
			$posted     = is_array( $posted ) ? $posted : array();
			$normalized = array();
			foreach ( rbfw_mi_pricing_type_keys() as $type ) {
				$normalized[ $type ] = ( isset( $posted[ $type ] ) && 'on' === $posted[ $type ] ) ? 'on' : 'off';
			}
			$normalized['_initialized'] = '1';

			return $normalized;
		}
	}

	if ( ! function_exists( 'rbfw_item_own_product_id' ) ) {
		/**
		 * The WooCommerce product that backs this rental item, if the item owns it.
		 *
		 * `link_wc_product` alone is not proof: it is plain post meta on the item. The
		 * product must also point back at this item (`link_rbfw_id`).
		 *
		 * @param int $item_id rbfw_item id.
		 * @return int Product id, or 0.
		 */
		function rbfw_item_own_product_id( $item_id ) {
			if ( class_exists( 'RBFW_Hidden_Product' ) ) {
				return RBFW_Hidden_Product::valid_hidden_product_id( $item_id );
			}

			return 0;
		}
	}

	if ( ! function_exists( 'rbfw_booking_status_options' ) ) {
		/**
		 * Statuses the booking edit screen may set (Order Details > Status).
		 *
		 * @return string[]
		 */
		function rbfw_booking_status_options() {
			return array( 'pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded', 'picked', 'returned' );
		}
	}

	/**
	 * Trusted per-service prices for the multi-day "category services" feature.
	 *
	 * SECURITY: the booking form posts rbfw_service_price_data[cat][ser][price], but a
	 * price sent in the request must NEVER be trusted — it lets a visitor set an
	 * arbitrary (even negative) service price and drive the order total to pennies.
	 * The only source of truth is the item's stored rbfw_service_category_price config.
	 *
	 * @param int $post_id rbfw_item id.
	 * @return array Map [ cat_title ][ service_title ] => [ 'price' => float>=0, 'type' => string ].
	 */
	if ( ! function_exists( 'rbfw_get_trusted_category_service_prices' ) ) {
		function rbfw_get_trusted_category_service_prices( $post_id ) {
			$raw = get_post_meta( $post_id, 'rbfw_service_category_price', true );
			if ( ! is_array( $raw ) ) {
				$decoded = json_decode( is_string( $raw ) ? $raw : '', true );
				if ( is_array( $decoded ) ) {
					$raw = $decoded;
				} elseif ( is_string( $raw ) && is_serialized( $raw ) ) {
					$raw = rbfw_safe_unserialize( $raw );
				}
			}
			$map = array();
			if ( is_array( $raw ) ) {
				foreach ( $raw as $cat ) {
					if ( ! is_array( $cat ) ) {
						continue;
					}
					$cat_title = isset( $cat['cat_title'] ) ? (string) $cat['cat_title'] : '';
					$services  = ( isset( $cat['cat_services'] ) && is_array( $cat['cat_services'] ) ) ? $cat['cat_services'] : array();
					foreach ( $services as $svc ) {
						if ( ! is_array( $svc ) || empty( $svc['title'] ) ) {
							continue;
						}
						$map[ $cat_title ][ (string) $svc['title'] ] = array(
							'price' => max( 0, (float) ( isset( $svc['price'] ) ? $svc['price'] : 0 ) ),
							'type'  => isset( $svc['service_price_type'] ) ? (string) $svc['service_price_type'] : '',
						);
					}
				}
			}

			return $map;
		}
	}
// Language Load
	function rbfw_allowed_html() {
		$allowed_html = array(
			'script'  => array(
				'type'  => true,
				'src'   => true,
				'async' => true,
				'defer' => true,
			),
			'div'     => array(
				'style'   => true, // Allows inline styles
				'class'   => true,
				'id'   => true,
				'onclick' => true, // Allows inline JavaScript
				'data-step' => true, // Allows inline JavaScript
				'data-key' => true, // Allows inline JavaScript
				'data-rbfw-field' => true,      // conditional logic: field wrapper key
				'data-rbfw-rules' => true,      // conditional logic: base64 rules JSON
				'data-rbfw-form' => true,       // conditional logic: form id
				'data-rbfw-item' => true,       // conditional logic: rental item id
				'data-rbfw-rent-type' => true,  // conditional logic: rent type token
				'data-rbfw-attendee-mode' => true, // per-item attendee form mode (same|per_qty)
			),
			'table'   => array(
                'class' => true,
				'thead' => true, // Allows inline styles
				'tbody' => true,
				'tr'    => true, // Allows inline JavaScript
				'td'    => true,
				'div'   => true,
				'a'     => true
			),
            'thead'     => array(
                'style'   => true, // Allows inline styles
                'class'   => true,
                'id'   => true,
            ),
            'tfoot'     => array(
                'style'   => true, // Allows inline styles
                'class'   => true,
                'id'   => true,
            ),
            'tbody'     => array(
                'style'   => true, // Allows inline styles
                'class'   => true,
                'id'   => true,
            ),
            'tr'     => array(
                'style'   => true, // Allows inline styles
                'class'   => true,
                'id'   => true,
                'data-cat'   => true,
            ),
            'td'     => array(
                'style'   => true, // Allows inline styles
                'class'   => true,
                'id'   => true,
                'colspan' => true,
                'data-th' => true,
            ),
            'th'     => array(
                'style'   => true, // Allows inline styles
                'class'   => true,
                'id'   => true,
            ),



			'p'       => array(
				'style'   => true, // Allows inline styles
				'class'   => true,
				'onclick' => true, // Allows inline JavaScript
			),
			'label'       => array(
				'style'   => true, // Allows inline styles
				'class'   => true,
				'onclick' => true, // Allows inline JavaScript
				'for' => true, // Allows inline JavaScript
				'data-rbfw-field' => true, // conditional logic: field wrapper key
			),
			'i'       => array(
				'style'   => true, // Allows inline styles
				'class'   => true,
				'onclick' => true, // Allows inline JavaScript
			),
			'span'    => array(
				'style'   => true, // Allows inline styles
				'class'   => true,
				'id'   => true,
				'onclick' => true, // Allows inline JavaScript
				'data-price' => true, // Allows inline JavaScript
                'title' => true,
                'data-duration' => true,
                'data-d_type' => true,
                'data-start_time' => true,
                'data-end_time' => true,
                'data-available_quantity' => true,
			),
			'section' => array(
				'style'   => true, // Allows inline styles
				'class'   => true,
				'onclick' => true, // Allows inline JavaScript
			),
			'a'       => array(
                'href' => true,
				'id'      => true, // needed so settings-api nav tab anchors keep their #{section}-tab id
				'style'   => true, // Allows inline styles
				'class'   => true,
				'onclick' => true, // Allows inline JavaScript
				'data-request' => true, // Allows inline JavaScript
				'data-date' => true, // Allows inline JavaScript
				'data-id' => true, // Allows inline JavaScript
				'data-time' => true, // Allows inline JavaScript
				'data-key' => true, // Allows inline JavaScript
				'rel' => true, // Allows inline JavaScript
				'title' => true,
				'aria-label' => true,
			),
			// Static inline SVG icons (rbfw_inv_icon etc.). Attribute names must
			// be lowercase here — wp_kses matches them case-insensitively, so
			// 'viewbox' covers viewBox. No scriptable attributes are allowed.
			'svg'     => array(
				'class'           => true,
				'viewbox'         => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
				'aria-hidden'     => true,
				'focusable'       => true,
				'width'           => true,
				'height'          => true,
			),
			'path'    => array(
				'd'      => true,
				'fill'   => true,
				'stroke' => true,
			),
			'circle'  => array(
				'cx' => true,
				'cy' => true,
				'r'  => true,
			),
			'rect'    => array(
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
				'rx'     => true,
			),
			'input'   => array(
				'style'       => true, // Allows inline styles
				'class'       => true,
				'type'        => true,
				'name'        => true,
				'value'       => true,
				'id'          => true,
				'data-key'    => true,
				'placeholder' => true,
				'checked' => true,
				'required' => true,
				'data-rbfw-guard' => true,
				'data-rbfw-guard-target' => true,
			),
            'select'   => array(
                'style'       => true, // Allows inline styles
                'class'       => true,
                'name'        => true,
                'id'          => true,
                'required'    => true,
            ),
            'option'   => array(
                'style'       => true, // Allows inline styles
                'class'       => true,
                'type'        => true,
                'name'        => true,
                'value'       => true,
                'id'          => true,
                'selected'    => true,
            ),

            'ul'   => array(
                'style'       => true, // Allows inline styles
                'class'       => true,
                'id'          => true,
            ),
            'li'   => array(
                'style'       => true, // Allows inline styles
                'class'       => true,
                'id'          => true,
            ),
            'textarea'   => array(
                'rows'       => true, // Allows inline styles
                'cols'       => true,
                'id'          => true,
                'name'          => true,
                'autocomplete'          => true,
                'required'          => true,
            ),
            'button'   => array(
                'type'       => true, // Allows inline styles
                'style'       => true,
                'id'          => true,
                'class'          => true,
                'aria-expanded'          => true,
                'data-key'          => true,
            ),
            'h2'   => array(
                'id'          => true,
                'class'          => true,
            ),
			'img'   => array(
                'id'          => true,
                'class'          => true,
				'src'          => true,
            ),

            'strong'   => array(
                'id'          => true,
                'class'          => true,
            ),

            'form'   => array(
                'method'          => true,
                'action'          => true,
                'class'          => true,
            ),


		);

		return $allowed_html;
	}






add_action( 'wp',  'rbfw_hide_hidden_wc_product_from_frontend' );
function rbfw_hide_hidden_wc_product_from_frontend() {
				global $post, $wp_query;
				if ( is_product() ) {
					$post_id        = $post->ID;
					$visibility_raw = get_the_terms( $post_id, 'product_visibility' );
					$visibility     = $visibility_raw ? $visibility_raw : [ 0 ];
					if ( is_object( $visibility[0] ) ) {
						if ( $visibility[0]->name == 'exclude-from-catalog' ) {
							$check_event_hidden = (int) get_post_meta( $post_id, 'link_rbfw_id', true );
							if ( $check_event_hidden > 0 ) {
								$wp_query->set_404();
								status_header( 404 );
								get_template_part( 404 );
								exit();
							}
						}
					}
				}
			}




add_action( 'wp_head',  'rbfw_url_exclude_search_engine' );
function rbfw_url_exclude_search_engine() {
				global $post;
				if ( is_single() && is_product() ) {
					$post_id        = $post->ID;
					$visibility_raw = get_the_terms( $post_id, 'product_visibility' );
					$visibility     = $visibility_raw ? $visibility_raw : [ 0 ];
					if ( is_object( $visibility[0] ) ) {
						if ( $visibility[0]->name == 'exclude-from-catalog' ) {
							$check_event_hidden = (int) get_post_meta( $post_id, 'link_rbfw_id', true );
							if ( $check_event_hidden > 0 ) {
								echo '<meta name="robots" content="noindex, nofollow">';
							}
						}
					}
				}
			}










	add_action( 'init', 'rbfw_language_load' );
	function rbfw_language_load() {
		$plugin_dir = basename( dirname( __DIR__ ) ) . "/languages/";
		load_plugin_textdomain( 'booking-and-rental-manager-for-woocommerce', false, $plugin_dir );
	}
	function rbfw_get_location_arr() {
		$terms = get_terms( array(
			'taxonomy'   => 'rbfw_item_location',
			'hide_empty' => false,
		) );
		$arr   = array(
			'' => esc_html__( 'Please Select a Location', 'booking-and-rental-manager-for-woocommerce' )
		);
		foreach ( $terms as $_terms ) {
			$arr[ $_terms->name ] = $_terms->name;
		}

		return $arr;
	}
	function rbfw_get_option( $option, $section, $default = '' ) {
		global $rbfw;

		if ( is_object( $rbfw ) ) {
			return $rbfw->get_option_trans( $option, $section, $default );
		}

		// Settings object not available (yet): read the stored value with the same rules
		// as MageRBFWClass::get_option_trans() - empty means default, text is escaped.
		$options = get_option( $section );
		if ( ! is_array( $options ) || empty( $options[ $option ] ) ) {
			return $default;
		}

		return is_array( $options[ $option ] ) ? $options[ $option ] : esc_html( $options[ $option ] );
	}
	if ( ! function_exists( 'rbfw_allow_duplicate_rental_cart_items' ) ) {
		/**
		 * Whether the same rental product may be added to the cart more than once.
		 *
		 * Read the stored settings array directly so this value is also reliable in
		 * WP-CLI and background contexts where rbfw_get_option() intentionally skips.
		 *
		 * @return bool
		 */
		function rbfw_allow_duplicate_rental_cart_items() {
			$settings = get_option( 'rbfw_basic_gen_settings', array() );

			return is_array( $settings )
				&& isset( $settings['rbfw_allow_duplicate_rental_cart_item'] )
				&& 'yes' === $settings['rbfw_allow_duplicate_rental_cart_item'];
		}
	}
	if ( ! function_exists( 'rbfw_sanitize_cutoff_time' ) ) {
		/**
		 * Settings sanitizer for "Same day booking cutoff time": a 24-hour HH:MM value
		 * from 00:01 to 23:59, or '' (no cutoff). 00:00 would close today before it
		 * starts — that is "Same day booking = No", so it is not accepted as a cutoff.
		 *
		 * @param mixed $value Submitted value.
		 * @return string
		 */
		function rbfw_sanitize_cutoff_time( $value ) {
			$value = trim( sanitize_text_field( (string) $value ) );
			if ( ! preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', $value, $m ) || ( 0 === (int) $m[1] && 0 === (int) $m[2] ) ) {
				return '';
			}

			return sprintf( '%02d:%02d', (int) $m[1], (int) $m[2] );
		}
	}
	if ( ! function_exists( 'rbfw_same_day_cutoff_minutes' ) ) {
		/**
		 * Minutes after midnight (site timezone) after which same-day pickups close,
		 * or -1 when there is no cutoff (same-day booking off, or no time set).
		 *
		 * Reads the stored settings array directly so it also works in WP-CLI and
		 * background contexts where rbfw_get_option() intentionally skips.
		 *
		 * @return int
		 */
		function rbfw_same_day_cutoff_minutes() {
			$settings = get_option( 'rbfw_basic_gen_settings', array() );
			if ( ! is_array( $settings ) || empty( $settings['today_booking_enable'] ) || 'yes' !== $settings['today_booking_enable'] ) {
				return -1;
			}
			$time = rbfw_sanitize_cutoff_time( isset( $settings['today_booking_cutoff_time'] ) ? $settings['today_booking_cutoff_time'] : '' );
			if ( '' === $time ) {
				return -1;
			}
			list( $h, $m ) = array_map( 'intval', explode( ':', $time ) );

			return $h * 60 + $m;
		}
	}
	if ( ! function_exists( 'rbfw_same_day_cutoff_js_vars' ) ) {
		/**
		 * Values the booking calendars need to apply the cutoff on the site clock
		 * (not the visitor's), evaluated live so cached pages stay correct.
		 *
		 * @return array
		 */
		function rbfw_same_day_cutoff_js_vars() {
			$timezone = wp_timezone();

			return array(
				'rbfw_today_cutoff_minutes' => rbfw_same_day_cutoff_minutes(),
				'rbfw_timezone'             => $timezone->getName(),
				'rbfw_timezone_offset'      => (int) ( $timezone->getOffset( new DateTime( 'now', $timezone ) ) / 60 ),
			);
		}
	}
	if ( ! function_exists( 'rbfw_request_pickup_date' ) ) {
		/**
		 * Pickup date from a booking-form submission. Multi-day and multi-item forms post
		 * rbfw_pickup_start_date, resort posts rbfw_start_datetime, single-day posts
		 * rbfw_bikecarsd_selected_date.
		 *
		 * @param array $request Unslashed request data.
		 * @return string
		 */
		function rbfw_request_pickup_date( $request ) {
			foreach ( array( 'rbfw_pickup_start_date', 'rbfw_start_datetime', 'rbfw_bikecarsd_selected_date' ) as $key ) {
				if ( ! empty( $request[ $key ] ) && is_scalar( $request[ $key ] ) ) {
					return sanitize_text_field( (string) $request[ $key ] );
				}
			}

			return '';
		}
	}
	if ( ! function_exists( 'rbfw_pickup_date_error' ) ) {
		/**
		 * Server-side twin of the booking calendars' day rules: the reason a pickup date
		 * must be refused, or '' when it is allowed. All dates use the site timezone.
		 *
		 *  - a date before today is refused;
		 *  - today is refused when "Same day booking" is off;
		 *  - today is refused once the "Same day booking cutoff time" has passed.
		 *
		 * The calendars enforce these in the browser only, so a request that skips the JS
		 * could otherwise book them. Items with a fixed rental period ("Enable start and
		 * end date" = No) are skipped: their dates are set by the admin, have no calendar,
		 * and the period legitimately keeps selling after its start date.
		 *
		 * @param string                 $pickup_date Posted or stored pickup date (Y-m-d…).
		 * @param int                    $rbfw_id     Rental item id (0 = unknown).
		 * @param DateTimeImmutable|null $now         Current time (for tests).
		 * @return string
		 */
		function rbfw_pickup_date_error( $pickup_date, $rbfw_id = 0, $now = null ) {
			$raw = trim( (string) $pickup_date );
			if ( '' === $raw ) {
				return '';
			}
			if ( $rbfw_id && 'no' === get_post_meta( $rbfw_id, 'rbfw_enable_start_end_date', true ) ) {
				return '';
			}

			$timezone = wp_timezone();
			$now      = $now instanceof DateTimeImmutable ? $now->setTimezone( $timezone ) : new DateTimeImmutable( 'now', $timezone );
			$ymd      = substr( $raw, 0, 10 );
			$pickup   = DateTimeImmutable::createFromFormat( '!Y-m-d', $ymd, $timezone );
			if ( $pickup && $pickup->format( 'Y-m-d' ) !== $ymd ) {
				return ''; // Overflowing date such as 2026-02-31: leave it to the other validators.
			}
			if ( ! $pickup ) {
				try {
					$pickup = new DateTimeImmutable( $raw, $timezone );
				} catch ( Exception $e ) {
					return ''; // Unparseable: the other booking validators handle bad dates.
				}
			}

			$pickup_day = $pickup->format( 'Y-m-d' );
			$today      = $now->format( 'Y-m-d' );
			if ( $pickup_day > $today ) {
				return '';
			}
			if ( $pickup_day < $today ) {
				return __( 'The selected pickup date has already passed. Please choose another date.', 'booking-and-rental-manager-for-woocommerce' );
			}

			$tomorrow = wp_date( get_option( 'date_format' ), $now->modify( '+1 day' )->getTimestamp(), $timezone );
			$settings = get_option( 'rbfw_basic_gen_settings', array() );
			if ( ! is_array( $settings ) || empty( $settings['today_booking_enable'] ) || 'yes' !== $settings['today_booking_enable'] ) {
				return sprintf(
					/* translators: %s: earliest pickup date */
					__( 'Same-day rentals are not available. The earliest available pickup date is %s.', 'booking-and-rental-manager-for-woocommerce' ),
					$tomorrow
				);
			}

			$cutoff = rbfw_same_day_cutoff_minutes();
			if ( $cutoff < 0 || (int) $now->format( 'G' ) * 60 + (int) $now->format( 'i' ) < $cutoff ) {
				return '';
			}

			return sprintf(
				/* translators: 1: cutoff time, 2: earliest pickup date */
				__( 'Same-day rentals can only be booked until %1$s. The earliest available pickup date is %2$s.', 'booking-and-rental-manager-for-woocommerce' ),
				wp_date( get_option( 'time_format' ), $now->setTime( intdiv( $cutoff, 60 ), $cutoff % 60 )->getTimestamp(), $timezone ),
				$tomorrow
			);
		}
	}
	if ( ! function_exists( 'rbfw_pickup_time_unavailable' ) ) {
		/**
		 * Why a pickup at a given date and time can no longer be booked, using the
		 * WordPress timezone: 'past' when it has already started, 'lead_time' when it
		 * starts inside the item's Buffer Time Before window, or '' when it is bookable.
		 *
		 * The same rule the pickup-time dropdown applies in the browser, for callers that
		 * know the exact start time (Single Day fixed-time rental options, add-to-cart).
		 * Items with a fixed rental period ("Enable start and end date" = No) are skipped,
		 * as in rbfw_pickup_date_error().
		 *
		 * @param int                    $rbfw_id     Rental item id.
		 * @param string                 $pickup_date Pickup date (Y-m-d).
		 * @param string                 $pickup_time Pickup time (H:i, h:i a, ...).
		 * @param DateTimeImmutable|null $now         Current time (for tests).
		 * @return string '' | 'past' | 'lead_time'
		 */
		function rbfw_pickup_time_unavailable( $rbfw_id, $pickup_date, $pickup_time, $now = null ) {
			$pickup_date = trim( (string) $pickup_date );
			$pickup_time = trim( (string) $pickup_time );
			if ( '' === $pickup_date || '' === $pickup_time ) {
				return '';
			}
			if ( $rbfw_id && 'no' === get_post_meta( $rbfw_id, 'rbfw_enable_start_end_date', true ) ) {
				return '';
			}

			$timezone = wp_timezone();
			$now      = $now instanceof DateTimeImmutable ? $now->setTimezone( $timezone ) : new DateTimeImmutable( 'now', $timezone );
			try {
				$pickup = new DateTimeImmutable( substr( $pickup_date, 0, 10 ) . ' ' . $pickup_time, $timezone );
			} catch ( Exception $e ) {
				return ''; // Unparseable: the other booking validators handle bad input.
			}

			if ( $pickup <= $now ) {
				return 'past';
			}
			$buffer_hours = $rbfw_id ? absint( get_post_meta( $rbfw_id, 'rbfw_buffer_time', true ) ) : 0;
			if ( $buffer_hours && $pickup < $now->modify( '+' . $buffer_hours . ' hours' ) ) {
				return 'lead_time';
			}

			return '';
		}
	}
	// Deprecated function - use esc_html_e() instead
	function rbfw_string( $option_name, $default_string ) {
		echo esc_html( $default_string );
	}
	// Deprecated function - use __() instead
	function rbfw_string_return( $option_name, $default_string ) {
		return $default_string;
	}
	function rbfw_get_datetime( $date, $type = 'date-time-text' ) {
		global $rbfw;

		return $rbfw->get_datetime( $date, $type );
	}
	if ( ! function_exists( 'rbfw_booking_has_time' ) ) {
		/**
		 * Whether a stored booking time value represents a real, meaningful time.
		 *
		 * Day-wise (non-hourly) rentals store no time — the value is either an
		 * empty string or a midnight placeholder ("00:00" / "00:00:00"). Use this
		 * to decide whether the time should be shown/edited anywhere in the UI.
		 *
		 * @param string $time Raw stored time value.
		 * @return bool True when the value is a real time; false for empty/midnight.
		 */
		function rbfw_booking_has_time( $time ) {
			$time = trim( (string) $time );
			return '' !== $time && '00:00' !== $time && '00:00:00' !== $time;
		}
	}
	function rbfw_check_product_exists( $id ) {
		return is_string( get_post_status( $id ) );
	}
	if ( ! function_exists( 'mep_get_date_diff' ) ) {
		function mep_get_date_diff( $start_datetime, $end_datetime ) {
			$current   = gmdate( 'Y-m-d H:i', strtotime( $start_datetime ) );
			$newformat = gmdate( 'Y-m-d H:i', strtotime( $end_datetime ) );
			$datetime1 = new DateTime( $newformat );
			$datetime2 = new DateTime( $current );
			$interval  = date_diff( $datetime2, $datetime1 );
			if ( $start_datetime == $end_datetime ) {
				$days = 1;
			} else {
				$days = $interval->days;
			}
			if ( ! empty( $interval->h ) ) {
				$hours = $interval->h;
			} else {
				$hours = 0;
			}
			if ( ! empty( $interval->i ) ) {
				$minutes = $interval->i;
			} else {
				$minutes = 0;
			}

			return [ $days, $hours, $minutes ];
		}
	}
// Getting event exprie date & time
	if ( ! function_exists( 'rbfw_day_diff_status' ) ) {
		function rbfw_day_diff_status( $start_datetime, $end_datetime ) {
			$current   = gmdate( 'Y-m-d H:i', strtotime( $start_datetime ) );
			$newformat = gmdate( 'Y-m-d H:i', strtotime( $end_datetime ) );
			$datetime1 = new DateTime( $newformat );
			$datetime2 = new DateTime( $current );
			$interval  = date_diff( $datetime2, $datetime1 );
			if ( current_time( 'Y-m-d H:i' ) > $newformat ) {
				return "<span class=err>Expired</span>";
			} else {
				$days    = $interval->days;
				$hours   = $interval->h;
				$minutes = $interval->i;
				if ( $days > 0 ) {
					global $rbfw;
					$dd = $days . ' ' . esc_html__( 'Days', 'booking-and-rental-manager-for-woocommerce' );
				} else {
					$dd = "";
				}
				if ( $hours > 0 ) {
					$hh = $hours . ' ' . esc_html__( 'hours', 'booking-and-rental-manager-for-woocommerce' );
				} else {
					$hh = "";
				}
				if ( $minutes > 0 ) {
					$mm = $minutes . ' ' . esc_html__( 'minutes', 'booking-and-rental-manager-for-woocommerce' );
				} else {
					$mm = "";
				}

				return "<span class='active'>" . esc_html( $dd ) . " " . esc_html( $hh ) . " " . esc_html( $mm ) . "</span>";
			}
		}
	}
	add_action( 'rbfw_availabe_label', 'rbfw_show_availabe_label', 10, 2 );
	function rbfw_show_availabe_label( $availabe_type_seat, $rbfw_id ) {
		static $stock_status_cache = array();
		if ( ! isset( $stock_status_cache[ $rbfw_id ] ) ) {
			$val = get_post_meta( $rbfw_id, 'rbfw_inventory_manage', true );
			$stock_status_cache[ $rbfw_id ] = $val ? $val : 'yes';
		}
		$stock_status = $stock_status_cache[ $rbfw_id ];
		if ( $stock_status == 'yes' ) {
			?>
            <p class='rbfw_availabe_seat_label'><?php echo esc_html( $availabe_type_seat ) . ' ';
					rbfw_string( 'rbfw_string_availabe', esc_html__( 'Availabe', 'booking-and-rental-manager-for-woocommerce' ) ); ?></p>
			<?php
		}
	}
	add_filter( 'manage_rbfw_item_posts_columns', 'rbfw_item_col_mod_head' );
	function rbfw_item_col_mod_head( $columns ) {
		// unset( $columns['taxonomy-rbfw_item_cat'] );
		// unset( $columns['taxonomy-rbfw_item_org'] );
		unset( $columns['taxonomy-rbfw_item_location'] );

		// $columns['mep_event_date'] = esc_html__( 'Event Start Date', 'mage-eventpress' );
		return $columns;
	}
	function rbfw_create_tag_taxonomy() {
		$labels = array(
			'name'              => esc_html__( 'Tags', 'booking-and-rental-manager-for-woocommerce' ),
			'singular_name'     => esc_html__( 'Tags', 'booking-and-rental-manager-for-woocommerce' ),
			'search_items'      => esc_html__( 'Search Tags', 'booking-and-rental-manager-for-woocommerce' ),
			'all_items'         => esc_html__( 'All Tags', 'booking-and-rental-manager-for-woocommerce' ),
			'parent_item'       => esc_html__( 'Parent Tag', 'booking-and-rental-manager-for-woocommerce' ),
			'parent_item_colon' => esc_html__( 'Parent Tag:', 'booking-and-rental-manager-for-woocommerce' ),
			'edit_item'         => esc_html__( 'Edit Tag', 'booking-and-rental-manager-for-woocommerce' ),
			'update_item'       => esc_html__( 'Update Tag', 'booking-and-rental-manager-for-woocommerce' ),
			'add_new_item'      => esc_html__( 'Add New Tag', 'booking-and-rental-manager-for-woocommerce' ),
			'new_item_name'     => esc_html__( 'New Tag Name', 'booking-and-rental-manager-for-woocommerce' ),
			'menu_name'         => esc_html__( 'Tags', 'booking-and-rental-manager-for-woocommerce' ),
		);

	}
	add_action( 'init', 'rbfw_create_tag_taxonomy', 0 );
	if ( ! function_exists( 'mage_array_strip' ) ) {
		function mage_array_strip( $array_or_string ) {
			if ( is_string( $array_or_string ) ) {
				$array_or_string = sanitize_text_field( htmlentities( nl2br( $array_or_string ) ) );
			} elseif ( is_array( $array_or_string ) ) {
				foreach ( $array_or_string as $key => &$value ) {
					if ( is_array( $value ) ) {
						$value = mage_array_strip( $value );
					} else {
						$value = sanitize_text_field( htmlentities( nl2br( $value ) ) );
					}
				}
			}

			return $array_or_string;
		}
	}
	/************************
	 * GET RENT FAQ's Content
	 *************************/
	add_action( 'rbfw_the_faq_only', 'rbfw_get_faq_func' );
	function rbfw_get_faq_func( $post_id ) {
		if ( empty( $post_id ) ) {
			return;
		}
		$rbfw_faq_arr = get_post_meta( $post_id, 'mep_event_faq', true );
		if ( ! empty( $rbfw_faq_arr ) ) {
			$rbfw_faq_visible_count = 5;
			$rbfw_faq_total         = count( $rbfw_faq_arr );
			?>
            <div id="rbfw_faq_accordion">
				<?php foreach ( $rbfw_faq_arr as $rbfw_faq_index => $faq ) {
					$rbfw_faq_item_class = 'rbfw_faq_item';
					if ( $rbfw_faq_index >= $rbfw_faq_visible_count ) {
						$rbfw_faq_item_class .= ' rbfw_faq_item_more';
					}
					?>
                    <div class="<?php echo esc_attr( $rbfw_faq_item_class ); ?>">
						<?php if ( ! empty( $faq['rbfw_faq_title'] ) ): ?>
                            <h3 class="rbfw_faq_header"><?php echo esc_html( $faq['rbfw_faq_title'] ); ?> <i class="fas fa-plus"></i></h3>
						<?php endif; ?>
                        <div class="rbfw_faq_content_wrapper">
                            <div class="rbfw_faq_img">
								<?php
									if ( ! empty( $faq['rbfw_faq_img'] ) ):
										$rbfw_img_id_arr = explode( ",", $faq['rbfw_faq_img'] );
										foreach ( $rbfw_img_id_arr as $attachment_id ) {
											$url = wp_get_attachment_url( $attachment_id );
											echo '<img src="' . esc_url( $url ) . '"/>';
										}
									endif;
								?>
                            </div>
                            <p class="rbfw_faq_desc">
								<?php
									if ( ! empty( $faq['rbfw_faq_content'] ) ):
										echo rbfw_faq_kses( $faq['rbfw_faq_content'] );
									endif;
								?>
                            </p>
                        </div>
                    </div>
				<?php } ?>
            </div>
			<?php if ( $rbfw_faq_total > $rbfw_faq_visible_count ): ?>
            <button type="button" class="rbfw_faq_load_more"><?php esc_html_e( 'Load More', 'booking-and-rental-manager-for-woocommerce' ); ?></button>
			<?php endif; ?>
            <script>
                jQuery(document).ready(function ($) {
                    
                });
            </script>
			<?php
		}
	}
// Post Share meta function
	add_action( 'rbfw_product_meta', 'rbfw_post_share_meta' );
	function rbfw_post_share_meta( $post_id ) {
		// Check if share section is enabled in settings
		$share_section_enabled = rbfw_get_option('rbfw_share_section_enable', 'rbfw_basic_gen_settings', 'yes');

		// If share section is disabled, don't display it
		if ( $share_section_enabled !== 'yes' ) {
			return;
		}

		$gen_settings      = get_option( 'rbfw_basic_gen_settings', array() );
		$default_platforms = array( 'facebook', 'twitter', 'pinterest', 'linkedin' );
		if ( is_array( $gen_settings ) && array_key_exists( 'rbfw_share_platforms', $gen_settings ) ) {
			$enabled_platforms = is_array( $gen_settings['rbfw_share_platforms'] )
				? array_values( array_filter( $gen_settings['rbfw_share_platforms'] ) )
				: array();
		} else {
			$enabled_platforms = $default_platforms;
		}

		// Get current post URL & title
		$rbfwURL       = rawurlencode( get_permalink( $post_id ) );
		$rbfwTitle     = rawurlencode( html_entity_decode( get_the_title( $post_id ), ENT_COMPAT, 'UTF-8' ) );
		$rbfwThumbnail = wp_get_attachment_image_src( get_post_thumbnail_id( $post_id ), 'full' );
		$media_url     = $rbfwThumbnail ? rawurlencode( $rbfwThumbnail[0] ) : '';

		// Bundled Font Awesome is 6.1.1 (pre-X rebrand), so render the X mark inline.
		$x_svg = '<svg viewBox="0 0 24 24" width="12" height="12" fill="currentColor" aria-hidden="true"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>';

		$all_platforms = array(
			'facebook'  => array(
				'url'   => 'https://www.facebook.com/sharer/sharer.php?u=' . $rbfwURL,
				'label' => __( 'Share on Facebook', 'booking-and-rental-manager-for-woocommerce' ),
				'icon'  => '<i class="fab fa-facebook-f" aria-hidden="true"></i>',
			),
			'twitter'   => array(
				'url'   => 'https://x.com/intent/tweet?text=' . $rbfwTitle . '&url=' . $rbfwURL,
				'label' => __( 'Share on X', 'booking-and-rental-manager-for-woocommerce' ),
				'icon'  => $x_svg,
			),
			'pinterest' => array(
				'url'   => 'https://www.pinterest.com/pin/create/button/?url=' . $rbfwURL . '&media=' . $media_url . '&description=' . $rbfwTitle,
				'label' => __( 'Share on Pinterest', 'booking-and-rental-manager-for-woocommerce' ),
				'icon'  => '<i class="fab fa-pinterest-p" aria-hidden="true"></i>',
			),
			'linkedin'  => array(
				'url'   => 'https://www.linkedin.com/shareArticle?mini=true&url=' . $rbfwURL . '&title=' . $rbfwTitle,
				'label' => __( 'Share on LinkedIn', 'booking-and-rental-manager-for-woocommerce' ),
				'icon'  => '<i class="fab fa-linkedin" aria-hidden="true"></i>',
			),
			'whatsapp'  => array(
				'url'   => 'https://wa.me/?text=' . $rbfwTitle . '%20' . $rbfwURL,
				'label' => __( 'Share on WhatsApp', 'booking-and-rental-manager-for-woocommerce' ),
				'icon'  => '<i class="fab fa-whatsapp" aria-hidden="true"></i>',
			),
		);

		$platforms_to_render = array();
		foreach ( $enabled_platforms as $slug ) {
			if ( isset( $all_platforms[ $slug ] ) ) {
				$platforms_to_render[ $slug ] = $all_platforms[ $slug ];
			}
		}

		/**
		 * Filter the social platforms rendered in the single rental Share bar.
		 *
		 * @param array $platforms_to_render Associative array of slug => [url, label, icon].
		 * @param int   $post_id             Rental item post ID.
		 */
		$platforms_to_render = apply_filters( 'rbfw_post_share_platforms', $platforms_to_render, $post_id );

		if ( empty( $platforms_to_render ) ) {
			return;
		}
		?>
        <div class="rbfw-post-sharing">
			<span><?php esc_html_e('Share','booking-and-rental-manager-for-woocommerce'); ?></span>
			<?php foreach ( $platforms_to_render as $platform ) : ?>
				<a href="<?php echo esc_url( $platform['url'] ); ?>" target="_blank" rel="noopener noreferrer" aria-label="<?php echo esc_attr( $platform['label'] ); ?>" title="<?php echo esc_attr( $platform['label'] ); ?>">
					<?php echo $platform['icon']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static icon markup. ?>
				</a>
			<?php endforeach; ?>
        </div>
		<?php
	}
// Related products function
	add_action( 'rbfw_related_products', 'rbfw_related_products' );
	function rbfw_related_products( $post_id ) {
		if ( empty( $post_id ) ) {
			return;
		}
		global $rbfw;
		$rbfw_related_post_raw = get_post_meta( $post_id, 'rbfw_releted_rbfw', true );
		$rbfw_related_post_arr = $rbfw_related_post_raw ? rbfw_safe_unserialize( $rbfw_related_post_raw ) : array();
		$hourly_rate_label     = (
        ( $rbfw->get_option_trans( 'rbfw_text_hourly_rate', 'rbfw_basic_translation_settings' ) && want_loco_translate() == 'no' )
            ? esc_html( $rbfw->get_option_trans( 'rbfw_text_hourly_rate', 'rbfw_basic_translation_settings' ) )
            : esc_html__( 'Hourly rate', 'booking-and-rental-manager-for-woocommerce' )
        );
		$prices_start_at       = ($rbfw->get_option_trans( 'rbfw_text_prices_start_at', 'rbfw_basic_translation_settings' ) && want_loco_translate() == 'no' )
            ? esc_html( $rbfw->get_option_trans( 'rbfw_text_prices_start_at', 'rbfw_basic_translation_settings' ) )
            : esc_html__( 'Prices start at', 'booking-and-rental-manager-for-woocommerce' );
		if ( isset( $rbfw_related_post_arr ) && ! empty( $rbfw_related_post_arr ) ) {
			update_postmeta_cache( array_map( 'intval', $rbfw_related_post_arr ) );
			$daily_rate_label = ( $rbfw->get_option_trans( 'rbfw_text_daily_rate', 'rbfw_basic_translation_settings' ) && want_loco_translate() == 'no' )
				? esc_html( $rbfw->get_option_trans( 'rbfw_text_daily_rate', 'rbfw_basic_translation_settings' ) )
				: esc_html__( 'Daily rate', 'booking-and-rental-manager-for-woocommerce' );
			?>
            <h3 class="rbfw-related-product-heading">
				<?php rbfw_string( 'rbfw_text_related_items', esc_html__( 'Related Items', 'booking-and-rental-manager-for-woocommerce' ) ); ?>
            </h3>
            <div class="owl-carousel rbfw-related-product">
				<?php foreach ( $rbfw_related_post_arr as $rbfw_related_post_id ) {
					$rbfw_rent_type = get_post_meta( $rbfw_related_post_id, 'rbfw_item_type', true );
					$gallery_images = get_post_meta( $rbfw_related_post_id, 'rbfw_gallery_images', true );
					if ( isset( $gallery_images[0] ) ) {
						$gallery_image = wp_get_attachment_url( $gallery_images[0] );
					} else {
						$gallery_image = RBFW_PLUGIN_URL . '/assets/images/no_image.png';
					}
					$thumb_url               = ! empty( get_the_post_thumbnail_url( $rbfw_related_post_id, 'full' ) ) ? get_the_post_thumbnail_url( $rbfw_related_post_id, 'full' ) : $gallery_image;
					$title                   = get_the_title( $rbfw_related_post_id );
					$rbfw_enable_hourly_rate_raw = get_post_meta( $rbfw_related_post_id, 'rbfw_enable_hourly_rate', true );
					$rbfw_enable_hourly_rate = $rbfw_enable_hourly_rate_raw ? $rbfw_enable_hourly_rate_raw : 'no';
					if ( $rbfw_enable_hourly_rate == 'no' ) {
						$the_price_label = $daily_rate_label;
					} else {
						$the_price_label = $hourly_rate_label;
					}
					if ( $rbfw_enable_hourly_rate == 'yes' ) {
						$price     = (float) get_post_meta( $rbfw_related_post_id, 'rbfw_hourly_rate', true );
						$price_sun = (float) get_post_meta( $rbfw_related_post_id, 'rbfw_sun_hourly_rate', true );
						$price_mon = (float) get_post_meta( $rbfw_related_post_id, 'rbfw_mon_hourly_rate', true );
						$price_tue = (float) get_post_meta( $rbfw_related_post_id, 'rbfw_tue_hourly_rate', true );
						$price_wed = (float) get_post_meta( $rbfw_related_post_id, 'rbfw_wed_hourly_rate', true );
						$price_thu = (float) get_post_meta( $rbfw_related_post_id, 'rbfw_thu_hourly_rate', true );
						$price_fri = (float) get_post_meta( $rbfw_related_post_id, 'rbfw_fri_hourly_rate', true );
						$price_sat = (float) get_post_meta( $rbfw_related_post_id, 'rbfw_sat_hourly_rate', true );
					} else {
						$price     = (float) get_post_meta( $rbfw_related_post_id, 'rbfw_daily_rate', true );
						$price_sun = (float) get_post_meta( $rbfw_related_post_id, 'rbfw_sun_daily_rate', true );
						$price_mon = (float) get_post_meta( $rbfw_related_post_id, 'rbfw_mon_daily_rate', true );
						$price_tue = (float) get_post_meta( $rbfw_related_post_id, 'rbfw_tue_daily_rate', true );
						$price_wed = (float) get_post_meta( $rbfw_related_post_id, 'rbfw_wed_daily_rate', true );
						$price_thu = (float) get_post_meta( $rbfw_related_post_id, 'rbfw_thu_daily_rate', true );
						$price_fri = (float) get_post_meta( $rbfw_related_post_id, 'rbfw_fri_daily_rate', true );
						$price_sat = (float) get_post_meta( $rbfw_related_post_id, 'rbfw_sat_daily_rate', true );
					}
					$price       = (float) $price;
					$enabled_sun = get_post_meta( $rbfw_related_post_id, 'rbfw_enable_sun_day', true ) ?: 'yes';
					$enabled_mon = get_post_meta( $rbfw_related_post_id, 'rbfw_enable_mon_day', true ) ?: 'yes';
					$enabled_tue = get_post_meta( $rbfw_related_post_id, 'rbfw_enable_tue_day', true ) ?: 'yes';
					$enabled_wed = get_post_meta( $rbfw_related_post_id, 'rbfw_enable_wed_day', true ) ?: 'yes';
					$enabled_thu = get_post_meta( $rbfw_related_post_id, 'rbfw_enable_thu_day', true ) ?: 'yes';
					$enabled_fri = get_post_meta( $rbfw_related_post_id, 'rbfw_enable_fri_day', true ) ?: 'yes';
					$enabled_sat = get_post_meta( $rbfw_related_post_id, 'rbfw_enable_sat_day', true ) ?: 'yes';
					$current_day = gmdate( 'D' );
					if ( $current_day == 'Sun' && $enabled_sun == 'yes' ) {
						$price = (float) $price_sun;
					} elseif ( $current_day == 'Mon' && $enabled_mon == 'yes' ) {
						$price = (float) $price_mon;
					} elseif ( $current_day == 'Tue' && $enabled_tue == 'yes' ) {
						$price = (float) $price_tue;
					} elseif ( $current_day == 'Wed' && $enabled_wed == 'yes' ) {
						$price = (float) $price_wed;
					} elseif ( $current_day == 'Thu' && $enabled_thu == 'yes' ) {
						$price = (float) $price_thu;
					} elseif ( $current_day == 'Fri' && $enabled_fri == 'yes' ) {
						$price = (float) $price_fri;
					} elseif ( $current_day == 'Sat' && $enabled_sat == 'yes' ) {
						$price = (float) $price_sat;
					} else {
						$price = (float) $price;
					}
					$current_date   = gmdate( 'Y-m-d' );
					$rbfw_sp_prices = get_post_meta( $rbfw_related_post_id, 'rbfw_seasonal_prices', true );
					if ( ! empty( $rbfw_sp_prices ) ) {
						$sp_array = [];
						$i        = 0;
						foreach ( $rbfw_sp_prices as $value ) {
							$rbfw_sp_start_date               = $value['rbfw_sp_start_date'];
							$rbfw_sp_end_date                 = $value['rbfw_sp_end_date'];
							$rbfw_sp_price_h                  = $value['rbfw_sp_price_h'];
							$rbfw_sp_price_d                  = $value['rbfw_sp_price_d'];
							$sp_array[ $i ]['sp_dates']       = rbfw_getBetweenDates( $rbfw_sp_start_date, $rbfw_sp_end_date );
							$sp_array[ $i ]['sp_hourly_rate'] = $rbfw_sp_price_h;
							$sp_array[ $i ]['sp_daily_rate']  = $rbfw_sp_price_d;
							$i ++;
						}
						foreach ( $sp_array as $sp_arr ) {
							if ( in_array( $current_date, $sp_arr['sp_dates'] ) ) {
								if ( $rbfw_enable_hourly_rate == 'yes' ) {
									$price = (float) $sp_arr['sp_hourly_rate'];
								} else {
									$price = (float) $sp_arr['sp_daily_rate'];
								}
							}
						}
					}
					$permalink = get_the_permalink( $rbfw_related_post_id );
					/* Resort Type */
					$rbfw_room_data = get_post_meta( $rbfw_related_post_id, 'rbfw_resort_room_data', true );
					if ( ! empty( $rbfw_room_data ) && $rbfw_rent_type == 'resort' ):
						$rbfw_daylong_rate  = [];
						$rbfw_daynight_rate = [];
						foreach ( $rbfw_room_data as $key => $value ) {
							if ( ! empty( $value['rbfw_room_daylong_rate'] ) ) {
								$rbfw_daylong_rate[] = $value['rbfw_room_daylong_rate'];
							}
							if ( ! empty( $value['rbfw_room_daynight_rate'] ) ) {
								$rbfw_daynight_rate[] = $value['rbfw_room_daynight_rate'];
							}
						}
						$merged_arr = array_merge( $rbfw_daylong_rate, $rbfw_daynight_rate );
						if ( ! empty( $merged_arr ) ) {
							$smallest_price = min( $merged_arr );
							$smallest_price = (float) $smallest_price;
						} else {
							$smallest_price = 0;
						}
						$price = $smallest_price;
					endif;
					/* Single Day/Appointment Type */
					$rbfw_bike_car_sd_data = get_post_meta( $rbfw_related_post_id, 'rbfw_bike_car_sd_data', true );
					if ( ! empty( $rbfw_bike_car_sd_data ) && ( $rbfw_rent_type == 'bike_car_sd' || $rbfw_rent_type == 'appointment' ) ):
						$rbfw_price_arr = [];
						foreach ( $rbfw_bike_car_sd_data as $key => $value ) {
							if ( ! empty( $value['price'] ) ) {
								$rbfw_price_arr[] = $value['price'];
							}
						}
						if ( ! empty( $rbfw_price_arr ) ) {
							$smallest_price = min( $rbfw_price_arr );
							$smallest_price = (float) $smallest_price;
						} else {
							$smallest_price = 0;
						}
						$price = $smallest_price;
					endif;
					?>
                    <div class="item">
                        <div class="rbfw-related-product-inner">
                            <div class="rbfw-related-product-thumb-wrap">
                                <a href="<?php echo esc_url( $permalink ); ?>">
                                    <div class="rbfw-related-product-thumb">
                                        <img src="<?php echo esc_url( $thumb_url ); ?>" alt="<?php esc_attr_e( 'Featured Image', 'booking-and-rental-manager-for-woocommerce' ); ?>">
                                    </div>
                                </a>
                            </div>
                            <div class="rbfw-related-product-content-wrapper">
                                <div class="rbfw-related-product-content-inner">
                                    <h3 class="rbfw-related-product-title-wrap">
                                        <a href="<?php echo esc_url( $permalink ); ?>"><?php echo esc_html( $title ); ?></a>
                                    </h3>
									<?php if ( $rbfw_rent_type != 'resort' && $rbfw_rent_type != 'bike_car_sd' && $rbfw_rent_type != 'appointment' ): ?>
                                        <div class="rbfw-related-product-price-wrap"><?php echo esc_html( $prices_start_at ); ?>: <?php echo wp_kses( wc_price($price) , rbfw_allowed_html()); ?></div>
									<?php endif; ?>

									<?php if ( $rbfw_rent_type == 'resort' && ! empty( $rbfw_room_data ) ): ?>
                                        <div class="rbfw-related-product-price-wrap"><?php echo esc_html( $prices_start_at ); ?>: <?php echo wp_kses( wc_price($price) , rbfw_allowed_html()); ?></div>
									<?php endif; ?>

									<?php if ( ( $rbfw_rent_type == 'bike_car_sd' || $rbfw_rent_type == 'appointment' ) && ! empty( $rbfw_bike_car_sd_data ) ): ?>
                                        <div class="rbfw-related-product-price-wrap"><?php echo esc_html( $prices_start_at ); ?>: <?php echo wp_kses( wc_price($price) , rbfw_allowed_html()); ?></div>
									<?php endif; ?>
                                </div>
                                <div class="rbfw-related-product-btn-wrap">
                                    <a href="<?php echo esc_url( $permalink ); ?>" class="rbfw-related-product-btn">
										<?php rbfw_string( 'rbfw_text_read_more', esc_html__( 'Read More', 'booking-and-rental-manager-for-woocommerce' ) ); ?>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
				<?php } ?>
            </div>
            <script>
                jQuery(document).ready(function () {
                    jQuery(".owl-carousel.rbfw-related-product").owlCarousel({
                        loop: true,
                        margin: 20,
                        responsiveClass: true,
                        responsive: {
                            0: {
                                items: 1,
                                nav: true,
                                margin: 0
                            },
                            600: {
                                items: 3,
                                nav: false,
                                margin: 20
                            },
                            1000: {
                                items: 3,
                                nav: true,
                                loop: true,
                                margin: 20
                            }
                        }
                    });
                });
            </script>
			<?php
		}
	}
	add_action( 'wp_footer', 'rbfw_footer_scripts' );
	function rbfw_footer_scripts() {
		global $rbfw;
		global $post;
		$post_id = ! empty( $post->ID ) ? $post->ID : '';
		if ( empty( $post_id ) ) {
			return;
		}
		$post_type = get_post_type( $post_id );
		if ( $post_type == 'rbfw_item' ) {
			?>
            <script>
                jQuery(document).ready(function () {
                    // tab tooltip
                    let highlighted_features = "<?php esc_html_e( 'Highlighted Features', 'booking-and-rental-manager-for-woocommerce' ); ?>";
                    let description = "<?php esc_html_e( 'Description', 'booking-and-rental-manager-for-woocommerce' ); ?>";
                    let faq = "<?php esc_html_e( 'Frequently Asked Questions', 'booking-and-rental-manager-for-woocommerce' ); ?>";
                    let reviews = "<?php esc_html_e( 'Reviews', 'booking-and-rental-manager-for-woocommerce' ); ?>";
                    // tippy('.rbfw-features', {content: highlighted_features,theme: 'blue',placement: 'right'});
                    // tippy('.rbfw-description', {content: description,theme: 'blue',placement: 'right'});
                    // tippy('.rbfw-faq', {content: faq,theme: 'blue',placement: 'right'});
                    // tippy('.rbfw-review', {content: reviews,theme: 'blue',placement: 'right'});
                    // end tab tooltip
                });
            </script>
			<?php
		}
	}
	/***************************************************
	 * Transfer Highlighed features to feature category
	 ***************************************************/
	add_action( 'wp_loaded', 'rbfw_highlighted_features_func' );
	function rbfw_highlighted_features_func() {
		$args      = array(
			'post_type'      => 'rbfw_item',
			'posts_per_page' => - 1
		);
		$the_query = new WP_Query( $args );
		if ( ! empty( $the_query ) ) {
			foreach ( $the_query->posts as $result ) {
				$post_id               = $result->ID;
				$highlights_features   = get_post_meta( $post_id, 'rbfw_highlights_texts', true );
				$rbfw_feature_category = get_post_meta( $post_id, 'rbfw_feature_category', true );
				if ( ! empty( $highlights_features ) ) {
					$the_array                 = [];
					$label                     = rbfw_string_return( 'rbfw_text_hightlighted_features', 'Highlighted Features' );
					$the_array[0]['cat_title'] = $label;
					$c                         = 0;
					foreach ( $highlights_features as $features ) {
						$icon                                        = $features['icon'];
						$title                                       = $features['title'];
						$the_array[0]['cat_features'][ $c ]['icon']  = $icon;
						$the_array[0]['cat_features'][ $c ]['title'] = $title;
						$c ++;
					}
					update_post_meta( $post_id, 'rbfw_feature_category', $the_array );
					delete_post_meta( $post_id, 'rbfw_highlights_texts' );
				}
			}
		}
	}
	add_action( 'admin_footer', 'rbfw_footer_admin_scripts' );
	function rbfw_footer_admin_scripts() {
		$icon_library      = new rbfw_icon_library();
		$icon_library_list = $icon_library->rbfw_fontawesome_icons();
		?>
        <script>
		jQuery(document).ready(function () {
			jQuery('.rbfw_load_more_icons').click(function (e) {
				e.preventDefault();
				let data_loaded = parseInt(jQuery('#rbfw_features_icon_list_wrapper').attr('data-loaded'));
				var data = {
					'action': 'rbfw_load_more_icons',
					'data_loaded': data_loaded,
                    'nonce': rbfw_ajax_admin.nonce_load_more_icons
				};
				jQuery.ajax({
					type: 'POST',
					url: <?php echo json_encode(esc_url(admin_url('admin-ajax.php'))); ?>, // Escape URL
					data: {
						'action': 'rbfw_load_more_icons',
						'data_loaded': data_loaded,
                        'nonce': rbfw_ajax_admin.nonce_load_more_icons
					},
					beforeSend: function () {
						jQuery('.rbfw_load_more_icons').append('<span class="rbfw_load_more_icons_loader"><i class="fas fa-spinner fa-spin"></i></span>');
					},
					success: function (response) {
						console.log('response', response);
						jQuery('.rbfw_load_more_icons_loader').remove();
						// Escape response to ensure no unwanted HTML or scripts
						jQuery('.rbfw_features_icon_list_body').append(response);
						data_loaded = data_loaded + 100;
						jQuery('#rbfw_features_icon_list_wrapper').attr('data-loaded', data_loaded);
						if (response == '') {
							jQuery('.rbfw_load_more_icons').hide();
						}
						// Selected Feature Icon Action
						jQuery(document).on('click', '#rbfw_features_icon_list_wrapper label', function (e) {
							e.stopImmediatePropagation();
							let selected_label = jQuery(this);
							let selected_val = jQuery('input', this).val();
							let selected_data_key = jQuery("#rbfw_features_icon_list_wrapper").attr('data-key');
							let selected_data_cat = jQuery("#rbfw_features_icon_list_wrapper").attr('data-cat');
							jQuery('#rbfw_features_icon_list_wrapper label').removeClass('selected');
							jQuery('.rbfw_feature_category_table tr[data-cat="' + selected_data_cat + '"]').find('.rbfw_feature_icon_preview[data-key="' + selected_data_key + '"]').empty();
							jQuery(selected_label).addClass('selected');
							// Escape values for attributes and DOM
							jQuery('.rbfw_feature_category_table tr[data-cat="' + selected_data_cat + '"]').find('.rbfw_feature_icon[data-key="' + selected_data_key + '"]').val(selected_val);
							jQuery('.rbfw_feature_category_table tr[data-cat="' + selected_data_cat + '"]').find('.rbfw_feature_icon_preview[data-key="' + selected_data_key + '"]').append('<i class="' + selected_val + '"></i>');
						});
					},
					error: function (response) {
						console.log(response);
					}
				});
			});
		});
	</script>

        <div id="rbfw_features_icon_list_wrapper" class="mage_modal rbfw_features_icon_list_wrapper_modal" data-loaded="100">
            <div class="rbfw_features_icon_list_header">
                <div class="rbfw_features_icon_list_header_group">
                    <a href="#rbfw_features_icon_list_wrapper" rel="mage_modal:close" class="rbfw_feature_icon_list_close_button"><?php esc_html_e( 'Close', 'booking-and-rental-manager-for-woocommerce' ); ?></a>
                </div>
                <div class="rbfw_features_icon_list_header_group">
                    <input type="text" id="rbfw_features_search_icon" placeholder="<?php esc_attr_e( 'Search Icon...', 'booking-and-rental-manager-for-woocommerce' ); ?>">
                </div>
            </div>
            <hr>
            <div class="rbfw_features_icon_list_body">
				<?php
					$i = 1;
					foreach ( $icon_library_list as $key => $value ) {
						if ( $i <= 100 ) {
							$input_id = str_replace( ' ', '', $key );
							?>
                            <label for="<?php echo esc_attr( $input_id ); ?>" data-id="<?php echo esc_attr( $value ); ?>">
                                <input type="radio" name="rbfw_icon" id="<?php echo esc_attr( $input_id ); ?>" value="<?php echo esc_attr( $key ); ?>">
                                <i class="<?php echo esc_attr( $key ); ?>"></i>
                            </label>
							<?php
						}
						$i ++;
					}
				?>
            </div>
            <a class="ppof-button rbfw_load_more_icons"><i class="fas fa-circle-plus"></i> <?php esc_html_e( 'Load More Icon', 'booking-and-rental-manager-for-woocommerce' ); ?></a>
        </div>
        <style>
			#rbfw_features_icon_list_wrapper.mage_modal {
				display: none;
			}
			.rbfw_load_more_icons_loader {
				margin-left: 5px;
			}
        </style>
		<?php
	}
	add_action( 'wp_ajax_rbfw_load_more_icons', 'rbfw_load_more_icons_func' );
	function rbfw_load_more_icons_func() {

		/*if ( ! ( isset( $_POST['nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'rbfw_ajax_action' ) ) ) {
			return;
		}*/

        check_ajax_referer( 'rbfw_load_more_icons_action', 'nonce' );

        $data_loaded       = isset( $_POST['data_loaded'] ) ? sanitize_text_field( sanitize_text_field( wp_unslash( $_POST['data_loaded'] ) ) ) : '';
		$icon_library      = new rbfw_icon_library();
		$icon_library_list = $icon_library->rbfw_fontawesome_icons();

		ob_start();
		$i      = 0;
		$target = $data_loaded + 100;
		foreach ( $icon_library_list as $key => $value ) {
			if ( ( $i > $data_loaded ) && ( $i <= $target ) ) {
				$input_id = str_replace( ' ', '', $key );
				?>
                <label for="<?php echo esc_attr( $input_id ); ?>" data-id="<?php echo esc_attr( $value ); ?>">
                    <input type="radio" name="rbfw_icon" id="<?php echo esc_attr( $input_id ); ?>" value="<?php echo esc_attr( $key ); ?>">
                    <i class="<?php echo esc_attr( $key ); ?>"></i>
                </label>
				<?php
			}
			$i ++;
		}
		$content = ob_get_clean();
		echo wp_kses( $content , rbfw_allowed_html());
		wp_die();
	}
	/*******************************************
	 * Remove the template meta box from sidebar
	 *******************************************/
	add_action( 'do_meta_boxes', 'rbfw_remove_template_meta_box' );
	function rbfw_remove_template_meta_box() {
		$custom_post_type = 'rbfw_item';
		remove_meta_box( 'rbfw_list_thumbnail_meta_boxes', $custom_post_type, 'side' );
	}
	/*******************************************
	 * Get Between Dates function
	 *******************************************/
	function rbfw_getBetweenDates( $startDate, $endDate ) {
		$rangArray = [];
		$startDate = strtotime( $startDate );
		$endDate   = strtotime( $endDate );
		for (
			$currentDate = $startDate; $currentDate <= $endDate;
			$currentDate += ( 86400 )
		) {
			$date        = gmdate( 'Y-m-d', $currentDate );
			$rangArray[] = $date;
		}

		return $rangArray;
	}
// Date Format Converter
	function rbfw_date_format( $date ) {
		if ( empty( $date ) ) {
			return;
		}
		$date_to_string = new DateTime( $date );
		$result         = $date_to_string->format( get_option( 'date_format' ) );

		return $result;
	}
// Remove element for rbfw_order post type
	add_action( 'admin_head', 'rbfw_post_type_css' );
	function rbfw_post_type_css() {
		$current_queried_post_type = get_post_type( get_queried_object_id() );
		if ( 'rbfw_order' == $current_queried_post_type ) {
			echo '<style>#minor-publishing{display:none;}</style>';
			echo '<script>jQuery(document).ready(function(){ jQuery("#minor-publishing").remove(); });</script>';
		}
	}
	add_action( 'admin_footer', 'rbfw_meta_admin_script_func' );
	function rbfw_meta_admin_script_func() {
		global $post;
		$post_id = ! empty( $post->ID ) ? $post->ID : '';
		if ( empty( $post_id ) ) {
			return;
		}
		$_raw                  = get_post_meta( $post_id, 'rbfw_item_type', true );
		$rbfw_item_type        = $_raw ?: '';
		$_raw                  = get_post_meta( $post_id, 'rbfw_time_slot_switch', true );
		$rbfw_time_slot_switch = $_raw ?: 'off';
		if ( ( $rbfw_item_type == 'bike_car_sd' || $rbfw_item_type == 'appointment' ) && $rbfw_time_slot_switch == 'off' ) {
			echo '<script>jQuery(document).ready(function(){ jQuery("tr[data-row=rdfw_available_time]").hide(); });</script>';
		} else {
			echo '<script>jQuery(document).ready(function(){ jQuery("tr[data-row=rdfw_available_time]").show(); });</script>';
		}
	}
// Get rent type label by slug
	function rbfw_get_type_label( $slug ) {
		switch ( $slug ) {
			case 'bike_car_sd':
				return 'Bike/Car for single day';
				break;
			case 'bike_car_md':
				return 'Bike/Car for multiple day';
				break;
			case 'resort':
				return 'Resort';
				break;
			case 'equipment':
				return 'Equipment';
				break;
			case 'dress':
				return 'Dress';
				break;
			case 'appointment':
				return 'Appointment';
				break;
			case 'others':
				return 'Others';
				break;
            case 'multiple_items':
                return 'Multiple day for multiple items';
                break;
			default:
				return;
		}
	}
// Check WooCommerce Integration addon is installed
	function rbfw_payment_systems() {
		$ps = array(
			'mps' => 'Mage Payment System'
		);

		return apply_filters( 'rbfw_payment_systems', $ps );
	}
// get payment gateways
	function rbfw_get_payment_gateways() {
		$pg = array(
			'offline' => 'Offline Payment',
		);

		return apply_filters( 'rbfw_payment_gateways', $pg );
	}
// global settings payment system css
	add_action( 'admin_head', 'rbfw_payment_systems_css' );
	function rbfw_payment_systems_css() {
		$current_payment_system = rbfw_get_option( 'rbfw_payment_system', 'rbfw_basic_payment_settings' );
		$mps_tax_switch         = rbfw_get_option( 'rbfw_mps_tax_switch', 'rbfw_basic_payment_settings' );
	}
// get page list array
	function rbfw_get_pages_arr() {
		$pages = get_pages();
		$arr   = array(
			'' => esc_html__( 'Please Select a Page', 'booking-and-rental-manager-for-woocommerce' )
		);
		foreach ( $pages as $page ) {
			$arr[ $page->ID ] = $page->post_title;
		}

		return $arr;
	}
	add_filter( 'rbfw_settings_field', 'rbfw_payment_settings_fields', 10 );
	function rbfw_payment_settings_fields( $settings_fields ) {
		// The explicit "Booking Mode" chooser now lives on the Payments tab
		// (admin/settings/RBFW_Payment_Settings.php :: render_mode_selector), shown as a
		// card only when both WooCommerce and Pro are active. It writes the same
		// rbfw_booking_mode value RBFW_Function::booking_mode() reads, so the choice has a
		// single home instead of being split across two settings tabs.
		$booking_fields = array(
			array(
				'name'    => 'rbfw_wps_add_to_cart_redirect',
				'label'   => __( 'Added to cart redirect to', 'booking-and-rental-manager-for-woocommerce' ),
				'desc'    => __( 'Used in WooCommerce mode only.', 'booking-and-rental-manager-for-woocommerce' ),
				'type'    => 'select',
				'default' => 'checkout',
				'options' => array(
					'checkout' => 'Checkout',
					'cart'     => 'Cart',
				),
			),
		);

		// Standalone currency group — drives the wc_price() fallback when WooCommerce is
		// inactive. Reuses the existing rbfw_mps_currency* option keys.
		$currency_fields = array(
			array(
				'name'    => 'rbfw_mps_currency',
				'label'   => __( 'Currency (Standalone)', 'booking-and-rental-manager-for-woocommerce' ),
				'desc'    => __( 'Currency code used when WooCommerce is inactive, e.g. USD, EUR, GBP, BDT.', 'booking-and-rental-manager-for-woocommerce' ),
				'type'    => 'text',
				'default' => 'USD',
			),
			array(
				'name'    => 'rbfw_mps_currency_position',
				'label'   => __( 'Currency Position (Standalone)', 'booking-and-rental-manager-for-woocommerce' ),
				'type'    => 'select',
				'default' => 'left',
				'options' => array(
					'left'        => __( 'Left ($99.99)', 'booking-and-rental-manager-for-woocommerce' ),
					'right'       => __( 'Right (99.99$)', 'booking-and-rental-manager-for-woocommerce' ),
					'left_space'  => __( 'Left with space ($ 99.99)', 'booking-and-rental-manager-for-woocommerce' ),
					'right_space' => __( 'Right with space (99.99 $)', 'booking-and-rental-manager-for-woocommerce' ),
				),
			),
			array(
				'name'    => 'rbfw_mps_currency_thousand_sep',
				'label'   => __( 'Thousand Separator (Standalone)', 'booking-and-rental-manager-for-woocommerce' ),
				'type'    => 'text',
				'default' => ',',
			),
			array(
				'name'    => 'rbfw_mps_currency_decimal_sep',
				'label'   => __( 'Decimal Separator (Standalone)', 'booking-and-rental-manager-for-woocommerce' ),
				'type'    => 'text',
				'default' => '.',
			),
			array(
				'name'    => 'rbfw_mps_currency_decimal_number',
				'label'   => __( 'Number of Decimals (Standalone)', 'booking-and-rental-manager-for-woocommerce' ),
				'type'    => 'text',
				'default' => '2',
			),
		);

		$settings_fields['rbfw_basic_payment_settings'] = array_merge( $booking_fields, $currency_fields );

		return apply_filters( 'rbfw_payment_settings_fields', $settings_fields );
	}
// Update Settings On Register the Plugin
// Check pro plugin active
	function rbfw_check_pro_active() {
		include_once ABSPATH . 'wp-admin/includes/plugin.php';

		if ( is_plugin_active( 'booking-and-rental-manager-for-woocommerce-pro/rent-pro.php' ) ) {
			return true;
		}

		// Backward compatibility for any legacy/custom installation path.
		if ( is_plugin_active( 'booking-and-rental-manager-for-woocommerce/rent-pro.php' ) ) {
			return true;
		}

		return false;
	}
// Hide wc hidden products
	add_action( 'admin_head', 'rbfw_hide_date_from_order_page' );
	if ( ! function_exists( 'rbfw_hide_date_from_order_page' ) ) {
		function rbfw_hide_date_from_order_page() {
			$product_id = [];
			$args       = array(
				'post_type'      => 'rbfw_item',
				'posts_per_page' => - 1
			);
			$qr         = new WP_Query( $args );
			foreach ( $qr->posts as $result ) {
				$post_id      = $result->ID;
				$product_id[] = get_post_meta( $post_id, 'link_wc_product', true ) ? '.woocommerce-page .post-' . get_post_meta( $post_id, 'link_wc_product', true ) . '.type-product' : '';
			}
			$product_id = array_filter( $product_id );
			$parr       = implode( ', ', $product_id );
			echo '<style> ' . esc_html( $parr ) . '{display:none!important}' . ' </style>';
		}
	}
	add_action( 'pre_get_posts', 'rbfw_search_query_exlude_hidden_wc_fix' );
	/**
	 * Keep the hidden backing products of rental items out of site search results.
	 *
	 * Two things used to make this fire far too widely and clobber other people's
	 * queries:
	 *
	 * 1. `$query->is_search` is set by WP_Query::parse_query() whenever the `s`
	 *    query var is merely *present* — `if ( isset( $this->query['s'] ) )` — not
	 *    only when something was actually searched for. WooCommerce's Product
	 *    Collection block always passes `'s' => $search` with an empty default
	 *    (see QueryBuilder::get_final_frontend_query()), so every Product
	 *    Collection block on the front end looked like a search query.
	 * 2. `$query->set( 'tax_query', … )` *replaces* the whole tax query. Combined
	 *    with (1), the `product_visibility`/`featured` clause that the "Featured
	 *    Products" collection had just built was thrown away, so the block fell
	 *    back to listing every product in its "Order by" order — the reported bug.
	 *    The same overwrite silently broke category, tag, attribute and stock
	 *    filters on any other block or search query.
	 *
	 * So: require a real search term, and merge into whatever tax query is already
	 * there instead of replacing it.
	 *
	 * @param WP_Query $query Query about to run.
	 *
	 * @return WP_Query
	 */
	function rbfw_search_query_exlude_hidden_wc_fix( $query ) {
		if ( is_admin() || ! ( $query instanceof WP_Query ) || ! $query->is_search ) {
			return $query;
		}

		// An empty `s` is not a search — see (1) above.
		if ( '' === trim( (string) $query->get( 's' ) ) ) {
			return $query;
		}

		$hidden_clause = array(
			'taxonomy' => 'product_visibility',
			'field'    => 'name',
			'terms'    => 'exclude-from-search',
			'operator' => 'NOT IN',
		);

		$existing = $query->get( 'tax_query' );

		if ( is_array( $existing ) && ! empty( $existing ) ) {
			/*
			 * Nest rather than append: the existing query may carry its own
			 * 'relation' => 'OR', and appending a clause to that would widen it into
			 * "OR not-hidden" instead of narrowing it.
			 */
			$tax_query = array(
				'relation' => 'AND',
				$existing,
				array( $hidden_clause ),
			);
		} else {
			$tax_query = array( $hidden_clause );
		}

		$query->set( 'tax_query', $tax_query );

		return $query;
	}
	/*****************************
	 * Create Inventory Meta
	 *****************************/
	/******************************************
	 * Inventory Remove: WP Trash Post
	 *****************************************/
	add_action( 'wp_trash_post', 'rbfw_trash_order' );
	add_action( 'untrashed_post', 'wp_kama_untrashed_post_action', 10, 2 );
	function rbfw_trash_order( $order_id = '' ) {
		if ( ! ( isset( $_POST['nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'rbfw_ajax_action' ) ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( $order ) {
			foreach ( $order->get_items() as $item_id => $item_values ) {
				$rbfw_id = wc_get_order_item_meta( $item_id, '_rbfw_id', true );
				rbfw_update_inventory_extra( $rbfw_id, $order_id, 'cancelled' );
			}
			// Verify if is trashing multiple posts
			if ( isset( $_GET['post'] ) && is_array( $_GET['post'] ) ) {
				foreach ( sanitize_text_field( wp_unslash( $_GET['post'] ) ) as $post_id ) {
					rbfw_update_inventory( $post_id, 'cancelled' );
				}
			} else {
				rbfw_update_inventory( $order_id, 'cancelled' );
			}
		}
	}
	function wp_kama_untrashed_post_action( $order_id, $previous_status ) {
		$order = wc_get_order( $order_id );
		if ( ! empty( $order ) ) {
			$order_status = str_replace( "wc-", "", $previous_status );
			foreach ( $order->get_items() as $item_id => $item_values ) {
				$rbfw_id = wc_get_order_item_meta( $item_id, '_rbfw_id', true );
				rbfw_update_inventory_extra( $rbfw_id, $order_id, $order_status );
			}
		}
	}
	function rbfw_update_inventory_extra( $rbfw_id, $order_id, $order_status ) {
		$inventory = get_post_meta( $rbfw_id, 'rbfw_inventory', true );
		if ( is_array($inventory) && ! empty( $inventory ) && array_key_exists( $order_id, $inventory ) ) {
			$inventory[ $order_id ]['rbfw_order_status'] = $order_status;
			update_post_meta( $rbfw_id, 'rbfw_inventory', $inventory );
		}
	}
	/******************************************
	 * Single Day Type: Get Available Quantity
	 *****************************************/
	function rbfw_get_bike_car_sd_available_qty( $post_id, $selected_date, $type, $selected_time = null, $variation_values = array() ) {
		if ( empty( $post_id ) || empty( $selected_date ) || empty( $type ) ) {
			return;
		}
		$selected_date                   = gmdate( 'd-m-Y', strtotime( $selected_date ) );
		$total_qty                       = 0;
		$type_stock                      = 0;
		$rbfw_inventory                  = get_post_meta( $post_id, 'rbfw_inventory', true );
		$rbfw_bike_car_sd_data           = get_post_meta( $post_id, 'rbfw_bike_car_sd_data', true );
		$rbfw_rent_type                  = get_post_meta( $post_id, 'rbfw_item_type', true );
		$appointment_max_qty_per_session = (int) get_post_meta( $post_id, 'rbfw_sd_appointment_max_qty_per_session', true );
		$mepp_reduce_stock_sd            = get_option( 'mepp_reduce_stock', 'full' );
		// Same statuses the booking gate counts: an on-hold or pending order still holds its units.
		$blocking_statuses               = rbfw_get_blocking_order_statuses();
		if ( ! empty( $rbfw_inventory ) ) {
			foreach ( $rbfw_inventory as $key => $inventory ) {
				$booked_dates    = ! empty( $inventory['booked_dates'] ) ? $inventory['booked_dates'] : [];
				$rbfw_type_info  = ! empty( $inventory['rbfw_type_info'] ) ? $inventory['rbfw_type_info'] : [];
				$rbfw_start_time = ! empty( $inventory['rbfw_start_time'] ) ? $inventory['rbfw_start_time'] : '';

                $partial_stock = true;
                if($inventory['rbfw_order_status'] == 'partially-paid' && $mepp_reduce_stock_sd=='deposit'){
                    $partial_stock = false;
                }


				if ( $rbfw_rent_type == 'appointment' ) {
					if ( in_array( $selected_date, $booked_dates ) && ( $selected_time == $rbfw_start_time ) && in_array( $inventory['rbfw_order_status'], $blocking_statuses, true ) && $partial_stock ) {
						if ( isset( $rbfw_type_info[ $type ] ) ) {
							$total_qty += $rbfw_type_info[ $type ];
						}
					}
				} else {
					if ( in_array( $selected_date, $booked_dates ) && in_array( $inventory['rbfw_order_status'], $blocking_statuses, true ) && $partial_stock ) {
						if ( isset( $rbfw_type_info[ $type ] ) ) {
							$total_qty += $rbfw_type_info[ $type ];
						}
					}
				}
			}
		}
		if ( ! empty( $rbfw_bike_car_sd_data ) ) {
			foreach ( $rbfw_bike_car_sd_data as $key => $bike_car_sd_data ) {
				if ( $bike_car_sd_data['rent_type'] == $type ) {
					if ( $rbfw_rent_type == 'appointment' && $appointment_max_qty_per_session > 0 ) {
						$type_stock = $appointment_max_qty_per_session;
					} else {
						$type_stock += ! empty( $bike_car_sd_data['qty'] ) ? (int) $bike_car_sd_data['qty'] : 0;
					}
				}
			}
		}
		$remaining_stock = $type_stock - $total_qty;
		$remaining_stock = max( 0, $remaining_stock );

		// Item variations (Single Day): additionally cap the per-rate remaining by the
		// selected size's remaining stock, so the time-table reflects sold-out sizes.
		// The authoritative gate is still rbfw_check_rental_availability() at add-to-cart.
		if ( ! empty( $variation_values ) && function_exists( 'rbfw_sd_variation_remaining_stock' )
			&& get_post_meta( $post_id, 'rbfw_enable_variations', true ) === 'yes' ) {
			$size_remaining = null;
			foreach ( (array) $variation_values as $vv ) {
				$vv = (string) $vv;
				if ( '' === $vv ) {
					continue;
				}
				$r = rbfw_sd_variation_remaining_stock( $post_id, array( $selected_date ), $vv );
				if ( null === $r ) {
					continue;
				}
				$size_remaining = ( null === $size_remaining ) ? $r : min( $size_remaining, $r );
			}
			if ( null !== $size_remaining ) {
				$remaining_stock = min( $remaining_stock, max( 0, $size_remaining ) );
			}
		}

		return $remaining_stock;
	}

	/**
	 * Return the list of time slots that are fully sold out for a single-day / appointment
	 * item on a given date. A time is considered sold out when every configured rent type
	 * has zero remaining quantity for that date (and time, for appointments).
	 *
	 * @param int    $post_id
	 * @param string $selected_date Date in any strtotime-compatible format.
	 * @return string[] Sold-out time strings (same format used for data-time attributes).
	 */
	if ( ! function_exists( 'rbfw_get_sd_sold_out_times' ) ) {
		function rbfw_get_sd_sold_out_times( $post_id, $selected_date ) {
			$post_id = absint( $post_id );
			if ( ! $post_id || empty( $selected_date ) ) {
				return array();
			}

			$item_type = get_post_meta( $post_id, 'rbfw_item_type', true );
			if ( ! in_array( $item_type, array( 'bike_car_sd', 'appointment' ), true ) ) {
				return array();
			}

			$rent_data = get_post_meta( $post_id, 'rbfw_bike_car_sd_data', true );
			if ( empty( $rent_data ) || ! is_array( $rent_data ) ) {
				return array();
			}

			$times_particulars = rbfw_get_available_times_particulars( $post_id, $selected_date, '', '' );
			$times             = array();
			if ( ! empty( $times_particulars[0] ) && is_array( $times_particulars[0] ) ) {
				$times = array_keys( $times_particulars[0] );
			}
			$times = array_unique( array_filter( $times ) );

			$sold_out = array();
			foreach ( $times as $time ) {
				$has_stock = false;
				foreach ( $rent_data as $type_row ) {
					$rent_type = $type_row['rent_type'] ?? '';
					if ( empty( $rent_type ) ) {
						continue;
					}
					$available = rbfw_get_bike_car_sd_available_qty( $post_id, $selected_date, $rent_type, $time );
					if ( $available > 0 ) {
						$has_stock = true;
						break;
					}
				}
				if ( ! $has_stock ) {
					$sold_out[] = $time;
				}
			}

			return $sold_out;
		}
	}

	/******************************************
	 * Extra Service: Get Available Quantity
	 *****************************************/
	function rbfw_get_bike_car_sd_es_available_qty( $post_id, $selected_date, $name ) {
		if ( empty( $post_id ) || empty( $selected_date ) || empty( $name ) ) {
			return;
		}
		$selected_date           = gmdate( 'd-m-Y', strtotime( $selected_date ) );
		$total_qty               = 0;
		$service_stock           = 0;
		$rbfw_inventory          = get_post_meta( $post_id, 'rbfw_inventory', true );
		$rbfw_extra_service_data = get_post_meta( $post_id, 'rbfw_extra_service_data', true );
		if ( ! empty( $rbfw_inventory ) ) {
			foreach ( $rbfw_inventory as $key => $inventory ) {
				$booked_dates      = ! empty( $inventory['booked_dates'] ) ? $inventory['booked_dates'] : [];
				$rbfw_service_info = ! empty( $inventory['rbfw_service_info'] ) ? $inventory['rbfw_service_info'] : [];
				if ( in_array( $selected_date, $booked_dates ) ) {
					foreach ( $rbfw_service_info as $service_name => $service_qty ) {
						if ( $service_name == $name ) {
							$total_qty += $service_qty;
						}
					}
				}
			}
		}
		if ( ! empty( $rbfw_extra_service_data ) ) {
			foreach ( $rbfw_extra_service_data as $key => $extra_service_data ) {
				if ( $extra_service_data['service_name'] == $name ) {
					$service_stock += ! empty( $extra_service_data['service_qty'] ) ? $extra_service_data['service_qty'] : 0;
				}
			}
		}
		$remaining_stock = $service_stock - $total_qty;
		$remaining_stock = max( 0, $remaining_stock );

		return $remaining_stock;
	}
function rbfw_timely_available_quantity_updated( $post_id, $start_date, $start_time, $end_date, $end_time, $exclude_order_id = 0 ) {
    if ( empty( $post_id ) ) {
        return;
    }

    try {
        $end_date_time   = new DateTime( $end_date . ' ' . $end_time );
        $start_date_time = new DateTime( $start_date . ' ' . $start_time );
    } catch ( Exception $e ) {
        return 0;
    }
    if ( $end_date_time <= $start_date_time ) {
        return 0;
    }
    $rbfw_inventory  = get_post_meta( $post_id, 'rbfw_inventory', true );
    $total_stock     = (int) get_post_meta( $post_id, 'rbfw_item_stock_quantity_timely', true );
    $total_booked    = 0;
    $mepp_reduce_stock_timely       = get_option( 'mepp_reduce_stock', 'full' );
    /* Same statuses the booking gate counts (managed statuses, picked, returned when stock
       is held until return, and on-hold/pending), so an unpaid order keeps its units. This
       engine IS the Single Day timely gate, so anything it skips can be booked twice. */
    $blocking_statuses              = rbfw_get_blocking_order_statuses();

    /* Buffer Time After: the unit stays unavailable for this many hours after every
       booking ends (cleaning / turnaround). Applied to both sides of the overlap
       test: an existing booking blocks until its end + buffer, and the requested
       booking needs its own end + buffer free, so it can't end right before the
       next customer's pickup either. */
    $buffer_after         = (int) get_post_meta( $post_id, 'rbfw_buffer_time_after', true );
    $request_end_buffered = clone $end_date_time;
    if ( $buffer_after > 0 ) {
        $request_end_buffered->modify( '+' . $buffer_after . ' hours' );
    }

    if ( ! empty( $rbfw_inventory ) ) {
        foreach ( $rbfw_inventory as $key => $inventory ) {
            if ( $exclude_order_id && (int) $key === (int) $exclude_order_id ) {
                continue;
            }
            $rbfw_item_quantity = ! empty( $inventory['rbfw_item_quantity'] ) ? $inventory['rbfw_item_quantity'] : 0;

            $partial_stock = true;
            if($inventory['rbfw_order_status'] == 'partially-paid' && $mepp_reduce_stock_timely=='deposit'){
                $partial_stock = false;
            }

            $checkValues = $inventory['rbfw_order_status'];


            if ( in_array( $checkValues, $blocking_statuses, true ) && $partial_stock ) {
                if ( isset($inventory['rbfw_start_date_ymd']) && $inventory['rbfw_end_date_ymd'] ) {
                    $inventory_start_date = $inventory['rbfw_start_date_ymd'];
                    $inventory_end_date   = $inventory['rbfw_end_date_ymd'];
                    $inventory_start_time = $inventory['rbfw_start_time_24'];
                    $inventory_end_time   = $inventory['rbfw_end_time_24'];
                } else {
                    $booked_dates         = ! empty( $inventory['booked_dates'] ) ? $inventory['booked_dates'] : [];
                    $inventory_start_date = isset($booked_dates[0])?$booked_dates[0]:'';
                    $inventory_end_date   = end( $booked_dates );
                    $inventory_start_time = $inventory['rbfw_start_time'];
                    $inventory_end_time   = $inventory['rbfw_end_time'];
                }

                // Validate date and time values before creating DateTime objects
                if ( empty( $inventory_start_date ) || empty( $inventory_end_date ) ) {
                    continue; // Skip this inventory entry if dates/times are invalid
                }

                // Additional validation: check if dates are valid format (not NaN or invalid)
                if ( strpos( $inventory_start_date, 'NaN' ) !== false || strpos( $inventory_end_date, 'NaN' ) !== false ||
                    strpos( $inventory_start_time, 'NaN' ) !== false || strpos( $inventory_end_time, 'NaN' ) !== false ) {
                    continue; // Skip this inventory entry if contains NaN
                }

                try {
                    $date_inventory_start = new DateTime( $inventory_start_date . ' ' . $inventory_start_time );
                    $date_inventory_end   = new DateTime( $inventory_end_date . ' ' . $inventory_end_time );
                } catch ( Exception $e ) {
                    // Skip this inventory entry if DateTime creation fails
                    continue;
                }



                if ( $buffer_after > 0 ) {
                    $date_inventory_end->modify( '+' . $buffer_after . ' hours' );
                }

                // Treat reservations as half-open intervals [start, end). An item
                // returned at 10:00 is available to a new customer at 10:00
                // (or at 10:00 + Buffer Time After, when one is set).
                if ( $date_inventory_start < $request_end_buffered && $start_date_time < $date_inventory_end ) {
                    $total_booked += $rbfw_item_quantity;
                }
            }
        }
    }

    /* Multiple Items packages sharing this item's stock hold units for the same
       window, so subtract them before reporting what is still free. */
    if ( function_exists( 'rbfw_mi_bundle_booked_units' ) ) {
        $total_booked += rbfw_mi_bundle_booked_units(
            $post_id,
            $start_date . ' ' . $start_time,
            $end_date . ' ' . $end_time,
            array( 'exclude_order_id' => $exclude_order_id )
        );
    }

    return max( 0, $total_stock - $total_booked );
}
	/****************************************************
	 * Resort/Multiple Rent:
	 * Get Extra Service Available Quantity
	 ****************************************************/
	function rbfw_get_multiple_date_es_available_qty( $post_id, $start_date, $end_date, $service ) {
		if ( empty( $post_id ) || empty( $start_date ) || empty( $end_date ) || empty( $service ) ) {
			return;
		}
		// Longer than a booking may last: nothing to offer, and too long to walk day by day.
		if ( rbfw_booking_range_too_long( $start_date, $end_date ) ) {
			return 0;
		}
		$service_stock  = 0;
		$rbfw_inventory = get_post_meta( $post_id, 'rbfw_inventory', true );
		// Start: Get Date Range
		$date_range = [];
		$start_date = strtotime( $start_date );
		$end_date   = strtotime( $end_date );
		for (
			$currentDate = $start_date; $currentDate <= $end_date;
			$currentDate += ( 86400 )
		) {
			$date         = gmdate( 'd-m-Y', $currentDate );
			$date_range[] = $date;
		}
		// End: Get Date Range
		// Loop For Extra Services
		$rbfw_extra_service_data = get_post_meta( $post_id, 'rbfw_extra_service_data', true );
		if ( ! empty( $rbfw_extra_service_data ) ) {
			foreach ( $rbfw_extra_service_data as $key => $extra_service_data ) {
				if ( $extra_service_data['service_name'] == $service ) {
					$service_stock += ! empty( $extra_service_data['service_qty'] ) ? $extra_service_data['service_qty'] : 0;
				}
			}
		}
		// End Loop For Extra Services
		if ( ! empty( $rbfw_inventory ) ) {
			$total_qty = 0;
			$qty_array = [];
			$mepp_reduce_stock_es = get_option( 'mepp_reduce_stock', 'full' );
			$blocking_statuses    = rbfw_get_blocking_order_statuses();
			foreach ( $date_range as $key => $range_date ) {
				foreach ( $rbfw_inventory as $key => $inventory ) {
					$booked_dates      = ! empty( $inventory['booked_dates'] ) ? $inventory['booked_dates'] : [];
					$rbfw_service_info = ! empty( $inventory['rbfw_service_info'] ) ? $inventory['rbfw_service_info'] : [];

                    $partial_stock = true;
                    if($inventory['rbfw_order_status'] == 'partially-paid' && $mepp_reduce_stock_es=='deposit'){
                        $partial_stock = false;
                    }

					if ( in_array( $range_date, $booked_dates ) && in_array( $inventory['rbfw_order_status'], $blocking_statuses, true ) && $partial_stock ) {
						foreach ( $rbfw_service_info as $service_name => $service_qty ) {
							if ( $service_name == $service ) {
								$total_qty += $service_qty;
							}
						}
					}
				}
				$remaining_stock = $service_stock - $total_qty;
				$remaining_stock = max( 0, $remaining_stock );
				$qty_array[]     = $remaining_stock;
				$total_qty       = 0;
			}
		}
		if ( empty( $qty_array ) ) {
			$remaining_stock = $service_stock;
		} else {
			$remaining_stock = min( $qty_array );
		}

		return $remaining_stock;
	}
	/****************************************************
	 * Multiple Rent:
	 * Get Variation Total Stock
	 ****************************************************/
	function rbfw_get_variations_stock( $post_id ) {
		static $cache = [];
		if ( isset( $cache[ $post_id ] ) ) {
			return $cache[ $post_id ];
		}
		$variation_stock = 0;
		// Loop For Extra variations
		$rbfw_variations_data = get_post_meta( $post_id, 'rbfw_variations_data', true );
		$count                = 1;
		if ( ! empty( $rbfw_variations_data ) ) {
			$count = count( $rbfw_variations_data );
			foreach ( $rbfw_variations_data as $key => $data_arr_one ) {
				foreach ( $data_arr_one['value'] as $data_arr_two ) {
					$variation_stock += (int) $data_arr_two['quantity'];
				}
			}
		}
		// End Loop For Extra variations
		$cache[ $post_id ] = round( $variation_stock / $count );

		return $cache[ $post_id ];
	}
	/****************************************************
	 * Add to cart redirect:
	 ****************************************************/
	add_filter( 'woocommerce_add_to_cart_redirect', 'rbfw_add_to_cart_redirect' );
	function rbfw_add_to_cart_redirect() {
		$add_to_cart_redirect = rbfw_get_option( 'rbfw_wps_add_to_cart_redirect', 'rbfw_basic_payment_settings', 'checkout' );
		if ( $add_to_cart_redirect == 'checkout' ) {
			global $woocommerce;
			if ( class_exists( 'WooCommerce' ) ) {
				$rbfw_redirect_checkout = wc_get_checkout_url();

				return $rbfw_redirect_checkout;
			}
		}
	}
	add_filter( 'wc_add_to_cart_message_html', 'rbfw_remove_add_to_cart_message' );
	function rbfw_remove_add_to_cart_message( $message ) {
		$add_to_cart_redirect = rbfw_get_option( 'rbfw_wps_add_to_cart_redirect', 'rbfw_basic_payment_settings', 'checkout' );
		if ( $add_to_cart_redirect == 'checkout' ) {
			return '';
		} else {
			return $message;
		}
	}
	/****************************************************
	 * Import Time Slots if option empty:
	 ****************************************************/
	add_action( 'admin_init', 'rbfw_import_dummy_time_slots' );
	function rbfw_import_dummy_time_slots() {
		$import_time_slot_array = array(
			'12:00 AM' => esc_html__( '12:00 AM', 'booking-and-rental-manager-for-woocommerce' ),
			'12:30 AM' => esc_html__( '12:30 AM', 'booking-and-rental-manager-for-woocommerce' ),
			'01:00 AM' => esc_html__( '1:00 AM', 'booking-and-rental-manager-for-woocommerce' ),
			'01:30 AM' => esc_html__( '1:30 AM', 'booking-and-rental-manager-for-woocommerce' ),
			'02:00 AM' => esc_html__( '2:00 AM', 'booking-and-rental-manager-for-woocommerce' ),
			'02:30 AM' => esc_html__( '2:30 AM', 'booking-and-rental-manager-for-woocommerce' ),
			'03:00 AM' => esc_html__( '3:00 AM', 'booking-and-rental-manager-for-woocommerce' ),
			'03:30 AM' => esc_html__( '3:30 AM', 'booking-and-rental-manager-for-woocommerce' ),
			'04:00 AM' => esc_html__( '4:00 AM', 'booking-and-rental-manager-for-woocommerce' ),
			'04:30 AM' => esc_html__( '4:30 AM', 'booking-and-rental-manager-for-woocommerce' ),
			'05:00 AM' => esc_html__( '5:00 AM', 'booking-and-rental-manager-for-woocommerce' ),
			'05:30 AM' => esc_html__( '5:30 AM', 'booking-and-rental-manager-for-woocommerce' ),
			'06:00 AM' => esc_html__( '6:00 AM', 'booking-and-rental-manager-for-woocommerce' ),
			'06:30 AM' => esc_html__( '6:30 AM', 'booking-and-rental-manager-for-woocommerce' ),
			'00:00 AM' => esc_html__( '7:00 AM', 'booking-and-rental-manager-for-woocommerce' ),
			'07:30 AM' => esc_html__( '7:30 AM', 'booking-and-rental-manager-for-woocommerce' ),
			'08:00 AM' => esc_html__( '8:00 AM', 'booking-and-rental-manager-for-woocommerce' ),
			'08:30 AM' => esc_html__( '8:30 AM', 'booking-and-rental-manager-for-woocommerce' ),
			'09:00 AM' => esc_html__( '9:00 AM', 'booking-and-rental-manager-for-woocommerce' ),
			'09:30 AM' => esc_html__( '9:30 AM', 'booking-and-rental-manager-for-woocommerce' ),
			'10:00 AM' => esc_html__( '10:00 AM', 'booking-and-rental-manager-for-woocommerce' ),
			'10:30 AM' => esc_html__( '10:30 AM', 'booking-and-rental-manager-for-woocommerce' ),
			'11:00 AM' => esc_html__( '11:00 AM', 'booking-and-rental-manager-for-woocommerce' ),
			'11:30 AM' => esc_html__( '11:30 AM', 'booking-and-rental-manager-for-woocommerce' ),
			'12:00 PM' => esc_html__( '12:00 PM', 'booking-and-rental-manager-for-woocommerce' ),
			'12:30 PM' => esc_html__( '12:30 PM', 'booking-and-rental-manager-for-woocommerce' ),
			'01:00 PM' => esc_html__( '1:00 PM', 'booking-and-rental-manager-for-woocommerce' ),
			'01:30 PM' => esc_html__( '1:30 PM', 'booking-and-rental-manager-for-woocommerce' ),
			'02:00 PM' => esc_html__( '2:00 PM', 'booking-and-rental-manager-for-woocommerce' ),
			'02:30 PM' => esc_html__( '2:30 PM', 'booking-and-rental-manager-for-woocommerce' ),
			'03:00 PM' => esc_html__( '3:00 PM', 'booking-and-rental-manager-for-woocommerce' ),
			'03:30 PM' => esc_html__( '3:30 PM', 'booking-and-rental-manager-for-woocommerce' ),
			'04:00 PM' => esc_html__( '4:00 PM', 'booking-and-rental-manager-for-woocommerce' ),
			'04:30 PM' => esc_html__( '4:30 PM', 'booking-and-rental-manager-for-woocommerce' ),
			'05:00 PM' => esc_html__( '5:00 PM', 'booking-and-rental-manager-for-woocommerce' ),
			'05:30 PM' => esc_html__( '5:30 PM', 'booking-and-rental-manager-for-woocommerce' ),
			'06:00 PM' => esc_html__( '6:00 PM', 'booking-and-rental-manager-for-woocommerce' ),
			'06:30 PM' => esc_html__( '6:30 PM', 'booking-and-rental-manager-for-woocommerce' ),
			'07:00 PM' => esc_html__( '7:00 PM', 'booking-and-rental-manager-for-woocommerce' ),
			'07:30 PM' => esc_html__( '7:30 PM', 'booking-and-rental-manager-for-woocommerce' ),
			'08:00 PM' => esc_html__( '8:00 PM', 'booking-and-rental-manager-for-woocommerce' ),
			'08:30 PM' => esc_html__( '8:30 PM', 'booking-and-rental-manager-for-woocommerce' ),
			'09:00 PM' => esc_html__( '9:00 PM', 'booking-and-rental-manager-for-woocommerce' ),
			'09:30 PM' => esc_html__( '9:30 PM', 'booking-and-rental-manager-for-woocommerce' ),
			'10:00 PM' => esc_html__( '10:00 PM', 'booking-and-rental-manager-for-woocommerce' ),
			'10:30 PM' => esc_html__( '10:30 PM', 'booking-and-rental-manager-for-woocommerce' ),
			'11:00 PM' => esc_html__( '11:00 PM', 'booking-and-rental-manager-for-woocommerce' ),
			'11:30 PM' => esc_html__( '11:30 PM', 'booking-and-rental-manager-for-woocommerce' ),
		);
		if ( get_option( 'rbfw_time_slots' ) === false ) {
			update_option( 'rbfw_time_slots', $import_time_slot_array );
		}
	}
	/****************************************************
	 * Check Min-Max Booking Day Plugin Active
	 *
	 * With a rental item ID, also asks whether day limits are switched on for
	 * that item: the addon answers through `rbfw_min_max_booking_day_enabled`
	 * (its per-item On/Off switch). Without an ID it is the plain "addon
	 * active" check it always was.
	 *
	 * @param int $post_id Optional rental item ID.
	 * @return bool
	 ****************************************************/
	function rbfw_check_min_max_booking_day_active( $post_id = 0 ) {
		if ( ! is_plugin_active( 'booking-and-rental-manager-min-max-booking-day/rent-min-max-booking-day.php' ) ) {
			return false;
		}

		$post_id = absint( $post_id );

		return $post_id ? (bool) apply_filters( 'rbfw_min_max_booking_day_enabled', true, $post_id ) : true;
	}
	/****************************************************
	 * Date-wise Min/Max booking-day ranges for an item
	 *
	 * Single resolution point for every per-date-range min/max override that can
	 * apply to a rental item. It starts with the Min & Max Booking Day addon's own
	 * date-wise rows, then lets other addons (Seasonal Pricing, for one) contribute
	 * their periods through the `rbfw_datewise_minmax_ranges` filter. Without this
	 * a second addon would have to duplicate the whole front-end resolution.
	 *
	 * Each returned range is [ start_date, end_date, min_days, max_days ]. A limit
	 * left as '' means "keep the item's global value"; a real number — 0 included,
	 * which reads as "no cap" for max — overrides it. Earlier ranges win, so the
	 * addon's explicit rows take precedence over anything appended afterwards.
	 *
	 * @param int $post_id Rental item ID.
	 * @return array<int,array<string,mixed>>
	 ****************************************************/
	function rbfw_get_datewise_minmax_ranges( $post_id ) {
		$post_id = absint( $post_id );
		$ranges  = array();

		if ( ! $post_id || ! rbfw_check_min_max_booking_day_active( $post_id ) ) {
			return $ranges;
		}

		if ( get_post_meta( $post_id, 'rbfw_enable_datewise_minmax', true ) === 'yes' ) {
			$datewise = get_post_meta( $post_id, 'rbfw_datewise_minmax', true );
			if ( is_array( $datewise ) ) {
				$ranges = array_values( $datewise );
			}
		}

		$ranges = apply_filters( 'rbfw_datewise_minmax_ranges', $ranges, $post_id );
		if ( ! is_array( $ranges ) ) {
			return array();
		}

		$clean = array();
		foreach ( $ranges as $range ) {
			if ( ! is_array( $range ) ) {
				continue;
			}

			$start = isset( $range['start_date'] ) ? sanitize_text_field( (string) $range['start_date'] ) : '';
			$end   = isset( $range['end_date'] ) ? sanitize_text_field( (string) $range['end_date'] ) : '';
			if ( '' === $start || '' === $end || ! strtotime( $start ) || ! strtotime( $end ) ) {
				continue;
			}

			$min = ( isset( $range['min_days'] ) && '' !== $range['min_days'] && is_numeric( $range['min_days'] ) )
				? absint( $range['min_days'] ) : '';
			$max = ( isset( $range['max_days'] ) && '' !== $range['max_days'] && is_numeric( $range['max_days'] ) )
				? absint( $range['max_days'] ) : '';

			// A range that overrides neither limit would only shadow later ranges.
			if ( '' === $min && '' === $max ) {
				continue;
			}

			$clean[] = array(
				'start_date' => $start,
				'end_date'   => $end,
				'min_days'   => $min,
				'max_days'   => $max,
			);
		}

		return $clean;
	}

	/****************************************************
	 * Midnight timestamp for a booking date
	 *
	 * Drops any time component before parsing so two dates can be compared, and
	 * subtracted, as whole calendar days. Parsing "Y-m-d H:i" and then trimming
	 * would be timezone-dependent; trimming the string first is not.
	 *
	 * @param string $value Date, optionally with a time component.
	 * @return int|false Timestamp at local midnight, or false when unparseable.
	 ****************************************************/
	function rbfw_booking_day_timestamp( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return false;
		}

		if ( preg_match( '/^(\d{4}-\d{2}-\d{2})/', $value, $matches ) ) {
			return strtotime( $matches[1] . ' 00:00:00' );
		}

		$parsed = strtotime( $value );

		return $parsed ? strtotime( gmdate( 'Y-m-d', $parsed ) . ' 00:00:00' ) : false;
	}

	/****************************************************
	 * Effective min/max booking days for a pick-up date
	 *
	 * Server-side twin of rbfwEffectiveMinMax() in md_script.js: the first
	 * date-wise range containing $start_date wins, and any limit it leaves unset
	 * falls back to the item's global value.
	 *
	 * @param int    $post_id    Rental item ID.
	 * @param string $start_date Pick-up date (Y-m-d).
	 * @return array{min:int,max:int} Days; 0 means "not limited".
	 ****************************************************/
	function rbfw_get_effective_minmax_days( $post_id, $start_date ) {
		$post_id = absint( $post_id );
		if ( ! rbfw_check_min_max_booking_day_active( $post_id ) ) {
			return array( 'min' => 0, 'max' => 0 );
		}
		$eff     = array(
			'min' => (int) get_post_meta( $post_id, 'rbfw_minimum_booking_day', true ),
			'max' => (int) get_post_meta( $post_id, 'rbfw_maximum_booking_day', true ),
		);

		// Compare whole days so a time component can't push a date out of its range.
		$start_ts = rbfw_booking_day_timestamp( $start_date );
		if ( ! $start_ts ) {
			return $eff;
		}

		foreach ( rbfw_get_datewise_minmax_ranges( $post_id ) as $range ) {
			$from = rbfw_booking_day_timestamp( $range['start_date'] );
			$to   = rbfw_booking_day_timestamp( $range['end_date'] );
			if ( ! $from || ! $to || $start_ts < $from || $start_ts > $to ) {
				continue;
			}
			if ( '' !== $range['min_days'] ) {
				$eff['min'] = (int) $range['min_days'];
			}
			if ( '' !== $range['max_days'] ) {
				$eff['max'] = (int) $range['max_days'];
			}
			break;
		}

		return $eff;
	}
	/****************************************************
	 * Booking-summary note for a Discount Over X Days discount
	 *
	 * Says which tier applied and what it is worth, e.g. "(50% off for over 3
	 * days)" or "($10.00 off per item for over 3 days)", from the array
	 * rbfw_get_discount_array() returns. Plain text for jQuery .text(). The
	 * tier ("discount_over_days") comes from newer addon versions; without it
	 * the note still states the rate.
	 *
	 * @param array $discount_arr  Result of rbfw_get_discount_array().
	 * @param int   $item_quantity Units booked (a fixed discount is per unit).
	 * @return string '' when no discount applied.
	 ****************************************************/
	function rbfw_discount_summary_note( $discount_arr, $item_quantity = 1 ) {
		if ( empty( $discount_arr['discount_amount'] ) || empty( $discount_arr['discount_number'] ) ) {
			return '';
		}

		$number = (float) $discount_arr['discount_number'];
		$type   = isset( $discount_arr['discount_type'] ) ? $discount_arr['discount_type'] : '';
		if ( 'percentage' === $type ) {
			$value = ( (string) $number ) . '%';
		} else {
			$value = html_entity_decode( wp_strip_all_tags( wc_price( $number ) ), ENT_QUOTES, get_bloginfo( 'charset' ) );
		}
		$per_item = ( 'percentage' !== $type && (int) $item_quantity > 1 );
		$days     = isset( $discount_arr['discount_over_days'] ) && '' !== (string) $discount_arr['discount_over_days']
			? absint( $discount_arr['discount_over_days'] ) : null;

		if ( null === $days ) {
			/* translators: %s: discount rate, e.g. "50%" or "$10.00". */
			$note = $per_item ? sprintf( __( '%s off per item', 'booking-and-rental-manager-for-woocommerce' ), $value )
				: sprintf( __( '%s off', 'booking-and-rental-manager-for-woocommerce' ), $value );
		} elseif ( $per_item ) {
			/* translators: 1: discount rate, e.g. "$10.00"; 2: number of days. */
			$note = sprintf( __( '%1$s off per item for over %2$s days', 'booking-and-rental-manager-for-woocommerce' ), $value, $days );
		} else {
			/* translators: 1: discount rate, e.g. "50%"; 2: number of days. */
			$note = sprintf( __( '%1$s off for over %2$s days', 'booking-and-rental-manager-for-woocommerce' ), $value, $days );
		}

		return '(' . $note . ')';
	}

	/****************************************************
	 * Discount Over X Days for one booking, or [].
	 *
	 * The base is the rental itself (duration + services) — never fees, the
	 * refundable deposit or tax — so the booking summary and the cart agree.
	 *
	 * @param int   $post_id       Rental item.
	 * @param int   $days          Days the booking is billed for.
	 * @param float $rental_total  Rental subtotal the discount comes off.
	 * @param int   $item_quantity Units a fixed discount is multiplied by.
	 * @return array rbfw_get_discount_array() result; [] when none applies.
	 ****************************************************/
	function rbfw_booking_discount( $post_id, $days, $rental_total, $item_quantity = 1 ) {
		if ( ! function_exists( 'rbfw_get_discount_array' ) || (float) $rental_total <= 0 || (int) $days <= 0 ) {
			return array();
		}
		$discount = rbfw_get_discount_array( $post_id, (int) $days, (float) $rental_total, max( 1, (int) $item_quantity ) );
		if ( ! is_array( $discount ) || empty( $discount['discount_amount'] ) ) {
			return array();
		}
		// Older addon builds could discount past zero.
		$discount['discount_amount'] = min( (float) $discount['discount_amount'], (float) $rental_total );
		$discount['total_amount']    = (float) $rental_total - $discount['discount_amount'];
		return $discount;
	}

	/****************************************************
	 * Seasonal Pricing addon: per-item rates of a Multiple Items rental for the
	 * season the pick-up date falls in.
	 *
	 * @param int    $post_id Multiple Items rental.
	 * @param string $date    Pick-up date (any strtotime() format).
	 * @return array item_name => [ 'hourly_price' => float, ... ] holding only the
	 *               rates the season actually sets; [] outside every season.
	 ****************************************************/
	function rbfw_mi_seasonal_prices( $post_id, $date ) {
		if ( ! function_exists( 'is_plugin_active' ) || ! is_plugin_active( 'booking-and-rental-manager-seasonal-pricing/rent-seasonal-pricing.php' ) ) {
			return array();
		}
		$seasons = get_post_meta( $post_id, 'rbfw_multiple_items_sp', true );
		$date_ts = $date ? strtotime( (string) $date ) : false;
		if ( empty( $seasons ) || ! is_array( $seasons ) || false === $date_ts ) {
			return array();
		}
		$ymd = gmdate( 'Y-m-d', $date_ts );
		foreach ( $seasons as $season ) {
			if ( empty( $season['start_date'] ) || empty( $season['end_date'] ) || empty( $season['item_prices'] ) || ! is_array( $season['item_prices'] ) ) {
				continue;
			}
			$start = strtotime( $season['start_date'] );
			$end   = strtotime( $season['end_date'] );
			if ( false === $start || false === $end || $ymd < gmdate( 'Y-m-d', $start ) || $ymd > gmdate( 'Y-m-d', $end ) ) {
				continue;
			}
			$prices = array();
			foreach ( $season['item_prices'] as $row ) {
				if ( empty( $row['item_name'] ) ) {
					continue;
				}
				foreach ( array( 'hourly_price', 'daily_price', 'weekly_price', 'monthly_price' ) as $key ) {
					if ( isset( $row[ $key ] ) && '' !== trim( (string) $row[ $key ] ) && is_numeric( $row[ $key ] ) ) {
						$prices[ (string) $row['item_name'] ][ $key ] = (float) $row[ $key ];
					}
				}
			}
			return $prices; // First matching season wins, as for the other rent types.
		}
		return array();
	}

	/**
	 * Per-item Multi-Day Price Saver (MDS) rates for a Multiple Items rental
	 * given the booking duration in days.
	 *
	 * @param int $post_id    Multiple Items rental.
	 * @param int $total_days Booking duration in days (minimum 1).
	 * @return array item_name => [ 'hourly_price' => float, ... ] holding only the
	 *               rates the matching MDS rule actually sets; [] if no rule matches.
	 */
	function rbfw_mi_mds_prices( $post_id, $total_days ) {
		if ( ! function_exists( 'is_plugin_active' ) || ! is_plugin_active( 'multi-day-price-saver-addon-for-wprently/additional-day-price.php' ) ) {
			return array();
		}
		$rules      = get_post_meta( $post_id, 'rbfw_multiple_items_mds', true );
		$total_days = max( 1, absint( $total_days ) );
		if ( empty( $rules ) || ! is_array( $rules ) ) {
			return array();
		}
		foreach ( $rules as $rule ) {
			if ( empty( $rule['item_prices'] ) || ! is_array( $rule['item_prices'] ) ) {
				continue;
			}
			$start_day = isset( $rule['start_day'] ) ? absint( $rule['start_day'] ) : 0;
			$end_day   = isset( $rule['end_day'] ) ? absint( $rule['end_day'] ) : 0;
			if ( $start_day <= 0 || $total_days < $start_day ) {
				continue;
			}
			if ( $end_day > 0 && $total_days > $end_day ) {
				continue;
			}
			$prices = array();
			foreach ( $rule['item_prices'] as $row ) {
				if ( empty( $row['item_name'] ) ) {
					continue;
				}
				foreach ( array( 'hourly_price', 'daily_price', 'weekly_price', 'monthly_price' ) as $key ) {
					if ( isset( $row[ $key ] ) && '' !== trim( (string) $row[ $key ] ) && is_numeric( $row[ $key ] ) ) {
						$prices[ (string) $row['item_name'] ][ $key ] = (float) $row[ $key ];
					}
				}
			}
			return $prices;
		}
		return array();
	}

	/****************************************************
	 * Check Discount Over Days Plugin Active
	 ****************************************************/
	function rbfw_check_discount_over_days_plugin_active() {
		if ( is_plugin_active( 'booking-and-rental-manager-discount-over-x-days/rent-discount-over-x-days.php' ) ) {
			return true;
		} else {
			return false;
		}
	}
	/****************************************************
	 * Get hourly/daily price for Bike/Car Multiple Day
	 ****************************************************/
	function rbfw_get_bike_car_md_hourly_daily_price( $rbfw_id, $price_type ) {
		if ( empty( $rbfw_id ) || empty( $price_type ) ) {
			return;
		}
		$daily_rate  = get_post_meta( $rbfw_id, 'rbfw_daily_rate', true ) ? get_post_meta( $rbfw_id, 'rbfw_daily_rate', true ) : 0;
		$hourly_rate = get_post_meta( $rbfw_id, 'rbfw_hourly_rate', true ) ? get_post_meta( $rbfw_id, 'rbfw_hourly_rate', true ) : 0;
		// sunday rate
		$hourly_rate_sun = get_post_meta( $rbfw_id, 'rbfw_sun_hourly_rate', true ) ? get_post_meta( $rbfw_id, 'rbfw_sun_hourly_rate', true ) : 0;
		$daily_rate_sun  = get_post_meta( $rbfw_id, 'rbfw_sun_daily_rate', true ) ? get_post_meta( $rbfw_id, 'rbfw_sun_daily_rate', true ) : 0;
		$enabled_sun     = get_post_meta( $rbfw_id, 'rbfw_enable_sun_day', true ) ? get_post_meta( $rbfw_id, 'rbfw_enable_sun_day', true ) : 'yes';
		// monday rate
		$hourly_rate_mon = get_post_meta( $rbfw_id, 'rbfw_mon_hourly_rate', true ) ? get_post_meta( $rbfw_id, 'rbfw_mon_hourly_rate', true ) : 0;
		$daily_rate_mon  = get_post_meta( $rbfw_id, 'rbfw_mon_daily_rate', true ) ? get_post_meta( $rbfw_id, 'rbfw_mon_daily_rate', true ) : 0;
		$enabled_mon     = get_post_meta( $rbfw_id, 'rbfw_enable_mon_day', true ) ? get_post_meta( $rbfw_id, 'rbfw_enable_mon_day', true ) : 'yes';
		// tuesday rate
		$hourly_rate_tue = get_post_meta( $rbfw_id, 'rbfw_tue_hourly_rate', true ) ? get_post_meta( $rbfw_id, 'rbfw_tue_hourly_rate', true ) : 0;
		$daily_rate_tue  = get_post_meta( $rbfw_id, 'rbfw_tue_daily_rate', true ) ? get_post_meta( $rbfw_id, 'rbfw_tue_daily_rate', true ) : 0;
		$enabled_tue     = get_post_meta( $rbfw_id, 'rbfw_enable_tue_day', true ) ? get_post_meta( $rbfw_id, 'rbfw_enable_tue_day', true ) : 'yes';
		// wednesday rate
		$hourly_rate_wed = get_post_meta( $rbfw_id, 'rbfw_wed_hourly_rate', true ) ? get_post_meta( $rbfw_id, 'rbfw_wed_hourly_rate', true ) : 0;
		$daily_rate_wed  = get_post_meta( $rbfw_id, 'rbfw_wed_daily_rate', true ) ? get_post_meta( $rbfw_id, 'rbfw_wed_daily_rate', true ) : 0;
		$enabled_wed     = get_post_meta( $rbfw_id, 'rbfw_enable_wed_day', true ) ? get_post_meta( $rbfw_id, 'rbfw_enable_wed_day', true ) : 'yes';
		// thursday rate
		$hourly_rate_thu = get_post_meta( $rbfw_id, 'rbfw_thu_hourly_rate', true ) ? get_post_meta( $rbfw_id, 'rbfw_thu_hourly_rate', true ) : 0;
		$daily_rate_thu  = get_post_meta( $rbfw_id, 'rbfw_thu_daily_rate', true ) ? get_post_meta( $rbfw_id, 'rbfw_thu_daily_rate', true ) : 0;
		$enabled_thu     = get_post_meta( $rbfw_id, 'rbfw_enable_thu_day', true ) ? get_post_meta( $rbfw_id, 'rbfw_enable_thu_day', true ) : 'yes';
		// friday rate
		$hourly_rate_fri = get_post_meta( $rbfw_id, 'rbfw_fri_hourly_rate', true ) ? get_post_meta( $rbfw_id, 'rbfw_fri_hourly_rate', true ) : 0;
		$daily_rate_fri  = get_post_meta( $rbfw_id, 'rbfw_fri_daily_rate', true ) ? get_post_meta( $rbfw_id, 'rbfw_fri_daily_rate', true ) : 0;
		$enabled_fri     = get_post_meta( $rbfw_id, 'rbfw_enable_fri_day', true ) ? get_post_meta( $rbfw_id, 'rbfw_enable_fri_day', true ) : 'yes';
		// saturday rate
		$hourly_rate_sat = get_post_meta( $rbfw_id, 'rbfw_sat_hourly_rate', true ) ? get_post_meta( $rbfw_id, 'rbfw_sat_hourly_rate', true ) : 0;
		$daily_rate_sat  = get_post_meta( $rbfw_id, 'rbfw_sat_daily_rate', true ) ? get_post_meta( $rbfw_id, 'rbfw_sat_daily_rate', true ) : 0;
		$enabled_sat     = get_post_meta( $rbfw_id, 'rbfw_enable_sat_day', true ) ? get_post_meta( $rbfw_id, 'rbfw_enable_sat_day', true ) : 'yes';
		$current_day     = gmdate( 'D' );
		if ( $current_day == 'Sun' && $enabled_sun == 'yes' ) {
			$hourly_rate = $hourly_rate_sun;
			$daily_rate  = $daily_rate_sun;
		} elseif ( $current_day == 'Mon' && $enabled_mon == 'yes' ) {
			$hourly_rate = $hourly_rate_mon;
			$daily_rate  = $daily_rate_mon;
		} elseif ( $current_day == 'Tue' && $enabled_tue == 'yes' ) {
			$hourly_rate = $hourly_rate_tue;
			$daily_rate  = $daily_rate_tue;
		} elseif ( $current_day == 'Wed' && $enabled_wed == 'yes' ) {
			$hourly_rate = $hourly_rate_wed;
			$daily_rate  = $daily_rate_wed;
		} elseif ( $current_day == 'Thu' && $enabled_thu == 'yes' ) {
			$hourly_rate = $hourly_rate_thu;
			$daily_rate  = $daily_rate_thu;
		} elseif ( $current_day == 'Fri' && $enabled_fri == 'yes' ) {
			$hourly_rate = $hourly_rate_fri;
			$daily_rate  = $daily_rate_fri;
		} elseif ( $current_day == 'Sat' && $enabled_sat == 'yes' ) {
			$hourly_rate = $hourly_rate_sat;
			$daily_rate  = $daily_rate_sat;
		} else {
			$hourly_rate = $hourly_rate;
			$daily_rate  = $daily_rate;
		}
		$current_date   = gmdate( 'Y-m-d' );
		$rbfw_sp_prices = get_post_meta( $rbfw_id, 'rbfw_seasonal_prices', true );
		if ( ! empty( $rbfw_sp_prices ) ) {
			$sp_array = [];
			$i        = 0;
			foreach ( $rbfw_sp_prices as $value ) {
				$rbfw_sp_start_date               = $value['rbfw_sp_start_date'];
				$rbfw_sp_end_date                 = $value['rbfw_sp_end_date'];
				$rbfw_sp_price_h                  = $value['rbfw_sp_price_h'];
				$rbfw_sp_price_d                  = $value['rbfw_sp_price_d'];
				$sp_array[ $i ]['sp_dates']       = rbfw_getBetweenDates( $rbfw_sp_start_date, $rbfw_sp_end_date );
				$sp_array[ $i ]['sp_hourly_rate'] = $rbfw_sp_price_h;
				$sp_array[ $i ]['sp_daily_rate']  = $rbfw_sp_price_d;
				$i ++;
			}
			foreach ( $sp_array as $sp_arr ) {
				if ( in_array( $current_date, $sp_arr['sp_dates'] ) ) {
					$hourly_rate = $sp_arr['sp_hourly_rate'];
					$daily_rate  = $sp_arr['sp_daily_rate'];
				}
			}
		}
		if ( $price_type == 'hourly' ) {
			return $hourly_rate;
		}
		if ( $price_type == 'daily' ) {
			return $daily_rate;
		}
	}
// Related products function
	add_action( 'rbfw_related_products_style_two', 'rbfw_related_products_style_two' );
	function rbfw_related_products_style_two( $post_id ) {
		if ( empty( $post_id ) ) {
			return;
		}
		global $rbfw;
		$rbfw_related_post_raw = get_post_meta( $post_id, 'rbfw_releted_rbfw', true );
		$rbfw_related_post_arr = $rbfw_related_post_raw ? rbfw_safe_unserialize( $rbfw_related_post_raw ) : array();
		$hourly_rate_label     = ($rbfw->get_option_trans( 'rbfw_text_hourly_rate', 'rbfw_basic_translation_settings' ) && want_loco_translate() == 'no' )
            ? esc_html( $rbfw->get_option_trans( 'rbfw_text_hourly_rate', 'rbfw_basic_translation_settings' ) )
            : esc_html__( 'Hourly rate', 'booking-and-rental-manager-for-woocommerce' );
		$prices_start_at       = ($rbfw->get_option_trans( 'rbfw_text_prices_start_at', 'rbfw_basic_translation_settings' ) && want_loco_translate() == 'no' )
            ? esc_html( $rbfw->get_option_trans( 'rbfw_text_prices_start_at', 'rbfw_basic_translation_settings' ) )
            : esc_html__( 'Prices start at', 'booking-and-rental-manager-for-woocommerce' );
		if ( ! empty( $rbfw_related_post_arr ) ) {
			update_postmeta_cache( array_map( 'intval', $rbfw_related_post_arr ) );
			echo '<div class="owl-carousel owl-theme t_carousel">';
			foreach ( $rbfw_related_post_arr as $rbfw_related_post_id ) {
				$rbfw_rent_type = get_post_meta( $rbfw_related_post_id, 'rbfw_item_type', true );
				$gallery_images = get_post_meta( $rbfw_related_post_id, 'rbfw_gallery_images', true );
				if ( isset( $gallery_images[0] ) ) {
					$gallery_image = wp_get_attachment_url( $gallery_images[0] );
				} else {
					$gallery_image = RBFW_PLUGIN_URL . '/assets/images/no_image.png';
				}
				$thumb_url = ! empty( get_the_post_thumbnail_url( $rbfw_related_post_id, 'full' ) ) ? get_the_post_thumbnail_url( $rbfw_related_post_id, 'full' ) : $gallery_image;
				$title     = get_the_title( $rbfw_related_post_id );
				$price     = get_post_meta( $rbfw_related_post_id, 'rbfw_hourly_rate', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_hourly_rate', true ) : 0;
				$price     = (float) $price;
				// sunday rate
				$price_sun   = get_post_meta( $rbfw_related_post_id, 'rbfw_sun_hourly_rate', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_sun_hourly_rate', true ) : 0;
				$enabled_sun = get_post_meta( $rbfw_related_post_id, 'rbfw_enable_sun_day', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_enable_sun_day', true ) : 'yes';
				// monday rate
				$price_mon   = get_post_meta( $rbfw_related_post_id, 'rbfw_mon_hourly_rate', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_mon_hourly_rate', true ) : 0;
				$enabled_mon = get_post_meta( $rbfw_related_post_id, 'rbfw_enable_mon_day', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_enable_mon_day', true ) : 'yes';
				// tuesday rate
				$price_tue   = get_post_meta( $rbfw_related_post_id, 'rbfw_tue_hourly_rate', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_tue_hourly_rate', true ) : 0;
				$enabled_tue = get_post_meta( $rbfw_related_post_id, 'rbfw_enable_tue_day', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_enable_tue_day', true ) : 'yes';
				// wednesday rate
				$price_wed   = get_post_meta( $rbfw_related_post_id, 'rbfw_wed_hourly_rate', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_wed_hourly_rate', true ) : 0;
				$enabled_wed = get_post_meta( $rbfw_related_post_id, 'rbfw_enable_wed_day', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_enable_wed_day', true ) : 'yes';
				// thursday rate
				$price_thu   = get_post_meta( $rbfw_related_post_id, 'rbfw_thu_hourly_rate', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_thu_hourly_rate', true ) : 0;
				$enabled_thu = get_post_meta( $rbfw_related_post_id, 'rbfw_enable_thu_day', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_enable_thu_day', true ) : 'yes';
				// friday rate
				$price_fri   = get_post_meta( $rbfw_related_post_id, 'rbfw_fri_hourly_rate', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_fri_hourly_rate', true ) : 0;
				$enabled_fri = get_post_meta( $rbfw_related_post_id, 'rbfw_enable_fri_day', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_enable_fri_day', true ) : 'yes';
				// saturday rate
				$price_sat   = get_post_meta( $rbfw_related_post_id, 'rbfw_sat_hourly_rate', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_sat_hourly_rate', true ) : 0;
				$enabled_sat = get_post_meta( $rbfw_related_post_id, 'rbfw_enable_sat_day', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_enable_sat_day', true ) : 'yes';
				$current_day = gmdate( 'D' );
				if ( $current_day == 'Sun' && $enabled_sun == 'yes' ) {
					$price = (float) $price_sun;
				} elseif ( $current_day == 'Mon' && $enabled_mon == 'yes' ) {
					$price = (float) $price_mon;
				} elseif ( $current_day == 'Tue' && $enabled_tue == 'yes' ) {
					$price = (float) $price_tue;
				} elseif ( $current_day == 'Wed' && $enabled_wed == 'yes' ) {
					$price = (float) $price_wed;
				} elseif ( $current_day == 'Thu' && $enabled_thu == 'yes' ) {
					$price = (float) $price_thu;
				} elseif ( $current_day == 'Fri' && $enabled_fri == 'yes' ) {
					$price = (float) $price_fri;
				} elseif ( $current_day == 'Sat' && $enabled_sat == 'yes' ) {
					$price = (float) $price_sat;
				} else {
					$price = (float) $price;
				}
				$current_date   = gmdate( 'Y-m-d' );
				$rbfw_sp_prices = get_post_meta( $rbfw_related_post_id, 'rbfw_seasonal_prices', true );
				if ( ! empty( $rbfw_sp_prices ) ) {
					$sp_array = [];
					$i        = 0;
					foreach ( $rbfw_sp_prices as $value ) {
						$rbfw_sp_start_date               = $value['rbfw_sp_start_date'];
						$rbfw_sp_end_date                 = $value['rbfw_sp_end_date'];
						$rbfw_sp_price_h                  = $value['rbfw_sp_price_h'];
						$rbfw_sp_price_d                  = $value['rbfw_sp_price_d'];
						$sp_array[ $i ]['sp_dates']       = rbfw_getBetweenDates( $rbfw_sp_start_date, $rbfw_sp_end_date );
						$sp_array[ $i ]['sp_hourly_rate'] = $rbfw_sp_price_h;
						$sp_array[ $i ]['sp_daily_rate']  = $rbfw_sp_price_d;
						$i ++;
					}
					foreach ( $sp_array as $sp_arr ) {
						if ( in_array( $current_date, $sp_arr['sp_dates'] ) ) {
							$price = (float) $sp_arr['sp_hourly_rate'];
						}
					}
				}
				$permalink = get_the_permalink( $rbfw_related_post_id );
				/* Resort Type */
				$rbfw_room_data = get_post_meta( $rbfw_related_post_id, 'rbfw_resort_room_data', true );
				if ( ! empty( $rbfw_room_data ) && $rbfw_rent_type == 'resort' ):
					$rbfw_daylong_rate  = [];
					$rbfw_daynight_rate = [];
					foreach ( $rbfw_room_data as $key => $value ) {
						if ( ! empty( $value['rbfw_room_daylong_rate'] ) ) {
							$rbfw_daylong_rate[] = $value['rbfw_room_daylong_rate'];
						}
						if ( ! empty( $value['rbfw_room_daynight_rate'] ) ) {
							$rbfw_daynight_rate[] = $value['rbfw_room_daynight_rate'];
						}
					}
					$merged_arr = array_merge( $rbfw_daylong_rate, $rbfw_daynight_rate );
					if ( ! empty( $merged_arr ) ) {
						$smallest_price = min( $merged_arr );
						$smallest_price = (float) $smallest_price;
					} else {
						$smallest_price = 0;
					}
					$price = $smallest_price;
				endif;
				/* Single Day/Appointment Type */
				$rbfw_bike_car_sd_data = get_post_meta( $rbfw_related_post_id, 'rbfw_bike_car_sd_data', true );
				if ( ! empty( $rbfw_bike_car_sd_data ) && ( $rbfw_rent_type == 'bike_car_sd' || $rbfw_rent_type == 'appointment' ) ):
					$rbfw_price_arr = [];
					foreach ( $rbfw_bike_car_sd_data as $key => $value ) {
						if ( ! empty( $value['price'] ) ) {
							$rbfw_price_arr[] = $value['price'];
						}
					}
					if ( ! empty( $rbfw_price_arr ) ) {
						$smallest_price = min( $rbfw_price_arr );
						$smallest_price = (float) $smallest_price;
					} else {
						$smallest_price = 0;
					}
					$price = $smallest_price;
				endif;
				$post_review_rating = function_exists( 'rbfw_review_display_average_rating' ) ? rbfw_review_display_average_rating( $rbfw_related_post_id ) : '';
				$highlited_features = get_post_meta( $rbfw_related_post_id, 'rbfw_highlights_texts', true ) ? rbfw_safe_unserialize( get_post_meta( $rbfw_related_post_id, 'rbfw_highlights_texts', true ) ) : [];
				?>
                <div class="item">
                    <div class="rbfw-related-product-inner">
                        <div class="rbfw-related-product-thumb-wrap"><a href="<?php echo esc_url( $permalink ); ?>">
                                <div class="rbfw-related-product-thumb" style="background-image:url(<?php echo esc_url( $thumb_url ); ?>)"></div>
                            </a></div>
                        <div class="rbfw-related-product-bottom-card">
                            <div class="rbfw-related-product-bottom-card-pricing-box">
								<?php if ( $rbfw_rent_type != 'resort' && $rbfw_rent_type != 'bike_car_sd' && $rbfw_rent_type != 'appointment' ): ?>
                                    <div class="rbfw-related-product-price-wrap"><?php echo esc_html( $hourly_rate_label ); ?>: <?php echo wp_kses( wc_price($price) , rbfw_allowed_html()); ?></div>
								<?php endif; ?>

								<?php if ( $rbfw_rent_type == 'resort' && ! empty( $rbfw_room_data ) ): ?>
                                    <div class="rbfw-related-product-price-wrap"><?php echo esc_html( $prices_start_at ); ?>: <?php echo wp_kses( wc_price($price) , rbfw_allowed_html()); ?></div>
								<?php endif; ?>

								<?php if ( ( $rbfw_rent_type == 'bike_car_sd' || $rbfw_rent_type == 'appointment' ) && ! empty( $rbfw_bike_car_sd_data ) ): ?>
                                    <div class="rbfw-related-product-price-wrap"><?php echo esc_html( $prices_start_at ); ?>: <?php echo wp_kses( wc_price($price) , rbfw_allowed_html()); ?></div>
								<?php endif; ?>
                            </div>
                            <h3 class="rbfw-related-product-title-wrap"><a href="<?php echo esc_url( $permalink ); ?>"><?php echo esc_html( $title ); ?></a></h3>
							<?php if ( ! empty( $highlited_features ) ): ?>
                                <div class="rbfw-related-product-features">
									<?php if ( $highlited_features ) : ?>
                                        <ul>
											<?php
												$i = 1;
												foreach ( $highlited_features as $feature ) :
													if ( $i <= 4 ) {
														if ( $feature['icon'] ):
															$icon = $feature['icon'];
														else:
															$icon = 'fas fa-arrow-right';
														endif;
														if ( $feature['title'] ):
															$rand_number = wp_rand();
															echo '<li class="title' . esc_attr($rand_number) . '"><i class="' . esc_attr($icon) . '"></i></li>';
															?>
                                                            <script>
																jQuery(document).ready(function () {
																	// Escape variables properly for JavaScript context
																	let content<?php echo esc_js( $rand_number ); ?> = '<?php echo esc_html( $feature['title'] ); ?>';
																	tippy('.title<?php echo esc_js( $rand_number ); ?>', {
																		content: content<?php echo esc_js( $rand_number ); ?>,
																		theme: 'blue',
																		placement: 'top'
																	});
																});
															</script>
														<?php
														endif;
													}
													$i ++;
												endforeach;
											?>
                                        </ul>
									<?php endif; ?>
                                </div>
							<?php endif; ?>
                        </div>
                        <div class="rbfw-related-product-btn-wrap"><a href="<?php echo esc_url( $permalink ); ?>" class="rbfw-related-product-btn"><?php rbfw_string( 'rbfw_text_book_it', esc_html__( 'Book It', 'booking-and-rental-manager-for-woocommerce' ) ); ?></a></div>
                    </div>
                </div>
				<?php
			}
			echo '</div>';
		}
		?>
        <script>
            jQuery(document).ready(function () {
                jQuery(".owl-carousel.t_carousel").owlCarousel({
                    loop: true,
                    margin: 15,
                    responsiveClass: true,
                    dots: true,
                    responsive: {
                        0: {
                            items: 1,
                            //nav:false,
                            dots: true
                        },
                        600: {
                            items: 2,
                            //nav:false,
                            dots: true
                        },
                        1000: {
                            items: 4,
                            //nav:false,
                            loop: true,
                            dots: true
                        }
                    }
                });
            });
        </script>
		<?php
	}
// Related products function
	add_action( 'rbfw_related_products_style_three', 'rbfw_related_products_style_three' );
	function rbfw_related_products_style_three( $post_id ) {
		if ( empty( $post_id ) ) {
			return;
		}
		global $rbfw;
		$rbfw_related_post_raw = get_post_meta( $post_id, 'rbfw_releted_rbfw', true );
		$rbfw_related_post_arr = $rbfw_related_post_raw ? rbfw_safe_unserialize( $rbfw_related_post_raw ) : array();
		$hourly_rate_label     = ( $rbfw->get_option_trans( 'rbfw_text_hourly_rate', 'rbfw_basic_translation_settings' ) && want_loco_translate() == 'no' )
            ? esc_html( $rbfw->get_option_trans( 'rbfw_text_hourly_rate', 'rbfw_basic_translation_settings' ) )
            : esc_html__( 'Hourly rate', 'booking-and-rental-manager-for-woocommerce' );
		$prices_start_at       = ( $rbfw->get_option_trans( 'rbfw_text_prices_start_at', 'rbfw_basic_translation_settings' ) && want_loco_translate() == 'no' )
            ? esc_html( $rbfw->get_option_trans( 'rbfw_text_prices_start_at', 'rbfw_basic_translation_settings' ) )
            : esc_html__( 'Prices start at', 'booking-and-rental-manager-for-woocommerce' );
		$reviews_label         = ( $rbfw->get_option_trans( 'rbfw_text_reviews', 'rbfw_basic_translation_settings' ) && want_loco_translate() == 'no' )
            ? esc_html( $rbfw->get_option_trans( 'rbfw_text_reviews', 'rbfw_basic_translation_settings' ) )
            : esc_html__( 'Reviews', 'booking-and-rental-manager-for-woocommerce' );
		if ( ! empty( $rbfw_related_post_arr ) ) {
			update_postmeta_cache( array_map( 'intval', $rbfw_related_post_arr ) );
			echo '<div class="owl-carousel owl-theme t_carousel">';
			foreach ( $rbfw_related_post_arr as $rbfw_related_post_id ) {
				$gallery_images = get_post_meta( $rbfw_related_post_id, 'rbfw_gallery_images', true );
				if ( isset( $gallery_images[0] ) ) {
					$gallery_image = wp_get_attachment_url( $gallery_images[0] );
				} else {
					$gallery_image = RBFW_PLUGIN_URL . '/assets/images/no_image.png';
				}
				$rbfw_rent_type          = get_post_meta( $rbfw_related_post_id, 'rbfw_item_type', true );
				$thumb_url               = ! empty( get_the_post_thumbnail_url( $rbfw_related_post_id, 'full' ) ) ? get_the_post_thumbnail_url( $rbfw_related_post_id, 'full' ) : $gallery_image;
				$title                   = get_the_title( $rbfw_related_post_id );
				$daily_rate_label        = ( $rbfw->get_option_trans( 'rbfw_text_daily_rate', 'rbfw_basic_translation_settings' ) && want_loco_translate() == 'no' )
                    ? esc_html( $rbfw->get_option_trans( 'rbfw_text_daily_rate', 'rbfw_basic_translation_settings' ) )
                    : esc_html__( 'Daily rate', 'booking-and-rental-manager-for-woocommerce' ) ;
				$rbfw_enable_hourly_rate = get_post_meta( $rbfw_related_post_id, 'rbfw_enable_hourly_rate', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_enable_hourly_rate', true ) : 'no';
				if ( $rbfw_enable_hourly_rate == 'no' ) {
					$the_price_label = $daily_rate_label;
				} else {
					$the_price_label = $hourly_rate_label;
				}

				$rbfw_rent_type  = get_post_meta( $rbfw_related_post_id, 'rbfw_item_type', true );
				if ( $rbfw_enable_hourly_rate == 'yes' ) {
					$price     = get_post_meta( $rbfw_related_post_id, 'rbfw_hourly_rate', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_hourly_rate', true ) : 0;
					$price_sun = get_post_meta( $rbfw_related_post_id, 'rbfw_sun_hourly_rate', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_sun_hourly_rate', true ) : 0;
					$price_mon = get_post_meta( $rbfw_related_post_id, 'rbfw_mon_hourly_rate', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_mon_hourly_rate', true ) : 0;
					$price_tue = get_post_meta( $rbfw_related_post_id, 'rbfw_tue_hourly_rate', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_tue_hourly_rate', true ) : 0;
					$price_wed = get_post_meta( $rbfw_related_post_id, 'rbfw_wed_hourly_rate', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_wed_hourly_rate', true ) : 0;
					$price_thu = get_post_meta( $rbfw_related_post_id, 'rbfw_thu_hourly_rate', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_thu_hourly_rate', true ) : 0;
					$price_fri = get_post_meta( $rbfw_related_post_id, 'rbfw_fri_hourly_rate', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_fri_hourly_rate', true ) : 0;
					$price_sat = get_post_meta( $rbfw_related_post_id, 'rbfw_sat_hourly_rate', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_sat_hourly_rate', true ) : 0;
				} else {
					$price     = get_post_meta( $rbfw_related_post_id, 'rbfw_daily_rate', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_daily_rate', true ) : 0;
					$price_sun = get_post_meta( $rbfw_related_post_id, 'rbfw_sun_daily_rate', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_sun_daily_rate', true ) : 0;
					$price_mon = get_post_meta( $rbfw_related_post_id, 'rbfw_mon_daily_rate', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_mon_daily_rate', true ) : 0;
					$price_tue = get_post_meta( $rbfw_related_post_id, 'rbfw_tue_daily_rate', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_tue_daily_rate', true ) : 0;
					$price_wed = get_post_meta( $rbfw_related_post_id, 'rbfw_wed_daily_rate', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_wed_daily_rate', true ) : 0;
					$price_thu = get_post_meta( $rbfw_related_post_id, 'rbfw_thu_daily_rate', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_thu_daily_rate', true ) : 0;
					$price_fri = get_post_meta( $rbfw_related_post_id, 'rbfw_fri_daily_rate', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_fri_daily_rate', true ) : 0;
					$price_sat = get_post_meta( $rbfw_related_post_id, 'rbfw_sat_daily_rate', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_sat_daily_rate', true ) : 0;
				}
				$price       = (float) $price;
				$enabled_sun = get_post_meta( $rbfw_related_post_id, 'rbfw_enable_sun_day', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_enable_sun_day', true ) : 'yes';
				$enabled_mon = get_post_meta( $rbfw_related_post_id, 'rbfw_enable_mon_day', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_enable_mon_day', true ) : 'yes';
				$enabled_tue = get_post_meta( $rbfw_related_post_id, 'rbfw_enable_tue_day', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_enable_tue_day', true ) : 'yes';
				$enabled_wed = get_post_meta( $rbfw_related_post_id, 'rbfw_enable_wed_day', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_enable_wed_day', true ) : 'yes';
				$enabled_thu = get_post_meta( $rbfw_related_post_id, 'rbfw_enable_thu_day', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_enable_thu_day', true ) : 'yes';
				$enabled_fri = get_post_meta( $rbfw_related_post_id, 'rbfw_enable_fri_day', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_enable_fri_day', true ) : 'yes';
				$enabled_sat = get_post_meta( $rbfw_related_post_id, 'rbfw_enable_sat_day', true ) ? get_post_meta( $rbfw_related_post_id, 'rbfw_enable_sat_day', true ) : 'yes';
				$current_day = gmdate( 'D' );
				if ( $current_day == 'Sun' && $enabled_sun == 'yes' ) {
					$price = (float) $price_sun;
				} elseif ( $current_day == 'Mon' && $enabled_mon == 'yes' ) {
					$price = (float) $price_mon;
				} elseif ( $current_day == 'Tue' && $enabled_tue == 'yes' ) {
					$price = (float) $price_tue;
				} elseif ( $current_day == 'Wed' && $enabled_wed == 'yes' ) {
					$price = (float) $price_wed;
				} elseif ( $current_day == 'Thu' && $enabled_thu == 'yes' ) {
					$price = (float) $price_thu;
				} elseif ( $current_day == 'Fri' && $enabled_fri == 'yes' ) {
					$price = (float) $price_fri;
				} elseif ( $current_day == 'Sat' && $enabled_sat == 'yes' ) {
					$price = (float) $price_sat;
				} else {
					$price = (float) $price;
				}
				$current_date   = gmdate( 'Y-m-d' );
				$rbfw_sp_prices = get_post_meta( $rbfw_related_post_id, 'rbfw_seasonal_prices', true );
				if ( ! empty( $rbfw_sp_prices ) ) {
					$sp_array = [];
					$i        = 0;
					foreach ( $rbfw_sp_prices as $value ) {
						$rbfw_sp_start_date               = $value['rbfw_sp_start_date'];
						$rbfw_sp_end_date                 = $value['rbfw_sp_end_date'];
						$rbfw_sp_price_h                  = $value['rbfw_sp_price_h'];
						$rbfw_sp_price_d                  = $value['rbfw_sp_price_d'];
						$sp_array[ $i ]['sp_dates']       = rbfw_getBetweenDates( $rbfw_sp_start_date, $rbfw_sp_end_date );
						$sp_array[ $i ]['sp_hourly_rate'] = $rbfw_sp_price_h;
						$sp_array[ $i ]['sp_daily_rate']  = $rbfw_sp_price_d;
						$i ++;
					}
					foreach ( $sp_array as $sp_arr ) {
						if ( in_array( $current_date, $sp_arr['sp_dates'] ) ) {
							if ( $rbfw_enable_hourly_rate == 'yes' ) {
								$price = (float) $sp_arr['sp_hourly_rate'];
							} else {
								$price = (float) $sp_arr['sp_daily_rate'];
							}
						}
					}
				}
				$permalink = get_the_permalink( $rbfw_related_post_id );
				/* Resort Type */
				$rbfw_room_data = get_post_meta( $rbfw_related_post_id, 'rbfw_resort_room_data', true );
				if ( ! empty( $rbfw_room_data ) && $rbfw_rent_type == 'resort' ) {
					$rbfw_daylong_rate  = [];
					$rbfw_daynight_rate = [];
					foreach ( $rbfw_room_data as $key => $value ) {
						if ( ! empty( $value['rbfw_room_daylong_rate'] ) ) {
							$rbfw_daylong_rate[] = $value['rbfw_room_daylong_rate'];
						}
						if ( ! empty( $value['rbfw_room_daynight_rate'] ) ) {
							$rbfw_daynight_rate[] = $value['rbfw_room_daynight_rate'];
						}
					}
					$merged_arr = array_merge( $rbfw_daylong_rate, $rbfw_daynight_rate );
					if ( ! empty( $merged_arr ) ) {
						$smallest_price = min( $merged_arr );
						$smallest_price = (float) $smallest_price;
					} else {
						$smallest_price = 0;
					}
					$price = $smallest_price;
				}
				/* Single Day/Appointment Type */
				$rbfw_bike_car_sd_data = get_post_meta( $rbfw_related_post_id, 'rbfw_bike_car_sd_data', true );
				if ( ! empty( $rbfw_bike_car_sd_data ) && ( $rbfw_rent_type == 'bike_car_sd' || $rbfw_rent_type == 'appointment' ) ) {
					$rbfw_price_arr = [];
					foreach ( $rbfw_bike_car_sd_data as $key => $value ) {
						if ( ! empty( $value['price'] ) ) {
							$rbfw_price_arr[] = $value['price'];
						}
					}
					if ( ! empty( $rbfw_price_arr ) ) {
						$smallest_price = min( $rbfw_price_arr );
						$smallest_price = (float) $smallest_price;
					} else {
						$smallest_price = 0;
					}
					$price = $smallest_price;
				}
				$post_review_rating = function_exists( 'rbfw_review_display_average_rating' ) ? rbfw_review_display_average_rating( $rbfw_related_post_id ) : '';
				$highlited_features = get_post_meta( $rbfw_related_post_id, 'rbfw_highlights_texts', true ) ? rbfw_safe_unserialize( get_post_meta( $rbfw_related_post_id, 'rbfw_highlights_texts', true ) ) : [];
				$review_count       = function_exists( 'rbfw_review_count_comments_by_id' ) ? rbfw_review_count_comments_by_id( $rbfw_related_post_id ) : '';
				$average_review     = function_exists( 'rbfw_review_get_average_by_id' ) ? rbfw_review_get_average_by_id( $rbfw_related_post_id ) : '';
				?>
                <div class="item">
                    <div class="rbfw-related-product-inner-item-wrap">
                        <div class="rbfw-related-product-thumb-wrap"><a href="<?php echo esc_url( $permalink ); ?>">
                                <div class="rbfw-related-product-thumb" style="background-image:url(<?php echo esc_url( $thumb_url ); ?>)"></div>
                            </a></div>
						<?php if ( $review_count > 0 ) { ?>
                            <div class="rbfw-related-product-review-badge-wrap">
                                <div class="rbfw-related-product-review-badge-1"><?php echo esc_html( $review_count . ' ' . $reviews_label ); ?></div>
                                <div class="rbfw-related-product-review-badge-2"><?php echo esc_html( $average_review ); ?></div>
                            </div>
						<?php } ?>
                        <div class="rbfw-related-product-inner-content-wrap">
                            <h3 class="rbfw-related-product-title-wrap"><a href="<?php echo esc_url( $permalink ); ?>"><?php echo esc_html( $title ); ?></a></h3>
                            <div class="rbfw-related-product-bottom-card">
                                <div class="rbfw-related-product-bottom-card-pricing-box">
									<?php if ( $rbfw_rent_type != 'resort' && $rbfw_rent_type != 'bike_car_sd' && $rbfw_rent_type != 'appointment' && $price ): ?>
                                        <div class="rbfw-related-product-price-wrap"><?php echo esc_html( $the_price_label ); ?>: <span class="rbfw-related-product-price-badge"><?php echo wp_kses( wc_price($price) , rbfw_allowed_html()); ?></span></div>
									<?php endif; ?>

									<?php if ( $rbfw_rent_type == 'resort' && ! empty( $rbfw_room_data ) && $price ): ?>
                                        <div class="rbfw-related-product-price-wrap"><?php echo esc_html( $prices_start_at ); ?>: <span class="rbfw-related-product-price-badge"><?php echo wp_kses( wc_price($price) , rbfw_allowed_html()); ?></span></div>
									<?php endif; ?>

									<?php if ( ( $rbfw_rent_type == 'bike_car_sd' || $rbfw_rent_type == 'appointment' ) && ! empty( $rbfw_bike_car_sd_data ) && $price ): ?>
                                        <div class="rbfw-related-product-price-wrap"><?php echo esc_html( $prices_start_at ); ?>: <span class="rbfw-related-product-price-badge"><?php echo wp_kses( wc_price($price) , rbfw_allowed_html()); ?></span></div>
									<?php endif; ?>
                                </div>
								<?php if ( ! empty( $highlited_features ) ): ?>
                                    <div class="rbfw-related-product-features">
										<?php if ( $highlited_features ) : ?>
                                            <ul>
												<?php
													$i = 1;
													foreach ( $highlited_features as $feature ) :
														if ( $i <= 4 ) {
															if ( $feature['icon'] ):
																$icon = $feature['icon'];
															else:
																$icon = 'fas fa-arrow-right';
															endif;
															if ( $feature['title'] ):
																$rand_number = wp_rand();
																echo '<li class="title' . esc_attr($rand_number) . '"><i class="' . esc_attr($icon) . '"></i></li>';
																?>
                                                                <script>
																	jQuery(document).ready(function () {
																		// Properly escape JavaScript and HTML content
																		let content<?php echo esc_js( $rand_number ); ?> = '<?php echo esc_html( $feature['title'] ); ?>';
																		tippy('.title<?php echo esc_js( $rand_number ); ?>', {
																			content: content<?php echo esc_js( $rand_number ); ?>,
																			theme: 'blue',
																			placement: 'top'
																		});
																	});
																</script>
															<?php
															endif;
														}
														$i ++;
													endforeach;
												?>
                                            </ul>
										<?php endif; ?>
                                    </div>
								<?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
				<?php
			}
			echo '</div>';
		}
		?>
        <script>
            jQuery(document).ready(function () {
                jQuery(".owl-carousel.t_carousel").owlCarousel({
                    loop: true,
                    margin: 15,
                    responsiveClass: true,
                    dots: true,
                    responsive: {
                        0: {
                            items: 1,
                            //nav:false,
                            dots: true
                        },
                        600: {
                            items: 2,
                            //nav:false,
                            dots: true
                        },
                        1000: {
                            items: 3,
                            //nav:false,
                            loop: true,
                            dots: true
                        }
                    }
                });
            });
        </script>
		<?php
	}
	/************************
	 * GET RENT FAQ's Content
	 *************************/
	add_action( 'rbfw_the_faq_style_two', 'rbfw_the_faq_style_two_func' );
	function rbfw_the_faq_style_two_func( $post_id ) {
		if ( empty( $post_id ) ) {
			return;
		}
		$rbfw_faq_arr = get_post_meta( $post_id, 'mep_event_faq', true );
		if ( ! empty( $rbfw_faq_arr ) ) {
			$count_faq_arr = count( $rbfw_faq_arr );
			?>
            <div id="rbfw_faq_accordion" class="rbfw_faq_accordion_donut">
				<?php foreach ( $rbfw_faq_arr as $faq ) { ?>
                    <div class="rbfw_faq_item">
						<?php if ( ! empty( $faq['rbfw_faq_title'] ) ): ?>
                            <h3 class="rbfw_faq_header"><?php echo esc_html( $faq['rbfw_faq_title'] ); ?> <i class="fas fa-plus"></i></h3>
						<?php endif; ?>
                        <div class="rbfw_faq_content_wrapper">
                            <div class="rbfw_faq_img">
								<?php
									if ( ! empty( $faq['rbfw_faq_img'] ) ):
										$rbfw_img_id_arr = explode( ",", $faq['rbfw_faq_img'] );
										foreach ( $rbfw_img_id_arr as $attachment_id ) {
											$url = wp_get_attachment_url( $attachment_id );
											echo '<img src="' . esc_url( $url ) . '"/>';
										}
									endif;
								?>
                            </div>
                            <p class="rbfw_faq_desc">
								<?php
									if ( ! empty( $faq['rbfw_faq_content'] ) ):
										echo rbfw_faq_kses( $faq['rbfw_faq_content'] );
									endif;
								?>
                            </p>
                        </div>
                    </div>
				<?php } ?>
            </div>
			<?php
		}
	}
	/************************
	 * GET Donut Testimonial Content
	 *************************/
	add_action( 'rbfw_dt_testimonial', 'rbfw_dt_testimonial_func' );
	function rbfw_dt_testimonial_func( $post_id ) {
		if ( empty( $post_id ) ) {
			return;
		}
		$testimonials = get_post_meta( $post_id, 'rbfw_dt_sidebar_testimonials', true );
		if ( empty( $testimonials ) ) {
			return;
		}
		$testimonials = array_column( $testimonials, 'rbfw_dt_sidebar_testimonial_text' );
		?>
        <div class="rbfw_dt_testimonial">
            <h4><?php rbfw_string( 'rbfw_text_testimonials', esc_html__( 'Testimonials', 'booking-and-rental-manager-for-woocommerce' ) ); ?></h4>
            <div class="owl-carousel owl-theme">
				<?php
					foreach ( $testimonials as $value ) {
						echo '<div class="item">' . esc_html( $value ) . '</div>';
					}
				?>
            </div>
        </div>
        <script>
            jQuery(document).ready(function () {
                jQuery(".rbfw_dt_testimonial .owl-carousel").owlCarousel({
                    loop: true,
                    margin: 10,
                    responsiveClass: true,
                    dots: true,
                    autoplay: true,
                    autoplaySpeed: 1000,
                    items: 1,
                });
            });
        </script>
		<?php
	}
	/*************************************************
	 * Check Plugin Folder Exists
	 **************************************************/
	if ( ! function_exists( 'rbfw_free_chk_plugin_folder_exist' ) ) {
		function rbfw_free_chk_plugin_folder_exist( $slug ) {
			$plugin_dir = ABSPATH . 'wp-content/plugins/' . $slug;
			if ( is_dir( $plugin_dir ) ) {
				return true;
			} else {
				return false;
			}
		}
	}
	/*************************************************
	 * Check Registration Form Exists
	 **************************************************/
	function rbfw_chk_regf_fields_exist( $post_id ) {
		if ( empty( $post_id ) ) {
			return;
		}
		if ( class_exists( 'Rbfw_Reg_Form' ) ) {
			$reg_form   = new Rbfw_Reg_Form();
			$reg_fields = $reg_form->rbfw_generate_regf_fields( $post_id );
			if ( ! empty( $reg_fields ) ) {
				return true;
			} else {
				return false;
			}
		} else {
			return false;
		}
	}
	/*************************************************
	 * Get Gallary Images
	 **************************************************/
	function rbfw_get_additional_gallary_images( $post_id, $show = 4, $style = '' ) {
		if ( empty( $post_id ) ) {
			return;
		}
		$gallery_images_ids = get_post_meta( $post_id, 'rbfw_gallery_images_additional', true ) ? get_post_meta( $post_id, 'rbfw_gallery_images_additional', true ) : '';
		if ( empty( $gallery_images_ids ) ) {
			return;
		}
		ob_start();
		if ( ! empty( $gallery_images_ids ) ) {
			if ( $style == 'style2' ) {
				?>
                <div class="rbfw_additional_image_gallary_wrap" data-style="style2">
                    <div class="rbfw_additional_image_gallary_inner_col">
						<?php
							$i = 1;
							foreach ( $gallery_images_ids as $img_id ) {
								$image_url = wp_get_attachment_url( $img_id );
								if ( $i == 1 ) {
									?>
                                    <div class="rbfw_additional_image_gallary_col" <?php if ( $i > $show ) {
										echo 'style="display:none;"';
									} ?>>
                                        <div class="rbfw_aig_img_wrap" onclick="rbfw_aig_openModal();rbfw_aig_currentSlide(<?php echo esc_attr( $i ); ?>)" class="rbfw_aig_hover-shadow" style="background-image:url(<?php echo esc_url( $image_url ); ?>)"></div>
										<?php if ( $i == $show ) { ?>
                                            <a class="rbfw_aig_view_more_btn" onclick="rbfw_aig_openModal();rbfw_aig_currentSlide(<?php echo esc_attr( $i ); ?>)"><i class="fa-regular fa-images"></i> <?php esc_html_e( 'View More', 'booking-and-rental-manager-for-woocommerce' ); ?></a>
										<?php } ?>
                                    </div>
									<?php
								}
								$i ++;
							}
						?>
                    </div>
                    <div class="rbfw_additional_image_gallary_inner_col">
						<?php
							$d = 1;
							foreach ( $gallery_images_ids as $img_id ) {
								$image_url = wp_get_attachment_url( $img_id );
								if ( $d > 1 ) {
									?>
                                    <div class="rbfw_additional_image_gallary_col" <?php if ( $d > $show ) {
										echo 'style="display:none;"';
									} ?>>
                                        <div class="rbfw_aig_img_wrap" onclick="rbfw_aig_openModal();rbfw_aig_currentSlide(<?php echo esc_attr( $d ); ?>)" class="rbfw_aig_hover-shadow" style="background-image:url(<?php echo esc_url( $image_url ); ?>)"></div>
										<?php if ( $d == $show ) { ?>
                                            <a class="rbfw_aig_view_more_btn" onclick="rbfw_aig_openModal();rbfw_aig_currentSlide(<?php echo esc_attr( $d ); ?>)"><i class="fa-regular fa-images"></i> <?php esc_html_e( 'View More', 'booking-and-rental-manager-for-woocommerce' ); ?></a>
										<?php } ?>
                                    </div>
									<?php
								}
								$d ++;
							}
						?>
                    </div>
                </div>
                <!-- The Modal/Lightbox -->
                <div id="rbfw_aig_Modal" class="rbfw_aig_modal"><span class="rbfw_aig_close cursor" onclick="rbfw_aig_closeModal()">&times;</span>
                    <div class="rbfw_aig_modal-content">
						<?php
							$c            = 1;
							$count_images = count( $gallery_images_ids );
							foreach ( $gallery_images_ids as $img_id ) {
								$image_url = wp_get_attachment_url( $img_id );
								?>
                                <div class="rbfw_aig_slides">
                                    <div class="rbfw_aig_numbertext"><?php echo esc_html( $c ); ?> / <?php echo esc_html( $count_images ); ?></div>
                                    <img src="<?php echo esc_url( $image_url ); ?>">
                                </div>
								<?php
								$c ++;
							}
						?>
                        <!-- Next/rbfw_aig_previous controls --><a class="rbfw_aig_prev" onclick="rbfw_aig_plusSlides(-1)">&#10094;</a> <a class="rbfw_aig_next" onclick="rbfw_aig_plusSlides(1)">&#10095;</a>
                        <!-- Caption text -->
                        <div class="rbfw_aig_caption-container">
                            <p id="rbfw_aig_caption-caption"></p>
                        </div>
                        <!-- Thumbnail image controls -->
                        <div class="rbfw_aig_column_wrap">
							<?php
								$d = 1;
								foreach ( $gallery_images_ids as $img_id ) {
									$image_url = wp_get_attachment_url( $img_id );
									?>
                                    <div class="rbfw_aig_column"><img class="rbfw_aig_img_thumb" src="<?php echo esc_url( $image_url ); ?>" onclick="rbfw_aig_currentSlide(<?php echo esc_attr( $d ); ?>)" alt="<?php echo esc_attr( $d ); ?>"></div>
									<?php
									$d ++;
								}
							?>
                        </div>
                    </div>
                </div>
				<?php
			} else {
				?>
                <div class="rbfw_additional_image_gallary_wrap">
					<?php
						$i = 1;
						foreach ( $gallery_images_ids as $img_id ) {
							$image_url = wp_get_attachment_url( $img_id );
							?>
                            <div class="rbfw_additional_image_gallary_col" <?php if ( $i > $show ) {
								echo 'style="display:none;"';
							} ?>>
                                <div class="rbfw_aig_img_wrap" onclick="rbfw_aig_openModal();rbfw_aig_currentSlide(<?php echo esc_attr( $i ); ?>)" class="rbfw_aig_hover-shadow" style="background-image:url(<?php echo esc_url( $image_url ); ?>)"></div>
								<?php if ( $i == $show ) { ?>
                                    <a class="rbfw_aig_view_more_btn" onclick="rbfw_aig_openModal();rbfw_aig_currentSlide(<?php echo esc_attr( $i ); ?>)"><i class="fa-regular fa-images"></i> <?php esc_html_e( 'View More', 'booking-and-rental-manager-for-woocommerce' ); ?></a>
								<?php } ?>
                            </div>
							<?php
							$i ++;
						}
					?>
                    <!-- The Modal/Lightbox -->
                    <div id="rbfw_aig_Modal" class="rbfw_aig_modal"><span class="rbfw_aig_close cursor" onclick="rbfw_aig_closeModal()">&times;</span>
                        <div class="rbfw_aig_modal-content">
						<?php
								$c            = 1;
								$count_images = count( $gallery_images_ids );
								foreach ( $gallery_images_ids as $img_id ) {
									// Get image URL and ensure it's safe
									$image_url = wp_get_attachment_url( $img_id );
									if ( ! empty( $image_url ) ) :
										?>
										<div class="rbfw_aig_slides">
											<!-- Ensure the current slide number and total images are safely escaped -->
											<div class="rbfw_aig_numbertext"><?php echo esc_html( $c ); ?> / <?php echo esc_html( $count_images ); ?></div>
											
											<!-- Use esc_url() for the image source URL -->
											<img src="<?php echo esc_url( $image_url ); ?>" alt="<?php echo esc_attr( sprintf( 'Slide %d of %d', $c, $count_images ) ); ?>">
										</div>
										<?php
										$c ++;
									endif;
								}
							?>
                            <!-- Next/rbfw_aig_previous controls --><a class="rbfw_aig_prev" onclick="rbfw_aig_plusSlides(-1)">&#10094;</a> <a class="rbfw_aig_next" onclick="rbfw_aig_plusSlides(1)">&#10095;</a>
                            <!-- Caption text -->
                            <div class="rbfw_aig_caption-container">
                                <p id="rbfw_aig_caption-caption"></p>
                            </div>
                            <!-- Thumbnail image controls -->
                            <div class="rbfw_aig_column_wrap">
								<?php
									$d = 1;
									foreach ( $gallery_images_ids as $img_id ) {
										$image_url = wp_get_attachment_url( $img_id );
										?>
                                        <div class="rbfw_aig_column"><img class="rbfw_aig_img_thumb" src="<?php echo esc_url( $image_url ); ?>" onclick="rbfw_aig_currentSlide(<?php echo esc_attr( $d ); ?>)" alt="<?php echo esc_attr( $d ); ?>"></div>
										<?php
										$d ++;
									}
								?>
                            </div>
                        </div>
                    </div>
                </div>
				<?php
			}
			?>
			<?php
		}
		$content = ob_get_clean();

		return $content;
	}
//* Function to convert Hex colors to RGBA
	function rbfw_hex2rgba( $color, $opacity = false ) {
		$defaultColor = 'rgb(0,0,0)';
		// Return default color if no color provided
		if ( empty( $color ) ) {
			return $defaultColor;
		}
		// Ignore "#" if provided
		if ( $color[0] == '#' ) {
			$color = substr( $color, 1 );
		}
		// Check if color has 6 or 3 characters, get values
		if ( strlen( $color ) == 6 ) {
			$hex = array( $color[0] . $color[1], $color[2] . $color[3], $color[4] . $color[5] );
		} elseif ( strlen( $color ) == 3 ) {
			$hex = array( $color[0] . $color[0], $color[1] . $color[1], $color[2] . $color[2] );
		} else {
			return $defaultColor;
		}
		// Convert hex values to rgb values
		$rgb = array_map( 'hexdec', $hex );
		// Check if opacity is set(rgba or rgb)
		if ( $opacity ) {
			if ( abs( $opacity ) > 1 ) {
				$opacity = 1.0;
			}
			$output = 'rgba(' . implode( ",", $rgb ) . ',' . $opacity . ')';
		} else {
			$output = 'rgb(' . implode( ",", $rgb ) . ')';
		}

		// Return rgb(a) color string
		return $output;
	}
	function rbfw_get_available_times( $rbfw_id ) {
		$rbfw_time_slots     = ! empty( get_option( 'rbfw_time_slots' ) ) ? get_option( 'rbfw_time_slots' ) : [];
		$rdfw_available_time = get_post_meta( $rbfw_id, 'rdfw_available_time', true ) ? rbfw_safe_unserialize( get_post_meta( $rbfw_id, 'rdfw_available_time', true ) ) : [];
		$the_array           = [];
		foreach ( $rbfw_time_slots as $rts_key => $rts_value ) {
			foreach ( $rdfw_available_time as $rat_key => $rat_value ) {
				if ( gmdate( "g:i a", strtotime( $rts_value ) ) == gmdate( "g:i a", strtotime( $rat_value ) ) ) {
					$the_array[ $rts_value ] = $rts_key;
				}
			}
		}

		return $the_array;
	}
	function rbfw_get_available_times_particulars( $rbfw_id, $start_date, $type = '', $selector = '' ) {

        $rbfw_particular_switch = get_post_meta($rbfw_id, 'rbfw_particular_switch', true) ? get_post_meta($rbfw_id, 'rbfw_particular_switch', true) : 'off';


        $particulars_data = get_post_meta( $rbfw_id, 'rbfw_particulars_data', true ) ? rbfw_safe_unserialize( get_post_meta( $rbfw_id, 'rbfw_particulars_data', true ) ) : [];
		$the_array   = [];

		if($rbfw_particular_switch =='on' && !empty($particulars_data)){

			foreach ( $particulars_data as $single ) {
				$pd_dates_array = getAllDates( $single['start_date'], $single['end_date'] );
				if ( in_array( $start_date, $pd_dates_array ) ) {
					$rdfw_available_time = $single['available_time'];
					foreach ( $rdfw_available_time as $start_time ) {

                        if(is_array($start_time)) {

                            if ( $type == 'time_enable' ) {
                                $time_status = '';
                            } else {
                                $time_status = rbfw_time_enable_disable( $rbfw_id, $start_date, $start_time['time'] );
                            }
                            $the_array[ $start_time['time'] ] = array( $time_status, gmdate( get_option( 'time_format' ), strtotime( $start_time['time'] ) ) );

                        }else{
                            if ( $type == 'time_enable' ) {
                                $time_status = '';
                            } else {
                                $time_status = rbfw_time_enable_disable( $rbfw_id, $start_date, $start_time );
                            }
                            $the_array[ $start_time ] = array( $time_status, gmdate( get_option( 'time_format' ), strtotime( $start_time ) ) );
                        }




                    }

					uksort( $the_array, function ( $a, $b ) { return strtotime( $a ) <=> strtotime( $b ); } );

					return array( $the_array, $selector );
				}
			}

		}


        $rdfw_available_time = get_post_meta( $rbfw_id, 'rdfw_available_time', true ) ? rbfw_safe_unserialize( get_post_meta( $rbfw_id, 'rdfw_available_time', true ) ) : [];


        foreach ( $rdfw_available_time as $start_time ) {

            if(is_array($start_time)){
                if ( $type == 'time_enable' ) {
                    $time_status = '';
                } else {
                    $time_status = rbfw_time_enable_disable( $rbfw_id, $start_date, $start_time['time'] );
                }
                $the_array[ $start_time['time'] ] = array( $time_status, gmdate( get_option( 'time_format' ), strtotime( $start_time['time'] ) ) );

            }else{
                if ( $type == 'time_enable' ) {
                    $time_status = '';
                } else {
                    $time_status = rbfw_time_enable_disable( $rbfw_id, $start_date, $start_time );
                }
                $the_array[ $start_time ] = array( $time_status, gmdate( get_option( 'time_format' ), strtotime( $start_time ) ) );
            }
        }

		uksort( $the_array, function ( $a, $b ) { return strtotime( $a ) <=> strtotime( $b ); } );

		return array( $the_array, $selector );
	}
	function rbfw_time_enable_disable( $rbfw_id, $start_date, $start_time ) {

        $rbfw_item_type = get_post_meta( $rbfw_id, 'rbfw_item_type', true );
        if($rbfw_item_type == 'bike_car_sd'){
            $rbfw_bike_car_sd_data = get_post_meta( $rbfw_id, 'rbfw_bike_car_sd_data', true ) ? get_post_meta( $rbfw_id, 'rbfw_bike_car_sd_data', true ) : [];
            foreach ( $rbfw_bike_car_sd_data as $value ) {
                if(isset($value['rent_type']) && $value['rent_type']){


                    $start_date_time   = new DateTime( $start_date . ' ' . $start_time );
                    $for_end_date_time = $start_date_time;
                    $d_type   = $value['d_type'];
                    $duration = $value['duration'];
                    $total_hours = ( $d_type == 'Hours' ? $duration : ( $d_type == 'Days' ? (int) $duration * 24 : ( $d_type == 'Weeks' ? (int) $duration * 24 * 7 : (int) $duration * 24 * 30 ) ) );
                    $for_end_date_time->modify( "+$total_hours hours" );
                    $end_date = $for_end_date_time->format( 'Y-m-d' );
                    $end_time = $for_end_date_time->format( 'H:i:s' );


                    $rbfw_timely_available_quantity = rbfw_timely_available_quantity_updated( $rbfw_id, $start_date, $start_time, $end_date, $end_time );
                    if ( $rbfw_timely_available_quantity > 0 ) {
                        return;
                    }
                }
            }
        }
		return 'disabled';
	}
	/* UPDATE: Inventory order status */
	add_action( 'wp_loaded', 'rbfw_update_inventory_order_status' );
	function rbfw_update_inventory_order_status() {
		$check_update = get_option( 'rbfw_old_inventory_updated', true );
		if ( $check_update === 'yes' ) {
			return;
		}
		$args      = array(
			'post_type'      => 'rbfw_item',
			'posts_per_page' => - 1,
		);
		$the_query = new WP_Query( $args );
		if ( $the_query->have_posts() ) {
			while ( $the_query->have_posts() ) {
				$the_query->the_post();
				$id        = get_the_ID();
				$inventory = get_post_meta( $id, 'rbfw_inventory', true );
				$inventory = $inventory ? $inventory: [];
				if ( ! empty( $inventory ) && is_array($inventory) ) {
					foreach ( $inventory as $key => $value ) {
						$order_id                                    = $key;
						$order_status                                = rbfw_get_order_status_by_id( $order_id );
						$inventory[ $order_id ]['rbfw_order_status'] = $order_status;
						$inventory[ $order_id ]['rbfw_order_status'] = $order_status;
					}
				}
				update_post_meta( $id, 'rbfw_inventory', $inventory );
			}
			update_option( 'rbfw_old_inventory_updated', 'yes' );
		}
	}
	function rbfw_get_order_status_by_id( $order_id ) {
		$args      = array(
			'post_type'      => 'rbfw_order',
			'posts_per_page' => - 1,
			'meta_query'     => array(
				'relation' => 'OR',
				array(
					'key'   => 'rbfw_order_id',
					'value' => $order_id,
				),
				array(
					'key'   => 'rbfw_status_id',
					'value' => $order_id,
				)
			)
		);
		$the_query = new WP_Query( $args );
		if ( $the_query->have_posts() ) {
			while ( $the_query->have_posts() ) {
				$the_query->the_post();
				$id           = get_the_ID();
				$order_status = get_post_meta( $id, 'rbfw_order_status', true );

				return $order_status;
			}
		} else {
			return false;
		}
	}
add_action( 'woocommerce_thankyou', 'rbfw_update_order_status' );add_action( 'woocommerce_thankyou', 'rbfw_update_order_status' );
	function rbfw_update_order_status( $order_id ) {
		$order          = wc_get_order( $order_id );
		$current_status = $order->get_status();
		$items          = $order->get_items();
		foreach ( $items as $item_id => $item ) {
			$rbfw_id   = wc_get_order_item_meta( $item_id, '_rbfw_id', true );
			$inventory = get_post_meta( $rbfw_id, 'rbfw_inventory', true );
			if ( is_array($inventory) && ! empty( $inventory ) && array_key_exists( $order_id, $inventory ) ) {
				$inventory[ $order_id ]['rbfw_order_status'] = $current_status;
				update_post_meta( $rbfw_id, 'rbfw_inventory', $inventory );
			}
		}
	}
	/************************
	 * Duplicate Rental Item
	 *************************/
	add_action( 'admin_init', 'rbfw_duplicate_post' );
	function rbfw_duplicate_post() {
		if ( isset( $_GET['nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['nonce'] ) ), 'duplicate_post_action' ) ) {
			if ( isset( $_GET['rbfw_duplicate'] ) ) {
				$post_id     = absint( wp_unslash( $_GET['rbfw_duplicate'] ) );
				if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
					return;
				}
				$title       = get_the_title( $post_id );
				$oldpost     = get_post( $post_id );
				$post        = array(
					'post_title'  => $title,
					'post_status' => 'draft',
					'post_type'   => $oldpost->post_type,
				);
				$new_post_id = wp_insert_post( $post );
				// Copy meta fields.
				$post_meta = get_post_custom( $post_id );
				if ( $post_meta ) {
					/*
					 * Meta binding the source to its OWN backing WooCommerce product must not
					 * be copied. `link_wc_product` would make the copy share the original's
					 * product — so a booking on the copy was recorded against the original,
					 * and deleting that one product broke every item cloned from it — while
					 * `check_if_run_once` marked the copy as already-provisioned, so it could
					 * never mint a product of its own. The copy is created as a draft and gets
					 * its own product from RBFW_Hidden_Product when it is first published.
					 */
					$rbfw_skip_meta = class_exists( 'RBFW_Hidden_Product' )
						? RBFW_Hidden_Product::$own_product_meta
						: array( 'link_wc_product', 'check_if_run_once' );

					foreach ( $post_meta as $meta_key => $meta_values ) {
						if ( in_array( $meta_key, $rbfw_skip_meta, true ) ) {
							continue;
						}
						update_post_meta( $new_post_id, $meta_key, rbfw_safe_unserialize( $meta_values[0] ) );
					}
					update_post_meta( $new_post_id, 'rbfw_inventory', '' );

					/* A duplicated Multiple Items rental carries the same shared-inventory
					   links, so the copy has to appear in the source -> parents index too —
					   otherwise its bookings would never draw down the linked item's stock. */
					if ( function_exists( 'rbfw_mi_sync_source_map' ) ) {
						$rbfw_dup_rows = get_post_meta( $new_post_id, 'multiple_items_info', true );
						rbfw_mi_sync_source_map( $new_post_id, is_array( $rbfw_dup_rows ) ? $rbfw_dup_rows : array() );
					}
				}
			}
		}
	}
	function rbfw_off_days( $post_id ) {
		$off_days = [];
		$all_days = get_post_meta( $post_id, 'rbfw_off_days', true );
		$all_days = explode( ',', $all_days );
		if ( ! empty( $all_days ) ) {
			foreach ( $all_days as $all_day ) {
				$off_days[] = $all_day;
			}
		}

		return wp_json_encode( $off_days );
	}
	/**
	 * Per-item "Block Booking If Date Range Contains Off Days" flag ('on'/'off').
	 * Opt-in: empty meta (never enabled by the admin) counts as 'off' so bookings
	 * are allowed until the admin turns the toggle on and saves.
	 * Mirrors RBFW_Off_Day::block_offday_range_value().
	 */
	function rbfw_block_offday_range_booking( $post_id ) {
		return get_post_meta( $post_id, 'rbfw_block_offday_range_booking', true ) === 'on' ? 'on' : 'off';
	}

	/**
	 * Location-wise inventory & price configuration for a rental item.
	 *
	 * Rows are stored in 'rbfw_location_inventory' keyed by the location slug
	 * (sanitize_title of the rbfw_item_location term name — the same identity
	 * used by rbfw_pickup_point everywhere else).
	 *
	 * Standalone feature: it only needs its own toggle. The classic Pick-up /
	 * Drop-off Location switches are a separate use case (plain dropdowns
	 * without stock/price) — when Location Inventory is on, choosing a card IS
	 * the pickup choice, so the admin never configures the location twice.
	 * Every saved row participates; the admin controls the offering simply by
	 * filling in stock/price (empty rows are never saved).
	 *
	 * @param  int $post_id Rental item ID.
	 * @return array<string,array> slug => [stock,price]; [] when the feature is off.
	 */
	function rbfw_get_location_inventory( $post_id ) {
		if ( get_post_meta( $post_id, 'rbfw_enable_location_inventory', true ) !== 'on' ) {
			return array();
		}
		$rows = get_post_meta( $post_id, 'rbfw_location_inventory', true );
		if ( ! is_array( $rows ) || empty( $rows ) ) {
			return array();
		}

		$out = array();
		foreach ( $rows as $slug => $row ) {
			$slug = sanitize_title( $slug );
			if ( '' === $slug || ! is_array( $row ) ) {
				continue;
			}
			$out[ $slug ] = array(
				'stock' => max( 0, (int) ( $row['stock'] ?? 0 ) ),
				'price' => max( 0, (float) ( $row['price'] ?? 0 ) ),
			);
		}
		return $out;
	}

	/**
	 * Units already booked at one pickup location over a date range.
	 *
	 * Walks the item's rbfw_inventory entries (which record rbfw_pickup_point
	 * for bookings made after the location-inventory feature shipped), sums
	 * per-day quantities for entries at $location whose booked dates overlap
	 * the range, and returns the busiest day — the peak concurrent usage, the
	 * same day-wise model the global stock check uses. Entries without a
	 * recorded location (older bookings) count against global stock only.
	 *
	 * @param int    $post_id    Rental item ID.
	 * @param string $location   Pickup-location slug.
	 * @param string $start_date Y-m-d (defaults to today).
	 * @param string $end_date   Y-m-d (defaults to $start_date).
	 * @return int Peak booked units at that location within the range.
	 */
	function rbfw_location_sold_qty( $post_id, $location, $start_date = '', $end_date = '' ) {
		$range = rbfw_location_daily_sold( $post_id, $location, $start_date, $end_date );

		return $range ? max( $range ) : 0;
	}

	/**
	 * Units booked at one pickup location on each day of a date range.
	 *
	 * @param int    $post_id    Rental item ID.
	 * @param string $location   Pickup-location slug.
	 * @param string $start_date Y-m-d (defaults to today).
	 * @param string $end_date   Y-m-d (defaults to $start_date).
	 * @return array<string,int> d-m-Y => booked units ([] when nothing applies).
	 */
	function rbfw_location_daily_sold( $post_id, $location, $start_date = '', $end_date = '' ) {
		$inventory = get_post_meta( $post_id, 'rbfw_inventory', true );
		if ( ! is_array( $inventory ) || empty( $inventory ) || '' === $location ) {
			return array();
		}

		$start = strtotime( $start_date ?: current_time( 'Y-m-d' ) );
		$end   = strtotime( $end_date ?: ( $start_date ?: current_time( 'Y-m-d' ) ) );
		if ( ! $start || ! $end || $end < $start ) {
			return array();
		}
		$range = array();
		for ( $t = $start, $guard = 0; $t <= $end && $guard < 366; $t += DAY_IN_SECONDS, $guard++ ) {
			$range[ gmdate( 'd-m-Y', $t ) ] = 0;
		}

		// Same statuses the booking gate counts (incl. on-hold / pending orders).
		$blocking_statuses = rbfw_get_blocking_order_statuses();

		foreach ( $inventory as $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['booked_dates'] ) || ! is_array( $entry['booked_dates'] ) ) {
				continue;
			}
			if ( ( $entry['rbfw_pickup_point'] ?? '' ) !== $location ) {
				continue;
			}
			$status = $entry['rbfw_order_status'] ?? '';
			$counts = in_array( $status, $blocking_statuses, true );
			if ( ! $counts ) {
				continue;
			}
			$qty = max( 0, (int) ( $entry['rbfw_item_quantity'] ?? 0 ) );
			foreach ( $entry['booked_dates'] as $d ) {
				if ( isset( $range[ $d ] ) ) {
					$range[ $d ] += $qty;
				}
			}
		}

		return $range;
	}

	/**
	 * Remaining stock at one pickup location for a date range.
	 *
	 * @return int|null Remaining units, or null when the location has no
	 *                  location-inventory row (feature off / unknown slug).
	 */
	function rbfw_location_remaining_stock( $post_id, $location, $start_date = '', $end_date = '' ) {
		$conf = rbfw_get_location_inventory( $post_id );
		if ( ! isset( $conf[ $location ] ) ) {
			return null;
		}
		return max( 0, $conf[ $location ]['stock'] - rbfw_location_sold_qty( $post_id, $location, $start_date, $end_date ) );
	}

	/**
	 * Location-inventory gate for one booking line, shared by the WooCommerce cart, its
	 * checkout re-check and the Custom Payment checkout.
	 *
	 * Runs only for items with Location Inventory on: the pickup location must be one of
	 * the item's locations, and the units booked may not exceed what that location has
	 * left on any day of the booking, counting committed bookings AND the other cart
	 * lines for the same location.
	 *
	 * @param int    $rbfw_id       Rental item ID.
	 * @param string $pickup_point  Pickup-location slug.
	 * @param string $start_date    Booking start (any strtotime() format).
	 * @param string $end_date      Booking end ('' = the start date).
	 * @param int    $qty           Units booked.
	 * @param array  $sibling_lines Other booking lines already in the cart / checked before.
	 * @return string Customer-facing reason, or '' when the booking may proceed.
	 */
	function rbfw_location_stock_error( $rbfw_id, $pickup_point, $start_date, $end_date, $qty, $sibling_lines = array() ) {
		$conf = rbfw_get_location_inventory( $rbfw_id );
		if ( empty( $conf ) ) {
			return '';
		}
		$pickup_point = is_scalar( $pickup_point ) ? (string) $pickup_point : '';
		if ( '' === $pickup_point || ! isset( $conf[ $pickup_point ] ) ) {
			return __( 'Please choose a location before booking.', 'booking-and-rental-manager-for-woocommerce' );
		}
		$start_ts = strtotime( (string) $start_date );
		$end_ts   = '' !== (string) $end_date ? strtotime( (string) $end_date ) : $start_ts;
		if ( ! $start_ts || ! $end_ts ) {
			return '';
		}
		$start = gmdate( 'Y-m-d', $start_ts );
		$end   = gmdate( 'Y-m-d', max( $start_ts, $end_ts ) );

		$used = array();
		for ( $t = strtotime( $start ), $guard = 0; $t <= strtotime( $end ) && $guard < 366; $t += DAY_IN_SECONDS, $guard++ ) {
			$used[ gmdate( 'd-m-Y', $t ) ] = 0;
		}
		foreach ( rbfw_location_daily_sold( $rbfw_id, $pickup_point, $start, $end ) as $sold_day => $sold_qty ) {
			if ( isset( $used[ $sold_day ] ) ) {
				$used[ $sold_day ] += (int) $sold_qty;
			}
		}
		foreach ( (array) $sibling_lines as $line ) {
			if ( ! is_array( $line ) || (int) ( $line['rbfw_id'] ?? 0 ) !== (int) $rbfw_id || ( $line['rbfw_pickup_point'] ?? '' ) !== $pickup_point ) {
				continue;
			}
			$line_start = strtotime( (string) ( $line['rbfw_start_date'] ?? '' ) );
			$line_end   = ! empty( $line['rbfw_end_date'] ) ? strtotime( (string) $line['rbfw_end_date'] ) : $line_start;
			if ( ! $line_start || ! $line_end ) {
				continue;
			}
			$line_qty = max( 1, (int) ( $line['rbfw_item_quantity'] ?? 1 ) );
			for ( $t = strtotime( gmdate( 'Y-m-d', $line_start ) ), $guard = 0; $t <= $line_end && $guard < 366; $t += DAY_IN_SECONDS, $guard++ ) {
				$key = gmdate( 'd-m-Y', $t );
				if ( array_key_exists( $key, $used ) ) {
					$used[ $key ] += $line_qty;
				}
			}
		}

		$remaining = max( 0, $conf[ $pickup_point ]['stock'] - ( $used ? max( $used ) : 0 ) );
		if ( max( 1, (int) $qty ) <= $remaining ) {
			return '';
		}
		$term = get_term_by( 'slug', $pickup_point, 'rbfw_item_location' );
		$name = $term && ! is_wp_error( $term ) ? $term->name : ucwords( str_replace( '-', ' ', $pickup_point ) );

		return sprintf(
			/* translators: 1: location name, 2: remaining units */
			__( 'Only %2$d unit(s) are available at %1$s for the selected dates.', 'booking-and-rental-manager-for-woocommerce' ),
			$name,
			$remaining
		);
	}

	if ( ! function_exists( 'rbfw_get_location_label' ) ) {
		/**
		 * Display name for a stored pickup / drop-off location value.
		 *
		 * Both item editors save the location term's slug ("east-bridgford"), and
		 * that slug is what bookings carry. Older items may still hold the term
		 * name. Returns the rbfw_item_location term name when the value matches a
		 * term by slug or by name; otherwise a readable form of a slug-shaped value,
		 * or the stored text unchanged.
		 *
		 * @param mixed $value Stored location value.
		 * @return string Plain text — escape on output.
		 */
		function rbfw_get_location_label( $value ) {
			$value = is_scalar( $value ) ? trim( (string) $value ) : '';
			if ( '' === $value ) {
				return '';
			}

			$term = get_term_by( 'slug', $value, 'rbfw_item_location' );
			if ( ! $term || is_wp_error( $term ) ) {
				$term = get_term_by( 'name', $value, 'rbfw_item_location' );
			}
			if ( $term && ! is_wp_error( $term ) ) {
				return (string) $term->name;
			}

			// Deleted term: keep a slug readable, leave free text as it was saved.
			return sanitize_title( $value ) === $value ? ucwords( str_replace( '-', ' ', $value ) ) : $value;
		}
	}

	/**
	 * Return the configured pickup or drop-off location values for a rental item.
	 *
	 * @param int    $rbfw_id Rental item ID.
	 * @param string $type    'pickup' or 'dropoff'.
	 * @return string[]
	 */
	function rbfw_get_allowed_location_points( $rbfw_id, $type = 'pickup' ) {
		$rbfw_id = absint( $rbfw_id );
		if ( ! $rbfw_id ) {
			return array();
		}

		$rent_type = get_post_meta( $rbfw_id, 'rbfw_item_type', true );

		if ( 'pickup' === $type ) {
			$loc_inv = function_exists( 'rbfw_get_location_inventory' ) ? rbfw_get_location_inventory( $rbfw_id ) : array();
			if ( ! empty( $loc_inv ) && is_array( $loc_inv ) ) {
				return array_values( array_filter( array_map( 'strval', array_keys( $loc_inv ) ), 'strlen' ) );
			}

			if ( 'yes' !== get_post_meta( $rbfw_id, 'rbfw_enable_pick_point', true ) || in_array( $rent_type, array( 'appointment', 'resort' ), true ) ) {
				return array();
			}

			$raw = get_post_meta( $rbfw_id, 'rbfw_pickup_data', true );
			$raw = $raw ? rbfw_safe_unserialize( $raw ) : array();
			if ( ! is_array( $raw ) ) {
				return array();
			}
			$out = array();
			foreach ( $raw as $row ) {
				if ( is_array( $row ) && isset( $row['loc_pickup_name'] ) && is_scalar( $row['loc_pickup_name'] ) ) {
					$name = trim( (string) $row['loc_pickup_name'] );
					if ( '' !== $name ) {
						$out[] = $name;
					}
				}
			}
			return $out;
		}

		if ( 'yes' !== get_post_meta( $rbfw_id, 'rbfw_enable_pick_point', true ) || in_array( $rent_type, array( 'appointment', 'resort' ), true ) ) {
			return array();
		}

		$raw = get_post_meta( $rbfw_id, 'rbfw_dropoff_data', true );
		$raw = $raw ? rbfw_safe_unserialize( $raw ) : array();
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out = array();
		foreach ( $raw as $row ) {
			if ( is_array( $row ) && isset( $row['loc_dropoff_name'] ) && is_scalar( $row['loc_dropoff_name'] ) ) {
				$name = trim( (string) $row['loc_dropoff_name'] );
				if ( '' !== $name ) {
					$out[] = $name;
				}
			}
		}
		return $out;
	}

	/**
	 * Validate a submitted pickup or drop-off location against the item's configured locations.
	 *
	 * Empty values are returned as '' (Location Inventory enforces required pickup separately).
	 * Any non-empty value not present in the item's configured locations is rejected with WP_Error.
	 *
	 * @param int    $rbfw_id Rental item ID.
	 * @param mixed  $value   Submitted location value.
	 * @param string $type    'pickup' or 'dropoff'.
	 * @return string|WP_Error Canonical configured location string, '' if empty, or WP_Error.
	 */
	function rbfw_validate_location_point( $rbfw_id, $value, $type = 'pickup' ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( '' === $value ) {
			return '';
		}

		$allowed = rbfw_get_allowed_location_points( $rbfw_id, $type );
		foreach ( $allowed as $candidate ) {
			if ( $candidate === $value || RBFW_Function::data_sanitize( $candidate ) === $value ) {
				return $candidate;
			}
		}

		return new WP_Error(
			'pickup' === $type ? 'rbfw_invalid_pickup_point' : 'rbfw_invalid_dropoff_point',
			'pickup' === $type
				? __( 'Selected pickup location is not valid for this item.', 'booking-and-rental-manager-for-woocommerce' )
				: __( 'Selected drop-off location is not valid for this item.', 'booking-and-rental-manager-for-woocommerce' )
		);
	}

	/**
	 * AJAX: date-aware remaining stock per location for the booking form's
	 * location cards. Fired whenever the customer picks/changes dates so the
	 * "N units available" badges reflect the actual booked range instead of
	 * today. Public (nopriv) — read-only availability data.
	 */
	add_action( 'wp_ajax_rbfw_location_stock_info', 'rbfw_location_stock_info_ajax' );
	add_action( 'wp_ajax_nopriv_rbfw_location_stock_info', 'rbfw_location_stock_info_ajax' );
	function rbfw_location_stock_info_ajax() {
		check_ajax_referer( 'rbfw_location_stock_info_action', 'nonce' );

		$post_id    = rbfw_ajax_item_id( 'post_id', false );
		$start_date = rbfw_ajax_date_text( 'start_date' );
		$end_date   = rbfw_ajax_date_text( 'end_date' );
		if ( '' !== $start_date && '' !== $end_date && rbfw_booking_range_too_long( $start_date, $end_date ) ) {
			rbfw_ajax_bad_dates( rbfw_booking_range_message() );
		}

		$conf = $post_id ? rbfw_get_location_inventory( $post_id ) : array();
		if ( empty( $conf ) ) {
			wp_send_json_error();
		}

		$out = array();
		foreach ( $conf as $slug => $row ) {
			$out[ $slug ] = rbfw_location_remaining_stock( $post_id, $slug, $start_date, $end_date );
		}
		wp_send_json_success( $out );
	}

	/**
	 * Add the chosen pickup location's charge to the management-fee lines.
	 *
	 * Reuses the existing management-fee mechanism so the charge shows up in
	 * the cart/checkout/receipt breakdown like any other fee line, and the
	 * total stays server-authoritative.
	 *
	 * @param  int    $post_id          Rental item ID.
	 * @param  string $pickup_point     Posted pickup-location slug.
	 * @param  array  $management_info  Existing fee lines (label => info).
	 * @param  float  $management_price Existing fee total.
	 * @return array Updated [info, price].
	 */
	function rbfw_apply_location_charge( $post_id, $pickup_point, $management_info, $management_price ) {
		$conf = rbfw_get_location_inventory( $post_id );
		if ( isset( $conf[ $pickup_point ] ) && $conf[ $pickup_point ]['price'] > 0 ) {
			$term  = get_term_by( 'slug', $pickup_point, 'rbfw_item_location' );
			$name  = $term && ! is_wp_error( $term ) ? $term->name : ucwords( str_replace( '-', ' ', $pickup_point ) );
			$price = $conf[ $pickup_point ]['price'];
			$label = sprintf( /* translators: %s: pickup location name */ __( 'Location charge (%s)', 'booking-and-rental-manager-for-woocommerce' ), $name );

			$management_info[ $label ] = array(
				'price'      => $price,
				'price_desc' => wc_price( $price ),
				'refundable' => 'no',
			);
			$management_price         += $price;
		}
		return array( $management_info, $management_price );
	}

	/**
	 * Global closure ranges configured under Rent Item > Settings.
	 *
	 * @return array<int,array{from_date:string,to_date:string}>
	 */
	function rbfw_get_global_off_date_ranges() {
		$settings = get_option( 'rbfw_global_off_dates_settings', array() );
		$ranges   = is_array( $settings ) && isset( $settings['ranges'] ) && is_array( $settings['ranges'] ) ? $settings['ranges'] : array();
		$clean    = array();

		foreach ( $ranges as $range ) {
			if ( ! is_array( $range ) || empty( $range['from_date'] ) || empty( $range['to_date'] ) ) {
				continue;
			}
			$from_value = (string) $range['from_date'];
			$to_value   = (string) $range['to_date'];
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from_value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to_value ) ) {
				continue;
			}
			$from = DateTimeImmutable::createFromFormat( '!Y-m-d', $from_value, wp_timezone() );
			$to   = DateTimeImmutable::createFromFormat( '!Y-m-d', $to_value, wp_timezone() );
			if ( ! $from || ! $to || $from->format( 'Y-m-d' ) !== $from_value || $to->format( 'Y-m-d' ) !== $to_value ) {
				continue;
			}
			if ( $from > $to ) {
				$temp = $from;
				$from = $to;
				$to   = $temp;
			}
			$clean[] = array(
				'from_date' => $from->format( 'Y-m-d' ),
				'to_date'   => $to->format( 'Y-m-d' ),
			);
		}

		$clean = apply_filters( 'rbfw_global_off_date_ranges', $clean );

		return is_array( $clean ) ? $clean : array();
	}

	/**
	 * Flatten global ranges for the existing jQuery datepicker contract.
	 *
	 * @return string JSON array of d-m-Y dates.
	 */
	function rbfw_global_off_dates() {
		$off_dates = array();
		$limit     = max( 1, (int) apply_filters( 'rbfw_global_off_dates_max_days', 20000 ) );

		foreach ( rbfw_get_global_off_date_ranges() as $range ) {
			$current = new DateTimeImmutable( $range['from_date'], wp_timezone() );
			$end     = new DateTimeImmutable( $range['to_date'], wp_timezone() );
			while ( $current <= $end && count( $off_dates ) < $limit ) {
				$off_dates[ $current->format( 'd-m-Y' ) ] = true;
				$current = $current->modify( '+1 day' );
			}
			if ( count( $off_dates ) >= $limit ) {
				break;
			}
		}

		return wp_json_encode( array_keys( $off_dates ) );
	}

	/**
	 * Whether a requested date span intersects a global closure range.
	 *
	 * @param string $start Any date understood by DateTimeImmutable.
	 * @param string $end   Any date understood by DateTimeImmutable.
	 * @return bool
	 */
	function rbfw_global_off_dates_overlap( $start, $end = '' ) {
		if ( '' === trim( (string) $start ) ) {
			return false;
		}
		try {
			$start_date = new DateTimeImmutable( (string) $start, wp_timezone() );
			$end_date   = new DateTimeImmutable( '' !== (string) $end ? (string) $end : (string) $start, wp_timezone() );
		} catch ( Exception $e ) {
			return false;
		}
		$start_date = $start_date->setTime( 0, 0 );
		$end_date   = $end_date->setTime( 0, 0 );
		if ( $end_date < $start_date ) {
			return false;
		}

		foreach ( rbfw_get_global_off_date_ranges() as $range ) {
			$range_start = new DateTimeImmutable( $range['from_date'], wp_timezone() );
			$range_end   = new DateTimeImmutable( $range['to_date'], wp_timezone() );
			if ( $start_date <= $range_end && $range_start <= $end_date ) {
				return true;
			}
		}

		return false;
	}

	function rbfw_off_dates( $post_id ) {
		$off_dates       = [];
		$off_date_ranges = get_post_meta( $post_id, 'rbfw_offday_range', true );
		if ( ! empty( $off_date_ranges ) ) {
			foreach ( $off_date_ranges as $off_date_range ) {
				$format  = 'd-m-Y';
				$current = strtotime( $off_date_range['from_date'] );
				$date2   = strtotime( $off_date_range['to_date'] );
				$stepVal = '+1 day';
				while ( $current <= $date2 ) {
					$off_dates[] = gmdate( $format, $current );
					$current     = strtotime( $stepVal, $current );
				}
			}
		}

		return wp_json_encode( $off_dates );
	}

if ( ! function_exists( 'rbfw_is_off_day' ) ) {
	/**
	 * Is the given date an Off Day for this rental item?
	 *
	 * Mirrors the rule the datepicker already applies in `rbfw_off_day_dates()`
	 * (assets/mp_script/rbfw_script.js): a date is off when its weekday is listed
	 * in the item's weekly Off Days, a per-item range, or a global closure range.
	 * Keeping the server and calendar rules in step is the point — server
	 * side badges that disagree with the calendar are what made the
	 * "Available Today" badge claim a day the calendar had greyed out.
	 *
	 * @param int         $post_id rbfw_item id.
	 * @param string|null $date    Any date DateTimeImmutable can parse, or null for
	 *                             today in the site's timezone.
	 *
	 * @return bool True when the date is an Off Day.
	 */
	function rbfw_is_off_day( $post_id, $date = null ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 ) {
			return false;
		}

		try {
			$moment = ( null === $date )
				? new DateTimeImmutable( 'now', wp_timezone() )
				: new DateTimeImmutable( $date, wp_timezone() );
		} catch ( Exception $e ) {
			return false; // Unparseable date: never claim it is an Off Day.
		}

		if ( rbfw_global_off_dates_overlap( $moment->format( 'Y-m-d' ) ) ) {
			return true;
		}

		/*
		 * format('l') and not wp_date('l'): the weekday names stored in
		 * `rbfw_off_days` are lowercase English ("sunday"), matching the hardcoded
		 * array the datepicker compares against. wp_date() returns the *translated*
		 * name, which on a non-English site could never match.
		 */
		$weekday  = strtolower( $moment->format( 'l' ) );
		$off_days = json_decode( (string) rbfw_off_days( $post_id ), true );
		if ( is_array( $off_days ) ) {
			foreach ( $off_days as $off_day ) {
				if ( is_string( $off_day ) && $weekday === strtolower( trim( $off_day ) ) ) {
					return true;
				}
			}
		}

		$off_dates = json_decode( (string) rbfw_off_dates( $post_id ), true );
		if ( is_array( $off_dates ) && in_array( $moment->format( 'd-m-Y' ), $off_dates, true ) ) {
			return true;
		}

		return false;
	}
}

if ( ! function_exists( 'rbfw_booking_off_day_error' ) ) {
	/**
	 * Why a booking's dates fall on days the item is closed, or '' when they do not.
	 *
	 * Server twin of the booking calendars, which grey these days out in the browser
	 * only (rbfw_off_day_dates() / rbfw_range_contains_off_day() in rbfw_script.js):
	 *  - the pickup date may not be an Off Day (weekly off day, off-date range or a
	 *    global closure);
	 *  - an Appointment must fall on one of its "Appointment days", when any are set;
	 *  - Multi-day and Resort bookings may not return on an Off Day either, and with
	 *    "Block Booking If Date Range Contains Off Days" on, no day in between may be one.
	 * Items with a fixed rental period ("Enable start and end date" = No) are skipped, as
	 * in rbfw_pickup_date_error(): their dates are set by the admin.
	 *
	 * @param int   $rbfw_id Rental item id.
	 * @param array $values  Booking line built by the cart builder (rbfw_start_date, rbfw_end_date).
	 * @return string Customer-facing reason, or ''.
	 */
	function rbfw_booking_off_day_error( $rbfw_id, $values ) {
		$rbfw_id = (int) $rbfw_id;
		if ( $rbfw_id < 1 || ! is_array( $values ) || 'no' === get_post_meta( $rbfw_id, 'rbfw_enable_start_end_date', true ) ) {
			return '';
		}
		$day = static function ( $value ) {
			$ts = ( is_scalar( $value ) && '' !== trim( (string) $value ) ) ? strtotime( (string) $value ) : false;
			return $ts ? gmdate( 'Y-m-d', $ts ) : '';
		};
		$start = $day( isset( $values['rbfw_start_date'] ) ? $values['rbfw_start_date'] : '' );
		$end   = $day( isset( $values['rbfw_end_date'] ) ? $values['rbfw_end_date'] : '' );
		if ( '' === $start ) {
			return '';
		}
		$closed = __( 'The selected dates include a day this item is not available. Please choose different dates.', 'booking-and-rental-manager-for-woocommerce' );
		$type   = get_post_meta( $rbfw_id, 'rbfw_item_type', true );

		if ( rbfw_is_off_day( $rbfw_id, $start ) ) {
			return $closed;
		}

		if ( 'appointment' === $type ) {
			$on_days = get_post_meta( $rbfw_id, 'rbfw_sd_appointment_ondays', true );
			$on_days = is_array( $on_days ) ? array_filter( array_map( 'strtolower', array_map( 'trim', array_filter( $on_days, 'is_scalar' ) ) ) ) : array();
			if ( ! empty( $on_days ) && ! in_array( strtolower( gmdate( 'l', strtotime( $start ) ) ), $on_days, true ) ) {
				return __( 'Appointments are not available on the selected day. Please choose another date.', 'booking-and-rental-manager-for-woocommerce' );
			}
		}

		if ( '' === $end || $end <= $start || ! in_array( $type, array( 'bike_car_md', 'dress', 'equipment', 'others', 'resort' ), true ) ) {
			return '';
		}
		if ( rbfw_is_off_day( $rbfw_id, $end ) ) {
			return $closed;
		}
		if ( function_exists( 'rbfw_block_offday_range_booking' ) && 'on' === rbfw_block_offday_range_booking( $rbfw_id ) ) {
			$guard = 0;
			for ( $ts = strtotime( $start . ' +1 day' ); $ts < strtotime( $end ) && $guard < 1100; $ts = strtotime( '+1 day', $ts ), $guard++ ) {
				if ( rbfw_is_off_day( $rbfw_id, gmdate( 'Y-m-d', $ts ) ) ) {
					return $closed;
				}
			}
		}

		return '';
	}
}

if ( ! function_exists( 'rbfw_format_duration_unit' ) ) {
	/**
	 * Format one "<count> <unit>" chunk of a human-readable rental duration.
	 *
	 * The duration summary used to be assembled by string concatenation —
	 * `"$days day" . ( $days > 1 ? 's' : '' )` — which hard-coded English plural
	 * rules and, because the text never passed through a translation function, was
	 * invisible to Loco Translate and to `wp-cli i18n make-pot`. Languages with
	 * more than two plural forms (Lithuanian, Polish, Russian, …) could not
	 * translate it at all.
	 *
	 * Going through _n() puts the singular/plural pair in the POT file and lets
	 * each locale apply its own plural rules.
	 *
	 * @param string    $unit  Unit key: 'month', 'week', 'day' or 'hour'.
	 * @param int|float $count Number of units.
	 *
	 * @return string Localised "2 days" style string, or '' for an unknown unit.
	 */
	function rbfw_format_duration_unit( $unit, $count ) {
		$count = is_numeric( $count ) ? $count + 0 : 0;

		/*
		 * _n() selects the plural form from a whole number, but the displayed value
		 * must keep any fraction — every current caller passes an integer, yet
		 * truncating a "2.5 hours" duration down to "2 hours" would silently
		 * misreport what the customer is being charged for.
		 */
		$number = ( is_float( $count ) && 0.0 !== fmod( $count, 1 ) )
			? number_format_i18n( $count, 2 )
			: number_format_i18n( (int) $count );

		$count = (int) $count;

		switch ( $unit ) {
			case 'month':
				/* translators: %s: number of months. */
				return sprintf( _n( '%s month', '%s months', $count, 'booking-and-rental-manager-for-woocommerce' ), $number );
			case 'week':
				/* translators: %s: number of weeks. */
				return sprintf( _n( '%s week', '%s weeks', $count, 'booking-and-rental-manager-for-woocommerce' ), $number );
			case 'day':
				/* translators: %s: number of days. */
				return sprintf( _n( '%s day', '%s days', $count, 'booking-and-rental-manager-for-woocommerce' ), $number );
			case 'hour':
				/* translators: %s: number of hours. */
				return sprintf( _n( '%s hour', '%s hours', $count, 'booking-and-rental-manager-for-woocommerce' ), $number );
		}

		return '';
	}
}

if ( ! function_exists( 'rbfw_md_hourly_rollover_applies' ) ) {
	/**
	 * Whether the leftover part-period should roll over into one extra billed day.
	 *
	 * The monthly/weekly pricing branches bill `$days + 1` when an item has
	 * "hourly threshold" enabled and the leftover hours reach that threshold.
	 * The old guard was `$hours >= $rbfw_hourly_threshold` alone, which is true
	 * for `0 >= 0` — so a date-only booking (no time picker, so `$interval->h`
	 * is always 0) on an item with the threshold ticked but left at 0 silently
	 * billed a phantom extra day. A rollover only makes sense when there really
	 * is a leftover partial period AND a real, positive threshold to compare it
	 * against, which is how the daily/hybrid paths already guard it.
	 *
	 * @param string $enabled   'yes' when the item enables the hourly threshold.
	 * @param mixed  $hours     Leftover hours beyond the whole days.
	 * @param mixed  $threshold Configured rollover threshold in hours.
	 * @return bool
	 */
	function rbfw_md_hourly_rollover_applies( $enabled, $hours, $threshold ) {
		$hours     = (float) $hours;
		$threshold = (float) $threshold;

		return 'yes' === $enabled && $hours > 0 && $threshold > 0 && $hours >= $threshold;
	}
}

/**
 * Multi-day duration price (the rental only: no services, fees or deposit).
 *
 * Every caller (live form total, add to cart, search results, variation
 * surcharges) goes through here, so add-ons that price by rental length can
 * adjust the result in one place with the `rbfw_md_duration_price_info` filter.
 *
 * @return array duration_price, total_days and, per pricing path, duration /
 *               actual_days / hours / pricing_applied.
 */
function rbfw_md_duration_price_calculation($post_id = 0, $pickup_datetime = 0, $dropoff_datetime = 0, $start_date = '', $end_date = '', $star_time = '', $end_time = '', $rbfw_enable_time_slot = '') {
    $info = rbfw_md_duration_price_calculation_raw( $post_id, $pickup_datetime, $dropoff_datetime, $start_date, $end_date, $star_time, $end_time, $rbfw_enable_time_slot );

    /**
     * Filters a multi-day item's duration price.
     *
     * @param array $info    Result of the core calculation. `total_days` is the
     *                       billed day count; a `duration` key means the
     *                       weekly/monthly path priced it.
     * @param int   $post_id rbfw_item id.
     * @param array $args    pickup_datetime, dropoff_datetime, start_date,
     *                       end_date, start_time, end_time, enable_time_slot.
     */
    return apply_filters(
        'rbfw_md_duration_price_info',
        $info,
        $post_id,
        array(
            'pickup_datetime'  => $pickup_datetime,
            'dropoff_datetime' => $dropoff_datetime,
            'start_date'       => $start_date,
            'end_date'         => $end_date,
            'start_time'       => $star_time,
            'end_time'         => $end_time,
            'enable_time_slot' => $rbfw_enable_time_slot,
        )
    );
}

function rbfw_md_duration_price_calculation_raw($post_id = 0, $pickup_datetime = 0, $dropoff_datetime = 0, $start_date = '', $end_date = '', $star_time = '', $end_time = '', $rbfw_enable_time_slot = '') {
    global $rbfw;

    // Longer than a booking may last. The booking paths refuse it with a message before
    // pricing; this keeps any other caller from walking the range day by day.
    if ( rbfw_booking_range_too_long( $pickup_datetime, $dropoff_datetime ) || rbfw_booking_range_too_long( $start_date, $end_date ) ) {
        return ['duration_price' => 0, 'total_days' => 0, 'actual_days' => 0, 'hours' => 0, 'pricing_applied' => 'No'];
    }

    $Book_dates_array = getAllDates($pickup_datetime, $dropoff_datetime);
    $rbfw_enable_daily_rate = get_post_meta($post_id, 'rbfw_enable_daily_rate', true);
    $rbfw_enable_hourly_rate = get_post_meta($post_id, 'rbfw_enable_hourly_rate', true);
    $rbfw_md_data_mds = get_post_meta($post_id, 'rbfw_md_data_mds', true) ?: [];

    $rbfw_enable_monthly_rate           = get_post_meta( $post_id, 'rbfw_enable_monthly_rate', true ) ;
    $rbfw_enable_weekly_rate           = get_post_meta( $post_id, 'rbfw_enable_weekly_rate', true );

    // Seasonal rates for the monthly/weekly paths below (these return early, so the
    // per-day seasonal lookup further down never runs for them). '' without the addon.
    $rbfw_period_sp_prices = ( 'yes' === $rbfw_enable_monthly_rate || 'yes' === $rbfw_enable_weekly_rate )
        ? rbfw_get_initial_rates( $post_id )[2]
        : '';

    $endday = strtolower(gmdate('D', strtotime($end_date)));
    $diff = date_diff(new DateTime($pickup_datetime), new DateTime($dropoff_datetime));



    if (!$diff) return ['duration_price' => 0, 'total_days' => 0, 'actual_days' => 0, 'hours' => 0];

    $start = new DateTime($pickup_datetime);
    $end = new DateTime($dropoff_datetime);

    /**
     * Count Extra Day: the daily-rate path bills the return day (total_days++)
     * when the setting is on and the time picker is off. The monthly/weekly
     * breakdown below derives from $interval and previously ignored this, so
     * monthly/weekly-enabled items billed one day short (and could miss a
     * weekly-rate threshold). Extend the interval end by one day here so the
     * month/week/day split is consistent with the daily path. The daily path
     * uses a separate $diff and is unaffected.
     */
    if ( $rbfw_enable_time_slot === 'no'
        && $rbfw->get_option_trans( 'rbfw_count_extra_day_enable', 'rbfw_basic_gen_settings', 'on' ) === 'on' ) {
        $end->modify( '+1 day' );
    }

    $interval = $start->diff($end);
    $totalMonths = ($interval->y * 12) + $interval->m;
    $remainingDays = $interval->d;
    $weeks = floor($remainingDays / 7);
    $total_days = $interval->days;

    $actualWeeks = floor($total_days / 7);
    $daysWeeks = $total_days % 7;

    $days = $remainingDays % 7;
    $hours = $interval->h;

    /**
     * Same-day booking fix: when pickup and return fall on the same day the
     * month/week/day breakdown is all zero, so the monthly/weekly pricing
     * branches below return a price of 0 (they return early and never reach
     * the same-day handling in the daily path). Bill at least one day so a
     * same-day rental is charged the daily rate. Skipped only when there is an
     * hourly rate available to price the partial day instead.
     */
    if ( $total_days === 0 ) {
        $rbfw_hourly_rate_meta = get_post_meta( $post_id, 'rbfw_hourly_rate', true );
        if ( empty( $hours ) || empty( $rbfw_hourly_rate_meta ) ) {
            $days = max( 1, (int) $days );
        }
    }

    $output = [];

    $duration_price = 0;

    if ($rbfw_enable_monthly_rate=='yes'){

        $rbfw_monthly_rate           = get_post_meta( $post_id, 'rbfw_monthly_rate', true ) ;
        $rbfw_enable_day_threshold_for_monthly   = get_post_meta( $post_id, 'rbfw_enable_day_threshold_for_monthly', true );
        $rbfw_day_threshold_for_monthly   = get_post_meta( $post_id, 'rbfw_day_threshold_for_monthly', true );

        if($rbfw_enable_day_threshold_for_monthly=='yes' && $remainingDays >= $rbfw_day_threshold_for_monthly){
            $thresold_month = $totalMonths+1;
            $duration_price += rbfw_md_period_blocks_price( $rbfw_period_sp_prices, 'rbfw_sp_price_m', $rbfw_monthly_rate, $start_date, $thresold_month, 'month' );
        }else{
            $duration_price += rbfw_md_period_blocks_price( $rbfw_period_sp_prices, 'rbfw_sp_price_m', $rbfw_monthly_rate, $start_date, $totalMonths, 'month' );

            if ($rbfw_enable_weekly_rate=='yes'){

                $rbfw_enable_day_threshold_for_weekly   = get_post_meta( $post_id, 'rbfw_enable_day_threshold_for_weekly', true ) ? get_post_meta( $post_id, 'rbfw_enable_day_threshold_for_weekly', true ) : 'no';
                $rbfw_day_threshold_for_weekly   = get_post_meta( $post_id, 'rbfw_day_threshold_for_weekly', true ) ? get_post_meta( $post_id, 'rbfw_day_threshold_for_weekly', true ) : '0';
                $rbfw_weekly_rate   = get_post_meta( $post_id, 'rbfw_weekly_rate', true );
                // Weeks follow the whole months, so the first week starts that many days in.
                $weeks_offset_days  = $total_days - $remainingDays;

                if($rbfw_enable_day_threshold_for_weekly=='yes' && $days >= $rbfw_day_threshold_for_weekly){
                    $thresold_Weeks = $weeks+1;
                    $duration_price += rbfw_md_period_blocks_price( $rbfw_period_sp_prices, 'rbfw_sp_price_w', $rbfw_weekly_rate, $start_date, $thresold_Weeks, 'week', $weeks_offset_days );
                }else{
                    $duration_price += rbfw_md_period_blocks_price( $rbfw_period_sp_prices, 'rbfw_sp_price_w', $rbfw_weekly_rate, $start_date, $weeks, 'week', $weeks_offset_days );

                    if ($rbfw_enable_daily_rate == 'yes'){

                        $rbfw_daily_rate = get_post_meta( $post_id, 'rbfw_daily_rate', true );
                        $rbfw_enable_hourly_threshold = get_post_meta( $post_id, 'rbfw_enable_hourly_threshold', true );
                        $rbfw_hourly_threshold = get_post_meta( $post_id, 'rbfw_hourly_threshold', true );

                        if ( rbfw_md_hourly_rollover_applies( $rbfw_enable_hourly_threshold, $hours, $rbfw_hourly_threshold ) ) {
                            $actual_days = $days+1;
                            // Leftover days (day-wise aware; flat daily when day-wise is off).
                            $duration_price += rbfw_daywise_days_sum( $post_id, $start_date, $total_days - $days, $actual_days, $rbfw_daily_rate, $rbfw_period_sp_prices );
                        }else{
                            $rbfw_hourly_rate = get_post_meta( $post_id, 'rbfw_hourly_rate', true );
                            $day_slug         = strtolower( gmdate( 'D', strtotime( $start_date ) ) );
                            $duration_price  += rbfw_daywise_days_sum( $post_id, $start_date, $total_days - $days, $days, $rbfw_daily_rate, $rbfw_period_sp_prices );
                            $duration_price  += rbfw_md_price_for_hours_period(
                                $post_id,
                                $hours,
                                $day_slug,
                                $start_date,
                                $rbfw_daily_rate,
                                $rbfw_hourly_rate
                            );
                        }
                    }
                }
            }
        }


        if ($totalMonths > 0)       $output[] = rbfw_format_duration_unit( 'month', $totalMonths );
        if ($weeks > 0)       $output[] = rbfw_format_duration_unit( 'week', $weeks );
        if ($days > 0)        $output[] = rbfw_format_duration_unit( 'day', $days );
        if ($hours > 0)       $output[] = rbfw_format_duration_unit( 'hour', $hours );


        return ['duration_price' => $duration_price, 'duration' => implode(" ", $output), 'total_days'=>$total_days?$total_days:1, 'pricing_applied'=>get_transient("pricing_applied")];

    }

    $rbfw_day_threshold_for_weekly   = get_post_meta( $post_id, 'rbfw_day_threshold_for_weekly', true ) ? get_post_meta( $post_id, 'rbfw_day_threshold_for_weekly', true ) : '0';
    $rbfw_enable_day_threshold_for_weekly   = get_post_meta( $post_id, 'rbfw_enable_day_threshold_for_weekly', true ) ? get_post_meta( $post_id, 'rbfw_enable_day_threshold_for_weekly', true ) : 'no';


    if($rbfw_enable_weekly_rate=='yes' && ($actualWeeks || ($rbfw_enable_day_threshold_for_weekly=='yes' && $daysWeeks >= $rbfw_day_threshold_for_weekly))){

        $rbfw_weekly_rate   = get_post_meta( $post_id, 'rbfw_weekly_rate', true );

        if($rbfw_enable_day_threshold_for_weekly=='yes' && $daysWeeks >= $rbfw_day_threshold_for_weekly){
            $thresold_Weeks = $actualWeeks + 1;
            $duration_price += rbfw_md_period_blocks_price( $rbfw_period_sp_prices, 'rbfw_sp_price_w', $rbfw_weekly_rate, $start_date, $thresold_Weeks, 'week' );
        }else{
            $duration_price += rbfw_md_period_blocks_price( $rbfw_period_sp_prices, 'rbfw_sp_price_w', $rbfw_weekly_rate, $start_date, $actualWeeks, 'week' );

            if ($daysWeeks > 0 && $rbfw_enable_daily_rate == 'yes'){

                $rbfw_daily_rate = get_post_meta( $post_id, 'rbfw_daily_rate', true );
                $rbfw_enable_hourly_threshold = get_post_meta( $post_id, 'rbfw_enable_hourly_threshold', true );
                $rbfw_hourly_threshold = get_post_meta( $post_id, 'rbfw_hourly_threshold', true );

                if ( rbfw_md_hourly_rollover_applies( $rbfw_enable_hourly_threshold, $hours, $rbfw_hourly_threshold ) ) {
                    $thresold_days = $daysWeeks+1;
                    // Leftover days (day-wise aware; flat daily when day-wise is off).
                    $duration_price += rbfw_daywise_days_sum( $post_id, $start_date, $total_days - $daysWeeks, $thresold_days, $rbfw_daily_rate, $rbfw_period_sp_prices );
                }else{
                    $rbfw_hourly_rate = get_post_meta( $post_id, 'rbfw_hourly_rate', true );
                    $day_slug         = strtolower( gmdate( 'D', strtotime( $start_date ) ) );
                    $duration_price  += rbfw_daywise_days_sum( $post_id, $start_date, $total_days - $daysWeeks, $daysWeeks, $rbfw_daily_rate, $rbfw_period_sp_prices );
                    $duration_price  += rbfw_md_price_for_hours_period(
                        $post_id,
                        $hours,
                        $day_slug,
                        $start_date,
                        $rbfw_daily_rate,
                        $rbfw_hourly_rate
                    );
                }
            }
        }

        if ($actualWeeks > 0)        $output[] = rbfw_format_duration_unit( 'week', $actualWeeks );
        if ($daysWeeks > 0)        $output[] = rbfw_format_duration_unit( 'day', $daysWeeks );
        if ($hours > 0)       $output[] = rbfw_format_duration_unit( 'hour', $hours );

        return ['duration_price' => $duration_price, 'duration' => implode(" ", $output), 'total_days'=>$total_days?$total_days:1, 'pricing_applied'=>get_transient("pricing_applied")];
    }

    $total_days = $diff->days;
    $actual_days = $total_days;
    $hours = round($diff->h + ($diff->i / 60),2);



    if ($rbfw_enable_time_slot === 'no') {
        if ($rbfw->get_option_trans('rbfw_count_extra_day_enable', 'rbfw_basic_gen_settings', 'on') === 'on' || $total_days === 0) {
            $total_days++;
            $hours = 0;

        }
    } else {
        if ($hours || ($total_days && $rbfw_enable_hourly_rate === 'yes' && $rbfw_enable_daily_rate === 'no')) {
            $total_days++;
        }
        $total_days = $total_days ?: 1;
    }



    list($rbfw_daily_rate, $rbfw_hourly_rate, $rbfw_sp_prices) = rbfw_get_initial_rates($post_id);

    $rbfw_tiered_pricing = get_post_meta($post_id, 'rbfw_tiered_pricing', true);

    if (is_plugin_active('multi-day-price-saver-addon-for-wprently/additional-day-price.php') && !empty($rbfw_md_data_mds)) {
        $rbfw_hourly_threshold = get_post_meta( $post_id, 'rbfw_hourly_threshold', true );
        list($rbfw_daily_rate, $rbfw_hourly_rate, $rbfw_sp_prices) = rbfw_apply_multi_day_saver($total_days, $rbfw_md_data_mds, $rbfw_daily_rate, $rbfw_hourly_rate,$hours,$rbfw_hourly_threshold);
    }




    $start_date_ts = strtotime($start_date);
    for ($i = 0; $i < $total_days; $i++) {
        if (!(is_plugin_active('multi-day-price-saver-addon-for-wprently/additional-day-price.php') && !empty($rbfw_md_data_mds)) && is_plugin_active('tiered-pricing-addon-wprently/tiered-pricing-addon.php') && (!(empty($rbfw_tiered_pricing)))) {
            if ($rbfw_tiered_pricing_daily = check_rbfw_tiered_pricing($i, $rbfw_tiered_pricing)) {
                $rbfw_daily_rate = $rbfw_tiered_pricing_daily;
            }
        }

       // echo $rbfw_daily_rate;

        $day = strtolower(gmdate('D', strtotime("+$i day", $start_date_ts)));
        $duration_price += rbfw_calculate_day_price(
            $i, $post_id, $Book_dates_array, $day, $start_date, $end_date, $pickup_datetime, $dropoff_datetime,
            $total_days, $hours, $rbfw_daily_rate, $rbfw_hourly_rate, $rbfw_enable_daily_rate,
            $rbfw_enable_hourly_rate, $rbfw_sp_prices, $endday
        );
    }



    return ['duration_price' => $duration_price, 'total_days' => $total_days, 'actual_days' => $actual_days, 'hours' => $hours,'pricing_applied'=>get_transient("pricing_applied")];
}


function rbfw_get_initial_rates($post_id) {
    $daily_rate = get_post_meta($post_id, 'rbfw_daily_rate', true);
    $hourly_rate = get_post_meta($post_id, 'rbfw_hourly_rate', true);
    $seasonal_prices = is_plugin_active('booking-and-rental-manager-seasonal-pricing/rent-seasonal-pricing.php')
        ? get_post_meta($post_id, 'rbfw_seasonal_prices', true)
        : '';
    return [$daily_rate, $hourly_rate, $seasonal_prices];
}

function rbfw_apply_multi_day_saver($total_days, $md_data, $default_daily, $default_hourly, $hours,$rbfw_hourly_threshold) {

        if($hours && $hours <= $rbfw_hourly_threshold){
           // $total_days--;
        }
        $md_saver = check_multi_day_price_saver_in_md($total_days, $md_data);
        if (!empty($md_saver)) {
            $daily = empty($md_saver[0]) ? $default_daily : $md_saver[0];
            $hourly = empty($md_saver[1]) ? $default_hourly : $md_saver[1];
            return [$daily, $hourly, ''];
        }
        return [$default_daily, $default_hourly, ''];
    }


function rbfw_apply_tiered_pricing($total_days, $rbfw_tiered_pricing, $default_daily, $default_hourly, $hours,$rbfw_hourly_threshold) {

        for ($i = 1; $i < $total_days + 1; $i++) {

            if ($rbfw_tiered_pricing_daily = check_rbfw_tiered_pricing($i, $rbfw_tiered_pricing)) {
                return $rbfw_tiered_pricing_daily;
            }
        }
        return $default_daily;
    }



function rbfw_md_is_half_day_hours( $post_id, $hours ) {
    if ( get_post_meta( $post_id, 'rbfw_enable_half_day_rate', true ) !== 'yes' ) {
        return false;
    }

    $start = get_post_meta( $post_id, 'half_day_hour_threshold_start', true );
    $end   = get_post_meta( $post_id, 'half_day_hour_threshold_end', true );
    $start = is_numeric( $start ) ? (float) $start : 0;
    $end   = is_numeric( $end ) ? (float) $end : 0;

    if ( $start <= 0 || $end <= 0 || $end < $start ) {
        return false;
    }

    $hours = (float) $hours;
    return $hours >= $start && $hours <= $end;
}

function rbfw_md_price_for_hours_period( $post_id, $hours, $day, $date, $daily_rate, $hourly_rate, $seasonal_prices = '', $enable_daily = 'yes' ) {
    $hours = (float) $hours;
    if ( $hours <= 0 ) {
        // No leftover hours: nothing to add. The weekly/monthly paths call this
        // for the hours left after whole weeks/days, which is 0 for every
        // date-only booking, so billing a day here charged one day too many.
        // A same-day booking with a 0-hour span is billed the daily rate by
        // its caller, rbfw_handle_hybrid_rate().
        return 0;
    }

    if ( rbfw_md_is_half_day_hours( $post_id, $hours ) ) {
        return (float) rbfw_get_half_day_rate( $post_id, $day, '', $seasonal_prices, $date, $hours, $enable_daily );
    }

    $rbfw_enable_hourly_threshold = get_post_meta( $post_id, 'rbfw_enable_hourly_threshold', true );
    $rbfw_hourly_threshold        = (float) get_post_meta( $post_id, 'rbfw_hourly_threshold', true );
    if ( $rbfw_enable_hourly_threshold === 'yes' && $rbfw_hourly_threshold > 0 && $hours >= $rbfw_hourly_threshold ) {
        return (float) rbfw_get_day_rate( $post_id, $day, $daily_rate, $seasonal_prices, $date, $hours, $enable_daily );
    }

    return (float) $hourly_rate * $hours;
}

function rbfw_md_get_rental_span_hours( $pickup_datetime, $dropoff_datetime ) {
    return rbfw_get_time_diff_in_hours( $pickup_datetime, $dropoff_datetime );
}


function rbfw_calculate_day_price($i, $post_id, $Book_dates_array, $day, $start_date, $end_date, $pickup_datetime, $dropoff_datetime,
                                  $total_days, $hours, $daily_rate, $hourly_rate, $enable_daily, $enable_hourly, $seasonal_prices, $endday) {

    $price = 0;
    $date = $Book_dates_array[$i];

    $rbfw_enable_half_day_rate   = get_post_meta( $post_id, 'rbfw_enable_half_day_rate', true ) ? get_post_meta( $post_id, 'rbfw_enable_half_day_rate', true ) : 'no';



    // Case: Hourly rate only
    if ($enable_daily === 'no' && $enable_hourly === 'yes') {
        $price = rbfw_handle_hourly_only($i, $post_id, $day, $date, $start_date, $end_date, $pickup_datetime, $dropoff_datetime, $seasonal_prices, $hourly_rate, $endday, $total_days);
    }
    // Case: Daily rate only
    elseif ($enable_daily === 'yes' && ($enable_hourly === 'no' && $rbfw_enable_half_day_rate === 'no')) {
        if ($hours) {

            $rbfw_hourly_threshold = get_post_meta( $post_id, 'rbfw_hourly_threshold', true );

            if ( $total_days == 1) {
                $price = rbfw_get_day_rate($post_id, $day, $daily_rate, $seasonal_prices, $date, $hours, $enable_daily, $total_days, $start_date, $end_date);
            } elseif ($i == $total_days - 1) {
                if($rbfw_hourly_threshold && $enable_hourly === 'yes'){
                    if($rbfw_hourly_threshold && $hours >= $rbfw_hourly_threshold) {
                        $price = rbfw_get_day_rate($post_id, $day, $daily_rate, $seasonal_prices, $date, $hours, $enable_daily, $total_days, $start_date, $end_date);
                    }
                }else{
                    $price = rbfw_get_day_rate($post_id, $day, $daily_rate, $seasonal_prices, $date, $hours, $enable_daily, $total_days, $start_date, $end_date);
                }
            } else {
                $price = rbfw_get_day_rate($post_id, $day, $daily_rate, $seasonal_prices, $date, $hours, $enable_daily, $total_days, $start_date, $end_date);
            }
        } else {
            $price = rbfw_get_day_rate($post_id, $day, $daily_rate, $seasonal_prices, $date, $hours, $enable_daily, $total_days, $start_date, $end_date);
        }

    } else {

        $price = rbfw_handle_hybrid_rate($i, $post_id, $day, $date, $start_date, $end_date, $pickup_datetime, $dropoff_datetime, $seasonal_prices, $daily_rate, $hourly_rate, $hours, $total_days, $endday, $enable_daily);
    }

    return $price;
}

function rbfw_handle_hourly_only($i, $post_id, $day, $date, $start_date, $end_date, $pickup_datetime, $dropoff_datetime, $seasonal_prices, $hourly_rate, $endday, $total_days) {
    $price = 0;
    $span_hours = rbfw_md_get_rental_span_hours( $pickup_datetime, $dropoff_datetime );

    if ( $start_date === $end_date || $total_days === 1 ) {
        if ( rbfw_md_is_half_day_hours( $post_id, $span_hours ) ) {
            return (float) rbfw_get_half_day_rate( $post_id, $day, '', $seasonal_prices, $date, $span_hours, 'no' );
        }
    }

    if ($start_date === $end_date) {
        $price += rbfw_get_hourly_rate($post_id, $day, $hourly_rate, $seasonal_prices, $date, $span_hours);
    } elseif ($total_days === 1) {
        $price += rbfw_get_hourly_rate($post_id, $day, $hourly_rate, $seasonal_prices, $date, rbfw_get_time_diff_in_hours($pickup_datetime, "$start_date 24:00:00"));
        $price += rbfw_get_hourly_rate($post_id, $endday, $hourly_rate, $seasonal_prices, $date, rbfw_get_time_diff_in_hours("$end_date 00:00:00", $dropoff_datetime));
    } else {
        $price += 24 * $hourly_rate; // Flat 24 hours if nothing else
    }

    return $price;
}

function rbfw_handle_hybrid_rate($i, $post_id, $day, $date, $start_date, $end_date, $pickup_datetime, $dropoff_datetime, $seasonal_prices, $daily_rate, $hourly_rate, $hours, $total_days, $endday, $enable_daily) {
    $price = 0;
    $span_hours = rbfw_md_get_rental_span_hours( $pickup_datetime, $dropoff_datetime );

    if ( $total_days === 1 ) {
        if ( rbfw_md_is_half_day_hours( $post_id, $span_hours ) ) {
            return (float) rbfw_get_half_day_rate( $post_id, $day, '', $seasonal_prices, $date, $span_hours, $enable_daily );
        }

        $rbfw_hourly_threshold = get_post_meta( $post_id, 'rbfw_hourly_threshold', true );
        $rbfw_enable_hourly_threshold = get_post_meta( $post_id, 'rbfw_enable_hourly_threshold', true );

        if ( $rbfw_enable_hourly_threshold === 'yes' && $rbfw_hourly_threshold && $span_hours >= (float) $rbfw_hourly_threshold ) {
            return (float) rbfw_get_day_rate( $post_id, $day, $daily_rate, $seasonal_prices, $date, 0, $enable_daily );
        }

        if ( $start_date === $end_date ) {
            $rbfw_enable_hourly_rate = get_post_meta( $post_id, 'rbfw_enable_hourly_rate', true );
            // No time span (date-only booking, pickup and return on the same day) is a
            // whole day: bill the daily rate instead of 0 hours at the hourly rate.
            if ( ! $span_hours || $rbfw_enable_hourly_rate === 'no' ) {
                return (float) rbfw_get_day_rate( $post_id, $day, $daily_rate, $seasonal_prices, $date, $span_hours, $enable_daily, $total_days, $start_date, $end_date );
            }
            return (float) rbfw_md_price_for_hours_period( $post_id, $span_hours, $day, $date, $daily_rate, $hourly_rate, $seasonal_prices, $enable_daily );
        }

        if ( $span_hours >= (float) $rbfw_hourly_threshold && $rbfw_enable_hourly_threshold === 'yes' && $rbfw_hourly_threshold ) {
            return (float) rbfw_get_day_rate( $post_id, $day, $daily_rate, $seasonal_prices, $date, 0, $enable_daily );
        }

        $price += rbfw_get_hourly_rate( $post_id, $day, $hourly_rate, $seasonal_prices, $date, rbfw_get_time_diff_in_hours( $pickup_datetime, $start_date . ' 23:59:59' ) );
        $price += rbfw_get_hourly_rate( $post_id, $endday, $hourly_rate, $seasonal_prices, $date, rbfw_get_time_diff_in_hours( $end_date . ' 00:00:00', $dropoff_datetime ) );
        return $price;
    }

    if ( $hours ) {
        if ( $i === $total_days - 1 ) {
            if ( rbfw_md_is_half_day_hours( $post_id, $hours ) ) {
                return (float) rbfw_get_half_day_rate( $post_id, $day, '', $seasonal_prices, $date, $hours, $enable_daily );
            }

            return (float) rbfw_md_price_for_hours_period( $post_id, $hours, $day, $date, $daily_rate, $hourly_rate, $seasonal_prices, $enable_daily );
        }

        $price += rbfw_get_day_rate( $post_id, $day, $daily_rate, $seasonal_prices, $date, 0, $enable_daily );
    } else {
        $price += rbfw_get_day_rate( $post_id, $day, $daily_rate, $seasonal_prices, $date, 0, $enable_daily );
    }

    return $price;
}

/**
 * Count how many of the billed rental days fall on a Saturday or Sunday, for
 * a per-day fee whose "Apply On" is set to Weekends Only.
 *
 * $total_days (when passed) is preferred over re-deriving the day count from
 * $start_date/$end_date, because it already matches whatever day the caller
 * actually billed (e.g. resort's "count extra day" adjustment) -- counting
 * weekends against a different day span than what was billed would silently
 * disagree with the rest of the invoice.
 *
 * @param string $start_date  'Y-m-d' (or 'Y-m-d H:i[:s]') rental start date.
 * @param string $end_date    Unused unless $total_days is not provided.
 * @param int    $total_days  Number of billed days starting at $start_date.
 * @return int Number of weekend days within that span.
 */
function rbfw_count_weekend_days( $start_date, $end_date = '', $total_days = 0 ) {
    $start_date = substr( (string) $start_date, 0, 10 );
    if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start_date ) ) {
        return 0;
    }

    $days = (int) $total_days;
    if ( $days <= 0 ) {
        $end_date = substr( (string) $end_date, 0, 10 );
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end_date ) ) {
            return 0;
        }
        $days = (int) round( ( strtotime( $end_date ) - strtotime( $start_date ) ) / DAY_IN_SECONDS ) + 1;
    }
    $days = max( 0, $days );

    $weekend_count = 0;
    $cursor        = strtotime( $start_date );
    for ( $i = 0; $i < $days; $i++ ) {
        $weekday = (int) gmdate( 'N', $cursor + ( $i * DAY_IN_SECONDS ) ); // ISO-8601: 6=Sat, 7=Sun
        if ( $weekday >= 6 ) {
            $weekend_count++;
        }
    }

    return $weekend_count;
}

function rbfw_get_time_diff_in_hours($start, $end) {
    $diff = date_diff(new DateTime($start), new DateTime($end));
    return $diff->h + ($diff->i / 60);
}

function rbfw_get_hourly_rate($post_id, $day, $hourly_rate, $seasonal_prices, $date, $hours) {
    if (!empty($seasonal_prices) && ($sp_price = check_seasonal_price($date, $seasonal_prices, $hours)) !== 'not_found') {
        return $sp_price;
    }
    $enabled = get_post_meta($post_id, "rbfw_enable_{$day}_day", true);
    $custom_rate = get_post_meta($post_id, "rbfw_{$day}_hourly_rate", true);
    // Use the day-wise rate only when it is enabled AND has a value. An empty
    // per-day field must fall back to the global hourly rate, otherwise the
    // price becomes 0 (e.g. same-day booking on a day-wise-enabled day whose
    // hourly field was left blank). An explicit 0 is still honoured.
    $rate = ( $enabled === 'yes' && $custom_rate !== '' && $custom_rate !== null )
        ? (float) $custom_rate
        : (float) $hourly_rate;
    return $rate * (float) $hours;
}

function rbfw_get_day_rate($post_id, $day, $daily_rate, $seasonal_prices, $date, $hours = 0, $enable_daily = 'yes') {

    if (!empty($seasonal_prices) && ($sp_price = check_seasonal_price($date, $seasonal_prices, $hours, $enable_daily)) !== 'not_found') {
        return (float) $sp_price;
    }
    if ( $enable_daily === 'no' ) {
        return 0.0;
    }
    $enabled = get_post_meta($post_id, "rbfw_enable_{$day}_day", true);
    $custom_rate = get_post_meta($post_id, "rbfw_{$day}_daily_rate", true);
    // Empty day-wise field falls back to the global daily rate; explicit 0 kept.
    // Always return a float: raw meta / empty strings fatal on "int + string" in PHP 8.
    return ( $enabled === 'yes' && $custom_rate !== '' && $custom_rate !== null )
        ? (float) $custom_rate
        : (float) $daily_rate;
}

/**
 * Sum the daily rate for a run of $count consecutive days starting $offset days
 * after $start_date, honouring day-wise (per-weekday) pricing.
 *
 * The monthly / weekly price branches bill whole months and weeks at their bulk
 * rate and were pricing the *leftover* days at the flat daily rate — so a
 * per-weekday (day-wise) price never applied once a weekly/monthly rate was on.
 * This helper prices those leftover days per weekday instead.
 *
 * Backward compatible: rbfw_get_day_rate() returns the flat daily rate for any
 * weekday without a day-wise override, so for an item with day-wise pricing OFF
 * the total equals $daily_rate * $count exactly — identical to the old code.
 *
 * Seasonal daily rates apply to a leftover day only when $seasonal_prices is
 * passed AND the season covering that date has a daily rate; otherwise the
 * regular (day-wise / flat) rate is used, exactly as before.
 *
 * @return float
 */
function rbfw_daywise_days_sum( $post_id, $start_date, $offset, $count, $daily_rate, $seasonal_prices = '' ) {
    $sum = 0.0;
    for ( $j = 0; $j < (int) $count; $j++ ) {
        $day_offset = (int) $offset + $j;
        $date       = gmdate( 'Y-m-d', strtotime( "+{$day_offset} day", strtotime( $start_date ) ) );
        $slug       = strtolower( gmdate( 'D', strtotime( $date ) ) );
        $sp_rate    = rbfw_md_seasonal_period_rate( $seasonal_prices, $date, 'rbfw_sp_price_d' );
        if ( null !== $sp_rate ) {
            $sum += $sp_rate;
            continue;
        }
        $sum += rbfw_get_day_rate( $post_id, $slug, $daily_rate, '', $date );
    }
    return $sum;
}

/**
 * Seasonal rate for one billing unit (a day, week or month) starting on $date.
 *
 * Takes the first season whose date range covers $date — the same "first listed
 * wins" rule check_seasonal_price() uses. A season that leaves the requested
 * rate blank (or 0) yields null so the caller falls back to the item's regular
 * rate: seasons saved before weekly/monthly seasonal rates existed keep pricing
 * exactly as they did.
 *
 * @param mixed  $seasonal_prices 'rbfw_seasonal_prices' meta ('' when the addon is off).
 * @param string $date            Y-m-d the billing unit starts on.
 * @param string $field           rbfw_sp_price_d | rbfw_sp_price_w | rbfw_sp_price_m.
 * @return float|null Positive seasonal rate, or null when none applies.
 */
function rbfw_md_seasonal_period_rate( $seasonal_prices, $date, $field ) {
    if ( empty( $seasonal_prices ) || ! is_array( $seasonal_prices ) ) {
        return null;
    }

    $timestamp = strtotime( $date );
    if ( false === $timestamp ) {
        return null;
    }

    foreach ( $seasonal_prices as $season ) {
        if ( ! is_array( $season ) || empty( $season['rbfw_sp_start_date'] ) || empty( $season['rbfw_sp_end_date'] ) ) {
            continue;
        }
        $season_start = strtotime( $season['rbfw_sp_start_date'] );
        $season_end   = strtotime( $season['rbfw_sp_end_date'] );
        if ( false === $season_start || false === $season_end || $timestamp < $season_start || $timestamp > $season_end ) {
            continue;
        }

        $rate = ( isset( $season[ $field ] ) && is_numeric( $season[ $field ] ) ) ? (float) $season[ $field ] : 0.0;
        if ( $rate <= 0 ) {
            return null;
        }

        // Lets the booking form show its "seasonal pricing applied" note.
        set_transient( 'pricing_applied', 'sessional', 3600 );

        return $rate;
    }

    return null;
}

/**
 * Price $count whole weeks or months. Each block is charged the seasonal rate of
 * the season its first day falls in, otherwise the item's regular rate.
 *
 * With no seasonal prices this is the original `$regular_rate * $count`.
 *
 * @param mixed  $seasonal_prices 'rbfw_seasonal_prices' meta ('' when the addon is off).
 * @param string $field           rbfw_sp_price_w | rbfw_sp_price_m.
 * @param mixed  $regular_rate    The item's weekly / monthly rate.
 * @param string $start_date      Y-m-d the booking starts on.
 * @param int    $count           Number of blocks to bill.
 * @param string $unit            'week' or 'month'.
 * @param int    $offset_days     Days between $start_date and the first block (weeks that follow whole months).
 * @return float|int
 */
function rbfw_md_period_blocks_price( $seasonal_prices, $field, $regular_rate, $start_date, $count, $unit, $offset_days = 0 ) {
    if ( empty( $seasonal_prices ) ) {
        return $regular_rate * $count;
    }

    $regular_rate = (float) $regular_rate;
    $base         = strtotime( $start_date );
    $total        = 0.0;
    for ( $k = 0; $k < (int) $count; $k++ ) {
        $modifier = ( 'month' === $unit )
            ? "+{$k} month"
            : '+' . ( (int) $offset_days + 7 * $k ) . ' day';
        $date     = gmdate( 'Y-m-d', strtotime( $modifier, $base ) );
        $sp_rate  = rbfw_md_seasonal_period_rate( $seasonal_prices, $date, $field );
        $total   += ( null !== $sp_rate ) ? $sp_rate : $regular_rate;
    }

    return $total;
}

function rbfw_get_half_day_rate($post_id, $day, $rbfw_half_day_rate, $seasonal_prices, $date, $hours = 0, $enable_daily = 'yes') {
        $global_half_day_rate = get_post_meta( $post_id, 'rbfw_half_day_rate', true );
        $global_half_day_rate = is_numeric( $global_half_day_rate ) ? (float) $global_half_day_rate : 0;

        if (!empty($seasonal_prices) && ($sp_price = check_seasonal_price($date, $seasonal_prices, $hours, $enable_daily, $global_half_day_rate)) !== 'not_found') {
            return (float) $sp_price;
        }
        $enabled = get_post_meta($post_id, "rbfw_enable_{$day}_day", true);
        $custom_rate = get_post_meta($post_id, "rbfw_{$day}_half_day_rate", true);
        if ( $enabled === 'yes' && $custom_rate !== '' && $custom_rate !== null && is_numeric( $custom_rate ) ) {
            return (float) $custom_rate;
        }
        return $global_half_day_rate;
    }

/*function rbfw_get_half_day_rate($post_id, $day, $rbfw_half_day_rate, $seasonal_prices, $date, $hours = 0, $enable_daily = 'yes') {

        if (!empty($seasonal_prices) && ($sp_price = check_seasonal_price($date, $seasonal_prices, $hours, $enable_daily,$rbfw_half_day_rate)) !== 'not_found') {
            return $sp_price;
        }
        $enabled = get_post_meta($post_id, "rbfw_enable_{$day}_day", true);
        $custom_rate = get_post_meta($post_id, "rbfw_{$day}_half_day_rate", true);
        return $enabled === 'yes' ? (float)$custom_rate : $rbfw_half_day_rate;
}*/



    function getAllDates( $startingDate, $endingDate ) {
		$datesArray   = [];
		$startingDate = strtotime( $startingDate );
		$endingDate   = strtotime( $endingDate );
		for ( $currentDate = $startingDate; $currentDate <= $endingDate; $currentDate += ( 86400 ) ) {
			$date         = gmdate( 'Y-m-d', $currentDate );
			$datesArray[] = $date;
		}

		return $datesArray;
	}

    function check_seasonal_price( $Book_date, $rbfw_sp_prices, $hours = '0', $rbfw_enable_daily_rate = '0' ,$rbfw_half_day_rate=0) {


        foreach ( $rbfw_sp_prices as $rbfw_sp_price ) {
			$rbfw_sp_start_date = $rbfw_sp_price['rbfw_sp_start_date'];
			$rbfw_sp_end_date   = $rbfw_sp_price['rbfw_sp_end_date'];
			$sp_dates_array     = getAllDates( $rbfw_sp_start_date, $rbfw_sp_end_date );


			if ( in_array( $Book_date, $sp_dates_array ) ) {


                $daily_rate = $rbfw_sp_price['rbfw_sp_price_d'] ?: 0;
                $hourly_rate = $rbfw_sp_price['rbfw_sp_price_h'] ?: 0;
                $half_day_rate = $rbfw_sp_price['rbfw_sp_price_hd'] ?: 0;

               // setcookie("pricing_applied", "sessional");

                set_transient("pricing_applied", "sessional", 3600);

				if ( $hours ) {
                    if ( $half_day_rate > 0 ) {
                        return (float) $half_day_rate;
                    }elseif($hourly_rate){
                        return $hourly_rate * $hours;
                    }else{
                        return $daily_rate;
                    }
				} else {
					if ( $rbfw_enable_daily_rate == 'no' ) {
						return $hourly_rate * 24;
					} else {
						return $daily_rate;
					}
				}
			}
		}
        return 'not_found';
	}








function check_multi_day_price_saver_in_md( $total_days, $rbfw_md_data_mds) {
    $price = [];
    foreach ($rbfw_md_data_mds as $single) {
        if ($total_days >= $single['rbfw_start_day']) {

            set_transient("pricing_applied", "mds", 3600);

            $price =  array($single['rbfw_daily_price'] , $single['rbfw_hourly_price']);
        }
    }
    return $price;
}

function check_multi_day_tiered_pricing_in_md( $total_days, $rbfw_md_data_mds) {
    $price = [];
    foreach ($rbfw_md_data_mds as $single) {
        $rbfw_start_day = $single['rbfw_start_day_tiered'];
        $rbfw_end_day   = $single['rbfw_end_day_tiered'];
        if ($day_number >= $rbfw_start_day  &&  $day_number <= $rbfw_end_day) {

            set_transient("pricing_applied", "mds", 3600);

            $price =  array($single['rbfw_daily_price'] , $single['rbfw_hourly_price']);
        }
    }
    return $price;
}

function check_seasonal_price_sd( $Book_date, $rbfw_sp_prices, $rent_type = '0' ) {
        foreach ( $rbfw_sp_prices as $rbfw_sp_price ) {
        if(isset($rbfw_sp_price['start_date']) && isset($rbfw_sp_price['end_date'])){
            $rbfw_sp_start_date = $rbfw_sp_price['start_date'];
            $rbfw_sp_end_date   = $rbfw_sp_price['end_date'];
            $sp_dates_array     = getAllDates( $rbfw_sp_start_date, $rbfw_sp_end_date );
            if ( in_array( $Book_date, $sp_dates_array ) ) {
                foreach ($rbfw_sp_price['type_price'] as $type_info){
                    if($rent_type == $type_info['type']){
                        return $type_info['price'];
                    }
                }
            }
        }
    }
    return '';
}





/**
 * The tax status and class WooCommerce should apply to a rental item, normalized.
 *
 * One definition shared by the checkout mirror (RBFW_Hidden_Product::sync_tax_to_product(),
 * which stamps these onto the backing product WooCommerce actually charges against) and by
 * the booking summary on the item page, so the figure the customer is quoted is the figure
 * they are charged.
 *
 * An item with no explicit choice keeps WooCommerce's OWN default, "taxable". It used to
 * fall back to "none" here, on the assumption that a freshly created hidden product was
 * already "none" — it is not: create_hidden_wc_product() writes no _tax_status at all, and
 * WC_Product::set_tax_status() turns an empty value into "taxable". Mirroring "none" onto
 * the product therefore switched tax OFF at checkout for every rental whose Tax tab had
 * never been touched, the moment that item was next saved. To charge no tax on an item,
 * set Tax Status = None on it explicitly.
 *
 * @param int $item_id Rental item id.
 * @return array{status:string,class:string} status: taxable|shipping|none, class: WC slug ('' = Standard).
 */
function rbfw_resolve_item_tax( $item_id ) {
	$item_id = absint( $item_id );
	if ( ! $item_id ) {
		return array( 'status' => 'taxable', 'class' => '' );
	}

	/*
	 * The item's own choice is the only input, whichever editor made it. The modern editor
	 * deletes both keys when its Tax Settings card is switched off, so "card off" already
	 * means "unconfigured" — reading the toggle here as well would let a stale "off" flag
	 * override a Tax Status later set from the classic Tax tab.
	 */
	$status = (string) get_post_meta( $item_id, '_tax_status', true );
	$class  = (string) get_post_meta( $item_id, '_tax_class', true );

	// Unset, or the "Select Tax Status" placeholder option -> WooCommerce's default.
	if ( ! in_array( $status, array( 'taxable', 'shipping', 'none' ), true ) ) {
		$status = 'taxable';
	}

	if ( 'none' === $status ) {
		return array( 'status' => 'none', 'class' => '' );
	}

	/*
	 * WooCommerce's Standard class IS the empty string — its own product screen posts
	 * value="" for it. The rental tax tab offers value="standard" instead, and storing
	 * that verbatim made WC_Tax look up a class slug that no rate row carries, so a
	 * "taxable / Standard" rental still came out with zero tax.
	 */
	if ( 'standard' === $class ) {
		$class = '';
	}
	if ( '' !== $class && class_exists( 'WC_Tax' ) && ! in_array( $class, WC_Tax::get_tax_class_slugs(), true ) ) {
		$class = '';
	}

	return array( 'status' => $status, 'class' => $class );
}

/**
 * The tax WooCommerce will apply to a rental, resolved for display in the booking summary.
 *
 * The item's own _tax_status / _tax_class are the source of truth (both editors write them,
 * and RBFW_Hidden_Product mirrors them onto the backing product WooCommerce charges against).
 * Rates come from the shop's BASE location: the customer's address is not known before
 * checkout, which is the same estimate WooCommerce itself uses for catalog prices.
 *
 * `included` reflects woocommerce_prices_include_tax, and decides whether the summary adds
 * the tax on top of the total or merely breaks out the portion already inside it — get that
 * wrong and the item page disagrees with the checkout.
 *
 * @param int $item_id Rental item id.
 * @return array{taxable:bool,rate:float,label:string,included:bool}
 */
function rbfw_item_tax_info( $item_id ) {
	$none = array( 'taxable' => false, 'rate' => 0.0, 'label' => '', 'included' => false );

	$item_id = absint( $item_id );
	if ( ! $item_id || ! class_exists( 'WC_Tax' ) || 'yes' !== get_option( 'woocommerce_calc_taxes' ) ) {
		return $none;
	}
	/* Same resolution the backing product is mirrored with, so the summary can never
	   promise a tax the checkout will not charge (or hide one that it will). */
	$item_tax = rbfw_resolve_item_tax( $item_id );
	if ( 'taxable' !== $item_tax['status'] ) {
		return $none;
	}
	$tax_class = $item_tax['class'];

	$rates = WC_Tax::get_rates( $tax_class );
	if ( empty( $rates ) ) {
		return $none;
	}

	$rate  = 0.0;
	$label = '';
	foreach ( $rates as $row ) {
		$rate += isset( $row['rate'] ) ? (float) $row['rate'] : 0.0;
		if ( '' === $label && ! empty( $row['label'] ) ) {
			$label = (string) $row['label'];
		}
	}
	if ( $rate <= 0 ) {
		return $none;
	}

	return array(
		'taxable'  => true,
		'rate'     => $rate,
		'label'    => '' !== $label ? $label : __( 'Tax', 'booking-and-rental-manager-for-woocommerce' ),
		'included' => wc_prices_include_tax(),
	);
}

/**
 * Hidden inputs + the summary row the booking scripts read to show tax.
 *
 * Printed by each registration template inside its own form, so every booking type shares
 * one definition of what "tax" means on the item page.
 *
 * @param int $item_id Rental item id.
 * @return void
 */
function rbfw_tax_summary_row( $item_id ) {
	$tax = rbfw_item_tax_info( $item_id );
	if ( ! $tax['taxable'] ) {
		return;
	}
	?>
	<input type="hidden" id="rbfw_tax_rate" value="<?php echo esc_attr( $tax['rate'] ); ?>">
	<input type="hidden" id="rbfw_tax_included" value="<?php echo $tax['included'] ? 'yes' : 'no'; ?>">
	<li class="tax-costing rbfw-cond" style="display:none;">
		<?php
		echo esc_html(
			$tax['included']
				/* translators: 1: tax label, 2: rate percentage */
				? sprintf( __( '%1$s (incl. %2$s%%)', 'booking-and-rental-manager-for-woocommerce' ), $tax['label'], rbfw_trim_zeros_number( $tax['rate'] ) )
				/* translators: 1: tax label, 2: rate percentage */
				: sprintf( __( '%1$s (%2$s%%)', 'booking-and-rental-manager-for-woocommerce' ), $tax['label'], rbfw_trim_zeros_number( $tax['rate'] ) )
		);
		?>
		<span class="price-figure" data-price="0"><?php echo wp_kses( wc_price( 0 ), rbfw_allowed_html() ); ?></span>
	</li>
	<?php
}

/**
 * Serve the plugin's own listing on rent-type / location archives.
 *
 * These URLs had no template of their own, so WordPress fell back to the theme's blog archive
 * — a full-width image, an excerpt and a post date per rental, with no price, no booking link
 * and no grid/list control. Themes can still override by copying the file into
 * yourtheme/templates/archive/rbfw-category.php (get_template_path() checks there first).
 *
 * @param string $template Template WordPress resolved.
 * @return string
 */
function rbfw_category_archive_template( $template ) {
	if ( ! is_tax( array( 'rbfw_item_caregory', 'rbfw_item_location' ) ) ) {
		return $template;
	}
	if ( ! class_exists( 'RBFW_Function' ) ) {
		return $template;
	}

	$custom = RBFW_Function::get_template_path( 'archive/rbfw-category.php' );

	return ( $custom && file_exists( $custom ) ) ? $custom : $template;
}
add_filter( 'template_include', 'rbfw_category_archive_template', 99 );

/**
 * The rent types (categories) an item belongs to, as linked chips for the single page.
 *
 * Every category was visible in the admin editor and nowhere on the front end, so a visitor
 * could not see what kind of rental they were looking at, nor jump to similar ones.
 *
 * Terms are the source of truth; the name-based `rbfw_categories` mirror is only used as a
 * fallback for items imported without term relationships, with the name resolved back to a
 * term so the chip still links somewhere useful.
 *
 * @param int  $item_id Rental item id.
 * @param bool $echo    Print (default) or return the markup.
 * @return string
 */
function rbfw_item_category_chips( $item_id = 0, $echo = true ) {
	$item_id = $item_id ? absint( $item_id ) : get_the_ID();
	$terms   = get_the_terms( $item_id, 'rbfw_item_caregory' );
	$terms   = ( is_array( $terms ) && ! is_wp_error( $terms ) ) ? $terms : array();

	if ( empty( $terms ) ) {
		$names = get_post_meta( $item_id, 'rbfw_categories', true );
		foreach ( (array) $names as $name ) {
			$term = get_term_by( 'name', $name, 'rbfw_item_caregory' );
			if ( $term && ! is_wp_error( $term ) ) {
				$terms[] = $term;
			}
		}
	}
	if ( empty( $terms ) ) {
		return '';
	}

	$out = '<div class="rbfw-item-categories">';
	foreach ( $terms as $term ) {
		$link = get_term_link( $term );
		$out .= sprintf(
			'<a class="rbfw-item-category" href="%s" rel="tag"><i class="fas fa-tag" aria-hidden="true"></i>%s</a>',
			esc_url( is_wp_error( $link ) ? rbfw_item_category_url( $term->slug ) : $link ),
			esc_html( $term->name )
		);
	}
	$out .= '</div>';

	if ( $echo ) {
		echo wp_kses_post( $out );
	}

	return $out;
}

/**
 * A category listing URL that works regardless of permalink settings.
 *
 * The taxonomy is public with a `rbfw_caregory` rewrite slug, but its rules are only present
 * after a flush (see rbfw_maybe_flush_category_rewrites), so the query-var form is the
 * dependable fallback.
 *
 * @param string $slug Category term slug.
 * @return string
 */
function rbfw_item_category_url( $slug ) {
	return add_query_arg( 'rbfw_item_caregory', sanitize_title( $slug ), home_url( '/' ) );
}

/**
 * Register the category rewrite rules once.
 *
 * `/rbfw_caregory/<slug>/` returned 404 on existing sites: the taxonomy is registered with a
 * rewrite slug, but nothing ever flushed the rules after it was added, so only the
 * `?rbfw_item_caregory=<slug>` form resolved. Flushing is expensive, hence the version guard.
 *
 * @return void
 */
function rbfw_maybe_flush_category_rewrites() {
	if ( get_option( 'rbfw_category_rewrite_version' ) === '1' ) {
		return;
	}
	flush_rewrite_rules( false );
	update_option( 'rbfw_category_rewrite_version', '1' );
}
add_action( 'admin_init', 'rbfw_maybe_flush_category_rewrites', 99 );

/**
 * Total tax on a WooCommerce order, read through the order API.
 *
 * This was `get_post_meta( $order_id, '_order_tax' )` everywhere, which returns NOTHING once
 * High-Performance Order Storage is on (orders live in their own tables, not postmeta) — and
 * HPOS is the default for new WooCommerce installs. That is why the booking record's
 * rbfw_order_tax meta was never written, and why the PDF's tax row, the booking detail's Tax
 * field and the e-mail totals were all blank however the rental was taxed. `_order_tax` also
 * only ever held the line-item tax, never shipping tax.
 *
 * @param int $wc_order_id WooCommerce order id.
 * @return float
 */
function rbfw_wc_order_tax_total( $wc_order_id ) {
	$wc_order_id = absint( $wc_order_id );
	if ( ! $wc_order_id || ! function_exists( 'wc_get_order' ) ) {
		return 0.0;
	}

	$order = wc_get_order( $wc_order_id );
	if ( $order instanceof WC_Order || $order instanceof WC_Abstract_Order ) {
		return (float) $order->get_total_tax();
	}

	// Legacy fallback for a stored id whose order object can no longer be loaded.
	$legacy = get_post_meta( $wc_order_id, '_order_tax', true );

	return '' !== $legacy ? (float) $legacy : 0.0;
}

/**
 * The tax note printed beside a booking's total on the thank-you page, in e-mails and in the
 * booking detail — e.g. "(incl. ৳9.09 Tax)".
 *
 * Reads the figure recorded on the booking (rbfw_order_tax), so every document quotes the same
 * amount the customer was actually charged rather than re-deriving it from live rates.
 *
 * Deliberately accepts EITHER id: the callers are split between the booking record (thank-you
 * page, booking detail) and the linked WooCommerce order (Pro's e-mail and calendar popup read
 * rbfw_link_order_id), and an id-specific helper would have silently returned nothing for half
 * of them.
 *
 * @param int $id Booking record post id, or the linked WooCommerce order id.
 * @return string Empty when there is no tax to report.
 */
function rbfw_booking_tax_note( $id ) {
	$id  = absint( $id );
	$tax = (float) get_post_meta( $id, 'rbfw_order_tax', true );

	// Not a booking record (or not recorded yet) — ask WooCommerce directly.
	if ( $tax <= 0 ) {
		$tax = rbfw_wc_order_tax_total( $id );
	}
	if ( $tax <= 0 ) {
		return '';
	}

	$label = __( 'Tax', 'booking-and-rental-manager-for-woocommerce' );
	if ( function_exists( 'rbfw_get_option' ) ) {
		$custom = rbfw_get_option( 'rbfw_text_order_tax', 'rbfw_basic_translation_settings' );
		if ( ! empty( $custom ) ) {
			$label = $custom;
		}
	}

	/* translators: 1: tax amount, 2: tax label */
	return sprintf(
		__( '(incl. %1$s %2$s)', 'booking-and-rental-manager-for-woocommerce' ),
		class_exists( 'RBFW_Coupon_Engine' ) ? RBFW_Coupon_Engine::price_text( $tax ) : wp_strip_all_tags( wc_price( $tax ) ),
		$label
	);
}

/** 10.0000 -> "10", 8.5000 -> "8.5". Keeps the tax label readable. */
function rbfw_trim_zeros_number( $number ) {
	return rtrim( rtrim( number_format( (float) $number, 4, '.', '' ), '0' ), '.' );
}

/** Calculate a deposit for the rental subtotal and the booked unit count. */
function rbfw_security_deposit( $post_id, $sub_total_price, $quantity = 1 ) {
		$security_deposit_amount      = 0;
		$security_deposit_desc        = 0;
		$rbfw_enable_security_deposit = get_post_meta( $post_id, 'rbfw_enable_security_deposit', true ) ? get_post_meta( $post_id, 'rbfw_enable_security_deposit', true ) : 'no';
		if ( $rbfw_enable_security_deposit == 'yes' ) {
			$rbfw_security_deposit_type   = get_post_meta( $post_id, 'rbfw_security_deposit_type', true ) ? get_post_meta( $post_id, 'rbfw_security_deposit_type', true ) : 'percentage';
			$rbfw_security_deposit_amount = get_post_meta( $post_id, 'rbfw_security_deposit_amount', true ) ? get_post_meta( $post_id, 'rbfw_security_deposit_amount', true ) : '0';
			if ( $rbfw_security_deposit_type == 'percentage' ) {
				$security_deposit_amount = $rbfw_security_deposit_amount * $sub_total_price / 100;
				$security_deposit_desc   = wc_price( $security_deposit_amount );
			} else {
				$per_quantity = 'yes' === get_post_meta( $post_id, 'rbfw_security_deposit_per_quantity', true );
				$security_deposit_amount = max( 0, (float) $rbfw_security_deposit_amount ) * ( $per_quantity ? max( 0, (int) $quantity ) : 1 );
				$security_deposit_desc   = wc_price( $security_deposit_amount );
			}
		}

		/**
		 * Filters the calculated security-deposit charge.
		 *
		 * The PRO deposit manager uses this seam to keep an included deposit visible as
		 * a liability without adding it to the payable rental total. With no add-on the
		 * returned values are unchanged, preserving the historical core behaviour.
		 *
		 * @param array $deposit {
		 *     @type float  $security_deposit_amount Calculated amount added to the total.
		 *     @type string $security_deposit_desc   Formatted amount.
		 * }
		 * @param int   $post_id        Rental item ID.
		 * @param float $sub_total_price Rental subtotal used for percentage deposits.
		 */
		return apply_filters(
			'rbfw_security_deposit',
			array(
				'security_deposit_amount' => $security_deposit_amount,
				'security_deposit_desc'   => $security_deposit_desc,
			),
			(int) $post_id,
			(float) $sub_total_price
		);
    }

	/****************************************************
	 * Booking statuses
	 *
	 * A rental has two independent lifecycles: the money (a WooCommerce order)
	 * and the physical item (out with the customer, or back on the rack).
	 * WooCommerce can only express the first, so the plugin stores the second on
	 * the booking itself as rbfw_order_status. The helpers below are the single
	 * source of truth for that combined status set, so every screen that offers
	 * or renders a booking status stays consistent.
	 ****************************************************/

	/**
	 * Booking statuses that exist only inside the plugin.
	 *
	 * Picked and Returned are deliberately NOT registered as WooCommerce order
	 * statuses — they describe where the goods are, not what was paid. Any screen
	 * that builds a status list from wc_get_order_statuses() alone will therefore
	 * omit them and leave the rental half of the workflow unreachable.
	 *
	 * @return array<string,string> Status slug => translated label.
	 */
	function rbfw_get_rental_only_statuses() {
		return apply_filters(
			'rbfw_rental_only_statuses',
			array(
				'picked'   => esc_html__( 'Picked', 'booking-and-rental-manager-for-woocommerce' ),
				'returned' => esc_html__( 'Returned', 'booking-and-rental-manager-for-woocommerce' ),
			)
		);
	}

	/**
	 * Every status an admin may assign to a booking: WooCommerce's own plus the
	 * rental-only ones.
	 *
	 * @return array<string,string> Slug (no wc- prefix) => translated label.
	 */
	function rbfw_get_booking_status_choices() {
		$choices = array();
		if ( function_exists( 'wc_get_order_statuses' ) ) {
			foreach ( wc_get_order_statuses() as $key => $label ) {
				$choices[ str_replace( 'wc-', '', $key ) ] = $label;
			}
		}

		return array_merge( $choices, rbfw_get_rental_only_statuses() );
	}

	/**
	 * The WooCommerce order status a booking status maps onto.
	 *
	 * A rental-only status still sits on top of a real order: the goods being out
	 * means the order is Processing, and a completed rental means Completed. Both
	 * the booking detail screen and the Order List use this so either entry point
	 * moves the WooCommerce order the same way.
	 *
	 * @param string $status Booking status slug.
	 * @return string WooCommerce status slug (no wc- prefix).
	 */
	function rbfw_map_booking_status_to_wc( $status ) {
		$map = apply_filters(
			'rbfw_booking_status_wc_map',
			array(
				'picked'   => 'processing',
				'returned' => 'completed',
			)
		);

		return isset( $map[ $status ] ) ? $map[ $status ] : $status;
	}

	/**
	 * Human-readable label for a booking status, with a prettified-slug fallback
	 * so an unknown or legacy value still renders sensibly.
	 *
	 * @param string $status Booking status slug.
	 * @return string
	 */
	function rbfw_get_booking_status_label( $status ) {
		$choices = rbfw_get_booking_status_choices();

		return isset( $choices[ $status ] ) ? $choices[ $status ] : ucfirst( str_replace( '-', ' ', (string) $status ) );
	}

	/**
	 * The status to display for a booking row.
	 *
	 * The WooCommerce order stays authoritative for payment state, but it cannot
	 * represent Picked/Returned — a returned booking rides on a Completed order,
	 * making it indistinguishable from one that never came back. When the booking
	 * carries a rental-only status that is the more specific truth, so it wins;
	 * otherwise the WooCommerce status is shown unchanged.
	 *
	 * @param int    $booking_id rbfw_order post id.
	 * @param string $wc_status  Status of the linked WooCommerce order.
	 * @return string
	 */
	function rbfw_get_booking_display_status( $booking_id, $wc_status = '' ) {
		$booking_status = get_post_meta( $booking_id, 'rbfw_order_status', true );

		if ( $booking_status && array_key_exists( $booking_status, rbfw_get_rental_only_statuses() ) ) {
			return $booking_status;
		}

		return $wc_status;
	}

	/**
	 * Get unique categories from post meta with key 'rbfw_categories' using WP_Query.
	 *
	 * @return array|false Array of unique categories or false on failure.
	 */



function get_rbfw_post_categories_from_meta() {

    $args = [
        'post_type'      => 'rbfw_item',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'meta_query'     => [
            [
                'key'     => 'rbfw_categories',
                'compare' => 'EXISTS',
            ]
        ]
    ];

    $query = new WP_Query($args);

    if (!$query->have_posts()) {
        return [];
    }

    $output = [];

    foreach ($query->posts as $post_id) {

        // Get the meta value. Older data may be saved as an array or a comma separated string.
        $value = get_post_meta($post_id, 'rbfw_categories', true);

        if ( is_array( $value ) ) {
            $value = implode( ',', array_filter( $value ) );
        }

        if ( ! empty( $value ) && is_string( $value ) ) {
            // Convert comma separated string to array
            $items = array_map('trim', explode(',', $value));

            // Merge into main list
            $output = array_merge($output, $items);
        }
    }

    // Remove duplicates, empty values and reindex
    $output = array_values(array_unique(array_filter($output)));

    return $output;
}

/**
 * Build a precise meta_query OR clause that matches a single rbfw_categories
 * value across every storage format the meta has historically used: a
 * serialized array (a:1:{i:0;s:8:"Stroller";}), a single plain string
 * ("Stroller"), or a comma separated string ("Stroller,Car seats").
 *
 * This mirrors get_rbfw_post_categories_from_meta() so the search matches
 * exactly what the sidebar lists, while staying precise enough not to
 * over-match similar names (selecting "Stroller" must not match
 * "Light Strollers", "Compact Strollers", etc.).
 *
 * @param string $category_name Category name to match.
 * @return array Meta query OR clause, or empty array when the name is blank.
 */
function rbfw_build_category_meta_clause( $category_name ) {
	$category_name = sanitize_text_field( $category_name );
	if ( '' === $category_name ) {
		return array();
	}
	$len = strlen( $category_name );

	return array(
		'relation' => 'OR',
		// Serialized array storage, e.g. a:1:{i:0;s:8:"Stroller";}
		array(
			'key'     => 'rbfw_categories',
			'value'   => 's:' . $len . ':"' . $category_name . '";',
			'compare' => 'LIKE',
		),
		// Single plain string storage, e.g. "Stroller".
		array(
			'key'     => 'rbfw_categories',
			'value'   => $category_name,
			'compare' => '=',
		),
		// Comma separated, this item first: "Stroller,..." / "Stroller, ...".
		array(
			'key'     => 'rbfw_categories',
			'value'   => $category_name . ',',
			'compare' => 'LIKE',
		),
		// Comma separated, this item after another, no space: "...,Stroller".
		array(
			'key'     => 'rbfw_categories',
			'value'   => ',' . $category_name,
			'compare' => 'LIKE',
		),
		// Comma separated, this item after another, with space: "..., Stroller".
		array(
			'key'     => 'rbfw_categories',
			'value'   => ', ' . $category_name,
			'compare' => 'LIKE',
		),
	);
}

/**
 * Build a SINGLE flat meta_query OR group matching any of the supplied
 * category names against the rbfw_categories meta.
 *
 * PERF / 504 FIX: rbfw_build_category_meta_clause() returns a nested OR group
 * per category. WP_Meta_Query only reuses a wp_postmeta JOIN between clauses
 * that share the SAME immediate parent, so adding one nested group per selected
 * category forced a separate self-JOIN on wp_postmeta for every category. With
 * several categories selected (and leading-wildcard LIKEs that cannot use an
 * index) the resulting multi-JOIN query was slow enough to exceed the
 * nginx/php-fpm timeout, surfacing as a "504 Gateway Time-out" in the Elementor
 * editor and on the front end.
 *
 * Flattening every leaf condition into one OR group that all share the
 * rbfw_categories key lets WP_Meta_Query collapse them onto a single JOIN,
 * regardless of how many categories are selected, while preserving the exact
 * same matching (an item is shown when it belongs to ANY selected category).
 *
 * @param array|string $category_names One or more category display names.
 * @return array Flat meta_query OR group, or array() when nothing is usable.
 */
function rbfw_build_categories_meta_clause( $category_names ) {
	if ( ! is_array( $category_names ) ) {
		$category_names = ( '' === $category_names || null === $category_names ) ? array() : array( $category_names );
	}

	$group = array( 'relation' => 'OR' );

	foreach ( $category_names as $category_name ) {
		$clause = rbfw_build_category_meta_clause( $category_name );
		if ( empty( $clause ) ) {
			continue;
		}
		// Merge the per-category leaf conditions up into the single flat OR
		// group (dropping the nested 'relation' key) so every leaf shares one
		// JOIN alias instead of forcing a JOIN per category.
		foreach ( $clause as $clause_key => $leaf ) {
			if ( 'relation' === $clause_key || ! is_array( $leaf ) ) {
				continue;
			}
			$group[] = $leaf;
		}
	}

	// Only return a usable group when at least one leaf was added.
	return ( count( $group ) > 1 ) ? $group : array();
}




	function get_rbfw_post_features_from_meta() {
		$args  = array(
			'post_type'      => 'any',
			// Reachable from a public AJAX endpoint; without this, drafts and
			// pending items contribute filter values (see WP_ADMIN note above).
			'post_status'    => 'publish',
			'meta_key'       => 'rbfw_feature_category',
			'meta_compare'   => 'EXISTS',
			'posts_per_page' => - 1,
			'orderby'        => 'meta_id',
			'order'          => 'DESC',
		);
		$query = new WP_Query( $args );
		if ( ! $query->have_posts() ) {
			return false;
		}
		$all_categories = [];
		while ( $query->have_posts() ) {
			$query->the_post();
			$meta_value = get_post_meta( get_the_ID(), 'rbfw_feature_category', true );
			$meta_value = rbfw_safe_unserialize( $meta_value );
			if ( is_array( $meta_value ) && count( $meta_value ) > 0 ) {
				$all_categories = array_merge( $all_categories, $meta_value );
			}
		}
		wp_reset_postdata();
		$all_feature = [];
		foreach ( $all_categories as $features ) {
			if ( is_array( $features ) ) {
				foreach ( $features['cat_features'] as $feature ) {
					$all_feature[] = array(
						'icon'  => $feature['icon'],
						'title' => $feature['title'],
					);
				}
			}
		}
		$serialized_features        = array_map( function ( $feature ) {
			return serialize( $feature['icon'] . $feature['title'] );
		}, $all_feature );
		$unique_serialized_features = array_unique( $serialized_features );
		$unique_features            = array_intersect_key( $all_feature, $unique_serialized_features );
		$unique_features            = array_values( $unique_features );

		return $unique_features;
	}
	/**
	 * Get location data from wp_postmeta table using meta_key 'rbfw_pickup_data'.
	 *
	 * @return array|false Array of location data or false on failure.
	 */
	function get_rbfw_item_type_wp_query() {
		/**
		 * Only surface rent types that belong to the site's own published rent
		 * items. Querying 'any' post type pulled in rbfw_item_type meta left on
		 * products / other post types (e.g. an unused "Bike car multiple day"),
		 * showing filter options that match nothing in the rbfw_item results.
		 */
		$args  = array(
			'post_type'      => 'rbfw_item',
			'post_status'    => 'publish',
			'meta_key'       => 'rbfw_item_type',
			'meta_compare'   => 'EXISTS',
			'orderby'        => 'meta_id',
			'order'          => 'DESC',
			'posts_per_page' => - 1,
		);
		$query = new WP_Query( $args );
		if ( ! $query->have_posts() ) {
			return false;
		}
		$item_types = [];
		while ( $query->have_posts() ) {
			$query->the_post();
			$item_type = get_post_meta( get_the_ID(), 'rbfw_item_type', true );
			if ( ! empty( $item_type ) ) {
				if ( $item_type === 'bike_car_sd' ) {
					$item_type_val = 'Bike car single day';
				} elseif ( $item_type === 'bike_car_md' ) {
					$item_type_val = 'Bike car multiple day';
				} else {
					$item_type_val = ucfirst( $item_type );
				}
				$item_types[ $item_type ] = $item_type_val;
			}
		}
		wp_reset_postdata();

		return array_unique( $item_types );
	}
	function get_rbfw_pickup_data_wp_query() {
		$args  = array(
			'post_type'      => 'any',
			// Reachable from a public AJAX endpoint; keep unpublished items out.
			'post_status'    => 'publish',
			'meta_key'       => 'rbfw_pickup_data',
			'meta_compare'   => 'EXISTS',
			'orderby'        => 'meta_id',
			'order'          => 'DESC',
			'posts_per_page' => - 1,
		);
		$query = new WP_Query( $args );
		if ( ! $query->have_posts() ) {
			return false;
		}
		$locations = [];
		while ( $query->have_posts() ) {
			$query->the_post();
			$pickup_data = get_post_meta( get_the_ID(), 'rbfw_pickup_data', true );
			$pickup_data = rbfw_safe_unserialize( $pickup_data );
			if ( ! empty( $pickup_data ) ) {
				$locations[] = $pickup_data;
			}
		}
		wp_reset_postdata();
		$all_locations = [];
		if ( count( $locations ) > 0 ) {
			foreach ( $locations as $locations_group ) {
				foreach ( $locations_group as $location ) {
					if ( ! empty( $location['loc_pickup_name'] ) ) {
						$all_locations[ $location['loc_pickup_name'] ] = ucfirst( $location['loc_pickup_name'] );
					}
				}
			}
			$all_locations = array_unique( $all_locations );
		}

		return $all_locations;
	}
	function rbfw_get_dropdown_new( $name, $saved_value, $class, $dropdown_for, $title_override = '' ) {
		$term_map = array();
		if ( $dropdown_for === 'category' ) {
			$title        = esc_html__( 'Rental Type', 'booking-and-rental-manager-for-woocommerce' );
			$category_arr = get_rbfw_post_categories_from_meta();
			// Map each stored ( name-based ) category to its taxonomy term's exact
			// casing, so an item saved as "rental" still displays as the "Rental"
			// rent-type name. Keyed by lowercased name for a case-insensitive match.
			$terms = get_terms( array( 'taxonomy' => 'rbfw_item_caregory', 'hide_empty' => false ) );
			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $rbfw_term ) {
					$term_map[ strtolower( $rbfw_term->name ) ] = $rbfw_term->name;
				}
			}
		} elseif ( $dropdown_for === 'location' ) {
			$title        = esc_html__( 'Pickup Location', 'booking-and-rental-manager-for-woocommerce' );
			$category_arr = get_rbfw_pickup_data_wp_query();
			// Items store the location slug, so the option values read like
			// "East-bridgford". Show the location's real name; the submitted value
			// is left alone so the search keeps matching.
			$terms = get_terms( array( 'taxonomy' => 'rbfw_item_location', 'hide_empty' => false ) );
			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $rbfw_term ) {
					$term_map[ strtolower( $rbfw_term->slug ) ] = $rbfw_term->name;
					$term_map[ strtolower( $rbfw_term->name ) ] = $rbfw_term->name;
				}
			}
		} else {
			$title        = '';
			$category_arr = [];
		}

		// Placeholder label priority: shortcode attribute > Front-end Display
		// setting ( Global Settings ) > hard-coded default.
		if ( '' !== (string) $title_override ) {
			$title = $title_override;
		} elseif ( function_exists( 'rbfw_fd_opt' ) ) {
			if ( 'category' === $dropdown_for ) {
				$title = rbfw_fd_opt( 'search_type_label' );
			} elseif ( 'location' === $dropdown_for ) {
				$title = rbfw_fd_opt( 'search_location_label' );
			}
		}

		$option = '';

		// Escape name and class attributes
		$option .= "<select name='" . esc_attr( $name ) . "' class='" . esc_attr( $class ) . "'>";
		$option .= "<option value=''>" . esc_html( $title ) . "</option>";

		if ( is_array( $category_arr ) && count( $category_arr ) > 0 ) {
			foreach ( $category_arr as $key => $value ) {
				// Display the taxonomy term's proper casing when we have a match; the
				// submitted value stays the stored string so the search still matches.
				$label         = isset( $term_map[ strtolower( (string) $value ) ] ) ? $term_map[ strtolower( (string) $value ) ] : $value;
				$selected_text = ( ! empty( $saved_value ) && $saved_value == $value ) ? 'selected' : '';
				$option        .= "<option value='" . esc_attr( $value ) . "' $selected_text>" . esc_html( $label ) . "</option>";
			}
		}

		$option .= "</select>";

		// Use wp_kses to filter the HTML and ensure it adheres to allowed HTML rules
		echo wp_kses( $option, rbfw_allowed_html() );
	}
	
	function rbfw_time_slot_select( $date_type, $iidex, $selected_time ) {
		$rbfw_time_slots = ! empty( get_option( 'rbfw_time_slots' ) ) ? get_option( 'rbfw_time_slots' ) : [];
		global $RBFW_Timeslots_Page;
		$rbfw_time_slots = $RBFW_Timeslots_Page->rbfw_format_time_slot( $rbfw_time_slots );
		asort( $rbfw_time_slots );
		?>
        <div id="field-wrapper-rdfw_available_time" class="">
            <select class="medium" name="rbfw_bike_car_sd_data[<?php echo esc_attr( $iidex ) ?>][<?php echo esc_attr( $date_type ) ?>]" id="rdfw_available_time" tabindex="-1" class="" aria-hidden="true">
                <option value="">Select Time</option>
				<?php foreach ( $rbfw_time_slots as $key => $value ): ?>
                    <option <?php echo esc_attr( gmdate( 'H:i', strtotime( $value ) ) == $selected_time ) ? 'selected' : '' ?> value="<?php echo esc_attr( gmdate( 'H:i', strtotime( $value ) ) ); ?>"> <?php echo esc_html( gmdate( 'H:i', strtotime( $value ) ) ); ?> </option>
				<?php endforeach; ?>
            </select>
        </div>
		<?php
	}
	add_action( 'admin_init', 'rbfw_get_dummy_wc_products', 10 );
	function rbfw_get_dummy_wc_products() {
		$imported = get_option( 'rbfw_sample_rent_items' ) ? get_option( 'rbfw_sample_rent_items' ) : '';
		if ( $imported == 'imported' ) {
			$rbfw_hide_dummy_wc = get_option( 'rbfw_hide_dummy_wc' ) ? get_option( 'rbfw_hide_dummy_wc' ) : 'no';
			if ( $rbfw_hide_dummy_wc == 'no' ) {
				$args = array(
					'post_type'      => 'product',
					'posts_per_page' => - 1,
					'meta_query'     => array(
						'relation' => 'AND',
						array(
							array(
								'key' => 'link_rbfw_id'
							)
						)
					)
				);
				$loop = new WP_Query( $args );
				foreach ( $loop->posts as $product ) {
					rbfw_hide_product_from_catalog( $product->ID );
				}
				update_option( 'rbfw_hide_dummy_wc', 'yes' );
			}
		}
	}
	function rbfw_hide_product_from_catalog( $product_id ) {
		// Get the product object
		$product = wc_get_product( $product_id );
		if ( $product ) {
			// Set the catalog visibility to 'hidden'
			$product->set_catalog_visibility( 'hidden' );
			// Save the product
			$product->save();
		}
	}

function rbfw_array_strip( $array_or_string ) {
    if ( is_string( $array_or_string ) ) {
        $array_or_string = sanitize_text_field( $array_or_string );
    } elseif ( is_array( $array_or_string ) ) {
        foreach ( $array_or_string as $key => &$value ) {
            if ( is_array( $value ) ) {
                $value = rbfw_array_strip( $value );
            } else {
                $value = sanitize_text_field( $value );
            }
        }
    }

    return $array_or_string;
}


function sanitize_post_array($data, $rules) {
    $sanitized_data = [];

    foreach ($data as $key => $value) {
        if (is_array($value)) {
            // Recursively sanitize nested arrays
            $sanitized_data[$key] = sanitize_post_array(
                $value,
                isset($rules[$key]) ? $rules[$key] : []
            );
        } else {
            // Apply sanitization rule if defined
            if (isset($rules[$key]) && is_callable($rules[$key])) {
                $sanitized_data[$key] = call_user_func($rules[$key], $value);
            } else {
                // Default: sanitize as text
                $sanitized_data[$key] = sanitize_text_field($value);
            }
        }
    }

    return $sanitized_data;
}

function numberToOrdinal($number) {
    $ends = ['th','st','nd','rd','th','th','th','th','th','th'];
    if ((($number % 100) >= 11) && (($number % 100) <= 13))
        return $number . 'th';
    else
        return $number . $ends[$number % 10];
}

if (!function_exists('rbfw_day_row_md')) {
    function rbfw_day_row_md( $day_name, $day_slug ) {
        $hourly_rate   = get_post_meta( get_the_id(), 'rbfw_' . $day_slug . '_hourly_rate', true ) ? get_post_meta( get_the_id(), 'rbfw_' . $day_slug . '_hourly_rate', true ) : '';
        $daily_rate    = get_post_meta( get_the_id(), 'rbfw_' . $day_slug . '_daily_rate', true ) ? get_post_meta( get_the_id(), 'rbfw_' . $day_slug . '_daily_rate', true ) : '';
        $half_day_rate = get_post_meta( get_the_id(), 'rbfw_' . $day_slug . '_half_day_rate', true ) ? get_post_meta( get_the_id(), 'rbfw_' . $day_slug . '_half_day_rate', true ) : '';
        $enable        = !empty(get_post_meta( get_the_id(), 'rbfw_enable_' . $day_slug . '_day', true )) ? get_post_meta( get_the_id(), 'rbfw_enable_' . $day_slug . '_day', true ) : '';
        return array('enable'=>$enable,'day_name'=>$day_name,'daily_rate'=>$daily_rate,'hourly_rate'=>$hourly_rate,'half_day_rate'=>$half_day_rate);
    }
}



/** Return the lowest configured rate, preferring the requested listing duration. */
function findMinimumPrice( $items, $pricing_display_for_listing = '' ) {
    $result = array( 'item_name' => null, 'price_type' => null, 'price' => 0.0 );
    $price_types = array( 'hourly_price', 'daily_price', 'weekly_price', 'monthly_price' );
    $preferred = $pricing_display_for_listing . '_price';
    $passes = in_array( $preferred, $price_types, true ) ? array( array( $preferred ), $price_types ) : array( $price_types );

    foreach ( $passes as $types ) {
        foreach ( (array) $items as $item ) {
            foreach ( $types as $type ) {
                // An explicit zero is a valid price; a blank or invalid value is not.
                if ( ! is_array( $item ) || ! isset( $item[ $type ] ) || ! is_numeric( $item[ $type ] ) ) {
                    continue;
                }
                $price = (float) $item[ $type ];
                if ( ! is_finite( $price ) || $price < 0 ) {
                    continue;
                }
                if ( null === $result['price_type'] || $price < $result['price'] ) {
                    $result = array(
                        'item_name'  => isset( $item['item_name'] ) ? $item['item_name'] : null,
                        'price_type' => $type,
                        'price'      => $price,
                    );
                }
            }
        }
        if ( null !== $result['price_type'] ) {
            break;
        }
    }

    return $result;
}


/**
 * Lowest bookable price for one item, for listing and search cards.
 *
 * Listing surfaces must never fall back to `rbfw_daily_rate` for item types that
 * do not price by a daily rate: the Pricing screen seeds that meta with a
 * placeholder value (10) on every new item, so an Appointment or Single-day
 * service — priced per rental option — would advertise "10.00 per day" while
 * its real price starts at its cheapest rental option. Each type therefore
 * reads the meta its own booking engine charges from.
 *
 * @param int   $post_id Item ID. Defaults to the current post.
 * @param array $args    {
 *     Optional. Listing preferences.
 *
 *     @type string $display Rate the listing prefers: hourly|daily|weekly|monthly.
 *                          Defaults to the "Pricing display for listing" setting.
 * }
 *
 * @return array{price: float, label: string, source: string} A 0 price means
 *                                                           there is nothing to show.
 */
function rbfw_get_item_starting_price( $post_id = 0, $args = array() ) {
	$post_id         = $post_id ? absint( $post_id ) : absint( get_the_ID() );
	$default_display = function_exists( 'rbfw_get_option' )
		? rbfw_get_option( 'pricing_display_for_listing', 'rbfw_basic_gen_settings' )
		: 'daily';
	$args            = wp_parse_args( $args, array( 'display' => $default_display ) );
	$display         = in_array( $args['display'], array( 'hourly', 'daily', 'weekly', 'monthly' ), true )
		? $args['display']
		: 'daily';

	$result = array(
		'price'  => 0.0,
		'label'  => '',
		'source' => '',
	);

	if ( ! $post_id ) {
		return $result;
	}

	$rate_labels    = array(
		'hourly'  => __( 'per hour', 'booking-and-rental-manager-for-woocommerce' ),
		'daily'   => __( 'per day', 'booking-and-rental-manager-for-woocommerce' ),
		'weekly'  => __( 'per week', 'booking-and-rental-manager-for-woocommerce' ),
		'monthly' => __( 'per month', 'booking-and-rental-manager-for-woocommerce' ),
	);
	$starting_label = __( 'starting price', 'booking-and-rental-manager-for-woocommerce' );
	$item_type      = get_post_meta( $post_id, 'rbfw_item_type', true );

	if ( 'resort' === $item_type ) {
		/*
		 * Rooms are priced day-long or day-night; a stay starts at the cheapest
		 * rate of the cheapest room.
		 */
		$room_prices = array();
		$rooms       = get_post_meta( $post_id, 'rbfw_resort_room_data', true );
		if ( is_array( $rooms ) ) {
			foreach ( $rooms as $room ) {
				if ( ! is_array( $room ) ) {
					continue;
				}
				foreach ( array( 'rbfw_room_daylong_rate', 'rbfw_room_daynight_rate' ) as $rate_key ) {
					if ( isset( $room[ $rate_key ] ) && is_numeric( $room[ $rate_key ] ) && (float) $room[ $rate_key ] > 0 ) {
						$room_prices[] = (float) $room[ $rate_key ];
					}
				}
			}
		}
		if ( $room_prices ) {
			$result = array(
				'price'  => min( $room_prices ),
				'label'  => $starting_label,
				'source' => 'resort_rooms',
			);
		}
	} elseif ( 'multiple_items' === $item_type ) {
		$bundle = get_post_meta( $post_id, 'multiple_items_info', true );
		$bundle = is_array( $bundle ) ? $bundle : array();
		if ( $bundle && function_exists( 'findMinimumPrice' ) ) {
			$cheapest = findMinimumPrice( $bundle, $display );
			if ( ! empty( $cheapest['price'] ) ) {
				$price_type = isset( $cheapest['price_type'] ) ? str_replace( '_price', '', $cheapest['price_type'] ) : '';
				$result     = array(
					'price'  => (float) $cheapest['price'],
					'label'  => isset( $rate_labels[ $price_type ] ) ? $rate_labels[ $price_type ] : $starting_label,
					'source' => 'bundle_items',
				);
			}
		}
	} elseif ( 'bike_car_sd' === $item_type || 'appointment' === $item_type ) {
		$result = rbfw_get_rental_option_starting_price( $post_id, $starting_label );
	} else {
		/*
		 * Multi-day types (bike_car_md / equipment / dress / others) and items with
		 * a legacy or empty type: build the rates the booking form would charge,
		 * then take the preferred listing duration that is switched on.
		 */
		$time_picker = 'yes' === get_post_meta( $post_id, 'rbfw_enable_time_picker', true );
		$rates       = array(
			'hourly'  => (float) get_post_meta( $post_id, 'rbfw_hourly_rate', true ),
			'daily'   => (float) get_post_meta( $post_id, 'rbfw_daily_rate', true ),
			'weekly'  => (float) get_post_meta( $post_id, 'rbfw_weekly_rate', true ),
			'monthly' => (float) get_post_meta( $post_id, 'rbfw_monthly_rate', true ),
		);
		$daily_on    = get_post_meta( $post_id, 'rbfw_enable_daily_rate', true );
		$enabled     = array(
			// Hourly rates only ever apply while the time picker is on.
			'hourly'  => 'yes' === get_post_meta( $post_id, 'rbfw_enable_hourly_rate', true ) && $time_picker,
			// Daily is the multi-day default, so an unset toggle counts as on.
			'daily'   => 'no' !== ( $daily_on ? $daily_on : 'yes' ),
			'weekly'  => 'yes' === get_post_meta( $post_id, 'rbfw_enable_weekly_rate', true ),
			'monthly' => 'yes' === get_post_meta( $post_id, 'rbfw_enable_monthly_rate', true ),
		);

		// Day-wise prices replace the matching rate for today; an active season
		// then replaces both — the same order the booking form prices a date.
		if ( 'yes' === get_post_meta( $post_id, 'rbfw_enable_daywise_price', true ) ) {
			$day_slugs = array(
				'Sun' => 'sun',
				'Mon' => 'mon',
				'Tue' => 'tue',
				'Wed' => 'wed',
				'Thu' => 'thu',
				'Fri' => 'fri',
				'Sat' => 'sat',
			);
			$today     = gmdate( 'D' );
			if ( isset( $day_slugs[ $today ] ) ) {
				$day_slug = $day_slugs[ $today ];
				$day_on   = get_post_meta( $post_id, 'rbfw_enable_' . $day_slug . '_day', true );
				$day_on   = ( 'yes' === $day_on || 'no' === $day_on ) ? $day_on : 'yes';
				if ( 'yes' === $day_on ) {
					foreach ( array( 'hourly', 'daily' ) as $rate_type ) {
						$day_rate = (float) get_post_meta( $post_id, 'rbfw_' . $day_slug . '_' . $rate_type . '_rate', true );
						if ( $day_rate > 0 ) {
							$rates[ $rate_type ] = $day_rate;
						}
					}
				}
			}
		}
		$seasonal = get_post_meta( $post_id, 'rbfw_seasonal_prices', true );
		if ( is_array( $seasonal ) && $seasonal ) {
			$today_ts = strtotime( gmdate( 'Y-m-d' ) );
			foreach ( $seasonal as $season ) {
				if ( ! is_array( $season ) || empty( $season['rbfw_sp_start_date'] ) || empty( $season['rbfw_sp_end_date'] ) ) {
					continue;
				}
				$season_start = strtotime( $season['rbfw_sp_start_date'] );
				$season_end   = strtotime( $season['rbfw_sp_end_date'] );
				if ( ! $season_start || ! $season_end || $today_ts < $season_start || $today_ts > $season_end ) {
					continue;
				}
				$season_hourly = isset( $season['rbfw_sp_price_h'] ) ? (float) $season['rbfw_sp_price_h'] : 0;
				$season_daily  = isset( $season['rbfw_sp_price_d'] ) ? (float) $season['rbfw_sp_price_d'] : 0;
				if ( $season_hourly > 0 ) {
					$rates['hourly'] = $season_hourly;
				}
				if ( $season_daily > 0 ) {
					$rates['daily'] = $season_daily;
				}
			}
		}

		// Preferred duration first, then any rate the item can be booked at, so a
		// card never ends up blank just because the display preference is off.
		$rate_order = array( $display );
		foreach ( array( 'daily', 'hourly', 'weekly', 'monthly' ) as $rate_type ) {
			if ( ! in_array( $rate_type, $rate_order, true ) ) {
				$rate_order[] = $rate_type;
			}
		}
		foreach ( $rate_order as $rate_type ) {
			if ( empty( $enabled[ $rate_type ] ) || $rates[ $rate_type ] <= 0 ) {
				continue;
			}
			$result = array(
				'price'  => $rates[ $rate_type ],
				'label'  => $rate_labels[ $rate_type ],
				'source' => 'rate_' . $rate_type,
			);
			break;
		}

		if ( $result['price'] <= 0 ) {
			// A type switched in the editor that kept its rolled-over rental options.
			$result = rbfw_get_rental_option_starting_price( $post_id, $starting_label );
		}

	}

	/**
	 * Filter the price a listing shows for an item.
	 *
	 * @param array $result  price / label / source.
	 * @param int   $post_id Item ID.
	 * @param array $args    Listing arguments.
	 */
	return apply_filters( 'rbfw_item_starting_price', $result, $post_id, $args );
}

/**
 * Cheapest enabled rental option (Single-day / Appointment rows) for an item.
 *
 * @param int    $post_id Item ID.
 * @param string $label   Note shown next to the price.
 *
 * @return array{price: float, label: string, source: string}
 */
function rbfw_get_rental_option_starting_price( $post_id, $label = '' ) {
	$result = array(
		'price'  => 0.0,
		'label'  => $label,
		'source' => '',
	);
	$rows   = get_post_meta( $post_id, 'rbfw_bike_car_sd_data', true );
	$prices = array();
	if ( is_array( $rows ) ) {
		foreach ( $rows as $row ) {
			if ( is_array( $row ) && isset( $row['price'] ) && is_numeric( $row['price'] ) && (float) $row['price'] > 0 ) {
				$prices[] = (float) $row['price'];
			}
		}
	}
	if ( $prices ) {
		$result['price']  = min( $prices );
		$result['source'] = 'rental_options';
	}

	return $result;
}

/**
 * RBFW Reset Orders - AJAX Handler
 * Handles the cancellation of all rental orders for a specific item
 */
add_action( 'wp_ajax_rbfw_cancel_all_orders', 'rbfw_cancel_all_orders_callback' );
function rbfw_cancel_all_orders_callback() {
	// Verify nonce for security
	if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'rbfw_cancel_orders_nonce' ) ) {
		wp_send_json_error( array( 'message' => __( 'Security check failed.', 'booking-and-rental-manager-for-woocommerce' ) ) );
	}

	// Check user capabilities
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'You do not have permission to perform this action.', 'booking-and-rental-manager-for-woocommerce' ) ) );
	}

	$item_id = isset( $_POST['item_id'] ) ? intval( $_POST['item_id'] ) : 0;

	if ( ! $item_id ) {
		wp_send_json_error( array( 'message' => __( 'Invalid item ID.', 'booking-and-rental-manager-for-woocommerce' ) ) );
	}

	// Get all orders for this rental item
	$args = array(
		'post_type' => 'rbfw_order',
		'posts_per_page' => -1,
		'meta_query' => array(
			array(
				'key' => 'rbfw_id',
				'value' => $item_id,
				'compare' => '='
			)
		)
	);

	$orders = get_posts( $args );
	$cancelled_count = 0;
	$error_count = 0;

	foreach ( $orders as $order ) {
		$rbfw_order_id = $order->ID;
		$wc_order_id = get_post_meta( $rbfw_order_id, 'rbfw_order_id', true );

		if ( $wc_order_id ) {
			$wc_order = wc_get_order( $wc_order_id );

			if ( $wc_order && ! in_array( $wc_order->get_status(), array( 'cancelled', 'refunded', 'failed' ) ) ) {
				try {
					// Cancel the WooCommerce order
					$wc_order->update_status( 'cancelled', __( 'Order cancelled via rental reset function.', 'booking-and-rental-manager-for-woocommerce' ) );

					// Update the rental order status
					update_post_meta( $rbfw_order_id, 'rbfw_order_status', 'cancelled' );

					// Restore inventory if needed
					rbfw_restore_inventory_on_cancel( $rbfw_order_id );

					$cancelled_count++;
				} catch ( Exception $e ) {
					$error_count++;
					error_log( 'RBFW Order Cancellation Error: ' . $e->getMessage() );
				}
			}
		}
	}

	if ( $cancelled_count > 0 ) {
		$message = sprintf(
			_n(
				'Successfully cancelled %d order.',
				'Successfully cancelled %d orders.',
				$cancelled_count,
				'booking-and-rental-manager-for-woocommerce'
			),
			$cancelled_count
		);

		if ( $error_count > 0 ) {
			$message .= ' ' . sprintf(
				_n(
					'%d order could not be cancelled.',
					'%d orders could not be cancelled.',
					$error_count,
					'booking-and-rental-manager-for-woocommerce'
				),
				$error_count
			);
		}

		wp_send_json_success( array( 'message' => $message ) );
	} else {
		wp_send_json_error( array( 'message' => __( 'No orders found to cancel or all orders are already cancelled.', 'booking-and-rental-manager-for-woocommerce' ) ) );
	}
}

/**
 * Restore inventory when an order is cancelled
 * 
 * @param int $rbfw_order_id The RBFW order ID
 */
function rbfw_restore_inventory_on_cancel( $rbfw_order_id ) {
	// Get order ticket information
	$ticket_infos = get_post_meta( $rbfw_order_id, 'rbfw_ticket_info', true );
	$ticket_info_array = rbfw_safe_unserialize( $ticket_infos );

	if ( ! empty( $ticket_info_array ) && is_array( $ticket_info_array ) ) {
		foreach ( $ticket_info_array as $ticket_info ) {
			$rbfw_id = isset( $ticket_info['rbfw_id'] ) ? $ticket_info['rbfw_id'] : 0;
			$start_date = isset( $ticket_info['rbfw_start_date'] ) ? $ticket_info['rbfw_start_date'] : '';
			$end_date = isset( $ticket_info['rbfw_end_date'] ) ? $ticket_info['rbfw_end_date'] : '';
			$item_quantity = isset( $ticket_info['rbfw_item_quantity'] ) ? intval( $ticket_info['rbfw_item_quantity'] ) : 1;

			if ( $rbfw_id && $start_date && $end_date ) {
				// Restore inventory for the cancelled booking
				// This hook allows other plugins/themes to handle inventory restoration
				do_action( 'rbfw_restore_inventory_on_cancel', $rbfw_id, $start_date, $end_date, $item_quantity );
			}
		}
	}
}
/**
 * Display pricing information header
 */

/**
 * Enqueue admin assets for RBFW reset orders functionality
 */
add_action( 'admin_enqueue_scripts', 'rbfw_enqueue_reset_orders_assets' );
function rbfw_enqueue_reset_orders_assets( $hook ) {
	// Only load on rbfw_item edit pages (classic and modern editor)
	global $post_type;
	$is_classic  = $post_type === 'rbfw_item' && ( $hook === 'post.php' || $hook === 'post-new.php' );
	$is_modern   = $hook === 'rbfw_item_page_rbfw_modern_editor';
	if ( ! $is_classic && ! $is_modern ) {
		return;
	}

	// Enqueue CSS
	wp_enqueue_style(
		'rbfw-reset-orders-css',
		plugin_dir_url( dirname( __FILE__ ) ) . 'assets/admin/css/rbfw-reset-orders.css',
		array(),
		'1.0.0'
	);

	// Enqueue JavaScript
	wp_enqueue_script(
		'rbfw-reset-orders-js',
		plugin_dir_url( dirname( __FILE__ ) ) . 'assets/admin/js/rbfw-reset-orders.js',
		array( 'jquery' ),
		'1.0.0',
		true
	);

	// Localize script with data
	wp_localize_script( 'rbfw-reset-orders-js', 'rbfw_reset_orders', array(
		'ajax_url' => admin_url( 'admin-ajax.php' ),
		'nonce' => wp_create_nonce( 'rbfw_cancel_orders_nonce' ),
		'messages' => array(
			'confirm' => __( 'Are you sure you want to cancel all rental orders for this item? This action cannot be undone.', 'booking-and-rental-manager-for-woocommerce' ),
			'processing' => __( 'Processing...', 'booking-and-rental-manager-for-woocommerce' ),
			'button_text' => __( 'Reset', 'booking-and-rental-manager-for-woocommerce' ),
			'ajax_error' => __( 'An error occurred. Please try again.', 'booking-and-rental-manager-for-woocommerce' ),
			'invalid_item' => __( 'Invalid item ID.', 'booking-and-rental-manager-for-woocommerce' ),
			'unknown_error' => __( 'An unknown error occurred.', 'booking-and-rental-manager-for-woocommerce' )
		)
	) );
}

if ( ! function_exists( 'rbfw_clean_variations_data' ) ) {
	/**
	 * Normalise saved product-variation rows before they are persisted.
	 *
	 * The variations repeater can submit blank or partial rows — an untouched
	 * "add new" row, or a row whose label was cleared. Persisting those leads to
	 * "Undefined array key 'field_label'" notices wherever the data is rendered
	 * later (single-item form, cart, checkout, thank-you page, order meta). This
	 * drops any row without a usable label and strips value entries that have no
	 * name, fixing the problem at the source.
	 *
	 * @param mixed $rows raw (already sanitised) variations data.
	 * @return array cleaned, re-indexed rows.
	 */
	function rbfw_clean_variations_data( $rows ) {
		if ( empty( $rows ) || ! is_array( $rows ) ) {
			return array();
		}
		$clean = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$label = isset( $row['field_label'] ) ? trim( (string) $row['field_label'] ) : '';
			// Keep only value entries that actually carry a name; normalise quantity + price.
			$values = array();
			if ( ! empty( $row['value'] ) && is_array( $row['value'] ) ) {
				foreach ( $row['value'] as $val ) {
					if ( ! is_array( $val ) || ! isset( $val['name'] ) || '' === trim( (string) $val['name'] ) ) {
						continue;
					}
					$clean_val = array( 'name' => trim( (string) $val['name'] ) );
					// Only store quantity when set; absence = unlimited/unconfigured (kept intentionally).
					if ( isset( $val['quantity'] ) && '' !== trim( (string) $val['quantity'] ) ) {
						$clean_val['quantity'] = (string) max( 0, (int) $val['quantity'] );
					}
					// Optional per-unit surcharge price; only store when a value is provided.
					if ( isset( $val['price'] ) && '' !== trim( (string) $val['price'] ) ) {
						$price               = function_exists( 'wc_format_decimal' ) ? wc_format_decimal( $val['price'] ) : (string) (float) $val['price'];
						$clean_val['price']  = ( '' === $price ) ? '' : (string) max( 0, (float) $price );
					}
					/* Per-duration surcharges (rbfw_get_variation_price_options()): one
					   optional price per rent type / rate type. Empty inputs are dropped
					   rather than stored as 0, so "no price for this duration" stays
					   distinguishable from "free for this duration". */
					if ( ! empty( $val['prices'] ) && is_array( $val['prices'] ) ) {
						$clean_prices = array();
						foreach ( $val['prices'] as $duration_key => $duration_price ) {
							$duration_key = trim( (string) $duration_key );
							if ( '' === $duration_key || '' === trim( (string) $duration_price ) ) {
								continue;
							}
							$duration_price = function_exists( 'wc_format_decimal' ) ? wc_format_decimal( $duration_price ) : (string) (float) $duration_price;
							if ( '' === $duration_price ) {
								continue;
							}
							$clean_prices[ $duration_key ] = (string) max( 0, (float) $duration_price );
						}
						if ( ! empty( $clean_prices ) ) {
							$clean_val['prices'] = $clean_prices;
						}
					}
					$values[] = $clean_val;
				}
			}
			if ( '' === $label ) {
				// The admin UI no longer shows a required "Field Label" box per group
				// (it's just an "Item Variations" chip list now), so a blank label no
				// longer means "untouched row" — it means "admin didn't bother naming
				// the group". Only an ALSO-empty group (no real chips either) is the
				// genuinely blank "add new" row this function was written to drop;
				// a group with real chips gets an auto label instead of losing its data.
				if ( empty( $values ) ) {
					continue;
				}
				$label = __( 'Item Variation', 'booking-and-rental-manager-for-woocommerce' );
			}
			$row['field_label'] = $label;
			$row['value']       = $values;
			$clean[]            = $row;
		}
		return $clean;
	}
}
