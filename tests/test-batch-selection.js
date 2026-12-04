const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '..', 'assets', 'js', 'admin.js'), 'utf8');

async function checkAction(view, ids, selectorId = 'doaction') {
	let submitted;
	const listeners = {};
	const select = () => ({ value: '-1', append(option) { this.option = option; }, closest: () => ({ classList: { remove() {} } }), parentNode: { append() {} } });
	const top = select();
	const bottom = select();
	const form = {
		querySelectorAll: (selector) => selector.startsWith('#bulk-') ? [top, bottom] : ids.map((value) => ({ value })),
		querySelector: (selector) => selector.endsWith('bottom') ? bottom : top,
		addEventListener: (type, callback) => { listeners[type] = callback; },
	};
	let gridButton;
	const toggle = { after(button) { gridButton = button; } };
	const document = {
		body: {},
		addEventListener() {},
		querySelectorAll: () => [],
		querySelector: () => view === 'grid' ? toggle : null,
		getElementById: (id) => id === 'posts-filter' && view === 'list' ? form : null,
		createElement: () => ({
			setAttribute() {},
			addEventListener: (type, callback) => { listeners.grid = callback; },
		}),
	};
	const window = { wp: { media: { frames: { browse: { state: () => ({
		get: () => ids.map((id) => ({ id })),
	}) } } } } };
	const fetch = async (url, options) => {
		submitted = options.body;
		return { ok: true, json: async () => ({ success: true, data: {} }) };
	};
	const icaAdmin = { colorNames: {}, nonce: 'test', mediaBatch: { label: 'Regenerate', help: 'Help', started: 'Started' } };
	vm.runInNewContext(script, { document, window, fetch, URLSearchParams, icaAdmin });
	if (view === 'grid') {
		assert.equal(gridButton.textContent, 'Regenerate');
		listeners.grid();
	} else {
		assert.equal(top.option.value, 'ica_regenerate');
		assert.equal(bottom.option.value, 'ica_regenerate');
		(selectorId === 'doaction2' ? bottom : top).value = 'ica_regenerate';
		let prevented = false;
		listeners.click({ type: 'click', target: { id: selectorId, parentNode: { append() {} } }, preventDefault() { prevented = true; }, stopPropagation() {} });
		assert.equal(prevented, true);
	}
	await new Promise((resolve) => setImmediate(resolve));
	assert.equal(submitted.get('selected'), JSON.stringify(ids));
	assert.equal(submitted.get('type'), 'regenerate');
}

(async () => {
	await checkAction('grid', [7, 2]);
	await checkAction('grid', []);
	await checkAction('list', ['3', '5']);
	await checkAction('list', [], 'doaction2');
	console.log('Media selection tests passed.');
})().catch((error) => { console.error(error); process.exitCode = 1; });
