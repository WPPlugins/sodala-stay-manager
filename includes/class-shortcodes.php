<?php
/**
 * Frontend-Shortcodes: [sodastma_availability] (readonly Kalender) und
 * [sodastma_booking] (selectable Kalender + Buchungsformular).
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sodastma_Shortcodes {

	public static function init() {
		add_shortcode( 'sodastma_availability', array( __CLASS__, 'render_availability' ) );
		add_shortcode( 'sodastma_booking', array( __CLASS__, 'render_booking' ) );
		add_shortcode( 'sodastma_lang_switch', array( __CLASS__, 'render_lang_switch' ) );

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_filter( 'language_attributes', array( __CLASS__, 'filter_language_attributes' ) );
	}

	public static function filter_language_attributes( $output ) {
		$theme = self::resolve_theme();
		return $output . ' data-theme="' . esc_attr( $theme ) . '"';
	}

	public static function enqueue_assets() {
		$tokens_ver     = SODASTMA_VERSION . '.' . (string) filemtime( SODASTMA_PLUGIN_DIR . 'assets/css/tokens.css' );
		$typography_ver = SODASTMA_VERSION . '.' . (string) filemtime( SODASTMA_PLUGIN_DIR . 'assets/css/typography.css' );
		$frontend_ver   = SODASTMA_VERSION . '.' . (string) filemtime( SODASTMA_PLUGIN_DIR . 'assets/css/frontend.css' );
		$cal_ver        = SODASTMA_VERSION . '.' . (string) filemtime( SODASTMA_PLUGIN_DIR . 'assets/js/calendar.js' );
		$form_ver       = SODASTMA_VERSION . '.' . (string) filemtime( SODASTMA_PLUGIN_DIR . 'assets/js/booking-form.js' );

		wp_enqueue_style( 'sodastma-tokens', SODASTMA_PLUGIN_URL . 'assets/css/tokens.css', array(), $tokens_ver );
		$brand_css = class_exists( 'Sodastma_Admin' ) ? Sodastma_Admin::get_custom_brand_css() : '';
		if ( ! empty( $brand_css ) ) {
			wp_add_inline_style( 'sodastma-tokens', $brand_css );
		}
		wp_enqueue_style( 'sodastma-typography', SODASTMA_PLUGIN_URL . 'assets/css/typography.css', array( 'sodastma-tokens' ), $typography_ver );
		wp_enqueue_style( 'sodastma-frontend', SODASTMA_PLUGIN_URL . 'assets/css/frontend.css', array( 'sodastma-typography' ), $frontend_ver );
		wp_enqueue_script( 'sodastma-calendar', SODASTMA_PLUGIN_URL . 'assets/js/calendar.js', array(), $cal_ver, true );
		$theme = self::resolve_theme();
		wp_add_inline_script(
			'sodastma-calendar',
			sprintf( "document.documentElement.setAttribute('data-theme', '%s');", esc_js( $theme ) ),
			'before'
		);
		wp_enqueue_script( 'sodastma-booking-form', SODASTMA_PLUGIN_URL . 'assets/js/booking-form.js', array( 'sodastma-calendar' ), $form_ver, true );
		wp_localize_script(
			'sodastma-booking-form',
			'SodastmaFrontend',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'sodastma_frontend' ),
				'i18n'    => array(
					'genericError'      => __( 'Da ist etwas schiefgelaufen.', 'sodala-stay-manager' ),
					'invalidDateFormat' => __( 'Bitte das Datum im Format TT.MM.JJJJ eingeben.', 'sodala-stay-manager' ),
					'priceTotal'        => __( 'Gesamt', 'sodala-stay-manager' ),
					'paymentCancelled'  => __( 'Die Zahlung wurde abgebrochen. Deine Reservierung wurde noch nicht abgeschlossen -- du kannst es gerne erneut versuchen.', 'sodala-stay-manager' ),
				),
				'currency' => array(
					'symbol'    => get_option( 'sodastma_currency_symbol', '€' ),
					'position'  => get_option( 'sodastma_currency_position', 'after' ),
					'space'     => '0' !== get_option( 'sodastma_currency_space', '1' ),
					'thousands' => get_option( 'sodastma_thousand_separator', '.' ),
					'decimal'   => get_option( 'sodastma_decimal_separator', ',' ),
					'decimals'  => (int) get_option( 'sodastma_decimal_places', 2 ),
				),
			)
		);
		wp_localize_script(
			'sodastma-calendar',
			'SodastmaCalendar',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'i18n'    => array(
					'dayUnavailable'         => __( 'Dieser Tag ist belegt.', 'sodala-stay-manager' ),
					'rangeUnavailable'       => __( 'Im gewählten Zeitraum ist mindestens ein Tag nicht verfügbar.', 'sodala-stay-manager' ),
					'dateOutOfRange'         => __( 'Dieses Datum liegt außerhalb des angezeigten Zeitraums.', 'sodala-stay-manager' ),
					'arrivalRequiredFirst'   => __( 'Bitte zuerst eine Anreise wählen.', 'sodala-stay-manager' ),
					'departureBeforeArrival' => __( 'Die Abreise muss nach der Anreise liegen.', 'sodala-stay-manager' ),
				),
			)
		);
	}

	/**
	 * Ermittelt das Theme ('light'|'dark'|'auto'|'inherit') für Frontend-Komponenten.
	 * Standard ist 'light' (normal hell). Dark-Mode kann über URL-Parameter (?theme=dark,
	 * ?sodastma_theme=dark) oder das Shortcode-Attribut theme="dark" übergeben werden.
	 */
	public static function resolve_theme( $atts = array() ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Public shortcode theme query parameters.
		if ( ! empty( $_GET['sodastma_theme'] ) ) {
			$url_theme = sanitize_key( wp_unslash( $_GET['sodastma_theme'] ) );
			if ( in_array( $url_theme, array( 'light', 'dark', 'auto', 'inherit' ), true ) ) {
				// phpcs:enable WordPress.Security.NonceVerification.Recommended
				return $url_theme;
			}
		}
		if ( ! empty( $_GET['theme'] ) ) {
			$url_theme = sanitize_key( wp_unslash( $_GET['theme'] ) );
			if ( in_array( $url_theme, array( 'light', 'dark', 'auto', 'inherit' ), true ) ) {
				// phpcs:enable WordPress.Security.NonceVerification.Recommended
				return $url_theme;
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! empty( $atts['theme'] ) ) {
			$attr_theme = sanitize_key( $atts['theme'] );
			if ( in_array( $attr_theme, array( 'light', 'dark', 'auto', 'inherit' ), true ) ) {
				return $attr_theme;
			}
		}

		return 'light';
	}

	/**
	 * Prüft, ob der Mini-Sprachumschalter angezeigt werden soll.
	 * Standardmäßig ausgeblendet; optional zuschaltbar per URL (?lang_switch=1)
	 * oder Shortcode-Attribut (lang_switch="1" oder show_lang="1").
	 */
	public static function should_show_lang_switch( $atts = array() ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public shortcode query parameter.
		if ( isset( $_GET['lang_switch'] ) && in_array( (string) sanitize_key( wp_unslash( $_GET['lang_switch'] ) ), array( '1', 'true', 'yes' ), true ) ) {
			return true;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public shortcode query parameter.
		if ( isset( $_GET['sodastma_lang_switch'] ) && in_array( (string) sanitize_key( wp_unslash( $_GET['sodastma_lang_switch'] ) ), array( '1', 'true', 'yes' ), true ) ) {
			return true;
		}

		foreach ( array( 'lang_switch', 'show_lang', 'language_switch' ) as $key ) {
			if ( ! empty( $atts[ $key ] ) ) {
				$val = strtolower( (string) $atts[ $key ] );
				if ( in_array( $val, array( '1', 'true', 'yes', 'on' ), true ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Kleiner DE|EN|ES|FR|IT|JA|NL|PL|PT-Umschalter für die Gästeseite -- setzt den Cookie über
	 * Sodastma_I18n::current_frontend_locale() beim Klick (Query-Parameter).
	 */
	public static function render_lang_switch() {
		$current = Sodastma_I18n::current_frontend_locale();
		$base    = remove_query_arg( 'sodastma_lang' );
		ob_start();
		?>
		<div class="sodastma-lang-switch caption">
			<a href="<?php echo esc_url( add_query_arg( 'sodastma_lang', 'de', $base ) ); ?>" class="<?php echo 'de_DE' === $current ? 'active' : ''; ?>">DE</a>
			<span aria-hidden="true">|</span>
			<a href="<?php echo esc_url( add_query_arg( 'sodastma_lang', 'en', $base ) ); ?>" class="<?php echo 'en_US' === $current ? 'active' : ''; ?>">EN</a>
			<span aria-hidden="true">|</span>
			<a href="<?php echo esc_url( add_query_arg( 'sodastma_lang', 'es', $base ) ); ?>" class="<?php echo 'es_ES' === $current ? 'active' : ''; ?>">ES</a>
			<span aria-hidden="true">|</span>
			<a href="<?php echo esc_url( add_query_arg( 'sodastma_lang', 'fr', $base ) ); ?>" class="<?php echo 'fr_FR' === $current ? 'active' : ''; ?>">FR</a>
			<span aria-hidden="true">|</span>
			<a href="<?php echo esc_url( add_query_arg( 'sodastma_lang', 'it', $base ) ); ?>" class="<?php echo 'it_IT' === $current ? 'active' : ''; ?>">IT</a>
			<span aria-hidden="true">|</span>
			<a href="<?php echo esc_url( add_query_arg( 'sodastma_lang', 'ja', $base ) ); ?>" class="<?php echo 'ja' === $current ? 'active' : ''; ?>">JA</a>
			<span aria-hidden="true">|</span>
			<a href="<?php echo esc_url( add_query_arg( 'sodastma_lang', 'nl', $base ) ); ?>" class="<?php echo 'nl_NL' === $current ? 'active' : ''; ?>">NL</a>
			<span aria-hidden="true">|</span>
			<a href="<?php echo esc_url( add_query_arg( 'sodastma_lang', 'pl', $base ) ); ?>" class="<?php echo 'pl_PL' === $current ? 'active' : ''; ?>">PL</a>
			<span aria-hidden="true">|</span>
			<a href="<?php echo esc_url( add_query_arg( 'sodastma_lang', 'pt', $base ) ); ?>" class="<?php echo 'pt_BR' === $current ? 'active' : ''; ?>">PT</a>
		</div>
		<?php
		return ob_get_clean();
	}

	private static function resolve_resource( $atts ) {
		if ( ! empty( $atts['resource_id'] ) ) {
			return Sodastma_Resource::find( (int) $atts['resource_id'] );
		}
		$all = Sodastma_Resource::all();
		return $all ? $all[0] : null;
	}

	/**
	 * Löst die Ressourcen für [sodastma_booking] auf. Mit resource_ids="7,9" (Komma-getrennt)
	 * zeigt die Seite mehrere Ressourcen über einen Umschalter/nebeneinander (siehe README.md
	 * "Mehrere Ressourcen auf einer Reservierungsseite"); unbekannte/gelöschte IDs werden still
	 * übersprungen. Ohne das Attribut bleibt das bisherige Einzelressourcen-Verhalten unverändert.
	 */
	private static function resolve_resources( $atts ) {
		if ( ! empty( $atts['resource_ids'] ) ) {
			$ids       = array_filter( array_map( 'intval', explode( ',', $atts['resource_ids'] ) ) );
			$resources = array();
			foreach ( $ids as $id ) {
				$res = Sodastma_Resource::find( $id );
				if ( $res ) {
					$resources[] = $res;
				}
			}
			return $resources;
		}

		$single = self::resolve_resource( $atts );
		return $single ? array( $single ) : array();
	}

	public static function get_form_width() {
		$width = get_option( 'sodastma_form_width', '640px' );
		return self::sanitize_dimension( $width );
	}

	public static function sanitize_dimension( $val, $default = '640px' ) {
		$val = strtolower( trim( (string) $val ) );
		if ( '' === $val ) {
			return $default;
		}
		if ( in_array( $val, array( 'full', '100%', '100' ), true ) ) {
			return '100%';
		}
		if ( in_array( $val, array( 'compact', 'standard', 'default', '640px', '640' ), true ) ) {
			return '640px';
		}
		if ( in_array( $val, array( 'medium', '800px', '800' ), true ) ) {
			return '800px';
		}
		if ( in_array( $val, array( 'wide', '960px', '960' ), true ) ) {
			return '960px';
		}
		if ( is_numeric( $val ) ) {
			return ( (int) $val ) . 'px';
		}
		if ( preg_match( '/^[0-9]+(px|%|rem|vw)$/', $val ) ) {
			return $val;
		}
		return $default;
	}

	public static function get_calendar_legend( $resource, $mode, $custom_legend = null ) {
		// 1. Ausblenden, wenn explizit deaktiviert
		if ( '0' === $custom_legend || 0 === $custom_legend || 'false' === $custom_legend || 'no' === $custom_legend || 'off' === $custom_legend ) {
			return '';
		}

		// 2. Direktes Shortcode-Attribut (wenn gesetzt und nicht nur boolesches '1')
		if ( null !== $custom_legend && '' !== $custom_legend && ! in_array( strtolower( (string) $custom_legend ), array( '1', 'true', 'yes', 'on' ), true ) ) {
			return (string) $custom_legend;
		}

		// 3. Pro-Ressource-Text prüfen
		if ( $resource && ! empty( $resource->post_id ) ) {
			$post_id    = (int) $resource->post_id;
			$res_legend = get_post_meta( $post_id, '_sodastma_calendar_legend', true );
			$locale     = get_locale();
			$res_legend = Sodastma_Translation::get( 'resource', (int) $resource->id, 'calendar_legend', $locale, $res_legend );

			if ( '' !== trim( (string) $res_legend ) ) {
				if ( in_array( strtolower( trim( $res_legend ) ), array( 'none', '-', '0', 'off' ), true ) ) {
					return '';
				}
				return $res_legend;
			}
		}

		// 4. Intelligenter Standardtext nach Modus und Einheitenanzahl
		$unit_count = $resource && isset( $resource->unit_count ) ? (int) $resource->unit_count : 1;

		if ( 'selectable' === $mode ) {
			if ( $unit_count <= 1 ) {
				return __( 'Erster Klick Anreise, zweiter Klick Abreise. Grüne Tage sind frei, rote Tage belegt.', 'sodala-stay-manager' );
			}
			return __( 'Erster Klick Anreise, zweiter Klick Abreise. An dunkelgrünen Tagen sind alle Einheiten frei, an hellgrünen Tagen ist eine verfügbar.', 'sodala-stay-manager' );
		}

		// readonly (Verfügbarkeitskalender)
		if ( $unit_count <= 1 ) {
			return __( 'Grüne Tage sind frei, rote Tage sind belegt.', 'sodala-stay-manager' );
		}
		return __( 'An dunkelgrünen Tagen sind alle Einheiten frei, an hellgrünen Tagen ist eine verfügbar.', 'sodala-stay-manager' );
	}

	public static function render_availability( $atts ) {
		$atts     = shortcode_atts(
			array(
				'resource_id'     => 0,
				'months'          => (int) get_option( 'sodastma_calendar_months', 2 ),
				'width'           => '',
				'legend'          => null,
				'show_legend'     => '',
				'theme'           => 'light',
				'lang_switch'     => '',
				'show_lang'       => '',
				'language_switch' => '',
			),
			$atts
		);
		$resource = self::resolve_resource( $atts );

		if ( ! $resource ) {
			return '<p class="sodastma-empty">' . esc_html__( 'Keine Ressource verfügbar.', 'sodala-stay-manager' ) . '</p>';
		}

		$theme       = self::resolve_theme( $atts );
		$width_attr  = ! empty( $atts['width'] ) ? self::sanitize_dimension( $atts['width'] ) : self::get_form_width();
		$legend_attr = null;
		if ( '' !== $atts['show_legend'] && in_array( strtolower( (string) $atts['show_legend'] ), array( '0', 'false', 'no', 'off' ), true ) ) {
			$legend_attr = '0';
		} elseif ( null !== $atts['legend'] && '' !== $atts['legend'] ) {
			$legend_attr = $atts['legend'];
		}
		$output      = '';

		if ( self::should_show_lang_switch( $atts ) ) {
			$output .= self::render_lang_switch();
		}

		$output .= self::render_calendar_card( $resource, 'readonly', (int) $atts['months'], $theme, $width_attr, $legend_attr );
		return $output;
	}

	public static function render_booking( $atts ) {
		$atts      = shortcode_atts(
			array(
				'resource_id'      => 0,
				'resource_ids'     => '',
				'months'           => '',
				'width'            => '',
				'legend'           => null,
				'show_legend'      => '',
				'layout'           => 'tabs',
				'show_description' => '',
				'theme'            => 'light',
				'lang_switch'      => '',
				'show_lang'        => '',
				'language_switch'  => '',
				'show_price'       => '1',
				'hide_price'       => '',
				'price'            => '',
			),
			$atts
		);
		$resources = self::resolve_resources( $atts );

		if ( empty( $resources ) ) {
			return '<p class="sodastma-empty">' . esc_html__( 'Keine Ressource verfügbar.', 'sodala-stay-manager' ) . '</p>';
		}

		$theme            = self::resolve_theme( $atts );
		$layout           = 'side-by-side' === $atts['layout'] ? 'side-by-side' : 'tabs';
		$show_description = in_array( strtolower( (string) $atts['show_description'] ), array( '1', 'true', 'yes', 'on' ), true );
		$show_lang_switch = self::should_show_lang_switch( $atts );
		$months_attr      = ! empty( $atts['months'] ) ? (int) $atts['months'] : null;
		$width_attr       = ! empty( $atts['width'] ) ? self::sanitize_dimension( $atts['width'] ) : self::get_form_width();
		$legend_attr      = null;
		if ( '' !== $atts['show_legend'] && in_array( strtolower( (string) $atts['show_legend'] ), array( '0', 'false', 'no', 'off' ), true ) ) {
			$legend_attr = '0';
		} elseif ( null !== $atts['legend'] && '' !== $atts['legend'] ) {
			$legend_attr = $atts['legend'];
		}

		$show_price = true;
		if ( in_array( strtolower( (string) $atts['show_price'] ), array( '0', 'false', 'no', 'off' ), true ) ) {
			$show_price = false;
		} elseif ( in_array( strtolower( (string) $atts['hide_price'] ), array( '1', 'true', 'yes', 'on' ), true ) ) {
			$show_price = false;
		} elseif ( '' !== $atts['price'] && in_array( strtolower( (string) $atts['price'] ), array( '0', 'false', 'no', 'off' ), true ) ) {
			$show_price = false;
		}

		ob_start();
		if ( $show_lang_switch ) {
			echo wp_kses_post( self::render_lang_switch() );
		}
		include SODASTMA_PLUGIN_DIR . 'public/templates/booking-form.php';
		return ob_get_clean();
	}

	/**
	 * Rendert die Kalenderkarte (readonly oder selectable) für eine Ressource.
	 */
	public static function render_calendar_card( $resource, $mode, $months_count = 2, $theme = 'light', $width = null, $legend = null ) {
		ob_start();
		include SODASTMA_PLUGIN_DIR . 'public/templates/availability-calendar.php';
		return ob_get_clean();
	}

	/**
	 * Rendert genau einen Monat ("sodastma-cal-month"-Block) für die Kalender-Navigation
	 * (vor/zurück blättern). $month_offset zählt ab dem aktuellen Monat (0 = dieser Monat,
	 * 1 = nächster Monat, ...) -- dieselbe Zählweise wie die ursprüngliche $months_count-Schleife
	 * in availability-calendar.php, nur für einen einzelnen Monat statt eines festen Fensters.
	 * Wird sowohl beim Erstrendern (mehrere Monate direkt hintereinander) als auch per AJAX
	 * (ein nachgeladener Monat) verwendet -- siehe Sodastma_Ajax::get_calendar_month().
	 */
	public static function render_calendar_month( $resource, $mode, $month_offset ) {
		$today       = new DateTime( 'today' );
		$today_str   = $today->format( 'Y-m-d' );
		$month_start = ( new DateTime( 'first day of this month' ) )->modify( "+{$month_offset} months" );
		$range_start = $month_start->format( 'Y-m-d' );
		$range_end   = ( clone $month_start )->modify( '+1 month' )->modify( '-1 day' )->format( 'Y-m-d' );

		$booked_by_day        = Sodastma_Reservation::booked_units_by_day( $resource->id, $range_start, $range_end );
		$booked_before_by_day = Sodastma_Reservation::booked_units_by_day_before_checkout( $resource->id, $range_start, $range_end );

		// Siehe availability-calendar.php: dieselbe Lücken-Behandlung, hier nur auf den
		// einzelnen Monat beschränkt -- gap_filled_days() sucht ohnehin ±90 Tage über die
		// Monatsgrenze hinaus nach angrenzenden Buchungen, der Einzelmonats-Aufruf ist also
		// genauso korrekt wie der Mehrmonats-Aufruf.
		$gap_filled = Sodastma_Reservation::gap_filled_days( $resource, $range_start, $range_end );
		foreach ( $gap_filled as $gap_date => $gap_blocked ) {
			$gap_count                         = is_int( $gap_blocked ) ? $gap_blocked : (int) $resource->unit_count;
			$booked_by_day[ $gap_date ]        = min( (int) $resource->unit_count, ( $booked_by_day[ $gap_date ] ?? 0 ) + $gap_count );
			$booked_before_by_day[ $gap_date ] = max( $booked_before_by_day[ $gap_date ] ?? 0, $booked_by_day[ $gap_date ] );

			$next_day                          = ( new DateTime( $gap_date ) )->modify( '+1 day' )->format( 'Y-m-d' );
			$booked_before_by_day[ $next_day ] = min( (int) $resource->unit_count, ( $booked_before_by_day[ $next_day ] ?? 0 ) + $gap_count );
		}

		$weekday_labels = array();
		$monday         = new DateTime( 'monday this week' );
		for ( $w = 0; $w < 7; $w++ ) {
			$weekday_labels[] = date_i18n( 'D', ( clone $monday )->modify( "+{$w} days" )->getTimestamp() );
		}

		ob_start();
		include SODASTMA_PLUGIN_DIR . 'public/templates/availability-calendar-month.php';
		return ob_get_clean();
	}

	/**
	 * Gibt die Tageszelle-Verfügbarkeit (full/partial/unavail/past) für einen Tag zurück.
	 * Nutzt die "nach dem Checkout"-Zählung (booked_units_by_day) -- das ist die Zahl, die
	 * entscheidet, ob ein Tag überhaupt als Anreise/Abreise anklickbar ist.
	 */
	public static function day_state( $resource, $date_str, $booked_by_day, $today_str ) {
		if ( $date_str < $today_str ) {
			return 'past';
		}

		return self::state_from_free( (int) $resource->unit_count - ( $booked_by_day[ $date_str ] ?? 0 ), (int) $resource->unit_count );
	}

	private static function state_from_free( $free, $unit_count ) {
		if ( $free <= 0 ) {
			return 'unavail';
		}
		if ( $free >= $unit_count ) {
			return 'full';
		}
		return 'partial';
	}

	/**
	 * Diagonale Halbierung eines Tages gemäß AvailabilityCalendar-Vorgabe (siehe
	 * components/AvailabilityCalendar/README.md): vergleicht die Belegung "vor" und "nach" dem
	 * vormittäglichen Checkout. Weichen sie voneinander ab, ist der Tag ein Checkout-Übergangstag
	 * (oben links der Status bis zum Checkout, unten rechts danach -- immer eine Stufe freier).
	 * Der heutige Tag bekommt zusätzlich eine reine Zeitanzeige-Teilung (past|unavail), wenn er
	 * komplett belegt ist -- unabhängig von einem Checkout, siehe split_today_class().
	 *
	 * @return array{before:string,after:string,css_class:string|null}|null null = kein Split.
	 */
	public static function day_split( $resource, $date_str, $booked_before, $booked_after, $is_today ) {
		$unit_count  = (int) $resource->unit_count;
		$free_after  = $unit_count - ( $booked_after[ $date_str ] ?? 0 );
		$state_after = self::state_from_free( $free_after, $unit_count );

		// Heutiger Tag: Der Vormittag ist vergangen (past), der Nachmittag zeigt den aktuellen Status.
		if ( $is_today ) {
			$today_classes = array(
				'unavail' => 'split-today',
				'full'    => 'split-today-f',
				'partial' => 'split-today-p',
			);
			return array(
				'before'    => 'past',
				'after'     => $state_after,
				'css_class' => $today_classes[ $state_after ] ?? 'split-today',
			);
		}

		$free_before  = $unit_count - ( $booked_before[ $date_str ] ?? 0 );
		$state_before = self::state_from_free( $free_before, $unit_count );

		if ( $state_before === $state_after ) {
			return null;
		}

		$named = array(
			// Checkout-Übergänge (Abreise: vor Checkout belegter als danach)
			'unavail|partial' => 'split-u-p',
			'unavail|full'    => 'split-u-f',
			'partial|full'    => 'split-p-f',
			// Checkin-Übergänge (Anreise: vor Checkin freier als danach)
			'full|unavail'    => 'split-f-u',
			'partial|unavail' => 'split-p-u',
			'full|partial'    => 'split-f-p',
		);
		$key = $state_before . '|' . $state_after;

		return array(
			'before'    => $state_before,
			'after'     => $state_after,
			'css_class' => $named[ $key ] ?? null,
		);
	}
}
