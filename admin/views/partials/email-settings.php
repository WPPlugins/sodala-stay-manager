<?php
/**
 * E-Mail-Einstellungen: Vorlagen-Editor für Gast- und Admin-Benachrichtigungen,
 * zweisprachig (Deutsch/Englisch), HTML/Text-Modus, Variablen-Toolbar,
 * Textbausteine, Live-Validierung und interaktive E-Mail-Vorschau.
 *
 * @package Sodastma
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only email template settings navigation.

$types               = Sodastma_Email::get_types();
$templates           = Sodastma_Email::get_templates();
$default_templates   = Sodastma_Email::get_default_templates();
$placeholders        = Sodastma_Email::get_available_placeholders();
$text_modules        = Sodastma_Email::get_text_modules();
$raw_type               = isset( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '';
$current_type           = '' !== $raw_type && isset( $types[ $raw_type ] ) ? $raw_type : Sodastma_Email::TYPE_GUEST_NEW_RESERVATION;

$notifications_enabled = Sodastma_Email::is_notifications_enabled();
$sender_name         = get_option( 'sodastma_email_sender_name', get_bloginfo( 'name' ) );
$sender_address      = get_option( 'sodastma_email_sender_address', get_option( 'admin_email' ) );
$admin_recipient     = get_option( 'sodastma_email_admin_recipient', get_option( 'admin_email' ) );
$auto_language       = '1' === get_option( 'sodastma_email_auto_language', '1' );
$log_adminmessage    = '1' === (string) get_option( 'sodastma_email_log_adminmessage_to_notes', '0' );
$primary_countries   = Sodastma_Email::get_primary_countries();
$primary_countries_str = Sodastma_Email::get_primary_countries_string();
$base_lang_name      = Sodastma_Email::get_base_language_name();
$base_lang_flag      = Sodastma_Email::get_base_language_flag();

$all_custom_fields   = Sodastma_Custom_Field::all();
$custom_fields_json_data = array();
foreach ( $all_custom_fields as $cf_item ) {
	$custom_fields_json_data[] = array(
		'id'         => (int) $cf_item->id,
		'label'      => $cf_item->label,
		'label_en'   => Sodastma_Translation::get( 'custom_field', $cf_item->id, 'label', 'en_US', $cf_item->label ),
		'field_type' => $cf_item->field_type,
	);
}
?>

<div class="sodastma-email-settings-page sodastma-email-settings-page"
	data-templates="<?php echo esc_attr( wp_json_encode( $templates, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) ); ?>"
	data-default-templates="<?php echo esc_attr( wp_json_encode( $default_templates, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) ); ?>"
	data-text-modules="<?php echo esc_attr( wp_json_encode( $text_modules, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) ); ?>"
	data-current-type="<?php echo esc_attr( $current_type ); ?>"
	data-known-countries="<?php echo esc_attr( wp_json_encode( Sodastma_Email::get_known_countries(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) ); ?>"
	data-custom-fields="<?php echo esc_attr( wp_json_encode( $custom_fields_json_data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) ); ?>"
	data-base-lang-flag="<?php echo esc_attr( $base_lang_flag ); ?>"
	data-base-lang-name="<?php echo esc_attr( $base_lang_name ); ?>"
	data-save-nonce="<?php echo esc_attr( wp_create_nonce( 'sodastma_save_email_settings' ) ); ?>">
	<form method="post" id="sodastma-email-settings-form">
		<?php wp_nonce_field( 'sodastma_save_email_settings' ); ?>
		<input type="hidden" name="sodastma_action" value="save_email_settings" />
		<input type="hidden" name="reset_default_templates" id="sodastma-reset-email-templates-input" value="0" />
		<input type="hidden" name="current_type" id="sodastma-current-email-type" value="<?php echo esc_attr( $current_type ); ?>" />
		<?php
		// Alle Vorlagen als Feldgruppe templates[<typ>][<feld>] mitsenden (nicht als JSON-Feld):
		// PHP muss so kein JSON auf Nutzereingaben dekodieren, sondern bereinigt jedes Feld einzeln.
		// email-settings.js hält die Felder der gerade bearbeiteten Vorlage aktuell. Der Container
		// ist nur ausgeblendet -- Felder in einem hidden-Element werden trotzdem abgeschickt.
		$sodastma_template_fields = array( 'enabled', 'is_html', 'subject', 'body', 'subject_en', 'body_en' );
		?>
		<div id="sodastma-email-templates-fields" hidden>
			<?php foreach ( $templates as $sodastma_tpl_type => $sodastma_tpl_row ) : ?>
				<?php foreach ( $sodastma_template_fields as $sodastma_tpl_field ) : ?>
					<?php $sodastma_tpl_value = ( is_array( $sodastma_tpl_row ) && isset( $sodastma_tpl_row[ $sodastma_tpl_field ] ) && is_scalar( $sodastma_tpl_row[ $sodastma_tpl_field ] ) ) ? (string) $sodastma_tpl_row[ $sodastma_tpl_field ] : ''; ?>
					<?php // Führender Zeilenumbruch nach <textarea>: Browser verschlucken genau einen, ein Body darf also auch selbst mit einem beginnen. ?>
					<textarea name="templates[<?php echo esc_attr( $sodastma_tpl_type ); ?>][<?php echo esc_attr( $sodastma_tpl_field ); ?>]" tabindex="-1" aria-hidden="true">
<?php echo esc_textarea( $sodastma_tpl_value ); ?></textarea>
				<?php endforeach; ?>
			<?php endforeach; ?>
		</div>

		<!-- 1. Grundeinstellungen Card -->
		<div class="sodastma-detail-card sodastma-email-config-card">
			<div class="head">
				<div class="title display-md">
					<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align: middle; margin-right: var(--space-2); color: var(--accent);"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg>
					<?php esc_html_e( 'E-Mail-Grundeinstellungen & Versand', 'sodala-stay-manager' ); ?>
				</div>
			</div>

			<div class="sodastma-email-notifications-toggle-row" style="margin-bottom: var(--space-4); padding-bottom: var(--space-4); border-bottom: 1px solid var(--border);">
				<label class="check-label" style="display:flex; align-items:flex-start; gap:10px; cursor:pointer;">
					<input type="checkbox" name="email_notifications_enabled" id="sodastma-email-notifications-toggle" value="1" <?php checked( $notifications_enabled ); ?> style="margin-top:3px;" />
					<div>
						<div style="font-size: 14px; font-weight: 600; color: var(--ink); margin-bottom: 2px;">
							<?php esc_html_e( 'E-Mail-Benachrichtigungen aktivieren', 'sodala-stay-manager' ); ?>
						</div>
						<p style="margin: 0; color: var(--ink-muted); font-size: 13px; line-height: 1.45;">
							<?php esc_html_e( 'Ist diese Option deaktiviert, werden keine automatischen oder optionalen E-Mails an Gäste gesendet. Die entsprechenden Checkboxen im System (z. B. bei „Zahlung erfassen“, „Aufenthalt bearbeiten“, „Rechnung versenden“) werden automatisch abgewählt und deaktiviert.', 'sodala-stay-manager' ); ?>
						</p>
					</div>
				</label>
			</div>

			<div class="sodastma-email-config-grid">
				<div class="sodastma-email-config-field">
					<label for="sodastma-sender-name"><?php esc_html_e( 'Absender-Name', 'sodala-stay-manager' ); ?></label>
					<input type="text" name="sender_name" id="sodastma-sender-name" value="<?php echo esc_attr( $sender_name ); ?>" placeholder="z. B. Ferienwohnung Musterberg" />
					<span class="help"><?php esc_html_e( 'Name, der beim Empfänger als Absender angezeigt wird.', 'sodala-stay-manager' ); ?></span>
				</div>

				<div class="sodastma-email-config-field">
					<label for="sodastma-sender-address"><?php esc_html_e( 'Absender-E-Mail-Adresse', 'sodala-stay-manager' ); ?></label>
					<input type="email" name="sender_address" id="sodastma-sender-address" value="<?php echo esc_attr( $sender_address ); ?>" placeholder="info@example.com" />
					<span class="help"><?php esc_html_e( 'Antworten des Gasts gehen an diese Adresse. Tipp: Hinterlege eine eigene Absender-Adresse deiner Domain, damit Bestätigungs-E-Mails nicht im Spam-Ordner landen.', 'sodala-stay-manager' ); ?></span>
				</div>

				<div class="sodastma-email-config-field">
					<label for="sodastma-admin-recipient"><?php esc_html_e( 'Admin-Benachrichtigungs-Empfänger', 'sodala-stay-manager' ); ?></label>
					<input type="email" name="admin_recipient" id="sodastma-admin-recipient" value="<?php echo esc_attr( $admin_recipient ); ?>" placeholder="admin@example.com" />
					<span class="help"><?php esc_html_e( 'E-Mail-Adresse für neue Buchungsmeldungen an den Vermieter.', 'sodala-stay-manager' ); ?></span>
				</div>
			</div>

			<div class="sodastma-email-auto-lang-row">
				<label class="check-label">
					<input type="checkbox" name="auto_language" id="sodastma-email-auto-lang-toggle" value="1" <?php checked( $auto_language ); ?> />
					<div>
						<div class="sodastma-email-auto-lang-title" style="font-size: 14px; font-weight: 600; color: var(--ink); margin-bottom: 2px;">
							<?php esc_html_e( 'Automatische Sprachauswahl für Gäste aktivieren', 'sodala-stay-manager' ); ?>
						</div>
						<p id="sodastma-email-auto-lang-desc" style="margin: 0; color: var(--ink-muted); font-size: 13px; line-height: 1.45;">
							<?php
							echo wp_kses(
								sprintf(
									/* translators: 1: Länderliste, 2: Hauptsprachenname */
									__( 'Gäste aus den konfigurierten Ländern (%1$s) erhalten E-Mails automatisch auf %2$s. Allen anderen Gästen wird die englische E-Mail gesendet (sofern eine englische Übersetzung gepflegt ist, sonst als Fallback).', 'sodala-stay-manager' ),
									'<span id="sodastma-auto-lang-countries-text" style="display: inline !important; font-weight: 600; color: var(--ink);">' . esc_html( $primary_countries_str ) . '</span>',
									esc_html( $base_lang_name )
								),
								array(
									'span' => array(
										'id'    => true,
										'style' => true,
									),
								)
							);
							?>
						</p>
					</div>
				</label>

				<div id="sodastma-email-countries-wrap" style="margin-top: var(--space-4); padding-left: 28px; <?php echo $auto_language ? '' : 'display: none;'; ?>">
					<div class="sodastma-email-countries-layout" style="display: flex; gap: var(--space-5); align-items: flex-start; flex-wrap: wrap;">
						<!-- Linke Spalte: Eingabefeld -->
						<div class="sodastma-email-config-field" style="flex: 0 0 320px; max-width: 100%;">
							<label for="sodastma-email-auto-lang-countries" style="font-size: 13px; font-weight: 600; display: block; margin-bottom: 4px;">
								<?php
								/* translators: %s: Sprachname */
								printf( esc_html__( 'Länder für die Hauptsprache (%s)', 'sodala-stay-manager' ), esc_html( $base_lang_name ) );
								?>
							</label>
							<input type="text" name="auto_lang_countries" id="sodastma-email-auto-lang-countries" value="<?php echo esc_attr( $primary_countries_str ); ?>" placeholder="z. B. DE, AT, CH" autocomplete="off" style="text-transform: uppercase;" />
							<span class="help"><?php esc_html_e( 'Kommagetrennte ISO-2 Ländercodes (z. B. DE, AT, CH oder IT).', 'sodala-stay-manager' ); ?></span>
						</div>

						<!-- Rechte Spalte: Erkannte Sprachen/Länder & Validierungsstatus -->
						<div class="sodastma-email-countries-status-col" style="flex: 1 1 360px; min-width: 280px;">
							<div class="caption-strong" style="text-transform: uppercase; letter-spacing: 0.05em; color: var(--ink-muted); margin-bottom: 6px; font-size: 11px;">
								<?php esc_html_e( 'Erkannte Länder & Status', 'sodala-stay-manager' ); ?>
							</div>
							<div id="sodastma-countries-chips" style="display: flex; flex-wrap: wrap; gap: 6px; align-items: center; min-height: 38px;"></div>
							<div id="sodastma-countries-validation-msg" class="caption" style="margin-top: 6px; display: none;"></div>
						</div>
					</div>
				</div>
			</div>

			<div class="sodastma-email-log-adminmessage-row" style="margin-top: var(--space-4); padding-top: var(--space-4); border-top: 1px solid var(--border);">
				<label class="check-label" style="display:flex; align-items:flex-start; gap:10px; cursor:pointer;">
					<input type="checkbox" name="log_adminmessage_to_notes" id="sodastma-email-log-adminmessage-toggle" value="1" <?php checked( $log_adminmessage ); ?> style="margin-top:3px;" />
					<div>
						<div style="font-size: 14px; font-weight: 600; color: var(--ink); margin-bottom: 2px;">
							<?php esc_html_e( 'Antworten ([adminmessage]) mit Zeitstempel im Feld „Nachricht“ speichern', 'sodala-stay-manager' ); ?>
						</div>
						<p style="margin: 0; color: var(--ink-muted); font-size: 13px; line-height: 1.45;">
							<?php esc_html_e( 'Ist diese Option aktiviert, wird jede über den Platzhalter [adminmessage] an den Gast gesendete Antwort automatisch mit Zeitstempel ganz oben in das Feld „Nachricht“ der Reservierung geschrieben (neueste Einträge oben, ältere rutschen nach unten).', 'sodala-stay-manager' ); ?>
						</p>
					</div>
				</label>
			</div>
		</div>

		<!-- 2. Haupt-Editor Card -->
		<div class="sodastma-detail-card" style="margin-bottom: var(--space-4);">
			<div class="head" style="flex-wrap: wrap; gap: var(--space-3); border-bottom: 1px solid var(--border); padding-bottom: var(--space-4);">
				<div>
					<div class="title display-md" style="margin-bottom: var(--space-1);"><?php esc_html_e( 'E-Mail-Vorlagen & Vorlagen-Editor', 'sodala-stay-manager' ); ?></div>
					<p class="body" style="margin: 0; color: var(--ink-muted);"><?php esc_html_e( 'Passe Vorlagen, Betreff und HTML/Text-Inhalte mit Platzhaltern und Textbausteinen an.', 'sodala-stay-manager' ); ?></p>
				</div>

				<div style="display: flex; gap: var(--space-2); align-items: center; flex-wrap: wrap;">
					<button type="button" class="btn btn-secondary body" id="sodastma-btn-new-email-template">
						<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="vertical-align: middle; margin-right: 4px;"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
						<?php esc_html_e( 'Neue Vorlage anlegen', 'sodala-stay-manager' ); ?>
					</button>
					<button type="button" class="btn btn-secondary body" id="sodastma-btn-reset-email-templates"><?php esc_html_e( 'Standard-Vorlagen wiederherstellen', 'sodala-stay-manager' ); ?></button>
				</div>
			</div>

			<!-- Typ- und Steuerungsleiste (angelehnt an Screenshot Einstellungen-E-Mail.png) -->
			<div class="sodastma-email-type-bar">
				<div class="sodastma-email-type-col">
					<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
						<label for="sodastma-email-type-select" style="margin: 0;"><?php esc_html_e( 'Typ der E-Mail', 'sodala-stay-manager' ); ?></label>
						<button type="button" class="btn-ghost caption danger" id="sodastma-btn-delete-custom-template" style="display: none; color: var(--danger); text-decoration: underline; cursor: pointer; padding: 0 4px; font-size: 11px;">
							🗑️ <?php esc_html_e( 'Vorlage löschen', 'sodala-stay-manager' ); ?>
						</button>
					</div>
					<?php
					$system_types = Sodastma_Email::get_system_types();
					$custom_types = Sodastma_Email::get_custom_types();
					?>
					<select id="sodastma-email-type-select">
						<optgroup label="<?php esc_attr_e( 'Standard-Systemvorlagen', 'sodala-stay-manager' ); ?>">
							<?php foreach ( $system_types as $t_id => $t_info ) : ?>
								<option value="<?php echo esc_attr( $t_id ); ?>" <?php selected( $current_type, $t_id ); ?> data-recipient="<?php echo esc_attr( $t_info['recipient'] ); ?>" data-recipient-label="<?php echo esc_attr( $t_info['recipient_label'] ); ?>" data-desc="<?php echo esc_attr( $t_info['description'] ); ?>" data-custom="0">
									<?php echo esc_html( $t_info['name'] ); ?>
								</option>
							<?php endforeach; ?>
						</optgroup>
						<?php if ( ! empty( $custom_types ) ) : ?>
							<optgroup label="<?php esc_attr_e( 'Eigene Vorlagen & Alternativen', 'sodala-stay-manager' ); ?>" id="sodastma-custom-types-optgroup">
								<?php foreach ( $custom_types as $t_id => $t_info ) : ?>
									<option value="<?php echo esc_attr( $t_id ); ?>" <?php selected( $current_type, $t_id ); ?> data-recipient="<?php echo esc_attr( $t_info['recipient'] ); ?>" data-recipient-label="<?php echo esc_attr( $t_info['recipient_label'] ); ?>" data-desc="<?php echo esc_attr( $t_info['description'] ); ?>" data-custom="1" data-category="<?php echo esc_attr( $t_info['category'] ?? 'general' ); ?>" data-category-label="<?php echo esc_attr( $t_info['category_label'] ?? '' ); ?>">
										<?php echo esc_html( $t_info['name'] ); ?> (<?php echo esc_html( $t_info['category_label'] ?? __( 'Alternative', 'sodala-stay-manager' ) ); ?>)
									</option>
								<?php endforeach; ?>
							</optgroup>
						<?php endif; ?>
					</select>
					<div style="display: flex; gap: 6px; align-items: center; margin-top: 6px; flex-wrap: wrap;">
						<span id="sodastma-email-custom-badge" class="badge caption-strong" style="background: rgba(217, 119, 6, 0.15); color: #d97706; display: none; font-size: 11px;"></span>
						<span class="help" id="sodastma-email-type-desc" style="margin: 0;"></span>
					</div>
				</div>

				<div class="sodastma-email-type-col">
					<label><?php esc_html_e( 'Empfänger & Status', 'sodala-stay-manager' ); ?></label>
					<div class="sodastma-email-control-row">
						<span id="sodastma-email-recipient-badge" class="badge b-info caption-strong"></span>
						<label class="check-label">
							<input type="checkbox" id="sodastma-email-active-toggle" />
							<span class="body-strong"><?php esc_html_e( 'Aktiv (automatisch senden)', 'sodala-stay-manager' ); ?></span>
						</label>
					</div>
					<span class="help"><?php esc_html_e( 'Deaktivierte Typen werden bei Systemereignissen nicht versendet.', 'sodala-stay-manager' ); ?></span>
				</div>

				<div class="sodastma-email-type-col">
					<label><?php esc_html_e( 'E-Mail-Format', 'sodala-stay-manager' ); ?></label>
					<div class="sodastma-email-control-row">
						<label class="check-label">
							<input type="radio" name="temp_email_format" id="sodastma-email-format-html" value="1" checked />
							<span><?php esc_html_e( 'HTML E-Mail', 'sodala-stay-manager' ); ?></span>
						</label>
						<label class="check-label">
							<input type="radio" name="temp_email_format" id="sodastma-email-format-plain" value="0" />
							<span><?php esc_html_e( 'Nur Text (Plain Text)', 'sodala-stay-manager' ); ?></span>
						</label>
					</div>
					<span class="help"><?php esc_html_e( 'Im Nur-Text-Modus wird kein HTML gerendert.', 'sodala-stay-manager' ); ?></span>
				</div>
			</div>

			<!-- Zweisprachigkeits-Umschalter -->
			<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: var(--space-3); border-bottom: 2px solid var(--border);">
				<div class="sodastma-email-lang-tabs" style="display: flex; gap: var(--space-1);">
					<button type="button" class="tab active body-strong" id="sodastma-tab-lang-de" data-lang="de" style="padding: var(--space-2) var(--space-4); border: none; background: none; border-bottom: 3px solid var(--accent); cursor: pointer; color: var(--ink);">
						<?php
						/* translators: %s: Sprachname */
						$base_lang_tab_label = sprintf( __( '%s (Standard / Quellsprache)', 'sodala-stay-manager' ), $base_lang_name );
						echo esc_html( $base_lang_flag . ' ' . $base_lang_tab_label );
						?>
					</button>
					<button type="button" class="tab body" id="sodastma-tab-lang-en" data-lang="en" style="padding: var(--space-2) var(--space-4); border: none; background: none; border-bottom: 3px solid transparent; cursor: pointer; color: var(--ink-muted);">
						🇬🇧 <?php esc_html_e( 'Englisch (Optional für internationale Gäste)', 'sodala-stay-manager' ); ?>
					</button>
				</div>

				<div class="caption" style="color: var(--ink-muted); <?php echo $auto_language ? '' : 'display: none;'; ?>" id="sodastma-lang-hint">
					<?php
					/* translators: %1$s: Flagge, %2$s: Sprachname, %3$s: Ländercodes */
					printf( esc_html__( '%1$s %2$s: Standardvorlage für Gäste aus %3$s sowie Admin-E-Mails.', 'sodala-stay-manager' ), esc_html( $base_lang_flag ), esc_html( $base_lang_name ), esc_html( $primary_countries_str ) );
					?>
				</div>
			</div>

			<!-- Betreff-Feld mit Variablen-Unterstützung -->
			<div class="field" style="margin-bottom: var(--space-4);">
				<label class="body-strong" for="sodastma-email-subject-input">
					<?php esc_html_e( 'Betreffzeile', 'sodala-stay-manager' ); ?>
					<span class="caption" style="font-weight: normal; color: var(--ink-muted); margin-left: var(--space-2);"><?php esc_html_e( '(unterstützt Variablen wie #[ID] oder [thename])', 'sodala-stay-manager' ); ?></span>
				</label>
				<div class="input-wrap">
					<input type="text" id="sodastma-email-subject-input" class="input body-strong" style="width: 100%; font-size: var(--text-md);" placeholder="z. B. Neue Reservierung für Ferienwohnung Musterberg (#[ID])" />
				</div>
			</div>

			<!-- Toolbar: Variablen-Chips & Textbausteine -->
			<div class="sodastma-email-toolbar" style="background: var(--surface-100); border: 1px solid var(--border); border-radius: var(--radius-md); padding: var(--space-3); margin-bottom: var(--space-3);">
				<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: var(--space-2); flex-wrap: wrap; gap: var(--space-2);">
					<span class="caption-strong" style="text-transform: uppercase; letter-spacing: 0.05em; color: var(--ink-muted);">
						<?php esc_html_e( 'Variablen & Textbausteine (Klick zum Einfügen an Cursor-Position)', 'sodala-stay-manager' ); ?>
					</span>

					<div style="display: flex; align-items: center; gap: var(--space-2);">
						<select id="sodastma-text-module-select" class="input caption" style="padding: 4px 8px;">
							<option value="">➕ <?php esc_html_e( 'Textbaustein einfügen...', 'sodala-stay-manager' ); ?></option>
							<?php foreach ( $text_modules as $mod_key => $mod_data ) : ?>
								<option value="<?php echo esc_attr( $mod_key ); ?>"><?php echo esc_html( $mod_data['name'] ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				</div>

				<div class="sodastma-variable-chips" style="display: flex; flex-wrap: wrap; gap: 6px;">
					<?php foreach ( $placeholders as $group_key => $group_data ) : ?>
						<?php foreach ( $group_data['tags'] as $tag => $tag_label ) : ?>
							<button type="button" class="btn-chip sodastma-insert-tag-btn caption" data-tag="<?php echo esc_attr( $tag ); ?>" title="<?php echo esc_attr( $tag_label ); ?>" style="cursor: pointer; padding: 4px 8px; border-radius: var(--radius-sm); border: 1px solid var(--border); background: var(--surface-200); color: var(--ink); font-family: monospace;">
								<?php echo esc_html( $tag ); ?>
							</button>
						<?php endforeach; ?>
					<?php endforeach; ?>
				</div>
			</div>

			<!-- Textarea Editor Workspace -->
			<div class="workspace-editor" style="margin-bottom: var(--space-4);">
				<div class="editor-wrap">
					<textarea id="sodastma-email-body-editor" rows="18" spellcheck="false" style="width: 100%; font-family: Consolas, Monaco, 'Courier New', monospace; font-size: 13px; line-height: 1.5; padding: var(--space-3); border-radius: var(--radius-md); border: 1px solid var(--border); background: var(--surface-100); color: var(--ink); box-sizing: border-box;"></textarea>
				</div>
			</div>

			<!-- Live-Validierungs-Banner -->
			<div id="sodastma-email-validator" class="sodastma-validator-box is-valid" style="margin-bottom: var(--space-4); padding: var(--space-3); border-radius: var(--radius-md); border: 1px solid var(--border); background: var(--surface-100);">
				<div class="validator-status-line" style="display: flex; align-items: center; justify-content: space-between; margin-bottom: var(--space-2);">
					<div style="display: flex; align-items: center; gap: var(--space-2);">
						<span id="sodastma-validator-indicator" style="display: inline-block; width: 10px; height: 10px; border-radius: 50%; background: var(--success);"></span>
						<strong id="sodastma-validator-title" class="body-strong"><?php esc_html_e( 'E-Mail-Vorlage ist gültig und einsatzbereit', 'sodala-stay-manager' ); ?></strong>
					</div>
					<span class="badge caption b-neutral"><?php esc_html_e( 'Echtzeit-Validierung', 'sodala-stay-manager' ); ?></span>
				</div>

				<div id="sodastma-email-validator-messages" class="caption" style="color: var(--ink-muted);">
					<span id="sodastma-validator-tag-count"></span>
				</div>
			</div>

			<!-- Speichern & Vorschau Toolbar -->
			<div style="display: flex; align-items: center; gap: var(--space-2); flex-wrap: wrap; margin-bottom: var(--space-3);">
				<button type="submit" class="btn btn-primary body-strong" id="sodastma-btn-save-email"><?php esc_html_e( 'E-Mail-Einstellungen speichern', 'sodala-stay-manager' ); ?></button>

				<div id="sodastma-email-preview-toolbar" style="display: flex; justify-content: space-between; align-items: center; gap: var(--space-3); flex: 1; flex-wrap: wrap;">
					<button type="button" class="btn btn-secondary body-strong" id="sodastma-btn-toggle-email-preview">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align: middle; margin-right: 6px;"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
						<span id="sodastma-preview-btn-label"><?php esc_html_e( 'Live-Vorschau anzeigen', 'sodala-stay-manager' ); ?></span>
					</button>

					<span class="caption" style="color: var(--ink-muted);"><?php esc_html_e( 'Simulation anhand realitätsnaher Beispieldaten (#1042 Max Mustermann)', 'sodala-stay-manager' ); ?></span>
				</div>
			</div>

			<div id="sodastma-email-preview-container" class="preview-box" style="display: none; border: 1px solid var(--border); border-radius: var(--radius-lg); background: var(--surface-200); padding: var(--space-4); margin-bottom: var(--space-4);">
				<div style="border-bottom: 1px solid var(--border); padding-bottom: var(--space-3); margin-bottom: var(--space-3);">
					<div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: var(--space-2);">
						<div>
							<span class="caption-strong" style="color: var(--ink-muted); text-transform: uppercase;"><?php esc_html_e( 'VORSCHAU BETREFF:', 'sodala-stay-manager' ); ?></span>
							<div id="sodastma-preview-subject" class="display-sm" style="margin-top: 4px; color: var(--ink);"></div>
						</div>
						<div id="sodastma-preview-locale-pill" class="badge b-info caption-strong"></div>
					</div>
					<div class="caption" style="color: var(--ink-muted);">
						<span><?php esc_html_e( 'An:', 'sodala-stay-manager' ); ?></span> <strong id="sodastma-preview-to">Max Mustermann &lt;max.mustermann@example.com&gt;</strong>
					</div>
				</div>

				<div style="background: #ffffff; border: 1px solid var(--border); border-radius: var(--radius-md); padding: var(--space-4); min-height: 250px;">
					<div id="sodastma-preview-body" style="font-family: Arial, sans-serif; color: #333333; line-height: 1.6;"></div>
				</div>
			</div>

			<div class="sodastma-email-log-adminmessage-row" style="margin-top: var(--space-4); padding-top: var(--space-4); border-top: 1px solid var(--border);">
				<label class="check-label" style="display:flex; align-items:flex-start; gap:10px; cursor:pointer;">
					<input type="checkbox" name="log_adminmessage_to_notes" id="sodastma-email-log-adminmessage-toggle" value="1" <?php checked( $log_adminmessage ); ?> style="margin-top:3px;" />
					<div>
						<div style="font-size: 14px; font-weight: 600; color: var(--ink); margin-bottom: 2px;">
							<?php esc_html_e( 'Antworten ([adminmessage]) mit Zeitstempel im Feld „Nachricht“ speichern', 'sodala-stay-manager' ); ?>
						</div>
						<p style="margin: 0; color: var(--ink-muted); font-size: 13px; line-height: 1.45;">
							<?php esc_html_e( 'Ist diese Option aktiviert, wird jede über den Platzhalter [adminmessage] an den Gast gesendete Antwort automatisch mit Zeitstempel ganz oben in das Feld „Nachricht“ der Reservierung geschrieben (neueste Einträge oben, ältere rutschen nach unten).', 'sodala-stay-manager' ); ?>
						</p>
					</div>
				</label>
			</div>
		</div>
	</form>
</div>

<!-- Modal: Neue E-Mail-Vorlage anlegen -->
<div class="sodastma-modal-backdrop" id="sodastma-modal-new-template">
	<div class="sodastma-modal-container">
		<div class="sodastma-modal-header">
			<h3 class="sodastma-modal-title">
				<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color: var(--accent);"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg>
				<?php esc_html_e( 'Neue E-Mail-Vorlage anlegen', 'sodala-stay-manager' ); ?>
			</h3>
			<button type="button" class="sodastma-modal-close" data-close-modal="sodastma-modal-new-template">&times;</button>
		</div>
		<form id="sodastma-form-new-template" method="post">
			<?php wp_nonce_field( 'sodastma_save_email_settings' ); ?>
			<input type="hidden" name="sodastma_action" value="create_custom_email_template" />
			<div class="sodastma-modal-body">
				<p class="body" style="color: var(--ink-muted); margin-top: 0; margin-bottom: var(--space-4);">
					<?php esc_html_e( 'Erstelle eine alternative E-Mail-Vorlage (z. B. Bestätigung ohne Anzahlung). Diese kannst du anschließend individuell anpassen und bei Aktionen gezielt auswählen.', 'sodala-stay-manager' ); ?>
				</p>

				<div class="field" style="margin-bottom: var(--space-3);">
					<label class="body-strong" for="sodastma-new-template-name" style="display: block; margin-bottom: 6px;">
						<?php esc_html_e( 'Name der Vorlage', 'sodala-stay-manager' ); ?> <span class="req">*</span>
					</label>
					<input type="text" name="new_template_name" id="sodastma-new-template-name" class="input" placeholder="z. B. Bestätigung ohne Anzahlung" required style="width: 100%; height: 40px;" />
				</div>

				<div class="field" style="margin-bottom: var(--space-3);">
					<label class="body-strong" for="sodastma-new-template-category" style="display: block; margin-bottom: 6px;">
						<?php esc_html_e( 'Einsatzzweck / Alternative zu', 'sodala-stay-manager' ); ?>
					</label>
					<select name="new_template_category" id="sodastma-new-template-category" class="input" style="width: 100%; height: 40px;">
						<?php
						$action_categories = Sodastma_Email::get_action_categories();
						foreach ( $action_categories as $act_key => $act_info ) :
						?>
							<option value="<?php echo esc_attr( $act_key ); ?>" data-default-tpl="<?php echo esc_attr( $act_info['default_tpl'] ); ?>">
								<?php echo esc_html( $act_info['label'] ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<span class="help caption" style="display:block; margin-top: 4px; color: var(--ink-muted);"><?php esc_html_e( 'Bestimmt, bei welchen manuellen Aktionen (Annehmen, Ablehnen, Bearbeiten, Rechnung etc.) diese Vorlage als Auswahl angeboten wird.', 'sodala-stay-manager' ); ?></span>
				</div>

				<div class="field" style="margin-bottom: var(--space-2);">
					<label class="body-strong" for="sodastma-new-template-clone-from" style="display: block; margin-bottom: 6px;">
						<?php esc_html_e( 'Inhalt kopieren von (Ausgangsbasis)', 'sodala-stay-manager' ); ?>
					</label>
					<select name="new_template_clone_from" id="sodastma-new-template-clone-from" class="input" style="width: 100%; height: 40px;">
						<?php foreach ( $types as $t_id => $t_info ) : ?>
							<option value="<?php echo esc_attr( $t_id ); ?>">
								<?php echo esc_html( $t_info['name'] ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>
			<div class="sodastma-modal-footer">
				<button type="button" class="btn btn-secondary body" data-close-modal="sodastma-modal-new-template">
					<?php esc_html_e( 'Abbrechen', 'sodala-stay-manager' ); ?>
				</button>
				<button type="submit" class="btn btn-primary body-strong" id="sodastma-btn-submit-new-template">
					<?php esc_html_e( 'Vorlage erstellen & bearbeiten', 'sodala-stay-manager' ); ?>
				</button>
			</div>
		</form>
	</div>
</div>

