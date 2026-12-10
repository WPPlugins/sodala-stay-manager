<?php
/**
 * Allgemeine Einstellungen: Format (Währung, Datum, Zeit), Darstellung (Theme) & Verfügbarkeit.
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$currency            = get_option( 'sodastma_currency', 'EUR' );
$currency_symbol     = get_option( 'sodastma_currency_symbol', '€' );
$currency_position   = get_option( 'sodastma_currency_position', 'after' );
$currency_space      = '0' !== get_option( 'sodastma_currency_space', '1' );
$thousand_sep        = get_option( 'sodastma_thousand_separator', '.' );
$decimal_sep         = get_option( 'sodastma_decimal_separator', ',' );
$decimal_places      = (int) get_option( 'sodastma_decimal_places', 2 );

$date_format         = get_option( 'sodastma_date_format', 'd.m.Y' );
$time_format         = get_option( 'sodastma_time_format', 'H:i' );
$enable_time         = '0' !== get_option( 'sodastma_enable_time', '1' );
$dashboard_revenue_stats_enabled = '0' !== get_option( 'sodastma_dashboard_revenue_stats_enabled', '1' );
$dashboard_timeline_show_free_row = '0' !== get_option( 'sodastma_dashboard_timeline_show_free_row', '1' );

$current_theme       = Sodastma_Admin::get_theme_setting();
$primary_color       = Sodastma_Admin::get_primary_color();

$max_concurrent      = (int) get_option( 'sodastma_global_max_concurrent_bookings', 0 );

$currencies = array(
	'EUR' => array( 'name' => __( 'Euro (€)', 'sodala-stay-manager' ), 'symbol' => '€' ),
	'USD' => array( 'name' => __( 'US-Dollar ($)', 'sodala-stay-manager' ), 'symbol' => '$' ),
	'CHF' => array( 'name' => __( 'Schweizer Franken (CHF)', 'sodala-stay-manager' ), 'symbol' => 'CHF' ),
	'GBP' => array( 'name' => __( 'Britisches Pfund (£)', 'sodala-stay-manager' ), 'symbol' => '£' ),
	'CUSTOM' => array( 'name' => __( 'Benutzerdefiniert…', 'sodala-stay-manager' ), 'symbol' => $currency_symbol ),
);

$date_formats = array(
	'd.m.Y' => wp_date( 'd.m.Y' ) . ' (z. B. 25.10.2026)',
	'Y-m-d' => wp_date( 'Y-m-d' ) . ' (z. B. 2026-10-25)',
	'd/m/Y' => wp_date( 'd/m/Y' ) . ' (z. B. 25/10/2026)',
	'm/d/Y' => wp_date( 'm/d/Y' ) . ' (z. B. 10/25/2026)',
);

$time_formats = array(
	'H:i'   => wp_date( 'H:i' ) . ' (24-Stunden, z. B. 14:41)',
	'g:i a' => wp_date( 'g:i a' ) . ' (12-Stunden, z. B. 2:41 pm)',
);

$theme_options = array(
	'auto'  => __( 'Automatisch (Systemeinstellung)', 'sodala-stay-manager' ),
	'light' => __( 'Hell', 'sodala-stay-manager' ),
	'dark'  => __( 'Dunkel', 'sodala-stay-manager' ),
);

// Persönliche Feedback-Bitte unten auf "Allgemein" (siehe Projekthandbuch.md) -- derselbe
// mailto-Aufbau wie beim Pro-Kauflink in pro-upsell.php, nur mit eigenem Betreff/Text.
$sodastma_feedback_contact_email = 'feedback@example.com';
$sodastma_feedback_mailto        = 'mailto:' . $sodastma_feedback_contact_email .
	'?subject=' . rawurlencode( __( 'Feedback zu Sodala Stay Manager', 'sodala-stay-manager' ) ) .
	'&body=' . rawurlencode(
		sprintf(
			/* translators: %s: Adresse der WordPress-Seite */
			__( "Hallo,\n\nich habe eine Rückmeldung zu Sodala Stay Manager auf folgender Seite:\n%s\n\n", 'sodala-stay-manager' ),
			home_url( '/' )
		)
	);
?>
<div class="sodastma-settings-general" style="max-width: 880px;">
	<form method="post" id="sodastma-general-settings-form">
		<?php wp_nonce_field( 'sodastma_save_general_settings' ); ?>
		<input type="hidden" name="sodastma_action" value="save_general_settings" />

		<!-- 1. ABSCHNITT: FORMAT -->
		<div class="sodastma-settings-section" style="background: var(--surface-200); border: 1px solid var(--border); border-radius: var(--radius-lg); padding: var(--space-5); margin-bottom: var(--space-5);">
			<h2 class="display-md" style="margin: 0 0 var(--space-1); text-transform: uppercase; font-size: 13px; letter-spacing: 0.08em; color: var(--ink-muted);">
				<?php esc_html_e( 'Format & Währung', 'sodala-stay-manager' ); ?>
			</h2>
			<p class="body" style="color: var(--ink-muted); margin: 0 0 var(--space-4);">
				<?php esc_html_e( 'Einstellungen für die Anzeige von Preisen, Währungen, Daten und Uhrzeiten in Buchungsübersichten und Formularen.', 'sodala-stay-manager' ); ?>
			</p>

			<!-- Währungseinstellungen -->
			<div class="field-group" style="padding-bottom: var(--space-4); margin-bottom: var(--space-4); border-bottom: 1px solid var(--border);">
				<strong class="body-strong" style="display: block; margin-bottom: var(--space-3);">
					<?php esc_html_e( 'Währungseinstellungen', 'sodala-stay-manager' ); ?>
				</strong>

				<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: var(--space-3); margin-bottom: var(--space-3);">
					<div>
						<label class="label caption-strong" for="sodastma-currency-preset"><?php esc_html_e( 'Währung', 'sodala-stay-manager' ); ?></label>
						<select id="sodastma-currency-preset" name="currency_preset" style="width: 100%;">
							<?php foreach ( $currencies as $code => $info ) : ?>
								<option value="<?php echo esc_attr( $code ); ?>" data-symbol="<?php echo esc_attr( $info['symbol'] ); ?>" <?php selected( $currency, $code ); ?>>
									<?php echo esc_html( $info['name'] ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>
					<div>
						<label class="label caption-strong" for="sodastma-currency-symbol"><?php esc_html_e( 'Währungssymbol', 'sodala-stay-manager' ); ?></label>
						<input type="text" id="sodastma-currency-symbol" name="currency_symbol" value="<?php echo esc_attr( $currency_symbol ); ?>" style="width: 100%;" />
					</div>
					<div>
						<label class="label caption-strong" for="sodastma-currency-position"><?php esc_html_e( 'Platzierung', 'sodala-stay-manager' ); ?></label>
						<select id="sodastma-currency-position" name="currency_position" style="width: 100%;">
							<option value="after" <?php selected( $currency_position, 'after' ); ?>><?php esc_html_e( 'Nach dem Betrag (100 €)', 'sodala-stay-manager' ); ?></option>
							<option value="before" <?php selected( $currency_position, 'before' ); ?>><?php esc_html_e( 'Vor dem Betrag (€ 100)', 'sodala-stay-manager' ); ?></option>
						</select>
					</div>
				</div>

				<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: var(--space-3); margin-bottom: var(--space-3);">
					<div>
						<label class="label caption-strong" for="sodastma-thousand-sep"><?php esc_html_e( 'Tausendertrennzeichen', 'sodala-stay-manager' ); ?></label>
						<select id="sodastma-thousand-sep" name="thousand_separator" style="width: 100%;">
							<option value="." <?php selected( $thousand_sep, '.' ); ?>>. (Punkt, 54.847)</option>
							<option value="," <?php selected( $thousand_sep, ',' ); ?>>, (Komma, 54,847)</option>
							<option value="'" <?php selected( $thousand_sep, "'" ); ?>>' (Apostroph, 54'847)</option>
							<option value=" " <?php selected( $thousand_sep, ' ' ); ?>>Leerzeichen (54 847)</option>
							<option value="" <?php selected( $thousand_sep, '' ); ?>><?php esc_html_e( 'Keines (54847)', 'sodala-stay-manager' ); ?></option>
						</select>
					</div>
					<div>
						<label class="label caption-strong" for="sodastma-decimal-sep"><?php esc_html_e( 'Dezimaltrennzeichen', 'sodala-stay-manager' ); ?></label>
						<select id="sodastma-decimal-sep" name="decimal_separator" style="width: 100%;">
							<option value="," <?php selected( $decimal_sep, ',' ); ?>>, (Komma, 99,00)</option>
							<option value="." <?php selected( $decimal_sep, '.' ); ?>>. (Punkt, 99.00)</option>
						</select>
					</div>
					<div>
						<label class="label caption-strong" for="sodastma-decimal-places"><?php esc_html_e( 'Dezimalstellen', 'sodala-stay-manager' ); ?></label>
						<select id="sodastma-decimal-places" name="decimal_places" style="width: 100%;">
							<option value="2" <?php selected( $decimal_places, 2 ); ?>>2 (z. B. ,00)</option>
							<option value="0" <?php selected( $decimal_places, 0 ); ?>>0 (ganze Beträge)</option>
						</select>
					</div>
				</div>

				<div style="margin-bottom: var(--space-3);">
					<label class="body" style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer;">
						<input type="checkbox" id="sodastma-currency-space" name="currency_space" value="1" <?php checked( $currency_space ); ?> />
						<span><?php esc_html_e( 'Leerzeichen zwischen Betrag und Währungssymbol einfügen', 'sodala-stay-manager' ); ?></span>
					</label>
				</div>

				<!-- Live-Beispiel-Vorschau -->
				<div style="display: inline-flex; align-items: center; gap: 10px; background: var(--surface-100); border: 1px solid var(--border); border-radius: var(--radius-md); padding: 8px 16px;">
					<span class="caption-strong" style="color: var(--ink-muted); text-transform: uppercase;"><?php esc_html_e( 'Beispiel:', 'sodala-stay-manager' ); ?></span>
					<span id="sodastma-currency-preview" class="body-strong" style="color: var(--brand); font-size: 15px;">54.847,99 €</span>
				</div>
			</div>

			<!-- Datums- und Zeitformatierung -->
			<div class="field-group">
				<strong class="body-strong" style="display: block; margin-bottom: var(--space-3);">
					<?php esc_html_e( 'Datums- & Zeitformatierung', 'sodala-stay-manager' ); ?>
				</strong>

				<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: var(--space-3); margin-bottom: var(--space-3);">
					<div>
						<label class="label caption-strong" for="sodastma-date-format"><?php esc_html_e( 'Datumsformat', 'sodala-stay-manager' ); ?></label>
						<select id="sodastma-date-format" name="date_format" style="width: 100%;">
							<?php foreach ( $date_formats as $fmt => $label ) : ?>
								<option value="<?php echo esc_attr( $fmt ); ?>" <?php selected( $date_format, $fmt ); ?>>
									<?php echo esc_html( $label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>
					<div>
						<label class="label caption-strong" for="sodastma-time-format"><?php esc_html_e( 'Zeitformat', 'sodala-stay-manager' ); ?></label>
						<select id="sodastma-time-format" name="time_format" style="width: 100%;">
							<?php foreach ( $time_formats as $fmt => $label ) : ?>
								<option value="<?php echo esc_attr( $fmt ); ?>" <?php selected( $time_format, $fmt ); ?>>
									<?php echo esc_html( $label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>
				</div>

				<div>
					<label class="body" style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer;">
						<input type="checkbox" name="enable_time" value="1" <?php checked( $enable_time ); ?> />
						<span><?php esc_html_e( 'Zeitanzeige aktivieren (Uhrzeiten bei Anreise und Abreise einblenden)', 'sodala-stay-manager' ); ?></span>
					</label>
				</div>
			</div>
		</div>

		<!-- 2. ABSCHNITT: DARSTELLUNG / APPEARANCE -->
		<div class="sodastma-settings-section" style="background: var(--surface-200); border: 1px solid var(--border); border-radius: var(--radius-lg); padding: var(--space-5); margin-bottom: var(--space-5);">
			<h2 class="display-md" style="margin: 0 0 var(--space-1); text-transform: uppercase; font-size: 13px; letter-spacing: 0.08em; color: var(--ink-muted);">
				<?php esc_html_e( 'Darstellung', 'sodala-stay-manager' ); ?>
			</h2>
			<p class="body" style="color: var(--ink-muted); margin: 0 0 var(--space-4);">
				<?php esc_html_e( 'Legt fest, ob das SSM-Admin-Backend hell, dunkel oder passend zur Systemeinstellung deines Geräts angezeigt wird.', 'sodala-stay-manager' ); ?>
			</p>

			<div class="sodastma-radio-group" style="margin-bottom: var(--space-4);">
				<?php foreach ( $theme_options as $value => $label ) : ?>
					<label class="body" style="display: flex; align-items: center; gap: 8px; margin-bottom: 6px; cursor: pointer;">
						<input type="radio" name="theme" value="<?php echo esc_attr( $value ); ?>" <?php checked( $current_theme, $value ); ?> />
						<span><?php echo esc_html( $label ); ?></span>
					</label>
				<?php endforeach; ?>
			</div>

			<div class="field-group" style="margin-top: var(--space-4); max-width: 560px;">
				<label class="label caption-strong" for="sodastma-primary-color" style="display: block; margin-bottom: var(--space-1);">
					<?php esc_html_e( 'Akzentfarbe (Primärfarbe)', 'sodala-stay-manager' ); ?>
				</label>
				<p class="caption" style="color: var(--ink-muted); margin: 0 0 var(--space-2);">
					<?php esc_html_e( 'Bestimmt die Hauptfarbe für Buttons, Navigation, Links und die Datumsauswahl im Buchungskalender.', 'sodala-stay-manager' ); ?>
				</p>
				<div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
					<input type="color" id="sodastma-primary-color-picker" value="<?php echo esc_attr( $primary_color ); ?>" style="width: 38px; height: 34px; padding: 2px; border: 1px solid var(--border); border-radius: var(--radius-sm); cursor: pointer; background: var(--surface-100);" title="<?php esc_attr_e( 'Farbe wählen', 'sodala-stay-manager' ); ?>" />
					<input type="text" id="sodastma-primary-color" name="primary_color" value="<?php echo esc_attr( $primary_color ); ?>" maxlength="7" pattern="^#[0-9a-fA-F]{6}$" style="width: 100px; height: 34px; font-family: monospace; font-size: 13px;" placeholder="#27476b" />
					<button type="button" class="btn btn-secondary caption" id="sodastma-reset-primary-color" style="height: 34px; padding: 0 10px;">
						<?php esc_html_e( 'Standard', 'sodala-stay-manager' ); ?>
					</button>
					<div class="sodastma-color-presets" style="display: inline-flex; align-items: center; gap: 6px; margin-left: 6px;" title="<?php esc_attr_e( 'Schnellauswahl beliebter Farben', 'sodala-stay-manager' ); ?>">
						<button type="button" class="sodastma-color-swatch" data-color="#27476b" style="background:#27476b; width:22px; height:22px; border-radius:50%; border:2px solid #fff; box-shadow:0 0 0 1px var(--border); cursor:pointer; padding:0;" title="<?php esc_attr_e( 'Standard Slate Blue (#27476b)', 'sodala-stay-manager' ); ?>" aria-label="<?php esc_attr_e( 'Standard Slate Blue (#27476b)', 'sodala-stay-manager' ); ?>"></button>
						<button type="button" class="sodastma-color-swatch" data-color="#228dff" style="background:#228dff; width:22px; height:22px; border-radius:50%; border:2px solid #fff; box-shadow:0 0 0 1px var(--border); cursor:pointer; padding:0;" title="<?php esc_attr_e( 'Ozeanblau (#228dff)', 'sodala-stay-manager' ); ?>" aria-label="<?php esc_attr_e( 'Ozeanblau (#228dff)', 'sodala-stay-manager' ); ?>"></button>
						<button type="button" class="sodastma-color-swatch" data-color="#2b7a78" style="background:#2b7a78; width:22px; height:22px; border-radius:50%; border:2px solid #fff; box-shadow:0 0 0 1px var(--border); cursor:pointer; padding:0;" title="<?php esc_attr_e( 'Teal (#2b7a78)', 'sodala-stay-manager' ); ?>" aria-label="<?php esc_attr_e( 'Teal (#2b7a78)', 'sodala-stay-manager' ); ?>"></button>
						<button type="button" class="sodastma-color-swatch" data-color="#2d6a4f" style="background:#2d6a4f; width:22px; height:22px; border-radius:50%; border:2px solid #fff; box-shadow:0 0 0 1px var(--border); cursor:pointer; padding:0;" title="<?php esc_attr_e( 'Waldgrün (#2d6a4f)', 'sodala-stay-manager' ); ?>" aria-label="<?php esc_attr_e( 'Waldgrün (#2d6a4f)', 'sodala-stay-manager' ); ?>"></button>
						<button type="button" class="sodastma-color-swatch" data-color="#a8431f" style="background:#a8431f; width:22px; height:22px; border-radius:50%; border:2px solid #fff; box-shadow:0 0 0 1px var(--border); cursor:pointer; padding:0;" title="<?php esc_attr_e( 'Terrakotta (#a8431f)', 'sodala-stay-manager' ); ?>" aria-label="<?php esc_attr_e( 'Terrakotta (#a8431f)', 'sodala-stay-manager' ); ?>"></button>
						<button type="button" class="sodastma-color-swatch" data-color="#5c4b8b" style="background:#5c4b8b; width:22px; height:22px; border-radius:50%; border:2px solid #fff; box-shadow:0 0 0 1px var(--border); cursor:pointer; padding:0;" title="<?php esc_attr_e( 'Violett (#5c4b8b)', 'sodala-stay-manager' ); ?>" aria-label="<?php esc_attr_e( 'Violett (#5c4b8b)', 'sodala-stay-manager' ); ?>"></button>
					</div>
				</div>
			</div>

			<div style="margin-top: var(--space-4);">
				<label class="body" style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer;">
					<input type="checkbox" name="dashboard_revenue_stats_enabled" value="1" <?php checked( $dashboard_revenue_stats_enabled ); ?> />
					<span><?php esc_html_e( 'Umsatz-Übersicht auf dem Dashboard anzeigen', 'sodala-stay-manager' ); ?></span>
				</label>
			</div>
			<div style="margin-top: var(--space-3);">
				<label class="body" style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer;">
					<input type="checkbox" name="dashboard_timeline_show_free_row" value="1" <?php checked( $dashboard_timeline_show_free_row ); ?> />
					<span><?php esc_html_e( 'Zeile „Frei (gesamt)“ in der Dashboard-Timeline anzeigen', 'sodala-stay-manager' ); ?></span>
				</label>
			</div>
			<?php do_action( 'sodastma_general_settings_appearance_extra' ); ?>
		</div>

		<!-- 3. ABSCHNITT: VERFÜGBARKEIT / AVAILABILITY -->
		<div class="sodastma-settings-section" style="background: var(--surface-200); border: 1px solid var(--border); border-radius: var(--radius-lg); padding: var(--space-5); margin-bottom: var(--space-5);">
			<h2 class="display-md" style="margin: 0 0 var(--space-1); text-transform: uppercase; font-size: 13px; letter-spacing: 0.08em; color: var(--ink-muted);">
				<?php esc_html_e( 'Verfügbarkeit', 'sodala-stay-manager' ); ?>
			</h2>
			<p class="body" style="color: var(--ink-muted); margin: 0 0 var(--space-4);">
				<?php esc_html_e( 'Regeln zur globalen Buchungsbegrenzung über alle Unterkünfte hinweg.', 'sodala-stay-manager' ); ?>
			</p>

			<div class="field-group">
				<strong class="body-strong" style="display: block; margin-bottom: var(--space-2);">
					<?php esc_html_e( 'Zusammenführen von Ressourcen (Globale Buchungsgrenze)', 'sodala-stay-manager' ); ?>
				</strong>
				<div style="display: flex; align-items: center; gap: 8px; max-width: 480px;">
					<label class="body" for="sodastma-max-concurrent" style="white-space: nowrap;">
						<?php esc_html_e( 'Maximal gleichzeitig erlaubte Reservierungen über alle Ressourcen:', 'sodala-stay-manager' ); ?>
					</label>
					<input type="number" id="sodastma-max-concurrent" name="global_max_concurrent_bookings" min="0" max="999" value="<?php echo esc_attr( $max_concurrent ); ?>" style="width: 80px;" />
				</div>
				<p class="caption" style="color: var(--ink-muted); margin: var(--space-1) 0 0;">
					<?php esc_html_e( '0 = unbegrenzt. Begrenzt die Gesamtzahl aktiver Buchungen am selben Datum über alle Unterkünfte hinweg.', 'sodala-stay-manager' ); ?>
				</p>
			</div>
		</div>

		<?php
		/**
		 * Weitere Abschnitte der allgemeinen Einstellungen (z. B. Menüpunkte ausblenden im Pro-Addon). Die Felder
		 * liegen im selben Formular; das Addon speichert sie über admin_init (Priorität 5).
		 */
		do_action( 'sodastma_general_settings_sections' );
		?>

		<p style="margin-top: var(--space-5);">
			<button type="submit" class="btn btn-primary body-strong" id="sodastma-save-general-settings-btn">
				<?php esc_html_e( 'Allgemeine Einstellungen speichern', 'sodala-stay-manager' ); ?>
			</button>
		</p>
	</form>

	<!-- Persönliche Feedback-Bitte -->
	<div class="sodastma-feedback-note">
		<svg class="sodastma-feedback-note-icon" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
			<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
		</svg>
		<div class="sodastma-feedback-note-text">
			<strong class="body-strong"><?php esc_html_e( 'Wunsch, Fehler oder Idee?', 'sodala-stay-manager' ); ?></strong>
			<p class="body"><?php esc_html_e( 'Wir freuen uns über jede Rückmeldung -- schreib uns einfach kurz, was dir auf dem Herzen liegt.', 'sodala-stay-manager' ); ?></p>
		</div>
		<a href="<?php echo esc_url( $sodastma_feedback_mailto ); ?>" class="btn btn-secondary body-strong sodastma-feedback-note-cta">
			<?php esc_html_e( 'E-Mail schreiben', 'sodala-stay-manager' ); ?>
		</a>
	</div>
</div>
