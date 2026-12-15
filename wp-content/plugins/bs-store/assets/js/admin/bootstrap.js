// Shared behaviour of the store's admin pages: delete confirmation and the media-library file picker.
document.addEventListener('click', (event) => {
	const target = event.target instanceof Element ? event.target : null;
	if (!target) {
		return;
	}

	const link = target.closest('[data-bs-store-confirm]');
	// eslint-disable-next-line no-alert -- a native confirm is enough for a delete link.
	if (link && !window.confirm(link.getAttribute('data-bs-store-confirm'))) {
		event.preventDefault();
		return;
	}

	const field = target.closest('[data-bs-store-media]');
	if (!field) {
		return;
	}
	const input = field.querySelector('input[type="hidden"]');
	const preview = field.querySelector('[data-bs-store-media-preview]');
	if (target.closest('[data-bs-store-media-remove]')) {
		input.value = '0';
		preview.textContent = '';
	} else if (target.closest('[data-bs-store-media-choose]')) {
		const frame = window.wp.media({ multiple: false });
		frame.on('select', () => {
			const file = frame.state().get('selection').first().toJSON();
			input.value = String(file.id);
			preview.textContent = '';
			if (file.type === 'image') {
				const image = document.createElement('img');
				image.src = file.sizes && file.sizes.thumbnail ? file.sizes.thumbnail.url : file.url;
				image.alt = file.alt || '';
				image.width = 80;
				preview.append(image);
			} else {
				preview.textContent = file.filename;
			}
		});
		frame.open();
	}
});

// Lists: a filter or "per page" choice applies at once (the list's own GET form, so the bulk button is not used).
document.addEventListener('change', (event) => {
	const control = event.target instanceof Element ? event.target.closest('[data-bs-store-autosubmit]') : null;
	if (control && control.form) {
		control.form.requestSubmit();
	}
});

// Row menus (<details>): only one open at a time; a click outside or Escape closes it.
const closeRowMenus = (keep) => {
	document.querySelectorAll('.bs-store-rowmenu__more[open]').forEach((menu) => {
		if (menu !== keep) {
			menu.open = false;
		}
	});
};
document.addEventListener('click', (event) => {
	const target = event.target instanceof Element ? event.target : null;
	closeRowMenus(target ? target.closest('.bs-store-rowmenu__more') : null);
});
document.addEventListener('keydown', (event) => {
	if (event.key !== 'Escape') {
		return;
	}
	const open = document.querySelector('.bs-store-rowmenu__more[open]');
	if (open) {
		open.open = false;
		open.querySelector('summary').focus();
	}
});

// A long job in steps (Images → Regenerate thumbnails) goes on by itself: its "Continue" form is sent after each step.
document.querySelectorAll('form[data-bs-store-continue]').forEach((form) => {
	window.setTimeout(() => form.requestSubmit(), 300);
});
