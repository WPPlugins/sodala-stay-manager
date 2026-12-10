<?php
/**
 * FilterRuleBuilder -- Preis-, Verfügbarkeits- und Anforderungsregeln einer Ressource.
 * Muster: design-system/ssm-design-system/components/FilterRuleBuilder/README.md
 * Erwartet: $resource_id (int) aus admin/views/resource-edit.php.
 *
 * Zwei getrennte Konzepte (siehe Projekthandbuch.md Entscheidungslog "FilterRuleBuilder-
 * Neuordnung"): "Bedingung" (WAS die Regel prüft -- exklusiv für Voraussetzung ein Pflichtfeld,
 * bei Preis nur Nächte-Schwellen, bei Gesperrt gar nicht) und "Gültigkeit" (WANN die Regel aktiv
 * ist -- Standard/Fester Zeitraum/Zeitplan, für alle Arten außer dem wiederkehrenden Zeitplan bei
 * Gesperrt, siehe unten). Die Sichtbarkeits-Logik läuft rein clientseitig über
 * initFilterRuleBuilder() in assets/js/admin.js, das Datenmodell bleibt unverändert.
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filter rule builder edit query parameters.

if ( ! isset( $taxes_enabled ) ) {
	$tax_mode       = get_option( 'sodastma_tax_mode', 'inclusive' );
	$small_business = '1' === get_option( 'sodastma_small_business', '0' );
	$taxes_enabled  = ! $small_business && 'none' !== $tax_mode;
	$default_vat    = get_option( 'sodastma_vat_rate', '7' );
}

$edit_id        = isset( $_GET['rule_id'] ) ? absint( wp_unslash( $_GET['rule_id'] ) ) : 0;
$edit_rule      = $edit_id ? Sodastma_Rate_Rule::find( $edit_id ) : null;
$name_en        = $edit_id ? Sodastma_Translation::get( 'rate_rule', $edit_id, 'name', 'en_US' ) : '';
$description_en = $edit_id ? Sodastma_Translation::get( 'rate_rule', $edit_id, 'description', 'en_US' ) : '';

$edit_is_window  = $edit_rule && in_array( $edit_rule->condition_type, array( 'arrival_window', 'departure_window' ), true );
$edit_window     = $edit_is_window ? Sodastma_Rate_Rule::decode_window( $edit_rule->condition_value ) : array( 'days' => array( 1, 2, 3, 4, 5, 6, 7 ), 'from' => '', 'to' => '' );
$edit_decoded    = $edit_rule && ! $edit_is_window ? Sodastma_Rate_Rule::decode_value_and_schedule( $edit_rule->condition_value ) : array( 'value' => '', 'schedule' => null );
$edit_schedule   = $edit_decoded['schedule'] ?? array();

$edit_condition_type = $edit_rule ? $edit_rule->condition_type : 'always';
$edit_nights_range   = array( 'from' => '', 'to' => '' );

if ( $edit_rule ) {
	if ( 'nights_count' === $edit_rule->condition_type ) {
		$decoded_range     = Sodastma_Rate_Rule::decode_nights_range( $edit_rule->condition_value );
		$edit_nights_range = array(
			'from' => null !== $decoded_range['from'] ? $decoded_range['from'] : '',
			'to'   => null !== $decoded_range['to'] ? $decoded_range['to'] : '',
		);
		if ( ! empty( $decoded_range['schedule'] ) ) {
			$edit_schedule = $decoded_range['schedule'];
		}
	} elseif ( 'price' === $edit_rule->type && 'min_nights' === $edit_rule->condition_type ) {
		$edit_condition_type = 'nights_count';
		$edit_nights_range   = array(
			'from' => (int) $edit_decoded['value'],
			'to'   => '',
		);
	} elseif ( 'price' === $edit_rule->type && 'max_nights' === $edit_rule->condition_type ) {
		$edit_condition_type = 'nights_count';
		$edit_nights_range   = array(
			'from' => '',
			'to'   => (int) $edit_decoded['value'],
		);
	}
}

// Gültigkeits-Modus rein aus bestehenden Spalten abgeleitet (kein neues Flag in der DB):
// "default" = keine Priorität, keine Gültigkeit; "schedule" = wiederkehrender Zeitplan steckt
// in condition_value; "fixed" = klassischer Von/Bis-Zeitraum.
if ( $edit_rule && ! empty( $edit_schedule ) ) {
	$edit_validity_mode = 'schedule';
} elseif ( $edit_rule && ( $edit_rule->valid_from || $edit_rule->valid_to ) ) {
	$edit_validity_mode = 'fixed';
} else {
	$edit_validity_mode = 'default';
}

$resource_units   = Sodastma_Resource::units_for( $resource_id );
$unit_lookup      = array();
$unit_obj_lookup  = array();
foreach ( $resource_units as $u ) {
	$unit_lookup[ (int) $u->id ]     = $u->label;
	$unit_obj_lookup[ (int) $u->id ] = $u;
}

$groups = array(
	'price'   => array( 'label' => __( 'Preis', 'sodala-stay-manager' ), 'chip' => 'price', 'rows' => Sodastma_Rate_Rule::all_for_resource( $resource_id, 'price' ) ),
	'unavail' => array( 'label' => __( 'Gesperrt', 'sodala-stay-manager' ), 'chip' => 'unavail', 'rows' => Sodastma_Rate_Rule::all_for_resource( $resource_id, 'unavail' ) ),
	'req'     => array( 'label' => __( 'Voraussetzung', 'sodala-stay-manager' ), 'chip' => 'req', 'rows' => Sodastma_Rate_Rule::all_for_resource( $resource_id, 'req' ) ),
);

$effect_labels = array(
	'addon'    => __( 'Zuschlag', 'sodala-stay-manager' ),
	'discount' => __( 'Nachlass', 'sodala-stay-manager' ),
	'replace'  => __( 'Grundpreis ersetzen', 'sodala-stay-manager' ),
);
$mode_labels   = array(
	'fixed'            => __( 'Fix (einmalig)', 'sodala-stay-manager' ),
	'per_night'        => __( 'Pro Nacht', 'sodala-stay-manager' ),
	'per_person'       => __( 'Pro Person (×Nächte)', 'sodala-stay-manager' ),
	'per_extra_person' => __( 'Pro weiterer Person ab der 2. (×Nächte)', 'sodala-stay-manager' ),
	'percentage'       => __( 'Prozent vom Zwischenstand', 'sodala-stay-manager' ),
);
// Zweites Element je Eintrag: für welche "Art" diese Bedingung sinnvoll ist (data-types fürs JS).
// "Immer" und "Anzahl Nächte" gibt es bei Preis; "Mindestaufenthalt" / "Maximalaufenthalt" sind exklusiv für Voraussetzung.
$cond_labels = array(
	'always'           => array( __( 'Immer', 'sodala-stay-manager' ), 'price' ),
	'repeat_guest'     => array( __( 'Wiederholte Buchung (Stammkunde)', 'sodala-stay-manager' ), 'price' ),
	'min_nights'       => array( __( 'Mindestaufenthalt (Nächte)', 'sodala-stay-manager' ), 'req' ),
	'max_nights'       => array( __( 'Maximalaufenthalt (Nächte)', 'sodala-stay-manager' ), 'req' ),
	'nights_count'     => array( __( 'Anzahl Nächte', 'sodala-stay-manager' ), 'price req' ),
	'min_adults'       => array( __( 'Mindestanzahl Personen', 'sodala-stay-manager' ), 'req' ),
	'max_adults'       => array( __( 'Maximalanzahl Personen', 'sodala-stay-manager' ), 'req' ),
	'lead_days'        => array( __( 'Vorlaufzeit (Tage)', 'sodala-stay-manager' ), 'req' ),
	'arrival_window'   => array( __( 'Anreise nur an bestimmten Wochentagen/Uhrzeiten', 'sodala-stay-manager' ), 'req' ),
	'departure_window' => array( __( 'Abreise nur an bestimmten Wochentagen/Uhrzeiten', 'sodala-stay-manager' ), 'req' ),
);
$weekday_labels = array(
	1 => __( 'Mo', 'sodala-stay-manager' ),
	2 => __( 'Di', 'sodala-stay-manager' ),
	3 => __( 'Mi', 'sodala-stay-manager' ),
	4 => __( 'Do', 'sodala-stay-manager' ),
	5 => __( 'Fr', 'sodala-stay-manager' ),
	6 => __( 'Sa', 'sodala-stay-manager' ),
	7 => __( 'So', 'sodala-stay-manager' ),
);
$month_labels = array(
	1 => __( 'Januar', 'sodala-stay-manager' ), 2 => __( 'Februar', 'sodala-stay-manager' ), 3 => __( 'März', 'sodala-stay-manager' ),
	4 => __( 'April', 'sodala-stay-manager' ), 5 => __( 'Mai', 'sodala-stay-manager' ), 6 => __( 'Juni', 'sodala-stay-manager' ),
	7 => __( 'Juli', 'sodala-stay-manager' ), 8 => __( 'August', 'sodala-stay-manager' ), 9 => __( 'September', 'sodala-stay-manager' ),
	10 => __( 'Oktober', 'sodala-stay-manager' ), 11 => __( 'November', 'sodala-stay-manager' ), 12 => __( 'Dezember', 'sodala-stay-manager' ),
);
?>
<?php if ( isset( $_GET['saved'] ) ) : ?>
	<p class="sodastma-notice success body"><?php esc_html_e( 'Filter gespeichert.', 'sodala-stay-manager' ); ?></p>
<?php endif; ?>
<?php if ( isset( $_GET['gap_saved'] ) ) : ?>
	<p class="sodastma-notice success body"><?php esc_html_e( 'Einstellung gespeichert.', 'sodala-stay-manager' ); ?></p>
<?php endif; ?>
<?php if ( isset( $_GET['buffer_saved'] ) ) : ?>
	<p class="sodastma-notice success body"><?php esc_html_e( 'Pufferzeiten gespeichert.', 'sodala-stay-manager' ); ?></p>
<?php endif; ?>

<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: var(--space-4); margin-bottom: var(--space-5);">
	<div class="sodastma-filter-editor" style="margin-bottom: 0; position: static; display: flex; flex-direction: column;">
		<p class="title display-md"><?php esc_html_e( 'Kurze Lücken', 'sodala-stay-manager' ); ?></p>
		<p class="body" style="color: var(--ink-muted); margin: 0 0 var(--space-3); flex: 1;"><?php esc_html_e( 'Ein freier Zeitraum zwischen zwei Buchungen, der kürzer ist als der an diesem Datum geltende Mindestaufenthalt (aus den allgemeinen Einstellungen oder den Voraussetzung-Regeln unten), kann ohnehin nicht gebucht werden. Zeige solche Lücken im Gäste-Kalender als belegt statt irreführend als frei.', 'sodala-stay-manager' ); ?></p>
		<form method="post">
			<?php wp_nonce_field( 'sodastma_save_gap_setting' ); ?>
			<input type="hidden" name="sodastma_action" value="save_gap_setting" />
			<input type="hidden" name="resource_id" value="<?php echo esc_attr( $resource_id ); ?>" />
			<div class="sodastma-radio-group" style="margin-bottom: var(--space-3);">
				<label class="body">
					<input type="checkbox" name="block_short_gaps" value="1" <?php checked( isset( $resource->block_short_gaps ) ? ! empty( $resource->block_short_gaps ) : true ); ?> />
					<?php esc_html_e( 'Lücken kleiner als der Mindestaufenthalt im Gäste-Kalender als belegt anzeigen', 'sodala-stay-manager' ); ?>
				</label>
			</div>
			<button type="submit" class="btn body-strong"><?php esc_html_e( 'Speichern', 'sodala-stay-manager' ); ?></button>
		</form>
	</div>

	<div class="sodastma-filter-editor" style="margin-bottom: 0; position: static; display: flex; flex-direction: column;">
		<p class="title display-md"><?php esc_html_e( 'Zeit blockieren (Reinigungs- & Vorbereitungspuffer)', 'sodala-stay-manager' ); ?></p>
		<p class="body" style="color: var(--ink-muted); margin: 0 0 var(--space-3); flex: 1;"><?php esc_html_e( 'Blockiert automatisch die gewählte Anzahl an Tagen als Pufferzeitraum vor bzw. nach jeder bestätigten Reservierung dieser Ressource.', 'sodala-stay-manager' ); ?></p>
		<form method="post">
			<?php wp_nonce_field( 'sodastma_save_buffer_setting' ); ?>
			<input type="hidden" name="sodastma_action" value="save_buffer_setting" />
			<input type="hidden" name="resource_id" value="<?php echo esc_attr( $resource_id ); ?>" />
			<div style="display: grid; grid-template-columns: 1fr 1fr; gap: var(--space-3); margin-bottom: var(--space-3);">
				<div>
					<label class="label caption-strong" for="sodastma-buffer-before"><?php esc_html_e( 'Vorlaufzeit', 'sodala-stay-manager' ); ?></label>
					<div style="display: flex; align-items: center; gap: 6px;">
						<input type="number" id="sodastma-buffer-before" name="buffer_before_days" min="0" max="60" value="<?php echo esc_attr( $resource->buffer_before_days ?? 0 ); ?>" style="width: 70px;" />
						<span class="caption"><?php esc_html_e( 'Tag(e)', 'sodala-stay-manager' ); ?></span>
					</div>
				</div>
				<div>
					<label class="label caption-strong" for="sodastma-buffer-after"><?php esc_html_e( 'Nachlaufzeit', 'sodala-stay-manager' ); ?></label>
					<div style="display: flex; align-items: center; gap: 6px;">
						<input type="number" id="sodastma-buffer-after" name="buffer_after_days" min="0" max="60" value="<?php echo esc_attr( $resource->buffer_after_days ?? 0 ); ?>" style="width: 70px;" />
						<span class="caption"><?php esc_html_e( 'Tag(e)', 'sodala-stay-manager' ); ?></span>
					</div>
				</div>
			</div>
			<button type="submit" class="btn body-strong"><?php esc_html_e( 'Speichern', 'sodala-stay-manager' ); ?></button>
		</form>
	</div>
</div>

<div class="sodastma-filterbuilder">
	<div class="sodastma-filterbuilder-lists">
		<?php foreach ( $groups as $key => $group ) : ?>
			<p class="label" style="margin-top: var(--space-4);"><?php echo esc_html( strtoupper( $group['label'] ) ); ?></p>
			<div class="sodastma-rule-list">
				<?php if ( empty( $group['rows'] ) ) : ?>
					<p class="sodastma-list-empty body"><?php esc_html_e( 'Keine Regeln dieser Art.', 'sodala-stay-manager' ); ?></p>
				<?php endif; ?>
				<?php foreach ( $group['rows'] as $rule ) : ?>
					<?php $is_default_rule = Sodastma_Rate_Rule::is_default_rule( $rule ); ?>
					<div class="sodastma-rule-row">
						<span class="chip <?php echo esc_attr( $group['chip'] ); ?> caption-strong"><?php echo esc_html( $group['label'] ); ?></span>
						<span class="label body-strong">
							<?php echo esc_html( $rule->name ); ?>
							<?php if ( ! empty( $rule->unit_id ) && isset( $unit_lookup[ (int) $rule->unit_id ] ) ) :
								$r_u = $unit_obj_lookup[ (int) $rule->unit_id ] ?? null;
								$r_u_style = ( $r_u && ! empty( $r_u->color ) ) ? Sodastma_Resource::unit_color_style( $r_u->color ) : '';
								?>
								<span class="chip caption" style="margin-left: 6px; font-weight: normal; <?php echo esc_attr( $r_u_style ); ?>"><?php echo esc_html( $unit_lookup[ (int) $rule->unit_id ] ); ?></span>
							<?php elseif ( 'unavail' === $rule->type && ! empty( $resource_units ) ) : ?>
								<span class="caption" style="margin-left: 6px; font-weight: normal; color: var(--ink-muted);">(<?php esc_html_e( 'Alle Einheiten', 'sodala-stay-manager' ); ?>)</span>
							<?php endif; ?>
							<?php if ( ! $is_default_rule ) : ?>
								<span class="cond"> &ndash; <?php echo esc_html( Sodastma_Rate_Rule::condition_sentence( $rule ) ); ?></span>
							<?php endif; ?>
						</span>
						<span class="amt amount">
							<?php if ( 'price' === $rule->type ) : ?>
								<?php if ( 'percentage' === $rule->calculation_mode ) : ?>
									<?php echo ( 'discount' === $rule->effect ? '−' : '' ) . esc_html( number_format_i18n( (float) $rule->amount, ( (float) $rule->amount == (int) $rule->amount ? 0 : 2 ) ) ) . ' %'; ?>
								<?php else : ?>
									<?php echo ( 'discount' === $rule->effect ? '−' : '' ) . esc_html( Sodastma_Ajax::format_price( $rule->amount ) ); ?>
								<?php endif; ?>
								<?php if ( $taxes_enabled && null !== $rule->tax_rate && '' !== $rule->tax_rate ) : ?>
									<span class="caption" style="display: block; font-size: 11px; font-weight: normal; color: var(--ink-muted); margin-top: 2px;">
										(<?php echo esc_html( (float) $rule->tax_rate ); ?> % MwSt.)
									</span>
								<?php endif; ?>
							<?php else : ?>
								&mdash;
							<?php endif; ?>
						</span>
						<span class="sodastma-rule-actions">
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=sodastma-resource-edit&id=' . $resource_id . '&tab=filter&rule_id=' . $rule->id ) ); ?>"><?php esc_html_e( 'Bearbeiten', 'sodala-stay-manager' ); ?></a>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=sodastma-resource-edit&resource_id=' . $resource_id . '&sodastma_delete_rate_rule=' . $rule->id ), 'sodastma_delete_rate_rule' ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Regel wirklich entfernen?', 'sodala-stay-manager' ) ); ?>');" class="danger"><?php esc_html_e( 'Entfernen', 'sodala-stay-manager' ); ?></a>
						</span>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endforeach; ?>
	</div>

	<div class="sodastma-filter-editor" id="sodastma-rule-editor">
		<p class="title display-md"><?php echo $edit_rule ? esc_html__( 'Filter bearbeiten', 'sodala-stay-manager' ) : esc_html__( 'Neuer Filter', 'sodala-stay-manager' ); ?></p>
		<form method="post">
			<?php wp_nonce_field( 'sodastma_save_rate_rule' ); ?>
			<input type="hidden" name="sodastma_action" value="save_rate_rule" />
			<input type="hidden" name="resource_id" value="<?php echo esc_attr( $resource_id ); ?>" />
			<input type="hidden" name="rule_id" value="<?php echo esc_attr( $edit_id ); ?>" />

			<div>
				<label class="label"><?php esc_html_e( 'Art', 'sodala-stay-manager' ); ?></label>
				<select name="type" data-rule-type>
					<?php foreach ( $groups as $key => $group ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $edit_rule->type ?? 'price', $key ); ?>><?php echo esc_html( $group['label'] ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>

			<div class="row2">
				<div style="flex: 2;">
					<label class="label"><?php esc_html_e( 'Label', 'sodala-stay-manager' ); ?></label>
					<input type="text" name="name" required placeholder="<?php esc_attr_e( 'z. B. Kurtaxe', 'sodala-stay-manager' ); ?>" value="<?php echo esc_attr( $edit_rule->name ?? '' ); ?>" />
				</div>
				<div style="flex: 2;">
					<label class="label"><?php esc_html_e( 'Label (Englisch, optional)', 'sodala-stay-manager' ); ?></label>
					<input type="text" name="name_en" placeholder="<?php esc_attr_e( 'z. B. Local tax', 'sodala-stay-manager' ); ?>" value="<?php echo esc_attr( $name_en ); ?>" />
				</div>
			</div>

			<?php if ( ! empty( $resource_units ) ) : ?>
				<div data-show-for="unavail" style="margin-bottom: var(--space-4);">
					<label class="label" for="sodastma-rule-unit-id"><?php esc_html_e( 'Einheit', 'sodala-stay-manager' ); ?></label>
					<select name="unit_id" id="sodastma-rule-unit-id">
						<option value=""><?php esc_html_e( 'Alle Einheiten (komplette Ressource gesperrt)', 'sodala-stay-manager' ); ?></option>
						<?php foreach ( $resource_units as $u_idx => $u ) : ?>
							<option value="<?php echo esc_attr( $u->id ); ?>" <?php selected( (int) ( $edit_rule->unit_id ?? 0 ), (int) $u->id ); ?>>
								<?php echo esc_html( sprintf( '#%1$d %2$s', $u_idx + 1, $u->label ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<p class="caption" style="color: var(--ink-muted); margin: 4px 0 0; line-height: 1.4;">
						<?php esc_html_e( 'Auf eine bestimmte Einheit beschränken oder „Alle Einheiten“ wählen, um die komplette Ressource zu sperren.', 'sodala-stay-manager' ); ?>
					</p>
				</div>
			<?php endif; ?>

			<!-- Preis-spezifisch: Wirkung, Berechnungsart, Betrag & Steuersatz -->
			<div data-show-for="price" style="margin-bottom: var(--space-5);">
				<div class="row2">
					<div>
						<label class="label"><?php esc_html_e( 'Wirkung', 'sodala-stay-manager' ); ?></label>
						<select name="effect">
							<?php foreach ( $effect_labels as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $edit_rule->effect ?? 'addon', $key ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div>
						<label class="label"><?php esc_html_e( 'Berechnungsart', 'sodala-stay-manager' ); ?></label>
						<select name="calculation_mode">
							<?php foreach ( $mode_labels as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $edit_rule->calculation_mode ?? 'per_night', $key ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div style="flex: 0 0 110px;">
						<label class="label" for="sodastma-rule-sort-order"><?php esc_html_e( 'Reihenfolge', 'sodala-stay-manager' ); ?></label>
						<input type="number" step="1" id="sodastma-rule-sort-order" name="sort_order" value="<?php echo esc_attr( $edit_rule->sort_order ?? 10 ); ?>" />
					</div>
				</div>
				<p class="caption" style="color: var(--ink-muted); margin: 4px 0 0; line-height: 1.4;">
					<?php esc_html_e( 'Bestimmt die Position dieser Position in der Preisaufstellung und auf der Rechnung -- kleinere Zahl zuerst, bei Gleichstand entscheidet das Anlagedatum.', 'sodala-stay-manager' ); ?>
				</p>
				<div class="<?php echo $taxes_enabled ? 'row2' : ''; ?>">
					<div style="<?php echo $taxes_enabled ? 'flex: 1;' : ''; ?>">
						<label class="label"><?php esc_html_e( 'Betrag (€ oder %)', 'sodala-stay-manager' ); ?></label>
						<input type="number" step="0.01" name="amount" value="<?php echo esc_attr( $edit_rule->amount ?? 0 ); ?>" />
					</div>
					<?php if ( $taxes_enabled ) : ?>
						<div style="flex: 1.45;">
							<label class="label" for="sodastma-tax-rate-input"><?php esc_html_e( 'Mehrwertsteuersatz (MwSt.)', 'sodala-stay-manager' ); ?></label>
							<div style="display: flex; align-items: center; gap: 5px;">
								<input type="number" step="0.1" min="0" max="100" id="sodastma-tax-rate-input" name="tax_rate" value="<?php echo ( isset( $edit_rule->tax_rate ) && '' !== $edit_rule->tax_rate && null !== $edit_rule->tax_rate ) ? esc_attr( (float) $edit_rule->tax_rate ) : ''; ?>" style="width: 56px; padding: 0 6px; margin-bottom: 0;" />
								<span class="body-strong" style="margin-right: 2px;">%</span>
								<div style="display: inline-flex; gap: 4px; align-items: center;">
									<button type="button" class="btn-ghost caption-strong sodastma-tax-preset-chip" data-rate="0" style="padding: 3px 6px; font-size: 11px; border: 1px solid var(--border); border-radius: var(--radius-sm); cursor: pointer; white-space: nowrap;" title="<?php esc_attr_e( 'z. B. Kurtaxe (0 %)', 'sodala-stay-manager' ); ?>">0 %</button>
									<button type="button" class="btn-ghost caption-strong sodastma-tax-preset-chip" data-rate="7" style="padding: 3px 6px; font-size: 11px; border: 1px solid var(--border); border-radius: var(--radius-sm); cursor: pointer; white-space: nowrap;" title="<?php esc_attr_e( 'z. B. Übernachtung / Endreinigung (7 %)', 'sodala-stay-manager' ); ?>">7 %</button>
									<button type="button" class="btn-ghost caption-strong sodastma-tax-preset-chip" data-rate="19" style="padding: 3px 6px; font-size: 11px; border: 1px solid var(--border); border-radius: var(--radius-sm); cursor: pointer; white-space: nowrap;" title="<?php esc_attr_e( 'z. B. Frühstück / Strom / E-Auto (19 %)', 'sodala-stay-manager' ); ?>">19 %</button>
								</div>
							</div>
						</div>
					<?php endif; ?>
				</div>
				<?php if ( $taxes_enabled ) : ?>
					<p class="caption" style="color: var(--ink-muted); margin: 8px 0 0; line-height: 1.4;">
						<?php esc_html_e( 'Steuersatz für diesen Posten (z. B. Kurtaxe 0 %, Übernachtung & Reinigung 7 %, Frühstück oder Strom 19 %). Für andere Länder kann der Satz frei angepasst werden.', 'sodala-stay-manager' ); ?>
					</p>
				<?php else : ?>
					<div style="margin-top: var(--space-2); padding: var(--space-2) var(--space-3); background: var(--surface-100); border: 1px solid var(--border); border-radius: var(--radius-sm);">
						<span class="caption" style="color: var(--ink-muted);">
							ℹ️ <?php echo $small_business
								? esc_html__( 'Kleinunternehmerregelung (§ 19 UStG): Auf alle Preise wird keine Mehrwertsteuer ausgewiesen.', 'sodala-stay-manager' )
								: esc_html__( 'Preise ohne ausgewiesene Steuern konfiguriert: Es wird keine Mehrwertsteuer erhoben.', 'sodala-stay-manager' ); ?>
						</span>
					</div>
				<?php endif; ?>

				<label class="body" style="display: flex; align-items: center; gap: 6px; margin-top: var(--space-3);">
					<input type="checkbox" name="is_pass_through" value="1" <?php checked( ! empty( $edit_rule->is_pass_through ) ); ?> />
					<?php esc_html_e( 'Durchlaufender Posten (z. B. Kurtaxe) -- nicht umsatzrelevant', 'sodala-stay-manager' ); ?>
				</label>
				<p class="caption" style="color: var(--ink-muted); margin: 4px 0 0; line-height: 1.4;">
					<?php esc_html_e( 'Wird aus dem Jahresumsatz und der Kleinunternehmergrenze im Statistik-Modul herausgerechnet, da der Betrag im Namen Dritter (z. B. der Gemeinde) eingesammelt wird.', 'sodala-stay-manager' ); ?>
				</p>

				<?php do_action( 'sodastma_filter_rule_descriptions_fields', $edit_rule, $description_en ); ?>
			</div>

			<!-- Bedingung: bei Preis optional (nur Nächte-Schwellen oder Immer), bei Voraussetzung Pflicht, bei Gesperrt gar nicht -->
			<div data-show-for="price req">
				<div>
					<label class="label"><?php esc_html_e( 'Bedingung', 'sodala-stay-manager' ); ?></label>
					<select name="condition_type" data-rule-condition>
						<?php foreach ( $cond_labels as $key => $cond ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" data-types="<?php echo esc_attr( $cond[1] ); ?>" <?php selected( $edit_condition_type, $key ); ?>><?php echo esc_html( $cond[0] ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>

				<div data-cond="nights_count">
					<label class="label"><?php esc_html_e( 'Anzahl Nächte', 'sodala-stay-manager' ); ?></label>
					<div class="row2">
						<div>
							<label class="caption" style="color: var(--ink-muted); margin-bottom: 2px; display: block;"><?php esc_html_e( 'Von', 'sodala-stay-manager' ); ?></label>
							<input type="number" min="0" name="nights_from" placeholder="0" value="<?php echo esc_attr( $edit_nights_range['from'] ); ?>" />
						</div>
						<div>
							<label class="caption" style="color: var(--ink-muted); margin-bottom: 2px; display: block;"><?php esc_html_e( 'Bis', 'sodala-stay-manager' ); ?></label>
							<input type="number" min="0" name="nights_to" placeholder="<?php esc_attr_e( 'Beliebig (∞)', 'sodala-stay-manager' ); ?>" value="<?php echo esc_attr( $edit_nights_range['to'] ); ?>" />
						</div>
					</div>
					<span class="help caption"><?php esc_html_e( 'z. B. Von 0 bis 6 Nächte, von 7 bis 13 Nächte, oder ab 14 Nächte (Bis leer lassen).', 'sodala-stay-manager' ); ?></span>
				</div>

				<div data-cond="repeat_guest">
					<label class="label"><?php esc_html_e( 'Mindestanzahl vorheriger Buchungen', 'sodala-stay-manager' ); ?></label>
					<input type="number" min="1" step="1" name="condition_value_repeat" placeholder="1" value="<?php echo esc_attr( ( 'repeat_guest' === $edit_condition_type ) ? ( $edit_decoded['value'] ?: 1 ) : 1 ); ?>" />
					<span class="help caption"><?php esc_html_e( 'Standard: 1 (gilt ab der 2. Buchung des Gastes). Erkannt an der E-Mail-Adresse.', 'sodala-stay-manager' ); ?></span>
				</div>

				<div data-cond="min_nights max_nights min_adults max_adults lead_days">
					<label class="label"><?php esc_html_e( 'Wert (Nächte/Personen/Tage)', 'sodala-stay-manager' ); ?></label>
					<input type="number" name="condition_value" value="<?php echo esc_attr( $edit_is_window ? '' : ( $edit_decoded['value'] ?? '' ) ); ?>" />
				</div>

				<div data-cond="arrival_window departure_window">
					<label class="label"><?php esc_html_e( 'Wochentage', 'sodala-stay-manager' ); ?></label>
					<div class="sodastma-weekday-group">
						<?php foreach ( $weekday_labels as $num => $label ) : ?>
							<label class="body">
								<input type="checkbox" name="window_days[]" value="<?php echo esc_attr( $num ); ?>" <?php checked( in_array( $num, $edit_window['days'], true ) ); ?> />
								<?php echo esc_html( $label ); ?>
							</label>
						<?php endforeach; ?>
					</div>
					<div class="row2">
						<div>
							<label class="label"><?php esc_html_e( 'Von', 'sodala-stay-manager' ); ?></label>
							<input type="time" name="window_from" value="<?php echo esc_attr( $edit_window['from'] ); ?>" />
						</div>
						<div>
							<label class="label"><?php esc_html_e( 'Bis', 'sodala-stay-manager' ); ?></label>
							<input type="time" name="window_to" value="<?php echo esc_attr( $edit_window['to'] ); ?>" />
						</div>
					</div>
				</div>
			</div>

			<div class="sodastma-radio-group" style="margin: var(--space-3) 0;">
				<label class="label" style="margin-bottom: 2px;"><?php esc_html_e( 'Gültigkeit', 'sodala-stay-manager' ); ?></label>
				<label class="body">
					<input type="radio" name="validity_mode" value="default" data-rule-validity <?php checked( 'default', $edit_validity_mode ); ?> />
					<?php esc_html_e( 'Standard (gilt immer als Grundlage, keine zeitliche Einschränkung)', 'sodala-stay-manager' ); ?>
				</label>
				<label class="body">
					<input type="radio" name="validity_mode" value="fixed" data-rule-validity <?php checked( 'fixed', $edit_validity_mode ); ?> />
					<?php esc_html_e( 'Fester Zeitraum (einmalige Aktion, konkretes Von/Bis-Datum)', 'sodala-stay-manager' ); ?>
				</label>
				<label class="body">
					<input type="radio" name="validity_mode" value="schedule" data-rule-validity <?php checked( 'schedule', $edit_validity_mode ); ?> />
					<?php esc_html_e( 'Wiederkehrender Zeitplan (z. B. jedes Jahr Juli/August oder jedes Jahr Weihnachten, unabhängig vom Datum)', 'sodala-stay-manager' ); ?>
				</label>
			</div>

			<div data-validity="fixed">
				<div class="row2">
					<div>
						<label class="label"><?php esc_html_e( 'Gültig von', 'sodala-stay-manager' ); ?></label>
						<input type="date" name="valid_from" value="<?php echo esc_attr( 'fixed' === $edit_validity_mode ? ( $edit_rule->valid_from ?? '' ) : '' ); ?>" />
					</div>
					<div>
						<label class="label"><?php esc_html_e( 'Gültig bis', 'sodala-stay-manager' ); ?></label>
						<input type="date" name="valid_to" value="<?php echo esc_attr( 'fixed' === $edit_validity_mode ? ( $edit_rule->valid_to ?? '' ) : '' ); ?>" />
					</div>
				</div>
			</div>

			<div data-validity="schedule">
				<label class="label"><?php esc_html_e( 'Monate', 'sodala-stay-manager' ); ?></label>
				<div class="sodastma-weekday-group" style="margin-bottom: var(--space-4);">
					<?php foreach ( $month_labels as $num => $label ) : ?>
						<label class="body">
							<input type="checkbox" name="schedule_months[]" value="<?php echo esc_attr( $num ); ?>" <?php checked( in_array( $num, $edit_schedule['months'] ?? array(), true ) ); ?> />
							<?php echo esc_html( $label ); ?>
						</label>
					<?php endforeach; ?>
				</div>
				<label class="label"><?php esc_html_e( 'Wochentage', 'sodala-stay-manager' ); ?></label>
				<div class="sodastma-weekday-group">
					<?php foreach ( $weekday_labels as $num => $label ) : ?>
						<label class="body">
							<input type="checkbox" name="schedule_weekdays[]" value="<?php echo esc_attr( $num ); ?>" <?php checked( in_array( $num, $edit_schedule['weekdays'] ?? array(), true ) ); ?> />
							<?php echo esc_html( $label ); ?>
						</label>
					<?php endforeach; ?>
				</div>
				<div class="row2">
					<div>
						<label class="label"><?php esc_html_e( 'Zusätzlich: Datumsbereich (jährlich wiederkehrend, Jahr egal)', 'sodala-stay-manager' ); ?></label>
						<input type="text" name="schedule_date_from" placeholder="MM-TT, z. B. 12-24" pattern="\d{2}-\d{2}" value="<?php echo esc_attr( $edit_schedule['date_from'] ?? '' ); ?>" />
					</div>
					<div>
						<label class="label">&nbsp;</label>
						<input type="text" name="schedule_date_to" placeholder="MM-TT, z. B. 01-06" pattern="\d{2}-\d{2}" value="<?php echo esc_attr( $edit_schedule['date_to'] ?? '' ); ?>" />
					</div>
				</div>
				<span class="help caption"><?php esc_html_e( 'Leer gelassene Dimensionen schränken nicht ein. Mehrere Dimensionen gleichzeitig müssen alle zutreffen (UND-Verknüpfung). Bezieht sich auf das Anreisedatum.', 'sodala-stay-manager' ); ?></span>
			</div>

			<button type="submit" class="btn body-strong"><?php esc_html_e( 'Filter speichern', 'sodala-stay-manager' ); ?></button>
			<?php if ( $edit_rule ) : ?>
				<a class="btn-ghost body-strong" href="<?php echo esc_url( admin_url( 'admin.php?page=sodastma-resource-edit&id=' . $resource_id . '&tab=filter' ) ); ?>" style="margin-left: 8px;"><?php esc_html_e( 'Abbrechen', 'sodala-stay-manager' ); ?></a>
			<?php endif; ?>
		</form>
	</div>
</div>
