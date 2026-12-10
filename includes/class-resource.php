<?php
/**
 * Datenzugriff für Ressourcen (sodastma_resource Post + sodastma_resources Zeile + Einheiten).
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sodastma_Resource {

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'sodastma_resources';
	}

	public static function units_table() {
		global $wpdb;
		return $wpdb->prefix . 'sodastma_resource_units';
	}

	/**
	 * Verfügbare Pastell-Farbdefinitionen für Einheiten-Chips.
	 * Angelehnt an die Standard-Farbe #eee8dc.
	 *
	 * @return array<string, array{label: string, bg: string, text: string, border: string}>
	 */
	public static function unit_color_options() {
		return array(
			''       => array(
				'label'  => __( 'Standard (Beige)', 'sodala-stay-manager' ),
				'bg'     => '#eee8dc',
				'text'   => '#524b3f',
				'border' => '#dcd4c3',
			),
			'blue'   => array(
				'label'  => __( 'Blau', 'sodala-stay-manager' ),
				'bg'     => '#dce8f5',
				'text'   => '#2c4b70',
				'border' => '#c5d8ed',
			),
			'green'  => array(
				'label'  => __( 'Grün', 'sodala-stay-manager' ),
				'bg'     => '#dcf0e2',
				'text'   => '#285836',
				'border' => '#c3e5cd',
			),
			'red'    => array(
				'label'  => __( 'Rot', 'sodala-stay-manager' ),
				'bg'     => '#fae1de',
				'text'   => '#782d27',
				'border' => '#f3c7c2',
			),
			'white'  => array(
				'label'  => __( 'Weiß', 'sodala-stay-manager' ),
				'bg'     => '#ffffff',
				'text'   => '#1f1d1a',
				'border' => '#dcd4c3',
			),
			'black'  => array(
				'label'  => __( 'Schwarz', 'sodala-stay-manager' ),
				'bg'     => '#1f1d1a',
				'text'   => '#ffffff',
				'border' => '#000000',
			),
			'gray'   => array(
				'label'  => __( 'Grau', 'sodala-stay-manager' ),
				'bg'     => '#e5e3de',
				'text'   => '#4a463f',
				'border' => '#d2ceca',
			),
			'purple' => array(
				'label'  => __( 'Violett', 'sodala-stay-manager' ),
				'bg'     => '#ede1f4',
				'text'   => '#5b2f73',
				'border' => '#dfc8ec',
			),
			'cyan'   => array(
				'label'  => __( 'Cyan', 'sodala-stay-manager' ),
				'bg'     => '#daf2f2',
				'text'   => '#225a5b',
				'border' => '#bee4e4',
			),
		);
	}

	/**
	 * Gibt inline CSS-Style (oder Style-Attribute) für einen Einheiten-Chip anhand der Farbe zurück.
	 *
	 * @param string $color Key aus unit_color_options().
	 * @return string Inline CSS z. B. 'background: #dce8f5; color: #2c4b70; border: 1px solid #c5d8ed;'
	 */
	public static function unit_color_style( $color ) {
		$options = self::unit_color_options();
		$key     = sanitize_key( (string) $color );
		if ( ! isset( $options[ $key ] ) ) {
			$key = '';
		}
		$conf = $options[ $key ];
		return 'background: ' . $conf['bg'] . '; color: ' . $conf['text'] . '; border: 1px solid ' . $conf['border'] . ';';
	}

	/**
	 * Alle Ressourcen inkl. Titel, sortiert.
	 */
	public static function all() {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name safely prefixed, query is static.
		return $wpdb->get_results(
			"SELECT r.*, p.post_title AS title
			FROM {$table} r
			INNER JOIN {$wpdb->posts} p ON p.ID = r.post_id
			WHERE p.post_status != 'trash'
			ORDER BY r.sort_order ASC, p.post_title ASC"
		);
	}

	public static function find_by_title( $title ) {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT r.*, p.post_title AS title
				FROM {$table} r
				INNER JOIN {$wpdb->posts} p ON p.ID = r.post_id
				WHERE p.post_title = %s AND p.post_status != 'trash'
				LIMIT 1",
				$title
			)
		);
	}

	public static function find( $resource_id ) {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT r.*, p.post_title AS title
				FROM {$table} r
				INNER JOIN {$wpdb->posts} p ON p.ID = r.post_id
				WHERE r.id = %d",
				$resource_id
			)
		);
	}

	public static function units_for( $resource_id ) {
		global $wpdb;
		$table = self::units_table();
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE resource_id = %d ORDER BY sort_order ASC", $resource_id )
		);
	}

	/**
	 * Legt eine Ressource (Post + Datensatz) an oder aktualisiert sie.
	 *
	 * @param array $data title, base_price, child_price, unit_count, availability_mode, unit_labels (array).
	 */
	public static function save( $data, $resource_id = 0 ) {
		global $wpdb;

		$existing = $resource_id ? self::find( $resource_id ) : null;

		$post_data = array(
			'post_title'  => sanitize_text_field( $data['title'] ),
			'post_type'   => 'sodastma_resource',
			'post_status' => 'publish',
		);
		// Beschreibung ist die deutsche Basis (Englisch-Override über Sodastma_Translation, wie beim
		// Titel) -- nutzt den bereits von register_post_type() unterstützten 'editor'. Nur schreiben,
		// wenn der Aufrufer den Schlüssel mitgibt, damit z. B. Sodastma_Settings_Backup::import() eine
		// bestehende Beschreibung nicht versehentlich leert, wenn eine ältere Sicherung sie nicht kennt.
		if ( isset( $data['description'] ) ) {
			$post_data['post_content'] = wp_kses_post( $data['description'] );
		}

		if ( $existing ) {
			$post_data['ID'] = $existing->post_id;
			wp_update_post( $post_data );
			$post_id = $existing->post_id;
		} else {
			$post_id = wp_insert_post( $post_data );
		}

		// Bild ist bewusst NICHT Teil der Einstellungs-Sicherung (Sodastma_Settings_Backup) --
		// Anhang-IDs sind zwischen Installationen nicht portabel und die Sicherung enthält keine
		// Mediendateien. isset()-Guard wie bei 'description' oben: nur anfassen, wenn mitgegeben.
		if ( isset( $data['thumbnail_id'] ) ) {
			if ( $data['thumbnail_id'] ) {
				set_post_thumbnail( $post_id, (int) $data['thumbnail_id'] );
			} else {
				delete_post_thumbnail( $post_id );
			}
		}

		if ( isset( $data['calendar_legend'] ) ) {
			update_post_meta( $post_id, '_sodastma_calendar_legend', sanitize_text_field( $data['calendar_legend'] ) );
		}

		$now    = current_time( 'mysql' );
		$fields = array(
			'base_price'               => (float) $data['base_price'],
			'child_price'              => (float) ( $data['child_price'] ?? 0 ),
			'billing_interval_seconds' => (int) ( $data['billing_interval_seconds'] ?? 86400 ),
			'billing_frequency'        => sanitize_text_field( $data['billing_frequency'] ?? 'night' ),
			'unit_count'               => max( 1, (int) ( $data['unit_count'] ?? 1 ) ),
			'availability_mode'        => sanitize_text_field( $data['availability_mode'] ?? 'combined' ),
			'permission_role'          => sanitize_text_field( $data['permission_role'] ?? 'administrator' ),
			'min_nights'               => max( 1, (int) ( $data['min_nights'] ?? 4 ) ),
			'max_nights'               => ! empty( $data['max_nights'] ) ? max( 1, (int) $data['max_nights'] ) : null,
			'min_persons'              => max( 1, (int) ( $data['min_persons'] ?? 1 ) ),
			'max_persons'              => ! empty( $data['max_persons'] ) ? max( 1, (int) $data['max_persons'] ) : null,
			'max_adults'               => ! empty( $data['max_adults'] ) ? max( 1, (int) $data['max_adults'] ) : null,
			'sort_order'               => (int) ( $data['sort_order'] ?? 0 ),
			'updated_at'               => $now,
		);

		if ( array_key_exists( 'tax_rate', $data ) ) {
			$fields['tax_rate'] = ( '' !== $data['tax_rate'] && null !== $data['tax_rate'] ) ? max( 0, (float) $data['tax_rate'] ) : null;
		}

		// Nicht mit dem 'description'-Schlüssel oben verwechseln (das ist der Marketingtext/
		// post_content) -- diese beiden sind die Erklärungstexte für Grundpreis/Kinderpreis auf der
		// Rechnung, siehe Sodastma_Invoice::resolve_item_explanation().
		if ( array_key_exists( 'base_price_description', $data ) ) {
			$fields['base_price_description'] = '' !== trim( (string) $data['base_price_description'] ) ? sanitize_textarea_field( $data['base_price_description'] ) : null;
		}
		if ( array_key_exists( 'child_price_description', $data ) ) {
			$fields['child_price_description'] = '' !== trim( (string) $data['child_price_description'] ) ? sanitize_textarea_field( $data['child_price_description'] ) : null;
		}

		if ( array_key_exists( 'buffer_before_days', $data ) ) {
			$fields['buffer_before_days'] = max( 0, (int) $data['buffer_before_days'] );
		}
		if ( array_key_exists( 'buffer_after_days', $data ) ) {
			$fields['buffer_after_days'] = max( 0, (int) $data['buffer_after_days'] );
		}

		if ( $existing ) {
			$wpdb->update( self::table(), $fields, array( 'id' => $resource_id ) );
		} else {
			$fields['block_short_gaps']   = isset( $data['block_short_gaps'] ) ? ( $data['block_short_gaps'] ? 1 : 0 ) : 1;
			$fields['buffer_before_days'] = isset( $data['buffer_before_days'] ) ? max( 0, (int) $data['buffer_before_days'] ) : 0;
			$fields['buffer_after_days']  = isset( $data['buffer_after_days'] ) ? max( 0, (int) $data['buffer_after_days'] ) : 0;
			$fields['post_id']            = $post_id;
			$fields['created_at']         = $now;
			$wpdb->insert( self::table(), $fields );
			$resource_id = $wpdb->insert_id;
		}

		if ( isset( $data['unit_labels'] ) && is_array( $data['unit_labels'] ) ) {
			$existing_units = self::units_for( $resource_id );
			$labels         = array_values( array_filter( array_map( 'trim', $data['unit_labels'] ), 'strlen' ) );
			$unit_colors    = isset( $data['unit_colors'] ) && is_array( $data['unit_colors'] ) ? $data['unit_colors'] : array();

			$order = 0;
			foreach ( $labels as $idx => $label ) {
				$label_clean = sanitize_text_field( $label );
				$color_clean = sanitize_key( $unit_colors[ $idx ] ?? '' );
				if ( isset( $existing_units[ $idx ] ) ) {
					// Bestehende Einheit aktualisieren (ID bleibt erhalten!)
					$wpdb->update(
						self::units_table(),
						array(
							'label'      => $label_clean,
							'color'      => $color_clean,
							'sort_order' => $order++,
						),
						array( 'id' => $existing_units[ $idx ]->id )
					);
				} else {
					// Zusätzliche neue Einheit anlegen
					$wpdb->insert(
						self::units_table(),
						array(
							'resource_id' => $resource_id,
							'label'       => $label_clean,
							'color'       => $color_clean,
							'sort_order'  => $order++,
						)
					);
				}
			}

			// Falls weniger Einheiten als zuvor konfiguriert sind: überzählige löschen und verwaiste Buchungen umhängen
			if ( count( $existing_units ) > count( $labels ) ) {
				$fallback_unit_id = ! empty( $existing_units[ 0 ] ) ? (int) $existing_units[ 0 ]->id : null;
				for ( $i = count( $labels ); $i < count( $existing_units ); $i++ ) {
					$del_id = (int) $existing_units[ $i ]->id;
					if ( class_exists( 'Sodastma_Reservation' ) ) {
						$wpdb->update(
							Sodastma_Reservation::table(),
							array( 'unit_id' => $fallback_unit_id ),
							array( 'unit_id' => $del_id )
						);
					}
					$wpdb->delete( self::units_table(), array( 'id' => $del_id ) );
				}
			}
		}

		return $resource_id;
	}

	/**
	 * Eigener, schlanker Update-Pfad statt über save() -- das Hauptformular (Einstellungen-Tab)
	 * sendet dieses Feld nicht mit, würde es über save() also unbeabsichtigt auf 0 zurücksetzen.
	 * Der Schalter lebt bewusst im Filtern-Tab (siehe filter-rule-builder.php), da er sich direkt
	 * auf die Mindestaufenthalt-Voraussetzungsregeln dort bezieht.
	 */
	public static function set_block_short_gaps( $resource_id, $enabled ) {
		global $wpdb;
		return $wpdb->update(
			self::table(),
			array( 'block_short_gaps' => $enabled ? 1 : 0 ),
			array( 'id' => (int) $resource_id )
		);
	}

	/**
	 * Aktualisiert die Reinigungs- und Vorbereitungspuffer (Vorlauf- und Nachlaufzeit in Tagen)
	 * für eine Ressource über das Formular im Filtern-Tab.
	 *
	 * @param int $resource_id
	 * @param int $buffer_before Vorlaufzeit in Tagen.
	 * @param int $buffer_after  Nachlaufzeit in Tagen.
	 * @return int|false
	 */
	public static function set_buffer_days( $resource_id, $buffer_before, $buffer_after ) {
		global $wpdb;
		return $wpdb->update(
			self::table(),
			array(
				'buffer_before_days' => max( 0, (int) $buffer_before ),
				'buffer_after_days'  => max( 0, (int) $buffer_after ),
			),
			array( 'id' => (int) $resource_id )
		);
	}

	/**
	 * Löscht eine Ressource vollständig, inklusive aller ihrer Reservierungen -- sonst blieben
	 * verwaiste Zeilen in wp_sodastma_reservations zurück, die die Dashboard-Tab-Zahlen
	 * verfälschen (siehe Projekthandbuch.md Entscheidungslog, counts() vs. list_for_dashboard()).
	 */
	public static function delete( $resource_id ) {
		global $wpdb;
		$resource = self::find( $resource_id );
		if ( ! $resource ) {
			return false;
		}
		$reservation_ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}sodastma_reservations WHERE resource_id = %d", $resource_id ) );
		foreach ( $reservation_ids as $reservation_id ) {
			Sodastma_Reservation::delete( (int) $reservation_id );
		}
		wp_delete_post( $resource->post_id, true );
		$wpdb->delete( self::table(), array( 'id' => $resource_id ) );
		$wpdb->delete( self::units_table(), array( 'resource_id' => $resource_id ) );
		Sodastma_Translation::delete_all_for( 'resource', $resource_id );
		// Addon-Aufräumarbeiten (z. B. Sodala Stay Manager Pro: iCal-Sync-Feeds dieser
		// Ressource) -- Core kennt die betroffenen Tabellen/Klassen nicht, siehe bootstrap.php.
		do_action( 'sodastma_resource_deleted', $resource_id );
		return true;
	}
}
