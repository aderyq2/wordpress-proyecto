(function ($) {
	'use strict';

	var config = window.RuanaEnviosCheckout || {};
	var ubigeo = config.ubigeo || {};
	var departments = ubigeo.departments || {};
	var stateMap = ubigeo.stateMap || {};
	var agencies = Array.isArray(config.agencies) ? config.agencies : [];
	var i18n = config.i18n || {};

	function normalize(value) {
		return String(value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim().toUpperCase();
	}

	function provincesFor(state) {
		var department = departments[stateMap[state]] || {};
		var provinces = department.provinces || {};
		return Object.keys(provinces).filter(function (code) {
			var isLimaProvince = normalize(provinces[code].name) === 'LIMA';
			return !((state === 'LMA' && !isLimaProvince) || (state === 'LIM' && isLimaProvince));
		}).map(function (code) {
			return { code: code, name: provinces[code].name, districts: provinces[code].districts || {} };
		});
	}

	function fillSelect($select, placeholder, options, previous) {
		$select.empty().append($('<option>', { value: '', text: placeholder }));
		options.forEach(function (option) {
			$select.append($('<option>', { value: option.value, text: option.label }));
		});
		$select.val(previous);
		if ($select.val() === null) {
			$select.val('');
		}
	}

	function updateDistricts(prefix, preserve) {
		var state = $('#' + prefix + '_state').val() || '';
		var provinceName = $('#' + prefix + '_city').val() || '';
		var $district = $('#' + prefix + '_ruana_district');
		var previous = preserve ? $district.val() : '';
		var province = provincesFor(state).find(function (item) {
			return normalize(item.name) === normalize(provinceName);
		});
		var districts = province ? Object.keys(province.districts).map(function (code) {
			return { value: province.districts[code], label: province.districts[code], code: code };
		}) : [];

		fillSelect($district, i18n.district || 'Seleccione un distrito', districts, previous);
		updateUbigeo(prefix);
	}

	function updateProvinces(prefix, preserve) {
		var state = $('#' + prefix + '_state').val() || '';
		var $province = $('#' + prefix + '_city');
		var previous = preserve ? $province.val() : '';
		var options = provincesFor(state).map(function (province) {
			return { value: province.name, label: province.name };
		});

		fillSelect($province, i18n.province || 'Seleccione una provincia', options, previous);
		updateDistricts(prefix, preserve);
	}

	function updateUbigeo(prefix) {
		var state = $('#' + prefix + '_state').val() || '';
		var provinceName = $('#' + prefix + '_city').val() || '';
		var districtName = $('#' + prefix + '_ruana_district').val() || '';
		var province = provincesFor(state).find(function (item) {
			return normalize(item.name) === normalize(provinceName);
		});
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

		$('#' + prefix + '_ruana_ubigeo').val(code);
		if (prefix === activePrefix()) {
			updateLogisticsVisibility(true);
		}
	}

	function activePrefix() {
		return $('#ship-to-different-address-checkbox').is(':checked') ? 'shipping' : 'billing';
	}

	function selectedShippingInput() {
		var $checked = $('input[name^="shipping_method"]:checked');
		return $checked.length ? $checked.first() : $('input[name^="shipping_method"][type="hidden"]').first();
	}

	function selectedCarrier() {
		var $method = selectedShippingInput();
		if (!$method.length || isStorePickup()) {
			return '';
		}
		var label = normalize($('label[for="' + $method.attr('id') + '"]').text());
		if (label.indexOf('SHALOM') !== -1) { return 'shalom'; }
		if (label.indexOf('OLVA') !== -1) { return 'olva'; }
		if (label.indexOf('SERPOST') !== -1) { return 'serpost'; }
		return '';
	}

	function matchingAgencies(carrier, ubigeoCode) {
		return agencies.filter(function (agency) {
			return agency.carrier === carrier && Array.isArray(agency.ubigeos) && agency.ubigeos.indexOf(ubigeoCode) !== -1;
		});
	}

	function updateAgencies(preserve) {
		var prefix = activePrefix();
		var carrier = selectedCarrier();
		var mode = $('#billing_ruana_mode').val() || '';
		var ubigeoCode = $('#' + prefix + '_ruana_ubigeo').val() || '';
		var $agency = $('#billing_ruana_agency');
		var previous = preserve ? $agency.val() : '';
		var matches = matchingAgencies(carrier, ubigeoCode).map(function (agency) {
			return { value: String(agency.code), label: String(agency.name) };
		});

		fillSelect(
			$agency,
			mode === 'agency' && matches.length === 0 ? (i18n.noAgency || 'No hay agencias oficiales verificadas') : (i18n.agency || 'Seleccione una agencia'),
			matches,
			previous
		);
		$agency.prop('disabled', mode !== 'agency' || matches.length === 0);
		$agency.prop('required', mode === 'agency' && matches.length > 0);
		$agency.attr('aria-required', mode === 'agency' && matches.length > 0 ? 'true' : 'false');
		$agency.closest('.form-row').toggle(mode === 'agency');
	}

	function isStorePickup() {
		var method = selectedShippingInput().val() || '';
		return method.indexOf('local_pickup:') === 0 || method.indexOf('pickup_location:') === 0;
	}

	function updateAddressVisibility() {
		var prefix = activePrefix();
		var showAddress = !isStorePickup() && selectedCarrier() !== '' && ($('#billing_ruana_mode').val() || '') === 'home';
		['billing', 'shipping'].forEach(function (group) {
			var active = showAddress && group === prefix;
			$('#' + group + '_address_1_field').toggle(active).find('input').prop('required', active).attr('aria-required', active ? 'true' : 'false');
			$('#' + group + '_address_2_field').toggle(active).find('input').prop('required', false).attr('aria-required', 'false');
		});
	}

	function arrangeLayout() {
		var $shipping = $('.wcf-shipping-methods-wrapper').first();
		if (!$shipping.length) {
			return;
		}
		var $anchor = $shipping.closest('.wcf-customer-shipping');
		if (!$anchor.length) {
			$anchor = $shipping;
		}
		var $container = $('.ruana-envios-logistics-fields').first();
		if (!$container.length) {
			$container = $('<div class="ruana-envios-logistics-fields"><h3 class="ruana-envios-logistics-fields__title">Detalles de entrega</h3></div>');
		}
		$container.insertAfter($anchor);
		$container.append($('#billing_ruana_mode_field'), $('#billing_ruana_agency_field'));
		var prefix = activePrefix();
		$container.append($('#' + prefix + '_address_1_field'), $('#' + prefix + '_address_2_field'));
		$container.toggle(!isStorePickup() && selectedCarrier() !== '');
	}

	function updateLogisticsVisibility(preserve) {
		var carrier = selectedCarrier();
		var visible = !isStorePickup() && carrier !== '';
		var $mode = $('#billing_ruana_mode');
		var prefix = activePrefix();
		var ubigeoCode = $('#' + prefix + '_ruana_ubigeo').val() || '';
		var previous = preserve ? $mode.val() : '';
		var options = [{ value: 'home', label: 'Entrega a domicilio' }];
		if (matchingAgencies(carrier, ubigeoCode).length > 0) {
			options.push({ value: 'agency', label: 'Recojo en agencia' });
		}

		$('#billing_ruana_mode_field').toggle(visible);
		$mode.prop('disabled', !visible).prop('required', visible).attr('aria-required', visible ? 'true' : 'false');
		if (!visible) {
			$('#billing_ruana_agency_field').hide();
			$('#billing_ruana_agency').prop('disabled', true);
		} else {
			fillSelect($mode, 'Seleccione una modalidad', options, previous);
			updateAgencies(true);
		}
		updateAddressVisibility();
		arrangeLayout();
	}

	function init() {
		updateProvinces('billing', true);
		updateProvinces('shipping', true);
		updateLogisticsVisibility();
	}

	$(document.body)
		.on('change', '#billing_state,#shipping_state', function () {
			updateProvinces(this.id.indexOf('shipping_') === 0 ? 'shipping' : 'billing', false);
		})
		.on('change', '#billing_city,#shipping_city', function () {
			updateDistricts(this.id.indexOf('shipping_') === 0 ? 'shipping' : 'billing', false);
		})
		.on('change', '#billing_ruana_district,#shipping_ruana_district', function () {
			updateUbigeo(this.id.indexOf('shipping_') === 0 ? 'shipping' : 'billing');
			$(document.body).trigger('update_checkout');
		})
		.on('change', '#billing_ruana_mode,#ship-to-different-address-checkbox', function () {
			updateLogisticsVisibility(true);
			$(document.body).trigger('update_checkout');
		})
		.on('change', '#billing_ruana_agency', function () {
			$(document.body).trigger('update_checkout');
		})
		.on('change', 'input[name^="shipping_method"]', function () {
			updateLogisticsVisibility(false);
		})
		.on('updated_checkout country_to_state_changed', init);

	$(init);
})(jQuery);
