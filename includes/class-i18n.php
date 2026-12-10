<?php
/**
 * Sprachsteuerung: lädt die Textdomain und bestimmt/erzwingt die Sprache der
 * Gästeseite unabhängig von der Website-Grundsprache (Cookie-/Query-basiert).
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sodastma_I18n {

	const COOKIE_NAME = 'sodastma_lang';

	public static function init() {
		add_filter( 'locale', array( __CLASS__, 'filter_frontend_locale' ) );
		add_filter( 'determine_locale', array( __CLASS__, 'filter_frontend_locale' ) );
		add_action( 'init', array( __CLASS__, 'load_textdomain' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_switch_frontend_locale' ) );
	}

	/**
	 * Erzwingt die vom Gast gewählte Sprache im Frontend, selbst wenn das WordPress-Core-
	 * Sprachpaket auf dem Host-System noch nicht installiert ist.
	 *
	 * @param string $locale
	 * @return string
	 */
	public static function filter_frontend_locale( $locale ) {
		if ( ! is_admin() ) {
			$guest_locale = self::current_frontend_locale();
			if ( ! empty( $guest_locale ) ) {
				return $guest_locale;
			}
		}
		return $locale;
	}

	public static function load_textdomain() {
		// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Fallback for non-WordPress.org plugin deployments.
		load_plugin_textdomain( 'sodala-stay-manager', false, dirname( plugin_basename( SODASTMA_PLUGIN_FILE ) ) . '/languages' );
	}

	/**
	 * Die vom Plugin mitgelieferten Sprachen, als Kurzform => Locale.
	 *
	 * Einzige Quelle dieser Liste: sowohl die Gast-Sprachwahl (current_frontend_locale())
	 * als auch die Ermittlung der Website-Sprache (base_locale()) greifen hierauf zu.
	 *
	 * @return array<string,string>
	 */
	public static function supported_locales() {
		return array(
			'de'    => 'de_DE',
			'en'    => 'en_US',
			'es'    => 'es_ES',
			'fr'    => 'fr_FR',
			'it'    => 'it_IT',
			'it_IT' => 'it_IT',
			'ja'    => 'ja',
			'nl'    => 'nl_NL',
			'nl_NL' => 'nl_NL',
			'pl'    => 'pl_PL',
			'pl_PL' => 'pl_PL',
			'pt'    => 'pt_BR',
			'pt_BR' => 'pt_BR',
		);
	}

	/**
	 * Prüft einen von außen kommenden Locale-Wert (POST/GET/AJAX) gegen die mitgelieferten Sprachen.
	 *
	 * `sanitize_text_field()` allein genügt nicht: Der Wert landet in switch_to_locale() und beim
	 * Laden der Textdomain, wo er in einen Dateipfad eingeht. Zulässig ist deshalb nur, was
	 * supported_locales() tatsächlich kennt -- alles andere fällt auf $fallback zurück.
	 *
	 * @param mixed  $locale   Zu prüfender Wert.
	 * @param string $fallback Rückgabewert bei unbekanntem Wert.
	 * @return string Eine Locale aus supported_locales() oder $fallback.
	 */
	public static function validate_locale( $locale, $fallback = '' ) {
		if ( is_string( $locale ) && in_array( $locale, array_values( self::supported_locales() ), true ) ) {
			return $locale;
		}
		return $fallback;
	}

	/**
	 * Die gepflegte Hauptsprache der Website -- also die Sprache, in der der Betreiber seine
	 * Inhalte (Vorlagen, Legenden, Regel-Labels) schreibt.
	 *
	 * Deutsch ist hier bewusst kein Sonderfall mehr: Eine spanische Website pflegt Spanisch
	 * als Basis, Englisch dient als Zweitsprache für alle übrigen Gäste. Die Ableitung folgt
	 * dem Muster von default_tax_country() weiter unten: aus WPLANG lesen, auf eine
	 * mitgelieferte Sprache abbilden, sonst auf Englisch zurückfallen.
	 *
	 * @return string Eine Locale aus supported_locales().
	 */
	public static function base_locale() {
		$wp_locale = (string) get_option( 'WPLANG', '' );

		// Leeres WPLANG ist WordPress' Default und bedeutet en_US.
		if ( '' === $wp_locale ) {
			return 'en_US';
		}

		$supported = self::supported_locales();

		// Exakter Treffer (z. B. 'pt_BR', 'ja').
		if ( in_array( $wp_locale, $supported, true ) ) {
			return $wp_locale;
		}

		// Sprachteil einer Regionalvariante (z. B. 'de_AT' -> 'de_DE', 'en_GB' -> 'en_US').
		$language = strtok( $wp_locale, '_' );
		if ( isset( $supported[ $language ] ) ) {
			return $supported[ $language ];
		}

		return 'en_US';
	}

	/**
	 * Liest die von Gast gewählte Sprache (Query-Parameter setzt/überschreibt den Cookie),
	 * sonst Cookie, sonst die Website-Sprache.
	 *
	 * @return string Eine Locale aus supported_locales().
	 */
	public static function current_frontend_locale() {
		$allowed = self::supported_locales();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Public query parameter for guest language selection.
		if ( isset( $_GET['sodastma_lang'] ) ) {
			$raw_lang = sanitize_key( wp_unslash( $_GET['sodastma_lang'] ) );
			if ( isset( $allowed[ $raw_lang ] ) ) {
				$locale = $allowed[ $raw_lang ];
				if ( ! headers_sent() ) {
					setcookie( self::COOKIE_NAME, $raw_lang, time() + YEAR_IN_SECONDS, COOKIEPATH ?: '/' );
				}
				// phpcs:enable WordPress.Security.NonceVerification.Recommended
				return $locale;
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( isset( $_COOKIE[ self::COOKIE_NAME ] ) ) {
			$cookie_lang = sanitize_key( wp_unslash( $_COOKIE[ self::COOKIE_NAME ] ) );
			if ( isset( $allowed[ $cookie_lang ] ) ) {
				return $allowed[ $cookie_lang ];
			}
		}

		return self::base_locale();
	}

	/**
	 * Führt $callback in der angegebenen Sprache aus und stellt die vorherige danach wieder her
	 * -- auch wenn der Callback eine Exception wirft.
	 *
	 * switch_to_locale() allein genügt nicht: Es scheitert still, solange das WordPress-Core-
	 * Sprachpaket der Zielsprache nicht installiert ist. Das Plugin bringt seine eigenen
	 * Übersetzungen aber für alle neun Sprachen mit. In diesem Fall wird die Locale deshalb --
	 * wie im Frontend über filter_frontend_locale() -- per Filter erzwungen und die Textdomain
	 * neu geladen, damit Gäste ihre Sprache auch auf einer Website ohne passendes Sprachpaket
	 * bekommen.
	 *
	 * @param string   $locale
	 * @param callable $callback
	 * @return mixed Rückgabewert des Callbacks.
	 */
	public static function with_locale( $locale, callable $callback ) {
		// Nur mitgelieferte Sprachen werden umgeschaltet (siehe validate_locale()): Ein beliebiger
		// Wert würde sonst in den Dateipfad der Textdomain einfließen.
		$locale = self::validate_locale( $locale );
		if ( '' === $locale || get_locale() === $locale ) {
			return $callback();
		}

		$switched = switch_to_locale( $locale );
		$forced   = null;

		if ( ! $switched ) {
			$forced = static function () use ( $locale ) {
				return $locale;
			};
			add_filter( 'locale', $forced, 99 );
			add_filter( 'determine_locale', $forced, 99 );
			self::reload_textdomains();
		}

		try {
			return $callback();
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			} elseif ( null !== $forced ) {
				remove_filter( 'locale', $forced, 99 );
				remove_filter( 'determine_locale', $forced, 99 );
				self::reload_textdomains();
			}
		}
	}

	/**
	 * Lädt die Übersetzungen für die gerade erzwungene Locale neu.
	 *
	 * Der Hook existiert, weil der Core die Textdomains von Addons nicht kennen darf: Ohne ihn
	 * blieben Addon-Strings (z. B. die Rechnungs-Beschriftungen in Sodala Stay Manager Pro) in
	 * der zuvor geladenen Sprache stehen, während die Core-Strings bereits umgeschaltet sind --
	 * also eine zweisprachige Rechnung. `$reloadable = true` ist Pflicht, sonst sperrt WordPress
	 * jedes spätere Nachladen und nur die erste erzwungene Sprache pro Request greift.
	 */
	private static function reload_textdomains() {
		unload_textdomain( 'sodala-stay-manager', true );
		self::load_textdomain();

		do_action( 'sodastma_reload_textdomains' );
	}

	/**
	 * Schaltet für den restlichen Request auf die gewählte Gastsprache (z. B. Englisch oder
	 * Spanisch) um -- wirkt auf alle __()-Aufrufe in den Frontend-Templates, ohne die
	 * Website-Grundsprache oder andere Besucher zu beeinflussen.
	 */
	public static function maybe_switch_frontend_locale() {
		if ( is_admin() ) {
			return;
		}

		$locale = self::current_frontend_locale();
		if ( self::base_locale() !== $locale ) {
			switch_to_locale( $locale );
			add_action( 'shutdown', 'restore_current_locale' );
		}
	}

	/**
	 * Leitet das Standard-Steuerland aus der WordPress-Grundsprache ab.
	 *
	 * @return string 'DE', 'AT', 'CH' oder 'other'.
	 */
	public static function default_tax_country() {
		$locale = get_locale();
		if ( 0 === strpos( $locale, 'de_AT' ) ) {
			return 'AT';
		}
		if ( 0 === strpos( $locale, 'de_CH' ) ) {
			return 'CH';
		}
		if ( 0 === strpos( $locale, 'de' ) ) {
			return 'DE';
		}
		return 'other';
	}

	/**
	 * Liest das konfigurierte Steuerland (oder den Default aus der Sprache).
	 *
	 * @return string
	 */
	public static function get_tax_country() {
		return get_option( 'sodastma_tax_country', self::default_tax_country() );
	}

	/**
	 * Prüft, ob deutsches Steuerrecht aktiv ist (z. B. für die Kleinunternehmerregelung § 19 UStG).
	 *
	 * @return bool
	 */
	public static function is_german_tax_context() {
		return 'DE' === self::get_tax_country();
	}
}
