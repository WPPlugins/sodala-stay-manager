<?php
/**
 * Ressource anlegen/bearbeiten -- FormControls-Abschnitt (Preis, Einheiten).
 * Muster: design-system/ssm-design-system/05-muster-verwaltung.md#Ressourcen-und-Filter
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only resource edit tabs and view.

$resource_id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
$resource    = $resource_id ? Sodastma_Resource::find( $resource_id ) : null;
$units       = $resource_id ? Sodastma_Resource::units_for( $resource_id ) : array();
$unit_labels = array_map( function ( $u ) {
	return $u->label;
}, $units );
$unit_colors = array_map( function ( $u ) {
	return $u->color ?? '';
}, $units );
if ( empty( $unit_labels ) ) {
	$unit_labels = array( '' );
	$unit_colors = array( '' );
}
$color_options = Sodastma_Resource::unit_color_options();
$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings';
$title_en = $resource_id ? Sodastma_Translation::get( 'resource', $resource_id, 'title', 'en_US' ) : '';

// Bild & Beschreibung: Bild ist das native WordPress-Beitragsbild (register_post_type() unterstützt
// 'thumbnail'), Beschreibung (Deutsch) ist der native Beitragsinhalt -- beides bereits vom CPT
// unterstützt, kein neues Schema nötig. Englisch-Override wie beim Titel über Sodastma_Translation.
$thumbnail_id    = $resource ? (int) get_post_thumbnail_id( $resource->post_id ) : 0;
$thumbnail_url   = $thumbnail_id ? wp_get_attachment_image_url( $thumbnail_id, 'medium' ) : '';
$description     = $resource ? get_post_field( 'post_content', $resource->post_id ) : '';
$description_en  = $resource_id ? Sodastma_Translation::get( 'resource', $resource_id, 'description', 'en_US' ) : '';

// Positionserklärungen (siehe Projekthandbuch.md, Entscheidungslog 2026-10-28): optionale
// Erklärungstexte für Grundpreis/Kinderpreis auf der Rechnung, analog zur Regel-Beschreibung
// im FilterRuleBuilder. Englisch-Override wie bei Titel/Beschreibung über Sodastma_Translation.
$base_price_description_en  = $resource_id ? Sodastma_Translation::get( 'resource', $resource_id, 'base_price_description', 'en_US' ) : '';
$child_price_description_en = $resource_id ? Sodastma_Translation::get( 'resource', $resource_id, 'child_price_description', 'en_US' ) : '';

$calendar_legend    = $resource ? (string) get_post_meta( $resource->post_id, '_sodastma_calendar_legend', true ) : '';
$calendar_legend_en = $resource_id ? Sodastma_Translation::get( 'resource', $resource_id, 'calendar_legend', 'en_US' ) : '';

$tax_mode       = get_option( 'sodastma_tax_mode', 'inclusive' );
$small_business = '1' === get_option( 'sodastma_small_business', '0' );
$taxes_enabled  = ! $small_business && 'none' !== $tax_mode;
$default_vat    = get_option( 'sodastma_vat_rate', '7' );
?>
<div class="wrap sodastma-admin sodastma-admin">
	<h1 class="display-lg"><?php echo $resource ? esc_html( $resource->title ) : esc_html__( 'Neue Ressource', 'sodala-stay-manager' ); ?></h1>

	<?php if ( $resource_id ) : ?>
		<div class="sodastma-tabbar body">
			<a class="tab<?php echo 'settings' === $tab ? ' active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=sodastma-resource-edit&id=' . $resource_id ) ); ?>"><?php esc_html_e( 'Einstellungen', 'sodala-stay-manager' ); ?></a>
			<a class="tab<?php echo 'filter' === $tab ? ' active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=sodastma-resource-edit&id=' . $resource_id . '&tab=filter' ) ); ?>"><?php esc_html_e( 'Filtern', 'sodala-stay-manager' ); ?></a>
		</div>
	<?php endif; ?>

	<?php if ( 'filter' === $tab && $resource_id ) : ?>
		<?php include SODASTMA_PLUGIN_DIR . 'admin/views/partials/filter-rule-builder.php'; ?>
	<?php else : ?>

	<form method="post" class="sodastma-form-card grid body">
		<?php wp_nonce_field( 'sodastma_save_resource' ); ?>
		<input type="hidden" name="sodastma_action" value="save_resource" />
		<input type="hidden" name="resource_id" value="<?php echo esc_attr( $resource_id ); ?>" />

		<div class="field">
			<label><?php esc_html_e( 'Name', 'sodala-stay-manager' ); ?> <span class="req">*</span></label>
			<div class="input-wrap"><input type="text" name="title" required value="<?php echo esc_attr( $resource->title ?? '' ); ?>" /></div>
		</div>
		<div class="field">
			<label><?php esc_html_e( 'Titel (Englisch, optional)', 'sodala-stay-manager' ); ?></label>
			<div class="input-wrap"><input type="text" name="title_en" value="<?php echo esc_attr( $title_en ); ?>" /></div>
			<span class="help caption"><?php esc_html_e( 'Wird Gästen gezeigt, die auf der Buchungsseite Englisch wählen.', 'sodala-stay-manager' ); ?></span>
		</div>
		<!-- Je eine eigene vertikale Spalte für Grundpreis/Kinderpreis samt ihrer Erklärungen --
		     sonst reißt der normale 2-spaltige Zeilenfluss des Formulars (.sodastma-form-card, siehe
		     admin.css) die zusammengehörigen Felder row-weise auseinander statt sie nebeneinander
		     zu stapeln (Nutzer-Feedback, Screenshot der verschachtelten Anordnung). -->
		<div style="display: flex; flex-direction: column; gap: var(--space-4);">
			<div class="field">
				<label><?php esc_html_e( 'Grundpreis pro Nacht (€)', 'sodala-stay-manager' ); ?> <span class="req">*</span></label>
				<div class="input-wrap"><input type="number" step="0.01" min="0" name="base_price" required value="<?php echo esc_attr( $resource->base_price ?? '0' ); ?>" /></div>
			</div>
			<?php
			do_action( 'sodastma_resource_edit_base_price_fields', $resource, $base_price_description_en );
			?>
		</div>
		<div style="display: flex; flex-direction: column; gap: var(--space-4);">
			<div class="field">
				<label><?php esc_html_e( 'Kinderpreis pro Nacht (€)', 'sodala-stay-manager' ); ?></label>
				<div class="input-wrap"><input type="number" step="0.01" min="0" name="child_price" value="<?php echo esc_attr( $resource->child_price ?? '0' ); ?>" /></div>
				<span class="help caption"><?php esc_html_e( 'Wird zusätzlich zum Grundpreis je Kind und Nacht berechnet.', 'sodala-stay-manager' ); ?></span>
			</div>
			<?php
			do_action( 'sodastma_resource_edit_child_price_fields', $resource, $child_price_description_en );
			?>
		</div>
		<?php if ( $taxes_enabled ) : ?>
			<div class="field">
				<label><?php esc_html_e( 'Mehrwertsteuersatz Übernachtung (MwSt.)', 'sodala-stay-manager' ); ?></label>
				<div class="input-wrap" style="display: flex; align-items: center; gap: 8px;">
					<input type="number" step="0.1" min="0" max="100" name="tax_rate" value="<?php echo esc_attr( isset( $resource->tax_rate ) && '' !== $resource->tax_rate && null !== $resource->tax_rate ? (float) $resource->tax_rate : (float) $default_vat ); ?>" style="width: 100px;" />
					<span class="body-strong">%</span>
				</div>
				<span class="help caption"><?php esc_html_e( 'Gilt für Grundpreis und Übernachtungen dieser Ressource (Standard: 7 %).', 'sodala-stay-manager' ); ?></span>
			</div>
		<?php endif; ?>
		<div class="field">
			<label><?php esc_html_e( 'Anzahl Einheiten', 'sodala-stay-manager' ); ?> <span class="req">*</span></label>
			<div class="input-wrap"><input type="number" min="1" id="sodastma-unit-count" name="unit_count" required value="<?php echo esc_attr( $resource->unit_count ?? 1 ); ?>" /></div>
			<span class="help caption"><?php esc_html_e( 'Gleichartige, parallel buchbare Einheiten (z. B. mehrere Zimmer).', 'sodala-stay-manager' ); ?></span>
		</div>

		<div class="field" style="grid-column: span 2;">
			<label><?php esc_html_e( 'Einheiten (Anzeigenamen & Farben)', 'sodala-stay-manager' ); ?></label>
			<div id="sodastma-unit-labels">
				<?php foreach ( $unit_labels as $i => $label ) :
					$current_color = $unit_colors[ $i ] ?? '';
					?>
					<div class="input-wrap sodastma-unit-row" style="margin-bottom:8px; display:flex; align-items:center; gap:10px;">
						<input type="text" name="unit_labels[]" value="<?php echo esc_attr( $label ); ?>" placeholder="<?php esc_attr_e( 'z. B. DG links', 'sodala-stay-manager' ); ?>" style="flex:1;" />
						<div class="sodastma-unit-color-wrap" style="display:flex; align-items:center; gap:6px;">
							<span class="caption" style="color:var(--ink-muted); font-size:12px;"><?php esc_html_e( 'Farbe:', 'sodala-stay-manager' ); ?></span>
							<select name="unit_colors[]" class="sodastma-unit-color-select" style="width:160px; height:38px; font-size:13px; border-radius:var(--radius-sm); border:1px solid var(--border); background:var(--surface-100);">
								<?php foreach ( $color_options as $col_key => $col_val ) : ?>
									<option value="<?php echo esc_attr( $col_key ); ?>" data-style="<?php echo esc_attr( Sodastma_Resource::unit_color_style( $col_key ) ); ?>"<?php selected( $current_color, $col_key ); ?>>
										<?php echo esc_html( $col_val['label'] ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<span class="sodastma-unit-color-preview" style="display:inline-block; width:22px; height:22px; border-radius:var(--radius-sm); border:1px solid var(--border); <?php echo esc_attr( Sodastma_Resource::unit_color_style( $current_color ) ); ?>" title="<?php esc_attr_e( 'Farbvorschau', 'sodala-stay-manager' ); ?>"></span>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
			<span class="help caption"><?php esc_html_e( 'Wird automatisch an die Anzahl Einheiten angepasst, sobald gespeichert wird. Die gewählte Farbe färbt die Einheiten-Chips im Dashboard, in der Timeline und in der PWA ein.', 'sodala-stay-manager' ); ?></span>
		</div>

		<div style="grid-column: span 2; margin-top: var(--space-4); padding-top: var(--space-4); border-top: 1px solid var(--border);">
			<p class="display-sm" style="margin: 0 0 var(--space-2);"><?php esc_html_e( 'Voraussetzungen & Kapazität', 'sodala-stay-manager' ); ?></p>
			<p class="body" style="color: var(--ink-muted); margin: 0 0 var(--space-4);"><?php esc_html_e( 'Standard-Voraussetzungen für Aufenthalt und Personenbelegung dieser Unterkunft.', 'sodala-stay-manager' ); ?></p>
		</div>

		<div class="field">
			<label><?php esc_html_e( 'Mindestaufenthalt (Nächte)', 'sodala-stay-manager' ); ?></label>
			<div class="input-wrap"><input type="number" min="1" name="min_nights" value="<?php echo esc_attr( $resource->min_nights ?? 4 ); ?>" /></div>
			<span class="help caption"><?php esc_html_e( 'Minimale Anzahl Nächte je Buchung.', 'sodala-stay-manager' ); ?></span>
		</div>
		<div class="field">
			<label><?php esc_html_e( 'Maximalaufenthalt (Nächte)', 'sodala-stay-manager' ); ?></label>
			<div class="input-wrap"><input type="number" min="1" name="max_nights" value="<?php echo esc_attr( $resource->max_nights ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Beliebig (∞)', 'sodala-stay-manager' ); ?>" /></div>
			<span class="help caption"><?php esc_html_e( 'Leer lassen für unbegrenzt.', 'sodala-stay-manager' ); ?></span>
		</div>

		<div class="field">
			<label><?php esc_html_e( 'Mindestanzahl Personen', 'sodala-stay-manager' ); ?></label>
			<div class="input-wrap"><input type="number" min="1" name="min_persons" value="<?php echo esc_attr( $resource->min_persons ?? 1 ); ?>" /></div>
			<span class="help caption"><?php esc_html_e( 'Mindestbelegung (Erwachsene + Kinder).', 'sodala-stay-manager' ); ?></span>
		</div>
		<div class="field">
			<label><?php esc_html_e( 'Maximale Kapazität (Personen)', 'sodala-stay-manager' ); ?></label>
			<div class="input-wrap"><input type="number" min="1" name="max_persons" value="<?php echo esc_attr( $resource->max_persons ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Beliebig (∞)', 'sodala-stay-manager' ); ?>" /></div>
			<span class="help caption"><?php esc_html_e( 'Maximale Gesamtzahl Personen (Erwachsene + Kinder). Leer lassen für unbegrenzt.', 'sodala-stay-manager' ); ?></span>
		</div>
		<div class="field">
			<label><?php esc_html_e( 'Maximale Kapazität (Erwachsene)', 'sodala-stay-manager' ); ?></label>
			<div class="input-wrap"><input type="number" min="1" name="max_adults" value="<?php echo esc_attr( $resource->max_adults ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Beliebig (∞)', 'sodala-stay-manager' ); ?>" /></div>
			<span class="help caption"><?php esc_html_e( 'Maximale Anzahl an erwachsenen Gästen (ohne Kinder). Leer lassen für unbegrenzt.', 'sodala-stay-manager' ); ?></span>
		</div>

		<div style="grid-column: span 2; margin-top: var(--space-4); padding-top: var(--space-4); border-top: 1px solid var(--border);">
			<p class="display-sm" style="margin: 0 0 var(--space-2);"><?php esc_html_e( 'Kalender-Hinweis / Legende', 'sodala-stay-manager' ); ?></p>
			<p class="body" style="color: var(--ink-muted); margin: 0 0 var(--space-4);"><?php esc_html_e( 'Optionaler Hinweistext unter dem Kalender (z. B. Farberklärung oder Buchungshinweise). Gilt für Verfügbarkeits- und Buchungskalender. Leer lassen für den automatischen Standardtext passend zur Einheitenanzahl.', 'sodala-stay-manager' ); ?></p>
		</div>

		<div class="field" style="grid-column: span 2;">
			<label><?php
				/* translators: %s: Sprache der Website, z. B. Deutsch oder Spanisch */
				echo esc_html( sprintf( __( 'Hinweistext / Legende (%s)', 'sodala-stay-manager' ), Sodastma_Email::get_base_language_name() ) );
			?></label>
			<div class="input-wrap"><input type="text" name="calendar_legend" value="<?php echo esc_attr( $calendar_legend ); ?>" placeholder="<?php esc_attr_e( 'Automatisch: je nach Einheitenanzahl (z. B. Grüne Tage sind frei, rote Tage belegt)', 'sodala-stay-manager' ); ?>" /></div>
			<span class="help caption"><?php esc_html_e( 'Tipp: Wenn du hier "none" eingibst, wird die Legende für diese Ressource komplett ausgeblendet.', 'sodala-stay-manager' ); ?></span>
		</div>

		<div class="field" style="grid-column: span 2;">
			<label><?php esc_html_e( 'Hinweistext / Legende (Englisch, optional)', 'sodala-stay-manager' ); ?></label>
			<div class="input-wrap"><input type="text" name="calendar_legend_en" value="<?php echo esc_attr( $calendar_legend_en ); ?>" placeholder="<?php esc_attr_e( 'e.g. Green days are available, red days are booked.', 'sodala-stay-manager' ); ?>" /></div>
			<span class="help caption"><?php esc_html_e( 'Wird Gästen gezeigt, die auf der Buchungsseite Englisch wählen.', 'sodala-stay-manager' ); ?></span>
		</div>

		<div style="grid-column: span 2; margin-top: var(--space-4); padding-top: var(--space-4); border-top: 1px solid var(--border);">
			<p class="display-sm" style="margin: 0 0 var(--space-2);"><?php esc_html_e( 'Bild & Beschreibung', 'sodala-stay-manager' ); ?></p>
			<p class="body" style="color: var(--ink-muted); margin: 0 0 var(--space-4);"><?php esc_html_e( 'Optional -- wird Gästen gezeigt, wenn die Reservierungsseite mehrere Ressourcen über das Shortcode-Attribut show_description="1" anzeigt (siehe README.md).', 'sodala-stay-manager' ); ?></p>
		</div>

		<div class="field" style="grid-column: span 2;">
			<label><?php esc_html_e( 'Bild', 'sodala-stay-manager' ); ?></label>
			<div id="sodastma-resource-thumbnail-preview" style="margin-bottom: var(--space-2);">
				<?php if ( $thumbnail_url ) : ?>
					<img src="<?php echo esc_url( $thumbnail_url ); ?>" alt="" style="max-width: 240px; border-radius: var(--radius-lg); display:block;" />
				<?php endif; ?>
			</div>
			<input type="hidden" name="thumbnail_id" id="sodastma-resource-thumbnail-id" value="<?php echo esc_attr( $thumbnail_id ); ?>" />
			<button type="button" class="btn btn-secondary body-strong" id="sodastma-resource-thumbnail-pick"><?php esc_html_e( 'Bild auswählen', 'sodala-stay-manager' ); ?></button>
			<button type="button" class="btn-ghost body" id="sodastma-resource-thumbnail-remove" style="<?php echo $thumbnail_id ? '' : 'display:none;'; ?>"><?php esc_html_e( 'Entfernen', 'sodala-stay-manager' ); ?></button>
		</div>

		<div class="field" style="grid-column: span 2;">
			<label>
				<?php
				/* translators: %s: Name der Website-Sprache, z. B. "Deutsch" */
				printf( esc_html__( 'Beschreibung (%s)', 'sodala-stay-manager' ), esc_html( Sodastma_Email::get_base_language_name() ) );
				?>
			</label>
			<?php
			wp_editor(
				$description,
				'sodastma_description_de',
				array(
					'textarea_name' => 'description',
					'textarea_rows' => 6,
					'media_buttons' => false,
					'teeny'         => true,
				)
			);
			?>
		</div>

		<div class="field" style="grid-column: span 2;">
			<label><?php esc_html_e( 'Beschreibung (Englisch, optional)', 'sodala-stay-manager' ); ?></label>
			<?php
			wp_editor(
				$description_en,
				'sodastma_description_en',
				array(
					'textarea_name' => 'description_en',
					'textarea_rows' => 6,
					'media_buttons' => false,
					'teeny'         => true,
				)
			);
			?>
			<span class="help caption"><?php esc_html_e( 'Wird Gästen gezeigt, die auf der Buchungsseite Englisch wählen. Leer lassen, um die deutsche Beschreibung zu verwenden.', 'sodala-stay-manager' ); ?></span>
		</div>

		<div style="grid-column: span 2; display:flex; justify-content:flex-end; gap: 8px;">
			<a class="btn btn-secondary body-strong" href="<?php echo esc_url( admin_url( 'admin.php?page=sodastma-resources' ) ); ?>"><?php esc_html_e( 'Abbrechen', 'sodala-stay-manager' ); ?></a>
			<button type="submit" class="btn btn-primary body-strong"><?php esc_html_e( 'Speichern', 'sodala-stay-manager' ); ?></button>
		</div>
	</form>
	<?php endif; ?>
</div>
