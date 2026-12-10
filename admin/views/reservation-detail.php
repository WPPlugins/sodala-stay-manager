<?php
/**
 * Reservierungsdetail -- ReservationDetail-Komponente, Lese- und Bearbeitungsmodus.
 * Muster: design-system/ssm-design-system/05-muster-verwaltung.md#Reservierung-öffnen
 *
 * @package Sodastma
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only reservation detail view.

$id          = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
$reservation = Sodastma_Reservation::find( $id );

if ( ! $reservation ) {
	echo '<div class="wrap sodastma-admin sodastma-admin"><p class="body">' . esc_html__( 'Aufenthalt nicht gefunden.', 'sodala-stay-manager' ) . '</p></div>';
	return;
}

$is_edit = isset( $_GET['action'] ) && 'edit' === sanitize_key( wp_unslash( $_GET['action'] ) );
$emails_enabled = class_exists( 'Sodastma_Email' ) ? Sodastma_Email::is_notifications_enabled() : true;
$items    = array_values(
	array_filter(
		Sodastma_Reservation::price_items( $id ),
		function ( $item ) use ( $reservation ) {
			if ( 'per_extra_person' === ( $item->calculation_mode ?? '' ) && (int) $reservation->adults <= 1 ) {
				return false;
			}
			return true;
		}
	)
);
// Sodastma_Invoice existiert nur mit aktivem Sodala Stay Manager Pro -- ohne Addon bleibt $invoices
// durchgehend leer, die Rechnungs-Sektion unten entfällt komplett (siehe
// sodastma_reservation_detail_invoice_section weiter unten; Projekthandbuch.md, Entscheidungslog
// "SSM Core/Addon-Split", Schritt 5).
$invoices = class_exists( 'Sodastma_Invoice' ) ? Sodastma_Invoice::for_reservation( $id ) : array();
$payments = Sodastma_Payment::for_reservation( $id );
$issued_invoices_for_payment = array_values(
	array_filter(
		$invoices,
		function ( $inv ) {
			return Sodastma_Invoice::STATUS_ISSUED === $inv->status;
		}
	)
);
$payment_methods = method_exists( 'Sodastma_Payment', 'method_labels' )
	? Sodastma_Payment::method_labels()
	: array(
		Sodastma_Payment::METHOD_BANK_TRANSFER => __( 'Überweisung', 'sodala-stay-manager' ),
		Sodastma_Payment::METHOD_CASH          => __( 'Bar', 'sodala-stay-manager' ),
		Sodastma_Payment::METHOD_ONLINE        => __( 'Online-Zahlung', 'sodala-stay-manager' ),
		Sodastma_Payment::METHOD_FEE           => __( 'Gebühr', 'sodala-stay-manager' ),
		Sodastma_Payment::METHOD_OTHER         => __( 'Sonstiges', 'sodala-stay-manager' ),
		Sodastma_Payment::METHOD_NOT_RECEIVED  => __( '(nicht erhalten)', 'sodala-stay-manager' ),
	);
$edit_payment_id = isset( $_GET['edit_payment'] ) ? absint( wp_unslash( $_GET['edit_payment'] ) ) : 0;
$edit_payment    = $edit_payment_id ? Sodastma_Payment::find( $edit_payment_id ) : null;
// Checkbox "Enthält Kurtaxe" nur anzeigen, wenn diese Reservierung überhaupt durchlaufende
// Posten hat -- grobe, reservierungsweite Prüfung (siehe Projekthandbuch.md, Entscheidungslog
// 2026-11-05); die exakte, ggf. pro Teil-Rechnung abweichende Summe validiert der
// save_payment-Handler serverseitig gegen das jeweils gewählte invoice_id.
$pass_through_total_for_reservation = Sodastma_Payment::pass_through_total_for( $id );
$payment_email_templates = Sodastma_Email::get_templates_for_action( Sodastma_Email::TYPE_GUEST_PAYMENT_RECEIVED );

$tax_mode       = get_option( 'sodastma_tax_mode', 'inclusive' );
$small_business = '1' === get_option( 'sodastma_small_business', '0' );
$taxes_enabled  = ! $small_business && 'none' !== $tax_mode;

// Date-only: Ankunfts-/Abreisezeit duerfen die angezeigte Naechtezahl nicht verfaelschen.
$nights   = ( new DateTime( substr( $reservation->departure, 0, 10 ) ) )->diff( new DateTime( substr( $reservation->arrival, 0, 10 ) ) )->days;
$pay_info = Sodastma_Reservation::payment_display_info( $reservation->total_price, $reservation->paid_amount );
$paid_pct = $pay_info['pct'];

$days_until = ( new DateTime( 'today' ) )->diff( new DateTime( $reservation->arrival ) )->days;
$is_future  = new DateTime( $reservation->arrival ) >= new DateTime( 'today' );

$status_labels = array(
	'pending'   => array( __( 'Ausstehend', 'sodala-stay-manager' ), 'b-warning' ),
	'approved'  => array( __( 'Angenommen', 'sodala-stay-manager' ), 'b-success' ),
	'rejected'  => array( __( 'Abgelehnt', 'sodala-stay-manager' ), 'b-danger' ),
	'cancelled' => array( __( 'Entfernt', 'sodala-stay-manager' ), 'b-neutral' ),
);
$badge = $status_labels[ $reservation->status ] ?? array( $reservation->status, 'b-neutral' );

$guest_other_bookings = Sodastma_Reservation::for_guest_email( $reservation->guest_email, $id );

$running_total = 0;
$detail_url    = admin_url( 'admin.php?page=sodastma-reservation&id=' . $id );

$custom_values  = Sodastma_Custom_Field::values_for_reservation( $id );
$custom_by_field = array();
foreach ( $custom_values as $cv ) {
	$custom_by_field[ $cv->field_id ] = $cv->value;
}

$units             = Sodastma_Resource::units_for( $reservation->resource_id );
$assigned_unit     = null;
if ( ! empty( $reservation->unit_id ) ) {
	foreach ( $units as $u ) {
		if ( (int) $u->id === (int) $reservation->unit_id ) {
			$assigned_unit = $u;
			break;
		}
	}
}
$all_system_fields = Sodastma_Custom_Field::all();

$active_custom_fields   = array();
$inactive_custom_fields = array();

foreach ( $all_system_fields as $f ) {
	$type_label   = Sodastma_Custom_Field::TYPE_TEXT === $f->field_type ? __( 'Text', 'sodala-stay-manager' ) : ( Sodastma_Custom_Field::TYPE_CHECKBOX === $f->field_type ? __( 'Checkbox', 'sodala-stay-manager' ) : __( 'Auswahl', 'sodala-stay-manager' ) );
	$addon_info   = (float) $f->price_addon > 0 ? ' · +' . Sodastma_Ajax::format_price( $f->price_addon ) : '';
	$f->opt_label = $f->label . ' (' . $type_label . $addon_info . ')';

	$val       = $custom_by_field[ $f->id ] ?? null;
	$is_active = false;
	if ( null !== $val ) {
		if ( Sodastma_Custom_Field::TYPE_CHECKBOX === $f->field_type ) {
			$is_active = '1' === (string) $val;
		} else {
			$is_active = '' !== trim( (string) $val );
		}
	}
	$f->current_value = $val ?? '';
	$f->is_active     = $is_active;

	if ( $is_active ) {
		$active_custom_fields[] = $f;
	} else {
		$inactive_custom_fields[] = $f;
	}
}

$render_custom_field_row = function( $field, $is_active ) {
	$val = $field->current_value ?? '';
	?>
	<div class="sodastma-custom-field-row" data-field-id="<?php echo esc_attr( $field->id ); ?>" data-field-label="<?php echo esc_attr( $field->opt_label ); ?>" style="<?php echo $is_active ? 'display:flex;' : 'display:none;'; ?>">
		<input type="hidden" name="active_custom_fields[]" value="<?php echo esc_attr( $field->id ); ?>" <?php echo $is_active ? '' : 'disabled'; ?> />
		<div class="sodastma-custom-field-content">
			<?php if ( Sodastma_Custom_Field::TYPE_CHECKBOX === $field->field_type ) : ?>
				<label class="check-label">
					<input type="checkbox" name="custom[<?php echo esc_attr( $field->id ); ?>]" value="1" <?php checked( '1', $val ); ?> <?php echo $is_active ? '' : 'disabled'; ?> />
					<span class="field-title"><?php echo esc_html( $field->label ); ?></span>
					<?php if ( (float) $field->price_addon > 0 ) : ?>
						<span class="addon-chip">+ <?php echo esc_html( Sodastma_Ajax::format_price( $field->price_addon ) ); ?></span>
					<?php endif; ?>
				</label>
				<?php if ( ! empty( $field->help_text ) ) : ?>
					<div class="field-help caption"><?php echo esc_html( $field->help_text ); ?></div>
				<?php endif; ?>
			<?php elseif ( Sodastma_Custom_Field::TYPE_SELECT === $field->field_type ) : ?>
				<div class="select-label-wrap">
					<label class="field-title"><?php echo esc_html( $field->label ); ?></label>
					<?php if ( (float) $field->price_addon > 0 ) : ?>
						<span class="addon-chip">+ <?php echo esc_html( Sodastma_Ajax::format_price( $field->price_addon ) ); ?></span>
					<?php endif; ?>
				</div>
				<select name="custom[<?php echo esc_attr( $field->id ); ?>]" <?php echo $is_active ? '' : 'disabled'; ?>>
					<option value="">&ndash; <?php esc_html_e( 'Bitte wählen', 'sodala-stay-manager' ); ?> &ndash;</option>
					<?php foreach ( Sodastma_Custom_Field::options_for( $field->id ) as $opt ) : ?>
						<?php
						$opt_addon = (float) $opt->price_addon > 0 ? ' (+' . Sodastma_Ajax::format_price( $opt->price_addon ) . ')' : '';
						?>
						<option value="<?php echo esc_attr( $opt->value ); ?>" <?php selected( $val, $opt->value ); ?>>
							<?php echo esc_html( $opt->label . $opt_addon ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			<?php else : ?>
				<div class="text-label-wrap">
					<label class="field-title"><?php echo esc_html( $field->label ); ?></label>
				</div>
				<input type="text" name="custom[<?php echo esc_attr( $field->id ); ?>]" value="<?php echo esc_attr( $val ); ?>" placeholder="<?php echo esc_attr( $field->help_text ); ?>" <?php echo $is_active ? '' : 'disabled'; ?> />
			<?php endif; ?>
		</div>
		<button type="button" class="sodastma-remove-field-btn" title="<?php esc_attr_e( 'Feld von Aufenthalt entfernen', 'sodala-stay-manager' ); ?>" aria-label="<?php esc_attr_e( 'Feld entfernen', 'sodala-stay-manager' ); ?>">
			<svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="4" y1="4" x2="12" y2="12"></line><line x1="12" y1="4" x2="4" y2="12"></line></svg>
		</button>
	</div>
	<?php
};

// Betreffvorschlag in beiden Sprachen, unabhängig von der aktuellen Admin-Profilsprache --
// das JS wechselt den sichtbaren Betreff passend zur Sprachauswahl im E-Mail-Formular.
// "de" ist hier nur noch der Array-/Feldschlüssel für die Basisfassung; welche Sprache das
// tatsächlich ist, entscheidet die Website-Sprache (siehe Sodastma_I18n::base_locale()).
$sodastma_base_locale = Sodastma_I18n::base_locale();

switch_to_locale( $sodastma_base_locale );
/* translators: %d: Reservierungsnummer */
$email_subject_de = sprintf( __( 'Deine Reservierung #%d', 'sodala-stay-manager' ), $id );
restore_current_locale();

switch_to_locale( 'en_US' );
/* translators: %d: Reservierungsnummer */
$email_subject_en = sprintf( __( 'Deine Reservierung #%d', 'sodala-stay-manager' ), $id );
restore_current_locale();
?>
<div class="wrap sodastma-admin sodastma-admin">
	<?php if ( isset( $_GET['updated'] ) ) : ?>
		<p class="sodastma-notice success body"><?php esc_html_e( 'Änderungen gespeichert.', 'sodala-stay-manager' ); ?></p>
	<?php endif; ?>
	<?php if ( isset( $_GET['mailed'] ) ) : ?>
		<p class="sodastma-notice success body">
			<?php
			/* translators: %s: E-Mail-Adresse des Gasts */
			echo esc_html( sprintf( __( 'E-Mail an %s gesendet.', 'sodala-stay-manager' ), $reservation->guest_email ) );
			?>
		</p>
	<?php endif; ?>
	<?php if ( isset( $_GET['invoice_mailed'] ) ) : ?>
		<p class="sodastma-notice success body">
			<?php
			$mailed_to = ! empty( $_GET['mailed_to'] ) ? sanitize_email( wp_unslash( $_GET['mailed_to'] ) ) : $reservation->guest_email;
			/* translators: %s: E-Mail-Adresse des Gasts */
			echo esc_html( sprintf( __( 'Rechnung per E-Mail an %s gesendet.', 'sodala-stay-manager' ), $mailed_to ) );
			?>
		</p>
	<?php endif; ?>
	<?php if ( isset( $_GET['invoice_created'] ) ) : ?>
		<p class="sodastma-notice success body"><?php esc_html_e( 'Rechnung erstellt und als PDF gespeichert.', 'sodala-stay-manager' ); ?></p>
	<?php endif; ?>
	<?php if ( isset( $_GET['invoice_error'] ) ) : ?>
		<p class="sodastma-notice error body"><?php esc_html_e( 'Rechnung konnte nicht erstellt werden.', 'sodala-stay-manager' ); ?></p>
	<?php endif; ?>
	<?php if ( isset( $_GET['split_created'] ) ) : ?>
		<p class="sodastma-notice success body"><?php esc_html_e( 'Rechnungen für alle Erwachsenen als Entwürfe erstellt.', 'sodala-stay-manager' ); ?></p>
	<?php endif; ?>
	<?php if ( isset( $_GET['invoice_deleted'] ) ) : ?>
		<p class="sodastma-notice success body"><?php esc_html_e( 'Rechnung gelöscht.', 'sodala-stay-manager' ); ?></p>
	<?php endif; ?>
	<?php if ( isset( $_GET['payment_saved'] ) ) : ?>
		<p class="sodastma-notice success body">
			<?php echo isset( $_GET['payment_mailed'] )
				? esc_html__( 'Zahlung gespeichert und Bestätigungs-E-Mail an den Gast gesendet.', 'sodala-stay-manager' )
				: esc_html__( 'Zahlung gespeichert.', 'sodala-stay-manager' ); ?>
		</p>
	<?php endif; ?>
	<?php if ( isset( $_GET['payment_deleted'] ) ) : ?>
		<p class="sodastma-notice success body"><?php esc_html_e( 'Zahlung entfernt.', 'sodala-stay-manager' ); ?></p>
	<?php endif; ?>
	<?php if ( isset( $_GET['payment_error'] ) ) : ?>
		<p class="sodastma-notice error body"><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['payment_error'] ) ) ); ?></p>
	<?php endif; ?>

	<?php
	/**
	 * Hinweise/Abschnitte oberhalb der Detailkarte (z. B. offene Änderungsanfrage des Gastes im Pro-Addon).
	 * Ohne Addon registriert niemand diesen Hook.
	 */
	do_action( 'sodastma_reservation_detail_notices', $reservation, $id );
	?>
	<div class="sodastma-detail-card" data-reservation-id="<?php echo esc_attr( $id ); ?>">
		<div class="head">
			<div class="title display-lg"><span><?php esc_html_e( 'Aufenthalt', 'sodala-stay-manager' ); ?></span><span class="num data">#<?php echo esc_html( $id ); ?></span></div>
			<div class="links body-strong">
				<?php if ( ! $is_edit ) : ?>
					<?php if ( 'approved' !== $reservation->status ) : ?>
						<a href="#" class="sodastma-status-action" data-status="approved"><?php esc_html_e( 'Annehmen', 'sodala-stay-manager' ); ?></a>
					<?php endif; ?>
					<?php if ( 'rejected' !== $reservation->status ) : ?>
						<a href="#" class="sodastma-status-action" data-status="rejected"><?php esc_html_e( 'Ablehnen', 'sodala-stay-manager' ); ?></a>
					<?php endif; ?>
					<a href="<?php echo esc_url( $detail_url . '&action=edit' ); ?>"><?php esc_html_e( 'Bearbeiten', 'sodala-stay-manager' ); ?></a>
					<a href="#" class="sodastma-open-action-modal" data-action-type="email"><?php esc_html_e( 'Nachricht', 'sodala-stay-manager' ); ?></a>
					<?php if ( 'cancelled' !== $reservation->status ) : ?>
						<a href="#" class="sodastma-status-action" data-status="cancelled" onclick="return confirm('<?php echo esc_js( __( 'Aufenthalt wirklich entfernen?', 'sodala-stay-manager' ) ); ?>');"><?php esc_html_e( 'Entfernen', 'sodala-stay-manager' ); ?></a>
					<?php else : ?>
						<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=sodastma&status=cancelled&sodastma_delete_reservation=' . $id ), 'sodastma_delete_reservation' ) ); ?>" class="danger" onclick="return confirm('<?php echo esc_js( __( 'Aufenthalt wirklich endgültig aus der Datenbank löschen?', 'sodala-stay-manager' ) ); ?>');"><?php esc_html_e( 'Endgültig löschen', 'sodala-stay-manager' ); ?></a>
					<?php endif; ?>
				<?php else : ?>
					<a href="<?php echo esc_url( $detail_url ); ?>"><?php esc_html_e( 'Abbrechen', 'sodala-stay-manager' ); ?></a>
				<?php endif; ?>
			</div>
		</div>

		<div class="kpis">
			<div class="kpi"><span class="l label"><?php esc_html_e( 'PREIS', 'sodala-stay-manager' ); ?></span><span class="display-md"><?php echo esc_html( Sodastma_Ajax::format_price( $reservation->total_price ) ); ?></span></div>
			<?php
			$virtual_amount_for_res = Sodastma_Payment::virtual_amount_for( $id );
			?>
			<div class="kpi"><span class="l label"><?php esc_html_e( 'BEZAHLT', 'sodala-stay-manager' ); ?></span><span class="display-md paid-color-<?php echo esc_attr( $pay_info['status'] ); ?>"><?php echo esc_html( Sodastma_Ajax::format_price( $reservation->paid_amount ) ); ?> <span class="caption"><?php echo esc_html( $pay_info['sub_text'] ); ?><?php if ( $virtual_amount_for_res > 0 ) : ?> · <?php
				/* translators: %s: Ausgefallener / nicht erhaltener Betrag */
				echo esc_html( sprintf( __( 'davon %s nicht erhalten', 'sodala-stay-manager' ), Sodastma_Ajax::format_price( $virtual_amount_for_res ) ) );
			?><?php endif; ?></span></span></div>
			<div class="kpi"><span class="l label"><?php esc_html_e( 'ZEIT', 'sodala-stay-manager' ); ?></span><span class="display-md">
				<?php
				echo $is_future
					/* translators: %d: Anzahl Tage bis zur Anreise */
					? esc_html( sprintf( __( 'Zukunft +%d', 'sodala-stay-manager' ), $days_until ) )
					: esc_html__( 'Vergangen', 'sodala-stay-manager' );
				?>
			</span></div>
			<div class="kpi"><span class="l label"><?php esc_html_e( 'STATUS', 'sodala-stay-manager' ); ?></span><span class="display-md sodastma-status-badge status-<?php echo esc_attr( $reservation->status ); ?>"><?php echo esc_html( $badge[0] ); ?></span></div>
			<?php if ( 'ical' === $reservation->source ) : ?>
				<div class="kpi"><span class="l label"><?php esc_html_e( 'QUELLE', 'sodala-stay-manager' ); ?></span><span class="display-md"><?php esc_html_e( 'Extern (ICS)', 'sodala-stay-manager' ); ?></span></div>
			<?php endif; ?>
			<?php if ( ! empty( $reservation->exclude_from_revenue ) ) : ?>
				<div class="kpi"><span class="l label"><?php esc_html_e( 'UMSATZ', 'sodala-stay-manager' ); ?></span><span class="display-md"><?php esc_html_e( 'Ausgeschlossen', 'sodala-stay-manager' ); ?></span></div>
			<?php endif; ?>
		</div>

		<?php if ( $is_edit ) : ?>
			<form method="post" class="sodastma-edit-form body">
				<?php wp_nonce_field( 'sodastma_update_reservation' ); ?>
				<input type="hidden" name="sodastma_action" value="update_reservation" />
				<input type="hidden" name="reservation_id" value="<?php echo esc_attr( $id ); ?>" />

				<div class="sodastma-edit-workspace">
					<div class="sodastma-edit-main">
						<!-- Sektion: Gast & Kontakt -->
						<div class="sodastma-edit-section">
							<div class="sodastma-edit-section-header">
								<h3 class="sodastma-edit-section-title">
									<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
									<?php esc_html_e( 'Gast & Kontakt', 'sodala-stay-manager' ); ?>
								</h3>
							</div>
							<div class="sodastma-form-grid">
								<div class="field">
									<label><?php esc_html_e( 'Name des Gasts', 'sodala-stay-manager' ); ?> <span class="req">*</span></label>
									<input type="text" name="guest_name" required value="<?php echo esc_attr( $reservation->guest_name ); ?>" />
								</div>
								<div class="field">
									<label><?php esc_html_e( 'E-Mail-Adresse', 'sodala-stay-manager' ); ?> <span class="req">*</span></label>
									<input type="email" name="guest_email" required value="<?php echo esc_attr( $reservation->guest_email ); ?>" />
								</div>
							</div>
						</div>

						<!-- Sektion: Aufenthalt, Personen & Einheit -->
						<div class="sodastma-edit-section">
							<div class="sodastma-edit-section-header">
								<h3 class="sodastma-edit-section-title">
									<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
									<?php esc_html_e( 'Aufenthalt & Einteilung', 'sodala-stay-manager' ); ?>
								</h3>
							</div>
							<div class="sodastma-form-grid">
								<div class="field">
									<label><?php esc_html_e( 'Anreise', 'sodala-stay-manager' ); ?> <span class="req">*</span></label>
									<div class="sodastma-date-field">
										<input type="date" name="arrival" required value="<?php echo esc_attr( substr( $reservation->arrival, 0, 10 ) ); ?>" />
										<div class="sodastma-date-stepper">
											<button type="button" class="sodastma-date-step" data-step="1" aria-label="<?php esc_attr_e( 'Einen Tag später', 'sodala-stay-manager' ); ?>">▲</button>
											<button type="button" class="sodastma-date-step" data-step="-1" aria-label="<?php esc_attr_e( 'Einen Tag früher', 'sodala-stay-manager' ); ?>">▼</button>
										</div>
									</div>
								</div>
								<div class="field">
									<label><?php esc_html_e( 'Abreise', 'sodala-stay-manager' ); ?> <span class="req">*</span></label>
									<div class="sodastma-date-field">
										<input type="date" name="departure" required value="<?php echo esc_attr( substr( $reservation->departure, 0, 10 ) ); ?>" />
										<div class="sodastma-date-stepper">
											<button type="button" class="sodastma-date-step" data-step="1" aria-label="<?php esc_attr_e( 'Einen Tag später', 'sodala-stay-manager' ); ?>">▲</button>
											<button type="button" class="sodastma-date-step" data-step="-1" aria-label="<?php esc_attr_e( 'Einen Tag früher', 'sodala-stay-manager' ); ?>">▼</button>
										</div>
									</div>
								</div>
								<div class="field">
									<label><?php esc_html_e( 'Erwachsene', 'sodala-stay-manager' ); ?></label>
									<input type="number" min="1" name="adults" value="<?php echo esc_attr( $reservation->adults ); ?>" />
								</div>
								<div class="field">
									<label><?php esc_html_e( 'Kinder', 'sodala-stay-manager' ); ?></label>
									<input type="number" min="0" name="children" value="<?php echo esc_attr( $reservation->children ); ?>" />
								</div>
								<?php if ( 1 === count( Sodastma_Resource::all() ) && count( $units ) <= 1 ) : ?>
									<input type="hidden" name="unit_id" value="<?php echo esc_attr( $reservation->unit_id ); ?>" />
								<?php else : ?>
									<div class="field col-span-2">
										<label><?php esc_html_e( 'Zugeordnete Einheit (Zimmer / Wohnung)', 'sodala-stay-manager' ); ?></label>
										<select name="unit_id">
											<option value=""><?php esc_html_e( '– Keine feste Einheit zugewiesen –', 'sodala-stay-manager' ); ?></option>
											<?php foreach ( $units as $unit ) : ?>
												<option value="<?php echo esc_attr( $unit->id ); ?>" <?php selected( (int) $reservation->unit_id, (int) $unit->id ); ?>>
													<?php echo esc_html( $unit->label ); ?>
												</option>
											<?php endforeach; ?>
										</select>
									</div>
								<?php endif; ?>
							</div>
						</div>

						<!-- Sektion: Anschrift -->
						<div class="sodastma-edit-section">
							<div class="sodastma-edit-section-header">
								<h3 class="sodastma-edit-section-title">
									<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
									<?php esc_html_e( 'Anschrift des Gasts', 'sodala-stay-manager' ); ?>
								</h3>
							</div>
							<div class="sodastma-form-grid">
								<div class="field col-span-2">
									<label><?php esc_html_e( 'Straße und Hausnummer', 'sodala-stay-manager' ); ?></label>
									<input type="text" name="guest_street" value="<?php echo esc_attr( $reservation->guest_street ?? '' ); ?>" />
								</div>
								<div class="field">
									<label><?php esc_html_e( 'Postleitzahl', 'sodala-stay-manager' ); ?></label>
									<input type="text" name="guest_zip" value="<?php echo esc_attr( $reservation->guest_zip ?? '' ); ?>" />
								</div>
								<div class="field">
									<label><?php esc_html_e( 'Stadt / Ort', 'sodala-stay-manager' ); ?></label>
									<input type="text" name="guest_city" value="<?php echo esc_attr( $reservation->guest_city ?? '' ); ?>" />
								</div>
								<div class="field col-span-2">
									<label><?php esc_html_e( 'Land (Ländercode)', 'sodala-stay-manager' ); ?></label>
									<input type="text" name="guest_country" maxlength="2" value="<?php echo esc_attr( $reservation->guest_country ?? 'DE' ); ?>" style="max-width: 140px;" />
								</div>
							</div>
						</div>

						<!-- Sektion: Nachricht / Notizen -->
						<div class="sodastma-edit-section">
							<div class="sodastma-edit-section-header">
								<h3 class="sodastma-edit-section-title">
									<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
									<?php esc_html_e( 'Nachricht / Notizen', 'sodala-stay-manager' ); ?>
								</h3>
							</div>
							<div class="field">
								<textarea name="notes" rows="3" placeholder="<?php esc_attr_e( 'Optionale Anmerkungen des Gasts oder interne Notizen...', 'sodala-stay-manager' ); ?>"><?php echo esc_textarea( $reservation->notes ?? '' ); ?></textarea>
							</div>
						</div>

						<!-- Sektion: Zusatzfelder / Merkmale -->
						<div class="sodastma-edit-section">
							<div class="sodastma-edit-section-header">
								<h3 class="sodastma-edit-section-title">
									<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
									<?php esc_html_e( 'Zusatzfelder & Merkmale', 'sodala-stay-manager' ); ?>
									<span class="badge b-neutral caption" id="sodastma-active-fields-count"><?php echo count( $active_custom_fields ); ?></span>
								</h3>
							</div>

							<div id="sodastma-active-fields-list">
								<?php foreach ( $active_custom_fields as $field ) : ?>
									<?php $render_custom_field_row( $field, true ); ?>
								<?php endforeach; ?>
							</div>

							<p id="sodastma-no-custom-fields-hint" class="caption" style="color:var(--ink-muted); font-style:italic; margin: 6px 0; <?php echo empty( $active_custom_fields ) ? '' : 'display:none;'; ?>">
								<?php esc_html_e( 'Keine Zusatzfelder für diesen Aufenthalt hinterlegt.', 'sodala-stay-manager' ); ?>
							</p>

							<!-- Pool für inaktive Systemfelder, die per JS hinzugefügt werden können -->
							<div id="sodastma-custom-fields-pool" style="display:none;">
								<?php foreach ( $inactive_custom_fields as $field ) : ?>
									<?php $render_custom_field_row( $field, false ); ?>
								<?php endforeach; ?>
							</div>
						</div>
					</div>

					<div class="sodastma-edit-sidebar">
						<!-- Karte: Zusatzfeld hinzufügen -->
						<div class="sodastma-sidebar-card">
							<h4 class="sodastma-sidebar-card-title">
								<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
								<?php esc_html_e( 'Zusatzfeld hinzufügen', 'sodala-stay-manager' ); ?>
							</h4>
							<p class="caption" style="color:var(--ink-muted); margin:0 0 10px 0;">
								<?php esc_html_e( 'Im System vorhandene Felder diesem Aufenthalt zuordnen:', 'sodala-stay-manager' ); ?>
							</p>

							<?php if ( ! empty( $all_system_fields ) ) : ?>
								<div style="display:flex; flex-direction:column; gap:8px;">
									<select id="sodastma-add-field-select" style="width:100%; height:38px; font-size:13px;" <?php echo empty( $inactive_custom_fields ) ? 'disabled' : ''; ?>>
										<?php if ( empty( $inactive_custom_fields ) ) : ?>
											<option value="" disabled selected><?php esc_html_e( 'Alle verfügbaren Felder bereits hinzugefügt', 'sodala-stay-manager' ); ?></option>
										<?php else : ?>
											<?php foreach ( $inactive_custom_fields as $f ) : ?>
												<option value="<?php echo esc_attr( $f->id ); ?>">
													<?php echo esc_html( $f->opt_label ); ?>
												</option>
											<?php endforeach; ?>
										<?php endif; ?>
									</select>
									<button type="button" id="sodastma-add-field-btn" class="btn btn-secondary body-strong" style="width:100%; justify-content:center; height:36px;" <?php echo empty( $inactive_custom_fields ) ? 'disabled' : ''; ?>>
										+ <?php esc_html_e( 'Feld hinzufügen', 'sodala-stay-manager' ); ?>
									</button>
								</div>
								<div style="margin-top:12px; border-top:1px solid var(--border); padding-top:8px;">
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=sodastma-settings&tab=custom-fields' ) ); ?>" target="_blank" class="caption" style="color:var(--brand); text-decoration:none; display:inline-flex; align-items:center; gap:4px;">
										+ <?php esc_html_e( 'Neues Feld verwalten', 'sodala-stay-manager' ); ?> &nearr;
									</a>
								</div>
							<?php else : ?>
								<p class="caption" style="color:var(--ink-muted); font-style:italic; margin:0 0 8px 0;">
									<?php esc_html_e( 'Aktuell keine benutzerdefinierten Felder im System definiert.', 'sodala-stay-manager' ); ?>
								</p>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=sodastma-settings&tab=custom-fields' ) ); ?>" class="btn-ghost body-strong" style="padding:0;">
									&rarr; <?php esc_html_e( 'Felder in Einstellungen anlegen', 'sodala-stay-manager' ); ?>
								</a>
							<?php endif; ?>
						</div>

						<!-- Karte: Status & Zahlung -->
						<div class="sodastma-sidebar-card">
							<h4 class="sodastma-sidebar-card-title">
								<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
								<?php esc_html_e( 'Status & Zahlung', 'sodala-stay-manager' ); ?>
							</h4>
							<div style="display:flex; flex-direction:column; gap:12px;">
								<div class="field">
									<label><?php esc_html_e( 'Status des Aufenthalts', 'sodala-stay-manager' ); ?></label>
									<select name="status" style="width:100%; height:38px; font-size:13px;">
										<option value="pending" <?php selected( 'pending', $reservation->status ); ?>><?php esc_html_e( 'Ausstehend', 'sodala-stay-manager' ); ?></option>
										<option value="approved" <?php selected( 'approved', $reservation->status ); ?>><?php esc_html_e( 'Angenommen', 'sodala-stay-manager' ); ?></option>
										<option value="rejected" <?php selected( 'rejected', $reservation->status ); ?>><?php esc_html_e( 'Abgelehnt', 'sodala-stay-manager' ); ?></option>
										<option value="cancelled" <?php selected( 'cancelled', $reservation->status ); ?>><?php esc_html_e( 'Entfernt', 'sodala-stay-manager' ); ?></option>
									</select>
								</div>
								<div class="field">
									<label><?php esc_html_e( 'Gesamtpreis', 'sodala-stay-manager' ); ?></label>
									<div style="position:relative;">
										<input type="number" step="0.01" name="total_price" value="<?php echo esc_attr( $reservation->total_price ); ?>" style="width:100%; height:38px; padding-right:28px;" />
										<span style="position:absolute; right:10px; top:50%; transform:translateY(-50%); color:var(--ink-muted); font-size:13px;">€</span>
									</div>
									<span class="caption" style="color:var(--ink-muted);"><?php esc_html_e( 'Abweichungen von der automatischen Berechnung werden beim Grundpreis verrechnet.', 'sodala-stay-manager' ); ?></span>
								</div>
								<div class="field">
									<label class="check-label" style="display:flex; align-items:center; gap:8px; cursor:pointer;">
										<input type="checkbox" name="exclude_from_revenue" id="sodastma-exclude-from-revenue" value="1" <?php checked( ! empty( $reservation->exclude_from_revenue ) ); ?> />
										<span class="caption-strong"><?php esc_html_e( 'Bei Umsatzberechnung ausschließen', 'sodala-stay-manager' ); ?></span>
									</label>
									<span class="caption" style="color:var(--ink-muted);"><?php esc_html_e( 'Zählt nicht zum Umsatz in Statistik und Steuerreport (z. B. kostenlose Aufenthalte, Testbuchungen). Belegung und Kalender bleiben unverändert.', 'sodala-stay-manager' ); ?></span>
								</div>
							</div>
						</div>

						<!-- Karte: Speichern & Aktionen -->
						<div class="sodastma-sidebar-card">
							<p class="caption" style="color:var(--ink-muted); margin:0 0 12px 0;">
								<?php esc_html_e( 'Der Gesamtpreis wird beim Speichern anhand der aktuellen Saisonpreise und gewählten Zusatzmerkmale neu berechnet. Weicht das Feld "Gesamtpreis" davon ab, wird die Differenz beim Grundpreis verrechnet.', 'sodala-stay-manager' ); ?>
							</p>
							<?php
							$default_send_edit_email = $emails_enabled && empty( $reservation->exclude_from_revenue );
							?>
							<label class="check-label" style="display:flex; align-items:center; gap:8px; margin-bottom:8px; <?php echo ! $emails_enabled ? 'opacity: 0.5; cursor: not-allowed;' : 'cursor:pointer;'; ?>"<?php echo ! $emails_enabled ? ' title="' . esc_attr__( 'E-Mail-Benachrichtigungen sind in den Einstellungen deaktiviert.', 'sodala-stay-manager' ) . '"' : ''; ?>>
								<input type="checkbox" name="send_guest_edit_email" id="sodastma-send-guest-edit-email" value="1" <?php checked( $default_send_edit_email ); ?> <?php disabled( ! $emails_enabled ); ?> />
								<span class="caption-strong"><?php esc_html_e( 'Gast per E-Mail über Änderungen informieren', 'sodala-stay-manager' ); ?></span>
							</label>
							<div id="sodastma-edit-email-template-wrapper" style="margin-bottom:14px; padding-left:24px; <?php echo $default_send_edit_email ? '' : 'display:none;'; ?>">
								<label class="caption" style="display:block; margin-bottom:4px; color:var(--ink-muted); font-size:12px;"><?php esc_html_e( 'Verwendete E-Mail-Vorlage:', 'sodala-stay-manager' ); ?></label>
								<select name="guest_edit_email_template" class="input" style="width:100%; font-size:13px; height:36px;">
									<?php
									$edit_templates = Sodastma_Email::get_templates_for_action( Sodastma_Email::TYPE_GUEST_BOOKING_CHANGED );
									foreach ( $edit_templates as $et_id => $et_info ) :
									?>
										<option value="<?php echo esc_attr( $et_id ); ?>">
											<?php echo esc_html( $et_info['name'] ); ?><?php echo ! empty( $et_info['is_default'] ) ? ' (' . esc_html__( 'Standard', 'sodala-stay-manager' ) . ')' : ' (' . esc_html__( 'Alternative', 'sodala-stay-manager' ) . ')'; ?>
										</option>
									<?php endforeach; ?>
								</select>
							</div>
							<button type="submit" class="btn btn-primary body-strong" style="width:100%; justify-content:center; height:42px; font-size:15px;">
								<?php esc_html_e( 'Änderungen speichern', 'sodala-stay-manager' ); ?>
							</button>
							<a href="<?php echo esc_url( $detail_url ); ?>" class="btn btn-secondary body-strong" style="width:100%; justify-content:center; height:38px; margin-top:8px;">
								<?php esc_html_e( 'Abbrechen', 'sodala-stay-manager' ); ?>
							</a>
						</div>
					</div>
				</div>
			</form>
		<?php else : ?>
			<?php
			$total_resource_count = count( Sodastma_Resource::all() );
			$resource_units_count = is_array( $units ) ? count( $units ) : 1;
			$hide_resource_row    = ( 1 === $total_resource_count && $resource_units_count <= 1 );
			$show_unit_only       = ( 1 === $total_resource_count && $resource_units_count > 1 && $assigned_unit && ! empty( $assigned_unit->label ) );
			?>
			<div class="rows body">
				<?php if ( ! $hide_resource_row ) : ?>
					<div class="l"><?php echo $show_unit_only ? esc_html__( 'Einheit', 'sodala-stay-manager' ) : esc_html__( 'Ressource', 'sodala-stay-manager' ); ?></div>
					<div class="v">
						<?php
						if ( $show_unit_only ) {
							$unit_chip_style = ! empty( $assigned_unit->color ) && class_exists( 'Sodastma_Resource' ) ? Sodastma_Resource::unit_color_style( $assigned_unit->color ) : '';
							echo '<span class="chip caption" style="' . esc_attr( $unit_chip_style ) . '">' . esc_html( $assigned_unit->label ) . '</span>';
						} else {
							echo esc_html( $reservation->resource_title );
							if ( $assigned_unit && ! empty( $assigned_unit->label ) ) {
								$unit_chip_style = ! empty( $assigned_unit->color ) && class_exists( 'Sodastma_Resource' ) ? Sodastma_Resource::unit_color_style( $assigned_unit->color ) : '';
								echo ' &ndash; <span class="chip caption" style="margin-left: 4px; ' . esc_attr( $unit_chip_style ) . '">' . esc_html( $assigned_unit->label ) . '</span>';
							}
						}
						?>
					</div>
				<?php endif; ?>
				<div class="l"><?php esc_html_e( 'Name', 'sodala-stay-manager' ); ?></div>
				<div class="v body-strong"><?php echo esc_html( $reservation->guest_name ); ?></div>
				<div class="l"><?php esc_html_e( 'Datum', 'sodala-stay-manager' ); ?></div>
				<div class="v">
					<?php echo esc_html( date_i18n( 'd.m.Y', strtotime( $reservation->arrival ) ) ); ?> &ndash; <?php echo esc_html( date_i18n( 'd.m.Y', strtotime( $reservation->departure ) ) ); ?>
					<span class="caption" style="color:var(--ink-muted)">
						(
						<?php
						/* translators: %d: Anzahl Nächte */
						echo esc_html( sprintf( _n( '%d Nacht', '%d Nächte', $nights, 'sodala-stay-manager' ), $nights ) );
						?>
						)
					</span>
				</div>
				<div class="l"><?php esc_html_e( 'E-Mail', 'sodala-stay-manager' ); ?></div>
				<div class="v"><?php echo esc_html( $reservation->guest_email ); ?></div>
				<?php if ( ! empty( $reservation->guest_street ) || ! empty( $reservation->guest_city ) || ! empty( $reservation->guest_country ) ) : ?>
					<div class="l"><?php esc_html_e( 'Adresse', 'sodala-stay-manager' ); ?></div>
					<div class="v">
						<?php
						$addr = array();
						if ( ! empty( $reservation->guest_street ) ) {
							$addr[] = $reservation->guest_street;
						}
						$city_line = trim( ( $reservation->guest_zip ?? '' ) . ' ' . ( $reservation->guest_city ?? '' ) );
						if ( ! empty( $city_line ) ) {
							$addr[] = $city_line;
						}
						if ( ! empty( $reservation->guest_country ) ) {
							$addr[] = $reservation->guest_country;
						}
						echo esc_html( implode( ', ', $addr ) );
						?>
					</div>
				<?php endif; ?>
				<?php if ( ! empty( $reservation->notes ) ) : ?>
					<div class="l"><?php esc_html_e( 'Nachricht', 'sodala-stay-manager' ); ?></div>
					<div class="v" style="font-style: italic;"><?php echo nl2br( esc_html( $reservation->notes ) ); ?></div>
				<?php endif; ?>
				<div class="l"><?php esc_html_e( 'Gäste', 'sodala-stay-manager' ); ?></div>
				<div class="v">
					<?php
					$adults_count   = (int) $reservation->adults;
					$children_count = (int) $reservation->children;
					$adults_label   = sprintf(
						/* translators: %d: Anzahl Erwachsene */
						_n( '%d Erwachsener', '%d Erwachsene', $adults_count, 'sodala-stay-manager' ),
						$adults_count
					);

					if ( $children_count > 0 ) {
						$children_label = sprintf(
							/* translators: %d: Anzahl Kinder */
							_n( '%d Kind', '%d Kinder', $children_count, 'sodala-stay-manager' ),
							$children_count
						);
						echo esc_html( $adults_label . ' · ' . $children_label );
					} else {
						echo esc_html( $adults_label );
					}
					?>
				</div>
				<div class="l"><?php esc_html_e( 'Reserviert', 'sodala-stay-manager' ); ?></div>
				<div class="v">
					<?php
					$created_ts = ! empty( $reservation->created_at ) ? strtotime( $reservation->created_at ) : 0;
					if ( $created_ts > 0 ) {
						/* translators: %s: relative time like '2 Monate' */
						$rel_time = sprintf( __( '%s her', 'sodala-stay-manager' ), human_time_diff( $created_ts, current_time( 'timestamp' ) ) );
						echo esc_html( date_i18n( 'd.m.Y H:i', $created_ts ) );
						?>
						<span class="caption" style="color:var(--ink-muted); margin-left: 6px;">(<?php echo esc_html( $rel_time ); ?>)</span>
						<?php
					} else {
						echo '&ndash;';
					}
					?>
				</div>
				<?php
				$chips = array();
				foreach ( $custom_values as $cv ) {
					if ( 'checkbox' === $cv->field_type && '1' === $cv->value ) {
						$chips[] = $cv->label;
					} elseif ( 'checkbox' !== $cv->field_type && '' !== trim( (string) $cv->value ) ) {
						$chips[] = $cv->label . ': ' . $cv->value;
					}
				}
				?>
				<?php if ( $chips ) : ?>
					<div class="l"><?php esc_html_e( 'Zusatzmerkmale', 'sodala-stay-manager' ); ?></div>
					<div class="v">
						<?php foreach ( $chips as $chip ) : ?>
							<span class="chip caption" style="background: var(--surface-300); color: var(--ink); padding: 2px 8px; border-radius: var(--radius-sm); margin-right: 6px;"><?php echo esc_html( $chip ); ?></span>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
				<?php
				/**
				 * Die komplette Rechnungs-Sektion (Liste + "Rechnung erstellen"-Formular) existiert
				 * nur mit aktivem Sodala Stay Manager Pro -- ohne Addon registriert niemand diesen
				 * Hook, die Zeile fällt komplett (Label + Wert) weg statt leer angezeigt zu werden
				 * (siehe Projekthandbuch.md, Entscheidungslog "SSM Core/Addon-Split", Schritt 5).
				 */
				do_action( 'sodastma_reservation_detail_invoice_section', $reservation, $id );
				?>

				<div class="l"><?php esc_html_e( 'Zahlungen', 'sodala-stay-manager' ); ?></div>
				<div class="v">
					<?php if ( ! empty( $payments ) ) : ?>
						<div style="display:flex; flex-direction:column; gap: var(--space-2); margin-bottom: var(--space-2);">
							<?php foreach ( $payments as $payment ) : ?>
								<div data-payment-id="<?php echo esc_attr( $payment->id ); ?>">
									<span class="caption-strong"><?php echo esc_html( Sodastma_Ajax::format_price( $payment->amount ) ); ?></span>
									<span class="data" style="margin-left:var(--space-1);"><?php echo esc_html( ! empty( $payment->received_at ) ? date_i18n( 'd.m.Y', strtotime( $payment->received_at ) ) : __( 'Datum unbekannt', 'sodala-stay-manager' ) ); ?></span>
									<?php if ( in_array( $payment->method, array( Sodastma_Payment::METHOD_NOT_RECEIVED, 'virtual' ), true ) ) : ?>
										<span class="chip caption" style="background: var(--surface-200); color: var(--ink-muted); border: 1px dashed var(--border); padding: 1px 6px; border-radius: var(--radius-sm); margin-left:var(--space-1);" title="<?php esc_attr_e( 'Zahlung (nicht erhalten / Ausfall) – gleicht den Restbetrag ab, zählt aber nicht zum Umsatz.', 'sodala-stay-manager' ); ?>">🚫 <?php echo esc_html( $payment_methods[ $payment->method ] ?? __( '(nicht erhalten)', 'sodala-stay-manager' ) ); ?></span>
									<?php else : ?>
										<span class="chip caption" style="background: var(--surface-300); color: var(--ink); padding: 1px 6px; border-radius: var(--radius-sm); margin-left:var(--space-1);"><?php echo esc_html( $payment_methods[ $payment->method ] ?? $payment->method ); ?></span>
									<?php endif; ?>
									<?php if ( ! empty( $payment->estimated ) ) : ?>
										<span class="caption" style="color:var(--ink-muted);">(<?php esc_html_e( 'geschätzt', 'sodala-stay-manager' ); ?>)</span>
									<?php endif; ?>
									<?php
									$payment_has_pass_through = ! empty( $payment->includes_pass_through ) || ( ! empty( $payment->tax_breakdown ) && strpos( (string) $payment->tax_breakdown, '"pass_through"' ) !== false );
									if ( $payment_has_pass_through ) :
									?>
										<span class="chip caption" style="background: var(--surface-300); color: var(--ink); padding: 1px 6px; border-radius: var(--radius-sm); margin-left:var(--space-1);" title="<?php esc_attr_e( 'Diese Zahlung enthält die Kurtaxe/den durchlaufenden Posten und wird in der Statistik entsprechend herausgerechnet.', 'sodala-stay-manager' ); ?>">🏛️ <?php esc_html_e( 'inkl. Kurtaxe', 'sodala-stay-manager' ); ?></span>
									<?php endif; ?>
									<?php if ( ! empty( $payment->note ) ) : ?>
										<span class="caption" style="color:var(--ink-muted); margin-left:var(--space-1);"><?php echo esc_html( $payment->note ); ?></span>
									<?php endif; ?>
									<a class="caption-strong" style="margin-left:var(--space-2);" href="<?php echo esc_url( admin_url( 'admin.php?page=sodastma-reservation&id=' . $id . '&edit_payment=' . $payment->id ) ); ?>"><?php esc_html_e( 'Bearbeiten', 'sodala-stay-manager' ); ?></a>
									<a class="caption-strong danger" style="margin-left:var(--space-2);" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=sodastma-reservation&id=' . $id . '&sodastma_delete_payment=' . $payment->id ), 'sodastma_delete_payment_' . $payment->id ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Zahlung wirklich entfernen?', 'sodala-stay-manager' ) ); ?>');"><?php esc_html_e( 'Löschen', 'sodala-stay-manager' ); ?></a>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
					<form method="post" class="sodastma-payment-form" data-remaining-open="<?php echo esc_attr( max( 0.0, (float) $reservation->total_price - (float) $reservation->paid_amount ) ); ?>">
						<?php wp_nonce_field( 'sodastma_save_payment' ); ?>
						<input type="hidden" name="sodastma_action" value="save_payment" />
						<input type="hidden" name="reservation_id" value="<?php echo esc_attr( $id ); ?>" />
						<input type="hidden" name="submission_token" value="<?php echo esc_attr( wp_generate_uuid4() ); ?>" />
						<?php if ( $edit_payment ) : ?>
							<input type="hidden" name="payment_id" value="<?php echo esc_attr( $edit_payment->id ); ?>" />
						<?php endif; ?>
						<input type="number" step="0.01" name="amount" placeholder="<?php esc_attr_e( 'Betrag', 'sodala-stay-manager' ); ?>" value="<?php echo esc_attr( $edit_payment->amount ?? '' ); ?>" required />
						<input type="date" name="received_at" value="<?php echo esc_attr( $edit_payment->received_at ?? date_i18n( 'Y-m-d' ) ); ?>" required />
						<select name="method">
							<?php foreach ( $payment_methods as $method_key => $method_label ) : ?>
								<option value="<?php echo esc_attr( $method_key ); ?>" <?php selected( $edit_payment->method ?? Sodastma_Payment::METHOD_BANK_TRANSFER, $method_key ); ?>><?php echo esc_html( $method_label ); ?></option>
							<?php endforeach; ?>
						</select>
						<?php if ( ! empty( $issued_invoices_for_payment ) ) : ?>
							<select name="invoice_id">
								<option value=""><?php esc_html_e( '– keiner Rechnung zugeordnet –', 'sodala-stay-manager' ); ?></option>
								<?php foreach ( $issued_invoices_for_payment as $inv ) : ?>
									<option value="<?php echo esc_attr( $inv->id ); ?>" <?php selected( $edit_payment->invoice_id ?? 0, $inv->id ); ?>><?php echo esc_html( $inv->invoice_number ); ?></option>
								<?php endforeach; ?>
							</select>
						<?php endif; ?>
						<input type="text" name="note" placeholder="<?php esc_attr_e( 'Notiz (optional)', 'sodala-stay-manager' ); ?>" value="<?php echo esc_attr( $edit_payment->note ?? '' ); ?>" />
						<?php if ( $pass_through_total_for_reservation > 0 ) : ?>
							<?php
							$edit_payment_has_pt = ! empty( $edit_payment->includes_pass_through ) || ( ! empty( $edit_payment->tax_breakdown ) && strpos( (string) $edit_payment->tax_breakdown, '"pass_through"' ) !== false );
							?>
							<label class="caption" style="display:flex; align-items:center; gap:4px; white-space:nowrap;" title="<?php esc_attr_e( 'Markiert diese Zahlung als Schlusszahlung, die die Kurtaxe/den durchlaufenden Posten vollständig enthält -- wird dadurch aus dem Jahresumsatz der Statistik herausgerechnet. Nur eine Zahlung je Reservierung kann dieses Häkchen tragen.', 'sodala-stay-manager' ); ?>">
								<input type="checkbox" name="includes_pass_through" value="1" <?php checked( $edit_payment_has_pt ); ?> />
								<?php esc_html_e( 'inkl. Kurtaxe', 'sodala-stay-manager' ); ?>
							</label>
						<?php endif; ?>
						<?php
						$default_send_payment_email = $emails_enabled && ! $edit_payment && empty( $reservation->exclude_from_revenue );
						?>
						<label class="caption sodastma-payment-email-label"<?php echo ! $emails_enabled ? ' style="opacity: 0.5; cursor: not-allowed;" title="' . esc_attr__( 'E-Mail-Benachrichtigungen sind in den Einstellungen deaktiviert.', 'sodala-stay-manager' ) . '"' : ''; ?>>
							<input type="checkbox" name="send_payment_email" id="sodastma-send-payment-email" value="1" <?php checked( $default_send_payment_email ); ?> <?php disabled( ! $emails_enabled ); ?> />
							<span><?php esc_html_e( 'Gast per E-Mail über den Zahlungseingang informieren', 'sodala-stay-manager' ); ?></span>
						</label>
						<?php if ( count( $payment_email_templates ) > 1 ) : ?>
							<div id="sodastma-payment-email-template-wrapper" style="<?php echo $default_send_payment_email ? '' : 'display:none;'; ?>">
								<select name="payment_email_template" style="height:36px;">
									<?php foreach ( $payment_email_templates as $pt_id => $pt_info ) : ?>
										<option value="<?php echo esc_attr( $pt_id ); ?>">
											<?php echo esc_html( $pt_info['name'] ); ?><?php echo ! empty( $pt_info['is_default'] ) ? ' (' . esc_html__( 'Standard', 'sodala-stay-manager' ) . ')' : ' (' . esc_html__( 'Alternative', 'sodala-stay-manager' ) . ')'; ?>
										</option>
									<?php endforeach; ?>
								</select>
							</div>
						<?php endif; ?>
						<button type="submit" class="btn btn-primary body-strong"><?php echo $edit_payment ? esc_html__( 'Zahlung speichern', 'sodala-stay-manager' ) : esc_html__( 'Zahlung erfassen', 'sodala-stay-manager' ); ?></button>
						<?php if ( $edit_payment ) : ?>
							<a class="caption" href="<?php echo esc_url( $detail_url ); ?>"><?php esc_html_e( 'Abbrechen', 'sodala-stay-manager' ); ?></a>
						<?php endif; ?>
					</form>
				</div>
			</div>

			<div class="sodastma-price-details-section" style="margin-top: var(--space-5); padding-top: var(--space-4); border-top: 1px solid var(--border);">
				<div class="caption-strong" style="color:var(--ink-muted); text-transform:uppercase; letter-spacing:0.5px; margin-bottom:var(--space-2);">
					<?php esc_html_e( 'Preisdetails', 'sodala-stay-manager' ); ?>
				</div>
				<div class="sodastma-price-table-wrap">
					<table class="body">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Beschreibung', 'sodala-stay-manager' ); ?></th>
								<th class="r"><?php esc_html_e( 'Preis', 'sodala-stay-manager' ); ?></th>
								<th class="r"><?php esc_html_e( 'Insgesamt', 'sodala-stay-manager' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $items as $item ) : ?>
								<?php $running_total += (float) $item->amount; ?>
								<tr>
									<td>
										<?php echo esc_html( $item->label ); ?>
										<?php if ( $taxes_enabled && isset( $item->tax_rate ) && '' !== $item->tax_rate && null !== $item->tax_rate ) : ?>
											<span class="caption" style="color:var(--ink-muted); font-size:11px; margin-left:6px;">(<?php echo esc_html( (float) $item->tax_rate ); ?> % MwSt.)</span>
										<?php endif; ?>
									</td>
									<td class="r amount"><?php echo esc_html( Sodastma_Ajax::format_price( $item->amount ) ); ?></td>
									<td class="r amount"><?php echo esc_html( Sodastma_Ajax::format_price( $running_total ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>

			<?php if ( $guest_other_bookings ) : ?>
				<?php $total_resource_count = count( Sodastma_Resource::all() ); ?>
				<div class="sodastma-guest-other-bookings-section" style="margin-top: var(--space-5); padding-top: var(--space-4); border-top: 1px solid var(--border);">
					<div class="caption-strong" style="color:var(--ink-muted); text-transform:uppercase; letter-spacing:0.5px; margin-bottom:var(--space-2);">
						<?php esc_html_e( 'Weitere Aufenthalte dieses Gastes', 'sodala-stay-manager' ); ?>
					</div>
					<div class="sodastma-guest-bookings">
						<?php foreach ( $guest_other_bookings as $other ) : ?>
							<?php
							$other_badge     = $status_labels[ $other->status ] ?? array( $other->status, 'b-neutral' );
							$other_nights    = ( new DateTime( substr( $other->departure, 0, 10 ) ) )->diff( new DateTime( substr( $other->arrival, 0, 10 ) ) )->days;
							$unit_chip_style = ! empty( $other->unit_color ) ? Sodastma_Resource::unit_color_style( $other->unit_color ) : '';
							?>
							<a class="sodastma-guest-booking-row" href="<?php echo esc_url( admin_url( 'admin.php?page=sodastma-reservation&id=' . $other->id ) ); ?>">
								<span class="caption-strong"><?php echo esc_html( date_i18n( 'd.m.Y', strtotime( $other->arrival ) ) ); ?> &ndash; <?php echo esc_html( date_i18n( 'd.m.Y', strtotime( $other->departure ) ) ); ?></span>
								<span class="caption" style="color:var(--ink-muted)">
									<?php
									/* translators: %d: Anzahl Nächte */
									echo esc_html( sprintf( _n( '%d Nacht', '%d Nächte', $other_nights, 'sodala-stay-manager' ), $other_nights ) );
									?>
								</span>
								<span>
									<?php if ( 1 === $total_resource_count && ! empty( $other->unit_label ) ) : ?>
										<span class="chip caption" style="<?php echo esc_attr( $unit_chip_style ); ?>"><?php echo esc_html( $other->unit_label ); ?></span>
									<?php elseif ( $total_resource_count > 1 && ! empty( $other->unit_label ) ) : ?>
										<span class="chip caption" style="<?php echo esc_attr( $unit_chip_style ); ?>"><?php echo esc_html( $other->resource_title . ' · ' . $other->unit_label ); ?></span>
									<?php else : ?>
										<span class="caption" style="color:var(--ink-muted)"><?php echo esc_html( $other->resource_title ); ?></span>
									<?php endif; ?>
								</span>
								<span class="badge <?php echo esc_attr( $other_badge[1] ); ?> caption-strong"><?php echo esc_html( $other_badge[0] ); ?></span>
								<span class="amt data"><?php echo esc_html( Sodastma_Ajax::format_price( $other->total_price ) ); ?></span>
							</a>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>
		<?php endif; ?>
	</div>

	<?php if ( ! $is_edit ) : ?>
		<?php
		$system_guest_types = array(
			Sodastma_Email::TYPE_GUEST_DASHBOARD_MSG   => __( 'Nachricht an Gast (Dashboard)', 'sodala-stay-manager' ),
			Sodastma_Email::TYPE_GUEST_APPROVAL        => __( 'Reservierungsbestätigung (Annehmen)', 'sodala-stay-manager' ),
			Sodastma_Email::TYPE_GUEST_REJECTION       => __( 'Reservierungsablehnung', 'sodala-stay-manager' ),
			Sodastma_Email::TYPE_GUEST_BOOKING_CHANGED => __( 'Buchungsaktualisierung', 'sodala-stay-manager' ),
			Sodastma_Email::TYPE_GUEST_NEW_RESERVATION => __( 'Eingangsbestätigung (Neue Reservierung)', 'sodala-stay-manager' ),
		);
		$system_guest_types = apply_filters( 'sodastma_reservation_detail_email_types', $system_guest_types );

		$all_templates_meta = array();
		foreach ( $system_guest_types as $st_id => $st_name ) {
			$all_templates_meta[ $st_id ] = array(
				'id'        => $st_id,
				'name'      => $st_name,
				'is_custom' => false,
				'category'  => 'system',
			);
		}

		$custom_types = Sodastma_Email::get_custom_types();
		foreach ( $custom_types as $ct_id => $ct_info ) {
			$all_templates_meta[ $ct_id ] = array(
				'id'        => $ct_id,
				'name'      => $ct_info['name'] . ' (' . ( $ct_info['category_label'] ?? __( 'Alternative', 'sodala-stay-manager' ) ) . ')',
				'is_custom' => true,
				'category'  => $ct_info['category'] ?? 'general',
			);
		}

		$guest_detected_locale = Sodastma_Email::determine_locale( $reservation );

		$precomputed_templates = array();
		foreach ( $all_templates_meta as $t_key => $t_info ) {
			$tpl_item = Sodastma_Email::get_template( $t_key );
			$precomputed_templates[ $t_key ] = array(
				'name'    => $t_info['name'],
				'is_html' => (int) ( $tpl_item['is_html'] ?? 1 ),
				'de'      => array(
					'subject' => trim( wp_strip_all_tags( Sodastma_Email::replace_placeholders( $tpl_item['subject'] ?? '', $reservation, array( 'locale' => $sodastma_base_locale, 'keep_adminmessage' => true, 'is_subject' => true ) ) ) ),
					'body'    => Sodastma_Email::replace_placeholders( $tpl_item['body'] ?? '', $reservation, array( 'is_html' => (int) ( $tpl_item['is_html'] ?? 1 ), 'locale' => $sodastma_base_locale, 'keep_adminmessage' => true ) ),
				),
				'en'      => array(
					'subject' => trim( wp_strip_all_tags( Sodastma_Email::replace_placeholders( ! empty( $tpl_item['subject_en'] ) ? $tpl_item['subject_en'] : ( $tpl_item['subject'] ?? '' ), $reservation, array( 'locale' => 'en_US', 'keep_adminmessage' => true, 'is_subject' => true ) ) ) ),
					'body'    => Sodastma_Email::replace_placeholders( ! empty( $tpl_item['body_en'] ) ? $tpl_item['body_en'] : ( $tpl_item['body'] ?? '' ), $reservation, array( 'is_html' => (int) ( $tpl_item['is_html'] ?? 1 ), 'locale' => 'en_US', 'keep_adminmessage' => true ) ),
				),
			);
		}

		$email_action_templates = array();
		foreach ( $all_templates_meta as $t_key => $t_info ) {
			$email_action_templates[ $t_key ] = array(
				'name'       => $t_info['name'],
				'is_default' => ( Sodastma_Email::TYPE_GUEST_DASHBOARD_MSG === $t_key ),
			);
		}

		$action_templates_map = array(
			'approved' => Sodastma_Email::get_templates_for_action( Sodastma_Email::TYPE_GUEST_APPROVAL ),
			'rejected' => Sodastma_Email::get_templates_for_action( Sodastma_Email::TYPE_GUEST_REJECTION ),
			'invoice'  => Sodastma_Email::get_templates_for_action( Sodastma_Email::TYPE_GUEST_INVOICE ),
			'email'    => $email_action_templates,
		);

		$invoice_templates_data   = array();
		$invoice_action_templates = Sodastma_Email::get_templates_for_action( Sodastma_Email::TYPE_GUEST_INVOICE );
		if ( ! empty( $invoices ) ) {
			foreach ( $invoices as $inv ) {
				$inv_locale = ! empty( $inv->guest_country )
					? Sodastma_Email::determine_locale( (object) array( 'guest_country' => $inv->guest_country ) )
					: $guest_detected_locale;

				$invoice_templates_data[ $inv->id ] = array(
					'id'             => (int) $inv->id,
					'invoice_number' => $inv->invoice_number,
					'guest_name'     => ! empty( $inv->guest_name ) ? $inv->guest_name : $reservation->guest_name,
					'guest_email'    => ! empty( $inv->guest_email ) ? $inv->guest_email : $reservation->guest_email,
					'locale'         => $inv_locale,
					'templates'      => array(),
				);

				foreach ( $invoice_action_templates as $t_key => $t_info ) {
					$tpl_item = Sodastma_Email::get_template( $t_key );
					$invoice_templates_data[ $inv->id ]['templates'][ $t_key ] = array(
						'name'    => $t_info['name'],
						'is_html' => (int) ( $tpl_item['is_html'] ?? 1 ),
						'de'      => array(
							'subject' => trim( wp_strip_all_tags( Sodastma_Email::replace_placeholders( $tpl_item['subject'] ?? '', $reservation, array( 'locale' => $sodastma_base_locale, 'invoice' => $inv, 'keep_adminmessage' => true, 'is_subject' => true ) ) ) ),
							'body'    => Sodastma_Email::replace_placeholders( $tpl_item['body'] ?? '', $reservation, array( 'is_html' => (int) ( $tpl_item['is_html'] ?? 1 ), 'locale' => $sodastma_base_locale, 'invoice' => $inv, 'keep_adminmessage' => true ) ),
						),
						'en'      => array(
							'subject' => trim( wp_strip_all_tags( Sodastma_Email::replace_placeholders( ! empty( $tpl_item['subject_en'] ) ? $tpl_item['subject_en'] : ( $tpl_item['subject'] ?? '' ), $reservation, array( 'locale' => 'en_US', 'invoice' => $inv, 'keep_adminmessage' => true, 'is_subject' => true ) ) ) ),
							'body'    => Sodastma_Email::replace_placeholders( ! empty( $tpl_item['body_en'] ) ? $tpl_item['body_en'] : ( $tpl_item['body'] ?? '' ), $reservation, array( 'is_html' => (int) ( $tpl_item['is_html'] ?? 1 ), 'locale' => 'en_US', 'invoice' => $inv, 'keep_adminmessage' => true ) ),
						),
					);
				}
			}
		}
		?>
		<!-- Modal: Aktion & E-Mail-Auswahl (Annehmen, Ablehnen, E-Mail, Rechnung) -->
		<div class="sodastma-modal-backdrop" id="sodastma-status-action-modal" data-reservation-id="<?php echo esc_attr( $id ); ?>" data-guest-name="<?php echo esc_attr( $reservation->guest_name ); ?>" data-guest-email="<?php echo esc_attr( $reservation->guest_email ); ?>" data-guest-locale="<?php echo esc_attr( $guest_detected_locale ); ?>" data-emails-enabled="<?php echo $emails_enabled ? '1' : '0'; ?>" data-email-nonce="<?php echo esc_attr( wp_create_nonce( 'sodastma_send_email' ) ); ?>" data-invoice-nonce="<?php echo esc_attr( wp_create_nonce( 'sodastma_send_invoice_email' ) ); ?>" data-redirect-url="<?php echo esc_url( admin_url( 'admin.php?page=sodastma-reservation&id=' . $id . '&updated=1&mailed=1' ) ); ?>" data-templates="<?php echo esc_attr( wp_json_encode( $precomputed_templates, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) ); ?>" data-action-templates="<?php echo esc_attr( wp_json_encode( $action_templates_map, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) ); ?>" data-invoices="<?php echo esc_attr( wp_json_encode( $invoice_templates_data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) ); ?>">
			<div class="sodastma-modal-container">
				<div class="sodastma-modal-header">
					<h3 class="sodastma-modal-title" id="sodastma-action-modal-title">
						<?php esc_html_e( 'Aufenthalt bestätigen', 'sodala-stay-manager' ); ?>
					</h3>
					<button type="button" class="sodastma-modal-close" data-close-modal="sodastma-status-action-modal">&times;</button>
				</div>
				<form id="sodastma-form-status-action">
					<div class="sodastma-modal-body">
						<div id="sodastma-action-modal-subtitle" class="caption" style="color:var(--ink-muted); margin-bottom:var(--space-3);"></div>

						<div id="sodastma-action-modal-attachment-info" style="display:none; align-items:center; gap:8px; padding:8px 12px; background:var(--surface-200); border:1px dashed var(--border); border-radius:var(--radius-sm); margin-bottom:var(--space-3); font-size:12px; color:var(--ink);">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:var(--accent);"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"></path></svg>
							<span><?php esc_html_e( 'Anhang:', 'sodala-stay-manager' ); ?> <strong id="sodastma-action-modal-attachment-name">Rechnung.pdf</strong> (<?php esc_html_e( 'wird automatisch als PDF angehängt', 'sodala-stay-manager' ); ?>)</span>
						</div>

						<details id="sodastma-action-modal-meta-details" style="border:1px solid var(--border); border-radius:var(--radius-sm); background:var(--surface-100); padding:8px 12px; margin-bottom:var(--space-3);">
							<summary class="caption-strong" style="cursor:pointer; color:var(--ink-muted);">
								<?php esc_html_e( 'E-Mail-Einstellungen anpassen (Empfänger, Vorlage, Sprache, Betreff)', 'sodala-stay-manager' ); ?>
							</summary>
							<div style="margin-top:10px; padding-top:10px; border-top:1px solid var(--border);">
								<div style="background:var(--surface-200); padding:10px 14px; border-radius:var(--radius-sm); margin-bottom:var(--space-3); border:1px solid var(--border);">
									<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
										<span class="caption" style="color:var(--ink-muted);"><?php esc_html_e( 'Empfänger', 'sodala-stay-manager' ); ?></span>
										<span class="badge b-info caption-strong" id="sodastma-action-modal-ref-badge">#<?php echo esc_html( $id ); ?></span>
									</div>
									<div style="display:flex; align-items:center; gap:8px;">
										<strong class="body-strong" id="sodastma-action-modal-recipient-name"><?php echo esc_html( $reservation->guest_name ); ?></strong>
										<input type="email" id="sodastma-action-modal-email-to" class="input" style="flex:1; height:32px; font-size:13px;" value="<?php echo esc_attr( $reservation->guest_email ); ?>" />
									</div>
								</div>

								<div style="display:grid; grid-template-columns: 1fr 140px; gap:var(--space-3); margin-bottom:var(--space-3);">
									<div>
										<label class="body-strong" for="sodastma-action-modal-template" style="display:block; margin-bottom:4px; font-size:13px;">
											<?php esc_html_e( 'E-Mail-Vorlage auswählen', 'sodala-stay-manager' ); ?>
										</label>
										<select id="sodastma-action-modal-template" class="input" style="width:100%; height:38px;">
											<!-- Dynamisch befüllt -->
										</select>
									</div>
									<div>
										<label class="body-strong" for="sodastma-action-modal-locale" style="display:block; margin-bottom:4px; font-size:13px;">
											<?php esc_html_e( 'Sprache', 'sodala-stay-manager' ); ?>
										</label>
										<select id="sodastma-action-modal-locale" class="input" style="width:100%; height:38px;">
											<option value="<?php echo esc_attr( $sodastma_base_locale ); ?>" <?php selected( $sodastma_base_locale, $guest_detected_locale ); ?>><?php echo esc_html( Sodastma_Email::get_base_language_flag() . ' ' . Sodastma_Email::get_base_language_name() ); ?></option>
											<?php if ( 'en_US' !== $sodastma_base_locale ) : ?>
												<option value="en_US" <?php selected( 'en_US', $guest_detected_locale ); ?>><?php esc_html_e( '🇬🇧 English', 'sodala-stay-manager' ); ?></option>
											<?php endif; ?>
										</select>
									</div>
								</div>

								<div id="sodastma-action-modal-subject-wrap">
									<label class="body-strong" for="sodastma-action-modal-subject" style="display:block; margin-bottom:4px; font-size:13px;">
										<?php esc_html_e( 'Betreffzeile', 'sodala-stay-manager' ); ?>
									</label>
									<input type="text" id="sodastma-action-modal-subject" class="input" style="width:100%; height:38px;" />
								</div>
							</div>
						</details>

						<div id="sodastma-action-email-fields">
							<div style="margin-bottom:var(--space-3);">
								<label class="body-strong" for="sodastma-action-modal-admin-message" style="display:block; margin-bottom:4px; font-size:13px;">
									<?php esc_html_e( 'Nachricht an den Gast', 'sodala-stay-manager' ); ?>
								</label>
								<textarea id="sodastma-action-modal-admin-message" rows="3" class="input" style="width:100%; padding:10px; font-family:inherit; font-size:14px; line-height:1.5; resize:vertical; box-sizing:border-box;" placeholder="<?php esc_attr_e( 'Ihre persönliche Nachricht an den Gast eingeben...', 'sodala-stay-manager' ); ?>"></textarea>
								<span id="sodastma-action-modal-admin-message-help" class="help caption" data-default-help="<?php esc_attr_e( 'Dieser Text wird automatisch über den Platzhalter [adminmessage] in die E-Mail eingefügt.', 'sodala-stay-manager' ); ?>" data-missing-help="<?php esc_attr_e( 'In dieser E-Mail-Vorlage ist kein [adminmessage] enthalten. Bitte ergänze [adminmessage] in den E-Mail-Einstellungen bei dieser Vorlage.', 'sodala-stay-manager' ); ?>"><?php esc_html_e( 'Dieser Text wird automatisch über den Platzhalter [adminmessage] in die E-Mail eingefügt.', 'sodala-stay-manager' ); ?></span>
							</div>

							<div>
								<details id="sodastma-action-modal-preview-details" style="margin-bottom:10px;">
									<summary class="caption-strong" style="cursor:pointer; color:var(--ink-muted); margin-bottom:6px;">
										<?php esc_html_e( 'Vorschau', 'sodala-stay-manager' ); ?>
									</summary>
									<div id="sodastma-action-modal-preview-box" class="sodastma-action-preview-box" style="margin-top:6px;"></div>
								</details>

								<details id="sodastma-action-modal-html-details">
									<summary class="caption-strong" style="cursor:pointer; color:var(--ink-muted); margin-bottom:6px;">
										<?php esc_html_e( 'HTML-Code bearbeiten (kann vor Versand angepasst werden)', 'sodala-stay-manager' ); ?>
									</summary>
									<textarea id="sodastma-action-modal-body" rows="7" style="width:100%; padding:10px; border-radius:var(--radius-sm); border:1px solid var(--border); background:var(--surface-100); color:var(--ink); font-family:Consolas, Monaco, monospace; font-size:12px; line-height:1.45; box-sizing:border-box;"></textarea>
								</details>
							</div>
						</div>

						<div id="sodastma-action-no-email-info" style="display:none; padding:var(--space-3); background:var(--surface-200); border-radius:var(--radius-sm); color:var(--ink-muted); font-size:13px;">
							ℹ️ <?php esc_html_e( 'Es wird keine E-Mail an den Gast gesendet. Der Status des Aufenthalts wird direkt aktualisiert.', 'sodala-stay-manager' ); ?>
						</div>
					</div>
					<div class="sodastma-modal-footer">
						<button type="button" class="btn btn-secondary body" data-close-modal="sodastma-status-action-modal">
							<?php esc_html_e( 'Abbrechen', 'sodala-stay-manager' ); ?>
						</button>
						<button type="button" class="btn btn-primary body-strong" id="sodastma-action-modal-submit-btn">
							<?php esc_html_e( 'Bestätigen & E-Mail senden', 'sodala-stay-manager' ); ?>
						</button>
					</div>
				</form>
			</div>
		</div>
	<?php endif; ?>

	<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=sodastma' ) ); ?>">&larr; <?php esc_html_e( 'Zurück zum Dashboard', 'sodala-stay-manager' ); ?></a></p>
</div>
