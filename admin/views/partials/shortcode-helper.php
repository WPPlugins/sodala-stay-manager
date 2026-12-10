<?php
/**
 * Shortcode-Generator: baut live den passenden [sodastma_booking]/[sodastma_availability]-
 * Shortcode anhand ausgewählter Ressourcen und Optionen zusammen (siehe assets/js/admin.js,
 * initShortcodeBuilder()) -- rein clientseitig, kein Speichervorgang nötig.
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$resources = Sodastma_Resource::all();
?>
<div class="sodastma-filter-editor" style="max-width: 760px; position: static;">
	<p class="title display-md"><?php esc_html_e( 'Shortcode-Generator', 'sodala-stay-manager' ); ?></p>
	<p class="body" style="color: var(--ink-muted); margin: 0 0 var(--space-4);">
		<?php esc_html_e( 'Stellt den passenden Shortcode für eine Seite zusammen -- einfach unten auswählen, dann den fertigen Shortcode in eine WordPress-Seite einfügen (Classic Editor: direkt in den Text; Block-Editor: über den Block "Shortcode").', 'sodala-stay-manager' ); ?>
	</p>

	<?php if ( empty( $resources ) ) : ?>
		<p class="body"><?php esc_html_e( 'Noch keine Ressourcen angelegt -- lege zuerst unter Ressourcen mindestens eine an.', 'sodala-stay-manager' ); ?></p>
	<?php else : ?>
		<div id="sodastma-shortcode-builder" class="sodastma-form-card grid body">
			<div class="field" style="grid-column: span 2;">
				<label><?php esc_html_e( 'Shortcode-Typ', 'sodala-stay-manager' ); ?></label>
				<div class="sodastma-radio-group">
					<label><input type="radio" name="sc_type" value="booking" checked /> <?php esc_html_e( 'Buchungsformular (Kalender + Formular, Gäste können anfragen)', 'sodala-stay-manager' ); ?></label>
					<label><input type="radio" name="sc_type" value="availability" /> <?php esc_html_e( 'Nur Verfügbarkeitskalender (ohne Formular, z. B. für die Startseite)', 'sodala-stay-manager' ); ?></label>
				</div>
			</div>

			<div class="field" style="grid-column: span 2;">
				<label><?php esc_html_e( 'Ressourcen', 'sodala-stay-manager' ); ?></label>
				<div id="sodastma-sc-resources" style="display:flex; flex-wrap:wrap; gap: var(--space-3) var(--space-4);">
					<?php foreach ( $resources as $i => $r ) : ?>
						<label class="sodastma-sc-resource-label">
							<input type="checkbox" class="sodastma-sc-resource" value="<?php echo esc_attr( $r->id ); ?>" <?php checked( 0 === $i ); ?> />
							<span><?php echo esc_html( $r->title ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
				<span class="help caption" id="sodastma-sc-resource-help" style="margin-top: var(--space-2);"><?php esc_html_e( 'Buchungsformular: mehrere Ressourcen auswählbar (zeigt einen Umschalter). Nur-Kalender: immer nur eine Ressource -- eine weitere Auswahl ersetzt die vorherige.', 'sodala-stay-manager' ); ?></span>
			</div>

			<div class="field" id="sodastma-sc-layout-field" style="display:none;">
				<label><?php esc_html_e( 'Layout (bei mehreren Ressourcen)', 'sodala-stay-manager' ); ?></label>
				<div class="sodastma-radio-group">
					<label><input type="radio" name="sc_layout" value="tabs" checked /> <?php esc_html_e( 'Umschalter (ein Kalender, per Tab wechselbar)', 'sodala-stay-manager' ); ?></label>
					<label><input type="radio" name="sc_layout" value="side-by-side" /> <?php esc_html_e( 'Alle Kalender nebeneinander', 'sodala-stay-manager' ); ?></label>
				</div>
			</div>

			<div class="field" id="sodastma-sc-description-field" style="display:none;">
				<label><?php esc_html_e( 'Ressourcen-Details', 'sodala-stay-manager' ); ?></label>
				<label class="sodastma-sc-inline-check">
					<input type="checkbox" id="sodastma-sc-show-description" />
					<span class="body"><?php esc_html_e( 'Bild & Beschreibung der jeweiligen Ressource anzeigen', 'sodala-stay-manager' ); ?></span>
				</label>
				<span class="help caption"><?php esc_html_e( 'Nutzt Bild/Beschreibung aus dem Ressourcen-Editor, falls dort gepflegt.', 'sodala-stay-manager' ); ?></span>
			</div>

			<div class="field" id="sodastma-sc-months-field" style="display:none;">
				<label><?php esc_html_e( 'Angezeigte Monate', 'sodala-stay-manager' ); ?></label>
				<div class="input-wrap"><input type="number" min="1" max="6" id="sodastma-sc-months" placeholder="<?php echo esc_attr( get_option( 'sodastma_calendar_months', 2 ) ); ?>" /></div>
				<span class="help caption"><?php esc_html_e( 'Leer lassen für den Standardwert aus Einstellungen → Formular.', 'sodala-stay-manager' ); ?></span>
			</div>

			<div class="field">
				<label for="sodastma-sc-theme"><?php esc_html_e( 'Theme', 'sodala-stay-manager' ); ?></label>
				<select id="sodastma-sc-theme">
					<option value=""><?php esc_html_e( 'Standard (hell)', 'sodala-stay-manager' ); ?></option>
					<option value="dark"><?php esc_html_e( 'Dunkel', 'sodala-stay-manager' ); ?></option>
					<option value="auto"><?php esc_html_e( 'Automatisch (Systemeinstellung)', 'sodala-stay-manager' ); ?></option>
				</select>
			</div>

			<div class="field">
				<label for="sodastma-sc-width"><?php esc_html_e( 'Formular- & Kalenderbreite', 'sodala-stay-manager' ); ?></label>
				<select id="sodastma-sc-width">
					<option value=""><?php esc_html_e( 'Standard (aus Einstellungen)', 'sodala-stay-manager' ); ?></option>
					<option value="100%"><?php esc_html_e( 'Volle Seitenbreite (100%)', 'sodala-stay-manager' ); ?></option>
					<option value="960px"><?php esc_html_e( 'Breit (960 px)', 'sodala-stay-manager' ); ?></option>
					<option value="800px"><?php esc_html_e( 'Mittel (800 px)', 'sodala-stay-manager' ); ?></option>
					<option value="640px"><?php esc_html_e( 'Kompakt (640 px)', 'sodala-stay-manager' ); ?></option>
				</select>
			</div>

			<div class="field">
				<label><?php esc_html_e( 'Sprachumschalter', 'sodala-stay-manager' ); ?></label>
				<label class="sodastma-sc-inline-check">
					<input type="checkbox" id="sodastma-sc-lang-switch" />
					<span class="body"><?php esc_html_e( 'DE/EN-Sprachumschalter anzeigen', 'sodala-stay-manager' ); ?></span>
				</label>
			</div>

			<div class="field" id="sodastma-sc-price-field">
				<label><?php esc_html_e( 'Preisanzeige', 'sodala-stay-manager' ); ?></label>
				<label class="sodastma-sc-inline-check">
					<input type="checkbox" id="sodastma-sc-hide-price" />
					<span class="body"><?php esc_html_e( 'Live-Berechnung & Preisanzeige ausblenden', 'sodala-stay-manager' ); ?></span>
				</label>
				<span class="help caption"><?php esc_html_e( 'Fügt show_price="0" hinzu. Blendet die Live-Berechnung, den Gesamtpreis und die Preisbestandteile komplett aus.', 'sodala-stay-manager' ); ?></span>
			</div>

			<div class="field" style="grid-column: span 2;">
				<label><?php esc_html_e( 'Shortcode zum Einfügen', 'sodala-stay-manager' ); ?></label>
				<div style="display:flex; gap: var(--space-2);">
					<input type="text" id="sodastma-sc-output" readonly style="flex:1; font-family: var(--font-mono); background: var(--surface-300);" />
					<button type="button" class="btn btn-secondary body-strong" id="sodastma-sc-copy"><?php esc_html_e( 'Kopieren', 'sodala-stay-manager' ); ?></button>
				</div>
				<span class="help caption" id="sodastma-sc-copied" style="display:none; color:var(--success);"><?php esc_html_e( 'In die Zwischenablage kopiert.', 'sodala-stay-manager' ); ?></span>
			</div>
		</div>
	<?php endif; ?>
</div>

<div class="sodastma-filter-editor" style="max-width: 760px; position: static; margin-top: var(--space-5);">
	<p class="title display-md"><?php esc_html_e( 'Alle Optionen im Überblick', 'sodala-stay-manager' ); ?></p>
	<p class="body" style="color: var(--ink-muted); margin: 0 0 var(--space-4);"><?php esc_html_e( 'Für den Fall, dass ein Shortcode von Hand angepasst werden soll. Ausführliche Beispiele stehen außerdem in der README.md des Plugins.', 'sodala-stay-manager' ); ?></p>

	<table class="sodastma-table body" style="width: 100%; border-collapse: collapse; margin-bottom: var(--space-5);">
		<thead>
			<tr style="border-bottom: 2px solid var(--border); text-align: left;">
				<th style="padding: 10px 8px;"><?php esc_html_e( 'Attribut', 'sodala-stay-manager' ); ?></th>
				<th style="padding: 10px 8px;"><?php esc_html_e( 'Gilt für', 'sodala-stay-manager' ); ?></th>
				<th style="padding: 10px 8px;"><?php esc_html_e( 'Bedeutung', 'sodala-stay-manager' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php
			$rows = array(
				array( 'resource_id="7"', __( 'beide', 'sodala-stay-manager' ), __( 'Genau diese eine Ressource anzeigen (ID aus der Ressourcen-Liste).', 'sodala-stay-manager' ) ),
				array( 'resource_ids="7,9"', '[sodastma_booking]', __( 'Mehrere Ressourcen gleichzeitig anbieten (Umschalter oder nebeneinander, siehe layout). Erste ID ist die initial aktive Ressource.', 'sodala-stay-manager' ) ),
				array( 'layout="tabs" | "side-by-side"', '[sodastma_booking]', __( 'Nur mit resource_ids wirksam: Umschalter mit einem Kalender (Standard) oder alle Kalender gleichzeitig.', 'sodala-stay-manager' ) ),
				array( 'show_description="1"', '[sodastma_booking]', __( 'Zeigt Bild & Beschreibung der aktiven Ressource oberhalb ihres Kalenders (nur mit resource_ids wirksam).', 'sodala-stay-manager' ) ),
				array( 'show_price="0"', '[sodastma_booking]', __( 'Blendet die Live-Berechnung und die Anzeige des Gesamtpreises und der Preisbestandteile (Aufschlüsselung) komplett aus.', 'sodala-stay-manager' ) ),
				array( 'months="3"', __( 'beide', 'sodala-stay-manager' ), __( 'Wie viele Monate der Kalender zeigt (Standard: Einstellungen → Formular).', 'sodala-stay-manager' ) ),
				array( 'width="100%" | "960px"', __( 'beide', 'sodala-stay-manager' ), __( 'Breite des Formulars/Kalenders (z. B. "100%" für volle Seitenbreite oder Pixelwert). Standard: Einstellungen → Formular.', 'sodala-stay-manager' ) ),
				array( 'legend="0" | "..."', __( 'beide', 'sodala-stay-manager' ), __( 'Hinweistext/Legende unter dem Kalender anpassen oder mit legend="0" komplett ausblenden.', 'sodala-stay-manager' ) ),
				array( 'theme="dark" | "auto"', __( 'beide', 'sodala-stay-manager' ), __( 'Erzwingt ein Theme unabhängig von der Systemeinstellung des Geräts.', 'sodala-stay-manager' ) ),
				array( 'lang_switch="1"', __( 'beide', 'sodala-stay-manager' ), __( 'Zeigt einen kleinen DE/EN-Umschalter über dem Kalender.', 'sodala-stay-manager' ) ),
			);
			foreach ( $rows as $row ) :
				?>
				<tr style="border-bottom: 1px solid var(--border);">
					<td style="padding: 10px 8px;"><code style="background: var(--surface-300); padding: 2px 6px; border-radius: var(--radius-sm); font-size: 13px;"><?php echo esc_html( $row[0] ); ?></code></td>
					<td style="padding: 10px 8px; color: var(--ink-muted); white-space: nowrap;"><?php echo esc_html( $row[1] ); ?></td>
					<td style="padding: 10px 8px; color: var(--ink-muted); font-size: 13px;"><?php echo esc_html( $row[2] ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
