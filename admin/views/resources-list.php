<?php
/**
 * Ressourcenliste -- ReservationRow-Variante ohne Status-Badge, mit Kennzahlen statt Gästedaten.
 * Muster: design-system/ssm-design-system/05-muster-verwaltung.md#Ressourcen-und-Filter
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only resources list view.

$resources = Sodastma_Resource::all();
?>
<div class="wrap sodastma-admin sodastma-admin">
	<div class="sodastma-header-row">
		<h1 class="display-lg"><?php esc_html_e( 'Ressourcen', 'sodala-stay-manager' ); ?></h1>
		<a class="btn btn-primary body-strong" href="<?php echo esc_url( admin_url( 'admin.php?page=sodastma-resource-edit' ) ); ?>"><?php esc_html_e( 'Neue Ressource', 'sodala-stay-manager' ); ?></a>
	</div>

	<?php if ( isset( $_GET['saved'] ) ) : ?>
		<p class="sodastma-notice success body"><?php esc_html_e( 'Ressource gespeichert.', 'sodala-stay-manager' ); ?></p>
	<?php endif; ?>

	<div class="sodastma-list">
		<?php if ( empty( $resources ) ) : ?>
			<p class="sodastma-list-empty body"><?php esc_html_e( 'Noch keine Ressourcen angelegt.', 'sodala-stay-manager' ); ?></p>
		<?php endif; ?>
		<?php foreach ( $resources as $resource ) : ?>
			<?php $units = Sodastma_Resource::units_for( $resource->id ); ?>
			<div class="row row-resource">
				<div class="name">
					<a class="body-strong" href="<?php echo esc_url( admin_url( 'admin.php?page=sodastma-resource-edit&id=' . $resource->id ) ); ?>"><?php echo esc_html( $resource->title ); ?></a>
					<span class="id data-sm">#<?php echo esc_html( $resource->id ); ?></span>
				</div>
				<div class="caption"><?php esc_html_e( 'Grundpreis:', 'sodala-stay-manager' ); ?> <span class="amount"><?php echo esc_html( Sodastma_Ajax::format_price( $resource->base_price ) ); ?></span></div>
				<div class="caption">
					<?php
					/* translators: %d: Anzahl Einheiten */
					echo esc_html( sprintf( _n( '%d Einheit', '%d Einheiten', (int) $resource->unit_count, 'sodala-stay-manager' ), (int) $resource->unit_count ) );
					?>
				</div>
				<div class="fields">
					<?php foreach ( $units as $unit ) :
						$u_style = ! empty( $unit->color ) ? Sodastma_Resource::unit_color_style( $unit->color ) : '';
						?>
						<span class="chip caption" style="<?php echo esc_attr( $u_style ); ?>"><?php echo esc_html( $unit->label ); ?></span>
					<?php endforeach; ?>
				</div>
				<div class="sodastma-row-actions">
					<a class="btn-ghost body-strong" href="<?php echo esc_url( admin_url( 'admin.php?page=sodastma-resource-edit&id=' . $resource->id ) ); ?>"><?php esc_html_e( 'Bearbeiten', 'sodala-stay-manager' ); ?></a>
					<a class="btn-ghost danger body-strong" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=sodastma-resources&sodastma_delete_resource=' . $resource->id ), 'sodastma_delete_resource' ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Ressource wirklich entfernen? Alle zugehörigen Reservierungen werden dabei unwiderruflich mitgelöscht.', 'sodala-stay-manager' ) ); ?>');"><?php esc_html_e( 'Entfernen', 'sodala-stay-manager' ); ?></a>
				</div>
			</div>
		<?php endforeach; ?>
	</div>
</div>
