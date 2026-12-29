<?php
	if ( ! defined( 'ABSPATH' ) ) {
		exit;
	}
if (!class_exists('RBFW_Woocommerce')) {
    class RBFW_Woocommerce
    {

        public function __construct( $register_hooks = true )
        {
            if ( ! $register_hooks ) {
                return;
            }

            add_filter( 'woocommerce_add_to_cart_validation', array($this , 'rbfw_validate_item_viewable'), 3, 2 );
            add_filter( 'woocommerce_add_to_cart_validation', array($this , 'rbfw_validate_booking_nonce'), 4, 2 );
            add_filter( 'woocommerce_add_to_cart_validation', array($this , 'rbfw_block_add_to_cart_when_standalone'), 5, 2 );
            add_filter( 'woocommerce_add_to_cart_validation', array($this , 'rbfw_prevent_duplicate_cart_item'), 10, 2 );
            add_filter( 'woocommerce_add_to_cart_validation', array($this , 'rbfw_validate_pickup_date'), 14, 2 );
            add_filter( 'woocommerce_add_to_cart_validation', array($this , 'rbfw_validate_buffer_lead_time'), 15, 3 );
            add_filter( 'woocommerce_add_to_cart_validation', array($this , 'rbfw_validate_delivery_fields'), 16, 2 );
            add_filter( 'woocommerce_add_to_cart_validation', array($this , 'rbfw_validate_availability_add_to_cart'), 20, 3 );
            add_filter( 'woocommerce_add_to_cart_validation', array($this , 'rbfw_validate_location_stock'), 25, 3 );
            add_filter( 'woocommerce_is_sold_individually', array($this , 'rbfw_rental_product_sold_individually'), 10, 2 );
            add_filter( 'woocommerce_add_cart_item_data',array($this ,  'rbfw_add_info_to_cart_item'), 90, 3 );
            add_action( 'woocommerce_before_calculate_totals', array($this ,  'rbfw_set_new_cart_price'), 90 );
            add_filter( 'woocommerce_get_item_data', array($this ,  'rbfw_show_cart_items') , 90, 2 );
            // Retrofit the stored "Variation Information" order-item meta at display time so
            // each value shows its qty + price, even for orders placed before that was added
            // to the stored HTML. Rebuilt from the raw _rbfw_ticket_info kept on the item.
            add_filter( 'woocommerce_order_item_display_meta_value', array( $this, 'rbfw_variation_meta_with_qty' ), 20, 3 );
            /*after place order*/
            add_action( 'woocommerce_after_checkout_validation', array($this ,  'rbfw_validation_before_checkout') );
            add_action( 'woocommerce_after_checkout_validation', array($this ,  'rbfw_validate_availability_before_checkout'), 20 );
            add_action( 'woocommerce_check_cart_items', array($this ,  'rbfw_check_cart_pickup_dates') );
            add_action( 'woocommerce_checkout_create_order_line_item', array($this ,  'rbfw_add_order_item_data'), 90, 4 );
            /*
             * Build the rbfw_order mirror + inventory + attendee records.
             *
             * These records must be created from server-side order lifecycle events, NOT only
             * from the thank-you page view. Redirect/IPN gateways (Opay, PayPal, Stripe redirect,
             * etc.) complete the order server-side and the customer frequently never lands on the
             * WooCommerce thank-you page, so `woocommerce_before_thankyou` alone silently drops the
             * booking from the Order List / Booking Calendar / Inventory / Attendee list even though
             * the order is paid. rbfw_booking_management() is idempotent (it early-returns when a
             * mirror with the same rbfw_link_order_id already exists), so firing it from several
             * hooks is safe — whichever runs first records the booking and the rest no-op.
             */
            add_action( 'woocommerce_checkout_order_processed', array($this ,  'rbfw_booking_management') );           // classic checkout (all gateways, at placement)
            add_action( 'woocommerce_store_api_checkout_order_processed', array($this ,  'rbfw_booking_management_from_order') ); // block / Store API checkout
            add_action( 'woocommerce_payment_complete', array($this ,  'rbfw_booking_management') );                   // async payment confirmation (redirect/IPN gateways)
            add_action( 'woocommerce_order_status_processing', array($this ,  'rbfw_booking_management') );            // safety net: any path that marks the order paid
            add_action( 'woocommerce_order_status_completed', array($this ,  'rbfw_booking_management') );             // safety net: manual/offline/admin completion
            add_action( 'woocommerce_before_thankyou', array($this ,  'rbfw_booking_management') );                    // legacy path (kept; harmless when already recorded)
            add_action( 'rbfw_wc_order_status_change', array($this ,  'rbfw_change_user_order_status_on_order_status_change'), 10, 3 );
            /* Self-healing: rebuild booking records for paid orders placed before this fix
               (e.g. redirect-gateway orders that never triggered the thank-you page). */
            add_action( 'admin_init', array($this ,  'rbfw_backfill_missing_order_mirrors') );
        }

        /**
         * Refuse a rental add-to-cart when the rental item is not publicly viewable
         * (draft, pending, private, trashed or deleted).
         *
         * The booking nonce is printed on public pages, so it proves nothing about
         * the item: the backing product's ID is enough to post an add-to-cart for an
         * item the shop has since unpublished. This is the same object-level check
         * the quick-add and standalone checkout endpoints already make. Editors who
         * can read the item (previewing a draft) keep working.
         *
         * @param bool $passed     Validation result so far.
         * @param int  $product_id Product being added.
         * @return bool
         */
        public function rbfw_validate_item_viewable( $passed, $product_id ) {
            if ( ! $passed ) {
                return $passed;
            }

            $linked_rbfw_id = absint( get_post_meta( $product_id, 'link_rbfw_id', true ) );
            if ( ! $linked_rbfw_id && get_post_type( $product_id ) !== 'rbfw_item' ) {
                return $passed; // an ordinary product, not a rental
            }

            $rbfw_id = $linked_rbfw_id ? $linked_rbfw_id : absint( $product_id );

            if ( rbfw_can_view_item( $rbfw_id ) ) {
                return $passed;
            }

            wc_add_notice( esc_html__( 'Sorry, this rental item is not available.', 'booking-and-rental-manager-for-woocommerce' ), 'error' );

            return false;
        }

        /**
         * Refuse a rental add-to-cart whose booking nonce is missing or expired.
         *
         * rbfw_add_cart_item_func() bails out with a bare `return;` when the
         * rbfw_ajax_action nonce does not verify. That NULL used to flow on into the
         * cart item unchecked, so the line was added anyway carrying nothing but
         * rbfw_id: no dates, no ticket info, no price. The result was an order with
         * _rbfw_ticket_info = a:0:{} and a 0,00 total (the security deposit fee was
         * lost too), and — because rbfw_check_rental_availability() fails open on
         * empty dates — the availability gate was skipped, so the unit stayed
         * bookable. In practice the trigger is a page cache serving the booking form
         * for longer than the 12-24 h nonce lifetime.
         *
         * Failing closed here turns that silent data-loss into a plain message the
         * customer can act on. rbfw_nonce_guard.js refreshes the form's nonce on
         * first interaction, so this should now only fire for genuinely stale tabs
         * or forged posts.
         *
         * @param bool $passed     Validation result so far.
         * @param int  $product_id Product being added.
         * @return bool
         */
        public function rbfw_validate_booking_nonce( $passed, $product_id ) {
            if ( ! $passed ) {
                return $passed; // already rejected by another validator
            }
            global $rbfw;

            $linked_rbfw_id = get_post_meta( $product_id, 'link_rbfw_id', true ) ? get_post_meta( $product_id, 'link_rbfw_id', true ) : $product_id;
            $rbfw_id        = rbfw_check_product_exists( $linked_rbfw_id ) ? $linked_rbfw_id : $product_id;

            if ( get_post_type( $rbfw_id ) !== $rbfw->get_cpt_name() ) {
                return $passed; // not a rental item — leave ordinary products alone
            }

            if ( isset( $_POST['nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'rbfw_ajax_action' ) ) {
                return $passed;
            }

            wc_add_notice(
                __( 'Your booking session has expired. Please reload the page and select your dates again.', 'booking-and-rental-manager-for-woocommerce' ),
                'error'
            );

            if ( wp_doing_ajax() ) {
                wc_print_notices();
                wp_die();
            }

            return false;
        }

        /**
         * Refuse to add a rental item to the WooCommerce cart when the plugin is not
         * in WooCommerce mode (WooCommerce active but "Enable WooCommerce Payment" is
         * off, i.e. bookings are handled by the standalone / custom-payment flow).
         *
         * Normally the native-checkout JS intercepts the submit before it ever reaches
         * WooCommerce, so this only fires on the fallback path (JS disabled, or a
         * forged/direct add-to-cart POST). It guarantees WooCommerce never quietly
         * takes ownership of a booking that the standalone flow is supposed to own —
         * the mirror of RBFW_Native_Checkout refusing to run while use_wc() is true.
         */
        public function rbfw_block_add_to_cart_when_standalone( $passed, $product_id ) {
            if ( ! $passed ) {
                return $passed;
            }
            if ( function_exists( 'rbfw_use_wc' ) && rbfw_use_wc() ) {
                return $passed; // WooCommerce mode — nothing to block.
            }

            $linked_rbfw_id = get_post_meta( $product_id, 'link_rbfw_id', true ) ? get_post_meta( $product_id, 'link_rbfw_id', true ) : $product_id;
            $rbfw_id        = rbfw_check_product_exists( $linked_rbfw_id ) ? $linked_rbfw_id : $product_id;

            if ( get_post_type( $rbfw_id ) !== 'rbfw_item' ) {
                return $passed; // not a rental item — leave other products alone.
            }

            wc_add_notice( esc_html__( 'This booking is handled through the site\'s own checkout, not the WooCommerce cart. Please use the "Book Now" button to complete your booking.', 'booking-and-rental-manager-for-woocommerce' ), 'error' );

            return false;
        }

        /**
         * Keep WooCommerce's sold-individually state aligned with the rental setting.
         *
         * Rental items are represented in the cart by hidden WooCommerce products.
         * Those products historically stored `_sold_individually = yes`, which made
         * WooCommerce reject a second booking even when duplicates were enabled.
         * Apply the setting at runtime so existing hidden products are fixed
         * immediately, while leaving ordinary WooCommerce products untouched.
         *
         * @param bool       $sold_individually Current WooCommerce product value.
         * @param WC_Product $product           Product being evaluated.
         * @return bool
         */
        public function rbfw_rental_product_sold_individually( $sold_individually, $product ) {
            if ( ! is_a( $product, 'WC_Product' ) ) {
                return $sold_individually;
            }

            $rbfw_id = absint( get_post_meta( $product->get_id(), 'link_rbfw_id', true ) );

            if ( ! $rbfw_id || 'rbfw_item' !== get_post_type( $rbfw_id ) ) {
                return $sold_individually;
            }

            return ! rbfw_allow_duplicate_rental_cart_items();
        }

        /**
         * Enforce the shop's delivery required-field rules at add-to-cart.
         *
         * The booking form marks the same fields required, but that is a convenience for the
         * customer rather than a control — anything enforced only in the browser can be
         * removed with the developer tools. This is the check that actually holds, and it
         * mirrors the one on the standalone checkout path so both behave identically.
         *
         * @param bool $passed
         * @param int  $product_id The hidden WooCommerce product backing the rental item.
         * @return bool
         */
        public function rbfw_validate_delivery_fields( $passed, $product_id ) {
            if ( ! $passed || ! function_exists( 'rbfw_delivery_validate_input' ) ) {
                return $passed;
            }

            $rbfw_id = isset( $_POST['rbfw_post_id'] ) ? absint( wp_unslash( $_POST['rbfw_post_id'] ) ) : 0;
            if ( ! $rbfw_id || get_post_type( $rbfw_id ) !== 'rbfw_item' ) {
                return $passed;
            }

            $input = RBFW_Function::data_sanitize( wp_unslash( $_POST ) );
            $valid = rbfw_delivery_validate_input( $rbfw_id, $input );

            if ( is_wp_error( $valid ) ) {
                wc_add_notice( $valid->get_error_message(), 'error' );
                return false;
            }

            return $passed;
        }

        public function rbfw_prevent_duplicate_cart_item( $passed, $product_id  ) {
            if ( ! rbfw_allow_duplicate_rental_cart_items() ) {
                foreach ( WC()->cart->get_cart() as $cart_item_key => $values ) {
                    $_product = $values['data'];

                    if ( $_product->get_id() == $product_id ) {

                        $cart_url = wc_get_cart_url();

                        if ( wp_get_theme()->get( 'Name' ) === 'Blocksy' ) {

                            ?>
                            <script>
                                document.addEventListener('DOMContentLoaded', function() {
                                    // Create the message HTML as a safe string
                                    const messageText = `<?php
                                    echo esc_html__( 'This product is already in your cart.', 'booking-and-rental-manager-for-woocommerce' );
                                    ?>`;

                                    const messageLink = `<?php
                                    echo sprintf(
                                        '<a href="%s" class="wc-forward">%s</a>',
                                        esc_url( $cart_url ),
                                        esc_html__( 'View Cart', 'booking-and-rental-manager-for-woocommerce' )
                                    );
                                    ?>`;
                                    // Combine if needed
                                    const messageHTML = `${messageText} ${messageLink}`;
                                    // Find the WooCommerce notices wrapper
                                    const wrapper = document.querySelector('.woocommerce-notices-wrapper');

                                    if (messageHTML && wrapper) {
                                        // Create a new div element
                                        const messageDiv = document.createElement('div');
                                        messageDiv.classList.add('woocommerce-message');
                                        messageDiv.innerHTML = messageHTML;

                                        // Append it to the wrapper
                                        wrapper.appendChild(messageDiv);
                                    }
                                });
                            </script>
                            <?php
                        }else{
                            wc_add_notice(
                                sprintf(
                                    __('This product is already in your cart. <a href="%s" class="wc-forward">View Cart</a>', 'booking-and-rental-manager-for-woocommerce'),
                                    esc_url($cart_url)
                                ),
                                'error'
                            );

                        }

                        // For AJAX requests, send the notice immediately
                        if ( wp_doing_ajax() ) {
                            wc_print_notices();
                            wp_die(); // Stop further execution
                        }

                        return false;
                    }
                }

            }
            return $passed;
        }

        /**
         * Block adding a rental to the cart when the chosen dates are no longer available.
         *
         * Reuses rbfw_add_cart_item_func() to parse the submitted booking exactly as the
         * real cart build does, then checks it against existing orders and whatever is
         * already in the cart. Fails open (returns $passed) whenever the request can't be
         * evaluated, so a valid booking is never wrongly blocked.
         *
         * @param bool $passed     Current validation result.
         * @param int  $product_id WooCommerce product id being added.
         * @param int  $quantity   Quantity (unused; rental qty travels in the booking POST).
         * @return bool
         */
        /**
         * Pickup-date gate at add-to-cart: past dates, today when same day booking is
         * off, and today after the same day cutoff time (see rbfw_pickup_date_error()).
         *
         * The calendars grey these days out, but only in the browser; this re-checks the
         * posted pickup date against WordPress' own clock.
         *
         * @param bool $passed
         * @param int  $product_id
         * @return bool
         */
        public function rbfw_validate_pickup_date( $passed, $product_id ) {
            if ( ! $passed ) {
                return $passed;
            }

            $linked_rbfw_id = absint( get_post_meta( $product_id, 'link_rbfw_id', true ) );
            $rbfw_id        = $linked_rbfw_id ? $linked_rbfw_id : absint( $product_id );
            if ( get_post_type( $rbfw_id ) !== 'rbfw_item' ) {
                return $passed;
            }

            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read-only look at the booking submit; nonce is enforced by rbfw_validate_booking_nonce.
            $error = rbfw_pickup_date_error( rbfw_request_pickup_date( wp_unslash( $_POST ) ), $rbfw_id );
            if ( '' !== $error ) {
                wc_add_notice( esc_html( $error ), 'error' );
                return false;
            }

            return $passed;
        }

        /**
         * Re-check pickup dates on the cart and at checkout (classic and block), so a
         * same-day rental added just before the cutoff cannot be paid for after it, and a
         * rental left in the cart past its pickup date cannot be paid for at all.
         */
        public function rbfw_check_cart_pickup_dates() {
            if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
                return;
            }

            foreach ( WC()->cart->get_cart() as $cart_item ) {
                if ( empty( $cart_item['rbfw_id'] ) || empty( $cart_item['rbfw_start_date'] ) ) {
                    continue;
                }
                $error = rbfw_pickup_date_error( $cart_item['rbfw_start_date'], (int) $cart_item['rbfw_id'] );
                if ( '' !== $error ) {
                    wc_add_notice(
                        sprintf(
                            /* translators: 1: rental item name, 2: cutoff message */
                            esc_html__( '%1$s: %2$s Please remove it from your cart and choose another date.', 'booking-and-rental-manager-for-woocommerce' ),
                            esc_html( get_the_title( (int) $cart_item['rbfw_id'] ) ),
                            esc_html( $error )
                        ),
                        'error'
                    );
                }
            }
        }

        /**
         * Buffer Time Before (lead time) gate at add-to-cart.
         *
         * The buffer was previously enforced only in the browser (the datepicker /
         * time dropdown read #rbfw_buffer_time), so a request that skipped the JS
         * could book inside the lead-time window. This re-checks it server-side
         * against WordPress' own clock — nothing posted by the client is trusted.
         *
         * Deliberately fails open. It only rejects when the pickup datetime is
         * unambiguous, i.e. the booking carries a real pickup time. Date-only
         * bookings are skipped: their pickup would parse as midnight, and an
         * hours-based buffer compared against midnight would wrongly reject a
         * same-day booking that the day-level datepicker gate allows. Blocking a
         * paying customer by mistake is worse than the bypass this closes.
         *
         * @param bool $passed
         * @param int  $product_id
         * @param int  $quantity
         * @return bool
         */
        public function rbfw_validate_buffer_lead_time( $passed, $product_id, $quantity = 1 ) {
            if ( ! $passed ) {
                return $passed; // already rejected by another validator
            }
            global $rbfw;

            $linked_rbfw_id = get_post_meta( $product_id, 'link_rbfw_id', true ) ? get_post_meta( $product_id, 'link_rbfw_id', true ) : $product_id;
            $rbfw_id        = rbfw_check_product_exists( $linked_rbfw_id ) ? $linked_rbfw_id : $product_id;

            if ( get_post_type( $rbfw_id ) !== $rbfw->get_cpt_name() ) {
                return $passed;
            }

            /* With no lead time configured the earliest pickup is "now": a pickup time
               that has already passed today is still refused. Fixed-period items keep
               selling after their admin-set start, as in rbfw_pickup_date_error(). */
            $buffer_hours = absint( get_post_meta( $rbfw_id, 'rbfw_buffer_time', true ) );
            if ( $buffer_hours < 1 && 'no' === get_post_meta( $rbfw_id, 'rbfw_enable_start_end_date', true ) ) {
                return $passed;
            }

            // Parse the submitted booking exactly the way the cart build does.
            $values = $this->rbfw_add_cart_item_func( array(), $rbfw_id );
            if ( ! is_array( $values ) ) {
                return $passed; // nonce missing / not a booking submit -> fail open
            }

            // Resolve the pickup datetime like rbfw_check_rental_availability():
            // prefer the normalised key, fall back to date + time.
            $start_raw  = ! empty( $values['rbfw_start_datetime'] ) ? $values['rbfw_start_datetime'] : '';
            if ( '' === $start_raw ) {
                $start_raw = isset( $values['rbfw_start_date'] ) ? $values['rbfw_start_date'] : '';
            }
            $start_time = isset( $values['rbfw_start_time'] ) ? trim( (string) $values['rbfw_start_time'] ) : '';

            if ( '' === trim( (string) $start_raw ) ) {
                return $passed; // nothing to compare -> fail open
            }

            // Without a lead time only a real pickup time can have passed: date-only
            // bookings carry an empty or midnight placeholder (see rbfw_booking_has_time()).
            if ( $buffer_hours < 1 && ! rbfw_booking_has_time( $start_time ) ) {
                return $passed;
            }

            // rbfw_start_datetime is a plain date for some rent types, with the time
            // carried separately — join them before parsing.
            $has_time = (bool) preg_match( '/\d{1,2}:\d{2}/', $start_raw );
            if ( ! $has_time && '' !== $start_time ) {
                $start_raw .= ' ' . $start_time;
                $has_time   = (bool) preg_match( '/\d{1,2}:\d{2}/', $start_raw );
            }

            if ( ! $has_time ) {
                return $passed; // date-only booking -> see docblock, fail open
            }

            try {
                $timezone = wp_timezone();
                $pickup   = new DateTime( $start_raw, $timezone );
                $earliest = new DateTime( 'now', $timezone );
                $earliest->modify( '+' . $buffer_hours . ' hours' );
            } catch ( Exception $e ) {
                return $passed; // unparseable -> fail open
            }

            if ( $pickup >= $earliest ) {
                return $passed;
            }

            if ( $buffer_hours < 1 ) {
                wc_add_notice(
                    sprintf(
                        /* translators: 1: item name, 2: selected pickup date and time */
                        __( '%1$s: the selected pickup time (%2$s) has already passed. Please choose a later time or another date.', 'booking-and-rental-manager-for-woocommerce' ),
                        esc_html( get_the_title( $rbfw_id ) ),
                        esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $pickup->getTimestamp() ) )
                    ),
                    'error'
                );

                if ( wp_doing_ajax() ) {
                    wc_print_notices();
                    wp_die();
                }

                return false;
            }

            wc_add_notice(
                sprintf(
                    /* translators: 1: item name, 2: buffer hours, 3: earliest pickup date and time */
                    _n(
                        '%1$s needs at least %2$s hour of notice. The earliest available pickup is %3$s.',
                        '%1$s needs at least %2$s hours of notice. The earliest available pickup is %3$s.',
                        $buffer_hours,
                        'booking-and-rental-manager-for-woocommerce'
                    ),
                    esc_html( get_the_title( $rbfw_id ) ),
                    esc_html( number_format_i18n( $buffer_hours ) ),
                    esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $earliest->getTimestamp() ) )
                ),
                'error'
            );

            if ( wp_doing_ajax() ) {
                wc_print_notices();
                wp_die();
            }

            return false;
        }

        public function rbfw_validate_availability_add_to_cart( $passed, $product_id, $quantity = 1 ) {
            if ( ! $passed ) {
                return $passed; // already rejected by another validator
            }
            global $rbfw;

            $linked_rbfw_id = get_post_meta( $product_id, 'link_rbfw_id', true ) ? get_post_meta( $product_id, 'link_rbfw_id', true ) : $product_id;
            $rbfw_id        = rbfw_check_product_exists( $linked_rbfw_id ) ? $linked_rbfw_id : $product_id;

            if ( get_post_type( $rbfw_id ) !== $rbfw->get_cpt_name() ) {
                return $passed;
            }
            if ( ! function_exists( 'rbfw_check_rental_availability' ) ) {
                return $passed;
            }

            // Parse the submitted booking the same way the cart build does.
            $values = $this->rbfw_add_cart_item_func( array(), $rbfw_id );
            if ( is_wp_error( $values ) ) {
                wc_add_notice( esc_html( $values->get_error_message() ), 'error' );
                if ( wp_doing_ajax() ) {
                    wc_print_notices();
                    wp_die();
                }
                return false;
            }
            if ( ! is_array( $values ) ) {
                return $passed; // nonce missing / not a booking submit -> fail open
            }

            // Other lines for the same item already in the cart compete for the stock.
            // $cart_lines carries every rental line: with Multiple Items shared
            // inventory a line for a DIFFERENT item can hold the same units.
            $siblings   = array();
            $cart_lines = array();
            if ( function_exists( 'WC' ) && WC()->cart ) {
                foreach ( WC()->cart->get_cart() as $ci ) {
                    if ( ! isset( $ci['rbfw_id'] ) ) {
                        continue;
                    }
                    $cart_lines[] = $ci;
                    if ( (int) $ci['rbfw_id'] === (int) $rbfw_id ) {
                        $siblings[] = $ci;
                    }
                }
            }

            $checks  = rbfw_check_rental_availability( $rbfw_id, $values, $siblings, $cart_lines );
            $blocked = false;
            foreach ( $checks as $check ) {
                if ( empty( $check['ok'] ) ) {
                    $blocked = true;
                    wc_add_notice( $this->rbfw_availability_notice( $check ), 'error' );
                }
            }

            if ( $blocked ) {
                if ( wp_doing_ajax() ) {
                    wc_print_notices();
                    wp_die();
                }
                return false;
            }

            return $passed;
        }

        /**
         * Location-wise stock gate at add-to-cart.
         *
         * Runs only for items with Location Inventory enabled: the submitted
         * pickup location must be one of the configured locations, and the
         * requested quantity may not exceed that location's remaining stock
         * for the booked dates (rbfw_location_remaining_stock). Global stock
         * is still enforced by the existing availability validators — this is
         * an additional, per-location cap.
         */
        public function rbfw_validate_location_stock( $passed, $product_id, $quantity = 1 ) {
            if ( ! $passed || ! function_exists( 'rbfw_get_location_inventory' ) || ! function_exists( 'rbfw_location_stock_error' ) ) {
                return $passed;
            }

            $linked_rbfw_id = get_post_meta( $product_id, 'link_rbfw_id', true ) ? get_post_meta( $product_id, 'link_rbfw_id', true ) : $product_id;
            $rbfw_id        = rbfw_check_product_exists( $linked_rbfw_id ) ? $linked_rbfw_id : $product_id;

            if ( empty( rbfw_get_location_inventory( $rbfw_id ) ) ) {
                return $passed;
            }

            /* Dates and units as the cart build reads them: the end it derives, the units it
               prices. A separately posted rbfw_item_quantity could differ from the units
               actually booked (e.g. Single Day rows). A refused build is reported by the cart
               build itself. */
            $values = $this->rbfw_add_cart_item_func( array(), $rbfw_id );
            if ( is_wp_error( $values ) ) {
                wc_add_notice( esc_html( $values->get_error_message() ), 'error' );
                return false;
            }
            if ( ! is_array( $values ) ) {
                return $passed;
            }
            // Resort lines carry no pickup point of their own: the posted choice is the one shown.
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified by the cart build above.
            $pickup_point = isset( $values['rbfw_pickup_point'] ) ? $values['rbfw_pickup_point'] : ( isset( $_POST['rbfw_pickup_point'] ) ? sanitize_text_field( wp_unslash( $_POST['rbfw_pickup_point'] ) ) : '' );
            if ( function_exists( 'rbfw_validate_location_point' ) ) {
                $pickup_point = rbfw_validate_location_point( $rbfw_id, $pickup_point, 'pickup' );
                if ( is_wp_error( $pickup_point ) ) {
                    wc_add_notice( esc_html( $pickup_point->get_error_message() ), 'error' );
                    return false;
                }
            }

            $siblings = array();
            if ( function_exists( 'WC' ) && WC()->cart ) {
                foreach ( WC()->cart->get_cart() as $line ) {
                    if ( isset( $line['rbfw_id'] ) && (int) $line['rbfw_id'] === (int) $rbfw_id ) {
                        $siblings[] = $line;
                    }
                }
            }

            $error = rbfw_location_stock_error(
                $rbfw_id,
                $pickup_point,
                isset( $values['rbfw_start_date'] ) ? $values['rbfw_start_date'] : '',
                isset( $values['rbfw_end_date'] ) ? $values['rbfw_end_date'] : '',
                isset( $values['rbfw_item_quantity'] ) ? (int) $values['rbfw_item_quantity'] : 1,
                $siblings
            );
            if ( '' !== $error ) {
                wc_add_notice( $error, 'error' );
                return false;
            }

            return $passed;
        }

        /**
         * Final server-side availability gate at checkout.
         *
         * Walks the cart once, validating each rental line against existing orders and the
         * lines processed before it (so several lines can't oversubscribe the same finite
         * stock). Adding an error notice here halts checkout — closing the race / stale-cart
         * / bypassed-JS gap that previously allowed double-booking.
         *
         * @param array $data Posted checkout data (unused).
         * @return void
         */
        public function rbfw_validate_availability_before_checkout( $data = null ) {
            global $rbfw;
            if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
                return;
            }
            if ( ! function_exists( 'rbfw_check_rental_availability' ) ) {
                return;
            }

            $seen = array(); // rbfw_id => array of already-validated line values (siblings)
            // Every line validated so far, regardless of item: Multiple Items shared
            // inventory lets two different items draw on one pool, so the running
            // total has to be cart-wide, not per item.
            $processed = array();

            foreach ( WC()->cart->get_cart() as $values ) {
                $rbfw_id = isset( $values['rbfw_id'] ) ? $values['rbfw_id'] : 0;
                if ( ! $rbfw_id || get_post_type( $rbfw_id ) !== $rbfw->get_cpt_name() ) {
                    continue;
                }

                $siblings = isset( $seen[ $rbfw_id ] ) ? $seen[ $rbfw_id ] : array();
                $checks   = rbfw_check_rental_availability( $rbfw_id, $values, $siblings, $processed );
                foreach ( $checks as $check ) {
                    if ( empty( $check['ok'] ) ) {
                        wc_add_notice( $this->rbfw_availability_notice( $check ), 'error' );
                    }
                }

                // Location Inventory, against the same running set of lines.
                if ( isset( $values['rbfw_pickup_point'] ) && function_exists( 'rbfw_location_stock_error' ) ) {
                    $location_error = rbfw_location_stock_error(
                        $rbfw_id,
                        $values['rbfw_pickup_point'],
                        isset( $values['rbfw_start_date'] ) ? $values['rbfw_start_date'] : '',
                        isset( $values['rbfw_end_date'] ) ? $values['rbfw_end_date'] : '',
                        isset( $values['rbfw_item_quantity'] ) ? (int) $values['rbfw_item_quantity'] : 1,
                        $siblings
                    );
                    if ( '' !== $location_error ) {
                        wc_add_notice( $location_error, 'error' );
                    }
                }

                $seen[ $rbfw_id ][] = $values;
                $processed[]        = $values;
            }
        }

        /**
         * Build a customer-facing "no longer available" notice for a failed availability check.
         *
         * @param array $check One entry from rbfw_check_rental_availability().
         * @return string
         */
        private function rbfw_availability_notice( $check ) {
			if ( ! empty( $check['message'] ) ) {
				return esc_html( $check['message'] );
			}

            $label     = isset( $check['label'] ) ? $check['label'] : __( 'This rental', 'booking-and-rental-manager-for-woocommerce' );
            $available = isset( $check['available'] ) ? (int) $check['available'] : 0;

            if ( $available > 0 ) {
                return sprintf(
                    /* translators: 1: item name, 2: available quantity */
                    esc_html__( 'Sorry, "%1$s" is no longer available for the selected dates. Only %2$d left for those dates — please reduce the quantity or choose different dates.', 'booking-and-rental-manager-for-woocommerce' ),
                    esc_html( $label ),
                    $available
                );
            }

            return sprintf(
                /* translators: %s: item name */
                esc_html__( 'Sorry, "%s" is already booked for the selected dates. Please choose different dates.', 'booking-and-rental-manager-for-woocommerce' ),
                esc_html( $label )
            );
        }

        public function rbfw_add_info_to_cart_item( $cart_item_data, $product_id, $variation_id ) {
            global $rbfw;
            $linked_rbfw_id = get_post_meta( $product_id, 'link_rbfw_id', true ) ? get_post_meta( $product_id, 'link_rbfw_id', true ) : $product_id;
            $product_id     = rbfw_check_product_exists( $linked_rbfw_id ) ? $linked_rbfw_id : $product_id;
            if ( get_post_type( $product_id ) == $rbfw->get_cpt_name() ) {
                $built = $this->rbfw_add_cart_item_func( $cart_item_data, $product_id );
                /* rbfw_add_cart_item_func() returns NULL when the booking nonce fails.
                   Assigning into that NULL auto-creates an array holding only rbfw_id,
                   which is how dataless 0,00 rental lines used to reach checkout.
                   rbfw_validate_booking_nonce() already rejects this at add-to-cart;
                   this is the belt-and-braces stop for any other caller. A WP_Error
                   means the request was refused (e.g. a malformed quantity): say why. */
                if ( is_wp_error( $built ) ) {
                    throw new Exception( $built->get_error_message() );
                }
                if ( ! is_array( $built ) ) {
                    throw new Exception(
                        esc_html__( 'Your booking session has expired. Please reload the page and select your dates again.', 'booking-and-rental-manager-for-woocommerce' )
                    );
                }
                $cart_item_data = $built;
            }
            $cart_item_data['rbfw_id'] = $product_id;

            return $cart_item_data;
        }

        /**
         * The number of units an item's variation choices describe, validated.
         *
         * Every variation group (Size, Colour, ...) re-describes the SAME units, so each group's
         * chosen quantities must add up to the same total, and at least one unit must be
         * assigned, which is what the booking form requires before it can be sent. Quantities
         * must be whole numbers. Values the item does not have are ignored.
         *
         * @param int   $rbfw_id Rental item id.
         * @param mixed $posted  Posted rbfw_variation_qty[field_id][value_name] = qty.
         * @return int|WP_Error|null Units, a refusal, or null when the item has no variations.
         */
        private function rbfw_variation_choice_units( $rbfw_id, $posted ) {
            if ( 'yes' !== get_post_meta( $rbfw_id, 'rbfw_enable_variations', true ) || ! function_exists( 'rbfw_variation_group_totals' ) ) {
                return null;
            }
            $posted = is_array( $posted ) ? $posted : array();
            foreach ( $posted as $rbfw_values ) {
                foreach ( is_array( $rbfw_values ) ? $rbfw_values : array( $rbfw_values ) as $rbfw_qty ) {
                    if ( null === RBFW_Function::parse_posted_quantity( $rbfw_qty ) ) {
                        return new WP_Error( 'rbfw_invalid_quantity', esc_html__( 'Please enter a valid quantity.', 'booking-and-rental-manager-for-woocommerce' ) );
                    }
                }
            }
            $totals = rbfw_variation_group_totals( $rbfw_id, $posted );
            if ( empty( $totals ) ) {
                return null; // Variations switched on but none configured: nothing to choose.
            }
            $units = reset( $totals );
            foreach ( $totals as $total ) {
                if ( $total !== $units ) {
                    return $this->rbfw_variation_choice_error();
                }
            }
            if ( $units < 1 ) {
                return $this->rbfw_variation_choice_error();
            }

            return $units;
        }

        /**
         * @return WP_Error The refusal for incomplete or inconsistent variation choices.
         */
        private function rbfw_variation_choice_error() {
            return new WP_Error( 'rbfw_variation_choice', esc_html__( 'Please choose an option in every variation (for example a size) for each unit you book.', 'booking-and-rental-manager-for-woocommerce' ) );
        }

        /**
         * A single-day / appointment item's rental options, keyed by option name.
         *
         * When two rows share a name the first one wins, as the duration lookup always did.
         *
         * @param int $rbfw_id Rental item id.
         * @return array<string, array> Option name => configured row.
         */
        private function rbfw_sd_rental_options( $rbfw_id ) {
            $rows    = get_post_meta( $rbfw_id, 'rbfw_bike_car_sd_data', true );
            $options = array();
            foreach ( is_array( $rows ) ? $rows : array() as $row ) {
                if ( ! is_array( $row ) || ! isset( $row['rent_type'] ) || ! is_scalar( $row['rent_type'] ) ) {
                    continue;
                }
                $name = (string) $row['rent_type'];
                if ( '' !== trim( $name ) && ! isset( $options[ $name ] ) ) {
                    $options[ $name ] = $row;
                }
            }

            return $options;
        }

        /**
         * The configured option a posted rental option name refers to, or null.
         *
         * Posted names have been through sanitize_text_field(), so a configured name is also
         * compared in that form (e.g. a name holding a double space). The configured name is
         * returned, because pricing, stock and inventory are all keyed by it.
         *
         * @param array<string, array> $options     From rbfw_sd_rental_options().
         * @param mixed                $posted_name Posted option name.
         * @return string|null
         */
        private function rbfw_sd_match_option( $options, $posted_name ) {
            if ( ! is_string( $posted_name ) || '' === $posted_name ) {
                return null;
            }
            if ( isset( $options[ $posted_name ] ) ) {
                return $posted_name;
            }
            foreach ( array_keys( $options ) as $name ) {
                if ( sanitize_text_field( (string) $name ) === $posted_name ) {
                    return (string) $name;
                }
            }

            return null;
        }

        /**
         * Whether a posted single-day booking date is a real calendar date in Y-m-d form.
         *
         * @param mixed $date Posted date.
         * @return bool
         */
        private function rbfw_sd_is_valid_date( $date ) {
            if ( ! is_string( $date ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts ) ) {
                return false;
            }

            return checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] );
        }

        /**
         * A posted pickup time as "H:i:s", '' when none was posted, or null when malformed.
         *
         * Accepts the slot formats the booking forms post: "H:i", "H:i:s" and "h:i AM/PM".
         *
         * @param mixed $time Posted time.
         * @return string|null
         */
        private function rbfw_sd_clock( $time ) {
            if ( ! is_string( $time ) ) {
                return null;
            }
            $time = trim( $time );
            if ( '' === $time ) {
                return '';
            }
            if ( ! preg_match( '/^(\d{1,2}):(\d{2})(?::(\d{2}))?\s*([AaPp][Mm])?$/', $time, $m ) ) {
                return null;
            }
            $hour     = (int) $m[1];
            $minute   = (int) $m[2];
            $second   = isset( $m[3] ) && '' !== $m[3] ? (int) $m[3] : 0;
            $meridiem = isset( $m[4] ) ? strtoupper( $m[4] ) : '';
            if ( $minute > 59 || $second > 59 ) {
                return null;
            }
            if ( '' !== $meridiem ) {
                if ( $hour < 1 || $hour > 12 ) {
                    return null;
                }
                $hour = ( 12 === $hour ? 0 : $hour ) + ( 'PM' === $meridiem ? 12 : 0 );
            } elseif ( $hour > 23 ) {
                return null;
            }

            return sprintf( '%02d:%02d:%02d', $hour, $minute, $second );
        }

        /**
         * A posted quantity as a whole number, or a customer-facing rejection.
         *
         * Quantities multiply straight into the booking price, so a negative, fractional or
         * non-numeric one is refused rather than coerced (see RBFW_Function::parse_posted_quantity()).
         *
         * @param mixed $raw Raw posted value.
         * @param int   $min Smallest accepted quantity: 0 for "not selected" rows, 1 for a base quantity.
         * @return int|WP_Error The quantity, or a WP_Error when it is not a whole number or is below $min.
         */
        private function rbfw_posted_quantity( $raw, $min = 0 ) {
            $quantity = RBFW_Function::parse_posted_quantity( $raw );
            if ( null === $quantity || $quantity < $min ) {
                return new WP_Error( 'rbfw_invalid_quantity', esc_html__( 'Please enter a valid quantity.', 'booking-and-rental-manager-for-woocommerce' ) );
            }

            return $quantity;
        }

        /**
         * Refusal for a Multiple Items duration type the item does not offer.
         *
         * Only the types switched on for the item are offered by the booking form; a
         * switched-off type has no rate, so it is refused rather than priced.
         *
         * @param int    $rbfw_id       Multiple Items rental id.
         * @param string $duration_type Posted duration type.
         * @return WP_Error|null
         */
        private function rbfw_multi_items_duration_error( $rbfw_id, $duration_type ) {
            if ( in_array( $duration_type, rbfw_mi_enabled_pricing_types( $rbfw_id ), true ) ) {
                return null;
            }

            return new WP_Error( 'rbfw_invalid_duration_type', esc_html__( 'This rental period is not available for this item. Please reload the page and choose a rental period again.', 'booking-and-rental-manager-for-woocommerce' ) );
        }

        private function rbfw_get_multi_items_billing( $rbfw_id, $duration_type, $duration_qty ) {
            $duration_qty = max( 1, absint( $duration_qty ) );
            $duration_error = $this->rbfw_multi_items_duration_error( $rbfw_id, $duration_type );
            if ( $duration_error ) {
                return $duration_error;
            }

            $billing      = array(
                'price_type' => $duration_type,
                'multiplier' => $duration_qty,
            );

            $daily_to_weekly   = (float) get_post_meta( $rbfw_id, 'rbfw_mi_daily_to_weekly_pivot', true );
            $weekly_to_monthly = (float) get_post_meta( $rbfw_id, 'rbfw_mi_weekly_to_monthly_pivot', true );
            $hourly_to_day     = (float) get_post_meta( $rbfw_id, 'rbfw_mi_hourly_to_half_day_pivot', true );

            /*
             * Cascades through every threshold the duration actually crosses --
             * mirrors rbfwGetMultipleItemsPivotBilling() in md_script.js (the
             * customer-facing frontend) and miPivotBilling() in the modern
             * editor's admin preview exactly. This used to stop after a single
             * pivot step (e.g. hourly -> daily only), so a duration long enough
             * to cross two or more thresholds at once (e.g. 200 hours crossing
             * both the hourly->daily and daily->weekly thresholds) billed at
             * the wrong tier -- not what the frontend had just quoted the
             * customer.
             */
            if ( 'weekly' === $duration_type && $weekly_to_monthly > 0 && $duration_qty >= $weekly_to_monthly ) {
                $billing['price_type'] = 'monthly';
                $billing['multiplier'] = max( 1, (int) ceil( $duration_qty / 4 ) );
            } elseif ( 'daily' === $duration_type && $daily_to_weekly > 0 && $duration_qty >= $daily_to_weekly ) {
                $weekly_units = max( 1, (int) ceil( $duration_qty / 7 ) );
                if ( $weekly_to_monthly > 0 && $weekly_units >= $weekly_to_monthly ) {
                    $billing['price_type'] = 'monthly';
                    $billing['multiplier'] = max( 1, (int) ceil( $weekly_units / 4 ) );
                } else {
                    $billing['price_type'] = 'weekly';
                    $billing['multiplier'] = $weekly_units;
                }
            } elseif ( 'hourly' === $duration_type && $hourly_to_day > 0 && $duration_qty >= $hourly_to_day ) {
                $daily_units = max( 1, (int) ceil( $duration_qty / 24 ) );
                if ( $daily_to_weekly > 0 && $daily_units >= $daily_to_weekly ) {
                    $weekly_units = max( 1, (int) ceil( $daily_units / 7 ) );
                    if ( $weekly_to_monthly > 0 && $weekly_units >= $weekly_to_monthly ) {
                        $billing['price_type'] = 'monthly';
                        $billing['multiplier'] = max( 1, (int) ceil( $weekly_units / 4 ) );
                    } else {
                        $billing['price_type'] = 'weekly';
                        $billing['multiplier'] = $weekly_units;
                    }
                } else {
                    $billing['price_type'] = 'daily';
                    $billing['multiplier'] = $daily_units;
                }
            }

            return $billing;
        }

        /**
         * Rebuild the chosen Multiple Items lines from the stored configuration.
         *
         * @param int    $rbfw_id         Multiple Items rental id.
         * @param array  $submitted_items Posted rows (quantities only are trusted).
         * @param string $duration_type   hourly|daily|weekly|monthly.
         * @param int    $duration_qty    Number of those units.
         * @param string $pickup_date     Pick-up date; picks the Seasonal Pricing season.
         * @return array{items:array,total:float}
         */
        private function rbfw_prepare_multi_items_from_post( $rbfw_id, $submitted_items, $duration_type, $duration_qty, $pickup_date = '', $total_days = 0 ) {
            $stored_items = get_post_meta( $rbfw_id, 'multiple_items_info', true );
            $stored_items = is_array( $stored_items ) ? $stored_items : array();
            $billing      = $this->rbfw_get_multi_items_billing( $rbfw_id, $duration_type, $duration_qty );
            if ( is_wp_error( $billing ) ) {
                return $billing;
            }
            $price_key    = $billing['price_type'] . '_price';
            if ( $total_days <= 0 ) {
                $total_hours = ( 'hourly' === $duration_type ? $duration_qty : ( 'daily' === $duration_type ? $duration_qty * 24 : ( 'weekly' === $duration_type ? $duration_qty * 24 * 7 : $duration_qty * 24 * 30 ) ) );
                $total_days  = max( 1, (int) floor( $total_hours / 24 ) );
            }
            // MDS (by duration in days) takes precedence over Seasonal Pricing (by pick-up date).
            $mds_prices    = rbfw_mi_mds_prices( $rbfw_id, $total_days );
            $season_prices = rbfw_mi_seasonal_prices( $rbfw_id, $pickup_date );
            $items        = array();
            $total        = 0;

            foreach ( (array) $submitted_items as $key => $submitted_item ) {
                $item_key = absint( $key );
                if ( ! isset( $stored_items[ $item_key ] ) || ! is_array( $stored_items[ $item_key ] ) ) {
                    continue;
                }

                $quantity = isset( $submitted_item['item_qty'] ) ? absint( $submitted_item['item_qty'] ) : 0;
                if ( $quantity <= 0 ) {
                    continue;
                }

                $stored_item = $stored_items[ $item_key ];
                $available   = isset( $stored_item['available_qty'] ) ? absint( $stored_item['available_qty'] ) : 0;
                if ( $available > 0 ) {
                    $quantity = min( $quantity, $available );
                }

                /* Shared inventory: record which existing rental item this row draws
                   from. Deliberately NOT clamped to the shared pool here — silently
                   shrinking the line would hide the problem from the customer. The
                   requested quantity is carried through so rbfw_check_rental_availability()
                   can reject it at add-to-cart with a real "only N left" notice. */
                $source_id = function_exists( 'rbfw_mi_row_source_id' ) ? rbfw_mi_row_source_id( $stored_item ) : 0;

                $unit_price = isset( $stored_item[ $price_key ] ) ? (float) $stored_item[ $price_key ] : 0;
                $item_name  = isset( $stored_item['item_name'] ) ? (string) $stored_item['item_name'] : '';
                if ( isset( $mds_prices[ $item_name ][ $price_key ] ) ) {
                    $unit_price = $mds_prices[ $item_name ][ $price_key ];
                } elseif ( isset( $season_prices[ $item_name ][ $price_key ] ) ) {
                    $unit_price = $season_prices[ $item_name ][ $price_key ];
                }
                /* A chosen item with no rate for the billed period (left blank, or 0) is
                   not bookable for that period; pricing it at 0.00 handed it out free. */
                $unit_price = (float) $unit_price;
                if ( $unit_price <= 0 && ! apply_filters( 'rbfw_mi_allow_free_item', false, $rbfw_id, $stored_item, $billing['price_type'] ) ) {
                    return new WP_Error(
                        'rbfw_unpriced_rental',
                        sprintf(
                            /* translators: %s: item name */
                            esc_html__( '"%s" is not available for the selected rental period. Please choose another period or remove it.', 'booking-and-rental-manager-for-woocommerce' ),
                            esc_html( $item_name )
                        )
                    );
                }
                $total     += $unit_price * $quantity * $billing['multiplier'];
                $items[]    = array(
                    'item_name'  => isset( $stored_item['item_name'] ) ? sanitize_text_field( $stored_item['item_name'] ) : '',
                    'item_qty'   => $quantity,
                    'item_price' => $unit_price,
                    /* Stored on the line so the source item can be identified later even
                       if the row is renamed or unlinked. 0 for a private-stock row. */
                    'source_id'  => $source_id,
                );
            }

            return array(
                'items' => $items,
                'total' => $total,
            );
        }

        private function rbfw_prepare_multi_item_addons_from_post( $rbfw_id, $submitted_categories, $total_days ) {
            static $addon_cache = array();
            if ( ! isset( $addon_cache[ $rbfw_id ] ) ) {
                $raw = get_post_meta( $rbfw_id, 'rbfw_enable_category_service_price', true );
                $enable_service_price = $raw ?: 'off';
                $cats_raw = get_post_meta( $rbfw_id, 'rbfw_service_category_price', true );
                if ( ! is_array( $cats_raw ) ) {
                    $cats_raw = json_decode( $cats_raw, true );
                }
                $addon_cache[ $rbfw_id ] = array(
                    'enabled'    => $enable_service_price,
                    'categories' => is_array( $cats_raw ) ? $cats_raw : array(),
                );
            }
            $enable_service_price = $addon_cache[ $rbfw_id ]['enabled'];
            if ( 'on' !== $enable_service_price ) {
                return array( 'items' => array(), 'total' => 0 );
            }
            $stored_categories = $addon_cache[ $rbfw_id ]['categories'];
            $total_days        = max( 1, absint( $total_days ) );
            $prepared          = array();
            $total             = 0;

            foreach ( (array) $submitted_categories as $cat_key => $submitted_category ) {
                if ( ! isset( $stored_categories[ $cat_key ]['cat_services'] ) || ! is_array( $submitted_category ) ) {
                    continue;
                }

                $new_category = array( 'cat_title' => isset( $stored_categories[ $cat_key ]['cat_title'] ) ? sanitize_text_field( $stored_categories[ $cat_key ]['cat_title'] ) : '' );

                foreach ( $submitted_category as $service_key => $submitted_service ) {
                    if ( 'cat_title' === $service_key || ! is_array( $submitted_service ) || ! isset( $stored_categories[ $cat_key ]['cat_services'][ $service_key ] ) ) {
                        continue;
                    }

                    $quantity = isset( $submitted_service['quantity'] ) ? absint( $submitted_service['quantity'] ) : 0;
                    if ( $quantity <= 0 ) {
                        continue;
                    }

                    $stored_service     = $stored_categories[ $cat_key ]['cat_services'][ $service_key ];
                    $price              = isset( $stored_service['price'] ) ? (float) $stored_service['price'] : 0;
                    $service_price_type = isset( $stored_service['service_price_type'] ) ? sanitize_text_field( $stored_service['service_price_type'] ) : '';
                    $total             += ( 'day_wise' === $service_price_type ) ? $price * $quantity * $total_days : $price * $quantity;
                    $new_category[]     = array(
                        'name'               => isset( $stored_service['title'] ) ? sanitize_text_field( $stored_service['title'] ) : '',
                        'service_price_type' => $service_price_type,
                        'price'              => $price,
                        'quantity'           => $quantity,
                    );
                }

                if ( count( $new_category ) > 1 ) {
                    $prepared[] = $new_category;
                }
            }

            return array(
                'items' => $prepared,
                'total' => $total,
            );
        }

        private function rbfw_prepare_multi_item_fees_from_post( $rbfw_id, $submitted_fees, $sub_total_price ) {
            $stored_fees = rbfw_get_enabled_fee_data( $rbfw_id );
            $fee_info    = array();
            $fee_total   = 0;

            foreach ( $stored_fees as $key => $fee ) {
                if ( empty( $fee['label'] ) ) {
                    continue;
                }

                $label       = sanitize_text_field( $fee['label'] );
                $is_required = isset( $fee['priority'] ) && 'required' === $fee['priority'];
                $is_checked  = $is_required
                    || ( isset( $submitted_fees[ $key ]['is_checked'] ) && 'yes' === $submitted_fees[ $key ]['is_checked'] )
                    || ( isset( $submitted_fees[ $key ]['label'], $submitted_fees[ $key ]['is_checked'] ) && $label === $submitted_fees[ $key ]['label'] && 'yes' === $submitted_fees[ $key ]['is_checked'] );
                if ( ! $is_checked ) {
                    continue;
                }

                $amount      = isset( $fee['amount'] ) ? (float) $fee['amount'] : 0;
                $price_type  = isset( $fee['calculation_type'] ) ? sanitize_text_field( $fee['calculation_type'] ) : '';
                $refundable  = ! empty( $fee['refundable'] ) ? sanitize_text_field( $fee['refundable'] ) : 'no';
                $fee_price   = ( 'percentage' === $price_type ) ? ( $amount / 100 ) * $sub_total_price : $amount;
                $fee_total  += $fee_price;
                $fee_info[ $label ] = array(
                    'price'      => $fee_price,
                    'price_desc' => ( 'percentage' === $price_type ) ? $amount . '% of ' . wc_price( $sub_total_price ) : wc_price( $amount ),
                    'refundable' => $refundable,
                );
            }

            return array(
                'items' => $fee_info,
                'total' => $fee_total,
            );
        }

        public function rbfw_add_cart_item_func( $cart_item_data, $rbfw_id, $request_data = null ) {

            $request_data = is_array( $request_data ) ? $request_data : $_POST;

            if ( ! ( isset( $request_data['nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $request_data['nonce'] ) ), 'rbfw_ajax_action' ) ) ) {
                return;
            }

            $sd_input_data_sabitized = RBFW_Function::data_sanitize( wp_unslash( $request_data ) );
            $rbfw_rent_type     = get_post_meta( $rbfw_id, 'rbfw_item_type', true );

            $validated_pickup_point  = isset( $sd_input_data_sabitized['rbfw_pickup_point'] ) ? $sd_input_data_sabitized['rbfw_pickup_point'] : '';
            $validated_dropoff_point = isset( $sd_input_data_sabitized['rbfw_dropoff_point'] ) ? $sd_input_data_sabitized['rbfw_dropoff_point'] : '';
            if ( function_exists( 'rbfw_validate_location_point' ) ) {
                $validated_pickup_point = rbfw_validate_location_point( $rbfw_id, $validated_pickup_point, 'pickup' );
                if ( is_wp_error( $validated_pickup_point ) ) {
                    return $validated_pickup_point;
                }
                $validated_dropoff_point = rbfw_validate_location_point( $rbfw_id, $validated_dropoff_point, 'dropoff' );
                if ( is_wp_error( $validated_dropoff_point ) ) {
                    return $validated_dropoff_point;
                }
            }

            $_raw = get_post_meta( $rbfw_id, 'rbfw_enable_extra_service_qty', true );
            $rbfw_enable_extra_service_qty = $_raw ?: 'no';


            // Every posted quantity is a price multiplier, so each must be a whole number: a
            // malformed one refuses the request with a WP_Error (see rbfw_posted_quantity()).
            // Zero on a row means "not selected"; the base quantity is held to at least 1 where it
            // multiplies a price.
            $rbfw_item_quantity = isset( $sd_input_data_sabitized['rbfw_item_quantity'] ) ? $this->rbfw_posted_quantity( $sd_input_data_sabitized['rbfw_item_quantity'] ) : 1;
            if ( is_wp_error( $rbfw_item_quantity ) ) {
                return $rbfw_item_quantity;
            }
            $rbfw_service_info_all = (isset( $sd_input_data_sabitized['rbfw_service_info'] ) && is_array( $sd_input_data_sabitized['rbfw_service_info'] ) ) ? $sd_input_data_sabitized['rbfw_service_info'] : [];

            $rbfw_service_info             = array();
            if ( ! empty( $rbfw_service_info_all ) ) {
                foreach ( $rbfw_service_info_all as $key => $value ) {
                    $service_name = ! empty( $value['service_name'] ) ? $value['service_name'] : '';
                    $service_qty  = $this->rbfw_posted_quantity( isset( $value['service_qty'] ) ? $value['service_qty'] : 0 );
                    if ( is_wp_error( $service_qty ) ) {
                        return $service_qty;
                    }
                    if ( $service_qty > 0 ) {
                        $rbfw_service_info[ $service_name ] = $service_qty;
                    }
                }
            }


            $rbfw_management_info_all = (isset( $sd_input_data_sabitized['rbfw_management_info'] ) && is_array( $sd_input_data_sabitized['rbfw_management_info'] ) ) ? $sd_input_data_sabitized['rbfw_management_info'] : [];

            /* The resort fee list (label => 'yes'); the other item types build theirs in their
               own branch below. It comes from the item's stored fees: a Required fee is always
               charged, an optional one only when the customer ticked it. The posted rows alone
               used to decide, so a request without them skipped every required fee. */
            $rbfw_management_info = rbfw_resort_selected_fees( $rbfw_id, $rbfw_management_info_all );



            $discount_type   = '';
            $discount_amount = 0;
            $rbfw_regf_info      = [];
            $rbfw_regf_attendees = [];
            if ( class_exists( 'Rbfw_Reg_Form' ) ) {
                $ClassRegForm   = new Rbfw_Reg_Form();
                if ( method_exists( $ClassRegForm, 'rbfw_regf_attendees_value_array' ) ) {
                    // One registration form per booked unit (attendee).
                    $rbfw_regf_attendees = $ClassRegForm->rbfw_regf_attendees_value_array( $rbfw_id );
                    $rbfw_regf_info      = ! empty( $rbfw_regf_attendees ) ? $rbfw_regf_attendees[0] : [];
                } else {
                    $rbfw_regf_info      = $ClassRegForm->rbfw_regf_value_array_function( $rbfw_id );
                    $rbfw_regf_attendees = ! empty( $rbfw_regf_info ) ? array( $rbfw_regf_info ) : array();
                }
            }
            // Passed to the per-type ticket builders (which run in other classes)
            // so each stored ticket carries the full attendee list.
            $GLOBALS['rbfw_regf_attendees'] = $rbfw_regf_attendees;
            $cart_item_data['rbfw_id'] = $rbfw_id;

            if ( $rbfw_rent_type == 'resort' ) {
                global $rbfw;
                $rbfw_resort              = new RBFW_Resort_Function();
                $rbfw_checkin_datetime    = isset( $sd_input_data_sabitized['rbfw_start_datetime'] ) ? wp_strip_all_tags( $sd_input_data_sabitized['rbfw_start_datetime'] ) : '';
                $rbfw_checkout_datetime   = isset( $sd_input_data_sabitized['rbfw_end_datetime'] ) ? wp_strip_all_tags( $sd_input_data_sabitized['rbfw_end_datetime'] ) : '';
                if ( rbfw_booking_range_too_long( $rbfw_checkin_datetime, $rbfw_checkout_datetime ) ) {
                    return new WP_Error( 'rbfw_booking_too_long', esc_html( rbfw_booking_range_message() ) );
                }
                if ( empty( $rbfw_checkin_datetime ) || empty( $rbfw_checkout_datetime ) || false === strtotime( $rbfw_checkin_datetime ) || false === strtotime( $rbfw_checkout_datetime ) || strtotime( $rbfw_checkin_datetime ) > strtotime( $rbfw_checkout_datetime ) ) {
                    return new WP_Error( 'rbfw_invalid_dates', esc_html__( 'Check-out date/time cannot be earlier than check-in date/time.', 'booking-and-rental-manager-for-woocommerce' ) );
                }
                /* Day-long or day-night follows from the dates, exactly as the booking
                   form decides it (resort_info.php) — never from the posted field, which
                   could otherwise ask for the cheaper day-long rate on a multi-night stay. */
                $rbfw_resort_nights       = ( $rbfw_checkin_datetime && $rbfw_checkout_datetime && date_create( $rbfw_checkin_datetime ) && date_create( $rbfw_checkout_datetime ) )
                    ? (int) date_diff( date_create( $rbfw_checkin_datetime ), date_create( $rbfw_checkout_datetime ) )->format( '%a' ) : 0;
                $rbfw_room_price_category = $rbfw_resort_nights > 0 ? 'daynight' : 'daylong';
                $rbfw_room_info_all = isset( $sd_input_data_sabitized['rbfw_room_info'] ) && is_array( $sd_input_data_sabitized['rbfw_room_info'] ) ? $sd_input_data_sabitized['rbfw_room_info'] : [];
                $rbfw_room_info = array();
                $rbfw_room_price = array();

                // Read each posted row on its own: a sold-out room posts no qty/price,
                // and the old running index stopped at that row, silently dropping every
                // room type listed after it.
                foreach ( $rbfw_room_info_all as $room_row ) {
                    if ( is_array( $room_row ) && isset( $room_row['room_qty'], $room_row['room_price'], $room_row['room_type'] ) ) {
                        $room_type = $room_row['room_type'];
                        $room_qty = $this->rbfw_posted_quantity( $room_row['room_qty'] );
                        if ( is_wp_error( $room_qty ) ) {
                            return $room_qty;
                        }
                        $room_price = $room_row['room_price'];
                        if ($room_qty > 0) {
                            $rbfw_room_info[$room_type] = $room_qty;
                            $rbfw_room_price[$room_type] = $room_price;
                        }
                    }
                }


                $rbfw_room_duration_price = $this->rbfw_resort_price_calculation( $rbfw_id, $rbfw_checkin_datetime, $rbfw_checkout_datetime, $rbfw_room_price_category, $rbfw_room_info, $rbfw_service_info,$rbfw_management_info, 'rbfw_room_duration_price' );
                $rbfw_room_service_price  = $this->rbfw_resort_price_calculation( $rbfw_id, $rbfw_checkin_datetime, $rbfw_checkout_datetime, $rbfw_room_price_category, $rbfw_room_info, $rbfw_service_info,$rbfw_management_info, 'rbfw_room_service_price' );
                $rbfw_management_price  = $this->rbfw_resort_price_calculation( $rbfw_id, $rbfw_checkin_datetime, $rbfw_checkout_datetime, $rbfw_room_price_category, $rbfw_room_info, $rbfw_service_info,$rbfw_management_info, 'rbfw_room_management_price' );


                $sub_total_price = $rbfw_room_duration_price + $rbfw_room_service_price + $rbfw_management_price;

                $total_days = rbfw_resort_billable_days( $rbfw_checkin_datetime, $rbfw_checkout_datetime );

                /* Discount Over X Days comes off the rooms + extra services only (not the
                   fees) and a fixed amount is per booking — what the booking summary showed
                   the customer (rbfw_resort_discount() / resort_script.js). */
                $discount_arr     = rbfw_resort_discount( $rbfw_id, $total_days, (float) $rbfw_room_duration_price + (float) $rbfw_room_service_price );
                $discounted_total = $sub_total_price;
                $discount_type   = '';
                $discount_amount = 0;
                if ( ! empty( $discount_arr ) ) {
                    $discount_type    = $discount_arr['discount_type'];
                    $discount_amount  = (float) $discount_arr['discount_amount'];
                    $discounted_total = $sub_total_price - $discount_amount;
                }
                $rbfw_resort_ticket_info = $rbfw_resort->rbfw_resort_ticket_info( $rbfw_id, $rbfw_checkin_datetime, $rbfw_checkout_datetime, $rbfw_room_price_category, $rbfw_room_info, $rbfw_service_info, $rbfw_regf_info, $rbfw_room_price , $rbfw_management_info  );

                $security_deposit                           = rbfw_security_deposit( $rbfw_id, $sub_total_price, array_sum( array_map( 'absint', $rbfw_room_info ) ) );
                // The deposit is charged once, as the "Security Deposit" cart fee built from
                // rbfw_ticket_info (custom_taxable_fee()), like every other item type.
                $total_price                                = $discounted_total;
                $start_date                                 = $rbfw_checkin_datetime;
                $end_date                                   = $rbfw_checkout_datetime;
                $cart_item_data['rbfw_start_datetime']      = $rbfw_checkin_datetime;
                $cart_item_data['rbfw_end_datetime']        = $rbfw_checkout_datetime;
                $cart_item_data['rbfw_start_date']          = $rbfw_checkin_datetime;
                $cart_item_data['rbfw_start_time']          = '';
                $cart_item_data['rbfw_end_date']            = $rbfw_checkout_datetime;
                $cart_item_data['rbfw_end_time']            = '';
                $cart_item_data['rbfw_room_price_category'] = $rbfw_room_price_category;
                $cart_item_data['rbfw_room_info']           = $rbfw_room_info;
                $cart_item_data['rbfw_type_info']           = $rbfw_room_info;
                $cart_item_data['rbfw_room_price']           = $rbfw_room_price;
                $cart_item_data['rbfw_service_info']        = $rbfw_service_info;
                $cart_item_data['rbfw_room_duration_price'] = $rbfw_room_duration_price;
                $cart_item_data['rbfw_room_service_price']  = $rbfw_room_service_price;
                $cart_item_data['rbfw_ticket_info']         = $rbfw_resort_ticket_info;
                $cart_item_data['rbfw_management_info']     = $rbfw_management_info;
                $cart_item_data['discount_type']            = $discount_type;
                $cart_item_data['discount_amount']          = $discount_amount;
                $cart_item_data['security_deposit_amount']  = $security_deposit['security_deposit_amount'];
                $cart_item_data['security_deposit_desc']    = $security_deposit['security_deposit_desc'];

            } elseif ( $rbfw_rent_type == 'bike_car_sd' || $rbfw_rent_type == 'appointment' ) {

                $rbfw_bikecarsd               = new RBFW_BikeCarSd_Function();
                $rbfw_bikecarsd_selected_date = isset( $sd_input_data_sabitized['rbfw_bikecarsd_selected_date'] ) ? $sd_input_data_sabitized['rbfw_bikecarsd_selected_date'] : '';
                $bikecarsd_selected_date      = isset( $sd_input_data_sabitized['rbfw_bikecarsd_selected_date'] ) ? $sd_input_data_sabitized['rbfw_bikecarsd_selected_date'] : '';
                $rbfw_bikecarsd_selected_time = isset( $sd_input_data_sabitized['rbfw_start_time'] ) ? $sd_input_data_sabitized['rbfw_start_time'] : '';

                /* The booking forms post the date as Y-m-d and the pickup time as one of the
                   item's slot values ("H:i" or "h:i A"). Anything else is refused, so the
                   availability check and the end time always work from a real date and time. */
                if ( ! $this->rbfw_sd_is_valid_date( $bikecarsd_selected_date ) ) {
                    return new WP_Error( 'rbfw_invalid_date', esc_html__( 'Please choose a valid rental date.', 'booking-and-rental-manager-for-woocommerce' ) );
                }
                $rbfw_sd_start_clock = $this->rbfw_sd_clock( $rbfw_bikecarsd_selected_time );
                if ( null === $rbfw_sd_start_clock ) {
                    return new WP_Error( 'rbfw_invalid_time', esc_html__( 'Please choose a valid pickup time.', 'booking-and-rental-manager-for-woocommerce' ) );
                }

                /* The end date/time is always worked out on the server below, from the chosen
                   option; the posted rbfw_end_date / rbfw_end_time are not used. */
                $end_date = $bikecarsd_selected_date;
                $end_time = '';

                // Single-day items with the time-based shared stock count units per booking window.
                $rbfw_sd_is_timely   = ( 'bike_car_sd' === $rbfw_rent_type && 'on' === get_post_meta( $rbfw_id, 'manage_inventory_as_timely', true ) );
                // The item's own rental options, keyed by name: the only names a booking may use.
                $rbfw_sd_options     = $this->rbfw_sd_rental_options( $rbfw_id );
                $rbfw_start_datetime = $rbfw_bikecarsd_selected_date;

                /* Single-day item variations: the per-value steppers REPLACE the standalone
                   Quantity selector (the booking script hides it while they are on screen),
                   so the units they describe (each group's own total; groups such as Size
                   and Colour describe the same units) are how many units are being rented.
                   Derive the base quantity from them here, server-side, so the cart price is
                   authoritative and cannot be lowered — or raised — by the browser.

                   2.7.4 forced this to 1 ("charge the base rate once"): renting two bikes then
                   cost the same as renting one, and the item-level timely stock was only
                   decremented by a single unit, so the remaining units stayed bookable. The
                   per-value surcharge is still added separately below, and per-value stock is
                   still enforced from rbfw_variation_info, so neither is double counted. */
                $rbfw_variation_units = $this->rbfw_variation_choice_units( $rbfw_id, isset( $sd_input_data_sabitized['rbfw_variation_qty'] ) ? $sd_input_data_sabitized['rbfw_variation_qty'] : array() );
                if ( is_wp_error( $rbfw_variation_units ) ) {
                    return $rbfw_variation_units;
                }
                if ( null !== $rbfw_variation_units ) {
                    $rbfw_item_quantity = $rbfw_variation_units;
                }

                $rbfw_type_info_all = ( isset( $sd_input_data_sabitized['rbfw_bikecarsd_info'] ) && is_array( $sd_input_data_sabitized['rbfw_bikecarsd_info'] ) ) ? $sd_input_data_sabitized['rbfw_bikecarsd_info'] : [];
                $rbfw_type_info = array();
                /* The chosen rental option arrives by NAME and picks both the price and the
                   duration, so it must be one of this item's own options. */
                $rbfw_unknown_option = new WP_Error( 'rbfw_invalid_rental_option', esc_html__( 'The selected rental option is not available for this item. Please reload the page and choose again.', 'booking-and-rental-manager-for-woocommerce' ) );
                if ( isset( $sd_input_data_sabitized['service_type'] ) ) {
                    // The chosen service/duration is booked once per unit: at least one unit, and
                    // after any variation-derived quantity above has had its say.
                    $rbfw_item_quantity = $this->rbfw_posted_quantity( $rbfw_item_quantity, 1 );
                    if ( is_wp_error( $rbfw_item_quantity ) ) {
                        return $rbfw_item_quantity;
                    }
                    $rbfw_option_name = $this->rbfw_sd_match_option( $rbfw_sd_options, $sd_input_data_sabitized['service_type'] );
                    if ( null === $rbfw_option_name ) {
                        return $rbfw_unknown_option;
                    }
                    $rbfw_type_info[ $rbfw_option_name ] = $rbfw_item_quantity;
                } else {
                    foreach ( $rbfw_type_info_all as $rbfw_type_row ) {
                        if ( ! is_array( $rbfw_type_row ) || empty( $rbfw_type_row['rent_type'] ) ) {
                            continue;
                        }
                        $rent_qty = $this->rbfw_posted_quantity( isset( $rbfw_type_row['qty'] ) ? $rbfw_type_row['qty'] : 0 );
                        if ( is_wp_error( $rent_qty ) ) {
                            return $rent_qty;
                        }
                        if ( $rent_qty > 0 ) {
                            $rbfw_option_name = $this->rbfw_sd_match_option( $rbfw_sd_options, $rbfw_type_row['rent_type'] );
                            if ( null === $rbfw_option_name ) {
                                return $rbfw_unknown_option;
                            }
                            $rbfw_type_info[ $rbfw_option_name ] = $rent_qty;
                        }
                    }
                    /* Stock (time-based stock and location stock) counts rbfw_item_quantity
                       units, so it has to be the number of units priced here, not a separately
                       posted figure. Chosen variations must describe those same units. */
                    if ( ! empty( $rbfw_type_info ) ) {
                        $rbfw_item_quantity = array_sum( $rbfw_type_info );
                        if ( null !== $rbfw_variation_units && $rbfw_variation_units !== $rbfw_item_quantity ) {
                            return $this->rbfw_variation_choice_error();
                        }
                    }
                }
                // Every booking form requires a rental option before it can be sent.
                if ( empty( $rbfw_type_info ) ) {
                    return new WP_Error( 'rbfw_no_rental_option', esc_html__( 'Please choose a rental option.', 'booking-and-rental-manager-for-woocommerce' ) );
                }

                /* Derive the end date/time from the selected option on the SERVER. The browser
                   used to post it (and once parsed a 12-hour pickup time as 24-hour, which made
                   the stored interval run backwards and defeated the timely stock check).
                   - Duration options end at start + the configured duration.
                   - "Specific duration" options (time-based stock) run between the option's own
                     configured clock times; an end before the start rolls over to the next day.
                   - Without either, the booking ends on its start date, as the forms always did. */
                $rbfw_type_names      = array_keys( $rbfw_type_info );
                $rbfw_selected_option = $rbfw_sd_options[ $rbfw_type_names[0] ];
                if ( 'on' === get_post_meta( $rbfw_id, 'enable_specific_duration', true ) ) {
                    if ( $rbfw_sd_is_timely ) {
                        $rbfw_slot_start = isset( $rbfw_selected_option['start_time'] ) && is_scalar( $rbfw_selected_option['start_time'] ) ? trim( (string) $rbfw_selected_option['start_time'] ) : '';
                        $rbfw_slot_end   = isset( $rbfw_selected_option['end_time'] ) && is_scalar( $rbfw_selected_option['end_time'] ) ? trim( (string) $rbfw_selected_option['end_time'] ) : '';
                        if ( '' !== $rbfw_slot_start && null !== $this->rbfw_sd_clock( $rbfw_slot_start ) ) {
                            $rbfw_bikecarsd_selected_time = $rbfw_slot_start;
                            $rbfw_sd_start_clock          = $this->rbfw_sd_clock( $rbfw_slot_start );
                        }
                        if ( '' !== $rbfw_slot_end && null !== $this->rbfw_sd_clock( $rbfw_slot_end ) ) {
                            $end_time = $rbfw_slot_end;
                            if ( '' !== $rbfw_sd_start_clock && $this->rbfw_sd_clock( $rbfw_slot_end ) < $rbfw_sd_start_clock ) {
                                $end_date = gmdate( 'Y-m-d', strtotime( $bikecarsd_selected_date . ' +1 day' ) );
                            }
                        }
                    }
                } else {
                    $duration = isset( $rbfw_selected_option['duration'] ) ? (int) $rbfw_selected_option['duration'] : 0;
                    $d_type   = ! empty( $rbfw_selected_option['d_type'] ) ? $rbfw_selected_option['d_type'] : 'Days';
                    if ( $duration > 0 ) {
                        // Both parts were validated above, so this cannot throw.
                        $start_date_time = new DateTime( $bikecarsd_selected_date . ' ' . ( '' !== $rbfw_sd_start_clock ? $rbfw_sd_start_clock : '00:00:00' ) );
                        $total_hours     = ( $d_type == 'Hours' ? $duration : ( $d_type == 'Days' ? $duration * 24 : ( $d_type == 'Weeks' ? $duration * 24 * 7 : $duration * 24 * 30 ) ) );
                        $start_date_time->modify( "+$total_hours hours" );
                        $end_date = $start_date_time->format( 'Y-m-d' );
                        $end_time = $start_date_time->format( 'H:i:s' );
                    } elseif ( $rbfw_sd_is_timely ) {
                        // No configured duration: the form ended the booking where it started.
                        $end_time = '' !== $rbfw_sd_start_clock ? $rbfw_sd_start_clock : '00:00:00';
                    }
                }

                $rbfw_bikecarsd_duration_price                   = $rbfw_bikecarsd->rbfw_bikecarsd_price_calculation( $rbfw_id, $rbfw_type_info, $rbfw_service_info, 'rbfw_bikecarsd_duration_price' , $bikecarsd_selected_date);
                $rbfw_bikecarsd_service_price                    = $rbfw_bikecarsd->rbfw_bikecarsd_price_calculation( $rbfw_id, $rbfw_type_info, $rbfw_service_info, 'rbfw_bikecarsd_service_price' );

                /* Defence in depth: options with a positive configured price must produce a
                   rental charge; a computed 0.00 for them is refused. Options priced at 0
                   (including a seasonal price of 0, resolved exactly as
                   rbfw_bikecarsd_price_calculation() does) stay free. */
                $rbfw_sp_prices = ( function_exists( 'is_plugin_active' ) && is_plugin_active( 'booking-and-rental-manager-seasonal-pricing/rent-seasonal-pricing.php' ) )
                    ? get_post_meta( $rbfw_id, 'rbfw_bike_car_sd_data_sp', true ) : '';
                $rbfw_configured_rent = 0.0;
                foreach ( $rbfw_type_info as $rbfw_option_name => $rbfw_option_qty ) {
                    $rbfw_unit_price = isset( $rbfw_sd_options[ $rbfw_option_name ]['price'] ) ? (float) $rbfw_sd_options[ $rbfw_option_name ]['price'] : 0.0;
                    if ( $rbfw_sp_prices && is_array( $rbfw_sp_prices ) ) {
                        $rbfw_season_price = check_seasonal_price_sd( $bikecarsd_selected_date, $rbfw_sp_prices, $rbfw_option_name );
                        if ( $rbfw_season_price ) {
                            $rbfw_unit_price = (float) $rbfw_season_price;
                        }
                    }
                    $rbfw_configured_rent += $rbfw_unit_price * (int) $rbfw_option_qty;
                }
                if ( $rbfw_configured_rent > 0 && (float) $rbfw_bikecarsd_duration_price <= 0 ) {
                    return new WP_Error( 'rbfw_unpriced_rental', esc_html__( 'This rental option could not be priced. Please reload the page and try again.', 'booking-and-rental-manager-for-woocommerce' ) );
                }



                $sub_total_price = $rbfw_bikecarsd_duration_price + $rbfw_bikecarsd_service_price;



                $rbfw_management_info_all = (isset( $sd_input_data_sabitized['rbfw_management_info'] ) && is_array( $sd_input_data_sabitized['rbfw_management_info'] ) ) ? $sd_input_data_sabitized['rbfw_management_info'] : [];

                $rbfw_management_price = 0;
                $rbfw_management_info             = array();
                $selected_management_fees = array();
                if ( ! empty( $rbfw_management_info_all ) ) {
                    foreach ( $rbfw_management_info_all as $key => $value ) {
                        $service_label = ! empty( $value['label'] ) ? $value['label'] : '';
                        $is_checked  = ! empty( $value['is_checked'] ) ? $value['is_checked'] : 0;
                        if ( $service_label && $is_checked == 'yes' ) {
                            $selected_management_fees[ $service_label ] = true;
                        }
                    }
                }

                $rbfw_fee_data = rbfw_get_enabled_fee_data( $rbfw_id );
                foreach ( $rbfw_fee_data as $fee ) {
                    $service_label = ! empty( $fee['label'] ) ? $fee['label'] : '';
                    $priority = ! empty( $fee['priority'] ) ? $fee['priority'] : 'optional';
                    if ( $service_label && ( isset( $selected_management_fees[ $service_label ] ) || $priority == 'required' ) ) {
                        $price = ! empty( $fee['amount'] ) ? (float) $fee['amount'] : 0;
                        $price_type = ! empty( $fee['calculation_type'] ) ? $fee['calculation_type'] : 'fixed';
                        $refundable = ! empty( $fee['refundable'] ) ? $fee['refundable'] : 'no';
                        if ( $price_type === 'percentage' ) {
                            $fee_total = ( $price / 100 ) * $sub_total_price;
                            $rbfw_management_price += $fee_total;
                            $rbfw_management_info[ $service_label ] = array( 'price' => $fee_total, 'price_desc' => wc_price( $fee_total ), 'refundable' => $refundable );
                        } else {
                            $rbfw_management_price += $price;
                            $rbfw_management_info[ $service_label ] = array( 'price' => $price, 'price_desc' => wc_price( $price ), 'refundable' => $refundable );
                        }
                    }
                }




                $rbfw_pickup_point                               = $validated_pickup_point;
                $rbfw_dropoff_point                              = $validated_dropoff_point;
                list( $rbfw_management_info, $rbfw_management_price ) = rbfw_apply_location_charge( $rbfw_id, $rbfw_pickup_point, $rbfw_management_info, $rbfw_management_price );
                /* Delivery & Collection. Priced server-side from the configured bands —
                   the form only says WHICH legs were asked for and how far away the
                   customer is, exactly like the optional fees resolved above. */
                list( $rbfw_management_info, $rbfw_management_price ) = rbfw_apply_delivery_charge( $rbfw_id, $sd_input_data_sabitized, $rbfw_management_info, $rbfw_management_price );

                /* Item Variations (Single Day): per-value quantity steppers submit
                   rbfw_variation_qty[field_id][value_name] = qty. Build one cart entry
                   per chosen size (qty > 0) carrying its per-unit surcharge price -- the
                   same flat shape rbfw_room_info uses -- so per-size stock can be enforced
                   by rbfw_check_rental_availability() and each size shows in cart/order.
                   Mirrors the multi-day capture block below in this same function. */
                $variation_data           = get_post_meta( $rbfw_id, 'rbfw_variations_data', true );
                $variation_info           = [];
                $rbfw_variation_surcharge = 0.0;
                $rbfw_variation_qty_input = ( isset( $sd_input_data_sabitized['rbfw_variation_qty'] ) && is_array( $sd_input_data_sabitized['rbfw_variation_qty'] ) ) ? $sd_input_data_sabitized['rbfw_variation_qty'] : [];
                if ( ! empty( $variation_data ) && is_array( $variation_data ) ) {
                    $i = 0;
                    foreach ( $variation_data as $level_one_arr ) {
                        // Skip incomplete/legacy variation rows (missing id or values).
                        if ( ! is_array( $level_one_arr ) || empty( $level_one_arr['field_id'] ) || empty( $level_one_arr['value'] ) || ! is_array( $level_one_arr['value'] ) ) {
                            continue;
                        }
                        $field_id    = $level_one_arr['field_id'];
                        $field_label = isset( $level_one_arr['field_label'] ) ? $level_one_arr['field_label'] : '';
                        $qty_map     = ( isset( $rbfw_variation_qty_input[ $field_id ] ) && is_array( $rbfw_variation_qty_input[ $field_id ] ) ) ? $rbfw_variation_qty_input[ $field_id ] : [];
                        foreach ( $level_one_arr['value'] as $level_two_arr_value ) {
                            $level_two_name = isset( $level_two_arr_value['name'] ) ? $level_two_arr_value['name'] : '';
                            if ( '' === $level_two_name ) {
                                continue;
                            }
                            $chosen_qty = isset( $qty_map[ $level_two_name ] ) ? max( 0, (int) $qty_map[ $level_two_name ] ) : 0;
                            if ( $chosen_qty <= 0 ) {
                                continue;
                            }
                            /* Priced against the rent types actually booked (normalised to
                               per-unit duration weights so multi-unit bookings are never
                               multiplied by item quantity twice). Values with no per-duration
                               price fall back to the single flat surcharge, unchanged. */
                            $rbfw_sd_var_units         = function_exists( 'rbfw_sd_variation_duration_units' ) ? rbfw_sd_variation_duration_units( $rbfw_type_info ) : $rbfw_type_info;
                            $unit_price                = rbfw_calc_variation_surcharge( $rbfw_id, $level_two_name, $rbfw_sd_var_units );
                            $variation_info[ $i ]      = array(
                                'field_id'    => $field_id,
                                'field_label' => $field_label,
                                'field_value' => $level_two_name,
                                'qty'         => $chosen_qty,
                                'price'       => $unit_price,
                            );
                            $rbfw_variation_surcharge += $unit_price * $chosen_qty;
                            $i ++;
                        }
                    }
                }
                // Per-unit variant surcharge adds on top of the quantity-scaled duration price.
                $sub_total_price += $rbfw_variation_surcharge;

                $rbfw_bikecarsd_ticket_info                      = $rbfw_bikecarsd->rbfw_bikecarsd_ticket_info( $rbfw_id, $rbfw_start_datetime, $end_date, $rbfw_type_info, $rbfw_service_info, $rbfw_bikecarsd_selected_time, $rbfw_regf_info, $rbfw_pickup_point, $rbfw_dropoff_point, $end_time, $rbfw_item_quantity , $bikecarsd_selected_date , $rbfw_management_info , $rbfw_management_price, $variation_info);

                $sub_total_price                                 = apply_filters( 'rbfw_cart_base_price', $sub_total_price );
                $security_deposit                                = rbfw_security_deposit( $rbfw_id, $sub_total_price, array_sum( array_map( 'absint', $rbfw_type_info ) ) );
                $total_price                                     = $sub_total_price + $rbfw_management_price;

                $cart_item_data['rbfw_item_quantity']            = $rbfw_item_quantity;
                $cart_item_data['rbfw_pickup_point']             = $rbfw_pickup_point;
                $cart_item_data['rbfw_dropoff_point']            = $rbfw_dropoff_point;
                $cart_item_data['rbfw_start_datetime']           = $rbfw_start_datetime;
                $cart_item_data['rbfw_end_datetime']             = $end_date . ' ' . $end_time;
                $cart_item_data['rbfw_start_date']               = $bikecarsd_selected_date;
                $cart_item_data['rbfw_start_time']               = $rbfw_bikecarsd_selected_time;
                $cart_item_data['rbfw_end_date']                 = $end_date;
                $cart_item_data['rbfw_end_time']                 = $end_time;
                $cart_item_data['rbfw_type_info']                = $rbfw_type_info;
                $cart_item_data['rbfw_variation_info']           = $variation_info;
                $cart_item_data['rbfw_variation_surcharge']      = $rbfw_variation_surcharge;
                $cart_item_data['rbfw_service_info']             = $rbfw_service_info;
                $cart_item_data['rbfw_bikecarsd_duration_price'] = $rbfw_bikecarsd_duration_price;
                $cart_item_data['rbfw_bikecarsd_service_price']  = $rbfw_bikecarsd_service_price;
                $cart_item_data['rbfw_ticket_info']              = $rbfw_bikecarsd_ticket_info;
                $cart_item_data['rbfw_management_info']          = $rbfw_management_info;
                $cart_item_data['rbfw_management_price']          = $rbfw_management_price;
                /* Delivery record travels with the cart item so it survives into the
                   order line and then the rbfw_order mirror as flat, readable meta. */
                $cart_item_data = array_merge( $cart_item_data, rbfw_delivery_cart_data( $rbfw_id, $sd_input_data_sabitized ) );
                $cart_item_data['security_deposit_amount']       = $security_deposit['security_deposit_amount'];
                $cart_item_data['security_deposit_desc']         = $security_deposit['security_deposit_desc'];

            }elseif ( $rbfw_rent_type == 'multiple_items' ) {

                $start_date                = isset( $sd_input_data_sabitized['rbfw_pickup_start_date'] ) ? $sd_input_data_sabitized['rbfw_pickup_start_date'] : '';
                $start_time                = isset( $sd_input_data_sabitized['rbfw_pickup_start_time'] ) ? $sd_input_data_sabitized['rbfw_pickup_start_time'] : '';
                $pickup_datetime           = gmdate( 'Y-m-d H:i', strtotime( $start_date . ' ' . $start_time ) );
                $durationType = isset( $sd_input_data_sabitized['durationType'] ) ? sanitize_text_field( $sd_input_data_sabitized['durationType'] ) : '';
                $durationQty  = isset( $sd_input_data_sabitized['durationQty'] ) ? max( 1, absint( $sd_input_data_sabitized['durationQty'] ) ) : 1;
                $duration_error = $this->rbfw_multi_items_duration_error( $rbfw_id, $durationType );
                if ( $duration_error ) {
                    return $duration_error;
                }
                try {
                    $start_date_time = new DateTime($start_date.' '.$start_time);
                } catch ( Exception $e ) {
                    $start_date_time = new DateTime();
                }
                $total_hours = ($durationType == 'hourly' ? $durationQty : ($durationType == 'daily' ? $durationQty * 24 :($durationType == 'weekly'?$durationQty * 24 * 7: $durationQty * 24 * 30)));
                if ( $total_hours / 24 > rbfw_max_booking_range_days() ) {
                    return new WP_Error( 'rbfw_booking_too_long', esc_html( rbfw_booking_range_message() ) );
                }

                $start_date_time->modify("+$total_hours hours");
                $end_date = $start_date_time->format('Y-m-d');
                $end_time = $start_date_time->format('H:i:s');
                $dropoff_datetime = gmdate('Y-m-d H:i', strtotime($end_date . ' ' . $end_time));
                // The posted time must not move the end away from the chosen date either.
                if ( rbfw_booking_range_too_long( $start_date, $end_date ) ) {
                    return new WP_Error( 'rbfw_booking_too_long', esc_html( rbfw_booking_range_message() ) );
                }

                $rbfw_pickup_point         = $validated_pickup_point;
                $rbfw_dropoff_point        = $validated_dropoff_point;
                $rbfw_duration_md       = isset( $sd_input_data_sabitized['rbfw_duration_md'] ) ? $sd_input_data_sabitized['rbfw_duration_md'] : '';

                try {
                    $pickup  = new DateTime($pickup_datetime);
                    $dropoff = new DateTime($dropoff_datetime);
                } catch ( Exception $e ) {
                    $pickup  = new DateTime();
                    $dropoff = new DateTime();
                }
                $interval = $pickup->diff($dropoff);
                $total_days = $interval->days ? absint( $interval->days ) : 1;

                $submitted_multiple_items = (isset( $sd_input_data_sabitized['multiple_items_info'] ) && is_array( $sd_input_data_sabitized['multiple_items_info'] ) ) ? $sd_input_data_sabitized['multiple_items_info'] : [];
                $prepared_multiple_items  = $this->rbfw_prepare_multi_items_from_post( $rbfw_id, $submitted_multiple_items, $durationType, $durationQty, $start_date, $total_days );
                if ( is_wp_error( $prepared_multiple_items ) ) {
                    return $prepared_multiple_items;
                }
                $multiple_items_info      = $prepared_multiple_items['items'];
                $rbfw_multi_item_price    = $prepared_multiple_items['total'];

                $submitted_category_wise_info = isset( $sd_input_data_sabitized['rbfw_category_wise_info'] ) ? $sd_input_data_sabitized['rbfw_category_wise_info'] : [];
                $prepared_category_wise_info  = $this->rbfw_prepare_multi_item_addons_from_post( $rbfw_id, $submitted_category_wise_info, $total_days );
                $rbfw_category_wise_info      = $prepared_category_wise_info['items'];
                $rbfw_category_wise_price     = $prepared_category_wise_info['total'];

                $sub_total_price = $rbfw_multi_item_price + $rbfw_category_wise_price;

                $rbfw_management_info_all = (isset( $sd_input_data_sabitized['rbfw_management_info'] ) && is_array( $sd_input_data_sabitized['rbfw_management_info'] ) ) ? $sd_input_data_sabitized['rbfw_management_info'] : [];
                $prepared_management_info = $this->rbfw_prepare_multi_item_fees_from_post( $rbfw_id, $rbfw_management_info_all, $sub_total_price );
                $rbfw_management_info     = $prepared_management_info['items'];
                $rbfw_management_price    = $prepared_management_info['total'];
                list( $rbfw_management_info, $rbfw_management_price ) = rbfw_apply_location_charge( $rbfw_id, $rbfw_pickup_point, $rbfw_management_info, $rbfw_management_price );
                /* Delivery & Collection. Priced server-side from the configured bands —
                   the form only says WHICH legs were asked for and how far away the
                   customer is, exactly like the optional fees resolved above. */
                list( $rbfw_management_info, $rbfw_management_price ) = rbfw_apply_delivery_charge( $rbfw_id, $sd_input_data_sabitized, $rbfw_management_info, $rbfw_management_price );




                /* Discount Over X Days (advertised on this form by rbfw_discount_ad) was never
                   applied to Multiple Items. Off the items + add-ons, a fixed amount per
                   booking — what the booking summary shows. */
                $discount_arr = rbfw_booking_discount( $rbfw_id, $total_days, $sub_total_price, 1 );
                if ( ! empty( $discount_arr ) ) {
                    $discount_type   = $discount_arr['discount_type'];
                    $discount_amount = (float) $discount_arr['discount_amount'];
                }

                $deposit_quantity = array_sum( array_map( static function ( $item ) { return isset( $item['item_qty'] ) ? absint( $item['item_qty'] ) : 0; }, $multiple_items_info ) );
                $security_deposit                                 = rbfw_security_deposit( $rbfw_id, $sub_total_price, $deposit_quantity );
                $total_price                                      = $sub_total_price + $rbfw_management_price - $discount_amount;
                $rbfw_ticket_info                                 = $this->rbfw_cart_multi_items_ticket_info( $rbfw_id, $start_date, $end_date, $start_time, $end_time, $rbfw_pickup_point, $rbfw_dropoff_point,$total_price, $multiple_items_info , $rbfw_category_wise_info,$total_days,$durationQty, $rbfw_regf_info, $security_deposit,$rbfw_management_info,$rbfw_management_price,$rbfw_multi_item_price);
                // The ticket feeds the order, thank-you page and PDF Discount rows.
                if ( $discount_amount && is_array( $rbfw_ticket_info ) ) {
                    foreach ( $rbfw_ticket_info as $ticket_key => $ticket_row ) {
                        $rbfw_ticket_info[ $ticket_key ]['discount_type']   = $discount_type;
                        $rbfw_ticket_info[ $ticket_key ]['discount_amount'] = $discount_amount;
                    }
                }
                $cart_item_data['rbfw_pickup_point']              = $rbfw_pickup_point;
                $cart_item_data['rbfw_dropoff_point']             = $rbfw_dropoff_point;
                $cart_item_data['rbfw_duration_md']               = $rbfw_duration_md;

                $cart_item_data['rbfw_start_date']                = $start_date;
                $cart_item_data['rbfw_start_time']                = $start_time;
                $cart_item_data['rbfw_end_date']                  = $end_date;
                $cart_item_data['rbfw_end_time']                  = $end_time;
                $cart_item_data['rbfw_start_datetime']            = $pickup_datetime;
                $cart_item_data['rbfw_end_datetime']              = $dropoff_datetime;


                $cart_item_data['multiple_items_info']            = $multiple_items_info;
                $cart_item_data['rbfw_duration_price']            = $rbfw_multi_item_price;

                $cart_item_data['rbfw_category_wise_info']        = $rbfw_category_wise_info;

                $cart_item_data['duration_type']                  = $durationType;
                $cart_item_data['duration_qty']                   = $durationQty;
                $cart_item_data['rbfw_ticket_info']               = $rbfw_ticket_info;
                $cart_item_data['rbfw_management_info']           = $rbfw_management_info;
                $cart_item_data['rbfw_management_price']          = $rbfw_management_price;
                /* Delivery record travels with the cart item so it survives into the
                   order line and then the rbfw_order mirror as flat, readable meta. */
                $cart_item_data = array_merge( $cart_item_data, rbfw_delivery_cart_data( $rbfw_id, $sd_input_data_sabitized ) );
                $cart_item_data['total_days']                     = $total_days;
                $cart_item_data['discount_type']                  = $discount_type;
                $cart_item_data['discount_amount']                = $discount_amount;
                $cart_item_data['security_deposit_amount']        = $security_deposit['security_deposit_amount'];
                $cart_item_data['security_deposit_desc']          = $security_deposit['security_deposit_desc'];

            } else {
                global $rbfw;
                /* "Bill base price per variation unit": the per-value steppers replace the
                   standalone Quantity row, so the SUM of the chosen quantities is how many
                   units are rented. Derived here, server-side, so the cart price is
                   authoritative and cannot be lowered — or raised — by the browser. Left
                   alone (base billed once, variations as add-ons) unless the item opts in. */
                $rbfw_variation_units = $this->rbfw_variation_choice_units( $rbfw_id, isset( $sd_input_data_sabitized['rbfw_variation_qty'] ) ? $sd_input_data_sabitized['rbfw_variation_qty'] : array() );
                if ( is_wp_error( $rbfw_variation_units ) ) {
                    return $rbfw_variation_units;
                }
                // Without the multiplier the variations are add-ons and the base is billed for
                // the booked quantity as before; the choices themselves are still validated.
                if ( null !== $rbfw_variation_units && rbfw_variations_multiply_base( $rbfw_id ) ) {
                    $rbfw_item_quantity = $rbfw_variation_units;
                }
                // Multiplies the duration, service and fee prices below: a zero quantity would price
                // the whole booking at nothing while still taking the dates.
                $rbfw_item_quantity        = $this->rbfw_posted_quantity( $rbfw_item_quantity, 1 );
                if ( is_wp_error( $rbfw_item_quantity ) ) {
                    return $rbfw_item_quantity;
                }
                $start_date                = isset( $sd_input_data_sabitized['rbfw_pickup_start_date'] ) ? $sd_input_data_sabitized['rbfw_pickup_start_date'] : '';

                $rbfw_count_extra_day_enable = $rbfw->get_option_trans('rbfw_count_extra_day_enable', 'rbfw_basic_gen_settings', 'on');
                $rbfw_enable_time_picker  = get_post_meta( $rbfw_id, 'rbfw_enable_time_picker', true ) ? get_post_meta( $rbfw_id, 'rbfw_enable_time_picker', true ) : '';
                $end_date = isset($sd_input_data_sabitized['rbfw_pickup_end_date']) ? $sd_input_data_sabitized['rbfw_pickup_end_date'] : '';
             /*   if($rbfw_count_extra_day_enable=='on' && $rbfw_enable_time_picker=='no') {
                    $date = new DateTime($end_date);
                    $date->modify("+1 day");
                    $end_date = $date->format("Y-m-d");
                }*/
                $start_time                = isset( $sd_input_data_sabitized['rbfw_pickup_start_time'] ) ? $sd_input_data_sabitized['rbfw_pickup_start_time'] : '';
                $end_time                  = isset( $sd_input_data_sabitized['rbfw_pickup_end_time'] ) ? $sd_input_data_sabitized['rbfw_pickup_end_time'] : '';


                $pickup_datetime           = gmdate( 'Y-m-d H:i', strtotime( $start_date . ' ' . $start_time ) );
                $dropoff_datetime          = gmdate( 'Y-m-d H:i', strtotime( $end_date . ' ' . $end_time ) );
                if ( rbfw_booking_range_too_long( $start_date, $end_date ) ) {
                    return new WP_Error( 'rbfw_booking_too_long', esc_html( rbfw_booking_range_message() ) );
                }
                if ( rbfw_booking_range_too_long( $pickup_datetime, $dropoff_datetime ) ) {
                    return new WP_Error( 'rbfw_booking_too_long', esc_html( rbfw_booking_range_message() ) );
                }
                if ( empty( $start_date ) || empty( $end_date ) || false === strtotime( $start_date ) || false === strtotime( $end_date ) || strtotime( $pickup_datetime ) > strtotime( $dropoff_datetime ) || strtotime( $start_date ) > strtotime( $end_date ) ) {
                    return new WP_Error( 'rbfw_invalid_dates', esc_html__( 'Return date/time cannot be earlier than pickup date/time.', 'booking-and-rental-manager-for-woocommerce' ) );
                }
                $rbfw_pickup_point         = $validated_pickup_point;
                $rbfw_dropoff_point        = $validated_dropoff_point;
                $rbfw_duration_md       = isset( $sd_input_data_sabitized['rbfw_duration_md'] ) ? $sd_input_data_sabitized['rbfw_duration_md'] : '';
                // Derive time-slot mode from the item's server-side setting so a client
                // cannot bypass Count Extra Day by sending rbfw_enable_time_slot=yes or
                // omitting it. Date-only search bookings may still force 'no' on items
                // that enable a time picker.
                $posted_time_slot          = isset( $sd_input_data_sabitized['rbfw_enable_time_slot'] ) ? $sd_input_data_sabitized['rbfw_enable_time_slot'] : '';
                $rbfw_enable_time_slot     = ( 'yes' === $rbfw_enable_time_picker && 'no' !== $posted_time_slot ) ? 'yes' : 'no';
                $duration_price_info       = rbfw_md_duration_price_calculation( $rbfw_id, $pickup_datetime, $dropoff_datetime, $start_date, $end_date, $start_time, $end_time, $rbfw_enable_time_slot );

                $duration_price_individual = $duration_price_info['duration_price'];
                $duration_price            = $duration_price_info['duration_price'] * $rbfw_item_quantity;
                $total_days                = $duration_price_info['total_days'];
                /* service price start for multiple days */
                $rbfw_service_price = 0;
                $rbfw_service_infos_post = isset( $sd_input_data_sabitized['rbfw_service_price_data'] ) ? $sd_input_data_sabitized['rbfw_service_price_data'] : [];
                $rbfw_service_infos = [];

                /*
                 * SECURITY: the per-service unit price and price type are taken from the
                 * item's stored configuration (rbfw_service_category_price), NEVER from the
                 * request. The form posts rbfw_service_price_data[..][price], but trusting it
                 * would let any visitor set an arbitrary/negative price and force the order
                 * total to pennies. We only honour the customer's selection (which service +
                 * quantity); the price is re-derived server-side and unknown services are
                 * not charged.
                 */
                $rbfw_trusted_service_prices = rbfw_get_trusted_category_service_prices( $rbfw_id );

                if ( ! empty( $rbfw_service_infos_post ) && is_array( $rbfw_service_infos_post ) ) {
                    foreach ( $rbfw_service_infos_post as $key_cat => $value ) {
                        if ( ! is_array( $value ) ) {
                            continue;
                        }
                        $cat_title                       = isset( $value['cat_title'] ) ? $value['cat_title'] : '';
                        $rbfw_service_infos[ $cat_title ] = [];
                        foreach ( $value as $key_ser => $item ) {
                            // The category-level "cat_title" entry is a string; only service rows are arrays
                            // carrying the [name] field posted by forms/multi-day-registration.php.
                            if ( 'cat_title' === $key_ser || ! is_array( $item ) || empty( $item['name'] ) ) {
                                continue;
                            }
                            $service_qty = $this->rbfw_posted_quantity( isset( $item['quantity'] ) ? $item['quantity'] : 0 );
                            if ( is_wp_error( $service_qty ) ) {
                                return $service_qty;
                            }
                            if ( $service_qty <= 0 ) {
                                continue; // service not selected
                            }
                            $service_name = (string) $item['name'];
                            // Trusted price/type from stored config; a service not present in the
                            // item's configuration is never charged (posted price is ignored).
                            if ( ! isset( $rbfw_trusted_service_prices[ $cat_title ][ $service_name ] ) ) {
                                continue;
                            }
                            $service_unit_price = $rbfw_trusted_service_prices[ $cat_title ][ $service_name ]['price'];
                            $service_type       = $rbfw_trusted_service_prices[ $cat_title ][ $service_name ]['type'];
                            // Overwrite any request-supplied price/type so the stored order/ticket
                            // record reflects the real, server-derived values.
                            $item['price']              = $service_unit_price;
                            $item['service_price_type'] = $service_type;
                            $rbfw_service_infos[ $cat_title ][] = $item;
                            if ( 'day_wise' === $service_type ) {
                                $rbfw_service_price += $service_unit_price * $service_qty * $total_days;
                            } else {
                                $rbfw_service_price += $service_unit_price * $service_qty;
                            }
                        }
                    }
                }


                $rbfw_service_infos_new = [];
                foreach ( $rbfw_service_infos as $item_s ) {
                    if ( ! empty( $item_s ) ) {
                        $rbfw_service_infos_new = $rbfw_service_infos;
                    }
                }
                $rbfw_service_infos = $rbfw_service_infos_new;
                /*
                 * Not multiplied by the item quantity: each service row has its own quantity
                 * stepper, so "2 x Child Seat" on 2 bikes is 2 seats, not 4. The form total,
                 * the cart/order breakdown ("price x qty x days") and the service stock
                 * already count it that way; multiplying here charged every service once
                 * per booked unit on top.
                 */
                /* service price end for multiple days */
                $rbfw_extra_service_price = 0;
                $rbfw_duration_price      = $duration_price;
                $rbfw_extra_service_data  = get_post_meta( $rbfw_id, 'rbfw_extra_service_data', true ) ? get_post_meta( $rbfw_id, 'rbfw_extra_service_data', true ) : '';
                if ( ! empty( $rbfw_extra_service_data ) ) {
                    $extra_services = array_column( $rbfw_extra_service_data, 'service_price', 'service_name' );
                } else {
                    $extra_services = array();
                }
                foreach ( $rbfw_service_info as $key => $value ) {
                    $service_name = $key; //Service1
                    if ( array_key_exists( $service_name, $extra_services ) ) { // if Service1 exist in array
                        if ( $rbfw_item_quantity > 1 && (int) $extra_services[ $service_name ] == 1 && $rbfw_enable_extra_service_qty != 'yes' ) {
                            $rbfw_extra_service_price +=  $rbfw_item_quantity * (float) $value; // quantity * price
                        } else {
                            $rbfw_extra_service_price +=  $extra_services[ $service_name ] * (float) $value; // quantity * price
                        }
                    }
                }
                /* Item Variations (Multi Day): per-value quantity steppers submit
                   rbfw_variation_qty[field_id][value_name] = qty. Mirror of the single-day
                   capture above -- one flat entry per chosen size with its per-unit
                   surcharge, so stock is enforced per size and each shows in cart/order. */
                $variation_data           = get_post_meta( $rbfw_id, 'rbfw_variations_data', true );
                $variation_info           = [];
                $rbfw_variation_surcharge = 0.0;
                $rbfw_variation_qty_input = ( isset( $sd_input_data_sabitized['rbfw_variation_qty'] ) && is_array( $sd_input_data_sabitized['rbfw_variation_qty'] ) ) ? $sd_input_data_sabitized['rbfw_variation_qty'] : [];
                if ( ! empty( $variation_data ) && is_array( $variation_data ) ) {
                    $i = 0;
                    foreach ( $variation_data as $level_one_arr ) {
                        // Skip incomplete/legacy variation rows (missing id or values)
                        // so they cannot raise "Undefined array key" notices here.
                        if ( ! is_array( $level_one_arr ) || empty( $level_one_arr['field_id'] ) || empty( $level_one_arr['value'] ) || ! is_array( $level_one_arr['value'] ) ) {
                            continue;
                        }
                        $field_id    = $level_one_arr['field_id'];
                        $field_label = isset( $level_one_arr['field_label'] ) ? $level_one_arr['field_label'] : '';
                        $qty_map     = ( isset( $rbfw_variation_qty_input[ $field_id ] ) && is_array( $rbfw_variation_qty_input[ $field_id ] ) ) ? $rbfw_variation_qty_input[ $field_id ] : [];
                        foreach ( $level_one_arr['value'] as $level_two_arr_value ) {
                            $level_two_name = isset( $level_two_arr_value['name'] ) ? $level_two_arr_value['name'] : '';
                            if ( '' === $level_two_name ) {
                                continue;
                            }
                            $chosen_qty = isset( $qty_map[ $level_two_name ] ) ? max( 0, (int) $qty_map[ $level_two_name ] ) : 0;
                            if ( $chosen_qty <= 0 ) {
                                continue;
                            }
                            /* Priced through the item's own duration engine with this
                               value's rates, so a value charging per day bills per booked
                               day under the same rules as the base price. Values with no
                               per-duration price keep the single flat surcharge. */
                            $unit_price                = rbfw_get_variation_md_surcharge( $rbfw_id, $level_two_name, $pickup_datetime, $dropoff_datetime, $rbfw_enable_time_slot );
                            $variation_info[ $i ]      = array(
                                'field_id'    => $field_id,
                                'field_label' => $field_label,
                                'field_value' => $level_two_name,
                                'qty'         => $chosen_qty,
                                'price'       => $unit_price,
                            );
                            $rbfw_variation_surcharge += $unit_price * $chosen_qty;
                            $i ++;
                        }
                    }
                }



                // Per-unit variant surcharge adds on top of the quantity-scaled duration price.
                $sub_total_price = $rbfw_duration_price + $rbfw_service_price + $rbfw_extra_service_price + $rbfw_variation_surcharge;

                $rbfw_management_info_all = (isset( $sd_input_data_sabitized['rbfw_management_info'] ) && is_array( $sd_input_data_sabitized['rbfw_management_info'] ) ) ? $sd_input_data_sabitized['rbfw_management_info'] : [];

                $rbfw_management_price = 0;
                $rbfw_management_info             = array();
                $selected_management_fees = array();
                if ( ! empty( $rbfw_management_info_all ) ) {
                    foreach ( $rbfw_management_info_all as $key => $value ) {
                        $service_label = ! empty( $value['label'] ) ? $value['label'] : '';
                        $is_checked  = ! empty( $value['is_checked'] ) ? $value['is_checked'] : 0;
                        if ( $service_label && $is_checked == 'yes' ) {
                            $selected_management_fees[ $service_label ] = true;
                        }
                    }
                }

                $rbfw_fee_data = rbfw_get_enabled_fee_data( $rbfw_id );
                foreach ( $rbfw_fee_data as $fee ) {
                    $service_label = ! empty( $fee['label'] ) ? $fee['label'] : '';
                    $priority = ! empty( $fee['priority'] ) ? $fee['priority'] : 'optional';
                    if ( $service_label && ( isset( $selected_management_fees[ $service_label ] ) || $priority == 'required' ) ) {
                        $price = ! empty( $fee['amount'] ) ? (float) $fee['amount'] : 0;
                        $price_type = ! empty( $fee['calculation_type'] ) ? $fee['calculation_type'] : 'fixed';
                        $frequency = ! empty( $fee['frequency'] ) ? $fee['frequency'] : 'one-time';
                        $apply_on = ! empty( $fee['apply_on'] ) ? $fee['apply_on'] : 'all-days';
                        $refundable = ! empty( $fee['refundable'] ) ? $fee['refundable'] : 'no';
                        if ( $price_type === 'percentage' ) {
                            $fee_total = ( $price / 100 ) * $sub_total_price;
                            $rbfw_management_price += $fee_total;
                            $rbfw_management_info[ $service_label ] = array( 'price' => $fee_total, 'price_desc' => $price . '% of ' . wc_price( $sub_total_price ), 'refundable' => $refundable );
                        } else {
                            $is_day_wise_fee = in_array( $frequency, array( 'per-day', 'day-wise', 'day_wise' ), true );
                            if ( $is_day_wise_fee ) {
                                $fee_days = ( $apply_on === 'weekends' ) ? rbfw_count_weekend_days( $start_date, $end_date, $total_days ) : $total_days;
                                $fee_total = $price * $rbfw_item_quantity * $fee_days;
                                $rbfw_management_price += $fee_total;
                                $day_desc = ( $apply_on === 'weekends' ) ? $fee_days . ' weekend day(s)' : $fee_days;
                                $rbfw_management_info[ $service_label ] = array( 'price_desc' => wc_price( $price ) . '*' . $rbfw_item_quantity . '*' . $day_desc, 'price' => $fee_total, 'refundable' => $refundable );
                            } else {
                                $fee_total = $price * $rbfw_item_quantity;
                                $rbfw_management_price += $fee_total;
                                $rbfw_management_info[ $service_label ] = array( 'price_desc' => wc_price( $price ) . '*' . $rbfw_item_quantity, 'price' => $fee_total, 'refundable' => $refundable );
                            }
                        }
                    }
                }


                list( $rbfw_management_info, $rbfw_management_price ) = rbfw_apply_location_charge( $rbfw_id, $rbfw_pickup_point, $rbfw_management_info, $rbfw_management_price );
                /* Delivery & Collection. Priced server-side from the configured bands —
                   the form only says WHICH legs were asked for and how far away the
                   customer is, exactly like the optional fees resolved above. */
                list( $rbfw_management_info, $rbfw_management_price ) = rbfw_apply_delivery_charge( $rbfw_id, $sd_input_data_sabitized, $rbfw_management_info, $rbfw_management_price );

                $discount_amount = 0;
                if ( function_exists( 'rbfw_get_discount_array' ) ) {
                    $discount_arr = rbfw_get_discount_array( $rbfw_id, $total_days, $sub_total_price, $rbfw_item_quantity );
                    if ( ! empty( $discount_arr ) ) {
                        $discount_type   = $discount_arr['discount_type'];
                        $discount_amount = $discount_arr['discount_amount'];
                    }
                }
                $security_deposit                                 = rbfw_security_deposit( $rbfw_id, $sub_total_price, $rbfw_item_quantity );
                $total_price                                      = $sub_total_price + $rbfw_management_price - $discount_amount;
                $rbfw_ticket_info                                 = $this->rbfw_cart_ticket_info( $rbfw_id, $start_date, $end_date, $start_time, $end_time, $rbfw_pickup_point, $rbfw_dropoff_point, $rbfw_item_quantity, $rbfw_duration_price, $rbfw_service_price + $rbfw_extra_service_price, $total_price, $rbfw_service_info, $variation_info, $discount_type, $discount_amount, $rbfw_regf_info, $rbfw_service_infos, $total_days, $security_deposit , $rbfw_management_info, $rbfw_management_price);
                $cart_item_data['rbfw_pickup_point']              = $rbfw_pickup_point;
                $cart_item_data['rbfw_dropoff_point']             = $rbfw_dropoff_point;
                $cart_item_data['rbfw_duration_md']               = $rbfw_duration_md;
                $cart_item_data['rbfw_start_date']                = $start_date;
                $cart_item_data['rbfw_start_time']                = $start_time;
                $cart_item_data['rbfw_end_date']                  = $end_date;
                $cart_item_data['rbfw_end_time']                  = $end_time;
                $cart_item_data['rbfw_start_datetime']            = $pickup_datetime;
                $cart_item_data['rbfw_end_datetime']              = $dropoff_datetime;
                $cart_item_data['rbfw_item_quantity']             = $rbfw_item_quantity;
                $cart_item_data['rbfw_service_info']              = $rbfw_service_info;
                $cart_item_data['rbfw_management_info']           = $rbfw_management_info;
                $cart_item_data['rbfw_management_price']           = $rbfw_management_price;
                /* Delivery record travels with the cart item so it survives into the
                   order line and then the rbfw_order mirror as flat, readable meta. */
                $cart_item_data = array_merge( $cart_item_data, rbfw_delivery_cart_data( $rbfw_id, $sd_input_data_sabitized ) );
                $cart_item_data['rbfw_service_infos']             = $rbfw_service_infos;
                $cart_item_data['rbfw_variation_info']            = $variation_info;
                $cart_item_data['rbfw_variation_surcharge']       = $rbfw_variation_surcharge;
                $cart_item_data['rbfw_ticket_info']               = $rbfw_ticket_info;
                $cart_item_data['rbfw_duration_price_individual'] = $duration_price_individual;
                $cart_item_data['rbfw_duration_price']            = $rbfw_duration_price;
                $cart_item_data['rbfw_service_price']             = $rbfw_service_price + $rbfw_extra_service_price;
                $cart_item_data['discount_type']                  = $discount_type;
                $cart_item_data['discount_amount']                = $discount_amount;
                $cart_item_data['security_deposit_amount']        = $security_deposit['security_deposit_amount'];
                $cart_item_data['security_deposit_desc']          = $security_deposit['security_deposit_desc'];
                $cart_item_data['total_days']                     = $total_days;
            }

            $cart_item_data['start_date']    = isset( $start_date ) ? $start_date : '';
            $cart_item_data['end_date']      = $end_date;
            $cart_item_data['rbfw_tp']       = $total_price;
            $cart_item_data['line_total']    = $total_price;
            $cart_item_data['line_subtotal'] = $total_price;

            return apply_filters( 'rbfw_add_cart_function_after', $cart_item_data, $rbfw_id );
        }
        public function rbfw_set_new_cart_price( $cart_object ) {
            global $rbfw;
            foreach ( $cart_object->cart_contents as $key => $value ) {
                $rbfw_id = array_key_exists( 'rbfw_id', $value ) ? $value['rbfw_id'] : 0;
                if ( get_post_type( $rbfw_id ) == $rbfw->get_cpt_name() ) {
                    do_action( 'rbfw_set_cart_item_price', $value, $rbfw_id );
                }
            }
        }
        public  function rbfw_show_cart_items( $item_data, $cart_item ) {
            global $rbfw;
            $rbfw_id = array_key_exists( 'rbfw_id', $cart_item ) ? $cart_item['rbfw_id'] : 0;
            ob_start();

            if ( get_post_type( $rbfw_id ) == $rbfw->get_cpt_name() ) {
                
                include( RBFW_Function::get_template_path( 'cart_page.php' ) );
            }
            $content     = ob_get_clean();
            $item_data[] = array(
                'name'    => '',
                'key'     => '',
                'value'   => $content,
                'display' => '',
            );

            return $item_data;
        }
        public  function rbfw_validation_before_checkout( $posted ) {
            global $woocommerce, $rbfw;
            $items = $woocommerce->cart->get_cart();
            foreach ( $items as $item => $values ) {
                $rbfw_id = array_key_exists( 'rbfw_id', $values ) ? $values['rbfw_id'] : 0;
                if ( get_post_type( $rbfw_id ) == $rbfw->get_cpt_name() ) {
                    do_action( 'rbfw_validate_cart_item', $values, $rbfw_id );
                }
            }
        }
        /**
         * Rebuild the "Variation Information" order-item meta at display time so each value
         * shows its quantity and per-unit price. Works for orders placed before qty/price
         * were stored in the meta HTML, because it reads the raw _rbfw_ticket_info kept on
         * the line item. Only touches the variation meta; every other meta value passes
         * through unchanged.
         *
         * @param string $display_value The formatted meta value WooCommerce is about to show.
         * @param object $meta          The WC_Meta_Data (has ->key / ->value).
         * @param object $item          The WC_Order_Item.
         * @return string
         */
        public function rbfw_variation_meta_with_qty( $display_value, $meta, $item ) {
            if ( ! is_object( $meta ) || ! isset( $meta->key ) || ! is_a( $item, 'WC_Order_Item' ) ) {
                return $display_value;
            }
            $label = function_exists( 'rbfw_string_return' )
                ? rbfw_string_return( 'rbfw_text_variation_information', esc_html__( 'Variation Information', 'booking-and-rental-manager-for-woocommerce' ) )
                : esc_html__( 'Variation Information', 'booking-and-rental-manager-for-woocommerce' );
            if ( $meta->key !== $label ) {
                return $display_value;
            }

            $ticket_info = $item->get_meta( '_rbfw_ticket_info' );
            if ( ! is_array( $ticket_info ) ) {
                return $display_value;
            }

            $rows = array();
            foreach ( $ticket_info as $ticket ) {
                if ( is_array( $ticket ) && ! empty( $ticket['rbfw_variation_info'] ) && is_array( $ticket['rbfw_variation_info'] ) ) {
                    foreach ( $ticket['rbfw_variation_info'] as $v ) {
                        if ( is_array( $v ) ) {
                            $rows[] = $v;
                        }
                    }
                }
            }
            if ( empty( $rows ) ) {
                return $display_value; // no structured data — keep whatever was stored.
            }

            $html = '<table style="border:1px solid #f5f5f5;margin:0;width: 100%;">';
            foreach ( $rows as $value ) {
                $text  = esc_html( $value['field_value'] ?? '' );
                $qty   = isset( $value['qty'] ) ? (int) $value['qty'] : 0;
                $price = isset( $value['price'] ) ? (float) $value['price'] : 0;
                if ( $qty > 0 ) {
                    $text .= ' &times; ' . esc_html( $qty );
                }
                if ( $price > 0 ) {
                    $text .= ' (+' . wp_kses_post( wc_price( $price ) ) . ')';
                }
                $html .= '<tr><td style="border:1px solid #f5f5f5;"><strong>' . esc_html( $value['field_label'] ?? '' ) . '</strong></td>';
                $html .= '<td style="border:1px solid #f5f5f5;">' . $text . '</td></tr>';
            }
            $html .= '</table>';

            return $html;
        }

        public   function rbfw_add_order_item_data( $item, $cart_item_key, $values, $order ) {
            global $rbfw;
            $rbfw_id = array_key_exists( 'rbfw_id', $values ) ? $values['rbfw_id'] : 0;
            if ( get_post_type( $rbfw_id ) == $rbfw->get_cpt_name() ) {
                $this->rbfw_validate_add_order_item_func( $values, $item, $rbfw_id );
                $this->rbfw_add_delivery_order_item_meta( $item, $values, $order );
            }
        }

        /**
         * Carry the delivery record from the cart item onto the order line and the order.
         *
         * It is written in BOTH places on purpose: the line item is what the PDF and the
         * rbfw_order mirror read per rental, while the order-level copy is what an admin
         * looking at the WooCommerce order screen (and any accounting export) needs without
         * having to walk the line items.
         *
         * Keys are hidden (underscore-prefixed) on the line item so they do not appear as
         * raw rows in the customer's order table — the readable summary is added separately.
         *
         * @param WC_Order_Item_Product $item
         * @param array                 $values Cart item data.
         * @param WC_Order              $order
         * @return void
         */
        private function rbfw_add_delivery_order_item_meta( $item, $values, $order ) {
            if ( ! function_exists( 'rbfw_delivery_meta_keys' ) ) {
                return;
            }
            if ( empty( $values['rbfw_delivery_wanted'] ) && empty( $values['rbfw_collection_wanted'] ) ) {
                return;
            }

            foreach ( rbfw_delivery_meta_keys() as $key ) {
                if ( isset( $values[ $key ] ) ) {
                    $item->update_meta_data( '_' . $key, $values[ $key ] );
                    if ( $order ) {
                        $order->update_meta_data( '_' . $key, $values[ $key ] );
                    }
                }
            }
        }
        public  function rbfw_validate_add_order_item_func( $values, $item, $rbfw_id ) {
            global $rbfw;
            $rbfw_rent_type              = get_post_meta( $rbfw_id, 'rbfw_item_type', true );
            $rbfw_security_deposit_label = get_post_meta( $rbfw_id, 'rbfw_security_deposit_label', true );
            /* Type: Resort */
            if ( $rbfw_rent_type == 'resort' ) {
                $rbfw_start_datetime = $values['rbfw_start_datetime'] ? $values['rbfw_start_datetime'] : '';
                $rbfw_end_datetime = $values['rbfw_end_datetime'] ? $values['rbfw_end_datetime'] : '';
                $origin     = $rbfw_start_datetime ? date_create( $rbfw_start_datetime ) : false;
                $target     = $rbfw_end_datetime ? date_create( $rbfw_end_datetime ) : false;
                $interval   = ( $origin && $target ) ? date_diff( $origin, $target ) : false;
                $total_days = $interval ? $interval->format( '%a' ) : 0;
                $rbfw_count_extra_day_enable = $rbfw->get_option_trans( 'rbfw_count_extra_day_enable', 'rbfw_basic_gen_settings', 'on' );
                if ( $rbfw_count_extra_day_enable == 'on' ) {
                    $total_days++;
                }
                $rbfw_room_price_category = $values['rbfw_room_price_category'] ? $values['rbfw_room_price_category'] : '';
                $rbfw_ticket_info = $values['rbfw_ticket_info'] ? $values['rbfw_ticket_info'] : [];
                $rbfw_room_info = $values['rbfw_room_info'] ? $values['rbfw_room_info'] : [];
                $rbfw_management_info = $values['rbfw_management_info'] ? $values['rbfw_management_info'] : [];
                $rbfw_fee_data = rbfw_get_enabled_fee_data( $rbfw_id );



               // $rbfw_management_price = $values['management_price'] ? $values['rbfw_management_price'] : [];
                $rbfw_room_price = $values['rbfw_room_price'] ? $values['rbfw_room_price'] : [];
                $rbfw_resort_room_data = get_post_meta($rbfw_id, 'rbfw_resort_room_data', true) ? get_post_meta($rbfw_id, 'rbfw_resort_room_data', true) : array();
                if ($rbfw_room_price_category == 'daynight') {
                    $room_types = array_column($rbfw_resort_room_data, 'rbfw_room_daynight_rate', 'room_type');
                } elseif ($rbfw_room_price_category == 'daylong') {
                    $room_types = array_column($rbfw_resort_room_data, 'rbfw_room_daylong_rate', 'room_type');
                } else {
                    $room_types = array();
                }
                $rbfw_service_info = $values['rbfw_service_info'] ? $values['rbfw_service_info'] : [];
                $rbfw_extra_service_data = get_post_meta($rbfw_id, 'rbfw_extra_service_data', true) ? get_post_meta($rbfw_id, 'rbfw_extra_service_data', true) : array();
                if (!empty($rbfw_extra_service_data)):
                    $extra_services = array_column($rbfw_extra_service_data, 'service_price', 'service_name');
                else:
                    $extra_services = array();
                endif;
                $rbfw_room_duration_price = $values['rbfw_room_duration_price'] ? $values['rbfw_room_duration_price'] : '';
                $rbfw_room_service_price = $values['rbfw_room_service_price'] ? $values['rbfw_room_service_price'] : '';
                $discount_amount = $values['discount_amount'] ? $values['discount_amount'] : '';

                $checkin_label = (
                    $rbfw->get_option_trans('rbfw_text_checkin_date', 'rbfw_basic_translation_settings')
                    && want_loco_translate() == 'no'
                )
                    ? $rbfw->get_option_trans('rbfw_text_checkin_date', 'rbfw_basic_translation_settings')
                    : esc_html__('Check-In Date:', 'booking-and-rental-manager-for-woocommerce');

                $item->add_meta_data(
                    esc_html($checkin_label),
                    rbfw_date_format($rbfw_start_datetime)
                );

                $checkout_label = (
                    $rbfw->get_option_trans('rbfw_text_checkout_date', 'rbfw_basic_translation_settings')
                    && want_loco_translate() == 'no'
                )
                    ? $rbfw->get_option_trans('rbfw_text_checkout_date', 'rbfw_basic_translation_settings')
                    : esc_html__('Check-Out Date:', 'booking-and-rental-manager-for-woocommerce');

                $item->add_meta_data(
                    esc_html($checkout_label),
                    rbfw_date_format($rbfw_end_datetime)
                );


                $package_label = (
                    $rbfw->get_option_trans('rbfw_text_package', 'rbfw_basic_translation_settings')
                    && want_loco_translate() == 'no'
                )
                    ? $rbfw->get_option_trans('rbfw_text_package', 'rbfw_basic_translation_settings')
                    : esc_html__('Package:', 'booking-and-rental-manager-for-woocommerce');

                $item->add_meta_data(
                    esc_html($package_label),
                    $rbfw_room_price_category
                );


                if (!empty($rbfw_room_info)):
                    foreach ($rbfw_room_info as $key => $value):
                        $room_type = $key; //Type
                        if (array_key_exists($room_type, $room_types)) { // if Type exist in array
                            $room_price = $rbfw_room_price[$room_type]; // get type price from array
                            $room_qty = $value;
                            $total_price = (float)$room_price * (float)$room_qty;
                            $room_description = '';
                            foreach ($rbfw_resort_room_data as $resort_room_data) {
                                if ($resort_room_data['room_type'] == $room_type) {
                                    $room_description = $resort_room_data['rbfw_room_desc']; // get type description from array
                                }
                            }
                            $room_content = '<table style="border:1px solid #f5f5f5;margin:0;width: 100%;">';
                            $room_content .= '<tr>';
                            $room_content .= '<td style="border:1px solid #f5f5f5;">';
                            $room_content .= '<strong>' . $room_type . '</strong>';
                            $room_content .= '<br>';
                            $room_content .= '<span>' . $room_description . '</span>';
                            $room_content .= '</td>';
                            $room_content .= '<td style="border:1px solid #f5f5f5;">';
                            $room_content .= '(' . wc_price($room_price) . ' x ' . $room_qty . ') = ' . wc_price($total_price);
                            $room_content .= '</td>';
                            $room_content .= '</tr>';
                            $room_content .= '</table>';
                            if ($room_qty > 0):
                                $room_info_label = (
                                    $rbfw->get_option_trans('rbfw_text_room_information', 'rbfw_basic_translation_settings')
                                    && want_loco_translate() == 'no'
                                )
                                    ? $rbfw->get_option_trans('rbfw_text_room_information', 'rbfw_basic_translation_settings')
                                    : esc_html__('Room Information:', 'booking-and-rental-manager-for-woocommerce');

                                $item->add_meta_data(
                                    esc_html($room_info_label),
                                    $room_content
                                );
                            endif;
                        }
                    endforeach;
                endif;


                $resort_service_arr = [];
                if (!empty($rbfw_service_info)):
                    foreach ($rbfw_service_info as $key => $value):
                        $service_name = $key; //service name
                        if (array_key_exists($service_name, $extra_services)) { // if service name exist in array
                            $service_price = $extra_services[$service_name]; // get type price from array
                            $service_qty = $value;
                            $total_service_price = (float)$service_price * (float)$service_qty;
                            $resort_service_arr[] = array(
                                $service_name => $service_qty
                            );
                            $room_service_content = '<table style="border:1px solid #f5f5f5;margin:0;width: 100%;">';
                            $room_service_content .= '<tr>';
                            $room_service_content .= '<td style="border:1px solid #f5f5f5;">';
                            $room_service_content .= '<strong>' . $service_name . '</strong>';
                            $room_service_content .= '</td>';
                            $room_service_content .= '<td style="border:1px solid #f5f5f5;">';
                            $room_service_content .= '(' . wc_price($service_price) . ' x ' . $service_qty . ') = ' . wc_price($total_service_price);
                            $room_service_content .= '</td>';
                            $room_service_content .= '</tr>';
                            $room_service_content .= '</table>';
                            if ($service_qty > 0):
                                $service_info_label = (
                                    $rbfw->get_option_trans('rbfw_text_room_service_information', 'rbfw_basic_translation_settings')
                                    && want_loco_translate() == 'no'
                                )
                                    ? $rbfw->get_option_trans('rbfw_text_room_service_information', 'rbfw_basic_translation_settings')
                                    : esc_html__('Service Information:', 'booking-and-rental-manager-for-woocommerce');

                                $item->add_meta_data(
                                    esc_html($service_info_label),
                                    $room_service_content
                                );
                            endif;
                        }
                    endforeach;
                endif;


                if (!empty($rbfw_fee_data)){
                    $fee_management_content = '<table style="border:1px solid #f5f5f5;margin:0;width: 100%;">';
                    foreach ($rbfw_fee_data as  $fee) {
                        $service_price = (float)$fee['amount'];
                        $refundable = ($fee['refundable']=='yes')?'( Refundable )':'( Non refundable )';
                        if (isset($rbfw_management_info[$fee['label']]) && $rbfw_management_info[$fee['label']] == "yes") {
                            $fee_calculation_type = ! empty( $fee['calculation_type'] ) ? $fee['calculation_type'] : 'fixed';
                            $fee_frequency = ! empty( $fee['frequency'] ) ? $fee['frequency'] : 'one-time';
                            $fee_base_price = (float) $rbfw_room_duration_price + (float) $rbfw_room_service_price;
                            if ( $fee_calculation_type == 'percentage' ) {
                                $fee_total = ( $service_price / 100 ) * $fee_base_price;
                                $fee_price_display = $service_price . '% x ' . wc_price( $fee_base_price ) . ' = ' . wc_price( $fee_total );
                            } elseif ( $fee_frequency != 'one-time' ) {
                                $fee_total = $service_price * (int) $total_days;
                                $fee_price_display = wc_price( $service_price ) . ' x ' . esc_html( $total_days ) . ' = ' . wc_price( $fee_total );
                            } else {
                                $fee_total = $service_price;
                                $fee_price_display = wc_price( $fee_total );
                            }
                            $fee_management_content .= '<tr>';
                            $fee_management_content .= '<td style="border:1px solid #f5f5f5;">';
                            $fee_management_content .= '<strong>' . $fee['label'] . ' ' . $refundable . '</strong>';
                            $fee_management_content .= '</td>';
                            $fee_management_content .= '<td style="border:1px solid #f5f5f5;">';
                            $fee_management_content .= '(' . $fee_price_display . ')';
                            $fee_management_content .= '</td>';
                            $fee_management_content .= '</tr>';
                        }
                    }
                    $fee_management_content .= '</table>';

                    $fee_management_info_label = esc_html__('Fee Management Info:', 'booking-and-rental-manager-for-woocommerce');
                    $item->add_meta_data(
                        esc_html($fee_management_info_label),
                        $fee_management_content
                    );
                }

                $duration_cost_label = (
                    $rbfw->get_option_trans( 'rbfw_text_duration_cost', 'rbfw_basic_translation_settings' )
                    && want_loco_translate() == 'no'
                )
                    ? $rbfw->get_option_trans( 'rbfw_text_duration_cost', 'rbfw_basic_translation_settings' )
                    : esc_html__( 'Duration Cost:', 'booking-and-rental-manager-for-woocommerce' );

                $item->add_meta_data(
                    esc_html( $duration_cost_label ),
                    wc_price( $rbfw_room_duration_price )
                );
                if ( $rbfw_room_service_price ) {
                    $resource_cost_label = (
                        $rbfw->get_option_trans( 'rbfw_text_resource_cost', 'rbfw_basic_translation_settings' )
                        && want_loco_translate() == 'no'
                    )
                        ? $rbfw->get_option_trans( 'rbfw_text_resource_cost', 'rbfw_basic_translation_settings' )
                        : esc_html__( 'Resource Cost:', 'booking-and-rental-manager-for-woocommerce' );

                    $item->add_meta_data(
                        esc_html( $resource_cost_label ),
                        wc_price( $rbfw_room_service_price )
                    );
                }





               /* $fee_management_label = esc_html__( 'Fee Management Cost', 'booking-and-rental-manager-for-woocommerce' );

                if($rbfw_management_price){
                    $item->add_meta_data(
                        esc_html( $fee_management_label ),
                        wc_price($rbfw_management_price)
                    );
                }*/



                $discount_label = (
                    $rbfw->get_option_trans( 'rbfw_text_discount', 'rbfw_basic_translation_settings' )
                    && want_loco_translate() == 'no'
                )
                    ? $rbfw->get_option_trans( 'rbfw_text_discount', 'rbfw_basic_translation_settings' )
                    : esc_html__( 'Discount', 'booking-and-rental-manager-for-woocommerce' ) . ' :';

                if($discount_amount){
                    $item->add_meta_data(
                        esc_html( $discount_label ),
                        wc_price( $discount_amount )
                    );
                }


                $security_deposit = array( 'security_deposit_amount' => $this->rbfw_charged_security_deposit( $values ) );
                if ( $security_deposit['security_deposit_amount'] ) {
                    $item->add_meta_data( $rbfw_security_deposit_label, wc_price( $security_deposit['security_deposit_amount'] ) );
                }
                $item->add_meta_data( '_rbfw_ticket_info', $rbfw_ticket_info );

            } elseif ( $rbfw_rent_type == 'bike_car_sd' || $rbfw_rent_type == 'appointment' ) {

                $pickup_location     = $values['rbfw_pickup_point'] ? $values['rbfw_pickup_point'] : '';
                $dropoff_location    = $values['rbfw_dropoff_point'] ? $values['rbfw_dropoff_point'] : '';
                $rbfw_start_datetime = $values['rbfw_start_datetime'] ? $values['rbfw_start_datetime'] : '';
                $rbfw_start_time     = $values['rbfw_start_time'] ? $values['rbfw_start_time'] : '';
                $rbfw_end_datetime   = $values['rbfw_end_datetime'] ? $values['rbfw_end_datetime'] : '';
                $rbfw_end_time       = $values['rbfw_end_time'] ? $values['rbfw_end_time'] : '';
                $rbfw_ticket_info    = $values['rbfw_ticket_info'] ? $values['rbfw_ticket_info'] : [];
                $rbfw_type_info      = $values['rbfw_type_info'] ? $values['rbfw_type_info'] : [];
                $variation_info      = ! empty( $values['rbfw_variation_info'] ) ? $values['rbfw_variation_info'] : [];

                $rbfw_management_info = $values['rbfw_management_info'] ? $values['rbfw_management_info'] : [];
                $rbfw_management_price = $values['rbfw_management_price'] ? $values['rbfw_management_price'] : [];

                $rbfw_bikecarsd_data = get_post_meta( $rbfw_id, 'rbfw_bike_car_sd_data', true ) ? get_post_meta( $rbfw_id, 'rbfw_bike_car_sd_data', true ) : array();
                if ( ! empty( $rbfw_bikecarsd_data ) ):
                    $rent_types = array_column( $rbfw_bikecarsd_data, 'price', 'rent_type' );
                else:
                    $rent_types = array();
                endif;
                $rbfw_service_info       = $values['rbfw_service_info'] ? $values['rbfw_service_info'] : [];
                $extra_services          = function_exists( 'rbfw_get_sd_extra_service_prices_map' )
                    ? rbfw_get_sd_extra_service_prices_map( $rbfw_id, $rbfw_type_info )
                    : array();
                if ( empty( $extra_services ) ) {
                    $rbfw_extra_service_data = get_post_meta( $rbfw_id, 'rbfw_extra_service_data', true ) ? get_post_meta( $rbfw_id, 'rbfw_extra_service_data', true ) : array();
                    if ( ! empty( $rbfw_extra_service_data ) ) {
                        $extra_services = array_column( $rbfw_extra_service_data, 'service_price', 'service_name' );
                    }
                }
                $rbfw_bikecarsd_duration_price = $values['rbfw_bikecarsd_duration_price'] ? $values['rbfw_bikecarsd_duration_price'] : '';
                $rbfw_bikecarsd_service_price  = $values['rbfw_bikecarsd_service_price'] ? $values['rbfw_bikecarsd_service_price'] : '';
                if ( rbfw_booking_has_time( $rbfw_start_time ) ) {
                    $start_date_time_label = (
                        $rbfw->get_option_trans( 'rbfw_text_start_date_and_time', 'rbfw_basic_translation_settings' )
                        && want_loco_translate() == 'no'
                    )
                        ? $rbfw->get_option_trans( 'rbfw_text_start_date_and_time', 'rbfw_basic_translation_settings' )
                        : esc_html__( 'Start Date and Time:', 'booking-and-rental-manager-for-woocommerce' );

                    $item->add_meta_data(
                        esc_html( $start_date_time_label ),
                        rbfw_date_format( $rbfw_start_datetime ) . ' ' . gmdate( get_option( 'time_format' ), strtotime( $rbfw_start_time ) )
                    );
                } else {
                    $start_date_label = (
                        $rbfw->get_option_trans( 'rbfw_text_start_date', 'rbfw_basic_translation_settings' )
                        && want_loco_translate() == 'no'
                    )
                        ? $rbfw->get_option_trans( 'rbfw_text_start_date', 'rbfw_basic_translation_settings' )
                        : esc_html__( 'Start Date:', 'booking-and-rental-manager-for-woocommerce' );

                    $item->add_meta_data(
                        esc_html( $start_date_label ),
                        rbfw_date_format( $rbfw_start_datetime )
                    );
                }
                if ( ! empty( $rbfw_end_datetime ) ) {
                    if ( rbfw_booking_has_time( $rbfw_start_time ) && rbfw_booking_has_time( $rbfw_end_time ) ) {
                        $end_date_time_label = (
                            $rbfw->get_option_trans( 'rbfw_text_end_date_and_time', 'rbfw_basic_translation_settings' )
                            && want_loco_translate() == 'no'
                        )
                            ? $rbfw->get_option_trans( 'rbfw_text_end_date_and_time', 'rbfw_basic_translation_settings' )
                            : esc_html__( 'End Date and Time:', 'booking-and-rental-manager-for-woocommerce' );

                        $item->add_meta_data(
                            esc_html( $end_date_time_label ),
                            rbfw_date_format( $rbfw_end_datetime ) . ' ' . gmdate( get_option( 'time_format' ), strtotime( $rbfw_end_time ) )
                        );
                    } else {
                        $end_date_label = (
                            $rbfw->get_option_trans( 'rbfw_text_end_date', 'rbfw_basic_translation_settings' )
                            && want_loco_translate() == 'no'
                        )
                            ? $rbfw->get_option_trans( 'rbfw_text_end_date', 'rbfw_basic_translation_settings' )
                            : esc_html__( 'End Date:', 'booking-and-rental-manager-for-woocommerce' );

                        $item->add_meta_data(
                            esc_html( $end_date_label ),
                            rbfw_date_format( $rbfw_end_datetime )
                        );
                    }
                }
                if ( ! empty( $pickup_location ) ) {
                    $pickup_location = function_exists( 'rbfw_validate_location_point' ) ? rbfw_validate_location_point( $rbfw_id, $pickup_location, 'pickup' ) : $pickup_location;
                    if ( ! is_wp_error( $pickup_location ) && '' !== $pickup_location ) {
                        $item->add_meta_data( rbfw_string_return( 'rbfw_text_pickup_location', esc_html__( 'Pickup Location', 'booking-and-rental-manager-for-woocommerce' ) ), esc_html( wp_strip_all_tags( rbfw_get_location_label( $pickup_location ) ) ) );
                    }
                }
                if ( ! empty( $dropoff_location ) ) {
                    $dropoff_location = function_exists( 'rbfw_validate_location_point' ) ? rbfw_validate_location_point( $rbfw_id, $dropoff_location, 'dropoff' ) : $dropoff_location;
                    if ( ! is_wp_error( $dropoff_location ) && '' !== $dropoff_location ) {
                        $item->add_meta_data( rbfw_string_return( 'rbfw_text_dropoff_location', esc_html__( 'Drop-off Location', 'booking-and-rental-manager-for-woocommerce' ) ), esc_html( wp_strip_all_tags( rbfw_get_location_label( $dropoff_location ) ) ) );
                    }
                }
                if ( ! empty( $variation_info ) ) {
                    $variation_content  = '<table style="border:1px solid #f5f5f5;margin:0;width: 100%;">';
                    foreach ( $variation_info as $key => $value ) {
                        $variation_content .= '<tr>';
                        $variation_content .= '<td style="border:1px solid #f5f5f5;"><strong>' . esc_html( $value['field_label'] ?? '' ) . '</strong></td>';
                        $rbfw_vi_text  = esc_html( $value['field_value'] ?? '' );
                        $rbfw_vi_qty   = isset( $value['qty'] ) ? (int) $value['qty'] : 0;
                        $rbfw_vi_price = isset( $value['price'] ) ? (float) $value['price'] : 0;
                        if ( $rbfw_vi_qty > 0 ) { $rbfw_vi_text .= ' &times; ' . esc_html( $rbfw_vi_qty ); }
                        if ( $rbfw_vi_price > 0 ) { $rbfw_vi_text .= ' (+' . wp_kses_post( wc_price( $rbfw_vi_price ) ) . ')'; }
                        $variation_content .= '<td style="border:1px solid #f5f5f5;">' . $rbfw_vi_text . '</td>';
                        $variation_content .= '</tr>';
                    }
                    $variation_content .= '</table>';
                    $item->add_meta_data( rbfw_string_return( 'rbfw_text_variation_information', esc_html__( 'Variation Information', 'booking-and-rental-manager-for-woocommerce' ) ), $variation_content );
                }


                foreach ( $rbfw_bikecarsd_data as $key => $value ){
                    $rent_type = $value['rent_type'];
                    if ( array_key_exists( $rent_type, $rbfw_type_info ) ) {

                        if ( is_plugin_active( 'booking-and-rental-manager-seasonal-pricing/rent-seasonal-pricing.php' ) ) {
                            $rbfw_sp_prices = get_post_meta( $rbfw_id, 'rbfw_bike_car_sd_data_sp', true );
                            if ( isset( $rbfw_sp_prices ) && $rbfw_sp_prices  ) {
                                $sp_price = check_seasonal_price_sd( $values['rbfw_start_date'], $rbfw_sp_prices, $rent_type );
                            }
                        }
                        $type_price = (isset($sp_price) and $sp_price)?$sp_price:$value['price'];

                        $rent_content = '<table style="border:1px solid #f5f5f5;margin:0;width: 100%;">';
                        $rent_content .= '<tr>';
                        $rent_content .= '<td style="border:1px solid #f5f5f5;">';
                        $rent_content .= '<strong>' . esc_html( $rent_type ) . '</strong>';
                        $rent_content .= '<br>';
                        $rent_content .= '<span>' . esc_html( wp_strip_all_tags( $value['short_desc'] ) ) . '</span>';
                        $rent_content .= '</td>';
                        $rent_content .= '<td style="border:1px solid #f5f5f5;">';
                        $rent_content .= '(' . wc_price( $type_price ) . ' x ' . $rbfw_type_info[ $rent_type ] . ') = ' . wc_price( $rbfw_type_info[ $rent_type ] * $type_price );
                        $rent_content .= '</td>';
                        $rent_content .= '</tr>';
                        $rent_content .= '</table>';
                        if ( $rbfw_type_info[ $rent_type ] > 0 ):
                            $item->add_meta_data( rbfw_string_return( 'rbfw_text_rent_information', esc_html__( 'Rent Information', 'booking-and-rental-manager-for-woocommerce' ) ), $rent_content );
                        endif;
                    }
                }





                $bikecarsd_service_arr = [];
                if ( ! empty( $rbfw_service_info ) ):
                    foreach ( $rbfw_service_info as $key => $value ):
                        $service_name = $key; //service name
                        if ( array_key_exists( $service_name, $extra_services ) ) { // if service name exist in array
                            $service_price           = $extra_services[ $service_name ]; // get type price from array
                            $service_qty             = $value;
                            $total_service_price     = (float) $service_price * (float) $service_qty;
                            $bikecarsd_service_arr[] = array(
                                $service_name => $service_qty
                            );
                            $rent_service_content    = '<table style="border:1px solid #f5f5f5;margin:0;width: 100%;">';
                            $rent_service_content    .= '<tr>';
                            $rent_service_content    .= '<td style="border:1px solid #f5f5f5;">';
                            $rent_service_content    .= '<strong>' . esc_html( $service_name ) . '</strong>';
                            $rent_service_content    .= '</td>';
                            $rent_service_content    .= '<td style="border:1px solid #f5f5f5;">';
                            $rent_service_content    .= '(' . wc_price( $service_price ) . ' x ' . $service_qty . ') = ' . wc_price( $total_service_price );
                            $rent_service_content    .= '</td>';
                            $rent_service_content    .= '</tr>';
                            $rent_service_content    .= '</table>';
                            if ( $service_qty > 0 ):
                                $item->add_meta_data( rbfw_string_return( 'rbfw_text_extra_service_information', esc_html__( 'Extra Service Information', 'booking-and-rental-manager-for-woocommerce' ) ), $rent_service_content );
                            endif;
                        }
                    endforeach;
                endif;

                if (!empty($rbfw_management_info)){
                    $fee_management_content = '<table style="border:1px solid #f5f5f5;margin:0;width: 100%;">';
                    foreach ($rbfw_management_info as $key => $value) {
                        $service_label = $key; //service name
                        $service_price = (float)$value['price'];
                        $refundable = ($value['refundable']=='yes')?'( Refundable )':'( Non refundable )';
                        $fee_management_content .= '<tr>';
                        $fee_management_content .= '<td style="border:1px solid #f5f5f5;">';
                        $fee_management_content .= '<strong>' . esc_html( $service_label ) . ' ' . esc_html( $refundable ) . '</strong>';
                        $fee_management_content .= '</td>';
                        $fee_management_content .= '<td style="border:1px solid #f5f5f5;">';
                        $fee_management_content .=  wc_price($service_price);
                        $fee_management_content .= '</td>';
                        $fee_management_content .= '</tr>';
                    }
                    $fee_management_content .= '</table>';

                    $fee_management_info_label = esc_html__('Fee Management Info:', 'booking-and-rental-manager-for-woocommerce');
                    $item->add_meta_data(
                        esc_html($fee_management_info_label),
                        $fee_management_content
                    );
                }


                $item->add_meta_data( $rbfw->get_option_trans( 'rbfw_text_duration_cost', 'rbfw_basic_translation_settings', esc_html__( 'Duration Cost', 'booking-and-rental-manager-for-woocommerce' ) ), wc_price( $rbfw_bikecarsd_duration_price ) );
                if ( $rbfw_bikecarsd_service_price ) {
                    $item->add_meta_data( $rbfw->get_option_trans( 'rbfw_text_resource_cost', 'rbfw_basic_translation_settings', esc_html__( 'Resource Cost', 'booking-and-rental-manager-for-woocommerce' ) ), wc_price( $rbfw_bikecarsd_service_price ) );
                }

                $fee_management_label = esc_html__( 'Fee Management Cost', 'booking-and-rental-manager-for-woocommerce' );

                if($rbfw_management_price){
                    $item->add_meta_data(
                        esc_html( $fee_management_label ),
                        wc_price($rbfw_management_price)
                    );
                }


                $security_deposit = array( 'security_deposit_amount' => $this->rbfw_charged_security_deposit( $values ) );
                if ( $security_deposit['security_deposit_amount'] ) {
                    $item->add_meta_data( $rbfw_security_deposit_label, wc_price( $security_deposit['security_deposit_amount'] ) );
                }
                $item->add_meta_data( '_rbfw_ticket_info', $rbfw_ticket_info );


            }elseif ( $rbfw_rent_type == 'multiple_items'  ) {

                $pickup_location     = $values['rbfw_pickup_point'] ? $values['rbfw_pickup_point'] : '';
                $dropoff_location    = $values['rbfw_dropoff_point'] ? $values['rbfw_dropoff_point'] : '';
                $rbfw_start_datetime = $values['rbfw_start_datetime'] ? $values['rbfw_start_datetime'] : '';
                $rbfw_start_time     = $values['rbfw_start_time'] ? $values['rbfw_start_time'] : '';
                $rbfw_end_datetime   = $values['rbfw_end_datetime'] ? $values['rbfw_end_datetime'] : '';
                $rbfw_end_time       = $values['rbfw_end_time'] ? $values['rbfw_end_time'] : '';
                $rbfw_ticket_info    = $values['rbfw_ticket_info'] ? $values['rbfw_ticket_info'] : [];

                $rbfw_management_info = $values['rbfw_management_info'] ? $values['rbfw_management_info'] : [];
                $rbfw_management_price = $values['rbfw_management_price'] ? $values['rbfw_management_price'] : [];

                $rbfw_multi_item_price    = $values['rbfw_duration_price'] ? $values['rbfw_duration_price'] : 0;
                $rbfw_service_category_price    = '0';


                $duration_type     = $values['duration_type'] ? $values['duration_type'] : '';
                $duration_qty      = $values['duration_qty'] ? $values['duration_qty'] : '';


                $multiple_items_info = get_post_meta( $rbfw_id, 'multiple_items_info', true ) ? get_post_meta( $rbfw_id, 'multiple_items_info', true ) : array();


                if ( rbfw_booking_has_time( $rbfw_start_time ) ) {
                    $start_date_time_label = (
                        $rbfw->get_option_trans( 'rbfw_text_start_date_and_time', 'rbfw_basic_translation_settings' )
                        && want_loco_translate() == 'no'
                    )
                        ? $rbfw->get_option_trans( 'rbfw_text_start_date_and_time', 'rbfw_basic_translation_settings' )
                        : esc_html__( 'Start Date and Time:', 'booking-and-rental-manager-for-woocommerce' );

                    $item->add_meta_data(
                        esc_html( $start_date_time_label ),
                        rbfw_date_format( $rbfw_start_datetime ) . ' ' . gmdate( get_option( 'time_format' ), strtotime( $rbfw_start_time ) )
                    );
                } else {
                    $start_date_label = (
                        $rbfw->get_option_trans( 'rbfw_text_start_date', 'rbfw_basic_translation_settings' )
                        && want_loco_translate() == 'no'
                    )
                        ? $rbfw->get_option_trans( 'rbfw_text_start_date', 'rbfw_basic_translation_settings' )
                        : esc_html__( 'Start Date:', 'booking-and-rental-manager-for-woocommerce' );

                    $item->add_meta_data(
                        esc_html( $start_date_label ),
                        rbfw_date_format( $rbfw_start_datetime )
                    );
                }
                if ( ! empty( $rbfw_end_datetime ) ) {
                    if ( rbfw_booking_has_time( $rbfw_start_time ) && rbfw_booking_has_time( $rbfw_end_time ) ) {
                        $end_date_time_label = (
                            $rbfw->get_option_trans( 'rbfw_text_end_date_and_time', 'rbfw_basic_translation_settings' )
                            && want_loco_translate() == 'no'
                        )
                            ? $rbfw->get_option_trans( 'rbfw_text_end_date_and_time', 'rbfw_basic_translation_settings' )
                            : esc_html__( 'End Date and Time:', 'booking-and-rental-manager-for-woocommerce' );

                        $item->add_meta_data(
                            esc_html( $end_date_time_label ),
                            rbfw_date_format( $rbfw_end_datetime ) . ' ' . gmdate( get_option( 'time_format' ), strtotime( $rbfw_end_time ) )
                        );
                    } else {
                        $end_date_label = (
                            $rbfw->get_option_trans( 'rbfw_text_end_date', 'rbfw_basic_translation_settings' )
                            && want_loco_translate() == 'no'
                        )
                            ? $rbfw->get_option_trans( 'rbfw_text_end_date', 'rbfw_basic_translation_settings' )
                            : esc_html__( 'End Date:', 'booking-and-rental-manager-for-woocommerce' );

                        $item->add_meta_data(
                            esc_html( $end_date_label ),
                            rbfw_date_format( $rbfw_end_datetime )
                        );
                    }
                }
                if ( ! empty( $pickup_location ) ) {
                    $pickup_location = function_exists( 'rbfw_validate_location_point' ) ? rbfw_validate_location_point( $rbfw_id, $pickup_location, 'pickup' ) : $pickup_location;
                    if ( ! is_wp_error( $pickup_location ) && '' !== $pickup_location ) {
                        $item->add_meta_data( rbfw_string_return( 'rbfw_text_pickup_location', esc_html__( 'Pickup Location', 'booking-and-rental-manager-for-woocommerce' ) ), esc_html( wp_strip_all_tags( rbfw_get_location_label( $pickup_location ) ) ) );
                    }
                }
                if ( ! empty( $dropoff_location ) ) {
                    $dropoff_location = function_exists( 'rbfw_validate_location_point' ) ? rbfw_validate_location_point( $rbfw_id, $dropoff_location, 'dropoff' ) : $dropoff_location;
                    if ( ! is_wp_error( $dropoff_location ) && '' !== $dropoff_location ) {
                        $item->add_meta_data( rbfw_string_return( 'rbfw_text_dropoff_location', esc_html__( 'Drop-off Location', 'booking-and-rental-manager-for-woocommerce' ) ), esc_html( wp_strip_all_tags( rbfw_get_location_label( $dropoff_location ) ) ) );
                    }
                }


                $security_deposit = array( 'security_deposit_amount' => $this->rbfw_charged_security_deposit( $values ) );


                if ( $security_deposit['security_deposit_amount'] ) {
                    $item->add_meta_data( $rbfw_security_deposit_label, wc_price( $security_deposit['security_deposit_amount'] ) );
                }


                ?>

                <?php  if ( ! empty( $rbfw_category_wise_info ) ){ ?>
                    <?php foreach ($rbfw_category_wise_info as $key => $value){ ?>
                        <tr>
                            <th><?php echo esc_html($value['cat_title']); ?> </th>
                            <td>
                                <table>
                                    <?php foreach ($value as $item){ ?>
                                        <?php if(isset($item['name'])){ ?>
                                            <tr>
                                                <td><?php echo esc_html($item['name']); ?></td>
                                                <td>
                                                    <?php
                                                    if($item['service_price_type']=='day_wise'){
                                                        echo '('.wp_kses(wc_price($item['price']),rbfw_allowed_html()). 'x'. esc_html($item['quantity']) . 'x' .esc_html($total_days) .'='.wp_kses(wc_price($item['price']*(int)$item['quantity']*$total_days),rbfw_allowed_html()).')';
                                                    }else{
                                                        echo ('('.wp_kses(wc_price($item['price']),rbfw_allowed_html()). 'x'. esc_html($item['quantity']) .'='.wp_kses(wc_price($item['price']*$item['quantity']),rbfw_allowed_html())).')';
                                                    }
                                                    ?>
                                                </td>
                                            </tr>
                                        <?php } ?>
                                    <?php } ?>
                                </table>
                            </td>
                        </tr>
                    <?php } ?>
                <?php } ?>


                <?php


                $multiple_items_info = $values['multiple_items_info'] ?? [];
                $multiple_items_info_meta = '';

                if ( ! empty( $multiple_items_info ) ) {
                    $selected_items_count = count( $multiple_items_info );
                    $multiple_items_info_meta .= '<table>';
                    foreach ( $multiple_items_info as $key => $value ) {
                        $item_name = esc_html( $value['item_name'] );
                        $item_price = floatval( $value['item_price'] );
                        $item_qty = intval( $value['item_qty'] );
                        $duration_quantity = max( 1, intval( $duration_qty ) );
                        $total_price = ( 1 === $selected_items_count ) ? floatval( $rbfw_multi_item_price ) : $item_price * $item_qty * $duration_quantity;

                        $price_string = '(' .
                            wp_kses( wc_price( $item_price ), rbfw_allowed_html() ) .
                            ' x ' . esc_html( $item_qty ) .
                            ( ( $total_price === $item_price * $item_qty ) ? '' : ' x ' . esc_html( $duration_quantity ) ) .
                            ') = ' . wp_kses( wc_price( $total_price ), rbfw_allowed_html() );

                        $multiple_items_info_meta .= '<tr>';
                        $multiple_items_info_meta .= '<th>' . $item_name . '</th>';
                        $multiple_items_info_meta .= '<td>' . $price_string . '</td>';
                        $multiple_items_info_meta .= '</tr>';
                    }
                    $multiple_items_info_meta .= '</table>';

                    $item->add_meta_data(esc_html__( 'Items Informations', 'booking-and-rental-manager-for-woocommerce' ), $multiple_items_info_meta);
                }


                $rbfw_category_wise_info 	= $values['rbfw_category_wise_info'] ? $values['rbfw_category_wise_info'] : [];




                $rbfw_category_wise_info_meta = '';

                if ( ! empty( $rbfw_category_wise_info ) ) {
                    $rbfw_category_wise_info_meta .= '<table>';
                    foreach ( $rbfw_category_wise_info as $key => $value ) {
                        $rbfw_category_wise_info_meta .= '<tr>';
                        $rbfw_category_wise_info_meta .= '<th>' . esc_html( $value['cat_title'] ) . '</th>';
                        $rbfw_category_wise_info_meta .= '<td>';
                        $rbfw_category_wise_info_meta .= '<table>';

                        foreach ( $value as $single ) {

                            if ( isset( $single['name'] ) ) {
                                $rbfw_category_wise_info_meta .= '<tr>';
                                $rbfw_category_wise_info_meta .= '<td>' . esc_html( $single['name'] ) . '</td>';
                                $rbfw_category_wise_info_meta .= '<td>';

                                if ( $single['service_price_type'] == 'day_wise' ) {
                                    $price = $single['price'];
                                    $quantity = (int) $single['quantity'];
                                    $total_price = $price * $quantity * $total_days;
                                    $rbfw_category_wise_info_meta .= '(' . wp_kses( wc_price( $price ), rbfw_allowed_html() ) . ' x ' . esc_html( $quantity ) . ' x ' . esc_html( $total_days ) . ' = ' . wp_kses( wc_price( $total_price ), rbfw_allowed_html() ) . ')';
                                } else {
                                    $price = $single['price'];
                                    $quantity = (int) $single['quantity'];
                                    $total_price = $price * $quantity;
                                    $rbfw_category_wise_info_meta .= '(' . wp_kses( wc_price( $price ), rbfw_allowed_html() ) . ' x ' . esc_html( $quantity ) . ' = ' . wp_kses( wc_price( $total_price ), rbfw_allowed_html() ) . ')';
                                }

                                $rbfw_category_wise_info_meta .= '</td>';
                                $rbfw_category_wise_info_meta .= '</tr>';
                            }
                        }

                        $rbfw_category_wise_info_meta .= '</table>';
                        $rbfw_category_wise_info_meta .= '</td>';
                        $rbfw_category_wise_info_meta .= '</tr>';
                    }
                    $rbfw_category_wise_info_meta .= '</table>';
                    $item->add_meta_data( esc_html__('Additional Informations','booking-and-rental-manager-for-woocommerce'), $rbfw_category_wise_info_meta );

                }

                if (!empty($rbfw_management_info)){
                    $fee_management_content = '<table style="border:1px solid #f5f5f5;margin:0;width: 100%;">';
                    foreach ($rbfw_management_info as $key => $value) {
                        $service_label = $key; //service name
                        $service_price = (float)$value['price'];
                        $refundable = ($value['refundable']=='yes')?'( Refundable )':'( Non refundable )';
                        $fee_management_content .= '<tr>';
                        $fee_management_content .= '<td style="border:1px solid #f5f5f5;">';
                        $fee_management_content .= '<strong>' . esc_html( $service_label ) . ' ' . esc_html( $refundable ) . '</strong>';
                        $fee_management_content .= '</td>';
                        $fee_management_content .= '<td style="border:1px solid #f5f5f5;">';
                        $fee_management_content .=  wc_price($service_price);
                        $fee_management_content .= '</td>';
                        $fee_management_content .= '</tr>';
                    }
                    $fee_management_content .= '</table>';

                    $fee_management_info_label = esc_html__('Fee Management Info:', 'booking-and-rental-manager-for-woocommerce');
                    $item->add_meta_data(
                        esc_html($fee_management_info_label),
                        $fee_management_content
                    );
                }

                $fee_management_label = esc_html__( 'Fee Management Cost', 'booking-and-rental-manager-for-woocommerce' );

                if($rbfw_management_price){
                    $item->add_meta_data(
                        esc_html( $fee_management_label ),
                        wc_price($rbfw_management_price)
                    );
                }

                $item->add_meta_data( '_rbfw_ticket_info', $rbfw_ticket_info );

            } else {

                $rbfw_extra_service_data = get_post_meta( $rbfw_id, 'rbfw_extra_service_data', true ) ? get_post_meta( $rbfw_id, 'rbfw_extra_service_data', true ) : array();
                if ( ! empty( $rbfw_extra_service_data ) ) {
                    $extra_services = array_column( $rbfw_extra_service_data, 'service_price', 'service_name' );
                } else {
                    $extra_services = array();
                }
                $variation_info      = $values['rbfw_variation_info'] ?: [];
                $rbfw_service_info   = $values['rbfw_service_info'] ?: [];
                $rbfw_service_infos  = $values['rbfw_service_infos'] ?: [];
                $rbfw_ticket_info    = $values['rbfw_ticket_info'] ?: [];
                $start_time          = $values['rbfw_start_time'] ?: '';
                $end_time            = $values['rbfw_end_time'] ?: '';
                $start_datetime      = rbfw_get_datetime( $values['rbfw_start_datetime'], ( $start_time ) ? 'date-time-text' : 'date-text' );
                $end_datetime        = rbfw_get_datetime( $values['rbfw_end_datetime'], ( $end_time ) ? 'date-time-text' : 'date-text' );
                $total_days          = $values['total_days'] ?: '';
                $pickup_location     = $values['rbfw_pickup_point'] ?: '';
                $dropoff_location    = $values['rbfw_dropoff_point'] ?: '';
                $rbfw_item_quantity  = $values['rbfw_item_quantity'] ?: 1;
                $rbfw_duration_price = $values['rbfw_duration_price'] ?: '';
                $rbfw_service_price  = $values['rbfw_service_price'] ?: '';
                $discount_amount     = $values['discount_amount'] ?: '';

                $rbfw_management_info = $values['rbfw_management_info'] ? $values['rbfw_management_info'] : [];
                $rbfw_management_price = $values['rbfw_management_price'] ? $values['rbfw_management_price'] : [];


                $item->add_meta_data( rbfw_string_return( 'rbfw_text_start_date_and_time', esc_html__( 'Start Date and Time', 'booking-and-rental-manager-for-woocommerce' ) ), $start_datetime );
                $item->add_meta_data( rbfw_string_return( 'rbfw_text_end_date_and_time', esc_html__( 'End Date and Time', 'booking-and-rental-manager-for-woocommerce' ) ), $end_datetime );
                if ( ! empty( $pickup_location ) ) {
                    $pickup_location = function_exists( 'rbfw_validate_location_point' ) ? rbfw_validate_location_point( $rbfw_id, $pickup_location, 'pickup' ) : $pickup_location;
                    if ( ! is_wp_error( $pickup_location ) && '' !== $pickup_location ) {
                        $item->add_meta_data( rbfw_string_return( 'rbfw_text_pickup_location', esc_html__( 'Pickup Location', 'booking-and-rental-manager-for-woocommerce' ) ), esc_html( wp_strip_all_tags( rbfw_get_location_label( $pickup_location ) ) ) );
                    }
                }
                if ( ! empty( $dropoff_location ) ) {
                    $dropoff_location = function_exists( 'rbfw_validate_location_point' ) ? rbfw_validate_location_point( $rbfw_id, $dropoff_location, 'dropoff' ) : $dropoff_location;
                    if ( ! is_wp_error( $dropoff_location ) && '' !== $dropoff_location ) {
                        $item->add_meta_data( rbfw_string_return( 'rbfw_text_dropoff_location', esc_html__( 'Drop-off Location', 'booking-and-rental-manager-for-woocommerce' ) ), esc_html( wp_strip_all_tags( rbfw_get_location_label( $dropoff_location ) ) ) );
                    }
                }
                if ( ! empty( $variation_info ) ) {
                    $variation_content = '';
                    $variation_content .= '<table style="border:1px solid #f5f5f5;margin:0;width: 100%;">';
                    foreach ( $variation_info as $key => $value ) {
                        $variation_content .= '<tr>';
                        $variation_content .= '<td style="border:1px solid #f5f5f5;"><strong>' . esc_html( $value['field_label'] ?? '' ) . '</strong></td>';
                        $rbfw_vi_text  = esc_html( $value['field_value'] ?? '' );
                        $rbfw_vi_qty   = isset( $value['qty'] ) ? (int) $value['qty'] : 0;
                        $rbfw_vi_price = isset( $value['price'] ) ? (float) $value['price'] : 0;
                        if ( $rbfw_vi_qty > 0 ) { $rbfw_vi_text .= ' &times; ' . esc_html( $rbfw_vi_qty ); }
                        if ( $rbfw_vi_price > 0 ) { $rbfw_vi_text .= ' (+' . wp_kses_post( wc_price( $rbfw_vi_price ) ) . ')'; }
                        $variation_content .= '<td style="border:1px solid #f5f5f5;">' . $rbfw_vi_text . '</td>';
                        $variation_content .= '</tr>';
                    }
                    $variation_content .= '</table>';
                    $item->add_meta_data( rbfw_string_return( 'rbfw_text_variation_information', esc_html__( 'Variation Information', 'booking-and-rental-manager-for-woocommerce' ) ), $variation_content );
                }
                $item->add_meta_data( rbfw_string_return( 'rbfw_text_item_quantity', esc_html__( 'Item Quantity', 'booking-and-rental-manager-for-woocommerce' ) ), $rbfw_item_quantity );
                $rbfw_service_infos_order = '';
                if ( ! empty( $rbfw_service_infos ) ) {
                    $rbfw_service_infos_order .= '<table>';
                    foreach ( $rbfw_service_infos as $key => $item_parent ) {
                        if ( count( $item_parent ) ) {
                            $rbfw_service_infos_order .= '<tr><th colspan="2" >' . esc_html( $key ) . '</th></tr>';
                            foreach ( $item_parent as $key1 => $item_child ) {
                                $rbfw_service_infos_order .= '<tr><td>' . esc_html( $item_child['name'] ) . '</td><td>';
                                if ( $item_child['service_price_type'] == 'day_wise' ) {
                                    $rbfw_service_infos_order .= '(' . wc_price( (float) $item_child['price'] ) . 'x' . $item_child['quantity'] . 'x' . $total_days . '=' . wc_price( (float) $item_child['price'] * (int) $item_child['quantity'] * (int) $total_days ) . ')';
                                } else {
                                    $rbfw_service_infos_order .= '(' . wc_price( $item_child['price'] ) . 'x' . $item_child['quantity'] . '=' . wc_price( (float) $item_child['price'] * (int) $item_child['quantity'] ) . ')';
                                }
                                $rbfw_service_infos_order .= '</td></tr>';
                            }
                        }
                    }
                    $rbfw_service_infos_order .= '</table>';
                }

               
                $item->add_meta_data( rbfw_string_return( 'rbfw_text_service_info', esc_html__( 'Service Info', 'booking-and-rental-manager-for-woocommerce' ) ), $rbfw_service_infos_order );




                if ( ! empty( $rbfw_service_info ) ) {
                    foreach ( $rbfw_service_info as $key => $value ) {
                        $service_name = $key; //service name
                        if ( array_key_exists( $service_name, $extra_services ) ) { // if service name exist in array
                            $service_price        = $extra_services[ $service_name ]; // get type price from array
                            $service_qty          = $value;
                            $total_service_price  = (float) $service_price * (float) $service_qty;
                            $rent_service_content = '<table style="border:1px solid #f5f5f5;margin:0;width: 100%;">';
                            $rent_service_content .= '<tr>';
                            $rent_service_content .= '<td style="border:1px solid #f5f5f5;">';
                            $rent_service_content .= '<strong>' . esc_html( $service_name ) . '</strong>';
                            $rent_service_content .= '</td>';
                            $rent_service_content .= '<td style="border:1px solid #f5f5f5;">';
                            $rent_service_content .= '(' . wc_price( $service_price ) . ' x ' . $service_qty . ') = ' . wc_price( $total_service_price );
                            $rent_service_content .= '</td>';
                            $rent_service_content .= '</tr>';
                            $rent_service_content .= '</table>';
                            if ( $service_qty > 0 ):
                                $item->add_meta_data( rbfw_string_return( 'rbfw_text_extra_service_information', esc_html__( 'Extra Service Information', 'booking-and-rental-manager-for-woocommerce' ) ), $rent_service_content );
                            endif;
                        }
                    }
                }

                if (!empty($rbfw_management_info)){
                    $fee_management_content = '<table style="border:1px solid #f5f5f5;margin:0;width: 100%;">';
                    foreach ($rbfw_management_info as $key => $value) {
                        $service_label = $key; //service name
                        $service_price = (float)$value['price'];
                        $refundable = ($value['refundable']=='yes')?'( Refundable )':'( Non refundable )';
                        $fee_management_content .= '<tr>';
                        $fee_management_content .= '<td style="border:1px solid #f5f5f5;">';
                        $fee_management_content .= '<strong>' . esc_html( $service_label ) . ' ' . esc_html( $refundable ) . '</strong>';
                        $fee_management_content .= '</td>';
                        $fee_management_content .= '<td style="border:1px solid #f5f5f5;">';
                        $fee_management_content .=  wc_price($service_price);
                        $fee_management_content .= '</td>';
                        $fee_management_content .= '</tr>';
                    }
                    $fee_management_content .= '</table>';

                    $fee_management_info_label = esc_html__('Fee Management Info:', 'booking-and-rental-manager-for-woocommerce');
                    $item->add_meta_data(
                        esc_html($fee_management_info_label),
                        $fee_management_content
                    );
                }

                $item->add_meta_data( $rbfw->get_option_trans( 'rbfw_text_duration_cost', 'rbfw_basic_translation_settings', esc_html__( 'Duration Cost', 'booking-and-rental-manager-for-woocommerce' ) ), wc_price( $rbfw_duration_price ) );
                if ( $rbfw_service_price ) {
                    $item->add_meta_data( $rbfw->get_option_trans( 'rbfw_text_resource_cost', 'rbfw_basic_translation_settings', esc_html__( 'Resource Cost', 'booking-and-rental-manager-for-woocommerce' ) ), wc_price( $rbfw_service_price ) );
                }
                if($discount_amount){
                    $item->add_meta_data( $rbfw->get_option_trans( 'rbfw_text_discount', 'rbfw_basic_translation_settings', esc_html__( 'Discount', 'booking-and-rental-manager-for-woocommerce' ) ), wc_price( $discount_amount ) );
                }

                if($rbfw_management_price){
                    $fee_management_label = esc_html__( 'Fee Management Cost', 'booking-and-rental-manager-for-woocommerce' );
                    $item->add_meta_data(
                        esc_html( $fee_management_label ),
                        wc_price($rbfw_management_price)
                    );
                }



                $security_deposit = array( 'security_deposit_amount' => $this->rbfw_charged_security_deposit( $values ) );
                if ( $security_deposit['security_deposit_amount'] ) {
                    $item->add_meta_data( $rbfw_security_deposit_label, wc_price( $security_deposit['security_deposit_amount'] ) );
                }
                
                $item->add_meta_data( '_rbfw_ticket_info', $rbfw_ticket_info );
            }


            $item->add_meta_data( '_rbfw_id', $rbfw_id );
            $rbfw_regf_info = isset( $values['rbfw_regf_info'] ) ? $values['rbfw_regf_info'] : [];
            if ( ! empty( $rbfw_regf_info ) ) {
                $rbfw_regf_info_content = '<table style="border:1px solid #f5f5f5;margin:0;width: 100%;">';
                foreach ( rbfw_regf_display_rows( $values ) as $key => $value ):
                    $the_label = $value['label'];
                    $the_value = $value['value'];
                    if ( ! empty( $value['heading'] ) ) {
                        $rbfw_regf_info_content .= '<tr><td colspan="2" style="border:1px solid #f5f5f5;padding-top:6px;"><strong>' . esc_html( $the_label ) . '</strong></td></tr>';
                        continue;
                    }
                    if ( is_array( $the_value ) && ! empty( $the_value ) ) {
                        $new_value   = '';
                        $i           = 1;
                        $count_value = count( $the_value );
                        foreach ( $the_value as $val ) {
                            if ( $i < $count_value ) {
                                $new_value .= $val . ', ';
                            } else {
                                $new_value .= $val;
                            }
                            $i ++;
                        }
                        $the_value = $new_value;
                    }
                    if ( ! empty( $the_label ) && ! empty( $the_value ) ) {
                        $rbfw_regf_info_content .= '<tr>';
                        $rbfw_regf_info_content .= '<td style="border:1px solid #f5f5f5;">';
                        $rbfw_regf_info_content .= '<strong>' . esc_html( $the_label ) . '</strong>';
                        $rbfw_regf_info_content .= '</td>';
                        $rbfw_regf_info_content .= '<td style="border:1px solid #f5f5f5;">';
                        $rbfw_regf_info_content .= esc_html( $the_value );
                        $rbfw_regf_info_content .= '</td>';
                        $rbfw_regf_info_content .= '</tr>';
                    }
                endforeach;
                $rbfw_regf_info_content .= '</table>';
                $item->add_meta_data( rbfw_string_return( 'rbfw_text_customer_information', esc_html__( 'Customer Information', 'booking-and-rental-manager-for-woocommerce' ) ), $rbfw_regf_info_content );
            }

        }
        /**
         * Security deposit actually charged for a cart line.
         *
         * This is the rbfw_ticket_info amount custom_taxable_fee() bills as the
         * "Security Deposit" cart fee. The order line used to recalculate it from
         * (int)-truncated prices without surcharges, so it could show $34.80 while
         * the order charged $35.09.
         *
         * @param array $values Cart item data.
         * @return float
         */
        private function rbfw_charged_security_deposit( $values ) {
            $amount = 0.0;
            if ( ! empty( $values['rbfw_ticket_info'] ) && is_array( $values['rbfw_ticket_info'] ) ) {
                foreach ( $values['rbfw_ticket_info'] as $ticket ) {
                    $amount += isset( $ticket['security_deposit_amount'] ) ? (float) $ticket['security_deposit_amount'] : 0.0;
                }
            }

            return $amount;
        }

        public   function rbfw_cart_ticket_info( $product_id, $rbfw_pickup_start_date, $rbfw_pickup_end_date, $rbfw_pickup_start_time, $rbfw_pickup_end_time, $rbfw_pickup_point, $rbfw_dropoff_point, $rbfw_item_quantity, $rbfw_duration_price, $rbfw_service_price, $total_price, $rbfw_service_info, $variation_info, $discount_type = null, $discount_amount = null, $rbfw_regf_info = array(), $rbfw_service_infos = null, $total_days = 0, $security_deposit = [], $rbfw_management_info =[], $rbfw_management_price=0 ) {
            global $rbfw;
            $rbfw_rent_type  = get_post_meta( $product_id, 'rbfw_item_type', true );
            $names           = [ get_the_title( $product_id ) ];
            $qty             = [ 1 ];
            $count           = count( $names );
            $ticket_type_arr = [];
            $start_datetime  = gmdate( 'Y-m-d H:i', strtotime( $rbfw_pickup_start_date . ' ' . $rbfw_pickup_start_time ) );
            $end_datetime    = gmdate( 'Y-m-d H:i', strtotime( $rbfw_pickup_end_date . ' ' . $rbfw_pickup_end_time ) );
            if ( sizeof( $names ) > 0 ) {
                for ( $i = 0; $i < $count; $i ++ ) {
                    if ( $qty[ $i ] > 0 ) {
                        $ticket_type_arr[ $i ]['ticket_name']             = ! empty( $names[ $i ] ) ? wp_strip_all_tags( $names[ $i ] ) : '';
                        $ticket_type_arr[ $i ]['ticket_price']            = $total_price;
                        $ticket_type_arr[ $i ]['ticket_qty']              = ! empty( $qty[ $i ] ) ? stripslashes( wp_strip_all_tags( $qty[ $i ] ) ) : '';
                        $ticket_type_arr[ $i ]['rbfw_start_date']         = $rbfw_pickup_start_date;
                        $ticket_type_arr[ $i ]['rbfw_start_time']         = $rbfw_pickup_start_time;
                        $ticket_type_arr[ $i ]['rbfw_end_date']           = $rbfw_pickup_end_date;
                        $ticket_type_arr[ $i ]['rbfw_end_time']           = $rbfw_pickup_end_time;
                        $ticket_type_arr[ $i ]['rbfw_start_datetime']     = $start_datetime;
                        $ticket_type_arr[ $i ]['rbfw_end_datetime']       = $end_datetime;
                        $ticket_type_arr[ $i ]['rbfw_pickup_point']       = $rbfw_pickup_point;
                        $ticket_type_arr[ $i ]['rbfw_dropoff_point']      = $rbfw_dropoff_point;
                        $ticket_type_arr[ $i ]['rbfw_item_quantity']      = $rbfw_item_quantity;
                        $ticket_type_arr[ $i ]['rbfw_rent_type']          = $rbfw_rent_type;
                        $ticket_type_arr[ $i ]['rbfw_id']                 = stripslashes( wp_strip_all_tags( $product_id ) );
                        $ticket_type_arr[ $i ]['rbfw_service_info']       = $rbfw_service_info;
                        $ticket_type_arr[ $i ]['rbfw_variation_info']     = $variation_info;
                        $ticket_type_arr[ $i ]['duration_cost']           = $rbfw_duration_price;
                        $ticket_type_arr[ $i ]['service_cost']            = $rbfw_service_price;
                        $ticket_type_arr[ $i ]['service_cost']            = $rbfw_service_price;
                        $ticket_type_arr[ $i ]['discount_type']           = $discount_type;
                        $ticket_type_arr[ $i ]['discount_amount']         = $discount_amount;
                        $ticket_type_arr[ $i ]['rbfw_management_info']    = $rbfw_management_info;
                        $ticket_type_arr[ $i ]['rbfw_management_price']    = $rbfw_management_price;
                        $ticket_type_arr[ $i ]['security_deposit_amount'] = $security_deposit['security_deposit_amount'];
                        $ticket_type_arr[ $i ]['rbfw_regf_info']          = $rbfw_regf_info;
                        $ticket_type_arr[ $i ]['rbfw_regf_attendees']     = ( isset( $GLOBALS['rbfw_regf_attendees'] ) && ! empty( $GLOBALS['rbfw_regf_attendees'] ) ) ? $GLOBALS['rbfw_regf_attendees'] : ( ! empty( $rbfw_regf_info ) ? array( $rbfw_regf_info ) : array() );
                        $ticket_type_arr[ $i ]['rbfw_service_infos']      = $rbfw_service_infos;
                        $ticket_type_arr[ $i ]['total_days']              = $total_days;
                    }
                }
            }

            return $ticket_type_arr;
        }




        public   function rbfw_cart_multi_items_ticket_info( $product_id, $rbfw_pickup_start_date, $rbfw_pickup_end_date, $rbfw_pickup_start_time, $rbfw_pickup_end_time, $rbfw_pickup_point, $rbfw_dropoff_point, $total_price, $multiple_items_info, $rbfw_category_wise_info, $total_days, $durationQty,  $rbfw_regf_info = array(),  $security_deposit = [],$rbfw_management_info=[],$rbfw_management_price=0,$rbfw_multi_item_price=0) {
            global $rbfw;
            $rbfw_rent_type  = get_post_meta( $product_id, 'rbfw_item_type', true );
            $names           = [ get_the_title( $product_id ) ];
            $qty             = [ 1 ];
            $count           = count( $names );
            $ticket_type_arr = [];
            $start_datetime  = gmdate( 'Y-m-d H:i', strtotime( $rbfw_pickup_start_date . ' ' . $rbfw_pickup_start_time ) );
            $end_datetime    = gmdate( 'Y-m-d H:i', strtotime( $rbfw_pickup_end_date . ' ' . $rbfw_pickup_end_time ) );
            if ( sizeof( $names ) > 0 ) {
                for ( $i = 0; $i < $count; $i ++ ) {
                    if ( $qty[ $i ] > 0 ) {
                        $ticket_type_arr[ $i ]['ticket_name']             = ! empty( $names[ $i ] ) ? wp_strip_all_tags( $names[ $i ] ) : '';
                        $ticket_type_arr[ $i ]['ticket_price']            = $total_price;
                        $ticket_type_arr[ $i ]['duration_cost']           = $rbfw_multi_item_price;
                        $ticket_type_arr[ $i ]['ticket_qty']              = ! empty( $qty[ $i ] ) ? stripslashes( wp_strip_all_tags( $qty[ $i ] ) ) : '';
                        $ticket_type_arr[ $i ]['rbfw_start_date']         = $rbfw_pickup_start_date;
                        $ticket_type_arr[ $i ]['rbfw_start_time']         = $rbfw_pickup_start_time;
                        $ticket_type_arr[ $i ]['rbfw_end_date']           = $rbfw_pickup_end_date;
                        $ticket_type_arr[ $i ]['rbfw_end_time']           = $rbfw_pickup_end_time;
                        $ticket_type_arr[ $i ]['rbfw_start_datetime']     = $start_datetime;
                        $ticket_type_arr[ $i ]['rbfw_end_datetime']       = $end_datetime;
                        $ticket_type_arr[ $i ]['rbfw_pickup_point']       = $rbfw_pickup_point;
                        $ticket_type_arr[ $i ]['rbfw_dropoff_point']      = $rbfw_dropoff_point;
                        $ticket_type_arr[ $i ]['rbfw_rent_type']          = $rbfw_rent_type;
                        $ticket_type_arr[ $i ]['rbfw_management_info']    = $rbfw_management_info;
                        $ticket_type_arr[ $i ]['rbfw_management_price']          = $rbfw_management_price;
                        $ticket_type_arr[ $i ]['rbfw_id']                 = stripslashes( wp_strip_all_tags( $product_id ) );
                        $ticket_type_arr[ $i ]['multiple_items_info']     = $multiple_items_info;
                        $ticket_type_arr[ $i ]['rbfw_category_wise_info'] = $rbfw_category_wise_info;
                        $ticket_type_arr[ $i ]['total_days']              = $total_days;
                        $ticket_type_arr[ $i ]['duration_qty']              = $durationQty;
                        $ticket_type_arr[ $i ]['discount_type']           = '';
                        $ticket_type_arr[ $i ]['discount_amount']         = '';
                        $ticket_type_arr[ $i ]['security_deposit_amount'] = $security_deposit['security_deposit_amount'];
                        $ticket_type_arr[ $i ]['rbfw_regf_info']          = $rbfw_regf_info;
                        $ticket_type_arr[ $i ]['rbfw_regf_attendees']     = ( isset( $GLOBALS['rbfw_regf_attendees'] ) && ! empty( $GLOBALS['rbfw_regf_attendees'] ) ) ? $GLOBALS['rbfw_regf_attendees'] : ( ! empty( $rbfw_regf_info ) ? array( $rbfw_regf_info ) : array() );

                    }
                }
            }

            return $ticket_type_arr;
        }
        public   function rbfw_change_user_order_status_on_order_status_change( $order_status, $rbfw_id, $order_id ) {
            // Update meta on rbfw_order_meta post type
            rbfw_update_inventory_extra( $rbfw_id, $order_id, $order_status );
            $args = array(
                'post_type'      => 'rbfw_order_meta',
                'posts_per_page' => - 1,
                'meta_query'     => array(
                    'relation' => 'AND',
                    array(
                        array(
                            'key'     => 'rbfw_id',
                            'value'   => $rbfw_id,
                            'compare' => '='
                        ),
                        array(
                            'key'     => 'rbfw_order_id',
                            'value'   => $order_id,
                            'compare' => '='
                        )
                    )
                )
            );
            $loop = new WP_Query( $args );
            foreach ( $loop->posts as $rbfw_post ) {
                $rbfw_post_id = $rbfw_post->ID;
                update_post_meta( $rbfw_post_id, 'rbfw_order_status', $order_status );
                rbfw_update_inventory( $rbfw_post_id, $order_status );
            }
            // Update meta on rbfw_order post type
            $args = array(
                'post_type'      => 'rbfw_order',
                'posts_per_page' => - 1,
                'meta_query'     => array(
                    'relation' => 'AND',
                    array(
                        array(
                            'key'     => 'rbfw_order_id',
                            'value'   => $order_id,
                            'compare' => '='
                        )
                    )
                )
            );
            $loop = new WP_Query( $args );
            foreach ( $loop->posts as $rbfw_post ) {
                $rbfw_post_id = $rbfw_post->ID;
                update_post_meta( $rbfw_post_id, 'rbfw_order_status', $order_status );
                rbfw_update_inventory( $rbfw_post_id, $order_status );
            }
        }
        /**
         * One-time reconcile that rebuilds the rbfw_order mirror / inventory / attendee
         * records for paid orders that were placed before the server-side hooks above were
         * wired in — most importantly redirect/IPN-gateway orders (Opay, PayPal, Stripe redirect)
         * whose customers never landed on the thank-you page, so the booking was never recorded.
         *
         * rbfw_booking_management() is idempotent, so re-running it over existing orders only
         * creates what is missing. The scan walks paid orders newest-first, a bounded batch per
         * admin request (to avoid timeouts on large stores), advancing a date cursor until it
         * reaches the beginning, then marks itself done. Uses wc_get_orders() so it is safe under
         * both legacy and High-Performance Order Storage.
         */
        public function rbfw_backfill_missing_order_mirrors() {
            if ( get_option( 'rbfw_order_mirror_backfill_done' ) === 'yes' ) {
                return;
            }
            $cap = function_exists( 'rbfw_bookings_capability' ) ? rbfw_bookings_capability() : 'manage_options';
            if ( ! current_user_can( $cap ) ) {
                return;
            }
            if ( ! function_exists( 'wc_get_orders' ) ) {
                return;
            }

            $batch  = 30;
            $cursor = (int) get_option( 'rbfw_order_mirror_backfill_cursor', 0 ); // unix ts; 0 = start from newest
            $query  = array(
                'limit'   => $batch,
                'status'  => array( 'processing', 'completed', 'on-hold', 'refunded' ),
                'orderby' => 'date',
                'order'   => 'DESC',
                'return'  => 'ids',
            );
            if ( $cursor > 0 ) {
                $query['date_created'] = '<' . $cursor;
            }
            $order_ids = wc_get_orders( $query );

            if ( empty( $order_ids ) ) {
                update_option( 'rbfw_order_mirror_backfill_done', 'yes' );
                delete_option( 'rbfw_order_mirror_backfill_cursor' );
                return;
            }

            $oldest_ts = $cursor;
            foreach ( $order_ids as $oid ) {
                $order = wc_get_order( $oid );
                if ( ! $order ) {
                    continue;
                }
                $created = $order->get_date_created();
                if ( $created ) {
                    $ts        = $created->getTimestamp();
                    $oldest_ts = ( $oldest_ts === 0 ) ? $ts : min( $oldest_ts, $ts );
                }
                // Idempotent: no-ops when this order already has its mirror, and when it has no rental items.
                $this->rbfw_booking_management( $order->get_id() );
            }

            if ( $oldest_ts > 0 ) {
                update_option( 'rbfw_order_mirror_backfill_cursor', $oldest_ts );
            }
            if ( count( $order_ids ) < $batch ) {
                update_option( 'rbfw_order_mirror_backfill_done', 'yes' );
                delete_option( 'rbfw_order_mirror_backfill_cursor' );
            }
        }
        /**
         * Adapter for hooks that pass a WC_Order object instead of an order id
         * (e.g. woocommerce_store_api_checkout_order_processed).
         */
        public function rbfw_booking_management_from_order( $order ) {
            if ( is_a( $order, 'WC_Order' ) ) {
                $this->rbfw_booking_management( $order->get_id() );
            } elseif ( is_numeric( $order ) ) {
                $this->rbfw_booking_management( (int) $order );
            }
        }
        public  function rbfw_booking_management( $wc_order_id = 0 ) {
            global $rbfw;
            $post = get_post( $wc_order_id );
            if ( $post ) {
                $parent_id = $post->post_parent;
                if ( $parent_id ) {
                    if ( isset( $_COOKIE['parent_id'] ) && ( $_COOKIE['parent_id'] == $parent_id ) ) {
                        return;
                    }
                    setcookie( 'parent_id', $parent_id );
                    $wc_order_id = $parent_id;
                }
            }
            if ( ! $wc_order_id ) {
                return;
            }
            $args       = array(
                'post_type'    => 'rbfw_order',
                'meta_key'     => 'rbfw_link_order_id',
                'meta_value'   => $wc_order_id,
                'meta_compare' => '=',
            );
            $query      = new WP_Query( $args );
            $post_count = $query->post_count;
            if ( $post_count ) {
                return;
            }
            $order = wc_get_order( $wc_order_id );
            $order_status = $order->get_status();
            if ( $order_status != 'failed' ) {
                foreach ( $order->get_items() as $item_id => $item_values ) {
                    $start_date                     = wc_get_order_item_meta( $item_id, 'start_date', true );
                    $end_date                       = wc_get_order_item_meta( $item_id, 'end_date', true );
                    $rbfw_service_price_data_actual = wc_get_order_item_meta( $item_id, '_rbfw_service_price_data_actual', true ) ? wc_get_order_item_meta( $item_id, '_rbfw_service_price_data_actual', true ) : [];
                    $rbfw_id                        = $item_values->get_meta( '_rbfw_id' );
                    if ( get_post_type( $rbfw_id ) == $rbfw->get_cpt_name() ) {
                        $ticket_info     = wc_get_order_item_meta( $item_id, '_rbfw_ticket_info', true ) ? rbfw_safe_unserialize( wc_get_order_item_meta( $item_id, '_rbfw_ticket_info', true ) ) : [];
                        $wc_deposit_meta = wc_get_order_item_meta( $item_id, 'wc_deposit_meta', true ) ? rbfw_safe_unserialize( wc_get_order_item_meta( $item_id, 'wc_deposit_meta', true ) ) : [];
                        $this->rbfw_prepar_and_add_user_data( $ticket_info, $rbfw_id, $wc_order_id, $start_date, $end_date, $rbfw_service_price_data_actual );
                    }
                }
            }
        }
        public  function rbfw_prepar_and_add_user_data( $ticket_info, $rbfw_id, $wc_order_id, $start_date = null, $end_date = null, $rbfw_service_price_data_actual = array() ) {


            global $rbfw;
            $order           = wc_get_order( $wc_order_id );
            $order_meta      = get_post_meta( $wc_order_id );
            $billing_name    = $order->get_billing_first_name() . ' ' . $order->get_billing_last_name();
            $billing_email   = $order->get_billing_email();
            $billing_phone   = $order->get_billing_phone();
            $billing_address = $order->get_shipping_address_1() . ' ' . $order->get_shipping_address_2();
            $order_status    = $order->get_status();
            $payment_method  = isset( $order_meta['_payment_method_title'][0] ) ? $order_meta['_payment_method_title'][0] : '';
            $user_id         = isset( $order_meta['_customer_user'][0] ) ? $order_meta['_customer_user'][0] : '';
            foreach ( $ticket_info as $_ticket ) {
                $qty = 1;
                for ( $key = 0; $key < $qty; $key ++ ) {
                    $zdata[ $key ]['rbfw_ticket_total_price'] = ( (float) $_ticket['ticket_price'] * (int) $_ticket['ticket_qty'] );
                    $zdata[ $key ]['rbfw_ticket_qty']         = $_ticket['ticket_qty'];
                    $zdata[ $key ]['discount_amount']         = isset( $_ticket['discount_amount'] ) ? $_ticket['discount_amount'] : 0;
                    $zdata[ $key ]['rbfw_order_id']           = $wc_order_id;
                    $zdata[ $key ]['rbfw_order_status']       = $order_status;
                    $zdata[ $key ]['rbfw_payment_method']     = $payment_method;
                    $zdata[ $key ]['rbfw_user_id']            = $user_id;
                    $zdata[ $key ]['rbfw_billing_name']       = $billing_name;
                    $zdata[ $key ]['rbfw_billing_email']      = $billing_email;
                    $zdata[ $key ]['rbfw_billing_phone']      = $billing_phone;
                    $zdata[ $key ]['rbfw_billing_address']    = $billing_address;
                    $zdata[ $key ]['start_date']              = $start_date;
                    $zdata[ $key ]['end_date']                = $end_date;
                    $zdata[ $key ]['rbfw_id']                 = $rbfw_id;
                    $zdata[ $key ]['rbfw_ticket_info']        = $ticket_info;

                    /* Delivery record, copied off the order so the mirror carries it as flat
                       meta — that is what the Bookings list, the calendar badge, the editor,
                       the PDF and the emails all read. */
                    if ( function_exists( 'rbfw_delivery_meta_keys' ) ) {
                        foreach ( rbfw_delivery_meta_keys() as $delivery_key ) {
                            $delivery_value = $order->get_meta( '_' . $delivery_key, true );
                            if ( '' !== $delivery_value && null !== $delivery_value ) {
                                $zdata[ $key ][ $delivery_key ] = $delivery_value;
                            }
                        }
                    }

                    $meta_data                                = array_merge( $zdata[ $key ] );
                    /*rbfw_order add*/
                    $order_id = $rbfw->rbfw_add_order_data( $meta_data, $ticket_info, $rbfw_service_price_data_actual );
                    /*rbfw_order_mata add and manage inventory*/
                    $order_meta_id = rbfw_add_order_meta_data( $meta_data, $ticket_info );
                    if ( $order_id && $order_meta_id ) {
                        update_post_meta( $order_id, 'rbfw_order_status', $order_status );
                        update_post_meta( $order_meta_id, 'rbfw_order_status', $order_status );
                    }
                }
            }
        }

        /*  for checkout page resort pricing calculation   */
        public function rbfw_resort_price_calculation($product_id, $checkin_date, $checkout_date, $rbfw_room_price_category, $rbfw_room_info, $rbfw_service_info = array(),$rbfw_management_info = array(), $rbfw_request = null) {
            global $rbfw;
            // Basic validation
            if (empty($product_id) || empty($checkin_date) || empty($checkout_date) || empty($rbfw_room_info)) {
                return false;
            }
            // Same day count and per-room stay price the booking form shows
            // (rbfw_resort_billable_days() / rbfw_resort_room_stay_price()).
            $total_days = rbfw_resort_billable_days( $checkin_date, $checkout_date );

            // Initialize variables
            $total_room_price = 0;
            $service_price = 0;
            $management_price = 0;

            // Get extra service pricing
            $service_data = get_post_meta($product_id, 'rbfw_extra_service_data', true) ?: array();
            $rbfw_fee_data = rbfw_get_enabled_fee_data( $product_id );
            $extra_services = !empty($service_data) ? array_column($service_data, 'service_price', 'service_name') : array();

            // Loop through selected rooms. Each room type is priced on its own: the
            // old loop carried one room's running total into the next, so booking two
            // room types under seasonal or tiered pricing billed the first one twice.
            foreach ($rbfw_room_info as $room_type => $quantity) {
                $stay = rbfw_resort_room_stay_price( $product_id, $room_type, $rbfw_room_price_category, $checkin_date, $checkout_date );
                if ( null === $stay ) {
                    continue;
                }
                $total_room_price += $stay['total'] * (float) $quantity;
            }

            // Loop through selected services
            foreach ($rbfw_service_info as $service_name => $quantity) {
                if (array_key_exists($service_name, $extra_services)) {
                    $service_price += (float) $extra_services[$service_name] * $quantity;
                }
            }

            $total_service_price = $service_price;
            $subtotal_price = $total_room_price + $total_service_price;

            foreach ($rbfw_fee_data as $fee){
                // A Required fee is charged whatever list the caller passed in.
                if ( rbfw_fee_is_required( $fee ) || ( isset( $fee['label'], $rbfw_management_info[ $fee['label'] ] ) && $rbfw_management_info[ $fee['label'] ] == "yes" ) ) {

                    $price_type = ! empty( $fee['calculation_type'] ) ? $fee['calculation_type'] : 'fixed';
                    $price = ! empty( $fee['amount'] ) ? (float) $fee['amount'] : 0;
                    $frequency = ! empty( $fee['frequency'] ) ? $fee['frequency'] : 'one-time';
                    $apply_on = ! empty( $fee['apply_on'] ) ? $fee['apply_on'] : 'all-days';

                    if ($price_type === 'percentage') {
                        $management_price += ( $price / 100 ) * $subtotal_price;
                    } elseif ( $frequency === 'one-time' ) {
                        $management_price += $price;
                    } else {
                        $fee_days = ( $apply_on === 'weekends' ) ? rbfw_count_weekend_days( $checkin_date, $checkout_date, $total_days ) : $total_days;
                        $management_price += $price * $fee_days;
                    }

                }
            }

            $subtotal_price += $management_price;
            $total_price = $subtotal_price;

            // Placeholder for future tax calculation
            $percent = 0;

            // Return based on request
            switch ($rbfw_request) {
                case 'rbfw_room_total_price':
                    return $total_price;
                case 'rbfw_room_duration_price':
                    return $total_room_price;
                case 'rbfw_room_service_price':
                    return $total_service_price;
                case 'rbfw_room_management_price':
                    return $management_price;
                case 'rbfw_tax_price':
                    return $percent;
                default:
                    return $total_price;
            }
        }

    }
    if ( RBFW_Function::has_woocommerce() ) {
        new RBFW_Woocommerce();
    }
}
