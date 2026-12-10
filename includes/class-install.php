<?php
/**
 * Legt den Custom Post Type für Ressourcen an und erstellt/aktualisiert alle sodastma_*-Tabellen.
 * Quelle der Wahrheit für das Datenbankschema -- siehe Projekthandbuch.md für den fachlichen Hintergrund.
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sodastma_Install {

	const DB_VERSION = '0.23.0';

	public static function register_post_type() {
		register_post_type(
			'sodastma_resource',
			array(
				'label'        => __( 'Ressourcen', 'sodala-stay-manager' ),
				'public'       => false,
				'show_ui'      => false,
				'supports'     => array( 'title', 'editor', 'thumbnail' ),
				'hierarchical' => false,
			)
		);
	}

	public static function activate() {
		self::register_post_type();
		self::create_tables();
		self::maybe_add_resource_columns();
		self::maybe_migrate_legacy_payments();
		update_option( 'sodastma_db_version', self::DB_VERSION );
		flush_rewrite_rules();
	}

	public static function maybe_upgrade() {
		if ( get_option( 'sodastma_db_version' ) !== self::DB_VERSION ) {
			self::create_tables();
			self::maybe_add_resource_columns();
			self::maybe_migrate_legacy_payments();
			update_option( 'sodastma_db_version', self::DB_VERSION );
		}
	}

	/**
	 * Zahlungseingang-Tracking (siehe Projekthandbuch.md, Entscheidungslog 2026-10-31
	 * "Zahlungseingang/Statistik-Modul"): sodastma_payments existierte vor dieser Version nicht --
	 * bestehende Reservierungen tragen ihren bisher einzigen Zahlungsstand nur im kumulierten
	 * Feld paid_amount, ohne Datum oder Zahlungsart. Für jede Reservierung mit paid_amount > 0,
	 * die noch KEINE sodastma_payments-Zeile hat, wird einmalig ein synthetischer, als "estimated"
	 * markierter Datensatz angelegt -- als Datum bewusst DATE(updated_at) statt arrival, sonst
	 * bekäme eine bereits vollständig vorausbezahlte, aber noch nicht angereiste Buchung ein
	 * Zahlungsdatum in der Zukunft. Die "NOT IN"-Bedingung macht diese Migration von selbst
	 * wiederholbar/ungefährlich (keine Doppel-Anlage), falls maybe_add_resource_columns() durch
	 * einen künftigen Versionssprung erneut durchläuft.
	 */
	private static function maybe_migrate_legacy_payments() {
		global $wpdb;
		$table_reservations = $wpdb->prefix . 'sodastma_reservations';
		$table_payments     = $wpdb->prefix . 'sodastma_payments';

		$pending = $wpdb->get_results(
			"SELECT id, paid_amount, updated_at FROM {$table_reservations}
			WHERE paid_amount > 0
			AND id NOT IN ( SELECT DISTINCT reservation_id FROM {$table_payments} )"
		);

		foreach ( $pending as $reservation ) {
			Sodastma_Payment::create(
				array(
					'reservation_id' => (int) $reservation->id,
					'amount'         => (float) $reservation->paid_amount,
					'method'         => Sodastma_Payment::METHOD_OTHER,
					'received_at'    => substr( $reservation->updated_at, 0, 10 ),
					'estimated'      => 1,
				)
			);
		}
	}

	private static function maybe_add_resource_columns() {
		global $wpdb;
		$table = $wpdb->prefix . 'sodastma_resources';
		$col   = $wpdb->get_results( "SHOW COLUMNS FROM `{$table}` LIKE 'min_nights'" );
		if ( empty( $col ) ) {
			$wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN min_nights SMALLINT UNSIGNED NOT NULL DEFAULT 4 AFTER permission_role" );
			$wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN max_nights SMALLINT UNSIGNED DEFAULT NULL AFTER min_nights" );
			$wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN min_persons SMALLINT UNSIGNED NOT NULL DEFAULT 1 AFTER max_nights" );
			$wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN max_persons SMALLINT UNSIGNED DEFAULT NULL AFTER min_persons" );
		} else {
			// Tabellen-Defaults auf Version 0.8.0 aktualisieren (min_nights=4, block_short_gaps=1)
			$wpdb->query( "ALTER TABLE `{$table}` ALTER COLUMN min_nights SET DEFAULT 4" );
			$wpdb->query( "ALTER TABLE `{$table}` ALTER COLUMN block_short_gaps SET DEFAULT 1" );
		}

		$col_adults = $wpdb->get_results( "SHOW COLUMNS FROM `{$table}` LIKE 'max_adults'" );
		if ( empty( $col_adults ) ) {
			$wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN max_adults SMALLINT UNSIGNED DEFAULT NULL AFTER max_persons" );
		}

		$col_res_tax = $wpdb->get_results( "SHOW COLUMNS FROM `{$table}` LIKE 'tax_rate'" );
		if ( empty( $col_res_tax ) ) {
			$wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN tax_rate DECIMAL(5,2) DEFAULT NULL AFTER child_price" );
		}

		$table_rules = $wpdb->prefix . 'sodastma_rate_rules';
		$col_rule_unit = $wpdb->get_results( "SHOW COLUMNS FROM `{$table_rules}` LIKE 'unit_id'" );
		if ( empty( $col_rule_unit ) ) {
			$wpdb->query( "ALTER TABLE `{$table_rules}` ADD COLUMN unit_id BIGINT UNSIGNED DEFAULT NULL AFTER resource_id" );
		}

		$table_res_units = $wpdb->prefix . 'sodastma_resource_units';
		$col_unit_color  = $wpdb->get_results( "SHOW COLUMNS FROM `{$table_res_units}` LIKE 'color'" );
		if ( empty( $col_unit_color ) ) {
			$wpdb->query( "ALTER TABLE `{$table_res_units}` ADD COLUMN color VARCHAR(20) DEFAULT '' AFTER label" );
		}

		$col_rule_tax = $wpdb->get_results( "SHOW COLUMNS FROM `{$table_rules}` LIKE 'tax_rate'" );
		if ( empty( $col_rule_tax ) ) {
			$wpdb->query( "ALTER TABLE `{$table_rules}` ADD COLUMN tax_rate DECIMAL(5,2) DEFAULT NULL AFTER amount" );
		}

		$table_items = $wpdb->prefix . 'sodastma_reservation_price_items';
		$col_item_tax = $wpdb->get_results( "SHOW COLUMNS FROM `{$table_items}` LIKE 'tax_rate'" );
		if ( empty( $col_item_tax ) ) {
			$wpdb->query( "ALTER TABLE `{$table_items}` ADD COLUMN tax_rate DECIMAL(5,2) DEFAULT NULL AFTER amount" );
		}

		$col_item_nights = $wpdb->get_results( "SHOW COLUMNS FROM `{$table_items}` LIKE 'nights'" );
		if ( empty( $col_item_nights ) ) {
			$wpdb->query( "ALTER TABLE `{$table_items}` ADD COLUMN nights INT UNSIGNED DEFAULT NULL AFTER item_date" );
		}

		// Rechnungs-Modul Phase 3 (siehe Projekthandbuch.md, Entscheidungslog 2026-10-25): die
		// Preisregel-Kategorie wird als Snapshot auf dem Posten gespeichert, statt sie bei der
		// Aufteilung live über rule_id nachzuschlagen -- sonst würde eine spätere Änderung/Löschung
		// der Regel rückwirkend verändern, wie eine alte, bereits abgeschlossene Reservierung
		// aufgeteilt wird.
		$col_item_calc_mode = $wpdb->get_results( "SHOW COLUMNS FROM `{$table_items}` LIKE 'calculation_mode'" );
		if ( empty( $col_item_calc_mode ) ) {
			$wpdb->query( "ALTER TABLE `{$table_items}` ADD COLUMN calculation_mode VARCHAR(20) DEFAULT NULL AFTER rule_id" );
		}

		// Positionserklärungen (siehe Projekthandbuch.md, Entscheidungslog 2026-10-28): optionaler
		// Hinweistext je Rechnungsposition ("9 Übernachtungen à 70 Euro"), gepflegt an der Regel
		// bzw. Resource und als fertig aufgelöster Text auf dem Rechnungsposten eingefroren -- gleiche
		// Snapshot-Philosophie wie calculation_mode oben (keine rückwirkende Änderung alter Rechnungen).
		$col_rule_description = $wpdb->get_results( "SHOW COLUMNS FROM `{$table_rules}` LIKE 'description'" );
		if ( empty( $col_rule_description ) ) {
			$wpdb->query( "ALTER TABLE `{$table_rules}` ADD COLUMN description TEXT DEFAULT NULL AFTER sort_order" );
		}

		$col_resource_base_desc = $wpdb->get_results( "SHOW COLUMNS FROM `{$table}` LIKE 'base_price_description'" );
		if ( empty( $col_resource_base_desc ) ) {
			$wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN base_price_description TEXT DEFAULT NULL AFTER tax_rate" );
			$wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN child_price_description TEXT DEFAULT NULL AFTER base_price_description" );
		}

		$col_resource_buffer_before = $wpdb->get_results( "SHOW COLUMNS FROM `{$table}` LIKE 'buffer_before_days'" );
		if ( empty( $col_resource_buffer_before ) ) {
			$wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN buffer_before_days SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER block_short_gaps" );
			$wpdb->query( "ALTER TABLE `{$table}` ADD COLUMN buffer_after_days SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER buffer_before_days" );
		}

		// Mehrwertsteuersatz für Preisaufschläge Benutzerdefinierter Felder (siehe Projekthandbuch.md,
		// Entscheidungslog 2026-10-29) -- bisher trugen diese Posten nie einen tax_rate und erschienen
		// deshalb unabhängig von der globalen Steuereinstellung immer ohne ausgewiesene MwSt.
		$table_custom_fields = $wpdb->prefix . 'sodastma_custom_fields';
		$col_cf_tax_rate     = $wpdb->get_results( "SHOW COLUMNS FROM `{$table_custom_fields}` LIKE 'tax_rate'" );
		if ( empty( $col_cf_tax_rate ) ) {
			$wpdb->query( "ALTER TABLE `{$table_custom_fields}` ADD COLUMN tax_rate DECIMAL(5,2) DEFAULT NULL AFTER price_addon" );
		}

		// Importierte externe Reservierungen brauchen einen Rückverweis auf ihre Quelle, um bei
		// einem erneuten Sync sauber abzugleichen (Update/Löschen einzelner Ereignisse) und beim
		// Löschen eines Import-Feeds alle zugehörigen Reservierungen zu entfernen -- external_uid
		// allein (bereits vorhanden) reicht dafür nicht, weil UIDs nur innerhalb einer Quelle eindeutig sind.
		$table_reservations     = $wpdb->prefix . 'sodastma_reservations';
		$col_res_ical_source_id = $wpdb->get_results( "SHOW COLUMNS FROM `{$table_reservations}` LIKE 'ical_source_id'" );
		if ( empty( $col_res_ical_source_id ) ) {
			$wpdb->query( "ALTER TABLE `{$table_reservations}` ADD COLUMN ical_source_id BIGINT UNSIGNED DEFAULT NULL AFTER external_uid" );
		}

		// Erlaubt, einzelne Reservierungen (z. B. kostenlose Aufenthalte, Testbuchungen) aus der
		// Umsatzberechnung (Statistik-Seite, künftiger Steuerreport) auszunehmen, ohne ihre
		// Belegung/Verfügbarkeit zu beeinflussen -- siehe Projekthandbuch.md, Entscheidungslog.
		$col_res_exclude_from_revenue = $wpdb->get_results( "SHOW COLUMNS FROM `{$table_reservations}` LIKE 'exclude_from_revenue'" );
		if ( empty( $col_res_exclude_from_revenue ) ) {
			$wpdb->query( "ALTER TABLE `{$table_reservations}` ADD COLUMN exclude_from_revenue TINYINT(1) UNSIGNED NOT NULL DEFAULT 0 AFTER notes" );
		}

		// "Zuschlag pro weiterem Erwachsenen" (per_extra_person): Altdaten bereinigen, falls bei
		// Buchungen mit nur 1 Erwachsenen fälschlich noch 0,00 €-Posten hinterlegt waren.
		$wpdb->query(
			"DELETE pi FROM `{$table_items}` pi
			INNER JOIN `{$table_reservations}` r ON pi.reservation_id = r.id
			WHERE pi.calculation_mode = 'per_extra_person' AND r.adults <= 1"
		);

		// Kurtaxe/durchlaufende Posten (siehe Projekthandbuch.md, Entscheidungslog 2026-11-05):
		// zählen nicht zur Kleinunternehmergrenze -- das Flag sitzt an der Regel und wird als
		// eingefrorener Snapshot auf Reservierungs-/Rechnungsposten kopiert, exakt dieselbe
		// Begründung wie beim bestehenden calculation_mode-Snapshot oben.
		$col_rule_pass_through = $wpdb->get_results( "SHOW COLUMNS FROM `{$table_rules}` LIKE 'is_pass_through'" );
		if ( empty( $col_rule_pass_through ) ) {
			$wpdb->query( "ALTER TABLE `{$table_rules}` ADD COLUMN is_pass_through TINYINT(1) UNSIGNED NOT NULL DEFAULT 0 AFTER description" );
			// Komfort-Vorbelegung für Bestandsdaten, keine verlässliche Erkennung -- der Name ist
			// vom Betreiber frei änderbar. Dokumentierte Grenze: bereits erzeugte
			// reservation_price_items/invoice_items/payments-Zeilen bleiben unverändert.
			$wpdb->query( "UPDATE `{$table_rules}` SET is_pass_through = 1 WHERE name LIKE '%Kurtaxe%'" );
		}

		$col_item_pass_through = $wpdb->get_results( "SHOW COLUMNS FROM `{$table_items}` LIKE 'is_pass_through'" );
		if ( empty( $col_item_pass_through ) ) {
			$wpdb->query( "ALTER TABLE `{$table_items}` ADD COLUMN is_pass_through TINYINT(1) UNSIGNED NOT NULL DEFAULT 0 AFTER calculation_mode" );
			$wpdb->query( "UPDATE `{$table_items}` SET is_pass_through = 1 WHERE label LIKE '%Kurtaxe%' OR rule_id IN (SELECT id FROM `{$table_rules}` WHERE is_pass_through = 1)" );
		}

		$table_payments               = $wpdb->prefix . 'sodastma_payments';
		$col_payment_includes_pass_through = $wpdb->get_results( "SHOW COLUMNS FROM `{$table_payments}` LIKE 'includes_pass_through'" );
		if ( empty( $col_payment_includes_pass_through ) ) {
			$wpdb->query( "ALTER TABLE `{$table_payments}` ADD COLUMN includes_pass_through TINYINT(1) UNSIGNED NOT NULL DEFAULT 0 AFTER estimated" );
		}
		// Bereits importierte oder bestehende Zahlungen nachziehen, deren tax_breakdown pass_through enthält:
		$wpdb->query( "UPDATE `{$table_payments}` SET includes_pass_through = 1 WHERE includes_pass_through = 0 AND tax_breakdown LIKE '%\"pass_through\"%'" );

	}

	private static function create_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$prefix          = $wpdb->prefix . 'sodastma_';

		$sql = array();

		$sql[] = "CREATE TABLE {$prefix}resources (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			post_id BIGINT UNSIGNED NOT NULL,
			base_price DECIMAL(10,2) NOT NULL DEFAULT 0,
			child_price DECIMAL(10,2) NOT NULL DEFAULT 0,
			tax_rate DECIMAL(5,2) DEFAULT NULL,
			base_price_description TEXT DEFAULT NULL,
			child_price_description TEXT DEFAULT NULL,
			billing_interval_seconds INT UNSIGNED NOT NULL DEFAULT 86400,
			billing_frequency VARCHAR(20) NOT NULL DEFAULT 'night',
			unit_count SMALLINT UNSIGNED NOT NULL DEFAULT 1,
			availability_mode VARCHAR(20) NOT NULL DEFAULT 'combined',
			permission_role VARCHAR(50) NOT NULL DEFAULT 'administrator',
			min_nights SMALLINT UNSIGNED NOT NULL DEFAULT 4,
			max_nights SMALLINT UNSIGNED DEFAULT NULL,
			min_persons SMALLINT UNSIGNED NOT NULL DEFAULT 1,
			max_persons SMALLINT UNSIGNED DEFAULT NULL,
			max_adults SMALLINT UNSIGNED DEFAULT NULL,
			block_short_gaps TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
			buffer_before_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			buffer_after_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			sort_order INT NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY post_id (post_id)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$prefix}resource_units (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			resource_id BIGINT UNSIGNED NOT NULL,
			label VARCHAR(190) NOT NULL,
			color VARCHAR(20) DEFAULT '',
			sort_order INT NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY resource_id (resource_id)
		) $charset_collate;";

		// Schema in 0.2.0 bereinigt (effect ergänzt, nie genutzte Spalten entfernt) -- die Tabelle
		// trägt noch keine echten Daten, ein harter Neuaufbau ist hier einfacher als eine Migration.
		if ( version_compare( get_option( 'sodastma_db_version', '0' ), '0.2.0', '<' ) ) {
			$wpdb->query( "DROP TABLE IF EXISTS {$prefix}rate_rules" );
		}

		$sql[] = "CREATE TABLE {$prefix}rate_rules (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			resource_id BIGINT UNSIGNED NOT NULL,
			unit_id BIGINT UNSIGNED DEFAULT NULL,
			type VARCHAR(20) NOT NULL,
			name VARCHAR(190) NOT NULL,
			effect VARCHAR(20) NOT NULL DEFAULT 'addon',
			calculation_mode VARCHAR(20) NOT NULL DEFAULT 'per_night',
			amount DECIMAL(10,2) NOT NULL DEFAULT 0,
			tax_rate DECIMAL(5,2) DEFAULT NULL,
			condition_type VARCHAR(30) NOT NULL DEFAULT 'always',
			condition_value VARCHAR(190) DEFAULT NULL,
			valid_from DATE DEFAULT NULL,
			valid_to DATE DEFAULT NULL,
			sort_order INT NOT NULL DEFAULT 10,
			description TEXT DEFAULT NULL,
			is_pass_through TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY resource_id (resource_id)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$prefix}reservations (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			resource_id BIGINT UNSIGNED NOT NULL,
			unit_id BIGINT UNSIGNED DEFAULT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			arrival DATETIME NOT NULL,
			departure DATETIME NOT NULL,
			guest_name VARCHAR(190) NOT NULL,
			guest_email VARCHAR(190) NOT NULL,
			guest_street VARCHAR(190) DEFAULT NULL,
			guest_zip VARCHAR(50) DEFAULT NULL,
			guest_city VARCHAR(190) DEFAULT NULL,
			guest_country VARCHAR(2) DEFAULT NULL,
			adults SMALLINT UNSIGNED NOT NULL DEFAULT 1,
			children SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			base_price DECIMAL(10,2) NOT NULL DEFAULT 0,
			total_price DECIMAL(10,2) NOT NULL DEFAULT 0,
			paid_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
			currency VARCHAR(10) NOT NULL DEFAULT 'EUR',
			source VARCHAR(20) NOT NULL DEFAULT 'website',
			external_uid VARCHAR(190) DEFAULT NULL,
			ical_source_id BIGINT UNSIGNED DEFAULT NULL,
			sequence INT UNSIGNED NOT NULL DEFAULT 0,
			notes TEXT DEFAULT NULL,
			exclude_from_revenue TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY resource_id (resource_id),
			KEY status (status),
			KEY arrival (arrival),
			KEY departure (departure)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$prefix}reservation_price_items (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			reservation_id BIGINT UNSIGNED NOT NULL,
			item_date DATE DEFAULT NULL,
			nights INT UNSIGNED DEFAULT NULL,
			label VARCHAR(190) NOT NULL,
			amount DECIMAL(10,2) NOT NULL DEFAULT 0,
			tax_rate DECIMAL(5,2) DEFAULT NULL,
			rule_id BIGINT UNSIGNED DEFAULT NULL,
			calculation_mode VARCHAR(20) DEFAULT NULL,
			is_pass_through TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
			sort_order INT NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY reservation_id (reservation_id)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$prefix}custom_fields (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			label VARCHAR(190) NOT NULL,
			field_type VARCHAR(30) NOT NULL DEFAULT 'text',
			help_text VARCHAR(255) DEFAULT NULL,
			price_addon DECIMAL(10,2) NOT NULL DEFAULT 0,
			tax_rate DECIMAL(5,2) DEFAULT NULL,
			required TINYINT(1) NOT NULL DEFAULT 0,
			sort_order INT NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$prefix}custom_field_options (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			field_id BIGINT UNSIGNED NOT NULL,
			label VARCHAR(190) NOT NULL,
			value VARCHAR(190) NOT NULL,
			price_addon DECIMAL(10,2) NOT NULL DEFAULT 0,
			sort_order INT NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY field_id (field_id)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$prefix}reservation_custom_values (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			reservation_id BIGINT UNSIGNED NOT NULL,
			field_id BIGINT UNSIGNED NOT NULL,
			value TEXT,
			PRIMARY KEY  (id),
			KEY reservation_id (reservation_id)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$prefix}coupons (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			code VARCHAR(50) NOT NULL,
			discount_type VARCHAR(20) NOT NULL DEFAULT 'fixed',
			discount_value DECIMAL(10,2) NOT NULL DEFAULT 0,
			valid_from DATE DEFAULT NULL,
			valid_to DATE DEFAULT NULL,
			max_uses INT UNSIGNED DEFAULT NULL,
			used_count INT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY code (code)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$prefix}reservation_coupons (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			reservation_id BIGINT UNSIGNED NOT NULL,
			coupon_id BIGINT UNSIGNED NOT NULL,
			PRIMARY KEY  (id),
			KEY reservation_id (reservation_id)
		) $charset_collate;";

		// sodastma_invoices/sodastma_invoice_items werden seit dem SSM Core/Addon-Split (Schritt 5, siehe
		// Projekthandbuch.md) nicht mehr hier, sondern vom Addon Sodala Stay Manager Pro selbst
		// angelegt/gepflegt (eigene Install-Routine, gleiches Muster wie sodastma_ical_sources in
		// Schritt 4). reservations bleibt wie gehabt Core, dort gibt es keine Rechnungsspalten.

		$sql[] = "CREATE TABLE {$prefix}translations (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			object_type VARCHAR(40) NOT NULL,
			object_id BIGINT UNSIGNED NOT NULL,
			field VARCHAR(40) NOT NULL,
			locale VARCHAR(10) NOT NULL,
			value TEXT,
			PRIMARY KEY  (id),
			UNIQUE KEY object_field_locale (object_type, object_id, field, locale)
		) $charset_collate;";

		$sql[] = "CREATE TABLE {$prefix}payments (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			reservation_id BIGINT UNSIGNED NOT NULL,
			invoice_id BIGINT UNSIGNED DEFAULT NULL,
			amount DECIMAL(10,2) NOT NULL DEFAULT 0,
			method VARCHAR(20) NOT NULL DEFAULT 'bank_transfer',
			received_at DATE DEFAULT NULL,
			note VARCHAR(255) DEFAULT NULL,
			tax_breakdown TEXT DEFAULT NULL,
			estimated TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
			includes_pass_through TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY reservation_id (reservation_id),
			KEY invoice_id (invoice_id),
			KEY received_at (received_at)
		) $charset_collate;";

		// sodastma_ical_sources wird seit dem SSM Core/Addon-Split (Schritt 4, siehe Projekthandbuch.md)
		// nicht mehr hier, sondern vom Addon Sodala Stay Manager Pro selbst angelegt/gepflegt
		// (eigene Install-Routine) -- Core verwaltet nur noch die reservations.ical_source_id-Spalte
		// oben in maybe_add_resource_columns(), die unabhängig vom Addon-Status gültig bleibt.

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}
	}
}
