<?php
	/*
	* Author 	:	MagePeople Team
	* Developer :   Ariful
	* Version	:	1.0.0
	*/
	if ( ! defined( 'ABSPATH' ) ) {
		die;
	} // Cannot access pages directly.
	if ( ! class_exists( 'RBFW_BikeCarSd_Function' ) ) {
		class RBFW_BikeCarSd_Function {
			public function __construct() {
				add_action( 'wp_footer', array( $this, 'rbfw_bike_car_sd_frontend_scripts' ) );
				add_action( 'wp_ajax_rbfw_bikecarsd_time_table', array( $this, 'rbfw_bikecarsd_time_table' ) );
				add_action( 'wp_ajax_nopriv_rbfw_bikecarsd_time_table', array( $this, 'rbfw_bikecarsd_time_table' ) );
				add_action( 'wp_ajax_rbfw_bikecarsd_type_list', array( $this, 'rbfw_bikecarsd_type_list' ) );
				add_action( 'wp_ajax_nopriv_rbfw_bikecarsd_type_list', array( $this, 'rbfw_bikecarsd_type_list' ) );
				add_action( 'wp_ajax_rbfw_bikecarsd_ajax_price_calculation', array( $this, 'rbfw_bikecarsd_ajax_price_calculation' ) );
				add_action( 'wp_ajax_nopriv_rbfw_bikecarsd_ajax_price_calculation', array( $this, 'rbfw_bikecarsd_ajax_price_calculation' ) );
				add_action( 'wp_ajax_rbfw_timely_variation_price_calculation', array( $this, 'rbfw_timely_variation_price_calculation' ) );
				add_action( 'wp_ajax_nopriv_rbfw_timely_variation_price_calculation', array( $this, 'rbfw_timely_variation_price_calculation' ) );
				add_action( 'wp_ajax_rbfw_timely_price_calculation', array( $this, 'rbfw_timely_price_calculation' ) );
				add_action( 'wp_ajax_nopriv_rbfw_timely_price_calculation', array( $this, 'rbfw_timely_price_calculation' ) );
				add_action( 'wp_ajax_particular_time_date_dependent', array( $this, 'particular_time_date_dependent' ) );
				add_action( 'wp_ajax_nopriv_particular_time_date_dependent', array( $this, 'particular_time_date_dependent' ) );
				add_action( 'wp_ajax_rbfw_service_type_timely_stock', array( $this, 'rbfw_service_type_timely_stock' ) );
				add_action( 'wp_ajax_nopriv_rbfw_service_type_timely_stock', array( $this, 'rbfw_service_type_timely_stock' ) );
				add_action( 'wp_ajax_rbfw_bikecarsd_sold_out_times', array( $this, 'rbfw_bikecarsd_sold_out_times' ) );
				add_action( 'wp_ajax_nopriv_rbfw_bikecarsd_sold_out_times', array( $this, 'rbfw_bikecarsd_sold_out_times' ) );
				add_action( 'wp_ajax_rbfw_sd_pickup_times_availability', array( $this, 'rbfw_sd_pickup_times_availability' ) );
				add_action( 'wp_ajax_nopriv_rbfw_sd_pickup_times_availability', array( $this, 'rbfw_sd_pickup_times_availability' ) );
			}

			/**
			 * AJAX: per-pickup-time availability for single-day items, so the Pickup
			 * Time dropdown can disable sold-out times.
			 *
			 * For each posted time it returns the remaining stock of every rent type,
			 * evaluated against that rent type's real booked window:
			 *   - timely inventory (non-specific-duration): the interval
			 *     [time, time + duration] via rbfw_timely_available_quantity_updated();
			 *   - appointment: the exact (date, time) slot via
			 *     rbfw_get_bike_car_sd_available_qty().
			 * Other configurations (date-based, specific-duration) are not time-gated,
			 * so every type is reported available (no false "sold out" marks).
			 *
			 * The client keys the response by the exact option value it sent, so
			 * 12-hour ("2:30 PM") and 24-hour ("14:30") formats both work — PHP's
			 * DateTime/strtotime normalises either.
			 */
			public function rbfw_sd_pickup_times_availability() {
				check_ajax_referer( 'rbfw_service_type_timely_stock_action', 'nonce' );

				// A valid nonce is not authorisation: verify the caller may read this item.
				$post_id = rbfw_ajax_item_id( 'post_id', false );
				$date    = isset( $_POST['selected_date'] ) ? sanitize_text_field( wp_unslash( $_POST['selected_date'] ) ) : '';
				$times   = ( isset( $_POST['times'] ) && is_array( $_POST['times'] ) )
					? array_map( 'sanitize_text_field', wp_unslash( $_POST['times'] ) )
					: array();

				if ( ! $post_id || '' === $date || empty( $times ) ) {
					wp_send_json_success( array( 'avail' => array() ) );
				}

				$item_type = get_post_meta( $post_id, 'rbfw_item_type', true );
				$is_timely = 'on' === get_post_meta( $post_id, 'manage_inventory_as_timely', true );
				$specific  = 'on' === get_post_meta( $post_id, 'enable_specific_duration', true );
				$sd_data   = get_post_meta( $post_id, 'rbfw_bike_car_sd_data', true );
				$sd_data   = is_array( $sd_data ) ? $sd_data : array();

				$avail = array();
				foreach ( $times as $time ) {
					if ( '' === $time ) {
						continue;
					}
					$per_type = array();
					foreach ( $sd_data as $row ) {
						$type = isset( $row['rent_type'] ) ? $row['rent_type'] : '';
						if ( '' === $type ) {
							continue;
						}

						if ( $is_timely && ! $specific ) {
							$duration = ! empty( $row['duration'] ) ? (int) $row['duration'] : 0;
							$d_type   = ! empty( $row['d_type'] ) ? $row['d_type'] : 'Hours';
							if ( $duration <= 0 ) {
								continue;
							}
							try {
								$start_dt = new DateTime( $date . ' ' . $time );
							} catch ( Exception $e ) {
								continue;
							}
							$hours  = ( 'Hours' === $d_type ? $duration : ( 'Days' === $d_type ? $duration * 24 : ( 'Weeks' === $d_type ? $duration * 24 * 7 : $duration * 24 * 30 ) ) );
							$end_dt = clone $start_dt;
							$end_dt->modify( "+$hours hours" );
							$per_type[ $type ] = (int) rbfw_timely_available_quantity_updated(
								$post_id, $date, $time, $end_dt->format( 'Y-m-d' ), $end_dt->format( 'H:i:s' )
							);
						} elseif ( 'appointment' === $item_type ) {
							$per_type[ $type ] = (int) rbfw_get_bike_car_sd_available_qty( $post_id, $date, $type, $time );
						} else {
							// Time is not a stock axis for this configuration.
							$per_type[ $type ] = 1;
						}
					}
					$avail[ $time ] = $per_type;
				}

				wp_send_json_success( array( 'avail' => $avail ) );
			}

			public function rbfw_get_bikecarsd_rent_info( $product_id, $rent_info , $booking_date = null ) {

				$main_array     = [];
				$rbfw_rent_data = get_post_meta( $product_id, 'rbfw_bike_car_sd_data', true ) ? get_post_meta( $product_id, 'rbfw_bike_car_sd_data', true ) : array();
				if ( ! empty( $rbfw_rent_data ) ):
					$rent_types = array_column( $rbfw_rent_data, 'price', 'rent_type' );
				else:
					$rent_types = array();
				endif;


                foreach ( $rbfw_rent_data as $key => $value ){
                    $rent_type = $value['rent_type'];
                    if ( array_key_exists( $rent_type, $rent_info ) ) {

                        if ( is_plugin_active( 'booking-and-rental-manager-seasonal-pricing/rent-seasonal-pricing.php' ) ) {
                            $rbfw_sp_prices = get_post_meta( $product_id, 'rbfw_bike_car_sd_data_sp', true );
                            if ( isset( $rbfw_sp_prices ) && $rbfw_sp_prices  ) {
                                $sp_price = check_seasonal_price_sd( $booking_date, $rbfw_sp_prices, $rent_type );
                            }
                        }
                        $type_price = (isset($sp_price) and $sp_price)?$sp_price:$value['price'];

                        $main_array[ $rent_type ] = '(' . wc_price( (float) $type_price ) . ' x ' . (float) $rent_info[ $rent_type ] . ') = ' . wc_price( (float) $type_price * (float) $rent_info[ $rent_type ] );

                    }
                }




				return $main_array;
			}

			public function rbfw_get_bikecarsd_service_info( $product_id, $service_info, $type_info = array() ) {
				$main_array     = [];
				$extra_services = function_exists( 'rbfw_get_sd_extra_service_prices_map' )
					? rbfw_get_sd_extra_service_prices_map( $product_id, $type_info )
					: array();
				if ( empty( $extra_services ) ) {
					$rbfw_extra_service_data = get_post_meta( $product_id, 'rbfw_extra_service_data', true ) ? get_post_meta( $product_id, 'rbfw_extra_service_data', true ) : array();
					if ( ! empty( $rbfw_extra_service_data ) ) {
						$extra_services = array_column( $rbfw_extra_service_data, 'service_price', 'service_name' );
					}
				}
				foreach ( $service_info as $key => $value ) {
					$service_name = $key; //Type1
					if ( $value > 0 ) {
						if ( array_key_exists( $service_name, $extra_services ) ) { // if Type1 exist in array
							$main_array[ $service_name ] = '(' . wc_price( $extra_services[ $service_name ] ) . ' x ' . (float) $value . ') = ' . wc_price( (float) $extra_services[ $service_name ] * (float) $value ); // type = quantity
						}
					}
				}

				return $main_array;
			}

			public function rbfw_bikecarsd_ticket_info( $product_id, $rbfw_start_datetime = null, $rbfw_end_date = null, $rbfw_type_info = array(), $rbfw_service_info = array(), $selected_time = null, $rbfw_regf_info = array(), $rbfw_pickup_point = null, $rbfw_dropoff_point = null, $end_time = null, $rbfw_item_quantity = null , $booking_date = null, $rbfw_management_info=[] , $rbfw_management_price=0, $rbfw_variation_info = array()) {
				global $rbfw;
				if ( ! empty( $product_id ) && ! empty( $rbfw_type_info ) ):
					$rent_price          = 0;
					$service_price       = 0;
					$total_rent_price    = 0;
					$total_service_price = 0;
					$subtotal_price      = 0;
					$total_price         = 0;
					$title               = get_the_title( $product_id );
					$main_array          = array();
					$rbfw_rent_type      = get_post_meta( $product_id, 'rbfw_item_type', true );
					$rbfw_rent_data      = get_post_meta( $product_id, 'rbfw_bike_car_sd_data', true ) ? get_post_meta( $product_id, 'rbfw_bike_car_sd_data', true ) : array();
					if ( ! empty( $rbfw_rent_data ) ):
						$rent_types = array_column( $rbfw_rent_data, 'price', 'rent_type' );
					else:
						$rent_types = array();
					endif;
					$extra_services = function_exists( 'rbfw_get_sd_extra_service_prices_map' )
						? rbfw_get_sd_extra_service_prices_map( $product_id, $rbfw_type_info )
						: array();
					if ( empty( $extra_services ) ) {
						$rbfw_extra_service_data = get_post_meta( $product_id, 'rbfw_extra_service_data', true ) ? get_post_meta( $product_id, 'rbfw_extra_service_data', true ) : array();
						if ( ! empty( $rbfw_extra_service_data ) ) {
							$extra_services = array_column( $rbfw_extra_service_data, 'service_price', 'service_name' );
						}
					}


                    foreach ( $rbfw_rent_data as $key => $value ){
                        $rent_type = $value['rent_type'];
                        if ( array_key_exists( $rent_type, $rbfw_type_info ) ) {

                            if ( is_plugin_active( 'booking-and-rental-manager-seasonal-pricing/rent-seasonal-pricing.php' ) ) {
                                $rbfw_sp_prices = get_post_meta( $product_id, 'rbfw_bike_car_sd_data_sp', true );
                                if ( isset( $rbfw_sp_prices ) && $rbfw_sp_prices  ) {
                                    $sp_price = check_seasonal_price_sd( $booking_date, $rbfw_sp_prices, $rent_type );
                                }
                            }
                            $type_price = (isset($sp_price) and $sp_price)?$sp_price:$value['price'];
                            $rent_price += (float) $rbfw_type_info[ $rent_type ] * (float) $type_price; // addup price
                        }
                    }


                    /*foreach ( $rbfw_type_info as $key => $value ):
						$rent_type = $key; //Type1
						if ( array_key_exists( $rent_type, $rent_types ) ) { // if Type1 exist in array
							$rent_price += (float) $rent_types[ $rent_type ] * (float) $value; // addup price
						}
					endforeach;*/




					if ( $rent_price > 0 ):
						$total_rent_price = (float) $rent_price;
					endif;
					foreach ( $rbfw_service_info as $key => $value ):
						$service_name = $key; //Service1
						if ( array_key_exists( $service_name, $extra_services ) ) { // if Service1 exist in array
							$service_price += (float) $extra_services[ $service_name ] * (float) $value; // quantity * price
						}
					endforeach;
					if ( $service_price > 0 ):
						$total_service_price = (float) $service_price;
					endif;

					// Per-value variation surcharge (single-day steppers).
					$total_variation_price = 0;
					if ( ! empty( $rbfw_variation_info ) && is_array( $rbfw_variation_info ) ) {
						foreach ( $rbfw_variation_info as $v ) {
							$total_variation_price += (float) ( $v['price'] ?? 0 ) * (int) ( $v['qty'] ?? 0 );
						}
					}

					if ( $total_rent_price > 0 || $total_service_price > 0 || $total_variation_price > 0 ):
						$subtotal_price = (float) $total_rent_price + (float) $total_service_price + (float) $total_variation_price;
					endif;
					if ( $subtotal_price > 0 ):
						$total_price = (float) $subtotal_price;
					endif;
					$security_deposit = rbfw_security_deposit( $product_id, $total_price, array_sum( array_map( 'absint', $rbfw_type_info ) ) );
					$total_price      = $total_price + $security_deposit['security_deposit_amount'];
					$main_array[0]['rbfw_variation_surcharge'] = $total_variation_price;
					/* Start Tax Calculations */
					$percent             = 0;
					/* End Tax Calculations */
					$main_array[0]['ticket_name']             = $title;
					$main_array[0]['security_deposit_amount'] = $security_deposit['security_deposit_amount'];
					$main_array[0]['ticket_price']            = $total_price;
					$main_array[0]['ticket_qty']              = 1;
					$main_array[0]['rbfw_pickup_point']       = $rbfw_pickup_point;
					$main_array[0]['rbfw_dropoff_point']      = $rbfw_dropoff_point;
					$main_array[0]['rbfw_start_date']         = $rbfw_start_datetime;
					$main_array[0]['rbfw_start_time']         = $selected_time;
					$main_array[0]['rbfw_end_date']           = $rbfw_end_date;
					$main_array[0]['rbfw_end_time']           = $end_time;
					$main_array[0]['rbfw_start_datetime']     = $rbfw_start_datetime . ' ' . $selected_time;
					$main_array[0]['rbfw_end_datetime']       = $rbfw_end_date . ' ' . $end_time;
					$main_array[0]['rbfw_type_info']          = $rbfw_type_info;
					$main_array[0]['rbfw_variation_info']     = $rbfw_variation_info;
					$main_array[0]['rbfw_service_info']       = $rbfw_service_info;
					$main_array[0]['rbfw_management_info']    = $rbfw_management_info;
					$main_array[0]['rbfw_rent_type']          = $rbfw_rent_type;
					$main_array[0]['rbfw_id']                 = $product_id;
					$main_array[0]['rbfw_item_quantity']      = $rbfw_item_quantity;
					if ( ! empty( $rbfw_type_info ) ) {
						foreach ( $rbfw_type_info as $key => $value ) {
							$rent_type = $key;
							if ( $value > 0 ) {
								if ( array_key_exists( $rent_type, $rent_types ) ) { // if Type exist in array
									$main_array[0]['rbfw_type_info'][ $rent_type ] = $value; // type = quantity
								}
							}
						}
					}
					if ( ! empty( $rbfw_service_info ) ) {
						foreach ( $rbfw_service_info as $key => $value ):
							$service_name = $key; //Service name
							if ( $value > 0 ) {
								if ( array_key_exists( $service_name, $extra_services ) ) { // if Service name exist in array
									$main_array[0]['rbfw_service_info'][ $service_name ] = $value; // name = quantity
								}
							}
						endforeach;
					}
					$main_array[0]['rbfw_mps_tax']   = $percent;
					$main_array[0]['duration_cost']  = $total_rent_price;
					$main_array[0]['service_cost']   = $total_service_price;
					$main_array[0]['rbfw_management_price']   = $rbfw_management_price;
					$main_array[0]['rbfw_regf_info'] = $rbfw_regf_info;
					$main_array[0]['rbfw_regf_attendees'] = ( isset( $GLOBALS['rbfw_regf_attendees'] ) && ! empty( $GLOBALS['rbfw_regf_attendees'] ) ) ? $GLOBALS['rbfw_regf_attendees'] : ( ! empty( $rbfw_regf_info ) ? array( $rbfw_regf_info ) : array() );

					return $main_array;
				else:
					return false;
				endif;
			}

			public function rbfw_bikecarsd_price_calculation( $product_id, $rbfw_bikecarsd_info, $rbfw_service_info = null, $rbfw_request = null , $booking_date = null) {
				global $rbfw;
				if ( ! empty( $product_id ) && ! empty( $rbfw_bikecarsd_info ) ):
					$rent_price          = 0;
					$service_price       = 0;
					$total_rent_price    = 0;
					$total_service_price = 0;
					$subtotal_price      = 0;
					$total_price         = 0;
					$rbfw_rent_data      = get_post_meta( $product_id, 'rbfw_bike_car_sd_data', true ) ? get_post_meta( $product_id, 'rbfw_bike_car_sd_data', true ) : array();
					if ( ! empty( $rbfw_rent_data ) ):
						$rent_types = array_column( $rbfw_rent_data, 'price', 'rent_type' );
					else:
						$rent_types = array();
					endif;
					$extra_services = function_exists( 'rbfw_get_sd_extra_service_prices_map' )
						? rbfw_get_sd_extra_service_prices_map( $product_id, $rbfw_bikecarsd_info )
						: array();
					if ( empty( $extra_services ) ) {
						$rbfw_extra_service_data = get_post_meta( $product_id, 'rbfw_extra_service_data', true ) ? get_post_meta( $product_id, 'rbfw_extra_service_data', true ) : '';
						if ( ! empty( $rbfw_extra_service_data ) ) {
							$extra_services = array_column( $rbfw_extra_service_data, 'service_price', 'service_name' );
						}
					}

                    foreach ( $rbfw_rent_data as $key => $value ){
                        $rent_type = $value['rent_type'];
                        if ( array_key_exists( $rent_type, $rbfw_bikecarsd_info ) ) {

                            if ( is_plugin_active( 'booking-and-rental-manager-seasonal-pricing/rent-seasonal-pricing.php' ) ) {
                                $rbfw_sp_prices = get_post_meta( $product_id, 'rbfw_bike_car_sd_data_sp', true );
                                if ( isset( $rbfw_sp_prices ) && $rbfw_sp_prices  ) {
                                    $sp_price = check_seasonal_price_sd( $booking_date, $rbfw_sp_prices, $rent_type );
                                }
                            }
                            $type_price = (isset($sp_price) and $sp_price)?$sp_price:$value['price'];
                            $rent_price += (float) $rbfw_bikecarsd_info[ $rent_type ] * (float) $type_price; // addup price
                        }
                    }


                    /*foreach ( $rbfw_bikecarsd_info as $key => $value ):
						$rent_type = $key;
						if ( array_key_exists( $rent_type, $rent_types ) ) {

							$rent_price += (float) $rent_types[ $rent_type ] * (float) $value; // addup price
						}
					endforeach;*/



					if ( $rent_price > 0 ):
						$total_rent_price = (float) $rent_price;
					endif;
					foreach ( $rbfw_service_info as $key => $value ):
						$service_name = $key; //Service1
						if ( array_key_exists( $service_name, $extra_services ) ) { // if Service1 exist in array
							$service_price += (float) $extra_services[ $service_name ] * (float) $value; // quantity * price
						}
					endforeach;
					if ( $service_price > 0 ):
						$total_service_price = (float) $service_price;
					endif;
					if ( $total_rent_price > 0 || $total_service_price > 0 ):
						$subtotal_price = (float) $total_rent_price + (float) $total_service_price;
					endif;
					if ( $subtotal_price > 0 ):
						$total_price = (float) $subtotal_price;
					endif;

					if ( $rbfw_request == 'rbfw_bikecarsd_total_price' ):
						return $total_price;
					elseif ( $rbfw_request == 'rbfw_bikecarsd_duration_price' ):
						return $total_rent_price;
					elseif ( $rbfw_request == 'rbfw_bikecarsd_service_price' ):
						return $total_service_price;
					else:
						return $total_price;
					endif;
				else:
					return false;
				endif;
			}

			public function rbfw_get_time_slot_by_label( $ts_label ) {
				$rbfw_time_slots = ! empty( get_option( 'rbfw_time_slots' ) ) ? get_option( 'rbfw_time_slots' ) : [];
				$ts_time         = '';
				if ( ! empty( $rbfw_time_slots ) ) {
					foreach ( $rbfw_time_slots as $key => $value ) {
						if ( $key == $ts_label ) {
							$ts_time = $value;
						}
					}
				}

				return $ts_time;
			}

			/****************************************************
			 * Appointment Type:
			 * Get Booked Time
			 ****************************************************/
			public function rbfw_get_time_booking_status( $post_id, $selected_date, $time ) {
				if ( empty( $post_id ) || empty( $selected_date ) || empty( $time ) ) {
					return false;
				}
				$rbfw_rent_type = get_post_meta( $post_id, 'rbfw_item_type', true );
				if ( $rbfw_rent_type != 'appointment' ) {
					return false;
				}
				// Start: Get Date Range
				$date_range    = [];
				$selected_date = strtotime( $selected_date );
				for (
					$currentDate = $selected_date; $currentDate <= $selected_date;
					$currentDate += ( 86400 )
				) {
					$date         = gmdate( 'd-m-Y', $currentDate );
					$date_range[] = $date;
				}
				// End: Get Date Range
				$total_qty                       = 0;
				$appointment_max_qty_per_session = get_post_meta( $post_id, 'rbfw_sd_appointment_max_qty_per_session', true );
				if ( ! empty( $rbfw_inventory ) ) {
					foreach ( $date_range as $key => $range_date ) {
						foreach ( $rbfw_inventory as $key => $inventory ) {
							$booked_dates    = ! empty( $inventory['booked_dates'] ) ? $inventory['booked_dates'] : [];
							$rbfw_start_time = ! empty( $inventory['rbfw_start_time'] ) ? $inventory['rbfw_start_time'] : '';
							$rbfw_type_info  = ! empty( $inventory['rbfw_type_info'] ) ? $inventory['rbfw_type_info'] : [];
							if ( in_array( $range_date, $booked_dates ) && ( $time == $rbfw_start_time ) ) {
								foreach ( $rbfw_type_info as $type_name => $type_qty ) {
									$total_qty += $type_qty;
								}
							}
						}
					}
				}
				$remaining_stock = $appointment_max_qty_per_session - $total_qty;
				$remaining_stock = max( 0, $remaining_stock );
				if ( $remaining_stock > 0 ) {
					return false;
				} else {
					return true;
				}
			}

			public function rbfw_bikecarsd_time_table() {
				/*if ( ! ( isset( $_POST['nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'rbfw_ajax_action' ) ) ) {
					return;
				}*/
                $ajax_action = 'rbfw_bikecarsd_time_table_action';

                check_ajax_referer( $ajax_action, 'nonce' );

				if ( isset( $_POST['post_id'] ) ) {
					$id                 = rbfw_ajax_item_id( 'post_id' );
					$selected_date      = isset( $_POST['selected_date'] ) ? sanitize_text_field( wp_unslash( $_POST['selected_date'] ) ) : '';
					$is_muffin_template = isset( $_POST['is_muffin_template'] ) ? sanitize_text_field( wp_unslash( $_POST['is_muffin_template'] ) ) : '';
					$time_slot_switch   = isset( $_POST['time_slot_switch'] ) ? sanitize_text_field( wp_unslash( $_POST['time_slot_switch'] ) ) : '';
                    include( RBFW_Function::get_template_path( 'template_segment/single_day_info.php' ) );
                }
				wp_die();
			}

			public function rbfw_bikecarsd_type_list() {
                $ajax_action = 'rbfw_bikecarsd_type_list_action';
				include( RBFW_Function::get_template_path( 'template_segment/single_day_info.php' ) );
				wp_die();
			}

			public function rbfw_bikecarsd_ajax_price_calculation() {
				if ( ! ( isset( $_POST['nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'rbfw_ajax_action' ) ) ) {
					return;
				}

				global $rbfw;
				$content                 = '';
				$sd_input_data_sabitized = RBFW_Function::data_sanitize($_POST);
				$post_id             = rbfw_ajax_item_id( 'post_id' );
				$bikecarsd_price     = 0;
				$service_price       = 0;
				$total_service_price = 0;
				$subtotal_price      = 0;
				$total_price         = 0;
				foreach ( $sd_input_data_sabitized['bikecarsd_price_arr'] as $key => $value ):
					$bikecarsd_price += (float) $value['data_qty'] * (float) $value['data_price'];
				endforeach;
				$total_bikecarsd_price = (float) $bikecarsd_price;
                $service_price_arr = $sd_input_data_sabitized['service_price_arr'];
				if ( ! empty( $service_price_arr ) ) {
					foreach ( $sd_input_data_sabitized['service_price_arr'] as $key => $value ):
						$service_price += (float) $value['data_qty'] * (float) $value['data_price'];
					endforeach;
				}
				if ( $service_price > 0 ):
					$total_service_price = (float) $service_price;
				endif;
				if ( $total_bikecarsd_price > 0 || $total_service_price > 0 ):
					$subtotal_price = (float) $total_bikecarsd_price + (float) $total_service_price;
				endif;
				if ( $subtotal_price > 0 ):
					$total_price = (float) $subtotal_price;
				endif;
				/* Start Tax Calculations */
				$tax_status          = '';
				/* End Tax Calculations */
				$content .= '<div class="item rbfw_bikecarsd_price_summary">
                                <div class="item-content rbfw-costing">
                                    <ul class="rbfw-ul">
                                        <li class="duration-costing rbfw-cond">' . (
                    ( $rbfw->get_option_trans( 'rbfw_text_duration_cost', 'rbfw_basic_translation_settings' ) && want_loco_translate() == 'no' )
                        ? esc_html( $rbfw->get_option_trans( 'rbfw_text_duration_cost', 'rbfw_basic_translation_settings' ) )
                        : esc_html__( 'Duration Cost', 'booking-and-rental-manager-for-woocommerce' )
                    ) . ' <span class="price-figure" data-price="' . $total_bikecarsd_price . '">' . wc_price( $total_bikecarsd_price ) . '</span></li>';
				// Guard on the computed total, not on the array: the steppers post a row per
				// service even when every quantity is 0, which printed a "Resource Cost 0.00" line.
				if ( $total_service_price > 0 ) {
					$content .= '<li class="resource-costing rbfw-cond">' . (
                        ( $rbfw->get_option_trans( 'rbfw_text_resource_cost', 'rbfw_basic_translation_settings' ) && want_loco_translate() == 'no' )
                            ? esc_html( $rbfw->get_option_trans( 'rbfw_text_resource_cost', 'rbfw_basic_translation_settings' ) )
                            : esc_html__( 'Resource Cost', 'booking-and-rental-manager-for-woocommerce' )
                        ) . ' <span class="price-figure" data-price="' . $total_service_price . '">' . wc_price( $total_service_price ) . '</span></li>';
				}
				$content .= '<li class="subtotal">' . (
                    ( $rbfw->get_option_trans( 'rbfw_text_subtotal', 'rbfw_basic_translation_settings' ) && want_loco_translate() == 'no' )
                        ? esc_html( $rbfw->get_option_trans( 'rbfw_text_subtotal', 'rbfw_basic_translation_settings' ) )
                        : esc_html__( 'Subtotal', 'booking-and-rental-manager-for-woocommerce' )
                    )  . '<span class="price-figure" data-price="' . $subtotal_price . '">' . wc_price( $subtotal_price ) . '</span></li>';

				$deposit_rows = isset( $sd_input_data_sabitized['bikecarsd_price_arr'] ) && is_array( $sd_input_data_sabitized['bikecarsd_price_arr'] ) ? $sd_input_data_sabitized['bikecarsd_price_arr'] : array();
				$deposit_quantity = array_sum( array_map( static function ( $row ) { return is_array( $row ) && isset( $row['data_qty'] ) ? absint( $row['data_qty'] ) : 0; }, $deposit_rows ) );
				$security_deposit = rbfw_security_deposit( $post_id, $subtotal_price, $deposit_quantity );
				if ( $security_deposit['security_deposit_desc'] ) {
					$content .= '<li class="subtotal">' . ( ! empty( get_post_meta( $post_id, 'rbfw_security_deposit_label', true ) ) ? get_post_meta( $post_id, 'rbfw_security_deposit_label', true ) : 'Security Deposit' ) . '<span class="price-figure" data-price="' . $security_deposit['security_deposit_amount'] . '">' . $security_deposit['security_deposit_desc'] . '</span></li>';
				}
				$total_price = $total_price + $security_deposit['security_deposit_amount'];
				$content     .= '<li class="total"><strong>' . (
                    ( $rbfw->get_option_trans( 'rbfw_text_total', 'rbfw_basic_translation_settings' ) && want_loco_translate() == 'no' )
                        ? esc_html( $rbfw->get_option_trans( 'rbfw_text_total', 'rbfw_basic_translation_settings' ) )
                        : esc_html__( 'Total', 'booking-and-rental-manager-for-woocommerce' )
                    ) . '</strong> <span class="price-figure" data-price="' . $total_price . '">' . wc_price( $total_price ) . ' ' . $tax_status . '</span></li>


                                    </ul>
                                    <span class="rbfw-loader"><i class="fas fa-spinner fa-spin"></i></span>
                                </div>
                            </div>';
				echo wp_kses( $content, rbfw_allowed_html() );
				wp_die();
			}

			public function rbfw_timely_variation_price_calculation() {
				include( RBFW_Function::get_template_path( 'template_segment/timely_info.php' ) );
				wp_die();
			}

			public function rbfw_timely_price_calculation() {
				if ( ! ( isset( $_POST['nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'rbfw_ajax_action' ) ) ) {
					return;
				}
				include( RBFW_Function::get_template_path( 'template_segment/rbfw_timely_price_calculation.php' ) );
				wp_die();
			}

			public function particular_time_date_dependent() {
				/*if ( ! ( isset( $_POST['nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'rbfw_ajax_action' ) ) ) {
					return;
				}*/

                check_ajax_referer( 'particular_time_date_dependent_action', 'nonce' );

				$post_id           = rbfw_ajax_item_id( 'post_id' );
				$selected_date     = isset( $_POST['selected_date'] ) ? sanitize_text_field( wp_unslash( $_POST['selected_date'] ) ) : '';
				$type              = isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : '';
				$selector          = ( isset( $_POST['selector'] ) && sanitize_text_field( wp_unslash( $_POST['selector'] ) ) ) ? sanitize_text_field( wp_unslash( $_POST['selector'] ) ) : '.rbfw-select.rbfw-time-price.pickup_time';
				$times_particulars = rbfw_get_available_times_particulars( $post_id, $selected_date, $type, $selector );
				echo wp_json_encode( $times_particulars );
				wp_die();
			}

			/**
			 * AJAX: return the time slots that are fully sold out for the selected date.
			 * Used by the single-day / appointment frontend to disable unavailable slots
			 * before the customer clicks them.
			 */
			public function rbfw_bikecarsd_sold_out_times() {
				check_ajax_referer( 'rbfw_bikecarsd_sold_out_times_action', 'nonce' );

				$post_id       = rbfw_ajax_item_id( 'post_id', false );
				$selected_date = isset( $_POST['selected_date'] ) ? sanitize_text_field( wp_unslash( $_POST['selected_date'] ) ) : '';

				$sold_out_times = array();
				if ( $post_id && $selected_date ) {
					$sold_out_times = rbfw_get_sd_sold_out_times( $post_id, $selected_date );
				}

				wp_send_json_success( array( 'sold_out_times' => $sold_out_times ) );
			}

			public function rbfw_service_type_timely_stock() {
				/*if ( ! ( isset( $_POST['nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'rbfw_ajax_action' ) ) ) {
					return;
				}*/
                check_ajax_referer( 'rbfw_service_type_timely_stock_action', 'nonce' );

				$post_id                  = rbfw_ajax_item_id( 'post_id' );
				$start_date               = isset( $_POST['rbfw_bikecarsd_selected_date'] ) ? sanitize_text_field( wp_unslash( $_POST['rbfw_bikecarsd_selected_date'] ) ) : '';
				$enable_specific_duration = isset( $_POST['enable_specific_duration'] ) ? sanitize_text_field( wp_unslash( $_POST['enable_specific_duration'] ) ) : '';
				$start_time               = isset( $_POST['pickup_time'] ) ? sanitize_text_field( wp_unslash( $_POST['pickup_time'] ) ) : '00:00';
				$rbfw_bike_car_sd_data    = get_post_meta( $post_id, 'rbfw_bike_car_sd_data', true ) ? get_post_meta( $post_id, 'rbfw_bike_car_sd_data', true ) : [];
                $sd_service_info = [];
                foreach ( $rbfw_bike_car_sd_data as $value ) {
                    $sp_price = '';
                    if ( is_plugin_active( 'booking-and-rental-manager-seasonal-pricing/rent-seasonal-pricing.php' ) ) {
                        $rbfw_sp_prices = get_post_meta( $post_id, 'rbfw_bike_car_sd_data_sp', true );
                        if ( isset( $rbfw_sp_prices ) && $rbfw_sp_prices  ) {
                            $sp_price = check_seasonal_price_sd( $start_date, $rbfw_sp_prices, $value['rent_type'] );
                        }
                    }
                    $type_price = (isset($sp_price) and $sp_price)?$sp_price:$value['price'];


                    /*if ( $enable_specific_duration == 'on' ) {
						$d_type   = $value['start_time'];
						$duration = $value['end_time'];
					} else {
						$d_type   = $value['d_type'];
						$duration = $value['duration'];
					}*/




                    if ( $enable_specific_duration == 'on' ) {
                        $start_time = $value['start_time'];
                        $end_time = $value['end_time'];
                        $end_date = $start_date;
                    } else {
                        $start_date_time   = new DateTime( $start_date . ' ' . $start_time );
                        $for_end_date_time = clone $start_date_time;
                        $d_type   = $value['d_type'];
                        $duration = $value['duration'];
                        $total_hours = ( $d_type == 'Hours' ? $duration : ( $d_type == 'Days' ? (int) $duration * 24 : ( $d_type == 'Weeks' ? (int) $duration * 24 * 7 : (int) $duration * 24 * 30 ) ) );
                        $for_end_date_time->modify( "+$total_hours hours" );
                        $end_date = $for_end_date_time->format( 'Y-m-d' );
                        $end_time = $for_end_date_time->format( 'H:i:s' );
                    }

                    $rbfw_timely_available_quantity = rbfw_timely_available_quantity_updated( $post_id, $start_date, $start_time, $end_date, $end_time );

                    /* A fixed-time option (e.g. Morning 7:00 am - 12:00 pm) cannot be booked
                       for today once its start time has passed in the site timezone, or while
                       it is inside the Buffer Time Before lead time. */
                    $unavailable = '';
                    if ( 'on' === $enable_specific_duration && 'on' === get_post_meta( $post_id, 'enable_specific_duration', true ) ) {
                        $unavailable = rbfw_pickup_time_unavailable( $post_id, $start_date, $start_time );
                        if ( '' !== $unavailable ) {
                            $rbfw_timely_available_quantity = 0;
                        }
                    }
                    $sd_service_info[$value['rent_type']] = array('price'=>$type_price,'stock'=>$rbfw_timely_available_quantity,'unavailable'=>$unavailable,'seasonal'=>(bool) $sp_price);
				}

                $sd_extra_service_info = [];

                $rbfw_extra_service_data = get_post_meta($post_id, 'rbfw_extra_service_data', true) ? get_post_meta($post_id, 'rbfw_extra_service_data', true) : [];

                foreach ($rbfw_extra_service_data as $value) {
                    $max_es_available_qty = rbfw_get_bike_car_sd_es_available_qty($post_id, $start_date, $value['service_name']);
                    if($value['service_qty'] > 0){
                        $sd_extra_service_info[$value['service_name']] = array($max_es_available_qty);
                    }
                }



                // Re-render the variation selector server-side with the per-variation
                // remaining stock for the selected date (single source of truth in
                // rbfw_render_sd_variation_field()); the browser only swaps the markup.
                $variation_html         = '';
                $rbfw_enable_variations = get_post_meta( $post_id, 'rbfw_enable_variations', true );
                $rbfw_variations_data   = get_post_meta( $post_id, 'rbfw_variations_data', true );
                if ( 'yes' === $rbfw_enable_variations && ! empty( $rbfw_variations_data ) && function_exists( 'rbfw_render_sd_variation_field' ) ) {
                    $selected_variations = array();
                    if ( isset( $_POST['rbfw_variation_qty'] ) && is_array( $_POST['rbfw_variation_qty'] ) ) {
                        foreach ( wp_unslash( $_POST['rbfw_variation_qty'] ) as $field_id => $values ) {
                            if ( ! is_array( $values ) ) {
                                continue;
                            }
                            $field_id = sanitize_text_field( $field_id );
                            foreach ( $values as $value_name => $qty ) {
                                $value_name = sanitize_text_field( $value_name );
                                $qty        = (int) $qty;
                                if ( '' !== $value_name && $qty > 0 ) {
                                    $selected_variations[ $field_id ][ $value_name ] = $qty;
                                }
                            }
                        }
                    }
                    $selected_date_dmy = $start_date ? gmdate( 'd-m-Y', strtotime( $start_date ) ) : '';
                    $variation_html    = rbfw_render_sd_variation_field( $post_id, $rbfw_variations_data, $selected_date_dmy, $selected_variations );
                }

                echo wp_json_encode(array('service_info'=>$sd_service_info,'extra_service_info'=>$sd_extra_service_info,'variation_html'=>$variation_html));
                wp_die();
			}



            public function rbfw_bike_car_sd_frontend_scripts( $rbfw_post_id ) {
				global $post;
				$post_id = ! empty( $post->ID ) ? $post->ID : '';
				if ( ! empty( $rbfw_post_id ) ) {
					$post_id = $rbfw_post_id;
				}
				if ( empty( $post_id ) ) {
					return;
				}
				$rent_type = get_post_meta( $post_id, 'rbfw_item_type', true );
				if ( $rent_type != 'bike_car_sd' && $rent_type != 'appointment' && ( is_a( $post, 'WP_Post' ) && ! has_shortcode( $post->post_content, 'rent-add-to-cart' ) ) ):
					return;
				endif;
			}
		}
		new RBFW_BikeCarSd_Function();
	}
