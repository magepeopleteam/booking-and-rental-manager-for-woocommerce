function rbfwSdDepositQuantity() {
    if (jQuery('#rbfw_security_deposit_per_quantity').val() !== 'yes') return 1;
    var $rentTypes = jQuery('.rbfw_bikecarsd_qty');
    if ($rentTypes.length) {
        var rentedUnits = 0;
        $rentTypes.each(function () { rentedUnits += Math.max(0, parseInt(jQuery(this).val(), 10) || 0); });
        return rentedUnits;
    }
    var $variations = jQuery('.rbfw-variation-qty-input');
    if ($variations.length) {
        var units = 0;
        $variations.each(function () { units += Math.max(0, parseInt(jQuery(this).val(), 10) || 0); });
        return units;
    }
    return Math.max(0, parseInt(jQuery('#rbfw_item_quantity').val(), 10) || 0);
}

/* Stock cap reader, shared with md_script.js (which loads first). Defined here
   defensively so this file still reads a cap correctly on its own: an absent or
   blank max means the row does not track stock (no cap), while a literal max="0"
   is a real sold-out and must hold at 0. Reading it as
   `parseInt(input.attr('max')) || N` turned that 0 into the fallback N, letting
   the +/- buttons raise the value past a cap the browser still enforced — the
   native form validation then refused the booking with "The value must be 0." */
if (typeof rbfwStepMax !== 'function') {
    window.rbfwStepMax = function ($input) {
        var raw = $input.attr('max');
        if (raw === undefined || raw === null || raw === '') {
            return Infinity;
        }
        var n = parseInt(raw, 10);
        return isNaN(n) ? Infinity : n;
    };
}

(function($) {
    
    $(document).ready(function() {

        datepicker_inline();

        jQuery('body').on('focusin', '.pickup_date_timely', function(e) {
            jQuery(this).datepicker({
                dateFormat: js_date_format,
                minDate: 0,
                beforeShowDay: function(date)
                {
                    return rbfwDayStockWrap(date, rbfw_off_day_dates(date,'md',rbfw_today_booking_enable()));
                },
                onSelect: function (dateString, data) {
                    let date_ymd = data.selectedYear + '-' + ('0' + (parseInt(data.selectedMonth) + 1)).slice(-2) + '-' + ('0' + parseInt(data.selectedDay)).slice(-2);
                    jQuery('input[name="rbfw_bikecarsd_selected_date"]').val(date_ymd).trigger('change');
                },
            });
        });



        jQuery('body').on('change', '#rbfw_bikecarsd_selected_date', function(e) {




            rbfwHideSingleDayDurationSummary();

            let post_id = jQuery('.rbfw_post_id').val();
            let manage_inventory_as_timely = $('#manage_inventory_as_timely').val();
            let enable_specific_duration = $('#enable_specific_duration').val();

            let time_slot_switch = jQuery('#rbfw_time_slot_switch').val();
            let start_date_ymd = jQuery('#rbfw_bikecarsd_selected_date').val();
            let rbfw_particulars_data = jQuery('#rbfw_particulars_data').val();
            let rdfw_available_time = jQuery('#rdfw_available_time').val();


            if(manage_inventory_as_timely=='on'){
                if(enable_specific_duration=='on'){
                    /*enable specific time and time slot not factor*/
                    rbfw_service_type_timely_stock_ajax(post_id,start_date_ymd,'','on');
                }else{
                    if(time_slot_switch=='no'){
                        /*disable specific time and time slot disable*/
                        rbfw_service_type_timely_stock_ajax(post_id,start_date_ymd,'',enable_specific_duration);
                    }else{
                        /*disable specific time and time slot enable*/
                        getAvailableTimes(rbfw_particulars_data , start_date_ymd,rdfw_available_time,'pickup_time');
                        //particular_time_date_dependent_ajax(post_id,start_date_ymd,'time_enable',time_slot_switch,'');
                        // Listener registered once at document-ready level below — do NOT re-bind here.
                        // Grey out pickup times that are sold out (see helper below).
                        rbfwFetchPickupSoldOut(post_id, start_date_ymd);

                    }
                }

            }else{
                if(time_slot_switch=='yes'){

                    getAvailableTimes(rbfw_particulars_data , start_date_ymd,rdfw_available_time,'rbfw_bikecarsd_time_table_wrap','calendar');


                    // particular_time_date_dependent_ajax(post_id,start_date_ymd,'sd','yes','.rbfw_bikecarsd_time_table_wrap');

                }else{

                    let is_muffin_template = jQuery('.rbfw_muffin_template').length;
                    if(is_muffin_template > 0){
                        is_muffin_template = '1';
                    } else {
                        is_muffin_template = '0';
                    }

                    jQuery.ajax({
                        type: 'POST',
                        url: rbfw_ajax_front.rbfw_ajaxurl,
                            data: {
                                'action' : 'rbfw_bikecarsd_time_table',
                                'post_id': post_id,
                                'selected_date': start_date_ymd,
                                'is_muffin_template': is_muffin_template,
                                'nonce' : rbfw_ajax_front.nonce_bikecarsd_time_table
                            },
                            beforeSend: function() {
                                jQuery('.rbfw-bikecarsd-result').empty();
                                jQuery('.rbfw_bikecarsd_time_table_container').remove();
                                jQuery('.rbfw_bikecarsd_pricing_table_wrap').addClass('rbfw_loader_in');
                                jQuery('.rbfw_bikecarsd_pricing_table_wrap').append('<i class="fas fa-spinner fa-spin"></i>');
                                var rent_type = jQuery('#rbfw_rent_type').val();
                            },
                            success: function (response) {

                                jQuery('.rbfw-bikecarsd-step[data-step="1"]').hide();
                                jQuery('.rbfw_bikecarsd_pricing_table_wrap').removeClass('rbfw_loader_in');
                                jQuery('.rbfw_bikecarsd_pricing_table_wrap i.fa-spinner').remove();

                                jQuery('.rbfw-bikecarsd-result').append(response);
                                var time_slot_switch = jQuery('#time_slot_switch').val();

                                jQuery('.rbfw_back_step_btn').attr('back-step','1');
                                jQuery('.rbfw_muff_registration_wrapper .rbfw_regf_wrap').show();

                            },
                            complete:function(data) {
                                // Defined in rbfw_script.js; both files are enqueued on the
                                // booking page and this runs at AJAX-complete time, long
                                // after every script has loaded. Guarded anyway so a partial
                                // asset load can never throw here — an exception in complete
                                // aborts the sequence before the global ajaxComplete fires,
                                // which silently kills the variation-surcharge recalc.
                                // Date chosen: reveal the time-slot list this response
                                // just rendered into the result area.
                                if (typeof rbfwScrollBookingStepIntoView === 'function') {
                                    rbfwScrollBookingStepIntoView('.rbfw-bikecarsd-result');
                                }
                            }
                    });
                }
            }
        });

        /*
         * Timely stock AJAX on pickup-time change.
         * Registered ONCE here so re-selecting a date never stacks duplicate listeners.
         */
        jQuery('body').on('change', '.rbfw_bikecarsd_pricing_table_wrap #pickup_time', function (e) {
            let manage_inventory_as_timely = jQuery('#manage_inventory_as_timely').val();
            if (manage_inventory_as_timely !== 'on') return;

            let post_id          = jQuery('.rbfw_post_id').val();
            let start_date       = jQuery('#rbfw_bikecarsd_selected_date').val();
            let start_time       = jQuery(this).val();
            let time_slot_switch = jQuery('#rbfw_time_slot_switch').val();

            jQuery('#rbfw_start_time').val(start_time);

            if (time_slot_switch === 'yes') {
                if (start_date === '' || start_time === '') {
                    alert((window.rbfw_translation||{}).enter_date || 'Please enter the date');
                    return;
                }
            } else {
                if (start_date === '') {
                    alert((window.rbfw_translation||{}).enter_date || 'Please enter the date');
                    return;
                }
            }
            rbfw_service_type_timely_stock_ajax(post_id, start_date, start_time);
        });


        /*start single day hourly inventory managed*/

        jQuery(document).on('click', '.rbfw_service_type .single-type-timely', function(e) {


            if (jQuery(this).hasClass('rbfw-sold-out')) {
                return;
            }

            let rbfw_bikecarsd_selected_date = jQuery('#rbfw_bikecarsd_selected_date').val();
            let time_slot_switch = jQuery('#rbfw_time_slot_switch').val();
            if(rbfw_bikecarsd_selected_date==''){
                alert((window.rbfw_translation||{}).enter_pickup_date || 'Please enter the pickup date');
                return;
            }

            let start_date = jQuery('#rbfw_bikecarsd_selected_date').val();
            let enable_specific_duration = jQuery('#enable_specific_duration').val();

            if(enable_specific_duration=='on'){
                var start_time = jQuery(this).data('start_time');
                var end_time = jQuery(this).data('end_time');
                jQuery('#rbfw_start_time').val(start_time);
                jQuery('#rbfw_end_date').val(start_date);
                jQuery('#rbfw_end_time').val(end_time);
            }else{

                console.log('start_date',start_date);

                var duration = parseInt(jQuery(this).data('duration'), 10) || 0;
                var duration_type = jQuery(this).data('d_type');
                var start_time ='';

                console.log('start_time',start_time);

                if(time_slot_switch == 'yes'){
                    start_time = jQuery('.rbfw-select.rbfw-time-price.pickup_time').val();
                    if(start_time == ''){
                        alert((window.rbfw_translation||{}).enter_pickup_time || 'Please enter the pickup time');
                        return;
                    }
                }

                jQuery('#rbfw_start_time').val(start_time);

                // Pickup times render in 12-hour form (e.g. "1:00 PM"); a naive
                // split(':') would read that as 01:00 and drop the meridiem, so a
                // 1:00 PM + 1h booking ended at "02:00". Parse hours/minutes with
                // AM/PM awareness (also tolerates plain 24-hour "13:00").
                let rbfwParseClock = function (t) {
                    t = (t || '').toString().trim();
                    let m = t.match(/^(\d{1,2}):(\d{2})(?::\d{2})?\s*([AaPp][Mm])?$/);
                    if (!m) { return { h: 0, i: 0 }; }
                    let h = parseInt(m[1], 10) || 0;
                    let i = parseInt(m[2], 10) || 0;
                    let ap = m[3] ? m[3].toUpperCase() : '';
                    if (ap === 'PM' && h < 12) { h += 12; }
                    if (ap === 'AM' && h === 12) { h = 0; }
                    return { h: h, i: i };
                };

                let dateParts = start_date.split('-').map(Number);
                let tp = rbfwParseClock(start_time || '00:00');
                let startDateTime = new Date(
                    dateParts[0],
                    dateParts[1] - 1,
                    dateParts[2],
                    tp.h,
                    tp.i,
                    0
                );


// Add duration
                if(duration_type === 'Hours'){
                    startDateTime.setHours(startDateTime.getHours() + duration);
                } else if(duration_type === 'Days'){
                    startDateTime.setDate(startDateTime.getDate() + duration);
                } else if(duration_type === 'Weeks'){
                    startDateTime.setDate(startDateTime.getDate() + (duration * 7));
                } else if(duration_type === 'Months'){
                    startDateTime.setDate(startDateTime.getDate() + (duration * 30));
                }


// Format local end date/time (no UTC conversion)
                let year = startDateTime.getFullYear();
                let month = String(startDateTime.getMonth() + 1).padStart(2, '0');
                let day = String(startDateTime.getDate()).padStart(2, '0');
                let endDate = `${year}-${month}-${day}`;



                let hours = String(startDateTime.getHours()).padStart(2, '0');
                let minutes = String(startDateTime.getMinutes()).padStart(2, '0');
                let endTime = `${hours}:${minutes}`;

                jQuery('#rbfw_end_date').val(endDate);
                jQuery('#rbfw_end_time').val(endTime);

            }

            rbfwUpdateSingleDayDurationSummary(jQuery(this));

            let available_quantity = jQuery(this).attr('data-available_quantity');
           
            let service_type = jQuery(this).data('text');
            let service_price = jQuery(this).data('price');

            // A "Quantity first" item with variations (Color/Size steppers) gets an
            // unselected placeholder first: the steppers stay locked (see
            // rbfwVariationGroupCap() in rbfw_script.js) until a real quantity is
            // chosen here, which then caps how much can be distributed across them.
            // A "Pick variations" item (the default) hides this row: its steppers
            // set the quantity, limited to the units this duration has free
            // (data-rbfw-limit). An item without variations keeps the old
            // default-to-1 behavior.
            var $variationInputs = jQuery('.rbfw-variation-qty-input');
            var hasVariations = $variationInputs.length > 0;
            var quantityFirst = hasVariations
                && typeof window.rbfwVariationQtyMode === 'function'
                && window.rbfwVariationQtyMode($variationInputs.first().closest('form')) === 'quantity';
            var chooseQuantityLabel = (typeof rbfw_translation !== 'undefined' && rbfw_translation.choose_quantity) ? rbfw_translation.choose_quantity : 'Choose number of quantity';
            var  quantity_options = quantityFirst
                ? '<option value="">' + jQuery('<div>').text(chooseQuantityLabel).html() + '</option>'
                : '';
            for (let i = 1; i <= available_quantity; i++) {
                quantity_options += "<option value="+i+">"+i+"</option>";
            }
            jQuery('#rbfw_item_quantity').html(quantity_options).attr('data-rbfw-limit', parseInt(available_quantity, 10) || 0);
            jQuery('.rbfw_quantiry_area_sd .rbfw_sd_price_input').val(service_price);
            jQuery('.rbfw_quantiry_area_sd .rbfw_sd_price').text(wc_price_rbfw(service_price));
            jQuery(".rbfw_quantiry_area_sd").show();
            jQuery(".rbfw_extra_service_sd").show();
            var rbfw_service_price = jQuery('#rbfw_item_quantity').val() * service_price;
            jQuery('#rbfw_service_price').val(rbfw_service_price);

            jQuery('#rbfw_service_type_for_st').val(service_type);

            // Duration-aware: refine the pickup dropdown for the chosen rent type so
            // times whose [start, start + this duration] window is full are disabled.
            rbfwApplyPickupSoldOut(service_type);

            jQuery('.single-type-timely').each(function(index, element) {
                jQuery('.single-type-timely').removeClass('selected');
            });
            if(start_date!=''){
                jQuery(this).addClass('selected');
            }
            jQuery('button.rbfw_bikecarsd_book_now_btn').removeAttr('disabled');
            jQuery(' button.rbfw_bikecarsd_book_now_btn').removeClass('rbfw_disabled_button');
            rbfw_price_calculation_sd();

            // With variations, the steppers decide the quantity, the price and the
            // Book Now state: re-apply them to the rebuilt Quantity selector now
            // instead of waiting for the next AJAX round-trip to do it.
            if (hasVariations && typeof window.rbfwVariationRecalc === 'function') {
                var $durationForm = $variationInputs.first().closest('form');
                window.rbfwVariationRecalc($durationForm.length ? $durationForm : jQuery(document));
            }
        });

        jQuery('body').on('change','#rbfw_item_quantity',function (e) {
            var rbfw_service_price = jQuery('#rbfw_item_quantity').val() * jQuery(".rbfw_sd_price_input").val();
            jQuery('#rbfw_service_price').val(rbfw_service_price);
            rbfw_price_calculation_sd();
        });

        function updateTotalSdTypeCheckbox() {
            let total = 0;
            let hasQty = false;
            jQuery(".rbfw_bikecarsd_checkbox").each(function() {
                let checkbox = jQuery(this);
                let qtyInput = checkbox.closest("label").find(".rbfw_bikecarsd_qty");
                let price = parseFloat(qtyInput.data("price")) || 0;
                let qty = parseInt(qtyInput.val()) || 0;
                if (checkbox.is(":checked")) {
                    total += price * qty;
                    if (qty > 0) {
                        hasQty = true; // mark that we found one
                    }
                }
            });

            if (hasQty) {
                jQuery('.rbfw_bikecarsd_es_price_table').show();
                jQuery('button.rbfw_bikecarsd_book_now_btn').removeAttr('disabled');
                jQuery(' button.rbfw_bikecarsd_book_now_btn').removeClass('rbfw_disabled_button');
            }else{
                jQuery('.rbfw_bikecarsd_es_price_table').hide();
                jQuery('button.rbfw_bikecarsd_book_now_btn').attr('disabled',true);
                jQuery('button.rbfw_bikecarsd_book_now_btn').addClass('rbfw_disabled_button');
            }

            jQuery("#rbfw_service_price").val(total.toFixed(2));
            rbfw_price_calculation_sd();

            // The toggle-switch row sets its hidden qty input's value directly
            // (above), without an input/change event the generic rbfw_script.js
            // listener could catch — so when variations are present, correct the
            // Book Now state it just set with the cap-aware rule (every unit must
            // be assigned a variant before booking).
            if (jQuery('.rbfw-variation-qty-input').length && typeof window.rbfwVariationRecalc === 'function') {
                var $rtForm = jQuery('.rbfw_bikecarsd_qty').first().closest('form');
                window.rbfwVariationRecalc($rtForm.length ? $rtForm : jQuery(document));
            }
        }


        jQuery(document).on("change", ".rbfw_bikecarsd_checkbox", function(e) {
            let qtyInput = jQuery(this).closest("label").find(".rbfw_bikecarsd_qty");
            if (jQuery(this).is(":checked")) {
                qtyInput.show().val(1); // default to 1 when checked
            } else {
                qtyInput.hide().val(0);
            }
            updateTotalSdTypeCheckbox();
        });


        jQuery(document).on("input", ".rbfw_bikecarsd_qty", function(e) {
            updateTotalSdTypeCheckbox();
        });



        function updateTotalSdExtraServiceCheckbox() {
            let total = 0;
            jQuery(".rbfw_extra_service_sd_checkbox").each(function() {
                let checkbox = jQuery(this);
                let qtyInput = checkbox.closest("label").find(".rbfw_servicesd_qty");
                let price = parseFloat(qtyInput.data("price")) || 0;
                let qty = parseInt(qtyInput.val()) || 0;
                if (checkbox.is(":checked")) {
                    total += price * qty;
                }
            });

            jQuery("#rbfw_es_service_price").val(total.toFixed(2));
            if(total){
                jQuery('.extra_service_cost.rbfw-cond').show();
            }else{
                jQuery('.extra_service_cost.rbfw-cond').hide();
            }



            rbfw_price_calculation_sd();
        }


        jQuery(document).on("change", ".rbfw_extra_service_sd_checkbox", function(e) {
            let qtyInput = jQuery(this).closest("label").find(".rbfw_servicesd_qty");
            if (jQuery(this).is(":checked")) {
                qtyInput.show().val(1); // default to 1 when checked
            } else {
                qtyInput.hide().val(0);
            }
            updateTotalSdExtraServiceCheckbox();
        });


        jQuery(document).on("input", ".rbfw_servicesd_qty", function(e) {
            updateTotalSdExtraServiceCheckbox();
        });





        // When quantity changes manually
        jQuery(document).on("input", ".rbfw_bikecarsd_qty", function() {
            calculateTotal();
        });

        // When plus button clicked
        jQuery(document).on("click", ".rbfw_bikecarsd_qty_plus", function(e) {

            e.preventDefault();


                let $input = jQuery(this).siblings(".rbfw_bikecarsd_qty");
                let max = rbfwStepMax($input);
                let value = parseInt($input.val()) || 0;
                if (value < max) {
                    $input.val(value + 1).trigger("input");
                }



        });

        // When minus button clicked
        jQuery(document).on("click", ".rbfw_bikecarsd_qty_minus", function(e) {
            e.preventDefault();
            let $input = $(this).siblings(".rbfw_bikecarsd_qty");
            let min = parseInt($input.attr("min")) || 0;
            let value = parseInt($input.val()) || 0;
            if (value > min) {
                $input.val(value - 1).trigger("input");
            }
        });

        function calculateServiceTotal() {
            let total = 0;

            jQuery(".rbfw_servicesd_qty").each(function() {
                let qty = parseInt(jQuery(this).val()) || 0;
                let price = parseFloat(jQuery(this).data("price")) || 0;
                total += qty * price;
            });

            jQuery("#rbfw_es_service_price").val(total);
            rbfw_price_calculation_sd();
        }

        // Plus button click
        $(document).on("click", ".rbfw_servicesd_qty_plus", function(e) {
            e.preventDefault();
            let $input = $(this).siblings(".rbfw_servicesd_qty");
            let max = rbfwStepMax($input);
            let value = parseInt($input.val()) || 0;
            if (value < max) {
                $input.val(value + 1).trigger("input");
            }
        });

        // Minus button click
        $(document).on("click", ".rbfw_servicesd_qty_minus", function(e) {
            e.preventDefault();
            let $input = $(this).siblings(".rbfw_servicesd_qty");
            let min = parseInt($input.attr("min")) || 0;
            let value = parseInt($input.val()) || 0;
            if (value > min) {
                $input.val(value - 1).trigger("input");
            }
        });

        // Input change
        $(document).on("input", ".rbfw_servicesd_qty", function() {
            calculateServiceTotal();
        });





        function rbfw_handle_timely_es_change() {
            rbfw_price_calculation_sd();
        }

        jQuery('body').on('click','.rbfw_timely_es_qty_plus',function (e) {
            e.preventDefault();
            var $input = jQuery(this).prev('input');
            var service_quantity = parseInt($input.val(), 10) || 0;
            var max_value = rbfwStepMax($input);
            if(max_value > service_quantity){
                $input.val(service_quantity + 1);
                rbfw_handle_timely_es_change();
            }
        });

        jQuery('body').on('click','.rbfw_timely_es_qty_minus',function (e) {
            e.preventDefault();
            var $input = jQuery(this).next('input');
            var service_quantity = parseInt($input.val(), 10) || 0;
            var max_value = rbfwStepMax($input);
            if(max_value >= service_quantity && service_quantity > 0 ){
                $input.val(service_quantity - 1);
                rbfw_handle_timely_es_change();
            }
        });

        jQuery('body').on('change','.rbfw_timely_es_qty',function (e) {
            e.preventDefault();
            let $input = jQuery(this);
            let service_quantity = parseInt($input.val(), 10) || 0;
            let max_value = rbfwStepMax($input);
            if(service_quantity > max_value){
                $input.val(max_value);
            } else if (service_quantity < 0) {
                $input.val(0);
            }
            rbfw_handle_timely_es_change();
        });

    });

})(jQuery)

function rbfwFormatSingleDaySummaryDate(date) {
    if (
        typeof jQuery !== 'undefined' &&
        jQuery.datepicker &&
        typeof js_date_format !== 'undefined'
    ) {
        return jQuery.datepicker.formatDate(js_date_format, date);
    }

    const year = date.getFullYear();
    const month = ('0' + (date.getMonth() + 1)).slice(-2);
    const day = ('0' + date.getDate()).slice(-2);

    return year + '-' + month + '-' + day;
}

function rbfwGetSingleDayDateFromValue(dateValue) {
    if (!dateValue) {
        return null;
    }

    const dateParts = dateValue.split('-').map(Number);
    const date = new Date(dateParts[0], dateParts[1] - 1, dateParts[2]);

    return isNaN(date.getTime()) ? null : date;
}

function rbfwHideSingleDayDurationSummary() {
    jQuery('.rbfw-duration-sd').hide();
    jQuery('.rbfw-duration-sd .rbfw-duration-date').hide();
    jQuery('.rbfw-duration-sd .item-content').empty();
}

function rbfwUpdateSingleDayDurationSummary(selectedDuration) {
    const startDateValue = jQuery('#rbfw_bikecarsd_selected_date').val();
    const endDateValue = jQuery('#rbfw_end_date').val();
    const startDate = rbfwGetSingleDayDateFromValue(startDateValue);
    const endDate = rbfwGetSingleDayDateFromValue(endDateValue);

    if (!startDate || !endDate) {
        rbfwHideSingleDayDurationSummary();
        return;
    }

    const durationText = selectedDuration.find('.rbfw_time').text().trim() ||
        ((selectedDuration.data('duration') || '') + ' ' + (selectedDuration.data('d_type') || '')).trim();
    const startDateText = jQuery('.pickup_date_timely').val() || rbfwFormatSingleDaySummaryDate(startDate);
    const endDateText = rbfwFormatSingleDaySummaryDate(endDate);

    // All three values are plain text (the duration label's own text, a field
    // value and a formatted date), so they are written as text, not markup.
    jQuery('.rbfw-duration-sd').show();
    jQuery('.rbfw-duration-sd > .rbfw-single-right-heading .item-content').text(durationText);
    jQuery('.rbfw-duration-sd .rbfw-duration-start-date').show();
    jQuery('.rbfw-duration-sd .rbfw-duration-start-date .item-content').text(startDateText);
    jQuery('.rbfw-duration-sd .rbfw-duration-end-date').show();
    jQuery('.rbfw-duration-sd .rbfw-duration-end-date .item-content').text(endDateText);
}

function calculateTotal() {  
    let total = 0;
    let hasQty = false;
    // Loop through each qty input
    jQuery(".rbfw_bikecarsd_qty").each(function() {
        let qty = parseInt(jQuery(this).val()) || 0;
        let price = parseFloat(jQuery(this).data("price")) || 0;
        total += qty * price;
        if (qty > 0) {
            hasQty = true; // mark that we found one
        }
    });
    if (hasQty) {
        jQuery('.rbfw_bikecarsd_es_price_table').show();
        jQuery('button.rbfw_bikecarsd_book_now_btn').removeAttr('disabled');
        jQuery(' button.rbfw_bikecarsd_book_now_btn').removeClass('rbfw_disabled_button');
    }else{
        jQuery('.rbfw_bikecarsd_es_price_table').hide();
        jQuery('button.rbfw_bikecarsd_book_now_btn').attr('disabled',true);
        jQuery('button.rbfw_bikecarsd_book_now_btn').addClass('rbfw_disabled_button');
    }
    // Display total somewhere (create #total_price element if needed)
    jQuery("#rbfw_service_price").val(total.toFixed(2));
    rbfw_price_calculation_sd();

    // This runs on every row-quantity keystroke/+/-, same delegated "input" event
    // rbfw_script.js listens on for this selector — but that listener was
    // registered first (rbfw_script loads before sd_script), so it fires and
    // sets the correct cap-aware Book Now state BEFORE the plain hasQty check
    // above runs and overwrites it again. Re-apply the cap-aware rule last.
    if (jQuery('.rbfw-variation-qty-input').length && typeof window.rbfwVariationRecalc === 'function') {
        var $rtForm = jQuery('.rbfw_bikecarsd_qty').first().closest('form');
        window.rbfwVariationRecalc($rtForm.length ? $rtForm : jQuery(document));
    }
}


/**
 * Per-unit duration weights currently chosen, keyed by rent type -- the same
 * keys a variation value's or extra service's per-duration prices are saved
 * under, matching PHP's rbfw_sd_variation_duration_units().
 *
 * Works for both Single Day forms:
 * - Date/slot table (.rbfw_bikecarsd_qty): normalises by total booked units so
 *   per-unit surcharges are never multiplied by item quantity twice.
 * - Timely inventory (.single-type-timely.selected / #rbfw_service_type_for_st):
 *   returns { [selectedType]: 1 }.
 *
 * @return {Object} { "1h de Reserva": 1 }
 */
function rbfw_get_selected_duration_units() {
    var units = {};
    var $rateRows = jQuery('.rbfw_bikecarsd_qty');
    if ($rateRows.length) {
        var totalUnits = 0;
        $rateRows.each(function () {
            var type = jQuery(this).attr('data-type');
            var qty = parseInt(jQuery(this).val(), 10) || 0;
            if (!type || qty <= 0) {
                return;
            }
            units[type] = (units[type] || 0) + qty;
            totalUnits += qty;
        });
        if (totalUnits > 0) {
            Object.keys(units).forEach(function (k) {
                units[k] = units[k] / totalUnits;
            });
        }
        return units;
    }

    var $selected = jQuery('.single-type-timely.selected').first();
    var timelyType = $selected.length
        ? ($selected.attr('data-text') || $selected.data('text') || '')
        : (jQuery('#rbfw_service_type_for_st').val() || '');
    if (timelyType) {
        units[timelyType] = 1;
    }
    return units;
}

/**
 * Duration in hours for each Single Day rental option currently in the DOM.
 *
 * @return {Object} { "1h de Reserva": 1, "Braga Day (8h)": 8 }
 */
function rbfw_get_sd_option_hours_map() {
    var map = {};
    jQuery('.single-type-timely, .rbfw_bikecarsd_qty').each(function () {
        var $el = jQuery(this);
        var type = $el.attr('data-text') || $el.attr('data-type') || '';
        if (!type) {
            return;
        }
        var hours = parseFloat($el.attr('data-hours'));
        if (!isNaN(hours) && hours > 0) {
            map[type] = hours;
        }
    });
    return map;
}

/**
 * Unit price for one Single Day extra service input against the currently
 * selected rental duration, mirroring PHP's rbfw_calc_sd_extra_service_unit_price().
 *
 * @param {jQuery} $input   .rbfw_timely_es_qty or .rbfw_servicesd_qty input.
 * @param {Object} units    Output of rbfw_get_selected_duration_units().
 * @param {Object} hoursMap Output of rbfw_get_sd_option_hours_map().
 * @return {number}
 */
function rbfw_calc_sd_extra_service_unit_price($input, units, hoursMap) {
    var rawBase = $input.attr('data-base-price');
    var basePrice = parseFloat(rawBase !== undefined ? rawBase : $input.attr('data-price')) || 0;
    var priceType = $input.attr('data-price-type') || 'fixed';
    var unitKeys = Object.keys(units || {});

    if (priceType === 'fixed') {
        return basePrice;
    }

    var optionPrices = {};
    try {
        optionPrices = JSON.parse($input.attr('data-prices') || '{}') || {};
    } catch (e) {
        optionPrices = {};
    }

    if (!unitKeys.length) {
        if (priceType === 'per_option' && basePrice <= 0) {
            var vals = Object.keys(optionPrices).map(function (k) { return parseFloat(optionPrices[k]); }).filter(function (n) { return !isNaN(n) && n >= 0; });
            if (vals.length) {
                return Math.min.apply(null, vals);
            }
        }
        return basePrice;
    }

    var weighted = 0;
    var totalWeight = 0;
    for (var i = 0; i < unitKeys.length; i++) {
        var rt = unitKeys[i];
        var w = parseFloat(units[rt]) || 0;
        if (w <= 0) {
            continue;
        }
        var rtPrice = basePrice;
        if (priceType === 'per_option') {
            if (optionPrices.hasOwnProperty(rt) && optionPrices[rt] !== '' && !isNaN(parseFloat(optionPrices[rt]))) {
                rtPrice = Math.max(0, parseFloat(optionPrices[rt]));
            }
        } else if (priceType === 'per_hour') {
            var h = parseFloat(hoursMap[rt]) || 0;
            rtPrice = h > 0 ? (basePrice * h) : basePrice;
        }
        weighted += rtPrice * w;
        totalWeight += w;
    }

    return totalWeight > 0 ? Math.max(0, weighted / totalWeight) : basePrice;
}

/**
 * Refresh Single Day extra-service row prices, hidden price inputs, and
 * #rbfw_es_service_price for the currently selected rental duration.
 */
function rbfw_sync_sd_extra_services() {
    var $inputs = jQuery('.rbfw_timely_es_qty, .rbfw_servicesd_qty');
    if (!$inputs.length) {
        return;
    }

    var units = rbfw_get_selected_duration_units();
    var hoursMap = rbfw_get_sd_option_hours_map();
    var hasDuration = Object.keys(units).length > 0;
    var total = 0;

    $inputs.each(function () {
        var $input = jQuery(this);
        var priceType = $input.attr('data-price-type') || 'fixed';
        var unitPrice = rbfw_calc_sd_extra_service_unit_price($input, units, hoursMap);
        var qty = parseInt($input.val(), 10) || 0;

        $input.attr('data-price', unitPrice).data('price', unitPrice);
        var $wrap = $input.closest('.rbfw_service_price_wrap');
        $wrap.find('input[name*="[service_price]"]').val(unitPrice);

        var $row = $input.closest('.rbfw-optional-add-ons, tr');
        var $priceCell = $row.find('.rbfw-es-row-price').first();
        if ($priceCell.length) {
            var formatted = wc_price_rbfw(unitPrice);
            if (priceType === 'per_hour' && !hasDuration) {
                $priceCell.text(formatted + ' / hr');
            } else {
                $priceCell.text(formatted);
            }
        }

        total += unitPrice * qty;
    });

    jQuery('#rbfw_es_service_price').val(total.toFixed(2));
}

/**
 * Surcharge for ONE unit of a variation value, mirroring PHP's
 * rbfw_calc_variation_surcharge(): a value priced per duration bills per booked
 * rent type (2 full days x 1000 = 2000); a value with no per-duration price
 * falls back to its single flat price. Display only -- the server recomputes
 * this authoritatively at add-to-cart.
 *
 * @param {jQuery} $input Variation quantity input carrying data-price/data-prices.
 * @param {Object} units  Output of rbfw_get_selected_duration_units().
 * @return {number}
 */
function rbfw_variation_unit_price($input, units) {
    var prices = {};
    try {
        prices = JSON.parse($input.attr('data-prices') || '{}') || {};
    } catch (e) {
        prices = {};
    }
    var keys = Object.keys(prices);
    if (!keys.length) {
        return parseFloat($input.attr('data-price')) || 0;
    }
    var total = 0;
    for (var i = 0; i < keys.length; i++) {
        var count = parseFloat(units[keys[i]]) || 0;
        var price = parseFloat(prices[keys[i]]) || 0;
        if (count > 0 && price > 0) {
            total += count * price;
        }
    }
    return total;
}

function rbfw_price_calculation_sd(){
    rbfw_sync_sd_extra_services();
    // Fixed by Shahnur - 2026-04-17 07:44 AM (Asia/Dhaka)
    let rbfw_service_price = parseFloat(jQuery('#rbfw_service_price').val()) || 0;
    var rbfw_es_service_price = parseFloat(jQuery('#rbfw_es_service_price').val()) || 0;

    // Per-value variation surcharge: summed fresh from the steppers on every
    // recalc so it survives any handler that rewrites #rbfw_service_price (which
    // now holds the duration cost ONLY). Rendered as its own summary line, never
    // folded into Duration Cost. Server re-computes this authoritatively at add-to-cart.
    var rbfw_duration_units = rbfw_get_selected_duration_units();
    var rbfw_variation_surcharge = 0;
    jQuery('.rbfw-variation-qty-input').each(function () {
        var q = parseInt(jQuery(this).val(), 10) || 0;
        if (q <= 0) {
            return;
        }
        rbfw_variation_surcharge += q * rbfw_variation_unit_price(jQuery(this), rbfw_duration_units);
    });

    var sub_total_price = rbfw_service_price + rbfw_es_service_price + rbfw_variation_surcharge;

    let rbfw_management_price = fee_management(sub_total_price,1,1);


    jQuery('#rbfw_management_price').val(rbfw_management_price.toFixed(2));
    jQuery('.management-costing span').text( wc_price_rbfw(rbfw_management_price));

    jQuery('.duration-costing span').text(wc_price_rbfw(rbfw_service_price));

    // Seasonal Pricing addon: flag the Duration Cost line when a chosen option is
    // priced by a season, as the Multiple Day summary does. Options carry
    // data-seasonal="1" for the selected date -- the timely option cards (set
    // from rbfw_service_type_timely_stock) and the slot table's qty inputs.
    var rbfwSeasonalApplied = jQuery('.single-type-timely.selected[data-seasonal="1"]').length > 0;
    jQuery('.rbfw_bikecarsd_qty[data-seasonal="1"]').each(function () {
        if ((parseInt(jQuery(this).val(), 10) || 0) > 0) {
            rbfwSeasonalApplied = true;
        }
    });
    jQuery('.rbfw_bikecarsd_price_summary .rbfw_pricing_applied.sessional').toggle(rbfwSeasonalApplied);

    // Resource Cost line — value AND visibility, in one place.
    //
    // Every add-on control funnels through this function, but only some of the callers used
    // to reveal the row: the checkbox switch toggled '.extra_service_cost.rbfw-cond', the
    // timely steppers toggled '.resource-costing.extra_service_cost', and calculateServiceTotal()
    // (the +/- steppers in the single-day slot table) toggled nothing at all. That row therefore
    // stayed display:none while its price was silently added to the Subtotal — an add-on the
    // customer paid for with no line of its own.
    //
    // The selector covers every markup variant in the templates, which spell the row
    // differently: 'resource-costing extra_service_cost rbfw-cond' (single-day form),
    // 'extra_service_cost rbfw-cond' (slot table) and 'resource-costing rbfw-cond' (timely).
    // Scoped to the single-day summary box on purpose: multi-day and resort have their own
    // '.resource-costing' row driven by md_script / resort_script, and this must never reach it.
    var $rbfw_resource_line = jQuery('.rbfw_bikecarsd_price_summary, .rbfw_bikecarsd_price_summary_only')
        .find('.extra_service_cost, li.resource-costing');
    $rbfw_resource_line.find('span').text(wc_price_rbfw(rbfw_es_service_price));
    if (rbfw_es_service_price > 0) {
        $rbfw_resource_line.show();
    } else {
        $rbfw_resource_line.hide();
    }

    // Variations surcharge line — only surfaced when a priced variant is selected.
    if (rbfw_variation_surcharge > 0) {
        jQuery('.variation-costing').show();
        jQuery('.variation-costing span').text(wc_price_rbfw(rbfw_variation_surcharge));
    } else {
        jQuery('.variation-costing').hide();
    }


    let rbfw_security_deposit_actual_amount = 0;
    if(jQuery('#rbfw_security_deposit_enable').val() == 'yes'){
        let rbfw_security_deposit_amount  = jQuery('#rbfw_security_deposit_amount').val();
        if (jQuery('#rbfw_security_deposit_type').val() == 'percentage'){
            rbfw_security_deposit_actual_amount = (rbfw_security_deposit_amount / 100) * sub_total_price;
        }else{
            rbfw_security_deposit_actual_amount = (parseFloat(rbfw_security_deposit_amount) || 0) * rbfwSdDepositQuantity();
        }
    }

    /* Delivery & Collection.
     *
     * Folded in HERE rather than patched onto the rendered total afterwards: this function
     * owns the total and rewrites it on every date / quantity / add-on change, so anything
     * applied after the fact would be wiped on the customer's next click. The figure comes
     * from the delivery block's own quote (window.rbfwDeliveryTotal), and is recomputed
     * server-side from the band table at add-to-cart — so this only keeps the number on
     * screen honest, it never decides what is charged. */
    var rbfw_delivery_price = parseFloat(window.rbfwDeliveryTotal) || 0;

    var total_price = sub_total_price + rbfw_management_price + rbfw_delivery_price + parseFloat(rbfw_security_deposit_actual_amount);
    // Add-on charges (e.g. PRO's last-minute fee); see rbfwSummaryCharges in md_script.js.
    total_price += rbfwSummaryCharges(sub_total_price, jQuery('.rbfw_bikecarsd_price_summary, .rbfw_bikecarsd_price_summary_only'));

    // Tax line (shared with every other booking type; see rbfwTaxLine in md_script.js).
    // The deposit is refundable, so it is never part of the taxable base.
    total_price += rbfwTaxLine(total_price - parseFloat(rbfw_security_deposit_actual_amount || 0));

    /* Delivery and collection are two separately billed legs, priced by band tables that
       may differ, so the summary lists them separately rather than as one merged figure. */
    if (typeof window.rbfwRenderDeliveryLines === 'function') {
        window.rbfwRenderDeliveryLines();
    }

    if(rbfw_security_deposit_actual_amount){
        jQuery('.security_deposit').show();
        jQuery('.security_deposit span').html(wc_price_rbfw(parseFloat(rbfw_security_deposit_actual_amount)));
    }else{
        jQuery('.security_deposit').hide();
    }


    jQuery('.subtotal span').text(wc_price_rbfw(sub_total_price));
    jQuery('.total span').text(wc_price_rbfw(total_price));
}

function datepicker_inline(){
    jQuery('.rbfw-bikecarsd-calendar').datepicker({
        dateFormat: js_date_format,
        minDate: 0,
        firstDay : start_of_week,
        showOtherMonths: true,
        selectOtherMonths: true,
        beforeShowDay: function(date)
        {
            return rbfwDayStockWrap(date, rbfw_off_day_dates(date,'md',rbfw_today_booking_enable()));
        },
        onSelect: function (dateString, data) {
            let date_ymd = data.selectedYear + '-' + ('0' + (parseInt(data.selectedMonth) + 1)).slice(-2) + '-' + ('0' + parseInt(data.selectedDay)).slice(-2);
            jQuery('input[name="rbfw_bikecarsd_selected_date"]').val(date_ymd).trigger('change');
        },
    });
}


// Collect the currently-selected variation quantities, keyed by field id, so
// the server can re-render the stepper selector with the user's choices
// preserved after a date change.
function rbfw_get_selected_variations(){
    var selected = {};
    jQuery('.rbfw-variation-qty-input').each(function(){
        var $input = jQuery(this);
        var fieldId = $input.attr('data-field-id');
        var valueName = $input.attr('data-value');
        var qty = parseInt($input.val(), 10) || 0;
        if (fieldId && valueName && qty > 0) {
            if (!selected[fieldId]) selected[fieldId] = {};
            selected[fieldId][valueName] = qty;
        }
    });
    return selected;
}

/* =========================================================================
 * Sold-out Pickup Time dropdown
 *
 * Fetches per-time / per-rent-type remaining stock for the selected date, then
 * disables sold-out <option>s in #pickup_time. Before a duration is chosen a
 * time is disabled only when EVERY rent type is full there (nothing bookable);
 * once a rent type is selected the dropdown is refined for that duration's
 * booked window. Cached per (post, date) so switching durations never re-fetches.
 * ========================================================================= */
var rbfwPickupState = { key: '', avail: {}, type: null };

function rbfwPickupSoldOutLabel() {
    return (window.rbfw_translation && rbfw_translation.sold_out) ? rbfw_translation.sold_out : 'Sold out';
}

// Apply the cached availability to #pickup_time. `type` = selected rent type, or
// null/undefined to use the "fully sold out across all rent types" rule.
function rbfwApplyPickupSoldOut(type) {
    if (type !== undefined) { rbfwPickupState.type = type || null; }
    var avail = rbfwPickupState.avail || {};
    var label = rbfwPickupSoldOutLabel();
    var $sel  = jQuery('#pickup_time');
    if (!$sel.length) { return; }

    $sel.find('option').each(function () {
        var opt = this;
        if (!opt.value) { return; } // skip the "Pickup Time" placeholder
        var perType = avail[opt.value];
        if (!perType) { return; }   // unknown time — leave as-is (no false mark)

        var soldOut;
        if (rbfwPickupState.type && perType.hasOwnProperty(rbfwPickupState.type)) {
            soldOut = (parseInt(perType[rbfwPickupState.type], 10) || 0) <= 0;
        } else {
            var maxRemaining = -1;
            for (var k in perType) {
                if (perType.hasOwnProperty(k)) {
                    maxRemaining = Math.max(maxRemaining, parseInt(perType[k], 10) || 0);
                }
            }
            soldOut = maxRemaining <= 0;
        }

        if (opt.getAttribute('data-rbfw-base-label') === null) {
            opt.setAttribute('data-rbfw-base-label', opt.textContent);
        }
        var base = opt.getAttribute('data-rbfw-base-label');

        // Never override the past/buffer-time disabling done in getAvailableTimes().
        var pastDisabled = opt.hasAttribute('data-rbfw-time-blocked') || opt.title === 'Past time' || opt.title === 'Past Time';
        if (soldOut) {
            opt.disabled = true;
            opt.classList.add('rbfw-pickup-sold-out');
            opt.textContent = base + ' (' + label + ')';
        } else if (!pastDisabled) {
            opt.disabled = false;
            opt.classList.remove('rbfw-pickup-sold-out');
            opt.textContent = base;
        }
    });
}

function rbfwFetchPickupSoldOut(post_id, start_date) {
    var $sel = jQuery('#pickup_time');
    if (!$sel.length || !post_id || !start_date) { return; }

    var times = [];
    $sel.find('option').each(function () {
        if (this.value) { times.push(this.value); }
    });
    if (!times.length) { return; }

    var key = post_id + '|' + start_date;
    rbfwPickupState.key  = key;
    rbfwPickupState.type = null; // date changed → reset the selected duration

    jQuery.ajax({
        type: 'POST',
        dataType: 'json',
        url: rbfw_ajax_front.rbfw_ajaxurl,
        data: {
            'action': 'rbfw_sd_pickup_times_availability',
            'post_id': post_id,
            'selected_date': start_date,
            'times': times,
            'nonce': rbfw_ajax_front.nonce_service_type_timely_stock
        },
        success: function (res) {
            if (rbfwPickupState.key !== key) { return; } // a newer date won the race
            if (res && res.success && res.data && res.data.avail) {
                rbfwPickupState.avail = res.data.avail;
                rbfwApplyPickupSoldOut(rbfwPickupState.type);
            }
        }
    });
}

function rbfw_service_type_timely_stock_ajax(post_id,start_date,start_time='',enable_specific_duration = 'off'){
    // Preserve the customer's selected rental option while refreshing stock for
    // a different pickup time. The response will re-apply this option with the
    // new window's quantity instead of leaving the previous dropdown visible.
    var $selectedServiceType = jQuery('.single-type-timely.selected').first();
    var selectedServiceType = $selectedServiceType.length ? $selectedServiceType.data('text') : '';

    jQuery.ajax({
        type: 'POST',
        dataType: 'json',
        url: rbfw_ajax_front.rbfw_ajaxurl,
        data: {
            'action'  : 'rbfw_service_type_timely_stock',
            'post_id': post_id,
            'rbfw_bikecarsd_selected_date': start_date,
            'pickup_time': start_time,
            'enable_specific_duration': enable_specific_duration,
            'rbfw_variation_qty': rbfw_get_selected_variations(),
            'nonce' : rbfw_ajax_front.nonce_service_type_timely_stock
        },
        beforeSend: function() {
            jQuery('.rbfw_bikecarsd_price_summary').addClass('old');
            jQuery('.rbfw_bikecarsd_pricing_table_wrap').addClass('rbfw_loader_in');
            jQuery('.rbfw_bikecarsd_pricing_table_wrap').append('<i class="fas fa-spinner fa-spin"></i>');
        },
        success: function (response) {
            jQuery('.rbfw_bikecarsd_pricing_table_wrap').removeClass('rbfw_loader_in');
            jQuery('.rbfw_bikecarsd_pricing_table_wrap i.fa-spinner').remove();

            var service_info = response.service_info;
            var extra_service_info = response.extra_service_info;


            jQuery('.single-type-timely').each(function() {
                var $el = jQuery(this);

                // Get the type from the data-text attribute
                var type = $el.data('text'); // e.g., "type 1"

                if (service_info[type]) {
                    // Update attributes
                    $el.attr('data-price', service_info[type].price);
                    $el.attr('data-seasonal', service_info[type].seasonal ? '1' : '0');
                    $el.attr('data-available_quantity', service_info[type].stock);

                    $el.find('.rbfw-opt-sticker').remove();
                    $el.removeClass('rbfw-opt--soldout rbfw-opt--past rbfw-opt--lead').removeAttr('aria-disabled');

                    if(service_info[type].stock <= 0){
                        // A fixed-time option whose start has passed today (site timezone)
                        // or falls inside the lead time is not sold out, just unavailable.
                        var sticker = { state: 'soldout', icon: 'fa-ban', label: rbfw_translation.sold_out || 'Sold Out' };
                        if (service_info[type].unavailable === 'past') {
                            sticker = { state: 'past', icon: 'fa-clock-rotate-left', label: rbfw_translation.past_time || 'Past Time' };
                        } else if (service_info[type].unavailable === 'lead_time') {
                            sticker = { state: 'lead', icon: 'fa-hourglass-half', label: rbfw_translation.not_available || 'Not available' };
                        }
                        $el.find('.rent-type').text(type);
                        $el.append(
                            jQuery('<span class="rbfw-opt-sticker"></span>')
                                .addClass('rbfw-opt-sticker--' + sticker.state)
                                .append(jQuery('<i class="fas" aria-hidden="true"></i>').addClass(sticker.icon))
                                .append(jQuery('<span></span>').text(sticker.label))
                        );

                        $el.addClass('rbfw-sold-out rbfw-opt--' + sticker.state).attr('aria-disabled', 'true');
                    }else{
                        $el.find('.rent-type').text(type);

                        $el.removeClass('rbfw-sold-out');
                    }


                    // (Optional) Update displayed price text
                    $el.find('.price').text(rbfw_js_variables.currency + service_info[type].price);
                }
            });

            jQuery(".rbfw_bikecarsd_checkbox").each(function() {
                let checkbox = jQuery(this);
                let qtyInput = checkbox.closest("label").find(".rbfw_bikecarsd_qty");
                let price = parseFloat(qtyInput.data("price")) || 0;
                let qty = parseInt(qtyInput.val()) || 0;
                if (checkbox.is(":checked")) {
                    total += price * qty;
                    if (qty > 0) {
                        hasQty = true; // mark that we found one
                    }
                }
            });

            jQuery('.single-type-timely').each(function(index, element) {
                jQuery('.single-type-timely').removeClass('selected');
            });


            // Swap in the server-rendered variation selector (with per-variation
            // remaining-qty counts already computed for the newly selected date).
            if (typeof response.variation_html !== 'undefined' && response.variation_html !== '') {
                jQuery('.rbfw-variations-content-wrapper').replaceWith(response.variation_html);
            }

            //jQuery('.rbfw_service_type_timely').html(response);
            jQuery('button.rbfw_bikecarsd_book_now_btn').attr('disabled',true);
            jQuery('button.rbfw_bikecarsd_book_now_btn').addClass('rbfw_disabled_button');

            if (selectedServiceType) {
                var $refreshedServiceType = jQuery('.single-type-timely').filter(function() {
                    return jQuery(this).data('text') === selectedServiceType;
                }).first();

                if ($refreshedServiceType.length && !$refreshedServiceType.hasClass('rbfw-sold-out')) {
                    // Reuse the normal selection handler so quantity, end time,
                    // price summary, and Book Now all refresh together.
                    $refreshedServiceType.trigger('click');
                } else {
                    // The selected option is unavailable in the new window. Do
                    // not leave the previous window's quantity visible.
                    jQuery('#rbfw_service_type_for_st').val('');
                    jQuery('#rbfw_item_quantity').empty();
                    jQuery('.rbfw_quantiry_area_sd, .rbfw_extra_service_sd').hide();
                    rbfwHideSingleDayDurationSummary();
                }
            }
        },
        error: function () {
            jQuery('.rbfw_bikecarsd_pricing_table_wrap').removeClass('rbfw_loader_in');
            jQuery('.rbfw_bikecarsd_pricing_table_wrap i.fa-spinner').remove();
        }
    });
}
