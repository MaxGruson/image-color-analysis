/* global wp, icaCarbon */
(() => {
	'use strict';

	const { createElement: h, Fragment, useEffect, useRef, useState } = wp.element;

	const withSuggestions = (Original) => (props) => {
		const classes = props.field.classes || [];
		if (!classes.includes('ica-color-field')) {
			return h(Original, props);
		}
		return h(LinkedColor, { Original, fieldProps: props });
	};

	function LinkedColor({ Original, fieldProps }) {
		const marker = fieldProps.field.classes.find((name) => name.startsWith('ica-source-'));
		const fixed = fieldProps.field.classes.find((name) => name.startsWith('ica-attachment-'));
		const root = useRef(null);
		const [attachmentId, setAttachmentId] = useState(fixed ? Number(fixed.slice('ica-attachment-'.length)) : 0);
		const [matches, setMatches] = useState([]);
		const [palette, setPalette] = useState(icaCarbon.palette);
		const [refresh, setRefresh] = useState(0);
		const [message, setMessage] = useState('');

		// Track the image field within the same container or complex-field group.
		useEffect(() => {
			if (!marker || !root.current) return undefined;
			const scope = root.current.closest('.cf-complex__group') || root.current.closest('.cf-container') || root.current.closest('.postbox');
			if (!scope) {
				setMessage(icaCarbon.error);
				return undefined;
			}
			const update = () => {
				const input = scope.querySelector(`.cf-image.${marker} input[type="hidden"]`);
				setAttachmentId(input ? Number(input.value) || 0 : 0);
			};
			const observer = new MutationObserver(update);
			observer.observe(scope, { subtree: true, childList: true, attributes: true, attributeFilter: ['value'] });
			scope.addEventListener('change', update);
			update();
			return () => { observer.disconnect(); scope.removeEventListener('change', update); };
		}, [marker]);

		// Ignore responses from a previous image after the selection changes.
		useEffect(() => {
			let cancelled = false;
			setMatches([]);
			if (!attachmentId) {
				setMessage(icaCarbon.selectImage);
				return () => { cancelled = true; };
			}
			setMessage('');
			const body = new URLSearchParams({ action: 'ica_suggestions', nonce: icaCarbon.nonce, id: attachmentId });
			fetch(icaCarbon.ajax, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body,
			})
				.then(async (response) => {
					const data = await response.json();
					if (!response.ok || !data.success) throw new Error(data.data?.message || icaCarbon.error);
					return data.data;
				})
				.then((data) => {
					if (!cancelled) {
						setMatches(data.matches);
						setPalette(data.palette);
						setMessage(data.matches.length ? '' : icaCarbon.empty);
					}
				})
				.catch((error) => { if (!cancelled) setMessage(error.message); });
			return () => { cancelled = true; };
		}, [attachmentId, refresh]);

		const choose = (hex) => fieldProps.onChange(fieldProps.id, hex);
		const selected = palette.find((entry) => entry.hex.toUpperCase() === String(fieldProps.value).toUpperCase());
		const button = (entry, key) => h('button', {
			key,
			type: 'button',
			className: 'button ica-color-choice',
			onClick: () => choose(entry.hex),
			'aria-pressed': fieldProps.value === entry.hex,
		}, h('span', { className: 'ica-swatch', style: { backgroundColor: entry.hex }, 'aria-hidden': true }), ` ${entry.label}`);

		return h(Fragment, null,
			h('div', { className: 'ica-carbon-original' }, h(Original, fieldProps)),
			h('div', { className: 'ica-carbon', ref: root },
				h('p', null, h('strong', null, icaCarbon.selected), ': ',
					fieldProps.value ? h(Fragment, null, h('span', { className: 'ica-swatch', style: { backgroundColor: fieldProps.value }, 'aria-hidden': true }), ` ${selected ? selected.name : icaCarbon.unknown}`) : icaCarbon.none
				),
				h('button', { type: 'button', className: 'button', disabled: !fieldProps.value, onClick: () => choose('') }, icaCarbon.clear),
				h('p', null, h('strong', null, icaCarbon.suggestions)),
				h('button', { type: 'button', className: 'button', disabled: !attachmentId, onClick: () => setRefresh(refresh + 1) }, icaCarbon.refresh),
				h('p', { 'aria-live': 'polite' }, message),
				h('div', null, matches.map((match, index) => button({ hex: match.color, label: match.name }, index))),
				h('p', null, h('strong', null, icaCarbon.paletteLabel)),
				icaCarbon.paletteError ? h('p', { role: 'alert' }, icaCarbon.paletteError) : null,
				h('div', null, palette.map((entry) => button({ hex: entry.hex, label: entry.name }, entry.hex)))
			)
		);
	}

	wp.hooks.addFilter('carbon-fields.color.metabox', 'image-color-analysis/linked-color', withSuggestions);
	wp.hooks.addFilter('carbon-fields.color.block', 'image-color-analysis/linked-color', withSuggestions);
})();
