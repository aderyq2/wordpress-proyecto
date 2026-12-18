<?php

define( 'ABSPATH', __DIR__ );

require_once dirname( __DIR__ ) . '/includes/class-ruana-shipping-manager-xlsx.php';
require_once dirname( __DIR__ ) . '/includes/class-ruana-shipping-manager-importer.php';

function rsm_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

$headers = Ruana_Shipping_Manager_Importer::headers();
$rows = array(
	array( 'Shalom', 'Huancavelica', 'Huancavelica', 'Huancavelica', 0, 2, 15, 10, 'SHA-HUV', 'Agencia Huancavelica' ),
	array( 'Shalom', 'Huancavelica', 'Huancavelica', 'Huancavelica', 2, 5, 22, 10, 'SHA-HUV', 'Agencia Huancavelica' ),
);

$xlsx = tempnam( sys_get_temp_dir(), 'rsm-xlsx-' );
$csv  = tempnam( sys_get_temp_dir(), 'rsm-csv-' );
$shared_xlsx = tempnam( sys_get_temp_dir(), 'rsm-shared-' );
try {
	Ruana_Shipping_Manager_XLSX::write( $xlsx, $headers, $rows );
	$sheet = Ruana_Shipping_Manager_Importer::read_file( $xlsx, 'tarifas.xlsx' );
	rsm_assert( 3 === count( $sheet ), 'El XLSX no conservó encabezado y filas.' );
	rsm_assert( 'Agencia Huancavelica' === $sheet[1][9], 'El XLSX alteró el nombre de agencia.' );

	$zip = new ZipArchive();
	$zip->open( $shared_xlsx, ZipArchive::CREATE | ZipArchive::OVERWRITE );
	$zip->addFromString( 'xl/sharedStrings.xml', '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>transportista</t></si><si><t>Shalom</t></si></sst>' );
	$zip->addFromString( 'xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row><c r="A1" t="s"><v>0</v></c></row><row><c r="A2" t="s"><v>1</v></c></row></sheetData></worksheet>' );
	$zip->close();
	$shared_sheet = Ruana_Shipping_Manager_Importer::read_file( $shared_xlsx, 'excel-real.xlsx' );
	rsm_assert( 'transportista' === $shared_sheet[0][0] && 'Shalom' === $shared_sheet[1][0], 'No leyó cadenas compartidas de Excel.' );

	$csv_content = implode( ';', $headers ) . "\n" . implode( ';', $rows[0] ) . "\n";
	file_put_contents( $csv, $csv_content );
	$csv_sheet = Ruana_Shipping_Manager_Importer::read_file( $csv, 'tarifas.csv' );
	rsm_assert( 2 === count( $csv_sheet ), 'El CSV no se leyó correctamente.' );

	$input = Ruana_Shipping_Manager_Importer::map_sheet_rows( $sheet );
	$context = array(
		'carriers' => array( 'shalom' => 'Shalom', 'olva' => 'Olva Courier', 'serpost' => 'Serpost' ),
		'agencies' => array(
			array( 'carrier' => 'shalom', 'code' => 'SHA-HUV', 'name' => 'Agencia Huancavelica', 'ubigeos' => array( '090101' ) ),
		),
		'ubigeo' => array(
			'stateMap' => array( 'HUV' => '09' ),
			'departments' => array(
				'09' => array(
					'name' => 'Huancavelica',
					'provinces' => array(
						array( 'name' => 'Huancavelica', 'districts' => array( '090101' => 'Huancavelica' ) ),
					),
				),
			),
		),
	);
	$existing = array(
		array(
			'id' => 'tarifa-existente', 'carrier' => 'shalom', 'state' => 'HUV', 'province' => 'Huancavelica',
			'district' => 'Huancavelica', 'ubigeo' => '090101', 'min_weight' => 0, 'max_weight' => 2,
			'price' => 12, 'route_minimum' => 10, 'agency_code' => 'SHA-HUV', 'agency_name' => 'Agencia Huancavelica',
		),
	);
	$result = Ruana_Shipping_Manager_Importer::prepare( $input, $existing, $context );
	rsm_assert( empty( $result['errors'] ), 'La importación válida produjo errores.' );
	rsm_assert( 1 === $result['updated'] && 1 === $result['created'], 'No distinguió actualización y alta.' );
	rsm_assert( 2 === count( $result['merged'] ), 'La actualización creó un duplicado.' );
	$updated = array_values( array_filter( $result['merged'], static fn ( array $row ): bool => 0.0 === (float) $row['min_weight'] ) )[0];
	rsm_assert( 'tarifa-existente' === $updated['id'] && 15.0 === (float) $updated['price'], 'No conservó el ID o actualizó el precio.' );

	$invalid = $input[0];
	$invalid['agency_code'] = 'NO-VERIFICADA';
	$invalid['__row'] = 2;
	$rejected = Ruana_Shipping_Manager_Importer::prepare( array( $invalid ), $existing, $context );
	rsm_assert( ! empty( $rejected['errors'] ) && 0 === $rejected['created'] && 0 === $rejected['updated'], 'Aceptó una agencia no verificada.' );

	echo "OK: XLSX, CSV, actualización sin duplicados, rangos y agencia verificada.\n";
} finally {
	@unlink( $xlsx );
	@unlink( $csv );
	@unlink( $shared_xlsx );
}
