<?php

defined( 'ABSPATH' ) || exit;

final class Ruana_Shipping_Manager_XLSX {
	/** @param array<int,string> $headers
	 *  @param array<int,array<int|string,mixed>> $rows
	 */
	public static function write( string $path, array $headers, array $rows ): void {
		if ( ! class_exists( 'ZipArchive' ) ) {
			throw new RuntimeException( 'La extensión ZIP de PHP no está disponible.' );
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
			throw new RuntimeException( 'No se pudo crear el archivo Excel.' );
		}

		$sheet_rows = array_merge( array( $headers ), array_values( $rows ) );
		$sheet_xml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
		$sheet_xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
		$sheet_xml .= '<cols><col min="1" max="1" width="16" customWidth="1"/><col min="2" max="4" width="20" customWidth="1"/><col min="5" max="8" width="18" customWidth="1"/><col min="9" max="10" width="24" customWidth="1"/></cols><sheetData>';

		foreach ( $sheet_rows as $row_index => $row ) {
			$row_number = $row_index + 1;
			$sheet_xml .= '<row r="' . $row_number . '">';
			foreach ( array_values( $row ) as $column_index => $value ) {
				$reference = self::column_name( $column_index + 1 ) . $row_number;
				$style     = 0 === $row_index ? ' s="1"' : '';
				if ( 0 !== $row_index && in_array( $column_index, array( 4, 5, 6, 7 ), true ) && is_numeric( $value ) ) {
					$sheet_xml .= '<c r="' . $reference . '"' . $style . '><v>' . self::xml( (string) $value ) . '</v></c>';
				} else {
					$sheet_xml .= '<c r="' . $reference . '" t="inlineStr"' . $style . '><is><t xml:space="preserve">' . self::xml( (string) $value ) . '</t></is></c>';
				}
			}
			$sheet_xml .= '</row>';
		}

		$last_column = self::column_name( count( $headers ) );
		$last_row    = max( 1, count( $sheet_rows ) );
		$sheet_xml  .= '</sheetData><autoFilter ref="A1:' . $last_column . $last_row . '"/></worksheet>';

		$zip->addFromString( '[Content_Types].xml', self::content_types() );
		$zip->addFromString( '_rels/.rels', self::root_relationships() );
		$zip->addFromString( 'docProps/app.xml', self::app_properties() );
		$zip->addFromString( 'docProps/core.xml', self::core_properties() );
		$zip->addFromString( 'xl/workbook.xml', self::workbook() );
		$zip->addFromString( 'xl/_rels/workbook.xml.rels', self::workbook_relationships() );
		$zip->addFromString( 'xl/styles.xml', self::styles() );
		$zip->addFromString( 'xl/worksheets/sheet1.xml', $sheet_xml );
		$zip->close();
	}

	/** @return array<int,array<int,string>> */
	public static function read( string $path ): array {
		if ( ! class_exists( 'ZipArchive' ) ) {
			throw new RuntimeException( 'La extensión ZIP de PHP no está disponible.' );
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( $path ) ) {
			throw new RuntimeException( 'El archivo XLSX no es válido o está dañado.' );
		}

		$sheet_path = '';
		for ( $index = 0; $index < $zip->numFiles; ++$index ) {
			$name = (string) $zip->getNameIndex( $index );
			if ( preg_match( '#^xl/worksheets/sheet\d+\.xml$#', $name ) ) {
				$sheet_path = $name;
				break;
			}
		}
		if ( '' === $sheet_path ) {
			$zip->close();
			throw new RuntimeException( 'El archivo Excel no contiene una hoja legible.' );
		}

		$shared = array();
		$shared_stat = $zip->statName( 'xl/sharedStrings.xml' );
		$sheet_stat  = $zip->statName( $sheet_path );
		if ( ( is_array( $shared_stat ) && (int) ( $shared_stat['size'] ?? 0 ) > 20 * 1024 * 1024 ) || ( is_array( $sheet_stat ) && (int) ( $sheet_stat['size'] ?? 0 ) > 20 * 1024 * 1024 ) ) {
			$zip->close();
			throw new RuntimeException( 'El contenido descomprimido del archivo Excel es demasiado grande.' );
		}
		$shared_xml = $zip->getFromName( 'xl/sharedStrings.xml' );
		if ( is_string( $shared_xml ) ) {
			$xml = simplexml_load_string( $shared_xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA );
			if ( false !== $xml ) {
				foreach ( $xml->si as $item ) {
					$text = (string) $item->t;
					if ( '' === $text && isset( $item->r ) ) {
						foreach ( $item->r as $run ) {
							$text .= (string) $run->t;
						}
					}
					$shared[] = $text;
				}
			}
		}

		$sheet_content = $zip->getFromName( $sheet_path );
		$zip->close();
		if ( ! is_string( $sheet_content ) ) {
			throw new RuntimeException( 'No se pudo leer la hoja del archivo Excel.' );
		}

		$sheet = simplexml_load_string( $sheet_content, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA );
		if ( false === $sheet ) {
			throw new RuntimeException( 'La hoja Excel contiene XML inválido.' );
		}

		$rows = array();
		foreach ( $sheet->sheetData->row as $xml_row ) {
			$row = array();
			foreach ( $xml_row->c as $cell ) {
				$attributes = $cell->attributes();
				$reference  = (string) ( $attributes['r'] ?? '' );
				$type       = (string) ( $attributes['t'] ?? '' );
				preg_match( '/^[A-Z]+/', $reference, $matches );
				$column = self::column_index( $matches[0] ?? 'A' );
				if ( 's' === $type ) {
					$value = $shared[ (int) $cell->v ] ?? '';
				} elseif ( 'inlineStr' === $type ) {
					$value = (string) $cell->is->t;
					if ( '' === $value && isset( $cell->is->r ) ) {
						foreach ( $cell->is->r as $run ) {
							$value .= (string) $run->t;
						}
					}
				} else {
					$value = (string) $cell->v;
				}
				$row[ $column ] = trim( $value );
			}
			if ( ! empty( $row ) ) {
				ksort( $row );
				$max = max( array_keys( $row ) );
				$rows[] = array_replace( array_fill( 0, $max + 1, '' ), $row );
			}
			if ( count( $rows ) > 5001 ) {
				throw new RuntimeException( 'El archivo supera el límite de 5000 tarifas.' );
			}
		}

		return $rows;
	}

	private static function column_name( int $number ): string {
		$name = '';
		while ( $number > 0 ) {
			$number--;
			$name = chr( 65 + ( $number % 26 ) ) . $name;
			$number = intdiv( $number, 26 );
		}
		return $name;
	}

	private static function column_index( string $name ): int {
		$number = 0;
		foreach ( str_split( $name ) as $character ) {
			$number = $number * 26 + ord( $character ) - 64;
		}
		return max( 0, $number - 1 );
	}

	private static function xml( string $value ): string {
		return htmlspecialchars( $value, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}

	private static function content_types(): string {
		return '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/><Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/></Types>';
	}

	private static function root_relationships(): string {
		return '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/></Relationships>';
	}

	private static function workbook(): string {
		return '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Tarifas" sheetId="1" r:id="rId1"/></sheets></workbook>';
	}

	private static function workbook_relationships(): string {
		return '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
	}

	private static function styles(): string {
		return '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF24211E"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs></styleSheet>';
	}

	private static function core_properties(): string {
		$now = gmdate( 'Y-m-d\TH:i:s\Z' );
		return '<?xml version="1.0" encoding="UTF-8"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:creator>RUANA</dc:creator><dc:title>Tarifas Logística RUANA</dc:title><dcterms:created xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:created></cp:coreProperties>';
	}

	private static function app_properties(): string {
		return '<?xml version="1.0" encoding="UTF-8"?><Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes"><Application>RUANA Shipping Manager</Application></Properties>';
	}
}
