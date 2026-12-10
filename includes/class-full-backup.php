<?php
/**
 * Vollständige Sicherung für den "Alle Daten bereinigen"-Button (Sicherung-Tab): bündelt ALLES
 * in einer ZIP-Datei, bewusst über eine normale Konfigurations-Sicherung hinausgehend --
 * Konfiguration (Sodastma_Settings_Backup), sämtliche Reservierungen verlustfrei als JSON
 * (Sodastma_Reservation_Export, bereits mit eigenem Re-Import-Mechanismus) und sämtliche
 * Rechnungen als PDF, jeweils eine Datei. Siehe Projekthandbuch.md, Entscheidungslog 2026-10-30
 * "Sicherung-Tab: Alle Daten bereinigen" -- nur dieser Export deckt Buchungsdaten ab, die eine
 * normale Sicherung bewusst NIE enthält.
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sodastma_Full_Backup {

	/**
	 * Baut die Vollsicherung als ZIP-Datei in einer temporären Datei und gibt deren Pfad zurück
	 * (Aufrufer ist für das Löschen nach dem Ausliefern verantwortlich).
	 *
	 * @return string|false Pfad zur temporären ZIP-Datei, oder false wenn ZipArchive fehlt.
	 */
	public static function build_zip() {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return false;
		}

		global $wpdb;

		$tmp_path = wp_tempnam( 'sodastma-vollsicherung.zip' );
		$zip      = new ZipArchive();
		if ( true !== $zip->open( $tmp_path, ZipArchive::OVERWRITE ) ) {
			return false;
		}

		// 1. Konfiguration (Ressourcen, Preisregeln, Zusatzfelder, Formular, E-Mail, Einstellungen).
		$zip->addFromString( 'konfiguration.json', Sodastma_Settings_Backup::export_json() );

		// 2. Alle Reservierungen, verlustfrei (inkl. Preiszeilen, Zusatzwerte, Rechnungsverweise)
		// -- derselbe Export, der auch einzeln über die Reservierungsliste nutzbar ist und einen
		// eigenen Re-Import-Mechanismus hat (Sodastma_Reservation_Export::import()).
		$reservation_export = Sodastma_Reservation_Export::export( 'all', array( 'format' => 'json' ) );
		if ( ! empty( $reservation_export['success'] ) ) {
			$zip->addFromString( 'buchungen.json', $reservation_export['data'] );
		}

		// 3. Alle Rechnungen als PDF, unabhängig vom Status (auch Entwürfe) -- jede Rechnung frisch
		// gerendert statt auf einen evtl. noch nicht erzeugten gecachten pdf_path zu vertrauen.
		// Sodastma_Invoice/sodastma_invoices existieren nur mit aktivem Sodala Stay Manager Pro (siehe
		// Projekthandbuch.md, Entscheidungslog "SSM Core/Addon-Split", Schritt 5) -- ohne Addon
		// bleibt der Rechnungs-Teil der Vollsicherung einfach leer.
		if ( class_exists( 'Sodastma_Invoice' ) && class_exists( '\\Dompdf\\Dompdf' ) ) {
			$invoices = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}sodastma_invoices ORDER BY id" );
			foreach ( $invoices as $invoice ) {
				$html = Sodastma_Invoice::render_html( $invoice );

				$dompdf = new \Dompdf\Dompdf( array( 'isHtml5ParserEnabled' => true ) );
				$dompdf->loadHtml( $html );
				$dompdf->setPaper( 'A4' );
				$dompdf->render();

				$filename = Sodastma_Invoice::get_pdf_filename( $invoice );
				$zip->addFromString( 'rechnungen/' . $filename, $dompdf->output() );
			}
		}

		$zip->close();

		return $tmp_path;
	}
}
