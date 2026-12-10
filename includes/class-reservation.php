<?php
/**
 * Datenzugriff für Reservierungen inkl. Verfügbarkeitsberechnung pro Tag.
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sodastma_Reservation {

	const STATUS_PENDING   = 'pending';
	const STATUS_APPROVED  = 'approved';
	const STATUS_REJECTED  = 'rejected';
	const STATUS_CANCELLED = 'cancelled';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'sodastma_reservations';
	}

	/**
	 * Belegte Einheiten je Kalendertag für eine Ressource im angegebenen Zeitraum.
	 * Rückgabe: [ 'Y-m-d' => Anzahl belegter Einheiten ].
	 *
	 * Nur 'pending' und 'approved' Reservierungen blockieren Verfügbarkeit --
	 * 'rejected'/'cancelled' geben den Zeitraum wieder frei.
	 */
	/**
	 * Belegte Einheiten je Kalendertag -- "nach dem vormittäglichen Checkout" (Standardfall):
	 * der Abreisetag einer Buchung zählt nicht mehr als belegt, weil die Einheit ab dem Vormittag
	 * wieder frei ist. Das ist die Zahl, die über Klickbarkeit/Status eines Tages entscheidet.
	 *
	 * Nur 'pending' und 'approved' Reservierungen blockieren Verfügbarkeit --
	 * 'rejected'/'cancelled' geben den Zeitraum wieder frei.
	 */
	public static function booked_units_by_day( $resource_id, $range_start, $range_end ) {
		return self::occupied_units_by_day( $resource_id, $range_start, $range_end, false );
	}

	/**
	 * Zählt je Tag nur die rein durch Aufenthalte ('pending'/'approved', [arrival, departure))
	 * belegten Einheiten einer Ressource -- ohne Vor-/Nachlaufpuffer, ohne Gesperrt-Regeln
	 * und ohne Lücken-Blockaden.
	 *
	 * @param int    $resource_id
	 * @param string $range_start 'Y-m-d'
	 * @param string $range_end   'Y-m-d'
	 * @return array<string, int> [ 'Y-m-d' => int ]
	 */
	public static function pure_booked_units_by_day( $resource_id, $range_start, $range_end ) {
		global $wpdb;
		$table    = self::table();
		$resource = Sodastma_Resource::find( $resource_id );
		$cap      = $resource ? max( 1, count( Sodastma_Resource::units_for( $resource_id ) ) ) : 1;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT unit_id, arrival, departure FROM {$table}
				WHERE resource_id = %d
				AND status IN ('pending','approved')
				AND arrival < %s
				AND departure > %s",
				$resource_id,
				$range_end . ' 23:59:59',
				$range_start . ' 00:00:00'
			)
		);

		$by_unit    = array();
		$unassigned = array();
		$limit_day  = gmdate( 'Y-m-d', strtotime( $range_end . ' +1 day' ) );
		foreach ( $rows as $row ) {
			$cursor = new DateTime( max( $range_start, substr( $row->arrival, 0, 10 ) ) );
			$end    = new DateTime( min( $limit_day, substr( $row->departure, 0, 10 ) ) );
			while ( $cursor < $end ) {
				$k = $cursor->format( 'Y-m-d' );
				if ( ! empty( $row->unit_id ) ) {
					$by_unit[ $k ][ (int) $row->unit_id ] = true;
				} else {
					$unassigned[ $k ] = ( $unassigned[ $k ] ?? 0 ) + 1;
				}
				$cursor->modify( '+1 day' );
			}
		}

		$counts = array();
		foreach ( array_unique( array_merge( array_keys( $by_unit ), array_keys( $unassigned ) ) ) as $k ) {
			$counts[ $k ] = min( $cap, count( $by_unit[ $k ] ?? array() ) + ( $unassigned[ $k ] ?? 0 ) );
		}
		return $counts;
	}

	/**
	 * Wie booked_units_by_day(), aber "vor dem Checkout": der Abreisetag einer Buchung zählt hier
	 * noch als belegt, weil die Einheit dort bis zum Vormittag noch genutzt wird. Differenz zu
	 * booked_units_by_day() markiert einen Checkout-Übergangstag (siehe AvailabilityCalendar-Diagonalen).
	 */
	public static function booked_units_by_day_before_checkout( $resource_id, $range_start, $range_end ) {
		return self::occupied_units_by_day( $resource_id, $range_start, $range_end, true );
	}

	/**
	 * Tage, an denen Einheiten in einer Lücke liegen, die kürzer ist als der an diesem Tag
	 * geltende Mindestaufenthalt -- dort kann auf der betroffenen Einheit ohnehin niemand buchen.
	 *
	 * Berücksichtigt sowohl den allgemeinen Mindestaufenthalt der Ressource ($resource->min_nights)
	 * als auch spezifische Mindestaufenthalt-Voraussetzungsregeln (Sodastma_Rate_Rule).
	 *
	 * Arbeitet einheitenscharf: Für jede Einheit der Ressource wird geprüft, ob eine zusammenhängende
	 * freie Zeitspanne durch eine Folgebelegung abgeschnitten wird und kürzer als der an diesem Tag
	 * geltende Mindestaufenthalt ist.
	 *
	 * @param object $resource
	 * @param string $range_start 'Y-m-d'
	 * @param string $range_end   'Y-m-d'
	 * @return array<string, int> [ 'Y-m-d' => int Anzahl durch kurze Lücken blockierte Einheiten ]
	 */
	/**
	 * Ermittelt für jede Einheit die Tage, die in einer nicht buchbaren kurzen Lücke liegen.
	 *
	 * @param object $resource
	 * @param string $range_start 'Y-m-d'
	 * @param string $range_end   'Y-m-d'
	 * @return array<int|string, array<string, int>> [ unit_id => [ 'Y-m-d' => min_nights ] ]
	 */
	public static function gap_filled_unit_days( $resource, $range_start, $range_end ) {
		if ( empty( $resource->block_short_gaps ) ) {
			return array();
		}

		$lookahead_days = 90;
		$lookahead_end  = ( new DateTime( $range_end ) )->modify( "+{$lookahead_days} days" )->format( 'Y-m-d' );
		$lookbehind_start = ( new DateTime( $range_start ) )->modify( "-{$lookahead_days} days" )->format( 'Y-m-d' );
		$unit_count     = max( 1, (int) $resource->unit_count );

		$units = Sodastma_Resource::units_for( $resource->id );
		if ( ! empty( $units ) ) {
			$unit_ids = array_map( function( $u ) { return (int) $u->id; }, $units );
		} else {
			$unit_ids = range( 1, $unit_count );
		}

		global $wpdb;
		$table        = self::table();
		$reservations = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, unit_id, arrival, departure FROM {$table}
				WHERE resource_id = %d
				AND status IN ('pending','approved')
				AND arrival < %s
				AND departure > %s",
				$resource->id,
				$lookahead_end . ' 23:59:59',
				$lookbehind_start . ' 00:00:00'
			)
		);

		$unavail_rules = Sodastma_Rate_Rule::all_for_resource( $resource->id, Sodastma_Rate_Rule::TYPE_UNAVAIL );

		// Belegungs-Matrix je Einheit aufbauen: [ unit_key => [ 'Y-m-d' => true ] ]
		$unit_occupied = array();
		foreach ( $unit_ids as $uid ) {
			$unit_occupied[ $uid ] = array();
		}

		$res_buffer_before = (int) ( $resource->buffer_before_days ?? 0 );
		$res_buffer_after  = (int) ( $resource->buffer_after_days ?? 0 );

		foreach ( $reservations as $row ) {
			$arr         = new DateTime( substr( $row->arrival, 0, 10 ) );
			$dep         = new DateTime( substr( $row->departure, 0, 10 ) );

			if ( $res_buffer_before > 0 ) {
				$arr->modify( "-{$res_buffer_before} days" );
			}
			if ( $res_buffer_after > 0 ) {
				$dep->modify( "+{$res_buffer_after} days" );
			}

			$target_uids = array();
			if ( ! empty( $units ) ) {
				if ( null !== $row->unit_id && in_array( (int) $row->unit_id, $unit_ids, true ) ) {
					$target_uids[] = (int) $row->unit_id;
				} else {
					$target_uids = $unit_ids;
				}
			} else {
				if ( count( $unit_ids ) === 1 ) {
					$target_uids = $unit_ids;
				} else {
					$idx         = null !== $row->unit_id ? ( (int) $row->unit_id % count( $unit_ids ) ) + 1 : null;
					$target_uids = ( $idx && in_array( $idx, $unit_ids, true ) ) ? array( $idx ) : $unit_ids;
				}
			}

			$c = clone $arr;
			while ( $c < $dep ) {
				$d_str = $c->format( 'Y-m-d' );
				foreach ( $target_uids as $tuid ) {
					$unit_occupied[ $tuid ][ $d_str ] = true;
				}
				$c->modify( '+1 day' );
			}
		}

		// Gesperrte Zeiträume blockieren Einheiten (entweder spezifische Einheit oder alle)
		if ( ! empty( $unavail_rules ) ) {
			$c     = new DateTime( $lookbehind_start );
			$limit = ( new DateTime( $lookahead_end ) )->modify( '+1 day' );
			while ( $c < $limit ) {
				$d_str = $c->format( 'Y-m-d' );
				foreach ( $unavail_rules as $rule ) {
					if ( Sodastma_Rate_Rule::blocks_day( $rule, $d_str ) ) {
						if ( ! empty( $rule->unit_id ) ) {
							$unit_occupied[ (int) $rule->unit_id ][ $d_str ] = true;
						} else {
							foreach ( $unit_ids as $tuid ) {
								$unit_occupied[ $tuid ][ $d_str ] = true;
							}
						}
					}
				}
				$c->modify( '+1 day' );
			}
		}

		// Mindestaufenthalt je Kalendertag einmalig vorab berechnen (gilt einheitenübergreifend,
		// vermeidet wiederholte DB-Abfragen je Einheit und Tag in der Schleife unten).
		$req_rules       = Sodastma_Rate_Rule::all_for_resource( $resource->id, Sodastma_Rate_Rule::TYPE_REQ );
		$required_by_day = array();
		$req_cursor      = new DateTime( $range_start );
		$req_end         = new DateTime( $range_end );
		while ( $req_cursor <= $req_end ) {
			$date_str                     = $req_cursor->format( 'Y-m-d' );
			$required_by_day[ $date_str ] = Sodastma_Rate_Rule::min_nights_required_on_day( $resource->id, $date_str, $resource, $req_rules );
			$req_cursor->modify( '+1 day' );
		}

		// Lücken je Einheit ermitteln: Eine kurze Lücke liegt vor, wenn eine freie Zeitspanne
		// zwischen zwei Belegungen liegt und ihre Gesamtlänge kürzer als der an diesem Tag
		// geltende Mindestaufenthalt ist.
		$unit_gaps = array();
		foreach ( $unit_ids as $uid ) {
			$unit_gaps[ $uid ] = array();
			$cursor            = new DateTime( $range_start );
			$end               = new DateTime( $range_end );

			while ( $cursor <= $end ) {
				$date_str = $cursor->format( 'Y-m-d' );

				if ( empty( $unit_occupied[ $uid ][ $date_str ] ) ) {
					$required = $required_by_day[ $date_str ] ?? null;

					if ( null !== $required && $required > 1 ) {
						// Vorwärts prüfen (bis zur nächsten Belegung)
						$forward_free    = 0;
						$forward_bounded = false;
						$d               = ( clone $cursor )->modify( '+1 day' );
						$limit_fwd       = ( clone $cursor )->modify( "+{$lookahead_days} days" );
						while ( $d < $limit_fwd ) {
							$d_str = $d->format( 'Y-m-d' );
							if ( ! empty( $unit_occupied[ $uid ][ $d_str ] ) ) {
								$forward_bounded = true;
								break;
							}
							++$forward_free;
							if ( $forward_free >= $required ) {
								break;
							}
							$d->modify( '+1 day' );
						}

						// Nur wenn vorwärts eine Belegung folgt und die freie Restzeit schon dort < required ist
						if ( $forward_bounded && $forward_free < $required ) {
							// Rückwärts prüfen (bis zur vorherigen Belegung)
							$backward_free    = 0;
							$backward_bounded = false;
							$d                = ( clone $cursor )->modify( '-1 day' );
							$limit_bwd        = ( clone $cursor )->modify( "-{$lookahead_days} days" );
							while ( $d > $limit_bwd ) {
								$d_str = $d->format( 'Y-m-d' );
								if ( ! empty( $unit_occupied[ $uid ][ $d_str ] ) ) {
									$backward_bounded = true;
									break;
								}
								++$backward_free;
								if ( $backward_free >= $required ) {
									break;
								}
								$d->modify( '-1 day' );
							}

							$total_span = $backward_free + 1 + $forward_free;
							if ( $backward_bounded && $total_span < $required ) {
								$unit_gaps[ $uid ][ $date_str ] = $required;
							}
						}
					}
				}

				$cursor->modify( '+1 day' );
			}
		}

		return $unit_gaps;
	}

	/**
	 * Tage, an denen Einheiten in einer Lücke liegen, die kürzer ist als der an diesem Tag
	 * geltende Mindestaufenthalt -- dort kann auf der betroffenen Einheit ohnehin niemand buchen.
	 *
	 * Berücksichtigt sowohl den allgemeinen Mindestaufenthalt der Ressource ($resource->min_nights)
	 * als auch spezifische Mindestaufenthalt-Voraussetzungsregeln (Sodastma_Rate_Rule).
	 *
	 * Arbeitet einheitenscharf: Für jede Einheit der Ressource wird geprüft, ob eine zusammenhängende
	 * freie Zeitspanne durch eine Folgebelegung abgeschnitten wird und kürzer als der an diesem Tag
	 * geltende Mindestaufenthalt ist.
	 *
	 * @param object $resource
	 * @param string $range_start 'Y-m-d'
	 * @param string $range_end   'Y-m-d'
	 * @return array<string, int> [ 'Y-m-d' => int Anzahl durch kurze Lücken blockierte Einheiten ]
	 */
	public static function gap_filled_days( $resource, $range_start, $range_end ) {
		$unit_gaps = self::gap_filled_unit_days( $resource, $range_start, $range_end );
		$filled    = array();
		foreach ( $unit_gaps as $uid => $days ) {
			foreach ( $days as $date_str => $req ) {
				$filled[ $date_str ] = ( $filled[ $date_str ] ?? 0 ) + 1;
			}
		}
		return $filled;
	}

	/**
	 * Liefert zusammenhängende Lücken-Bereiche für die Dashboard-Timeline.
	 *
	 * @param object $resource
	 * @param string $range_start 'Y-m-d'
	 * @param string $range_end   'Y-m-d'
	 * @return array<int, array{from: string, to: string, unit_id: int|null, min_nights: int}>
	 */
	public static function gap_ranges_for_timeline( $resource, $range_start, $range_end ) {
		$unit_gaps = self::gap_filled_unit_days( $resource, $range_start, $range_end );
		if ( empty( $unit_gaps ) ) {
			return array();
		}

		$units          = Sodastma_Resource::units_for( $resource->id );
		$has_real_units = ! empty( $units );
		$ranges         = array();

		foreach ( $unit_gaps as $uid => $days ) {
			if ( empty( $days ) ) {
				continue;
			}
			$cursor     = new DateTime( $range_start );
			$end        = new DateTime( $range_end );
			$span_start = null;
			$prev_day   = null;
			$min_nights = 0;

			while ( $cursor <= $end ) {
				$day    = $cursor->format( 'Y-m-d' );
				$is_gap = isset( $days[ $day ] );

				if ( $is_gap && null === $span_start ) {
					$span_start = $day;
					$min_nights = $days[ $day ];
				} elseif ( ! $is_gap && null !== $span_start ) {
					// Lücke schließt den Anreisetag der Folgebelegung mit ein, da dort bis zum
					// Check-in (15 Uhr) ebenfalls keine Buchung mehr möglich ist (siehe Nutzeranforderung).
					$ranges[] = array(
						'from'       => $span_start,
						'to'         => $day,
						'unit_id'    => $has_real_units ? (int) $uid : null,
						'min_nights' => $min_nights,
					);
					$span_start = null;
				}
				$prev_day = $day;
				$cursor->modify( '+1 day' );
			}

			if ( null !== $span_start ) {
				$ranges[] = array(
					'from'       => $span_start,
					'to'         => $prev_day,
					'unit_id'    => $has_real_units ? (int) $uid : null,
					'min_nights' => $min_nights,
				);
			}
		}

		// Bei Ressourcen ohne explizite Untereinheiten (z. B. unit_count > 1, aber keine Einheiten-Definition)
		// werden Lücken mehrerer virtueller Einheiten mit unit_id = null zurückgegeben.
		// Um doppeltes Zeichnen und optisches Abdunkeln in der einzigen Timeline-Zeile zu vermeiden,
		// deduplizieren wir die Bereiche nach [unit_id, from, to].
		$deduped = array();
		$seen    = array();
		foreach ( $ranges as $r ) {
			$key = ( null === $r['unit_id'] ? 'all' : (string) $r['unit_id'] ) . '|' . $r['from'] . '|' . $r['to'];
			if ( ! isset( $seen[ $key ] ) ) {
				$seen[ $key ] = true;
				$deduped[]    = $r;
			}
		}

		return $deduped;
	}

	private static function occupied_units_by_day( $resource_id, $range_start, $range_end, $include_departure_day ) {
		global $wpdb;
		$table = self::table();

		$resource      = Sodastma_Resource::find( $resource_id );
		$buffer_before = (int) ( $resource->buffer_before_days ?? 0 );
		$buffer_after  = (int) ( $resource->buffer_after_days ?? 0 );

		// Lookahead / Lookbehind für SQL-Abfrage um Pufferzeiten erweitern:
		$query_start = ( new DateTime( $range_start ) )->modify( "-{$buffer_after} days" )->format( 'Y-m-d' );
		$query_end   = ( new DateTime( $range_end ) )->modify( "+{$buffer_before} days" )->format( 'Y-m-d' );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, unit_id, arrival, departure FROM {$table}
				WHERE resource_id = %d
				AND status IN ('pending','approved')
				AND arrival < %s
				AND departure > %s",
				$resource_id,
				$query_end . ' 23:59:59',
				$query_start . ' 00:00:00'
			)
		);

		$counts                 = array();
		$occupied_units_by_day = array();
		$unassigned_by_day     = array();

		foreach ( $rows as $row ) {
			$arrival_date   = new DateTime( substr( $row->arrival, 0, 10 ) );
			$departure_date = new DateTime( substr( $row->departure, 0, 10 ) );

			// Vorlauf- und Nachlauf-Puffer einrechnen:
			if ( $buffer_before > 0 ) {
				$arrival_date->modify( "-{$buffer_before} days" );
			}
			if ( $buffer_after > 0 ) {
				$departure_date->modify( "+{$buffer_after} days" );
			}

			if ( $include_departure_day ) {
				// Vormittags-Zählung (vor Check-out / vor Check-in):
				// Der Anreisetag ist am Vormittag noch NICHT durch diese Buchung belegt (Gast checkt
				// erst nachmittags ein). Tage dazwischen und der Abreisetag (Gast checkt erst vormittags aus)
				// sind vormittags belegt.
				$cursor = ( clone $arrival_date )->modify( '+1 day' );
				$end    = ( clone $departure_date )->modify( '+1 day' );
			} else {
				// Nachmittags-/Nacht-Zählung (ab Check-in / nach Check-out):
				// Der Anreisetag ist ab nachmittags belegt. Der Abreisetag ist ab nachmittags frei.
				$cursor = clone $arrival_date;
				$end    = clone $departure_date;
			}

			while ( $cursor < $end ) {
				$key = $cursor->format( 'Y-m-d' );
				if ( ! empty( $row->unit_id ) ) {
					$occupied_units_by_day[ $key ][ (int) $row->unit_id ] = true;
				} else {
					$unassigned_by_day[ $key ] = ( $unassigned_by_day[ $key ] ?? 0 ) + 1;
				}
				$cursor->modify( '+1 day' );
			}
		}

		// Gesperrte Zeiträume (Regeltyp "unavail"): blockieren entweder eine bestimmte Einheit
		// (unit_id) oder alle Einheiten der Ressource. Dedupliziert gegen bestehende Buchungen
		// auf derselben Einheit (gleicher Tag zieht nicht doppelt ab).
		// Tag für Tag statt über einen zusammenhängenden Bereich geprüft (Sodastma_Rate_Rule::
		// blocks_day()), weil ein "Wiederkehrender Zeitplan" (z. B. "jedes Jahr Weihnachten")
		// keinen durchgehenden Zeitraum ergibt -- siehe Projekthandbuch.md Entscheidungslog.
		$unavail_rules   = Sodastma_Rate_Rule::all_for_resource( $resource_id, Sodastma_Rate_Rule::TYPE_UNAVAIL );
		$day_all_blocked = array();

		if ( $unavail_rules ) {
			$cursor = new DateTime( $range_start );
			$end    = ( new DateTime( $range_end ) )->modify( '+1 day' );
			while ( $cursor < $end ) {
				$day = $cursor->format( 'Y-m-d' );
				foreach ( $unavail_rules as $rule ) {
					if ( Sodastma_Rate_Rule::blocks_day( $rule, $day ) ) {
						if ( ! empty( $rule->unit_id ) ) {
							$occupied_units_by_day[ $day ][ (int) $rule->unit_id ] = true;
						} else {
							$day_all_blocked[ $day ] = true;
							break;
						}
					}
				}
				$cursor->modify( '+1 day' );
			}
		}

		$all_days  = array_unique( array_merge( array_keys( $occupied_units_by_day ), array_keys( $unassigned_by_day ), array_keys( $day_all_blocked ) ) );
		$max_units = (int) ( $resource->unit_count ?? 1 );

		foreach ( $all_days as $day ) {
			if ( ! empty( $day_all_blocked[ $day ] ) ) {
				$counts[ $day ] = $max_units;
			} else {
				$occupied_count = count( $occupied_units_by_day[ $day ] ?? array() );
				$unassigned     = $unassigned_by_day[ $day ] ?? 0;
				$counts[ $day ]  = min( $max_units, $occupied_count + $unassigned );
			}
		}

		return $counts;
	}

	/**
	 * Entfernt alle Reservierungen (inkl. Preiszeilen) einer Ressource -- genutzt zum
	 * reproduzierbaren Zurücksetzen der Demo-Daten vor Testläufen, siehe docker/wp-init/seed.php.
	 */
	public static function delete_all_for_resource( $resource_id ) {
		global $wpdb;
		$table       = self::table();
		$items_table = $wpdb->prefix . 'sodastma_reservation_price_items';

		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE resource_id = %d", $resource_id ) );
		foreach ( $ids as $id ) {
			$wpdb->delete( $items_table, array( 'reservation_id' => $id ) );
			Sodastma_Payment::delete_all_for_reservation( $id );
		}
		$wpdb->delete( $table, array( 'resource_id' => $resource_id ) );
	}

	/**
	 * Löscht eine Reservierung vollständig und endgültig aus der Datenbank,
	 * inklusive aller verknüpften Preiszeilen, benutzerdefinierten Feldwerte,
	 * Gutschein-Zuordnungen und Rechnungen.
	 *
	 * @param int $id
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;
		$id = (int) $id;
		if ( $id <= 0 ) {
			return false;
		}

		$wpdb->delete( $wpdb->prefix . 'sodastma_reservation_price_items', array( 'reservation_id' => $id ) );
		$wpdb->delete( $wpdb->prefix . 'sodastma_reservation_custom_values', array( 'reservation_id' => $id ) );
		$wpdb->delete( $wpdb->prefix . 'sodastma_reservation_coupons', array( 'reservation_id' => $id ) );
		// sodastma_invoices existiert nur mit aktivem Sodala Stay Manager Pro (siehe Projekthandbuch.md,
		// Entscheidungslog "SSM Core/Addon-Split", Schritt 5) -- die Tabelle ohne Addon
		// anzusprechen würde einen DB-Fehler auslösen, da Sodastma_Pro_Install sie nie angelegt hat.
		if ( class_exists( 'Sodastma_Invoice' ) ) {
			$wpdb->delete( $wpdb->prefix . 'sodastma_invoices', array( 'reservation_id' => $id ) );
		}
		Sodastma_Payment::delete_all_for_reservation( $id );

		return (bool) $wpdb->delete( self::table(), array( 'id' => $id ) );
	}

	/**
	 * Löscht alle entfernten (Status 'cancelled') Reservierungen endgültig aus der Datenbank.
	 *
	 * @return int Anzahl gelöschter Reservierungen.
	 */
	public static function delete_all_cancelled() {
		global $wpdb;
		$table = self::table();
		$ids   = $wpdb->get_col( "SELECT id FROM {$table} WHERE status = 'cancelled'" );

		$count = 0;
		if ( ! empty( $ids ) ) {
			foreach ( $ids as $id ) {
				if ( self::delete( (int) $id ) ) {
					$count++;
				}
			}
		}

		return $count;
	}

	/**
	 * Sucht eine freie Einheit für den Zeitraum. Hat die Ressource keine benannten
	 * Einheiten (unit_count = 1 ohne Zeilen in sodastma_resource_units), wird die
	 * Ressource als Ganzes gebucht (unit_id bleibt null).
	 *
	 * @return int|null|false Einheiten-ID, null für "ganze Ressource", false wenn keine Einheit frei ist.
	 */
	public static function assign_unit( $resource_id, $arrival, $departure ) {
		global $wpdb;
		$units = Sodastma_Resource::units_for( $resource_id );

		if ( empty( $units ) ) {
			return null;
		}

		$resource      = Sodastma_Resource::find( $resource_id );
		$buffer_before = (int) ( $resource->buffer_before_days ?? 0 );
		$buffer_after  = (int) ( $resource->buffer_after_days ?? 0 );

		// Pufferzeiten erweitern das Konfliktfenster:
		// Wenn neue Buchung anreist, darf sie nicht in die Nachlaufzeit einer vorigen Buchung fallen (arrival < departure + buffer_after)
		// und nicht so spät enden, dass ihre Nachlaufzeit in eine spätere Buchung ragt (departure + buffer_after > arrival_next).
		// Mathematisch kollidiert eine neue Buchung [arr, dep] mit einer bestehenden Buchung [b_arr, b_dep], wenn:
		// max(arr, b_arr - buffer_after) < min(dep, b_dep + buffer_before) bzw.
		// b_arr - buffer_after < dep  UND  b_dep + buffer_before > arr.
		$chk_arrival   = ( new DateTime( $arrival ) )->modify( "-{$buffer_after} days" )->format( 'Y-m-d H:i:s' );
		$chk_departure = ( new DateTime( $departure ) )->modify( "+{$buffer_before} days" )->format( 'Y-m-d H:i:s' );

		$table    = self::table();
		$occupied = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT unit_id FROM {$table}
				WHERE resource_id = %d
				AND unit_id IS NOT NULL
				AND status IN ('pending','approved')
				AND arrival < %s
				AND departure > %s",
				$resource_id,
				$chk_departure,
				$chk_arrival
			)
		);
		$occupied = array_map( 'intval', $occupied );

		// Auch durch Unavail-Regeln gesperrte Einheiten ausschließen
		$unavail_rules = Sodastma_Rate_Rule::all_for_resource( $resource_id, Sodastma_Rate_Rule::TYPE_UNAVAIL );
		if ( ! empty( $unavail_rules ) ) {
			$cursor = new DateTime( substr( $arrival, 0, 10 ) );
			$dep    = new DateTime( substr( $departure, 0, 10 ) );
			while ( $cursor < $dep ) {
				$day = $cursor->format( 'Y-m-d' );
				foreach ( $unavail_rules as $rule ) {
					if ( Sodastma_Rate_Rule::blocks_day( $rule, $day ) ) {
						if ( ! empty( $rule->unit_id ) ) {
							$occupied[] = (int) $rule->unit_id;
						} else {
							foreach ( $units as $u ) {
								$occupied[] = (int) $u->id;
							}
						}
					}
				}
				$cursor->modify( '+1 day' );
			}
			$occupied = array_unique( $occupied );
		}

		foreach ( $units as $unit ) {
			if ( ! in_array( (int) $unit->id, $occupied, true ) ) {
				return (int) $unit->id;
			}
		}

		return false;
	}

	/**
	 * Prüft, ob eine bestimmte Einheit im Zeitraum frei ist.
	 *
	 * @param int $resource_id
	 * @param int $unit_id
	 * @param string $arrival
	 * @param string $departure
	 * @return bool True wenn frei.
	 */
	public static function is_unit_available( $resource_id, $unit_id, $arrival, $departure ) {
		global $wpdb;
		$table         = self::table();
		$resource      = Sodastma_Resource::find( $resource_id );
		$buffer_before = (int) ( $resource->buffer_before_days ?? 0 );
		$buffer_after  = (int) ( $resource->buffer_after_days ?? 0 );

		$chk_arrival   = ( new DateTime( $arrival ) )->modify( "-{$buffer_after} days" )->format( 'Y-m-d H:i:s' );
		$chk_departure = ( new DateTime( $departure ) )->modify( "+{$buffer_before} days" )->format( 'Y-m-d H:i:s' );

		$occupied = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table}
				WHERE resource_id = %d
				AND unit_id = %d
				AND status IN ('pending','approved')
				AND arrival < %s
				AND departure > %s",
				$resource_id,
				$unit_id,
				$chk_departure,
				$chk_arrival
			)
		);
		if ( (int) $occupied > 0 ) {
			return false;
		}

		// Prüfe Unavail-Regeln für diese Einheit oder die gesamte Ressource
		$unavail_rules = Sodastma_Rate_Rule::all_for_resource( $resource_id, Sodastma_Rate_Rule::TYPE_UNAVAIL );
		if ( ! empty( $unavail_rules ) ) {
			$cursor = new DateTime( substr( $arrival, 0, 10 ) );
			$dep    = new DateTime( substr( $departure, 0, 10 ) );
			while ( $cursor < $dep ) {
				$day = $cursor->format( 'Y-m-d' );
				foreach ( $unavail_rules as $rule ) {
					if ( empty( $rule->unit_id ) || (int) $rule->unit_id === (int) $unit_id ) {
						if ( Sodastma_Rate_Rule::blocks_day( $rule, $day ) ) {
							return false;
						}
					}
				}
				$cursor->modify( '+1 day' );
			}
		}

		return true;
	}

	/**
	 * Ermittelt alle im Zeitraum [range_start, range_end] (inklusive 'Y-m-d') für eine einzelne
	 * Einheit blockierten Tage in einer einzigen Datenbankabfrage (+ Unavail-Regeln einmalig)
	 * statt einer Abfrage je Tag.
	 *
	 * @param object $resource
	 * @param int    $unit_id
	 * @param string $range_start 'Y-m-d'
	 * @param string $range_end   'Y-m-d'
	 * @return string[] Liste der blockierten 'Y-m-d'-Tage.
	 */
	public static function blocked_days_for_unit( $resource, $unit_id, $range_start, $range_end ) {
		global $wpdb;
		$table = self::table();

		$start_dt = new DateTime( substr( $range_start, 0, 10 ) . ' 00:00:00' );
		$end_dt   = new DateTime( substr( $range_end, 0, 10 ) . ' 00:00:00' );
		if ( $end_dt < $start_dt ) {
			return array();
		}

		$buffer_before = (int) ( $resource->buffer_before_days ?? 0 );
		$buffer_after  = (int) ( $resource->buffer_after_days ?? 0 );

		$query_start = ( clone $start_dt )->modify( "-{$buffer_after} days" )->format( 'Y-m-d H:i:s' );
		$query_end   = ( clone $end_dt )->modify( '+1 day' )->modify( "+{$buffer_before} days" )->format( 'Y-m-d H:i:s' );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT arrival, departure FROM {$table}
				WHERE resource_id = %d
				AND unit_id = %d
				AND status IN ('pending','approved')
				AND arrival < %s
				AND departure > %s",
				(int) $resource->id,
				(int) $unit_id,
				$query_end,
				$query_start
			)
		);

		$unavail_rules = array_filter(
			Sodastma_Rate_Rule::all_for_resource( $resource->id, Sodastma_Rate_Rule::TYPE_UNAVAIL ),
			function ( $rule ) use ( $unit_id ) {
				return empty( $rule->unit_id ) || (int) $rule->unit_id === (int) $unit_id;
			}
		);

		$blocked = array();
		$cursor  = clone $start_dt;
		while ( $cursor <= $end_dt ) {
			$day_key       = $cursor->format( 'Y-m-d' );
			$chk_arrival   = ( clone $cursor )->modify( "-{$buffer_after} days" )->format( 'Y-m-d H:i:s' );
			$chk_departure = ( clone $cursor )->modify( '+1 day' )->modify( "+{$buffer_before} days" )->format( 'Y-m-d H:i:s' );

			$is_blocked = false;
			foreach ( $rows as $row ) {
				if ( $row->arrival < $chk_departure && $row->departure > $chk_arrival ) {
					$is_blocked = true;
					break;
				}
			}

			if ( ! $is_blocked && ! empty( $unavail_rules ) ) {
				foreach ( $unavail_rules as $rule ) {
					if ( Sodastma_Rate_Rule::blocks_day( $rule, $day_key ) ) {
						$is_blocked = true;
						break;
					}
				}
			}

			if ( $is_blocked ) {
				$blocked[] = $day_key;
			}

			$cursor->modify( '+1 day' );
		}

		return $blocked;
	}

	/**
	 * Reservierungen (inkl. Gastname/Status) je Einheit für den Zeitstrahl des Dashboards.
	 */
	public static function for_timeline( $resource_id, $range_start, $range_end ) {
		global $wpdb;
		$table = self::table();

		$resource      = Sodastma_Resource::find( $resource_id );
		$buffer_before = (int) ( $resource->buffer_before_days ?? 0 );
		$buffer_after  = (int) ( $resource->buffer_after_days ?? 0 );

		$query_start = ( new DateTime( $range_start ) )->modify( "-{$buffer_after} days" )->format( 'Y-m-d' );
		$query_end   = ( new DateTime( $range_end ) )->modify( "+{$buffer_before} days" )->format( 'Y-m-d' );

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, unit_id, status, guest_name, arrival, departure FROM {$table}
				WHERE resource_id = %d
				AND status IN ('pending','approved')
				AND arrival < %s
				AND departure > %s
				ORDER BY arrival ASC",
				$resource_id,
				$query_end . ' 23:59:59',
				$query_start . ' 00:00:00'
			)
		);
	}

	/**
	 * Belegte Nächte je Einheit, geklippt auf [range_start, range_end] -- für die Belegungsquote
	 * der Statistik-Seite. Bewusst NICHT auf occupied_units_by_day() aufgebaut: die zählt (a) den
	 * gesamten Aufenthalt jeder überlappenden Reservierung ohne Klippung auf den Bereich (eine
	 * Silvester-Buchung würde Dezember-Nächte des Vorjahres mitzählen) und (b) durch
	 * Verfügbarkeits-Regeln gesperrte Tage (Eigennutzung/Wartung) als "belegt" -- für eine
	 * Auslastungs-Kennzahl sollen nur echte Gästebuchungen zählen.
	 *
	 * $range_start/$range_end: 'Y-m-d', beide inklusive (der Abreisetag selbst zählt nicht als
	 * Nacht, wie überall sonst im Plugin).
	 *
	 * @return array<int, int> [ unit_id => Anzahl Nächte ]. Reservierungen ohne (oder mit
	 * unbekannter) unit_id fallen der ersten Einheit zu, analog
	 * admin/views/partials/booking-timeline.php.
	 */
	public static function nights_by_unit_in_range( $resource_id, $range_start, $range_end ) {
		global $wpdb;
		$table = self::table();

		$units  = Sodastma_Resource::units_for( $resource_id );
		$totals = array();
		foreach ( $units as $unit ) {
			$totals[ (int) $unit->id ] = 0;
		}
		if ( empty( $totals ) ) {
			return array(); // Ressource ohne benannte Einheiten -- nicht Teil dieses Features.
		}
		$fallback_unit_id = (int) $units[0]->id;

		$range_start_dt = new DateTime( $range_start );
		$range_end_dt   = ( new DateTime( $range_end ) )->modify( '+1 day' ); // exklusives Ende

		if ( $range_start_dt >= $range_end_dt ) {
			return $totals; // z. B. 1. Januar: "gestern" liegt vor Jahresbeginn -- 0 Naechte korrekt.
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT unit_id, arrival, departure FROM {$table}
				WHERE resource_id = %d
				AND status IN ('pending','approved')
				AND arrival < %s
				AND departure > %s",
				$resource_id,
				$range_end . ' 23:59:59',
				$range_start . ' 00:00:00'
			)
		);

		foreach ( $rows as $row ) {
			$arrival_dt   = new DateTime( substr( $row->arrival, 0, 10 ) );
			$departure_dt = new DateTime( substr( $row->departure, 0, 10 ) );

			$clip_start = $arrival_dt > $range_start_dt ? $arrival_dt : $range_start_dt;
			$clip_end   = $departure_dt < $range_end_dt ? $departure_dt : $range_end_dt;
			if ( $clip_start >= $clip_end ) {
				continue;
			}
			$nights = $clip_start->diff( $clip_end )->days;

			$unit_key = ( null !== $row->unit_id && isset( $totals[ (int) $row->unit_id ] ) ) ? (int) $row->unit_id : $fallback_unit_id;
			$totals[ $unit_key ] += $nights;
		}

		return $totals;
	}

	public static function create( $data ) {
		global $wpdb;
		$now = current_time( 'mysql' );

		$fields = array(
			'resource_id'   => (int) $data['resource_id'],
			'unit_id'       => array_key_exists( 'unit_id', $data ) && null !== $data['unit_id'] ? (int) $data['unit_id'] : null,
			'status'        => $data['status'] ?? self::STATUS_PENDING,
			'arrival'       => $data['arrival'],
			'departure'     => $data['departure'],
			'guest_name'    => sanitize_text_field( $data['guest_name'] ),
			'guest_email'   => sanitize_email( $data['guest_email'] ),
			'guest_street'  => sanitize_text_field( $data['guest_street'] ?? '' ),
			'guest_zip'     => sanitize_text_field( $data['guest_zip'] ?? '' ),
			'guest_city'    => sanitize_text_field( $data['guest_city'] ?? '' ),
			'guest_country' => sanitize_text_field( $data['guest_country'] ?? '' ),
			'notes'         => sanitize_textarea_field( $data['notes'] ?? '' ),
			'adults'        => max( 1, (int) ( $data['adults'] ?? 1 ) ),
			'children'      => max( 0, (int) ( $data['children'] ?? 0 ) ),
			'base_price'    => (float) ( $data['base_price'] ?? 0 ),
			'total_price'   => (float) ( $data['total_price'] ?? 0 ),
			'paid_amount'   => isset( $data['paid_amount'] ) ? (float) $data['paid_amount'] : 0,
			'currency'      => 'EUR',
			'source'        => $data['source'] ?? 'website',
			'sequence'      => 0,
			'exclude_from_revenue' => ! empty( $data['exclude_from_revenue'] ) ? 1 : 0,
			'created_at'    => ! empty( $data['created_at'] ) ? $data['created_at'] : $now,
			'updated_at'    => ! empty( $data['updated_at'] ) ? $data['updated_at'] : $now,
		);

		$wpdb->insert( self::table(), $fields );
		return $wpdb->insert_id;
	}

	public static function save_price_items( $reservation_id, $items ) {
		global $wpdb;
		$table = $wpdb->prefix . 'sodastma_reservation_price_items';
		$wpdb->delete( $table, array( 'reservation_id' => $reservation_id ) );
		$order = 0;
		foreach ( $items as $item ) {
			$wpdb->insert(
				$table,
				array(
					'reservation_id'   => $reservation_id,
					'item_date'        => $item['item_date'] ?? null,
					'nights'           => isset( $item['nights'] ) && null !== $item['nights'] ? (int) $item['nights'] : null,
					'label'            => $item['label'],
					'amount'           => $item['amount'],
					'tax_rate'         => ( isset( $item['tax_rate'] ) && '' !== $item['tax_rate'] && null !== $item['tax_rate'] ) ? (float) $item['tax_rate'] : null,
					'rule_id'          => $item['rule_id'] ?? null,
					'calculation_mode' => $item['calculation_mode'] ?? null,
					'is_pass_through'  => ! empty( $item['is_pass_through'] ) ? 1 : 0,
					'sort_order'       => $order++,
				)
			);
		}
	}

	public static function price_items( $reservation_id ) {
		global $wpdb;
		$table = $wpdb->prefix . 'sodastma_reservation_price_items';
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE reservation_id = %d ORDER BY sort_order ASC", $reservation_id )
		);
	}

	public static function find( $id ) {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT res.*, p.post_title AS resource_title
				FROM {$table} res
				INNER JOIN {$wpdb->prefix}sodastma_resources qr ON qr.id = res.resource_id
				INNER JOIN {$wpdb->posts} p ON p.ID = qr.post_id
				WHERE res.id = %d",
				$id
			)
		);
	}



	/**
	 * Aktualisiert Gast-/Zeitraumdaten einer bestehenden Reservierung (Admin-Bearbeitungsmodus).
	 * Preis wird anhand der aktuellen Ressourcendaten neu berechnet.
	 */
	public static function update( $id, $data ) {
		global $wpdb;

		$reservation = self::find( $id );
		if ( ! $reservation ) {
			return false;
		}
		$resource = Sodastma_Resource::find( $reservation->resource_id );
		$calc     = Sodastma_Rate_Calculator::calculate( $resource, $data['arrival'], $data['departure'], (int) $data['adults'], (int) $data['children'], $data['guest_email'] ?? '', $id );

		$total_price = (float) $calc['total_price'];
		$custom_items = array();

		if ( ! empty( $data['custom_items'] ) && is_array( $data['custom_items'] ) ) {
			foreach ( $data['custom_items'] as $c_item ) {
				$total_price   += (float) $c_item['amount'];
				$custom_items[] = array(
					'label'      => $c_item['label'],
					'amount'     => (float) $c_item['amount'],
					'rule_id'    => null,
					'sort_order' => (int) ( $c_item['sort_order'] ?? 0 ),
					'tax_rate'   => $c_item['tax_rate'] ?? null,
				);
			}
		}

		// Regel- und Zusatzfeld-Posten gemeinsam nach sort_order mischen (siehe Projekthandbuch.md,
		// Entscheidungslog 2026-10-28 "Reihenfolge der Benutzerdefinierten Felder") -- Grundpreis/
		// Kinderpreis bleiben dabei immer zuerst (items[0] = Grundpreis bleibt für die Überschreibung
		// unten gültig).
		$items = Sodastma_Rate_Calculator::combine_with_custom_items( $calc['items'], $custom_items );

		// Manuelle Preisanpassung im Admin (Feld "Gesamtpreis"): die Differenz zur automatisch
		// berechneten Summe wird beim Grundpreis-Posten verrechnet (Sodastma_Rate_Calculator fügt
		// Grundpreis immer als items[0] ein), statt als eigene Zeile zu erscheinen -- der Gesamtpreis
		// bleibt dadurch exakt der vom Admin eingegebene Wert.
		if ( array_key_exists( 'total_price_override', $data ) && null !== $data['total_price_override'] && ! empty( $items ) ) {
			$override_total = (float) $data['total_price_override'];
			$diff           = round( $override_total - $total_price, 2 );
			if ( 0.0 !== $diff ) {
				$items[0]['amount'] = round( $items[0]['amount'] + $diff, 2 );
			}
			$total_price = $override_total;
		}

		$update_fields = array(
			'arrival'       => ( new DateTime( $data['arrival'] ) )->format( 'Y-m-d H:i:s' ),
			'departure'     => ( new DateTime( $data['departure'] ) )->format( 'Y-m-d H:i:s' ),
			'guest_name'    => sanitize_text_field( $data['guest_name'] ),
			'guest_email'   => sanitize_email( $data['guest_email'] ),
			'guest_street'  => sanitize_text_field( $data['guest_street'] ?? '' ),
			'guest_zip'     => sanitize_text_field( $data['guest_zip'] ?? '' ),
			'guest_city'    => sanitize_text_field( $data['guest_city'] ?? '' ),
			'guest_country' => sanitize_text_field( $data['guest_country'] ?? '' ),
			'notes'         => sanitize_textarea_field( $data['notes'] ?? '' ),
			'adults'        => max( 1, (int) $data['adults'] ),
			'children'      => max( 0, (int) $data['children'] ),
			'base_price'    => $calc['base_price'],
			'total_price'   => $total_price,
			// Wie bei Sodastma_Payment::prepare_fields()/includes_pass_through: die Checkbox ist im
			// Bearbeiten-Formular immer vorhanden, ein Fehlen im POST bedeutet "jetzt bewusst
			// abgewählt", nicht "unverändert lassen" -- deshalb unconditional statt hinter einem
			// isset()/!empty()-Guard wie bei den optionalen Feldern unten.
			'exclude_from_revenue' => ! empty( $data['exclude_from_revenue'] ) ? 1 : 0,
			'updated_at'    => current_time( 'mysql' ),
		);

		if ( array_key_exists( 'unit_id', $data ) ) {
			$update_fields['unit_id'] = $data['unit_id'];
		}
		if ( ! empty( $data['status'] ) ) {
			$allowed = array( self::STATUS_PENDING, self::STATUS_APPROVED, self::STATUS_REJECTED, self::STATUS_CANCELLED );
			if ( in_array( $data['status'], $allowed, true ) ) {
				$update_fields['status'] = $data['status'];
			}
		}
		$wpdb->update(
			self::table(),
			$update_fields,
			array( 'id' => $id )
		);

		self::save_price_items( $id, $items );

		do_action( 'sodastma_reservation_updated', $id, $update_fields );

		return true;
	}

	public static function update_status( $id, $status ) {
		global $wpdb;
		$allowed = array( self::STATUS_PENDING, self::STATUS_APPROVED, self::STATUS_REJECTED, self::STATUS_CANCELLED );
		if ( ! in_array( $status, $allowed, true ) ) {
			return false;
		}

		$table      = self::table();
		$old_status = (string) $wpdb->get_var(
			$wpdb->prepare( "SELECT status FROM {$table} WHERE id = %d", $id )
		);

		$result = $wpdb->update(
			self::table(),
			array(
				'status'     => $status,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $id )
		);

		if ( false !== $result ) {
			do_action( 'sodastma_reservation_status_changed', $id, $status, $old_status );
		}

		return $result;
	}

	/**
	 * Fügt einen neuen Eintrag ganz oben in das Notizfeld (`notes`) einer Reservierung ein.
	 * Bestehende Notizen bleiben darunter erhalten (getrennt durch eine Leerzeile).
	 *
	 * @param int    $id    Reservierungs-ID.
	 * @param string $entry Neuer Eintrag (z. B. "[06.12.2026 14:59] Text").
	 * @return string|false Der aktualisierte Gesamttext oder false bei Fehler.
	 */
	public static function prepend_note( $id, $entry ) {
		global $wpdb;

		$id    = absint( $id );
		$entry = trim( (string) $entry );
		if ( ! $id || '' === $entry ) {
			return false;
		}

		$table    = self::table();
		$existing = (string) $wpdb->get_var(
			$wpdb->prepare( "SELECT notes FROM {$table} WHERE id = %d", $id )
		);
		$existing = trim( $existing );
		$updated  = '' !== $existing ? $entry . "\n\n" . $existing : $entry;

		$result = $wpdb->update(
			$table,
			array(
				'notes'      => $updated,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		return false !== $result ? $updated : false;
	}

	/**
	 * WHERE-Bedingung (ohne "WHERE") für Dashboard-Liste, Zähler und Filter-Export: Status-Tab plus
	 * optionale Namens-/E-Mail-/ID-Suche. Liefert ein Template aus reinen SQL-Literalen mit
	 * %d/%s-Platzhaltern und die dazugehörigen Werte -- der Aufrufer führt genau EIN prepare() über
	 * die fertige Abfrage aus (kein Verketten bereits vorbereiteter Teilstücke).
	 *
	 * @param string $status Status-Tab (upcoming, pending, unpaid, past/old, starred, rejected, cancelled, excluded, all).
	 * @param string $search Suchbegriff (Name, E-Mail oder Buchungs-ID, optional mit führendem #).
	 * @return array{0:string,1:array} [ Template, Werte ]
	 */
	public static function status_filter_sql( $status, $search = '' ) {
		global $wpdb;
		$now = current_time( 'mysql' );

		// Jede Variante enthält mindestens einen Platzhalter, damit prepare() nie ohne Werte läuft.
		switch ( $status ) {
			case 'upcoming':
				$sql  = 'res.status = %s AND res.departure >= %s';
				$args = array( 'approved', $now );
				break;
			case 'pending':
				$sql  = 'res.status = %s';
				$args = array( 'pending' );
				break;
			case 'unpaid':
				$sql  = 'res.status NOT IN (%s, %s) AND res.total_price > 0 AND res.paid_amount < res.total_price';
				$args = array( 'cancelled', 'rejected' );
				break;
			case 'past':
			case 'old':
				$sql  = 'res.departure < %s AND res.status != %s';
				$args = array( $now, 'cancelled' );
				break;
			case 'starred':
				$starred = (array) get_user_meta( get_current_user_id(), 'sodastma_starred_reservations', true );
				$starred = array_values( array_filter( array_map( 'intval', $starred ) ) );
				if ( empty( $starred ) ) {
					// IDs beginnen bei 1: "id = 0" liefert garantiert nichts.
					$sql  = 'res.id = %d';
					$args = array( 0 );
				} else {
					$placeholders = implode( ', ', array_fill( 0, count( $starred ), '%d' ) );
					$sql          = "res.id IN ($placeholders) AND res.status != %s";
					$args         = array_merge( $starred, array( 'cancelled' ) );
				}
				break;
			case 'rejected':
				$sql  = 'res.status = %s';
				$args = array( 'rejected' );
				break;
			case 'cancelled':
				$sql  = 'res.status = %s';
				$args = array( 'cancelled' );
				break;
			case 'excluded':
				$sql  = 'res.exclude_from_revenue = 1 AND res.status != %s';
				$args = array( 'cancelled' );
				break;
			case 'all':
			default:
				$sql  = 'res.status != %s';
				$args = array( 'cancelled' );
				break;
		}

		$raw_search = trim( (string) $search );
		if ( '' !== $raw_search ) {
			$like     = '%' . $wpdb->esc_like( $raw_search ) . '%';
			$clean_id = ltrim( $raw_search, '#' );
			if ( is_numeric( $clean_id ) && (int) $clean_id > 0 ) {
				$sql   .= ' AND (res.id = %d OR res.guest_name LIKE %s OR res.guest_email LIKE %s)';
				$args[] = (int) $clean_id;
			} else {
				$sql .= ' AND (res.guest_name LIKE %s OR res.guest_email LIKE %s)';
			}
			$args[] = $like;
			$args[] = $like;
		}

		return array( $sql, $args );
	}

	/**
	 * Liste für das Dashboard, optional nach Status gefiltert mit Pagination,
	 * Sortierung (arrival / created_at) und Namensfilterung.
	 */
	public static function list_for_dashboard( $status_filter = 'upcoming', $limit = 10, $offset = 0, $orderby = 'arrival', $order = 'asc', $search = '' ) {
		global $wpdb;
		$table = self::table();

		list( $where, $args ) = self::status_filter_sql( $status_filter, $search );

		// ORDER BY: Spalte und Richtung stammen ausschließlich aus diesen festen Literalen.
		$order_desc = 'DESC' === strtoupper( (string) $order );
		if ( in_array( $orderby, array( 'created_at', 'booked_at', 'reserved' ), true ) ) {
			$order_by_sql = $order_desc ? 'res.created_at DESC, res.id DESC' : 'res.created_at ASC, res.id ASC';
		} else {
			$order_by_sql = $order_desc ? 'res.arrival DESC, res.id DESC' : 'res.arrival ASC, res.id ASC';
		}

		$args[] = max( 1, (int) $limit );
		$args[] = max( 0, (int) $offset );

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT res.*, p.post_title AS resource_title, qu.label AS unit_label, qu.color AS unit_color
				FROM {$table} res
				INNER JOIN {$wpdb->prefix}sodastma_resources qr ON qr.id = res.resource_id
				INNER JOIN {$wpdb->posts} p ON p.ID = qr.post_id
				LEFT JOIN {$wpdb->prefix}sodastma_resource_units qu ON qu.id = res.unit_id
				WHERE {$where}
				ORDER BY {$order_by_sql}
				LIMIT %d OFFSET %d",
				$args
			)
		);
	}

	/**
	 * Zählt wie `list_for_dashboard()` nur Reservierungen mit einer (noch) existierenden
	 * Ressource mit -- sonst zeigt die Tab-Zahl mehr Einträge an, als die darunter gerenderte
	 * Tabelle (die per INNER JOIN auf Ressource/Post filtert) je anzeigen könnte, siehe
	 * Projekthandbuch.md Entscheidungslog.
	 */
	public static function counts( $search = '' ) {
		global $wpdb;
		$table  = self::table();
		$counts = array();

		foreach ( array( 'upcoming', 'pending', 'unpaid', 'rejected', 'all', 'past', 'starred', 'cancelled', 'excluded' ) as $status ) {
			list( $where, $args ) = self::status_filter_sql( $status, $search );
			$counts[ $status ]    = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$table} res
					INNER JOIN {$wpdb->prefix}sodastma_resources qr ON qr.id = res.resource_id
					INNER JOIN {$wpdb->posts} p ON p.ID = qr.post_id
					WHERE {$where}",
					$args
				)
			);
		}

		return $counts;
	}

	/**
	 * Kennzahlen für die StatCards des aktuellen Kalendermonats.
	 */
	public static function stats_for_month( $year, $month ) {
		global $wpdb;
		$table      = self::table();
		$month_from = sprintf( '%04d-%02d-01 00:00:00', $year, $month );
		$month_to   = gmdate( 'Y-m-d 23:59:59', strtotime( "$month_from +1 month -1 day" ) );

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS cnt,
				        COALESCE(SUM(CASE WHEN COALESCE(exclude_from_revenue, 0) = 0 THEN total_price ELSE 0 END), 0) AS price,
				        COALESCE(SUM(CASE WHEN COALESCE(exclude_from_revenue, 0) = 0 THEN paid_amount ELSE 0 END), 0) AS paid,
				        COALESCE(SUM(adults+children), 0) AS people
				FROM {$table}
				WHERE status IN ('pending','approved')
				AND arrival BETWEEN %s AND %s",
				$month_from,
				$month_to
			)
		);

		return array(
			'count'  => (int) $row->cnt,
			'price'  => (float) $row->price,
			'paid'   => (float) $row->paid,
			'people' => (int) $row->people,
		);
	}

	/**
	 * Zeilen-Variante von stats_for_month(): gleiche status IN ('pending','approved')-Konvention,
	 * aber beliebiger Datumsbereich statt fixem Monat und rohe Zeilen statt Summe -- Grundlage für
	 * Sodastma_Payment::revenue_breakdown_for() in der Einkommensprognose/dem 10-Monats-Chart der
	 * Statistik-Seite. Schließt als Umsatz ausgeschlossene Reservierungen aus (exclude_from_revenue)
	 * -- einziger Filterpunkt für alle drei Aufrufer dieser Methode.
	 *
	 * $range_start/$range_end: 'Y-m-d'.
	 */
	public static function for_arrival_range( $range_start, $range_end ) {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, arrival, total_price, paid_amount FROM {$table}
				WHERE status IN ('pending','approved')
				AND exclude_from_revenue = 0
				AND arrival BETWEEN %s AND %s
				ORDER BY arrival ASC",
				$range_start . ' 00:00:00',
				$range_end . ' 23:59:59'
			)
		);
	}

	/**
	 * Wie for_arrival_range(), aber Filter auf Überlappung des Aufenthalts [arrival, departure)
	 * mit dem Bereich statt reiner Anreise -- Grundlage für die tagesgenaue Umsatzverteilung
	 * (Sodastma_Payment::accrual_revenue_for_month() und Statistik-Monatschart), da eine Buchung
	 * über einen Monatswechsel sonst nur in ihrem Anreise-Monat gezählt würde.
	 *
	 * $range_start/$range_end: 'Y-m-d'.
	 * $include_excluded: Wenn true, werden auch Buchungen mit exclude_from_revenue = 1 geliefert.
	 */
	public static function for_stay_overlap( $range_start, $range_end, $include_excluded = false ) {
		global $wpdb;
		$table = self::table();
		if ( $include_excluded ) {
			return $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, arrival, departure, total_price, paid_amount, exclude_from_revenue FROM {$table}
					WHERE status IN ('pending','approved')
					AND arrival < %s
					AND departure > %s
					ORDER BY arrival ASC",
					$range_end . ' 23:59:59',
					$range_start . ' 00:00:00'
				)
			);
		}
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, arrival, departure, total_price, paid_amount FROM {$table}
				WHERE status IN ('pending','approved')
				AND exclude_from_revenue = 0
				AND arrival < %s
				AND departure > %s
				ORDER BY arrival ASC",
				$range_end . ' 23:59:59',
				$range_start . ' 00:00:00'
			)
		);
	}

	/**
	 * Wie for_arrival_range(), aber Filter auf das Reserviert-Datum (created_at) statt Anreise --
	 * Grundlage für "Reservierung Umsatz" (Umsatz nach Buchungsdatum statt Aufenthaltsdatum) und
	 * die "nächste Anzahlung"-Priorität in Sodastma_Payment::next_due_amount().
	 *
	 * $range_start/$range_end: 'Y-m-d'. $order: 'ASC'|'DESC'.
	 */
	public static function for_created_range( $range_start, $range_end, $order = 'ASC' ) {
		global $wpdb;
		$table = self::table();
		$from = $range_start . ' 00:00:00';
		$to   = $range_end . ' 23:59:59';
		if ( 'DESC' === strtoupper( $order ) ) {
			return $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, created_at, arrival, departure, total_price, paid_amount FROM {$table}
					WHERE status IN ('pending','approved')
					AND exclude_from_revenue = 0
					AND created_at BETWEEN %s AND %s
					ORDER BY created_at DESC",
					$from,
					$to
				)
			);
		}
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, created_at, arrival, departure, total_price, paid_amount FROM {$table}
				WHERE status IN ('pending','approved')
				AND exclude_from_revenue = 0
				AND created_at BETWEEN %s AND %s
				ORDER BY created_at ASC",
				$from,
				$to
			)
		);
	}

	/**
	 * Andere Reservierungen derselben Gast-E-Mail-Adresse (ressourcenübergreifend, alle Status) --
	 * für die "Weitere Buchungen dieses Gastes"-Liste auf der Reservierungsdetailseite. Case-
	 * insensitiver Abgleich, da Gäste die Schreibweise ihrer E-Mail uneinheitlich eintippen.
	 */
	public static function for_guest_email( $email, $exclude_id = 0, $limit = 5 ) {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT res.*, p.post_title AS resource_title, qu.label AS unit_label, qu.color AS unit_color
				FROM {$table} res
				INNER JOIN {$wpdb->prefix}sodastma_resources qr ON qr.id = res.resource_id
				INNER JOIN {$wpdb->posts} p ON p.ID = qr.post_id
				LEFT JOIN {$wpdb->prefix}sodastma_resource_units qu ON qu.id = res.unit_id
				WHERE LOWER(res.guest_email) = LOWER(%s) AND res.id != %d
				ORDER BY res.arrival DESC
				LIMIT %d",
				$email,
				$exclude_id,
				$limit
			)
		);
	}

	/**
	 * Zählt gültige (nicht abgelehnte oder stornierte) Vorbuchungen für eine Gast-E-Mail-Adresse
	 * (ressourcenübergreifend) zur Prüfung von Stammkunden-Rabatten.
	 *
	 * @param string $email Gast-E-Mail-Adresse.
	 * @param int    $exclude_id Optionale Reservierungs-ID, die nicht mitgezählt werden soll (z. B. beim Bearbeiten).
	 * @return int Anzahl vorheriger Buchungen.
	 */
	public static function count_for_guest_email( $email, $exclude_id = 0 ) {
		if ( empty( $email ) || ! is_email( $email ) ) {
			return 0;
		}
		global $wpdb;
		$table = self::table();
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table}
				WHERE LOWER(guest_email) = LOWER(%s)
				  AND id != %d
				  AND status NOT IN (%s, %s)",
				sanitize_email( $email ),
				(int) $exclude_id,
				self::STATUS_REJECTED,
				self::STATUS_CANCELLED
			)
		);
	}

	/**
	 * Berechnet Zahlungsstatus, Prozentwert und Anzeige-Text für Preis- und Zahlungsanzeigen.
	 *
	 * Status:
	 * - 'unpaid': 0% bezahlt (rot)
	 * - 'partial': zwischen 0% und 100% bezahlt (orange)
	 * - 'paid': 100% bezahlt (grün)
	 * - 'overpaid': mehr als 100% bezahlt (violett)
	 *
	 * @param float $total_price
	 * @param float $paid_amount
	 * @return array{status: string, pct: int, open: float, sub_text: string}
	 */
	public static function payment_display_info( $total_price, $paid_amount ) {
		$total_price = (float) $total_price;
		$paid_amount = (float) $paid_amount;
		$open_amount = max( 0.0, $total_price - $paid_amount );

		if ( $total_price <= 0 ) {
			if ( $paid_amount > 0 ) {
				$status = 'overpaid';
				$pct    = 100;
			} else {
				$status = 'paid';
				$pct    = 100;
			}
		} elseif ( $paid_amount <= 0.005 ) {
			$status = 'unpaid';
			$pct    = 0;
		} elseif ( abs( $paid_amount - $total_price ) <= 0.005 ) {
			$status = 'paid';
			$pct    = 100;
		} elseif ( $paid_amount > $total_price + 0.005 ) {
			$status = 'overpaid';
			$pct    = (int) round( $paid_amount / $total_price * 100 );
		} else {
			$status = 'partial';
			$pct    = (int) round( $paid_amount / $total_price * 100 );
			if ( $pct >= 100 ) {
				$pct = 99;
			} elseif ( $pct <= 0 ) {
				$pct = 1;
			}
		}

		if ( 'partial' === $status ) {
			/* translators: 1: Prozent bezahlt, 2: Offener Betrag */
			$sub_text = sprintf( __( '%1$d %% - %2$s offen', 'sodala-stay-manager' ), $pct, Sodastma_Ajax::format_price( $open_amount ) );
		} else {
			/* translators: %d: Prozent bezahlt */
			$sub_text = sprintf( __( '%d %%', 'sodala-stay-manager' ), $pct );
		}

		return array(
			'status'   => $status,
			'pct'      => $pct,
			'open'     => $open_amount,
			'sub_text' => $sub_text,
		);
	}
}
