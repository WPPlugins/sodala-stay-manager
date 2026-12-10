<?php
/**
 * Globale Einstellungen: Formular, Benutzerdefinierte Felder, Darstellung, E-Mail, Rechnung,
 * Sicherung -- siehe Projekthandbuch.md. Weitere Tabs (z. B. Sync) können von Addons über
 * apply_filters( 'sodastma_settings_tabs', ... ) ergänzt werden.
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only settings tabs view.

/**
 * Tab-Liste datengetrieben statt hartcodiert (siehe Projekthandbuch.md, Entscheidungslog
 * "SSM Core/Addon-Split", Schritt 4) -- Sodala Stay Manager Pro hängt seinen Sync-Tab über
 * apply_filters( 'sodastma_settings_tabs', ... ) ein, ohne dass Core das Addon kennen muss. Die
 * Addon-Callback-Funktion ist für die korrekte Einfüge-Position selbst verantwortlich (siehe
 * dort), Core liefert nur seine eigene Standard-Reihenfolge.
 */
$tabs = array(
	'general'           => array(
		'label' => __( 'Allgemein', 'sodala-stay-manager' ),
		'view'  => SODASTMA_PLUGIN_DIR . 'admin/views/partials/general-settings.php',
	),
	'form'              => array(
		'label' => __( 'Formular', 'sodala-stay-manager' ),
		'view'  => SODASTMA_PLUGIN_DIR . 'admin/views/partials/form-settings.php',
	),
	'custom-fields'     => array(
		'label' => __( 'Benutzerdefinierte Felder', 'sodala-stay-manager' ),
		'view'  => SODASTMA_PLUGIN_DIR . 'admin/views/partials/custom-fields.php',
	),
	'email'             => array(
		'label' => __( 'E-Mail', 'sodala-stay-manager' ),
		'view'  => SODASTMA_PLUGIN_DIR . 'admin/views/partials/email-settings.php',
	),
	'invoice'           => array(
		'label' => __( 'Steuern', 'sodala-stay-manager' ),
		'view'  => SODASTMA_PLUGIN_DIR . 'admin/views/partials/invoice-settings.php',
	),
	// 'invoice-templates' existiert seit dem SSM Core/Addon-Split (Schritt 5, siehe
	// Projekthandbuch.md) nicht mehr im Core -- Sodala Stay Manager Pro hängt diesen Tab direkt
	// nach 'invoice' wieder ein (gleiches Muster wie Sync nach 'invoice-templates' in Schritt 4).
	'backup'            => array(
		'label' => __( 'Sicherung', 'sodala-stay-manager' ),
		'view'  => SODASTMA_PLUGIN_DIR . 'admin/views/partials/backup-settings.php',
	),
	'shortcodes'        => array(
		'label' => __( 'Shortcodes', 'sodala-stay-manager' ),
		'view'  => SODASTMA_PLUGIN_DIR . 'admin/views/partials/shortcode-helper.php',
	),
	// Core definiert diesen Tab IMMER (er muss ja gerade ohne Addon sichtbar sein) -- anders als
	// Sync/Rechnung, wo das Addon über denselben Filter einen Tab HINZUFÜGT, entfernt
	// Sodala Stay Manager Pro hier umgekehrt den Core-eigenen Tab wieder (unset( $tabs['pro'] )
	// in bootstrap.php), sobald es aktiv ist.
	'pro'               => array(
		'label' => __( 'Pro', 'sodala-stay-manager' ),
		'view'  => SODASTMA_PLUGIN_DIR . 'admin/views/partials/pro-upsell.php',
		'icon'  => 'crown',
	),
);
$tabs = apply_filters( 'sodastma_settings_tabs', $tabs );

$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
if ( 'appearance' === $tab || ! isset( $tabs[ $tab ] ) ) {
	$tab = 'general';
}
?>
<div class="wrap sodastma-admin sodastma-admin">
	<h1 class="display-lg"><?php esc_html_e( 'Einstellungen', 'sodala-stay-manager' ); ?></h1>

	<div class="sodastma-tabbar body">
		<?php foreach ( $tabs as $tab_key => $tab_config ) : ?>
			<a class="tab<?php echo $tab_key === $tab ? ' active' : ''; ?><?php echo ! empty( $tab_config['icon'] ) ? ' tab-' . esc_attr( $tab_key ) : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=sodastma-settings&tab=' . $tab_key ) ); ?>">
				<?php if ( ! empty( $tab_config['icon'] ) && 'crown' === $tab_config['icon'] ) : ?>
					<svg class="sodastma-tab-icon sodastma-tab-icon-crown" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m2 4 3 12h14l3-12-6 7-4-7-4 7-6-7zm3 16h14"></path></svg>
				<?php endif; ?>
				<span><?php echo wp_kses( $tab_config['label'], array( 'wbr' => array() ) ); ?></span>
			</a>
		<?php endforeach; ?>
	</div>

	<?php if ( isset( $_GET['saved'] ) ) : ?>
		<p class="sodastma-notice success body"><?php esc_html_e( 'Gespeichert.', 'sodala-stay-manager' ); ?></p>
	<?php endif; ?>
	<?php if ( isset( $_GET['created'] ) ) : ?>
		<p class="sodastma-notice success body"><?php esc_html_e( 'Neue Vorlage erfolgreich angelegt.', 'sodala-stay-manager' ); ?></p>
	<?php endif; ?>
	<?php
	// 'invoice-templates' zeigt seine "Rechnungsvorlage wurde gelöscht."-Meldung seit dem SSM
	// Core/Addon-Split (Schritt 5) über sodastma_settings_notices unten -- Core kennt den Tab nicht mehr.
	$deleted_notice = '';
	if ( isset( $_GET['deleted'] ) ) {
		if ( 'email' === $tab ) {
			$deleted_notice = __( 'E-Mail-Vorlage wurde gelöscht.', 'sodala-stay-manager' );
		} elseif ( 'custom-fields' === $tab ) {
			$deleted_notice = __( 'Feld entfernt.', 'sodala-stay-manager' );
		}
	}
	?>
	<?php if ( $deleted_notice ) : ?>
		<p class="sodastma-notice success body"><?php echo esc_html( $deleted_notice ); ?></p>
	<?php endif; ?>
	<?php if ( isset( $_GET['imported'] ) ) : ?>
		<p class="sodastma-notice success body"><?php esc_html_e( 'Sicherung erfolgreich eingespielt.', 'sodala-stay-manager' ); ?></p>
	<?php endif; ?>
	<?php
	/**
	 * Erweiterungspunkt für Addon-eigene Erfolgsmeldungen (z. B. Sodala Stay Manager Pro:
	 * "Feed entfernt." nach $_GET['sync_deleted']) -- Core kennt keine Addon-spezifischen
	 * GET-Parameter mehr, siehe bootstrap.php.
	 */
	do_action( 'sodastma_settings_notices', $tab );
	?>

	<?php if ( isset( $tabs[ $tab ]['view'] ) && file_exists( $tabs[ $tab ]['view'] ) ) : ?>
		<?php include $tabs[ $tab ]['view']; ?>
	<?php endif; ?>
</div>
