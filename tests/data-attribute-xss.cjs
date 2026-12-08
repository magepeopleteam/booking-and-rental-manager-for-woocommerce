/**
 * Regression test for stored DOM XSS through attributes the front-end scripts
 * read from post content (Patchstack, AndrewN, Booking and Rental Manager <= 2.8.7).
 *
 * The plugin's front-end bundle loads on every page, and wp_kses keeps class,
 * id, title, alt and data-* attributes in a Contributor's post. Before the fix:
 *   R1 content_text_change() (assets/mp_style/mp_script.js) wrote data-open-text
 *      / data-close-text with .html(); the .mpTabsNext ready handler runs it on
 *      page load, so it fired with no click (the reported issue).
 *   R2 rbfw_aig_showSlides() (js/rbfw_script.js) runs when the script loads and
 *      copied the first .rbfw_aig_img_thumb alt into the caption with innerHTML
 *      (no click).
 *   R3 the datepicker hover handler (assets/mp_script/md_script.js) appended a
 *      .ui-datepicker-calendar td title as HTML (focus a .pickup_date, then
 *      move the mouse).
 *   R4 the single-day duration summary (assets/mp_script/sd_script.js) wrote the
 *      .rbfw_time text and dates back with .html() (click).
 * Each payload sets a window flag from an <img onerror>, so the test fails if
 * any of them runs, and also checks that the plugin's own markup still works.
 *
 * Run with Playwright available (Chromium installed):
 *   node tests/data-attribute-xss.cjs
 * Optional: RBFW_ROOT=<dir> tests another copy of the plugin's assets,
 * RBFW_SHOT=<file.png> saves a screenshot with the results table.
 */
'use strict';
const path = require('node:path');
const { chromium } = require('playwright');

const root = process.env.RBFW_ROOT || path.resolve(__dirname, '..');
const wpIncludes = path.resolve(__dirname, '../../../../wp-includes/js/jquery');
const launchOptions = process.env.RBFW_CHROME ? { executablePath: process.env.RBFW_CHROME } : {};

const enc = (s) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
const payload = (flag) => `<img src=x onerror="window.${flag}=1">`;

// Post content as wp_kses keeps it (R1 is the reporter's structure).
const postContent = `
<div class="mpStyle" id="r1"><div class="mpTabsNext"><div class="tabListsNext">
  <div class="tabItemNext" data-tabs-target-next="rbc2" data-open-text="${enc(payload('__r1'))}" data-close-text="${enc(payload('__r1c'))}"><span data-text="">tab-one</span></div>
</div><div class="tabsContentNext"><div data-tabs-next="rbc1">content-one</div><div data-tabs-next="rbc2">content-two</div></div></div></div>

<div id="r2"><div class="rbfw_aig_slides">slide</div>
  <img class="rbfw_aig_img_thumb" alt="${enc(payload('__r2'))}"><p id="rbfw_aig_caption-caption"></p></div>

<textarea class="pickup_date" id="r3focus"></textarea>
<table class="ui-datepicker-calendar" id="r3"><tbody><tr><td title="${enc(payload('__r3'))}">hover me</td></tr></tbody></table>

<div id="r4"><textarea id="rbfw_bikecarsd_selected_date">2030-01-05</textarea><textarea id="enable_specific_duration">on</textarea><textarea id="rbfw_end_date"></textarea>
  <div class="rbfw_service_type"><div class="single-type-timely" id="r4btn"><div class="rbfw_time">${enc(payload('__r4'))}</div></div></div>
  <div class="rbfw-duration-sd"><div class="rbfw-single-right-heading"><span class="item-content" id="r4out"></span></div></div></div>`;

// The plugin's own markup (admin/RBFW_Quick_Setup.php step indicator, gallery
// thumbnails, datepicker tooltip, single-day duration) must keep working.
const pluginMarkup = `
<div class="mpStyle" id="l1"><div class="mpTabsNext"><div class="tabListsNext">
  <div data-tabs-target-next="#qs_welcome" class="tabItemNext" data-open-text="1" data-close-text=" " data-open-icon="" data-close-icon="fas fa-check" data-add-class="success"><h4 class="circleIcon" data-class><span data-icon></span><span data-text>1</span></h4></div>
  <div data-tabs-target-next="#qs_general" class="tabItemNext" data-open-text="2" data-close-text="" data-open-icon="" data-close-icon="fas fa-check" data-add-class="success"><h4 class="circleIcon" data-class><span data-icon></span><span data-text>2</span></h4></div>
  <div data-tabs-target-next="#qs_done" class="tabItemNext" data-open-text="3" data-close-text="" data-open-icon="" data-close-icon="fas fa-check" data-add-class="success"><h4 class="circleIcon" data-class><span data-icon></span><span data-text>3</span></h4></div>
</div><div class="tabsContentNext"><div data-tabs-next="#qs_welcome">Welcome</div><div data-tabs-next="#qs_general">General</div><div data-tabs-next="#qs_done">Done</div></div>
<button type="button" class="nextTab_next" id="l1next">Next</button></div></div>
<table class="ui-datepicker-calendar" id="l3"><tbody><tr><td title="Sold out &amp; closed">5</td></tr></tbody></table>
<div id="l4"><div class="rbfw_service_type"><div class="single-type-timely" id="l4btn"><div class="rbfw_time"> 2 Hours </div></div></div></div>`;

(async () => {
	const browser = await chromium.launch(launchOptions);
	const page = await browser.newPage({ viewport: { width: 1000, height: 900 } });
	const errors = [];
	page.on('pageerror', (e) => errors.push(String(e.message).slice(0, 140)));
	page.on('dialog', (d) => d.dismiss());
	await page.setContent(`<!doctype html><html><head><meta charset="utf-8"><title>rbfw data-* XSS</title>
<style>body{font:14px system-ui,sans-serif;margin:16px}#r1,#r2,#r3,#r4,#l1,#l3,#l4{border:1px dashed #999;padding:6px;margin:6px 0}
table.res{border-collapse:collapse;width:100%}table.res td,table.res th{border:1px solid #ccc;padding:5px 8px;text-align:left}
.bad{background:#fde2e1;color:#8a1111;font-weight:600}.good{background:#e3f6e5;color:#14532d;font-weight:600}code{font-size:12px;word-break:break-all}</style>
</head><body><h2 id="heading"></h2>${postContent}${pluginMarkup}</body></html>`);
	await page.evaluate(() => {
		window.rbfw_js_variables = { timeFormat: 'g:i a', rbfw_today_booking_enable: 'yes', currentDate: '2030-01-01', currentDateTime: '2030-01-01 09:00:00', currency: '$', currency_format: 'left', price_decimals: 2 };
		window.rbfw_translation = { sold_out: 'Sold out', off_label: 'Off' };
		window.rbfw_ajax = { rbfw_ajaxurl: '/wp-admin/admin-ajax.php', nonce: 'x' };
		window.rbfw_ajaxurl = '/wp-admin/admin-ajax.php';
	});
	for (const file of [path.join(wpIncludes, 'jquery.min.js'), path.join(wpIncludes, 'ui/core.min.js'), path.join(wpIncludes, 'ui/datepicker.min.js'), path.join(root, 'assets/flatpickr.js')]) {
		await page.addScriptTag({ path: file });
	}
	// Printed inline by RBFW_Dependencies.php on every front-end page.
	await page.addScriptTag({ content: "var start_of_week = '1', wp_date_format = 'F j, Y', wp_time_format = 'g:i a', js_date_format = 'yy-mm-dd', mp_empty_image_url = '', rbfw_ajax_url = '/wp-admin/admin-ajax.php', rbfw_vars = { rbfw_nonce: 'x' };" });
	// Footer order used by RBFW_Dependencies::rbfw_enqueue_scripts().
	for (const rel of ['assets/mp_style/mp_script.js', 'assets/mp_script/rbfw_script.js', 'assets/mp_script/md_script.js', 'assets/mp_script/sd_script.js', 'js/rbfw_script.js']) {
		await page.addScriptTag({ path: path.join(root, rel) }).catch((e) => errors.push(rel + ': ' + String(e.message).slice(0, 100)));
	}
	await page.evaluate(() => jQuery.ready.promise ? jQuery.ready.promise() : null);
	await page.waitForTimeout(600); // ready handlers + broken-image onerror

	// The hover handler is registered when a .pickup_date field gets focus.
	await page.focus('#r3focus');
	await page.keyboard.press('Escape');
	await page.hover('#r3 td');
	await page.mouse.move(5, 5);
	await page.hover('#l3 td');
	await page.click('#r4btn');
	await page.waitForTimeout(400);
	const r4out = await page.$eval('#r4out', (e) => e.innerHTML);
	await page.click('#l4btn');
	await page.waitForTimeout(300);
	const l4out = await page.$eval('#r4out', (e) => e.textContent);
	const l1Load = await page.$$eval('#l1 [data-text]', (els) => els.map((e) => e.textContent));
	await page.click('#l1next');
	await page.waitForTimeout(900);
	const l1Next = await page.$$eval('#l1 [data-text]', (els) => els.map((e) => e.textContent));
	const l1Icons = await page.$$eval('#l1 [data-icon]', (els) => els.map((e) => e.className.trim()));

	const r = await page.evaluate(() => ({
		r1: !!(window.__r1 || window.__r1c), r1dom: document.querySelector('#r1 [data-text]').innerHTML,
		r2: !!window.__r2, r2dom: document.getElementById('rbfw_aig_caption-caption').innerHTML,
		r3: !!window.__r3, r3dom: (document.querySelector('#r3 .date-label') || {}).innerHTML || '(no label)',
		r4: !!window.__r4,
		l3: (document.querySelector('#l3 .date-label') || {}).textContent || '(no label)',
		imgs: document.querySelectorAll('#r1 img, #r2 p img, #r3 img, #r4out img').length,
	}));
	await page.evaluate(() => {
		document.getElementById('r2').insertAdjacentHTML('beforebegin', '<div id="l2"><div class="rbfw_aig_slides">a</div><div class="rbfw_aig_slides">b</div><img class="rbfw_aig_img_thumb" alt="1"><img class="rbfw_aig_img_thumb" alt="2"></div>');
	});
	// Legit gallery: a fresh page-level call with the plugin's own thumbnails first.
	const l2 = await page.evaluate(() => {
		document.getElementById('r2').remove();
		document.body.insertAdjacentHTML('beforeend', '<p id="rbfw_aig_caption-caption"></p>');
		window.rbfw_aig_currentSlide(2);
		return document.getElementById('rbfw_aig_caption-caption').textContent;
	});

	const results = [
		['R1 tab data-open-text (0 clicks) — reported', !r.r1, r.r1dom],
		['R2 gallery thumbnail alt → caption (0 clicks)', !r.r2, r.r2dom],
		['R3 datepicker cell title → date-label (hover)', !r.r3, r.r3dom],
		['R4 duration summary .rbfw_time text (click)', !r.r4, r4out],
		['No attacker <img> element created', r.imgs === 0, `${r.imgs} img`],
		// Baseline captured from 2.8.7: step numbers on load; after Next the first
		// step shows its close text (" ") and the check icon.
		['L1 Quick Setup steps on load', l1Load.join('|') === '1|2|3', JSON.stringify(l1Load)],
		['L1 Quick Setup steps after Next', l1Next.join('|') === ' |2|3' && l1Icons[0].includes('fa-check'), JSON.stringify(l1Next) + ' icons ' + JSON.stringify(l1Icons)],
		['L2 gallery caption shows slide number', l2 === '2', JSON.stringify(l2)],
		['L3 datepicker tooltip label', r.l3 === 'Sold out & closed', JSON.stringify(r.l3)],
		['L4 single-day duration summary', l4out === '2 Hours', JSON.stringify(l4out)],
		['No page JS errors', errors.length === 0, errors.join(' | ')],
	];

	if (process.env.RBFW_SHOT) {
		await page.evaluate(({ results, label }) => {
			document.getElementById('heading').textContent = label;
			const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;');
			const rows = results.map(([n, ok, dom]) => `<tr><td>${esc(n)}</td><td class="${ok ? 'good' : 'bad'}">${ok ? 'OK' : (n[0] === 'R' ? 'SCRIPT RAN' : 'FAIL')}</td><td><code>${esc(dom)}</code></td></tr>`).join('');
			document.body.insertAdjacentHTML('beforeend', `<table class="res"><tr><th>Check</th><th>Result</th><th>DOM / value</th></tr>${rows}</table>`);
		}, { results, label: process.env.RBFW_LABEL || 'rbfw data-* XSS' });
		await page.screenshot({ path: process.env.RBFW_SHOT, fullPage: true });
	}
	await browser.close();

	let failed = 0;
	for (const [name, ok, detail] of results) {
		if (!ok) {
			failed++;
			console.log(`  FAIL ${name}: ${detail}`);
		}
	}
	console.log(`${results.length - failed} passed, ${failed} failed`);
	process.exit(failed ? 1 : 0);
})().catch((e) => {
	console.error(e);
	process.exit(1);
});
