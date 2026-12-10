<?php
/**
 * Generische Übersetzungstabelle für mehrsprachige Inhalte (Ressourcentitel,
 * Custom-Field-Bezeichnungen, Preisregel-Namen, künftig E-Mail-Vorlagen).
 *
 * Leitprinzip: Die bestehende Eingabe (Deutsch) bleibt in ihrer ursprünglichen Spalte
 * die Basis. Diese Tabelle speichert nur optionale Overrides für weitere Sprachen --
 * fehlt ein Override, wird automatisch auf den Basiswert zurückgefallen. Dadurch bleiben
 * bestehende Datensätze beim Einführen von Mehrsprachigkeit unverändert funktionsfähig.
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sodastma_Translation {

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'sodastma_translations';
	}

	/**
	 * Liefert die Übersetzung für $locale, sonst $fallback -- den Basiswert, den der Betreiber
	 * in der Sprache seiner Website gepflegt hat.
	 *
	 * Für die Website-Sprache selbst gibt es naturgemäß keinen Override: Dort ist der Basiswert
	 * bereits die richtige Fassung, die Abfrage entfällt.
	 *
	 * @return string
	 */
	public static function get( $object_type, $object_id, $field, $locale, $fallback = '' ) {
		global $wpdb;

		if ( empty( $locale ) || Sodastma_I18n::base_locale() === $locale ) {
			return $fallback;
		}

		$table = self::table();
		$value = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT value FROM {$table}
				WHERE object_type = %s AND object_id = %d AND field = %s AND locale = %s",
				$object_type,
				$object_id,
				$field,
				$locale
			)
		);

		return ( null !== $value && '' !== $value ) ? $value : $fallback;
	}

	/**
	 * Speichert einen Override. Ein leerer Wert löscht einen vorhandenen Override wieder
	 * (dann greift beim Lesen automatisch der deutsche Basiswert).
	 */
	public static function save( $object_type, $object_id, $field, $locale, $value ) {
		global $wpdb;
		$value = trim( (string) $value );
		$table = self::table();

		if ( '' === $value ) {
			$wpdb->delete(
				$table,
				array(
					'object_type' => $object_type,
					'object_id'   => $object_id,
					'field'       => $field,
					'locale'      => $locale,
				)
			);
			return;
		}

		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (object_type, object_id, field, locale, value)
				VALUES (%s, %d, %s, %s, %s)
				ON DUPLICATE KEY UPDATE value = VALUES(value)",
				$object_type,
				$object_id,
				$field,
				$locale,
				$value
			)
		);
	}

	/**
	 * Holt alle Overrides eines Objekts als [ field => [ locale => value ] ] -- praktisch
	 * zum Vorbefüllen von Admin-Editoren mit mehreren übersetzbaren Feldern.
	 */
	public static function get_all_for( $object_type, $object_id ) {
		global $wpdb;
		$table = self::table();
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT field, locale, value FROM {$table} WHERE object_type = %s AND object_id = %d",
				$object_type,
				$object_id
			)
		);

		$result = array();
		foreach ( $rows as $row ) {
			$result[ $row->field ][ $row->locale ] = $row->value;
		}
		return $result;
	}

	public static function delete_all_for( $object_type, $object_id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'object_type' => $object_type, 'object_id' => $object_id ) );
	}
}
