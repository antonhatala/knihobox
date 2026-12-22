document.addEventListener('click', (event) => {
	const toggle = event.target.closest('[data-toggle-password]');
	if (toggle) {
		const input = toggle.parentElement.querySelector('input');
		input.type = input.type === 'password' ? 'text' : 'password';
	}
});
