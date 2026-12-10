<?php
/**
 * Formular-Einstellungen: Flexibler Shortcode-/HTML-Editor mit Live-Validierung,
 * 2-Spalten-Anordnung, Tag-Katalog, Pflichtfeld-/Preis-Übersicht und Zeitoptionen.
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$active_template  = Sodastma_Form_Template::get_active_template();
$default_template = Sodastma_Form_Template::get_default_template();
$tag_groups       = Sodastma_Form_Template::get_tag_definitions();
$validation       = Sodastma_Form_Template::validate_template( $active_template );
$custom_fields    = class_exists( 'Sodastma_Custom_Field' ) ? Sodastma_Custom_Field::all() : array();

$show_arrival_time   = '1' === get_option( 'sodastma_show_arrival_time', '' );
$show_departure_time = '1' === get_option( 'sodastma_show_departure_time', '' );
$checkin_time        = get_option( 'sodastma_checkin_time', '15:00' ) ?: '15:00';
$checkout_time       = get_option( 'sodastma_checkout_time', '11:00' ) ?: '11:00';
$calendar_months     = (int) get_option( 'sodastma_calendar_months', 2 );
$form_width          = Sodastma_Shortcodes::get_form_width();
?>

<div class="sodastma-form-settings-page">
	<div class="sodastma-template-editor" style="max-width: 1080px; position: static;">
		<form method="post" id="sodastma-form-settings-form">
			<?php wp_nonce_field( 'sodastma_save_form_settings' ); ?>
			<input type="hidden" name="sodastma_action" value="save_form_settings" />
			<input type="hidden" name="reset_default_template" id="sodastma-reset-default-input" value="0" />

			<div class="sodastma-editor-header" style="margin-bottom: var(--space-4);">
				<p class="title display-md" style="margin: 0 0 var(--space-2);"><?php esc_html_e( 'Formular-Editor & Vorlage', 'sodala-stay-manager' ); ?></p>
				<p class="body" style="color: var(--ink-muted); margin: 0 0 var(--space-2);"><?php esc_html_e( 'Gestalte das Buchungsformular voll flexibel mit 2-spaltiger Anordnung, Pflichtfeldern und direkter Auswirkung auf den Preis. Klicke rechts auf einen Tag, um ihn einzufügen.', 'sodala-stay-manager' ); ?></p>
				<p class="body" style="color: var(--ink-muted); margin: 0;">
					<?php
					printf(
						/* translators: %s: Shortcode [sodastma_booking] */
						esc_html__( 'Dieses Formular kann mit dem Shortcode %s in eine Seite eingebunden werden.', 'sodala-stay-manager' ),
						'<code style="background: var(--surface-300); padding: 2px 6px; border-radius: var(--radius-sm); font-size: 13px; font-weight: 600; color: var(--ink);">[sodastma_booking]</code>'
					);
					?>
				</p>
			</div>

			<!-- Live-Validierungs-Banner -->
			<div id="sodastma-form-validator" class="sodastma-validator-box <?php echo $validation['valid'] ? 'is-valid' : 'is-invalid'; ?>">
				<div class="validator-status-line">
					<span class="status-indicator"></span>
					<strong class="validator-title">
						<?php echo $validation['valid'] ? esc_html__( 'Formular ist gültig und einsatzbereit', 'sodala-stay-manager' ) : esc_html__( 'Achtung: Erforderliche Pflichtfelder fehlen', 'sodala-stay-manager' ); ?>
					</strong>
					<span class="validator-badge caption"><?php esc_html_e( 'Echtzeit-Validierung', 'sodala-stay-manager' ); ?></span>
				</div>

				<div class="validator-checklist">
					<span class="check-pill <?php echo $validation['has_arrival'] ? 'checked' : 'missing'; ?>" data-field="arrival">
						<span class="icon"><?php echo $validation['has_arrival'] ? '✓' : '✕'; ?></span> <?php esc_html_e( 'Anreise [arrival]', 'sodala-stay-manager' ); ?>
					</span>
					<span class="check-pill <?php echo $validation['has_departure'] ? 'checked' : 'missing'; ?>" data-field="departure">
						<span class="icon"><?php echo $validation['has_departure'] ? '✓' : '✕'; ?></span> <?php esc_html_e( 'Abreise [departure]', 'sodala-stay-manager' ); ?>
					</span>
					<span class="check-pill <?php echo $validation['has_name'] ? 'checked' : 'missing'; ?>" data-field="name">
						<span class="icon"><?php echo $validation['has_name'] ? '✓' : '✕'; ?></span> <?php esc_html_e( 'Name [name]', 'sodala-stay-manager' ); ?>
					</span>
					<span class="check-pill <?php echo $validation['has_email'] ? 'checked' : 'missing'; ?>" data-field="email">
						<span class="icon"><?php echo $validation['has_email'] ? '✓' : '✕'; ?></span> <?php esc_html_e( 'E-Mail [email]', 'sodala-stay-manager' ); ?>
					</span>
					<span class="check-pill <?php echo $validation['has_submit'] ? 'checked' : 'missing'; ?>" data-field="submit">
						<span class="icon"><?php echo $validation['has_submit'] ? '✓' : '✕'; ?></span> <?php esc_html_e( 'Absenden [submit]', 'sodala-stay-manager' ); ?>
					</span>
					<span class="check-pill <?php echo $validation['has_price'] ? 'checked' : 'warning'; ?>" data-field="price">
						<span class="icon"><?php echo $validation['has_price'] ? '✓' : '!'; ?></span> <?php esc_html_e( 'Live-Preis [price]', 'sodala-stay-manager' ); ?>
					</span>
				</div>

				<div id="sodastma-validator-messages" class="validator-messages caption">
					<?php foreach ( $validation['errors'] as $err ) : ?>
						<p class="msg-error">• <?php echo esc_html( $err ); ?></p>
					<?php endforeach; ?>
					<?php foreach ( $validation['warnings'] as $warn ) : ?>
						<p class="msg-warning">• <?php echo esc_html( $warn ); ?></p>
					<?php endforeach; ?>
				</div>
			</div>

			<!-- Editor & Tag-Katalog 2-Spalten-Layout -->
			<div class="sodastma-editor-workspace">
				<!-- Linke Spalte: Textarea Editor & Controls -->
				<div class="workspace-editor">
					<div class="editor-wrap">
						<textarea id="sodastma-form-template-editor" name="form_template" rows="18" spellcheck="false" data-default="<?php echo esc_attr( $default_template ); ?>"><?php echo esc_textarea( $active_template ); ?></textarea>
					</div>

					<div class="editor-actions" style="margin-top: var(--space-3); display: flex; gap: var(--space-3); align-items: center; justify-content: space-between; flex-wrap: wrap;">
						<div style="display: flex; gap: var(--space-2); align-items: center;">
							<button type="submit" class="btn btn-primary body-strong" id="sodastma-btn-save-form"><?php esc_html_e( 'Formular speichern', 'sodala-stay-manager' ); ?></button>
							<button type="button" class="btn btn-secondary body" id="sodastma-btn-reset-template"><?php esc_html_e( 'Standard-Vorlage laden', 'sodala-stay-manager' ); ?></button>
						</div>
						<div>
							<button type="button" class="btn-ghost body-strong" id="sodastma-btn-toggle-preview"><?php esc_html_e( 'Live-Vorschau anzeigen', 'sodala-stay-manager' ); ?></button>
						</div>
					</div>

					<!-- Vorschau-Box (standardmäßig eingeklappt) -->
					<div id="sodastma-form-preview-box" class="preview-box" style="display: none; margin-top: var(--space-4);">
						<div class="preview-header">
							<span class="body-strong"><?php esc_html_e( 'Vorschau des Formulars', 'sodala-stay-manager' ); ?></span>
							<span class="caption" style="color: var(--ink-muted);"><?php esc_html_e( '(Simulation anhand der aktuellen Vorlage)', 'sodala-stay-manager' ); ?></span>
						</div>
						<div id="sodastma-form-preview-render" class="preview-content">
							<!-- Wird dynamisch per JS befüllt -->
						</div>
					</div>
				</div>

				<!-- Rechte Spalte: Tag-Katalog mit Klick-Einfügen -->
				<div class="workspace-catalog">
					<div class="catalog-card">
						<div class="catalog-head">
							<p class="body-strong" style="margin: 0;"><?php esc_html_e( 'Tag-Katalog', 'sodala-stay-manager' ); ?></p>
							<span class="caption" style="color: var(--ink-muted);"><?php esc_html_e( 'Klick zum Einfügen', 'sodala-stay-manager' ); ?></span>
						</div>

						<div class="catalog-sections">
							<?php foreach ( $tag_groups as $group_key => $group ) : ?>
								<div class="catalog-group">
									<p class="group-title label"><?php echo esc_html( $group['title'] ); ?></p>
									<div class="group-tags">
										<?php foreach ( $group['items'] as $item ) : ?>
											<button type="button" class="tag-insert-btn" data-insert="<?php echo esc_attr( $item['tag'] ); ?>" title="<?php echo esc_attr( $item['desc'] ); ?>">
												<span class="tag-code"><?php echo esc_html( $item['tag'] ); ?></span>
												<span class="tag-name"><?php echo esc_html( $item['label'] ); ?></span>
												<?php if ( $item['is_required'] ) : ?>
													<span class="tag-badge req" title="<?php esc_attr_e( 'Pflichtfeld', 'sodala-stay-manager' ); ?>">*</span>
												<?php endif; ?>
												<?php if ( $item['affects_price'] ) : ?>
													<span class="tag-badge price" title="<?php esc_attr_e( 'Auswirkung auf den Preis', 'sodala-stay-manager' ); ?>">€</span>
												<?php endif; ?>
											</button>
										<?php endforeach; ?>
										<?php if ( 'custom' === $group_key && empty( $custom_fields ) ) : ?>
											<div class="sodastma-catalog-empty-hint" style="padding: 4px 0 2px; font-style: italic; color: var(--ink-muted); font-size: 12px; line-height: 1.4;">
												<?php esc_html_e( 'Noch keine benutzerdefinierten Felder vorhanden. Diese müssen zuerst definiert werden.', 'sodala-stay-manager' ); ?>
												<div style="margin-top: 4px;">
													<a href="<?php echo esc_url( admin_url( 'admin.php?page=sodastma-settings&tab=custom-fields' ) ); ?>" style="color: var(--brand); text-decoration: underline; font-style: normal; font-weight: 500;">
														&rarr; <?php esc_html_e( 'Benutzerdefinierte Felder', 'sodala-stay-manager' ); ?>
													</a>
												</div>
											</div>
										<?php endif; ?>
									</div>
								</div>
							<?php endforeach; ?>
						</div>
					</div>
				</div>
			</div>

			<!-- Übersichtstabelle: Pflichtfelder & Auswirkung auf den Preis -->
			<div class="sodastma-fields-overview" style="margin-top: var(--space-6); padding-top: var(--space-5); border-top: 1px solid var(--border);">
				<p class="title display-md" style="margin: 0 0 var(--space-2);"><?php esc_html_e( 'Übersicht: Pflichtfelder & direkte Auswirkung auf den Preis', 'sodala-stay-manager' ); ?></p>
				<p class="body" style="color: var(--ink-muted); margin: 0 0 var(--space-4);"><?php esc_html_e( 'Alle verfügbaren Felder im Überblick. Felder mit Preis-Auswirkung aktualisieren den Live-Preis sofort bei Auswahl oder Eingabe des Gasts.', 'sodala-stay-manager' ); ?></p>

				<table class="sodastma-table body" style="width: 100%; border-collapse: collapse;">
					<thead>
						<tr style="border-bottom: 2px solid var(--border); text-align: left;">
							<th style="padding: 10px 8px;"><?php esc_html_e( 'Feldname', 'sodala-stay-manager' ); ?></th>
							<th style="padding: 10px 8px;"><?php esc_html_e( 'Shortcode', 'sodala-stay-manager' ); ?></th>
							<th style="padding: 10px 8px;"><?php esc_html_e( 'Pflichtfeld?', 'sodala-stay-manager' ); ?></th>
							<th style="padding: 10px 8px;"><?php esc_html_e( 'Auswirkung auf den Preis', 'sodala-stay-manager' ); ?></th>
							<th style="padding: 10px 8px;"><?php esc_html_e( 'Funktion / Beschreibung', 'sodala-stay-manager' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
						foreach ( $tag_groups as $group ) {
							foreach ( $group['items'] as $item ) {
								if ( in_array( $item['tag'], array( '[row]...[/row]', '[col]...[/col]', '[section title="Persönliche Informationen"]' ), true ) ) {
									continue;
								}
								?>
								<tr style="border-bottom: 1px solid var(--border);">
									<td style="padding: 10px 8px; font-weight: 600;"><?php echo esc_html( $item['label'] ); ?></td>
									<td style="padding: 10px 8px;"><code style="background: var(--surface-300); padding: 2px 6px; border-radius: var(--radius-sm); font-size: 13px;"><?php echo esc_html( $item['tag'] ); ?></code></td>
									<td style="padding: 10px 8px;">
										<?php if ( $item['is_required'] ) : ?>
											<span class="badge b-danger" style="font-size: 12px; padding: 2px 8px;"><?php esc_html_e( 'Ja (Pflichtfeld)', 'sodala-stay-manager' ); ?></span>
										<?php else : ?>
											<span class="caption" style="color: var(--ink-muted);"><?php esc_html_e( 'Nein (Optional)', 'sodala-stay-manager' ); ?></span>
										<?php endif; ?>
									</td>
									<td style="padding: 10px 8px;">
										<?php if ( $item['affects_price'] ) : ?>
											<span class="badge b-success" style="font-size: 12px; padding: 2px 8px; font-weight: 600;"><?php echo esc_html( $item['price_desc'] ); ?></span>
										<?php else : ?>
											<span class="caption" style="color: var(--ink-muted);"><?php esc_html_e( 'Keine Preiswirkung', 'sodala-stay-manager' ); ?></span>
										<?php endif; ?>
									</td>
									<td style="padding: 10px 8px; color: var(--ink-muted); font-size: 13px;"><?php echo esc_html( $item['desc'] ); ?></td>
								</tr>
								<?php
							}
						}
						?>
					</tbody>
				</table>
			</div>
		</form>
	</div>

	<!-- Datums- & Uhrzeit-Einstellungen (Check-in/Check-out) -->
	<div class="sodastma-filter-editor" style="max-width: 1080px; margin-top: var(--space-6); position: static;">
		<form method="post" id="sodastma-time-settings-form">
			<?php wp_nonce_field( 'sodastma_save_form_settings' ); ?>
			<input type="hidden" name="sodastma_action" value="save_form_settings" />

			<div class="sodastma-time-settings">
				<p class="title display-md" style="margin: 0 0 var(--space-2);"><?php esc_html_e( 'Standardzeiten & Zeitanzeige', 'sodala-stay-manager' ); ?></p>
				<p class="body" style="color: var(--ink-muted); margin: 0 0 var(--space-4);"><?php esc_html_e( 'Ankunft und Abreise werden standardmäßig über den Kalender gewählt. Die Uhrzeit kann optional im Formular angezeigt werden -- andernfalls gilt automatisch die hier hinterlegte Standardzeit.', 'sodala-stay-manager' ); ?></p>

				<div class="row2" style="max-width: 520px; margin-bottom: var(--space-4);">
					<div>
						<label class="label"><?php esc_html_e( 'Angezeigte Kalendermonate', 'sodala-stay-manager' ); ?></label>
						<input type="number" name="calendar_months" min="1" max="6" value="<?php echo esc_attr( $calendar_months ); ?>" />
						<p class="caption" style="color: var(--ink-muted); margin: var(--space-1) 0 0;"><?php esc_html_e( 'Wie viele Monate der Gäste-Kalender initial nebeneinander zeigt.', 'sodala-stay-manager' ); ?></p>
					</div>
					<div>
						<label class="label"><?php esc_html_e( 'Formular- & Kalenderbreite', 'sodala-stay-manager' ); ?></label>
						<select name="form_width">
							<option value="640px" <?php selected( $form_width, '640px' ); ?>><?php esc_html_e( 'Kompakt (640 px – Standard)', 'sodala-stay-manager' ); ?></option>
							<option value="800px" <?php selected( $form_width, '800px' ); ?>><?php esc_html_e( 'Mittel (800 px)', 'sodala-stay-manager' ); ?></option>
							<option value="960px" <?php selected( $form_width, '960px' ); ?>><?php esc_html_e( 'Breit (960 px)', 'sodala-stay-manager' ); ?></option>
							<option value="100%" <?php selected( $form_width, '100%' ); ?>><?php esc_html_e( 'Volle Seitenbreite (100 %)', 'sodala-stay-manager' ); ?></option>
						</select>
						<p class="caption" style="color: var(--ink-muted); margin: var(--space-1) 0 0;"><?php esc_html_e( 'Maximale Breite auf der Website. Kann per Shortcode (z. B. width="100%") übersteuert werden.', 'sodala-stay-manager' ); ?></p>
					</div>
				</div>

				<div class="row2" style="max-width: 520px; margin-bottom: var(--space-4);">
					<div>
						<label class="label"><?php esc_html_e( 'Check-in Standardzeit', 'sodala-stay-manager' ); ?></label>
						<input type="time" name="checkin_time" value="<?php echo esc_attr( $checkin_time ); ?>" />
					</div>
					<div>
						<label class="label"><?php esc_html_e( 'Check-out Standardzeit', 'sodala-stay-manager' ); ?></label>
						<input type="time" name="checkout_time" value="<?php echo esc_attr( $checkout_time ); ?>" />
					</div>
				</div>

				<div class="sodastma-radio-group" style="margin-bottom: var(--space-4);">
					<label class="body">
						<input type="checkbox" name="show_arrival_time" value="1" <?php checked( $show_arrival_time ); ?> />
						<?php esc_html_e( 'Ankunftszeit im Formular abfragen (statt nur Standardzeit zu verwenden)', 'sodala-stay-manager' ); ?>
					</label>
					<label class="body">
						<input type="checkbox" name="show_departure_time" value="1" <?php checked( $show_departure_time ); ?> />
						<?php esc_html_e( 'Abreisezeit im Formular abfragen (statt nur Standardzeit zu verwenden)', 'sodala-stay-manager' ); ?>
					</label>
				</div>

				<p>
					<button type="submit" class="btn btn-primary body-strong"><?php esc_html_e( 'Einstellungen speichern', 'sodala-stay-manager' ); ?></button>
				</p>
			</div>
		</form>
	</div>
</div>
