<?php
/**
 * WordPress-Admin-Integration: Menü, Assets, Formularverarbeitung.
 * Die Oberfläche selbst folgt den Mustern aus design-system/ssm-design-system/05-muster-verwaltung.md.
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sodastma_Admin {

	/**
	 * Bett-Icon (SVG, FontAwesome bed) als Data-URI für das Hauptmenü "Aufenthalte".
	 */
	const MENU_ICON_SVG = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCA2NDAgNTEyIj48cGF0aCBmaWxsPSIjYTdhYWFkIiBkPSJNMTc2IDI1NmM0NC4xMSAwIDgwLTM1Ljg5IDgwLTgwcy0zNS44OS04MC04MC04MHMtODAgMzUuODktODAgODBzMzUuODkgODAgODAgODBtMzUyLTEyOEgzMDRjLTguODQgMC0xNiA3LjE2LTE2IDE2djE0NEg2NFY4MGMwLTguODQtNy4xNi0xNi0xNi0xNkgxNkM3LjE2IDY0IDAgNzEuMTYgMCA4MHYzNTJjMCA4Ljg0IDcuMTYgMTYgMTYgMTZoMzJjOC44NCAwIDE2LTcuMTYgMTYtMTZ2LTQ4aDUxMnY0OGMwIDguODQgNy4xNiAxNiAxNiAxNmgzMmM4Ljg0IDAgMTYtNy4xNiAxNi0xNlYyNDBjMC02MS44Ni01MC4xNC0xMTItMTEyLTExMnoiLz48L3N2Zz4=';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_menu', array( __CLASS__, 'register_settings_menu' ), 20 );

		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_actions' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'add_admin_bar_node' ), 80 );
		add_filter( 'admin_body_class', array( __CLASS__, 'add_body_class' ) );
		add_filter( 'parent_file', array( __CLASS__, 'filter_parent_file' ) );
		add_filter( 'submenu_file', array( __CLASS__, 'filter_submenu_file' ) );
		add_filter( 'admin_title', array( __CLASS__, 'filter_admin_title' ), 10, 2 );
	}

	/**
	 * Ergänzt im WordPress-Admin-Bar-Menü unter "+ Neu" einen Eintrag für "Aufenthalt".
	 *
	 * @param WP_Admin_Bar $wp_admin_bar Admin-Bar-Instanz.
	 */
	public static function add_admin_bar_node( $wp_admin_bar ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$wp_admin_bar->add_node(
			array(
				'parent' => 'new-content',
				'id'     => 'new-sodastma-stay',
				'title'  => __( 'Aufenthalt', 'sodala-stay-manager' ),
				'href'   => admin_url( 'admin.php?page=sodastma-reservation-new' ),
			)
		);
	}

	/**
	 * Hält das "SSM"-Hauptmenü im Admin aktiv/aufgeklappt und setzt den
	 * Seitentitel, wenn eine der versteckten Unterseiten (ohne Menüeintrag) aufgerufen wird.
	 */
	public static function filter_parent_file( $parent_file ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Page query parameter used for WordPress admin menu navigation.
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
		global $submenu;
		if ( isset( $submenu[''] ) ) {
			unset( $submenu[''] );
		}
		$titles = array(
			'sodastma-reservation'     => __( 'Aufenthalt', 'sodala-stay-manager' ),
			'sodastma-resource-edit'   => __( 'Ressource bearbeiten', 'sodala-stay-manager' ),
			'sodastma-reservation-new' => __( 'Neuer Aufenthalt', 'sodala-stay-manager' ),
		);
		if ( isset( $titles[ $page ] ) ) {
			global $title;
			if ( empty( $title ) ) {
				$title = $titles[ $page ];
			}
			return 'sodastma';
		}
		return $parent_file;
	}

	/**
	 * Markiert den passenden Untermenüpunkt als aktiv für versteckte Seiten:
	 * "Ressource bearbeiten" ordnet sich unter "Ressourcen" ein,
	 * "Reservierung" und "Neue Buchung" unter "Dashboard".
	 */
	public static function filter_submenu_file( $submenu_file ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Page query parameter used for WordPress admin menu navigation.
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'sodastma-resource-edit' === $page ) {
			return 'sodastma-resources';
		}
		if ( in_array( $page, array( 'sodastma-reservation', 'sodastma-reservation-new' ), true ) ) {
			return 'sodastma';
		}
		return $submenu_file;
	}

	/**
	 * Ergänzt den Seitentitel im Browser-Tab für Unterseiten ohne Menüeintrag.
	 */
	public static function filter_admin_title( $admin_title, $title ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Page query parameter used for WordPress admin menu navigation.
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
		$titles = array(
			'sodastma-reservation'     => __( 'Aufenthalt', 'sodala-stay-manager' ),
			'sodastma-resource-edit'   => __( 'Ressource bearbeiten', 'sodala-stay-manager' ),
			'sodastma-reservation-new' => __( 'Neuer Aufenthalt', 'sodala-stay-manager' ),
		);
		if ( isset( $titles[ $page ] ) && empty( $title ) ) {
			return $titles[ $page ] . ' &lsaquo; ' . $admin_title;
		}
		return $admin_title;
	}

	/**
	 * Markiert SSM-eigene Admin-Seiten am <body>, damit admin.css den Seitenhintergrund
	 * (#wpbody-content) bis an den Rand mit surface-100 füllen kann statt nur die einzelnen
	 * Karten -- sonst bleibt WordPresss helles Standard-Grau rund um die Karten sichtbar,
	 * unabhängig vom gewählten Theme.
	 */
	public static function add_body_class( $classes ) {
		$screen = get_current_screen();
		if ( $screen && strpos( $screen->id, 'sodastma' ) !== false ) {
			$classes .= ' sodastma-page';
		}
		return $classes;
	}

	/**
	 * Validiert eine Uhrzeit im Format HH:MM (aus <input type="time">) und faellt sonst
	 * auf $fallback zurueck -- verhindert, dass ein manipulierter Request einen beliebigen
	 * String in checkin_time/checkout_time speichert.
	 */
	private static function sanitize_time_setting( $value, $fallback ) {
		$value = sanitize_text_field( $value );
		return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $value ) ? $value : $fallback;
	}

	/**
	 * Liefert die gespeicherte Theme-Wahl ('auto', 'light' oder 'dark'). 'auto' lässt
	 * tokens.css über prefers-color-scheme entscheiden, siehe print_theme_attribute_script().
	 */
	public static function get_theme_setting() {
		$theme = get_option( 'sodastma_admin_theme', 'auto' );
		return in_array( $theme, array( 'auto', 'light', 'dark' ), true ) ? $theme : 'auto';
	}

	/**
	 * Liefert die konfigurierte Akzentfarbe (Hex-Wert, z. B. '#27476b').
	 */
	public static function get_primary_color() {
		$color = get_option( 'sodastma_primary_color', '#27476b' );
		return ( ! empty( $color ) && preg_match( '/^#[0-9a-fA-F]{6}$/', $color ) ) ? strtolower( $color ) : '#27476b';
	}

	/**
	 * Erzeugt dynamisches CSS für die benutzerdefinierte Akzentfarbe zur Überschreibung von --brand.
	 */
	public static function get_custom_brand_css( $hex = null ) {
		if ( null === $hex ) {
			$hex = self::get_primary_color();
		}
		$hex = sanitize_hex_color( $hex );
		if ( empty( $hex ) || '#27476b' === strtolower( $hex ) ) {
			return '';
		}

		$r = hexdec( substr( $hex, 1, 2 ) );
		$g = hexdec( substr( $hex, 3, 2 ) );
		$b = hexdec( substr( $hex, 5, 2 ) );
		$luminance = ( 0.299 * $r + 0.587 * $g + 0.114 * $b ) / 255;
		$on_brand  = $luminance > 0.65 ? '#111827' : '#ffffff';

		$css  = ":root, [data-theme=\"light\"] {\n";
		$css .= "  --brand: {$hex};\n";
		$css .= "  --brand-strong: color-mix(in srgb, var(--brand) 80%, black);\n";
		$css .= "  --brand-soft: rgba({$r}, {$g}, {$b}, 0.12);\n";
		$css .= "  --on-brand: {$on_brand};\n";
		$css .= "  --calendar-selected: var(--brand);\n";
		$css .= "}\n";
		$css .= "@supports (color: color-mix(in srgb, red, blue)) {\n";
		$css .= "  :root, [data-theme=\"light\"] { --brand-soft: color-mix(in srgb, var(--brand) 12%, transparent); }\n";
		$css .= "}\n";
		$css .= ":root[data-theme=\"dark\"], [data-theme=\"dark\"] {\n";
		$css .= "  --brand: color-mix(in srgb, {$hex} 70%, white);\n";
		$css .= "  --brand-strong: color-mix(in srgb, var(--brand) 75%, white);\n";
		$css .= "  --brand-soft: color-mix(in srgb, var(--brand) 20%, transparent);\n";
		$css .= "  --on-brand: #0d1b27;\n";
		$css .= "  --calendar-selected: var(--brand);\n";
		$css .= "}\n";
		$css .= "@media (prefers-color-scheme: dark) {\n";
		$css .= "  :root[data-theme=\"auto\"], [data-theme=\"auto\"], html:not([data-theme]) body.wp-admin, html[data-theme=\"auto\"] body.wp-admin {\n";
		$css .= "    --brand: color-mix(in srgb, {$hex} 70%, white);\n";
		$css .= "    --brand-strong: color-mix(in srgb, var(--brand) 75%, white);\n";
		$css .= "    --brand-soft: color-mix(in srgb, var(--brand) 20%, transparent);\n";
		$css .= "    --on-brand: #0d1b27;\n";
		$css .= "    --calendar-selected: var(--brand);\n";
		$css .= "  }\n";
		$css .= "}\n";

		return $css;
	}

	public static function register_menu() {
		add_menu_page(
			'Sodala Stay Manager',
			__( 'Aufenthalte', 'sodala-stay-manager' ),
			'manage_options',
			'sodastma',
			array( __CLASS__, 'render_dashboard' ),
			self::MENU_ICON_SVG,
			null
		);
		add_submenu_page( 'sodastma', __( 'Dashboard', 'sodala-stay-manager' ), __( 'Dashboard', 'sodala-stay-manager' ), 'manage_options', 'sodastma', array( __CLASS__, 'render_dashboard' ) );
		add_submenu_page( 'sodastma', __( 'Ressourcen', 'sodala-stay-manager' ), __( 'Ressourcen', 'sodala-stay-manager' ), 'manage_options', 'sodastma-resources', array( __CLASS__, 'render_resources' ) );
		// Statistik (inkl. Steuerreport) ist seit dem SSM Core/Addon-Split kein Core-Feature mehr
		// -- siehe Projekthandbuch.md, Entscheidungslog "SSM Core/Addon-Split". Sodala Stay
		// Manager Pro registriert das Submenu selbst (admin_menu-Priorität 11, läuft nach dieser
		// Methode), wenn aktiv.
		// null als parent_slug registriert die Seite (direkt per URL erreichbar), ohne sie im Untermenü anzuzeigen.
		add_submenu_page( null, __( 'Aufenthalt', 'sodala-stay-manager' ), __( 'Aufenthalt', 'sodala-stay-manager' ), 'manage_options', 'sodastma-reservation', array( __CLASS__, 'render_reservation_detail' ) );
		add_submenu_page( null, __( 'Ressource bearbeiten', 'sodala-stay-manager' ), __( 'Ressource bearbeiten', 'sodala-stay-manager' ), 'manage_options', 'sodastma-resource-edit', array( __CLASS__, 'render_resource_edit' ) );
		add_submenu_page( null, __( 'Neuer Aufenthalt', 'sodala-stay-manager' ), __( 'Neuer Aufenthalt', 'sodala-stay-manager' ), 'manage_options', 'sodastma-reservation-new', array( __CLASS__, 'render_reservation_new' ) );
		// WordPress setzt den Seitentitel versteckter Seiten (parent_slug null) nicht und reicht null an
		// strip_tags() in admin-header.php weiter (PHP 8.1+: "Deprecated"). Titel deshalb vor dem Header setzen.
		foreach ( array(
			'sodastma-reservation'     => __( 'Aufenthalt', 'sodala-stay-manager' ),
			'sodastma-resource-edit'   => __( 'Ressource bearbeiten', 'sodala-stay-manager' ),
			'sodastma-reservation-new' => __( 'Neuer Aufenthalt', 'sodala-stay-manager' ),
		) as $hidden_slug => $hidden_title ) {
			add_action(
				'load-admin_page_' . $hidden_slug,
				static function () use ( $hidden_title ) {
					global $title;
					if ( null === $title ) {
						$title = $hidden_title;
					}
				}
			);
		}
		// Die versteckten Rechnungs-Editor-Seiten (Entwurf bearbeiten, auf Erwachsene aufteilen)
		// sind seit dem SSM Core/Addon-Split kein Core-Feature mehr -- siehe Projekthandbuch.md,
		// Entscheidungslog "SSM Core/Addon-Split", Schritt 5. Sodala Stay Manager Pro registriert
		// 'sodastma-invoice-draft'/'sodastma-invoice-split' selbst (admin_menu-Priorität 11, läuft nach dieser
		// Methode); ohne Addon liefert admin.php?page=sodastma-invoice-draft WordPress' eigene
		// "Unzureichende Rechte"-Seite (403), da der Slug dann gar nicht registriert ist.
	}

	/**
	 * Registriert die Einstellungen als letzten Untermenüpunkt auf admin_menu-Priorität 20.
	 * Dadurch können Addons (wie Sodala Stay Manager Pro mit "Statistik" auf Priorität 11)
	 * ihre Menüpunkte vor den Einstellungen einsortieren.
	 */
	public static function register_settings_menu() {
		add_submenu_page( 'sodastma', __( 'Einstellungen', 'sodala-stay-manager' ), __( 'Einstellungen', 'sodala-stay-manager' ), 'manage_options', 'sodastma-settings', array( __CLASS__, 'render_settings' ) );
	}

	public static function enqueue_assets( $hook ) {
		if ( strpos( $hook, 'sodastma' ) === false ) {
			return;
		}
		// Für den Bild-Picker (Medienbibliothek) im Ressourcen-Editor -- siehe assets/js/admin.js.
		// Unproblematisch auf allen SSM-Seiten einzubinden, auch wenn nur resource-edit es nutzt.
		wp_enqueue_media();
		$tokens_ver     = SODASTMA_VERSION . '.' . (string) filemtime( SODASTMA_PLUGIN_DIR . 'assets/css/tokens.css' );
		$typography_ver = SODASTMA_VERSION . '.' . (string) filemtime( SODASTMA_PLUGIN_DIR . 'assets/css/typography.css' );
		$admin_css_ver  = SODASTMA_VERSION . '.' . (string) filemtime( SODASTMA_PLUGIN_DIR . 'assets/css/admin.css' );
		$admin_js_ver   = SODASTMA_VERSION . '.' . (string) filemtime( SODASTMA_PLUGIN_DIR . 'assets/js/admin.js' );

		wp_enqueue_style( 'sodastma-tokens', SODASTMA_PLUGIN_URL . 'assets/css/tokens.css', array(), $tokens_ver );
		$brand_css = self::get_custom_brand_css();
		if ( ! empty( $brand_css ) ) {
			wp_add_inline_style( 'sodastma-tokens', $brand_css );
		}
		wp_enqueue_style( 'sodastma-typography', SODASTMA_PLUGIN_URL . 'assets/css/typography.css', array( 'sodastma-tokens' ), $typography_ver );
		wp_enqueue_style( 'sodastma-admin', SODASTMA_PLUGIN_URL . 'assets/css/admin.css', array( 'sodastma-typography' ), $admin_css_ver );
		wp_enqueue_script( 'sodastma-admin', SODASTMA_PLUGIN_URL . 'assets/js/admin.js', array(), $admin_js_ver, true );
		$admin_theme = self::get_theme_setting();
		wp_add_inline_script(
			'sodastma-admin',
			sprintf( "document.documentElement.setAttribute('data-theme', '%s');", esc_js( $admin_theme ) ),
			'before'
		);

		$cf_list     = array();
		$user_locale = determine_locale();
		if ( class_exists( 'Sodastma_Custom_Field' ) ) {
			$raw_cfs = Sodastma_Custom_Field::all();
			foreach ( $raw_cfs as $cf ) {
				$options = array();
				if ( 'select' === $cf->field_type ) {
					$raw_opts = Sodastma_Custom_Field::options_for( $cf->id );
					foreach ( $raw_opts as $opt ) {
						$opt_label = class_exists( 'Sodastma_Translation' )
							? Sodastma_Translation::get( 'custom_field_option', $opt->id, 'label', $user_locale, $opt->label )
							: $opt->label;
						$options[] = array(
							'value'       => $opt->value,
							'label'       => $opt_label,
							'price_addon' => (float) $opt->price_addon,
						);
					}
				}
				$cf_label = class_exists( 'Sodastma_Translation' )
					? Sodastma_Translation::get( 'custom_field', $cf->id, 'label', $user_locale, $cf->label )
					: $cf->label;
				$help_txt = class_exists( 'Sodastma_Translation' )
					? Sodastma_Translation::get( 'custom_field', $cf->id, 'help_text', $user_locale, $cf->help_text )
					: $cf->help_text;

				$cf_list[] = array(
					'id'          => (int) $cf->id,
					'label'       => $cf_label,
					'field_type'  => $cf->field_type,
					'help_text'   => $help_txt,
					'price_addon' => (float) $cf->price_addon,
					'required'    => (bool) $cf->required,
					'options'     => $options,
				);
			}
		}

		wp_localize_script(
			'sodastma-admin',
			'SodastmaAdmin',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'sodastma_admin' ),
				'customFields' => $cf_list,
				'i18n'         => array(
					'mediaTitle'           => __( 'Bild auswählen', 'sodala-stay-manager' ),
					'mediaButton'          => __( 'Übernehmen', 'sodala-stay-manager' ),
					'formValid'            => __( 'Formular ist gültig und einsatzbereit', 'sodala-stay-manager' ),
					'formInvalid'          => __( 'Achtung: Erforderliche Pflichtfelder oder Tags fehlen', 'sodala-stay-manager' ),
					'missingArrival'       => __( 'Anreise-Feld ([arrival]) fehlt im Formular.', 'sodala-stay-manager' ),
					'missingDeparture'     => __( 'Abreise-Feld ([departure]) fehlt im Formular.', 'sodala-stay-manager' ),
					'missingName'          => __( 'Name-Feld ([name]) fehlt im Formular.', 'sodala-stay-manager' ),
					'missingEmail'         => __( 'E-Mail-Feld ([email]) fehlt im Formular.', 'sodala-stay-manager' ),
					'missingSubmit'        => __( 'Absende-Button ([submit]) fehlt im Formular.', 'sodala-stay-manager' ),
					'missingPrice'         => __( 'Live-Preisanzeige ([price]) ist nicht eingebunden.', 'sodala-stay-manager' ),
					'confirmResetTemplate' => __( 'Standard-Vorlage wirklich laden? Aktuelle Änderungen im Editor werden überschrieben.', 'sodala-stay-manager' ),
					'arrival'              => __( 'Anreise', 'sodala-stay-manager' ),
					'departure'            => __( 'Abreise', 'sodala-stay-manager' ),
					'adults'               => __( 'Erwachsene', 'sodala-stay-manager' ),
					'children'             => __( 'Kinder', 'sodala-stay-manager' ),
					'name'                     => __( 'Name', 'sodala-stay-manager' ),
					'nightsSample'             => __( '(4 Nächte)', 'sodala-stay-manager' ),
					'newStay'                  => __( '+ Neuer Aufenthalt', 'sodala-stay-manager' ),
					'showHtmlEditor'           => __( 'HTML-Quellcode bearbeiten (optional)', 'sodala-stay-manager' ),
					'hideHtmlEditor'           => __( 'HTML-Quellcode verbergen', 'sodala-stay-manager' ),
					'expand'                   => __( 'Aufklappen', 'sodala-stay-manager' ),
					'collapse'                 => __( 'Zuklappen', 'sodala-stay-manager' ),
					'messagePlaceholderHint'   => __( 'Ihre Nachricht wird an dieser Stelle eingefügt...', 'sodala-stay-manager' ),
					'messagePlaceholderHintEn' => __( 'Your message will be inserted here...', 'sodala-stay-manager' ),
					'customField'              => __( 'Benutzerdefiniertes Feld', 'sodala-stay-manager' ),
					'noCustomFieldsPreview'    => __( 'Keine benutzerdefinierten Felder definiert', 'sodala-stay-manager' ),
				),
			)
		);

		// Page-specific script enqueues.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Page routing check for asset enqueueing.
		$current_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Tab routing check for asset enqueueing.
		$current_tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';

		if ( 'sodastma' === $current_page ) {
			$dash_js_ver = SODASTMA_VERSION . '.' . (string) filemtime( SODASTMA_PLUGIN_DIR . 'assets/js/dashboard.js' );
			wp_enqueue_script( 'sodastma-dashboard', SODASTMA_PLUGIN_URL . 'assets/js/dashboard.js', array( 'sodastma-admin' ), $dash_js_ver, true );
			wp_localize_script(
				'sodastma-dashboard',
				'SodastmaDashboardL10n',
				array(
					'exportConfirm'    => __( 'Möchten Sie die ausgewählten Reservierungen exportieren?', 'sodala-stay-manager' ),
					'selectAtLeastOne' => __( 'Bitte wählen Sie mindestens eine Reservierung aus.', 'sodala-stay-manager' ),
					'starAddError'     => __( 'Fehler beim Setzen des Sterns.', 'sodala-stay-manager' ),
					'starRemoveError'  => __( 'Fehler beim Entfernen des Sterns.', 'sodala-stay-manager' ),
				)
			);
		} elseif ( 'sodastma-reservation' === $current_page ) {
			$res_js_ver = SODASTMA_VERSION . '.' . (string) filemtime( SODASTMA_PLUGIN_DIR . 'assets/js/reservation-detail.js' );
			wp_enqueue_script( 'sodastma-reservation-detail', SODASTMA_PLUGIN_URL . 'assets/js/reservation-detail.js', array( 'sodastma-admin' ), $res_js_ver, true );
			wp_localize_script(
				'sodastma-reservation-detail',
				'SodastmaReservationL10n',
				array(
					'confirmStatusChange' => __( 'Möchten Sie den Status wirklich ändern?', 'sodala-stay-manager' ),
				)
			);
		} elseif ( 'sodastma-settings' === $current_page && 'email' === $current_tab ) {
			$email_js_ver = SODASTMA_VERSION . '.' . (string) filemtime( SODASTMA_PLUGIN_DIR . 'assets/js/email-settings.js' );
			wp_enqueue_script( 'sodastma-email-settings', SODASTMA_PLUGIN_URL . 'assets/js/email-settings.js', array( 'sodastma-admin' ), $email_js_ver, true );
		}
	}

	/**
	 * Obergrenze für hochgeladene Import-/Sicherungsdateien. Sicherungen enthalten nur Text (JSON/CSV);
	 * großzügig bemessen, damit auch große Bestände durchgehen, aber ohne beliebig große Uploads
	 * komplett in den Arbeitsspeicher zu lesen.
	 */
	const MAX_UPLOAD_BYTES = 26214400; // 25 MB.

	/**
	 * Prüft einen Datei-Upload und liefert den Pfad der temporären Datei -- oder '' bei jedem Mangel.
	 *
	 * Validiert wird, was `UPLOAD_ERR_OK` allein nicht abdeckt: dass die Datei wirklich per HTTP-Upload
	 * in diesen Request gekommen ist (is_uploaded_file(); schließt manipulierte tmp_name-Pfade aus),
	 * und dass sie nicht leer und nicht übergroß ist. tmp_name ist ein vom Server vergebener Pfad,
	 * kein Nutzertext -- ihn durch sanitize_text_field() zu schicken (wie früher) bringt nichts und
	 * kann Pfade verändern.
	 *
	 * Bewusst KEINE Prüfung der Dateiendung: Sie schützt hier kaum etwas (maßgeblich ist, dass der
	 * Inhalt als JSON/CSV geparst und gegen das Sicherungsformat validiert wird) und weist grundlos
	 * Dateien ab, die der Browser ohne oder mit anderer Endung gespeichert hat.
	 *
	 * @param string $field Name des Datei-Felds in $_FILES.
	 * @return string Pfad der temporären Datei oder ''.
	 */
	private static function validated_upload_path( $field ) {
		if ( ! isset( $_FILES[ $field ] ) || ! is_array( $_FILES[ $field ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce wird vom aufrufenden Handler geprüft.
			return '';
		}
		$file = $_FILES[ $field ]; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Felder werden unten einzeln geprüft.

		if ( ! isset( $file['error'], $file['tmp_name'], $file['size'] ) || ! is_string( $file['tmp_name'] ) || UPLOAD_ERR_OK !== (int) $file['error'] ) {
			return '';
		}

		$size = (int) $file['size'];
		if ( $size < 1 || $size > self::MAX_UPLOAD_BYTES || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return '';
		}

		return $file['tmp_name'];
	}

	public static function handle_actions() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( isset( $_GET['sodastma_delete_resource'] ) ) {
			check_admin_referer( 'sodastma_delete_resource' );
			Sodastma_Resource::delete( absint( wp_unslash( $_GET['sodastma_delete_resource'] ) ) );
			wp_safe_redirect( admin_url( 'admin.php?page=sodastma-resources&deleted=1' ) );
			exit;
		}

		if ( isset( $_GET['sodastma_delete_rate_rule'], $_GET['resource_id'] ) ) {
			check_admin_referer( 'sodastma_delete_rate_rule' );
			Sodastma_Rate_Rule::delete( absint( wp_unslash( $_GET['sodastma_delete_rate_rule'] ) ) );
			wp_safe_redirect( admin_url( 'admin.php?page=sodastma-resource-edit&id=' . absint( wp_unslash( $_GET['resource_id'] ) ) . '&tab=filter' ) );
			exit;
		}

		if ( isset( $_GET['sodastma_delete_custom_field'] ) ) {
			check_admin_referer( 'sodastma_delete_custom_field' );
			Sodastma_Custom_Field::delete( absint( wp_unslash( $_GET['sodastma_delete_custom_field'] ) ) );
			wp_safe_redirect( admin_url( 'admin.php?page=sodastma-settings&tab=custom-fields&deleted=1' ) );
			exit;
		}

		if ( isset( $_GET['sodastma_delete_reservation'] ) ) {
			check_admin_referer( 'sodastma_delete_reservation' );
			Sodastma_Reservation::delete( absint( wp_unslash( $_GET['sodastma_delete_reservation'] ) ) );
			wp_safe_redirect( admin_url( 'admin.php?page=sodastma&status=cancelled&deleted=1' ) );
			exit;
		}

		if ( isset( $_GET['sodastma_delete_payment'] ) ) {
			$payment_id = absint( wp_unslash( $_GET['sodastma_delete_payment'] ) );
			check_admin_referer( 'sodastma_delete_payment_' . $payment_id );
			$payment        = Sodastma_Payment::find( $payment_id );
			$reservation_id = $payment ? $payment->reservation_id : 0;
			Sodastma_Payment::delete( $payment_id );
			wp_safe_redirect( admin_url( 'admin.php?page=sodastma-reservation&id=' . $reservation_id . '&payment_deleted=1' ) );
			exit;
		}

		if ( isset( $_GET['sodastma_empty_cancelled'] ) ) {
			check_admin_referer( 'sodastma_empty_cancelled' );
			$count = Sodastma_Reservation::delete_all_cancelled();
			wp_safe_redirect( admin_url( 'admin.php?page=sodastma&status=cancelled&deleted_all=' . $count ) );
			exit;
		}

		if ( isset( $_GET['sodastma_export_settings'] ) ) {
			check_admin_referer( 'sodastma_export_settings' );
			$prefix   = sanitize_file_name( __( 'sodastma-einstellungen', 'sodala-stay-manager' ) );
			$filename = ( '' !== $prefix ? $prefix : 'sodastma-settings' ) . '-' . sanitize_title( get_bloginfo( 'name' ) ) . '-' . gmdate( 'Y-m-d' ) . '.json';
			nocache_headers();
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
			echo Sodastma_Settings_Backup::export_json(); // phpcs:ignore WordPress.Security.EscapeOutput
			exit;
		}

		if ( isset( $_GET['sodastma_export_full_backup'] ) ) {
			check_admin_referer( 'sodastma_export_full_backup' );
			$zip_path = Sodastma_Full_Backup::build_zip();
			if ( ! $zip_path ) {
				wp_die( esc_html__( 'Die Vollsicherung konnte nicht erstellt werden (ZIP-Unterstützung fehlt auf diesem Server).', 'sodala-stay-manager' ) );
			}
			$prefix   = sanitize_file_name( __( 'sodastma-vollsicherung', 'sodala-stay-manager' ) );
			$filename = ( '' !== $prefix ? $prefix : 'sodastma-full-backup' ) . '-' . sanitize_title( get_bloginfo( 'name' ) ) . '-' . gmdate( 'Y-m-d' ) . '.zip';
			nocache_headers();
			header( 'Content-Type: application/zip' );
			header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
			header( 'Content-Length: ' . filesize( $zip_path ) );
			readfile( $zip_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Direct file streaming for download.
			wp_delete_file( $zip_path );
			exit;
		}

		if ( ! isset( $_POST['sodastma_action'] ) ) {
			return;
		}

		if ( 'export_reservations' === $_POST['sodastma_action'] ) {
			check_admin_referer( 'sodastma_export_reservations' );
			$scope        = isset( $_POST['export_scope'] ) ? sanitize_text_field( wp_unslash( $_POST['export_scope'] ) ) : 'all';
			$format       = isset( $_POST['export_format'] ) ? sanitize_text_field( wp_unslash( $_POST['export_format'] ) ) : 'json';
			$delete_after = ! empty( $_POST['delete_after_export'] );
			$status       = isset( $_POST['export_status'] ) ? sanitize_text_field( wp_unslash( $_POST['export_status'] ) ) : 'all';
			$search       = isset( $_POST['export_search'] ) ? sanitize_text_field( wp_unslash( $_POST['export_search'] ) ) : '';

			$selected_ids = array();
			if ( ! empty( $_POST['selected_reservations'] ) ) {
				if ( is_array( $_POST['selected_reservations'] ) ) {
					$selected_ids = array_map( 'absint', wp_unslash( $_POST['selected_reservations'] ) );
				} else {
					$raw_selected = sanitize_text_field( wp_unslash( $_POST['selected_reservations'] ) );
					$selected_ids = array_filter( array_map( 'absint', explode( ',', $raw_selected ) ) );
				}
			}

			$result = Sodastma_Reservation_Export::export(
				$scope,
				array(
					'format'              => $format,
					'delete_after_export' => $delete_after,
					'status'              => $status,
					'search'              => $search,
					'selected_ids'        => $selected_ids,
				)
			);

			if ( empty( $result['success'] ) ) {
				wp_safe_redirect( admin_url( 'admin.php?page=sodastma&export_error=' . rawurlencode( $result['error'] ?? __( 'Export fehlgeschlagen.', 'sodala-stay-manager' ) ) ) );
				exit;
			}

			nocache_headers();
			header( 'Content-Description: File Transfer' );
			header( 'Content-Type: ' . $result['content_type'] );
			header( 'Content-Disposition: attachment; filename="' . $result['filename'] . '"' );
			header( 'Expires: 0' );
			header( 'Cache-Control: must-revalidate' );
			header( 'Pragma: public' );
			header( 'Content-Length: ' . strlen( $result['data'] ) );
			echo $result['data']; // phpcs:ignore WordPress.Security.EscapeOutput
			exit;
		}

		if ( 'import_reservations' === $_POST['sodastma_action'] ) {
			check_admin_referer( 'sodastma_import_reservations' );

			$tmp_file = self::validated_upload_path( 'import_reservations_file' );
			if ( '' === $tmp_file ) {
				wp_safe_redirect( admin_url( 'admin.php?page=sodastma&import_error=' . rawurlencode( __( 'Bitte wähle eine gültige Sicherungsdatei (.json oder .csv) aus.', 'sodala-stay-manager' ) ) ) );
				exit;
			}

			$res = Sodastma_Reservation_Export::import( $tmp_file );

			if ( empty( $res['success'] ) ) {
				wp_safe_redirect( admin_url( 'admin.php?page=sodastma&import_error=' . rawurlencode( $res['error'] ?? __( 'Import fehlgeschlagen.', 'sodala-stay-manager' ) ) ) );
				exit;
			}

			$redirect_args = array(
				'page'         => 'sodastma',
				'imported_res' => (int) ( $res['imported'] ?? 0 ),
				'skipped_res'  => (int) ( $res['skipped'] ?? 0 ),
			);
			if ( ! empty( $res['unmapped_custom_values'] ) ) {
				$redirect_args['unmapped_cv'] = (int) $res['unmapped_custom_values'];
				if ( ! empty( $res['unmapped_field_labels'] ) && is_array( $res['unmapped_field_labels'] ) ) {
					$redirect_args['unmapped_fields'] = implode( ', ', array_slice( $res['unmapped_field_labels'], 0, 5 ) );
				}
			}

			// unmapped_fields enthält frei wählbaren Text (Feld-Labels aus der Importdatei) --
			// add_query_arg() kodiert nichts, daher vorher maskieren.
			wp_safe_redirect( add_query_arg( rawurlencode_deep( $redirect_args ), admin_url( 'admin.php' ) ) );
			exit;
		}

		if ( 'empty_cancelled' === $_POST['sodastma_action'] ) {
			check_admin_referer( 'sodastma_empty_cancelled' );
			$count = Sodastma_Reservation::delete_all_cancelled();
			wp_safe_redirect( admin_url( 'admin.php?page=sodastma&status=cancelled&deleted_all=' . $count ) );
			exit;
		}

		if ( 'save_resource' === $_POST['sodastma_action'] ) {
			check_admin_referer( 'sodastma_save_resource' );

			$unit_count   = isset( $_POST['unit_count'] ) ? max( 1, absint( wp_unslash( $_POST['unit_count'] ) ) ) : 1;
			$unit_labels  = array();
			if ( ! empty( $_POST['unit_labels'] ) && is_array( $_POST['unit_labels'] ) ) {
				$unit_labels = array_map( 'sanitize_text_field', wp_unslash( $_POST['unit_labels'] ) );
			}
			$unit_colors  = array();
			if ( ! empty( $_POST['unit_colors'] ) && is_array( $_POST['unit_colors'] ) ) {
				$unit_colors = array_map( 'sanitize_key', wp_unslash( $_POST['unit_colors'] ) );
			}

			$resource_data = array(
				'title'                   => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
				'base_price'              => isset( $_POST['base_price'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['base_price'] ) ) : 0,
				'child_price'             => isset( $_POST['child_price'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['child_price'] ) ) : 0,
				'unit_count'              => $unit_count,
				'availability_mode'       => $unit_count > 1 ? 'per_unit' : 'combined',
				'unit_labels'             => $unit_labels,
				'unit_colors'             => $unit_colors,
				'min_nights'              => isset( $_POST['min_nights'] ) ? absint( wp_unslash( $_POST['min_nights'] ) ) : 4,
				'max_nights'              => ! empty( $_POST['max_nights'] ) ? absint( wp_unslash( $_POST['max_nights'] ) ) : null,
				'min_persons'             => isset( $_POST['min_persons'] ) ? absint( wp_unslash( $_POST['min_persons'] ) ) : 1,
				'max_persons'             => ! empty( $_POST['max_persons'] ) ? absint( wp_unslash( $_POST['max_persons'] ) ) : null,
				'max_adults'              => ! empty( $_POST['max_adults'] ) ? absint( wp_unslash( $_POST['max_adults'] ) ) : null,
				'description'             => isset( $_POST['description'] ) ? wp_kses_post( wp_unslash( $_POST['description'] ) ) : '',
				'thumbnail_id'            => isset( $_POST['thumbnail_id'] ) ? absint( wp_unslash( $_POST['thumbnail_id'] ) ) : 0,
				'calendar_legend'         => isset( $_POST['calendar_legend'] ) ? sanitize_text_field( wp_unslash( $_POST['calendar_legend'] ) ) : '',
				'base_price_description'  => isset( $_POST['base_price_description'] ) ? sanitize_text_field( wp_unslash( $_POST['base_price_description'] ) ) : '',
				'child_price_description' => isset( $_POST['child_price_description'] ) ? sanitize_text_field( wp_unslash( $_POST['child_price_description'] ) ) : '',
			);
			// Das Feld wird nur gerendert, wenn Steuern aktiv sind (siehe resource-edit.php) --
			// fehlt es im POST (Kleinunternehmerregelung/Steuermodus "keine"), bleibt der bisherige
			// Wert unangetastet, statt stillschweigend auf NULL gesetzt zu werden (Sodastma_Resource::
			// save() unterscheidet dafür bereits "Schlüssel fehlt" von "Schlüssel ist leer/null").
			if ( isset( $_POST['tax_rate'] ) ) {
				$raw_tax = sanitize_text_field( wp_unslash( $_POST['tax_rate'] ) );
				$resource_data['tax_rate'] = '' !== trim( $raw_tax ) ? max( 0, (float) $raw_tax ) : null;
			}

			$resource_id = Sodastma_Resource::save( $resource_data, isset( $_POST['resource_id'] ) ? absint( wp_unslash( $_POST['resource_id'] ) ) : 0 );

			if ( ! $resource_id ) {
				wp_safe_redirect( admin_url( 'admin.php?page=sodastma-resources' ) );
				exit;
			}

			Sodastma_Translation::save( 'resource', $resource_id, 'calendar_legend', 'en_US', sanitize_text_field( wp_unslash( $_POST['calendar_legend_en'] ?? '' ) ) );

			Sodastma_Translation::save( 'resource', $resource_id, 'title', 'en_US', isset( $_POST['title_en'] ) ? sanitize_text_field( wp_unslash( $_POST['title_en'] ) ) : '' );
			Sodastma_Translation::save( 'resource', $resource_id, 'description', 'en_US', isset( $_POST['description_en'] ) ? wp_kses_post( wp_unslash( $_POST['description_en'] ) ) : '' );
			Sodastma_Translation::save( 'resource', $resource_id, 'base_price_description', 'en_US', isset( $_POST['base_price_description_en'] ) ? sanitize_text_field( wp_unslash( $_POST['base_price_description_en'] ) ) : '' );
			Sodastma_Translation::save( 'resource', $resource_id, 'child_price_description', 'en_US', isset( $_POST['child_price_description_en'] ) ? sanitize_text_field( wp_unslash( $_POST['child_price_description_en'] ) ) : '' );

			wp_safe_redirect( admin_url( 'admin.php?page=sodastma-resources&saved=' . $resource_id ) );
			exit;
		}

		if ( 'save_rate_rule' === $_POST['sodastma_action'] ) {
			check_admin_referer( 'sodastma_save_rate_rule' );

			$resource_id = isset( $_POST['resource_id'] ) ? absint( wp_unslash( $_POST['resource_id'] ) ) : 0;
			$type        = isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : '';

			// "Bedingung" (WAS geprüft wird) gibt es nur bei Preis/Voraussetzung -- bei Gesperrt
			// ist ein Zeitraum allein die Regel, keine zusätzliche Bedingung nötig/sinnvoll.
			$condition_type = 'unavail' === $type ? 'always' : ( isset( $_POST['condition_type'] ) ? sanitize_text_field( wp_unslash( $_POST['condition_type'] ) ) : 'always' );

			// "Gültigkeit" (WANN die Regel aktiv ist) ist davon unabhängig: Standard (immer,
			// niedrigste Priorität), fester Zeitraum (klassisches Von/Bis) oder wiederkehrender
			// Zeitplan (Monate/Wochentage/jährlicher Datumsbereich, siehe encode_schedule()) --
			// für alle drei Arten nutzbar, auch Gesperrt (z. B. "jedes Jahr Weihnachten"); die
			// Tag-für-Tag-Sperrlogik prüft dafür Sodastma_Rate_Rule::blocks_day() statt nur
			// valid_from/valid_to (siehe class-reservation.php, booking-timeline.php).
			$validity_mode = isset( $_POST['validity_mode'] ) ? sanitize_text_field( wp_unslash( $_POST['validity_mode'] ) ) : 'default';

			if ( in_array( $condition_type, array( 'arrival_window', 'departure_window' ), true ) ) {
				$condition_value = Sodastma_Rate_Rule::encode_window(
					isset( $_POST['window_days'] ) && is_array( $_POST['window_days'] ) ? array_map( 'absint', wp_unslash( $_POST['window_days'] ) ) : array(),
					isset( $_POST['window_from'] ) ? sanitize_text_field( wp_unslash( $_POST['window_from'] ) ) : '',
					isset( $_POST['window_to'] ) ? sanitize_text_field( wp_unslash( $_POST['window_to'] ) ) : ''
				);
			} elseif ( 'nights_count' === $condition_type ) {
				$schedule = 'schedule' === $validity_mode
					? Sodastma_Rate_Rule::encode_schedule(
						isset( $_POST['schedule_months'] ) && is_array( $_POST['schedule_months'] ) ? array_map( 'absint', wp_unslash( $_POST['schedule_months'] ) ) : array(),
						isset( $_POST['schedule_weekdays'] ) && is_array( $_POST['schedule_weekdays'] ) ? array_map( 'absint', wp_unslash( $_POST['schedule_weekdays'] ) ) : array(),
						isset( $_POST['schedule_date_from'] ) ? sanitize_text_field( wp_unslash( $_POST['schedule_date_from'] ) ) : '',
						isset( $_POST['schedule_date_to'] ) ? sanitize_text_field( wp_unslash( $_POST['schedule_date_to'] ) ) : ''
					)
					: array();
				$raw_nights_from = isset( $_POST['nights_from'] ) ? sanitize_text_field( wp_unslash( $_POST['nights_from'] ) ) : '';
				$raw_nights_to   = isset( $_POST['nights_to'] ) ? sanitize_text_field( wp_unslash( $_POST['nights_to'] ) ) : '';
				$nights_from     = '' !== $raw_nights_from ? absint( $raw_nights_from ) : null;
				$nights_to       = '' !== $raw_nights_to ? absint( $raw_nights_to ) : null;
				$condition_value = Sodastma_Rate_Rule::encode_nights_range( $nights_from, $nights_to, $schedule );
			} elseif ( 'repeat_guest' === $condition_type ) {
				$raw_min_prev = isset( $_POST['condition_value_repeat'] ) ? sanitize_text_field( wp_unslash( $_POST['condition_value_repeat'] ) ) : '';
				$min_prev     = '' !== $raw_min_prev ? max( 1, absint( $raw_min_prev ) ) : 1;
				$schedule = 'schedule' === $validity_mode
					? Sodastma_Rate_Rule::encode_schedule(
						isset( $_POST['schedule_months'] ) && is_array( $_POST['schedule_months'] ) ? array_map( 'absint', wp_unslash( $_POST['schedule_months'] ) ) : array(),
						isset( $_POST['schedule_weekdays'] ) && is_array( $_POST['schedule_weekdays'] ) ? array_map( 'absint', wp_unslash( $_POST['schedule_weekdays'] ) ) : array(),
						isset( $_POST['schedule_date_from'] ) ? sanitize_text_field( wp_unslash( $_POST['schedule_date_from'] ) ) : '',
						isset( $_POST['schedule_date_to'] ) ? sanitize_text_field( wp_unslash( $_POST['schedule_date_to'] ) ) : ''
					)
					: array();
				$condition_value = Sodastma_Rate_Rule::encode_value_and_schedule( $min_prev, $schedule );
			} else {
				$needs_value = ! in_array( $condition_type, array( 'always' ), true );
				$base_value  = ( $needs_value && isset( $_POST['condition_value'] ) ) ? absint( wp_unslash( $_POST['condition_value'] ) ) : null;
				$schedule    = 'schedule' === $validity_mode
					? Sodastma_Rate_Rule::encode_schedule(
						isset( $_POST['schedule_months'] ) && is_array( $_POST['schedule_months'] ) ? array_map( 'absint', wp_unslash( $_POST['schedule_months'] ) ) : array(),
						isset( $_POST['schedule_weekdays'] ) && is_array( $_POST['schedule_weekdays'] ) ? array_map( 'absint', wp_unslash( $_POST['schedule_weekdays'] ) ) : array(),
						isset( $_POST['schedule_date_from'] ) ? sanitize_text_field( wp_unslash( $_POST['schedule_date_from'] ) ) : '',
						isset( $_POST['schedule_date_to'] ) ? sanitize_text_field( wp_unslash( $_POST['schedule_date_to'] ) ) : ''
					)
					: array();
				$condition_value = Sodastma_Rate_Rule::encode_value_and_schedule( $base_value, $schedule );
			}

			$valid_from = 'fixed' === $validity_mode ? ( isset( $_POST['valid_from'] ) ? sanitize_text_field( wp_unslash( $_POST['valid_from'] ) ) : '' ) : '';
			$valid_to   = 'fixed' === $validity_mode ? ( isset( $_POST['valid_to'] ) ? sanitize_text_field( wp_unslash( $_POST['valid_to'] ) ) : '' ) : '';
			// Reihenfolge der Preisregeln (siehe Projekthandbuch.md, Entscheidungslog 2026-10-28
			// "Reihenfolge der Filter-Preise") -- bewusst unabhängig von validity_mode: "Standard"
			// bekam hier zuvor zwingend 0, alles andere fiel mangels sichtbarem Formularfeld ebenfalls
			// immer auf 0 zurück (das einzige vorhandene Feld war ein verstecktes mit Default 0) --
			// die Admin-Eingabe im neuen "Reihenfolge"-Feld (nur bei type=price sichtbar) hatte dadurch
			// nie eine Wirkung. is_default_rule() liest sort_order ohnehin nicht, keine Kollision.
			$raw_sort_order = isset( $_POST['sort_order'] ) ? sanitize_text_field( wp_unslash( $_POST['sort_order'] ) ) : '';
			$sort_order     = '' !== $raw_sort_order ? (int) $raw_sort_order : 10;

			$rule_data = array(
				'resource_id'      => $resource_id,
				'unit_id'          => ( 'unavail' === $type && ! empty( $_POST['unit_id'] ) ) ? absint( wp_unslash( $_POST['unit_id'] ) ) : null,
				'type'             => $type,
				'name'             => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
				'effect'           => isset( $_POST['effect'] ) ? sanitize_text_field( wp_unslash( $_POST['effect'] ) ) : '',
				'calculation_mode' => isset( $_POST['calculation_mode'] ) ? sanitize_text_field( wp_unslash( $_POST['calculation_mode'] ) ) : '',
				'amount'           => isset( $_POST['amount'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['amount'] ) ) : 0,
				'condition_type'   => $condition_type,
				'condition_value'  => $condition_value,
				'valid_from'       => $valid_from,
				'valid_to'         => $valid_to,
				'sort_order'       => $sort_order,
				'description'      => isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '',
				'is_pass_through'  => ! empty( $_POST['is_pass_through'] ) ? 1 : 0,
			);
			// Siehe analoger Kommentar bei save_resource: Feld fehlt im POST, wenn Steuern
			// deaktiviert sind (filter-rule-builder.php) -- bestehenden Wert dann nicht löschen.
			if ( isset( $_POST['tax_rate'] ) ) {
				$raw_tax = sanitize_text_field( wp_unslash( $_POST['tax_rate'] ) );
				$rule_data['tax_rate'] = '' !== trim( $raw_tax ) ? max( 0, (float) $raw_tax ) : null;
			}

			$rule_id = Sodastma_Rate_Rule::save( $rule_data, isset( $_POST['rule_id'] ) ? absint( wp_unslash( $_POST['rule_id'] ) ) : 0 );

			Sodastma_Translation::save( 'rate_rule', $rule_id, 'name', 'en_US', isset( $_POST['name_en'] ) ? sanitize_text_field( wp_unslash( $_POST['name_en'] ) ) : '' );
			Sodastma_Translation::save( 'rate_rule', $rule_id, 'description', 'en_US', isset( $_POST['description_en'] ) ? sanitize_text_field( wp_unslash( $_POST['description_en'] ) ) : '' );

			wp_safe_redirect( admin_url( 'admin.php?page=sodastma-resource-edit&id=' . $resource_id . '&tab=filter&saved=1' ) );
			exit;
		}

		if ( 'save_gap_setting' === $_POST['sodastma_action'] ) {
			check_admin_referer( 'sodastma_save_gap_setting' );

			$resource_id = isset( $_POST['resource_id'] ) ? absint( wp_unslash( $_POST['resource_id'] ) ) : 0;
			Sodastma_Resource::set_block_short_gaps( $resource_id, ! empty( $_POST['block_short_gaps'] ) );

			wp_safe_redirect( admin_url( 'admin.php?page=sodastma-resource-edit&id=' . $resource_id . '&tab=filter&gap_saved=1' ) );
			exit;
		}

		if ( 'save_buffer_setting' === $_POST['sodastma_action'] ) {
			check_admin_referer( 'sodastma_save_buffer_setting' );

			$resource_id   = isset( $_POST['resource_id'] ) ? absint( wp_unslash( $_POST['resource_id'] ) ) : 0;
			$buffer_before = isset( $_POST['buffer_before_days'] ) ? max( 0, absint( wp_unslash( $_POST['buffer_before_days'] ) ) ) : 0;
			$buffer_after  = isset( $_POST['buffer_after_days'] ) ? max( 0, absint( wp_unslash( $_POST['buffer_after_days'] ) ) ) : 0;
			Sodastma_Resource::set_buffer_days( $resource_id, $buffer_before, $buffer_after );

			wp_safe_redirect( admin_url( 'admin.php?page=sodastma-resource-edit&id=' . $resource_id . '&tab=filter&buffer_saved=1' ) );
			exit;
		}

		if ( 'save_custom_field' === $_POST['sodastma_action'] ) {
			check_admin_referer( 'sodastma_save_custom_field' );

			$options = array();
			if ( ! empty( $_POST['option_label'] ) && is_array( $_POST['option_label'] ) ) {
				$labels    = array_map( 'sanitize_text_field', wp_unslash( $_POST['option_label'] ) );
				$labels_en = isset( $_POST['option_label_en'] ) && is_array( $_POST['option_label_en'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['option_label_en'] ) ) : array();
				$prices    = isset( $_POST['option_price'] ) && is_array( $_POST['option_price'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['option_price'] ) ) : array();
				foreach ( $labels as $i => $label ) {
					$options[] = array(
						'label'       => $label,
						'label_en'    => $labels_en[ $i ] ?? '',
						'price_addon' => (float) ( $prices[ $i ] ?? 0 ),
					);
				}
			}

			$field_data = array(
				'label'       => isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '',
				'field_type'  => isset( $_POST['field_type'] ) ? sanitize_key( wp_unslash( $_POST['field_type'] ) ) : 'text',
				'help_text'   => isset( $_POST['help_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['help_text'] ) ) : '',
				'price_addon' => isset( $_POST['price_addon'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['price_addon'] ) ) : 0,
				'required'    => ! empty( $_POST['required'] ) ? 1 : 0,
				'sort_order'  => isset( $_POST['sort_order'] ) ? (int) sanitize_text_field( wp_unslash( $_POST['sort_order'] ) ) : 0,
				'options'     => $options,
			);
			// Siehe analoger Kommentar bei save_resource: Feld fehlt im POST, wenn Steuern
			// deaktiviert sind (custom-fields.php) -- bestehenden Wert dann nicht löschen.
			if ( isset( $_POST['tax_rate'] ) ) {
				$raw_tax = sanitize_text_field( wp_unslash( $_POST['tax_rate'] ) );
				$field_data['tax_rate'] = '' !== trim( $raw_tax ) ? max( 0, (float) $raw_tax ) : null;
			}

			$field_id = Sodastma_Custom_Field::save( $field_data, isset( $_POST['field_id'] ) ? absint( wp_unslash( $_POST['field_id'] ) ) : 0 );

			Sodastma_Translation::save( 'custom_field', $field_id, 'label', 'en_US', isset( $_POST['label_en'] ) ? sanitize_text_field( wp_unslash( $_POST['label_en'] ) ) : '' );
			Sodastma_Translation::save( 'custom_field', $field_id, 'help_text', 'en_US', isset( $_POST['help_text_en'] ) ? sanitize_textarea_field( wp_unslash( $_POST['help_text_en'] ) ) : '' );

			wp_safe_redirect( admin_url( 'admin.php?page=sodastma-settings&tab=custom-fields&saved=1' ) );
			exit;
		}

		if ( 'save_general_settings' === $_POST['sodastma_action'] ) {
			check_admin_referer( 'sodastma_save_general_settings' );

			if ( isset( $_POST['currency_preset'] ) ) {
				update_option( 'sodastma_currency', sanitize_text_field( wp_unslash( $_POST['currency_preset'] ) ) );
			}
			if ( isset( $_POST['currency_symbol'] ) ) {
				update_option( 'sodastma_currency_symbol', sanitize_text_field( wp_unslash( $_POST['currency_symbol'] ) ) );
			}
			if ( isset( $_POST['currency_position'] ) ) {
				$raw_pos = sanitize_key( wp_unslash( $_POST['currency_position'] ) );
				$pos     = in_array( $raw_pos, array( 'before', 'after' ), true ) ? $raw_pos : 'after';
				update_option( 'sodastma_currency_position', $pos );
			}
			update_option( 'sodastma_currency_space', ! empty( $_POST['currency_space'] ) ? '1' : '0' );

			if ( isset( $_POST['thousand_separator'] ) ) {
				$thou = sanitize_text_field( wp_unslash( $_POST['thousand_separator'] ) );
				update_option( 'sodastma_thousand_separator', in_array( $thou, array( '.', ',', "'", ' ', '' ), true ) ? $thou : '.' );
			}
			if ( isset( $_POST['decimal_separator'] ) ) {
				$dec = sanitize_text_field( wp_unslash( $_POST['decimal_separator'] ) );
				update_option( 'sodastma_decimal_separator', in_array( $dec, array( ',', '.' ), true ) ? $dec : ',' );
			}
			if ( isset( $_POST['decimal_places'] ) ) {
				update_option( 'sodastma_decimal_places', (int) sanitize_text_field( wp_unslash( $_POST['decimal_places'] ) ) === 0 ? 0 : 2 );
			}

			if ( isset( $_POST['date_format'] ) ) {
				$df = sanitize_text_field( wp_unslash( $_POST['date_format'] ) );
				update_option( 'sodastma_date_format', in_array( $df, array( 'd.m.Y', 'Y-m-d', 'd/m/Y', 'm/d/Y' ), true ) ? $df : 'd.m.Y' );
			}
			if ( isset( $_POST['time_format'] ) ) {
				$tf = sanitize_text_field( wp_unslash( $_POST['time_format'] ) );
				update_option( 'sodastma_time_format', in_array( $tf, array( 'H:i', 'g:i a' ), true ) ? $tf : 'H:i' );
			}
			update_option( 'sodastma_enable_time', ! empty( $_POST['enable_time'] ) ? '1' : '0' );
			update_option( 'sodastma_dashboard_revenue_stats_enabled', ! empty( $_POST['dashboard_revenue_stats_enabled'] ) ? '1' : '0' );
			update_option( 'sodastma_dashboard_timeline_show_free_row', ! empty( $_POST['dashboard_timeline_show_free_row'] ) ? '1' : '0' );
			update_option( 'sodastma_stats_show_unit_tax_table', ! empty( $_POST['stats_show_unit_tax_table'] ) ? '1' : '0' );

			if ( isset( $_POST['theme'] ) ) {
				$theme = sanitize_key( wp_unslash( $_POST['theme'] ) );
				if ( ! in_array( $theme, array( 'auto', 'light', 'dark' ), true ) ) {
					$theme = 'auto';
				}
				update_option( 'sodastma_admin_theme', $theme );
			}

			if ( isset( $_POST['primary_color'] ) ) {
				$primary_color = sanitize_hex_color( wp_unslash( $_POST['primary_color'] ) );
				if ( ! empty( $primary_color ) ) {
					update_option( 'sodastma_primary_color', strtolower( $primary_color ) );
				} else {
					delete_option( 'sodastma_primary_color' );
				}
			}

			if ( isset( $_POST['global_max_concurrent_bookings'] ) ) {
				update_option( 'sodastma_global_max_concurrent_bookings', max( 0, absint( wp_unslash( $_POST['global_max_concurrent_bookings'] ) ) ) );
			}

			wp_safe_redirect( admin_url( 'admin.php?page=sodastma-settings&tab=general&saved=1' ) );
			exit;
		}

		$raw_action = '';
		if ( isset( $_POST['sodastma_action'] ) ) {
			$raw_action = sanitize_key( wp_unslash( $_POST['sodastma_action'] ) );
		} elseif ( isset( $_POST['sodastma_action'] ) ) {
			$raw_action = sanitize_key( wp_unslash( $_POST['sodastma_action'] ) );
		}
		if ( 'save_invoice_settings' === $raw_action ) {
			if ( ! empty( $_POST['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'sodastma_save_invoice_settings' ) ) {
				// ok
			} else {
				check_admin_referer( 'sodastma_save_invoice_settings' );
			}

			// Nur Steuer-/MwSt.-Kernfelder -- die bleiben auch ohne Sodala Stay Manager Pro
			// wirksam (Preisberechnung/-anzeige im gesamten Core, siehe Projekthandbuch.md,
			// Entscheidungslog "SSM Core/Addon-Split", Schritt 5). Alle Rechnungs-/ZUGFeRD-Felder
			// speichert Sodastma_Pro_Admin::handle_actions() für dieselbe $_POST['sodastma_action'], das vor
			// diesem Core-Handler läuft (admin_init-Priorität 5 vs. hier 10) und NICHT exit(t) --
			// der Redirect unten gilt für das eine gemeinsame Formular auf beiden Seiten.
			$tax_country = 'DE';
			if ( isset( $_POST['tax_country'] ) && in_array( $_POST['tax_country'], array( 'DE', 'AT', 'CH', 'other' ), true ) ) {
				$tax_country = sanitize_text_field( wp_unslash( $_POST['tax_country'] ) );
			}
			update_option( 'sodastma_tax_country', $tax_country );

			if ( isset( $_POST['tax_mode'] ) ) {
				$raw_tm   = sanitize_key( wp_unslash( $_POST['tax_mode'] ) );
				$tax_mode = in_array( $raw_tm, array( 'inclusive', 'exclusive', 'none' ), true ) ? $raw_tm : 'inclusive';
				update_option( 'sodastma_tax_mode', $tax_mode );
			}
			if ( isset( $_POST['vat_rate'] ) ) {
				update_option( 'sodastma_vat_rate', (string) max( 0, (float) sanitize_text_field( wp_unslash( $_POST['vat_rate'] ) ) ) );
			}

			// Kleinunternehmerregelung (§ 19 UStG) gilt nur im deutschen Steuerkontext.
			$small_business = ( 'DE' === $tax_country && ! empty( $_POST['small_business'] ) ) ? '1' : '0';
			update_option( 'sodastma_small_business', $small_business );

			wp_safe_redirect( admin_url( 'admin.php?page=sodastma-settings&tab=invoice&saved=1' ) );
			exit;
		}

		if ( 'save_theme' === $_POST['sodastma_action'] ) {
			check_admin_referer( 'sodastma_save_theme' );

			$theme = isset( $_POST['theme'] ) ? sanitize_key( wp_unslash( $_POST['theme'] ) ) : 'auto';
			if ( ! in_array( $theme, array( 'auto', 'light', 'dark' ), true ) ) {
				$theme = 'auto';
			}
			update_option( 'sodastma_admin_theme', $theme );

			wp_safe_redirect( admin_url( 'admin.php?page=sodastma-settings&tab=general&saved=1' ) );
			exit;
		}

		if ( 'import_settings' === $_POST['sodastma_action'] ) {
			check_admin_referer( 'sodastma_import_settings' );

			$redirect_base = admin_url( 'admin.php?page=sodastma-settings&tab=backup' );

			$tmp_backup = self::validated_upload_path( 'backup_file' );
			if ( '' === $tmp_backup ) {
				wp_safe_redirect( $redirect_base . '&import_error=' . rawurlencode( __( 'Bitte eine Sicherungsdatei auswählen.', 'sodala-stay-manager' ) ) );
				exit;
			}

			$contents = file_get_contents( $tmp_backup ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_file_get_contents
			$data     = json_decode( $contents, true );

			if ( null === $data && JSON_ERROR_NONE !== json_last_error() ) {
				wp_safe_redirect( $redirect_base . '&import_error=' . rawurlencode( Sodastma_Reservation_Export::invalid_json_message( $contents ) ) );
				exit;
			}

			$result = Sodastma_Settings_Backup::import( $data );
			if ( true !== $result ) {
				wp_safe_redirect( $redirect_base . '&import_error=' . rawurlencode( $result ) );
				exit;
			}

			wp_safe_redirect( $redirect_base . '&imported=1' );
			exit;
		}

		if ( 'wipe_all_data' === $_POST['sodastma_action'] ) {
			check_admin_referer( 'sodastma_wipe_all_data' );
			Sodastma_Settings_Backup::wipe_all();
			wp_safe_redirect( admin_url( 'admin.php?page=sodastma-settings&tab=backup&wiped=1' ) );
			exit;
		}

		if ( 'save_form_settings' === $_POST['sodastma_action'] ) {
			check_admin_referer( 'sodastma_save_form_settings' );

			if ( isset( $_POST['checkin_time'] ) ) {
				$checkin_time  = self::sanitize_time_setting( isset( $_POST['checkin_time'] ) ? sanitize_text_field( wp_unslash( $_POST['checkin_time'] ) ) : '', '15:00' );
				$checkout_time = self::sanitize_time_setting( isset( $_POST['checkout_time'] ) ? sanitize_text_field( wp_unslash( $_POST['checkout_time'] ) ) : '', '11:00' );

				update_option( 'sodastma_checkin_time', $checkin_time );
				update_option( 'sodastma_checkout_time', $checkout_time );
				update_option( 'sodastma_show_arrival_time', ! empty( $_POST['show_arrival_time'] ) ? '1' : '' );
				update_option( 'sodastma_show_departure_time', ! empty( $_POST['show_departure_time'] ) ? '1' : '' );

				$calendar_months = isset( $_POST['calendar_months'] ) ? absint( wp_unslash( $_POST['calendar_months'] ) ) : 2;
				update_option( 'sodastma_calendar_months', max( 1, min( 6, $calendar_months ) ) );

				if ( isset( $_POST['form_width'] ) ) {
					$form_width = Sodastma_Shortcodes::sanitize_dimension( sanitize_text_field( wp_unslash( $_POST['form_width'] ) ) );
					update_option( 'sodastma_form_width', $form_width );
				}
			}

			if ( ! empty( $_POST['reset_default_template'] ) ) {
				delete_option( Sodastma_Form_Template::OPTION_KEY );
			} elseif ( isset( $_POST['form_template'] ) ) {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via Sodastma_Form_Template::filter_template() (wp_kses).
				$raw_template = wp_unslash( $_POST['form_template'] );
				// KSES filtering ensures users with manage_options but without unfiltered_html (such as multisite administrators) cannot inject scripts.
				$template = Sodastma_Form_Template::filter_template( $raw_template );
				update_option( Sodastma_Form_Template::OPTION_KEY, $template );
			}

			wp_safe_redirect( admin_url( 'admin.php?page=sodastma-settings&tab=form&saved=1' ) );
			exit;
		}

		if ( 'save_email_settings' === $_POST['sodastma_action'] ) {
			check_admin_referer( 'sodastma_save_email_settings' );

			if ( isset( $_POST['sender_name'] ) ) {
				update_option( 'sodastma_email_sender_name', sanitize_text_field( wp_unslash( $_POST['sender_name'] ) ) );
			}
			if ( isset( $_POST['sender_address'] ) ) {
				update_option( 'sodastma_email_sender_address', sanitize_email( wp_unslash( $_POST['sender_address'] ) ) );
			}
			if ( isset( $_POST['admin_recipient'] ) ) {
				update_option( 'sodastma_email_admin_recipient', sanitize_email( wp_unslash( $_POST['admin_recipient'] ) ) );
			}
			update_option( 'sodastma_email_notifications_enabled', ! empty( $_POST['email_notifications_enabled'] ) ? '1' : '0' );
			update_option( 'sodastma_email_auto_language', ! empty( $_POST['auto_language'] ) ? '1' : '0' );
			update_option( 'sodastma_email_log_adminmessage_to_notes', ! empty( $_POST['log_adminmessage_to_notes'] ) ? '1' : '0' );
			if ( isset( $_POST['auto_lang_countries'] ) ) {
				$raw   = sanitize_text_field( wp_unslash( $_POST['auto_lang_countries'] ) );
				$parts = array_map( 'trim', explode( ',', $raw ) );
				$valid_codes = array();
				foreach ( $parts as $p ) {
					if ( '' === $p ) {
						continue;
					}
					$norm = Sodastma_Email::normalize_country_code( $p );
					if ( Sodastma_Email::is_valid_country( $norm ) ) {
						if ( ! in_array( $norm, $valid_codes, true ) ) {
							$valid_codes[] = $norm;
						}
					}
				}
				if ( ! empty( $valid_codes ) ) {
					update_option( 'sodastma_email_auto_lang_countries', implode( ', ', $valid_codes ) );
				}
			}

			if ( ! empty( $_POST['reset_default_templates'] ) ) {
				$custom = Sodastma_Email::get_custom_types();
				$all    = get_option( 'sodastma_email_templates', array() );
				$keep   = array();
				foreach ( array_keys( $custom ) as $cid ) {
					if ( isset( $all[ $cid ] ) ) {
						$keep[ $cid ] = $all[ $cid ];
					}
				}
				update_option( 'sodastma_email_templates', $keep );
			} elseif ( isset( $_POST['templates'] ) && is_array( $_POST['templates'] ) ) {
				$raw_templates       = wp_unslash( $_POST['templates'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized field-by-field below.
				$sanitized_templates = array();
				foreach ( $raw_templates as $tpl_key => $tpl_fields ) {
					if ( ! is_array( $tpl_fields ) ) {
						continue;
					}
					$clean_key                         = sanitize_key( $tpl_key );
					$sanitized_templates[ $clean_key ] = array(
						'enabled'    => ! empty( $tpl_fields['enabled'] ) ? 1 : 0,
						'is_html'    => ! empty( $tpl_fields['is_html'] ) ? 1 : 0,
						'subject'    => isset( $tpl_fields['subject'] ) && is_string( $tpl_fields['subject'] ) ? sanitize_text_field( $tpl_fields['subject'] ) : '',
						'body'       => isset( $tpl_fields['body'] ) && is_string( $tpl_fields['body'] ) ? Sodastma_Email::sanitize_email_html( str_replace( "\r\n", "\n", $tpl_fields['body'] ) ) : '',
						'subject_en' => isset( $tpl_fields['subject_en'] ) && is_string( $tpl_fields['subject_en'] ) ? sanitize_text_field( $tpl_fields['subject_en'] ) : '',
						'body_en'    => isset( $tpl_fields['body_en'] ) && is_string( $tpl_fields['body_en'] ) ? Sodastma_Email::sanitize_email_html( str_replace( "\r\n", "\n", $tpl_fields['body_en'] ) ) : '',
					);
				}
				Sodastma_Email::save_templates( $sanitized_templates );
			}

			$current_type = ! empty( $_POST['current_type'] ) ? '&type=' . sanitize_key( wp_unslash( $_POST['current_type'] ) ) : '';
			wp_safe_redirect( admin_url( 'admin.php?page=sodastma-settings&tab=email&saved=1' . $current_type ) );
			exit;
		}

		if ( isset( $_POST['sodastma_action'] ) && 'create_custom_email_template' === sanitize_key( wp_unslash( $_POST['sodastma_action'] ) ) ) {
			check_admin_referer( 'sodastma_save_email_settings' );
			$name       = isset( $_POST['new_template_name'] ) ? sanitize_text_field( wp_unslash( $_POST['new_template_name'] ) ) : '';
			$category   = isset( $_POST['new_template_category'] ) ? sanitize_text_field( wp_unslash( $_POST['new_template_category'] ) ) : 'general';
			$clone_from = isset( $_POST['new_template_clone_from'] ) ? sanitize_text_field( wp_unslash( $_POST['new_template_clone_from'] ) ) : '';
			$new_id     = Sodastma_Email::create_custom_type( $name, $category, $clone_from );
			$redirect   = admin_url( 'admin.php?page=sodastma-settings&tab=email' . ( $new_id ? '&type=' . $new_id . '&created=1' : '&error=1' ) );
			wp_safe_redirect( $redirect );
			exit;
		}

		if ( isset( $_POST['sodastma_action'] ) && 'delete_custom_email_template' === sanitize_key( wp_unslash( $_POST['sodastma_action'] ) ) ) {
			check_admin_referer( 'sodastma_save_email_settings' );
			$del_id = isset( $_POST['delete_template_id'] ) ? sanitize_text_field( wp_unslash( $_POST['delete_template_id'] ) ) : '';
			Sodastma_Email::delete_custom_type( $del_id );
			wp_safe_redirect( admin_url( 'admin.php?page=sodastma-settings&tab=email&deleted=1' ) );
			exit;
		}

		if ( 'update_reservation' === $_POST['sodastma_action'] ) {
			check_admin_referer( 'sodastma_update_reservation' );
			$id = isset( $_POST['reservation_id'] ) ? absint( wp_unslash( $_POST['reservation_id'] ) ) : 0;

			$active_field_ids = isset( $_POST['active_custom_fields'] ) ? array_map( 'absint', wp_unslash( (array) $_POST['active_custom_fields'] ) ) : array();
			$custom_posted    = isset( $_POST['custom'] ) && is_array( $_POST['custom'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['custom'] ) ) : array();

			$custom_values_to_save = array();
			$custom_items          = array();

			// Gleiche Gating-Logik wie Sodastma_Custom_Field::process_submission()/
			// Sodastma_Rate_Calculator::calculate() -- siehe dort.
			$cf_tax_mode       = get_option( 'sodastma_tax_mode', 'inclusive' );
			$cf_small_business = '1' === get_option( 'sodastma_small_business', '0' );
			$cf_taxes_enabled  = ! $cf_small_business && 'none' !== $cf_tax_mode;

			foreach ( $active_field_ids as $fid ) {
				$field = Sodastma_Custom_Field::find( $fid );
				if ( ! $field ) {
					continue;
				}
				$raw = $custom_posted[ $fid ] ?? '';
				if ( Sodastma_Custom_Field::TYPE_CHECKBOX === $field->field_type ) {
					$checked = ! empty( $raw );
					if ( $checked ) {
						$custom_values_to_save[ $fid ] = '1';
						if ( (float) $field->price_addon > 0 ) {
							$custom_items[] = array(
								'label'      => $field->label,
								'amount'     => (float) $field->price_addon,
								'sort_order' => (int) $field->sort_order,
								'tax_rate'   => Sodastma_Custom_Field::resolve_tax_rate( $field, $cf_taxes_enabled ),
							);
						}
					}
				} elseif ( Sodastma_Custom_Field::TYPE_SELECT === $field->field_type ) {
					$val = sanitize_text_field( $raw );
					if ( '' !== $val ) {
						$custom_values_to_save[ $fid ] = $val;
						foreach ( Sodastma_Custom_Field::options_for( $fid ) as $opt ) {
							if ( $opt->value === $val && (float) $opt->price_addon > 0 ) {
								$custom_items[] = array(
									'label'      => $field->label . ': ' . $opt->label,
									'amount'     => (float) $opt->price_addon,
									'sort_order' => (int) $field->sort_order,
									'tax_rate'   => Sodastma_Custom_Field::resolve_tax_rate( $field, $cf_taxes_enabled ),
								);
							}
						}
					}
				} else {
					$val = sanitize_text_field( $raw );
					if ( '' !== $val ) {
						$custom_values_to_save[ $fid ] = $val;
					}
				}
			}

			Sodastma_Custom_Field::save_values( $id, $custom_values_to_save );

			$update_data = array(
				'arrival'       => isset( $_POST['arrival'] ) ? sanitize_text_field( wp_unslash( $_POST['arrival'] ) ) : '',
				'departure'     => isset( $_POST['departure'] ) ? sanitize_text_field( wp_unslash( $_POST['departure'] ) ) : '',
				'guest_name'    => isset( $_POST['guest_name'] ) ? sanitize_text_field( wp_unslash( $_POST['guest_name'] ) ) : '',
				'guest_email'   => isset( $_POST['guest_email'] ) ? sanitize_email( wp_unslash( $_POST['guest_email'] ) ) : '',
				'guest_street'  => isset( $_POST['guest_street'] ) ? sanitize_text_field( wp_unslash( $_POST['guest_street'] ) ) : '',
				'guest_zip'     => isset( $_POST['guest_zip'] ) ? sanitize_text_field( wp_unslash( $_POST['guest_zip'] ) ) : '',
				'guest_city'    => isset( $_POST['guest_city'] ) ? sanitize_text_field( wp_unslash( $_POST['guest_city'] ) ) : '',
				'guest_country' => isset( $_POST['guest_country'] ) ? sanitize_text_field( wp_unslash( $_POST['guest_country'] ) ) : '',
				'notes'         => isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '',
				'adults'        => isset( $_POST['adults'] ) ? absint( wp_unslash( $_POST['adults'] ) ) : 1,
				'children'      => isset( $_POST['children'] ) ? absint( wp_unslash( $_POST['children'] ) ) : 0,
				'custom_items'  => $custom_items,
			);

			$update_data['exclude_from_revenue'] = ! empty( $_POST['exclude_from_revenue'] );

			if ( isset( $_POST['unit_id'] ) ) {
				$raw_unit_id            = sanitize_text_field( wp_unslash( $_POST['unit_id'] ) );
				$update_data['unit_id'] = '' !== $raw_unit_id ? absint( $raw_unit_id ) : null;
			}
			if ( ! empty( $_POST['status'] ) ) {
				$update_data['status'] = sanitize_text_field( wp_unslash( $_POST['status'] ) );
			}
			if ( isset( $_POST['total_price'] ) ) {
				$raw_total = sanitize_text_field( wp_unslash( $_POST['total_price'] ) );
				if ( '' !== trim( $raw_total ) ) {
					$update_data['total_price_override'] = (float) str_replace( ',', '.', $raw_total );
				}
			}

			Sodastma_Reservation::update( $id, $update_data );

			if ( ! empty( $_POST['send_guest_edit_email'] ) && Sodastma_Email::is_notifications_enabled() ) {
				$tpl_to_send = ! empty( $_POST['guest_edit_email_template'] ) ? sanitize_text_field( wp_unslash( $_POST['guest_edit_email_template'] ) ) : Sodastma_Email::TYPE_GUEST_BOOKING_CHANGED;
				$change_tpl  = Sodastma_Email::get_template( $tpl_to_send );
				if ( ! empty( $change_tpl['enabled'] ) ) {
					Sodastma_Email::send( $tpl_to_send, $id );
				}
			}

			wp_safe_redirect( admin_url( 'admin.php?page=sodastma-reservation&id=' . $id . '&updated=1' ) );
			exit;
		}

		if ( 'save_payment' === $_POST['sodastma_action'] ) {
			check_admin_referer( 'sodastma_save_payment' );

			$reservation_id = isset( $_POST['reservation_id'] ) ? absint( wp_unslash( $_POST['reservation_id'] ) ) : 0;
			$invoice_id     = ! empty( $_POST['invoice_id'] ) ? absint( wp_unslash( $_POST['invoice_id'] ) ) : null;
			$amount         = isset( $_POST['amount'] ) ? (float) str_replace( ',', '.', sanitize_text_field( wp_unslash( $_POST['amount'] ) ) ) : 0.0;
			$method                = isset( $_POST['method'] ) ? sanitize_text_field( wp_unslash( $_POST['method'] ) ) : Sodastma_Payment::METHOD_BANK_TRANSFER;
			$includes_pass_through = ( ! in_array( $method, array( Sodastma_Payment::METHOD_NOT_RECEIVED, 'virtual' ), true ) ) && ! empty( $_POST['includes_pass_through'] );

			// Betrag muss die Kurtaxe/durchlaufenden Posten vollständig decken, bevor das Flag
			// gesetzt werden darf -- sonst würde ein Teil davon dauerhaft aus der Statistik
			// verschwinden (siehe Sodastma_Payment::tax_breakdown_snapshot()). Toleranz von 0,005 €
			// gegen Gleitkomma-Rundungsdifferenzen bei exakter Übereinstimmung.
			$pass_through_total = $includes_pass_through ? Sodastma_Payment::pass_through_total_for( $reservation_id, $invoice_id ) : 0.0;
			if ( $includes_pass_through && ( $amount + 0.005 ) < $pass_through_total ) {
				$message = sprintf(
					/* translators: %s: benötigter Mindestbetrag in Euro */
					__( 'Diese Zahlung ist zu niedrig, um die Kurtaxe (%s €) vollständig zu enthalten.', 'sodala-stay-manager' ),
					number_format_i18n( $pass_through_total, 2 )
				);
				wp_safe_redirect( admin_url( 'admin.php?page=sodastma-reservation&id=' . $reservation_id . '&payment_error=' . rawurlencode( $message ) ) );
				exit;
			}

			$submission_token = isset( $_POST['submission_token'] ) ? sanitize_text_field( wp_unslash( $_POST['submission_token'] ) ) : '';
			if ( '' !== $submission_token ) {
				$lock_key = 'sodastma_pay_tok_' . md5( get_current_user_id() . '|' . $reservation_id . '|' . $submission_token );
				if ( get_transient( $lock_key ) ) {
					wp_safe_redirect( admin_url( 'admin.php?page=sodastma-reservation&id=' . $reservation_id . '&payment_saved=1' ) );
					exit;
				}
				set_transient( $lock_key, 1, 5 * MINUTE_IN_SECONDS );
			}

			$payment_data = array(
				'reservation_id'        => $reservation_id,
				'invoice_id'            => $invoice_id,
				'amount'                => $amount,
				'method'                => $method,
				'received_at'           => isset( $_POST['received_at'] ) ? sanitize_text_field( wp_unslash( $_POST['received_at'] ) ) : '',
				'note'                  => isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '',
				'includes_pass_through' => $includes_pass_through,
			);

			$payment_id = isset( $_POST['payment_id'] ) ? absint( wp_unslash( $_POST['payment_id'] ) ) : 0;
			if ( $payment_id ) {
				Sodastma_Payment::update( $payment_id, $payment_data );
			} else {
				$payment_id = Sodastma_Payment::create( $payment_data );
			}

			$mailed = false;
			if ( ! empty( $_POST['send_payment_email'] ) && Sodastma_Email::is_notifications_enabled() && ! in_array( $payment_data['method'], array( Sodastma_Payment::METHOD_NOT_RECEIVED, 'virtual' ), true ) ) {
				$tpl_id = ! empty( $_POST['payment_email_template'] )
					? sanitize_text_field( wp_unslash( $_POST['payment_email_template'] ) )
					: Sodastma_Email::TYPE_GUEST_PAYMENT_RECEIVED;
				$tpl = Sodastma_Email::get_template( $tpl_id );
				if ( ! empty( $tpl['enabled'] ) ) {
					// Frische Objekte nachladen statt der bereits im Request vorhandenen:
					// paid_amount wurde soeben durch recalculate_reservation_total() aktualisiert.
					$payment           = Sodastma_Payment::find( $payment_id );
					$fresh_reservation = Sodastma_Reservation::find( $reservation_id );
					if ( $payment && $fresh_reservation ) {
						// invoice_id der Zahlung durchreichen -- die bestehende Anhang-Logik in
						// send() hängt dadurch automatisch die zugehörige Rechnung als PDF an,
						// falls die Zahlung einer ausgestellten Rechnung zugeordnet ist.
						$mailed = Sodastma_Email::send(
							$tpl_id,
							$fresh_reservation,
							array( 'invoice_id' => (int) ( $payment->invoice_id ?? 0 ) )
						);
					}
				}
			}

			wp_safe_redirect( admin_url( 'admin.php?page=sodastma-reservation&id=' . $reservation_id . '&payment_saved=1' . ( $mailed ? '&payment_mailed=1' : '' ) ) );
			exit;
		}

		if ( 'send_reservation_email' === $_POST['sodastma_action'] ) {
			check_admin_referer( 'sodastma_send_email' );
			$id          = isset( $_POST['reservation_id'] ) ? absint( wp_unslash( $_POST['reservation_id'] ) ) : 0;
			$reservation = Sodastma_Reservation::find( $id );

			if ( $reservation && Sodastma_Email::is_notifications_enabled() ) {
				$template_type = ! empty( $_POST['email_template_type'] ) ? sanitize_text_field( wp_unslash( $_POST['email_template_type'] ) ) : Sodastma_Email::TYPE_GUEST_DASHBOARD_MSG;
				$locale        = ! empty( $_POST['email_locale'] ) ? Sodastma_I18n::validate_locale( sanitize_text_field( wp_unslash( $_POST['email_locale'] ) ), Sodastma_Email::determine_locale( $reservation ) ) : Sodastma_Email::determine_locale( $reservation );
				$subject       = isset( $_POST['email_subject'] ) ? sanitize_text_field( wp_unslash( $_POST['email_subject'] ) ) : '';
				$admin_message = isset( $_POST['email_admin_message'] ) ? wp_kses_post( wp_unslash( $_POST['email_admin_message'] ) ) : '';
				$is_html       = isset( $_POST['email_is_html'] ) ? (bool) $_POST['email_is_html'] : true;
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized conditionally via Sodastma_Email::sanitize_email_html() or sanitize_textarea_field().
				$raw_message   = isset( $_POST['email_message'] ) ? wp_unslash( $_POST['email_message'] ) : '';
				$message       = $is_html ? Sodastma_Email::sanitize_email_html( $raw_message ) : sanitize_textarea_field( $raw_message );
				$to_email      = ! empty( $_POST['email_to'] ) ? sanitize_email( wp_unslash( $_POST['email_to'] ) ) : '';

				$send_args = array(
					'force'        => true,
					'locale'       => $locale,
					'subject'      => $subject,
					'body'         => $message,
					'adminmessage' => $admin_message,
					'is_html'      => $is_html,
				);
				if ( '' !== $to_email && is_email( $to_email ) ) {
					$send_args['to'] = $to_email;
				}

				Sodastma_Email::send(
					$template_type,
					$reservation,
					$send_args
				);
			}

			wp_safe_redirect( admin_url( 'admin.php?page=sodastma-reservation&id=' . $id . '&mailed=1' ) );
			exit;
		}

		if ( 'create_manual_reservation' === $_POST['sodastma_action'] ) {
			check_admin_referer( 'sodastma_create_manual_reservation' );

			$resource_id = isset( $_POST['resource_id'] ) ? absint( wp_unslash( $_POST['resource_id'] ) ) : 0;
			$resource    = Sodastma_Resource::find( $resource_id );
			// Gleiche Check-in-/Check-out-Standardzeit wie im Gast-Formular (Einstellungen -> Formular),
			// damit manuell angelegte Reservierungen keine davon abweichende Mitternachtszeit tragen.
			$arrival_raw   = isset( $_POST['arrival'] ) ? sanitize_text_field( wp_unslash( $_POST['arrival'] ) ) : gmdate( 'Y-m-d' );
			$departure_raw = isset( $_POST['departure'] ) ? sanitize_text_field( wp_unslash( $_POST['departure'] ) ) : gmdate( 'Y-m-d' );
			$checkin_default  = get_option( 'sodastma_checkin_time', '15:00' ) ?: '15:00';
			$checkout_default = get_option( 'sodastma_checkout_time', '11:00' ) ?: '11:00';
			$arrival          = ( new DateTime( $arrival_raw . ' ' . $checkin_default ) )->format( 'Y-m-d H:i:s' );
			$departure        = ( new DateTime( $departure_raw . ' ' . $checkout_default ) )->format( 'Y-m-d H:i:s' );
			$adults        = isset( $_POST['adults'] ) ? absint( wp_unslash( $_POST['adults'] ) ) : 1;
			$children      = isset( $_POST['children'] ) ? absint( wp_unslash( $_POST['children'] ) ) : 0;

			$guest_name    = isset( $_POST['guest_name'] ) ? sanitize_text_field( wp_unslash( $_POST['guest_name'] ) ) : '';
			$guest_email   = isset( $_POST['guest_email'] ) ? sanitize_email( wp_unslash( $_POST['guest_email'] ) ) : '';
			$guest_street  = isset( $_POST['guest_street'] ) ? sanitize_text_field( wp_unslash( $_POST['guest_street'] ) ) : '';
			$guest_zip     = isset( $_POST['guest_zip'] ) ? sanitize_text_field( wp_unslash( $_POST['guest_zip'] ) ) : '';
			$guest_city    = isset( $_POST['guest_city'] ) ? sanitize_text_field( wp_unslash( $_POST['guest_city'] ) ) : '';
			$guest_country = isset( $_POST['guest_country'] ) ? sanitize_text_field( wp_unslash( $_POST['guest_country'] ) ) : 'DE';
			$notes         = isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '';
			$status        = isset( $_POST['status'] ) && Sodastma_Reservation::STATUS_APPROVED === $_POST['status'] ? Sodastma_Reservation::STATUS_APPROVED : Sodastma_Reservation::STATUS_PENDING;

			$active_field_ids = isset( $_POST['active_custom_fields'] ) && is_array( $_POST['active_custom_fields'] )
				? array_map( 'absint', wp_unslash( $_POST['active_custom_fields'] ) )
				: array();
			$custom_posted    = isset( $_POST['custom'] ) && is_array( $_POST['custom'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['custom'] ) ) : array();
			$custom_result    = Sodastma_Custom_Field::process_submission( $custom_posted );

			$requested_unit_id = ! empty( $_POST['unit_id'] ) ? absint( wp_unslash( $_POST['unit_id'] ) ) : null;
			$retry_data        = array(
				'resource_id'          => $resource_id,
				'arrival'              => $arrival_raw,
				'departure'            => $departure_raw,
				'adults'               => $adults,
				'children'             => $children,
				'unit_id'              => $requested_unit_id,
				'guest_name'           => $guest_name,
				'guest_email'          => $guest_email,
				'guest_street'         => $guest_street,
				'guest_zip'            => $guest_zip,
				'guest_city'           => $guest_city,
				'guest_country'        => $guest_country,
				'notes'                => $notes,
				'status'               => $status,
				'active_custom_fields' => $active_field_ids,
				'custom'               => $custom_result['values'],
			);

			if ( ! empty( $requested_unit_id ) ) {
				if ( ! Sodastma_Reservation::is_unit_available( $resource_id, $requested_unit_id, $arrival, $departure ) ) {
					self::redirect_reservation_new_unavailable( $resource, $arrival, $departure, $requested_unit_id, $retry_data );
				}
				$unit_id = $requested_unit_id;
			} else {
				$unit_id = Sodastma_Reservation::assign_unit( $resource_id, $arrival, $departure );
				if ( false === $unit_id ) {
					self::redirect_reservation_new_unavailable( $resource, $arrival, $departure, null, $retry_data );
				}
			}

			$calc  = Sodastma_Rate_Calculator::calculate( $resource, $arrival, $departure, $adults, $children, $guest_email );
			$items = Sodastma_Rate_Calculator::combine_with_custom_items( $calc['items'], $custom_result['items'] );
			$total = $calc['total_price'] + array_sum( wp_list_pluck( $custom_result['items'], 'amount' ) );

			$id = Sodastma_Reservation::create(
				array(
					'resource_id'   => $resource_id,
					'unit_id'       => $unit_id,
					'status'        => $status,
					'source'        => 'manual',
					'arrival'       => $arrival,
					'departure'     => $departure,
					'guest_name'    => $guest_name,
					'guest_email'   => $guest_email,
					'guest_street'  => $guest_street,
					'guest_zip'     => $guest_zip,
					'guest_city'    => $guest_city,
					'guest_country' => $guest_country,
					'notes'         => $notes,
					'adults'        => $adults,
					'children'      => $children,
					'base_price'    => $calc['base_price'],
					'total_price'   => round( $total, 2 ),
				)
			);
			Sodastma_Reservation::save_price_items( $id, $items );
			Sodastma_Custom_Field::save_values( $id, $custom_result['values'] );

			wp_safe_redirect( admin_url( 'admin.php?page=sodastma-reservation&id=' . $id ) );
			exit;
		}
	}

	/**
	 * Transient-Key für die Formulardaten, die nach einem gescheiterten "Buchung anlegen"-Versuch
	 * (Zeitraum belegt) wiederhergestellt werden -- je Admin-Benutzer, damit ein Redirect (statt
	 * direktem Rendern mitten in admin_init, wo weder WP-Chrome noch enqueued Assets stehen) den
	 * kompletten Formularinhalt nicht wegwirft. Kurze Lebensdauer: nur für den einen Retry gedacht.
	 */
	public static function reservation_new_retry_transient_key() {
		return 'sodastma_reservation_new_retry_' . get_current_user_id();
	}

	/**
	 * Tage im angefragten Zeitraum, an denen keine Einheit (oder die explizit gewählte Einheit)
	 * mehr frei ist -- für die Fehleranzeige auf der Neu-Anlegen-Seite, damit sichtbar wird WANN
	 * genau der Konflikt liegt, nicht nur DASS einer besteht.
	 *
	 * @return string[] Liste von 'Y-m-d'-Daten.
	 */
	private static function blocked_days_in_range( $resource, $arrival, $departure, $unit_id = null ) {
		$arrival_date   = new DateTime( substr( $arrival, 0, 10 ) );
		$departure_date = new DateTime( substr( $departure, 0, 10 ) );
		$range_end      = ( clone $departure_date )->modify( '-1 day' );
		if ( $range_end < $arrival_date ) {
			return array();
		}

		$blocked = array();
		$cursor  = clone $arrival_date;

		if ( $unit_id ) {
			return Sodastma_Reservation::blocked_days_for_unit( $resource, $unit_id, $arrival_date->format( 'Y-m-d' ), $range_end->format( 'Y-m-d' ) );
		} else {
			$booked = Sodastma_Reservation::booked_units_by_day( $resource->id, $arrival_date->format( 'Y-m-d' ), $range_end->format( 'Y-m-d' ) );
			while ( $cursor <= $range_end ) {
				$key = $cursor->format( 'Y-m-d' );
				if ( ( $booked[ $key ] ?? 0 ) >= (int) $resource->unit_count ) {
					$blocked[] = $key;
				}
				$cursor->modify( '+1 day' );
			}
		}

		return $blocked;
	}

	/**
	 * Merkt die eingegebenen Formulardaten + die belegten Tage für einen Redirect zurück zur
	 * Neu-Anlegen-Seite vor (siehe reservation_new_retry_transient_key()) und beendet den Request.
	 */
	private static function redirect_reservation_new_unavailable( $resource, $arrival, $departure, $unit_id, $post_data = array() ) {
		set_transient(
			self::reservation_new_retry_transient_key(),
			array(
				'post'         => $post_data,
				'blocked_days' => self::blocked_days_in_range( $resource, $arrival, $departure, $unit_id ),
			),
			300
		);
		wp_safe_redirect( admin_url( 'admin.php?page=sodastma-reservation-new&error=unavailable' ) );
		exit;
	}

	public static function render_dashboard() {
		include SODASTMA_PLUGIN_DIR . 'admin/views/dashboard.php';
	}

	public static function render_resources() {
		include SODASTMA_PLUGIN_DIR . 'admin/views/resources-list.php';
	}

	public static function render_resource_edit() {
		include SODASTMA_PLUGIN_DIR . 'admin/views/resource-edit.php';
	}

	public static function render_reservation_detail() {
		include SODASTMA_PLUGIN_DIR . 'admin/views/reservation-detail.php';
	}

	public static function render_reservation_new() {
		include SODASTMA_PLUGIN_DIR . 'admin/views/reservation-new.php';
	}

	public static function render_settings() {
		include SODASTMA_PLUGIN_DIR . 'admin/views/settings.php';
	}
}
