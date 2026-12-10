<?php
/**
 * Rendert die AvailabilityCalendar-Komponente (readonly oder selectable).
 * Erwartet: $resource (Objekt), $mode ('readonly'|'selectable'), $months_count (int).
 *
 * Zeigt initial $months_count Monate ab dem aktuellen Monat; die Vor/Zurück-Pfeile laden
 * weitere Monate per AJAX nach (siehe assets/js/calendar.js, Sodastma_Ajax::get_calendar_month())
 * und blenden sie in dasselbe Fenster ein/aus, statt die Seite neu zu laden -- wichtig auf der
 * Buchungsseite, wo ein Neuladen bereits ausgefüllte Formularfelder verwerfen würde.
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sodastma_theme_attr  = isset( $theme ) ? $theme : 'light';
$sodastma_width_val   = isset( $width ) && ! empty( $width ) ? Sodastma_Shortcodes::sanitize_dimension( $width ) : Sodastma_Shortcodes::get_form_width();
$sodastma_legend_attr = isset( $legend ) ? $legend : null;
$sodastma_legend_text = Sodastma_Shortcodes::get_calendar_legend( $resource, $mode, $sodastma_legend_attr );
$sodastma_nonce       = wp_create_nonce( 'sodastma_frontend' );
?>
<div class="sodastma-cal-card<?php echo ( '100%' === $sodastma_width_val ) ? ' sodastma-width-full' : ''; ?>" data-theme="<?php echo esc_attr( $sodastma_theme_attr ); ?>" data-mode="<?php echo esc_attr( $mode ); ?>" data-resource-id="<?php echo esc_attr( $resource->id ); ?>" data-unit-count="<?php echo esc_attr( $resource->unit_count ); ?>" data-offset="0" data-months-count="<?php echo esc_attr( $months_count ); ?>" data-nonce="<?php echo esc_attr( $sodastma_nonce ); ?>" data-min-persons="<?php echo esc_attr( $resource->min_persons ?? 1 ); ?>" data-max-persons="<?php echo esc_attr( $resource->max_persons ?? '' ); ?>" data-max-adults="<?php echo esc_attr( $resource->max_adults ?? '' ); ?>" data-min-nights="<?php echo esc_attr( $resource->min_nights ?? 4 ); ?>" data-max-nights="<?php echo esc_attr( $resource->max_nights ?? '' ); ?>" data-width="<?php echo esc_attr( $sodastma_width_val ); ?>" style="--sodastma-card-max-width: <?php echo esc_attr( $sodastma_width_val ); ?>;">
	<div class="sodastma-cal-nav">
		<button type="button" class="sodastma-cal-nav-btn" data-cal-nav="prev" disabled aria-label="<?php esc_attr_e( 'Vorheriger Monat', 'sodala-stay-manager' ); ?>">&#8249;</button>
		<button type="button" class="sodastma-cal-nav-btn" data-cal-nav="next" aria-label="<?php esc_attr_e( 'Nächster Monat', 'sodala-stay-manager' ); ?>">&#8250;</button>
	</div>
	<div class="sodastma-cal-months">
		<?php for ( $m = 0; $m < $months_count; $m++ ) : ?>
			<?php echo Sodastma_Shortcodes::render_calendar_month( $resource, $mode, $m ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<?php endfor; ?>
	</div>
	<?php if ( ! empty( $sodastma_legend_text ) ) : ?>
		<?php
		// Zeilenumbrüche in der Legende: echte Zeilenumbrüche (Ressourcen-Text), "\n" und "<br>" (Shortcode-Attribut).
		// Erst escapen, dann ausschließlich <br> einsetzen -- sonstiges HTML bleibt unwirksam.
		$sodastma_legend_html = str_replace(
			array( "\r\n", "\n", '\\n', '&lt;br&gt;', '&lt;br/&gt;', '&lt;br /&gt;' ),
			'<br>',
			esc_html( $sodastma_legend_text )
		);
		?>
		<p class="legend caption"><?php echo $sodastma_legend_html; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped, nur <br> ergänzt ?></p>
	<?php endif; ?>
	<?php if ( 'selectable' === $mode ) : ?>
		<p class="selection-error caption" style="color:var(--danger); display:none;"></p>
	<?php else : ?>
		<?php if ( ! empty( $show_booking_link ) ) : ?>
			<a class="body-strong" href="<?php echo esc_url( $show_booking_link ); ?>"><?php esc_html_e( 'Zur Reservierung und den Preisen', 'sodala-stay-manager' ); ?></a>
		<?php endif; ?>
	<?php endif; ?>
</div>
