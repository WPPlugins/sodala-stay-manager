<?php
/**
 * Werbefläche für Sodala Stay Manager Pro -- reine Darstellungs-Partial ohne Formular.
 * Verschwindet automatisch, sobald das Addon aktiv ist (siehe bootstrap.php,
 * unset( $tabs['pro'] ) über den bestehenden sodastma_settings_tabs-Filter).
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sodastma_pro_lang_prefix = strtolower( substr( determine_locale(), 0, 2 ) );
$sodastma_pro_urls        = array(
	'de' => 'https://sodala.app/de/stay-manager-buchungssystem/',
	'es' => 'https://sodala.app/es/stay-manager-reservas/',
	'fr' => 'https://sodala.app/fr/stay-manager-reservations/',
	'it' => 'https://sodala.app/it/stay-manager-prenotazioni/',
	'ja' => 'https://sodala.app/ja/stay-manager-yoyaku/',
	'nl' => 'https://sodala.app/nl/stay-manager-boekingen/',
	'pl' => 'https://sodala.app/pl/stay-manager-rezerwacje/',
	'pt' => 'https://sodala.app/pt/stay-manager-reservas-br/',
);
$sodastma_pro_buy_url     = $sodastma_pro_urls[ $sodastma_pro_lang_prefix ] ?? 'https://sodala.app/stay-manager/';

$sodastma_svg_tags = array(
	'path'     => array( 'd' => true ),
	'circle'   => array( 'cx' => true, 'cy' => true, 'r' => true ),
	'line'     => array( 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true ),
	'rect'     => array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true ),
	'polyline' => array( 'points' => true ),
	'polygon'  => array( 'points' => true ),
);

$sodastma_pro_usps = array(
	array(
		'icon'  => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>',
		'title' => __( 'Volle Kontrolle', 'sodala-stay-manager' ),
		'text'  => __( 'Läuft auf der eigenen WordPress-Seite -- keine Provisionen an Buchungsportale, keine Abhängigkeit von einem fremden Anbieter.', 'sodala-stay-manager' ),
	),
	array(
		'icon'  => '<rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path>',
		'title' => __( 'Daten bleiben bei Ihnen', 'sodala-stay-manager' ),
		'text'  => __( 'Gästedaten und Reservierungen liegen ausschließlich auf dem eigenen Server, nicht bei einem Drittanbieter.', 'sodala-stay-manager' ),
	),
	array(
		'icon'  => '<circle cx="12" cy="12" r="10"></circle><line x1="2" y1="12" x2="22" y2="12"></line><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path>',
		'title' => __( 'Zweisprachig von Grund auf', 'sodala-stay-manager' ),
		'text'  => __( 'Oberfläche, Buchungsformular und automatische E-Mails stehen durchgängig in der Sprache der Website und auf Englisch zur Verfügung.', 'sodala-stay-manager' ),
	),
	array(
		'icon'  => '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon>',
		'title' => __( 'Durchdachtes Design', 'sodala-stay-manager' ),
		'text'  => __( 'Ein eigenständiges, modernes Erscheinungsbild statt eines nachträglich aufgesetzten Plugin-Stils.', 'sodala-stay-manager' ),
	),
);

$sodastma_pro_features = array(
	array(
		'icon'  => '<rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line>',
		'title' => __( 'Online-Zahlung per Stripe', 'sodala-stay-manager' ),
		'text'  => __( 'Gäste bezahlen den vollen Reservierungspreis direkt bei der Buchung per Kreditkarte -- sicher abgewickelt über Stripe Checkout. Die Reservierung wird automatisch freigegeben, sobald die Zahlung bestätigt ist.', 'sodala-stay-manager' ),
	),
	array(
		'icon'  => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="9" y1="13" x2="15" y2="13"></line><line x1="9" y1="17" x2="15" y2="17"></line>',
		'title' => __( 'Rechnungen & ZUGFeRD', 'sodala-stay-manager' ),
		'text'  => __( 'Automatische PDF-Rechnungen inklusive ZUGFeRD/Factur-X-E-Rechnung und Zahlungsverfolgung.', 'sodala-stay-manager' ),
	),
	array(
		'icon'  => '<line x1="12" y1="20" x2="12" y2="10"></line><line x1="18" y1="20" x2="18" y2="4"></line><line x1="6" y1="20" x2="6" y2="16"></line>',
		'title' => __( 'Statistik & Steuerreport', 'sodala-stay-manager' ),
		'text'  => __( 'Einnahmenprognosen, Belegungsquote und eine Kleinunternehmer-/Quartalsübersicht für die Steuererklärung, inklusive Zahlungslisten-Export als CSV/PDF.', 'sodala-stay-manager' ),
	),
	array(
		'icon'  => '<rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>',
		'title' => __( 'Vielseitiges Rechnungsmanagement', 'sodala-stay-manager' ),
		'text'  => __( 'Rechnungen flexibel auf mehrere Gäste aufteilen (Splitting), Vorlagen für Anzahlung und Restzahlung nutzen sowie individuelle Fälligkeiten und Platzhalter festlegen.', 'sodala-stay-manager' ),
	),
	array(
		'icon'  => '<polyline points="23 4 23 10 17 10"></polyline><polyline points="1 20 1 14 7 14"></polyline><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path>',
		'title' => __( 'Kalender-Synchronisation', 'sodala-stay-manager' ),
		'text'  => __( 'Zweiseitiger iCal-Abgleich mit Airbnb, Booking.com und weiteren Portalen -- keine Doppelbuchungen mehr.', 'sodala-stay-manager' ),
	),
	array(
		'icon'  => '<rect x="5" y="2" width="14" height="20" rx="2" ry="2"></rect><line x1="12" y1="18" x2="12.01" y2="18"></line>',
		'title' => __( 'Mobile App (PWA)', 'sodala-stay-manager' ),
		'text'  => __( 'Persönliche Smartphone-App zum unterwegs Verwalten von Aufenthalten und Erfassen von Zahlungen -- installierbar direkt auf dem Startbildschirm, ganz ohne App-Store.', 'sodala-stay-manager' ),
	),
	array(
		'icon'  => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle>',
		'title' => __( 'Gastportal', 'sodala-stay-manager' ),
		'text'  => __( 'Passwortloser Login-Link für Ihre Gäste: Buchungsdetails einsehen, Reisedaten oder Personenzahl per Anfrage ändern und Aufenthalte selbst stornieren.', 'sodala-stay-manager' ),
	),
);
?>
<div class="sodastma-pro-hero">
	<h2 class="display-md"><?php esc_html_e( 'Sodala Stay Manager Pro', 'sodala-stay-manager' ); ?></h2>
	<p class="body" style="color: var(--ink-muted); max-width: 680px;">
		<?php esc_html_e( 'Online-Zahlung per Stripe, automatische Rechnungen, iCal-Synchronisation und tiefere Auswertungen -- Sodala Stay Manager Pro erweitert dieses kostenlose Plugin um die Funktionen, die ein wachsender Betrieb braucht.', 'sodala-stay-manager' ); ?>
	</p>
</div>

<p class="label" style="color: var(--ink-muted); margin: var(--space-6) 0 var(--space-3);"><?php esc_html_e( 'WARUM SODALA STAY MANAGER?', 'sodala-stay-manager' ); ?></p>
<div class="sodastma-pro-grid">
	<?php foreach ( $sodastma_pro_usps as $usp ) : ?>
		<div class="sodastma-pro-card">
			<svg class="sodastma-pro-card-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?php echo wp_kses( $usp['icon'], $sodastma_svg_tags ); ?></svg>
			<p class="body-strong"><?php echo esc_html( $usp['title'] ); ?></p>
			<p class="caption" style="color: var(--ink-muted);"><?php echo esc_html( $usp['text'] ); ?></p>
		</div>
	<?php endforeach; ?>
</div>

<p class="label" style="color: var(--ink-muted); margin: var(--space-6) 0 var(--space-3);"><?php esc_html_e( 'DAS BRINGT SODALA STAY MANAGER PRO ZUSÄTZLICH', 'sodala-stay-manager' ); ?></p>
<div class="sodastma-pro-grid sodastma-pro-grid-features">
	<?php foreach ( $sodastma_pro_features as $feature ) : ?>
		<div class="sodastma-pro-card sodastma-pro-feature-card">
			<svg class="sodastma-pro-card-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?php echo wp_kses( $feature['icon'], $sodastma_svg_tags ); ?></svg>
			<p class="body-strong"><?php echo esc_html( $feature['title'] ); ?></p>
			<p class="caption" style="color: var(--ink-muted);"><?php echo esc_html( $feature['text'] ); ?></p>
		</div>
	<?php endforeach; ?>
</div>

<div class="sodastma-pro-pricing">
	<div>
		<p class="title display-md"><?php esc_html_e( 'Sodala Stay Manager Pro erwerben', 'sodala-stay-manager' ); ?></p>
		<p class="display-lg" style="margin: var(--space-1) 0;">99&nbsp;€ <span class="body" style="color: var(--ink-muted); font-weight: 400;"><?php esc_html_e( 'einmalig', 'sodala-stay-manager' ); ?></span></p>
		<p class="body" style="color: var(--ink-muted); margin: 0;"><?php esc_html_e( 'Einmaliger Kauf – kein Abo. Inklusive 1 Jahr Updates und danach dauerhaft weiter nutzbar.', 'sodala-stay-manager' ); ?></p>
	</div>
	<div class="sodastma-pro-pricing-cta">
		<a href="<?php echo esc_url( $sodastma_pro_buy_url ); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-primary body-strong"><?php esc_html_e( 'Jetzt kaufen', 'sodala-stay-manager' ); ?></a>
	</div>
</div>
