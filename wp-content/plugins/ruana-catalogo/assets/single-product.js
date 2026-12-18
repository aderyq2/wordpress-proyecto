(() => {
	'use strict';

	const initDetails = () => {
		document.querySelectorAll('[data-ruana-detail-toggle]').forEach((button) => {
			button.addEventListener('click', () => {
				const panel = document.getElementById(
					button.getAttribute('aria-controls')
				);

				if (!panel) return;

				const open = button.getAttribute('aria-expanded') === 'true';

				button.setAttribute('aria-expanded', String(!open));
				panel.hidden = open;

				button
					.closest('.ruana-product-details__item')
					?.classList.toggle('is-open', !open);

				const icon = button.querySelector('.dashicons');

				if (icon) {
					icon.classList.toggle('dashicons-minus', !open);
					icon.classList.toggle('dashicons-plus-alt2', open);
				}
			});
		});
	};

	const initGallery = () => {
		document
			.querySelectorAll('.ruana-single-product .woocommerce-product-gallery')
			.forEach((gallery) => {

				const thumbnails = () =>
					Array.from(
						gallery.querySelectorAll('.flex-control-thumbs li')
					);

				if (gallery.querySelector('[data-ruana-single-gallery-nav]')) {
					return;
				}

				const nav = document.createElement('div');

				nav.className = 'ruana-single-gallery-nav';
				nav.dataset.ruanaSingleGalleryNav = '';

				nav.innerHTML = `
					<button
						type="button"
						data-direction="-1"
						aria-label="Imagen anterior"
					>
						<span
							class="dashicons dashicons-arrow-left-alt2"
							aria-hidden="true"
						></span>
					</button>

					<button
						type="button"
						data-direction="1"
						aria-label="Imagen siguiente"
					>
						<span
							class="dashicons dashicons-arrow-right-alt2"
							aria-hidden="true"
						></span>
					</button>
				`;

				gallery.append(nav);

				nav.addEventListener('click', (event) => {
					const button = event.target.closest(
						'button[data-direction]'
					);

					if (!button) return;

					const items = thumbnails();

					if (items.length < 2) return;

					let current = items.findIndex((item) =>
						item
							.querySelector('img')
							?.classList.contains('flex-active')
					);

					if (current < 0) current = 0;

					const next =
						(
							current +
							Number(button.dataset.direction) +
							items.length
						) % items.length;

					items[next].querySelector('img')?.click();
				});
			});
	};

	const init = () => {
		initDetails();
		initGallery();
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init, { once: true });
	} else {
		init();
	}
})();