<?php
/**
 * Admin-Dashboard: StatCards, Tabs, Reservierungsliste.
 * Muster: design-system/ssm-design-system/05-muster-verwaltung.md#Dashboard
 *
 * @package Sodastma
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only dashboard view displaying query parameters and filters.

$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ( isset( $_GET['search'] ) ? sanitize_text_field( wp_unslash( $_GET['search'] ) ) : '' );
$search = trim( $search );

$counts = Sodastma_Reservation::counts( $search );

$show_revenue_stats = '1' === get_option( 'sodastma_dashboard_revenue_stats_enabled', '1' );

$default_status = 'upcoming';
if ( empty( $counts['upcoming'] ) && ! empty( $counts['all'] ) ) {
	$default_status = 'all';
}
$status           = isset( $_GET['status'] ) ? sanitize_text_field( wp_unslash( $_GET['status'] ) ) : $default_status;
$per_page_options = array( 10, 25, 50 );
$current_user_id  = get_current_user_id();
$per_page_raw     = isset( $_GET['per_page'] ) ? absint( wp_unslash( $_GET['per_page'] ) ) : 0;
if ( in_array( $per_page_raw, $per_page_options, true ) ) {
	$per_page       = $per_page_raw;
	$per_page_nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
	if ( $current_user_id && current_user_can( 'manage_options' ) && wp_verify_nonce( $per_page_nonce, 'sodastma_dashboard_per_page' ) ) {
		update_user_meta( $current_user_id, 'sodastma_dashboard_per_page', $per_page );
	}
} else {
	$saved_per_page = $current_user_id ? (int) get_user_meta( $current_user_id, 'sodastma_dashboard_per_page', true ) : 0;
	$per_page       = in_array( $saved_per_page, $per_page_options, true ) ? $saved_per_page : 10;
}
$total_items      = isset( $counts[ $status ] ) ? (int) $counts[ $status ] : 0;
$total_pages      = max( 1, (int) ceil( $total_items / $per_page ) );
$paged            = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
if ( $paged > $total_pages ) {
	$paged = $total_pages;
}
$offset     = ( $paged - 1 ) * $per_page;
$start_item = $total_items > 0 ? $offset + 1 : 0;
$end_item   = min( $total_items, $offset + $per_page );

// Sortierung: Erlaubt sind 'arrival' (Datum der Anreise) und 'created_at' (Reserviert).
$orderby_raw = isset( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) : '';
if ( 'created_at' === $orderby_raw || 'booked_at' === $orderby_raw || 'reserved' === $orderby_raw ) {
	$orderby = 'created_at';
} else {
	$orderby = 'arrival';
}

$allowed_order = array( 'asc', 'desc' );
// Standard-Richtung je nach Kontext / Tab:
// - Reserviert ('created_at') ist absteigend (desc, neueste zuerst)
// - Anreise ('arrival'):
//   - 'unpaid', 'upcoming', 'pending': aufsteigend (asc, von alt nach neu bzw. baldige zuerst)
//   - 'past', 'all', 'starred', 'rejected', 'cancelled': absteigend (desc, von neu nach alt bzw. Zukunft nach alt)
if ( 'created_at' === $orderby ) {
	$default_order = 'desc';
} elseif ( in_array( $status, array( 'past', 'all', 'starred', 'rejected', 'cancelled', 'excluded' ), true ) ) {
	$default_order = 'desc';
} else {
	$default_order = 'asc';
}
$order = isset( $_GET['order'] ) && in_array( strtolower( (string) wp_unslash( $_GET['order'] ) ), $allowed_order, true ) ? strtolower( sanitize_text_field( wp_unslash( $_GET['order'] ) ) ) : $default_order;

$sort_order_arrival = ( 'arrival' === $orderby && 'asc' === $order ) ? 'desc' : 'asc';
$sort_url_arrival   = add_query_arg(
	array(
		'orderby' => 'arrival',
		'order'   => $sort_order_arrival,
		'paged'   => 1,
	)
);

$sort_order_created = ( 'created_at' === $orderby && 'desc' === $order ) ? 'asc' : 'desc';
$sort_url_created   = add_query_arg(
	array(
		'orderby' => 'created_at',
		'order'   => $sort_order_created,
		'paged'   => 1,
	)
);

$list = Sodastma_Reservation::list_for_dashboard( $status, $per_page, $offset, $orderby, $order, $search );

$res_ids           = ! empty( $list ) ? wp_list_pluck( $list, 'id' ) : array();
$custom_fields_map = ! empty( $res_ids ) ? Sodastma_Custom_Field::values_for_reservations( $res_ids ) : array();

$all_resources              = Sodastma_Resource::all();
$total_resource_count       = count( $all_resources );
$resources_with_multi_units = 0;
$resource_unit_count_map    = array();

foreach ( $all_resources as $r ) {
	$r_units = Sodastma_Resource::units_for( $r->id );
	$count   = count( $r_units );
	$resource_unit_count_map[ $r->id ] = $count;
	if ( $count > 1 ) {
		$resources_with_multi_units++;
	}
}

$starred_ids = (array) get_user_meta( get_current_user_id(), 'sodastma_starred_reservations', true );
$starred_ids = array_filter( array_map( 'intval', $starred_ids ) );

$tabs = array(
	'upcoming'  => array( 'label' => __( 'Bevorstehend', 'sodala-stay-manager' ), 'count' => $counts['upcoming'] ),
	'pending'   => array( 'label' => __( 'Ausstehend', 'sodala-stay-manager' ), 'count' => $counts['pending'] ),
	'unpaid'    => array( 'label' => __( 'Unbezahlt', 'sodala-stay-manager' ), 'count' => $counts['unpaid'] ),
	'rejected'  => array( 'label' => __( 'Abgelehnt', 'sodala-stay-manager' ), 'count' => $counts['rejected'] ),
	'all'       => array( 'label' => __( 'Alle', 'sodala-stay-manager' ), 'count' => $counts['all'] ),
	'past'      => array( 'label' => __( 'Alt', 'sodala-stay-manager' ), 'count' => $counts['past'] ),
	'starred'   => array( 'label' => '⭐', 'count' => $counts['starred'], 'is_star' => true ),
	'cancelled' => array( 'label' => __( 'Entfernt', 'sodala-stay-manager' ), 'count' => $counts['cancelled'] ),
);

$status_labels = array(
	'pending'   => array( __( 'Ausstehend', 'sodala-stay-manager' ), 'b-warning' ),
	'approved'  => array( __( 'Angenommen', 'sodala-stay-manager' ), 'b-success' ),
	'rejected'  => array( __( 'Abgelehnt', 'sodala-stay-manager' ), 'b-danger' ),
	'cancelled' => array( __( 'Entfernt', 'sodala-stay-manager' ), 'b-neutral' ),
);
?>
<div class="wrap sodastma-admin sodastma-admin">
	<h1 class="display-lg"><?php esc_html_e( 'Dashboard', 'sodala-stay-manager' ); ?></h1>

	<?php if ( isset( $_GET['deleted_all'] ) ) : ?>
		<div class="notice notice-success is-dismissible sodastma-notice success">
			<p>
				<?php
				$deleted_count = absint( wp_unslash( $_GET['deleted_all'] ) );
				/* translators: %d: Anzahl endgültig gelöschter Aufenthalte */
				echo esc_html( sprintf( _n( '%d entfernter Aufenthalt endgültig aus der Datenbank gelöscht.', '%d entfernte Aufenthalte endgültig aus der Datenbank gelöscht.', $deleted_count, 'sodala-stay-manager' ), $deleted_count ) );
				?>
			</p>
		</div>
	<?php elseif ( isset( $_GET['deleted'] ) ) : ?>
		<div class="notice notice-success is-dismissible sodastma-notice success">
			<p><?php esc_html_e( 'Aufenthalt endgültig aus der Datenbank gelöscht.', 'sodala-stay-manager' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( isset( $_GET['imported_res'] ) ) : ?>
		<div class="notice notice-success is-dismissible sodastma-notice success">
			<p>
				<?php
				$imported_count = absint( wp_unslash( $_GET['imported_res'] ) );
				$skipped_count  = isset( $_GET['skipped_res'] ) ? absint( wp_unslash( $_GET['skipped_res'] ) ) : 0;
				/* translators: 1: importierte Aufenthalte, 2: bereits vorhandene Aufenthalte */
				echo esc_html( sprintf( __( 'Wiederherstellung abgeschlossen: %1$d Aufenthalt(e) erfolgreich importiert. %2$d bereits in der Datenbank vorhandene(r) Aufenthalt(e) blieben unverändert geschützt.', 'sodala-stay-manager' ), $imported_count, $skipped_count ) );
				?>
			</p>
			<?php if ( ! empty( $_GET['unmapped_cv'] ) ) : ?>
				<p style="margin-top:6px; color:var(--ink-muted);">
					<?php
					$unmapped_count  = absint( wp_unslash( $_GET['unmapped_cv'] ) );
					$unmapped_fields = ! empty( $_GET['unmapped_fields'] ) ? sanitize_text_field( wp_unslash( $_GET['unmapped_fields'] ) ) : '';
					if ( ! empty( $unmapped_fields ) ) {
						echo esc_html( sprintf(
							/* translators: 1: Anzahl nicht zugeordneter Werte, 2: Liste der Feldnamen */
							__( '%1$d Zusatzwerte konnten nicht zugeordnet werden, da die Felder (z. B. %2$s) nicht angelegt sind.', 'sodala-stay-manager' ),
							$unmapped_count,
							$unmapped_fields
						) );
					} else {
						echo esc_html( sprintf(
							/* translators: %d: Anzahl nicht zugeordneter Werte */
							__( '%d Zusatzwerte konnten nicht zugeordnet werden, da die Felder nicht angelegt sind.', 'sodala-stay-manager' ),
							$unmapped_count
						) );
					}
					?>
				</p>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( isset( $_GET['import_error'] ) ) : ?>
		<div class="notice notice-error is-dismissible sodastma-notice error" style="border-left-color: var(--danger);">
			<p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['import_error'] ) ) ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( isset( $_GET['export_error'] ) ) : ?>
		<div class="notice notice-error is-dismissible sodastma-notice error" style="border-left-color: var(--danger);">
			<p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['export_error'] ) ) ); ?></p>
		</div>
	<?php endif; ?>

	<?php
	$onboarding_resources = Sodastma_Resource::all();
	if ( 0 === (int) ( $counts['all'] ?? 0 ) ) :
		$has_resource = ! empty( $onboarding_resources );
		?>
		<div class="sodastma-onboarding-card" style="background: var(--surface-200); border: 1px solid var(--border); border-radius: var(--radius-lg); padding: var(--space-5); margin-bottom: var(--space-5); box-shadow: var(--shadow-sm);">
			<h2 class="display-md" style="margin: 0 0 6px; color: var(--ink);">
				<?php esc_html_e( 'Erste Schritte mit Sodala Stay Manager', 'sodala-stay-manager' ); ?>
			</h2>
			<p class="body" style="color: var(--ink-muted); margin: 0 0 var(--space-4);">
				<?php esc_html_e( 'Richte dein Buchungssystem in drei kurzen Schritten ein. Sobald die erste Buchung eingeht, verschwindet dieser Hinweis automatisch.', 'sodala-stay-manager' ); ?>
			</p>
			<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: var(--space-3);">
				<div style="background: var(--surface-100); border: 1px solid var(--border); border-radius: var(--radius-md); padding: var(--space-3);">
					<div class="body-strong" style="margin-bottom: 4px; color: <?php echo $has_resource ? 'var(--success, #1f7a63)' : 'var(--ink)'; ?>;">
						<?php echo $has_resource ? '✓ ' : '1. '; ?><?php esc_html_e( 'Unterkunft anlegen', 'sodala-stay-manager' ); ?>
					</div>
					<p class="caption" style="color: var(--ink-muted); margin: 0 0 8px;">
						<?php esc_html_e( 'Lege deine erste Ferienwohnung, ein Zimmer oder Einheiten inkl. Preis an.', 'sodala-stay-manager' ); ?>
					</p>
					<a href="<?php echo esc_url( admin_url( $has_resource ? 'admin.php?page=sodastma-resources' : 'admin.php?page=sodastma-resource-edit' ) ); ?>" class="btn <?php echo $has_resource ? 'btn-secondary' : 'btn-primary'; ?> caption-strong">
						<?php echo $has_resource ? esc_html__( 'Ressourcen ansehen', 'sodala-stay-manager' ) : esc_html__( 'Erste Ressource anlegen', 'sodala-stay-manager' ); ?>
					</a>
				</div>
				<div style="background: var(--surface-100); border: 1px solid var(--border); border-radius: var(--radius-md); padding: var(--space-3);">
					<div class="body-strong" style="margin-bottom: 4px; color: var(--ink);">
						2. <?php esc_html_e( 'E-Mail-Absender prüfen', 'sodala-stay-manager' ); ?>
					</div>
					<p class="caption" style="color: var(--ink-muted); margin: 0 0 8px;">
						<?php esc_html_e( 'Prüfe Absenderadresse und Vorlagen für automatische Buchungsbestätigungen.', 'sodala-stay-manager' ); ?>
					</p>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=sodastma-settings&tab=email' ) ); ?>" class="btn btn-secondary caption-strong">
						<?php esc_html_e( 'E-Mail-Einstellungen', 'sodala-stay-manager' ); ?>
					</a>
				</div>
				<div style="background: var(--surface-100); border: 1px solid var(--border); border-radius: var(--radius-md); padding: var(--space-3);">
					<div class="body-strong" style="margin-bottom: 4px; color: var(--ink);">
						3. <?php esc_html_e( 'Buchungsformular einbinden', 'sodala-stay-manager' ); ?>
					</div>
					<p class="caption" style="color: var(--ink-muted); margin: 0 0 8px;">
						<?php esc_html_e( 'Kopiere den fertigen Shortcode und füge ihn auf deiner Buchungsseite ein.', 'sodala-stay-manager' ); ?>
					</p>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=sodastma-settings&tab=shortcodes' ) ); ?>" class="btn btn-secondary caption-strong">
						<?php esc_html_e( 'Shortcode abrufen', 'sodala-stay-manager' ); ?>
					</a>
				</div>
			</div>
		</div>
	<?php endif; ?>

	<?php foreach ( $onboarding_resources as $resource ) : ?>
		<?php include SODASTMA_PLUGIN_DIR . 'admin/views/partials/booking-timeline.php'; ?>
	<?php endforeach; ?>

	<?php if ( $show_revenue_stats ) : ?>
		<?php include SODASTMA_PLUGIN_DIR . 'admin/views/partials/revenue-stat-cards.php'; ?>
	<?php endif; ?>

	<div class="sodastma-dashboard-controls sodastma-dashboard-controls">
		<div class="sodastma-pillbar body">
			<?php foreach ( $tabs as $key => $tab ) : ?>
				<?php
				$count     = (int) $tab['count'];
				$is_active = ( $key === $status );
				$is_star   = ! empty( $tab['is_star'] );

				// Filter die keine Ergebnisse anzeigen (0) ausblenden.
				// Aktiver Filter bleibt sichtbar.
				$is_hidden = false;
				if ( $count <= 0 && ! $is_active ) {
					if ( $is_star ) {
						$is_hidden = true;
					} else {
						continue;
					}
				}

				$tab_url = add_query_arg(
					array(
						'page'     => 'sodastma',
						'status'   => $key,
						'paged'    => false,
						'per_page' => ( 10 !== $per_page ? $per_page : null ),
						'orderby'  => false,
						'order'    => false,
						// Freitext des Nutzers: add_query_arg() kodiert nichts, ein "&" oder "#" im
						// Suchbegriff würde sonst den Link aufbrechen bzw. Parameter einschleusen.
						's'        => ( '' !== $search ? rawurlencode( $search ) : null ),
					)
				);
				?>
				<a class="pill<?php echo $is_active ? ' active' : ''; ?><?php echo $is_star ? ' pill-starred' : ''; ?>" href="<?php echo esc_url( $tab_url ); ?>"<?php echo $is_star ? ' title="' . esc_attr__( 'Stern / Favoriten', 'sodala-stay-manager' ) . '" aria-label="' . esc_attr__( 'Stern / Favoriten', 'sodala-stay-manager' ) . '"' : ''; ?><?php if ( $is_hidden ) : ?> style="display: none;"<?php endif; ?>>
					<?php echo esc_html( $tab['label'] ); ?> <span class="n<?php echo $is_star ? ' sodastma-pill-star-count' : ''; ?>">(<?php echo esc_html( $tab['count'] ); ?>)</span>
				</a>
			<?php endforeach; ?>
		</div>

		<div class="sodastma-table-controls caption">
			<form method="get" class="sodastma-search-form" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" role="search">
				<input type="hidden" name="page" value="sodastma" />
				<?php if ( 'upcoming' !== $status ) : ?>
					<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>" />
				<?php endif; ?>
				<?php if ( 10 !== $per_page ) : ?>
					<input type="hidden" name="per_page" value="<?php echo esc_attr( $per_page ); ?>" />
				<?php endif; ?>
				<?php if ( 'arrival' !== $orderby ) : ?>
					<input type="hidden" name="orderby" value="<?php echo esc_attr( $orderby ); ?>" />
				<?php endif; ?>
				<?php if ( ( 'created_at' === $orderby ? 'desc' : 'asc' ) !== $order ) : ?>
					<input type="hidden" name="order" value="<?php echo esc_attr( $order ); ?>" />
				<?php endif; ?>

				<div class="sodastma-search-input-wrap">
					<svg class="search-icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<circle cx="11" cy="11" r="8"></circle>
						<line x1="21" y1="21" x2="16.65" y2="16.65"></line>
					</svg>
					<input
						type="search"
						name="s"
						id="sodastma-search-name"
						class="sodastma-search-input caption"
						value="<?php echo esc_attr( $search ); ?>"
						placeholder="<?php esc_attr_e( 'filtern…', 'sodala-stay-manager' ); ?>"
						aria-label="<?php esc_attr_e( 'Reservierungen filtern', 'sodala-stay-manager' ); ?>"
						autocomplete="off"
					/>
					<?php if ( '' !== $search ) : ?>
						<a href="<?php echo esc_url( remove_query_arg( array( 's', 'paged' ) ) ); ?>" class="search-clear-btn" title="<?php esc_attr_e( 'Filter zurücksetzen', 'sodala-stay-manager' ); ?>" aria-label="<?php esc_attr_e( 'Filter zurücksetzen', 'sodala-stay-manager' ); ?>">&times;</a>
					<?php endif; ?>
				</div>
			</form>

			<div class="sodastma-per-page-group">
				<span class="per-page-label"><?php esc_html_e( 'Einträge:', 'sodala-stay-manager' ); ?></span>
				<div class="sodastma-segmented-control" role="group" aria-label="<?php esc_attr_e( 'Einträge pro Seite', 'sodala-stay-manager' ); ?>">
					<?php foreach ( $per_page_options as $opt ) : ?>
						<a class="segment<?php echo $opt === $per_page ? ' active' : ''; ?>" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'per_page' => $opt, 'paged' => 1 ) ), 'sodastma_dashboard_per_page' ) ); ?>">
							<?php echo esc_html( $opt ); ?>
						</a>
					<?php endforeach; ?>
				</div>
			</div>
			<?php if ( $total_pages > 1 ) : ?>
				<div class="sodastma-pagination-mini">
					<?php if ( $paged > 1 ) : ?>
						<a class="nav-btn prev" href="<?php echo esc_url( add_query_arg( array( 'paged' => $paged - 1 ) ) ); ?>" title="<?php esc_attr_e( 'Vorherige Seite', 'sodala-stay-manager' ); ?>" aria-label="<?php esc_attr_e( 'Vorherige Seite', 'sodala-stay-manager' ); ?>">&lsaquo;</a>
					<?php else : ?>
						<span class="nav-btn prev disabled" aria-disabled="true">&lsaquo;</span>
					<?php endif; ?>

					<span class="page-info">
						<?php
						/* translators: 1: aktuelle Seite, 2: Gesamtseiten */
						echo esc_html( sprintf( __( 'Seite %1$d von %2$d', 'sodala-stay-manager' ), $paged, $total_pages ) );
						?>
					</span>

					<?php if ( $paged < $total_pages ) : ?>
						<a class="nav-btn next" href="<?php echo esc_url( add_query_arg( array( 'paged' => $paged + 1 ) ) ); ?>" title="<?php esc_attr_e( 'Nächste Seite', 'sodala-stay-manager' ); ?>" aria-label="<?php esc_attr_e( 'Nächste Seite', 'sodala-stay-manager' ); ?>">&rsaquo;</a>
					<?php else : ?>
						<span class="nav-btn next disabled" aria-disabled="true">&rsaquo;</span>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
	</div>

	<div class="sodastma-list-scroll-wrapper">
		<div class="sodastma-list" tabindex="0" role="region" aria-label="<?php esc_attr_e( 'Reservierungsliste', 'sodala-stay-manager' ); ?>">
			<?php if ( empty( $list ) ) : ?>
				<?php if ( '' !== $search ) : ?>
					<p class="sodastma-list-empty body">
						<?php
						/* translators: %s: Suchbegriff */
						echo esc_html( sprintf( __( 'Keine Reservierungen für „%s“ gefunden.', 'sodala-stay-manager' ), $search ) );
						?>
						<a class="reset-link" href="<?php echo esc_url( remove_query_arg( array( 's', 'paged' ) ) ); ?>"><?php esc_html_e( 'Filter zurücksetzen', 'sodala-stay-manager' ); ?></a>
					</p>
				<?php else : ?>
					<p class="sodastma-list-empty body"><?php esc_html_e( 'Keine Reservierungen in dieser Ansicht.', 'sodala-stay-manager' ); ?></p>
				<?php endif; ?>
		<?php else : ?>
			<div class="sodastma-list-header caption-strong">
				<div class="th-col th-cb">
					<input type="checkbox" id="sodastma-select-all-reservations" title="<?php esc_attr_e( 'Alle auf dieser Seite auswählen', 'sodala-stay-manager' ); ?>" aria-label="<?php esc_attr_e( 'Alle Reservierungen dieser Seite auswählen', 'sodala-stay-manager' ); ?>" />
				</div>
				<div class="th-col th-date">
					<a class="th-sort-link<?php echo 'arrival' === $orderby ? ' is-sorted' : ''; ?>"
					   href="<?php echo esc_url( $sort_url_arrival ); ?>"
					   title="<?php echo 'arrival' === $orderby && 'asc' === $order ? esc_attr__( 'Nach Anreise absteigend sortieren', 'sodala-stay-manager' ) : esc_attr__( 'Nach Anreise aufsteigend sortieren', 'sodala-stay-manager' ); ?>">
						<span><?php esc_html_e( 'Datum', 'sodala-stay-manager' ); ?></span>
						<span class="sort-icon" aria-hidden="true">
							<?php if ( 'arrival' === $orderby ) : ?>
								<?php if ( 'asc' === $order ) : ?>
									<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="18 15 12 9 6 15"></polyline></svg>
								<?php else : ?>
									<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>
								<?php endif; ?>
							<?php else : ?>
								<svg class="sort-idle" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="7 15 12 20 17 15"></polyline><polyline points="7 9 12 4 17 9"></polyline></svg>
							<?php endif; ?>
						</span>
					</a>
				</div>
				<div class="th-col th-name"><?php esc_html_e( 'Name', 'sodala-stay-manager' ); ?></div>
				<div class="th-col th-booked-at">
					<a class="th-sort-link<?php echo 'created_at' === $orderby ? ' is-sorted' : ''; ?>"
					   href="<?php echo esc_url( $sort_url_created ); ?>"
					   title="<?php echo 'created_at' === $orderby && 'desc' === $order ? esc_attr__( 'Nach Reserviert aufsteigend sortieren', 'sodala-stay-manager' ) : esc_attr__( 'Nach Reserviert absteigend sortieren (neueste zuerst)', 'sodala-stay-manager' ); ?>">
						<span><?php esc_html_e( 'Reserviert', 'sodala-stay-manager' ); ?></span>
						<span class="sort-icon" aria-hidden="true">
							<?php if ( 'created_at' === $orderby ) : ?>
								<?php if ( 'asc' === $order ) : ?>
									<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="18 15 12 9 6 15"></polyline></svg>
								<?php else : ?>
									<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>
								<?php endif; ?>
							<?php else : ?>
								<svg class="sort-idle" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="7 15 12 20 17 15"></polyline><polyline points="7 9 12 4 17 9"></polyline></svg>
							<?php endif; ?>
						</span>
					</a>
				</div>
				<div class="th-col th-status"><?php esc_html_e( 'Status', 'sodala-stay-manager' ); ?></div>
				<div class="th-col th-people"><?php esc_html_e( 'Personen', 'sodala-stay-manager' ); ?></div>
				<div class="th-col th-fields"><?php esc_html_e( 'Ressource', 'sodala-stay-manager' ); ?></div>
				<div class="th-col th-custom-info"><?php esc_html_e( 'Sonstige Informationen (Felder)', 'sodala-stay-manager' ); ?></div>
				<div class="th-col th-price"><?php esc_html_e( 'Preis', 'sodala-stay-manager' ); ?></div>
			</div>
			<?php foreach ( $list as $res ) : ?>
				<?php
				$badge = $status_labels[ $res->status ] ?? array( $res->status, 'b-neutral' );
				// Date-only: Ankunfts-/Abreisezeit duerfen die angezeigte Naechtezahl nicht verfaelschen.
				$nights = ( new DateTime( substr( $res->departure, 0, 10 ) ) )->diff( new DateTime( substr( $res->arrival, 0, 10 ) ) )->days;

				// Vorlauf / Rueckstand in Tagen wie in der PWA-Liste (z. B. "+5", "-12", "+0").
				$today_dt    = new DateTime( current_time( 'Y-m-d' ) );
				$arrival_dt  = new DateTime( substr( $res->arrival, 0, 10 ) );
				$days_diff   = (int) $today_dt->diff( $arrival_dt )->format( '%r%a' );
				$days_prefix = ( $days_diff >= 0 ? '+' : '' ) . $days_diff;

				$created_ts = ! empty( $res->created_at ) ? strtotime( $res->created_at ) : 0;
				if ( $created_ts > 0 ) {
					/* translators: %s: relative time like '2 Monate' */
					$rel_time = sprintf( __( '%s her', 'sodala-stay-manager' ), human_time_diff( $created_ts, current_time( 'timestamp' ) ) );
					$abs_date = date_i18n( 'd.m.Y', $created_ts );
					$full_dt  = date_i18n( 'd.m.Y H:i', $created_ts );
				} else {
					$rel_time = '—';
					$abs_date = '';
					$full_dt  = '';
				}
				?>
				<div class="row" data-reservation-id="<?php echo esc_attr( $res->id ); ?>">
					<div class="cb">
						<?php
						/* translators: %d: Aufenthalts-ID */
						$res_cb_label = sprintf( __( 'Aufenthalt #%d auswählen', 'sodala-stay-manager' ), $res->id );
						?>
						<input type="checkbox" class="sodastma-reservation-cb" value="<?php echo esc_attr( $res->id ); ?>" aria-label="<?php echo esc_attr( $res_cb_label ); ?>" />
						<?php $is_fav = in_array( (int) $res->id, $starred_ids, true ); ?>
						<button type="button" class="sodastma-star-toggle<?php echo $is_fav ? ' is-starred' : ''; ?>" data-id="<?php echo esc_attr( $res->id ); ?>" title="<?php echo $is_fav ? esc_attr__( 'Stern entfernen', 'sodala-stay-manager' ) : esc_attr__( 'Mit Stern markieren', 'sodala-stay-manager' ); ?>" aria-label="<?php echo $is_fav ? esc_attr__( 'Stern entfernen', 'sodala-stay-manager' ) : esc_attr__( 'Mit Stern markieren', 'sodala-stay-manager' ); ?>">
							<svg class="star-icon" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
								<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon>
							</svg>
						</button>
					</div>
					<div class="date">
						<span class="d body-strong"><span class="days-until caption"><?php echo esc_html( $days_prefix ); ?> &middot; </span><span class="arrival-date"><?php echo esc_html( date_i18n( 'd M Y', strtotime( $res->arrival ) ) ); ?></span></span>
						<span class="o caption"><strong class="nights">(<?php echo esc_html( $nights ); ?>)</strong> &middot; <?php echo esc_html( date_i18n( 'd M Y', strtotime( $res->departure ) ) ); ?></span>
					</div>
					<div class="name">
						<a class="body-strong" href="<?php echo esc_url( admin_url( 'admin.php?page=sodastma-reservation&id=' . $res->id ) ); ?>"><?php echo esc_html( $res->guest_name ); ?></a>
						<span class="id data-sm">#<?php echo esc_html( $res->id ); ?></span>
						<?php if ( 'ical' === $res->source ) : ?>
							<span class="chip caption" title="<?php esc_attr_e( 'Über einen iCal-Import-Feed synchronisiert', 'sodala-stay-manager' ); ?>"><?php esc_html_e( 'Extern (ICS)', 'sodala-stay-manager' ); ?></span>
						<?php endif; ?>
						<?php do_action( 'sodastma_dashboard_row_badges', $res ); // Erweiterungspunkt, z. B. Hinweis auf offene Gast-Anfragen (Pro). ?>
						<?php if ( 'cancelled' === $res->status ) : ?>
							<a class="action-delete-forever caption" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=sodastma&status=cancelled&sodastma_delete_reservation=' . $res->id ), 'sodastma_delete_reservation' ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Reservierung wirklich endgültig aus der Datenbank löschen?', 'sodala-stay-manager' ) ); ?>');" title="<?php esc_attr_e( 'Endgültig löschen', 'sodala-stay-manager' ); ?>">
								<?php esc_html_e( 'Endgültig löschen', 'sodala-stay-manager' ); ?>
							</a>
						<?php endif; ?>
					</div>
					<div class="booked-at" title="<?php echo esc_attr( $full_dt ); ?>">
						<span class="rel caption-strong"><?php echo esc_html( $rel_time ); ?></span>
						<?php if ( $abs_date ) : ?>
							<span class="abs data-sm"><?php echo esc_html( $abs_date ); ?></span>
						<?php endif; ?>
					</div>
					<div class="badge <?php echo esc_attr( $badge[1] ); ?> caption-strong"><?php echo esc_html( $badge[0] ); ?></div>
					<div class="people caption">
						<?php
						$adults_num   = (int) $res->adults;
						$children_num = (int) $res->children;
						if ( $children_num > 0 ) {
							echo esc_html(
								sprintf(
									/* translators: 1: Anzahl Erwachsene, 2: Anzahl Kinder */
									__( '%1$d Erw. · %2$d Ki.', 'sodala-stay-manager' ),
									$adults_num,
									$children_num
								)
							);
						} else {
							echo esc_html(
								sprintf(
									/* translators: %d: Anzahl Erwachsene */
									__( '%d Erw.', 'sodala-stay-manager' ),
									$adults_num
								)
							);
						}
						?>
					</div>
					<?php if ( ! ( 1 === $total_resource_count && 0 === $resources_with_multi_units ) ) : ?>
					<div class="fields">
						<?php
						$res_unit_count = $resource_unit_count_map[ $res->resource_id ] ?? 1;
						$unit_chip_style = ! empty( $res->unit_color ) ? Sodastma_Resource::unit_color_style( $res->unit_color ) : '';
						if ( 1 === $total_resource_count && $resources_with_multi_units > 0 ) {
							// Fall 1: Nur 1 Ferienwohnung mit mehreren Einheiten -> Name der Einheit
							$unit_text = ! empty( $res->unit_label ) ? $res->unit_label : $res->resource_title;
							echo '<span class="chip caption" style="' . esc_attr( $unit_chip_style ) . '">' . esc_html( $unit_text ) . '</span>';
						} elseif ( $total_resource_count > 1 && $resources_with_multi_units > 0 ) {
							// Fall 2: Mehrere Ferienwohnungen mit Einheiten -> zweizeilig
							if ( ! empty( $res->unit_label ) && $res_unit_count > 1 ) {
								echo '<span class="chip caption chip-multiline" style="' . esc_attr( $unit_chip_style ) . '"><span class="chip-title">' . esc_html( $res->resource_title ) . '</span><span class="chip-unit">' . esc_html( $res->unit_label ) . '</span></span>';
							} else {
								echo '<span class="chip caption">' . esc_html( $res->resource_title ) . '</span>';
							}
						} else {
							// Fall 3: Mehrere FW mit je 1 Einheit (oder 1 FW mit 1 Einheit) -> Name der FW
							echo '<span class="chip caption">' . esc_html( $res->resource_title ) . '</span>';
						}
						?>
					</div>
					<?php endif; ?>
					<div class="custom-info caption">
						<?php
						$has_info = false;
						if ( ! empty( $res->guest_street ) ) :
							$has_info = true;
							?>
							<div class="info-row"><span class="info-key"><?php esc_html_e( 'Straße', 'sodala-stay-manager' ); ?>:</span> <span class="info-val"><?php echo esc_html( $res->guest_street ); ?></span></div>
						<?php endif; ?>
						<?php
						$city_str = trim( ( $res->guest_zip ?? '' ) . ' ' . ( $res->guest_city ?? '' ) );
						if ( ! empty( $city_str ) ) :
							$has_info = true;
							?>
							<div class="info-row"><span class="info-key"><?php esc_html_e( 'Ort', 'sodala-stay-manager' ); ?>:</span> <span class="info-val"><?php echo esc_html( $city_str ); ?></span></div>
						<?php endif; ?>
						<?php
						if ( ! empty( $res->guest_country ) && 'DE' !== strtoupper( $res->guest_country ) ) :
							$has_info = true;
							?>
							<div class="info-row"><span class="info-key"><?php esc_html_e( 'Land', 'sodala-stay-manager' ); ?>:</span> <span class="info-val"><?php echo esc_html( $res->guest_country ); ?></span></div>
						<?php endif; ?>
						<?php
						$res_custom = $custom_fields_map[ (int) $res->id ] ?? array();
						foreach ( $res_custom as $cf ) :
							if ( 'checkbox' === $cf->field_type && '1' !== (string) $cf->value ) {
								continue;
							}
							$cf_val = ! empty( $cf->option_label ) ? $cf->option_label : $cf->value;
							if ( 'checkbox' === $cf->field_type ) {
								$cf_val = __( 'Ja', 'sodala-stay-manager' );
							}
							if ( '' !== trim( (string) $cf_val ) ) :
								$has_info = true;
								?>
								<div class="info-row"><span class="info-key"><?php echo esc_html( $cf->label ); ?>:</span> <span class="info-val"><?php echo esc_html( $cf_val ); ?></span></div>
							<?php
							endif;
						endforeach;
						?>
						<?php if ( ! empty( $res->notes ) ) :
							$has_info = true;
							?>
							<div class="info-row info-notes" title="<?php echo esc_attr( $res->notes ); ?>"><span class="info-key"><?php esc_html_e( 'Nachricht', 'sodala-stay-manager' ); ?>:</span> <span class="info-val info-notes-text"><?php echo esc_html( $res->notes ); ?></span></div>
						<?php endif; ?>
						<?php if ( ! $has_info ) : ?>
							<span class="empty-dash">&mdash;</span>
						<?php endif; ?>
					</div>
					<?php
					$total_price    = (float) $res->total_price;
					$paid_amount    = (float) ( $res->paid_amount ?? 0 );
					$pay_info       = Sodastma_Reservation::payment_display_info( $total_price, $paid_amount );
					$paid_pct       = $pay_info['pct'];
					$payment_status = $pay_info['status'];
					?>
					<div class="price" data-paid-pct="<?php echo esc_attr( $paid_pct ); ?>" data-payment-status="<?php echo esc_attr( $payment_status ); ?>">
						<span class="amt-line">
							<span class="amt amount price-color-<?php echo esc_attr( $payment_status ); ?>"><?php echo esc_html( Sodastma_Ajax::format_price( $total_price ) ); ?></span>
							<?php if ( ! empty( $res->exclude_from_revenue ) ) : ?>
								<span class="price-excluded-icon" title="<?php esc_attr_e( 'Bei Umsatzberechnung ausgeschlossen', 'sodala-stay-manager' ); ?>" aria-label="<?php esc_attr_e( 'Bei Umsatzberechnung ausgeschlossen', 'sodala-stay-manager' ); ?>">
									<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
										<circle cx="12" cy="12" r="10"></circle>
										<line x1="4.93" y1="4.93" x2="19.07" y2="19.07"></line>
									</svg>
								</span>
							<?php endif; ?>
						</span>
						<?php
						/* translators: 1: bezahlter Betrag, 2: Prozentwert */
						$paid_pct_title = sprintf( __( '%1$s bezahlt (%2$d%%)', 'sodala-stay-manager' ), Sodastma_Ajax::format_price( $paid_amount ), $paid_pct );
						?>
						<span class="caption paid-pct paid-pct-<?php echo esc_attr( $payment_status ); ?>" title="<?php echo esc_attr( $paid_pct_title ); ?>">
							<?php
							/* translators: %d: Prozent bezahlt */
							echo esc_html( sprintf( __( '%d %%', 'sodala-stay-manager' ), $paid_pct ) );
							?>
						</span>
						<?php if ( 'partial' === $payment_status ) : ?>
							<span class="open caption open-partial" title="<?php echo esc_attr( $paid_pct_title ); ?>">
								<?php
								/* translators: %s: Offener Betrag */
								echo esc_html( sprintf( __( '%s offen', 'sodala-stay-manager' ), Sodastma_Ajax::format_price( $pay_info['open'] ) ) );
								?>
							</span>
						<?php endif; ?>
					</div>
				</div>
			<?php endforeach; ?>
		<?php endif; ?>
		</div>
		<?php if ( ! empty( $list ) ) : ?>
			<div class="sodastma-list-sticky-scroll" aria-label="<?php esc_attr_e( 'Tabelle horizontal scrollen', 'sodala-stay-manager' ); ?>" tabindex="0" role="scrollbar" aria-orientation="horizontal">
				<div class="sodastma-list-sticky-scroll-content"></div>
			</div>
		<?php endif; ?>
	</div>

	<?php if ( 'cancelled' === $status && ! empty( $list ) ) : ?>
		<div class="sodastma-trash-actions">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=sodastma&status=cancelled' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Möchtest du wirklich alle entfernten Reservierungen endgültig aus der Datenbank löschen? Diese Aktion kann nicht rückgängig gemacht werden.', 'sodala-stay-manager' ) ); ?>');">
				<?php wp_nonce_field( 'sodastma_empty_cancelled' ); ?>
				<input type="hidden" name="sodastma_action" value="empty_cancelled" />
				<button type="submit" class="btn sodastma-btn-purge body-strong" id="sodastma-btn-purge-trash">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<polyline points="3 6 5 6 21 6"></polyline>
						<path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
						<line x1="10" y1="11" x2="10" y2="17"></line>
						<line x1="14" y1="11" x2="14" y2="17"></line>
					</svg>
					<?php esc_html_e( 'Endgültig löschen', 'sodala-stay-manager' ); ?>
				</button>
			</form>
		</div>
	<?php endif; ?>

	<div class="sodastma-pagination-footer caption">
		<div class="pagination-info">
			<?php
			if ( $total_items > 0 ) {
				if ( '' !== $search ) {
					/* translators: 1: start item index, 2: end item index, 3: total items count, 4: search query */
					echo esc_html( sprintf( __( 'Einträge %1$d–%2$d von %3$d (gefiltert nach „%4$s“)', 'sodala-stay-manager' ), $start_item, $end_item, $total_items, $search ) );
				} else {
					/* translators: 1: start item index, 2: end item index, 3: total items count */
					echo esc_html( sprintf( __( 'Einträge %1$d–%2$d von %3$d', 'sodala-stay-manager' ), $start_item, $end_item, $total_items ) );
				}
			} else {
				if ( '' !== $search ) {
					/* translators: %s: Suchbegriff */
					echo esc_html( sprintf( __( '0 Einträge für „%s“', 'sodala-stay-manager' ), $search ) );
				} else {
					echo esc_html( __( '0 Einträge', 'sodala-stay-manager' ) );
				}
			}
			?>
		</div>

		<div class="sodastma-bulk-selection-bar" id="sodastma-bulk-selection-bar" style="display: none;">
			<button type="button" class="sodastma-btn-icon-danger" id="sodastma-btn-bulk-remove" title="<?php esc_attr_e( 'Ausgewählte Aufenthalte entfernen', 'sodala-stay-manager' ); ?>" aria-label="<?php esc_attr_e( 'Ausgewählte Aufenthalte entfernen', 'sodala-stay-manager' ); ?>">
				<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
					<polyline points="3 6 5 6 21 6"></polyline>
					<path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
					<line x1="10" y1="11" x2="10" y2="17"></line>
					<line x1="14" y1="11" x2="14" y2="17"></line>
				</svg>
			</button>
			<span class="sodastma-bulk-selection-count" id="sodastma-bulk-selection-count"></span>
		</div>

		<div class="pagination-actions">
			<button type="button" class="btn btn-secondary caption-strong sodastma-open-export-modal-btn" id="sodastma-btn-open-export" style="display: inline-flex; align-items: center; gap: 6px; height: 32px; padding: 0 12px;" title="<?php esc_attr_e( 'Aufenthalte exportieren & importieren', 'sodala-stay-manager' ); ?>">
				<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
				<span><?php esc_html_e( 'Aufenthalte exportieren & importieren', 'sodala-stay-manager' ); ?></span>
			</button>
		</div>

		<?php if ( $total_pages > 1 ) : ?>
			<div class="pagination-pages">
				<?php if ( $paged > 1 ) : ?>
					<a class="page-link prev" href="<?php echo esc_url( add_query_arg( array( 'paged' => $paged - 1 ) ) ); ?>">&lsaquo; <?php esc_html_e( 'Zurück', 'sodala-stay-manager' ); ?></a>
				<?php endif; ?>

				<?php
				$page_links = array();
				if ( $total_pages <= 7 ) {
					for ( $i = 1; $i <= $total_pages; $i++ ) {
						$page_links[] = $i;
					}
				} else {
					$page_links[] = 1;
					if ( $paged > 3 ) {
						$page_links[] = '...';
					}
					$p_start = max( 2, $paged - 1 );
					$p_end   = min( $total_pages - 1, $paged + 1 );
					for ( $i = $p_start; $i <= $p_end; $i++ ) {
						$page_links[] = $i;
					}
					if ( $paged < $total_pages - 2 ) {
						$page_links[] = '...';
					}
					$page_links[] = $total_pages;
				}

				foreach ( $page_links as $pl ) :
					if ( '...' === $pl ) :
						?>
						<span class="page-ellipsis">&hellip;</span>
					<?php elseif ( $pl === $paged ) : ?>
						<span class="page-num active" aria-current="page"><?php echo esc_html( $pl ); ?></span>
					<?php else : ?>
						<a class="page-num" href="<?php echo esc_url( add_query_arg( array( 'paged' => $pl ) ) ); ?>"><?php echo esc_html( $pl ); ?></a>
					<?php endif; ?>
				<?php endforeach; ?>

				<?php if ( $paged < $total_pages ) : ?>
					<a class="page-link next" href="<?php echo esc_url( add_query_arg( array( 'paged' => $paged + 1 ) ) ); ?>"><?php esc_html_e( 'Weiter', 'sodala-stay-manager' ); ?> &rsaquo;</a>
				<?php endif; ?>
			</div>
		<?php endif; ?>
	</div>

	<!-- Export & Import Modal Dialog -->
	<div id="sodastma-modal-export-import" class="sodastma-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="sodastma-export-modal-title">
		<div class="sodastma-modal-container" style="max-width: 680px;">
			<div class="sodastma-modal-header">
				<h2 id="sodastma-export-modal-title" class="sodastma-modal-title">
					<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
					<?php esc_html_e( 'Aufenthalte exportieren & importieren', 'sodala-stay-manager' ); ?>
				</h2>
				<button type="button" class="sodastma-modal-close sodastma-close-export-modal" id="sodastma-modal-export-close" aria-label="<?php esc_attr_e( 'Schließen', 'sodala-stay-manager' ); ?>">&times;</button>
			</div>

			<div class="sodastma-modal-tabs">
				<button type="button" class="sodastma-modal-tab is-active" id="sodastma-tab-btn-export" data-tab="export">
					<?php esc_html_e( 'Exportieren', 'sodala-stay-manager' ); ?>
				</button>
				<button type="button" class="sodastma-modal-tab" id="sodastma-tab-btn-import" data-tab="import">
					<?php esc_html_e( 'Importieren (Sicherung)', 'sodala-stay-manager' ); ?>
				</button>
			</div>

			<!-- TAB 1: EXPORT -->
			<div id="sodastma-tab-content-export" class="sodastma-modal-body">
				<form method="post" id="sodastma-export-reservations-form" action="<?php echo esc_url( admin_url( 'admin.php?page=sodastma' ) ); ?>">
					<?php wp_nonce_field( 'sodastma_export_reservations' ); ?>
					<input type="hidden" name="sodastma_action" value="export_reservations" />
					<input type="hidden" name="export_status" value="<?php echo esc_attr( $status ); ?>" />
					<input type="hidden" name="export_search" value="<?php echo esc_attr( $search ); ?>" />
					<input type="hidden" name="selected_reservations" id="sodastma-export-selected-ids-input" value="" />

					<p class="body" style="color: var(--ink-muted); margin: 0 0 var(--space-4);">
						<?php esc_html_e( 'Wähle den gewünschten Umfang und das Dateiformat für den Export der Aufenthaltsdaten.', 'sodala-stay-manager' ); ?>
					</p>

					<div class="field" style="margin-bottom: var(--space-4);">
						<label class="label body-strong" style="display: block; margin-bottom: var(--space-2);"><?php esc_html_e( 'Umfang des Exports', 'sodala-stay-manager' ); ?></label>
						<div class="sodastma-radio-card-group">
							<label class="sodastma-radio-card is-selected" id="sodastma-card-scope-filtered">
								<input type="radio" name="export_scope" value="filtered" id="sodastma-scope-filtered-radio" checked />
								<div class="sodastma-radio-card-label">
									<strong class="body-strong"><?php esc_html_e( 'Aktuell gefilterte Aufenthalte', 'sodala-stay-manager' ); ?></strong>
									<span class="caption" style="color: var(--ink-muted);">
										<?php
										$active_tab_label = $tabs[ $status ]['label'] ?? $status;
										if ( '' !== $search ) {
											/* translators: 1: Ansichtsname, 2: Suchbegriff, 3: Anzahl */
											echo esc_html( sprintf( __( 'Ansicht „%1$s“ mit Suchfilter „%2$s“ (%3$d Einträge)', 'sodala-stay-manager' ), $active_tab_label, $search, $total_items ) );
										} else {
											/* translators: 1: Ansichtsname, 2: Anzahl */
											echo esc_html( sprintf( __( 'Ansicht „%1$s“ (%2$d Einträge)', 'sodala-stay-manager' ), $active_tab_label, $total_items ) );
										}
										?>
									</span>
								</div>
							</label>

							<label class="sodastma-radio-card" id="sodastma-card-scope-all">
								<input type="radio" name="export_scope" value="all" id="sodastma-scope-all-radio" />
								<div class="sodastma-radio-card-label">
									<strong class="body-strong"><?php esc_html_e( 'Alle Aufenthalte', 'sodala-stay-manager' ); ?></strong>
									<?php
									/* translators: %d: Anzahl aller Einträge */
									$all_count_hint = sprintf( __( 'Komplette Aufenthaltsdatenbank (%d Einträge über alle Status)', 'sodala-stay-manager' ), (int) ( $counts['all'] ?? 0 ) );
									?>
									<span class="caption" style="color: var(--ink-muted);"><?php echo esc_html( $all_count_hint ); ?></span>
								</div>
							</label>

							<label class="sodastma-radio-card" id="sodastma-card-scope-selected">
								<input type="radio" name="export_scope" value="selected" id="sodastma-scope-selected-radio" />
								<div class="sodastma-radio-card-label">
									<strong class="body-strong"><?php esc_html_e( 'Nur ausgewählte Aufenthalte', 'sodala-stay-manager' ); ?></strong>
									<span class="caption" id="sodastma-scope-selected-hint" style="color: var(--ink-muted);"><?php esc_html_e( '0 Aufenthalte in der Tabelle ausgewählt', 'sodala-stay-manager' ); ?></span>
								</div>
							</label>
						</div>
					</div>

					<div class="field" style="margin-bottom: var(--space-4);">
						<label class="label body-strong" style="display: block; margin-bottom: var(--space-2);"><?php esc_html_e( 'Dateiformat', 'sodala-stay-manager' ); ?></label>
						<div style="display: flex; gap: var(--space-3);">
							<label class="sodastma-radio-card is-selected" id="sodastma-card-fmt-json" style="flex: 1;">
								<input type="radio" name="export_format" value="json" id="sodastma-format-json-radio" checked />
								<div class="sodastma-radio-card-label">
									<strong class="body-strong">JSON</strong>
									<span class="caption" style="color: var(--ink-muted);"><?php esc_html_e( 'Vollständige Sicherung (inkl. Zusatzfelder, Preiszeilen, Rechnungen) – direkt wieder importierbar', 'sodala-stay-manager' ); ?></span>
								</div>
							</label>

							<label class="sodastma-radio-card" id="sodastma-card-fmt-csv" style="flex: 1;">
								<input type="radio" name="export_format" value="csv" id="sodastma-format-csv-radio" />
								<div class="sodastma-radio-card-label">
									<strong class="body-strong">CSV</strong>
									<span class="caption" style="color: var(--ink-muted);"><?php esc_html_e( 'Excel & Tabellenkalkulation (UTF-8 mit BOM, Semikolon-getrennt)', 'sodala-stay-manager' ); ?></span>
								</div>
							</label>
						</div>
					</div>

					<!-- Option: Exportieren & Entfernen -->
					<div class="sodastma-warning-checkbox-card">
						<input type="checkbox" name="delete_after_export" id="sodastma-delete-after-export" value="1" />
						<div>
							<strong class="body-strong" style="color: var(--ink);"><?php esc_html_e( 'Exportieren & Entfernen (Aufenthalte nach Download löschen)', 'sodala-stay-manager' ); ?></strong>
							<p class="caption" style="color: var(--ink-muted); margin: 3px 0 0;">
								<?php esc_html_e( 'Entfernt die exportierten Aufenthalts-IDs aus der Datenbank. Ideal zur Bereinigung und Archivierung alter Aufenthalte. Sie können über die erzeugte Sicherungsdatei jederzeit mit derselben ID wiederhergestellt werden.', 'sodala-stay-manager' ); ?>
							</p>
						</div>
					</div>

					<div style="display: flex; justify-content: flex-end; gap: var(--space-2); margin-top: var(--space-5);">
						<button type="button" class="btn btn-secondary sodastma-close-export-modal"><?php esc_html_e( 'Abbrechen', 'sodala-stay-manager' ); ?></button>
						<button type="submit" id="sodastma-btn-submit-export" class="btn btn-primary body-strong">
							<?php esc_html_e( 'Aufenthalte exportieren', 'sodala-stay-manager' ); ?>
						</button>
					</div>
				</form>
			</div>

			<!-- TAB 2: IMPORT -->
			<div id="sodastma-tab-content-import" class="sodastma-modal-body" style="display: none;">
				<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin.php?page=sodastma' ) ); ?>" id="sodastma-form-import">
					<?php wp_nonce_field( 'sodastma_import_reservations' ); ?>
					<input type="hidden" name="sodastma_action" value="import_reservations" />

					<p class="body" style="color: var(--ink-muted); margin: 0 0 var(--space-4);">
						<?php esc_html_e( 'Spielt eine exportierte JSON- oder CSV-Sicherung von Aufenthalten wieder ein.', 'sodala-stay-manager' ); ?>
					</p>

					<div class="sodastma-notice info" style="background: var(--surface-100); border: 1px solid var(--border); border-radius: var(--radius-md); padding: var(--space-3) var(--space-4); margin-bottom: var(--space-4);">
						<strong class="body-strong" style="display: block; margin-bottom: 4px; color: var(--ink);">
							🛡️ <?php esc_html_e( 'Sicherer, nicht-destruktiver Import', 'sodala-stay-manager' ); ?>
						</strong>
						<span class="caption" style="color: var(--ink-muted);">
							<?php esc_html_e( 'Bereits in der Datenbank vorhandene Aufenthalts-IDs werden NICHT überschrieben oder verändert. Es werden ausschließlich fehlende IDs mit all ihren Gästedaten, Einheiten, Beträgen und Zusatzfeldern wiederhergestellt.', 'sodala-stay-manager' ); ?>
						</span>
					</div>

					<div class="field" style="margin-bottom: var(--space-4);">
						<label class="label body-strong" style="display: block; margin-bottom: var(--space-2);"><?php esc_html_e( 'Sicherungsdatei (.json oder .csv)', 'sodala-stay-manager' ); ?></label>
						<input type="file" name="import_reservations_file" id="sodastma-import-reservations-file" accept=".json,.csv,application/json,text/csv" required />
					</div>

					<div style="display: flex; justify-content: flex-end; gap: var(--space-2); margin-top: var(--space-5);">
						<button type="button" class="btn btn-secondary sodastma-close-export-modal"><?php esc_html_e( 'Abbrechen', 'sodala-stay-manager' ); ?></button>
						<button type="submit" id="sodastma-btn-submit-import" class="btn btn-primary body-strong">
							<?php esc_html_e( 'Aufenthalte importieren', 'sodala-stay-manager' ); ?>
						</button>
					</div>
				</form>
			</div>
		</div>
	</div>
</div>

