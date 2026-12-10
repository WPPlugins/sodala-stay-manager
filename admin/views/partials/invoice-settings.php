<?php
/**
 * Rechnungseinstellungen: Steuern & Abgaben (Core-Kernfelder, werden überall zur Preisauszeichnung
 * gebraucht, nicht nur bei Rechnungen). Alle weiteren Abschnitte (E-Rechnung/ZUGFeRD,
 * Positionserklärungen, Rechnungsdaten & Bankverbindung, Briefkopf & Fußzeile) rendert das Addon
 * Sodala Stay Manager Pro über sodastma_invoice_settings_sections -- ohne Addon bleibt dieser Tab auf
 * die Steuer-Kernfelder reduziert (siehe Projekthandbuch.md, Entscheidungslog
 * "SSM Core/Addon-Split", Schritt 5).
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tax_country    = Sodastma_I18n::get_tax_country();
$tax_mode       = get_option( 'sodastma_tax_mode', 'inclusive' );
$vat_rate       = get_option( 'sodastma_vat_rate', '7' );
$small_business = '1' === get_option( 'sodastma_small_business', '0' );
?>
<div class="sodastma-settings-invoice" style="max-width: 880px;">
	<form method="post" id="sodastma-invoice-settings-form">
		<?php wp_nonce_field( 'sodastma_save_invoice_settings' ); ?>
		<input type="hidden" name="sodastma_action" value="save_invoice_settings" />

		<!-- 1. ABSCHNITT: STEUERN & ABGABEN -->
		<div class="sodastma-settings-section" style="background: var(--surface-200); border: 1px solid var(--border); border-radius: var(--radius-lg); padding: var(--space-5); margin-bottom: var(--space-5);">
			<h2 class="display-md" style="margin: 0 0 var(--space-1); text-transform: uppercase; font-size: 13px; letter-spacing: 0.08em; color: var(--ink-muted);">
				<?php esc_html_e( 'Steuern & Abgaben', 'sodala-stay-manager' ); ?>
			</h2>
			<p class="body" style="color: var(--ink-muted); margin: 0 0 var(--space-4);">
				<?php esc_html_e( 'Regelt die steuerliche Preisauszeichnung für Buchungen.', 'sodala-stay-manager' ); ?>
			</p>

			<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: var(--space-4); margin-bottom: var(--space-4); align-items: start;">
				<div>
					<label class="label caption-strong" for="sodastma-tax-country"><?php esc_html_e( 'Land des Betriebs / Steuerrecht', 'sodala-stay-manager' ); ?></label>
					<select id="sodastma-tax-country" name="tax_country" style="width: 100%;">
						<option value="DE" <?php selected( $tax_country, 'DE' ); ?>>
							<?php esc_html_e( 'Deutschland (DE)', 'sodala-stay-manager' ); ?>
						</option>
						<option value="AT" <?php selected( $tax_country, 'AT' ); ?>>
							<?php esc_html_e( 'Österreich (AT)', 'sodala-stay-manager' ); ?>
						</option>
						<option value="CH" <?php selected( $tax_country, 'CH' ); ?>>
							<?php esc_html_e( 'Schweiz (CH)', 'sodala-stay-manager' ); ?>
						</option>
						<option value="other" <?php selected( $tax_country, 'other' ); ?>>
							<?php esc_html_e( 'Anderes Land / International', 'sodala-stay-manager' ); ?>
						</option>
					</select>
					<p class="caption" style="color: var(--ink-muted); margin: var(--space-2) 0 0; line-height: 1.45;">
						<?php esc_html_e( 'Bestimmt länderspezifische Steuervorschriften wie z. B. die Kleinunternehmerregelung.', 'sodala-stay-manager' ); ?>
					</p>
				</div>

				<div>
					<label class="label caption-strong" for="sodastma-tax-mode"><?php esc_html_e( 'Preisauszeichnung', 'sodala-stay-manager' ); ?></label>
					<select id="sodastma-tax-mode" name="tax_mode" style="width: 100%;">
						<option value="inclusive" <?php selected( $tax_mode, 'inclusive' ); ?>>
							<?php esc_html_e( 'Preise inklusive Steuern (Bruttopreise)', 'sodala-stay-manager' ); ?>
						</option>
						<option value="exclusive" <?php selected( $tax_mode, 'exclusive' ); ?>>
							<?php esc_html_e( 'Preise exklusive Steuern (Nettopreise)', 'sodala-stay-manager' ); ?>
						</option>
						<option value="none" <?php selected( $tax_mode, 'none' ); ?>>
							<?php esc_html_e( 'Ohne ausgewiesene Steuern (keine MwSt.)', 'sodala-stay-manager' ); ?>
						</option>
					</select>
					<p class="caption" style="color: var(--ink-muted); margin: var(--space-2) 0 0; line-height: 1.45;">
						ℹ️ <?php esc_html_e( 'Eine Umstellung ändert nur zukünftig generierte Rechnungen. Alte Rechnungen und deren Ausweisung der Mehrwertsteuer bleiben unberührt.', 'sodala-stay-manager' ); ?>
					</p>
				</div>

				<div id="sodastma-vat-rate-group" style="<?php echo ( 'none' === $tax_mode ) ? 'display: none;' : ''; ?>">
					<label class="label caption-strong" for="sodastma-vat-rate"><?php esc_html_e( 'Mehrwertsteuersatz (MwSt.)', 'sodala-stay-manager' ); ?></label>
					<div style="display: flex; align-items: center; gap: 6px;">
						<input type="number" id="sodastma-vat-rate" name="vat_rate" step="0.1" min="0" max="100" value="<?php echo esc_attr( $vat_rate ); ?>" style="width: 100px;" />
						<span class="body-strong">%</span>
					</div>
					<p class="caption" style="color: var(--ink-muted); margin: var(--space-2) 0 0; line-height: 1.45;">
						<?php esc_html_e( 'In Deutschland gilt für Beherbergungen meist der ermäßigte Satz von 7 %, in Österreich 10 %, in der Schweiz 3,8 %.', 'sodala-stay-manager' ); ?>
					</p>
				</div>
			</div>

			<div id="sodastma-small-business-section" style="<?php echo ( 'DE' !== $tax_country ) ? 'display: none;' : ''; ?>margin-bottom: var(--space-4); border-top: 1px solid var(--border); padding-top: var(--space-4);">
				<label class="body" style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer;">
					<input type="checkbox" id="sodastma-small-business" name="small_business" value="1" <?php checked( $small_business ); ?> />
					<span class="body-strong"><?php esc_html_e( 'Kleinunternehmerregelung (§ 19 UStG): Keine Ausweisung der Mehrwertsteuer auf Rechnungen', 'sodala-stay-manager' ); ?></span>
				</label>

				<?php
				/**
				 * Kleinunternehmer-Rechnungspassage, Umsatzgrenze und Steuernummer/USt-IdNr. sind
				 * nur mit aktivem Sodala Stay Manager Pro sinnvoll -- werden ausschließlich beim
				 * Rechnungs-PDF (Fuß-/Hinweistext) bzw. im Statistik-Steuerreport gelesen, niemals
				 * vom Core selbst.
				 */
				do_action( 'sodastma_invoice_settings_tax_section_extra', $small_business );
				?>
			</div>
		</div>

		<?php
		/**
		 * E-Rechnung/ZUGFeRD, Positionserklärungen, Rechnungsdaten & Bankverbindung sowie
		 * Briefkopf & Fußzeile existieren nur mit aktivem Sodala Stay Manager Pro -- ohne Addon
		 * registriert niemand diesen Hook, die Abschnitte fallen komplett weg (siehe
		 * Projekthandbuch.md, Entscheidungslog "SSM Core/Addon-Split", Schritt 5).
		 */
		do_action( 'sodastma_invoice_settings_sections' );
		?>

		<p>
			<button type="submit" class="btn btn-primary body-strong" id="sodastma-save-invoice-settings-btn">
				<?php echo esc_html( apply_filters( 'sodastma_invoice_settings_submit_label', __( 'Steuereinstellungen speichern', 'sodala-stay-manager' ) ) ); ?>
			</button>
		</p>
	</form>
</div>
