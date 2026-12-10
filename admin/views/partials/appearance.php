<?php
/**
 * Darstellung: Hell/Dunkel/Automatisch fürs SSM-Admin-Backend.
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$current_theme = Sodastma_Admin::get_theme_setting();

$options = array(
	'auto'  => __( 'Automatisch (Systemeinstellung)', 'sodala-stay-manager' ),
	'light' => __( 'Hell', 'sodala-stay-manager' ),
	'dark'  => __( 'Dunkel', 'sodala-stay-manager' ),
);
?>
<div class="sodastma-filter-editor" style="max-width: 420px; position: static;">
	<p class="title display-md"><?php esc_html_e( 'Theme', 'sodala-stay-manager' ); ?></p>
	<p class="body" style="color: var(--ink-muted); margin: 0 0 var(--space-4);"><?php esc_html_e( 'Legt fest, ob das SSM-Admin-Backend hell, dunkel oder passend zur Systemeinstellung deines Geräts angezeigt wird.', 'sodala-stay-manager' ); ?></p>

	<form method="post">
		<?php wp_nonce_field( 'sodastma_save_theme' ); ?>
		<input type="hidden" name="sodastma_action" value="save_theme" />

		<div class="sodastma-radio-group">
			<?php foreach ( $options as $value => $label ) : ?>
				<label class="body">
					<input type="radio" name="theme" value="<?php echo esc_attr( $value ); ?>" <?php checked( $current_theme, $value ); ?> />
					<?php echo esc_html( $label ); ?>
				</label>
			<?php endforeach; ?>
		</div>

		<p>
			<button type="submit" class="btn btn-primary body-strong"><?php esc_html_e( 'Speichern', 'sodala-stay-manager' ); ?></button>
		</p>
	</form>
</div>
