<?php
/**
 * Export und Import von Reservierungen (Buchungsdaten-Sicherung & Archivierung).
 *
 * Unterstützt Export nach JSON (vollständige, verlustfreie Sicherung inkl. aller
 * Zusatzfelder, Preispositionen und Rechnungen) sowie CSV (Excel-kompatibel).
 *
 * Unterstützt "Exportieren & Entfernen" zur Archivierung alter Buchungen aus der Datenbank.
 *
 * Beim Import werden bestehende IDs NICHT überschrieben oder verändert – nur fehlende
 * IDs werden wiederhergestellt.
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sodastma_Reservation_Export {

	const FORMAT  = 'sodala-stay-manager-export';
	const VERSION = 1;

	/**
	 * Führt den Export durch und liefert Daten, Dateinamen und Content-Type zurück.
	 *
	 * @param string $scope   'all' | 'filtered' | 'selected'
	 * @param array  $options Zusätzliche Optionen (format, status, search, selected_ids, delete_after_export)
	 * @return array
	 */
	public static function export( $scope = 'all', $options = array() ) {
		global $wpdb;
		$table = $wpdb->prefix . 'sodastma_reservations';

		$ids = self::resolve_ids_for_scope( $scope, $options );

		if ( empty( $ids ) ) {
			return array(
				'success' => false,
				'error'   => __( 'Keine Aufenthalte zum Exportieren gefunden.', 'sodala-stay-manager' ),
			);
		}

		$reservations = self::get_reservations_data( $ids );

		$format    = isset( $options['format'] ) && 'csv' === strtolower( $options['format'] ) ? 'csv' : 'json';
		$timestamp = current_time( 'Y-m-d_H-i' );
		$prefix    = sanitize_file_name( __( 'sodastma-reservierungen', 'sodala-stay-manager' ) );
		if ( '' === $prefix ) {
			$prefix = 'sodastma-reservations';
		}

		if ( 'csv' === $format ) {
			$data         = self::build_csv( $reservations );
			$filename     = "{$prefix}-{$timestamp}.csv";
			$content_type = 'text/csv; charset=UTF-8';
		} else {
			$data         = self::build_json( $reservations );
			$filename     = "{$prefix}-{$timestamp}.json";
			$content_type = 'application/json; charset=UTF-8';
		}

		$deleted = false;
		if ( ! empty( $options['delete_after_export'] ) ) {
			self::delete_reservations( $ids );
			$deleted = true;
		}

		return array(
			'success'      => true,
			'data'         => $data,
			'filename'     => $filename,
			'content_type' => $content_type,
			'count'        => count( $reservations ),
			'deleted'      => $deleted,
			'deleted_count'=> $deleted ? count( $ids ) : 0,
		);
	}

	/**
	 * Ermittelt die zu exportierenden Reservierungs-IDs je nach gewähltem Umfang.
	 *
	 * @param string $scope
	 * @param array  $options
	 * @return array
	 */
	public static function resolve_ids_for_scope( $scope, $options = array() ) {
		global $wpdb;
		$table = $wpdb->prefix . 'sodastma_reservations';

		if ( 'selected' === $scope ) {
			$raw_ids = $options['selected_ids'] ?? array();
			if ( is_string( $raw_ids ) ) {
				$raw_ids = explode( ',', $raw_ids );
			}
			$clean_ids = array_filter( array_map( 'intval', (array) $raw_ids ) );
			if ( empty( $clean_ids ) ) {
				return array();
			}
			$placeholders = implode( ', ', array_fill( 0, count( $clean_ids ), '%d' ) );
			return $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE id IN ($placeholders) ORDER BY arrival DESC", $clean_ids ) );
		}

		if ( 'filtered' === $scope ) {
			$status = isset( $options['status'] ) ? sanitize_text_field( $options['status'] ) : 'all';
			$search = isset( $options['search'] ) ? trim( sanitize_text_field( $options['search'] ) ) : '';

			list( $where, $args ) = Sodastma_Reservation::status_filter_sql( $status, $search );

			return $wpdb->get_col(
				$wpdb->prepare(
					"SELECT res.id FROM {$table} res
					INNER JOIN {$wpdb->prefix}sodastma_resources qr ON qr.id = res.resource_id
					INNER JOIN {$wpdb->posts} p ON p.ID = qr.post_id
					WHERE {$where}
					ORDER BY res.arrival DESC",
					$args
				)
			);
		}

		// Standard: 'all'
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is safely prefixed.
		return $wpdb->get_col( "SELECT id FROM {$table} ORDER BY arrival DESC" );
	}

	/**
	 * Lädt alle Reservierungsdaten inkl. Zusatzfelder, Preiszeilen und Einheiten für die IDs.
	 *
	 * @param array $ids
	 * @return array
	 */
	public static function get_reservations_data( array $ids ) {
		global $wpdb;
		if ( empty( $ids ) ) {
			return array();
		}

		$table_res         = $wpdb->prefix . 'sodastma_reservations';
		$table_resources   = $wpdb->prefix . 'sodastma_resources';
		$table_units       = $wpdb->prefix . 'sodastma_resource_units';
		$table_custom_vals = $wpdb->prefix . 'sodastma_reservation_custom_values';
		$table_fields      = $wpdb->prefix . 'sodastma_custom_fields';
		$table_price_items = $wpdb->prefix . 'sodastma_reservation_price_items';
		$table_invoices    = $wpdb->prefix . 'sodastma_invoices';
		$table_payments    = $wpdb->prefix . 'sodastma_payments';

		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );

		// 1. Haupt-Reservierungszeilen
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT res.*, p.post_title AS resource_title, qu.label AS unit_label FROM {$table_res} res LEFT JOIN {$table_resources} qr ON qr.id = res.resource_id LEFT JOIN {$wpdb->posts} p ON p.ID = qr.post_id LEFT JOIN {$table_units} qu ON qu.id = res.unit_id WHERE res.id IN ($placeholders) ORDER BY res.arrival DESC", $ids ) );

		if ( empty( $rows ) ) {
			return array();
		}

		// 2. Zusatzfelder
		$custom_rows = $wpdb->get_results( $wpdb->prepare( "SELECT cv.reservation_id, cv.field_id, cf.label AS field_label, cv.value FROM {$table_custom_vals} cv LEFT JOIN {$table_fields} cf ON cf.id = cv.field_id WHERE cv.reservation_id IN ($placeholders)", $ids ) );
		$custom_map  = array();
		foreach ( $custom_rows as $cr ) {
			$custom_map[ $cr->reservation_id ][] = array(
				'field_id'    => (int) $cr->field_id,
				'field_label' => $cr->field_label ?: '',
				'value'       => $cr->value,
			);
		}

		// 3. Preis-Positionen
		$item_rows = $wpdb->get_results( $wpdb->prepare( "SELECT reservation_id, item_date, nights, label, amount, tax_rate, rule_id, calculation_mode, is_pass_through, sort_order FROM {$table_price_items} WHERE reservation_id IN ($placeholders) ORDER BY sort_order ASC, id ASC", $ids ) );
		$items_map = array();
		foreach ( $item_rows as $ir ) {
			$items_map[ $ir->reservation_id ][] = array(
				'item_date'        => $ir->item_date,
				'nights'           => isset( $ir->nights ) && null !== $ir->nights ? (int) $ir->nights : null,
				'label'            => $ir->label,
				'amount'           => (float) $ir->amount,
				'tax_rate'         => null !== $ir->tax_rate && '' !== $ir->tax_rate ? (float) $ir->tax_rate : null,
				'rule_id'          => $ir->rule_id ? (int) $ir->rule_id : null,
				'calculation_mode' => $ir->calculation_mode ? $ir->calculation_mode : null,
				'is_pass_through'  => ! empty( $ir->is_pass_through ) ? 1 : 0,
				'sort_order'       => (int) $ir->sort_order,
			);
		}

		// 4. Rechnungen -- sodastma_invoices existiert nur mit aktivem Sodala Stay Manager Pro (siehe
		// Projekthandbuch.md, Entscheidungslog "SSM Core/Addon-Split", Schritt 5); ohne Addon bleibt
		// $invoices_map leer, die Tabelle anzusprechen würde sonst einen DB-Fehler auslösen.
		$invoices_map = array();
		if ( class_exists( 'Sodastma_Invoice' ) ) {
			$inv_rows = $wpdb->get_results( $wpdb->prepare( "SELECT reservation_id, invoice_number, issued_at, status, arrival, departure FROM {$table_invoices} WHERE reservation_id IN ($placeholders)", $ids ) );
			foreach ( $inv_rows as $invr ) {
				$invoices_map[ $invr->reservation_id ][] = array(
					'invoice_number' => $invr->invoice_number,
					'issued_at'      => $invr->issued_at,
					'status'         => $invr->status,
					'arrival'        => $invr->arrival,
					'departure'      => $invr->departure,
				);
			}
		}

		// 5. Zahlungen (siehe Projekthandbuch.md, Entscheidungslog 2026-10-31
		// "Zahlungseingang/Statistik-Modul") -- invoice_id wird bewusst NICHT exportiert: Rechnungen
		// bekommen beim Restore eine neue Auto-Increment-ID (anders als Reservierungen, die ihre
		// exakte Original-ID behalten), eine ID-Umschreibung wäre hier unnötige Komplexität für ein
		// rein optionales Zuordnungsfeld. Die bereits eingefrorene tax_breakdown bleibt davon unberührt.
		$payment_rows = $wpdb->get_results( $wpdb->prepare( "SELECT reservation_id, amount, method, received_at, note, estimated, includes_pass_through, tax_breakdown FROM {$table_payments} WHERE reservation_id IN ($placeholders) ORDER BY received_at IS NULL, received_at ASC, id ASC", $ids ) );
		$payments_map = array();
		foreach ( $payment_rows as $pr ) {
			$payments_map[ $pr->reservation_id ][] = array(
				'amount'                => (float) $pr->amount,
				'method'                => $pr->method,
				'received_at'           => $pr->received_at,
				'note'                  => $pr->note,
				'estimated'             => (bool) $pr->estimated,
				'includes_pass_through' => (bool) $pr->includes_pass_through,
				'tax_breakdown'         => $pr->tax_breakdown,
			);
		}

		// Alles zusammenbauen
		$result = array();
		foreach ( $rows as $r ) {
			$res_id = (int) $r->id;
			$result[] = array(
				'id'             => $res_id,
				'resource_id'    => (int) $r->resource_id,
				'resource_title' => $r->resource_title ?: '',
				'unit_id'        => $r->unit_id ? (int) $r->unit_id : null,
				'unit_label'     => $r->unit_label ?: '',
				'status'         => $r->status,
				'arrival'        => $r->arrival,
				'departure'      => $r->departure,
				'guest_name'     => $r->guest_name,
				'guest_email'    => $r->guest_email,
				'guest_street'   => $r->guest_street ?: '',
				'guest_zip'      => $r->guest_zip ?: '',
				'guest_city'     => $r->guest_city ?: '',
				'guest_country'  => $r->guest_country ?: '',
				'adults'         => (int) $r->adults,
				'children'       => (int) $r->children,
				'base_price'     => (float) $r->base_price,
				'total_price'    => (float) $r->total_price,
				'paid_amount'    => (float) $r->paid_amount,
				'currency'       => $r->currency ?: 'EUR',
				'source'         => $r->source ?: 'website',
				'external_uid'   => $r->external_uid ?: '',
				'sequence'       => (int) $r->sequence,
				'notes'          => $r->notes ?: '',
				'exclude_from_revenue' => ! empty( $r->exclude_from_revenue ),
				'created_at'     => $r->created_at,
				'updated_at'     => $r->updated_at,
				'custom_values'  => $custom_map[ $res_id ] ?? array(),
				'price_items'    => $items_map[ $res_id ] ?? array(),
				'invoices'       => $invoices_map[ $res_id ] ?? array(),
				'payments'       => $payments_map[ $res_id ] ?? array(),
			);
		}

		return $result;
	}

	/**
	 * Baut den JSON-Exportstring.
	 *
	 * @param array $reservations
	 * @return string
	 */
	public static function build_json( array $reservations ) {
		$payload = array(
			'format'         => self::FORMAT,
			'version'        => self::VERSION,
			'plugin_version' => defined( 'SODASTMA_VERSION' ) ? SODASTMA_VERSION : '0.9.12',
			'site_url'       => get_site_url(),
			'exported_at'    => current_time( 'mysql' ),
			'count'          => count( $reservations ),
			'reservations'   => $reservations,
		);

		return wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * Baut den CSV-Exportstring (Excel-kompatibel, UTF-8 BOM, Semikolon-getrennt).
	 *
	 * @param array $reservations
	 * @return string
	 */
	public static function build_csv( array $reservations, array $options = array() ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory stream for CSV generation.
		$output = fopen( 'php://temp', 'r+' );

		// UTF-8 BOM für Excel
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputs -- In-memory stream write.
		fputs( $output, "\xEF\xBB\xBF" );

		$translated_headers   = ! empty( $options['translated_headers'] );
		$include_pass_through = ! empty( $options['include_pass_through'] );

		// Alle benutzerdefinierten Felder ermitteln (sortiert nach Reihenfolge)
		$all_custom_fields = Sodastma_Custom_Field::all();
		$custom_columns    = array(); // field_id => label

		if ( ! empty( $all_custom_fields ) ) {
			foreach ( $all_custom_fields as $cf ) {
				$custom_columns[ (int) $cf->id ] = $cf->label;
			}
		}

		// Falls in den exportierten Reservierungen weitere Zusatzfelder vorkommen, die evtl. nicht mehr in all() sind:
		foreach ( $reservations as $r ) {
			if ( ! empty( $r['custom_values'] ) && is_array( $r['custom_values'] ) ) {
				foreach ( $r['custom_values'] as $cv ) {
					$fid   = ! empty( $cv['field_id'] ) ? (int) $cv['field_id'] : 0;
					$label = ! empty( $cv['field_label'] ) ? $cv['field_label'] : ( $fid ? "Feld {$fid}" : '' );
					if ( $label && ! in_array( $label, $custom_columns, true ) ) {
						$key = $fid ?: $label;
						$custom_columns[ $key ] = $label;
					}
				}
			}
		}

		if ( $translated_headers ) {
			$headers = array(
				__( 'ID', 'sodala-stay-manager' ),
				__( 'Name', 'sodala-stay-manager' ),
				__( 'E-Mail', 'sodala-stay-manager' ),
				__( 'Erwachsene', 'sodala-stay-manager' ),
				__( 'Kinder', 'sodala-stay-manager' ),
				__( 'Anreise', 'sodala-stay-manager' ),
				__( 'Abreise', 'sodala-stay-manager' ),
				__( 'Nächte', 'sodala-stay-manager' ),
				__( 'Gebucht am', 'sodala-stay-manager' ),
				__( 'Land', 'sodala-stay-manager' ),
				__( 'Status', 'sodala-stay-manager' ),
				__( 'Unterkunft', 'sodala-stay-manager' ),
				__( 'Einheit', 'sodala-stay-manager' ),
				__( 'Preis', 'sodala-stay-manager' ),
				__( 'Bezahlt', 'sodala-stay-manager' ),
				__( 'Steuer', 'sodala-stay-manager' ),
			);
			if ( $include_pass_through ) {
				$headers[] = __( 'Durchlaufender Posten', 'sodala-stay-manager' );
			}
			$headers[] = __( 'Straße', 'sodala-stay-manager' );
			$headers[] = __( 'Ort', 'sodala-stay-manager' );
			$headers[] = __( 'PLZ', 'sodala-stay-manager' );
			$headers[] = __( 'Informationen', 'sodala-stay-manager' );
		} else {
			// Kopfzeile gemäss Screenshot (Altsystem-kompatibel)
			$headers = array(
				'ID',
				'Name',
				'Email',
				'Adults',
				'Children',
				'From',
				'To',
				'Times',
				'Reserved',
				'Country',
				'Status',
				'Resource',
				'Resource space',
				'Price',
				'Paid',
				'Tax',
			);
			if ( $include_pass_through ) {
				$headers[] = 'Pass-through';
			}
			$headers[] = 'Street';
			$headers[] = 'City';
			$headers[] = 'PostCode';
			$headers[] = 'Informationen';
		}

		// Alle benutzerdefinierten Felder automatisch hinten anfügen
		foreach ( $custom_columns as $col_label ) {
			$headers[] = $col_label;
		}

		fputcsv( $output, $headers, ';' );

		$tax_mode       = get_option( 'sodastma_tax_mode', 'inclusive' );
		$small_business = '1' === get_option( 'sodastma_small_business', '0' );
		$taxes_enabled  = ! $small_business && 'none' !== $tax_mode;
		$default_vat    = (float) get_option( 'sodastma_vat_rate', '7' );

		foreach ( $reservations as $r ) {
			$arrival_dt   = ! empty( $r['arrival'] ) ? new DateTime( substr( $r['arrival'], 0, 10 ) ) : null;
			$departure_dt = ! empty( $r['departure'] ) ? new DateTime( substr( $r['departure'], 0, 10 ) ) : null;
			$nights       = ( $arrival_dt && $departure_dt ) ? $departure_dt->diff( $arrival_dt )->days : 0;

			// Steuer (MwSt.) berechnen
			$tax_amount = 0.0;
			if ( $taxes_enabled ) {
				if ( ! empty( $r['price_items'] ) && is_array( $r['price_items'] ) ) {
					foreach ( $r['price_items'] as $item ) {
						$rate = isset( $item['tax_rate'] ) && null !== $item['tax_rate'] && '' !== $item['tax_rate'] ? (float) $item['tax_rate'] : null;
						if ( null !== $rate && $rate > 0 ) {
							if ( 'exclusive' === $tax_mode ) {
								$tax_amount += (float) $item['amount'] * ( $rate / 100 );
							} else {
								$tax_amount += (float) $item['amount'] * ( $rate / ( 100 + $rate ) );
							}
						}
					}
				} elseif ( (float) $default_vat > 0 && (float) $r['total_price'] > 0 ) {
					if ( 'exclusive' === $tax_mode ) {
						$tax_amount = (float) $r['total_price'] * ( $default_vat / 100 );
					} else {
						$tax_amount = (float) $r['total_price'] * ( $default_vat / ( 100 + $default_vat ) );
					}
				}
			}

			// Durchlaufende Posten (z. B. Kurtaxe) berechnen
			$pass_through_amount = 0.0;
			if ( $include_pass_through && ! empty( $r['price_items'] ) && is_array( $r['price_items'] ) ) {
				foreach ( $r['price_items'] as $item ) {
					if ( Sodastma_Payment::is_pass_through_item( $item ) ) {
						$pass_through_amount += (float) ( $item['amount'] ?? 0 );
					}
				}
			}

			// Zusatzfelder für diese Reservierung mappen (sowohl nach ID als auch nach Label)
			$res_custom_map = array();
			if ( ! empty( $r['custom_values'] ) && is_array( $r['custom_values'] ) ) {
				foreach ( $r['custom_values'] as $cv ) {
					$val = is_array( $cv['value'] ) ? implode( ', ', $cv['value'] ) : (string) $cv['value'];
					if ( ! empty( $cv['field_id'] ) ) {
						$res_custom_map[ (int) $cv['field_id'] ] = $val;
					}
					if ( ! empty( $cv['field_label'] ) ) {
						$res_custom_map[ $cv['field_label'] ] = $val;
					}
				}
			}

			$row = array(
				$r['id'],
				$r['guest_name'],
				$r['guest_email'],
				$r['adults'],
				$r['children'],
				$r['arrival'],
				$r['departure'],
				$nights,
				$r['created_at'],
				$r['guest_country'],
				$r['status'],
				$r['resource_title'],
				$r['unit_label'],
				number_format( (float) $r['total_price'], 2, ',', '' ),
				number_format( (float) $r['paid_amount'], 2, ',', '' ),
				number_format( (float) $tax_amount, 2, ',', '' ),
			);
			if ( $include_pass_through ) {
				$row[] = number_format( (float) $pass_through_amount, 2, ',', '' );
			}
			$row[] = $r['guest_street'];
			$row[] = $r['guest_city'];
			$row[] = $r['guest_zip'];
			$row[] = $r['notes'];

			// Werte der benutzerdefinierten Felder anhängen
			foreach ( $custom_columns as $col_key => $col_label ) {
				$val = '';
				if ( is_int( $col_key ) && isset( $res_custom_map[ $col_key ] ) ) {
					$val = $res_custom_map[ $col_key ];
				} elseif ( isset( $res_custom_map[ $col_label ] ) ) {
					$val = $res_custom_map[ $col_label ];
				}
				$row[] = $val;
			}

			fputcsv( $output, $row, ';' );
		}

		rewind( $output );
		$csv_string = stream_get_contents( $output );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close in-memory stream.
		fclose( $output );

		return $csv_string;
	}

	/**
	 * Entfernt die übergebenen Reservierungs-IDs vollständig aus der Datenbank.
	 *
	 * @param array $ids
	 * @return bool
	 */
	public static function delete_reservations( array $ids ) {
		global $wpdb;
		if ( empty( $ids ) ) {
			return false;
		}

		$clean_ids    = array_map( 'intval', $ids );
		$placeholders = implode( ', ', array_fill( 0, count( $clean_ids ), '%d' ) );

		$table_res     = $wpdb->prefix . 'sodastma_reservations';
		$table_custom  = $wpdb->prefix . 'sodastma_reservation_custom_values';
		$table_items   = $wpdb->prefix . 'sodastma_reservation_price_items';
		$table_invoices= $wpdb->prefix . 'sodastma_invoices';
		$table_coupons = $wpdb->prefix . 'sodastma_reservation_coupons';
		$table_payments= $wpdb->prefix . 'sodastma_payments';

		$wpdb->query( 'START TRANSACTION' );

		try {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table_custom} WHERE reservation_id IN ($placeholders)", $clean_ids ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table_items} WHERE reservation_id IN ($placeholders)", $clean_ids ) );
			// sodastma_invoices existiert nur mit aktivem Sodala Stay Manager Pro (siehe Projekthandbuch.md,
			// Entscheidungslog "SSM Core/Addon-Split", Schritt 5).
			if ( class_exists( 'Sodastma_Invoice' ) ) {
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$table_invoices} WHERE reservation_id IN ($placeholders)", $clean_ids ) );
			}
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table_coupons} WHERE reservation_id IN ($placeholders)", $clean_ids ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table_payments} WHERE reservation_id IN ($placeholders)", $clean_ids ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table_res} WHERE id IN ($placeholders)", $clean_ids ) );

			$wpdb->query( 'COMMIT' );

			do_action( 'sodastma_reservations_bulk_deleted', $clean_ids );
			return true;
		} catch ( Exception $e ) {
			$wpdb->query( 'ROLLBACK' );
			return false;
		}
	}

	/**
	 * Bereinigt EINEN Wert aus einer Importdatei nach seiner Art.
	 *
	 * Importdateien kommen von außen: json_decode()/fgetcsv() liefern, was darin steht, und
	 * bereinigen nichts. Die Zeilen werden zwar per $wpdb->insert() geschrieben (SQL-sicher), aber
	 * ohne diese Bereinigung stünde beliebiger Text in Gastname, Notizen oder Anschrift -- Felder,
	 * die an vielen Stellen angezeigt werden -- und der Status könnte ein beliebiger String sein.
	 *
	 * Rückgabe null heißt "nicht verwertbar": Der Aufrufer fällt dann auf seinen Standardwert zurück,
	 * als stünde das Feld nicht in der Datei.
	 *
	 * Arten: text, textarea, email, key, currency, status, datetime.
	 *
	 * @param string $kind  Art des Felds.
	 * @param mixed  $value Rohwert.
	 * @return string|null
	 */
	private static function import_value( $kind, $value ) {
		if ( null === $value || ! is_scalar( $value ) ) {
			return null;
		}
		$value = (string) $value;

		switch ( $kind ) {
			case 'text':
				return sanitize_text_field( $value );
			case 'textarea':
				return sanitize_textarea_field( $value );
			case 'email':
				return sanitize_email( $value );
			case 'key':
				return sanitize_key( $value );
			case 'currency':
				$currency = strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', $value ), 0, 3 ) );
				return '' === $currency ? null : $currency;
			case 'status':
				$status = sanitize_key( $value );
				return in_array( $status, array( Sodastma_Reservation::STATUS_PENDING, Sodastma_Reservation::STATUS_APPROVED, Sodastma_Reservation::STATUS_REJECTED, Sodastma_Reservation::STATUS_CANCELLED ), true ) ? $status : null;
			case 'datetime':
				$value = trim( $value );
				if ( preg_match( '/^\d{4}-\d{2}-\d{2}(?:[ T]\d{2}:\d{2}(?::\d{2})?)?$/', $value ) ) {
					return $value;
				}
				// Fremdformat (z. B. 01.12.2026 aus einer Altsystem-CSV): normalisieren statt blind
				// einzufügen. strtotime() arbeitet in UTC, gmdate() gibt dieselbe Uhrzeit zurück.
				$timestamp = '' === $value ? false : strtotime( $value );
				return false === $timestamp ? null : gmdate( 'Y-m-d H:i:s', $timestamp );
		}
		return null;
	}

	/**
	 * Bereinigt einen Datensatz aus der JSON-Importdatei samt seiner verschachtelten Listen
	 * (Zusatzwerte, Preispositionen, Zahlungen, Rechnungen). Siehe import_value().
	 *
	 * Zahlen werden an der Verwendungsstelle ohnehin gecastet und hier nicht angefasst, ebenso
	 * `tax_breakdown` (wird später dekodiert und gegen den Betrag geprüft bzw. neu berechnet).
	 *
	 * @param mixed $r Rohdatensatz.
	 * @return array|null Bereinigter Datensatz, null wenn die Zeile kein Datensatz ist.
	 */
	private static function sanitize_import_record( $r ) {
		if ( ! is_array( $r ) ) {
			return null;
		}

		$kinds = array(
			'status'         => 'status',
			'arrival'        => 'datetime',
			'departure'      => 'datetime',
			'created_at'     => 'datetime',
			'updated_at'     => 'datetime',
			'guest_name'     => 'text',
			'guest_email'    => 'email',
			'guest_street'   => 'text',
			'guest_zip'      => 'text',
			'guest_city'     => 'text',
			'guest_country'  => 'text',
			'resource_title' => 'text',
			'external_uid'   => 'text',
			'currency'       => 'currency',
			'source'         => 'key',
			'notes'          => 'textarea',
		);
		foreach ( $kinds as $field => $kind ) {
			if ( array_key_exists( $field, $r ) ) {
				$r[ $field ] = self::import_value( $kind, $r[ $field ] );
			}
		}

		// Verschachtelte Listen: Einträge, die keine Arrays sind, entfallen.
		if ( isset( $r['custom_values'] ) ) {
			$clean = array();
			foreach ( (array) $r['custom_values'] as $cv ) {
				if ( ! is_array( $cv ) ) {
					continue;
				}
				if ( array_key_exists( 'field_label', $cv ) ) {
					$cv['field_label'] = self::import_value( 'text', $cv['field_label'] );
				}
				if ( array_key_exists( 'value', $cv ) ) {
					$cv['value'] = is_array( $cv['value'] ) ? map_deep( $cv['value'], 'sanitize_text_field' ) : self::import_value( 'text', $cv['value'] );
				}
				$clean[] = $cv;
			}
			$r['custom_values'] = $clean;
		}

		if ( isset( $r['price_items'] ) ) {
			$clean = array();
			foreach ( (array) $r['price_items'] as $pi ) {
				if ( ! is_array( $pi ) ) {
					continue;
				}
				foreach ( array( 'label' => 'text', 'item_date' => 'datetime', 'calculation_mode' => 'key' ) as $field => $kind ) {
					if ( array_key_exists( $field, $pi ) ) {
						$pi[ $field ] = self::import_value( $kind, $pi[ $field ] );
					}
				}
				$clean[] = $pi;
			}
			$r['price_items'] = $clean;
		}

		if ( isset( $r['payments'] ) ) {
			$clean = array();
			foreach ( (array) $r['payments'] as $pay ) {
				if ( ! is_array( $pay ) ) {
					continue;
				}
				foreach ( array( 'method' => 'key', 'received_at' => 'datetime', 'note' => 'textarea' ) as $field => $kind ) {
					if ( array_key_exists( $field, $pay ) ) {
						$pay[ $field ] = self::import_value( $kind, $pay[ $field ] );
					}
				}
				$clean[] = $pay;
			}
			$r['payments'] = $clean;
		}

		if ( isset( $r['invoices'] ) ) {
			$clean = array();
			foreach ( (array) $r['invoices'] as $inv ) {
				if ( ! is_array( $inv ) ) {
					continue;
				}
				foreach ( array( 'invoice_number' => 'text', 'issued_at' => 'datetime', 'status' => 'key', 'arrival' => 'datetime', 'departure' => 'datetime' ) as $field => $kind ) {
					if ( array_key_exists( $field, $inv ) ) {
						$inv[ $field ] = self::import_value( $kind, $inv[ $field ] );
					}
				}
				$clean[] = $inv;
			}
			$r['invoices'] = $clean;
		}

		return $r;
	}

	/**
	 * Importiert Reservierungen aus einer Datei oder einem String.
	 *
	 * WICHTIG: IDs, die bereits in der Datenbank existieren, werden NICHT überschrieben
	 * oder verändert. Nur fehlende IDs werden mit ihren Daten eingefügt.
	 *
	 * @param string $content_or_filepath
	 * @return array
	 */
	public static function import( $content_or_filepath ) {
		$content = $content_or_filepath;
		if ( file_exists( $content_or_filepath ) ) {
			$content = file_get_contents( $content_or_filepath );
		}

		$content = trim( (string) $content );
		if ( empty( $content ) ) {
			return array(
				'success' => false,
				'error'   => __( 'Die Datei ist leer oder konnte nicht gelesen werden.', 'sodala-stay-manager' ),
			);
		}

		// Format-Erkennung: Prüfen ob JSON
		if ( '{' === $content[0] || '[' === $content[0] ) {
			return self::import_json( $content );
		}

		// Ansonsten als CSV behandeln
		return self::import_csv( $content );
	}

	/**
	 * Erzeugt eine verständliche Fehlermeldung für ungültiges JSON inkl. Zeilennummer des ersten Syntaxfehlers.
	 *
	 * @param string $json_str
	 * @return string
	 */
	public static function invalid_json_message( $json_str ) {
		$line = self::find_json_error_line( (string) $json_str );
		if ( $line > 0 ) {
			return sprintf(
				/* translators: %d: Zeilennummer des ersten JSON-Syntaxfehlers */
				__( 'Die Datei enthält kein gültiges JSON (Fehler in Zeile %d).', 'sodala-stay-manager' ),
				$line
			);
		}
		return __( 'Die Datei enthält kein gültiges JSON.', 'sodala-stay-manager' );
	}

	/**
	 * Ermittelt die 1-basierte Zeilennummer des ersten JSON-Syntaxfehlers (z. B. fehlendes Komma),
	 * da json_decode() keine Positionsangabe liefert.
	 *
	 * @param string $json_str
	 * @return int Zeilennummer (>= 1) oder 0, wenn kein Syntaxfehler gefunden wurde.
	 */
	public static function find_json_error_line( $json_str ) {
		if ( 0 === strpos( $json_str, "\xEF\xBB\xBF" ) ) {
			$json_str = substr( $json_str, 3 );
		}

		$len   = strlen( $json_str );
		$pos   = 0;
		$line  = 1;
		$state = 'top_expect_value';
		$stack = array();

		while ( $pos < $len ) {
			$ch = $json_str[ $pos ];

			if ( ' ' === $ch || "\t" === $ch || "\r" === $ch || "\n" === $ch ) {
				if ( "\n" === $ch ) {
					++$line;
				}
				++$pos;
				continue;
			}

			$token_line = $line;
			$token_type = '';

			if ( '{' === $ch || '}' === $ch || '[' === $ch || ']' === $ch || ':' === $ch || ',' === $ch ) {
				$token_type = $ch;
				++$pos;
			} elseif ( '"' === $ch ) {
				$token_type = 'string';
				++$pos;
				$closed = false;
				while ( $pos < $len ) {
					$c = $json_str[ $pos ];
					if ( '\\' === $c ) {
						$pos += 2;
						continue;
					}
					if ( '"' === $c ) {
						$closed = true;
						++$pos;
						break;
					}
					if ( "\n" === $c || "\r" === $c ) {
						return $token_line;
					}
					++$pos;
				}
				if ( ! $closed ) {
					return $token_line;
				}
			} elseif ( preg_match( '/\G(?:true|false|null)/', $json_str, $m, 0, $pos ) ) {
				$token_type = 'literal';
				$pos       += strlen( $m[0] );
			} elseif ( preg_match( '/\G-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?/', $json_str, $m, 0, $pos ) ) {
				$token_type = 'number';
				$pos       += strlen( $m[0] );
			} else {
				return $token_line;
			}

			$is_value_start = in_array( $token_type, array( '{', '[', 'string', 'number', 'literal' ), true );

			switch ( $state ) {
				case 'top_expect_value':
					if ( '{' === $token_type ) {
						$stack[] = 'top_done';
						$state   = 'object_expect_key_or_end';
					} elseif ( '[' === $token_type ) {
						$stack[] = 'top_done';
						$state   = 'array_expect_value_or_end';
					} elseif ( $is_value_start ) {
						$state = 'top_done';
					} else {
						return $token_line;
					}
					break;

				case 'top_done':
					return $token_line;

				case 'object_expect_key_or_end':
					if ( '}' === $token_type ) {
						$state = array_pop( $stack );
					} elseif ( 'string' === $token_type ) {
						$state = 'object_expect_colon';
					} else {
						return $token_line;
					}
					break;

				case 'object_expect_key':
					if ( 'string' === $token_type ) {
						$state = 'object_expect_colon';
					} else {
						return $token_line;
					}
					break;

				case 'object_expect_colon':
					if ( ':' === $token_type ) {
						$state = 'object_expect_value';
					} else {
						return $token_line;
					}
					break;

				case 'object_expect_value':
					if ( '{' === $token_type ) {
						$stack[] = 'object_expect_comma_or_end';
						$state   = 'object_expect_key_or_end';
					} elseif ( '[' === $token_type ) {
						$stack[] = 'object_expect_comma_or_end';
						$state   = 'array_expect_value_or_end';
					} elseif ( $is_value_start ) {
						$state = 'object_expect_comma_or_end';
					} else {
						return $token_line;
					}
					break;

				case 'object_expect_comma_or_end':
					if ( ',' === $token_type ) {
						$state = 'object_expect_key';
					} elseif ( '}' === $token_type ) {
						$state = array_pop( $stack );
					} else {
						return $token_line;
					}
					break;

				case 'array_expect_value_or_end':
					if ( ']' === $token_type ) {
						$state = array_pop( $stack );
					} elseif ( '{' === $token_type ) {
						$stack[] = 'array_expect_comma_or_end';
						$state   = 'object_expect_key_or_end';
					} elseif ( '[' === $token_type ) {
						$stack[] = 'array_expect_comma_or_end';
						$state   = 'array_expect_value_or_end';
					} elseif ( $is_value_start ) {
						$state = 'array_expect_comma_or_end';
					} else {
						return $token_line;
					}
					break;

				case 'array_expect_value':
					if ( '{' === $token_type ) {
						$stack[] = 'array_expect_comma_or_end';
						$state   = 'object_expect_key_or_end';
					} elseif ( '[' === $token_type ) {
						$stack[] = 'array_expect_comma_or_end';
						$state   = 'array_expect_value_or_end';
					} elseif ( $is_value_start ) {
						$state = 'array_expect_comma_or_end';
					} else {
						return $token_line;
					}
					break;

				case 'array_expect_comma_or_end':
					if ( ',' === $token_type ) {
						$state = 'array_expect_value';
					} elseif ( ']' === $token_type ) {
						$state = array_pop( $stack );
					} else {
						return $token_line;
					}
					break;
			}
		}

		if ( 'top_done' !== $state || ! empty( $stack ) ) {
			return $line;
		}

		return 0;
	}

	/**
	 * Importiert aus JSON.
	 *
	 * @param string $json_str
	 * @return array
	 */
	private static function import_json( $json_str ) {
		global $wpdb;

		$data = json_decode( $json_str, true );
		if ( ! is_array( $data ) ) {
			return array(
				'success' => false,
				'error'   => self::invalid_json_message( $json_str ),
			);
		}

		$items = array();
		if ( isset( $data['reservations'] ) && is_array( $data['reservations'] ) ) {
			$items = $data['reservations'];
		} elseif ( isset( $data[0] ) && is_array( $data[0] ) ) {
			$items = $data;
		} else {
			return array(
				'success' => false,
				'error'   => __( 'Keine Aufenthalts-Einträge in der JSON-Datei gefunden.', 'sodala-stay-manager' ),
			);
		}

		$table_res     = $wpdb->prefix . 'sodastma_reservations';
		$table_custom  = $wpdb->prefix . 'sodastma_reservation_custom_values';
		$table_items   = $wpdb->prefix . 'sodastma_reservation_price_items';
		$table_invoices= $wpdb->prefix . 'sodastma_invoices';

		$imported = 0;
		$skipped  = 0;
		$unmapped_custom_values_count = 0;
		$unmapped_field_labels        = array();

		$all_resources = Sodastma_Resource::all();
		$default_resource_id = ! empty( $all_resources ) ? $all_resources[0]->id : 1;

		$wpdb->query( 'START TRANSACTION' );

		try {
			foreach ( $items as $r ) {
				$r = self::sanitize_import_record( $r );
				if ( null === $r || empty( $r['id'] ) ) {
					continue;
				}

				$id = (int) $r['id'];

				// Prüfen, ob ID bereits in der Datenbank existiert
				$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table_res} WHERE id = %d", $id ) );
				if ( $exists ) {
					// Bereits vorhandene ID: NICHT überschreiben!
					$skipped++;
					continue;
				}

				// Ressource prüfen oder per Titel zuordnen
				$res_id = ! empty( $r['resource_id'] ) ? (int) $r['resource_id'] : $default_resource_id;
				$res_exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}sodastma_resources WHERE id = %d", $res_id ) );
				if ( ! $res_exists ) {
					if ( ! empty( $r['resource_title'] ) ) {
						$found = Sodastma_Resource::find_by_title( $r['resource_title'] );
						$res_id = $found ? $found->id : $default_resource_id;
					} else {
						$res_id = $default_resource_id;
					}
				}

				// Einheit prüfen
				$unit_id = ! empty( $r['unit_id'] ) ? (int) $r['unit_id'] : null;
				if ( $unit_id ) {
					$unit_exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}sodastma_resource_units WHERE id = %d", $unit_id ) );
					if ( ! $unit_exists ) {
						$unit_id = null;
					}
				}

				// Reservierung mit der exakten Original-ID einfügen!
				$wpdb->insert(
					$table_res,
					array(
						'id'            => $id,
						'resource_id'   => $res_id,
						'unit_id'       => $unit_id,
						'status'        => ! empty( $r['status'] ) ? $r['status'] : 'approved',
						'arrival'       => ! empty( $r['arrival'] ) ? $r['arrival'] : current_time( 'mysql' ),
						'departure'     => ! empty( $r['departure'] ) ? $r['departure'] : current_time( 'mysql' ),
						'guest_name'    => ! empty( $r['guest_name'] ) ? $r['guest_name'] : __( 'Gast', 'sodala-stay-manager' ),
						'guest_email'   => ! empty( $r['guest_email'] ) ? $r['guest_email'] : '',
						'guest_street'  => $r['guest_street'] ?? '',
						'guest_zip'     => $r['guest_zip'] ?? '',
						'guest_city'    => $r['guest_city'] ?? '',
						'guest_country' => $r['guest_country'] ?? '',
						'adults'        => isset( $r['adults'] ) ? (int) $r['adults'] : 1,
						'children'      => isset( $r['children'] ) ? (int) $r['children'] : 0,
						'base_price'    => isset( $r['base_price'] ) ? (float) $r['base_price'] : 0,
						'total_price'   => isset( $r['total_price'] ) ? (float) $r['total_price'] : 0,
						'paid_amount'   => isset( $r['paid_amount'] ) ? (float) $r['paid_amount'] : 0,
						'currency'      => ! empty( $r['currency'] ) ? $r['currency'] : 'EUR',
						'source'        => ! empty( $r['source'] ) ? $r['source'] : 'import',
						'external_uid'  => $r['external_uid'] ?? null,
						'sequence'      => isset( $r['sequence'] ) ? (int) $r['sequence'] : 0,
						'notes'         => $r['notes'] ?? '',
						'exclude_from_revenue' => ! empty( $r['exclude_from_revenue'] ) ? 1 : 0,
						'created_at'    => ! empty( $r['created_at'] ) ? $r['created_at'] : current_time( 'mysql' ),
						'updated_at'    => ! empty( $r['updated_at'] ) ? $r['updated_at'] : current_time( 'mysql' ),
					),
					array(
						'%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s',
						'%d', '%d', '%f', '%f', '%f', '%s', '%s', '%s', '%d', '%s', '%d', '%s', '%s'
					)
				);

				// Zusatzfelder wiederherstellen
				if ( ! empty( $r['custom_values'] ) && is_array( $r['custom_values'] ) ) {
					foreach ( $r['custom_values'] as $cv ) {
						$field_id = ! empty( $cv['field_id'] ) ? (int) $cv['field_id'] : 0;
						if ( ! empty( $cv['field_label'] ) && ! $field_id ) {
							$field_row = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}sodastma_custom_fields WHERE label = %s LIMIT 1", $cv['field_label'] ) );
							if ( $field_row ) {
								$field_id = (int) $field_row->id;
							}
						}
						if ( $field_id ) {
							$field_obj = Sodastma_Custom_Field::find( $field_id );
							$val_str   = is_array( $cv['value'] ) ? wp_json_encode( $cv['value'] ) : (string) $cv['value'];
							if ( $field_obj && Sodastma_Custom_Field::TYPE_CHECKBOX === $field_obj->field_type && '1' !== $val_str ) {
								continue;
							}
							$wpdb->insert(
								$table_custom,
								array(
									'reservation_id' => $id,
									'field_id'       => $field_id,
									'value'          => $val_str,
								),
								array( '%d', '%d', '%s' )
							);
						} else {
							// Feld existiert nicht in sodastma_custom_fields
							$raw_val = $cv['value'] ?? '';
							if ( '' !== trim( (string) ( is_array( $raw_val ) ? wp_json_encode( $raw_val ) : $raw_val ) ) ) {
								$unmapped_custom_values_count++;
								$missing_label = ! empty( $cv['field_label'] ) ? (string) $cv['field_label'] : '#' . (int) ( $cv['field_id'] ?? 0 );
								$unmapped_field_labels[ $missing_label ] = true;
							}
						}
					}
				}

				// Preis-Positionen wiederherstellen
				if ( ! empty( $r['price_items'] ) && is_array( $r['price_items'] ) ) {
					foreach ( $r['price_items'] as $pi ) {
						$is_pt = Sodastma_Payment::is_pass_through_item( $pi );
						$wpdb->insert(
							$table_items,
							array(
								'reservation_id'   => $id,
								'item_date'        => $pi['item_date'] ?? null,
								'nights'           => isset( $pi['nights'] ) && null !== $pi['nights'] ? (int) $pi['nights'] : null,
								'label'            => $pi['label'] ?? '',
								'amount'           => (float) ( $pi['amount'] ?? 0 ),
								'tax_rate'         => isset( $pi['tax_rate'] ) && '' !== $pi['tax_rate'] ? (float) $pi['tax_rate'] : null,
								'rule_id'          => ! empty( $pi['rule_id'] ) ? (int) $pi['rule_id'] : null,
								'calculation_mode' => ! empty( $pi['calculation_mode'] ) ? $pi['calculation_mode'] : null,
								'is_pass_through'  => $is_pt ? 1 : 0,
								'sort_order'       => (int) ( $pi['sort_order'] ?? 0 ),
							),
							array( '%d', '%s', '%d', '%s', '%f', '%f', '%d', '%s', '%d', '%d' )
						);
					}
				}

				// Zahlungen wiederherstellen (siehe Projekthandbuch.md, Entscheidungslog 2026-10-31
				// "Zahlungseingang/Statistik-Modul"). Neues Format: exakte Zahlungs-Historie aus
				// 'payments'. Altes Format (Sicherung von vor diesem Feature): nur ein kumuliertes
				// paid_amount vorhanden -- dieselbe Migrations-Logik wie beim DB-Upgrade erzeugt
				// daraus eine einzelne, als geschätzt markierte Zahlung, statt die Historie stillschweigend
				// zu verlieren.
				if ( ! empty( $r['payments'] ) && is_array( $r['payments'] ) ) {
					foreach ( $r['payments'] as $pay ) {
						$tax_breakdown_raw = $pay['tax_breakdown'] ?? null;
						$includes_pt       = ! empty( $pay['includes_pass_through'] );

						// Falls includes_pass_through im JSON nicht explizit gesetzt ist, aber tax_breakdown
						// einen pass_through-Eintrag enthält (z. B. bei manuell gepflegten oder migrierten Daten):
						if ( ! $includes_pt && ! empty( $tax_breakdown_raw ) ) {
							$decoded_tb = is_string( $tax_breakdown_raw ) ? json_decode( $tax_breakdown_raw, true ) : $tax_breakdown_raw;
							if ( is_array( $decoded_tb ) && ! empty( $decoded_tb['pass_through'] ) ) {
								$pt_net = (float) ( $decoded_tb['pass_through']['net'] ?? $decoded_tb['pass_through']['amount'] ?? 0 );
								if ( $pt_net > 0 ) {
									$includes_pt = true;
								}
							}
						}

						// Falls weder includes_pass_through noch tax_breakdown pass_through haben, aber
						// die Reservierung durchlaufende Posten hat (z. B. Kurtaxe): Wenn dies die einzige
						// Zahlung ist und den Kurtaxebetrag abdeckt, automatisch als inkl. Kurtaxe markieren.
						if ( ! $includes_pt && count( $r['payments'] ) === 1 ) {
							$res_pass_through = Sodastma_Payment::pass_through_total_for( $id );
							if ( $res_pass_through > 0 && (float) ( $pay['amount'] ?? 0 ) >= ( $res_pass_through - 0.005 ) ) {
								$includes_pt = true;
							}
						}

						$pay_amount = (float) ( $pay['amount'] ?? 0 );
						$decoded_tb = null;
						if ( ! empty( $tax_breakdown_raw ) ) {
							$decoded_tb = is_string( $tax_breakdown_raw ) ? json_decode( $tax_breakdown_raw, true ) : $tax_breakdown_raw;
						}

						// Plausibilitätsprüfung für importierte tax_breakdown:
						// Summe(net + tax) muss dem Zahlungsbetrag entsprechen (Toleranz 0,01 €).
						// Falls händisch gepflegte JSON-Daten Inkonsistenzen aufweisen (z. B. Kurtaxe nicht vom Netto
						// abgezogen wurde), wird der Snapshot automatisch sauber neu berechnet.
						$tb_valid   = false;
						$pay_method = $pay['method'] ?? '';
						if ( 'virtual' === $pay_method ) {
							$pay_method = Sodastma_Payment::METHOD_NOT_RECEIVED;
						}
						if ( in_array( $pay_method, array( Sodastma_Payment::METHOD_NOT_RECEIVED, 'virtual' ), true ) ) {
							$tax_breakdown_raw = wp_json_encode( array() );
							$includes_pt       = false;
						} else {
							if ( is_array( $decoded_tb ) && ! empty( $decoded_tb ) ) {
								$tb_sum = 0.0;
								foreach ( $decoded_tb as $b ) {
									$tb_sum += (float) ( $b['net'] ?? 0 ) + (float) ( $b['tax'] ?? 0 );
								}
								if ( abs( $tb_sum - $pay_amount ) < 0.01 ) {
									$tb_valid = true;
								}
							}

							if ( ! $tb_valid ) {
								$tax_breakdown_raw = wp_json_encode( Sodastma_Payment::tax_breakdown_snapshot( $id, null, $pay_amount, $includes_pt ) );
							} elseif ( is_array( $tax_breakdown_raw ) ) {
								$tax_breakdown_raw = wp_json_encode( $tax_breakdown_raw );
							}
						}

						$wpdb->insert(
							$wpdb->prefix . 'sodastma_payments',
							array(
								'reservation_id'        => $id,
								'invoice_id'            => null,
								'amount'                => (float) ( $pay['amount'] ?? 0 ),
								'method'                => in_array( $pay_method, Sodastma_Payment::allowed_methods(), true ) ? $pay_method : Sodastma_Payment::METHOD_OTHER,
								'received_at'           => ! empty( $pay['received_at'] ) ? $pay['received_at'] : null,
								'note'                  => $pay['note'] ?? null,
								'estimated'             => ! empty( $pay['estimated'] ) ? 1 : 0,
								'includes_pass_through' => $includes_pt ? 1 : 0,
								'tax_breakdown'         => $tax_breakdown_raw,
								'created_at'            => current_time( 'mysql' ),
								'updated_at'            => current_time( 'mysql' ),
							)
						);
					}
					Sodastma_Payment::recalculate_reservation_total( $id );
				} elseif ( isset( $r['paid_amount'] ) && (float) $r['paid_amount'] > 0 ) {
					$res_pass_through = Sodastma_Payment::pass_through_total_for( $id );
					$has_pass_through = ( $res_pass_through > 0 && (float) $r['paid_amount'] >= ( $res_pass_through - 0.005 ) );
					Sodastma_Payment::create(
						array(
							'reservation_id'        => $id,
							'amount'                => (float) $r['paid_amount'],
							'method'                => Sodastma_Payment::METHOD_OTHER,
							'received_at'           => substr( ! empty( $r['updated_at'] ) ? $r['updated_at'] : current_time( 'mysql' ), 0, 10 ),
							'estimated'             => 1,
							'includes_pass_through' => $has_pass_through ? 1 : 0,
						)
					);
				}

				// Rechnungen wiederherstellen -- sodastma_invoices existiert nur mit aktivem
				// Sodala Stay Manager Pro (siehe Projekthandbuch.md, Entscheidungslog
				// "SSM Core/Addon-Split", Schritt 5); ohne Addon fallen evtl. in der JSON-Datei
				// enthaltene Rechnungsstubs beim Wiedereinspielen einfach weg.
				if ( class_exists( 'Sodastma_Invoice' ) && ! empty( $r['invoices'] ) && is_array( $r['invoices'] ) ) {
					foreach ( $r['invoices'] as $inv ) {
						if ( ! empty( $inv['invoice_number'] ) ) {
							$wpdb->insert(
								$table_invoices,
								array(
									'reservation_id' => $id,
									'invoice_number' => $inv['invoice_number'],
									'issued_at'      => $inv['issued_at'] ?? current_time( 'mysql' ),
									'status'         => $inv['status'] ?? 'draft',
									'arrival'        => $inv['arrival'] ?? null,
									'departure'      => $inv['departure'] ?? null,
								),
								array( '%d', '%s', '%s', '%s', '%s', '%s' )
							);
						}
					}
				}

				$imported++;
			}

			$wpdb->query( 'COMMIT' );
			return array(
				'success'                 => true,
				'imported'                => $imported,
				'skipped'                 => $skipped,
				'unmapped_custom_values'  => $unmapped_custom_values_count,
				'unmapped_field_labels'   => array_keys( $unmapped_field_labels ),
			);
		} catch ( Exception $e ) {
			$wpdb->query( 'ROLLBACK' );
			return array(
				'success' => false,
				'error'   => $e->getMessage(),
			);
		}
	}

	/**
	 * Importiert aus CSV.
	 *
	 * @param string $csv_str
	 * @return array
	 */
	private static function import_csv( $csv_str ) {
		global $wpdb;

		// UTF-8 BOM ggf. entfernen
		if ( 0 === strpos( $csv_str, "\xEF\xBB\xBF" ) ) {
			$csv_str = substr( $csv_str, 3 );
		}

		$lines = explode( "\n", str_replace( "\r\n", "\n", $csv_str ) );
		$lines = array_filter( array_map( 'trim', $lines ) );

		if ( count( $lines ) < 2 ) {
			return array(
				'success' => false,
				'error'   => __( 'Die CSV-Datei enthält keine Datenzeilen.', 'sodala-stay-manager' ),
			);
		}

		// Trennzeichen ermitteln (; oder ,)
		$first_line = $lines[0];
		$delim = ( substr_count( $first_line, ';' ) >= substr_count( $first_line, ',' ) ) ? ';' : ',';

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory stream for CSV parsing.
		$stream = fopen( 'php://temp', 'r+' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputs -- In-memory stream write.
		fputs( $stream, implode( "\n", $lines ) );
		rewind( $stream );

		$header = fgetcsv( $stream, 0, $delim );
		if ( ! $header || ! in_array( 'ID', $header, true ) && ! in_array( 'id', $header, true ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close in-memory stream.
			fclose( $stream );
			return array(
				'success' => false,
				'error'   => __( 'Ungültiges CSV-Format: Spalte "ID" nicht gefunden.', 'sodala-stay-manager' ),
			);
		}

		$header_map = array();
		foreach ( $header as $idx => $h ) {
			$header_map[ strtolower( trim( $h ) ) ] = $idx;
		}

		$table_res    = $wpdb->prefix . 'sodastma_reservations';
		$table_custom = $wpdb->prefix . 'sodastma_reservation_custom_values';
		$all_resources = Sodastma_Resource::all();
		$default_resource_id = ! empty( $all_resources ) ? $all_resources[0]->id : 1;

		$imported = 0;
		$skipped  = 0;

		$wpdb->query( 'START TRANSACTION' );

		try {
			while ( ( $row = fgetcsv( $stream, 0, $delim ) ) !== false ) {
				if ( empty( $row ) || count( $row ) < 2 ) {
					continue;
				}

				$id_col = $header_map['id'] ?? null;
				if ( null === $id_col || ! isset( $row[ $id_col ] ) ) {
					continue;
				}

				$id = (int) $row[ $id_col ];
				if ( ! $id ) {
					continue;
				}

				// Prüfen, ob ID bereits existiert -> Überspringen
				$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table_res} WHERE id = %d", $id ) );
				if ( $exists ) {
					$skipped++;
					continue;
				}

				$get_val = function( $key, $default = '' ) use ( $row, $header_map ) {
					$idx = $header_map[ $key ] ?? null;
					return ( null !== $idx && isset( $row[ $idx ] ) ) ? $row[ $idx ] : $default;
				};

				// CSV-Zellen sind reiner Text von außen: wie beim JSON-Import (siehe import_value()) bereinigt;
				// unbrauchbare Werte (null) fallen auf denselben Standard zurück wie fehlende Spalten.
				$status    = self::import_value( 'status', $get_val( 'status', 'approved' ) ) ?? 'approved';
				$arrival   = self::import_value( 'datetime', $get_val( 'from', $get_val( 'anreise', current_time( 'mysql' ) ) ) ) ?? current_time( 'mysql' );
				$departure = self::import_value( 'datetime', $get_val( 'to', $get_val( 'abreise', current_time( 'mysql' ) ) ) ) ?? current_time( 'mysql' );
				$name      = self::import_value( 'text', $get_val( 'name', $get_val( 'gastname', __( 'Gast', 'sodala-stay-manager' ) ) ) ) ?: __( 'Gast', 'sodala-stay-manager' );
				$email     = self::import_value( 'email', $get_val( 'email', $get_val( 'e-mail', '' ) ) ) ?? '';
				$street    = self::import_value( 'text', $get_val( 'street', $get_val( 'straße', $get_val( 'strasse', '' ) ) ) ) ?? '';
				$zip       = self::import_value( 'text', $get_val( 'postcode', $get_val( 'plz', '' ) ) ) ?? '';
				$city      = self::import_value( 'text', $get_val( 'city', $get_val( 'ort', '' ) ) ) ?? '';
				$country   = self::import_value( 'text', $get_val( 'country', $get_val( 'land', 'DE' ) ) ) ?? 'DE';
				$adults    = (int) $get_val( 'adults', $get_val( 'erwachsene', 1 ) );
				$children  = (int) $get_val( 'children', $get_val( 'kinder', 0 ) );
				$base_p    = (float) str_replace( ',', '.', $get_val( 'basispreis', '0' ) );
				$total_p   = (float) str_replace( ',', '.', $get_val( 'price', $get_val( 'gesamtpreis', '0' ) ) );
				$paid_p    = (float) str_replace( ',', '.', $get_val( 'paid', $get_val( 'bezahlt', '0' ) ) );
				$currency  = self::import_value( 'currency', $get_val( 'währung', $get_val( 'waehrung', 'EUR' ) ) ) ?? 'EUR';
				$source    = self::import_value( 'key', $get_val( 'quelle', 'csv-import' ) ) ?: 'csv-import';
				$notes     = self::import_value( 'textarea', $get_val( 'informationen', $get_val( 'notizen', '' ) ) ) ?? '';
				$created   = self::import_value( 'datetime', $get_val( 'reserved', $get_val( 'erstellt am', current_time( 'mysql' ) ) ) ) ?? current_time( 'mysql' );

				// Ressource prüfen
				$res_title = self::import_value( 'text', $get_val( 'resource', $get_val( 'ressource', '' ) ) ) ?? '';
				$res_id    = $default_resource_id;
				if ( ! empty( $res_title ) ) {
					$found = Sodastma_Resource::find_by_title( $res_title );
					if ( $found ) {
						$res_id = $found->id;
					}
				}

				// Einheit prüfen
				$unit_label = self::import_value( 'text', $get_val( 'resource space', $get_val( 'einheit', '' ) ) ) ?? '';
				$unit_id    = null;
				if ( ! empty( $unit_label ) ) {
					$u_row = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}sodastma_resource_units WHERE resource_id = %d AND label = %s LIMIT 1", $res_id, $unit_label ) );
					if ( $u_row ) {
						$unit_id = (int) $u_row->id;
					}
				}

				$wpdb->insert(
					$table_res,
					array(
						'id'            => $id,
						'resource_id'   => $res_id,
						'unit_id'       => $unit_id,
						'status'        => $status,
						'arrival'       => $arrival,
						'departure'     => $departure,
						'guest_name'    => $name,
						'guest_email'   => $email,
						'guest_street'  => $street,
						'guest_zip'     => $zip,
						'guest_city'    => $city,
						'guest_country' => $country,
						'adults'        => $adults,
						'children'      => $children,
						'base_price'    => $base_p,
						'total_price'   => $total_p,
						'paid_amount'   => $paid_p,
						'currency'      => $currency,
						'source'        => $source,
						'notes'         => $notes,
						'created_at'    => $created,
						'updated_at'    => current_time( 'mysql' ),
					)
				);

				// Zusatzfelder aus CSV-Spalten wiederherstellen
				$all_custom_fields = Sodastma_Custom_Field::all();
				if ( ! empty( $all_custom_fields ) ) {
					foreach ( $all_custom_fields as $cf ) {
						$cf_label_lower = strtolower( trim( $cf->label ) );
						if ( isset( $header_map[ $cf_label_lower ] ) ) {
							$cf_val = self::import_value( 'text', $get_val( $cf_label_lower, '' ) ) ?? '';
							if ( Sodastma_Custom_Field::TYPE_CHECKBOX === $cf->field_type ) {
								if ( ! in_array( strtolower( trim( $cf_val ) ), array( '1', 'ja', 'yes', 'true' ), true ) ) {
									continue;
								}
								$cf_val = '1';
							}
							if ( '' !== $cf_val ) {
								$wpdb->insert(
									$table_custom,
									array(
										'reservation_id' => $id,
										'field_id'       => (int) $cf->id,
										'value'          => $cf_val,
									),
									array( '%d', '%d', '%s' )
								);
							}
						}
					}
				}

				$imported++;
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close in-memory stream.
			fclose( $stream );
			$wpdb->query( 'COMMIT' );

			return array(
				'success'  => true,
				'imported' => $imported,
				'skipped'  => $skipped,
			);
		} catch ( Exception $e ) {
			if ( is_resource( $stream ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close in-memory stream.
				fclose( $stream );
			}
			$wpdb->query( 'ROLLBACK' );
			return array(
				'success' => false,
				'error'   => $e->getMessage(),
			);
		}
	}
}
