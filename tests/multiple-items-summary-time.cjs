/** Run with Playwright available: node tests/multiple-items-summary-time.cjs */
const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require('playwright');

(async () => {
    const browser = await chromium.launch({ channel: 'chrome', headless: true });
    let checks = 0;
    try {
        for (const timezoneId of ['UTC', 'America/Los_Angeles', 'Asia/Tokyo']) {
            const context = await browser.newContext({ timezoneId, locale: 'en-US' });
            const page = await context.newPage();
            const errors = [];
            page.on('pageerror', error => errors.push(error.message));
            try {
                await page.setContent('<body></body>');
                await page.addScriptTag({ path: path.resolve(__dirname, '../../../../wp-includes/js/jquery/jquery.min.js') });
                await page.evaluate(() => {
                    window.rbfw_js_variables = { timeFormat: 'g:i A' };
                    window.rbfw_translation = { pickup_time: 'Pickup Time', return_time: 'Return Time' };
                });
                for (const script of ['rbfw_script.js', 'md_script.js']) {
                    await page.addScriptTag({ path: path.resolve(__dirname, '../assets/mp_script', script) });
                }
                await page.evaluate(() => new Promise(resolve => jQuery(() => setTimeout(resolve, 0))));
                await page.evaluate(() => {
                    document.body.innerHTML = `
                        <input id="hidden_pickup_date" value="2030-01-01">
                        <select id="pickup_time" class="pickup_time" name="rbfw_pickup_start_time"></select>
                        <select id="durationType">
                            <option>hourly</option><option>daily</option><option>weekly</option><option>monthly</option>
                        </select>
                        <input id="durationQty" value="1">
                        <div class="rbfw-duration-date rbfw-duration-start-date"><span class="rbfw-duration-start-label"></span><span class="item-content"></span></div>
                        <div class="rbfw-duration-date rbfw-duration-end-date"><span class="rbfw-duration-end-label"></span><span class="item-content"></span></div>`;
                });
                for (const [time, hour, minute] of [
                    ['2:00 PM', 14, 0], ['2:30 pm', 14, 30], [' 2:45 pM ', 14, 45],
                    ['12:00 PM', 12, 0], ['12:00 AM', 0, 0], ['11:30 PM', 23, 30],
                    ['14:30', 14, 30], ['14:30:00', 14, 30], ['09:15', 9, 15],
                ]) {
                    for (const duration of ['hourly', 'daily', 'weekly', 'monthly']) {
                        const result = await page.evaluate(({ time, hour, minute, duration }) => {
                            // Preserve the real dropdown's original option value in both paths.
                            if (time === '14:30:00') {
                                document.querySelector('#pickup_time').replaceChildren(new Option(time, time));
                            } else {
                                getAvailableTimes([], '2030-01-01', [{ time, status: 'enabled' }], 'pickup_time');
                            }
                            jQuery('#pickup_time').val(time);
                            jQuery('#durationType').val(duration);
                            jQuery('#pickup_time').trigger('change');
                            const read = () => [
                                jQuery('.rbfw-duration-start-date .item-content').text(),
                                jQuery('.rbfw-duration-end-date .item-content').text()
                            ];
                            const immediate = read();
                            // AJAX returns date labels only; the summary must still retain PM.
                            rbfwUpdateMultipleItemsDurationDates('Pickup date', 'Return date');
                            const start = new Date(2030, 0, 1, hour, minute);
                            const end = new Date(start);
                            if (duration === 'hourly') end.setHours(hour + 1);
                            else end.setDate(1 + ({ daily: 1, weekly: 7, monthly: 30 })[duration]);
                            const clock = date => date.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }).replace(/\s+/g, '\u00a0');
                            const label = date => date.toLocaleDateString([], { month: 'short', day: 'numeric' });
                            return {
                                immediate, ajax: read(), value: jQuery('#pickup_time').val(),
                                expected: [label(start) + ' ' + clock(start), label(end) + ' ' + clock(end)],
                                expectedAjax: ['Pickup date ' + clock(start), 'Return date ' + clock(end)]
                            };
                        }, { time, hour, minute, duration });
                        assert.deepEqual(result.immediate, result.expected, `${timezoneId}: ${time}, ${duration}, change event`);
                        assert.deepEqual(result.ajax, result.expectedAjax, `${timezoneId}: ${time}, ${duration}, AJAX repaint`);
                        assert.equal(result.value, time, 'Submitted option value stays unchanged');
                        checks += 3;
                    }
                }
                const noTime = await page.evaluate(() => {
                    jQuery('#pickup_time').empty();
                    jQuery('#durationType').val('hourly');
                    rbfwUpdateMultipleItemsDurationDates();
                    return [jQuery('.rbfw-duration-start-label').text(), jQuery('.rbfw-duration-start-date .item-content').text()];
                });
                assert.deepEqual(noTime, ['Start Date', 'Jan 1'], 'Date-only rentals retain their date-only summary');
                assert.deepEqual(errors, [], 'No browser script errors');
                checks += 2;
            } finally {
                await context.close();
            }
        }
        console.log(`PASS ${checks} multiple-items summary checks`);
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
