/**
 * Browser half of the Contributor stored-XSS regression (Patchstack,
 * Booking and Rental Manager <= 2.8.12). The PHP half is
 * tests/service-name-faq-xss.php.
 *
 * On the item edit screen admin/js/mage-options-framework.js started the
 * field-dependency script on every .dependency-field, including one saved in a
 * FAQ answer, and admin/js/form-field-dependency.js passed each data-depends
 * key to jQuery, which builds elements from a string holding HTML. The rent
 * type description box (mkb-admin.js / rbfw-modern-editor.js) wrote the card
 * text with .html(). Before the fix:
 *   D1 a FAQ answer's dependency-field ran an <img onerror> on load (reported);
 *   D2 the same key outside a FAQ answer ran it too (the script itself);
 *   D3 a "like" value ran it;
 *   T1 / T2 a rent type card's text or description ran it in the description box.
 * Each payload bumps window.vhxss, so the test fails if any runs, and it checks
 * that a real dependency rule and the rent type description still work.
 *
 * Run with Playwright available (Chromium installed):
 *   node tests/service-name-faq-xss.cjs
 * Optional: RBFW_ROOT=<dir> tests another copy of the plugin's admin scripts,
 * RBFW_CHROME=<path> uses that Chrome binary.
 */
'use strict';
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright');

const root = process.env.RBFW_ROOT || path.resolve(__dirname, '..');
const wpIncludes = path.resolve(__dirname, '../../../../wp-includes/js/jquery');
const launchOptions = process.env.RBFW_CHROME ? { executablePath: process.env.RBFW_CHROME } : {};

// Pull one brace-balanced block out of a script, starting at `marker`.
function extractBlock(file, marker) {
	const src = fs.readFileSync(path.join(root, file), 'utf8');
	const start = src.indexOf(marker);
	if (start < 0) throw new Error(`${marker} not found in ${file}`);
	let depth = 0;
	for (let i = src.indexOf('{', start); i < src.length; i++) {
		if (src[i] === '{') depth++;
		if (src[i] === '}' && --depth === 0) return src.slice(start, i + 1);
	}
	throw new Error(`unbalanced block in ${file}`);
}

const marker = 'window.vhxss=(window.vhxss||0)+1';
// D1: the reporter's FAQ answer as 2.8.12 printed it on the edit screens.
const faqClassic = `<div class="rbfw-faq-item"><section class="faq-content mB"><p>Bring an ID card.</p><div class=dependency-field data-depends=[{&quot;&lt;img&#32;src=x&#32;onerror=${marker}&gt;&quot;:{&quot;type&quot;:&quot;empty&quot;}}]>Deposit</div></section></div>`;
const faqModern = `<div class="rbfw-me-faq-item"><div class="rbfw-me-faq-item__content rbfw-me-hidden"><div class=dependency-field data-depends=[{&quot;&lt;img&#32;src=x&#32;onerror=${marker}&gt;&quot;:{&quot;type&quot;:&quot;notempty&quot;}}]>Deposit</div></div></div>`;
// D2 / D3: the same payloads anywhere else on the page.
const loose = `<div class="dependency-field" id="d2" data-depends='[{" &lt;img src=x onerror=${marker}&gt;":{"type":"empty"}}]'>d2</div>
<div class="dependency-field" id="d3" data-depends='[{"#dep_src":{"type":"equal","like":"&lt;img src=x onerror=${marker}&gt;","value":"x"}}]'>d3</div>
<div class="dependency-field" id="d4" data-depends='not json'>d4</div>`;
// L1: a real rule — shown while #dep_src is empty, hidden once it has a value.
const legit = `<input type="text" id="dep_src" value=""><div class="dependency-field" id="l1" data-depends='[{"#dep_src":{"type":"empty"}}]'>legit</div>`;

(async () => {
	const browser = await chromium.launch(launchOptions);
	const page = await browser.newPage();
	const errors = [];
	page.on('pageerror', (e) => errors.push(String(e.message).slice(0, 160)));
	await page.setContent(`<!doctype html><html><head><meta charset="utf-8"><title>rbfw admin XSS</title></head><body>
${legit}${faqClassic}${faqModern}${loose}
<div class="rbfw-tent-types" id="t"><div class="rbfw-rent-type selected" id="tcard" data-rent-type="x" data-rent-type-desc="Rent &lt;b&gt;bikes&lt;/b&gt; &lt;img src=x onerror=${marker}&gt;"><div class="icon"><i></i></div>&lt;img src=x onerror=${marker}&gt;Bike</div><div class="rbfw-rent-type-desc" id="tdesc"></div></div>
<div id="pricing"><div class="rbfw-rent-type" data-rent-type="y" data-rent-type-desc="Stay by &lt;b&gt;night&lt;/b&gt; &lt;img src=x onerror=${marker}&gt;"><div class="icon"></div>&lt;img src=x onerror=${marker}&gt;Resort</div><div class="rbfw-rent-type-desc" id="pdesc"></div></div>
</body></html>`);
	await page.addScriptTag({ path: path.join(wpIncludes, 'jquery.min.js') });
	// mage-options-framework.js also starts sortable and the colour picker.
	await page.addScriptTag({ content: 'jQuery.fn.sortable = function () { return this; }; jQuery.fn.wpColorPicker = function () { return this; };' });
	await page.addScriptTag({ path: path.join(root, 'admin/js/form-field-dependency.js') });
	await page.addScriptTag({ path: path.join(root, 'admin/js/mage-options-framework.js') });
	await page.waitForTimeout(500); // ready handlers + broken-image onerror
	const afterLoad = await page.evaluate(() => window.vhxss || 0);
	const l1Empty = await page.isVisible('#l1');
	await page.fill('#dep_src', 'filled');
	await page.keyboard.press('End');
	await page.waitForTimeout(200);
	const l1Filled = await page.isVisible('#l1');

	// Rent type description box, classic editor (mkb-admin.js) and modern editor.
	const updateDesc = extractBlock('admin/js/mkb-admin.js', 'function rbfwUpdateRentTypeDesc(');
	const modernBlock = extractBlock('admin/js/rbfw-modern-editor.js', "if ($card.length) {\n                var desc = $card");
	const desc = await page.evaluate(([fn, block]) => {
		/* eslint-disable no-new-func */
		new Function('jQuery', fn + '\nrbfwUpdateRentTypeDesc(jQuery("#tcard"));')(window.jQuery);
		new Function('$', '$card', '$pricing', block)(window.jQuery, window.jQuery('#pricing .rbfw-rent-type'), window.jQuery('#pricing'));
		return {
			classicHtml: document.getElementById('tdesc').innerHTML,
			classicName: (document.querySelector('#tdesc strong') || {}).textContent,
			modernHtml: document.getElementById('pdesc').innerHTML,
			modernName: (document.querySelector('#pdesc strong') || {}).textContent,
		};
	}, [updateDesc, modernBlock]);
	await page.waitForTimeout(400);
	const total = await page.evaluate(() => window.vhxss || 0);
	const imgs = await page.evaluate(() => document.querySelectorAll('img').length);

	const results = [
		['D1-D3 no payload ran on load (FAQ answer, loose key, like value)', afterLoad === 0, `vhxss=${afterLoad}`],
		['L1 real dependency rule: shown while source is empty', l1Empty === true, String(l1Empty)],
		['L1 real dependency rule: hidden once source has a value', l1Filled === false, String(l1Filled)],
		['T1 classic rent type box: no payload ran', total === 0, `vhxss=${total}`],
		['T1 classic rent type box: name shown as text', desc.classicName === '<img src=x onerror=' + marker + '>Bike', desc.classicName],
		['T1 classic rent type box: <b> kept, other markup escaped', desc.classicHtml.includes('<b>bikes</b>') && desc.classicHtml.includes('&lt;img src=x'), desc.classicHtml],
		['T2 modern rent type box: name shown as text, <b> kept', desc.modernName === '<img src=x onerror=' + marker + '>Resort' && desc.modernHtml.includes('<b>night</b>') && desc.modernHtml.includes('&lt;img src=x'), desc.modernHtml],
		['No attacker <img> element created', imgs === 0, `${imgs} img`],
		['No script error on the page', errors.length === 0, errors.join(' | ') || 'none'],
	];
	let failed = 0;
	for (const [name, ok, detail] of results) {
		if (!ok) failed++;
		console.log(`${ok ? 'PASS' : 'FAIL'}: ${name}${ok ? '' : ` — ${detail}`}`);
	}
	console.log(`${results.length - failed} passed, ${failed} failed`);
	await browser.close();
	process.exit(failed ? 1 : 0);
})().catch((e) => {
	console.error(e);
	process.exit(1);
});
