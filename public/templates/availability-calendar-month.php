<?php
/**
 * Rendert genau einen Monats-Block ("sodastma-cal-month") der AvailabilityCalendar-Komponente.
 * Erwartet (von Sodastma_Shortcodes::render_calendar_month() gesetzt): $resource, $mode,
 * $month_offset (int), $month_start (DateTime), $today_str, $booked_by_day,
 * $booked_before_by_day, $weekday_labels.
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$month_label      = date_i18n( 'F Y', $month_start->getTimestamp() );
$weekday_of_first = (int) $month_start->format( 'N' );
$leading          = $weekday_of_first - 1;
$days_in_month    = (int) $month_start->format( 't' );
$total_cells      = (int) ceil( ( $leading + $days_in_month ) / 7 ) * 7;
$grid_start       = ( clone $month_start )->modify( '-' . $leading . ' days' );
$is_selectable    = 'selectable' === $mode;
?>
<div class="sodastma-cal-month" data-month-offset="<?php echo esc_attr( $month_offset ); ?>">
	<p class="sodastma-cal-title display-md"><?php echo esc_html( $month_label ); ?></p>
	<div class="wd-row caption">
		<?php foreach ( $weekday_labels as $wd ) : ?>
			<span><?php echo esc_html( $wd ); ?></span>
		<?php endforeach; ?>
	</div>
	<div class="cal body">
		<?php
		for ( $i = 0; $i < $total_cells; $i++ ) :
			$cell_date = ( clone $grid_start )->modify( "+{$i} days" );
			$date_str  = $cell_date->format( 'Y-m-d' );
			$is_other  = $cell_date->format( 'm' ) !== $month_start->format( 'm' );
			$day_num   = (int) $cell_date->format( 'j' );

			if ( $is_other ) {
				echo '<div class="day other">' . esc_html( $day_num ) . '</div>';
				continue;
			}

			$state     = Sodastma_Shortcodes::day_state( $resource, $date_str, $booked_by_day, $today_str );
			$is_today  = ( $date_str === $today_str );
			$classes   = array( 'day', $state );
			if ( $is_today ) {
				$classes[] = 'today';
			}

			$labels = array(
				'full'    => __( 'frei', 'sodala-stay-manager' ),
				'partial' => __( 'teilweise frei', 'sodala-stay-manager' ),
				'unavail' => __( 'belegt', 'sodala-stay-manager' ),
				'past'    => __( 'vergangen', 'sodala-stay-manager' ),
			);
			$aria = date_i18n( 'j. F', $cell_date->getTimestamp() ) . ', ' . ( $labels[ $state ] ?? '' );

			$split          = ( 'past' !== $state ) ? Sodastma_Shortcodes::day_split( $resource, $date_str, $booked_before_by_day, $booked_by_day, $is_today ) : null;
			$split_before   = '';
			if ( $split ) {
				// Bei der normalen Einfärbung bleibt es (full/partial/unavail), die Split-Klasse
				// überschreibt den Hintergrund per Verlauf -- siehe frontend.css.
				$classes[] = $split['css_class'];
				if ( 'past' === $split['before'] ) {
					$aria .= ' (' . __( 'am Vormittag vergangen, danach ', 'sodala-stay-manager' ) . ( $labels[ $split['after'] ] ?? '' ) . ')';
				} elseif ( in_array( $split['css_class'], array( 'split-f-u', 'split-f-p', 'split-p-u' ), true ) ) {
					$aria .= ' (' . ( $labels[ $split['before'] ] ?? '' ) . ' ' . __( 'bis zum Check-in, danach ', 'sodala-stay-manager' ) . ( $labels[ $split['after'] ] ?? '' ) . ')';
				} else {
					$aria .= ' (' . ( $labels[ $split['before'] ] ?? '' ) . ' ' . __( 'bis zum Checkout, danach ', 'sodala-stay-manager' ) . ( $labels[ $split['after'] ] ?? '' ) . ')';
				}
				$split_before = $split['before'];
			}

			$is_checkin_split = $split && in_array( $split['before'], array( 'full', 'partial' ), true );
			$clickable        = $is_selectable && ( in_array( $state, array( 'full', 'partial' ), true ) || $is_checkin_split );
			if ( $clickable ) :
				?>
				<button type="button" class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" data-date="<?php echo esc_attr( $date_str ); ?>" data-state="<?php echo esc_attr( $state ); ?>"<?php echo $split_before ? ' data-split-before="' . esc_attr( $split_before ) . '"' : ''; ?> aria-label="<?php echo esc_attr( $aria ); ?>"><?php echo esc_html( $day_num ); ?></button>
				<?php
			else :
				?>
				<div class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" data-date="<?php echo esc_attr( $date_str ); ?>" data-state="<?php echo esc_attr( $state ); ?>"<?php echo $split_before ? ' data-split-before="' . esc_attr( $split_before ) . '"' : ''; ?> aria-label="<?php echo esc_attr( $aria ); ?>"><?php echo esc_html( $day_num ); ?></div>
				<?php
			endif;
		endfor;
		?>
	</div>
</div>
