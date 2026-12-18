(function () {
	'use strict';

	function updateCatalogProgress() {
		document.querySelectorAll('[data-ruana-catalog-progress]').forEach(function (progress) {
			var total = parseInt(progress.dataset.total || '0', 10);
			var loop = document.querySelector('.elementor-loop-container');
			var visible = loop ? loop.querySelectorAll(':scope > .e-loop-item, :scope > [data-elementor-type="loop-item"]').length : 0;
			if (!visible) visible = Math.min(parseInt(progress.dataset.perPage || '30', 10), total);
			visible = Math.min(visible, total);
			var visibleNode = progress.querySelector('[data-ruana-progress-visible]');
			if (visibleNode) visibleNode.textContent = String(visible);

			var remaining = Math.max(0, total - visible);
			var loopWidget = document.querySelector('.elementor-widget-loop-grid');
			var button = loopWidget ? loopWidget.querySelector('.elementor-button') : null;
			var buttonText = button ? button.querySelector('.elementor-button-text') : null;
			if (button && progress.parentNode !== button.parentNode) {
				button.parentNode.insertBefore(progress, button);
			}
			if (buttonText && remaining > 0) {
				buttonText.textContent = 'VER OTROS ' + remaining + (remaining === 1 ? ' PRODUCTO' : ' PRODUCTOS');
			}
		});
	}

	function scheduleCatalogProgress() {
		if (scheduleCatalogProgress.pending) return;
		scheduleCatalogProgress.pending = true;
		window.requestAnimationFrame(function () {
			scheduleCatalogProgress.pending = false;
			updateCatalogProgress();
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		scheduleCatalogProgress();
		var loop = document.querySelector('.elementor-loop-container');
		if (loop && window.MutationObserver && !loop.dataset.ruanaProgressObserved) {
			loop.dataset.ruanaProgressObserved = 'true';
			new MutationObserver(scheduleCatalogProgress).observe(loop, { childList: true });
		}
	});

	function initialiseGallery(gallery) {
		if (gallery.dataset.ruanaGalleryReady === 'true') return;

		var slides = Array.from(gallery.querySelectorAll('.ruana-product-gallery__slide'));
		var dots = Array.from(gallery.querySelectorAll('.ruana-product-gallery__dot'));
		var progressSegments = Array.from(gallery.querySelectorAll('.ruana-product-gallery__progress-segment'));
		var current = 0;
		var touchStartX = 0;

		if (slides.length < 2) {
			if (progressSegments.length) {
				progressSegments.forEach(function (segment, index) {
					segment.classList.toggle('is-active', index === 0);
				});
			}
			gallery.dataset.ruanaGalleryReady = 'true';
			return;
		}

		function updateProgress() {
			if (!progressSegments.length) return;
			var activeCount = Math.max(1, current + 1);
			progressSegments.forEach(function (segment, index) {
				var active = index < activeCount;
				segment.classList.toggle('is-active', active);
				segment.style.opacity = active ? '1' : '0.35';
			});
		}

		function show(index) {
			current = (index + slides.length) % slides.length;
			slides.forEach(function (slide, slideIndex) {
				var active = slideIndex === current;
				slide.classList.toggle('is-active', active);
				slide.setAttribute('aria-hidden', active ? 'false' : 'true');
				if (active) slide.removeAttribute('tabindex');
				else slide.setAttribute('tabindex', '-1');
			});
			dots.forEach(function (dot, dotIndex) {
				var active = dotIndex === current;
				dot.classList.toggle('is-active', active);
				if (active) dot.setAttribute('aria-current', 'true');
				else dot.removeAttribute('aria-current');
			});
			updateProgress();
		}

		gallery.addEventListener('mouseenter', function () {
			if (slides.length > 1) show(1);
		});

		gallery.addEventListener('mouseleave', function () {
			if (slides.length > 1) show(0);
		});

		gallery.addEventListener('click', function (event) {
			var previous = event.target.closest('[data-ruana-gallery-prev]');
			var next = event.target.closest('[data-ruana-gallery-next]');
			var dot = event.target.closest('[data-ruana-slide]');
			if (previous) { event.preventDefault(); show(current - 1); }
			else if (next) { event.preventDefault(); show(current + 1); }
			else if (dot) { event.preventDefault(); show(parseInt(dot.dataset.ruanaSlide, 10)); }
		});

		gallery.addEventListener('touchstart', function (event) {
			touchStartX = event.changedTouches[0].clientX;
		}, { passive: true });

		gallery.addEventListener('touchend', function (event) {
			var distance = event.changedTouches[0].clientX - touchStartX;
			if (Math.abs(distance) >= 45) show(current + (distance < 0 ? 1 : -1));
		}, { passive: true });

		show(0);
		gallery.dataset.ruanaGalleryReady = 'true';
	}

	var galleryObserver = window.IntersectionObserver ? new IntersectionObserver(function (entries, observer) {
		entries.forEach(function (entry) {
			if (!entry.isIntersecting) return;
			observer.unobserve(entry.target);
			entry.target.removeAttribute('data-ruana-gallery-observing');
			initialiseGallery(entry.target);
		});
	}, { rootMargin: '240px 0px' }) : null;

	function galleryIsVisible(gallery) {
		return !gallery.closest('[hidden]') && gallery.getClientRects().length > 0;
	}

	function queueGallery(gallery) {
		if (gallery.dataset.ruanaGalleryReady === 'true' || gallery.hasAttribute('data-ruana-gallery-observing')) return;
		if (!galleryIsVisible(gallery)) {
			gallery.dataset.ruanaGalleryDeferred = 'true';
			return;
		}
		delete gallery.dataset.ruanaGalleryDeferred;
		if (!galleryObserver) { initialiseGallery(gallery); return; }
		gallery.setAttribute('data-ruana-gallery-observing', 'true');
		galleryObserver.observe(gallery);
	}

	function initialiseAll(scope) {
		(scope || document).querySelectorAll('[data-ruana-product-gallery]').forEach(queueGallery);
	}

	window.RuanaInitialiseProductGalleries = initialiseAll;

	function initialiseFilters(shell) {
		if (shell.dataset.ruanaFiltersReady === 'true') return;

		var trigger = shell.querySelector('[data-ruana-filter-open]');
		var panel = shell.querySelector('.ruana-filters');
		var backdrop = shell.querySelector('.ruana-filter-backdrop');
		var form = shell.querySelector('.ruana-filters__form');
		var submit = shell.querySelector('.ruana-filters__submit');
		var lastFocus = null;

		if (!trigger || !panel || !backdrop || !form) return;

		function focusableElements() {
			return Array.from(panel.querySelectorAll('button:not([disabled]), a[href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'))
				.filter(function (element) { return !element.hidden && element.offsetParent !== null; });
		}

		function open() {
			lastFocus = document.activeElement;
			backdrop.hidden = false;
			shell.classList.add('is-open');
			panel.setAttribute('aria-hidden', 'false');
			document.documentElement.classList.add('ruana-filters-open');
			var closeButton = panel.querySelector('[data-ruana-filter-close]');
			if (closeButton) closeButton.focus({ preventScroll: true });
		}

		function close() {
			shell.classList.remove('is-open');
			panel.setAttribute('aria-hidden', 'true');
			backdrop.hidden = true;
			document.documentElement.classList.remove('ruana-filters-open');
			if (lastFocus && typeof lastFocus.focus === 'function') lastFocus.focus({ preventScroll: true });
		}

		trigger.addEventListener('click', open);
		shell.querySelectorAll('[data-ruana-filter-close]').forEach(function (button) {
			button.addEventListener('click', close);
		});

		panel.addEventListener('click', function (event) {
			var button = event.target.closest('.ruana-filter-group__toggle');
			if (!button || !panel.contains(button)) return;
			var content = panel.querySelector('#' + button.getAttribute('aria-controls'));
			var expanded = button.getAttribute('aria-expanded') === 'true';
			button.setAttribute('aria-expanded', expanded ? 'false' : 'true');
			if (content) content.hidden = expanded;
		});

		form.addEventListener('change', function () {
			if (submit && submit.dataset.applyLabel) submit.textContent = submit.dataset.applyLabel;
		});

		panel.addEventListener('keydown', function (event) {
			if (event.key === 'Escape') {
				event.preventDefault();
				close();
				return;
			}
			if (event.key !== 'Tab') return;

			var focusable = focusableElements();
			if (!focusable.length) return;
			var first = focusable[0];
			var last = focusable[focusable.length - 1];
			if (event.shiftKey && document.activeElement === first) {
				event.preventDefault();
				last.focus();
			} else if (!event.shiftKey && document.activeElement === last) {
				event.preventDefault();
				first.focus();
			}
		});

		shell.dataset.ruanaFiltersReady = 'true';
	}

	function initialiseFilterShells(scope) {
		(scope || document).querySelectorAll('[data-ruana-filter-shell]').forEach(initialiseFilters);
	}

	document.addEventListener('DOMContentLoaded', function () {
		initialiseAll(document);
		initialiseFilterShells(document);
	});
	window.addEventListener('elementor/frontend/init', function () {
		if (window.elementorFrontend && window.elementorFrontend.hooks) {
			window.elementorFrontend.hooks.addAction('frontend/element_ready/global', function (scope) {
				initialiseAll(scope[0] || scope);
				initialiseFilterShells(scope[0] || scope);
			});
		}
	});
}());



/* Mejora accesible y responsive de imagenes del catalogo. */
(function () {
	'use strict';
	function improveProductImages() {
		document.querySelectorAll('.ruana-product-card img, .products li.product img').forEach(function (image) {
			var card = image.closest('.ruana-product-card, li.product');
			var title = card && card.querySelector('.ruana-product-card__title, .woocommerce-loop-product__title, h2, h3');
			if (!image.getAttribute('alt') && title) image.setAttribute('alt', title.textContent.trim());
			if (!image.getAttribute('sizes')) image.setAttribute('sizes', '(max-width: 600px) calc(100vw - 32px), (max-width: 1024px) 50vw, 25vw');
		});
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', improveProductImages, { once: true });
	else improveProductImages();
}());


/* Navegacion horizontal compartida: categorias, filtros y futuras plantillas. */
(function () {
	'use strict';
	var RAIL_SELECTOR = '.ruana-category-tabs, .ruana-collections__tabs, [data-ruana-horizontal-rail]';
	var railUpdates = [];
	var resizePending = false;
	function updateAllRails() {
		resizePending = false;
		railUpdates.forEach(function (update) { update(); });
	}
	window.addEventListener('resize', function () {
		if (resizePending) return;
		resizePending = true;
		window.requestAnimationFrame(updateAllRails);
	}, { passive: true });
	function createArrow(direction, label) {
		var button = document.createElement('button');
		button.type = 'button';
		button.className = 'ruana-horizontal-nav__arrow ruana-horizontal-nav__arrow--' + direction;
		button.setAttribute('aria-label', label);
		button.innerHTML = direction === 'prev' ? '&#8249;' : '&#8250;';
		return button;
	}
	function initialiseHorizontalRail(rail) {
		if (!rail || rail.dataset.ruanaHorizontalReady === 'true') return;
		var shell = document.createElement('div');
		var previous = createArrow('prev', 'Ver opciones anteriores');
		var next = createArrow('next', 'Ver opciones siguientes');
		shell.className = 'ruana-horizontal-nav';
		rail.parentNode.insertBefore(shell, rail);
		shell.appendChild(previous);
		shell.appendChild(rail);
		shell.appendChild(next);
		rail.dataset.ruanaHorizontalReady = 'true';
		function update() {
			var hasOverflow = rail.scrollWidth > rail.clientWidth + 2;
			var atStart = rail.scrollLeft <= 2;
			var atEnd = rail.scrollLeft + rail.clientWidth >= rail.scrollWidth - 2;
			shell.classList.toggle('has-overflow', hasOverflow);
			previous.disabled = !hasOverflow || atStart;
			next.disabled = !hasOverflow || atEnd;
		}
		function move(direction) {
			rail.scrollBy({ left: direction * Math.max(240, Math.round(rail.clientWidth * 0.72)), behavior: 'smooth' });
		}
		previous.addEventListener('click', function () { move(-1); });
		next.addEventListener('click', function () { move(1); });
		rail.addEventListener('scroll', update, { passive: true });
		railUpdates.push(update);
		window.requestAnimationFrame(function () {
			var active = rail.querySelector('.is-active, [aria-current="page"], [aria-selected="true"]');
			if (active && (active.offsetLeft < rail.scrollLeft || active.offsetLeft + active.offsetWidth > rail.scrollLeft + rail.clientWidth)) {
				active.scrollIntoView({ behavior: 'auto', block: 'nearest', inline: 'center' });
			}
			update();
		});
	}
	function initialiseHorizontalNavigation(scope) {
		(scope || document).querySelectorAll(RAIL_SELECTOR).forEach(initialiseHorizontalRail);
	}
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function () { initialiseHorizontalNavigation(document); }, { once: true });
	} else { initialiseHorizontalNavigation(document); }
	window.addEventListener('elementor/frontend/init', function () {
		if (window.elementorFrontend && window.elementorFrontend.hooks) {
			window.elementorFrontend.hooks.addAction('frontend/element_ready/global', function (scope) { initialiseHorizontalNavigation(scope[0] || scope); });
		}
	});
	window.RuanaHorizontalNavigation = { init: initialiseHorizontalNavigation };
}());
