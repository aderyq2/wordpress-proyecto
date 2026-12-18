(function ($) {
	'use strict';
	var config = window.RuanaEnviosAdmin || {};
	var data = config.ubigeo || {};
	var departments = data.departments || {};
	var stateMap = data.stateMap || {};
	var nextIndex = $('#ruana-tariffs-table tbody tr').length;
	var fields = ['id', 'carrier', 'state', 'province', 'district', 'ubigeo', 'min_weight', 'max_weight', 'price', 'route_minimum', 'agency_code', 'agency_name'];

	function updatePayload() {
		var rows = [];
		$('#ruana-tariffs-table tbody .ruana-tariff-row').each(function () {
			var $row = $(this);
			var row = {};
			fields.forEach(function (field) {
				row[field] = String($row.find('[name$="[' + field + ']"]').first().val() || '');
			});
			rows.push(row);
		});
		var $form = $('#mainform');
		var $payload = $('#ruana-envios-tariffs-payload');
		if (!$payload.length) {
			$payload = $('<input>', { type: 'hidden', id: 'ruana-envios-tariffs-payload', name: 'ruana_envios_manual_tariffs' });
		}
		$payload.val(JSON.stringify(rows)).appendTo($form);
	}

	function provinces(state) {
		var source = (departments[stateMap[state]] || {}).provinces || {};
		return Object.keys(source).filter(function (code) {
			var isLima = String(source[code].name || '').toUpperCase() === 'LIMA';
			return !((state === 'LMA' && !isLima) || (state === 'LIM' && isLima));
		}).map(function (code) { return { code: code, name: source[code].name, districts: source[code].districts || {} }; });
	}

	function fill($select, items, selected) {
		$select.empty().append($('<option>', { value: '', text: 'Elegir' }));
		items.forEach(function (item) {
			var $option = $('<option>', { value: item.value, text: item.label });
			if (item.code) { $option.attr('data-code', item.code); }
			$select.append($option);
		});
		$select.val(selected || '');
	}

	function updateDistricts($row, preserve) {
		var province = $row.find('.ruana-province').val() || '';
		var found = provinces($row.find('.ruana-state').val() || '').find(function (item) { return item.name === province; });
		var selected = preserve ? ($row.data('district') || $row.find('.ruana-district').val()) : '';
		var items = found ? Object.keys(found.districts).map(function (code) { return { value: found.districts[code], label: found.districts[code], code: code }; }) : [];
		fill($row.find('.ruana-district'), items, selected);
		$row.find('.ruana-ubigeo').val($row.find('.ruana-district option:selected').attr('data-code') || '');
		$row.removeData('district');
	}

	function updateProvinces($row, preserve) {
		var selected = preserve ? ($row.data('province') || $row.find('.ruana-province').val()) : '';
		fill($row.find('.ruana-province'), provinces($row.find('.ruana-state').val() || '').map(function (item) { return { value: item.name, label: item.name }; }), selected);
		updateDistricts($row, preserve);
		$row.removeData('province');
	}

	$('#ruana-tariffs-table tbody .ruana-tariff-row').each(function () {
		var $row = $(this);
		updateProvinces($row, true);
	});
	updatePayload();

	$(document)
		.on('submit', '#mainform', function () { updatePayload(); })
		.on('click', '#ruana-add-tariff', function () {
			var html = $('#tmpl-ruana-tariff-row').html().replace(/{{index}}/g, String(nextIndex++));
			var $row = $(html).appendTo('#ruana-tariffs-table tbody');
			updateProvinces($row, false);
			updatePayload();
		})
		.on('click', '.ruana-remove-tariff', function () { $(this).closest('tr').remove(); updatePayload(); })
		.on('change', '.ruana-state', function () { updateProvinces($(this).closest('tr'), false); })
		.on('change', '.ruana-province', function () { updateDistricts($(this).closest('tr'), false); })
		.on('change', '.ruana-district', function () {
			$(this).closest('tr').find('.ruana-ubigeo').val($(this).find('option:selected').attr('data-code') || '');
		})
		.on('input change', '#ruana-tariffs-table input,#ruana-tariffs-table select', function () { updatePayload(); });
})(jQuery);
