(function($) {
    $(document).ready(function() {



        // rbfw TAB
        $('.rbfw-tab-a').click(function(e) {
            e.preventDefault();
            $('.rbfw-tab-a').removeClass('active-a')
            $(this).addClass('active-a')

            $(".rbfw-tab").removeClass('rbfw-tab-active');
            $(".rbfw-tab[data-id='" + $(this).attr('data-id') + "']").addClass("rbfw-tab-active");
            $(this).parent().find(".tab-a").addClass('active-a');
        });

        //Donut Template FAQ/Review Tab
        jQuery('.rbfw_dt_heading_tab').click(function(e) {
            jQuery('.rbfw_dt_heading_tab').removeClass('active');
            jQuery('.rbfw_dt_faq_tab_content').removeClass('active');
            let this_tab = jQuery(this).attr('data-tab');
            jQuery(this).addClass('active');
            jQuery('.rbfw_dt_faq_tab_content[data-content="' + this_tab + '"]').addClass('active');
        });

        //Muffin Template FAQ/Review Tab
        jQuery('.rbfw_muff_heading_tab').click(function(e) {
            jQuery('.rbfw_muff_heading_tab').removeClass('active');
            jQuery('.rbfw_muff_faq_tab_content').removeClass('active');
            let this_tab = jQuery(this).attr('data-tab');
            jQuery(this).addClass('active');
            jQuery('.rbfw_muff_faq_tab_content[data-content="' + this_tab + '"]').addClass('active');
        });

        //Grid List Auto Height Function
        //rbfw_grid_list_auto_height_func();

        function rbfw_grid_list_auto_height_func(extra_height = null) {
            let rbfw_rent_list_height_arr = [];
            let elemlength = jQuery(".rbfw_rent_list_style_grid .rbfw_rent_list_col").length;

            for (let index = 1; index <= elemlength; index++) {
                rbfw_rent_list_height_arr.push(jQuery(".rbfw_rent_list_style_grid .rbfw_grid_list_col_" + index).height());
            }

            let max_value = parseInt(Math.max.apply(Math, rbfw_rent_list_height_arr));

            if (extra_height != '') {
                max_value = max_value + extra_height;
            }

            jQuery(".rbfw_rent_list_style_grid .rbfw_rent_list_col .rbfw_rent_list_inner_wrapper").css({ "min-height": max_value });
            //jQuery('.rbfw_rent_list_style_grid .rbfw_rent_list_button_wrap').css({ "position": "absolute", "bottom": "20px" });
        }


        jQuery('.rbfw_grid_view_more_features_btn').click(function(e) {
            jQuery(this).siblings('.rbfw_absolute_list').find('ul').slideToggle().show();
            jQuery(this).text(function(i, text) {
                return text === rbfw_ajaxurl.view_more_feature_btn_text ? rbfw_ajaxurl.hide_more_feature_btn_text : rbfw_ajaxurl.view_more_feature_btn_text;
            })
        });

        //End: Grid List Auto Height Function



        jQuery('.rbfw_muff_lmf_btn').click(function(e) {
            let this_parent = jQuery(this).closest('ul');
            let this_target = this_parent.find('li[data-status="extra"]');
            this_target.slideToggle();

            jQuery(this).text(function(i, text) {
                return text === rbfw_ajaxurl.view_more_feature_btn_text ? rbfw_ajaxurl.view_more_feature_btn_text : rbfw_ajaxurl.hide_more_feature_btn_text;
            })
        });


        jQuery(document).on('click', '.rbfw_view_more_offers', function(e) {
            let this_parent = jQuery(this).closest('.rbfw_muff_discount_feature_wrap');
            let this_target = this_parent.find('.rbfw_muff_discount_feature[data-status="extra"]');
            this_target.slideToggle();

            jQuery(this).text(function(i, text) {
                return text === rbfw_ajaxurl.view_more_offers_btn_text ? rbfw_ajaxurl.view_more_offers_btn_text : rbfw_ajaxurl.hide_more_offers_btn_text;
            })
        });


        function setCookie( name, value, days ) {
            let expires = "";
            if (days) {
                let date = new Date();
                date.setTime(date.getTime() + (days * 24 * 60 * 60 * 1000)); // Convert days to milliseconds
                expires = "; expires=" + date.toUTCString();
            }
            document.cookie = name + "=" + (value || "") + expires + "; path=/";
        }

        function getCookie(name) {
            let cookieArr = document.cookie.split(';');
            for (let i = 0; i < cookieArr.length; i++) {
                let cookiePair = cookieArr[i].split('=');
                if (name === cookiePair[0].trim()) {
                    return decodeURIComponent(cookiePair[1]);
                }
            }
            return null;
        }
        function deleteCookie( name ) {
            document.cookie = name + "=; expires=Thu, 01 Jan 1970 00:00:00 UTC; path=/;";
        }

        $(document).on( 'click', '.rbfw_rent_items_list_grid', function(){

            let clickedId = $(this).attr('id');

            $("#"+clickedId).siblings().removeClass('selected_list_grid');
            $("#"+clickedId).addClass('selected_list_grid');

            var wrapperElement = document.getElementById('rbfw_rent_list_wrapper');

            /*if( 'Grid '){
                var image = 'rbfw_rent_list_grid_view_top';
                var info = 'rbfw_inner_details';
                var list_info = 'rbfw_rent_list_info';
            }else{
                image = 'rbfw_rent_list_lists_images';
                info = 'rbfw_rent_list_lists_info';
                list_info = 'rbfw_rent_item_content_list_bottom';
            }*/

            var minHeightValue = '';

            if( clickedId === 'rbfw_rent_items_grid' ){
               // Swap the style class by NAME. This used to replace whatever class sat LAST on the
               // wrapper, which is only the style class if nothing else was ever appended — so the
               // list layout silently failed to switch while the card's inner classes did, leaving a
               // stacked image in a full-width card.
               wrapperElement.classList.remove('rbfw_rent_list_style_list');
               wrapperElement.classList.add('rbfw_rent_list_style_grid');
               let $element = $('#rbfw_rent_list_wrapper').find('.rbfw_rent_list_lists_images');
               let $element1 = $('#rbfw_rent_list_wrapper').find('.rbfw_rent_list_lists_info');
               let $element2 = $('#rbfw_rent_list_wrapper').find('.rbfw_rent_item_content_list_bottom');

               $element.removeClass('rbfw_rent_list_lists_images').addClass('rbfw_rent_list_grid_view_top');
               $element1.removeClass('rbfw_rent_list_lists_info').addClass('rbfw_inner_details');
               $element2.removeClass('rbfw_rent_item_content_list_bottom').addClass('rbfw_rent_list_info');

                $(".rbfw_rent_item_description_text").css("display", "none");

               setCookie( 'rbfw_rent_item_list_grid', 'rbfw_rent_item_grid', 1 );

           } else{

               wrapperElement.classList.remove('rbfw_rent_list_style_grid');
               wrapperElement.classList.add('rbfw_rent_list_style_list');
               let $element = $('#rbfw_rent_list_wrapper').find('.rbfw_rent_list_grid_view_top');
               let $element1 = $('#rbfw_rent_list_wrapper').find('.rbfw_inner_details');
               let $element2 = $('#rbfw_rent_list_wrapper').find('.rbfw_rent_list_info');

               $element.removeClass('rbfw_rent_list_grid_view_top').addClass('rbfw_rent_list_lists_images');
               $element1.removeClass('rbfw_inner_details').addClass('rbfw_rent_list_lists_info');
               $element2.removeClass('rbfw_rent_list_info').addClass('rbfw_rent_item_content_list_bottom');
               let inner_wrapper = $('.rbfw_rent_list_inner_wrapper');
               inner_wrapper.css('min-height', '' );

                setCookie( 'rbfw_rent_item_list_grid', 'rbfw_rent_item_list', 1 );

                $(".rbfw_rent_item_description_text").css("display", "-webkit-box");

           }

        });

        function rbfw_pick_date_from_flatpicker(){


            let today = new Date();
            let tomorrow = new Date();
            tomorrow.setDate(today.getDate() + 1); // Add 1 day to get tomorrow
            let todayFormatted = flatpickr.formatDate(today, "d-m-Y");
            // Target the actual text input, not its wrapping .rbfw_flatpicker div —
            // initializing flatpickr on the wrapper itself mutated the div with
            // flatpickr's own classes/attributes instead of the input.
            let calendar = flatpickr(".rbfw_flatpicker input", {
                disableMobile: "true",
                dateFormat: rbfw_js_variables.timeFormat,
                defaultDate: todayFormatted,
                minDate: "today",
                showMonths: 1,
                onChange: function(selectedDates, dateStr, instance) {
                    if (selectedDates.length === 1) {
                        let selectedDate = flatpickr.formatDate(selectedDates[0], wp_date_format);
                        $("#rbfw_rent_item_search_pickup_date").val(selectedDate);
                    }
                }
            });

            $("#rbfw_rent_item_search_pickup_date").on('focus', function (){
                //calendar.open();
            });
        }


        rbfw_pick_date_from_flatpicker();

        $('#rbfw_popup_close_btn').on('click', function() {
            $('#rbfw_popup_wrapper').removeClass('rbfw_popup_active').hide();
            $('#rbfw_popup_content').empty(); // Clear the content when closed
        });
        $('#rbfw_left_filter_popup_close_btn').on('click', function() {
            $('#rbfw_left_filter_popup_wrapper').hide();
            $('#rbfw_left_filter_popup_content').empty(); // Clear the content when closed
        });

        $('body').on( 'click', '.rbfw_see_more_category', function(e){
            e.preventDefault();
            let clickedId = $(this).attr('id');
            let item_number = clickedId.split('-').pop();
            let $localData = $('#rbfw_feature_popup_data-' + item_number);

            $("#rbfw_popup_wrapper").addClass('rbfw_popup_active').show();

            if ( $localData.length ) {
                $("#rbfw_popup_content").html( $localData.html() );
                return;
            }

            $("#rbfw_popup_content").html('<div class="rbfw_loader">Loading....</div>');

            jQuery.ajax({
                type: 'POST',
                url: rbfw_ajax_front.rbfw_ajaxurl,
                data: {
                    'action' : 'rbfw_get_rent_item_category_info',
                    'post_id': item_number,
                    'nonce' : rbfw_ajax_front.nonce_get_rent_item_category_info
                },
                success: function (response) {
                    $('#rbfw_popup_content').html( response.data );
                },
            });
        });


        $('body').on( 'click', '.rbfw_see_resort_datewise_price', function(e){
            e.preventDefault();
            let post_id = $(this).data('post_id');
            let price = $(this).data('price');
            let total_days = $(this).data('total_days');
            let checkout_date = $(this).data('checkout_date');
            let checkin_date = $(this).data('checkin_date');
            let room_type = $(this).data('room_type');
            let active_tab = $(this).data('active_tab');

            $("#rbfw_popup_wrapper").addClass('rbfw_popup_active').show();
            $("#rbfw_popup_content").html('<div class="rbfw_loader">Loading....</div>')

            jQuery.ajax({
                type: 'POST',
                url: rbfw_ajax_front.rbfw_ajaxurl,
                data: {
                    'action' : 'rbfw_get_resort_sessional_day_wise_price',
                    'post_id': post_id,
                    'price': price,
                    'total_days': total_days,
                    'checkout_date': checkout_date,
                    'checkin_date': checkin_date,
                    'room_type': room_type,
                    'active_tab': active_tab,
                    'nonce' : rbfw_ajax_front.nonce_get_resort_sessional_day_wise_price
                },
                success: function (response) {
                    $('#rbfw_popup_content').html( response.data );
                },
            });
        });

//Left Filtering
        $('.rbfw_toggle-content').show();
        $('.rbfw_toggle-header').on('click', function() {
            var content = $(this).next('.rbfw_toggle-content');
            content.slideToggle();
            var icon = $(this).children('.rbfw_toggle-icon');
            if (icon.text() === ' ') {
                icon.text(' ');
            } else {
                icon.text(' ');
            }
        });
        function get_left_filter_data( filter_date ){

            filter_date = JSON.stringify(filter_date);

            $("#rbfw_left_filter_clearButton").show();
            $("#rbfw_left_filter_cover").show();

            if ($('#rbfw_rent_list_wrapper').hasClass('rbfw_rent_list_style_grid')) {
                var rbfw_item_style = 'grid';
            } else {
                rbfw_item_style = 'list';
            }
            $(".rbfw_left_filter_button").text('Filtering...');
            $('#rbfw_rent_list_pagination').hide();

            jQuery.ajax({
                type: 'POST',
                url: rbfw_ajax_front.rbfw_ajaxurl,
                data: {
                    'action' : 'rbfw_get_left_side_filter_data',
                    'filter_date': filter_date,
                    'rbfw_item_style': rbfw_item_style,
                    'nonce' : rbfw_ajax_front.nonce_get_left_side_filter_data
                },
                success: function (response) {
                    if( response.success ){

                        let text_display = response.data.show_text;
                        let display_markup = response.data.display_date;

                        if (!display_markup) {
                            display_markup = '<div class="rbfw_search_result_empty_state"><div class="rbfw_search_result_empty" data-placeholder="" style="display: block;">' + ((window.rbfw_translation||{}).no_data_found || 'Sorry, no data found!') + '</div></div>';
                        }

                        // $('#rbfw_rent_list_wrapper').html( response.data.display_date );
                        $('#rbfw_rent_list_wrapper').fadeOut(200, function () {
                            $(this).html(display_markup).fadeIn(300);
                        });

                        $('#rbfw_shoe_result_text').html('<span >'+text_display+'</span>');
                    }else{
                        $('#rbfw_rent_list_wrapper').html('<div class="rbfw_search_result_empty_state"><div class="rbfw_search_result_empty" data-placeholder="" style="display: block;">' + ((window.rbfw_translation||{}).no_match_found || 'No Match Result Found!') + '</div></div>');
                        $('#rbfw_shoe_result_text').html('<div class="rbfw_search_result_empty" data-placeholder="" style="display: block;">' + ((window.rbfw_translation||{}).no_match_found || 'No Match Result Found!') + '</div>');
                    }
                },
                error: function () {
                    $('#rbfw_rent_list_wrapper').html('<div class="rbfw_search_result_empty_state"><div class="rbfw_search_result_empty" data-placeholder="" style="display: block;">' + ((window.rbfw_translation||{}).no_match_found || 'No Match Result Found!') + '</div></div>');
                    $('#rbfw_shoe_result_text').html('<div class="rbfw_search_result_empty" data-placeholder="" style="display: block;">' + ((window.rbfw_translation||{}).no_match_found || 'No Match Result Found!') + '</div>');
                },
                complete: function () {
                    $("#rbfw_left_filter_cover").hide();
                    $(".rbfw_left_filter_button").text(rbfw_translation.filter);
                }
            });
        }

        let baseCategories = [];
        const baseCategoryData = $('#rbfw_rent_list_wrapper').attr('data-base-categories');
        if (baseCategoryData) {
            try {
                const parsedBaseCategories = JSON.parse(baseCategoryData);
                if (Array.isArray(parsedBaseCategories)) {
                    baseCategories = parsedBaseCategories;
                }
            } catch (error) {
                baseCategories = [];
            }
        }
        var selectedLocation = [];
        var selectedcategory = [];
        var selectedType = [];
        var selectedFeatures = [];
        var get_filters = {
            base_category: baseCategories,
            location: [],
            category: [],
            type: [],
            price: {},
            title_text: '',
        };
        $(document).on('change', '.rbfw_location', function() {
            var value = $(this).val();
            if ($(this).is(':checked')) {
                if (!selectedLocation.includes(value)) {
                    selectedLocation.push(value);
                }
            } else {
                selectedLocation = selectedLocation.filter(function(item) {
                    return item !== value;
                });
            }
            get_filters.location = selectedLocation;

            get_left_filter_data(get_filters);
        });

        $(document).on('change', '.rbfw_category', function() {
            var value = $(this).val();
            if ($(this).is(':checked')) {
                if (!selectedcategory.includes(value)) {
                    selectedcategory.push(value);
                }
            } else {
                selectedcategory = selectedcategory.filter(function(item) {
                    return item !== value;
                });
            }
            get_filters.category = selectedcategory;

            get_left_filter_data(get_filters);
        });

        $(document).on('change', '.rbfw_rent_type', function() {
            var value = $(this).val();
            if ($(this).is(':checked')) {
                if (!selectedType.includes(value)) {
                    selectedType.push(value);
                }
            } else {
                selectedType = selectedType.filter(function(item) {
                    return item !== value;
                });
            }
            get_filters.type = selectedType;

            get_left_filter_data(get_filters);
        });

        $(document).on('change', '.rbfw_rent_feature', function() {
            var value = $(this).val();
            if ($(this).is(':checked')) {
                if (!selectedFeatures.includes(value)) {
                    selectedFeatures.push(value);
                }
            } else {
                selectedFeatures = selectedFeatures.filter(function(item) {
                    return item !== value;
                });
            }
            get_filters.feature = selectedFeatures;

            get_left_filter_data(get_filters);
        });



        $('.rbfw_price_start_end').on('focusout', function () {

            let startPrice = $("#rbfw_price_start").val();
            let endPrice = $("#rbfw_price_end").val();

            if( startPrice === '' && endPrice === '' ){
                get_filters.price = {};
            }else{
                if( startPrice === '' ){
                    startPrice =  0;
                }
                if( endPrice === '' ){
                    endPrice =  100000;
                }
                get_filters.price.start = parseInt( startPrice );
                get_filters.price.end = parseInt( endPrice );
            }

            get_left_filter_data( get_filters );

        });

        $(document).on('click', '.rbfw_left_filter_search_btn', function() {

            let filter_title_text = $("input[name='rbfw_search_by_title']").val();
            get_filters.title_text = filter_title_text.trim();
            get_left_filter_data(get_filters);

        });

        $(document).on('click', '.rbfw_left_filter_more_feature_loaders', function(e) {

            e.preventDefault();
            let filter_type = $(this).attr('id');
            // alert( filter_type );
            $("#rbfw_left_filter_popup_wrapper").show();

            let category = 'feature';

            let appendId = filter_type+'_popup_content';
            $('#'+appendId).siblings().hide();
            $('#'+appendId).show();

            if ($('#' + appendId + ' input[type="checkbox"]').length > 0) {
                $('.rbfw_loader').hide();
            } else {
                $("#"+appendId).append('<div class="rbfw_loader" id="rbfw_left_filter_loader">Loading....</div>');
                jQuery.ajax({
                    type: 'POST',
                    url: rbfw_ajax_front.rbfw_ajaxurl,
                    data: {
                        'action': 'rbfw_get_rent_item_left_filter_more_data_popup',
                        'filter_type': filter_type,
                        'rbfw_nonce': rbfw_vars.rbfw_nonce,
                        'nonce' : rbfw_ajax_front.nonce_get_rent_item_left_filter_more_data_popup
                    },
                    success: function (response) {
                        $('#' + appendId).append(response.data);
                        $('.rbfw_loader').hide();
                    },
                });
            }

        });

        $(document).on('click', '.rbfw_left_filter_clearButton',function() {
            $('.rbfw_location, .rbfw_category, .rbfw_rent_type, .rbfw_rent_feature').prop('checked', false);
            selectedLocation = [];
            selectedcategory = [];
            selectedType = [];
            selectedFeatures = [];
            get_filters = {
                base_category: baseCategories,
                location: [],
                category: [],
                type: [],
                price: {},
                title_text: '',
            };
            get_left_filter_data( get_filters );
            $("#rbfw_price_start").val('');
            $("#rbfw_price_end").val('');
        });

    });


    //========= faq accordion=============
    $('.rbfw_faq_header').click(function (e) {
        e.preventDefault();
        $(this).next('.rbfw_faq_content_wrapper').slideToggle();
        $(this).toggleClass(' active');
        $(this).next('.rbfw_faq_content_wrapper').toggleClass(' active');
        $(this).find('i').toggleClass('fa-plus fa-minus');
    });

    //========= faq load more =============
    $('.rbfw_faq_load_more').click(function (e) {
        e.preventDefault();
        var $btn = $(this);
        $btn.closest('.faq').find('.rbfw_faq_item_more').slideDown(200);
        $btn.remove();
    });

    rbfw_alphabetic_order($('#rbfw_toggle-content-categor'));
    rbfw_alphabetic_order($('#rbfw_toggle_content_location'));
    rbfw_alphabetic_order($('#rbfw_toggle_content_types'));
    rbfw_alphabetic_order($('#rbfw_toggle_content_feature'));


})(jQuery)

/* Additional Gallary Images */
// Open the Modal
function rbfw_aig_openModal() {
    document.getElementById("rbfw_aig_Modal").style.display = "block";
}

// Close the Modal
function rbfw_aig_closeModal() {
    document.getElementById("rbfw_aig_Modal").style.display = "none";
}

var slideIndex = 1;
rbfw_aig_showSlides(slideIndex);

// Next/rbfw_aig_previous controls
function rbfw_aig_plusSlides(n) {
    rbfw_aig_showSlides(slideIndex += n);
}

// Thumbnail image controls
function rbfw_aig_currentSlide(n) {
    rbfw_aig_showSlides(slideIndex = n);
}


function rbfw_alphabetic_order(container){

   // var container = jQuery('#rbfw_toggle-content-category');

    var items = container.find('.rbfw_rent_item_left_feature_title').get();

    items.sort(function (a, b) {
        var textA = jQuery(a).find('span').text().toUpperCase();
        var textB = jQuery(b).find('span').text().toUpperCase();

        if (textA < textB) return -1;
        if (textA > textB) return 1;
        return 0;
    });

    jQuery.each(items, function (index, item) {
        container.append(item);
    });

}


function rbfw_aig_showSlides(n) {
    var i;
    var slides = document.getElementsByClassName("rbfw_aig_slides");

    if (slides.length == 0) {
        return;
    }

    var dots = document.getElementsByClassName("rbfw_aig_img_thumb");
    var captionText = document.getElementById("rbfw_aig_caption-caption");
    if (n > slides.length) { slideIndex = 1 }
    if (n < 1) { slideIndex = slides.length }
    for (i = 0; i < slides.length; i++) {
        slides[i].style.display = "none";
    }
    for (i = 0; i < dots.length; i++) {
        dots[i].className = dots[i].className.replace(" active", "");
    }
    slides[slideIndex - 1].style.display = "block";
    dots[slideIndex - 1].className += " active";
    // The caption is the thumbnail's alt text: plain text, never markup. This
    // runs on every page load, so a post's own thumbnail markup reaches it.
    captionText.textContent = dots[slideIndex - 1].alt;
}


/* End: Additional Gallary Images */
// using muffin tempalte descriptoin show hide 
jQuery(document).ready(function($) {
    $('.rbfw-read-more').on('click', function(e) {
        e.preventDefault();
        var $this = $(this);
        var $postContent = $this.closest('.rbfw_muff_post_content');
        $postContent.find('.trimmed-content').toggle();
        $postContent.find('.full-content').toggle();

    });
});

jQuery(document).ready(function($){
    $('.rbfw-book-now-btn').on('click', function(e){
        var select = $('.rbfw-location .rbfw-select');

        if(select.val() === ''){
            select.css('border', '1px solid red');
            //e.preventDefault(); // submit à¦¬à¦¨à§à¦§ à¦•à¦°à¦¬à§‡
        } else {
            select.css('border', '');
        }
    });
});

jQuery(document).ready(function($) {
    $('.rbfw_muff_slider .rbfw_muff_hero_overlay').each(function() {
        var $overlay = $(this);
        var $sliderAllItem = $overlay.closest('.rbfw_muff_slider').find('.sliderAllItem').first();
        if ($sliderAllItem.length) {
            $sliderAllItem.append($overlay);
        }
    });
});



/* Rate Summary - collapse beyond 2 items, toggle more/less */
jQuery(document).ready(function($) {
    $('.rbfw_muff_registration_wrapper .rbfw-rate-summary').each(function() {
        var $summary = $(this);
        var $items = $summary.find('.rbfw-rate-summary-item');
        if ($items.length <= 2) return;

        $items.filter(':gt(1)').addClass('rbfw-rate-hidden');

        var $wrap = $('<div class="rbfw-rate-load-more-wrap"><span class="rbfw-rate-load-more">Show more &#9660;</span></div>');
        $summary.after($wrap);

        var expanded = false;
        $wrap.find('.rbfw-rate-load-more').on('click', function() {
            expanded = !expanded;
            if (expanded) {
                $items.filter(':gt(1)').removeClass('rbfw-rate-hidden');
                $(this).html('Show less &#9650;');
                $wrap.addClass('rbfw-rate-load-more-open');
            } else {
                $items.filter(':gt(1)').addClass('rbfw-rate-hidden');
                $(this).html('Show more &#9660;');
                $wrap.removeClass('rbfw-rate-load-more-open');
            }
        });
    });
});
