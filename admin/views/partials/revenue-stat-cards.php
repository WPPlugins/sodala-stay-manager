<?php
/**
 * Umsatz-Übersichtskarten für Dashboard und Statistik-Seite.
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$rsc_show_yearly = ! empty( $rsc_show_yearly );

$rsc_cur_year  = (int) current_time( 'Y' );
$rsc_cur_month = (int) current_time( 'n' );
$rsc_prev_ts   = strtotime( sprintf( '%04d-%02d-01 -1 month', $rsc_cur_year, $rsc_cur_month ) );
$rsc_next_ts   = strtotime( sprintf( '%04d-%02d-01 +1 month', $rsc_cur_year, $rsc_cur_month ) );
$rsc_prev_year  = (int) gmdate( 'Y', $rsc_prev_ts );
$rsc_prev_month = (int) gmdate( 'n', $rsc_prev_ts );
$rsc_next_year  = (int) gmdate( 'Y', $rsc_next_ts );
$rsc_next_month = (int) gmdate( 'n', $rsc_next_ts );

$rsc_cur_month_start  = sprintf( '%04d-%02d-01', $rsc_cur_year, $rsc_cur_month );
$rsc_cur_month_end    = gmdate( 'Y-m-d', strtotime( "{$rsc_cur_month_start} +1 month -1 day" ) );
$rsc_prev_month_start = sprintf( '%04d-%02d-01', $rsc_prev_year, $rsc_prev_month );
$rsc_prev_month_end   = gmdate( 'Y-m-d', strtotime( "{$rsc_prev_month_start} +1 month -1 day" ) );
$rsc_next_month_start = sprintf( '%04d-%02d-01', $rsc_next_year, $rsc_next_month );
$rsc_next_month_end   = gmdate( 'Y-m-d', strtotime( "{$rsc_next_month_start} +1 month -1 day" ) );

$rsc_revenue_cur   = Sodastma_Payment::accrual_revenue_for_month( $rsc_cur_year, $rsc_cur_month );
$rsc_revenue_prev  = Sodastma_Payment::accrual_revenue_for_month( $rsc_prev_year, $rsc_prev_month );
$rsc_reserved_cur  = Sodastma_Payment::revenue_for_created_range( $rsc_cur_month_start, $rsc_cur_month_end );
$rsc_reserved_prev = Sodastma_Payment::revenue_for_created_range( $rsc_prev_month_start, $rsc_prev_month_end );
$rsc_open_cur      = Sodastma_Payment::open_revenue_for_arrival_range( $rsc_cur_month_start, $rsc_cur_month_end );
$rsc_open_next     = Sodastma_Payment::open_revenue_for_arrival_range( $rsc_next_month_start, $rsc_next_month_end );
if ( $rsc_show_yearly ) {
	$rsc_ytd               = Sodastma_Payment::stats_for_year( $rsc_cur_year )['gross_total'];
	$rsc_ytd_with_forecast = round( $rsc_ytd + Sodastma_Payment::forecast_total_for_year( $rsc_cur_year ), 2 );
}
$rsc_next_due             = Sodastma_Payment::next_due_amount();
$rsc_next_due_reservation = $rsc_next_due ? Sodastma_Reservation::find( $rsc_next_due['reservation_id'] ) : null;
?>
<div class="sodastma-stat-grid<?php echo $rsc_show_yearly ? ' sodastma-stat-grid-5' : ''; ?>">
	<div class="sodastma-stat-card">
		<span class="label"><?php esc_html_e( 'UMSATZ', 'sodala-stay-manager' ); ?></span>
		<span class="display-lg"><?php echo esc_html( Sodastma_Ajax::format_price( $rsc_revenue_cur ) ); ?></span>
		<span class="caption sodastma-stat-subline">
			<?php
			/* translators: %s: formatted amount of last month's revenue. */
			echo esc_html( sprintf( __( 'Vormonat: %s', 'sodala-stay-manager' ), Sodastma_Ajax::format_price( $rsc_revenue_prev ) ) );
			?>
		</span>
	</div>
	<div class="sodastma-stat-card">
		<span class="label"><?php esc_html_e( 'AUSZAHLUNGEN (OFFEN)', 'sodala-stay-manager' ); ?></span>
		<span class="display-lg"><?php echo esc_html( Sodastma_Ajax::format_price( $rsc_open_cur ) ); ?></span>
		<span class="caption sodastma-stat-subline">
			<?php
			/* translators: %s: formatted amount of open balances due next month. */
			echo esc_html( sprintf( __( 'Nächster Monat: %s', 'sodala-stay-manager' ), Sodastma_Ajax::format_price( $rsc_open_next ) ) );
			?>
		</span>
	</div>
	<div class="sodastma-stat-card">
		<span class="label"><?php esc_html_e( 'RESERVIERUNG UMSATZ', 'sodala-stay-manager' ); ?></span>
		<span class="display-lg"><?php echo esc_html( Sodastma_Ajax::format_price( $rsc_reserved_cur ) ); ?></span>
		<span class="caption sodastma-stat-subline">
			<?php
			/* translators: %s: formatted amount of last month's booking-date revenue. */
			echo esc_html( sprintf( __( 'Vormonat: %s', 'sodala-stay-manager' ), Sodastma_Ajax::format_price( $rsc_reserved_prev ) ) );
			?>
		</span>
	</div>
	<?php if ( $rsc_show_yearly ) : ?>
		<div class="sodastma-stat-card">
			<span class="label"><?php esc_html_e( 'JAHRESUMSATZ', 'sodala-stay-manager' ); ?></span>
			<span class="display-lg"><?php echo esc_html( Sodastma_Ajax::format_price( $rsc_ytd_with_forecast ) ); ?></span>
			<span class="caption sodastma-stat-subline">
				<?php
				/* translators: %s: formatted year-to-date revenue amount. */
				echo esc_html( sprintf( __( 'YTD %1$s', 'sodala-stay-manager' ), Sodastma_Ajax::format_price( $rsc_ytd ) ) );
				?>
			</span>
		</div>
	<?php endif; ?>
	<div class="sodastma-stat-card">
		<span class="label"><?php esc_html_e( 'NÄCHSTE FÄLLIGKEIT', 'sodala-stay-manager' ); ?></span>
		<?php if ( $rsc_next_due ) : ?>
			<span class="display-lg"><?php echo esc_html( Sodastma_Ajax::format_price( $rsc_next_due['amount'] ) ); ?></span>
			<span class="caption sodastma-stat-subline">
				<?php
				$rsc_type_label = 'deposit' === $rsc_next_due['type']
					? __( 'Anzahlung', 'sodala-stay-manager' )
					: __( 'Restzahlung', 'sodala-stay-manager' );
				$rsc_guest_name = $rsc_next_due_reservation ? $rsc_next_due_reservation->guest_name : '';
				echo esc_html( trim( sprintf( '%s · %s', $rsc_type_label, $rsc_guest_name ), ' ·' ) );
				?>
			</span>
		<?php else : ?>
			<span class="display-lg caption"><?php esc_html_e( 'Keine offene Fälligkeit', 'sodala-stay-manager' ); ?></span>
		<?php endif; ?>
	</div>
</div>
