<?php
/**
 * Export/Import aller Einstellungen als JSON-Sicherung: Formular, benutzerdefinierte Felder,
 * E-Mail-Einstellungen & Vorlagen (inkl. benutzerdefinierter Alternativ-Vorlagen),
 * Ressourcen (inkl. Einheiten) und deren Preisregeln (Voraussetzungen/Gesperrte Zeiten/Zuschläge-
 * Rabatte), jeweils inkl. Englisch-Overrides. Reservierungen/Rechnungen sind bewusst NICHT Teil
 * der Sicherung -- das ist Buchungsdaten, keine Konfiguration. Addons ergänzen eigene
 * Options-Schlüssel und Ressourcen-Zusatzdaten über generische Hooks (siehe unten), ohne dass
 * diese Klasse ihre Namen/Struktur kennen muss (SSM Core/Addon-Split, siehe Projekthandbuch.md).
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sodastma_Settings_Backup {

	const FORMAT  = 'sodastma-settings-backup';

	const VERSION = 1;

	/**
	 * Nur diese wp_options-Schlüssel gehören zur Sicherung. sodastma_db_version bleibt bewusst
	 * außen vor -- die Zielinstallation soll ihre eigene Migrationslogik behalten, nicht die
	 * Versionsnummer der Quellinstallation übernehmen.
	 */
	private static function option_keys() {
		$keys = array(
			'sodastma_form_template',
			'sodastma_checkin_time',
			'sodastma_checkout_time',
			'sodastma_show_arrival_time',
			'sodastma_show_departure_time',
			'sodastma_admin_theme',
			'sodastma_primary_color',
			'sodastma_calendar_months',
			'sodastma_form_width',
			'sodastma_currency',
			'sodastma_currency_symbol',
			'sodastma_currency_position',
			'sodastma_currency_space',
			'sodastma_thousand_separator',
			'sodastma_decimal_separator',
			'sodastma_decimal_places',
			'sodastma_date_format',
			'sodastma_time_format',
			'sodastma_enable_time',
			'sodastma_dashboard_revenue_stats_enabled',
			'sodastma_dashboard_timeline_show_free_row',
			'sodastma_global_max_concurrent_bookings',
			// Nur die Steuer-Kernfelder -- die bleiben auch ohne Sodala Stay Manager Pro
			// wirksam (siehe class-admin.php, save_invoice_settings). Alle Rechnungs-/ZUGFeRD-
			// Optionen ergänzt das Addon selbst über den sodastma_backup_option_keys-Filter unten
			// (SSM Core/Addon-Split, Schritt 5, siehe Projekthandbuch.md).
			'sodastma_tax_mode',
			'sodastma_vat_rate',
			'sodastma_small_business',
			'sodastma_tax_country',
			'sodastma_email_templates',
			'sodastma_email_custom_types',
			'sodastma_email_sender_name',
			'sodastma_email_sender_address',
			'sodastma_email_admin_recipient',
			'sodastma_email_auto_language',
			'sodastma_email_auto_lang_countries',
			'sodastma_email_notifications_enabled',
		);

		// Addons (z. B. Sodala Stay Manager Pro: sodastma_ical_import_interval) ergänzen ihre
		// eigenen Options-Schlüssel, ohne dass Core deren Namen kennen muss.
		return apply_filters( 'sodastma_backup_option_keys', $keys );
	}

	/**
	 * Bereinigt einen Textwert aus der Sicherung (Übersetzungen, Labels) wie die Admin-Handler:
	 * sanitize_text_field() bzw. sanitize_textarea_field() für mehrzeilige Hilfetexte. Nicht-Strings
	 * -- in einer präparierten Datei möglich -- ergeben ''.
	 *
	 * @param mixed $value     Rohwert aus der Sicherung.
	 * @param bool  $multiline true für Textareas (Zeilenumbrüche bleiben erhalten).
	 * @return string
	 */
	private static function text( $value, $multiline = false ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		return $multiline ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
	}

	/**
	 * Wie ein Options-Wert aus einer hochgeladenen Sicherung bereinigt wird.
	 *
	 * Die Sicherung ist eine Datei von außen: json_decode() liefert, was drinsteht, und bereinigt
	 * nichts. Der normale Speicherpfad (Einstellungsseiten) bereinigt jede Option typgerecht --
	 * der Import muss dasselbe tun, sonst ließe sich über eine präparierte Datei ungefilterter
	 * Inhalt in Optionen schreiben, die später als HTML ausgegeben werden.
	 *
	 * Art je Schlüssel: 'text' (Standard), 'textarea', 'html' (wp_kses_post), 'email', 'color'
	 * oder eine Aufzählung array( 'enum', array( erlaubte Werte ), Rückfallwert ).
	 *
	 * @return array<string,mixed>
	 */
	private static function option_policy() {
		$policy = array(
			'sodastma_primary_color'         => 'color',
			'sodastma_email_sender_address'  => 'email',
			'sodastma_email_admin_recipient' => 'email',
			'sodastma_currency_position'     => array( 'enum', array( 'before', 'after' ), 'after' ),
			'sodastma_thousand_separator'    => array( 'enum', array( '.', ',', "'", ' ', '' ), '.' ),
			'sodastma_decimal_separator'     => array( 'enum', array( ',', '.' ), ',' ),
			'sodastma_date_format'           => array( 'enum', array( 'd.m.Y', 'Y-m-d', 'd/m/Y', 'm/d/Y' ), 'd.m.Y' ),
			'sodastma_time_format'           => array( 'enum', array( 'H:i', 'g:i a' ), 'H:i' ),
			'sodastma_admin_theme'           => array( 'enum', array( 'auto', 'light', 'dark' ), 'auto' ),
			'sodastma_tax_mode'              => array( 'enum', array( 'inclusive', 'exclusive', 'none' ), 'inclusive' ),
			'sodastma_tax_country'           => array( 'enum', array( 'DE', 'AT', 'CH', 'other' ), 'DE' ),
		);

		// Addons stufen ihre eigenen Schlüssel selbst ein (z. B. die HTML-Blöcke der Rechnung in
		// Sodala Stay Manager Pro), ohne dass der Core deren Namen kennen muss.
		return apply_filters( 'sodastma_backup_option_policy', $policy );
	}

	/**
	 * Bereinigt EINEN Options-Wert aus der Sicherung gemäß option_policy().
	 *
	 * Zahlen und Booleans bleiben unverändert (aus JSON nicht injizierbar). Strings werden je nach
	 * Art bereinigt, Arrays rekursiv. Verschachtelte Schlüssel auf [a-z0-9_-] beschränkt; `body` und
	 * `body_en` innerhalb von Vorlagen-Arrays sind HTML -- bei E-Mail-Vorlagen mit der E-Mail-
	 * Whitelist, sonst mit wp_kses_post (wie beim Speichern der jeweiligen Einstellungsseite).
	 *
	 * @param string $key   Options-Schlüssel.
	 * @param mixed  $value Roher Wert aus der Sicherung.
	 * @return mixed Bereinigter Wert; null, wenn nichts Verwertbares übrig bleibt (Option wird dann entfernt).
	 */
	private static function sanitize_option_value( $key, $value ) {
		if ( is_array( $value ) ) {
			$clean = array();
			foreach ( $value as $sub_key => $sub_value ) {
				$clean_key = is_int( $sub_key ) ? $sub_key : sanitize_key( (string) $sub_key );
				if ( '' === $clean_key ) {
					continue;
				}
				if ( is_array( $sub_value ) ) {
					$clean[ $clean_key ] = self::sanitize_option_value( $key, $sub_value );
				} elseif ( is_string( $sub_value ) && in_array( $clean_key, array( 'body', 'body_en' ), true ) ) {
					$clean[ $clean_key ] = ( 'sodastma_email_templates' === $key && class_exists( 'Sodastma_Email' ) )
						? Sodastma_Email::sanitize_email_html( $sub_value )
						: wp_kses_post( $sub_value );
				} elseif ( is_string( $sub_value ) ) {
					$clean[ $clean_key ] = sanitize_text_field( $sub_value );
				} else {
					$clean[ $clean_key ] = is_scalar( $sub_value ) ? $sub_value : null;
				}
			}
			return $clean;
		}

		if ( ! is_string( $value ) ) {
			return is_scalar( $value ) ? $value : null;
		}

		$kind = self::option_policy()[ $key ] ?? 'text';

		if ( is_array( $kind ) && 'enum' === ( $kind[0] ?? '' ) ) {
			return in_array( $value, $kind[1], true ) ? $value : $kind[2];
		}

		switch ( $kind ) {
			case 'html':
				return wp_kses_post( $value );
			case 'textarea':
				return sanitize_textarea_field( $value );
			case 'email':
				return sanitize_email( $value );
			case 'color':
				$color = sanitize_hex_color( $value );
				return $color ? strtolower( $color ) : null;
			default:
				return sanitize_text_field( $value );
		}
	}

	/**
	 * Liefert den Standardwert für einen Options-Schlüssel, falls dieser noch nicht
	 * in wp_options persistiert wurde. So werden auch neu eingeführte Optionen und
	 * Standardwerte vollständig in Backups exportiert.
	 *
	 * @param string $key Name der Option.
	 * @return mixed Standardwert.
	 */
	public static function option_default( $key ) {
		$custom_default = apply_filters( 'sodastma_backup_option_default', null, $key );
		if ( null !== $custom_default ) {
			return $custom_default;
		}

		switch ( $key ) {
			case 'sodastma_admin_theme':
				return 'auto';
			case 'sodastma_primary_color':
				return '#27476b';
			case 'sodastma_calendar_months':
				return '2';
			case 'sodastma_form_width':
				return '640px';
			case 'sodastma_currency':
				return 'EUR';
			case 'sodastma_currency_symbol':
				return '€';
			case 'sodastma_currency_position':
				return 'after';
			case 'sodastma_currency_space':
				return '1';
			case 'sodastma_thousand_separator':
				return '.';
			case 'sodastma_decimal_separator':
				return ',';
			case 'sodastma_decimal_places':
				return '2';
			case 'sodastma_date_format':
				return 'd.m.Y';
			case 'sodastma_time_format':
				return 'H:i';
			case 'sodastma_checkin_time':
				return '15:00';
			case 'sodastma_checkout_time':
				return '11:00';
			case 'sodastma_dashboard_revenue_stats_enabled':
			case 'sodastma_dashboard_timeline_show_free_row':
				return '1';
			case 'sodastma_global_max_concurrent_bookings':
			case 'sodastma_small_business':
				return '0';
			case 'sodastma_enable_time':
			case 'sodastma_email_auto_language':
				return '1';
			case 'sodastma_email_notifications_enabled':
				return '1';
			case 'sodastma_tax_mode':
				return 'inclusive';
			case 'sodastma_vat_rate':
				return '7';
			case 'sodastma_tax_country':
				return class_exists( 'Sodastma_I18n' ) ? Sodastma_I18n::default_tax_country() : 'DE';
			case 'sodastma_email_templates':
				return class_exists( 'Sodastma_Email' ) ? Sodastma_Email::get_templates() : array();
			case 'sodastma_email_custom_types':
				return class_exists( 'Sodastma_Email' ) ? Sodastma_Email::get_custom_types() : array();
			case 'sodastma_email_auto_lang_countries':
				return class_exists( 'Sodastma_Email' ) ? Sodastma_Email::get_default_primary_countries() : array();
			case 'sodastma_form_template':
				return class_exists( 'Sodastma_Form_Template' ) ? Sodastma_Form_Template::get_default_template() : '';
			default:
				return '';
		}
	}

	/**
	 * Baut die komplette Sicherung als assoziatives Array auf.
	 */
	public static function export_array() {
		global $wpdb;

		$options = array();
		foreach ( self::option_keys() as $key ) {
			$value = get_option( $key, self::option_default( $key ) );
			if ( null !== $value ) {
				$options[ $key ] = $value;
			}
		}

		$custom_fields = array();
		foreach ( Sodastma_Custom_Field::all() as $field ) {
			$translations = Sodastma_Translation::get_all_for( 'custom_field', $field->id );

			$options_data = array();
			foreach ( Sodastma_Custom_Field::options_for( $field->id ) as $option ) {
				$option_translations = Sodastma_Translation::get_all_for( 'custom_field_option', $option->id );
				$options_data[]      = array(
					'label'       => $option->label,
					'label_en'    => $option_translations['label']['en_US'] ?? '',
					'price_addon' => (float) $option->price_addon,
				);
			}

			$custom_fields[] = array(
				'label'        => $field->label,
				'label_en'     => $translations['label']['en_US'] ?? '',
				'field_type'   => $field->field_type,
				'help_text'    => $field->help_text,
				'help_text_en' => $translations['help_text']['en_US'] ?? '',
				'price_addon'  => (float) $field->price_addon,
				'tax_rate'     => isset( $field->tax_rate ) && '' !== $field->tax_rate && null !== $field->tax_rate ? (float) $field->tax_rate : null,
				'required'     => (int) $field->required,
				'sort_order'   => (int) $field->sort_order,
				'options'      => $options_data,
			);
		}

		$resources = array();
		foreach ( Sodastma_Resource::all() as $resource ) {
			$translations = Sodastma_Translation::get_all_for( 'resource', $resource->id );

			$unit_labels    = array();
			$unit_colors    = array();
			foreach ( Sodastma_Resource::units_for( $resource->id ) as $idx => $unit ) {
				$unit_labels[] = $unit->label;
				$unit_colors[] = $unit->color ?? '';
			}

			$rate_rules = array();
			foreach ( Sodastma_Rate_Rule::all_for_resource( $resource->id ) as $rule ) {
				$rule_translations = Sodastma_Translation::get_all_for( 'rate_rule', $rule->id );
				$rate_rules[]      = array(
					'unit_id'          => ! empty( $rule->unit_id ) ? (int) $rule->unit_id : null,
					'type'             => $rule->type,
					'name'             => $rule->name,
					'name_en'          => $rule_translations['name']['en_US'] ?? '',
					'effect'           => $rule->effect,
					'calculation_mode' => $rule->calculation_mode,
					'amount'           => (float) $rule->amount,
					'tax_rate'         => isset( $rule->tax_rate ) && '' !== $rule->tax_rate && null !== $rule->tax_rate ? (float) $rule->tax_rate : null,
					'condition_type'   => $rule->condition_type,
					'condition_value'  => $rule->condition_value,
					'valid_from'       => $rule->valid_from,
					'valid_to'         => $rule->valid_to,
					'sort_order'       => (int) $rule->sort_order,
					'description'      => $rule->description,
					'description_en'   => $rule_translations['description']['en_US'] ?? '',
					'is_pass_through'  => (int) $rule->is_pass_through,
				);
			}

			$resource_entry = array(
				'title'                    => $resource->title,
				'title_en'                 => $translations['title']['en_US'] ?? '',
				// Bild (Beitragsbild) ist bewusst NICHT enthalten -- Anhang-IDs sind zwischen
				// Installationen nicht portabel und die Sicherung enthält keine Mediendateien
				// (siehe Sodastma_Resource::save(), derselbe Hinweis dort).
				'description'              => get_post_field( 'post_content', $resource->post_id ),
				'description_en'           => $translations['description']['en_US'] ?? '',
				'base_price'               => (float) $resource->base_price,
				'child_price'              => (float) $resource->child_price,
				'tax_rate'                 => isset( $resource->tax_rate ) && '' !== $resource->tax_rate && null !== $resource->tax_rate ? (float) $resource->tax_rate : null,
				'base_price_description'      => $resource->base_price_description,
				'base_price_description_en'   => $translations['base_price_description']['en_US'] ?? '',
				'child_price_description'     => $resource->child_price_description,
				'child_price_description_en'  => $translations['child_price_description']['en_US'] ?? '',
				'billing_interval_seconds' => (int) $resource->billing_interval_seconds,
				'billing_frequency'        => $resource->billing_frequency,
				'unit_count'               => (int) $resource->unit_count,
				'availability_mode'        => $resource->availability_mode,
				'permission_role'          => $resource->permission_role,
				'min_nights'               => (int) $resource->min_nights,
				'max_nights'               => null !== $resource->max_nights ? (int) $resource->max_nights : null,
				'min_persons'              => (int) $resource->min_persons,
				'max_persons'              => null !== $resource->max_persons ? (int) $resource->max_persons : null,
				'max_adults'               => null !== $resource->max_adults ? (int) $resource->max_adults : null,
				'block_short_gaps'         => (int) $resource->block_short_gaps,
				'buffer_before_days'       => (int) ( $resource->buffer_before_days ?? 0 ),
				'buffer_after_days'        => (int) ( $resource->buffer_after_days ?? 0 ),
				'sort_order'               => (int) $resource->sort_order,
				'calendar_legend'          => get_post_meta( $resource->post_id, '_sodastma_calendar_legend', true ) ?: '',
				'calendar_legend_en'       => Sodastma_Translation::get( 'resource', (int) $resource->id, 'calendar_legend', 'en_US' ) ?: '',
				'unit_labels'              => $unit_labels,
				'unit_colors'              => $unit_colors,
				'rate_rules'               => $rate_rules,
			);

			// Addons (z. B. Sodala Stay Manager Pro: iCal-Sync-Feeds dieser Ressource) ergänzen
			// ihre eigenen Export-Felder, ohne dass Core deren Struktur kennen muss.
			$resource_extra = apply_filters( 'sodastma_backup_export_resource_extra', array(), $resource );
			$resources[]    = array_merge( $resource_entry, $resource_extra );
		}

		return array(
			'format'                   => self::FORMAT,
			'version'                  => self::VERSION,
			'plugin_version'           => defined( 'SODASTMA_VERSION' ) ? SODASTMA_VERSION : '',
			'site_url'                 => get_site_url(),
			'exported_at'              => current_time( 'mysql' ),
			'options'                  => $options,
			'custom_fields'            => $custom_fields,
			'resources'                => $resources,
			// Das Formular-Template kann einzelne Felder direkt per [custom id="N"] platzieren
			// (Form-Template-Editor, statt des allgemeinen [custom_fields]-Sammel-Tags) -- diese IDs
			// sind reine Datenbank-Autoincrement-Werte der QUELL-Installation und beim Einspielen auf
			// einer anderen Installation (oder nach einem Label-Abgleich ohne Treffer) nicht mehr
			// gültig. Label je referenzierter ID mitschicken, damit Sodastma_Settings_Backup::import()
			// die Tags auf die neu zugewiesenen IDs ummünzen kann (siehe dort).
			'form_template_field_refs' => self::extract_template_field_refs( $options['sodastma_form_template'] ?? '' ),
		);
	}

	/**
	 * Baut `['1' => 'Hund', '2' => 'Baby', ...]` aus allen [custom id="N"]-Tags im Template, für
	 * die aktuell noch ein Feld existiert (verwaiste Tags auf bereits gelöschte Felder bleiben
	 * unberücksichtigt -- es gibt dafür kein Label, auf das sich beim Einspielen abgleichen ließe).
	 */
	private static function extract_template_field_refs( $template ) {
		if ( ! preg_match_all( '/\[custom\s+id="(\d+)"\]/', (string) $template, $matches ) ) {
			return array();
		}
		$refs = array();
		foreach ( array_unique( $matches[1] ) as $id ) {
			$field = Sodastma_Custom_Field::find( (int) $id );
			if ( $field ) {
				$refs[ $id ] = $field->label;
			}
		}
		return $refs;
	}

	public static function export_json() {
		return wp_json_encode( self::export_array(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * Prüft grob, ob $data eine gültige SSM-Sicherung ist (richtiges Format, bekannte/ältere
	 * Version, erwartete Top-Level-Schlüssel) -- keine tiefe Feldvalidierung, da save() der
	 * jeweiligen Klasse (Sodastma_Resource/_Custom_Field/_Rate_Rule) ohnehin alles sanitisiert.
	 */
	public static function validate( $data ) {
		if ( ! is_array( $data ) ) {
			return __( 'Die Datei enthält kein gültiges JSON-Objekt.', 'sodala-stay-manager' );
		}
		if ( ! isset( $data['format'] ) || ! in_array( $data['format'], array( self::FORMAT ), true ) ) {
			return __( 'Diese Datei ist keine SSM-Einstellungssicherung.', 'sodala-stay-manager' );
		}
		if ( ! isset( $data['version'] ) || (int) $data['version'] > self::VERSION ) {
			return __( 'Diese Sicherung wurde mit einer neueren Plugin-Version erstellt und kann nicht eingespielt werden.', 'sodala-stay-manager' );
		}
		foreach ( array( 'options', 'custom_fields', 'resources' ) as $key ) {
			if ( ! isset( $data[ $key ] ) || ! is_array( $data[ $key ] ) ) {
				return __( 'Die Sicherung ist unvollständig oder beschädigt.', 'sodala-stay-manager' );
			}
		}
		return true;
	}

	/**
	 * Löscht WIRKLICH ALLES -- auch Reservierungen und bereits ausgestellte Rechnungen, die eine
	 * normale Sicherung bewusst NIE anfasst (siehe Klassen-Docblock oben: "das ist Buchungsdaten,
	 * keine Konfiguration"). Explizite Nutzer-Entscheidung (Projekthandbuch.md, 2026-10-30) für
	 * einen "sauberen Neustart" vor dem Einspielen einer Sicherung -- u. a. damit die erste
	 * wiederhergestellte Ressource wieder die ID 1 bekommt (TRUNCATE setzt AUTO_INCREMENT zurück,
	 * anders als eine zeilenweise DELETE-Lösung). KEINE Sicherung deckt diesen Zustand ab, der
	 * Aufruf ist absichtlich nicht aus `import()` heraus erreichbar, sondern nur über einen
	 * eigenen, separat bestätigten Button auf der Sicherungs-Seite.
	 */
	public static function wipe_all() {
		global $wpdb;
		$prefix = $wpdb->prefix . 'sodastma_';

		// Reihenfolge: abhängige Zeilen zuerst (rein zur besseren Lesbarkeit -- die Tabellen haben
		// keine FOREIGN KEY-Constraints, TRUNCATE-Reihenfolge ist technisch beliebig).
		$tables = array(
			'payments',
			'reservation_price_items',
			'reservation_custom_values',
			'reservation_coupons',
			'reservations',
			'custom_field_options',
			'custom_fields',
			'rate_rules',
			'resource_units',
			'resources',
			'coupons',
			'translations',
		);
		foreach ( $tables as $table ) {
			$wpdb->query( "TRUNCATE TABLE `{$prefix}{$table}`" );
		}

		// Addons (z. B. Sodala Stay Manager Pro: sodastma_ical_sources) leeren ihre eigenen Tabellen
		// selbst, ohne dass Core deren Namen kennen muss.
		do_action( 'sodastma_backup_wipe_all' );

		// Ressourcen-Posts (eigener Post-Typ, nicht Teil der sodastma_*-Tabellen) inkl. Postmeta/
		// Anhänge-Zuordnungen über die reguläre WP-Funktion entfernen.
		$resource_posts = get_posts( array( 'post_type' => 'sodastma_resource', 'numberposts' => -1, 'post_status' => 'any', 'fields' => 'ids' ) );
		foreach ( $resource_posts as $post_id ) {
			wp_delete_post( $post_id, true );
		}

		// Alle sodastma_*-Optionen entfernen -- außer DB-Versionen, die beim nächsten Request
		// automatisch neu gesetzt werden (siehe Sodastma_Install::maybe_upgrade()). Addons mit
		// eigener DB-Versionsoption (z. B. Sodala Stay Manager Pro: sodastma_pro_db_version) ergänzen
		// sich selbst über diesen Filter -- sonst würde deren nächster maybe_upgrade()-Aufruf die
		// Option sofort wieder anlegen und "Alle Daten bereinigen" bliebe unvollständig.
		// Eine anschließend eingespielte Sicherung bringt alle relevanten Werte wieder mit.
		$preserved_options = array_unique( (array) apply_filters( 'sodastma_backup_wipe_preserve_options', array( 'sodastma_db_version' ) ) );
		$like_param        = $wpdb->esc_like( 'sodastma_' ) . '%';
		$params            = array_merge( array( $like_param ), $preserved_options );
		$placeholders      = implode( ', ', array_fill( 0, count( $preserved_options ), '%s' ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name NOT IN ($placeholders)", $params ) );
	}

	/**
	 * Spielt eine Sicherung ein: ersetzt ALLE bestehenden Zusatzfelder, Ressourcen (inkl. Einheiten
	 * und Preisregeln) und die betroffenen Optionen vollständig durch den Inhalt der Sicherung.
	 * Reservierungen/Rechnungen bleiben unberührt (sie hängen zwar per resource_id an Ressourcen,
	 * aber ein kompletter Ressourcen-Reset ist hier explizit so gewünscht wie bei einer
	 * Wiederherstellung üblich -- siehe Projekthandbuch.md).
	 *
	 * @return true|string true bei Erfolg, sonst eine Fehlermeldung.
	 */
	public static function import( $data ) {
		global $wpdb;

		$valid = self::validate( $data );
		if ( true !== $valid ) {
			return $valid;
		}

		$wpdb->query( 'START TRANSACTION' );

		try {
			// 1. Optionen wiederherstellen.
			foreach ( self::option_keys() as $key ) {
				if ( array_key_exists( $key, $data['options'] ) ) {
					$val = $data['options'][ $key ];
				} else {
					delete_option( $key );
					continue;
				}

				if ( 'sodastma_form_template' === $key ) {
					$val = class_exists( 'Sodastma_Form_Template' ) ? Sodastma_Form_Template::filter_template( $val ) : $val;
				} else {
					$val = self::sanitize_option_value( $key, $val );
					if ( null === $val ) {
						// Nichts Verwertbares in der Sicherung (z. B. ungültige Farbe) -- wie ein
						// fehlender Schlüssel behandeln: Option entfernen, Standardwert greift.
						delete_option( $key );
						continue;
					}
				}
				update_option( $key, $val );
			}
			// Addons (z. B. Sodala Stay Manager Pro) können auf wiederhergestellte Optionen
			// reagieren, die reine update_option()-Wiederherstellung oben nicht abdeckt -- etwa
			// den Cron-Hook für den wiederhergestellten Sync-Intervall neu setzen.
			do_action( 'sodastma_backup_options_restored' );

			// 2. Benutzerdefinierte Felder: per Label abgleichen und in bestehender Zeile
			// aktualisieren statt blind zu löschen+neu anzulegen -- sonst würde jeder Import die
			// Feld-ID ändern und bereits gespeicherte Werte bestehender Reservierungen
			// (wp_sodastma_reservation_custom_values.field_id) verwaisen lassen, selbst wenn sich
			// am Feld inhaltlich gar nichts geändert hat.
			$existing_fields   = Sodastma_Custom_Field::all();
			$fields_by_label   = array();
			foreach ( $existing_fields as $f ) {
				$fields_by_label[ $f->label ] = $f;
			}
			$kept_field_labels = array();
			$new_id_by_label   = array();

			foreach ( $data['custom_fields'] as $field_data ) {
				$label               = $field_data['label'] ?? '';
				$kept_field_labels[] = $label;
				$existing_field      = $fields_by_label[ $label ] ?? null;

				$field_id = Sodastma_Custom_Field::save(
					array(
						'label'       => $label,
						'field_type'  => $field_data['field_type'] ?? Sodastma_Custom_Field::TYPE_TEXT,
						'help_text'   => $field_data['help_text'] ?? '',
						'price_addon' => $field_data['price_addon'] ?? 0,
						// Bewusst nur schreiben, wenn der Schlüssel vorhanden ist (wie bei tax_rate
						// auf Regeln/Ressourcen) -- Felder werden hier in-place aktualisiert, eine
						// Sicherung aus einer Version ohne dieses Feld soll einen bereits gepflegten
						// Steuersatz nicht stillschweigend leeren.
						'tax_rate'    => array_key_exists( 'tax_rate', $field_data ) ? ( '' !== $field_data['tax_rate'] && null !== $field_data['tax_rate'] ? (float) $field_data['tax_rate'] : null ) : ( $existing_field->tax_rate ?? null ),
						'required'    => $field_data['required'] ?? 0,
						'sort_order'  => $field_data['sort_order'] ?? 0,
						'options'     => $field_data['options'] ?? array(),
					),
					$existing_field ? $existing_field->id : 0
				);
				$new_id_by_label[ $label ] = $field_id;
				Sodastma_Translation::save( 'custom_field', $field_id, 'label', 'en_US', self::text( $field_data['label_en'] ?? '' ) );
				Sodastma_Translation::save( 'custom_field', $field_id, 'help_text', 'en_US', self::text( $field_data['help_text_en'] ?? '', true ) );
			}
			// Felder entfernen, die in der Sicherung nicht mehr vorkommen.
			foreach ( $existing_fields as $f ) {
				if ( ! in_array( $f->label, $kept_field_labels, true ) ) {
					Sodastma_Custom_Field::delete( $f->id );
				}
			}

			// Das Formular-Template (bereits in Schritt 1 mit den ROHEN, aus der Quell-Installation
			// stammenden [custom id="N"]-Tags überschrieben) auf die soeben tatsächlich vergebenen
			// Feld-IDs ummünzen -- per Label abgeglichen per Label nicht immer dieselbe ID wie in der
			// Quell-Installation, insbesondere wenn auf der Ziel-Installation noch kein Feld mit
			// diesem Label existierte (frischer INSERT statt UPDATE). Ohne diesen Schritt zeigen
			// [custom id="N"]-Tags nach dem Einspielen ins Leere und das Feld verschwindet
			// kommentarlos aus dem Gästeformular (Nutzer-Feedback, siehe Projekthandbuch.md).
			if ( ! empty( $data['form_template_field_refs'] ) && is_array( $data['form_template_field_refs'] ) && array_key_exists( 'sodastma_form_template', $data['options'] ) ) {
				$template   = get_option( 'sodastma_form_template', '' );
				$old_to_new = array();
				foreach ( $data['form_template_field_refs'] as $old_id => $field_label ) {
					if ( isset( $new_id_by_label[ $field_label ] ) ) {
						$old_to_new[ (string) $old_id ] = (string) $new_id_by_label[ $field_label ];
					}
				}
				if ( ! empty( $old_to_new ) ) {
					$template = preg_replace_callback(
						'/\[custom\s+id="(\d+)"\]/',
						function( $matches ) use ( $old_to_new ) {
							$old_id = $matches[1];
							if ( isset( $old_to_new[ $old_id ] ) ) {
								return '[custom id="' . $old_to_new[ $old_id ] . '"]';
							}
							return $matches[0];
						},
						$template
					);
					$template = class_exists( 'Sodastma_Form_Template' ) ? Sodastma_Form_Template::filter_template( $template ) : $template;
					update_option( 'sodastma_form_template', $template );
				}
			}

			// 3. Ressourcen inkl. Einheiten und Preisregeln: per Titel abgleichen (dieselbe
			// Begründung wie bei den Zusatzfeldern -- reservations.resource_id soll beim Einspielen
			// derselben Sicherung, die gerade exportiert wurde, nicht plötzlich ins Leere zeigen).
			$existing_resources   = Sodastma_Resource::all();
			$kept_resource_titles = array();

			foreach ( $data['resources'] as $resource_data ) {
				$title                  = $resource_data['title'] ?? '';
				$kept_resource_titles[] = $title;
				$existing_resource      = Sodastma_Resource::find_by_title( $title );

				$resource_id = Sodastma_Resource::save(
					array(
						'title'                    => $title,
						'base_price'               => $resource_data['base_price'] ?? 0,
						'child_price'              => $resource_data['child_price'] ?? 0,
						'tax_rate'                 => array_key_exists( 'tax_rate', $resource_data ) ? ( '' !== $resource_data['tax_rate'] && null !== $resource_data['tax_rate'] ? (float) $resource_data['tax_rate'] : null ) : null,
						'billing_interval_seconds' => $resource_data['billing_interval_seconds'] ?? 86400,
						'billing_frequency'        => $resource_data['billing_frequency'] ?? 'night',
						'unit_count'               => $resource_data['unit_count'] ?? 1,
						'availability_mode'        => $resource_data['availability_mode'] ?? 'combined',
						'permission_role'          => $resource_data['permission_role'] ?? 'administrator',
						'min_nights'               => $resource_data['min_nights'] ?? 4,
						'max_nights'               => $resource_data['max_nights'] ?? null,
						'min_persons'              => $resource_data['min_persons'] ?? 1,
						'max_persons'              => $resource_data['max_persons'] ?? null,
						'max_adults'               => $resource_data['max_adults'] ?? null,
						'block_short_gaps'         => $resource_data['block_short_gaps'] ?? 1,
						'buffer_before_days'       => $resource_data['buffer_before_days'] ?? 0,
						'buffer_after_days'        => $resource_data['buffer_after_days'] ?? 0,
						'sort_order'               => $resource_data['sort_order'] ?? 0,
						'unit_labels'              => $resource_data['unit_labels'] ?? array(),
						'unit_colors'              => $resource_data['unit_colors'] ?? array(),
						// Bewusst nur schreiben, wenn der Schlüssel vorhanden ist (siehe Export oben) --
						// eine Sicherung aus einer Version ohne Beschreibungsfeld soll eine evtl. bereits
						// vor Ort gepflegte Beschreibung beim Einspielen nicht stillschweigend leeren.
						'description'              => array_key_exists( 'description', $resource_data ) ? $resource_data['description'] : get_post_field( 'post_content', $existing_resource->post_id ?? 0 ),
						// Gleiche Begründung: Positionserklärungen (siehe Projekthandbuch.md,
						// Entscheidungslog 2026-10-28) nur anfassen, wenn die Sicherung sie überhaupt kennt.
						'base_price_description'   => array_key_exists( 'base_price_description', $resource_data ) ? $resource_data['base_price_description'] : ( $existing_resource->base_price_description ?? null ),
						'child_price_description'  => array_key_exists( 'child_price_description', $resource_data ) ? $resource_data['child_price_description'] : ( $existing_resource->child_price_description ?? null ),
					),
					$existing_resource ? $existing_resource->id : 0
				);

				if ( $resource_id && array_key_exists( 'calendar_legend', $resource_data ) ) {
					$res_obj = Sodastma_Resource::find( $resource_id );
					if ( $res_obj ) {
						update_post_meta( $res_obj->post_id, '_sodastma_calendar_legend', sanitize_text_field( $resource_data['calendar_legend'] ) );
					}
				}
				if ( $resource_id && ! empty( $resource_data['calendar_legend_en'] ) ) {
					Sodastma_Translation::save( 'resource', $resource_id, 'calendar_legend', 'en_US', self::text( $resource_data['calendar_legend_en'] ) );
				}
				// save() setzt block_short_gaps nur beim Neuanlegen -- beim Update explizit nachziehen.
				Sodastma_Resource::set_block_short_gaps( $resource_id, ! empty( $resource_data['block_short_gaps'] ) );
				if ( array_key_exists( 'buffer_before_days', $resource_data ) || array_key_exists( 'buffer_after_days', $resource_data ) ) {
					Sodastma_Resource::set_buffer_days(
						$resource_id,
						$resource_data['buffer_before_days'] ?? 0,
						$resource_data['buffer_after_days'] ?? 0
					);
				}
				Sodastma_Translation::save( 'resource', $resource_id, 'title', 'en_US', self::text( $resource_data['title_en'] ?? '' ) );
				Sodastma_Translation::save( 'resource', $resource_id, 'description', 'en_US', is_string( $resource_data['description_en'] ?? '' ) ? wp_kses_post( $resource_data['description_en'] ?? '' ) : '' );
				Sodastma_Translation::save( 'resource', $resource_id, 'base_price_description', 'en_US', self::text( $resource_data['base_price_description_en'] ?? '' ) );
				Sodastma_Translation::save( 'resource', $resource_id, 'child_price_description', 'en_US', self::text( $resource_data['child_price_description_en'] ?? '' ) );

				// Preisregeln einer Ressource haben keine externen Referenzen (nichts speichert eine
				// rate_rule_id) -- hier reicht vollständiges Ersetzen.
				foreach ( Sodastma_Rate_Rule::all_for_resource( $resource_id ) as $old_rule ) {
					Sodastma_Rate_Rule::delete( $old_rule->id );
				}
				foreach ( (array) ( $resource_data['rate_rules'] ?? array() ) as $rule_data ) {
					$rule_id = Sodastma_Rate_Rule::save(
						array(
							'resource_id'      => $resource_id,
							'unit_id'          => ! empty( $rule_data['unit_id'] ) ? (int) $rule_data['unit_id'] : null,
							'type'             => $rule_data['type'] ?? Sodastma_Rate_Rule::TYPE_PRICE,
							'name'             => $rule_data['name'] ?? '',
							'effect'           => $rule_data['effect'] ?? 'addon',
							'calculation_mode' => $rule_data['calculation_mode'] ?? 'per_night',
							'amount'           => $rule_data['amount'] ?? 0,
							'tax_rate'         => array_key_exists( 'tax_rate', $rule_data ) ? ( '' !== $rule_data['tax_rate'] && null !== $rule_data['tax_rate'] ? (float) $rule_data['tax_rate'] : null ) : null,
							'condition_type'   => $rule_data['condition_type'] ?? 'always',
							'condition_value'  => $rule_data['condition_value'] ?? null,
							'valid_from'       => $rule_data['valid_from'] ?? null,
							'valid_to'         => $rule_data['valid_to'] ?? null,
							'sort_order'       => $rule_data['sort_order'] ?? 10,
							// Kein array_key_exists-Guard nötig: Regeln werden bei jedem Restore komplett
							// gelöscht und neu angelegt (siehe Kommentar oben), es gibt also nie eine
							// bestehende Zeile, deren Beschreibung durch Fehlen des Schlüssels verloren
							// gehen könnte -- anders als bei Ressourcen, die in-place aktualisiert werden.
							'description'      => $rule_data['description'] ?? '',
							'is_pass_through'  => $rule_data['is_pass_through'] ?? 0,
						)
					);
					if ( ! empty( $rule_data['name_en'] ) ) {
						Sodastma_Translation::save( 'rate_rule', $rule_id, 'name', 'en_US', self::text( $rule_data['name_en'] ) );
					}
					if ( ! empty( $rule_data['description_en'] ) ) {
						Sodastma_Translation::save( 'rate_rule', $rule_id, 'description', 'en_US', self::text( $rule_data['description_en'] ) );
					}
				}

				// Addons (z. B. Sodala Stay Manager Pro: iCal-Sync-Feeds dieser Ressource)
				// stellen ihre eigenen Zusatzdaten für diese Ressource wieder her, ohne dass Core
				// deren Struktur oder Abgleichs-Logik kennen muss.
				do_action( 'sodastma_backup_import_resource_extra', $resource_id, $resource_data );
			}
			// Ressourcen entfernen, die in der Sicherung nicht mehr vorkommen.
			foreach ( $existing_resources as $r ) {
				if ( ! in_array( $r->title, $kept_resource_titles, true ) ) {
					foreach ( Sodastma_Rate_Rule::all_for_resource( $r->id ) as $rule ) {
						Sodastma_Rate_Rule::delete( $rule->id );
					}
					Sodastma_Resource::delete( $r->id );
				}
			}
		} catch ( Exception $e ) {
			$wpdb->query( 'ROLLBACK' );
			return $e->getMessage();
		}

		$wpdb->query( 'COMMIT' );
		return true;
	}
}
