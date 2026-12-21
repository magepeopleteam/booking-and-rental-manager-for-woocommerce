/** Run with Playwright available: node tests/sd-variation-extra-service-pricing.cjs */
const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require('playwright');

const TIMELY_HTML = `
<form class="mp_rbfw_ticket_form">
  <input type="hidden" id="manage_inventory_as_timely" value="on">
  <input type="hidden" id="enable_specific_duration" value="off">
  <input type="hidden" id="rbfw_time_slot_switch" value="yes">
  <input type="hidden" id="rbfw_bikecarsd_selected_date" value="2026-12-17">
  <input type="hidden" id="rbfw_start_time" value="1:00 pm">
  <input type="hidden" id="rbfw_end_date" value="">
  <input type="hidden" id="rbfw_end_time" value="">
  <input type="hidden" id="rbfw_service_price" value="0">
  <input type="hidden" id="rbfw_es_service_price" value="0">
  <input type="hidden" id="rbfw_management_price" value="0">
  <input type="hidden" id="rbfw_security_deposit_enable" value="yes">
  <input type="hidden" id="rbfw_security_deposit_type" value="percentage">
  <input type="hidden" id="rbfw_security_deposit_amount" value="10">
  <input type="hidden" id="rbfw_security_deposit_per_quantity" value="no">
  <input type="hidden" id="rbfw_service_type_for_st" name="service_type" value="">
  <select id="pickup_time" class="rbfw-select rbfw-time-price pickup_time"><option value="1:00 pm" selected>1:00 pm</option></select>

  <div class="rbfw_service_type rbfw_service_type_timely">
    <div class="radio-button single-type-timely" data-text="1h de Reserva" data-available_quantity="2" data-duration="1" data-hours="1" data-price="50" data-d_type="Hours"><div class="rbfw_time">1 Hours</div></div>
    <div class="radio-button single-type-timely" data-text="2h de Reserva" data-available_quantity="2" data-duration="2" data-hours="2" data-price="80" data-d_type="Hours"><div class="rbfw_time">2 Hours</div></div>
    <div class="radio-button single-type-timely" data-text="Braga Day (8h)" data-available_quantity="2" data-duration="8" data-hours="8" data-price="200" data-d_type="Hours"><div class="rbfw_time">8 Hours</div></div>
  </div>

  <div class="rbfw_bikecarsd_pricing_table_container rbfw_quantiry_area_sd" style="display:none">
    <div class="rbfw-variations-content-wrapper" data-qty-mode="variations">
      <div class="rbfw-variation-group">
        <div class="rbfw-variation-steppers">
          <div class="rbfw-variation-stepper">
            <button type="button" class="rbfw-qty-minus">-</button>
            <input type="number" class="rbfw-variation-qty-input" value="0" min="0" max="2" data-price="0" data-prices='{"1h de Reserva":"25","2h de Reserva":"40","Braga Day (8h)":"100"}' data-field-id="rbfw_variation_id_0" data-value="3 Pessoas" readonly>
            <button type="button" class="rbfw-qty-plus">+</button>
          </div>
          <div class="rbfw-variation-stepper">
            <button type="button" class="rbfw-qty-minus">-</button>
            <input type="number" class="rbfw-variation-qty-input" value="0" min="0" max="2" data-price="0" data-prices='{"1h de Reserva":"50","2h de Reserva":"80","Braga Day (8h)":"200"}' data-field-id="rbfw_variation_id_0" data-value="4 Pessoas" readonly>
            <button type="button" class="rbfw-qty-plus">+</button>
          </div>
        </div>
      </div>
    </div>
    <div class="timely_quqntity_table">
      <select name="rbfw_item_quantity" id="rbfw_item_quantity"></select>
      <input type="hidden" class="rbfw_sd_price_input">
      <span class="rbfw_sd_price"></span>
    </div>
  </div>

  <div class="rbfw_extra_service_sd" style="display:none">
    <div class="rbfw-optional-add-ons" id="es-option">
      <div class="rbfw-es-row-price">€20.00</div>
      <div class="rbfw_service_price_wrap">
        <input type="hidden" name="rbfw_service_info[0][service_price]" value="20">
        <a class="rbfw_timely_es_qty_minus">-</a>
        <input type="number" min="0" max="2" value="0" name="rbfw_service_info[0][service_qty]" class="rbfw_timely_es_qty" data-price="20" data-base-price="20" data-price-type="per_option" data-prices='{"1h de Reserva":"20","2h de Reserva":"30","Braga Day (8h)":"80"}' data-type="Motorista">
        <a class="rbfw_timely_es_qty_plus">+</a>
      </div>
    </div>
    <div class="rbfw-optional-add-ons" id="es-hourly">
      <div class="rbfw-es-row-price">€10.00 / hr</div>
      <div class="rbfw_service_price_wrap">
        <input type="hidden" name="rbfw_service_info[1][service_price]" value="10">
        <a class="rbfw_timely_es_qty_minus">-</a>
        <input type="number" min="0" max="2" value="0" name="rbfw_service_info[1][service_qty]" class="rbfw_timely_es_qty" data-price="10" data-base-price="10" data-price-type="per_hour" data-prices='{}' data-type="Guide">
        <a class="rbfw_timely_es_qty_plus">+</a>
      </div>
    </div>
  </div>

  <div class="rbfw_bikecarsd_price_summary">
    <ul class="rbfw-ul">
      <li class="duration-costing"><span>€0.00</span></li>
      <li class="resource-costing extra_service_cost" style="display:none"><span>€0.00</span></li>
      <li class="variation-costing" style="display:none"><span>€0.00</span></li>
      <li class="subtotal"><span>€0.00</span></li>
      <li class="security_deposit" style="display:none"><span>€0.00</span></li>
      <li class="total"><span>€0.00</span></li>
    </ul>
  </div>
  <button type="submit" class="rbfw_bikecarsd_book_now_btn" disabled>Book Now</button>
</form>
`;

const NON_TIMELY_HTML = `
<form class="mp_rbfw_ticket_form">
  <input type="hidden" id="rbfw_service_price" value="0">
  <input type="hidden" id="rbfw_es_service_price" value="0">
  <input type="hidden" id="rbfw_management_price" value="0">
  <input type="hidden" id="rbfw_security_deposit_enable" value="no">
  <table class="rbfw_bikecarsd_rt_price_table">
    <tr>
      <td>
        <a class="rbfw_bikecarsd_qty_minus">-</a>
        <input type="number" min="0" max="5" value="0" class="rbfw_bikecarsd_qty" data-price="50" data-hours="1" data-type="1h de Reserva">
        <a class="rbfw_bikecarsd_qty_plus">+</a>
      </td>
    </tr>
  </table>
  <div class="rbfw-variations-content-wrapper" data-qty-mode="variations">
    <div class="rbfw-variation-group">
      <div class="rbfw-variation-steppers">
        <div class="rbfw-variation-stepper">
          <button type="button" class="rbfw-qty-minus">-</button>
          <input type="number" class="rbfw-variation-qty-input" value="0" min="0" max="5" data-price="0" data-prices='{"1h de Reserva":"25"}' data-field-id="rbfw_variation_id_0" data-value="3 Pessoas" readonly>
          <button type="button" class="rbfw-qty-plus">+</button>
        </div>
      </div>
    </div>
  </div>
  <table>
    <tr id="row-es">
      <td class="rbfw-es-row-price">€20.00</td>
      <td class="rbfw_service_price_wrap">
        <input type="hidden" name="rbfw_service_info[0][service_price]" value="20">
        <a class="rbfw_servicesd_qty_minus">-</a>
        <input type="number" min="0" max="5" value="0" class="rbfw_servicesd_qty" data-price="20" data-base-price="20" data-price-type="per_option" data-prices='{"1h de Reserva":"20"}' data-type="Motorista">
        <a class="rbfw_servicesd_qty_plus">+</a>
      </td>
    </tr>
  </table>
  <div class="rbfw_bikecarsd_price_summary">
    <ul class="rbfw-ul">
      <li class="duration-costing"><span>€0.00</span></li>
      <li class="resource-costing extra_service_cost" style="display:none"><span>€0.00</span></li>
      <li class="variation-costing" style="display:none"><span>€0.00</span></li>
      <li class="subtotal"><span>€0.00</span></li>
      <li class="total"><span>€0.00</span></li>
    </ul>
  </div>
  <button type="submit" class="rbfw_bikecarsd_book_now_btn" disabled>Book Now</button>
</form>
`;

async function bootPage(page, html) {
    await page.setContent(html);
    await page.addScriptTag({ path: path.resolve(__dirname, '../../../../wp-includes/js/jquery/jquery.min.js') });
    await page.addScriptTag({ path: path.resolve(__dirname, '../../../../wp-includes/js/jquery/ui/core.min.js') });
    await page.addScriptTag({ path: path.resolve(__dirname, '../../../../wp-includes/js/jquery/ui/datepicker.min.js') });
    await page.evaluate(() => {
        window.js_date_format = 'yy-mm-dd';
        window.start_of_week = 1;
        window.rbfw_js_variables = { currency: '€', currency_format: 'right', price_decimals: 2, timeFormat: 'H:i' };
        window.rbfw_translation = { choose_quantity: 'Choose number of quantity' };
        window.rbfw_ajax_front = { rbfw_ajaxurl: '' };
        window.fee_management = () => 0;
        window.rbfwSummaryCharges = () => 0;
        window.rbfwTaxLine = () => 0;
        window.rbfw_off_day_dates = () => [true];
        window.rbfw_today_booking_enable = () => 'yes';
        window.rbfwDayStockWrap = (d, s) => s;
    });
    await page.addScriptTag({ path: path.resolve(__dirname, '../assets/mp_script/md_script.js') });
    await page.addScriptTag({ path: path.resolve(__dirname, '../assets/mp_script/rbfw_script.js') });
    await page.addScriptTag({ path: path.resolve(__dirname, '../assets/mp_script/sd_script.js') });
}

(async () => {
    const browser = await chromium.launch({ channel: 'chrome', headless: true });
    let checks = 0;
    const ok = (cond, msg) => {
        assert.ok(cond, msg);
        checks++;
        console.log('PASS', msg);
    };
    try {
        const page = await browser.newPage();
        await bootPage(page, TIMELY_HTML);

        const summary = () => page.evaluate(() => ({
            duration: jQuery('.duration-costing span').text().trim(),
            resource: jQuery('.resource-costing span').text().trim(),
            resourceVisible: jQuery('.resource-costing').is(':visible'),
            variation: jQuery('.variation-costing span').text().trim(),
            variationVisible: jQuery('.variation-costing').is(':visible'),
            subtotal: jQuery('.subtotal span').text().trim(),
            deposit: jQuery('.security_deposit span').text().trim(),
            total: jQuery('.total span').text().trim(),
            esOptionPrice: jQuery('#es-option .rbfw-es-row-price').text().trim(),
            esHourlyPrice: jQuery('#es-hourly .rbfw-es-row-price').text().trim(),
            bookDisabled: jQuery('.rbfw_bikecarsd_book_now_btn').prop('disabled'),
        }));

        // 1. Pick 1h de Reserva + 3 Pessoas (1) + Motorista (1) -> exact screenshot scenario!
        await page.click('.single-type-timely[data-text="1h de Reserva"]');
        await page.click('.rbfw-variation-stepper:first-child .rbfw-qty-plus');
        await page.click('#es-option .rbfw_timely_es_qty_plus');

        let s = await summary();
        ok(s.duration === '50.00€', `1h duration cost is 50.00€ (got ${s.duration})`);
        ok(s.variationVisible && s.variation === '25.00€', `1h 3 Pessoas variation is visible and 25.00€ (got ${s.variation})`);
        ok(s.resourceVisible && s.resource === '20.00€', `1h Motorista resource cost is 20.00€ (got ${s.resource})`);
        ok(s.subtotal === '95.00€', `1h subtotal matches checkout 95.00€ (got ${s.subtotal})`);
        ok(s.deposit === '9.50€', `1h deposit matches checkout 9.50€ (got ${s.deposit})`);
        ok(s.total === '104.50€', `1h total matches checkout 104.50€ (got ${s.total})`);
        ok(s.esHourlyPrice === '10.00€', `1h per_hour row updated to 10.00€ (got ${s.esHourlyPrice})`);

        // 2. Switch to 2h de Reserva -> Motorista updates to 30.00€ and Guide updates to 20.00€ automatically!
        await page.click('.single-type-timely[data-text="2h de Reserva"]');
        s = await summary();
        ok(s.esOptionPrice === '30.00€', `2h Motorista row updates live to 30.00€ (got ${s.esOptionPrice})`);
        ok(s.esHourlyPrice === '20.00€', `2h Guide per_hour row updates live to 20.00€ (got ${s.esHourlyPrice})`);
        ok(s.duration === '80.00€', `2h duration cost is 80.00€ (got ${s.duration})`);
        ok(s.variation === '40.00€', `2h 3 Pessoas variation updates to 40.00€ (got ${s.variation})`);
        ok(s.resource === '30.00€', `2h resource cost updates to 30.00€ (got ${s.resource})`);
        ok(s.subtotal === '150.00€', `2h subtotal is 150.00€ (got ${s.subtotal})`);
        ok(s.total === '165.00€', `2h total is 165.00€ (got ${s.total})`);

        // 3. Increase 3 Pessoas to 2 -> variation must be 80.00€ (2 x 40), NOT 160.00€! Also add Guide (20.00€).
        await page.click('.rbfw-variation-stepper:first-child .rbfw-qty-plus');
        await page.click('#es-hourly .rbfw_timely_es_qty_plus');
        s = await summary();
        ok(s.duration === '160.00€', `2h x2 duration cost is 160.00€ (got ${s.duration})`);
        ok(s.variation === '80.00€', `2h x2 variation is 80.00€ not quadratic 160.00€ (got ${s.variation})`);
        ok(s.resource === '50.00€', `2h Motorista (30) + Guide (20) resource cost is 50.00€ (got ${s.resource})`);
        ok(s.subtotal === '290.00€', `2h x2 subtotal is 290.00€ (got ${s.subtotal})`);

        // 4. Switch to Braga Day (8h) -> Motorista 80.00€, Guide 80.00€ (10 x 8h), 3 Pessoas x2 = 200.00€.
        await page.click('.single-type-timely[data-text="Braga Day (8h)"]');
        s = await summary();
        ok(s.esOptionPrice === '80.00€', `8h Motorista updates live to 80.00€ (got ${s.esOptionPrice})`);
        ok(s.esHourlyPrice === '80.00€', `8h Guide per_hour updates live to 80.00€ (got ${s.esHourlyPrice})`);
        ok(s.duration === '400.00€', `8h x2 duration cost is 400.00€ (got ${s.duration})`);
        ok(s.variation === '200.00€', `8h x2 variation is 200.00€ (got ${s.variation})`);
        ok(s.resource === '160.00€', `8h resource cost is 160.00€ (got ${s.resource})`);

        // 5. Non-timely form: 2 units of 1h de Reserva + 2 units of 3 Pessoas -> variation 50.00€ (not 100.00€).
        const page2 = await browser.newPage();
        await bootPage(page2, NON_TIMELY_HTML);
        const summary2 = () => page2.evaluate(() => ({
            duration: jQuery('.duration-costing span').text().trim(),
            resource: jQuery('.resource-costing span').text().trim(),
            variation: jQuery('.variation-costing span').text().trim(),
            subtotal: jQuery('.subtotal span').text().trim(),
        }));
        await page2.click('.rbfw_bikecarsd_qty_plus');
        await page2.click('.rbfw_bikecarsd_qty_plus');
        await page2.click('.rbfw-variation-stepper:first-child .rbfw-qty-plus');
        await page2.click('.rbfw-variation-stepper:first-child .rbfw-qty-plus');
        await page2.click('.rbfw_servicesd_qty_plus');
        s = await summary2();
        ok(s.duration === '100.00€', `Non-timely x2 duration cost is 100.00€ (got ${s.duration})`);
        ok(s.variation === '50.00€', `Non-timely x2 variation is 50.00€ not 100.00€ (got ${s.variation})`);
        ok(s.resource === '20.00€', `Non-timely Motorista is 20.00€ (got ${s.resource})`);
        ok(s.subtotal === '170.00€', `Non-timely subtotal is 170.00€ (got ${s.subtotal})`);

        console.log(`Success: ${checks} browser pricing checks passed.`);
    } finally {
        await browser.close();
    }
})();
