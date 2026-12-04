/* global icaAdmin */
(() => {
	'use strict';

	const request = async (data) => {
		const body = new URLSearchParams({ ...data, nonce: icaAdmin.nonce });
		const response = await fetch(icaAdmin.ajax, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body,
		});
		const result = await response.json();
		if (!response.ok || !result.success) {
			throw new Error(result.data?.message || icaAdmin.error);
		}
		return result.data;
	};

	// Keep this conversion in sync with ICA_Extractor::oklab() used by palette matching.
	const oklab = (hex) => {
		const [r, g, b] = [1, 3, 5].map((offset) => {
			const value = parseInt(hex.slice(offset, offset + 2), 16) / 255;
			return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
		});
		const l = Math.cbrt(0.4122214708 * r + 0.5363325363 * g + 0.0514459929 * b);
		const m = Math.cbrt(0.2119034982 * r + 0.6806995451 * g + 0.1073969566 * b);
		const s = Math.cbrt(0.0883024619 * r + 0.2817188376 * g + 0.6299787005 * b);
		return [
			0.2104542553 * l + 0.7936177850 * m - 0.0040720468 * s,
			1.9779984951 * l - 2.4285922050 * m + 0.4505937099 * s,
			0.0259040371 * l + 0.7827717662 * m - 0.8086757660 * s,
		];
	};
	const namedColors = Object.entries(icaAdmin.colorNames).map(([hex, name]) => ({ name, lab: oklab(hex) }));
	const suggestName = (hex) => {
		const lab = oklab(hex);
		return namedColors.reduce((closest, candidate) => {
			const distance = candidate.lab.reduce((sum, value, index) => sum + (value - lab[index]) ** 2, 0);
			return distance < closest.distance ? { name: candidate.name, distance } : closest;
		}, { name: '', distance: Infinity }).name;
	};

	document.addEventListener('input', (event) => {
		const row = event.target.closest('.ica-palette-row');
		if (!row) return;
		if (event.target.classList.contains('ica-name')) return;
		const hex = row.querySelector('.ica-hex');
		const picker = row.querySelector('.ica-picker');
		if (event.target === picker) hex.value = picker.value.toUpperCase();
		if (!/^#[0-9a-f]{6}$/i.test(hex.value)) return;
		const normalized = hex.value.toUpperCase();
		picker.value = normalized;
		if (row.dataset.previousHex !== normalized) {
			row.querySelector('.ica-name').value = suggestName(normalized);
			row.dataset.previousHex = normalized;
		}
	});

	document.querySelectorAll('.ica-palette-row').forEach((row) => {
		row.dataset.previousHex = row.querySelector('.ica-hex').value.toUpperCase();
	});

	document.addEventListener('click', async (event) => {
		const action = event.target.closest('.ica-action');
		if (action) {
			const container = action.closest('.ica-attachment');
			const message = container.querySelector('.ica-result');
			container.querySelectorAll('button').forEach((button) => { button.disabled = true; });
			try {
				const result = await request({
					action: 'ica_attachment',
					id: container.dataset.id,
					operation: action.dataset.operation,
					...Object.fromEntries(Array.from(container.querySelectorAll('.ica-override'), (select) => [select.dataset.color, select.value])),
				});
				const wrapper = document.createElement('div');
				wrapper.innerHTML = result.html;
				wrapper.firstElementChild.querySelector('.ica-result').textContent = result.message;
				container.replaceWith(wrapper.firstElementChild);
			} catch (error) {
				message.textContent = error.message;
				container.querySelectorAll('button').forEach((button) => { button.disabled = false; });
			}
			return;
		}

		if (event.target.closest('.ica-remove')) {
			event.target.closest('.ica-palette-row').remove();
		}
		if (event.target.closest('#ica-add')) {
			const palette = document.getElementById('ica-palette');
			const index = Date.now().toString() + Math.random().toString().slice(2);
			const row = document.createElement('tr');
			row.className = 'ica-palette-row';
			row.dataset.previousHex = '#000000';
			const name = document.createElement('input');
			name.className = 'ica-name';
			name.name = `palette[${index}][name]`;
			name.required = true;
			name.setAttribute('aria-label', icaAdmin.name);
			name.value = suggestName('#000000');
			const hex = document.createElement('input');
			hex.className = 'ica-hex';
			hex.name = `palette[${index}][hex]`;
			hex.pattern = '#[0-9a-fA-F]{6}';
			hex.required = true;
			hex.value = '#000000';
			hex.setAttribute('aria-label', icaAdmin.hex);
			const picker = document.createElement('input');
			picker.className = 'ica-picker';
			picker.type = 'color';
			picker.value = '#000000';
			picker.setAttribute('aria-label', icaAdmin.picker);
			const remove = document.createElement('button');
			remove.type = 'button';
			remove.className = 'button ica-remove';
			remove.textContent = icaAdmin.remove;
			[name, [hex, picker], remove].forEach((contents) => {
				const cell = document.createElement('td');
				cell.append(...(Array.isArray(contents) ? contents : [contents]));
				row.append(cell);
			});
			palette.append(row);
		}
		const button = event.target.closest('.ica-batch');
		if (button) {
			button.disabled = true;
			try {
				const data = await request({
					action: 'ica_batch',
					command: button.dataset.command,
					type: document.getElementById('ica-batch-type').value,
					size: document.getElementById('ica-size').value,
				});
				showBatch(data);
			} catch (error) {
				document.getElementById('ica-batch-status').textContent = error.message;
			} finally {
				button.disabled = false;
			}
		}
	});

	if (icaAdmin.mediaBatch) {
		const form = document.getElementById('posts-filter');
		const message = document.createElement('span');
		message.setAttribute('role', 'status');
		message.setAttribute('aria-live', 'polite');
		let starting = false;
		const startMediaBatch = async (selected) => {
			if (starting) return;
			starting = true;
			message.textContent = '';
			try {
				await request({ action: 'ica_batch', command: 'start', type: 'regenerate', size: '5', selected: JSON.stringify(selected) });
				message.textContent = icaAdmin.mediaBatch.started;
			} catch (error) {
				message.textContent = error.message;
			} finally {
				starting = false;
			}
		};
		if (form) {
			const selects = form.querySelectorAll('#bulk-action-selector-top, #bulk-action-selector-bottom');
			selects.forEach((select) => {
				const option = document.createElement('option');
				option.value = 'ica_regenerate';
				option.textContent = icaAdmin.mediaBatch.label;
				option.title = icaAdmin.mediaBatch.help;
				select.append(option);
			});
			selects[0].closest('.bulkactions').classList.remove('hidden');
			selects[0].parentNode.append(message);
			const handleApply = (event) => {
				const submitter = event.type === 'submit' ? event.submitter : event.target;
				if (!submitter || !['doaction', 'doaction2'].includes(submitter.id)) return;
				const selector = submitter.id === 'doaction2' ? '#bulk-action-selector-bottom' : '#bulk-action-selector-top';
				if (form.querySelector(selector).value !== 'ica_regenerate') return;
				event.preventDefault();
				event.stopPropagation();
				submitter.parentNode.append(message);
				const selected = Array.from(form.querySelectorAll('input[name="media[]"]:checked'), (input) => input.value);
				startMediaBatch(selected);
			};
			form.addEventListener('click', handleApply, true);
			form.addEventListener('submit', handleApply, true);
		} else {
			const addGridAction = () => {
				const toggle = document.querySelector('.select-mode-toggle-button');
				if (!toggle) return false;
				const button = document.createElement('button');
				button.type = 'button';
				button.className = 'button media-button';
				button.textContent = icaAdmin.mediaBatch.label;
				button.title = icaAdmin.mediaBatch.help;
				message.className = 'media-button';
				toggle.after(button, message);
				button.addEventListener('click', () => {
					const selection = window.wp.media.frames.browse.state().get('selection');
					startMediaBatch(selection.map((attachment) => attachment.id));
				});
				return true;
			};
			if (!addGridAction()) {
				const observer = new MutationObserver(() => { if (addGridAction()) observer.disconnect(); });
				observer.observe(document.body, { childList: true, subtree: true });
			}
		}
	}

	function showBatch(data) {
		const status = document.getElementById('ica-batch-status');
		if (!status) return;
		status.textContent = data.status
			? icaAdmin.batchStatus.replace('%1$s', icaAdmin.statuses[data.status] || data.status).replace('%2$d', data.processed)
				.replace('%3$d', Math.max(0, data.total - data.processed)).replace('%4$d', data.failed.length)
			: icaAdmin.noBatch;
		if (data.worker_error) status.textContent += ` ${data.worker_error}`;
		const active = data.status === 'running' || data.status === 'paused';
		document.getElementById('ica-batch-type').disabled = active;
		document.querySelectorAll('.ica-batch').forEach((button) => {
			const command = button.dataset.command;
			button.hidden = !(
				(command === 'start' && !active) ||
				(command === 'pause' && data.status === 'running') ||
				(command === 'resume' && data.status === 'paused') ||
				(command === 'retry' && data.status === 'complete' && data.failed.length > 0) ||
				(command === 'cancel' && active)
			);
		});
	}

	async function poll() {
		if (!document.getElementById('ica-batch-status')) return;
		try {
			showBatch(await request({ action: 'ica_batch', command: 'status' }));
		} catch (error) {
			document.getElementById('ica-batch-status').textContent = error.message;
		}
		setTimeout(poll, 5000);
	}
	poll();
})();
