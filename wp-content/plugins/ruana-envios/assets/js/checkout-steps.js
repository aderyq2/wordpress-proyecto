(function ($) {
	'use strict';

	var config = window.RuanaEnviosCheckout || {};
	var ubigeo = config.ubigeo || {};
	var departments = ubigeo.departments || {};
	var stateMap = ubigeo.stateMap || {};
	var agencies = Array.isArray(config.agencies) ? config.agencies : [];
	var ranges = Array.isArray(config.ranges) ? config.ranges : [];
	var alternativeSettings = config.alternativeSettings || {};
	var i18n = config.i18n || {};
	var completed = {};
	var activeStep = 'receipt';
	var arranging = false;
	var coordinationRequest = 0;
	var steps = [
		{ key: 'receipt', title: 'Tipo de comprobante', subtitle: 'Selecciona el tipo de comprobante para tu compra' },
		{ key: 'customer', title: 'Datos del cliente', subtitle: 'Ingresa tus datos personales' },
		{ key: 'invoice', title: 'Datos de facturación', subtitle: 'Información fiscal para FACTURA' },
		{ key: 'address', title: 'Dirección de envío', subtitle: 'Selecciona tu departamento, provincia y distrito' },
		{ key: 'delivery', title: 'Método de entrega', subtitle: 'Elige cómo deseas recibir tu pedido' },
		{ key: 'additional', title: 'Información adicional', subtitle: 'Notas sobre tu pedido (opcional)' }
	];

	function normalize(value) {
		return String(value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim().toUpperCase();
	}

	function updateDiagnosticDom() {
		if (!config.diagnostics) { return; }
		var visible = [];
		$('input[name^="shipping_method"]').each(function () {
			visible.push(String($(this).val() || '') + ($(this).is(':checked') ? ':selected' : ''));
		});
		$('.ruana-diagnostic-dom').text(visible.length ? visible.join(', ') : 'ninguna');
	}

	function provincesFor(state) {
		var department = departments[stateMap[state]] || {};
		var provinces = department.provinces || {};
		return Object.keys(provinces).filter(function (code) {
			var lima = normalize(provinces[code].name) === 'LIMA';
			return !((state === 'LMA' && !lima) || (state === 'LIM' && lima));
		}).map(function (code) {
			return { name: provinces[code].name, districts: provinces[code].districts || {} };
		});
	}

	function fillSelect($select, placeholder, options, previous) {
		if (!$select.length) { return; }
		$select.empty().append($('<option>', { value: '', text: placeholder }));
		options.forEach(function (option) { $select.append($('<option>', { value: option.value, text: option.label })); });
		$select.val(previous);
		if ($select.val() === null) { $select.val(''); }
		$select.trigger('change.select2');
	}

	function locationIds(prefix) {
		if (prefix === 'fiscal') {
			return {
				state: 'billing_ruana_fiscal_state', province: 'billing_ruana_fiscal_province',
				district: 'billing_ruana_fiscal_district', ubigeo: 'billing_ruana_fiscal_ubigeo'
			};
		}
		return {
			state: prefix + '_state', province: prefix + '_city',
			district: prefix + '_ruana_district', ubigeo: prefix + '_ruana_ubigeo'
		};
	}

	function updateUbigeo(prefix) {
		var ids = locationIds(prefix);
		var state = $('#' + ids.state).val() || '';
		var provinceName = $('#' + ids.province).val() || '';
		var districtName = $('#' + ids.district).val() || '';
		var province = provincesFor(state).find(function (item) { return normalize(item.name) === normalize(provinceName); });
		var code = '';
		if (province) {
			Object.keys(province.districts).some(function (districtCode) {
				if (normalize(province.districts[districtCode]) === normalize(districtName)) {
					code = districtCode;
					return true;
				}
				return false;
			});
		}
		$('#' + ids.ubigeo).val(code);
		if (prefix === activePrefix()) { updateDelivery(true); }
	}

	function updateDistricts(prefix, preserve) {
		var ids = locationIds(prefix);
		var state = $('#' + ids.state).val() || '';
		var provinceName = $('#' + ids.province).val() || '';
		var $district = $('#' + ids.district);
		var previous = preserve ? $district.val() : '';
		var province = provincesFor(state).find(function (item) { return normalize(item.name) === normalize(provinceName); });
		var options = province ? Object.keys(province.districts).map(function (code) {
			return { value: province.districts[code], label: province.districts[code] };
		}) : [];
		fillSelect($district, i18n.district || 'Seleccione un distrito', options, previous);
		updateUbigeo(prefix);
	}

	function updateProvinces(prefix, preserve) {
		var ids = locationIds(prefix);
		var state = $('#' + ids.state).val() || '';
		var $province = $('#' + ids.province);
		var previous = preserve ? $province.val() : '';
		var options = provincesFor(state).map(function (province) { return { value: province.name, label: province.name }; });
		fillSelect($province, i18n.province || 'Seleccione una provincia', options, previous);
		updateDistricts(prefix, preserve);
	}

	function activePrefix() {
		return $('#ship-to-different-address-checkbox').is(':checked') ? 'shipping' : 'billing';
	}

	function selectedShippingInput() {
		var $checked = $('input[name^="shipping_method"]:checked').first();
		return $checked.length ? $checked : $('input[name^="shipping_method"][type="hidden"]').first();
	}

	function isStorePickup() {
		var method = selectedShippingInput().val() || '';
		return method.indexOf('local_pickup:') === 0 || method.indexOf('pickup_location:') === 0;
	}

	function carrierForInput($method) {
		if (!$method.length || String($method.val() || '').indexOf('local_pickup:') === 0 || String($method.val() || '').indexOf('pickup_location:') === 0) { return ''; }
		var label = normalize($('label[for="' + $method.attr('id') + '"]').text());
		if (label.indexOf('SHALOM') !== -1) { return 'shalom'; }
		if (label.indexOf('OLVA') !== -1) { return 'olva'; }
		if (label.indexOf('SERPOST') !== -1) { return 'serpost'; }
		return '';
	}

	function selectedCarrier() {
		return carrierForInput(selectedShippingInput());
	}

	function updateCoverageNotice() {
		var code = $('#' + activePrefix() + '_ruana_ubigeo').val() || '';
		var weight = parseFloat($('.ruana-logistics-context').attr('data-weight') || '0');
		var available = false;
		$('input[name^="shipping_method"]').each(function () {
			if (carrierForInput($(this)) !== '') { available = true; }
		});
		var $notice = $('.ruana-delivery-notice');
		if (!$notice.length) {
			$notice = $('<p>', { class: 'woocommerce-info ruana-delivery-notice', text: i18n.noCoverage || 'No hay tarifas con agencia verificadas para este destino. Puede elegir recojo en tienda RUANA.' });
			stepFields('delivery').append($notice);
		}
		var routeRanges = ranges.filter(function (range) { return String(range.ubigeo || '').slice(0, 4) === String(code).slice(0, 4); });
		var maximum = routeRanges.reduce(function (value, range) { return Math.max(value, parseFloat(range.max || 0)); }, 0);
		$notice.text(routeRanges.length && weight > maximum ? (i18n.overweight || 'No tenemos una tarifa de envío disponible para el peso de tu pedido. Puedes elegir recojo en tienda RUANA.') : (i18n.noCoverage || 'No hay tarifas con agencia verificadas para este destino. Puede elegir recojo en tienda RUANA.'));
		$notice.toggle(/^\d{6}$/.test(code) && !available);
		if (/^\d{6}$/.test(code) && !available) { updateCoordinationOptions(code, $notice); }
	}

	function updateCoordinationOptions(code, $notice) {
		if (!config.ajaxUrl || !config.nonce) { return; }
		var requestId = ++coordinationRequest;
		$.post(config.ajaxUrl, { action: 'ruana_coordination_options', nonce: config.nonce, ubigeo: code }).done(function (response) {
			if (requestId !== coordinationRequest || !response || !response.success) { return; }
			var options = response.data && Array.isArray(response.data.options) ? response.data.options : [];
			if (!options.length) {
				var labels = { shalom: 'Shalom', olva: 'Olva Courier', serpost: 'Serpost' };
				options = Object.keys(labels).filter(function (carrier) {
					return alternativeSettings[carrier] && alternativeSettings[carrier].coordination;
				}).map(function (carrier) { return { carrier: carrier, label: labels[carrier], reference: null }; });
			}
			$notice.empty().append($('<span>', { text: i18n.noCoverage || 'Envío sujeto a coordinación.' }));
			options.forEach(function (option) {
				var text = option.label;
				if (option.reference !== null) { text += ' — referencia S/ ' + Number(option.reference).toFixed(2); }
				$notice.append(' ', $('<button>', { type: 'button', class: 'button ruana-coordination-request', 'data-carrier': option.carrier, text: (i18n.requestQuote || 'Solicitar cotización') + ': ' + text }));
			});
		}).fail(function (xhr) {
			if (requestId !== coordinationRequest) { return; }
			var response = xhr && xhr.responseJSON;
			if (response && response.data && response.data.message) { $notice.text(response.data.message); }
		});
	}

	function matchingAgencies(carrier, code) {
		return agencies.filter(function (agency) {
			return agency.carrier === carrier && Array.isArray(agency.ubigeos) && agency.ubigeos.some(function (agencyCode) {
				var sameProvince = String(agencyCode).slice(0, 4) === String(code).slice(0, 4);
				var sameDepartment = alternativeSettings[carrier] && alternativeSettings[carrier].department && String(agencyCode).slice(0, 2) === String(code).slice(0, 2);
				return /^\d{6}$/.test(String(agencyCode)) && (sameProvince || sameDepartment);
			});
		});
	}

	function updateAgencies(preserve) {
		var carrier = selectedCarrier();
		var mode = $('#billing_ruana_mode').val() || '';
		var code = $('#' + activePrefix() + '_ruana_ubigeo').val() || '';
		var $agency = $('#billing_ruana_agency');
		var previous = preserve ? $agency.val() : '';
		var matches = matchingAgencies(carrier, code).map(function (agency) {
			return { value: String(agency.code), label: String(agency.name) };
		});
		fillSelect($agency, matches.length ? (i18n.agency || 'Seleccione una agencia') : (i18n.noAgency || 'No hay agencias oficiales verificadas'), matches, previous);
		var active = mode === 'agency' && matches.length > 0;
		var visible = active && matches.length > 1;
		if (active && matches.length === 1) { $agency.val(matches[0].value).trigger('change.select2'); }
		$agency.prop('disabled', !active).prop('required', active).attr('aria-required', active ? 'true' : 'false');
		$('#billing_ruana_agency_field').toggle(visible).toggleClass('validate-required', visible).find('.optional').hide();
		$('.ruana-agency-notice').remove();
	}

	function updateDelivery(preserve) {
		var pickup = isStorePickup();
		var carrier = selectedCarrier();
		var visible = !pickup && carrier !== '';
		var $mode = $('#billing_ruana_mode');
		$('#billing_ruana_mode_field').hide();
		$mode.prop('disabled', !visible).prop('required', false).attr('aria-required', 'false');
		if (visible) {
			$mode.val('agency');
		} else {
			$mode.val('').prop('disabled', true);
		}
		updateAgencies(preserve);
		updateAddressVisibility();
		updateCoverageNotice();
		updateDiagnosticDom();
		refreshSteps();
	}

	function updateAddressVisibility() {
		var prefix = activePrefix();
		['billing', 'shipping'].forEach(function (group) {
			var active = group === prefix;
			['state', 'city', 'ruana_district', 'ruana_ubigeo'].forEach(function (field) { $('#' + group + '_' + field + '_field').toggle(active); });
			['state', 'city', 'ruana_district'].forEach(function (field) {
				$('#' + group + '_' + field).prop('required', active).attr('aria-required', active ? 'true' : 'false');
			});
			$('#' + group + '_address_1_field,#' + group + '_address_2_field').hide().find('input').prop('required', false).attr('aria-required', 'false');
		});
	}

	function receiptType() {
		return $('input[name="billing_ruana_receipt_type"]:checked').val() || 'boleta';
	}

	function syncInvoiceRequired() {
		var required = receiptType() === 'factura';
		$('.ruana-fiscal-field').toggleClass('validate-required', required).find('input,select').prop('required', required).attr('aria-required', required ? 'true' : 'false');
		$('.ruana-fiscal-field .optional').hide();
	}

	function buildStep(step) {
		return $('<section>', { class: 'ruana-step', 'data-step': step.key }).append(
			$('<button>', { type: 'button', class: 'ruana-step__header', 'aria-expanded': 'false' }).append(
				$('<span>', { class: 'ruana-step__number', 'aria-hidden': 'true' }),
				$('<span>', { class: 'ruana-step__heading' }).append(
					$('<span>', { class: 'ruana-step__title', text: step.title }),
					$('<span>', { class: 'ruana-step__subtitle', text: step.subtitle })
				),
				$('<span>', { class: 'ruana-step__edit', text: i18n.edit || 'Editar' }),
				$('<span>', { class: 'ruana-step__chevron', 'aria-hidden': 'true' })
			),
			$('<div>', { class: 'ruana-step__panel' }).append(
				$('<div>', { class: 'ruana-step__fields' }),
				$('<p>', { class: 'ruana-step__error', role: 'alert', text: i18n.required || 'Complete los campos obligatorios para continuar.' }),
				$('<button>', { type: 'button', class: 'ruana-step__continue', text: i18n.continue || 'Continuar' })
			)
		);
	}

	function ensureAccordion() {
		if ($('.ruana-checkout-steps').length) { return; }
		var $left = $('.wcf-customer-info-main-wrapper').first();
		if (!$left.length) { $left = $('#customer_details').first(); }
		if (!$left.length) { return; }
		var $root = $('<div>', { class: 'ruana-checkout-steps' });
		steps.forEach(function (step) { $root.append(buildStep(step)); });
		$left.prepend($root);
		openStep('receipt');
	}

	function stepFields(key) {
		return $('.ruana-step[data-step="' + key + '"] .ruana-step__fields');
	}

	function moveField(id, key) {
		var $field = $('#' + id + '_field');
		if ($field.length) { stepFields(key).append($field); }
	}

	function receiptIcon(type) {
		if (type === 'factura') {
			return '<svg viewBox="0 0 32 32" aria-hidden="true"><path d="M8 29V4h16v25M5 29h22M12 9h3v3h-3zm6 0h3v3h-3zm-6 7h3v3h-3zm6 0h3v3h-3zm-6 7h3v6h-3zm6 0h3v6h-3z"/></svg>';
		}
		return '<svg viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="10" r="5"/><path d="M6 29c.5-7 4-11 10-11s9.5 4 10 11"/></svg>';
	}

	function enhanceReceiptOptions() {
		var $wrapper = $('#billing_ruana_receipt_type_field .woocommerce-input-wrapper');
		if (!$wrapper.length || $wrapper.hasClass('is-enhanced')) { return; }
		$wrapper.addClass('is-enhanced');
		$wrapper.find('input[type="radio"]').each(function () {
			var $input = $(this);
			var type = $input.val();
			var $label = $wrapper.find('label[for="' + this.id + '"]');
			var title = type === 'factura' ? 'Factura' : 'Boleta';
			var subtitle = type === 'factura' ? 'Para empresas' : 'Para uso personal';
			$label.empty().append(
				$('<span>', { class: 'ruana-receipt__icon', html: receiptIcon(type) }),
				$('<span>', { class: 'ruana-receipt__copy' }).append(
					$('<strong>', { text: title }), $('<small>', { text: subtitle })
				)
			);
		});
	}

	function sidebarIcon(type) {
		if (type === 'payment') {
			return '<svg viewBox="0 0 28 28" aria-hidden="true"><rect x="3" y="6" width="22" height="17" rx="2"/><path d="M3 11h22M7 18h5"/></svg>';
		}
		return '<svg viewBox="0 0 28 28" aria-hidden="true"><path d="M3 5h3l2.5 12h12L23 9H8"/><circle cx="11" cy="22" r="1.5"/><circle cx="20" cy="22" r="1.5"/></svg>';
	}

	function enhanceSidebar() {
		var $wrap = $('.wcf-order-wrap').first();
		if (!$wrap.length) { return; }
		$wrap.addClass('ruana-order-sidebar');
		$('#order_review_heading').empty().append($('<span>', { class: 'ruana-sidebar-title__icon', html: sidebarIcon('cart') }), document.createTextNode('Resumen de tu pedido')).addClass('ruana-sidebar-title ruana-sidebar-title--cart');
		var $paymentHeading = $('#payment_options_heading').first();
		$paymentHeading.empty().append($('<span>', { class: 'ruana-sidebar-title__icon', html: sidebarIcon('payment') }), document.createTextNode('Método de pago')).addClass('ruana-sidebar-title ruana-sidebar-title--payment');
		var $payment = $('#payment').first();
		if ($paymentHeading.length) { $wrap.append($paymentHeading.closest('.wcf-payment-option-heading')); }
		if ($payment.length) { $wrap.append($payment); }
		$('.ruana-checkout-trust').remove();
	}

	function arrangeFields() {
		if (arranging) { return; }
		arranging = true;
		ensureAccordion();
		moveField('billing_ruana_receipt_type', 'receipt');
		['billing_first_name', 'billing_last_name', 'billing_phone'].forEach(function (id) { moveField(id, 'customer'); });
		var $customerInfo = $('.wcf-customer-info').first();
		if ($customerInfo.length && !$customerInfo.closest('.ruana-step').length) { stepFields('customer').append($customerInfo); }
		['billing_ruana_ruc', 'billing_ruana_business_name', 'billing_ruana_fiscal_address', 'billing_ruana_fiscal_state', 'billing_ruana_fiscal_province', 'billing_ruana_fiscal_district', 'billing_ruana_fiscal_ubigeo'].forEach(function (id) { moveField(id, 'invoice'); });
		var $shipToggle = $('#ship-to-different-address');
		if ($shipToggle.length) { stepFields('address').append($shipToggle); }
		['billing', 'shipping'].forEach(function (group) {
			['state', 'city', 'ruana_district', 'ruana_ubigeo', 'address_1', 'address_2'].forEach(function (field) { moveField(group + '_' + field, 'address'); });
		});
		var $shipping = $('.wcf-customer-shipping').first();
		if ($shipping.length && !$shipping.closest('.ruana-step').length) { stepFields('delivery').prepend($shipping); }
		moveField('billing_ruana_agency', 'delivery');
		moveField('order_comments', 'additional');
		$('.wcf-customer-info-main-wrapper').first().addClass('ruana-steps-arranged');
		enhanceReceiptOptions();
		enhanceSidebar();
		arranging = false;
		updateAddressVisibility();
	}

	function isVisibleStep(key) {
		if (key === 'invoice') { return receiptType() === 'factura'; }
		return true;
	}

	function visibleSteps() {
		return steps.filter(function (step) { return isVisibleStep(step.key); });
	}

	function validField(id, pattern) {
		var $field = $('#' + id);
		if (!$field.length || $field.prop('disabled')) { return true; }
		var value = String($field.val() || '').trim();
		return value !== '' && (!pattern || pattern.test(value)) && (!$field[0].validity || $field[0].validity.valid);
	}

	function locationValid(prefix) {
		var ids = locationIds(prefix);
		return validField(ids.state) && validField(ids.province) && validField(ids.district) && /^\d{6}$/.test($('#' + ids.ubigeo).val() || '');
	}

	function validateStep(key, paint) {
		var valid = true;
		if (key === 'receipt') { valid = ['boleta', 'factura'].indexOf(receiptType()) !== -1; }
		if (key === 'customer') { valid = validField('billing_first_name') && validField('billing_last_name') && validField('billing_phone') && validField('billing_email'); }
		if (key === 'invoice' && receiptType() === 'factura') {
			valid = validField('billing_ruana_ruc', /^\d{11}$/) && validField('billing_ruana_business_name') && validField('billing_ruana_fiscal_address') && locationValid('fiscal');
		}
		if (key === 'address') {
			valid = locationValid(activePrefix());
		}
		if (key === 'delivery') {
			valid = selectedShippingInput().length > 0;
			if (valid && !isStorePickup()) {
				valid = selectedCarrier() !== '' && ($('#billing_ruana_mode').val() || '') === 'agency' && validField('billing_ruana_agency');
			}
		}
		var $step = $('.ruana-step[data-step="' + key + '"]');
		if (paint) { $step.toggleClass('has-error', !valid).find('.ruana-step__error').toggle(!valid); }
		return valid;
	}

	function openStep(key) {
		if (!isVisibleStep(key)) { return; }
		activeStep = key;
		$('.ruana-step').removeClass('is-open').find('.ruana-step__header').attr('aria-expanded', 'false');
		var $step = $('.ruana-step[data-step="' + key + '"]').addClass('is-open');
		$step.find('.ruana-step__header').attr('aria-expanded', 'true');
	}

	function refreshSteps() {
		if (!$('.ruana-checkout-steps').length) { return; }
		var visible = visibleSteps();
		var previousComplete = true;
		visible.forEach(function (step, index) {
			var $step = $('.ruana-step[data-step="' + step.key + '"]');
			var enabled = index === 0 || previousComplete;
			$step.show().toggleClass('is-enabled', enabled).toggleClass('is-complete', !!completed[step.key]);
			$step.find('.ruana-step__number').text(completed[step.key] ? '✓' : String(index + 1));
			$step.find('.ruana-step__header').prop('disabled', !enabled);
			previousComplete = previousComplete && !!completed[step.key];
		});
		steps.filter(function (step) { return !isVisibleStep(step.key); }).forEach(function (step) { $('.ruana-step[data-step="' + step.key + '"]').hide(); });
		if (!isVisibleStep(activeStep)) { openStep(visible[0].key); }
		var required = visible.filter(function (step) { return step.key !== 'additional'; });
		var ready = required.every(function (step) { return !!completed[step.key] && validateStep(step.key, false); });
		$('#place_order').prop('disabled', !ready).attr('aria-disabled', ready ? 'false' : 'true');
	}

	function clearFiscal() {
		['billing_ruana_ruc', 'billing_ruana_business_name', 'billing_ruana_fiscal_address', 'billing_ruana_fiscal_state', 'billing_ruana_fiscal_province', 'billing_ruana_fiscal_district', 'billing_ruana_fiscal_ubigeo'].forEach(function (id) { $('#' + id).val('').trigger('change.select2'); });
		delete completed.invoice;
	}

	function init() {
		ensureAccordion();
		arrangeFields();
		updateProvinces('billing', true);
		updateProvinces('shipping', true);
		updateProvinces('fiscal', true);
		syncInvoiceRequired();
		completed.receipt = validateStep('receipt', false);
		updateDelivery(true);
		enhanceSidebar();
		refreshSteps();
	}

	$(document.body)
		.on('click', '.ruana-coordination-request', function () {
			var $button = $(this);
			var code = $('#' + activePrefix() + '_ruana_ubigeo').val() || '';
			$button.prop('disabled', true);
			$.post(config.ajaxUrl, { action: 'ruana_coordination_request', nonce: config.nonce, ubigeo: code, carrier: $button.data('carrier') }).done(function (response) {
				var message = response && response.data && response.data.message ? response.data.message : 'No se pudo registrar la solicitud.';
				$button.closest('.ruana-delivery-notice').empty().text(message);
			}).fail(function () { $button.prop('disabled', false); });
		})
		.on('click', '.ruana-step__continue', function () {
			var key = $(this).closest('.ruana-step').data('step');
			if (!validateStep(key, true)) { return; }
			completed[key] = true;
			var visible = visibleSteps();
			var index = visible.findIndex(function (step) { return step.key === key; });
			if (visible[index + 1]) { openStep(visible[index + 1].key); } else { $('.ruana-step').removeClass('is-open'); }
			refreshSteps();
		})
		.on('click', '.ruana-step__header', function () {
			var key = $(this).closest('.ruana-step').data('step');
			if ($(this).closest('.ruana-step').hasClass('is-enabled')) { openStep(key); }
		})
		.on('change', 'input[name="billing_ruana_receipt_type"]', function () {
			if (receiptType() === 'boleta') { clearFiscal(); }
			syncInvoiceRequired();
			completed.receipt = true;
			openStep('customer');
			refreshSteps();
		})
		.on('click', '#billing_ruana_receipt_type_field .woocommerce-input-wrapper label', function () {
			window.setTimeout(function () {
				if (receiptType() === 'boleta') { clearFiscal(); }
				syncInvoiceRequired();
				completed.receipt = true;
				openStep('customer');
				refreshSteps();
			}, 0);
		})
		.on('change', '#billing_state,#shipping_state,#billing_ruana_fiscal_state', function () {
			var prefix = this.id === 'billing_ruana_fiscal_state' ? 'fiscal' : (this.id.indexOf('shipping_') === 0 ? 'shipping' : 'billing');
			updateProvinces(prefix, false);
			if (prefix !== 'fiscal') { delete completed.address; delete completed.delivery; }
		})
		.on('change', '#billing_city,#shipping_city,#billing_ruana_fiscal_province', function () {
			var prefix = this.id === 'billing_ruana_fiscal_province' ? 'fiscal' : (this.id.indexOf('shipping_') === 0 ? 'shipping' : 'billing');
			updateDistricts(prefix, false);
			if (prefix !== 'fiscal') { delete completed.address; delete completed.delivery; }
		})
		.on('change', '#billing_ruana_district,#shipping_ruana_district,#billing_ruana_fiscal_district', function () {
			var prefix = this.id === 'billing_ruana_fiscal_district' ? 'fiscal' : (this.id.indexOf('shipping_') === 0 ? 'shipping' : 'billing');
			updateUbigeo(prefix);
			if (prefix !== 'fiscal') {
				delete completed.address;
				delete completed.delivery;
				$(document.body).trigger('update_checkout');
			}
		})
		.on('change', '#billing_ruana_mode,#billing_ruana_agency', function () {
			updateAgencies(true);
			updateAddressVisibility();
			$(document.body).trigger('update_checkout');
			refreshSteps();
		})
		.on('change', '#ship-to-different-address-checkbox', function () {
			arrangeFields();
			updateDelivery(false);
			delete completed.address;
			delete completed.delivery;
			refreshSteps();
		})
		.on('change', 'input[name^="shipping_method"]', function () {
			arrangeFields();
			updateDelivery(false);
			delete completed.delivery;
			refreshSteps();
		})
		.on('input change', '.ruana-step input,.ruana-step select,.ruana-step textarea', function () {
			$(this).closest('.ruana-step').removeClass('has-error').find('.ruana-step__error').hide();
			refreshSteps();
		})
		.on('updated_checkout country_to_state_changed', function () {
			arrangeFields();
			updateDelivery(true);
			enhanceSidebar();
			updateDiagnosticDom();
		});

	$(init);
})(jQuery);
