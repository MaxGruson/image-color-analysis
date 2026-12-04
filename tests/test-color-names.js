const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '..');
const php = `
define('ABSPATH', __DIR__);
define('ICA_FILE', __FILE__);
define('ICA_VERSION', 'test');
function __($message, $domain) {
    return array('Dark red' => 'Donkerrood', 'Burgundy' => 'Bordeauxrood')[$message] ?? $message;
}
function plugins_url($path, $file) { return $path; }
function wp_enqueue_style(...$args) {}
function wp_enqueue_script(...$args) {}
function admin_url($path) { return $path; }
function wp_create_nonce($action) { return 'nonce'; }
function wp_localize_script($handle, $object, $data) { echo json_encode($data); }
require $argv[1];
ICA_Admin::assets('settings_page_image-color-analysis');
`;
const icaAdmin = JSON.parse(execFileSync('php', ['-r', php, path.join(root, 'includes', 'class-ica-admin.php')]));

const listeners = {};
const hex = { value: '#123456', classList: { contains: () => false } };
const picker = { value: '#123456', classList: { contains: () => false } };
const name = { value: 'Custom name', classList: { contains: (value) => value === 'ica-name' } };
const row = {
	dataset: {},
	querySelector: (selector) => ({ '.ica-hex': hex, '.ica-picker': picker, '.ica-name': name })[selector],
};
[hex, picker, name].forEach((input) => { input.closest = () => row; });
const document = {
	addEventListener: (type, callback) => { listeners[type] = callback; },
	querySelectorAll: () => [row],
	getElementById: () => null,
};
vm.runInNewContext(fs.readFileSync(path.join(root, 'assets', 'js', 'admin.js'), 'utf8'), { document, icaAdmin });

const changeHex = (value) => {
	hex.value = value;
	listeners.input({ target: hex });
	return name.value;
};
assert.equal(changeHex('#8c0100'), 'Donkerrood');
assert.equal(changeHex('#810021'), 'Bordeauxrood');
assert.equal(changeHex('#ff0101'), 'Red');
assert.equal(changeHex('#add8e7'), 'Light blue');
assert.equal(changeHex('#b9a6ef'), 'Lavender');
assert.equal(changeHex('#c9a3c9'), 'Lilac');
assert.equal(changeHex('#e2735c'), 'Terracotta');
assert.equal(changeHex('#51c979'), 'Emerald');
assert.equal(changeHex('#414040'), 'Charcoal');
assert.equal(changeHex('#010101'), 'Black');
assert.equal(changeHex('#fefefe'), 'White');
assert.equal(picker.value, '#FEFEFE');

name.value = 'My white';
listeners.input({ target: name });
listeners.input({ target: hex });
assert.equal(name.value, 'My white');
assert.equal(changeHex('#invalid'), 'My white');
picker.value = '#810021';
listeners.input({ target: picker });
assert.equal(hex.value, '#810021');
assert.equal(name.value, 'Bordeauxrood');
console.log('Colour name suggestion tests passed.');
