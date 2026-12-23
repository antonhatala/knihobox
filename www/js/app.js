const monthsGenitive = ['ledna', 'února', 'března', 'dubna', 'května', 'června', 'července', 'srpna', 'září', 'října', 'listopadu', 'prosince'];
const monthsNominative = ['Leden', 'Únor', 'Březen', 'Duben', 'Květen', 'Červen', 'Červenec', 'Srpen', 'Září', 'Říjen', 'Listopad', 'Prosinec'];

function todayIso() {
	const now = new Date();
	const pad = (n) => String(n).padStart(2, '0');
	return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
}

function dateLabel(precision, value) {
	if (!value) {
		return '';
	}
	if (precision === 'year') {
		return value;
	}
	const [year, month, day] = value.split('-').map(Number);
	if (precision === 'month') {
		return `${monthsNominative[month - 1]} ${year}`;
	}
	const text = `${day}. ${monthsGenitive[month - 1]} ${year}`;
	return value === todayIso() ? `Dnes, ${text}` : text;
}

document.addEventListener('pointerdown', () => {
	document.documentElement.dataset.input = 'pointer';
}, true);

document.addEventListener('keydown', (event) => {
	if (event.key === 'Tab') {
		document.documentElement.dataset.input = 'keyboard';
	}
}, true);

document.addEventListener('click', (event) => {
	const toggle = event.target.closest('[data-toggle-password]');
	if (toggle) {
		const input = toggle.parentElement.querySelector('input');
		input.type = input.type === 'password' ? 'text' : 'password';
	}

	const opener = event.target.closest('[data-dialog-open]');
	if (opener) {
		document.getElementById(opener.dataset.dialogOpen)?.showModal();
	}

	if (event.target.closest('[data-add-open]')) {
		document.getElementById('add-sheet')?.showModal();
	}

	if (event.target instanceof HTMLDialogElement) {
		event.target.close();
	}

	const native = event.target.closest('.date-native');
	if (native && typeof native.showPicker === 'function' && native.tagName === 'INPUT') {
		try {
			native.showPicker();
		} catch {
		}
	}
});

document.addEventListener('input', (event) => {
	const field = event.target.closest('.date-field');
	if (!field) {
		return;
	}
	const label = field.querySelector('[data-date-label]');
	label.textContent = dateLabel(field.dataset.precision, event.target.value);
});

document.addEventListener('submit', (event) => {
	const form = event.target;
	if (!form.matches('[data-once]')) {
		return;
	}
	setTimeout(() => {
		form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach((button) => {
			button.disabled = true;
		});
	});
});

async function resizePhoto(file) {
	try {
		const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
		const scale = Math.min(1, 1600 / Math.max(bitmap.width, bitmap.height));
		const canvas = document.createElement('canvas');
		canvas.width = Math.round(bitmap.width * scale);
		canvas.height = Math.round(bitmap.height * scale);
		canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
		bitmap.close();
		const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.82));
		return blob ?? file;
	} catch {
		return file;
	}
}

async function uploadPhoto(url, fields, file) {
	const body = new FormData();
	for (const [key, value] of Object.entries(fields)) {
		body.append(key, value);
	}
	const photo = await resizePhoto(file);
	body.append('photo', photo, photo === file ? file.name : 'photo.jpg');
	const response = await fetch(url, { method: 'POST', body, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
	const json = await response.json().catch(() => ({ error: 'Fotku nejde nahrát.' }));
	if (json.redirect) {
		location.assign(json.redirect);
		return null;
	}
	return json.error ?? 'Fotku nejde nahrát.';
}

document.addEventListener('change', async (event) => {
	const input = event.target.closest('[data-photo-input]');
	if (!input || !input.files?.length) {
		return;
	}
	const form = input.closest('form');
	const error = form.querySelector('[data-photo-error]');
	error?.classList.add('hidden');
	form.classList.add('is-busy');
	const list = form.querySelector('input[name="list"]:checked')?.value ?? 'read';
	const fields = input.dataset.bookId ? { id: input.dataset.bookId } : { list };
	const url = input.dataset.uploadUrl ?? form.dataset.uploadUrl;
	const message = await uploadPhoto(url, fields, input.files[0]).catch(() => 'Fotku nejde nahrát.');
	input.value = '';
	form.classList.remove('is-busy');
	if (message && error) {
		error.textContent = message;
		error.classList.remove('hidden');
	}
});

function watchPending() {
	const holder = document.querySelector('[data-status-url]');
	const ids = [...document.querySelectorAll('[data-pending-id]')].map((el) => el.dataset.pendingId);
	if (!holder || ids.length === 0) {
		return;
	}
	const started = Date.now();
	const timer = setInterval(async () => {
		if (Date.now() - started > 5 * 60 * 1000) {
			clearInterval(timer);
			return;
		}
		try {
			const response = await fetch(`${holder.dataset.statusUrl}?ids=${ids.join(',')}`, { headers: { Accept: 'application/json' } });
			const { pending } = await response.json();
			if (ids.some((id) => !pending.includes(Number(id)))) {
				clearInterval(timer);
				location.reload();
			}
		} catch {
		}
	}, 4000);
}

watchPending();

function coverFailed(img) {
	if (img.dataset.fallback && img.dataset.fellBack !== '1') {
		img.dataset.fellBack = '1';
		img.src = img.dataset.fallback;
		return;
	}
	const generated = img.nextElementSibling;
	if (generated?.classList.contains('cover-generated')) {
		img.hidden = true;
		generated.hidden = false;
	}
}

document.addEventListener('error', (event) => {
	if (event.target instanceof HTMLImageElement && event.target.classList.contains('cover')) {
		coverFailed(event.target);
	}
}, true);

document.querySelectorAll('img.cover').forEach((img) => {
	if (img.complete && img.naturalWidth === 0 && img.getAttribute('src')) {
		coverFailed(img);
	}
});

document.addEventListener('change', (event) => {
	const select = event.target.closest('[data-year-picker] select');
	if (!select) {
		return;
	}
	if (select.value === '') {
		window.location.href = select.form.action;
		return;
	}
	select.form.requestSubmit();
});

document.querySelectorAll('[data-scroll-end]').forEach((element) => {
	element.scrollLeft = element.scrollWidth;
});

const copyTimers = new WeakMap();

document.addEventListener('click', async (event) => {
	const copy = event.target.closest('[data-copy]');
	if (copy) {
		const label = copy.querySelector('[data-copy-label]');
		try {
			await navigator.clipboard.writeText(copy.dataset.copy);
		} catch {
			copy.parentElement.querySelector('input')?.select();
			return;
		}
		label.textContent = 'Zkopírováno';
		clearTimeout(copyTimers.get(copy));
		copyTimers.set(copy, setTimeout(() => {
			label.textContent = 'Kopírovat';
		}, 2000));
		return;
	}
	const share = event.target.closest('[data-share]');
	if (share) {
		try {
			await navigator.share({ url: share.dataset.share });
		} catch {
		}
	}
});

document.addEventListener('focusin', (event) => {
	if (event.target.matches?.('[data-select-on-focus]')) {
		event.target.select();
	}
});

document.querySelectorAll('[data-share]').forEach((button) => {
	button.hidden = typeof navigator.share !== 'function';
});

document.querySelectorAll('dialog[data-open-on-load]').forEach((dialog) => {
	dialog.showModal();
	history.replaceState(null, '', window.location.pathname);
});

if ('serviceWorker' in navigator) {
	window.addEventListener('load', () => {
		navigator.serviceWorker.register('/sw.js').catch(() => {});
	});
}

document.addEventListener('submit', async (event) => {
	const form = event.target;
	if (!form.matches('[data-clear-offline]') || form.dataset.cleared === '1' || !('caches' in window)) {
		return;
	}
	event.preventDefault();
	try {
		await caches.delete('knihobox-timeline');
	} finally {
		form.dataset.cleared = '1';
		form.requestSubmit(event.submitter);
	}
});

function updateOnline() {
	const offline = !navigator.onLine;
	document.querySelectorAll('[data-offline-pill]').forEach((pill) => {
		pill.hidden = !offline;
	});
	document.querySelectorAll('[data-add-open], [data-online-only]').forEach((button) => {
		button.disabled = offline;
	});
}

window.addEventListener('online', updateOnline);
window.addEventListener('offline', updateOnline);
updateOnline();
