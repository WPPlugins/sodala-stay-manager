<?php
/**
 * BookingTimeline -- Belegungs-Zeitstrahl einer Ressource für das Dashboard.
 * Muster: design-system/ssm-design-system/components/BookingTimeline/README.md
 * Erwartet: $resource (Objekt aus Sodastma_Resource::all()).
 *
 * @package Sodastma
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only booking timeline navigation parameters.

$tl_user_id  = get_current_user_id();
$tl_days_raw = isset( $_GET['tl_days'] ) ? absint( wp_unslash( $_GET['tl_days'] ) ) : 0;
if ( in_array( $tl_days_raw, array( 15, 30, 45 ), true ) ) {
	$timeline_days = $tl_days_raw;
	$tl_days_nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
	if ( $tl_user_id && current_user_can( 'manage_options' ) && wp_verify_nonce( $tl_days_nonce, 'sodastma_tl_days' ) ) {
		update_user_meta( $tl_user_id, 'sodastma_timeline_days', $timeline_days );
	}
} else {
	$saved_tl_days = $tl_user_id ? (int) get_user_meta( $tl_user_id, 'sodastma_timeline_days', true ) : 0;
	$timeline_days = in_array( $saved_tl_days, array( 15, 30, 45 ), true ) ? $saved_tl_days : 30;
}
$step_days       = (int) round( $timeline_days / 2 );
$timeline_offset = isset( $_GET['tl_offset'] ) ? (int) sanitize_text_field( wp_unslash( $_GET['tl_offset'] ) ) : 0;

$today_str    = ( new DateTime( 'today' ) )->format( 'Y-m-d' );
// Beginnt leicht vor heute (verschoben um den Offset), damit gerade
// abgereiste/laufende Buchungen noch im sichtbaren Fenster liegen.
$window_start = ( new DateTime( 'today' ) )->modify( ( -2 + $timeline_offset ) . ' days' );
$window_end   = ( clone $window_start )->modify( '+' . ( $timeline_days - 1 ) . ' days' );

$prev_offset = $timeline_offset - $step_days;
$next_offset = $timeline_offset + $step_days;
$prev_url    = add_query_arg( array( 'tl_offset' => $prev_offset ) );
$next_url    = add_query_arg( array( 'tl_offset' => $next_offset ) );
$today_url   = remove_query_arg( 'tl_offset' );

$units = Sodastma_Resource::units_for( $resource->id );
if ( empty( $units ) ) {
	$units = array( (object) array( 'id' => null, 'label' => $resource->title ) );
}
$unit_count = count( $units );

$reservations = Sodastma_Reservation::for_timeline( $resource->id, $window_start->format( 'Y-m-d' ), $window_end->format( 'Y-m-d' ) );
$by_unit      = array();
foreach ( $units as $unit ) {
	$by_unit[ (string) $unit->id ] = array();
}
$first_unit_id = ! empty( $units ) ? (string) $units[ 0 ]->id : '';
foreach ( $reservations as $res ) {
	$key = (string) $res->unit_id;
	if ( ! isset( $by_unit[ $key ] ) ) {
		$key = $first_unit_id;
	}
	if ( isset( $by_unit[ $key ] ) ) {
		$by_unit[ $key ][] = $res;
	}
}

$booked_by_day = Sodastma_Reservation::booked_units_by_day( $resource->id, $window_start->format( 'Y-m-d' ), $window_end->format( 'Y-m-d' ) );

// Nicht buchbare kurze Lücken ermitteln (Funktion "Lücken kleiner als Mindestaufenthalt als belegt anzeigen"):
$gap_ranges = Sodastma_Reservation::gap_ranges_for_timeline( $resource, $window_start->format( 'Y-m-d' ), $window_end->format( 'Y-m-d' ) );
$gap_filled = Sodastma_Reservation::gap_filled_days( $resource, $window_start->format( 'Y-m-d' ), $window_end->format( 'Y-m-d' ) );
foreach ( $gap_filled as $gap_date => $gap_blocked ) {
	$gap_count                  = is_int( $gap_blocked ) ? $gap_blocked : (int) $unit_count;
	$booked_by_day[ $gap_date ] = min( (int) $unit_count, ( $booked_by_day[ $gap_date ] ?? 0 ) + $gap_count );
}

// Gesperrte Zeiträume (Verfügbarkeits-Regel/Filter) -- siehe Sodastma_Reservation::booked_units_by_day(),
// wo dieselben Regeln bereits die Kapazität korrekt entdoppelt. Sperren können optional auf eine
// bestimmte Einheit beschränkt sein (unit_id) oder für alle Einheiten der Ressource gelten (unit_id null).
// Tag für Tag statt über valid_from/valid_to geprüft (Sodastma_Rate_Rule::blocks_day()), weil ein
// "Wiederkehrender Zeitplan" (z. B. "jedes Jahr Weihnachten") keinen durchgehenden Zeitraum ergibt
// -- aufeinanderfolgende gesperrte Tage derselben Regel werden zu je einer Fläche zusammengefasst.
$blocked_ranges = array();
foreach ( Sodastma_Rate_Rule::all_for_resource( $resource->id, Sodastma_Rate_Rule::TYPE_UNAVAIL ) as $rule ) {
	$cursor     = clone $window_start;
	$span_start = null;
	$prev_day   = null;
	while ( $cursor <= $window_end ) {
		$day     = $cursor->format( 'Y-m-d' );
		$blocked = Sodastma_Rate_Rule::blocks_day( $rule, $day );
		if ( $blocked && null === $span_start ) {
			$span_start = $day;
		} elseif ( ! $blocked && null !== $span_start ) {
			$blocked_ranges[] = array(
				'from'    => $span_start,
				'to'      => $prev_day,
				'name'    => $rule->name,
				'unit_id' => ! empty( $rule->unit_id ) ? (int) $rule->unit_id : null,
			);
			$span_start       = null;
		}
		$prev_day = $day;
		$cursor->modify( '+1 day' );
	}
	if ( null !== $span_start ) {
		$blocked_ranges[] = array(
			'from'    => $span_start,
			'to'      => $prev_day,
			'name'    => $rule->name,
			'unit_id' => ! empty( $rule->unit_id ) ? (int) $rule->unit_id : null,
		);
	}
}

if ( ! function_exists( 'sodastma_timeline_col' ) ) {
	function sodastma_timeline_col( $window_start, $date_str ) {
		$d = new DateTime( substr( $date_str, 0, 10 ) );
		if ( $d < $window_start ) {
			$d = clone $window_start;
		}
		return $window_start->diff( $d )->days + 1;
	}
}

if ( ! function_exists( 'sodastma_timeline_day_fraction' ) ) {
	/**
	 * "HH:MM" -> Anteil des Tages (0..1), z. B. "15:00" -> 0.625. Nutzt die echten
	 * Check-in-/Check-out-Zeiten aus den Formular-Einstellungen, damit der Balken auf dem
	 * Dashboard-Zeitstrahl nicht den ganzen Anreise-/Abreisetag belegt zu haben scheint (siehe
	 * Nutzer-Feedback, Projekthandbuch.md) -- ein Gast, der erst nachmittags eincheckt bzw.
	 * schon vormittags auscheckt, lässt den jeweils anderen Tagesanteil für eine neue Buchung
	 * am selben Kalendertag frei (Anschlussbuchung/"Same-Day-Turnover").
	 */
	function sodastma_timeline_day_fraction( $time_str ) {
		$parts = explode( ':', $time_str );
		$hours = isset( $parts[0] ) ? (int) $parts[0] : 0;
		$mins  = isset( $parts[1] ) ? (int) $parts[1] : 0;
		return max( 0, min( 1, ( $hours * 60 + $mins ) / 1440 ) );
	}
}

$sodastma_checkin_time      = get_option( 'sodastma_checkin_time', '15:00' );
$sodastma_checkout_time     = get_option( 'sodastma_checkout_time', '11:00' );
$sodastma_checkin_fraction  = sodastma_timeline_day_fraction( $sodastma_checkin_time ?: '15:00' );
$sodastma_checkout_fraction = sodastma_timeline_day_fraction( $sodastma_checkout_time ?: '11:00' );
$show_free_row         = '0' !== get_option( 'sodastma_dashboard_timeline_show_free_row', '1' );
$timeline_grid_rows    = $show_free_row
	? '44px 22px 24px repeat(' . (int) $unit_count . ', 44px)'
	: '44px 22px repeat(' . (int) $unit_count . ', 44px)';

$label_width = 140;

$start_ts   = $window_start->getTimestamp();
$end_ts     = $window_end->getTimestamp();
$start_year = $window_start->format( 'Y' );
$end_year   = $window_end->format( 'Y' );
if ( $start_year === $end_year ) {
	$date_range_label = date_i18n( 'd. F', $start_ts ) . ' – ' . date_i18n( 'd. F Y', $end_ts );
} else {
	$date_range_label = date_i18n( 'd. F Y', $start_ts ) . ' – ' . date_i18n( 'd. F Y', $end_ts );
}

$month_segments      = array();
$m_cursor            = clone $window_start;
$current_month_key   = null;
$current_month_label = '';
$segment_start_col   = 1;

for ( $i = 1; $i <= $timeline_days; $i++ ) {
	$m_key   = $m_cursor->format( 'Y-m' );
	$m_label = date_i18n( 'F Y', $m_cursor->getTimestamp() );

	if ( $m_key !== $current_month_key ) {
		if ( null !== $current_month_key ) {
			$month_segments[] = array(
				'label'     => $current_month_label,
				'col_start' => $segment_start_col + 1,
				'col_end'   => $i + 1,
				'is_first'  => ( 1 === $segment_start_col ),
			);
		}
		$current_month_key   = $m_key;
		$current_month_label = $m_label;
		$segment_start_col   = $i;
	}
	$m_cursor->modify( '+1 day' );
}

if ( null !== $current_month_key ) {
	$month_segments[] = array(
		'label'     => $current_month_label,
		'col_start' => $segment_start_col + 1,
		'col_end'   => $timeline_days + 2,
		'is_first'  => ( 1 === $segment_start_col ),
	);
}
?>
<div class="sodastma-timeline-card">
	<div class="sodastma-timeline-head">
		<div class="sodastma-timeline-title-wrap">
			<p class="display-md"><?php echo esc_html( $resource->title ); ?></p>
			<span class="sodastma-timeline-range-badge caption-strong">
				<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
				<span><?php echo esc_html( $date_range_label ); ?></span>
			</span>
		</div>
		<div class="sodastma-timeline-toolbar">
			<?php if ( 0 !== $timeline_offset ) : ?>
				<a class="sodastma-timeline-today-btn caption-strong" href="<?php echo esc_url( $today_url ); ?>" title="<?php esc_attr_e( 'Zurück zu Heute', 'sodala-stay-manager' ); ?>"><?php esc_html_e( 'Heute', 'sodala-stay-manager' ); ?></a>
			<?php endif; ?>
			<?php
			/* translators: %d: Anzahl Tage */
			$prev_days_title = sprintf( __( '%d Tage zurück', 'sodala-stay-manager' ), $step_days );
			?>
			<a class="sodastma-timeline-nav-btn" href="<?php echo esc_url( $prev_url ); ?>" title="<?php echo esc_attr( $prev_days_title ); ?>" aria-label="<?php esc_attr_e( 'Vorheriger Zeitraum', 'sodala-stay-manager' ); ?>">
				<svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="10 12 6 8 10 4"></polyline></svg>
			</a>
			<div class="sodastma-timeline-range caption-strong">
				<?php foreach ( array( 15, 30, 45 ) as $range_option ) : ?>
					<a class="<?php echo $range_option === $timeline_days ? 'active' : ''; ?>" href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'tl_days', $range_option ), 'sodastma_tl_days' ) ); ?>"><?php echo esc_html( $range_option ); ?></a>
				<?php endforeach; ?>
			</div>
			<?php
			/* translators: %d: Anzahl Tage */
			$next_days_title = sprintf( __( '%d Tage vor', 'sodala-stay-manager' ), $step_days );
			?>
			<a class="sodastma-timeline-nav-btn" href="<?php echo esc_url( $next_url ); ?>" title="<?php echo esc_attr( $next_days_title ); ?>" aria-label="<?php esc_attr_e( 'Nächster Zeitraum', 'sodala-stay-manager' ); ?>">
				<svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 4 10 8 6 12"></polyline></svg>
			</a>
		</div>
		<a class="btn-ghost body-strong" href="<?php echo esc_url( admin_url( 'admin.php?page=sodastma-reservation-new&resource_id=' . $resource->id ) ); ?>">+ <?php esc_html_e( 'Neuer Aufenthalt', 'sodala-stay-manager' ); ?></a>
	</div>
	<div class="sodastma-timeline-scroll">
		<div class="sodastma-timeline"
			data-checkin-fraction="<?php echo esc_attr( $sodastma_checkin_fraction ); ?>"
			data-checkout-fraction="<?php echo esc_attr( $sodastma_checkout_fraction ); ?>"
			style="--sodastma-timeline-days: <?php echo esc_attr( $timeline_days ); ?>; --sodastma-timeline-label-width: <?php echo esc_attr( $label_width ); ?>px; grid-template-rows: <?php echo esc_attr( $timeline_grid_rows ); ?>;">

			<?php
			// Tagestrenner und Wochenend-Hinterlegung als einzelne, über alle Zeilen durchgehende
			// Raster-Kinder (grid-row: 1 / -1) -- kein erneutes Zeichnen pro Ressourcenzeile, siehe
			// BookingTimeline-README. Je Tag genau ein Trenner-Element, zusätzlich eine Fläche an
			// Samstag-/Sonntag-Spalten; beide liegen unter dem eigentlichen Inhalt (z-index 0).
			$cursor = clone $window_start;
			for ( $i = 1; $i <= $timeline_days; $i++ ) :
				$dow            = (int) $cursor->format( 'N' );
				$is_month_start = ( '01' === $cursor->format( 'd' ) && $i > 1 );
				?>
				<div class="sodastma-timeline-gridline<?php echo $dow >= 6 ? ' weekend' : ''; ?><?php echo $is_month_start ? ' month-start' : ''; ?>" style="grid-column: <?php echo esc_attr( $i + 1 ); ?>;"></div>
				<?php
				$cursor->modify( '+1 day' );
			endfor;
			?>

			<div class="sodastma-timeline-corner" style="grid-row: 1; grid-column: 1;"></div>
			<?php
			$cursor = clone $window_start;
			for ( $i = 1; $i <= $timeline_days; $i++ ) :
				$is_today = $cursor->format( 'Y-m-d' ) === $today_str;
				$href     = admin_url( 'admin.php?page=sodastma-reservation-new&resource_id=' . $resource->id . '&arrival=' . $cursor->format( 'Y-m-d' ) );
				/* translators: %s: Datum */
				$daycell_title = sprintf( __( 'Aufenthalt ab %s anlegen', 'sodala-stay-manager' ), $cursor->format( 'd.m.Y' ) );
				?>
				<a class="sodastma-timeline-daycell<?php echo $is_today ? ' today' : ''; ?> caption" style="grid-row: 1; grid-column: <?php echo esc_attr( $i + 1 ); ?>;" href="<?php echo esc_url( $href ); ?>" title="<?php echo esc_attr( $daycell_title ); ?>">
					<span class="wd"><?php echo esc_html( date_i18n( 'D', $cursor->getTimestamp() ) ); ?></span>
					<span class="dn data-sm"><?php echo esc_html( $cursor->format( 'j' ) ); ?></span>
				</a>
				<?php
				$cursor->modify( '+1 day' );
			endfor;
			?>

			<div class="sodastma-timeline-corner sodastma-timeline-month-corner" style="grid-row: 2; grid-column: 1;"></div>
			<?php foreach ( $month_segments as $segment ) : ?>
				<div class="sodastma-timeline-month<?php echo ! $segment['is_first'] ? ' has-divider' : ''; ?>"
					style="grid-row: 2; grid-column: <?php echo esc_attr( $segment['col_start'] ); ?> / <?php echo esc_attr( $segment['col_end'] ); ?>;"
					title="<?php echo esc_attr( $segment['label'] ); ?>">
					<span class="month-label caption-strong"><?php echo esc_html( $segment['label'] ); ?></span>
				</div>
			<?php endforeach; ?>

			<?php if ( $show_free_row ) : ?>
				<div class="sodastma-timeline-label caption" style="grid-row: 3; grid-column: 1;"><?php esc_html_e( 'Frei (gesamt)', 'sodala-stay-manager' ); ?></div>
				<?php
				$cursor = clone $window_start;
				for ( $i = 1; $i <= $timeline_days; $i++ ) :
					$remaining = $unit_count - ( $booked_by_day[ $cursor->format( 'Y-m-d' ) ] ?? 0 );
					?>
					<div class="sodastma-timeline-daycell caption-strong<?php echo $remaining < 0 ? ' danger' : ''; ?>" style="grid-row: 3; grid-column: <?php echo esc_attr( $i + 1 ); ?>;"><?php echo esc_html( $remaining ); ?></div>
					<?php
					$cursor->modify( '+1 day' );
				endfor;
				?>
			<?php endif; ?>

			<?php $row = $show_free_row ? 4 : 3; ?>
			<?php foreach ( $units as $unit ) :
				$chip_style = ! empty( $unit->color ) ? Sodastma_Resource::unit_color_style( $unit->color ) : '';
				?>
				<div class="sodastma-timeline-label" style="grid-row: <?php echo esc_attr( $row ); ?>; grid-column: 1;"><span class="chip caption" style="<?php echo esc_attr( $chip_style ); ?>"><?php echo esc_html( $unit->label ); ?></span></div>

				<?php
				$slot_cursor = clone $window_start;
				for ( $i = 1; $i <= $timeline_days; $i++ ) :
					$slot_date = $slot_cursor->format( 'Y-m-d' );
					?>
					<div class="sodastma-timeline-slot"
						data-date="<?php echo esc_attr( $slot_date ); ?>"
						data-date-formatted="<?php echo esc_attr( date_i18n( 'd. M', $slot_cursor->getTimestamp() ) ); ?>"
						data-col="<?php echo esc_attr( $i + 1 ); ?>"
						data-row="<?php echo esc_attr( $row ); ?>"
						data-unit-id="<?php echo esc_attr( $unit->id ?? '' ); ?>"
						data-unit-label="<?php echo esc_attr( $unit->label ?? '' ); ?>"
						data-resource-id="<?php echo esc_attr( $resource->id ); ?>"
						style="grid-row: <?php echo esc_attr( $row ); ?>; grid-column: <?php echo esc_attr( $i + 1 ); ?>;"
						role="button"
						tabindex="0"
						<?php
						/* translators: 1: Einheiten-Bezeichnung, 2: Startdatum */
						$create_booking_title = sprintf( __( 'Aufenthalt in %1$s ab %2$s anlegen (Klick für Startdatum, Klick für Enddatum)', 'sodala-stay-manager' ), $unit->label, date_i18n( 'd.m.Y', $slot_cursor->getTimestamp() ) );
						?>
						title="<?php echo esc_attr( $create_booking_title ); ?>">
					</div>
					<?php
					$slot_cursor->modify( '+1 day' );
				endfor;
				?>

				<?php
				$rendered_blocked_cols = array();
				?>
				<?php foreach ( $blocked_ranges as $range ) : ?>
					<?php
					if ( null !== $range['unit_id'] && (int) $range['unit_id'] !== (int) $unit->id ) {
						continue;
					}
					$col_start = sodastma_timeline_col( $window_start, $range['from'] );
					$col_end   = min( sodastma_timeline_col( $window_start, $range['to'] ) + 1, $timeline_days + 1 );
					if ( $col_end <= $col_start ) {
						continue;
					}
					$col_key = $col_start . '-' . $col_end;
					if ( isset( $rendered_blocked_cols[ $col_key ] ) ) {
						continue;
					}
					$rendered_blocked_cols[ $col_key ] = true;
					/* translators: %s: Name der Sperrregel */
					$blocked_title = sprintf( __( 'Gesperrt (Filter): %s', 'sodala-stay-manager' ), $range['name'] );
					?>
					<div class="sodastma-timeline-blocked" style="grid-row: <?php echo esc_attr( $row ); ?>; grid-column: <?php echo esc_attr( $col_start + 1 ); ?> / <?php echo esc_attr( $col_end + 1 ); ?>;" title="<?php echo esc_attr( $blocked_title ); ?>"></div>
				<?php endforeach; ?>

				<?php foreach ( $gap_ranges as $gap_range ) : ?>
					<?php
					if ( null !== $gap_range['unit_id'] && (int) $gap_range['unit_id'] !== (int) $unit->id ) {
						continue;
					}
					$col_start = sodastma_timeline_col( $window_start, $gap_range['from'] );
					$col_end   = min( sodastma_timeline_col( $window_start, $gap_range['to'] ) + 1, $timeline_days + 1 );
					if ( $col_end <= $col_start ) {
						continue;
					}
					$col_key = $col_start . '-' . $col_end;
					if ( isset( $rendered_blocked_cols[ $col_key ] ) ) {
						continue;
					}
					$rendered_blocked_cols[ $col_key ] = true;
					if ( ! empty( $gap_range['min_nights'] ) ) {
						/* translators: %d: Mindestaufenthalt in Nächten */
						$gap_title = sprintf( __( 'Gesperrt: Lücke kleiner als Mindestaufenthalt (%d Nächte)', 'sodala-stay-manager' ), (int) $gap_range['min_nights'] );
					} else {
						$gap_title = __( 'Gesperrt: Lücke kleiner als Mindestaufenthalt', 'sodala-stay-manager' );
					}
					?>
					<div class="sodastma-timeline-blocked sodastma-timeline-gap" style="grid-row: <?php echo esc_attr( $row ); ?>; grid-column: <?php echo esc_attr( $col_start + 1 ); ?> / <?php echo esc_attr( $col_end + 1 ); ?>;" title="<?php echo esc_attr( $gap_title ); ?>"></div>
				<?php endforeach; ?>

				<?php
				$res_buffer_before = (int) ( $resource->buffer_before_days ?? 0 );
				$res_buffer_after  = (int) ( $resource->buffer_after_days ?? 0 );
				?>
				<?php foreach ( $by_unit[ (string) $unit->id ] as $res ) : ?>
					<?php
					// Reinigungs- & Vorbereitungspuffer: Verlängert optisch die Buchung als unterliegender Pufferbalken
					if ( $res_buffer_before > 0 || $res_buffer_after > 0 ) {
						$buf_arr_dt = ( new DateTime( substr( $res->arrival, 0, 10 ) ) )->modify( "-{$res_buffer_before} days" );
						$buf_dep_dt = ( new DateTime( substr( $res->departure, 0, 10 ) ) )->modify( "+{$res_buffer_after} days" );

						$buf_col_start_raw = sodastma_timeline_col( $window_start, $buf_arr_dt->format( 'Y-m-d' ) );
						$buf_col_end_raw   = sodastma_timeline_col( $window_start, $buf_dep_dt->format( 'Y-m-d' ) );
						$buf_col_end_old   = min( $buf_col_end_raw, $timeline_days + 1 );

						if ( $buf_col_end_old > $buf_col_start_raw ) {
							$buf_arrival_before_win  = $buf_arr_dt < $window_start;
							$buf_departure_after_win = $buf_col_end_raw > $timeline_days;
							$buf_col_end_capped      = min( $buf_col_end_raw, $timeline_days );
							$buf_span_cols           = max( 1, $buf_col_end_capped - $buf_col_start_raw + 1 );

							$buf_left_inset_pct  = $buf_arrival_before_win ? 0 : round( ( $sodastma_checkin_fraction / $buf_span_cols ) * 100, 2 );
							$buf_right_inset_pct = $buf_departure_after_win ? 0 : round( ( ( 1 - $sodastma_checkout_fraction ) / $buf_span_cols ) * 100, 2 );

							$buf_class = 'sodastma-timeline-buffer';
							$buf_dep_d = $buf_dep_dt->format( 'Y-m-d' );
							$buf_arr_d = $buf_arr_dt->format( 'Y-m-d' );
							if ( $buf_dep_d <= $today_str ) {
								$buf_class .= ' is-past';
							} elseif ( $buf_arr_d <= $today_str && $buf_dep_d > $today_str ) {
								$buf_class .= ' is-now';
							} else {
								$buf_class .= ' is-future';
							}

							if ( $res_buffer_before > 0 && $res_buffer_after > 0 ) {
								/* translators: 1: Vorlaufzeit in Tagen, 2: Nachlaufzeit in Tagen, 3: Gastname */
								$buf_title = sprintf( __( 'Pufferzeit: %1$d Tag(e) Vorlaufzeit, %2$d Tag(e) Nachlaufzeit (%3$s)', 'sodala-stay-manager' ), $res_buffer_before, $res_buffer_after, $res->guest_name );
							} elseif ( $res_buffer_before > 0 ) {
								/* translators: 1: Vorlaufzeit in Tagen, 2: Gastname */
								$buf_title = sprintf( __( 'Pufferzeit: %1$d Tag(e) Vorlaufzeit (%2$s)', 'sodala-stay-manager' ), $res_buffer_before, $res->guest_name );
							} else {
								/* translators: 1: Nachlaufzeit in Tagen, 2: Gastname */
								$buf_title = sprintf( __( 'Pufferzeit: %1$d Tag(e) Nachlaufzeit (%2$s)', 'sodala-stay-manager' ), $res_buffer_after, $res->guest_name );
							}
							?>
							<a class="sodastma-timeline-bar <?php echo esc_attr( $buf_class ); ?> caption-strong"
								style="grid-row: <?php echo esc_attr( $row ); ?>; grid-column: <?php echo esc_attr( $buf_col_start_raw + 1 ); ?> / <?php echo esc_attr( $buf_col_end_capped + 2 ); ?>; --left-inset: <?php echo esc_attr( $buf_left_inset_pct ); ?>%; --right-inset: <?php echo esc_attr( $buf_right_inset_pct ); ?>%; clip-path: inset(0 <?php echo esc_attr( $buf_right_inset_pct ); ?>% 0 <?php echo esc_attr( $buf_left_inset_pct ); ?>% round var(--radius-sm));"
								href="<?php echo esc_url( admin_url( 'admin.php?page=sodastma-reservation&id=' . $res->id ) ); ?>"
								title="<?php echo esc_attr( $buf_title ); ?>">
							</a>
							<?php
						}
					}

					$col_start_raw = sodastma_timeline_col( $window_start, $res->arrival );
					$col_end_raw   = sodastma_timeline_col( $window_start, $res->departure );
					$col_end_old   = min( $col_end_raw, $timeline_days + 1 );
					if ( $col_end_old <= $col_start_raw ) {
						continue;
					}

					// Balken schließt die Spalte des Abreisetags jetzt MIT ein (statt sie wie bisher
					// komplett auszusparen) -- per clip-path wird dann nur der Anteil ab Check-in bzw.
					// bis Check-out sichtbar UND klickbar gezeichnet. Außerhalb des sichtbaren Fensters
					// liegende Kanten (Anreise vor Fensterbeginn / Abreise nach Fensterende) bekommen
					// keinen Zuschnitt, da dort kein echter Übergangstag zu sehen ist.
					$arrival_before_window  = ( new DateTime( substr( $res->arrival, 0, 10 ) ) ) < $window_start;
					$departure_after_window = $col_end_raw > $timeline_days;
					$col_end_capped         = min( $col_end_raw, $timeline_days );
					$span_cols              = max( 1, $col_end_capped - $col_start_raw + 1 );

					$left_inset_pct  = $arrival_before_window ? 0 : round( ( $sodastma_checkin_fraction / $span_cols ) * 100, 2 );
					$right_inset_pct = $departure_after_window ? 0 : round( ( ( 1 - $sodastma_checkout_fraction ) / $span_cols ) * 100, 2 );

					$bar_class   = 'approved' === $res->status ? 'b-success' : 'b-warning';
					$arrival_d   = substr( $res->arrival, 0, 10 );
					$departure_d = substr( $res->departure, 0, 10 );
					if ( $departure_d <= $today_str ) {
						$bar_class .= ' is-past';
					} elseif ( $arrival_d <= $today_str && $departure_d > $today_str ) {
						$bar_class .= ' is-now';
					} else {
						$bar_class .= ' is-future';
					}
					?>
					<a class="sodastma-timeline-bar <?php echo esc_attr( $bar_class ); ?> caption-strong"
						style="grid-row: <?php echo esc_attr( $row ); ?>; grid-column: <?php echo esc_attr( $col_start_raw + 1 ); ?> / <?php echo esc_attr( $col_end_capped + 2 ); ?>; --left-inset: <?php echo esc_attr( $left_inset_pct ); ?>%; --right-inset: <?php echo esc_attr( $right_inset_pct ); ?>%; clip-path: inset(0 <?php echo esc_attr( $right_inset_pct ); ?>% 0 <?php echo esc_attr( $left_inset_pct ); ?>% round var(--radius-sm)); padding-left: calc(10px + <?php echo esc_attr( $left_inset_pct ); ?>%); padding-right: calc(10px + <?php echo esc_attr( $right_inset_pct ); ?>%);"
						href="<?php echo esc_url( admin_url( 'admin.php?page=sodastma-reservation&id=' . $res->id ) ); ?>"
						title="<?php echo esc_attr( $res->guest_name ); ?>">
						<?php echo esc_html( $res->guest_name ); ?>
					</a>
				<?php endforeach; ?>
				<?php $row++; ?>
			<?php endforeach; ?>
		</div>
	</div>

	<table class="sodastma-timeline-table screen-reader-text">
		<caption><?php echo esc_html( $resource->title ); ?></caption>
		<thead>
			<tr>
				<th><?php esc_html_e( 'Raum', 'sodala-stay-manager' ); ?></th>
				<th><?php esc_html_e( 'Gast', 'sodala-stay-manager' ); ?></th>
				<th><?php esc_html_e( 'Von', 'sodala-stay-manager' ); ?></th>
				<th><?php esc_html_e( 'Bis', 'sodala-stay-manager' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $units as $unit ) : ?>
				<?php foreach ( $by_unit[ (string) $unit->id ] as $res ) : ?>
					<tr>
						<td><?php echo esc_html( $unit->label ); ?></td>
						<td><?php echo esc_html( $res->guest_name ); ?></td>
						<td><?php echo esc_html( date_i18n( 'd.m.Y', strtotime( $res->arrival ) ) ); ?></td>
						<td><?php echo esc_html( date_i18n( 'd.m.Y', strtotime( $res->departure ) ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				<?php foreach ( $blocked_ranges as $range ) : ?>
					<tr>
						<td><?php echo esc_html( $unit->label ); ?></td>
						<td><?php esc_html_e( 'Gesperrt (Filter)', 'sodala-stay-manager' ); ?></td>
						<td><?php echo esc_html( date_i18n( 'd.m.Y', strtotime( $range['from'] ) ) ); ?></td>
						<td><?php echo esc_html( date_i18n( 'd.m.Y', strtotime( $range['to'] ) ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
