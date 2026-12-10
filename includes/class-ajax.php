<?php
/**
 * AJAX-Endpunkte für Frontend (Preis berechnen, Reservierung anlegen) und
 * Backend (Reservierungsstatus ändern).
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sodastma_Ajax {

	public static function init() {
		add_action( 'wp_ajax_sodastma_get_price', array( __CLASS__, 'get_price' ) );
		add_action( 'wp_ajax_nopriv_sodastma_get_price', array( __CLASS__, 'get_price' ) );

		add_action( 'wp_ajax_sodastma_create_reservation', array( __CLASS__, 'create_reservation' ) );
		add_action( 'wp_ajax_nopriv_sodastma_create_reservation', array( __CLASS__, 'create_reservation' ) );

		add_action( 'wp_ajax_sodastma_update_reservation_status', array( __CLASS__, 'update_reservation_status' ) );

		add_action( 'wp_ajax_sodastma_get_calendar_month', array( __CLASS__, 'get_calendar_month' ) );
		add_action( 'wp_ajax_nopriv_sodastma_get_calendar_month', array( __CLASS__, 'get_calendar_month' ) );

		add_action( 'wp_ajax_sodastma_email_preview', array( __CLASS__, 'email_preview' ) );
		add_action( 'wp_ajax_sodastma_email_validate', array( __CLASS__, 'email_validate' ) );

		add_action( 'wp_ajax_sodastma_create_custom_email_template', array( __CLASS__, 'create_custom_email_template' ) );
		add_action( 'wp_ajax_sodastma_delete_custom_email_template', array( __CLASS__, 'delete_custom_email_template' ) );
		add_action( 'wp_ajax_sodastma_get_action_email_preview', array( __CLASS__, 'get_action_email_preview' ) );

		add_action( 'wp_ajax_sodastma_toggle_starred', array( __CLASS__, 'toggle_starred' ) );

	}

	/**
	 * admin-ajax.php durchläuft nicht den `template_redirect`-Hook, über den
	 * Sodastma_I18n normalerweise die Gastsprache umschaltet -- hier daher explizit.
	 */
	private static function switch_to_guest_locale() {
		$locale = Sodastma_I18n::current_frontend_locale();
		if ( Sodastma_I18n::base_locale() !== $locale ) {
			switch_to_locale( $locale );
			add_action( 'shutdown', 'restore_current_locale' );
		}
	}

	/**
	 * Fuegt die Ankunfts-/Abreisezeit aus dem Formular (sichtbar oder per Standardzeit
	 * voreingetragen, siehe Einstellungen -> Formular) zum Kalenderdatum hinzu. Ungueltige
	 * oder fehlende Zeit faellt auf 00:00 zurueck statt die Anfrage abzulehnen.
	 */
	private static function compose_datetime( $date, $time ) {
		if ( empty( $date ) ) {
			return '';
		}
		$time = preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) $time ) ? $time : '00:00';
		return $date . ' ' . $time;
	}

	private static function format_requirement_error( $rule, $nights, $total_persons ) {
		$decoded = Sodastma_Rate_Rule::decode_value_and_schedule( $rule->condition_value );
		$val     = (int) ( $decoded['value'] ?? 0 );

		switch ( $rule->condition_type ) {
			case 'nights_count':
				$range = Sodastma_Rate_Rule::decode_nights_range( $rule->condition_value );
				$from  = $range['from'];
				$to    = $range['to'];
				if ( null !== $from && null !== $to ) {
					/* translators: 1: Mindestanzahl Nächte, 2: Maximalanzahl Nächte, 3: gewählte Nächte */
					return sprintf( __( 'Nur für %1$d bis %2$d Nächte möglich (Sie haben %3$d Nächte gewählt).', 'sodala-stay-manager' ), $from, $to, $nights );
				} elseif ( null !== $from ) {
					/* translators: 1: Mindestanzahl Nächte, 2: gewählte Nächte */
					return sprintf( __( 'Mindestens %1$d Nächte erforderlich (Sie haben %2$d Nächte gewählt).', 'sodala-stay-manager' ), $from, $nights );
				} elseif ( null !== $to ) {
					/* translators: 1: Maximalanzahl Nächte, 2: gewählte Nächte */
					return sprintf( __( 'Höchstens %1$d Nächte möglich (Sie haben %2$d Nächte gewählt).', 'sodala-stay-manager' ), $to, $nights );
				}
				return __( 'Ungültige Nächteanzahl.', 'sodala-stay-manager' );
			case 'min_nights':
				/* translators: 1: Mindestanzahl Nächte, 2: gewählte Nächte */
				return sprintf( __( 'Mindestens %1$d Nächte erforderlich (Sie haben %2$d Nächte gewählt).', 'sodala-stay-manager' ), $val, $nights );
			case 'max_nights':
				/* translators: 1: Maximalanzahl Nächte, 2: gewählte Nächte */
				return sprintf( __( 'Höchstens %1$d Nächte möglich (Sie haben %2$d Nächte gewählt).', 'sodala-stay-manager' ), $val, $nights );
			case 'min_adults':
				/* translators: 1: Mindestanzahl Personen, 2: angegebene Personen */
				return sprintf( __( 'Mindestens %1$d Personen erforderlich (Sie haben %2$d Personen angegeben).', 'sodala-stay-manager' ), $val, $total_persons );
			case 'max_adults':
				/* translators: 1: Maximalanzahl Personen, 2: angegebene Personen */
				return sprintf( __( 'Höchstens %1$d Personen möglich (Sie haben %2$d Personen angegeben).', 'sodala-stay-manager' ), $val, $total_persons );
			case 'lead_days':
				/* translators: %1$d: Mindestvorlaufzeit in Tagen */
				return sprintf( __( 'Buchung muss mindestens %1$d Tage im Voraus erfolgen.', 'sodala-stay-manager' ), $val );
			case 'arrival_window':
				$win_arr   = Sodastma_Rate_Rule::decode_window( $rule->condition_value );
				$cust_time = ( ! empty( $win_arr['from'] ) && '00:00' !== $win_arr['from'] ) || ( ! empty( $win_arr['to'] ) && '23:59' !== $win_arr['to'] );
				$msg_arr   = $cust_time
					/* translators: %s: Anreisebedingung */
					? __( 'Anreise am gewählten Wochentag oder zur gewählten Uhrzeit nicht möglich (%s).', 'sodala-stay-manager' )
					/* translators: %s: Anreisebedingung */
					: __( 'Anreise am gewählten Wochentag nicht möglich (%s).', 'sodala-stay-manager' );
				return sprintf( $msg_arr, Sodastma_Rate_Rule::condition_sentence( $rule ) );
			case 'departure_window':
				$win_dep   = Sodastma_Rate_Rule::decode_window( $rule->condition_value );
				$cust_dep  = ( ! empty( $win_dep['from'] ) && '00:00' !== $win_dep['from'] ) || ( ! empty( $win_dep['to'] ) && '23:59' !== $win_dep['to'] );
				$msg_dep   = $cust_dep
					/* translators: %s: Abreisebedingung */
					? __( 'Abreise am gewählten Wochentag oder zur gewählten Uhrzeit nicht möglich (%s).', 'sodala-stay-manager' )
					/* translators: %s: Abreisebedingung */
					: __( 'Abreise am gewählten Wochentag nicht möglich (%s).', 'sodala-stay-manager' );
				return sprintf( $msg_dep, Sodastma_Rate_Rule::condition_sentence( $rule ) );
			default:
				return Sodastma_Rate_Rule::condition_sentence( $rule );
		}
	}

	private static function validate_dates( $resource, $arrival, $departure, $adults = 1, $children = 0 ) {
		if ( empty( $arrival ) || empty( $departure ) ) {
			return __( 'Bitte Anreise und Abreise wählen.', 'sodala-stay-manager' );
		}
		// Date-only: Ankunfts-/Abreisezeit duerfen weder die Reihenfolgepruefung noch die
		// Naechtezaehlung verfaelschen (siehe gleiche Begruendung in class-rate-calculator.php).
		$arrival_date   = new DateTime( substr( $arrival, 0, 10 ) );
		$departure_date = new DateTime( substr( $departure, 0, 10 ) );
		if ( $departure_date <= $arrival_date ) {
			return __( 'Die Abreise muss nach der Anreise liegen.', 'sodala-stay-manager' );
		}
		$nights        = $departure_date->diff( $arrival_date )->days;
		$adults        = max( 1, (int) $adults );
		$children      = max( 0, (int) $children );
		$total_persons = $adults + $children;

		// 1. Kapazität der Ressource prüfen
		if ( ! empty( $resource->max_adults ) && $adults > (int) $resource->max_adults ) {
			return sprintf(
				/* translators: 1: maximale Erwachsene, 2: gewählte Erwachsene */
				__( 'Die maximale Anzahl an Erwachsenen für diese Unterkunft beträgt %1$d (%2$d Erwachsene angegeben).', 'sodala-stay-manager' ),
				(int) $resource->max_adults,
				$adults
			);
		}
		if ( ! empty( $resource->max_persons ) && $total_persons > (int) $resource->max_persons ) {
			return sprintf(
				/* translators: 1: maximale Personen, 2: angegebene Personen */
				__( 'Die maximale Kapazität dieser Unterkunft beträgt %1$d Personen (Sie haben %2$d Personen angegeben).', 'sodala-stay-manager' ),
				(int) $resource->max_persons,
				$total_persons
			);
		}
		if ( ! empty( $resource->min_persons ) && $total_persons < (int) $resource->min_persons ) {
			return sprintf(
				/* translators: %1$d: Mindestbelegung */
				__( 'Die Mindestbelegung dieser Unterkunft beträgt %1$d Person(en).', 'sodala-stay-manager' ),
				(int) $resource->min_persons
			);
		}

		// 2. Standard-Aufenthaltsdauer der Ressource prüfen
		if ( ! empty( $resource->min_nights ) && $nights < (int) $resource->min_nights ) {
			return sprintf(
				/* translators: 1: Mindestaufenthalt, 2: gewählte Nächte */
				__( 'Mindestaufenthalt für diese Unterkunft beträgt %1$d Nächte (Sie haben %2$d Nächte gewählt).', 'sodala-stay-manager' ),
				(int) $resource->min_nights,
				$nights
			);
		}
		if ( ! empty( $resource->max_nights ) && $nights > (int) $resource->max_nights ) {
			return sprintf(
				/* translators: 1: Maximalaufenthalt, 2: gewählte Nächte */
				__( 'Maximalaufenthalt für diese Unterkunft beträgt %1$d Nächte (Sie haben %2$d Nächte gewählt).', 'sodala-stay-manager' ),
				(int) $resource->max_nights,
				$nights
			);
		}

		// 3. Kalender-Verfügbarkeit prüfen
		// booked_units_by_day() liefert für JEDE Buchung, die den Abfragezeitraum auch nur berührt,
		// deren komplette eigene Belegungstage zurück (nicht auf range_start/range_end geклippt) --
		// z. B. zählt eine Buchung, die genau am gewünschten Anreisetag auscheckt, auch ihre eigenen,
		// weit davor liegenden Nächte mit. Deshalb hier gezielt nur die tatsächlich angefragten
		// Nächte prüfen, nicht blind alle von der Funktion zurückgegebenen Tage.
		$range_end_date = ( clone $departure_date )->modify( '-1 day' )->format( 'Y-m-d' );
		$booked         = Sodastma_Reservation::booked_units_by_day(
			$resource->id,
			$arrival_date->format( 'Y-m-d' ),
			$range_end_date
		);

		$cursor = clone $arrival_date;
		$end    = ( clone $departure_date )->modify( '-1 day' );
		while ( $cursor <= $end ) {
			$key = $cursor->format( 'Y-m-d' );
			if ( ( $booked[ $key ] ?? 0 ) >= (int) $resource->unit_count ) {
				return __( 'Der gewählte Zeitraum ist nicht mehr verfügbar (bereits belegte Tage enthalten).', 'sodala-stay-manager' );
			}
			$cursor->modify( '+1 day' );
		}

		// 4. Voraussetzungs-Filter (Rate Rules vom Typ TYPE_REQ) prüfen
		foreach ( Sodastma_Rate_Rule::all_for_resource( $resource->id, Sodastma_Rate_Rule::TYPE_REQ ) as $rule ) {
			if ( ! Sodastma_Rate_Rule::validity_overlaps( $rule, $arrival, $departure ) ) {
				continue;
			}
			$decoded  = Sodastma_Rate_Rule::decode_value_and_schedule( $rule->condition_value );
			$schedule = $decoded['schedule'] ?? null;
			if ( ! empty( $schedule ) && ! Sodastma_Rate_Rule::schedule_matches( $schedule, $arrival ) ) {
				continue;
			}

			if ( ! Sodastma_Rate_Rule::condition_met( $rule, $nights, $arrival, $departure, $adults, $children ) ) {
				$rule_name = Sodastma_Translation::get( 'rate_rule', $rule->id, 'name', get_locale(), $rule->name );
				$detail    = self::format_requirement_error( $rule, $nights, $total_persons );
				return $rule_name ? ( $rule_name . ': ' . $detail ) : $detail;
			}
		}

		return true;
	}

	public static function get_price() {
		check_ajax_referer( 'sodastma_frontend', 'nonce' );
		self::switch_to_guest_locale();

		$resource_id = isset( $_POST['resource_id'] ) ? absint( wp_unslash( $_POST['resource_id'] ) ) : 0;
		$arrival     = isset( $_POST['arrival'] ) ? sanitize_text_field( wp_unslash( $_POST['arrival'] ) ) : '';
		$departure   = isset( $_POST['departure'] ) ? sanitize_text_field( wp_unslash( $_POST['departure'] ) ) : '';
		$adults      = isset( $_POST['adults'] ) ? max( 1, absint( wp_unslash( $_POST['adults'] ) ) ) : 1;
		$children    = isset( $_POST['children'] ) ? max( 0, absint( wp_unslash( $_POST['children'] ) ) ) : 0;

		$resource = Sodastma_Resource::find( $resource_id );
		if ( ! $resource ) {
			wp_send_json_error( array( 'message' => __( 'Ressource nicht gefunden.', 'sodala-stay-manager' ) ) );
		}

		if ( empty( $arrival ) || empty( $departure ) ) {
			wp_send_json_success(
				array(
					'nights'           => 0,
					'nights_label'     => '',
					'total_price'      => 0,
					'total_price_text' => self::format_price( 0 ),
					'items'            => array(),
				)
			);
		}

		$arrival   = self::compose_datetime( $arrival, isset( $_POST['arrival_time'] ) ? sanitize_text_field( wp_unslash( $_POST['arrival_time'] ) ) : '' );
		$departure = self::compose_datetime( $departure, isset( $_POST['departure_time'] ) ? sanitize_text_field( wp_unslash( $_POST['departure_time'] ) ) : '' );

		$validation = self::validate_dates( $resource, $arrival, $departure, $adults, $children );
		if ( true !== $validation ) {
			$nights = ( new DateTime( substr( $departure, 0, 10 ) ) )->diff( new DateTime( substr( $arrival, 0, 10 ) ) )->days;
			wp_send_json_error(
				array(
					'message'          => $validation,
					'is_validation'    => true,
					'nights'           => $nights,
					// Fertig übersetzte Bezeichnung: das Skript darf kein deutsches Wort anhängen.
					'nights_label'     => ( function( $n ) {
						/* translators: %d: Anzahl Nächte */
						$nights_text = sprintf( _n( '%d Nacht', '%d Nächte', $n, 'sodala-stay-manager' ), $n );
						/* translators: %s: Anzahl Nächte, z. B. "5 Nächte" */
						return sprintf( __( '%s (nicht buchbar)', 'sodala-stay-manager' ), $nights_text );
					} )( (int) $nights ),
					'total_price'      => 0,
					'total_price_text' => '--,-- €',
				)
			);
		}

		$guest_email   = isset( $_POST['guest_email'] ) ? sanitize_email( wp_unslash( $_POST['guest_email'] ) ) : '';
		$result        = Sodastma_Rate_Calculator::calculate( $resource, $arrival, $departure, $adults, $children, $guest_email );
		$custom_posted = isset( $_POST['custom'] ) && is_array( $_POST['custom'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['custom'] ) ) : array();
		$custom_result = Sodastma_Custom_Field::process_submission( $custom_posted );

		$result['items']            = Sodastma_Rate_Calculator::combine_with_custom_items( $result['items'], $custom_result['items'] );
		$result['total_price']     += array_sum( wp_list_pluck( $custom_result['items'], 'amount' ) );
		$result['total_price']      = round( $result['total_price'], 2 );
		$result['total_price_text'] = self::format_price( $result['total_price'] );
		$nights_count               = (int) ( $result['nights'] ?? 0 );
		/* translators: %d: Anzahl Nächte */
		$result['nights_label']     = $nights_count > 0 ? sprintf( _n( '%d Nacht', '%d Nächte', $nights_count, 'sodala-stay-manager' ), $nights_count ) : '';

		wp_send_json_success( $result );
	}

	public static function create_reservation() {
		check_ajax_referer( 'sodastma_frontend', 'nonce' );
		self::switch_to_guest_locale();

		$resource_id   = isset( $_POST['resource_id'] ) ? absint( wp_unslash( $_POST['resource_id'] ) ) : 0;
		$arrival       = isset( $_POST['arrival'] ) ? sanitize_text_field( wp_unslash( $_POST['arrival'] ) ) : '';
		$departure     = isset( $_POST['departure'] ) ? sanitize_text_field( wp_unslash( $_POST['departure'] ) ) : '';
		$adults        = isset( $_POST['adults'] ) ? max( 1, absint( wp_unslash( $_POST['adults'] ) ) ) : 1;
		$children      = isset( $_POST['children'] ) ? max( 0, absint( wp_unslash( $_POST['children'] ) ) ) : 0;
		$guest_name    = isset( $_POST['guest_name'] ) ? sanitize_text_field( wp_unslash( $_POST['guest_name'] ) ) : '';
		$guest_email   = isset( $_POST['guest_email'] ) ? sanitize_email( wp_unslash( $_POST['guest_email'] ) ) : '';
		$guest_street  = isset( $_POST['guest_street'] ) ? sanitize_text_field( wp_unslash( $_POST['guest_street'] ) ) : '';
		$guest_zip     = isset( $_POST['guest_zip'] ) ? sanitize_text_field( wp_unslash( $_POST['guest_zip'] ) ) : '';
		$guest_city    = isset( $_POST['guest_city'] ) ? sanitize_text_field( wp_unslash( $_POST['guest_city'] ) ) : '';
		$guest_country = isset( $_POST['guest_country'] ) ? sanitize_text_field( wp_unslash( $_POST['guest_country'] ) ) : '';
		$guest_message = isset( $_POST['guest_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['guest_message'] ) ) : '';

		$arrival   = self::compose_datetime( $arrival, isset( $_POST['arrival_time'] ) ? sanitize_text_field( wp_unslash( $_POST['arrival_time'] ) ) : '' );
		$departure = self::compose_datetime( $departure, isset( $_POST['departure_time'] ) ? sanitize_text_field( wp_unslash( $_POST['departure_time'] ) ) : '' );

		$resource = Sodastma_Resource::find( $resource_id );
		if ( ! $resource ) {
			wp_send_json_error( array( 'message' => __( 'Ressource nicht gefunden.', 'sodala-stay-manager' ) ) );
		}

		if ( empty( $guest_name ) || empty( $guest_email ) || ! is_email( $guest_email ) ) {
			wp_send_json_error( array( 'message' => __( 'Bitte Name und eine gültige E-Mail-Adresse angeben.', 'sodala-stay-manager' ) ) );
		}

		$validation = self::validate_dates( $resource, $arrival, $departure, $adults, $children );
		if ( true !== $validation ) {
			wp_send_json_error( array( 'message' => $validation ) );
		}

		$custom_posted = isset( $_POST['custom'] ) && is_array( $_POST['custom'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['custom'] ) ) : array();
		$custom_result = Sodastma_Custom_Field::process_submission( $custom_posted );
		if ( $custom_result['error'] ) {
			wp_send_json_error( array( 'message' => $custom_result['error'] ) );
		}

		$calc  = Sodastma_Rate_Calculator::calculate( $resource, $arrival, $departure, $adults, $children, $guest_email );
		$items = Sodastma_Rate_Calculator::combine_with_custom_items( $calc['items'], $custom_result['items'] );
		$total = round( $calc['total_price'] + array_sum( wp_list_pluck( $custom_result['items'], 'amount' ) ), 2 );

		$arrival_mysql   = ( new DateTime( $arrival ) )->format( 'Y-m-d H:i:s' );
		$departure_mysql = ( new DateTime( $departure ) )->format( 'Y-m-d H:i:s' );
		$unit_id         = Sodastma_Reservation::assign_unit( $resource_id, $arrival_mysql, $departure_mysql );

		if ( false === $unit_id ) {
			wp_send_json_error( array( 'message' => __( 'Der gewählte Zeitraum ist nicht mehr verfügbar.', 'sodala-stay-manager' ) ) );
		}

		$reservation_id = Sodastma_Reservation::create(
			array(
				'resource_id'   => $resource_id,
				'unit_id'       => $unit_id,
				'arrival'       => $arrival_mysql,
				'departure'     => $departure_mysql,
				'guest_name'    => $guest_name,
				'guest_email'   => $guest_email,
				'guest_street'  => $guest_street,
				'guest_zip'     => $guest_zip,
				'guest_city'    => $guest_city,
				'guest_country' => $guest_country,
				'notes'         => '' !== $guest_message
					/* translators: %s: Nachricht des Gastes */
					? sprintf( __( 'Gast: %s', 'sodala-stay-manager' ), $guest_message )
					: '',
				'adults'        => $adults,
				'children'      => $children,
				'base_price'    => $calc['base_price'],
				'total_price'   => $total,
			)
		);

		Sodastma_Reservation::save_price_items( $reservation_id, $items );
		Sodastma_Custom_Field::save_values( $reservation_id, $custom_result['values'] );

		$sanitized_post_data = array(
			'resource_id'   => $resource_id,
			'arrival'       => $arrival,
			'departure'     => $departure,
			'adults'        => $adults,
			'children'      => $children,
			'guest_name'    => $guest_name,
			'guest_email'   => $guest_email,
			'guest_street'  => $guest_street,
			'guest_zip'     => $guest_zip,
			'guest_city'    => $guest_city,
			'guest_country' => $guest_country,
			'guest_message' => $guest_message,
			'custom'        => $custom_result['values'],
		);
		do_action( 'sodastma_reservation_created', $reservation_id, $sanitized_post_data );

		// Weiterleitung zur Online-Zahlung: falls ein Addon eine Zahlungs-URL bereitstellt
		// und der Gesamtpreis > 0 ist, den Gast dorthin weiterleiten.
		if ( $total > 0 ) {
			$page_url = isset( $_POST['page_url'] ) ? esc_url_raw( wp_unslash( $_POST['page_url'] ) ) : '';
			if ( '' === $page_url ) {
				$page_url = wp_get_referer() ? wp_get_referer() : home_url( '/' );
			}
			$redirect_url = apply_filters(
				'sodastma_booking_redirect_url',
				'',
				$reservation_id,
				$total,
				array(
					'guest_name'  => $guest_name,
					'guest_email' => $guest_email,
					'resource'    => $resource,
					'page_url'    => $page_url,
				)
			);

			if ( ! empty( $redirect_url ) && ! is_wp_error( $redirect_url ) ) {
				wp_send_json_success(
					array(
						'reservation_id'   => $reservation_id,
						'total_price_text' => self::format_price( $total ),
						'redirect_url'     => $redirect_url,
					)
				);
			}
		}

		wp_send_json_success(
			array(
				'reservation_id' => $reservation_id,
				'total_price_text' => self::format_price( $total ),
			)
		);
	}

	public static function update_reservation_status() {
		check_ajax_referer( 'sodastma_admin', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Keine Berechtigung.', 'sodala-stay-manager' ) ) );
		}

		$id          = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$status      = isset( $_POST['status'] ) ? sanitize_text_field( wp_unslash( $_POST['status'] ) ) : '';
		$template_id = isset( $_POST['template_id'] ) ? sanitize_text_field( wp_unslash( $_POST['template_id'] ) ) : '';
		$locale      = isset( $_POST['locale'] ) ? Sodastma_I18n::validate_locale( sanitize_text_field( wp_unslash( $_POST['locale'] ) ) ) : '';
		$custom_sub    = isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '';
		$admin_message = isset( $_POST['adminmessage'] ) ? sanitize_textarea_field( wp_unslash( $_POST['adminmessage'] ) ) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via Sodastma_Email::sanitize_email_html() (wp_kses mit E-Mail-Whitelist).
		$custom_body   = isset( $_POST['body'] ) ? Sodastma_Email::sanitize_email_html( wp_unslash( $_POST['body'] ) ) : '';
		$custom_to   = isset( $_POST['to'] ) ? sanitize_email( wp_unslash( $_POST['to'] ) ) : '';

		// Wenn template_id explizit angegeben ist (auch 'none'), automatische Hook-E-Mail unterdrücken
		if ( '' !== $template_id ) {
			Sodastma_Email::$suppress_status_email = true;
		}

		if ( ! empty( $custom_to ) && is_email( $custom_to ) ) {
			$res = Sodastma_Reservation::find( $id );
			if ( $res && $res->guest_email !== $custom_to ) {
				Sodastma_Reservation::update( $id, array( 'guest_email' => $custom_to ) );
			}
		}

		$ok = Sodastma_Reservation::update_status( $id, $status );
		Sodastma_Email::$suppress_status_email = false;

		if ( false === $ok ) {
			wp_send_json_error( array( 'message' => __( 'Ungültiger Status.', 'sodala-stay-manager' ) ) );
		}

		// Falls eine E-Mail gewünscht ist (und nicht 'none')
		if ( '' !== $template_id && 'none' !== $template_id ) {
			$res = Sodastma_Reservation::find( $id );
			if ( $res ) {
				$send_args = array( 'force' => true );
				if ( ! empty( $locale ) ) {
					$send_args['locale'] = $locale;
				}
				if ( '' !== $custom_sub ) {
					$send_args['subject'] = $custom_sub;
				}
				if ( '' !== $admin_message ) {
					$send_args['adminmessage'] = $admin_message;
				}
				if ( '' !== $custom_body ) {
					$send_args['body'] = $custom_body;
				}
				if ( ! empty( $custom_to ) ) {
					$send_args['to'] = $custom_to;
				}
				Sodastma_Email::send( $template_id, $res, $send_args );
			}
		}

		wp_send_json_success( array( 'status' => $status ) );
	}

	public static function create_custom_email_template() {
		check_ajax_referer( 'sodastma_admin', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Keine Berechtigung.', 'sodala-stay-manager' ) ) );
		}

		$name       = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		$category   = isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : 'general';
		$clone_from = isset( $_POST['clone_from'] ) ? sanitize_text_field( wp_unslash( $_POST['clone_from'] ) ) : '';

		if ( empty( $name ) ) {
			wp_send_json_error( array( 'message' => __( 'Bitte gib einen Namen für die Vorlage an.', 'sodala-stay-manager' ) ) );
		}

		$id = Sodastma_Email::create_custom_type( $name, $category, $clone_from );
		if ( ! $id ) {
			wp_send_json_error( array( 'message' => __( 'Vorlage konnte nicht erstellt werden.', 'sodala-stay-manager' ) ) );
		}

		wp_send_json_success(
			array(
				'id'       => $id,
				'name'     => $name,
				'category' => $category,
				'message'  => __( 'Vorlage erfolgreich angelegt.', 'sodala-stay-manager' ),
			)
		);
	}

	public static function delete_custom_email_template() {
		check_ajax_referer( 'sodastma_admin', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Keine Berechtigung.', 'sodala-stay-manager' ) ) );
		}

		$id = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
		if ( empty( $id ) ) {
			wp_send_json_error( array( 'message' => __( 'Ungültige Vorlagen-ID.', 'sodala-stay-manager' ) ) );
		}

		$ok = Sodastma_Email::delete_custom_type( $id );
		if ( ! $ok ) {
			wp_send_json_error( array( 'message' => __( 'Vorlage konnte nicht gelöscht werden.', 'sodala-stay-manager' ) ) );
		}

		wp_send_json_success( array( 'message' => __( 'Vorlage gelöscht.', 'sodala-stay-manager' ) ) );
	}

	public static function get_action_email_preview() {
		check_ajax_referer( 'sodastma_admin', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Keine Berechtigung.', 'sodala-stay-manager' ) ) );
		}

		$res_id      = isset( $_POST['reservation_id'] ) ? absint( wp_unslash( $_POST['reservation_id'] ) ) : 0;
		$template_id = isset( $_POST['template_id'] ) ? sanitize_text_field( wp_unslash( $_POST['template_id'] ) ) : '';
		$locale      = isset( $_POST['locale'] ) ? Sodastma_I18n::validate_locale( sanitize_text_field( wp_unslash( $_POST['locale'] ) ) ) : '';

		$reservation = Sodastma_Reservation::find( $res_id );
		if ( ! $reservation ) {
			wp_send_json_error( array( 'message' => __( 'Reservierung nicht gefunden.', 'sodala-stay-manager' ) ) );
		}

		if ( empty( $locale ) ) {
			$locale = Sodastma_Email::determine_locale( $reservation );
		}

		$tpl = Sodastma_Email::get_template( $template_id );

		// Zweitsprachen-Fassung nur, wenn der Gast nicht die Website-Sprache bekommt. Betreff und
		// Body fallen hier bewusst einzeln zurück: In der Vorschau ist ein halb gepflegtes
		// Vorlagenpaar nützlicher als gar keine Zweitsprache (beim Versand gilt die strengere
		// Regel in Sodastma_Email::send(), damit keine gemischtsprachige Mail rausgeht).
		$use_secondary = ( $locale !== Sodastma_I18n::base_locale() );

		$sub  = ( $use_secondary && ! empty( $tpl['subject_en'] ) ) ? $tpl['subject_en'] : ( $tpl['subject'] ?? '' );
		$body = ( $use_secondary && ! empty( $tpl['body_en'] ) ) ? $tpl['body_en'] : ( $tpl['body'] ?? '' );

		// Format der Vorlage mitgeben: Gastdaten werden nur in HTML-Bodies escaped (siehe
		// Sodastma_Email::placeholders_are_html()).
		$context       = array(
			'locale'  => $locale,
			'is_html' => ! empty( $tpl['is_html'] ) || Sodastma_Email::looks_like_html( $body ),
		);
		$sub_context   = array_merge( $context, array( 'is_subject' => true ) );
		$rendered_sub  = Sodastma_Email::replace_placeholders( $sub, $reservation, $sub_context );
		$rendered_sub  = trim( wp_strip_all_tags( $rendered_sub ) );
		$rendered_body = Sodastma_Email::replace_placeholders( $body, $reservation, $context );

		wp_send_json_success(
			array(
				'subject' => $rendered_sub,
				'body'    => $rendered_body,
				'is_html' => ! empty( $tpl['is_html'] ),
				'locale'  => $locale,
			)
		);
	}

	/**
	 * Liefert einen einzelnen Kalendermonat als HTML-Fragment für die Vor/Zurück-Navigation
	 * im Gäste-Kalender nach (siehe assets/js/calendar.js). $offset zählt ab dem aktuellen Monat;
	 * auf 0..36 begrenzt -- weiter als 3 Jahre im Voraus zu blättern bringt keinem Gast etwas und
	 * verhindert, dass ein Client beliebig viele Monate auf einmal anfordert.
	 */
	public static function get_calendar_month() {
		check_ajax_referer( 'sodastma_frontend', 'nonce' );
		self::switch_to_guest_locale();

		$resource_id = isset( $_POST['resource_id'] ) ? absint( wp_unslash( $_POST['resource_id'] ) ) : 0;
		$mode        = isset( $_POST['mode'] ) && 'selectable' === $_POST['mode'] ? 'selectable' : 'readonly';
		$offset      = isset( $_POST['offset'] ) ? max( 0, min( 36, absint( wp_unslash( $_POST['offset'] ) ) ) ) : 0;

		$resource = Sodastma_Resource::find( $resource_id );
		if ( ! $resource ) {
			wp_send_json_error( array( 'message' => __( 'Ressource nicht gefunden.', 'sodala-stay-manager' ) ) );
		}

		wp_send_json_success(
			array(
				'html'   => Sodastma_Shortcodes::render_calendar_month( $resource, $mode, $offset ),
				'offset' => $offset,
			)
		);
	}

	public static function format_price( $amount ) {
		$decimals  = (int) get_option( 'sodastma_decimal_places', 2 );
		$dec_point = get_option( 'sodastma_decimal_separator', ',' );
		$thousands = get_option( 'sodastma_thousand_separator', '.' );
		$symbol    = get_option( 'sodastma_currency_symbol', '€' );
		$position  = get_option( 'sodastma_currency_position', 'after' );
		$has_space = '0' !== get_option( 'sodastma_currency_space', '1' );

		$is_negative   = (float) $amount < 0;
		$abs_amount    = abs( (float) $amount );
		$formatted_num = number_format( $abs_amount, $decimals, $dec_point, $thousands );
		$space         = $has_space ? ' ' : '';
		$sign          = $is_negative ? '−' : '';

		if ( 'before' === $position ) {
			return $sign . $symbol . $space . $formatted_num;
		}
		return $sign . $formatted_num . $space . $symbol;
	}

	public static function email_preview() {
		check_ajax_referer( 'sodastma_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Keine Berechtigung.', 'sodala-stay-manager' ) ) );
		}

		$type    = isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : Sodastma_Email::TYPE_GUEST_NEW_RESERVATION;
		$subject = isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '';
		$body    = isset( $_POST['body'] ) ? wp_kses_post( wp_unslash( $_POST['body'] ) ) : '';
		$locale  = isset( $_POST['locale'] ) ? Sodastma_I18n::validate_locale( sanitize_text_field( wp_unslash( $_POST['locale'] ) ), Sodastma_I18n::base_locale() ) : Sodastma_I18n::base_locale();
		$is_html = ! empty( $_POST['is_html'] );

		$res_id = isset( $_POST['reservation_id'] ) ? absint( wp_unslash( $_POST['reservation_id'] ) ) : 0;
		if ( $res_id > 0 ) {
			$res = Sodastma_Reservation::find( $res_id );
			if ( $res ) {
				$context = array(
					'locale'       => $locale,
					'adminmessage' => sanitize_textarea_field( wp_unslash( $_POST['adminmessage'] ?? '' ) ),
					'is_html'      => $is_html || Sodastma_Email::looks_like_html( $body ),
				);
				$sub_context      = array_merge( $context, array( 'is_subject' => true ) );
				$rendered_subject = Sodastma_Email::replace_placeholders( $subject, $res, $sub_context );
				$rendered_subject = trim( wp_strip_all_tags( $rendered_subject ) );
				$rendered_body    = Sodastma_Email::replace_placeholders( $body, $res, $context );
				wp_send_json_success(
					array(
						'subject' => $rendered_subject,
						'body'    => $rendered_body,
						'is_html' => $is_html,
						'locale'  => $locale,
					)
				);
			}
		}

		$preview = Sodastma_Email::render_preview( $type, $subject, $body, $locale, $is_html );
		wp_send_json_success( $preview );
	}

	public static function email_validate() {
		check_ajax_referer( 'sodastma_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Keine Berechtigung.', 'sodala-stay-manager' ) ) );
		}

		$subject = isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '';
		$body    = isset( $_POST['body'] ) ? wp_kses_post( wp_unslash( $_POST['body'] ) ) : '';
		$is_html = ! empty( $_POST['is_html'] );

		$validation = Sodastma_Email::validate_template( $subject, $body, $is_html );
		wp_send_json_success( $validation );
	}

	public static function toggle_starred() {
		check_ajax_referer( 'sodastma_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Keine Berechtigung.', 'sodala-stay-manager' ) ), 403 );
		}

		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		if ( $id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Ungültige Reservierungs-ID.', 'sodala-stay-manager' ) ), 400 );
		}

		$user_id = get_current_user_id();
		$starred = (array) get_user_meta( $user_id, 'sodastma_starred_reservations', true );
		$starred = array_filter( array_map( 'intval', $starred ) );

		if ( in_array( $id, $starred, true ) ) {
			$starred    = array_values( array_diff( $starred, array( $id ) ) );
			$is_starred = false;
		} else {
			$starred[]  = $id;
			$is_starred = true;
		}

		update_user_meta( $user_id, 'sodastma_starred_reservations', $starred );

		global $wpdb;
		$table = Sodastma_Reservation::table();
		$count = 0;
		if ( ! empty( $starred ) ) {
			$placeholders = implode( ', ', array_fill( 0, count( $starred ), '%d' ) );
			$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE id IN ($placeholders) AND status != %s", array_merge( $starred, array( 'cancelled' ) ) ) );
		}

		wp_send_json_success(
			array(
				'is_starred' => $is_starred,
				'count'      => $count,
				'id'         => $id,
			)
		);
	}
}
