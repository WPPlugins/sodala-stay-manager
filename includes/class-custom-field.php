<?php
/**
 * Benutzerdefinierte Formularfelder (global, nicht ressourcengebunden) -- ersetzt die
 * Options-Struktur `reservations_custom_fields` des Altsystems durch echte Tabellen.
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sodastma_Custom_Field {

	const TYPE_TEXT     = 'text';
	const TYPE_CHECKBOX = 'checkbox';
	const TYPE_SELECT   = 'select';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'sodastma_custom_fields';
	}

	public static function options_table() {
		global $wpdb;
		return $wpdb->prefix . 'sodastma_custom_field_options';
	}

	public static function all() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is safely prefixed.
		return $wpdb->get_results( "SELECT * FROM {$table} ORDER BY sort_order ASC, id ASC" );
	}

	public static function find( $id ) {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );
	}

	public static function options_for( $field_id ) {
		global $wpdb;
		$table = self::options_table();
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE field_id = %d ORDER BY sort_order ASC, id ASC", $field_id )
		);
	}

	public static function save( $data, $id = 0 ) {
		global $wpdb;

		$fields = array(
			'label'       => sanitize_text_field( $data['label'] ),
			'field_type'  => sanitize_text_field( $data['field_type'] ),
			'help_text'   => sanitize_text_field( $data['help_text'] ?? '' ),
			'price_addon' => (float) ( $data['price_addon'] ?? 0 ),
			'required'    => ! empty( $data['required'] ) ? 1 : 0,
			'sort_order'  => (int) ( $data['sort_order'] ?? 0 ),
		);

		// Nur anfassen, wenn der Aufrufer den Schlüssel mitgibt (wie bei tax_rate auf Regeln/
		// Ressourcen) -- eine Sicherung aus einer Version ohne dieses Feld soll einen bereits
		// gepflegten Steuersatz beim Einspielen nicht stillschweigend leeren.
		if ( array_key_exists( 'tax_rate', $data ) ) {
			$fields['tax_rate'] = ( '' !== $data['tax_rate'] && null !== $data['tax_rate'] ) ? max( 0, (float) $data['tax_rate'] ) : null;
		}

		if ( $id ) {
			$wpdb->update( self::table(), $fields, array( 'id' => $id ) );
		} else {
			$fields['created_at'] = current_time( 'mysql' );
			$wpdb->insert( self::table(), $fields );
			$id = $wpdb->insert_id;
		}

		if ( isset( $data['options'] ) && is_array( $data['options'] ) ) {
			// Optionen werden bei jedem Speichern neu angelegt (einfacher als Diffing) --
			// alte Englisch-Overrides der bisherigen Options-Zeilen daher vorher mit aufräumen.
			foreach ( self::options_for( $id ) as $old_option ) {
				Sodastma_Translation::delete_all_for( 'custom_field_option', $old_option->id );
			}
			$wpdb->delete( self::options_table(), array( 'field_id' => $id ) );

			$order = 0;
			foreach ( $data['options'] as $option ) {
				$label = trim( $option['label'] ?? '' );
				if ( '' === $label ) {
					continue;
				}
				$wpdb->insert(
					self::options_table(),
					array(
						'field_id'    => $id,
						'label'       => sanitize_text_field( $label ),
						'value'       => sanitize_title( $label ),
						'price_addon' => (float) ( $option['price_addon'] ?? 0 ),
						'sort_order'  => $order++,
					)
				);
				if ( ! empty( $option['label_en'] ) ) {
					Sodastma_Translation::save( 'custom_field_option', $wpdb->insert_id, 'label', 'en_US', is_string( $option['label_en'] ) ? sanitize_text_field( $option['label_en'] ) : '' );
				}
			}
		}

		return $id;
	}

	public static function delete( $id ) {
		global $wpdb;
		foreach ( self::options_for( $id ) as $option ) {
			Sodastma_Translation::delete_all_for( 'custom_field_option', $option->id );
		}
		Sodastma_Translation::delete_all_for( 'custom_field', $id );
		$wpdb->delete( self::options_table(), array( 'field_id' => $id ) );
		return $wpdb->delete( self::table(), array( 'id' => $id ) );
	}

	/**
	 * Validiert eingereichte Werte (Pflichtfelder) und berechnet Preisaufschläge.
	 *
	 * @param array $posted_values [ field_id => Wert ] -- bei Checkbox '1'/''​, bei Select der Options-Wert.
	 * @return array{error:string|null, items:array, values:array}
	 */
	public static function process_submission( $posted_values ) {
		$items  = array();
		$values = array();

		$locale = get_locale();

		// Gleiche Gating-Logik wie Sodastma_Rate_Calculator::calculate() -- bei Kleinunternehmer-
		// regelung oder tax_mode='none' wird grundsätzlich keine MwSt. ausgewiesen, unabhängig davon,
		// was am Feld konfiguriert ist.
		$tax_mode       = get_option( 'sodastma_tax_mode', 'inclusive' );
		$small_business = '1' === get_option( 'sodastma_small_business', '0' );
		$taxes_enabled  = ! $small_business && 'none' !== $tax_mode;

		foreach ( self::all() as $field ) {
			$raw = $posted_values[ $field->id ] ?? '';
			// Ein Array (z. B. custom[3][]=x) ist kein gültiger Feldwert -- als leer behandeln, sonst
			// löst schon die Pflichtfeldprüfung unten "Array to string conversion" aus.
			if ( ! is_scalar( $raw ) ) {
				$raw = '';
			}
			$field_label = Sodastma_Translation::get( 'custom_field', $field->id, 'label', $locale, $field->label );

			if ( $field->required && self::TYPE_CHECKBOX !== $field->field_type && '' === trim( (string) $raw ) ) {
				return array(
					/* translators: %s: Name des Pflichtfelds */
					'error' => sprintf( __( '„%s“ ist ein Pflichtfeld.', 'sodala-stay-manager' ), $field_label ),
					'items' => array(),
					'values' => array(),
				);
			}

			switch ( $field->field_type ) {
				case self::TYPE_CHECKBOX:
					$checked = ! empty( $raw );
					if ( $checked ) {
						$values[ $field->id ] = '1';
						if ( (float) $field->price_addon > 0 ) {
							$items[] = array(
								'label'      => $field_label,
								'amount'     => (float) $field->price_addon,
								// Reihenfolge in der Preisaufstellung (siehe Projekthandbuch.md,
								// Entscheidungslog 2026-10-28) -- dasselbe Feld, das schon die Reihenfolge
								// im Buchungsformular bestimmt (self::all(), ORDER BY sort_order).
								'sort_order' => (int) $field->sort_order,
								'tax_rate'   => self::resolve_tax_rate( $field, $taxes_enabled ),
							);
						}
					}
					break;

				case self::TYPE_SELECT:
					$val = sanitize_text_field( $raw );
					if ( '' !== $val ) {
						$values[ $field->id ] = $val;
						foreach ( self::options_for( $field->id ) as $option ) {
							if ( $option->value === $val && (float) $option->price_addon > 0 ) {
								$option_label = Sodastma_Translation::get( 'custom_field_option', $option->id, 'label', $locale, $option->label );
								$items[]      = array(
									'label'      => $field_label . ': ' . $option_label,
									'amount'     => (float) $option->price_addon,
									'sort_order' => (int) $field->sort_order,
									// Nur EIN Steuersatz je Feld, nicht je Option -- siehe
									// Projekthandbuch.md, Entscheidungslog 2026-10-29.
									'tax_rate'   => self::resolve_tax_rate( $field, $taxes_enabled ),
								);
							}
						}
					}
					break;

				default:
					$val = sanitize_text_field( $raw );
					if ( '' !== $val ) {
						$values[ $field->id ] = $val;
					}
					break;
			}
		}

		return array(
			'error'  => null,
			'items'  => $items,
			'values' => $values,
		);
	}

	public static function resolve_tax_rate( $field, $taxes_enabled ) {
		if ( ! $taxes_enabled || ! isset( $field->tax_rate ) || '' === $field->tax_rate || null === $field->tax_rate ) {
			return null;
		}
		return (float) $field->tax_rate;
	}

	public static function save_values( $reservation_id, $values ) {
		global $wpdb;
		$table = $wpdb->prefix . 'sodastma_reservation_custom_values';
		$wpdb->delete( $table, array( 'reservation_id' => $reservation_id ) );
		foreach ( $values as $field_id => $value ) {
			$wpdb->insert(
				$table,
				array(
					'reservation_id' => $reservation_id,
					'field_id'       => $field_id,
					'value'          => $value,
				)
			);
		}
	}

	public static function values_for_reservation( $reservation_id ) {
		global $wpdb;
		$table        = $wpdb->prefix . 'sodastma_reservation_custom_values';
		$fields_table = self::table();
		$rows         = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT v.field_id, v.value, f.label, f.field_type
				FROM {$table} v
				INNER JOIN {$fields_table} f ON f.id = v.field_id
				WHERE v.reservation_id = %d
				ORDER BY f.sort_order ASC",
				$reservation_id
			)
		);
		return $rows;
	}

	/**
	 * Liefert alle benutzerdefinierten Werte für mehrere Reservierungen (Dashboard-Batch-Query).
	 *
	 * @param array<int> $reservation_ids
	 * @return array<int, array<object>> [ reservation_id => [ { field_id, value, label, field_type, option_label } ] ]
	 */
	public static function values_for_reservations( array $reservation_ids ) {
		if ( empty( $reservation_ids ) ) {
			return array();
		}
		global $wpdb;
		$table   = $wpdb->prefix . 'sodastma_reservation_custom_values';
		$f_table = self::table();
		$o_table = self::options_table();
		$reservation_ids = array_values( array_map( 'intval', $reservation_ids ) );
		$placeholders    = implode( ', ', array_fill( 0, count( $reservation_ids ), '%d' ) );
		$rows            = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT v.reservation_id, v.field_id, v.value, f.label, f.field_type, o.label AS option_label
				FROM {$table} v
				INNER JOIN {$f_table} f ON f.id = v.field_id
				LEFT JOIN {$o_table} o ON o.field_id = f.id AND o.value = v.value
				WHERE v.reservation_id IN ($placeholders)
				ORDER BY f.sort_order ASC, f.id ASC",
				$reservation_ids
			)
		);
		$map = array();
		foreach ( $rows as $row ) {
			$map[ (int) $row->reservation_id ][] = $row;
		}
		return $map;
	}
}

