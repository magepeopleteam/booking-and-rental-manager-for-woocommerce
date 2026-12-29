/**
 * Units rented when the item bills its base price per variation unit.
 *
 * With "Bill base price per variation unit" on, the variation steppers replace the
 * Quantity row, so the units are the sum of the stepper values. Returns 0 when the
 * setting is off or nothing is chosen yet, so callers fall back to the Quantity
 * selector. The server derives the same number from the posted steppers.
 */
function rbfwMdVariationUnits() {
    if (jQuery('#rbfw_variation_multiply_base').val() !== 'yes') return 0;
    var units = 0;
    jQuery('.rbfw-variation-qty-input').each(function () {
        units += Math.max(0, parseInt(jQuery(this).val(), 10) || 0);
    });
    return units;
}

/**
 * True when the Quantity dropdown is the gate the variation steppers distribute:
 * the dropdown exists and the item is a "Quantity first" item
 * (rbfw_variation_qty_mode()). A "Pick variations" item lets its steppers set the
 * quantity, so the dropdown stays hidden and only carries their sum.
 */
function rbfwMdQuantityGatesVariations() {
    var $qty = jQuery('#rbfw_item_quantity_md');
    if (!$qty.length) return false;
    if (!jQuery('.rbfw-variation-qty-input').length || typeof window.rbfwVariationQtyMode !== 'function') return true;
    return window.rbfwVariationQtyMode($qty.closest('form')) === 'quantity';
}

// Show the Quantity row unless variation steppers own the quantity.
function rbfwMdToggleQuantityRow() {
    var stepperOwned = jQuery('#rbfw_item_quantity_md').length && !rbfwMdQuantityGatesVariations();
    jQuery('.rbfw_quantity_md').toggle(!stepperOwned);
}

function rbfwMdDepositQuantity() {
    if (jQuery('#rbfw_security_deposit_per_quantity').val() !== 'yes') return 1;
    var variationUnits = rbfwMdVariationUnits();
    if (variationUnits > 0) return variationUnits;
    var $items = jQuery('.rbfw_muiti_items_qty');
    if ($items.length) {
        var units = 0;
        $items.each(function () { units += Math.max(0, parseInt(jQuery(this).val(), 10) || 0); });
        return units;
    }
    return Math.max(0, parseInt(jQuery('#rbfw_item_quantity_md').val(), 10) || 0);
}



/**
 * Reads a quantity input's stock cap.
 *
 * An absent or blank max means the row does not track stock, so there is no cap
 * (Infinity). A literal max="0" is a real "sold out" and must cap at 0 — reading
 * it as `parseInt(input.attr('max')) || N` turned that 0 into the fallback N,
 * so the +/- buttons happily raised the value above a max the browser itself
 * still enforced, and the native form validation then refused the whole booking
 * with "The value must be 0." Mirrors rbfwStepperMax() in rbfw_script.js.
 */
function rbfwStepMax($input) {
    var raw = $input.attr('max');
    if (raw === undefined || raw === null || raw === '') {
        return Infinity;
    }
    var n = parseInt(raw, 10);
    return isNaN(n) ? Infinity : n;
}

/**
 * Applies a server-reported stock figure to a quantity input.
 *
 * null/undefined/'' means "stock not configured" and must clear any stale max
 * rather than write one, otherwise the input keeps a cap from an earlier date
 * selection. A number is written as-is, 0 included.
 */
function rbfwApplyStockMax($input, stock) {
    if (!rbfwHasStock(stock)) {
        $input.removeAttr('max');
        return;
    }
    var cap = parseInt(stock, 10);
    $input.attr('max', cap);
    /* Re-selecting dates can lower the cap below a quantity the customer already
       entered. attr('value', ...) does not move an input the user has touched, so
       clamp the live value here — otherwise the field silently keeps a quantity
       the browser then refuses to submit. */
    if ((parseInt($input.val(), 10) || 0) > cap) {
        $input.val(cap);
    }
}

/** True when the server sent a real stock figure rather than "not tracked". */
function rbfwHasStock(stock) {
    return stock !== null && typeof stock !== 'undefined' && stock !== '' && !isNaN(parseInt(stock, 10));
}

/** True only when the server reported a real, exhausted stock figure. */
function rbfwIsSoldOut(stock) {
    return rbfwHasStock(stock) && parseInt(stock, 10) <= 0;
}

// Holds sold-out dates returned from loadDisabledDates
var disabledDates = [];

// Date-wise Min/Max (Min & Max Booking Day addon): resolve the effective
// min/max for a selected pickup date — the first configured date range that
// contains it, otherwise the global values. The ranges are rendered into
// #rbfw_datewise_minmax (JSON) server-side and refreshed via AJAX. Returns the
// global values unchanged when date-wise is disabled or nothing matches.
function rbfwEffectiveMinMax(dateYmd, globalMin, globalMax) {
    // A limit left blank on a range means "keep the global value"; only a real
    // number overrides it (0 included — for max that reads as "no cap"). Anything
    // unparseable falls back too, so a missing hidden field can't yield NaN and
    // hand an Invalid Date to the datepicker.
    function limit(value, fallback) {
        if (value === '' || value === null || typeof value === 'undefined') {
            return fallback;
        }
        var n = parseInt(value, 10);
        return isNaN(n) ? fallback : n;
    }

    var eff = { min: limit(globalMin, 0), max: limit(globalMax, 0) };
    var dw = [];
    try { dw = JSON.parse(jQuery('#rbfw_datewise_minmax').val()) || []; } catch (e) {}
    if (dw.length && dateYmd) {
        var d = new Date(dateYmd);
        for (var i = 0; i < dw.length; i++) {
            var s = new Date(dw[i].start_date), e = new Date(dw[i].end_date);
            if (!isNaN(s.getTime()) && !isNaN(e.getTime()) && d >= s && d <= e) {
                eff.min = limit(dw[i].min_days, eff.min);
                eff.max = limit(dw[i].max_days, eff.max);
                break;
            }
        }
    }
    return eff;
}

document.addEventListener('DOMContentLoaded', function () {
    const qtyInputs = document.querySelectorAll('.rbfw_muiti_items_qty');
    const summaryDiv = document.getElementById('rbfw-items-summary');

    function updateSummary() {
        let summaryHtml = '';
        let hasItems = false;
        var durationType = jQuery('#durationType').val();
        var durationQty = parseInt(jQuery('#durationQty').val()) || 1;

        qtyInputs.forEach(input => {
            const qty = parseInt(input.value);
            if (qty > 0) {
                const itemName = input.dataset.name;
                const pricePerUnit = parseFloat(input.dataset[`price${durationType.charAt(0).toUpperCase() + durationType.slice(1)}`]) || 0;

                const total = (qty * durationQty *  pricePerUnit).toFixed(2);

                summaryHtml += `<li class="item-type"><span>${itemName}</span> <span>${qty} x ${durationQty} x <span>${rbfw_js_variables.currency}${pricePerUnit}</span> = <span>${rbfw_js_variables.currency}${total}</span></li>`;

                hasItems = true;
            }
        });


        // summaryDiv.innerHTML = hasItems ? summaryHtml : '';
    }

    // Attach event listeners to quantity inputs
    qtyInputs.forEach(input => {
        input.addEventListener('input', updateSummary);
    });

    // Also trigger update when clicking plus or minus buttons
    const plusButtons = document.querySelectorAll('.rbfw_qty_plus');
    const minusButtons = document.querySelectorAll('.rbfw_qty_minus');
    const durationType = document.querySelectorAll('#durationType');

    [...plusButtons, ...minusButtons].forEach(btn => {
        btn.addEventListener('click', function () {
            // Slight delay to ensure value updates first
            setTimeout(updateSummary, 50);
        });
    });

    [...durationType].forEach(btn => {
        btn.addEventListener('change', function () {
            // Slight delay to ensure value updates first
            setTimeout(updateSummary, 50);
        });
    });

    // Seed default $0.00 values so rbfw_bikecarmd_price_result is populated on load
    if (qtyInputs.length > 0) {
        calculateTotalMultipleItems(true);
    }

    // Auto-select next available pickup date for the multiple_items form
    if (jQuery('#rbfw_rent_type').val() === 'multiple_items') {
        var _now    = new Date();
        var _postId = jQuery('#rbfw_post_id').val();
        jQuery.ajax({
            url      : rbfw_ajax_front.rbfw_ajaxurl,
            type     : 'POST',
            dataType : 'json',
            data: {
                'action'  : 'rbfw_day_wise_sold_out_check',
                'post_id' : _postId,
                'year'    : _now.getFullYear(),
                'month'   : _now.getMonth() + 1,
                'nonce'   : rbfw_ajax_front.nonce_bikecarmd_ajax_price_calculation
            },
            success: function(response) {
                disabledDates = Array.isArray(response) ? response : [];
                rbfwMIAutoSelectNextAvailableDate();
            },
            error: function() {
                rbfwMIAutoSelectNextAvailableDate();
            }
        });
    }
});

 // pricing table show/hide
jQuery(document).on('click', '.pricing-info-view', function (e) {
    e.preventDefault();
    jQuery(this).closest('.rbfw-pricing-info-heading').toggleClass('open');
    jQuery(this).closest('.mp_rbfw_ticket_form').toggleClass('overlay');
    jQuery('.price-item-container').stop(true, true).toggleClass('open').fadeToggle();
    // Keep the whole popup inside the window. The booking sidebar is often
    // sticky, so page scrolling cannot reveal a popup that sticks out.
    var popup = jQuery(this).closest('.mp_rbfw_ticket_form').find('.price-item-container').get(0);
    if (popup) {
        setTimeout(function () {
            popup.style.marginTop = '';
            popup.scrollTop = 0;
            if (!jQuery(popup).is(':visible')) { return; }
            var gap = 12, r = popup.getBoundingClientRect(), shift = 0;
            if (r.bottom > window.innerHeight - gap) { shift = (window.innerHeight - gap) - r.bottom; }
            if (r.top + shift < gap) { shift = gap - r.top; }
            if (shift) { popup.style.marginTop = Math.round(shift) + 'px'; }
        }, 30);
    }
});
jQuery(document).on('click', '.pricing-content-container .close-price-container', function (e) {
    e.preventDefault();
    parent = jQuery(this).closest('.pricing-content-container');
    parent.find('.price-item-container').removeClass('open').hide();
    parent.find('.rbfw-pricing-info-heading').removeClass('open');
    parent.closest('.mp_rbfw_ticket_form').removeClass('overlay');
});

jQuery('body').on('focusin', '.pickup_date', function(e) {
    const $picker = jQuery(this);
    const post_id = jQuery('#rbfw_post_id').val();
    let rbfw_enable_time_slot = jQuery('#rbfw_enable_time_slot').val();

    $picker.datepicker({
        dateFormat: js_date_format,
        minDate: '',
        beforeShowDay: function(date)
        {
            // Use enhanced inventory checking that considers return date
            return rbfwDayStockWrap(date, rbfw_enhanced_pickup_beforeShowDay(date));
        },
        onSelect: function (dateString, data) {
            let date_ymd = data.selectedYear + '-' + ('0' + (parseInt(data.selectedMonth) + 1)).slice(-2) + '-' + ('0' + parseInt(data.selectedDay)).slice(-2);
            if (rbfw_enable_time_slot == 'yes') {
                jQuery('.pickup_time').val('');
            }
            jQuery('input[name="rbfw_pickup_start_date"]').val(date_ymd).trigger('change');



            let rbfw_eff = rbfwEffectiveMinMax(date_ymd, parseInt(jQuery('#rbfw_minimum_booking_day').val()), parseInt(jQuery('#rbfw_maximum_booking_day').val()));
            let rbfw_minimum_booking_day = rbfw_eff.min;
            let rbfw_maximum_booking_day = rbfw_eff.max;


            let selected_date_array = date_ymd.split('-');
            let gYear = selected_date_array[0];
            let gMonth = selected_date_array[1];
            let gDay = selected_date_array[2];

            let minDate = new Date(gYear,  gMonth - 1, gDay );
            minDate.setDate(minDate.getDate() + rbfw_minimum_booking_day);

            jQuery(".dropoff_date").datepicker("option", "minDate", minDate);


            // Apply the max only when one is set. Use the same base day as minDate
            // (pickup + max_days) — the previous "gDay - 1" made the max one day
            // short, and tying it to the min meant a max of 0 ("no cap") collapsed
            // the window to the day before pickup and disabled the whole calendar.
            if(rbfw_maximum_booking_day){
                let maxDate = new Date(gYear,  gMonth - 1, gDay );
                maxDate.setDate(maxDate.getDate() + rbfw_maximum_booking_day);
                jQuery(".dropoff_date").datepicker("option", "maxDate", maxDate );
            } else {
                jQuery(".dropoff_date").datepicker("option", "maxDate", null );
            }

            if(rbfw_enable_time_slot=='yes'){
               // particular_time_date_dependent_ajax(post_id,date_ymd,'time_enable',rbfw_enable_time_slot,'.rbfw-select.rbfw-time-price.pickup_time');
                let rbfw_particulars_data = jQuery('#rbfw_particulars_data').val();
                let rdfw_available_time = jQuery('#rdfw_available_time').val();
                getAvailableTimes(rbfw_particulars_data , date_ymd,rdfw_available_time,'pickup_time');
                // Grey out the times a booking already holds (re-fetched per date, so it is current).
                rbfwMdLoadBookedWindows(function () {
                    rbfwMdApplyBookedTimes('pickup');
                    rbfwMdRefreshReturnCalendar();
                });
            }

            // Trigger calendar refresh to apply enhanced inventory checking
            rbfw_refresh_calendar_with_inventory_check();
        },

        // Time-slot items have no month inventory in the page, so fetch the shown
        // month's fully booked days; the server only lists days with no free hour.
        beforeShow: function () {
            if (rbfw_enable_time_slot == 'yes') {
                var shown = $picker.datepicker('getDate') || new Date();
                loadDisabledDates(post_id, shown.getFullYear(), shown.getMonth() + 1);
            }
        },

        onChangeMonthYear: function (year, month) {
            loadDisabledDates(post_id, year, month);
        }
    });

   jQuery(document).on("mousemove", ".ui-datepicker-calendar td", function() {
        let $this = jQuery(this);
        if ($this.find(".date-label").length === 0) {
            let dateText = $this.attr('title');

            if (dateText) {
                // The cell title is a plain-text tooltip; add it as text so
                // markup in a title attribute never becomes live DOM.
                $this.append(jQuery('<span class="date-label"></span>').text(dateText));
            }
        }
    });
});






jQuery('body').on('change', 'input[name="rbfw_pickup_start_date"]', function(e) {


    //const endDate = getURLParameter('rbfw_end_date');

    jQuery(".dropoff_date").val('');
    jQuery('#hidden_dropoff_date').val('');
    let post_id = jQuery('#rbfw_post_id').val();

    jQuery('.dropoff_date').datepicker({
        dateFormat: js_date_format,
        onSelect: function (dateString, data) {
            let date_ymd = data.selectedYear + '-' + ('0' + (parseInt(data.selectedMonth) + 1)).slice(-2) + '-' + ('0' + parseInt(data.selectedDay)).slice(-2);
            let rbfw_enable_time_slot = jQuery('#rbfw_enable_time_slot').val();
            if (rbfw_enable_time_slot == 'yes') {
                jQuery('.dropoff_time').val('');
            }
            jQuery('input[name="rbfw_pickup_end_date"]').val(date_ymd).trigger('change');

            let post_id = jQuery('#rbfw_post_id').val();

            if(rbfw_enable_time_slot=='yes'){
                let rbfw_particulars_data = jQuery('#rbfw_particulars_data').val();
                let rdfw_available_time = jQuery('#rdfw_available_time').val();
                getAvailableTimes(rbfw_particulars_data , date_ymd,rdfw_available_time,'dropoff_time');
                rbfwMdApplyBookedTimes('dropoff');
               // particular_time_date_dependent_ajax(post_id,date_ymd_drop,'',rbfw_enable_time_slot,'.rbfw-select.rbfw-time-price.dropoff_time');
            }

            // Trigger calendar refresh to apply enhanced inventory checking
            rbfw_refresh_calendar_with_inventory_check();
        },
        beforeShowDay: function(date)
        {
            // Return calendar: pickup checks + block ranges spanning off days (rule 3)
            return rbfwDayStockWrap(date, rbfw_enhanced_dropoff_beforeShowDay(date));
        },
        onChangeMonthYear: function (year, month) {
            loadDisabledDates(post_id, year, month);
        },
    });
});




jQuery('.dropoff_date').click(function(e) {
    let pickup_date = jQuery('[name="rbfw_pickup_start_date"]').val();
    if (pickup_date == '') {
        alert(rbfw_translation.select_pickup_date);
    }
});


function rbfwMdTimePickerEnabled() {
    return jQuery('#rbfw_enable_time_slot').val() === 'yes';
}

function rbfwMdHasSelectedTime($select) {
    var val = $select.val();
    return !!(val && String(val).trim());
}

function rbfwGetMdHiddenPickupDate() {
    var hidden = jQuery('#hidden_pickup_date').val();
    if (hidden) {
        return hidden;
    }
    var fallback = jQuery('#pickup_date').val();
    return (fallback && /^\d{4}-\d{2}-\d{2}$/.test(fallback)) ? fallback : '';
}

function rbfwGetMdHiddenDropoffDate() {
    var hidden = jQuery('#hidden_dropoff_date').val();
    if (hidden) {
        return hidden;
    }
    var fallback = jQuery('#dropoff_date').val();
    return (fallback && /^\d{4}-\d{2}-\d{2}$/.test(fallback)) ? fallback : '';
}

function rbfwGetMdBookingDayCount(startIso, endIso) {
    if (!startIso || !endIso) {
        return 0;
    }
    var start = new Date(startIso + 'T00:00:00');
    var end = new Date(endIso + 'T00:00:00');
    if (isNaN(start.getTime()) || isNaN(end.getTime()) || end < start) {
        return 0;
    }
    var diff = Math.round((end - start) / 86400000);
    if (jQuery('#rbfw_enable_time_slot').val() !== 'yes') {
        return Math.max(1, diff + 1);
    }
    return Math.max(1, diff || 1);
}

function rbfwCanRunMdPriceCalculation() {
    if (!rbfwGetMdHiddenPickupDate() || !rbfwGetMdHiddenDropoffDate()) {
        return false;
    }
    if (rbfwMdTimePickerEnabled()) {
        return rbfwMdHasSelectedTime(jQuery('.pickup_time')) && rbfwMdHasSelectedTime(jQuery('.dropoff_time'));
    }
    return true;
}

function rbfwResetMdPostCalcSections() {
    var $wrap = jQuery('.rbfw_bike_car_md_item_wrapper');
    if (!$wrap.length) {
        return;
    }
    $wrap.find('.rbfw-duration').hide();
    $wrap.find('.rbfw_reg_form_rb').hide();
}

function rbfwApplyMdDurationCostingResponse(response, $context) {
    var $scope = ($context && $context.length) ? $context : jQuery(document);
    var $duration = $scope.find('.rbfw-duration');

    if (!response) {
        return;
    }
    if (response.duration_price_number || response.total_duration) {
        jQuery('.duration-costing').show();
        if (response.duration_price_html) {
            jQuery('.duration-costing .price-figure').html(response.duration_price_html);
        }
    } else {
        jQuery('.duration-costing').hide();
    }
    if (response.total_duration) {
        $duration.show();
        $duration.find('.item-content').html(response.total_duration);
        if (response.duration_price_html) {
            $duration.find('.item-price').html(response.duration_price_html);
        }
        $duration.find('.rbfw_duration_md').val(response.total_duration);
    }
}


var rbfwMdPriceCalcTimer = null;
var rbfwMdPriceCalcXhr = null;
var rbfwMdPriceCalcLastKey = '';

function rbfwScheduleMdPriceCalculation(delayMs) {
    clearTimeout(rbfwMdPriceCalcTimer);
    var wait = (typeof delayMs === 'number') ? delayMs : 120;
    rbfwMdPriceCalcTimer = setTimeout(function() {
        rbfw_bikecarmd_ajax_price_calculation();
    }, wait);
}


jQuery('body').on('change', '.pickup_date', function(e) {
    jQuery('.dropoff_date').val('');
    jQuery('#hidden_dropoff_date').val('');
    rbfwResetMdPostCalcSections();
});
jQuery('body').on('change', '#hidden_pickup_date, #hidden_dropoff_date, .pickup_time, .dropoff_time', function (e) {

    let dropoff_date = rbfwGetMdHiddenDropoffDate();

    if (!dropoff_date) {
        jQuery('button.rbfw_bikecarmd_book_now_btn').attr('disabled',true);
    }

    rbfwResetMdPostCalcSections();

    if (!rbfwCanRunMdPriceCalculation()) {
        return;
    }

    if (rbfwMdTimePickerEnabled() && jQuery(e.target).is('#hidden_pickup_date, #hidden_dropoff_date')) {
        return;
    }

    rbfwScheduleMdPriceCalculation();
});

jQuery('#pickup_date_search').readOnly = true;
jQuery('#dropoff_date_search').readOnly = true;


jQuery('body').on('change', '#rbfw_search_type', function (e) {
    var selectedOption = jQuery(this).find('option:selected');
    var post_id = selectedOption.data('post_id');

    jQuery.ajax({
        type: 'POST',
        dataType: 'json',
        url: rbfw_ajax_front.rbfw_ajaxurl,
        data: {
            'action' : 'rbfw_bikecarmd_ajax_min_max_and_offdays_info',
            'post_id': post_id,
            'nonce' : rbfw_ajax_front.nonce_bikecarmd_ajax_min_max_and_offdays_info

        },
        beforeSend: function() {
            jQuery('.rbfw_bike_car_md_item_wrapper').addClass('rbfw_loader_in');
            jQuery('.rbfw_bike_car_md_item_wrapper').append('<i class="fas fa-spinner fa-spin"></i>');
        },
        success: function (response) {

            jQuery('#rbfw_minimum_booking_day').attr('value',response.rbfw_minimum_booking_day);
            jQuery('#rbfw_maximum_booking_day').attr('value',response.rbfw_maximum_booking_day);
            jQuery('#rbfw_off_days').attr('value',response.rbfw_off_days);
            jQuery('#rbfw_offday_range').attr('value',response.rbfw_offday_range);
            jQuery('#rbfw_datewise_minmax').attr('value', response.rbfw_datewise_minmax ? JSON.stringify(response.rbfw_datewise_minmax) : '[]');

            jQuery('.rbfw_bike_car_md_item_wrapper').removeClass('rbfw_loader_in');
            jQuery('.rbfw_bike_car_md_item_wrapper i.fa-spinner').remove();
            jQuery('#pickup_date_search').val('');
            jQuery('#dropoff_date_search').val('');

        },
        error : function(response){
            console.log(response);
        }
    });
})


jQuery('body').on('focusin', '.pickup_date_search', function(e) {


    jQuery(this).datepicker({
        dateFormat: js_date_format,
        minDate: '',
        beforeShowDay: function(date)
        {
            // Use enhanced inventory checking for search calendar as well
            return rbfw_enhanced_pickup_beforeShowDay(date);
        },
        onSelect: function (dateString, data) {
            let date_ymd = data.selectedYear + '-' + ('0' + (parseInt(data.selectedMonth) + 1)).slice(-2) + '-' + ('0' + parseInt(data.selectedDay)).slice(-2);
            jQuery('input[name="rbfw_pickup_date_search"]').val(date_ymd).trigger('change');

            let post_id = jQuery('#rbfw_post_id').val();


            let rbfw_eff = rbfwEffectiveMinMax(date_ymd, parseInt(jQuery('#rbfw_minimum_booking_day').val()), parseInt(jQuery('#rbfw_maximum_booking_day').val()));
            let rbfw_minimum_booking_day = rbfw_eff.min;
            let rbfw_maximum_booking_day = rbfw_eff.max;
            let selected_date_array = date_ymd.split('-');
            let gYear = selected_date_array[0];
            let gMonth = selected_date_array[1];
            let gDay = selected_date_array[2];

            let minDate = new Date(gYear,  gMonth - 1, gDay );
            minDate.setDate(minDate.getDate() + rbfw_minimum_booking_day);
            jQuery(".dropoff_date_search").datepicker("option", "minDate", minDate);

            // Mirror the single-item calendar so the search can't offer a span the
            // item page would reject. Only cap when a maximum is actually set.
            if (rbfw_maximum_booking_day) {
                let maxDate = new Date(gYear,  gMonth - 1, gDay );
                maxDate.setDate(maxDate.getDate() + rbfw_maximum_booking_day);
                jQuery(".dropoff_date_search").datepicker("option", "maxDate", maxDate);
            } else {
                jQuery(".dropoff_date_search").datepicker("option", "maxDate", null);
            }
        },
    });

});


jQuery('body').on('change', 'input[name="rbfw_pickup_date_search"]', function(e) {
    jQuery('.dropoff_date_search').datepicker({
        dateFormat: js_date_format,
        onSelect: function (dateString, data) {
            let date_ymd_drop = data.selectedYear + '-' + ('0' + (parseInt(data.selectedMonth) + 1)).slice(-2) + '-' + ('0' + parseInt(data.selectedDay)).slice(-2);
            jQuery('input[name="rbfw_dropoff_date_search"]').val(date_ymd_drop).trigger('change');
        },
        beforeShowDay: function(date)
        {
            // Search dropoff calendar: same rule-3 range check, against the search pickup date
            return rbfw_enhanced_dropoff_beforeShowDay(date, jQuery('input[name="rbfw_pickup_date_search"]').val());
        }

    });
});


jQuery(window).on('load', function() {

    if(jQuery('#body-class').val()=='single-rbfw_item'){
        jQuery('body').addClass('single-rbfw_item');
    }


    if (rbfwCanRunMdPriceCalculation()) {
        rbfwScheduleMdPriceCalculation(0);
    }
})

let previousQuantity;
jQuery(document).on('focus', '#rbfw_item_quantity_md', function() {
    previousQuantity = jQuery(this).val(); // store old value
});

jQuery(document).on('change', '#rbfw_item_quantity_md', function(e) {
    let pickup_date = rbfwGetMdHiddenPickupDate();
    let dropoff_date = rbfwGetMdHiddenDropoffDate();

    if(pickup_date == '' || dropoff_date == ''){
        alert(rbfw_translation.pickup_dropoff_date);
        jQuery(this).val(previousQuantity);
        return;
    }
    var total_days = jQuery('[name="total_days"]').val();
    if(total_days){
        rbfw_service_price_calculation(total_days);
    }

    // Quantity is part of the price calculation request, so refresh the summary.
    rbfwScheduleMdPriceCalculation();
});



/*Extra service start*/



jQuery(document).ready(function () {


    const durationTypeSelect = jQuery('#durationType');
    const pickupDateInput = jQuery('#pickupDate');
    const pickupTimeInput = jQuery('#pickupTime');
    const qtyLabel = jQuery('#qtyLabel');

    // Set minimum date to today
    const today = new Date().toISOString().split('T')[0];
    pickupDateInput.attr('min', today).val(today);

    // Set default time to current time + 1 hour
    const now = new Date();
    now.setHours(now.getHours() + 1);
    pickupTimeInput.val(now.toTimeString().slice(0, 5));

    // Change quantity functions
    window.changeQty = function (inputId, delta) {
        const input = jQuery('#' + inputId);
        const currentValue = parseInt(input.val()) || 1;
        const newValue = Math.max(1, currentValue + delta);
        input.val(newValue);
        jQuery(input).trigger('change');
    }

    window.changeItemQty = function (itemType, delta) {
        const input = jQuery(`[data-item="${itemType}"]`);
        const currentValue = parseInt(input.val()) || 0;
        const newValue = Math.max(0, currentValue + delta);
        input.val(newValue);

    }

    function updateQtyLabel() {
        qtyLabel.text(qtyLabel.data('duration-label') || 'Rental Duration');
    }

    function updateDurationQtyOptions() {
        const durationType = durationTypeSelect.val() || 'hourly';
        const unitMap = {
            hourly: ['Hour', 'Hours'],
            daily: ['Day', 'Days'],
            weekly: ['Week', 'Weeks'],
            monthly: ['Month', 'Months']
        };
        const maxMap = {
            hourly: 23,
            daily: 30,
            weekly: 4,
            monthly: 30
        };
        const labels = unitMap[durationType] || unitMap.hourly;
        const maxOptions = maxMap[durationType] || 30;
        const durationSelect = jQuery('#rbfw_mi_duration_qty_select');
        const currentValue = durationSelect.val() || '1';
        let options = '';

        for (let i = 1; i <= maxOptions; i++) {
            options += `<option value="${i}">${i} ${i === 1 ? labels[0] : labels[1]}</option>`;
        }

        durationSelect.html(options).val(Math.min(parseInt(currentValue, 10) || 1, maxOptions));
        jQuery('#durationQty').val(durationSelect.val()).trigger('change');
    }

    function autoSelectSingleDurationType() {
        const availableOptions = durationTypeSelect.find('option[value!=""]');

        if (!durationTypeSelect.val() && availableOptions.length) {
            durationTypeSelect.val(availableOptions.first().val());
        }
    }

    // Add event listener
    durationTypeSelect.on('change', function () {
        updateQtyLabel();
        jQuery('.rbfw-mi-duration-tab').removeClass('active');
        jQuery('.rbfw-mi-duration-tab[data-duration-type="' + jQuery(this).val() + '"]').addClass('active');
        updateDurationQtyOptions();
    });

    jQuery(document).on('click', '.rbfw-mi-duration-tab', function () {
        durationTypeSelect.val(jQuery(this).data('duration-type')).trigger('change');
    });

    jQuery(document).on('change', '#rbfw_mi_duration_qty_select', function () {
        jQuery('#durationQty').val(jQuery(this).val()).trigger('change');
    });

    // Initial label update
    autoSelectSingleDurationType();
    updateQtyLabel();
    durationTypeSelect.trigger('change');
});




function rbfwFormatMultipleItemsSummaryDate(date) {
    if (typeof date.toLocaleDateString === 'function') {
        return date.toLocaleDateString([], { month: 'short', day: 'numeric' });
    }

    const year = date.getFullYear();
    const month = ('0' + (date.getMonth() + 1)).slice(-2);
    const day = ('0' + date.getDate()).slice(-2);

    return year + '-' + month + '-' + day;
}

function rbfwGetMultipleItemsSummaryEndDate(startDate, durationType, durationQty) {
    const endDate = new Date(startDate.getTime());

    if (durationType === 'hourly') {
        endDate.setHours(endDate.getHours() + durationQty);
    } else if (durationType === 'weekly') {
        endDate.setDate(endDate.getDate() + (durationQty * 7));
    } else if (durationType === 'monthly') {
        endDate.setDate(endDate.getDate() + (durationQty * 30));
    } else {
        endDate.setDate(endDate.getDate() + durationQty);
    }

    return endDate;
}

function rbfwSetMultipleItemsSummaryTime(date, timeValue) {
    if (!timeValue) {
        return date;
    }

    const minutes = rbfwTimeToMinutes(timeValue);
    date.setHours(Math.floor(minutes / 60), minutes % 60, 0, 0);

    return date;
}

function rbfwFormatMultipleItemsSummaryTime(date) {
    return date.toLocaleTimeString([], {
        hour: 'numeric',
        minute: '2-digit'
    });
}

function rbfwAppendMultipleItemsSummaryTime(dateText, timeText) {
    if (!dateText || !timeText || /\d{1,2}:\d{2}/.test(dateText)) {
        return dateText;
    }

    // Non-breaking space inside the time so a narrow column wraps between the
    // date and the time ("July 18, 2026" / "7:00 AM") and never mid-time.
    return dateText + ' ' + timeText.replace(/\s+/g, "\u00A0");
}

function rbfwUpdateMultipleItemsDurationDates(startDateText, endDateText) {
    const pickupTimeValue = jQuery('#pickup_time').find(':selected').val() || '';
    const durationType = jQuery('#durationType').val();
    const durationQty = parseInt(jQuery('#durationQty').val()) || 0;
    const hasPickupTime = !!pickupTimeValue;
    let startTimeText = '';
    let endTimeText = '';

    if (!startDateText || !endDateText) {
        const pickupDateValue = jQuery('#hidden_pickup_date').val();

        if (!pickupDateValue || !durationType || !durationQty) {
            jQuery('.rbfw-duration-date').hide();
            return;
        }

        const dateParts = pickupDateValue.split('-');
        const startDate = new Date(dateParts[0], dateParts[1] - 1, dateParts[2]);
        rbfwSetMultipleItemsSummaryTime(startDate, pickupTimeValue);

        if (isNaN(startDate.getTime())) {
            jQuery('.rbfw-duration-date').hide();
            return;
        }

        const endDate = rbfwGetMultipleItemsSummaryEndDate(startDate, durationType, durationQty);
        startTimeText = hasPickupTime ? rbfwFormatMultipleItemsSummaryTime(startDate) : '';
        endTimeText = hasPickupTime ? rbfwFormatMultipleItemsSummaryTime(endDate) : '';
        startDateText = rbfwFormatMultipleItemsSummaryDate(startDate);
        endDateText = rbfwFormatMultipleItemsSummaryDate(endDate);
    } else if (pickupTimeValue && durationType && durationQty) {
        const pickupDateValue = jQuery('#hidden_pickup_date').val();
        const dateParts = pickupDateValue ? pickupDateValue.split('-') : [];
        const startDate = new Date(dateParts[0], dateParts[1] - 1, dateParts[2]);
        rbfwSetMultipleItemsSummaryTime(startDate, pickupTimeValue);

        if (!isNaN(startDate.getTime())) {
            const endDate = rbfwGetMultipleItemsSummaryEndDate(startDate, durationType, durationQty);
            startTimeText = rbfwFormatMultipleItemsSummaryTime(startDate);
            endTimeText = rbfwFormatMultipleItemsSummaryTime(endDate);
        }
    }

    jQuery('.rbfw-duration-start-label').text(hasPickupTime ? 'Start Time' : 'Start Date');
    jQuery('.rbfw-duration-end-label').text(hasPickupTime ? 'End Time' : 'End Date');
    jQuery('.rbfw-duration-start-date').show();
    jQuery('.rbfw-duration-start-date .item-content').html(rbfwAppendMultipleItemsSummaryTime(startDateText, startTimeText));
    jQuery('.rbfw-duration-end-date').show();
    jQuery('.rbfw-duration-end-date .item-content').html(rbfwAppendMultipleItemsSummaryTime(endDateText, endTimeText));
}

jQuery('body').on('change', '#hidden_pickup_date, .pickup_time, #durationType, #durationQty', function (e) {

    let pickup_date = jQuery('#pickup_date').val();
    let pickup_time = jQuery('#pickup_time').find(':selected').val();
    let durationType = jQuery('#durationType').val();
    let durationQty = jQuery('#durationQty').val();
    let rbfw_enable_time_slot = jQuery('#rbfw_enable_time_slot').val();

    const changedElement = e.target.id || e.target.className;

    if(changedElement == 'durationType'){
        jQuery('.item-price').children('span').hide();
        jQuery('.item-price .rbfw_'+durationType+'_price').show();
    }

    if (!pickup_date) {
        jQuery('button.rbfw_bikecarmd_book_now_btn').attr('disabled',true);
    }

    rbfwUpdateMultipleItemsDurationDates();

    if(pickup_date  && durationType && durationQty){
        if(rbfw_enable_time_slot=='no'){
            calculateTotalMultipleItems();
        }else{
            if(pickup_time){
                calculateTotalMultipleItems();
            }
        }

    }

});




// Handle quantity change multiple items

jQuery(document).on('input', '.rbfw_muiti_items_qty', function () {
    let $input = jQuery(this);
    let val = parseInt($input.val()) || 0;
    const max = rbfwStepMax($input);
    if (val > max) {
        val = max;
        jQuery(this).val(val); // Set it back to max
    }
    calculateTotalMultipleItems(true);
});

    // Handle plus button
jQuery(document).on('click', '.rbfw_multi_items_qty_plus', function () {
    const row = jQuery(this).closest('.rbfw-resource-item');
    const input = row.find('.rbfw_muiti_items_qty');
    const max = rbfwStepMax(input);
    let value = parseInt(input.val()) || 0;
    if (value < max) {
        input.val(value + 1).trigger('input');
    }

});

    // Handle minus button
jQuery(document).on('click', '.rbfw_multi_items_qty_minus', function () {
    const row = jQuery(this).closest('.rbfw-resource-item');
    const input = row.find('.rbfw_muiti_items_qty');
    let value = parseInt(input.val()) || 0;
    if (value > 0) {
        input.val(value - 1).trigger('input');
    }
});

    // Initial calculation on page load

// Checkbox change
jQuery(document).on('change', '.rbfw_service_price_data', function() {

    let pickup_date = rbfwGetMdHiddenPickupDate();
    let dropoff_date = rbfwGetMdHiddenDropoffDate();

    if(pickup_date == '' || dropoff_date == ''){
        alert(rbfw_translation.pickup_dropoff_date);
        jQuery(this).prop("checked", false);
        return false;
    }

    let itemClass = '.rbfw_service_quantity.item_' + jQuery(this).data('item');
    if (jQuery(this).is(':checked')) {
        jQuery(itemClass).show();
    } else {
        jQuery(itemClass).hide();
    }
    calculateTotalSingleItem();
});

// Quantity change
jQuery(document).on('input change', '.rbfw_service_qty', function() {
    calculateTotalSingleItem();
});

// Plus button
jQuery(document).on('click', '.rbfw_service_quantity_plus', function(e) {
    e.preventDefault();
    if (jQuery(this).closest('.multi-service-category-section').length) {
        let pickup_date = jQuery('#hidden_pickup_date').val();
        let dropoff_date = jQuery('#hidden_dropoff_date').val();
        if (!pickup_date || !dropoff_date) {
            alert(rbfw_translation.pickup_dropoff_date);
            return false;
        }
    }
    let input = jQuery(this).siblings('input');
    let val = parseInt(input.val()) || 0;
    let max = rbfwStepMax(input);
    if (val < max) {
        input.val(val + 1).trigger('change');
    }
});

// Minus button
jQuery(document).on('click', '.rbfw_service_quantity_minus', function(e) {
    e.preventDefault();
    if (jQuery(this).closest('.multi-service-category-section').length) {
        let pickup_date = jQuery('#hidden_pickup_date').val();
        let dropoff_date = jQuery('#hidden_dropoff_date').val();
        if (!pickup_date || !dropoff_date) {
            alert(rbfw_translation.pickup_dropoff_date);
            return false;
        }
    }
    let input = jQuery(this).siblings('input');
    let val = parseInt(input.val()) || 0;
    let min = parseInt(input.attr('min')) || 0;
    if (val > min) {
        input.val(val - 1).trigger('change');
    }
});




// Checkbox toggle
jQuery(document).on('change', '.rbfw-resource-price', function() {

    let pickup_date = rbfwGetMdHiddenPickupDate();
    let dropoff_date = rbfwGetMdHiddenDropoffDate();

    if(pickup_date == '' || dropoff_date == ''){
        alert(rbfw_translation.pickup_dropoff_date);
        jQuery(this).prop("checked", false);
        return false;
    }
    
    let inputBox = jQuery(this).closest('tr').find('.rbfw_bikecarmd_es_input_box');

    if (jQuery(this).is(':checked')) {
        inputBox.show();
    } else {
        inputBox.hide();
    }

    var $checkbox = jQuery(this);
    var $qtyInput = jQuery('.rbfw_bikecarmd_es_qty[data-name="' + $checkbox.data('name') + '"]');

    if ($checkbox.is(':checked')) {
        $qtyInput.val(1); // Set value to 1 when checked
    } else {
        $qtyInput.val(0); // Optional: reset to 0 when unchecked
    }

    calculateTotalExtraService();
});




// Quantity changes
jQuery(document).on('input change', '.rbfw_bikecarmd_es_qty', function() {
    calculateTotalExtraService();
});

// Plus button click
jQuery(document).on('click', '.rbfw_bikecarmd_es_qty_plus', function(e) {
    e.preventDefault();
    let input = jQuery(this).siblings('input');
    console.log('input',input);
    let val = parseInt(input.val()) || 0;
    let max = rbfwStepMax(input);
    if (val < max) {
        input.val(val + 1).trigger('change');
    }
});

// Minus button click
jQuery(document).on('click', '.rbfw_bikecarmd_es_qty_minus', function(e) {
    e.preventDefault();
    let input = jQuery(this).siblings('input');
    let val = parseInt(input.val()) || 0;
    let min = parseInt(input.attr('min')) || 0;
    if (val > min) {
        input.val(val - 1).trigger('change');
    }
});



jQuery(document).on('input', '.rbfw_muiti_items_additional_service_qty', function () {
    let $input = jQuery(this);
    let val = parseInt($input.val()) || 0;
    const max = rbfwStepMax($input);
    if (val > max) {
        val = max;
        jQuery(this).val(val); // Set it back to max
    }
    calculateAdditional(true);
});

// Handle plus button
jQuery(document).on('click', '.rbfw_additional_service_qty_plus', function () {
    const row = jQuery(this).closest('.service-price-item');
    const input = row.find('.rbfw_muiti_items_additional_service_qty');
    const max = rbfwStepMax(input);
    let value = parseInt(input.val()) || 0;
    if (value < max) {
        input.val(value + 1).trigger('input');
    }
    calculateAdditional(true);
});

// Handle minus button
jQuery(document).on('click', '.rbfw_additional_service_qty_minus', function () {

    const row = jQuery(this).closest('.service-price-item');
    const input = row.find('.rbfw_muiti_items_additional_service_qty');
    let value1 = parseInt(input.val()) || 0;

    if (value1 > 0) {
        input.val(value1 -1).trigger('input');
    }
    calculateAdditional(true);
});

// Initial calculation on page load



jQuery(document).on('change', '.rbfw-management-price', function() {

    if (jQuery(this).hasClass('rbfw-fee-required')) {
        jQuery(this).prop('checked', true);
        e.preventDefault(); // prevent change
    }


    var $checkbox = jQuery(this);
    var $parent = $checkbox.closest('.rbfw-checkbox'); // find the parent container
    var $managementQty = $parent.find('.rbfw-management-qty'); // hidden input to set yes/no

    if ($checkbox.is(':checked')) {
        $managementQty.val('yes'); // Mark as selected
    } else {
        $managementQty.val('no'); // Mark as not selected
    }

    calculateTotalManagementPrice();
});



function rbfw_multi_items_ajax_price_calculation(){

    let post_id = jQuery('[data-service-id]').data('service-id');
    let date_format = jQuery('#wp_date_format').val();
    let rbfw_available_time = jQuery('#rbfw_available_time').val();
    let rbfw_duration_price = jQuery('#rbfw_duration_price').val();
    let rbfw_service_category_price = jQuery('#rbfw_service_category_price').val();
    let pickup_date = jQuery('#pickup_date').val();
    let pickup_time = jQuery('#pickup_time').find(':selected').val();
    let durationType = jQuery('#durationType').val();
    let durationQty = jQuery('#durationQty').val();

    if(pickup_date == ''){
        return false;
    }

    jQuery.ajax({
        type: 'POST',
        dataType: 'json',
        url: rbfw_ajax_front.rbfw_ajaxurl,
        data: {
            'action' : 'rbfw_multi_items_ajax_price_calculation',
            'post_id': post_id,
            'date_format': date_format,
            'pickup_date': pickup_date,
            'pickup_time': pickup_time,
            'durationType': durationType,
            'durationQty': durationQty,
            'rbfw_duration_price': rbfw_duration_price,
            'deposit_quantity': rbfwMdDepositQuantity(),
            'rbfw_service_category_price': rbfw_service_category_price,
            'rbfw_available_time': rbfw_available_time,
            'nonce' : rbfw_ajax_front.nonce_multi_items_ajax_price_calculation
        },
        beforeSend: function() {
            jQuery('.rbfw_multi_items_wrapper_inner').addClass('rbfw_loader_in');
            jQuery('.rbfw_multi_items_wrapper_inner').append('<i class="fas fa-spinner fa-spin"></i>');
        },
        success: function (response) {
            jQuery('.rbfw_multi_items_wrapper_inner').removeClass('rbfw_loader_in');
            jQuery('.rbfw_multi_items_wrapper_inner i.fa-spinner').remove();

            jQuery('[name="total_days"]').val(response.total_days);

            /* Seasonal Pricing: the per-item rates for this pick-up date. When they
               differ from what the form priced with, re-price and ask again so the
               summary matches what the cart will charge. */
            if (rbfwApplyMultipleItemsRates(response.mi_prices)) {
                calculateTotalMultipleItems();
                return;
            }

            // Discount tier for this duration, reused by the local repaints.
            jQuery('#rbfw_discount_type').val(response.discount_type || '');
            jQuery('#rbfw_discount_number').val(response.discount_number || 0);
            jQuery('.discount .rbfw-discount-note').text(response.discount_note || '');
            rbfwMdRenderDiscount(parseFloat(response.discount) || 0);

            let rental_subtotal = (parseFloat(jQuery('#rbfw_duration_price').val()) || 0) + (parseFloat(jQuery('#rbfw_service_category_price').val()) || 0);
            let rbfw_management_price = 0;
            jQuery('.rbfw-management-price:checked').each(function() {
                let price_type = jQuery(this).data('price_type');
                let price = parseFloat(jQuery(this).data('price')) || 0;
                if(price_type == 'percentage'){
                    // response.duration_price_number is always '' here, which made
                    // every percentage fee come out as zero.
                    rbfw_management_price += ( price/100 ) * rental_subtotal;
                }else{
                    rbfw_management_price += price;
                }
            });


            jQuery('#rbfw_management_price').val(rbfw_management_price.toFixed(2));
            jQuery('.management-costing .price-figure').text( wc_price_rbfw(rbfw_management_price));


            jQuery('.resource-costing .price-figure').html(response.service_cost_html);


            jQuery('.subtotal .price-figure').html(response.sub_total_price_html);

            jQuery('.rbfw_pricing_applied').hide();


            if(response.security_deposit_amount){
                jQuery('.security_deposit').show();
                jQuery('.security_deposit span').html(response.security_deposit_desc);
            }else{
                jQuery('.security_deposit').hide();
            }

            rbfwMdRenderTotal(rbfw_management_price + response.total_price + rbfwSummaryCharges(rental_subtotal, jQuery('.rbfw_bikecarmd_price_result')));

            rbfwApplyMdDurationCostingResponse(response);
            rbfwUpdateMultipleItemsDurationDates(response.start_date, response.end_date);


            rbfwMdToggleQuantityRow();

            jQuery('.rbfw-variations-content-wrapper').show();
            jQuery('.rbfw_resourse_md').show();
            jQuery('.rbfw_bikecarmd_price_result').show();
            jQuery('.rbfw_reg_form_rb').show();

            /*multiple service price day wise*/
            jQuery(".service-price-item").each(function(index, value) {
                /* null = this service does not track stock, so it is never sold out
                   and must carry no max at all. Only a real figure of 0 sells out. */
                var svc_stock = (response.max_available_qty.service_stock || [])[index];
                if(rbfwIsSoldOut(svc_stock)){
                    jQuery(this).find(".rbfw-sold-out").show().addClass("rbfw_sold_out");
                    jQuery(this).find(".rbfw-checkbox").hide();
                    jQuery(this).find(".rbfw_service_price_data").data('quantity',0);
                }else{
                    jQuery(this).find(".rbfw-sold-out").hide().removeClass("rbfw_sold_out");
                    jQuery(this).find(".rbfw-checkbox").show();
                }
                rbfwApplyStockMax(jQuery(this).find(".rbfw_muiti_items_additional_service_qty"), svc_stock);

            });

            /* Item rows. The server keys the stock map by the item's row index in
               multiple_items_info, which is NOT the DOM index once a row is hidden
               for having no stock — so read data-mi-key and only fall back to the
               positional index for markup that predates it. */
            var mi_stock = response.max_available_qty.extra_service_instock || {};
            jQuery(".rbfw_muiti_items_qty").each(function(index) {
                var $input = jQuery(this);
                var key = $input.data('mi-key');
                var stock = (typeof key !== 'undefined' && typeof mi_stock[key] !== 'undefined')
                    ? mi_stock[key]
                    : mi_stock[index];

                if (typeof stock === 'undefined' || stock === '' || stock === null) {
                    return;
                }
                stock = parseInt(stock, 10) || 0;

                $input.attr('max', stock);
                if (stock <= 0 || (parseInt($input.val(), 10) || 0) > stock) {
                    $input.val(stock > 0 ? Math.min(parseInt($input.val(), 10) || 0, stock) : 0);
                }
                $input.prop('disabled', stock <= 0);

                var $row = $input.closest('.rbfw-resource-item');
                $row.find('.es_stock').text('(' + stock + ')');
                $row.find('.rbfw-mi-max-available').text(
                    (rbfw_translation && rbfw_translation.max_available
                        ? rbfw_translation.max_available
                        : 'Max available') + ': ' + stock
                );
                $row.toggleClass('rbfw_mi_sold_out', stock <= 0);
            });

            calculateAdditional(true);


        },
        error : function(response){
            console.log(response);
        }
    });
}

function calculateAdditional() {
    let additional_price = 0;
    jQuery('.rbfw_muiti_items_additional_service_qty').each(function () {
        const price = parseFloat(jQuery(this).data('price')) || 0;
        const service_price_type = jQuery(this).data('service_price_type');
        const quantity = jQuery(this).val() || 0;
        if(service_price_type=='day_wise'){
            const rbfw_total_days = jQuery('#rbfw_total_days').val();
            additional_price += price * quantity * rbfw_total_days;
        }else{
            additional_price += price * quantity;
        }
    });

    if(additional_price){
        jQuery('#AddonsPrice span').text(wc_price_rbfw(additional_price));
        jQuery('#AddonsPrice').show();
    }else{
        jQuery('#AddonsPrice').hide();
    }

    jQuery('#rbfw_service_category_price').val(additional_price.toFixed(2));

    var sub_total_price = additional_price + (parseFloat(jQuery('#rbfw_duration_price').val()) || 0);
    var rbfw_management_price = fee_management(sub_total_price,1,1);
    jQuery('#rbfw_management_price').val(rbfw_management_price.toFixed(2));
    jQuery('.management-costing .price-figure').text(wc_price_rbfw(rbfw_management_price));



    let rbfw_security_deposit_actual_amount = 0;
    if(jQuery('#rbfw_security_deposit_enable').val() == 'yes'){
        let rbfw_security_deposit_amount  = jQuery('#rbfw_security_deposit_amount').val();
        if (jQuery('#rbfw_security_deposit_type').val() == 'percentage'){
            rbfw_security_deposit_actual_amount = (rbfw_security_deposit_amount / 100) * sub_total_price;
        }else{
            rbfw_security_deposit_actual_amount = (parseFloat(rbfw_security_deposit_amount) || 0) * rbfwMdDepositQuantity();
        }
    }
    // Multiple Items add-ons: discount per booking (quantity 1), as in the cart.
    var discount_price = rbfwMdDiscount(sub_total_price, 1);
    var total_price = sub_total_price + rbfw_management_price - discount_price + parseFloat(rbfw_security_deposit_actual_amount);
    total_price += rbfwSummaryCharges(sub_total_price, jQuery('.rbfw_bikecarmd_price_result'));
    // Tax line (shared helper; refundable deposit excluded from the taxable base).
    total_price += rbfwTaxLine(total_price - parseFloat(rbfw_security_deposit_actual_amount || 0));
    if(rbfw_security_deposit_actual_amount){
        jQuery('.security_deposit').show();
        jQuery('.security_deposit span').html(wc_price_rbfw(parseFloat(rbfw_security_deposit_actual_amount)));
    }


    jQuery('.subtotal .price-figure').text(wc_price_rbfw(sub_total_price));
    rbfwMdRenderTotal(total_price);
    rbfwMdRenderDiscount(discount_price);

}

function calculateTotalExtraService() {
    let extra_service_price = 0;

    // Loop through all checked services
    jQuery('.rbfw-resource-price:checked').each(function() {
        let price = parseFloat(jQuery(this).data('price')) || 0;

        // Find the corresponding quantity input
        let qtyInput = jQuery(this).closest('tr').find('.rbfw_bikecarmd_es_qty');
        let qty = parseInt(qtyInput.val()) || 1;

        extra_service_price += price * qty;
    });



    // Show total in a container with id="total_price"
    var rbfw_service_price = jQuery('#rbfw_service_price').val();
    jQuery('#rbfw_es_service_price').val(extra_service_price.toFixed(2));

    var resourse_cost = parseFloat(rbfw_service_price) + parseFloat(extra_service_price);



    if(resourse_cost){
        jQuery('.resource-costing.rbfw-cond').show();
    }else{
        jQuery('.resource-costing.rbfw-cond').hide();
    }

    jQuery('.resource-costing span').text(wc_price_rbfw(resourse_cost));

    let sub_total_price = resourse_cost + parseFloat(jQuery('#rbfw_duration_price').val());

    let rbfw_management_price = 0;
    let quantity = rbfwMdVariationUnits() || parseFloat(jQuery('#rbfw_item_quantity_md').val()) || 1;
    let total_days = parseFloat(jQuery('#rbfw_total_days').val()) || 1;

    jQuery('.rbfw-management-price:checked').each(function() {
        let price_type = jQuery(this).data('price_type');
        let price = parseFloat(jQuery(this).data('price')) || 0;
        let frequency = jQuery(this).data('frequency');

        if (price_type === 'percentage') {
            rbfw_management_price += ((price / 100) * sub_total_price);
        } else {
            if (frequency === 'one-time') {
                rbfw_management_price += price * quantity;
            } else {
                rbfw_management_price += price * quantity * total_days;
            }
        }
    });

    jQuery('#rbfw_management_price').val(rbfw_management_price.toFixed(2));
    jQuery('.management-costing span').text(wc_price_rbfw(rbfw_management_price));




    let rbfw_security_deposit_actual_amount = 0;
    if(jQuery('#rbfw_security_deposit_enable').val() == 'yes'){
        let rbfw_security_deposit_amount  = jQuery('#rbfw_security_deposit_amount').val();
        if (jQuery('#rbfw_security_deposit_type').val() == 'percentage'){
            rbfw_security_deposit_actual_amount = (rbfw_security_deposit_amount / 100) * sub_total_price;
        }else{
            rbfw_security_deposit_actual_amount = (parseFloat(rbfw_security_deposit_amount) || 0) * rbfwMdDepositQuantity();
        }
    }


    var discount_price = rbfwMdDiscount(sub_total_price, quantity);

    var total_price = sub_total_price + rbfw_management_price - discount_price + parseFloat(rbfw_security_deposit_actual_amount);
    total_price += rbfwSummaryCharges(sub_total_price, jQuery('.rbfw_bikecarmd_price_result'));
    // Tax line (shared helper; refundable deposit excluded from the taxable base).
    total_price += rbfwTaxLine(total_price - parseFloat(rbfw_security_deposit_actual_amount || 0));
    jQuery('.security_deposit span').html(wc_price_rbfw(parseFloat(rbfw_security_deposit_actual_amount)));

    jQuery('.subtotal .price-figure').html(wc_price_rbfw(sub_total_price));
    rbfwMdRenderTotal(total_price);
    rbfwMdRenderDiscount(discount_price);
}

/**
 * Discount Over X Days for the multi-day summary when it is repainted locally
 * (extra service / fee changes) between price AJAX calls.
 *
 * The tier was resolved by the last price AJAX (#rbfw_discount_type /
 * #rbfw_discount_number, both reset when no tier applies). Same rule as the cart
 * and rbfw_get_discount_array(): off the rental subtotal only — not fees, deposit
 * or tax — a fixed amount per unit, never more than the subtotal.
 *
 * @param {number} sub_total_price Rental subtotal (duration + services).
 * @param {number} quantity        Units booked.
 * @return {number}
 */
function rbfwMdDiscount(sub_total_price, quantity) {
    var type = jQuery('#rbfw_discount_type').val();
    var number = parseFloat(jQuery('#rbfw_discount_number').val()) || 0;
    if (!type || number <= 0 || sub_total_price <= 0) {
        return 0;
    }
    var amount = (type === 'percentage') ? sub_total_price * number / 100 : number * Math.max(1, parseInt(quantity, 10) || 1);
    return Math.min(Math.max(0, amount), sub_total_price);
}

function rbfwMdRenderDiscount(discount_price) {
    if (discount_price > 0) {
        jQuery('.discount span').text(wc_price_rbfw(discount_price));
        jQuery('.discount').show();
    } else {
        jQuery('.discount').hide();
    }
}

function calculateTotalManagementPrice() {


    let rbfw_duration_price = parseFloat(jQuery('#rbfw_duration_price').val()) || 0;
    let rbfw_service_price = parseFloat(jQuery('#rbfw_service_price').val()) || 0;
    let extra_service_price = parseFloat(jQuery('#rbfw_es_service_price').val()) || 0;
    let quantity = rbfwMdVariationUnits() || parseFloat(jQuery('#rbfw_item_quantity_md').val()) || 1;
    let total_days = parseFloat(jQuery('#rbfw_total_days').val()) || 1;

    let sub_total_price = rbfw_duration_price + rbfw_service_price + extra_service_price;

    let rbfw_management_price = fee_management(sub_total_price,total_days,quantity);


    jQuery('#rbfw_management_price').val(rbfw_management_price.toFixed(2));
    jQuery('.management-costing span').text(wc_price_rbfw(rbfw_management_price));

    let rbfw_security_deposit_actual_amount = 0;

    if(jQuery('#rbfw_security_deposit_enable').val() == 'yes'){
        let rbfw_security_deposit_amount  = jQuery('#rbfw_security_deposit_amount').val();
        if (jQuery('#rbfw_security_deposit_type').val() == 'percentage'){
            rbfw_security_deposit_actual_amount = (rbfw_security_deposit_amount / 100) * sub_total_price;
        }else{
            rbfw_security_deposit_actual_amount = (parseFloat(rbfw_security_deposit_amount) || 0) * rbfwMdDepositQuantity();
        }
    }

    // The discount the last price AJAX showed must survive a fee toggle.
    let discount_price = rbfwMdDiscount(sub_total_price, quantity);

    let total_price = sub_total_price + rbfw_management_price - discount_price + parseFloat(rbfw_security_deposit_actual_amount);
    total_price += rbfwSummaryCharges(sub_total_price, jQuery('.rbfw_bikecarmd_price_result'));
    // Tax line (shared helper; refundable deposit excluded from the taxable base).
    total_price += rbfwTaxLine(total_price - parseFloat(rbfw_security_deposit_actual_amount || 0));



    jQuery('.security_deposit span').html(wc_price_rbfw(rbfw_security_deposit_actual_amount));
    jQuery('.subtotal .price-figure').html(wc_price_rbfw(sub_total_price));
    rbfwMdRenderTotal(total_price);
    rbfwMdRenderDiscount(discount_price);

}

function calculateTotalSingleItem() {
    let service_price = 0;

    // Loop through all checked services (toggle-based)
    jQuery('.rbfw_service_price_data:checked').each(function() {
        let price = parseFloat(jQuery(this).data('price')) || 0;
        let qtyInput = jQuery('input[name="' + jQuery(this).attr('name').replace('[main_cat_name]', '[quantity]') + '"]');
        let service_price_type = jQuery(this).data('service_price_type');
        let qty = parseInt(qtyInput.val()) || 1;

        if(service_price_type=='day_wise'){
            const rbfw_total_days = jQuery('#rbfw_total_days').val();
            service_price += price * qty * rbfw_total_days;
        }else{
            service_price += price * qty;
        }
    });

    // Loop through qty-based services (Multiple Day — no checkbox)
    let rbfw_days_label = (typeof rbfw_translation !== 'undefined' && rbfw_translation.days) ? rbfw_translation.days : 'Days';
    jQuery('.multi-service-category-section .rbfw_service_qty').each(function() {
        let qty = parseInt(jQuery(this).val()) || 0;
        let $row = jQuery(this).closest('tr');
        let $calc = $row.find('.rbfw_service_day_calc');
        if (qty > 0) {
            let price = parseFloat(jQuery(this).data('price')) || 0;
            let service_price_type = $row.find('input[name*="[service_price_type]"]').val() || 'one_time';
            let line_total;
            if (service_price_type === 'day_wise') {
                let rbfw_total_days = parseFloat(jQuery('#rbfw_total_days').val()) || 1;
                line_total = price * qty * rbfw_total_days;
                service_price += line_total;
                // Day-wise breakdown badge, e.g. "500.00 × 5 Days × 2 = 2,000.00"
                $calc.html(wc_price_rbfw(price) + ' &times; ' + rbfw_total_days + ' ' + rbfw_days_label
                    + (qty > 1 ? ' &times; ' + qty : '') + ' = <strong>' + wc_price_rbfw(line_total) + '</strong>').show();
            } else {
                line_total = price * qty;
                service_price += line_total;
                // One-time: only show the breakdown when qty > 1 (otherwise it is redundant)
                if (qty > 1) {
                    $calc.html(wc_price_rbfw(price) + ' &times; ' + qty + ' = <strong>' + wc_price_rbfw(line_total) + '</strong>').show();
                } else {
                    $calc.hide().empty();
                }
            }
        } else {
            $calc.hide().empty();
        }
    });





    // Show total in an element with id="total_price"
    jQuery('#rbfw_service_price').val(service_price.toFixed(2));

    var resourse_cost = service_price + (parseFloat(jQuery('#rbfw_es_service_price').val()) || 0);

    jQuery('.resource-costing span').text(wc_price_rbfw(resourse_cost));

    var sub_total_price = resourse_cost + parseFloat(jQuery('#rbfw_duration_price').val());

    let rbfw_management_price = 0;
    let quantity = rbfwMdVariationUnits() || parseFloat(jQuery('#rbfw_item_quantity_md').val()) || 1;
    let total_days = parseFloat(jQuery('#rbfw_total_days').val()) || 1;

    jQuery('.rbfw-management-price:checked').each(function() {
        let price_type = jQuery(this).data('price_type');
        let price = parseFloat(jQuery(this).data('price')) || 0;
        let frequency = jQuery(this).data('frequency');

        if (price_type === 'percentage') {
            rbfw_management_price += ((price / 100) * sub_total_price);
        } else {
            if (frequency === 'one-time') {
                rbfw_management_price += price * quantity;
            } else {
                rbfw_management_price += price * quantity * total_days;
            }
        }
    });

    jQuery('#rbfw_management_price').val(rbfw_management_price.toFixed(2));
    jQuery('.management-costing span').text(wc_price_rbfw(rbfw_management_price));


    let rbfw_security_deposit_actual_amount = 0;
    if(jQuery('#rbfw_security_deposit_enable').val() == 'yes'){
        let rbfw_security_deposit_amount  = jQuery('#rbfw_security_deposit_amount').val();
        if (jQuery('#rbfw_security_deposit_type').val() == 'percentage'){
             rbfw_security_deposit_actual_amount = (rbfw_security_deposit_amount / 100) * sub_total_price;
        }else{
            rbfw_security_deposit_actual_amount = (parseFloat(rbfw_security_deposit_amount) || 0) * rbfwMdDepositQuantity();
        }
    }
    var total_price = sub_total_price + rbfw_management_price + parseFloat(rbfw_security_deposit_actual_amount);
    total_price += rbfwSummaryCharges(sub_total_price, jQuery('.rbfw_bikecarmd_price_result'));
    // Tax line (shared helper; refundable deposit excluded from the taxable base).
    total_price += rbfwTaxLine(total_price - parseFloat(rbfw_security_deposit_actual_amount || 0));
    jQuery('.security_deposit span').html(wc_price_rbfw(parseFloat(rbfw_security_deposit_actual_amount)));

    jQuery('.resource-costing.rbfw-cond').show();
    jQuery('.subtotal .price-figure').html(wc_price_rbfw(sub_total_price));
    rbfwMdRenderTotal(total_price);

}


function rbfwGetMultipleItemsPivotBilling(durationType, durationQty) {
    var hourlyToDay = parseFloat(jQuery('#rbfw_mi_hourly_to_half_day_pivot').val()) || 0;
    var dailyToWeekly = parseFloat(jQuery('#rbfw_mi_daily_to_weekly_pivot').val()) || 0;
    var weeklyToMonthly = parseFloat(jQuery('#rbfw_mi_weekly_to_monthly_pivot').val()) || 0;

    var billing = {
        priceType: durationType,
        units: durationQty,
        multiplier: durationQty
    };

    if (durationType === 'weekly' && weeklyToMonthly > 0 && durationQty >= weeklyToMonthly) {
        billing.priceType = 'monthly';
        billing.units = Math.max(1, Math.ceil(durationQty / 4));
        billing.multiplier = billing.units;
    } else if (durationType === 'daily' && dailyToWeekly > 0 && durationQty >= dailyToWeekly) {
        var weeklyUnits = Math.max(1, Math.ceil(durationQty / 7));
        if (weeklyToMonthly > 0 && weeklyUnits >= weeklyToMonthly) {
            billing.priceType = 'monthly';
            billing.units = Math.max(1, Math.ceil(weeklyUnits / 4));
        } else {
            billing.priceType = 'weekly';
            billing.units = weeklyUnits;
        }
        billing.multiplier = billing.units;
    } else if (durationType === 'hourly') {
        if (hourlyToDay > 0 && durationQty >= hourlyToDay) {
            var dailyUnits = Math.max(1, Math.ceil(durationQty / 24));
            if (dailyToWeekly > 0 && dailyUnits >= dailyToWeekly) {
                var hourlyWeeklyUnits = Math.max(1, Math.ceil(dailyUnits / 7));
                if (weeklyToMonthly > 0 && hourlyWeeklyUnits >= weeklyToMonthly) {
                    billing.priceType = 'monthly';
                    billing.units = Math.max(1, Math.ceil(hourlyWeeklyUnits / 4));
                } else {
                    billing.priceType = 'weekly';
                    billing.units = hourlyWeeklyUnits;
                }
            } else {
                billing.priceType = 'daily';
                billing.units = dailyUnits;
            }
            billing.multiplier = billing.units;
        }
    }

    return billing;
}

/**
 * Write the per-item rates returned by the Multiple Items price AJAX (Seasonal
 * Pricing for the chosen pick-up date) onto the quantity inputs and the visible
 * "$x / Day" labels.
 *
 * @param {Object} mi_prices { miKey: { hourly, daily, weekly, monthly } }
 * @return {boolean} True when a rate the form prices with changed.
 */
function rbfwApplyMultipleItemsRates(mi_prices) {
    if (!mi_prices || typeof mi_prices !== 'object') {
        return false;
    }
    var changed = false;
    jQuery('.rbfw_muiti_items_qty').each(function () {
        var $input = jQuery(this);
        var rates = mi_prices[$input.attr('data-mi-key')];
        if (!rates) {
            return;
        }
        ['hourly', 'daily', 'weekly', 'monthly'].forEach(function (type) {
            if (rates[type] === undefined) {
                return;
            }
            var rate = parseFloat(rates[type]) || 0;
            if (Math.abs((parseFloat($input.data('price-' + type)) || 0) - rate) > 0.0001) {
                $input.data('price-' + type, rate).attr('data-price-' + type, rate);
                changed = true;
            }
            jQuery('.rbfw-mi-rate[data-mi-key="' + $input.attr('data-mi-key') + '"][data-type="' + type + '"]').text(wc_price_rbfw(rate));
        });
    });
    return changed;
}

function calculateTotalMultipleItems(only_calculation=false) {

    var durationType = jQuery('#durationType').val();
    var durationQty = parseInt(jQuery('#durationQty').val()) || 1;
    var pivotBilling = rbfwGetMultipleItemsPivotBilling(durationType, durationQty);
    var item_total_price = 0;
    jQuery('.rbfw_muiti_items_qty').each(function () {
        var $qtyInput = jQuery(this);
        var pricePerUnit = parseFloat($qtyInput.data('price-' + pivotBilling.priceType)) || 0;
        var priceMultiplier = pivotBilling.multiplier;
        var quantity = parseInt($qtyInput.val()) || 0;

        if (!pricePerUnit && pivotBilling.priceType !== durationType) {
            pricePerUnit = parseFloat($qtyInput.data('price-' + durationType)) || 0;
            priceMultiplier = durationQty;
        }

        var itemTotal = pricePerUnit * quantity * priceMultiplier;
        $qtyInput
            .closest('.rbfw_qty_input')
            .find('.rbfw_item_peice')
            .val(pricePerUnit.toFixed(2));

        item_total_price += itemTotal;
    });


    if(item_total_price){
        jQuery('button.rbfw_bikecarmd_book_now_btn').attr('disabled',false);
        jQuery('.multi-service-category-section').show();
    }else{
        jQuery('button.rbfw_bikecarmd_book_now_btn').attr('disabled',true);
        jQuery('.multi-service-category-section').hide();
    }


    jQuery('#rbfw_duration_price').val(item_total_price.toFixed(2));

    var sub_total_price = item_total_price + (parseFloat(jQuery('#rbfw_service_category_price').val()) || 0);

    let rbfw_management_price = fee_management(sub_total_price,1,1);

    jQuery('#rbfw_management_price').val(rbfw_management_price.toFixed(2));
    jQuery('.management-costing .price-figure').text(wc_price_rbfw(rbfw_management_price));


    if(only_calculation){

        let rbfw_security_deposit_actual_amount = 0;
        if(jQuery('#rbfw_security_deposit_enable').val() == 'yes'){
            let rbfw_security_deposit_amount  = jQuery('#rbfw_security_deposit_amount').val();
            if (jQuery('#rbfw_security_deposit_type').val() == 'percentage'){
                rbfw_security_deposit_actual_amount = (rbfw_security_deposit_amount / 100) * sub_total_price;
            }else{
                rbfw_security_deposit_actual_amount = (parseFloat(rbfw_security_deposit_amount) || 0) * rbfwMdDepositQuantity();
            }
        }
        // Multiple Items: a fixed discount is per booking (quantity 1), as in the cart.
        var discount_price = rbfwMdDiscount(sub_total_price, 1);
        var total_price = sub_total_price + rbfw_management_price - discount_price + parseFloat(rbfw_security_deposit_actual_amount);
        total_price += rbfwSummaryCharges(sub_total_price, jQuery('.rbfw_bikecarmd_price_result'));
    // Tax line (shared helper; refundable deposit excluded from the taxable base).
    total_price += rbfwTaxLine(total_price - parseFloat(rbfw_security_deposit_actual_amount || 0));

        if(rbfw_security_deposit_actual_amount){
            jQuery('.security_deposit').show();
            jQuery('.security_deposit span').html(wc_price_rbfw(parseFloat(rbfw_security_deposit_actual_amount)));
        }

        jQuery('.subtotal .price-figure').text(wc_price_rbfw(sub_total_price));
        rbfwMdRenderTotal(total_price);
        rbfwMdRenderDiscount(discount_price);


    }else{
        rbfw_multi_items_ajax_price_calculation();
    }
}

/**
 * Refresh calendar to apply enhanced inventory checking after return date selection
 */
function rbfw_refresh_calendar_with_inventory_check() {
    var pickup_date = jQuery('[name="rbfw_pickup_start_date"]').val();
    var return_date = jQuery('[name="rbfw_pickup_end_date"]').val();

    if (!pickup_date || !return_date) {
        return;
    }

    window.requestAnimationFrame(rbfwMdRefreshShownCalendar);
}

/**
 * Repaint only the date picker whose popup is open. jQuery UI draws every picker
 * into one shared popup, so refreshing a closed picker painted its days (and its
 * click handler) over the open one: the pick-up calendar then showed the return
 * calendar's "Sold Out" days once a pick-up date was set. A closed picker re-runs
 * beforeShowDay when it opens, so it needs no refresh.
 */
function rbfwMdRefreshShownCalendar() {
    var dp = jQuery.datepicker;
    if (dp && dp._datepickerShowing && dp._lastInput) {
        jQuery(dp._lastInput).datepicker('refresh');
    }
}

/**
 * Enhanced beforeShowDay callback for pickup date - just use normal logic
 */
function rbfw_enhanced_pickup_beforeShowDay(date) {
    // Disable sold-out dates fetched via loadDisabledDates
    const y = date.getFullYear();
    const m = ('0' + (date.getMonth() + 1)).slice(-2);
    const d = ('0' + date.getDate()).slice(-2);
    const isoDate = `${y}-${m}-${d}`;

    if (disabledDates.indexOf(isoDate) !== -1) {
        var soldOutLabel = (typeof rbfw_translation !== 'undefined' && rbfw_translation.sold_out) ? rbfw_translation.sold_out : 'Sold Out';
        return [false, 'rbfw-disabled-date', soldOutLabel];
    }

    // Otherwise, use normal inventory checking
    return rbfw_off_day_dates(date, 'md', rbfw_today_booking_enable(), false);
}

/**
 * beforeShowDay for RETURN calendars. On top of the pickup checks, enforces
 * rule 3 of the off-day blocking feature: when the item's toggle is enabled,
 * a return date whose pickup→return range would contain an off day (weekly
 * off day or off date range) is disabled, so bookings can never span one.
 *
 * @param {Date}   date       Candidate return date.
 * @param {string} pickup_iso Selected pickup date (YYYY-MM-DD). Defaults to
 *                            the booking form's rbfw_pickup_start_date.
 */
function rbfw_enhanced_dropoff_beforeShowDay(date, pickup_iso) {
    var base = rbfw_enhanced_pickup_beforeShowDay(date);
    if (Array.isArray(base) && !base[0]) {
        return base;
    }

    if (pickup_iso === undefined) {
        pickup_iso = jQuery('input[name="rbfw_pickup_start_date"]').val();
    }

    // Time-slot items: a stay from the pick-up to the start of this day already
    // overlaps a period with no unit left, so no return time on it can be booked.
    if (rbfwMdBooked.loaded && pickup_iso) {
        var ret_iso = date.getFullYear() + '-' + ('0' + (date.getMonth() + 1)).slice(-2) + '-' + ('0' + date.getDate()).slice(-2);
        if (ret_iso > pickup_iso) {
            // Without a pick-up time yet, assume the latest one: only block what is blocked anyway.
            var from = rbfwMdMinuteKey(pickup_iso, jQuery('#pickup_time').val() || '23:59');
            var to = rbfwMdMinuteKey(ret_iso, '00:00');
            if (from !== null && to !== null && rbfwMdRangeSoldOut(from, to)) {
                return [false, 'rbfw-disabled-date', rbfwMdSoldOutLabel()];
            }
        }
    }

    if (rbfw_offday_blocking_enabled()) {
        if (pickup_iso && rbfw_range_contains_off_day(pickup_iso, date)) {
            var offLabel = (typeof rbfw_translation !== 'undefined' && rbfw_translation.off_label) ? rbfw_translation.off_label : 'Off';
            return [false, 'notav', offLabel];
        }
    }

    return base;
}



/* ── Booked times on the Multiple Day time pickers ─────────────────────────────
 * The pick-up and return time lists come from the schedule only, so a time inside a
 * booking that holds the last unit was still offered and the customer learned it from
 * "No Items Available" after picking both dates and times. The item's booked periods
 * (rbfw_md_booked_windows, built by the same rules as the availability check) let the
 * pickers grey those times out up front. Same overlap rule as the server: a period
 * touching the requested range at its first or last minute counts.
 */
var rbfwMdBooked = { loaded: false, stock: 0, windows: [] };

function rbfwMdSoldOutLabel() {
    return (typeof rbfw_translation !== 'undefined' && rbfw_translation.sold_out) ? rbfw_translation.sold_out : 'Sold Out';
}

// Minutes since the epoch for a local date + time, compared in UTC so the
// visitor's own timezone cannot shift it. Time may be "14:30" or "2:30 PM".
function rbfwMdMinuteKey(ymd, time) {
    var d = String(ymd || '').split('-');
    var t = (typeof rbfwParseTimeParts === 'function') ? rbfwParseTimeParts(time || '00:00') : null;
    if (d.length !== 3 || !t) {
        return null;
    }
    var ms = Date.UTC(parseInt(d[0], 10), parseInt(d[1], 10) - 1, parseInt(d[2], 10), t.hours, t.minutes);
    return isNaN(ms) ? null : ms / 60000;
}

// True when the units booked over [from, to] (minute keys) leave none to rent.
function rbfwMdRangeSoldOut(from, to) {
    if (!rbfwMdBooked.loaded || rbfwMdBooked.stock <= 0) {
        return false;
    }
    // Units out at the busiest moment of [from, to], not every booking touching it added
    // up: three one-unit bookings on different days still leave a 3-unit item a unit for
    // the whole stretch. The count can only rise where a booking starts, so the range
    // start and those minutes cover it. Same rule as rbfw_overlap_peak_qty() on the server.
    var live = rbfwMdBooked.windows.filter(function (w) {
        return w.start <= to && from <= w.end;
    });
    var peak = 0;
    [from].concat(live.map(function (w) { return w.start; })).forEach(function (t) {
        if (t < from || t > to) {
            return;
        }
        var booked = 0;
        live.forEach(function (w) {
            if (w.start <= t && t <= w.end) {
                booked += w.qty;
            }
        });
        peak = Math.max(peak, booked);
    });
    return peak >= rbfwMdBooked.stock;
}

function rbfwMdLoadBookedWindows(done) {
    var postId = jQuery('#rbfw_post_id').val();
    if (jQuery('#rbfw_enable_time_slot').val() !== 'yes' || !postId || typeof rbfw_ajax_front === 'undefined') {
        return;
    }
    jQuery.ajax({
        type: 'POST',
        dataType: 'json',
        url: rbfw_ajax_front.rbfw_ajaxurl,
        data: {
            action: 'rbfw_md_booked_windows',
            post_id: postId,
            nonce: rbfw_ajax_front.nonce_bikecarmd_ajax_price_calculation
        }
    }).done(function (response) {
        if (!response || !response.success || !response.data) {
            return;
        }
        rbfwMdBooked.stock = parseInt(response.data.stock, 10) || 0;
        rbfwMdBooked.windows = (response.data.windows || []).map(function (w) {
            var s = String(w.start).split(' '), e = String(w.end).split(' ');
            return { start: rbfwMdMinuteKey(s[0], s[1]), end: rbfwMdMinuteKey(e[0], e[1]), qty: parseInt(w.qty, 10) || 0 };
        }).filter(function (w) {
            return w.start !== null && w.end !== null && w.qty > 0;
        });
        rbfwMdBooked.loaded = true;
        if (typeof done === 'function') {
            done();
        }
    });
}

/**
 * Disable the times in #pickup_time / #dropoff_time that the availability check would
 * refuse, labelled "Sold Out". Re-runnable: it first undoes its own previous marks, and
 * never touches times getAvailableTimes() disabled as past / inside the buffer.
 *
 * @param {string} which 'pickup' or 'dropoff'.
 */
function rbfwMdApplyBookedTimes(which) {
    var select = document.getElementById(which === 'dropoff' ? 'dropoff_time' : 'pickup_time');
    if (!select || select.tagName !== 'SELECT' || !rbfwMdBooked.loaded) {
        return;
    }
    var pickupYmd = jQuery('input[name="rbfw_pickup_start_date"]').val();
    var ymd = (which === 'dropoff') ? jQuery('input[name="rbfw_pickup_end_date"]').val() : pickupYmd;
    var from = null;
    if (which === 'dropoff') {
        // No pick-up time yet: assume the latest, so only certain conflicts are shown.
        from = rbfwMdMinuteKey(pickupYmd, jQuery('#pickup_time').val() || '23:59');
        if (from === null) {
            return;
        }
    }
    var label = rbfwMdSoldOutLabel();
    var clearSelection = false;

    Array.prototype.forEach.call(select.options, function (opt) {
        if (!opt.value) {
            return;
        }
        if (opt.getAttribute('data-rbfw-booked') === '1') {
            opt.textContent = opt.getAttribute('data-rbfw-label');
            opt.removeAttribute('data-rbfw-booked');
            opt.removeAttribute('data-rbfw-label');
            opt.disabled = false;
            opt.title = '';
        }
        if (opt.getAttribute('data-rbfw-time-blocked') === '1') {
            return; // past / buffer time: getAvailableTimes() owns it
        }
        var at = rbfwMdMinuteKey(ymd, opt.value);
        if (at === null) {
            return;
        }
        var soldOut;
        if (which === 'dropoff') {
            if (at <= from) {
                return; // return before pick-up is refused elsewhere
            }
            soldOut = rbfwMdRangeSoldOut(from, at);
        } else {
            soldOut = rbfwMdRangeSoldOut(at, at);
        }
        if (soldOut) {
            opt.setAttribute('data-rbfw-booked', '1');
            opt.setAttribute('data-rbfw-label', opt.textContent);
            opt.textContent = opt.textContent + ' (' + label + ')';
            opt.disabled = true;
            opt.title = label;
            if (opt.selected) {
                clearSelection = true;
            }
        }
    });

    if (clearSelection) {
        jQuery(select).val('').trigger('change');
    }
}

// Only repaint the return calendar while it is the one open: jQuery UI shares one popup
// between pickers, and a closed one re-runs beforeShowDay when it next opens anyway.
function rbfwMdRefreshReturnCalendar() {
    var dp = jQuery.datepicker;
    if (!dp || !dp._datepickerShowing || !dp._lastInput || !jQuery(dp._lastInput).hasClass('dropoff_date')) {
        return;
    }
    jQuery(dp._lastInput).datepicker('refresh');
}

// A different pick-up time moves where a return can still fit.
jQuery('body').on('change', '#pickup_time', function () {
    if (!rbfwMdBooked.loaded) {
        return;
    }
    rbfwMdApplyBookedTimes('dropoff');
    rbfwMdRefreshReturnCalendar();
});

function rbfw_bikecarmd_ajax_price_calculation(stock_no_effect){

    if (!rbfwCanRunMdPriceCalculation()) {
        return false;
    }

    let post_id = jQuery('[data-service-id]').data('service-id');
    let date_format = jQuery('#wp_date_format').val();
    let pickup_date = rbfwGetMdHiddenPickupDate();
    let dropoff_date = rbfwGetMdHiddenDropoffDate();
    let rbfw_available_time = jQuery('#rbfw_available_time').val();
    let pickup_time = jQuery('.pickup_time').val() || '';
    let dropoff_time = jQuery('.dropoff_time').val() || '';

    let item_quantity = jQuery('#rbfw_item_quantity_md').find(':selected').val();
    let rbfw_enable_variations = jQuery('#rbfw_enable_variations').val();



    var rbfw_input_stock_quantity = jQuery('#rbfw_input_stock_quantity').val();

    if(typeof item_quantity === "undefined"){
        item_quantity = jQuery("[name='rbfw_item_quantity']").val();
    }

    // Variation steppers are the quantity when the item bills its base price per unit.
    let rbfw_variation_units = rbfwMdVariationUnits();
    if (rbfw_variation_units > 0) {
        item_quantity = rbfw_variation_units;
    }

    let rbfw_service_price = jQuery('#rbfw_service_price').val();
    let rbfw_es_service_price = jQuery('#rbfw_es_service_price').val();

    let rbfw_management_price = jQuery('#rbfw_management_price').val();

    let rbfw_enable_time_slot = jQuery('#rbfw_enable_time_slot').val();

    if(pickup_date == '' || dropoff_date == ''){
        return false;
    }

    // Collect per-value variation quantities so the live MD total includes the
    // per-unit surcharge in subtotal, management fees and total.
    var rbfw_variation_qty = {};
    jQuery('.rbfw-variation-qty-input').each(function () {
        var $input = jQuery(this);
        var fieldId = $input.attr('data-field-id');
        var valueName = $input.attr('data-value');
        var qty = parseInt($input.val(), 10) || 0;
        if (fieldId && valueName && qty > 0) {
            if (!rbfw_variation_qty[fieldId]) rbfw_variation_qty[fieldId] = {};
            rbfw_variation_qty[fieldId][valueName] = qty;
        }
    });

    var requestKey = [
        post_id, pickup_date, dropoff_date, pickup_time, dropoff_time,
        item_quantity, rbfw_service_price, rbfw_es_service_price, rbfw_management_price,
        JSON.stringify(rbfw_variation_qty)
    ].join('|');

    if (requestKey === rbfwMdPriceCalcLastKey && rbfwMdPriceCalcXhr && rbfwMdPriceCalcXhr.readyState !== 4) {
        return false;
    }

    if (rbfwMdPriceCalcXhr && rbfwMdPriceCalcXhr.readyState !== 4) {
        rbfwMdPriceCalcXhr.abort();
    }

    rbfwMdPriceCalcLastKey = requestKey;

    rbfwMdPriceCalcXhr = jQuery.ajax({
        type: 'POST',
        dataType: 'json',
        url: rbfw_ajax_front.rbfw_ajaxurl,
        data: {
            'action' : 'rbfw_bikecarmd_ajax_price_calculation',
            'post_id': post_id,
            'date_format': date_format,
            'pickup_date': pickup_date,
            'pickup_time': pickup_time,
            'dropoff_date': dropoff_date,
            'dropoff_time': dropoff_time,
            'item_quantity': item_quantity,
            'rbfw_service_price': rbfw_service_price,
            'rbfw_enable_variations': rbfw_enable_variations,
            'rbfw_es_service_price': rbfw_es_service_price,
            'rbfw_management_price': rbfw_management_price,
            'rbfw_available_time': rbfw_available_time,
            'rbfw_enable_time_slot': rbfw_enable_time_slot,
            'rbfw_variation_qty': rbfw_variation_qty,
            'nonce' : rbfw_ajax_front.nonce_bikecarmd_ajax_price_calculation
        },
        beforeSend: function() {
            rbfwResetMdPostCalcSections();
            var $wrapper = jQuery('.rbfw_bike_car_md_item_wrapper');
            $wrapper.addClass('rbfw_loader_in');
            if (!$wrapper.children('i.fa-spinner').length) {
                $wrapper.append('<i class="fas fa-spinner fa-spin"></i>');
            }
        },
        success: function (response) {
            var $wrapper = jQuery('.rbfw_bike_car_md_item_wrapper');
            $wrapper.removeClass('rbfw_loader_in');
            $wrapper.children('i.fa-spinner').remove();

            jQuery('[name="total_days"]').val(response.total_days);

            let rbfw_variation_price = parseFloat(response.variation_price) || 0;

            let rbfw_management_price = 0;
            jQuery('.rbfw-management-price:checked').each(function() {
                let price_type = jQuery(this).data('price_type');
                let price = parseFloat(jQuery(this).data('price')) || 0;
                if(price_type == 'percentage'){
                    let sub_total_price = response.duration_price_number + response.service_cost + rbfw_variation_price;
                    rbfw_management_price += ( price/100 ) * sub_total_price;
                }else{
                    let frequency = jQuery(this).data('frequency');
                    if(frequency == 'one-time' ){
                        rbfw_management_price += price * response.ticket_item_quantity;
                    }else{
                        rbfw_management_price += price * response.ticket_item_quantity * response.total_days
                    }
                }
            });


            jQuery('.resource-costing .price-figure').html(response.service_cost_html);

            jQuery('.management-costing .price-figure').text( wc_price_rbfw(rbfw_management_price));

            if (rbfw_variation_price > 0) {
                jQuery('.variation-costing').show();
                jQuery('.variation-costing .price-figure').text(wc_price_rbfw(rbfw_variation_price));
            } else {
                jQuery('.variation-costing').hide();
            }
            // Short "how this was worked out" notes beside the Variations / Duration rows.
            jQuery('.variation-costing .rbfw-variation-note').text(response.variation_note || '');
            jQuery('.duration-costing .rbfw-duration-note').text(response.duration_note || '');

            jQuery('.subtotal .price-figure').html(response.sub_total_price_html);

            jQuery('.rbfw_pricing_applied').hide();

            if(response.pricing_applied != 'No'){
                jQuery('.rbfw_pricing_applied.'+response.pricing_applied).show();
            }


            if(response.discount){
                jQuery('.discount').show();
                jQuery('.discount span').html(response.discount_html);
                jQuery('.discount .rbfw-discount-note').text(response.discount_note || '');
                jQuery('.discount').show();
            }else{
                jQuery('.discount .rbfw-discount-note').text('');
                jQuery('.discount').hide();
            }

            if(response.security_deposit_amount){
                jQuery('.security_deposit').show();
                jQuery('.security_deposit span').html(response.security_deposit_desc);
            }else{
                jQuery('.security_deposit').hide();
            }

            let rbfw_rental_subtotal = (parseFloat(response.duration_price_number) || 0) + (parseFloat(response.service_cost) || 0) + rbfw_variation_price;
            rbfwMdRenderTotal(rbfw_management_price + response.total_price + rbfwSummaryCharges(rbfw_rental_subtotal, jQuery('.rbfw_bikecarmd_price_result')));
            rbfwApplyMdDurationCostingResponse(response, $wrapper);
            jQuery('#rbfw_duration_price').val(response.duration_price);

            jQuery('#rbfw_discount_number').val(response.discount_number);
            jQuery('#rbfw_discount_type').val(response.discount_type);


            var max_qty_data = response.max_available_qty || {};
            var remaining_stock = max_qty_data.remaining_stock !== undefined ? max_qty_data.remaining_stock : 0;
            var ticket_item_quantity =  response.ticket_item_quantity;

            var  quantity_options = '';
            for (let i = 0; i <= remaining_stock; i++) {
                var selected = '';
                if(ticket_item_quantity == i){
                    var selected = 'selected';
                }
                if(i==0){
                    quantity_options += "<option "+selected+" value="+i+">Choose number of quantity</option>";
                }else{
                    quantity_options += "<option "+selected+" value="+i+">"+i+"</option>";
                }
            }

            jQuery('#rbfw_item_quantity_md').html(quantity_options);

            // On a "Quantity first" item the standalone Quantity dropdown stays
            // visible with variations present: it is the gate the variation steppers
            // are capped against (see rbfwVariationGroupCap() in rbfw_script.js). On a
            // "Pick variations" item the steppers set the quantity and it stays hidden.
            rbfwMdToggleQuantityRow();
            jQuery('.multi-service-category-section').show();
            jQuery('.rbfw-variations-content-wrapper').show();
            jQuery('.rbfw_resourse_md').show();
            jQuery('.rbfw_bikecarmd_price_result').show();
            $wrapper.find('.rbfw_reg_form_rb').show();

            /*multiple service price day wise*/
            var service_stock = max_qty_data.service_stock || [];
            jQuery(".service-price-item").each(function(index, value) {
                var svc_stock = service_stock[index];
                if(rbfwIsSoldOut(svc_stock)){
                    jQuery(this).find(".rbfw-sold-out").show().addClass("rbfw_sold_out");
                    jQuery(this).find(".rbfw-checkbox").hide();
                    jQuery(this).find(".rbfw_service_price_data").data('quantity',0);
                }else{
                    jQuery(this).find(".rbfw-sold-out").hide().removeClass("rbfw_sold_out");
                    jQuery(this).find(".rbfw-checkbox").show();
                }
                rbfwApplyStockMax(jQuery(this).find(".rbfw_service_info_stock"), svc_stock);

                /* Untracked services have no figure to count down, so leave the
                   counter blank rather than rendering "(null)". Visibility of the
                   surrounding .available-stock label stays with
                   rbfw_service_price_calculation(), which owns it. */
                jQuery(this).find(".remaining_stock").text(rbfwHasStock(svc_stock) ? '('+svc_stock+')' : '');
            });

            /*extra service */

            /* Keyed by the row's index in rbfw_extra_service_data. Rows carry it as
               data-es-key because the form skips unnamed rows, so DOM position
               alone can point a row at another service's stock. */
            var extra_service_instock = max_qty_data.extra_service_instock || [];
            var rbfwEsKey = function(el, index) {
                var key = jQuery(el).data('es-key');
                return (key === undefined || key === '') ? index : key;
            };
            jQuery(".rbfw_bikecarmd_es_qty").each(function(index, value) {
                rbfwApplyStockMax(jQuery(this), extra_service_instock[rbfwEsKey(this, index)]);
            });
            jQuery(".es_stock").each(function(index, value) {
                var stock = extra_service_instock[rbfwEsKey(this, index)];
                jQuery(this).text(rbfwHasStock(stock) ? stock : '');
            });
            jQuery(".rbfw_bikecarmd_es_hidden_input_box").each(function(index, value) {
                if(rbfwIsSoldOut(extra_service_instock[rbfwEsKey(this, index)])){
                    jQuery(this).find(".rbfw-sold-out").show().addClass("rbfw_sold_out");
                    jQuery(this).find(".rbfw-checkbox").hide();
                }else{
                    jQuery(this).find(".rbfw-sold-out").hide().removeClass("rbfw_sold_out");
                    jQuery(this).find(".rbfw-checkbox").show();
                }
            });


            var variant_instock = max_qty_data.variant_instock || [];
            if(rbfw_enable_variations == 'yes'){
                // Per-value quantity steppers: refresh each input's max/disabled state from
                // the server-returned per-variant stock and keep the Book Now button in sync.
                jQuery('.rbfw-variation-qty-input').each(function(index) {
                    var $input = jQuery(this);
                    var stock = variant_instock[index];
                    if (typeof stock !== 'undefined' && stock !== '') {
                        $input.attr('max', stock);
                        if (stock <= 0) {
                            $input.prop('disabled', true).val(0);
                        } else {
                            $input.prop('disabled', false);
                        }
                    }
                });
                if (typeof window.rbfwSyncStepperButtons === 'function') {
                    window.rbfwSyncStepperButtons(document);
                }

                // An item can have MULTIPLE independent variation groups (e.g. a
                // dress with separate "Color" and "Size" groups — each rendered as
                // its own .rbfw-variation-group, inc/rbfw_inventory_functions.php).
                // Each group re-describes the SAME N physical units, so their sums
                // must be checked for agreement, never added together — 2 dresses
                // is "Red x2" for Color AND, independently, "Small x2" for Size,
                // never 4. Legacy single-group items (no .rbfw-variation-group
                // wrapper) fall back to one pool, unchanged from before.
                var rbfwMdGroupWraps = jQuery('.rbfw-variation-group');
                var rbfwMdGroupSums = [];
                if (rbfwMdGroupWraps.length) {
                    rbfwMdGroupWraps.each(function () {
                        var groupSum = 0;
                        jQuery(this).find('.rbfw-variation-qty-input').each(function () {
                            groupSum += parseInt(jQuery(this).val(), 10) || 0;
                        });
                        rbfwMdGroupSums.push(groupSum);
                    });
                } else {
                    var legacySum = 0;
                    jQuery('.rbfw-variation-qty-input').each(function () {
                        legacySum += parseInt(jQuery(this).val(), 10) || 0;
                    });
                    rbfwMdGroupSums.push(legacySum);
                }
                var totalVariationQty = rbfwMdGroupSums.length ? rbfwMdGroupSums[0] : 0;
                var rbfwMdGroupsAgree = rbfwMdGroupSums.every(function (s) { return s === totalVariationQty; });

                // A standalone Quantity selector (when present) now gates the
                // steppers — see rbfwVariationGroupCap() in rbfw_script.js — so
                // "ready to book" means every unit of it has been assigned a
                // variant in EVERY independent group, not merely totalVariationQty
                // > 0 summed across all of them.
                var $mdQty = jQuery('#rbfw_item_quantity_md');
                var mdQtyCap = rbfwMdQuantityGatesVariations() ? (parseInt($mdQty.val(), 10) || 0) : null;
                var variationsReady = (mdQtyCap !== null)
                    ? (mdQtyCap > 0 && rbfwMdGroupsAgree && totalVariationQty === mdQtyCap)
                    : (totalVariationQty > 0 && rbfwMdGroupsAgree);

                jQuery('.rbfw_nia_notice').remove();
                if (variationsReady) {
                    jQuery('button.rbfw_bikecarmd_book_now_btn').attr('disabled', false).removeClass('rbfw_disabled_button');
                } else {
                    jQuery('button.rbfw_bikecarmd_book_now_btn').attr('disabled', true).addClass('rbfw_disabled_button');
                }
            }else{

                if((rbfw_input_stock_quantity == 'no_has_value')) {
                    jQuery('.rbfw_nia_notice').remove();
                    jQuery('button.rbfw_bikecarmd_book_now_btn').attr('disabled',false);
                }else{
                    if((remaining_stock <= 0)) {
                        jQuery('.rbfw_nia_notice').remove();
                        jQuery('<div class="rbfw_nia_notice mps_alert_warning">' + rbfw_translation.no_items_available + '</div>').insertBefore(' button.rbfw_bikecarmd_book_now_btn');
                        jQuery('button.rbfw_bikecarmd_book_now_btn').attr('disabled',true);
                    } else {
                        jQuery('.rbfw_nia_notice').remove();
                        jQuery('button.rbfw_bikecarmd_book_now_btn').attr('disabled',false);
                    }
                }
            }

        },
        error : function(xhr){
            if (xhr && xhr.statusText === 'abort') {
                return;
            }
            var $wrapper = jQuery('.rbfw_bike_car_md_item_wrapper');
            $wrapper.removeClass('rbfw_loader_in');
            $wrapper.children('i.fa-spinner').remove();
            // Dates the server refused, e.g. a booking period over the limit.
            var data = xhr && xhr.responseJSON ? xhr.responseJSON.data : null;
            if (data && data.message) {
                jQuery('.rbfw_nia_notice').remove();
                jQuery('<div class="rbfw_nia_notice mps_alert_warning"></div>').text(data.message).insertBefore('button.rbfw_bikecarmd_book_now_btn');
                jQuery('button.rbfw_bikecarmd_book_now_btn').attr('disabled', true);
            }
        }
    });
}


function rbfw_service_price_calculation(total_days){
    jQuery(".rbfw_service_price_data").val(0);
    jQuery('.rbfw_service_quantity').css( "display", "none" );
    jQuery('.available-stock').css('display','none');
    var total = 0;
    jQuery(".rbfw_service_price_data:checked").each(function() {
        var item_no = jQuery(this).data('item');
        jQuery(this).val(1);
        var service_price_type =  jQuery(this).data('service_price_type');
        var service_quantity = jQuery(this).data('quantity');
        var rbfw_enable_md_type_item_qty = jQuery(this).data('rbfw_enable_md_type_item_qty');
        if(rbfw_enable_md_type_item_qty=='yes'){
            jQuery('.item_'+item_no).removeAttr('style');
            jQuery('.available-stock'+'.item_'+item_no).css('display','block');
        }
        if(service_price_type=='day_wise'){
            total +=  jQuery(this).data('price')*service_quantity*total_days;
        }else{
            total +=  jQuery(this).data('price')*service_quantity;
        }
    });
    jQuery('#rbfw_service_price').val(total);
    rbfwScheduleMdPriceCalculation();
}

/** Last total rendered, before delivery — see rbfw_price_calculation_md(). */
var rbfwMdTotalWithoutDelivery = null;

/**
 * The booking summary's Price row for every multi-day / multiple-items flow.
 *
 * Five different functions in this file compute a total (the two AJAX responses, the
 * resource, service and fee recalculations). Each one used to write `.total .price-figure`
 * itself, which is why Delivery & Collection never reached the multi-day total: there was
 * no single place to add it, and no way for the delivery block to ask for a repaint.
 *
 * Callers keep owning the rental arithmetic and pass the total WITHOUT delivery; the
 * delivery legs are folded in here and the base is remembered so that ticking delivery can
 * repaint the row without re-running a price calculation the choice cannot affect.
 *
 * Display only. rbfw_apply_delivery_charge() re-prices both legs server-side from the band
 * table at add-to-cart, so nothing here decides what the customer is charged.
 *
 * @param {number} total_price Total before delivery and collection.
 * @return {void}
 */
function rbfwMdRenderTotal(total_price) {
    rbfwMdTotalWithoutDelivery = parseFloat(total_price) || 0;

    var rbfw_delivery_price = parseFloat(window.rbfwDeliveryTotal) || 0;

    jQuery('.total .price-figure').html(wc_price_rbfw(rbfwMdTotalWithoutDelivery + rbfw_delivery_price));

    /* Delivery and collection are billed as two legs and may be priced by different band
       tables, so the summary lists them separately rather than as one merged figure. */
    if (typeof window.rbfwRenderDeliveryLines === 'function') {
        window.rbfwRenderDeliveryLines();
    }
}

/**
 * Repaint the multi-day total after a Delivery & Collection change.
 *
 * The delivery choice changes nothing about the rental itself, so this deliberately does
 * NOT re-run a price calculation — it re-renders the last total with the new delivery
 * figure. rbfw_delivery.js looks this up by name; without it that script fell through to
 * rbfw_price_calculation_sd(), which is always defined (md_script and sd_script are
 * enqueued together) and rebuilt the summary from the single-day fields alone, wiping the
 * whole duration cost out of a multi-day total.
 *
 * @return {void}
 */
window.rbfw_price_calculation_md = function () {
    if (rbfwMdTotalWithoutDelivery === null) {
        // Nothing priced yet (no dates chosen). Still show whichever legs were ticked.
        if (typeof window.rbfwRenderDeliveryLines === 'function') {
            window.rbfwRenderDeliveryLines();
        }
        return;
    }
    rbfwMdRenderTotal(rbfwMdTotalWithoutDelivery);
};

/**
 * Add-on charges for the booking summary — one hook shared by every booking type.
 *
 * Each pricing script owns its total and rebuilds it from scratch on every date, quantity
 * or add-on change, so an add-on cannot patch the rendered total afterwards: the next
 * repaint would wipe it. Instead the scripts call this while they build the total. An
 * add-on listens for 'rbfw_summary_charges', adds its amount to `charges.amount` and keeps
 * its own line inside `charges.$summary` up to date (PRO's last-minute fee does this).
 * The result goes into the taxable base, like the management fees.
 *
 * Display only: an add-on charges what it works out again on the server.
 *
 * @param {number} rental_subtotal The Subtotal row: rental + services + variations, before fees, discount and deposit.
 * @param {jQuery} $summary        The summary box being repainted.
 * @return {number} Amount to ADD to the total; 0 when no add-on charges anything.
 */
function rbfwSummaryCharges(rental_subtotal, $summary) {
    var charges = {
        subtotal: parseFloat(rental_subtotal) || 0,
        $summary: ($summary && $summary.length) ? $summary : jQuery(),
        amount: 0
    };
    jQuery(document.body).trigger('rbfw_summary_charges', [charges]);
    return parseFloat(charges.amount) || 0;
}

/**
 * The booking summary's Tax line — one implementation shared by every booking type.
 *
 * Rate and inclusive/exclusive flag come from hidden inputs printed by
 * rbfw_tax_summary_row() out of the item's own tax settings, so the item page always
 * agrees with what WooCommerce charges at checkout:
 *   prices INCLUSIVE -> break out the tax already inside the figure; total unchanged (returns 0)
 *   prices EXCLUSIVE -> tax goes on top; returns the amount the caller must add
 * When the item is not taxable the row is never printed and this is a no-op returning 0.
 *
 * @param {number} taxable_base Amount the tax applies to (refundable deposits excluded).
 * @return {number} Amount to ADD to the total.
 */
function rbfwTaxLine(taxable_base) {
    var $row = jQuery('.tax-costing');
    var rate = parseFloat(jQuery('#rbfw_tax_rate').val()) || 0;
    if (rate <= 0 || !$row.length) {
        $row.hide();
        return 0;
    }

    var base     = parseFloat(taxable_base) || 0;
    var included = jQuery('#rbfw_tax_included').val() === 'yes';
    var tax      = included ? base - (base / (1 + (rate / 100))) : base * (rate / 100);

    $row.show().find('span').text(wc_price_rbfw(tax));

    return included ? 0 : tax;
}

function wc_price_rbfw(price) {
    /**
     * FIX: Normalize shared frontend price values before calling toFixed.
     * AUTHOR: shahnur alam
     * ISSUE: #RBFW-JS-001
     * SOLVED: 2026-05-14
     * CONTEXT: Some pricing flows pass string values from data attributes, so the
     * shared formatter must coerce them safely instead of crashing.
     */
    const safePrice = Number.isFinite(Number(price)) ? Number(price) : 0;
    const safeDecimals = Number.isInteger(Number(rbfw_js_variables.price_decimals)) ? Number(rbfw_js_variables.price_decimals) : 2;
    if(rbfw_js_variables.currency_format=='left'){
        return rbfw_js_variables.currency + safePrice.toFixed(safeDecimals)
    }else{
        return safePrice.toFixed(safeDecimals) + rbfw_js_variables.currency;
    }
}

function loadDisabledDates(post_id, year, month) {
    jQuery.ajax({
        url: rbfw_ajax_front.rbfw_ajaxurl,
        type: 'POST',
        dataType: 'json',
        data: {
            'action' : 'rbfw_day_wise_sold_out_check',
            'post_id': post_id,
            'year': year,
            'month': month,
            'nonce' : rbfw_ajax_front.nonce_bikecarmd_ajax_price_calculation
        },

        beforeSend: function() {
            jQuery('.ui-datepicker').addClass('rbfw_loader_in');
            jQuery('.ui-datepicker').append('<i class="fas fa-spinner fa-spin"></i>');
        },

        success: function (response) {
            // Example response: ["2026-01-05","2026-01-10"]

            jQuery('.ui-datepicker').removeClass('rbfw_loader_in');
            jQuery('.ui-datepicker i.fa-spinner').remove();


            disabledDates = Array.isArray(response) ? response : [];

            // Refresh datepicker
            rbfwMdRefreshShownCalendar();
        },
        error: function () {
            jQuery('.ui-datepicker').removeClass('rbfw_loader_in');
            jQuery('.ui-datepicker i.fa-spinner').remove();
            console.error("Failed to load disabled dates");
        }
    });
}

/**
 * #pickup_time (Multiple Items' own Pickup Time select) is normally
 * populated by getAvailableTimes(), but that's only ever called from the
 * .pickup_date datepicker's onSelect callback -- so whenever a pickup date
 * is already set without the customer having clicked the calendar (a
 * server-rendered default, or one carried over from search), the select
 * stays on its placeholder with no time options at all. Called from
 * rbfwMIAutoSelectNextAvailableDate() below, both for a date that was
 * already set on load and for one this script just auto-picked.
 */
function rbfwMiPopulatePickupTimeForDate(iso) {
    if (jQuery('#rbfw_enable_time_slot').val() !== 'yes' || !document.getElementById('pickup_time')) {
        return;
    }
    var particularsData = jQuery('#rbfw_particulars_data').val();
    var availableTime = jQuery('#rdfw_available_time').val();
    getAvailableTimes(particularsData, iso, availableTime, 'pickup_time');
}

/**
 * Auto-select the next available pickup date for the multiple_items form.
 * Checks off-days, off-date-ranges, and sold-out dates (disabledDates).
 * Populates both the visible text input and the hidden Y-m-d input,
 * then fires the change event so the duration / price calculation kicks in.
 */
function rbfwMIAutoSelectNextAvailableDate() {
    if (jQuery('#rbfw_rent_type').val() !== 'multiple_items') return;

    var existingIso = jQuery('#hidden_pickup_date').val();
    if (existingIso) {
        // A default pickup date was already set some other way (a server-
        // rendered default, or one carried over from search) before this
        // function ever ran -- the hidden Y-m-d field has it, but nothing
        // had filled in the visible, readonly text input to match, so the
        // field looked empty even though a date really was selected.
        if (!jQuery('#pickup_date').val()) {
            var existingParts = existingIso.split('-');
            var existingDate = new Date(parseInt(existingParts[0], 10), parseInt(existingParts[1], 10) - 1, parseInt(existingParts[2], 10));
            var existingDisplay = (typeof js_date_format !== 'undefined' && jQuery.datepicker)
                ? jQuery.datepicker.formatDate(js_date_format, existingDate)
                : (existingParts[1] + '/' + existingParts[2] + '/' + existingParts[0]);
            jQuery('#pickup_date').val(existingDisplay);
        }
        rbfwMiPopulatePickupTimeForDate(existingIso);
        return; // the date itself is already set -- nothing else to pick
    }

    var today_enable = rbfw_today_booking_enable();
    var buffer_time  = parseInt(jQuery('#rbfw_buffer_time').val()) || 0;
    var weekdays     = ['sunday','monday','tuesday','wednesday','thursday','friday','saturday'];
    var off_days            = [];
    var offday_range        = [];
    var global_offday_range = [];

    try { off_days     = JSON.parse(jQuery('#rbfw_off_days').val())    || []; } catch(e) {}
    try { offday_range = JSON.parse(jQuery('#rbfw_offday_range').val()) || []; } catch(e) {}
    try { global_offday_range = JSON.parse(jQuery('#rbfw_global_offday_range').val()) || []; } catch(e) {}

    // Determine the earliest bookable day
    var candidate = rbfw_site_now();
    if (buffer_time) {
        candidate.setHours(candidate.getHours() + buffer_time);
    }
    if (today_enable !== 'yes') {
        candidate.setDate(candidate.getDate() + 1);
    }
    candidate.setHours(0, 0, 0, 0);

    // Walk forward up to 90 days to find the first available date
    for (var i = 0; i < 90; i++) {
        var d   = ('0' + candidate.getDate()).slice(-2);
        var m   = ('0' + (candidate.getMonth() + 1)).slice(-2);
        var y   = candidate.getFullYear();
        var ddmmyyyy = d + '-' + m + '-' + y;  // format used in offday_range
        var iso      = y + '-' + m + '-' + d;  // yyyy-mm-dd

        var day_name = weekdays[candidate.getDay()];

        if (
            jQuery.inArray(day_name, off_days)    < 0 &&
            jQuery.inArray(ddmmyyyy, offday_range) < 0 &&
            jQuery.inArray(ddmmyyyy, global_offday_range) < 0 &&
            disabledDates.indexOf(iso) === -1
        ) {
            // Format for the visible text input using the site's datepicker format
            var display = (typeof js_date_format !== 'undefined' && jQuery.datepicker)
                ? jQuery.datepicker.formatDate(js_date_format, candidate)
                : (m + '/' + d + '/' + y);

            jQuery('#pickup_date').val(display);
            jQuery('#hidden_pickup_date').val(iso).trigger('change');
            rbfwMiPopulatePickupTimeForDate(iso);
            break;
        }
        candidate.setDate(candidate.getDate() + 1);
    }
}




