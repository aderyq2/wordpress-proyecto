(function () {
	'use strict';

	var config = window.RuanaCollectionsConfig || {};
	var PAGE_SIZE = Number(config.pageSize) || 6;
	var railUpdates = [];
	var resizePending = false;
	var pending = {};

	function updateVisibleRails() {
		resizePending = false;
		railUpdates.forEach(function (update) { update(); });
	}

	window.addEventListener('resize', function () {
		if (resizePending) return;
		resizePending = true;
		window.requestAnimationFrame(updateVisibleRails);
	}, { passive: true });

	function initRail(section) {
		if (section.hidden || !section.getClientRects().length) return;
		var track = section.querySelector('[data-ruana-track]');
		var previous = section.querySelector('[data-ruana-prev]');
		var next = section.querySelector('[data-ruana-next]');
		if (!track || !previous || !next || track.dataset.ready) return;
		track.dataset.ready = '1';

		function step() {
			var card = track.firstElementChild;
			return card ? card.getBoundingClientRect().width + (parseFloat(getComputedStyle(track).gap) || 0) : track.clientWidth;
		}
		function update() {
			if (section.hidden) return;
			var maximum = Math.max(0, track.scrollWidth - track.clientWidth);
			previous.disabled = track.scrollLeft <= 2;
			next.disabled = track.scrollLeft >= maximum - 2;
		}
		previous.addEventListener('click', function () { track.scrollBy({ left: -step(), behavior: 'smooth' }); });
		next.addEventListener('click', function () { track.scrollBy({ left: step(), behavior: 'smooth' }); });
		track.addEventListener('scroll', update, { passive: true });
		railUpdates.push(update);
		window.requestAnimationFrame(update);
	}

	function findSection(root, key) {
		return root.querySelector('[data-ruana-collection="' + CSS.escape(key) + '"]');
	}

	function initializeInserted(section) {
		section.hidden = true;
		if (window.elementorFrontend && window.elementorFrontend.hooks) {
			var scope = window.jQuery ? window.jQuery(section) : [section];
			window.elementorFrontend.hooks.doAction('frontend/element_ready/global', scope);
		}
	}

	function revealSection(section) {
		if (!section) return;
		section.hidden = false;
		initRail(section);
		if (typeof window.RuanaInitialiseProductGalleries === 'function') {
			window.RuanaInitialiseProductGalleries(section);
		}
	}

	function loadSection(root, key) {
		var existing = findSection(root, key);
		if (existing) return Promise.resolve(existing);
		if (pending[key]) return pending[key];
		var placeholder = root.querySelector('[data-ruana-collection-placeholder="' + CSS.escape(key) + '"]');
		if (!placeholder || !config.ajaxUrl) return Promise.reject(new Error('Colección no disponible'));

		placeholder.hidden = false;
		placeholder.setAttribute('aria-busy', 'true');
		placeholder.innerHTML = '<div class="ruana-collections__loading" role="status">Cargando productos…</div>';
		var body = new URLSearchParams({ action: config.action || 'ruana_load_collection', nonce: config.nonce || '', key: key });
		pending[key] = fetch(config.ajaxUrl, {
			method: 'POST', credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		}).then(function (response) {
			if (!response.ok) throw new Error('Respuesta inválida');
			return response.json();
		}).then(function (payload) {
			if (!payload.success || !payload.data || !payload.data.html) throw new Error('Colección vacía');
			placeholder.insertAdjacentHTML('beforebegin', payload.data.html);
			var section = placeholder.previousElementSibling;
			placeholder.remove();
			initializeInserted(section);
			return section;
		}).catch(function (error) {
			placeholder.removeAttribute('aria-busy');
			placeholder.innerHTML = '<div class="ruana-collections-empty" role="status">No fue posible cargar esta colección. Inténtalo nuevamente.</div>';
			throw error;
		}).finally(function () { delete pending[key]; });
		return pending[key];
	}

	function init(root) {
		if (root.dataset.ready) return;
		root.dataset.ready = '1';
		var tabs = Array.from(root.querySelectorAll('[data-ruana-collections-filter]'));
		var keys = tabs.map(function (tab) { return tab.dataset.ruanaCollectionsFilter; }).filter(function (key) { return key !== 'all'; });
		var more = root.querySelector('[data-ruana-collections-more]');
		var visibleLimit = PAGE_SIZE;

		function hideAll() {
			root.querySelectorAll('[data-ruana-collection]').forEach(function (section) { section.hidden = true; });
			root.querySelectorAll('[data-ruana-collection-placeholder]').forEach(function (placeholder) { placeholder.hidden = true; });
		}
		function showAllView() {
			hideAll();
			keys.slice(0, visibleLimit).forEach(function (key) {
				var section = findSection(root, key);
				if (section) revealSection(section);
			});
			if (!more) return;
			more.hidden = keys.length <= PAGE_SIZE;
			more.textContent = visibleLimit >= keys.length ? 'Mostrar menos' : 'Ver más subcategorías';
		}
		function activateTab(tab) {
			tabs.forEach(function (item) {
				var active = item === tab;
				item.classList.toggle('is-active', active);
				item.setAttribute('aria-pressed', active ? 'true' : 'false');
			});
		}

		root.addEventListener('click', function (event) {
			var tab = event.target.closest('[data-ruana-collections-filter]');
			if (tab) {
				var key = tab.dataset.ruanaCollectionsFilter;
				activateTab(tab);
				if (key === 'all') { showAllView(); return; }
				hideAll();
				if (more) more.hidden = true;
				loadSection(root, key).then(function (section) { hideAll(); revealSection(section); }).catch(function () {});
				return;
			}

			if (event.target.closest('[data-ruana-collections-more]')) {
				if (visibleLimit >= keys.length) { visibleLimit = PAGE_SIZE; showAllView(); return; }
				var start = visibleLimit;
				visibleLimit = Math.min(visibleLimit + PAGE_SIZE, keys.length);
				Promise.all(keys.slice(start, visibleLimit).map(function (key) { return loadSection(root, key).catch(function () { return null; }); })).then(showAllView);
			}
		});
 
		showAllView();
	}

	document.querySelectorAll('[data-ruana-collection]').forEach(function (section) {
		if (!section.closest('[data-ruana-collections]') && !section.hidden) revealSection(section);
	});
	document.querySelectorAll('[data-ruana-collections]').forEach(init);
}());
