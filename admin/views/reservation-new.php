<?php
/**
 * Neue Buchung manuell anlegen (Admin) -- Standard ist "Ausstehend" (damit daraus die Annehmen-/
 * Ablehnen-E-Mail versendet werden kann), optional direkt als "Angenommen" wählbar.
 * Struktur bewusst an reservation-detail.php (Bearbeiten-Modus) angelehnt.
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Prepopulating reservation form from query parameters.

// Nach einem gescheiterten Anlegeversuch (Zeitraum belegt) liegen die zuletzt eingegebenen
// Formulardaten + die konkret belegten Tage in einem kurzlebigen Transient -- siehe
// Sodastma_Admin::redirect_reservation_new_unavailable(). So bleibt das Formular nach dem
// Redirect gefüllt, statt komplett leer zu erscheinen.
$retry_key    = Sodastma_Admin::reservation_new_retry_transient_key();
$retry        = get_transient( $retry_key );
if ( $retry ) {
	delete_transient( $retry_key );
}
$retry_post   = is_array( $retry ) && ! empty( $retry['post'] ) ? $retry['post'] : array();
$blocked_days = is_array( $retry ) && ! empty( $retry['blocked_days'] ) ? $retry['blocked_days'] : array();

$resources          = Sodastma_Resource::all();
$preselect_resource = isset( $retry_post['resource_id'] ) ? absint( $retry_post['resource_id'] ) : ( isset( $_GET['resource_id'] ) ? absint( wp_unslash( $_GET['resource_id'] ) ) : ( $resources ? $resources[0]->id : 0 ) );
$preset_arrival     = isset( $retry_post['arrival'] ) ? sanitize_text_field( $retry_post['arrival'] ) : ( isset( $_GET['arrival'] ) ? sanitize_text_field( wp_unslash( $_GET['arrival'] ) ) : '' );
$preset_departure   = isset( $retry_post['departure'] ) ? sanitize_text_field( $retry_post['departure'] ) : ( isset( $_GET['departure'] ) ? sanitize_text_field( wp_unslash( $_GET['departure'] ) ) : '' );
$preset_unit_id     = ! empty( $retry_post['unit_id'] ) ? absint( $retry_post['unit_id'] ) : ( isset( $_GET['unit_id'] ) ? absint( wp_unslash( $_GET['unit_id'] ) ) : 0 );

$preset_guest_name    = isset( $retry_post['guest_name'] ) ? sanitize_text_field( $retry_post['guest_name'] ) : '';
$preset_guest_email   = isset( $retry_post['guest_email'] ) ? sanitize_text_field( $retry_post['guest_email'] ) : '';
$preset_adults        = isset( $retry_post['adults'] ) ? max( 1, (int) $retry_post['adults'] ) : 2;
$preset_children      = isset( $retry_post['children'] ) ? max( 0, (int) $retry_post['children'] ) : 0;
$preset_guest_street  = isset( $retry_post['guest_street'] ) ? sanitize_text_field( $retry_post['guest_street'] ) : '';
$preset_guest_zip     = isset( $retry_post['guest_zip'] ) ? sanitize_text_field( $retry_post['guest_zip'] ) : '';
$preset_guest_city    = isset( $retry_post['guest_city'] ) ? sanitize_text_field( $retry_post['guest_city'] ) : '';
$preset_guest_country = isset( $retry_post['guest_country'] ) ? sanitize_text_field( $retry_post['guest_country'] ) : 'DE';
$preset_notes         = isset( $retry_post['notes'] ) ? sanitize_textarea_field( $retry_post['notes'] ) : '';
$preset_status        = isset( $retry_post['status'] ) && 'approved' === $retry_post['status'] ? 'approved' : 'pending';

$units_for_resource = $preselect_resource ? Sodastma_Resource::units_for( $preselect_resource ) : array();

$retry_active_field_ids = array_map( 'intval', (array) ( $retry_post['active_custom_fields'] ?? array() ) );
$retry_custom_values    = (array) ( $retry_post['custom'] ?? array() );

$all_system_fields      = Sodastma_Custom_Field::all();
$active_custom_fields   = array();
$inactive_custom_fields = array();

foreach ( $all_system_fields as $f ) {
	$type_label   = Sodastma_Custom_Field::TYPE_TEXT === $f->field_type ? __( 'Text', 'sodala-stay-manager' ) : ( Sodastma_Custom_Field::TYPE_CHECKBOX === $f->field_type ? __( 'Checkbox', 'sodala-stay-manager' ) : __( 'Auswahl', 'sodala-stay-manager' ) );
	$addon_info   = (float) $f->price_addon > 0 ? ' · +' . Sodastma_Ajax::format_price( $f->price_addon ) : '';
	$f->opt_label = $f->label . ' (' . $type_label . $addon_info . ')';

	$is_retry_active     = in_array( $f->id, $retry_active_field_ids, true );
	$f->current_value    = $is_retry_active ? sanitize_text_field( $retry_custom_values[ $f->id ] ?? '' ) : '';
	$f->is_active        = $is_retry_active;

	if ( $is_retry_active ) {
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
		<button type="button" class="sodastma-remove-field-btn" title="<?php esc_attr_e( 'Feld von Reservierung entfernen', 'sodala-stay-manager' ); ?>" aria-label="<?php esc_attr_e( 'Feld entfernen', 'sodala-stay-manager' ); ?>">
			<svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="4" y1="4" x2="12" y2="12"></line><line x1="12" y1="4" x2="4" y2="12"></line></svg>
		</button>
	</div>
	<?php
};
?>
<div class="wrap sodastma-admin sodastma-admin">
	<h1 class="display-lg"><?php esc_html_e( 'Neuer Aufenthalt', 'sodala-stay-manager' ); ?></h1>

	<?php if ( isset( $_GET['error'] ) && 'unavailable' === $_GET['error'] ) : ?>
		<p class="sodastma-notice error body" style="color:var(--danger);">
			<?php esc_html_e( 'Für den gewählten Zeitraum ist keine Einheit mehr frei.', 'sodala-stay-manager' ); ?>
			<?php if ( ! empty( $blocked_days ) ) : ?>
				<br />
				<?php
				$blocked_days_formatted = array_map(
					function ( $d ) {
						return date_i18n( 'd.m.Y', strtotime( $d ) );
					},
					$blocked_days
				);
				echo esc_html(
					sprintf(
						/* translators: %s: Liste der belegten Daten, z. B. "12.11.2026, 13.11.2026" */
						__( 'Bereits belegt an: %s', 'sodala-stay-manager' ),
						implode( ', ', $blocked_days_formatted )
					)
				);
				?>
			<?php endif; ?>
		</p>
	<?php endif; ?>

	<div class="sodastma-detail-card">
		<form method="post" class="sodastma-edit-form body">
			<?php wp_nonce_field( 'sodastma_create_manual_reservation' ); ?>
			<input type="hidden" name="sodastma_action" value="create_manual_reservation" />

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
								<input type="text" name="guest_name" required value="<?php echo esc_attr( $preset_guest_name ); ?>" />
							</div>
							<div class="field">
								<label><?php esc_html_e( 'E-Mail-Adresse', 'sodala-stay-manager' ); ?> <span class="req">*</span></label>
								<input type="email" name="guest_email" required value="<?php echo esc_attr( $preset_guest_email ); ?>" />
							</div>
						</div>
					</div>

					<!-- Sektion: Aufenthalt, Personen & Einteilung -->
					<div class="sodastma-edit-section">
						<div class="sodastma-edit-section-header">
							<h3 class="sodastma-edit-section-title">
								<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
								<?php esc_html_e( 'Aufenthalt & Einteilung', 'sodala-stay-manager' ); ?>
							</h3>
						</div>
						<div class="sodastma-form-grid">
							<div class="field col-span-2">
								<label><?php esc_html_e( 'Ressource', 'sodala-stay-manager' ); ?> <span class="req">*</span></label>
								<select name="resource_id" id="sodastma-new-res-resource" required>
									<?php foreach ( $resources as $resource ) : ?>
										<option value="<?php echo esc_attr( $resource->id ); ?>" <?php selected( $preselect_resource, $resource->id ); ?>><?php echo esc_html( $resource->title ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<div class="field">
								<label><?php esc_html_e( 'Anreise', 'sodala-stay-manager' ); ?> <span class="req">*</span></label>
								<div class="sodastma-date-field">
									<input type="date" name="arrival" required value="<?php echo esc_attr( $preset_arrival ); ?>" />
									<div class="sodastma-date-stepper">
										<button type="button" class="sodastma-date-step" data-step="1" aria-label="<?php esc_attr_e( 'Einen Tag später', 'sodala-stay-manager' ); ?>">▲</button>
										<button type="button" class="sodastma-date-step" data-step="-1" aria-label="<?php esc_attr_e( 'Einen Tag früher', 'sodala-stay-manager' ); ?>">▼</button>
									</div>
								</div>
							</div>
							<div class="field">
								<label><?php esc_html_e( 'Abreise', 'sodala-stay-manager' ); ?> <span class="req">*</span></label>
								<div class="sodastma-date-field">
									<input type="date" name="departure" required value="<?php echo esc_attr( $preset_departure ); ?>" />
									<div class="sodastma-date-stepper">
										<button type="button" class="sodastma-date-step" data-step="1" aria-label="<?php esc_attr_e( 'Einen Tag später', 'sodala-stay-manager' ); ?>">▲</button>
										<button type="button" class="sodastma-date-step" data-step="-1" aria-label="<?php esc_attr_e( 'Einen Tag früher', 'sodala-stay-manager' ); ?>">▼</button>
									</div>
								</div>
							</div>
							<div class="field">
								<label><?php esc_html_e( 'Erwachsene', 'sodala-stay-manager' ); ?></label>
								<input type="number" min="1" name="adults" value="<?php echo esc_attr( $preset_adults ); ?>" />
							</div>
							<div class="field">
								<label><?php esc_html_e( 'Kinder', 'sodala-stay-manager' ); ?></label>
								<input type="number" min="0" name="children" value="<?php echo esc_attr( $preset_children ); ?>" />
							</div>
							<div class="field col-span-2" id="sodastma-new-res-unit-wrap">
								<label><?php esc_html_e( 'Zugeordnete Einheit (Zimmer / Wohnung)', 'sodala-stay-manager' ); ?></label>
								<select name="unit_id">
									<option value=""><?php esc_html_e( 'Automatisch zuweisen', 'sodala-stay-manager' ); ?></option>
									<?php foreach ( $units_for_resource as $u ) : ?>
										<option value="<?php echo esc_attr( $u->id ); ?>" <?php selected( $preset_unit_id, (int) $u->id ); ?>><?php echo esc_html( $u->label ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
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
								<input type="text" name="guest_street" value="<?php echo esc_attr( $preset_guest_street ); ?>" />
							</div>
							<div class="field">
								<label><?php esc_html_e( 'Postleitzahl', 'sodala-stay-manager' ); ?></label>
								<input type="text" name="guest_zip" value="<?php echo esc_attr( $preset_guest_zip ); ?>" />
							</div>
							<div class="field">
								<label><?php esc_html_e( 'Stadt / Ort', 'sodala-stay-manager' ); ?></label>
								<input type="text" name="guest_city" value="<?php echo esc_attr( $preset_guest_city ); ?>" />
							</div>
							<div class="field col-span-2">
								<label><?php esc_html_e( 'Land (Ländercode)', 'sodala-stay-manager' ); ?></label>
								<input type="text" name="guest_country" maxlength="2" value="<?php echo esc_attr( $preset_guest_country ); ?>" style="max-width: 140px;" />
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
							<textarea name="notes" rows="3" placeholder="<?php esc_attr_e( 'Optionale Anmerkungen des Gasts oder interne Notizen...', 'sodala-stay-manager' ); ?>"><?php echo esc_textarea( $preset_notes ); ?></textarea>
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
							<?php esc_html_e( 'Keine Zusatzfelder für diese Reservierung hinterlegt.', 'sodala-stay-manager' ); ?>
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
							<?php esc_html_e( 'Im System vorhandene Felder dieser Reservierung zuordnen:', 'sodala-stay-manager' ); ?>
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
						<div class="field">
							<label><?php esc_html_e( 'Status des Aufenthalts', 'sodala-stay-manager' ); ?></label>
							<select name="status" style="width:100%; height:38px; font-size:13px;">
								<option value="pending" <?php selected( 'pending', $preset_status ); ?>><?php esc_html_e( 'Ausstehend', 'sodala-stay-manager' ); ?></option>
								<option value="approved" <?php selected( 'approved', $preset_status ); ?>><?php esc_html_e( 'Angenommen', 'sodala-stay-manager' ); ?></option>
							</select>
							<span class="caption" style="color:var(--ink-muted);"><?php esc_html_e( 'Nur aus „Ausstehend“ heraus kann anschließend die Annehmen-/Ablehnen-E-Mail an den Gast versendet werden.', 'sodala-stay-manager' ); ?></span>
						</div>
					</div>

					<!-- Karte: Speichern & Aktionen -->
					<div class="sodastma-sidebar-card">
						<p class="caption" style="color:var(--ink-muted); margin:0 0 12px 0;">
							<?php esc_html_e( 'Der Gesamtpreis wird automatisch anhand der aktuellen Saisonpreise und gewählten Zusatzmerkmale berechnet.', 'sodala-stay-manager' ); ?>
						</p>
						<button type="submit" class="btn btn-primary body-strong" style="width:100%; justify-content:center; height:42px; font-size:15px;">
							<?php esc_html_e( 'Aufenthalt anlegen', 'sodala-stay-manager' ); ?>
						</button>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=sodastma' ) ); ?>" class="btn btn-secondary body-strong" style="width:100%; justify-content:center; height:38px; margin-top:8px;">
							<?php esc_html_e( 'Abbrechen', 'sodala-stay-manager' ); ?>
						</a>
					</div>
				</div>
			</div>
		</form>
	</div>
</div>
