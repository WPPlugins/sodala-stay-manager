<?php
/**
 * Sicherung: Export/Import aller Einstellungen (Formular, Zusatzfelder, Ressourcen,
 * Preisregeln) als JSON-Datei. Siehe Sodastma_Settings_Backup.
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only settings template.

$export_url      = wp_nonce_url( admin_url( 'admin.php?page=sodastma-settings&sodastma_export_settings=1' ), 'sodastma_export_settings' );
$full_backup_url = wp_nonce_url( admin_url( 'admin.php?page=sodastma-settings&sodastma_export_full_backup=1' ), 'sodastma_export_full_backup' );
?>
<div class="sodastma-filter-editor" style="max-width: 560px; position: static;">
	<p class="title display-md"><?php esc_html_e( 'Einstellungen exportieren', 'sodala-stay-manager' ); ?></p>
	<p class="body" style="color: var(--ink-muted); margin: 0 0 var(--space-4);">
		<?php esc_html_e( 'Lädt eine JSON-Datei mit dem Formular, allen benutzerdefinierten Feldern, allen E-Mail-Einstellungen und -Vorlagen (inklusive alternativer E-Mail-Vorlagen) sowie allen Ressourcen inkl. Einheiten, Preisregeln (Voraussetzungen, gesperrte Zeiten, Zuschläge/Rabatte) und Beschreibungstexten herunter. Reservierungen, Rechnungen und Ressourcenbilder sind nicht enthalten (Bilder liegen in der Mediathek, nicht in dieser Sicherung).', 'sodala-stay-manager' ); ?>
	</p>
	<p>
		<a href="<?php echo esc_url( $export_url ); ?>" class="btn btn-primary body-strong"><?php esc_html_e( 'Einstellungen herunterladen', 'sodala-stay-manager' ); ?></a>
	</p>
</div>

<div class="sodastma-filter-editor" style="max-width: 560px; position: static; margin-top: var(--space-5);">
	<p class="title display-md"><?php esc_html_e( 'Sicherung einspielen', 'sodala-stay-manager' ); ?></p>
	<p class="body" style="color: var(--ink-muted); margin: 0 0 var(--space-4);">
		<?php esc_html_e( 'Ressourcen und benutzerdefinierte Felder, die in der Sicherungsdatei vorkommen, werden anhand ihres Namens aktualisiert (bestehende Reservierungen bleiben dadurch erhalten); Ressourcen, Felder und Preisregeln, die in der Sicherung fehlen, werden entfernt. Das Formular sowie alle E-Mail-Einstellungen und -Vorlagen werden vollständig wiederhergestellt.', 'sodala-stay-manager' ); ?>
		<strong><?php esc_html_e( 'Entfernte Ressourcen werden unwiderruflich gelöscht; zugehörige Reservierungen verschwinden dadurch aus den Listen (sie bleiben zwar in der Datenbank, sind aber nicht mehr auffindbar) -- für eine laufende Seite mit echten Buchungen daher nur mit Vorsicht verwenden.', 'sodala-stay-manager' ); ?></strong>
	</p>

	<?php if ( isset( $_GET['import_error'] ) ) : ?>
		<p class="sodastma-notice error body" style="color:var(--danger);"><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['import_error'] ) ) ); ?></p>
	<?php endif; ?>

	<form method="post" enctype="multipart/form-data" id="sodastma-import-settings-form">
		<?php wp_nonce_field( 'sodastma_import_settings' ); ?>
		<input type="hidden" name="sodastma_action" value="import_settings" />

		<div class="field">
			<label><?php esc_html_e( 'Sicherungsdatei (.json)', 'sodala-stay-manager' ); ?></label>
			<input type="file" name="backup_file" accept="application/json,.json" required />
		</div>

		<p style="margin-top: var(--space-4);">
			<button type="submit" class="btn btn-primary body-strong" onclick="return confirm('<?php echo esc_js( __( 'Wirklich diese Sicherung einspielen? Ressourcen und Felder, die darin nicht vorkommen, werden unwiderruflich entfernt.', 'sodala-stay-manager' ) ); ?>');">
				<?php esc_html_e( 'Sicherung einspielen', 'sodala-stay-manager' ); ?>
			</button>
		</p>
	</form>
</div>

<div class="sodastma-filter-editor" style="max-width: 560px; position: static; margin-top: var(--space-5); border-color: var(--danger);">
	<p class="title display-md" style="color: var(--danger);"><?php esc_html_e( 'Alle Daten bereinigen', 'sodala-stay-manager' ); ?></p>
	<p class="body" style="color: var(--ink-muted); margin: 0 0 var(--space-4);">
		<?php esc_html_e( 'Löscht wirklich ALLES unwiderruflich: alle Ressourcen, Einheiten, Preisregeln, benutzerdefinierten Felder, das Formular, alle E-Mail-Einstellungen und -Vorlagen, alle Einstellungen -- UND alle Reservierungen sowie bereits ausgestellte Rechnungen samt vergebener Rechnungsnummern. Das deckt keine Sicherung ab und kann nicht rückgängig gemacht werden. Gedacht als sauberer Neustart unmittelbar vor dem Einspielen einer Sicherung (z. B. damit die erste Ressource danach wieder die ID 1 bekommt), nicht für eine Seite mit laufendem Betrieb.', 'sodala-stay-manager' ); ?>
	</p>

	<?php if ( isset( $_GET['wiped'] ) ) : ?>
		<p class="sodastma-notice success body"><?php esc_html_e( 'Alle Daten wurden bereinigt.', 'sodala-stay-manager' ); ?></p>
	<?php endif; ?>

	<p class="body" style="margin: 0 0 var(--space-3);">
		<button type="button" id="sodastma-download-full-backup" class="btn btn-primary body-strong" data-backup-url="<?php echo esc_url( html_entity_decode( $full_backup_url ) ); ?>" data-busy-label="<?php esc_attr_e( 'Wird erstellt …', 'sodala-stay-manager' ); ?>">
			<?php esc_html_e( 'Vollständige Sicherung herunterladen (ZIP)', 'sodala-stay-manager' ); ?>
		</button>
	</p>
	<p id="sodastma-full-backup-status" class="sodastma-fullbackup-notice success body" style="display:none; color: var(--success, #2e7d32);">
		<?php esc_html_e( 'Vollständige Sicherung heruntergeladen -- "Alle Daten bereinigen" ist jetzt freigeschaltet.', 'sodala-stay-manager' ); ?>
	</p>
	<p id="sodastma-full-backup-error" class="sodastma-fullbackup-notice error body" style="display:none; color: var(--danger);">
		<?php esc_html_e( 'Die vollständige Sicherung konnte nicht erstellt werden. "Alle Daten bereinigen" bleibt gesperrt.', 'sodala-stay-manager' ); ?>
	</p>

	<form method="post">
		<?php wp_nonce_field( 'sodastma_wipe_all_data' ); ?>
		<input type="hidden" name="sodastma_action" value="wipe_all_data" />
		<button type="submit" id="sodastma-wipe-all-btn" class="btn body-strong" disabled onclick="return confirm('<?php echo esc_js( __( 'Wirklich ALLE Daten unwiderruflich löschen? Das betrifft auch alle Reservierungen und bereits ausgestellten Rechnungen -- es gibt danach keine Möglichkeit, diese wiederherzustellen.', 'sodala-stay-manager' ) ); ?>');">
			<?php esc_html_e( 'Alle Daten bereinigen', 'sodala-stay-manager' ); ?>
		</button>
		<p class="caption" style="color: var(--ink-muted); margin-top: var(--space-2);">
			<?php esc_html_e( 'Erst freigeschaltet, nachdem in diesem Seitenaufruf eine vollständige Sicherung heruntergeladen wurde.', 'sodala-stay-manager' ); ?>
		</p>
	</form>
</div>
