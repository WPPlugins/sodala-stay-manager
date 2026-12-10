<?php
/**
 * Verwaltung der benutzerdefinierten Formularfelder (global).
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only custom fields edit query parameters.

$edit_id      = isset( $_GET['field_id'] ) ? absint( wp_unslash( $_GET['field_id'] ) ) : 0;
$edit_field   = $edit_id ? Sodastma_Custom_Field::find( $edit_id ) : null;
$edit_options = $edit_id ? Sodastma_Custom_Field::options_for( $edit_id ) : array();
if ( empty( $edit_options ) ) {
	$edit_options = array( (object) array( 'id' => 0, 'label' => '', 'price_addon' => 0 ) );
}

$label_en     = $edit_id ? Sodastma_Translation::get( 'custom_field', $edit_id, 'label', 'en_US' ) : '';
$help_text_en = $edit_id ? Sodastma_Translation::get( 'custom_field', $edit_id, 'help_text', 'en_US' ) : '';

if ( ! isset( $taxes_enabled ) ) {
	$tax_mode       = get_option( 'sodastma_tax_mode', 'inclusive' );
	$small_business = '1' === get_option( 'sodastma_small_business', '0' );
	$taxes_enabled  = ! $small_business && 'none' !== $tax_mode;
}

$type_labels = array(
	'text'     => __( 'Text', 'sodala-stay-manager' ),
	'checkbox' => __( 'Checkbox', 'sodala-stay-manager' ),
	'select'   => __( 'Auswahl', 'sodala-stay-manager' ),
);
?>
<div class="sodastma-filterbuilder">
	<div class="sodastma-filterbuilder-lists">
		<div class="sodastma-rule-list">
			<?php $fields = Sodastma_Custom_Field::all(); ?>
			<?php if ( empty( $fields ) ) : ?>
				<p class="sodastma-list-empty body"><?php esc_html_e( 'Noch keine benutzerdefinierten Felder angelegt.', 'sodala-stay-manager' ); ?></p>
			<?php endif; ?>
			<?php foreach ( $fields as $field ) : ?>
				<div class="sodastma-rule-row" style="grid-template-columns: 90px 1fr 80px auto;">
					<span class="chip price caption-strong"><?php echo esc_html( $type_labels[ $field->field_type ] ?? $field->field_type ); ?></span>
					<span class="label body-strong">
						<?php echo esc_html( $field->label ); ?>
						<?php if ( $field->help_text ) : ?>
							<span class="cond"> &ndash; <?php echo esc_html( $field->help_text ); ?></span>
						<?php endif; ?>
						<?php if ( $field->required ) : ?>
							<span class="cond">(<?php esc_html_e( 'Pflichtfeld', 'sodala-stay-manager' ); ?>)</span>
						<?php endif; ?>
					</span>
					<span class="amt amount"><?php echo $field->price_addon > 0 ? esc_html( Sodastma_Ajax::format_price( $field->price_addon ) ) : '—'; ?></span>
					<span class="sodastma-rule-actions">
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=sodastma-settings&tab=custom-fields&field_id=' . $field->id ) ); ?>"><?php esc_html_e( 'Bearbeiten', 'sodala-stay-manager' ); ?></a>
						<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=sodastma-settings&tab=custom-fields&sodastma_delete_custom_field=' . $field->id ), 'sodastma_delete_custom_field' ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Feld wirklich entfernen?', 'sodala-stay-manager' ) ); ?>');" class="danger"><?php esc_html_e( 'Entfernen', 'sodala-stay-manager' ); ?></a>
					</span>
				</div>
			<?php endforeach; ?>
		</div>
	</div>

	<div class="sodastma-filter-editor" id="sodastma-field-editor">
		<p class="title display-md"><?php echo $edit_field ? esc_html__( 'Feld bearbeiten', 'sodala-stay-manager' ) : esc_html__( 'Neues Feld', 'sodala-stay-manager' ); ?></p>
		<form method="post">
			<?php wp_nonce_field( 'sodastma_save_custom_field' ); ?>
			<input type="hidden" name="sodastma_action" value="save_custom_field" />
			<input type="hidden" name="field_id" value="<?php echo esc_attr( $edit_id ); ?>" />

			<div class="row2">
				<div>
					<label class="label"><?php esc_html_e( 'Label', 'sodala-stay-manager' ); ?></label>
					<input type="text" name="label" required placeholder="<?php esc_attr_e( 'z. B. Hund', 'sodala-stay-manager' ); ?>" value="<?php echo esc_attr( $edit_field->label ?? '' ); ?>" />
				</div>
				<div>
					<label class="label"><?php esc_html_e( 'Label (Englisch, optional)', 'sodala-stay-manager' ); ?></label>
					<input type="text" name="label_en" placeholder="<?php esc_attr_e( 'z. B. Dog', 'sodala-stay-manager' ); ?>" value="<?php echo esc_attr( $label_en ); ?>" />
				</div>
			</div>

			<label class="label"><?php esc_html_e( 'Hilfetext (unter dem Feld)', 'sodala-stay-manager' ); ?></label>
			<input type="text" name="help_text" placeholder="<?php esc_attr_e( 'z. B. 15 € Aufschlag für Endreinigung', 'sodala-stay-manager' ); ?>" value="<?php echo esc_attr( $edit_field->help_text ?? '' ); ?>" />

			<label class="label"><?php esc_html_e( 'Hilfetext (Englisch, optional)', 'sodala-stay-manager' ); ?></label>
			<input type="text" name="help_text_en" value="<?php echo esc_attr( $help_text_en ); ?>" />

			<div class="row2">
				<div>
					<label class="label"><?php esc_html_e( 'Typ', 'sodala-stay-manager' ); ?></label>
					<select name="field_type" id="sodastma-field-type">
						<?php foreach ( $type_labels as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $edit_field->field_type ?? 'checkbox', $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div>
					<label class="label" for="sodastma-custom-field-sort-order"><?php esc_html_e( 'Reihenfolge', 'sodala-stay-manager' ); ?></label>
					<input type="number" step="1" id="sodastma-custom-field-sort-order" name="sort_order" value="<?php echo esc_attr( $edit_field->sort_order ?? 10 ); ?>" />
				</div>
			</div>
			<p class="caption" style="color: var(--ink-muted); margin: 4px 0 0; line-height: 1.4;">
				<?php esc_html_e( 'Bestimmt die Position dieses Felds im Buchungsformular und seines Preisaufschlags in der Preisaufstellung und auf der Rechnung (zusammen mit der Reihenfolge der Filter-Preisregeln) -- kleinere Zahl zuerst, bei Gleichstand entscheidet das Anlagedatum.', 'sodala-stay-manager' ); ?>
			</p>

			<div class="row2">
				<div>
					<label class="label"><?php esc_html_e( 'Preisaufschlag (€, bei Checkbox)', 'sodala-stay-manager' ); ?></label>
					<input type="number" step="0.01" name="price_addon" value="<?php echo esc_attr( $edit_field->price_addon ?? 0 ); ?>" />
				</div>
				<?php if ( $taxes_enabled ) : ?>
					<div style="flex: 0 0 140px;">
						<label class="label"><?php esc_html_e( 'Mehrwertsteuersatz (MwSt.)', 'sodala-stay-manager' ); ?></label>
						<div style="display: flex; align-items: center; gap: 8px;">
							<input type="number" step="0.1" min="0" max="100" name="tax_rate" value="<?php echo ( isset( $edit_field->tax_rate ) && '' !== $edit_field->tax_rate && null !== $edit_field->tax_rate ) ? esc_attr( (float) $edit_field->tax_rate ) : ''; ?>" style="width: 70px;" />
							<span class="body-strong">%</span>
						</div>
					</div>
				<?php endif; ?>
				<div class="check" style="padding-top: 22px;">
					<label class="label" style="display:flex; align-items:center; gap:6px;">
						<input type="checkbox" name="required" value="1" style="width:auto; height:auto;" <?php checked( ! empty( $edit_field->required ) ); ?> /> <?php esc_html_e( 'Pflichtfeld', 'sodala-stay-manager' ); ?>
					</label>
				</div>
			</div>
			<?php if ( $taxes_enabled ) : ?>
				<p class="caption" style="color: var(--ink-muted); margin: 4px 0 var(--space-4); line-height: 1.4;">
					<?php esc_html_e( 'Gilt für den Preisaufschlag dieses Felds -- bei Auswahl-Feldern für den Aufschlag aller Optionen gemeinsam (ein Steuersatz je Feld, nicht je Option). Leer lassen für keine ausgewiesene MwSt.', 'sodala-stay-manager' ); ?>
				</p>
			<?php endif; ?>

			<div id="sodastma-field-options">
				<label class="label"><?php esc_html_e( 'Optionen (nur bei Auswahl)', 'sodala-stay-manager' ); ?></label>
				<?php foreach ( $edit_options as $option ) : ?>
					<?php $option_label_en = ! empty( $option->id ) ? Sodastma_Translation::get( 'custom_field_option', $option->id, 'label', 'en_US' ) : ''; ?>
					<div class="row2" style="margin-bottom: 6px;">
						<input type="hidden" name="option_id[]" value="<?php echo esc_attr( $option->id ?? 0 ); ?>" />
						<input type="text" name="option_label[]" placeholder="<?php esc_attr_e( 'Label', 'sodala-stay-manager' ); ?>" value="<?php echo esc_attr( $option->label ); ?>" />
						<input type="text" name="option_label_en[]" placeholder="<?php esc_attr_e( 'Label (Englisch)', 'sodala-stay-manager' ); ?>" value="<?php echo esc_attr( $option_label_en ); ?>" />
						<input type="number" step="0.01" name="option_price[]" placeholder="<?php esc_attr_e( 'Preisaufschlag', 'sodala-stay-manager' ); ?>" value="<?php echo esc_attr( $option->price_addon ); ?>" />
					</div>
				<?php endforeach; ?>
			</div>

			<button type="submit" class="btn body-strong"><?php esc_html_e( 'Feld speichern', 'sodala-stay-manager' ); ?></button>
			<?php if ( $edit_field ) : ?>
				<a class="btn-ghost body-strong" href="<?php echo esc_url( admin_url( 'admin.php?page=sodastma-settings&tab=custom-fields' ) ); ?>" style="margin-left: 8px;"><?php esc_html_e( 'Abbrechen', 'sodala-stay-manager' ); ?></a>
			<?php endif; ?>
		</form>
	</div>
</div>
