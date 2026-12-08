/* global icaCarbon */
(() => {
	'use strict';

	const cf = window.cf;
	const { createElement: h, useEffect, useRef, useState } = cf.vendor['@wordpress/element'];
	const HEX = /^#[0-9A-F]{6}$/i;
	const upper = (value) => String(value || '').toUpperCase();

	/**
	 * Derive the linked image input name from this field's input name, e.g.
	 * "cf[_complex][0][_color]" + "image" becomes "cf[_complex][0][_image]".
	 */
	function siblingName(name, baseName, imageField) {
		const match = /\[([^[\]]*)\]$/.exec(name);
		const last = match ? match[1] : name;
		const prefix = last.endsWith(baseName) ? last.slice(0, last.length - baseName.length) : '';
		return match ? `${name.slice(0, match.index)}[${prefix}${imageField}]` : prefix + imageField;
	}

	// The nearest matching input wins, so complex groups and blocks resolve to their own image.
	function findInput(start, name) {
		const selector = `input[name="${CSS.escape(name)}"]`;
		for (let node = start; node; node = node.parentElement) {
			const input = node.querySelector(selector);
			if (input) return input;
		}
		return null;
	}

	function Swatches({ entries, value, onSelect, label }) {
		return h('div', { className: 'ica-color__swatches', role: 'group', 'aria-label': label },
			entries.map((entry) => h('button', {
				key: entry.hex,
				type: 'button',
				className: 'ica-color__swatch',
				title: entry.hex,
				'aria-pressed': entry.hex === value,
				onClick: () => onSelect(entry.hex),
			},
			h('span', { className: 'ica-color__chip', style: { backgroundColor: entry.hex }, 'aria-hidden': true }),
			h('span', { className: 'ica-color__name' }, entry.name)))
		);
	}

	function IcaColorField({ id, name, value, field, onChange }) {
		const root = useRef(null);
		const current = HEX.test(value) ? upper(value) : '';
		const [attachmentId, setAttachmentId] = useState(field.imageField ? 0 : Number(field.attachmentId) || 0);
		const [matches, setMatches] = useState([]);
		const [palette, setPalette] = useState(icaCarbon.palette);
		const [message, setMessage] = useState('');
		const [refresh, setRefresh] = useState(0);
		const [loaded, setLoaded] = useState(false);
		const [source, setSource] = useState('');
		const [hexText, setHexText] = useState(current);

		useEffect(() => setHexText(current), [current]);

		// Follow the linked image field, which may mount or change after this field.
		useEffect(() => {
			if (!field.imageField || !root.current) return undefined;
			const target = siblingName(name, field.base_name, field.imageField);
			const scope = root.current.closest('.postbox, form') || root.current.ownerDocument.body;
			const update = () => {
				const input = root.current && findInput(root.current, target);
				setAttachmentId(input ? Number(input.value) || 0 : 0);
			};
			const observer = new MutationObserver(update);
			observer.observe(scope, { subtree: true, childList: true, attributes: true, attributeFilter: ['value'] });
			scope.addEventListener('change', update);
			update();
			return () => { observer.disconnect(); scope.removeEventListener('change', update); };
		}, [name, field.base_name, field.imageField]);

		// Ignore responses for a previous image after the selection changes.
		useEffect(() => {
			let cancelled = false;
			setMatches([]);
			setLoaded(false);
			if (!attachmentId) {
				setMessage(field.imageField ? icaCarbon.selectImage : icaCarbon.noSource);
				setLoaded(true);
				return () => { cancelled = true; };
			}
			setMessage(icaCarbon.loading);
			const body = new URLSearchParams({ action: 'ica_suggestions', nonce: icaCarbon.nonce, id: attachmentId });
			fetch(icaCarbon.ajax, { method: 'POST', credentials: 'same-origin', body })
				.then(async (response) => {
					const data = await response.json();
					if (!response.ok || !data.success) throw new Error((data.data && data.data.message) || icaCarbon.error);
					return data.data;
				})
				.then((data) => {
					if (cancelled) return;
					setMatches(data.matches.map((match) => ({ hex: upper(match.color), name: match.name })));
					setPalette(data.palette);
					setMessage(data.matches.length ? '' : icaCarbon.empty);
					setLoaded(true);
				})
				.catch((error) => {
					if (cancelled) return;
					setMessage(error.message || icaCarbon.error);
					setLoaded(true);
				});
			return () => { cancelled = true; };
		}, [attachmentId, refresh, field.imageField]);

		const setCustomHex = (hex) => {
			setHexText(hex);
			if (HEX.test(hex)) onChange(id, upper(hex));
		};

		const paletteEntries = palette.map((entry) => ({ hex: upper(entry.hex), name: entry.name }));
		const known = matches.find((entry) => entry.hex === current) || paletteEntries.find((entry) => entry.hex === current);

		// Until the editor picks a source, open the one that holds the saved colour.
		let autoSource = 'suggested';
		if (current && !known && field.customColors) autoSource = 'custom';
		else if (current && known && loaded && !matches.some((entry) => entry.hex === current)) autoSource = 'palette';
		const active = source || autoSource;

		const panels = {
			suggested: () => h('div', { className: 'ica-color__panel' },
				message ? h('p', { className: 'ica-color__message', 'aria-live': 'polite' }, message) : null,
				matches.length ? h(Swatches, { entries: matches, value: current, onSelect: (hex) => onChange(id, hex), label: icaCarbon.suggestions }) : null,
				attachmentId ? h('button', { type: 'button', className: 'button-link ica-color__refresh', onClick: () => setRefresh(refresh + 1) }, icaCarbon.refresh) : null
			),
			palette: () => h('div', { className: 'ica-color__panel ica-color__panel--palette' },
				icaCarbon.paletteError ? h('p', { className: 'ica-color__message', role: 'alert' }, icaCarbon.paletteError) : null,
				h(Swatches, { entries: paletteEntries, value: current, onSelect: (hex) => onChange(id, hex), label: icaCarbon.paletteLabel })
			),
			custom: () => h('div', { className: 'ica-color__panel ica-color__custom-inputs' },
				h('input', {
					type: 'color',
					value: (current || '#000000').toLowerCase(),
					'aria-label': icaCarbon.custom,
					onChange: (event) => setCustomHex(event.target.value),
				}),
				h('input', {
					type: 'text',
					className: 'ica-color__hex',
					value: hexText,
					maxLength: 7,
					placeholder: '#000000',
					'aria-label': icaCarbon.customHex,
					onChange: (event) => setCustomHex(event.target.value.trim()),
				})
			),
		};
		const sources = [
			{ key: 'suggested', label: icaCarbon.suggestions },
			{ key: 'palette', label: icaCarbon.paletteLabel },
		];
		if (field.customColors) sources.push({ key: 'custom', label: icaCarbon.custom });

		return h('div', { className: 'ica-color', ref: root },
			h('input', { type: 'hidden', id, name, value: current }),
			h('div', { className: 'ica-color__current' },
				h('span', { className: `ica-color__chip ica-color__chip--small${current ? '' : ' is-empty'}`, style: current ? { backgroundColor: current } : null, 'aria-hidden': true }),
				h('span', null, `${icaCarbon.selected}: `, current ? h('strong', null, known ? known.name : icaCarbon.custom, ` (${current})`) : icaCarbon.none),
				current ? h('button', { type: 'button', className: 'button-link ica-color__clear', onClick: () => onChange(id, '') }, icaCarbon.clear) : null
			),
			h('div', { className: 'ica-color__sources' },
				sources.map((entry) => h('div', { key: entry.key, className: `ica-color__source${entry.key === active ? ' is-active' : ''}` },
					h('label', { className: 'ica-color__source-label' },
						// Unnamed so the choice of source is never submitted with the post.
						h('input', { type: 'radio', checked: entry.key === active, onChange: () => setSource(entry.key) }),
						` ${entry.label}`
					),
					entry.key === active ? panels[entry.key]() : null
				))
			)
		);
	}

	cf.core.registerFieldType('ica_color', IcaColorField);
})();
