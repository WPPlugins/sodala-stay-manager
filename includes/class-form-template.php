<?php
/**
 * Formular-Template Engine für das Sodala-Stay-Manager-Buchungsformular.
 * Ermöglicht flexible Konfiguration über Shortcodes und HTML im Admin
 * mit Standard-Vorlage, Tag-Katalog, Validierung und Sicherheits-Fallback.
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sodastma_Form_Template {

	const OPTION_KEY = 'sodastma_form_template';

	/**
	 * Liefert die Standard-Vorlage (2-spaltig, vollständig, semantisch).
	 */
	public static function get_default_template() {
		return trim(
			'[section title="Preisübersicht"]

[price]

[section title="Deine Buchungsdaten"]

[row]
  [col][arrival][/col]
  [col][departure][/col]
[/row]

[row]
  [col][adults][/col]
  [col][children][/col]
[/row]

[custom_fields]

[section title="Persönliche Informationen"]

[row]
  [col][name][/col]
  [col][email][/col]
[/row]

[row]
  [col span="2"][street][/col]
[/row]

[row]
  [col][zip][/col]
  [col][city][/col]
[/row]

[row]
  [col][country][/col]
[/row]

[row]
  [col span="2"][message][/col]
[/row]

<div class="form-actions">
  [submit]
</div>'
		);
	}

	/**
	 * Liefert das aktuell aktive Template. Falls leer oder nicht gesetzt, Standard-Vorlage.
	 * Filtert den Inhalt über eine HTML-Allowlist (wp_kses), um unzulässige Skripte zu entfernen.
	 */
	public static function get_active_template() {
		$template = get_option( self::OPTION_KEY, '' );
		if ( empty( trim( (string) $template ) ) ) {
			return self::get_default_template();
		}
		return self::filter_template( $template );
	}

	/**
	 * Filtert ein Formular-Template mit einer sicheren HTML-Allowlist (wp_kses).
	 * Erlaubt Standard-Formular- und Layout-Tags sowie zugehörige Attribute,
	 * verhindert jedoch Cross-Site-Scripting (XSS), Inline-Skripte und bösartige Attribute.
	 *
	 * @param string $template Rohes Template mit HTML und Shortcodes.
	 * @return string Bereinigtes Template.
	 */
	public static function filter_template( $template ) {
		if ( empty( $template ) || ! is_string( $template ) ) {
			return '';
		}

		$allowed = wp_kses_allowed_html( 'post' );

		$custom_form_tags = array(
			'div'      => array(
				'class' => true,
				'id'    => true,
				'style' => true,
				'role'  => true,
			),
			'span'     => array(
				'class' => true,
				'id'    => true,
				'style' => true,
				'title' => true,
			),
			'p'        => array(
				'class' => true,
				'id'    => true,
				'style' => true,
			),
			'label'    => array(
				'class' => true,
				'id'    => true,
				'for'   => true,
				'style' => true,
			),
			'input'    => array(
				'class'       => true,
				'id'          => true,
				'type'        => true,
				'name'        => true,
				'value'       => true,
				'placeholder' => true,
				'checked'     => true,
				'disabled'    => true,
				'readonly'    => true,
				'required'    => true,
				'style'       => true,
			),
			'button'   => array(
				'class'    => true,
				'id'       => true,
				'type'     => true,
				'name'     => true,
				'value'    => true,
				'disabled' => true,
				'style'    => true,
			),
			'select'   => array(
				'class'    => true,
				'id'       => true,
				'name'     => true,
				'disabled' => true,
				'required' => true,
				'style'    => true,
			),
			'option'   => array(
				'value'    => true,
				'selected' => true,
				'disabled' => true,
			),
			'textarea' => array(
				'class'       => true,
				'id'          => true,
				'name'        => true,
				'rows'        => true,
				'cols'        => true,
				'placeholder' => true,
				'disabled'    => true,
				'readonly'    => true,
				'required'    => true,
				'style'       => true,
			),
			'section'  => array(
				'class' => true,
				'id'    => true,
				'style' => true,
				'title' => true,
			),
			'fieldset' => array(
				'class' => true,
				'id'    => true,
				'style' => true,
			),
			'legend'   => array(
				'class' => true,
				'id'    => true,
				'style' => true,
			),
			'small'    => array(
				'class' => true,
				'id'    => true,
				'style' => true,
			),
		);

		foreach ( $custom_form_tags as $tag => $attrs ) {
			if ( ! isset( $allowed[ $tag ] ) ) {
				$allowed[ $tag ] = array();
			}
			$allowed[ $tag ] = array_merge( $allowed[ $tag ], $attrs );
		}

		return wp_kses( $template, $allowed );
	}

	/**
	 * Liefert Metadaten aller verfügbaren Tags für den Admin-Katalog und die Pflichtfeld-/Preisübersicht.
	 */
	public static function get_tag_definitions() {
		$custom_fields = class_exists( 'Sodastma_Custom_Field' ) ? Sodastma_Custom_Field::all() : array();

		$tags = array(
			'dates' => array(
				'title' => __( 'Datums- & Zeitfelder', 'sodala-stay-manager' ),
				'items' => array(
					array(
						'tag'           => '[arrival]',
						'aliases'       => array( '[date-from]' ),
						'label'         => __( 'Anreise', 'sodala-stay-manager' ),
						'desc'          => __( 'Kalenderauswahl für Anreisetag inkl. Display- & Hidden-Input.', 'sodala-stay-manager' ),
						'is_required'   => true,
						'affects_price' => true,
						'price_desc'    => __( 'Bestimmt die Nächtezahl und den Basispreis', 'sodala-stay-manager' ),
					),
					array(
						'tag'           => '[departure]',
						'aliases'       => array( '[date-to]' ),
						'label'         => __( 'Abreise', 'sodala-stay-manager' ),
						'desc'          => __( 'Kalenderauswahl für Abreisetag inkl. Display- & Hidden-Input.', 'sodala-stay-manager' ),
						'is_required'   => true,
						'affects_price' => true,
						'price_desc'    => __( 'Bestimmt die Nächtezahl und Mindestaufenthalt', 'sodala-stay-manager' ),
					),
					array(
						'tag'           => '[arrival_time]',
						'aliases'       => array( '[date-from-hour]' ),
						'label'         => __( 'Ankunftszeit', 'sodala-stay-manager' ),
						'desc'          => __( 'Uhrzeit-Eingabefeld (Standardzeit aus Einstellungen).', 'sodala-stay-manager' ),
						'is_required'   => false,
						'affects_price' => false,
						'price_desc'    => __( 'Keine Auswirkung auf Preis oder Nächtezählung', 'sodala-stay-manager' ),
					),
					array(
						'tag'           => '[departure_time]',
						'aliases'       => array( '[date-to-hour]' ),
						'label'         => __( 'Abreisezeit', 'sodala-stay-manager' ),
						'desc'          => __( 'Uhrzeit-Eingabefeld (Standardzeit aus Einstellungen).', 'sodala-stay-manager' ),
						'is_required'   => false,
						'affects_price' => false,
						'price_desc'    => __( 'Keine Auswirkung auf Preis oder Nächtezählung', 'sodala-stay-manager' ),
					),
				),
			),
			'guests' => array(
				'title' => __( 'Personen & Belegung', 'sodala-stay-manager' ),
				'items' => array(
					array(
						'tag'           => '[adults]',
						'aliases'       => array( '[adults 1 3]', '[persons]' ),
						'label'         => __( 'Erwachsene', 'sodala-stay-manager' ),
						'desc'          => __( 'Auswahlfeld 1 bis 10 Erwachsene.', 'sodala-stay-manager' ),
						'is_required'   => true,
						'affects_price' => true,
						'price_desc'    => __( 'Löst Preisregeln pro Person / Zusatzperson aus', 'sodala-stay-manager' ),
					),
					array(
						'tag'           => '[children]',
						'aliases'       => array( '[children 0 2]', '[childs]' ),
						'label'         => __( 'Kinder', 'sodala-stay-manager' ),
						'desc'          => __( 'Auswahlfeld 0 bis 6 Kinder.', 'sodala-stay-manager' ),
						'is_required'   => false,
						'affects_price' => true,
						'price_desc'    => __( 'Berechnet Kinderpreise der Ressource', 'sodala-stay-manager' ),
					),
				),
			),
			'personal' => array(
				'title' => __( 'Persönliche Gastdaten', 'sodala-stay-manager' ),
				'items' => array(
					array(
						'tag'           => '[name]',
						'aliases'       => array( '[thename]' ),
						'label'         => __( 'Name des Gasts', 'sodala-stay-manager' ),
						'desc'          => __( 'Vollständiger Name des Hauptgasts.', 'sodala-stay-manager' ),
						'is_required'   => true,
						'affects_price' => false,
						'price_desc'    => __( 'Keine Preiswirkung', 'sodala-stay-manager' ),
					),
					array(
						'tag'           => '[email]',
						'aliases'       => array(),
						'label'         => __( 'E-Mail-Adresse', 'sodala-stay-manager' ),
						'desc'          => __( 'E-Mail-Adresse für Buchungsbestätigung.', 'sodala-stay-manager' ),
						'is_required'   => true,
						'affects_price' => false,
						'price_desc'    => __( 'Keine Preiswirkung', 'sodala-stay-manager' ),
					),
					array(
						'tag'           => '[street]',
						'aliases'       => array( '[address]' ),
						'label'         => __( 'Straße und Hausnummer', 'sodala-stay-manager' ),
						'desc'          => __( 'Anschrift des Gasts für Meldewesen/Rechnung.', 'sodala-stay-manager' ),
						'is_required'   => false,
						'affects_price' => false,
						'price_desc'    => __( 'Keine Preiswirkung', 'sodala-stay-manager' ),
					),
					array(
						'tag'           => '[zip]',
						'aliases'       => array( '[postcode]' ),
						'label'         => __( 'Postleitzahl', 'sodala-stay-manager' ),
						'desc'          => __( 'PLZ des Wohnorts.', 'sodala-stay-manager' ),
						'is_required'   => false,
						'affects_price' => false,
						'price_desc'    => __( 'Keine Preiswirkung', 'sodala-stay-manager' ),
					),
					array(
						'tag'           => '[city]',
						'aliases'       => array(),
						'label'         => __( 'Stadt / Ort', 'sodala-stay-manager' ),
						'desc'          => __( 'Wohnort des Gasts.', 'sodala-stay-manager' ),
						'is_required'   => false,
						'affects_price' => false,
						'price_desc'    => __( 'Keine Preiswirkung', 'sodala-stay-manager' ),
					),
					array(
						'tag'           => '[country]',
						'aliases'       => array(),
						'label'         => __( 'Land', 'sodala-stay-manager' ),
						'desc'          => __( 'Länderauswahl (Deutschland, Österreich, Schweiz usw.).', 'sodala-stay-manager' ),
						'is_required'   => false,
						'affects_price' => false,
						'price_desc'    => __( 'Keine Preiswirkung', 'sodala-stay-manager' ),
					),
					array(
						'tag'           => '[message]',
						'aliases'       => array(),
						'label'         => __( 'Nachricht / Anmerkungen', 'sodala-stay-manager' ),
						'desc'          => __( 'Mehrzeiliges Textfeld für Notizen und Ankunftszeiten.', 'sodala-stay-manager' ),
						'is_required'   => false,
						'affects_price' => false,
						'price_desc'    => __( 'Keine Preiswirkung', 'sodala-stay-manager' ),
					),
				),
			),
			'custom' => array(
				'title' => __( 'Benutzerdefinierte Felder', 'sodala-stay-manager' ),
				'items' => array(
					array(
						'tag'           => '[custom_fields]',
						'aliases'       => array(),
						'label'         => __( 'Alle benutzerdefinierten Felder', 'sodala-stay-manager' ),
						'desc'          => __( 'Fügt automatisch alle aktiven benutzerdefinierten Felder ein.', 'sodala-stay-manager' ),
						'is_required'   => false,
						'affects_price' => true,
						'price_desc'    => __( 'Rechnet konfigurierte Aufschläge der Merkmale ein', 'sodala-stay-manager' ),
					),
				),
			),
			'layout' => array(
				'title' => __( 'Layout & Spezialelemente', 'sodala-stay-manager' ),
				'items' => array(
					array(
						'tag'           => '[price]',
						'aliases'       => array( '[show_price]', '[price details="0"]' ),
						'label'         => __( 'Live-Preis Anzeige', 'sodala-stay-manager' ),
						'desc'          => __( 'Sticky Kopfzeile mit Gesamtpreis, Nächtezahl und aufgeschlüsselter Preisliste (Grundpreis, Kurtaxe, Zuschläge, Rabatte ...). Mit details="0" erscheint statt der Liste ein "Details"-Link, der dieselbe Aufschlüsselung in einem Overlay zeigt.', 'sodala-stay-manager' ),
						'is_required'   => false,
						'affects_price' => false,
						'price_desc'    => __( 'Zeigt die Live-Berechnung inkl. Einzelposten an', 'sodala-stay-manager' ),
					),
					array(
						'tag'           => '[submit]',
						'aliases'       => array( '[submit label="Jetzt anfragen"]' ),
						'label'         => __( 'Absende-Button', 'sodala-stay-manager' ),
						'desc'          => __( 'Primary Button zum verbindlichen Absenden der Anfrage.', 'sodala-stay-manager' ),
						'is_required'   => true,
						'affects_price' => false,
						'price_desc'    => __( 'Keine Preiswirkung', 'sodala-stay-manager' ),
					),
					array(
						'tag'           => '[section title="Persönliche Informationen"]',
						'aliases'       => array(),
						'label'         => __( 'Abschnittsüberschrift', 'sodala-stay-manager' ),
						'desc'          => __( 'Horizontale Trennlinie mit Abschnittstitel.', 'sodala-stay-manager' ),
						'is_required'   => false,
						'affects_price' => false,
						'price_desc'    => __( 'Strukturiert das Formular visuell', 'sodala-stay-manager' ),
					),
					array(
						'tag'           => '[row]...[/row]',
						'aliases'       => array(),
						'label'         => __( '2-Spalten Zeile', 'sodala-stay-manager' ),
						'desc'          => __( 'Grid-Container für 2 nebeneinanderliegende Spalten.', 'sodala-stay-manager' ),
						'is_required'   => false,
						'affects_price' => false,
						'price_desc'    => __( 'Layout-Element', 'sodala-stay-manager' ),
					),
					array(
						'tag'           => '[col]...[/col]',
						'aliases'       => array( '[col span="2"]' ),
						'label'         => __( 'Spalte', 'sodala-stay-manager' ),
						'desc'          => __( 'Einzelne Spalte (Standard 50% Breite, oder span="2" für volle Breite).', 'sodala-stay-manager' ),
						'is_required'   => false,
						'affects_price' => false,
						'price_desc'    => __( 'Layout-Element', 'sodala-stay-manager' ),
					),
				),
			),
		);

		// Dynamische Custom Fields hinzufügen
		foreach ( $custom_fields as $cf ) {
			$price_addon = (float) $cf->price_addon;
			$price_desc  = $price_addon > 0
				? sprintf(
					/* translators: %s: Formatierter Aufschlagbetrag */
					__( '+%s Aufschlag je Buchung', 'sodala-stay-manager' ),
					number_format_i18n( $price_addon, 2 ) . ' €'
				)
				: __( 'Kein Preisaufschlag', 'sodala-stay-manager' );

			$tags['custom']['items'][] = array(
				'tag'           => '[custom id="' . $cf->id . '"]',
				'aliases'       => array(),
				'label'         => $cf->label,
				/* translators: 1: Feldname, 2: Feldtyp */
				'desc'          => sprintf( __( 'Feld "%1$s" (Typ: %2$s).', 'sodala-stay-manager' ), $cf->label, $cf->field_type ),
				'is_required'   => (bool) $cf->required,
				'affects_price' => $price_addon > 0,
				'price_desc'    => $price_desc,
			);
		}

		return $tags;
	}

	/**
	 * Prüft ein Template auf Vollständigkeit, Pflichtfelder und Syntax.
	 */
	public static function validate_template( $template ) {
		$template = (string) $template;
		$errors   = array();
		$warnings = array();

		// 1. Pflichtfelder prüfen
		$has_arrival = (bool) preg_match( '/\[(arrival|date-from)\b/i', $template );
		if ( ! $has_arrival ) {
			$errors[] = __( 'Anreise-Feld ([arrival]) fehlt im Formular.', 'sodala-stay-manager' );
		}

		$has_departure = (bool) preg_match( '/\[(departure|date-to)\b/i', $template );
		if ( ! $has_departure ) {
			$errors[] = __( 'Abreise-Feld ([departure]) fehlt im Formular.', 'sodala-stay-manager' );
		}

		$has_name = (bool) preg_match( '/\[(name|thename)\b/i', $template ) || strpos( $template, 'name="guest_name"' ) !== false;
		if ( ! $has_name ) {
			$errors[] = __( 'Name-Feld ([name]) fehlt im Formular.', 'sodala-stay-manager' );
		}

		$has_email = (bool) preg_match( '/\[email\b/i', $template ) || strpos( $template, 'name="guest_email"' ) !== false;
		if ( ! $has_email ) {
			$errors[] = __( 'E-Mail-Feld ([email]) fehlt im Formular.', 'sodala-stay-manager' );
		}

		$has_submit = (bool) preg_match( '/\[submit\b/i', $template ) || strpos( $template, 'type="submit"' ) !== false;
		if ( ! $has_submit ) {
			$errors[] = __( 'Absende-Button ([submit]) fehlt im Formular.', 'sodala-stay-manager' );
		}

		// 2. Empfohlene Felder
		$has_price = (bool) preg_match( '/\[(price|show_price)\b/i', $template );
		if ( ! $has_price ) {
			$warnings[] = __( 'Live-Preisanzeige ([price]) ist nicht eingebunden.', 'sodala-stay-manager' );
		}

		$has_adults = (bool) preg_match( '/\[(adults|persons)\b/i', $template );
		if ( ! $has_adults ) {
			$warnings[] = __( 'Erwachsenen-Auswahl ([adults]) fehlt im Formular.', 'sodala-stay-manager' );
		}

		// 3. Tag-Ausgleich prüfen
		$rows_open  = substr_count( $template, '[row]' );
		$rows_close = substr_count( $template, '[/row]' );
		if ( $rows_open !== $rows_close ) {
			/* translators: 1: Anzahl geöffneter Zeilen, 2: Anzahl geschlossener Zeilen */
			$errors[] = sprintf( __( 'Ungleiche Anzahl von [row] (%1$d) und [/row] (%2$d).', 'sodala-stay-manager' ), $rows_open, $rows_close );
		}

		$cols_open  = preg_match_all( '/\[col\b[^\]]*\]/i', $template, $m );
		$cols_close = substr_count( $template, '[/col]' );
		if ( $cols_open !== $cols_close ) {
			/* translators: 1: Anzahl geöffneter Spalten, 2: Anzahl geschlossener Spalten */
			$errors[] = sprintf( __( 'Ungleiche Anzahl von [col] (%1$d) und [/col] (%2$d).', 'sodala-stay-manager' ), $cols_open, $cols_close );
		}

		$divs_open  = substr_count( $template, '<div' );
		$divs_close = substr_count( $template, '</div>' );
		if ( $divs_open !== $divs_close ) {
			/* translators: 1: Anzahl geöffneter divs, 2: Anzahl geschlossener divs */
			$warnings[] = sprintf( __( 'Mögliches ungeschlossenes HTML-div: %1$d geöffnet, %2$d geschlossen.', 'sodala-stay-manager' ), $divs_open, $divs_close );
		}

		return array(
			'valid'         => empty( $errors ),
			'errors'        => $errors,
			'warnings'      => $warnings,
			'has_arrival'   => $has_arrival,
			'has_departure' => $has_departure,
			'has_name'      => $has_name,
			'has_email'     => $has_email,
			'has_submit'    => $has_submit,
			'has_price'     => $has_price,
			'has_adults'    => $has_adults,
		);
	}

	/**
	 * Rendert das Formular. $resources ist ein Array von Ressourcen-Objekten (mindestens eins) --
	 * bei genau einem Eintrag identisch zum bisherigen Verhalten (keine Umschalter-UI). Bei mehreren
	 * Einträgen zeigt die Seite je nach $layout ('tabs'|'side-by-side') einen Ressourcen-Umschalter
	 * mit einem aktiven Kalender oder alle Kalender gleichzeitig nebeneinander -- siehe README.md
	 * "Mehrere Ressourcen auf einer Reservierungsseite". Das übrige Formular (Name, Adresse, Custom
	 * Fields, Nachricht, Absenden) ist ressourcenunabhängig und bleibt in jedem Fall ein einziges,
	 * gemeinsames Formular; nur der Kalenderbereich und die Preis-/Kapazitäts-Constraints wechseln
	 * mit der jeweils aktiven Ressource (siehe booking-form.js, switchActiveResource()).
	 */
	public static function render( $resources, $theme = 'light', $layout = 'tabs', $show_description = false, $show_price = true, $months = null, $width = null, $legend = null ) {
		$resource = $resources[0];
		$template = self::filter_template( self::get_active_template() );
		$locale   = get_locale();

		if ( ! $show_price ) {
			$template = preg_replace( '/\[section\s+title="(?:Preisübersicht|Price Overview)"[^\]]*\]/i', '', $template );
		}

		$show_arrival_time   = '1' === get_option( 'sodastma_show_arrival_time', '' );
		$show_departure_time = '1' === get_option( 'sodastma_show_departure_time', '' );
		$checkin_time        = get_option( 'sodastma_checkin_time', '15:00' ) ?: '15:00';
		$checkout_time       = get_option( 'sodastma_checkout_time', '11:00' ) ?: '11:00';

		// 1. Container-Tags ersetzen: [row]...[/row] und [col]...[/col]
		$html = preg_replace_callback( '/\[row\](.*?)\[\/row\]/is', function ( $m ) {
			return '<div class="sodastma-form-row">' . $m[1] . '</div>';
		}, $template );

		$html = preg_replace_callback( '/\[col(?:\s+span="([^"]+)")?\](.*?)\[\/col\]/is', function ( $m ) {
			$span_class = ! empty( $m[1] ) && '2' === $m[1] ? ' span-2' : '';
			return '<div class="sodastma-form-col' . $span_class . '">' . $m[2] . '</div>';
		}, $html );

		// 2. Preis-Header: [price] oder [show_price ...], optional details="0" um die inline
		// aufgeschlüsselte Preisliste (Grundpreis, Kurtaxe, Zuschläge, Rabatte, ...) auszublenden --
		// Standard ist eingeschaltet. Ausgeschaltet erscheint stattdessen ein kleiner "Details"-Link,
		// der dieselbe Aufschlüsselung in einem Overlay zeigt (siehe booking-form.js).
		// Bei $show_price = false wird der Preis und die Aufschlüsselung komplett entfernt.
		if ( ! $show_price ) {
			$html = preg_replace( '/\[(?:price|show_price)\b[^\]]*\]/i', '', $html );
		} else {
			$html = preg_replace_callback(
				'/\[(?:price|show_price)\b([^\]]*)\]/i',
				function ( $m ) {
					$show_details = ! (bool) preg_match( '/\bdetails\s*=\s*"0"/i', $m[1] );

					$header  = '<p class="sodastma-price-header display-md">';
					$header .= '<span class="amount" data-field="total-price">0,00&nbsp;€</span>';
					$header .= '<span class="caption" data-field="nights-label"></span>';
					if ( ! $show_details ) {
						$header .= '<button type="button" class="sodastma-price-details-link" data-field="price-details-link" style="display:none;">' . esc_html__( 'Details', 'sodala-stay-manager' ) . '</button>';
					}
					$header .= '</p>';

					if ( $show_details ) {
						return $header . '<div class="sodastma-price-breakdown" data-field="price-breakdown"></div>';
					}

					return $header . '<div class="sodastma-price-modal" data-field="price-modal" hidden>
						<div class="sodastma-price-modal-backdrop" data-field="price-modal-backdrop"></div>
						<div class="sodastma-price-modal-dialog" role="dialog" aria-modal="true" aria-label="' . esc_attr__( 'Preisdetails', 'sodala-stay-manager' ) . '">
							<div class="sodastma-price-modal-header">
								<span class="body-strong">' . esc_html__( 'Preisdetails', 'sodala-stay-manager' ) . '</span>
								<button type="button" class="sodastma-price-modal-close" data-field="price-modal-close" aria-label="' . esc_attr__( 'Schließen', 'sodala-stay-manager' ) . '">&times;</button>
							</div>
							<div class="sodastma-price-breakdown" data-field="price-breakdown"></div>
						</div>
					</div>';
				},
				$html
			);
		}

		// 3. Anreise: [arrival] oder [date-from ...]
		$arrival_html = '<div class="field">
			<label>' . esc_html__( 'Anreise', 'sodala-stay-manager' ) . ' <span class="req">*</span></label>
			<div class="input-wrap sodastma-date-field">
				<input type="text" name="arrival_display" data-field="arrival-display" inputmode="numeric" autocomplete="off" placeholder="' . esc_attr__( 'TT.MM.JJJJ oder im Kalender wählen', 'sodala-stay-manager' ) . '" />
				<input type="hidden" name="arrival" data-field="arrival" />
				<div class="sodastma-date-stepper">
					<button type="button" class="sodastma-date-step" data-step="1" data-target="arrival" aria-label="' . esc_attr__( 'Anreise einen Tag später', 'sodala-stay-manager' ) . '">&#9650;</button>
					<button type="button" class="sodastma-date-step" data-step="-1" data-target="arrival" aria-label="' . esc_attr__( 'Anreise einen Tag früher', 'sodala-stay-manager' ) . '">&#9660;</button>
				</div>
			</div>
		</div>';
		$html = preg_replace( '/\[(arrival|date-from\b[^\]]*)\]/i', $arrival_html, $html );

		// 4. Abreise: [departure] oder [date-to ...]
		$departure_html = '<div class="field">
			<label>' . esc_html__( 'Abreise', 'sodala-stay-manager' ) . ' <span class="req">*</span></label>
			<div class="input-wrap sodastma-date-field">
				<input type="text" name="departure_display" data-field="departure-display" inputmode="numeric" autocomplete="off" placeholder="' . esc_attr__( 'TT.MM.JJJJ oder im Kalender wählen', 'sodala-stay-manager' ) . '" />
				<input type="hidden" name="departure" data-field="departure" />
				<div class="sodastma-date-stepper">
					<button type="button" class="sodastma-date-step" data-step="1" data-target="departure" aria-label="' . esc_attr__( 'Abreise einen Tag später', 'sodala-stay-manager' ) . '">&#9650;</button>
					<button type="button" class="sodastma-date-step" data-step="-1" data-target="departure" aria-label="' . esc_attr__( 'Abreise einen Tag früher', 'sodala-stay-manager' ) . '">&#9660;</button>
				</div>
			</div>
		</div>';
		$html = preg_replace( '/\[(departure|date-to\b[^\]]*)\]/i', $departure_html, $html );

		// 5. Ankunfts-/Abreisezeit
		$arrival_time_html = '<div class="field">
			<label>' . esc_html__( 'Ankunftszeit', 'sodala-stay-manager' ) . '</label>
			<div class="input-wrap"><input type="time" name="arrival_time" value="' . esc_attr( $checkin_time ) . '" /></div>
		</div>';
		$departure_time_html = '<div class="field">
			<label>' . esc_html__( 'Abreisezeit', 'sodala-stay-manager' ) . '</label>
			<div class="input-wrap"><input type="time" name="departure_time" value="' . esc_attr( $checkout_time ) . '" /></div>
		</div>';

		$html = preg_replace( '/\[(arrival_time|date-from-hour\b[^\]]*)\]/i', $arrival_time_html, $html );
		$html = preg_replace( '/\[(departure_time|date-to-hour\b[^\]]*)\]/i', $departure_time_html, $html );
		$html = preg_replace( '/\[(date-from-min|date-to-min)\b[^\]]*\]/i', '', $html );

		// 6. Erwachsene: [adults]
		ob_start();
		?>
		<div class="field">
			<label><?php esc_html_e( 'Erwachsene', 'sodala-stay-manager' ); ?> <span class="req">*</span></label>
			<select name="adults" data-field="adults">
				<?php for ( $i = 1; $i <= 10; $i++ ) : ?>
					<option value="<?php echo esc_attr( $i ); ?>"><?php echo esc_html( $i ); ?></option>
				<?php endfor; ?>
			</select>
		</div>
		<?php
		$adults_html = ob_get_clean();
		$html        = preg_replace( '/\[(adults\b[^\]]*|persons\b[^\]]*)\]/i', $adults_html, $html );

		// 7. Kinder: [children]
		ob_start();
		?>
		<div class="field">
			<label><?php esc_html_e( 'Kinder', 'sodala-stay-manager' ); ?></label>
			<select name="children" data-field="children">
				<?php for ( $i = 0; $i <= 6; $i++ ) : ?>
					<option value="<?php echo esc_attr( $i ); ?>"><?php echo esc_html( $i ); ?></option>
				<?php endfor; ?>
			</select>
		</div>
		<?php
		$children_html = ob_get_clean();
		$html          = preg_replace( '/\[(children\b[^\]]*|childs\b[^\]]*)\]/i', $children_html, $html );

		// 8. Gastdaten
		$name_html = '<div class="field">
			<label>' . esc_html__( 'Name', 'sodala-stay-manager' ) . ' <span class="req">*</span></label>
			<div class="input-wrap"><input type="text" name="guest_name" required /></div>
		</div>';
		$html = preg_replace( '/\[(name|thename)\b[^\]]*\]/i', $name_html, $html );

		$email_html = '<div class="field">
			<label>' . esc_html__( 'E-Mail', 'sodala-stay-manager' ) . ' <span class="req">*</span></label>
			<div class="input-wrap"><input type="email" name="guest_email" required /></div>
		</div>';
		$html = preg_replace( '/\[email\b[^\]]*\]/i', $email_html, $html );

		$street_html = '<div class="field">
			<label>' . esc_html__( 'Straße und Hausnummer', 'sodala-stay-manager' ) . '</label>
			<div class="input-wrap"><input type="text" name="guest_street" /></div>
		</div>';
		$html = preg_replace( '/\[(street|address)\b[^\]]*\]/i', $street_html, $html );

		$zip_html = '<div class="field">
			<label>' . esc_html__( 'Postleitzahl', 'sodala-stay-manager' ) . '</label>
			<div class="input-wrap"><input type="text" name="guest_zip" /></div>
		</div>';
		$html = preg_replace( '/\[(zip|postcode)\b[^\]]*\]/i', $zip_html, $html );

		$city_html = '<div class="field">
			<label>' . esc_html__( 'Stadt', 'sodala-stay-manager' ) . '</label>
			<div class="input-wrap"><input type="text" name="guest_city" /></div>
		</div>';
		$html = preg_replace( '/\[city\b[^\]]*\]/i', $city_html, $html );

		$country_html = '<div class="field">
			<label>' . esc_html__( 'Land', 'sodala-stay-manager' ) . '</label>
			<div class="input-wrap">
				<input type="text" name="guest_country" value="DE" maxlength="2" list="sodastma-country-list" placeholder="' . esc_attr__( 'z. B. DE', 'sodala-stay-manager' ) . '" autocomplete="country" style="text-transform:uppercase;" />
				<datalist id="sodastma-country-list">
					<option value="DE">' . esc_html__( 'Deutschland', 'sodala-stay-manager' ) . '</option>
					<option value="AT">' . esc_html__( 'Österreich', 'sodala-stay-manager' ) . '</option>
					<option value="CH">' . esc_html__( 'Schweiz', 'sodala-stay-manager' ) . '</option>
					<option value="NL">' . esc_html__( 'Niederlande', 'sodala-stay-manager' ) . '</option>
					<option value="IT">' . esc_html__( 'Italien', 'sodala-stay-manager' ) . '</option>
					<option value="FR">' . esc_html__( 'Frankreich', 'sodala-stay-manager' ) . '</option>
					<option value="GB">' . esc_html__( 'Großbritannien', 'sodala-stay-manager' ) . '</option>
					<option value="BE">' . esc_html__( 'Belgien', 'sodala-stay-manager' ) . '</option>
					<option value="LU">' . esc_html__( 'Luxemburg', 'sodala-stay-manager' ) . '</option>
					<option value="DK">' . esc_html__( 'Dänemark', 'sodala-stay-manager' ) . '</option>
				</datalist>
			</div>
		</div>';
		$html = preg_replace( '/\[country\b[^\]]*\]/i', $country_html, $html );

		$message_html = '<div class="field">
			<label>' . esc_html__( 'Nachricht / Anmerkungen', 'sodala-stay-manager' ) . '</label>
			<div class="input-wrap">
				<textarea name="guest_message" rows="3" placeholder="' . esc_attr__( 'Was wir sonst noch wissen dürfen oder sollen (z. B. grobe Ankunftszeit)', 'sodala-stay-manager' ) . '"></textarea>
			</div>
		</div>';
		$html = preg_replace( '/\[message\b[^\]]*\]/i', $message_html, $html );

		// 9. Custom Fields: Einzeln per [custom id="X"] oder gesammelt per [custom_fields]
		$html = preg_replace_callback( '/\[custom\s+id="(\d+)"[^\]]*\]/i', function ( $m ) use ( $locale ) {
			$field_id = (int) $m[1];
			$field    = Sodastma_Custom_Field::find( $field_id );
			if ( ! $field ) {
				return '';
			}
			return self::render_single_custom_field( $field, $locale );
		}, $html );

		// [custom_fields] Sammel-Tag
		$all_custom_html = '';
		if ( strpos( $html, '[custom_fields]' ) !== false ) {
			foreach ( Sodastma_Custom_Field::all() as $cf ) {
				$all_custom_html .= self::render_single_custom_field( $cf, $locale );
			}
			$html = str_replace( '[custom_fields]', $all_custom_html, $html );
		}

		// 10. Abschnittsüberschrift: [section title="..."]
		$html = preg_replace_callback( '/\[section\s+title="([^"]+)"\]/i', function ( $m ) {
			$title = $m[1];
			if ( 'Persönliche Informationen' === $title ) {
				$title = __( 'Persönliche Informationen', 'sodala-stay-manager' );
			} elseif ( 'Deine Buchungsdaten' === $title ) {
				$title = __( 'Deine Buchungsdaten', 'sodala-stay-manager' );
			} elseif ( 'Preisübersicht' === $title ) {
				$title = __( 'Preisübersicht', 'sodala-stay-manager' );
			}
			return '<div class="sodastma-form-section"><p class="section-title">' . esc_html( $title ) . '</p></div>';
		}, $html );

		// 11. Submit Button: [submit label="..."] oder [submit ...]
		$html = preg_replace_callback( '/\[submit(?:\s+label="([^"]+)"|\s+([^\]]+))?\]/i', function ( $m ) {
			if ( ! empty( $m[1] ) ) {
				$label = $m[1];
			} elseif ( ! empty( $m[2] ) ) {
				$label = trim( $m[2] );
			} else {
				$label = __( 'Jetzt anfragen', 'sodala-stay-manager' );
			}
			if ( 'Jetzt anfragen' === $label ) {
				$label = __( 'Jetzt anfragen', 'sodala-stay-manager' );
			}
			return '<div class="sodastma-submit-wrap">
				<span class="caption sodastma-required-note"><span class="req">*</span> ' . esc_html__( 'Pflichtfelder', 'sodala-stay-manager' ) . '</span>
				<button type="submit" class="btn btn-primary body-strong">' . esc_html( $label ) . '</button>
			</div>';
		}, $html );

		// 12. Unbekannte oder veraltete Tags bereinigen ([hidden ...], [resources] etc.)
		$html = preg_replace( '/\[hidden\b[^\]]*\]/i', '', $html );
		$html = preg_replace( '/\[resources\b[^\]]*\]/i', '', $html );

		// 13. Sicherheits-Fallbacks: Fehlende essentielle Elemente ergänzen
		$hidden_times = '';
		if ( strpos( $html, 'name="arrival_time"' ) === false ) {
			if ( $show_arrival_time ) {
				$hidden_times .= $arrival_time_html;
			} else {
				$hidden_times .= '<input type="hidden" name="arrival_time" value="' . esc_attr( $checkin_time ) . '" />';
			}
		}
		if ( strpos( $html, 'name="departure_time"' ) === false ) {
			if ( $show_departure_time ) {
				$hidden_times .= $departure_time_html;
			} else {
				$hidden_times .= '<input type="hidden" name="departure_time" value="' . esc_attr( $checkout_time ) . '" />';
			}
		}

		if ( strpos( $html, 'type="submit"' ) === false ) {
			$html .= '<div class="sodastma-submit-wrap">
				<span class="caption sodastma-required-note"><span class="req">*</span> ' . esc_html__( 'Pflichtfelder', 'sodala-stay-manager' ) . '</span>
				<button type="submit" class="btn btn-primary body-strong">' . esc_html__( 'Jetzt anfragen', 'sodala-stay-manager' ) . '</button>
			</div>';
		}

		// Fehler-Container einfügen falls noch nicht vorhanden -- der Erfolgsfall wird nicht mehr
		// inline im Formular angezeigt, sondern über das Erfolgs-Panel unten (ersetzt Formular+Kalender).
		$status_messages = '<p class="sodastma-form-error caption" style="color:var(--danger); display:none;"></p>';

		// Formular zusammenbauen. Bei mehreren Ressourcen (siehe render()-Docblock) kommt vor dem
		// Kalenderbereich zusätzlich ein Umschalter dazu; das übrige Formular bleibt unverändert.
		$months_count = ! empty( $months ) ? (int) $months : (int) get_option( 'sodastma_calendar_months', 2 );
		$width_val    = ! empty( $width ) ? Sodastma_Shortcodes::sanitize_dimension( $width ) : Sodastma_Shortcodes::get_form_width();
		$multi        = count( $resources ) > 1;

		$is_full_width = ( '100%' === $width_val );
		$output = '<div class="sodastma-booking' . ( $is_full_width ? ' sodastma-width-full' : '' ) . '" data-theme="' . esc_attr( $theme ) . '" data-resource-id="' . esc_attr( $resource->id ) . '"' . ( $multi ? ' data-layout="' . esc_attr( $layout ) . '"' : '' ) . ( ! $show_price ? ' data-show-price="0"' : '' ) . ' data-width="' . esc_attr( $width_val ) . '" style="--sodastma-card-max-width: ' . esc_attr( $width_val ) . '; width: 100%; max-width: 100%;">';

		if ( ! $multi ) {
			$output .= Sodastma_Shortcodes::render_calendar_card( $resource, 'selectable', $months_count, $theme, $width_val, $legend );
		} else {
			$tabs_html      = '';
			$calendars_html = '';
			foreach ( $resources as $i => $res ) {
				$res_title = Sodastma_Translation::get( 'resource', $res->id, 'title', $locale, $res->title );
				$is_active = ( 0 === $i );

				$tabs_html .= '<button type="button" class="tab' . ( $is_active ? ' active' : '' ) . '" data-resource-tab="' . esc_attr( $res->id ) . '">' . esc_html( $res_title ) . '</button>';

				$info_html = $show_description ? self::render_resource_info( $res, $locale ) : '';

				$cal_html = Sodastma_Shortcodes::render_calendar_card( $res, 'selectable', $months_count, $theme, $width_val, $legend );
				$hidden_class = ( 'tabs' === $layout && ! $is_active ) ? ' is-hidden' : '';
				$calendars_html .= '<div class="sodastma-resource-calendar' . $hidden_class . '">' . $info_html . $cal_html . '</div>';
			}

			$output .= '<div class="sodastma-resource-tabs sodastma-tabbar body" role="tablist">' . $tabs_html . '</div>';
			$output .= '<div class="sodastma-resource-calendars' . ( 'side-by-side' === $layout ? ' side-by-side' : '' ) . '">' . $calendars_html . '</div>';
		}

		$output .= '<div class="sodastma-booking-card" data-theme="' . esc_attr( $theme ) . '">';
		$output .= '<form class="sodastma-booking-form sodastma-booking-form body" data-nonce="' . esc_attr( wp_create_nonce( 'sodastma_frontend' ) ) . '" data-min-persons="' . esc_attr( $resource->min_persons ?? 1 ) . '" data-max-persons="' . esc_attr( $resource->max_persons ?? '' ) . '" data-max-adults="' . esc_attr( $resource->max_adults ?? '' ) . '" data-min-nights="' . esc_attr( $resource->min_nights ?? 4 ) . '" data-max-nights="' . esc_attr( $resource->max_nights ?? '' ) . '">';
		$output .= '<input type="hidden" name="resource_id" value="' . esc_attr( $resource->id ) . '" />';
		$output .= $hidden_times;
		$output .= $html;
		$output .= $status_messages;
		$output .= '</form>';
		$output .= '</div>';
		// Erfolgs-Panel ersetzt Kalender + Formular nach dem Absenden (siehe booking-form.js) --
		// bewusst fixer Wrapper-Teil statt Template-Tag, damit Text/Button nicht versehentlich aus
		// dem Admin-Editor entfernt werden können.
		$output .= '<div class="sodastma-booking-success-panel" data-field="booking-success-panel" style="display:none;">
			<p class="body">' . esc_html__( 'Vielen Dank für deine Buchung. Du bekommst sofort eine E-Mail mit den Reservierungsdetails und anschließend eine Bestätigung.', 'sodala-stay-manager' ) . '</p>
			<button type="button" class="btn btn-secondary body-strong" data-field="booking-another-btn">' . esc_html__( 'Noch eine Buchung', 'sodala-stay-manager' ) . '</button>
		</div>';
		$output .= '</div>';

		return $output;
	}

	/**
	 * Rendert Bild + Beschreibung einer Ressource (nur bei mehreren Ressourcen + show_description="1",
	 * siehe render()). Bild ist das native Beitragsbild (keine Übersetzung nötig, dasselbe Foto in
	 * jeder Sprache), Beschreibung fällt ohne Englisch-Override auf den deutschen Beitragsinhalt
	 * zurück -- exakt dasselbe Fallback-Muster wie beim Ressourcentitel (Tab-Beschriftung oben).
	 */
	private static function render_resource_info( $resource, $locale ) {
		$description = Sodastma_Translation::get( 'resource', $resource->id, 'description', $locale, get_post_field( 'post_content', $resource->post_id ) );
		$thumb_id    = get_post_thumbnail_id( $resource->post_id );
		$thumb_url   = $thumb_id ? wp_get_attachment_image_url( $thumb_id, 'medium' ) : '';
		$has_text    = trim( wp_strip_all_tags( $description ) ) !== '';

		if ( ! $thumb_url && ! $has_text ) {
			return '';
		}

		$html = '<div class="sodastma-resource-info">';
		if ( $thumb_url ) {
			$html .= '<img class="sodastma-resource-info-image" src="' . esc_url( $thumb_url ) . '" alt="" />';
		}
		if ( $has_text ) {
			$html .= '<div class="sodastma-resource-info-text body">' . wp_kses_post( $description ) . '</div>';
		}
		$html .= '</div>';

		return $html;
	}

	/**
	 * Rendert ein einzelnes benutzerdefiniertes Feld.
	 */
	private static function render_single_custom_field( $field, $locale ) {
		$field_label = Sodastma_Translation::get( 'custom_field', $field->id, 'label', $locale, $field->label );
		$help_text   = Sodastma_Translation::get( 'custom_field', $field->id, 'help_text', $locale, $field->help_text );
		$price_addon = (float) $field->price_addon;

		$price_badge = '';
		if ( $price_addon > 0 ) {
			$price_badge = ' <span class="sodastma-price-badge caption">(+' . number_format_i18n( $price_addon, 2 ) . '&nbsp;€)</span>';
		}

		ob_start();
		if ( 'checkbox' === $field->field_type ) :
			?>
			<div class="check-row" style="margin-bottom: var(--space-3);">
				<input type="checkbox" id="sodastma-custom-<?php echo esc_attr( $field->id ); ?>" name="custom[<?php echo esc_attr( $field->id ); ?>]" value="1" data-field="custom-price-trigger" />
				<label for="sodastma-custom-<?php echo esc_attr( $field->id ); ?>">
					<?php echo esc_html( $field_label ); ?>
					<?php echo wp_kses_post( $price_badge ); ?>
					<?php if ( $help_text ) : ?>
						<span class="caption help-block" style="display:block; color: var(--ink-muted); margin-top: 2px;"><?php echo esc_html( $help_text ); ?></span>
					<?php endif; ?>
				</label>
			</div>
			<?php
		elseif ( 'select' === $field->field_type ) :
			?>
			<div class="field" style="margin-bottom: var(--space-4);">
				<label><?php echo esc_html( $field_label ); ?> <?php echo $field->required ? '<span class="req">*</span>' : ''; ?><?php echo wp_kses_post( $price_badge ); ?></label>
				<select name="custom[<?php echo esc_attr( $field->id ); ?>]" data-field="custom-price-trigger" <?php echo $field->required ? 'required' : ''; ?>>
					<option value="">&ndash;</option>
					<?php foreach ( Sodastma_Custom_Field::options_for( $field->id ) as $option ) : ?>
						<?php
						$option_label = Sodastma_Translation::get( 'custom_field_option', $option->id, 'label', $locale, $option->label );
						$opt_addon    = (float) $option->price_addon;
						$opt_badge    = $opt_addon > 0 ? ' (+' . number_format_i18n( $opt_addon, 2 ) . ' €)' : '';
						?>
						<option value="<?php echo esc_attr( $option->value ); ?>"><?php echo esc_html( $option_label . $opt_badge ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php if ( $help_text ) : ?>
					<span class="caption help"><?php echo esc_html( $help_text ); ?></span>
				<?php endif; ?>
			</div>
			<?php
		else :
			?>
			<div class="field" style="margin-bottom: var(--space-4);">
				<label><?php echo esc_html( $field_label ); ?> <?php echo $field->required ? '<span class="req">*</span>' : ''; ?></label>
				<div class="input-wrap"><input type="text" name="custom[<?php echo esc_attr( $field->id ); ?>]" <?php echo $field->required ? 'required' : ''; ?> /></div>
				<?php if ( $help_text ) : ?>
					<span class="caption help"><?php echo esc_html( $help_text ); ?></span>
				<?php endif; ?>
			</div>
			<?php
		endif;
		return ob_get_clean();
	}
}
