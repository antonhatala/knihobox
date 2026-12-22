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
