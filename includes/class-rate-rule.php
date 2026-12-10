<?php
/**
 * Preis-, Verfügbarkeits- und Anforderungsregeln einer Ressource.
 * Ersetzt das serialisierte `easy_res_filter`-Array des Altsystems durch echte Zeilen.
 * Muster: design-system/ssm-design-system/components/FilterRuleBuilder/README.md
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sodastma_Rate_Rule {

	const TYPE_PRICE   = 'price';
	const TYPE_UNAVAIL = 'unavail';
	const TYPE_REQ     = 'req';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'sodastma_rate_rules';
	}

	public static function all_for_resource( $resource_id, $type = null ) {
		global $wpdb;
		$table = self::table();

		if ( $type ) {
			return $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$table} WHERE resource_id = %d AND type = %s ORDER BY sort_order ASC, id ASC", $resource_id, $type )
			);
		}

		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE resource_id = %d ORDER BY sort_order ASC, id ASC", $resource_id )
		);
	}

	public static function find( $id ) {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );
	}

	/**
	 * Ob irgendeine Preisregel (über alle Ressourcen hinweg) als "Durchlaufender Posten" markiert
	 * ist -- fürs Statistik-Modul, um die Kurtaxe-Kennzahl auszublenden, solange der Betreiber
	 * gar keinen solchen Posten konfiguriert hat.
	 */
	public static function any_pass_through_exists() {
		global $wpdb;
		$table = self::table();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table} WHERE is_pass_through = %d LIMIT 1", 1 ) );
	}

	public static function save( $data, $id = 0 ) {
		global $wpdb;

		$fields = array(
			'resource_id'      => (int) $data['resource_id'],
			'unit_id'          => ! empty( $data['unit_id'] ) ? (int) $data['unit_id'] : null,
			'type'             => sanitize_text_field( $data['type'] ),
			'name'             => sanitize_text_field( $data['name'] ),
			'effect'           => sanitize_text_field( $data['effect'] ?? 'addon' ),
			'calculation_mode' => sanitize_text_field( $data['calculation_mode'] ?? 'per_night' ),
			'amount'           => (float) ( $data['amount'] ?? 0 ),
			'condition_type'   => sanitize_text_field( $data['condition_type'] ?? 'always' ),
			'condition_value'  => '' !== ( $data['condition_value'] ?? '' ) ? sanitize_text_field( $data['condition_value'] ) : null,
			'valid_from'       => ! empty( $data['valid_from'] ) ? $data['valid_from'] : null,
			'valid_to'         => ! empty( $data['valid_to'] ) ? $data['valid_to'] : null,
			'sort_order'       => (int) ( $data['sort_order'] ?? 10 ),
			'is_pass_through'  => ! empty( $data['is_pass_through'] ) ? 1 : 0,
		);

		if ( array_key_exists( 'tax_rate', $data ) ) {
			$fields['tax_rate'] = ( '' !== $data['tax_rate'] && null !== $data['tax_rate'] ) ? max( 0, (float) $data['tax_rate'] ) : null;
		}

		if ( array_key_exists( 'description', $data ) ) {
			$fields['description'] = '' !== trim( $data['description'] ) ? sanitize_textarea_field( $data['description'] ) : null;
		}

		if ( $id ) {
			$wpdb->update( self::table(), $fields, array( 'id' => $id ) );
			return $id;
		}

		$fields['created_at'] = current_time( 'mysql' );
		$wpdb->insert( self::table(), $fields );
		return $wpdb->insert_id;
	}

	public static function delete( $id ) {
		global $wpdb;
		Sodastma_Translation::delete_all_for( 'rate_rule', $id );
		return $wpdb->delete( self::table(), array( 'id' => $id ) );
	}

	public static function delete_all_for_resource( $resource_id ) {
		global $wpdb;
		return $wpdb->delete( self::table(), array( 'resource_id' => $resource_id ) );
	}

	/**
	 * "Standard" = keine Priorität, keine Gültigkeit -- rein aus den bestehenden Spalten
	 * abgeleitet (siehe class-admin.php::save_rate_rule). Ein Zeitplan in condition_value zählt
	 * NICHT als Standard, auch wenn condition_type='always' und valid_from/valid_to leer sind.
	 */
	public static function is_default_rule( $rule ) {
		if ( 'always' !== $rule->condition_type || $rule->valid_from || $rule->valid_to ) {
			return false;
		}
		$decoded = self::decode_value_and_schedule( $rule->condition_value );
		return empty( $decoded['schedule'] );
	}

	/**
	 * Prüft, ob eine Regel für einen Zeitraum grundsätzlich gilt (Gültigkeitsfenster).
	 * Die Bedingung (immer/Mindestaufenthalt/Vorlaufzeit) wird separat in rule_applies() geprüft.
	 */
	public static function validity_overlaps( $rule, $arrival, $departure ) {
		if ( $rule->valid_from && substr( $departure, 0, 10 ) < $rule->valid_from ) {
			return false;
		}
		if ( $rule->valid_to && substr( $arrival, 0, 10 ) > $rule->valid_to ) {
			return false;
		}
		return true;
	}

	/**
	 * Prüft, ob die Gültigkeit einer Regel (fester Zeitraum + optionaler Zeitplan) einen
	 * einzelnen Tag deckt -- anders als validity_overlaps()/condition_met() (die für einen ganzen
	 * Buchungszeitraum gelten) wird hier Tag für Tag geprüft, weil ein "Wiederkehrender Zeitplan"
	 * (z. B. "jedes Jahr 24.12.-06.01.") keinen zusammenhängenden Bereich ergibt. Ursprünglich für
	 * Gesperrt-Regeln gebaut, genauso aber für min_nights_required_on_day() unten wiederverwendet --
	 * die Gültigkeitsprüfung selbst ist unabhängig vom Regeltyp.
	 */
	public static function blocks_day( $rule, $date_str ) {
		if ( $rule->valid_from && $date_str < $rule->valid_from ) {
			return false;
		}
		if ( $rule->valid_to && $date_str > $rule->valid_to ) {
			return false;
		}
		$schedule = 'nights_count' === $rule->condition_type
			? ( self::decode_nights_range( $rule->condition_value )['schedule'] ?? null )
			: ( self::decode_value_and_schedule( $rule->condition_value )['schedule'] ?? null );
		if ( ! empty( $schedule ) ) {
			return self::schedule_matches( $schedule, $date_str );
		}
		return true;
	}

	/**
	 * Höchster Mindestaufenthalt (Nächte), der für eine hypothetische Anreise an diesem Tag gilt
	 * -- über alle Voraussetzungs-Regeln vom Typ "min_nights", deren Gültigkeit (Zeitraum/Zeitplan)
	 * den Tag deckt. Mehrere gleichzeitig gültige Regeln verschärfen sich gegenseitig (eine Buchung
	 * muss alle erfüllen, siehe validate_dates()), daher hier das Maximum. null = keine Regel
	 * greift an diesem Tag, also keine Mindestaufenthalts-Einschränkung.
	 * Für Sodastma_Reservation::gap_filled_days() (siehe Projekthandbuch.md Entscheidungslog).
	 * @param int        $resource_id
	 * @param string     $date_str
	 * @param object|null $resource  Optional bereits geladene Ressource (vermeidet wiederholte DB-Abfragen in Tages-Schleifen).
	 * @param array|null  $req_rules Optional bereits geladene Voraussetzungs-Regeln (Typ 'req') dieser Ressource.
	 */
	public static function min_nights_required_on_day( $resource_id, $date_str, $resource = null, $req_rules = null ) {
		if ( null === $resource ) {
			$resource = Sodastma_Resource::find( $resource_id );
		}
		if ( null === $req_rules ) {
			$req_rules = self::all_for_resource( $resource_id, self::TYPE_REQ );
		}
		$resource_min = ( $resource && ! empty( $resource->min_nights ) ) ? (int) $resource->min_nights : 1;
		$max          = ( $resource_min > 1 ) ? $resource_min : null;

		foreach ( $req_rules as $rule ) {
			if ( ! self::blocks_day( $rule, $date_str ) ) {
				continue;
			}
			$value = 0;
			if ( 'min_nights' === $rule->condition_type ) {
				$decoded = self::decode_value_and_schedule( $rule->condition_value );
				$value   = (int) ( $decoded['value'] ?? 0 );
			} elseif ( 'nights_count' === $rule->condition_type ) {
				$range = self::decode_nights_range( $rule->condition_value );
				$value = (int) ( $range['from'] ?? 0 );
			} else {
				continue;
			}
			if ( null === $max || $value > $max ) {
				$max = $value;
			}
		}
		return ( $max && $max > 1 ) ? $max : null;
	}

	/**
	 * Packt Wochentage (1=Montag...7=Sonntag) + Uhrzeitfenster für arrival_window/
	 * departure_window als JSON in condition_value -- bewusst kein eigenes Datenmodell dafür,
	 * condition_value ist bereits ein freies VARCHAR (siehe Projekthandbuch.md Entscheidungslog).
	 */
	public static function encode_window( $days, $from, $to ) {
		return wp_json_encode(
			array(
				'days' => array_values( array_unique( array_map( 'intval', (array) $days ) ) ),
				'from' => $from ?: '00:00',
				'to'   => $to ?: '23:59',
			)
		);
	}

	public static function decode_window( $condition_value ) {
		$data = json_decode( (string) $condition_value, true );
		if ( ! is_array( $data ) ) {
			return array( 'days' => array( 1, 2, 3, 4, 5, 6, 7 ), 'from' => '00:00', 'to' => '23:59' );
		}
		return array(
			'days' => array_map( 'intval', $data['days'] ?? array( 1, 2, 3, 4, 5, 6, 7 ) ),
			'from' => $data['from'] ?? '00:00',
			'to'   => $data['to'] ?? '23:59',
		);
	}

	/**
	 * Für die numerischen Bedingungen (min_nights/max_nights/min_adults/max_adults/lead_days)
	 * steckt condition_value entweder noch im alten Format (reine Zahl als String, z. B. "7" bei
	 * bestehenden Regeln wie "1-Wochen-Rabatt") oder im neuen JSON-Format {"value":N,"schedule":{...}}
	 * -- Letzteres erlaubt eine optionale Zeitplan-Einschränkung (siehe encode_schedule()), ohne
	 * eine weitere Spalte einzuführen. Beide Formate werden hier vereinheitlicht gelesen.
	 */
	public static function decode_value_and_schedule( $condition_value ) {
		$data = json_decode( (string) $condition_value, true );
		if ( is_array( $data ) ) {
			return array(
				'value'    => $data['value'] ?? null,
				'schedule' => $data['schedule'] ?? null,
			);
		}
		return array( 'value' => $condition_value, 'schedule' => null );
	}

	public static function encode_value_and_schedule( $value, $schedule ) {
		$data = array();
		if ( '' !== $value && null !== $value ) {
			$data['value'] = is_numeric( $value ) ? $value + 0 : $value;
		}
		if ( ! empty( $schedule ) ) {
			$data['schedule'] = $schedule;
		}
		return empty( $data ) ? null : wp_json_encode( $data );
	}

	public static function decode_nights_range( $condition_value ) {
		$data = json_decode( (string) $condition_value, true );
		if ( is_array( $data ) ) {
			$from = ( isset( $data['from'] ) && '' !== $data['from'] && null !== $data['from'] ) ? (int) $data['from'] : null;
			$to   = ( isset( $data['to'] ) && '' !== $data['to'] && null !== $data['to'] ) ? (int) $data['to'] : null;
			if ( null === $from && null === $to && isset( $data['value'] ) && '' !== $data['value'] ) {
				$from = (int) $data['value'];
			}
			return array(
				'from'     => $from,
				'to'       => $to,
				'schedule' => $data['schedule'] ?? null,
			);
		}
		if ( is_numeric( $condition_value ) ) {
			return array(
				'from'     => (int) $condition_value,
				'to'       => null,
				'schedule' => null,
			);
		}
		return array(
			'from'     => null,
			'to'       => null,
			'schedule' => null,
		);
	}

	public static function encode_nights_range( $from, $to, $schedule = null ) {
		$data = array();
		if ( '' !== $from && null !== $from && is_numeric( $from ) ) {
			$data['from'] = max( 0, (int) $from );
		}
		if ( '' !== $to && null !== $to && is_numeric( $to ) ) {
			$data['to'] = max( 0, (int) $to );
		}
		if ( isset( $data['from'] ) && isset( $data['to'] ) && $data['from'] > $data['to'] ) {
			$temp         = $data['from'];
			$data['from'] = $data['to'];
			$data['to']   = $temp;
		}
		if ( ! empty( $schedule ) ) {
			$data['schedule'] = $schedule;
		}
		return empty( $data ) ? null : wp_json_encode( $data );
	}

	/**
	 * Wiederkehrender Zeitplan (Monate/Wochentage/Datumsbereich ohne Jahr) -- die Alternative zu
	 * "Standard" bzw. "Fester Zeitraum" in der Gültigkeit, für alle Filter-Arten nutzbar
	 * (z. B. Hochsaison-Zuschlag im Juli/August, unabhängig vom Jahr). Jede Dimension ist
	 * optional; leer gelassene Dimensionen schränken nicht ein (gelten als "jede/r").
	 */
	public static function encode_schedule( $months, $weekdays, $date_from, $date_to ) {
		$schedule = array();
		$months   = array_values( array_unique( array_map( 'intval', (array) $months ) ) );
		$weekdays = array_values( array_unique( array_map( 'intval', (array) $weekdays ) ) );
		if ( $months ) {
			$schedule['months'] = $months;
		}
		if ( $weekdays ) {
			$schedule['weekdays'] = $weekdays;
		}
		if ( $date_from && $date_to ) {
			$schedule['date_from'] = $date_from;
			$schedule['date_to']   = $date_to;
		}
		return $schedule;
	}

	public static function schedule_matches( $schedule, $arrival ) {
		if ( empty( $schedule ) ) {
			return true;
		}
		$date = new DateTime( substr( $arrival, 0, 10 ) );

		if ( ! empty( $schedule['months'] ) && ! in_array( (int) $date->format( 'n' ), $schedule['months'], true ) ) {
			return false;
		}
		if ( ! empty( $schedule['weekdays'] ) && ! in_array( (int) $date->format( 'N' ), $schedule['weekdays'], true ) ) {
			return false;
		}
		if ( ! empty( $schedule['date_from'] ) && ! empty( $schedule['date_to'] ) ) {
			$month_day = $date->format( 'm-d' );
			$from      = $schedule['date_from'];
			$to        = $schedule['date_to'];
			if ( $from <= $to ) {
				if ( $month_day < $from || $month_day > $to ) {
					return false;
				}
			} elseif ( $month_day < $from && $month_day > $to ) {
				// Bereich umschließt den Jahreswechsel, z. B. 24.12.-06.01.
				return false;
			}
		}
		return true;
	}

	/**
	 * Prüft die buchungsweite Bedingung einer Regel (z. B. Mindestaufenthalt, Vorlaufzeit,
	 * Stammgast-Status, Personenanzahl oder Zeitfenster), unabhängig von Gültigkeitszeitraum
	 * oder Zeitplan.
	 */
	public static function booking_condition_met( $rule, $nights, $arrival, $departure = null, $adults = null, $children = 0, $email = '', $exclude_id = 0 ) {
		if ( in_array( $rule->condition_type, array( 'arrival_window', 'departure_window' ), true ) ) {
			if ( 'arrival_window' === $rule->condition_type ) {
				return self::window_matches( $rule->condition_value, $arrival );
			}
			return null !== $departure && self::window_matches( $rule->condition_value, $departure );
		}

		$decoded       = self::decode_value_and_schedule( $rule->condition_value );
		$value         = $decoded['value'];
		$total_persons = ( null !== $adults ? (int) $adults : 1 ) + (int) $children;

		switch ( $rule->condition_type ) {
			case 'repeat_guest':
				$min_prev = ! empty( $value ) ? max( 1, (int) $value ) : 1;
				$count    = Sodastma_Reservation::count_for_guest_email( $email, $exclude_id );
				return $count >= $min_prev;
			case 'nights_count':
				$range = self::decode_nights_range( $rule->condition_value );
				$from  = $range['from'];
				$to    = $range['to'];
				if ( null !== $from && $nights < $from ) {
					return false;
				}
				if ( null !== $to && $nights > $to ) {
					return false;
				}
				return true;
			case 'min_nights':
				return $nights >= (int) $value;
			case 'max_nights':
				return $nights <= (int) $value;
			case 'min_adults':
				return $total_persons >= (int) $value;
			case 'max_adults':
				return $total_persons <= (int) $value;
			case 'lead_days':
				$lead = ( new DateTime( 'today' ) )->diff( new DateTime( substr( $arrival, 0, 10 ) ) )->days;
				return $lead >= (int) $value;
			case 'always':
			default:
				return true;
		}
	}

	/**
	 * Prüft, ob eine Regel für eine einzelne Nacht eines Aufenthalts wirksam ist:
	 * 1. Die buchungsweite Bedingung muss erfüllt sein (z. B. Mindestaufenthalt der Gesamtbuchung).
	 * 2. Das Gültigkeitsfenster (valid_from/valid_to + optionaler Zeitplan) muss diese Nacht decken.
	 */
	public static function applies_to_night( $rule, $date_str, $nights, $arrival, $departure = null, $adults = null, $children = 0, $email = '', $exclude_id = 0 ) {
		if ( ! self::booking_condition_met( $rule, $nights, $arrival, $departure, $adults, $children, $email, $exclude_id ) ) {
			return false;
		}
		return self::blocks_day( $rule, $date_str );
	}

	/**
	 * Prüft die fachliche Bedingung einer Regel für den gesamten Aufenthalt.
	 * $departure/$adults/$children sind optional, weil manche Aufrufer sie (noch) nicht mitführen.
	 */
	public static function condition_met( $rule, $nights, $arrival, $departure = null, $adults = null, $children = 0, $email = '', $exclude_id = 0 ) {
		if ( ! self::booking_condition_met( $rule, $nights, $arrival, $departure, $adults, $children, $email, $exclude_id ) ) {
			return false;
		}

		// Bei Voraussetzungs-Regeln definiert der Zeitplan, WANN die Voraussetzung gilt.
		// Ob sie erfüllt ist, entscheidet booking_condition_met.
		if ( self::TYPE_REQ === $rule->type ) {
			return true;
		}

		$schedule = 'nights_count' === $rule->condition_type
			? ( self::decode_nights_range( $rule->condition_value )['schedule'] ?? null )
			: ( self::decode_value_and_schedule( $rule->condition_value )['schedule'] ?? null );
		return self::schedule_matches( $schedule, $arrival );
	}

	private static function window_matches( $condition_value, $datetime_str ) {
		$window  = self::decode_window( $condition_value );
		$date    = new DateTime( $datetime_str );
		$weekday = (int) $date->format( 'N' );
		$time    = $date->format( 'H:i' );
		if ( ! in_array( $weekday, $window['days'], true ) ) {
			return false;
		}
		return $time >= $window['from'] && $time <= $window['to'];
	}

	/**
	 * Menschenlesbarer Bedingungssatz für die FilterRuleBuilder-Liste.
	 */
	public static function condition_sentence( $rule ) {
		$parts = array();

		$weekday_names = array(
			1 => __( 'Mo', 'sodala-stay-manager' ),
			2 => __( 'Di', 'sodala-stay-manager' ),
			3 => __( 'Mi', 'sodala-stay-manager' ),
			4 => __( 'Do', 'sodala-stay-manager' ),
			5 => __( 'Fr', 'sodala-stay-manager' ),
			6 => __( 'Sa', 'sodala-stay-manager' ),
			7 => __( 'So', 'sodala-stay-manager' ),
		);

		$decoded = null;
		if ( ! in_array( $rule->condition_type, array( 'arrival_window', 'departure_window' ), true ) ) {
			$decoded = self::decode_value_and_schedule( $rule->condition_value );
		}

		switch ( $rule->condition_type ) {
			case 'repeat_guest':
				$min_prev = ! empty( $decoded['value'] ) ? max( 1, (int) $decoded['value'] ) : 1;
				if ( $min_prev > 1 ) {
					/* translators: %d: Mindestanzahl vorheriger Buchungen */
					$parts[] = sprintf( __( 'ab %d vorherigen Buchungen (gleiche E-Mail)', 'sodala-stay-manager' ), $min_prev );
				} else {
					$parts[] = __( 'bei wiederholter Buchung (gleiche E-Mail)', 'sodala-stay-manager' );
				}
				break;
			case 'nights_count':
				$range = self::decode_nights_range( $rule->condition_value );
				$from  = $range['from'];
				$to    = $range['to'];
				if ( null !== $from && null !== $to ) {
					if ( $from === $to ) {
						/* translators: %d: Exakte Nächteanzahl */
						$parts[] = sprintf( __( 'bei genau %d Nächten', 'sodala-stay-manager' ), $from );
					} else {
						/* translators: 1: Mindestanzahl Nächte, 2: Maximalanzahl Nächte */
						$parts[] = sprintf( __( 'bei %1$d bis %2$d Nächten', 'sodala-stay-manager' ), $from, $to );
					}
				} elseif ( null !== $from ) {
					/* translators: %d: Mindestanzahl Nächte */
					$parts[] = sprintf( __( 'ab %d Nächten', 'sodala-stay-manager' ), $from );
				} elseif ( null !== $to ) {
					/* translators: %d: Maximalanzahl Nächte */
					$parts[] = sprintf( __( 'bis zu %d Nächten', 'sodala-stay-manager' ), $to );
				}
				break;
			case 'min_nights':
				/* translators: %d: Mindestanzahl Nächte */
				$parts[] = sprintf( __( 'wenn der Gast %d Nächte oder länger bleibt', 'sodala-stay-manager' ), (int) $decoded['value'] );
				break;
			case 'max_nights':
				/* translators: %d: Maximalanzahl Nächte */
				$parts[] = sprintf( __( 'wenn der Gast höchstens %d Nächte bleibt', 'sodala-stay-manager' ), (int) $decoded['value'] );
				break;
			case 'min_adults':
				/* translators: %d: Mindestanzahl Erwachsene */
				$parts[] = sprintf( __( 'ab %d Erwachsenen', 'sodala-stay-manager' ), (int) $decoded['value'] );
				break;
			case 'max_adults':
				/* translators: %d: Maximalanzahl Erwachsene */
				$parts[] = sprintf( __( 'bis zu %d Erwachsenen', 'sodala-stay-manager' ), (int) $decoded['value'] );
				break;
			case 'lead_days':
				/* translators: %d: Vorlaufzeit in Tagen */
				$parts[] = sprintf( __( 'wenn die Buchung %d Tage oder mehr vor der Anreise erfolgt', 'sodala-stay-manager' ), (int) $decoded['value'] );
				break;
			case 'arrival_window':
			case 'departure_window':
				$window = self::decode_window( $rule->condition_value );
				$days   = implode(
					', ',
					array_map(
						function ( $d ) use ( $weekday_names ) {
							return $weekday_names[ $d ] ?? $d;
						},
						$window['days']
					)
				);
				$label = 'arrival_window' === $rule->condition_type
					? __( 'Anreise nur', 'sodala-stay-manager' )
					: __( 'Abreise nur', 'sodala-stay-manager' );
				$has_custom_time = ( ! empty( $window['from'] ) && '00:00' !== $window['from'] ) || ( ! empty( $window['to'] ) && '23:59' !== $window['to'] );
				if ( $has_custom_time ) {
					/* translators: 1: Anreise/Abreise nur, 2: Wochentage, 3: Startzeit, 4: Endzeit */
					$parts[] = sprintf( __( '%1$s %2$s, %3$s–%4$s Uhr', 'sodala-stay-manager' ), $label, $days, $window['from'], $window['to'] );
				} else {
					/* translators: 1: Anreise/Abreise nur, 2: Wochentage */
					$parts[] = sprintf( __( '%1$s %2$s', 'sodala-stay-manager' ), $label, $days );
				}
				break;
		}

		if ( $decoded && ! empty( $decoded['schedule'] ) ) {
			$parts[] = self::schedule_sentence( $decoded['schedule'], $weekday_names );
		}

		if ( $rule->valid_from && $rule->valid_to ) {
			/* translators: 1: Startdatum, 2: Enddatum */
			$parts[] = sprintf( __( '%1$s bis %2$s', 'sodala-stay-manager' ), date_i18n( 'd.m.Y', strtotime( $rule->valid_from ) ), date_i18n( 'd.m.Y', strtotime( $rule->valid_to ) ) );
		} elseif ( $rule->valid_from ) {
			/* translators: %s: Startdatum */
			$parts[] = sprintf( __( 'ab %s', 'sodala-stay-manager' ), date_i18n( 'd.m.Y', strtotime( $rule->valid_from ) ) );
		} elseif ( $rule->valid_to ) {
			/* translators: %s: Enddatum */
			$parts[] = sprintf( __( 'bis %s', 'sodala-stay-manager' ), date_i18n( 'd.m.Y', strtotime( $rule->valid_to ) ) );
		}

		return $parts ? implode( ', ', $parts ) : __( 'immer', 'sodala-stay-manager' );
	}

	/**
	 * Menschenlesbarer Zeitplan-Satz (Monate/Wochentage/wiederkehrender Datumsbereich) --
	 * die Alternative zu "Standard"/"Fester Zeitraum" in der Gültigkeit.
	 */
	private static function schedule_sentence( $schedule, $weekday_names ) {
		$month_names = array(
			1 => __( 'Jan', 'sodala-stay-manager' ), 2 => __( 'Feb', 'sodala-stay-manager' ), 3 => __( 'Mär', 'sodala-stay-manager' ),
			4 => __( 'Apr', 'sodala-stay-manager' ), 5 => __( 'Mai', 'sodala-stay-manager' ), 6 => __( 'Jun', 'sodala-stay-manager' ),
			7 => __( 'Jul', 'sodala-stay-manager' ), 8 => __( 'Aug', 'sodala-stay-manager' ), 9 => __( 'Sep', 'sodala-stay-manager' ),
			10 => __( 'Okt', 'sodala-stay-manager' ), 11 => __( 'Nov', 'sodala-stay-manager' ), 12 => __( 'Dez', 'sodala-stay-manager' ),
		);
		$bits = array();
		if ( ! empty( $schedule['months'] ) ) {
			$bits[] = implode(
				'/',
				array_map(
					function ( $m ) use ( $month_names ) {
						return $month_names[ $m ] ?? $m;
					},
					$schedule['months']
				)
			);
		}
		if ( ! empty( $schedule['weekdays'] ) ) {
			$bits[] = implode(
				', ',
				array_map(
					function ( $d ) use ( $weekday_names ) {
						return $weekday_names[ $d ] ?? $d;
					},
					$schedule['weekdays']
				)
			);
		}
		if ( ! empty( $schedule['date_from'] ) && ! empty( $schedule['date_to'] ) ) {
			/* translators: 1: Start (TT.MM.), 2: Ende (TT.MM.) */
			$bits[] = sprintf( __( 'jährlich %1$s–%2$s', 'sodala-stay-manager' ), $schedule['date_from'], $schedule['date_to'] );
		}
		/* translators: %s: Zeitplan-Details (Monate/Wochentage/Datumsbereich) */
		return sprintf( __( 'nach Zeitplan: %s', 'sodala-stay-manager' ), implode( ', ', $bits ) );
	}
}
