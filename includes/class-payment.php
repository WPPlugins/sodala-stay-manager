<?php
/**
 * Zahlungseingänge je Reservierung -- für die Kleinunternehmergrenze (§19 UStG, 25.000 €/
 * Kalenderjahr) und die quartalsweise Umsatzsteuervoranmeldung zählt der tatsächliche
 * Geldeingang, nicht das Leistungs-/Rechnungsdatum (siehe Projekthandbuch.md, Entscheidungslog
 * 2026-10-31 "Zahlungseingang/Statistik-Modul"). `sodastma_reservations.paid_amount` bleibt ein
 * reiner Cache -- Summe aus dieser Tabelle, siehe recalculate_reservation_total().
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sodastma_Payment {

	const METHOD_BANK_TRANSFER = 'bank_transfer';
	const METHOD_CASH          = 'cash';
	const METHOD_ONLINE        = 'online';
	const METHOD_FEE           = 'fee';
	const METHOD_OTHER         = 'other';
	const METHOD_NOT_RECEIVED  = 'not_received';
	const METHOD_VIRTUAL       = 'not_received'; // Abwärtskompatibles Alias für METHOD_NOT_RECEIVED.

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'sodastma_payments';
	}

	public static function allowed_methods() {
		return array( self::METHOD_BANK_TRANSFER, self::METHOD_CASH, self::METHOD_ONLINE, self::METHOD_FEE, self::METHOD_OTHER, self::METHOD_NOT_RECEIVED, 'virtual' );
	}

	public static function method_labels() {
		return array(
			self::METHOD_BANK_TRANSFER => __( 'Überweisung', 'sodala-stay-manager' ),
			self::METHOD_CASH          => __( 'Bar', 'sodala-stay-manager' ),
			self::METHOD_ONLINE        => __( 'Online-Zahlung', 'sodala-stay-manager' ),
			self::METHOD_FEE           => __( 'Gebühr', 'sodala-stay-manager' ),
			self::METHOD_OTHER         => __( 'Sonstiges', 'sodala-stay-manager' ),
			self::METHOD_NOT_RECEIVED  => __( '(nicht erhalten)', 'sodala-stay-manager' ),
		);
	}

	public static function find( $id ) {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) );
	}

	public static function for_reservation( $reservation_id ) {
		global $wpdb;
		$table = self::table();
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE reservation_id = %d ORDER BY received_at IS NULL, received_at ASC, id ASC", $reservation_id )
		);
	}

	/**
	 * Legt eine Zahlung an. Friert die Steuersatz-Aufschlüsselung einmalig ein (siehe
	 * tax_breakdown_snapshot()) -- eine spätere Reservierungs-/Rechnungsänderung darf eine bereits
	 * erfasste Zahlung nicht rückwirkend umverteilen, gleiche Begründung wie beim bestehenden
	 * calculation_mode-Snapshot auf sodastma_invoice_items (Entscheidungslog 2026-10-25).
	 */
	public static function create( $data ) {
		global $wpdb;
		$now = current_time( 'mysql' );

		$fields = self::prepare_fields( $data );
		$fields['created_at'] = $now;
		$fields['updated_at'] = $now;

		if ( ! empty( $fields['includes_pass_through'] ) ) {
			self::clear_other_pass_through_flags( (int) $fields['reservation_id'], 0 );
		}

		$wpdb->insert( self::table(), $fields );
		$id = $wpdb->insert_id;

		self::recalculate_reservation_total( (int) $fields['reservation_id'] );

		return $id;
	}

	public static function update( $id, $data ) {
		global $wpdb;
		$existing = self::find( $id );
		if ( ! $existing ) {
			return false;
		}

		$fields = self::prepare_fields( $data, $existing );
		$fields['updated_at'] = current_time( 'mysql' );

		if ( ! empty( $fields['includes_pass_through'] ) ) {
			self::clear_other_pass_through_flags( (int) $fields['reservation_id'], $id );
		}

		$wpdb->update( self::table(), $fields, array( 'id' => $id ) );

		self::recalculate_reservation_total( (int) $fields['reservation_id'] );
		if ( (int) $existing->reservation_id !== (int) $fields['reservation_id'] ) {
			self::recalculate_reservation_total( (int) $existing->reservation_id );
		}

		return true;
	}

	public static function delete( $id ) {
		global $wpdb;
		$existing = self::find( $id );
		if ( ! $existing ) {
			return false;
		}

		$result = $wpdb->delete( self::table(), array( 'id' => $id ) );
		self::recalculate_reservation_total( (int) $existing->reservation_id );

		return (bool) $result;
	}

	/**
	 * Entfernt alle Zahlungen für die angegebene Rechnung von dieser Rechnung, OHNE die Zahlung
	 * selbst zu löschen -- genutzt beim Löschen einer Rechnung, damit keine Zahlung auf eine nicht
	 * mehr existierende invoice_id zeigt.
	 */
	public static function unlink_invoice( $invoice_id ) {
		global $wpdb;
		$wpdb->update( self::table(), array( 'invoice_id' => null ), array( 'invoice_id' => $invoice_id ) );
	}

	public static function delete_all_for_reservation( $reservation_id ) {
		global $wpdb;
		return $wpdb->delete( self::table(), array( 'reservation_id' => $reservation_id ) );
	}

	/**
	 * Einzige Schreibstelle für reservations.paid_amount -- eine atomare UPDATE-Subquery statt
	 * SELECT-dann-UPDATE, damit kein Zwischenzustand entstehen kann.
	 */
	public static function recalculate_reservation_total( $reservation_id ) {
		global $wpdb;
		$reservation_id = (int) $reservation_id;
		$res_table      = Sodastma_Reservation::table();
		$pay_table      = self::table();
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$res_table}
				SET paid_amount = COALESCE( ( SELECT SUM(amount) FROM {$pay_table} WHERE reservation_id = %d ), 0 )
				WHERE id = %d",
				$reservation_id,
				$reservation_id
			)
		);
	}

	/**
	 * Ermittelt die Positionsliste und die Bezugsgröße für die Aufteilung einer Zahlung: die
	 * Rechnungsposten + deren total_amount bei Zuordnung zu einer konkreten Rechnung, sonst die
	 * eigenen Preiszeilen + total_price der Reservierung. Von tax_breakdown_snapshot() und
	 * pass_through_total_for() genutzt, damit beide garantiert dieselbe Grundlage verwenden.
	 */
	private static function resolve_base_items( $reservation_id, $invoice_id ) {
		// Sodastma_Invoice existiert nur mit aktivem Sodala Stay Manager Pro -- ein invoice_id aus der
		// Zeit vor einer Addon-Deaktivierung fällt dann auf die reservierungseigenen Preiszeilen
		// zurück, identisch zum "keine Rechnung vorhanden"-Fall (siehe Projekthandbuch.md,
		// Entscheidungslog "SSM Core/Addon-Split", Schritt 5).
		if ( $invoice_id && class_exists( 'Sodastma_Invoice' ) ) {
			$invoice = Sodastma_Invoice::find( $invoice_id );
			$items   = $invoice ? Sodastma_Invoice::items( $invoice_id ) : array();
			$base    = $invoice ? (float) $invoice->total_amount : 0.0;
		} else {
			$items = Sodastma_Reservation::price_items( $reservation_id );
			$reservation = Sodastma_Reservation::find( $reservation_id );
			$base        = $reservation ? (float) $reservation->total_price : 0.0;
		}
		return array( $items, $base );
	}

	/**
	 * Prüft, ob eine Preisposition ein durchlaufender Posten (z. B. Kurtaxe) ist.
	 * Prüft primär das Flag `is_pass_through`, greift bei Alt- oder Importdaten
	 * auf die verknüpfte Preisregel oder den Positionsnamen ("Kurtaxe") zurück.
	 *
	 * @param object|array $item
	 * @return bool
	 */
	public static function is_pass_through_item( $item ) {
		if ( is_array( $item ) ) {
			if ( ! empty( $item['is_pass_through'] ) ) {
				return true;
			}
			if ( ! empty( $item['rule_id'] ) ) {
				$rule = Sodastma_Rate_Rule::find( (int) $item['rule_id'] );
				if ( $rule && ! empty( $rule->is_pass_through ) ) {
					return true;
				}
			}
			return false !== stripos( $item['label'] ?? '', 'kurtaxe' );
		}
		if ( is_object( $item ) ) {
			if ( ! empty( $item->is_pass_through ) ) {
				return true;
			}
			if ( ! empty( $item->rule_id ) ) {
				$rule = Sodastma_Rate_Rule::find( (int) $item->rule_id );
				if ( $rule && ! empty( $rule->is_pass_through ) ) {
					return true;
				}
			}
			return false !== stripos( $item->label ?? '', 'kurtaxe' );
		}
		return false;
	}

	/**
	 * Summe der durchlaufenden Posten (is_pass_through, z. B. Kurtaxe) aus demselben Item-Set, das
	 * tax_breakdown_snapshot() auch für die eigentliche Aufteilung verwendet -- für die
	 * Validierung im save_payment-Handler (Betrag muss diese Summe decken, bevor
	 * includes_pass_through gesetzt werden darf) und für die Sichtbarkeits-Prüfung der Checkbox
	 * im Zahlungsformular.
	 */
	public static function pass_through_total_for( $reservation_id, $invoice_id = null ) {
		list( $items, ) = self::resolve_base_items( $reservation_id, $invoice_id );
		$total = 0.0;
		foreach ( $items as $item ) {
			if ( self::is_pass_through_item( $item ) ) {
				$total += (float) $item->amount;
			}
		}
		return round( $total, 2 );
	}

	/**
	 * Ob für diese Reservierung bereits eine Zahlung mit includes_pass_through=1 existiert. Durch
	 * die Mutex-Garantie in clear_other_pass_through_flags() ist das Alles-oder-Nichts: existiert
	 * eine solche Zahlung, ist der volle pass_through_total_for()-Betrag bereits eingesammelt, nie
	 * nur ein Teil davon -- ein reiner Existenz-Check reicht daher für revenue_breakdown_for().
	 */
	private static function has_pass_through_payment( $reservation_id ) {
		global $wpdb;
		$table = self::table();
		$like = '%' . $wpdb->esc_like( '"pass_through"' ) . '%';
		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$table} WHERE reservation_id = %d AND (includes_pass_through = 1 OR tax_breakdown LIKE %s) LIMIT 1",
				$reservation_id,
				$like
			)
		);
	}

	/**
	 * Summe aller virtuellen (nicht erhaltenen) Zahlungen einer Reservierung (z. B. No-Show / Ausfall).
	 * Diese Zahlungen gleichen den offenen Saldo ab, mindern aber den effektiven Umsatz.
	 */
	public static function virtual_amount_for( $reservation_id ) {
		global $wpdb;
		$table = self::table();
		return (float) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(amount), 0) FROM {$table} WHERE reservation_id = %d AND method IN (%s, 'virtual')",
				$reservation_id,
				self::METHOD_NOT_RECEIVED
			)
		);
	}

	/**
	 * Teilt eine Reservierung in ihren Umsatz-Anteil (Gesamtpreis ohne Kurtaxe) auf: bereits
	 * bezahlt vs. noch offen. Grundlage für die Einkommensprognose und den 10-Monats-Chart der
	 * Statistik-Seite (admin/views/statistics.php). Funktioniert unabhängig davon, ob für die
	 * Reservierung überhaupt schon eine Zahlung existiert.
	 *
	 * $reservation braucht nur ->id, ->total_price, ->paid_amount (z. B. eine Zeile aus
	 * Sodastma_Reservation::for_arrival_range()).
	 *
	 * @return array{revenue_total: float, paid: float, outstanding: float}
	 */
	public static function revenue_breakdown_for( $reservation ) {
		$pass_through = self::pass_through_total_for( (int) $reservation->id );
		// Verhindert doppelten Kurtaxe-Abzug: wurde die Kurtaxe bereits über eine eigens dafür
		// markierte Zahlung eingesammelt, steckt sie nicht mehr im offenen Restbetrag.
		$collected_pt = self::has_pass_through_payment( (int) $reservation->id ) ? $pass_through : 0.0;
		$virtual_amt  = self::virtual_amount_for( (int) $reservation->id );

		$revenue_total    = max( 0.0, (float) $reservation->total_price - $pass_through - $virtual_amt );
		$non_virtual_paid = max( 0.0, (float) $reservation->paid_amount - $virtual_amt );
		$paid_revenue     = max( 0.0, min( $non_virtual_paid - $collected_pt, $revenue_total ) );

		return array(
			'revenue_total' => round( $revenue_total, 2 ),
			'paid'          => round( $paid_revenue, 2 ),
			'outstanding'   => round( $revenue_total - $paid_revenue, 2 ),
		);
	}

	/**
	 * "Voraussichtliche Einnahmen": Summe des offenen Umsatz-Saldos (ohne Kurtaxe) über alle
	 * Reservierungen mit Anreise im angegebenen Kalenderjahr -- unabhängig davon, ob die Anreise
	 * schon stattgefunden hat oder noch bevorsteht (siehe Projekthandbuch.md Entscheidungslog).
	 */
	public static function forecast_total_for_year( $year ) {
		$total = 0.0;
		foreach ( Sodastma_Reservation::for_arrival_range( "{$year}-01-01", "{$year}-12-31" ) as $reservation ) {
			if ( (float) $reservation->paid_amount >= (float) $reservation->total_price ) {
				continue; // Komplett bezahlt -- traegt 0 bei, siehe revenue_breakdown_for().
			}
			$total += self::revenue_breakdown_for( $reservation )['outstanding'];
		}
		return round( $total, 2 );
	}

	/**
	 * "Umsatz" fuer die Dashboard-Statistikkarte: echter Tages-Umsatz statt Anreise-Zuordnung --
	 * eine Buchung, die den Monat ueberschreitet, wird anteilig nach Naechten auf beide Monate
	 * aufgeteilt (siehe Projekthandbuch.md Entscheidungslog). Pro Reservierung: Gesamt-Umsatz
	 * (ohne Kurtaxe, aus revenue_breakdown_for()) gleichmaessig auf alle Naechte des Aufenthalts
	 * verteilt, davon nur der im Monat liegende Anteil gezaehlt.
	 */
	public static function accrual_revenue_for_month( $year, $month ) {
		$month_start = sprintf( '%04d-%02d-01', $year, $month );
		$month_end   = gmdate( 'Y-m-d', strtotime( "{$month_start} +1 month -1 day" ) );
		$total       = 0.0;

		foreach ( Sodastma_Reservation::for_stay_overlap( $month_start, $month_end ) as $reservation ) {
			$arrival   = strtotime( substr( $reservation->arrival, 0, 10 ) );
			$departure = strtotime( substr( $reservation->departure, 0, 10 ) );
			$nights    = max( 1, (int) round( ( $departure - $arrival ) / DAY_IN_SECONDS ) );

			$overlap_start = max( $arrival, strtotime( $month_start ) );
			$overlap_end   = min( $departure, strtotime( $month_end ) + DAY_IN_SECONDS );
			$nights_in_month = max( 0, (int) round( ( $overlap_end - $overlap_start ) / DAY_IN_SECONDS ) );

			$revenue_total = self::revenue_breakdown_for( $reservation )['revenue_total'];
			$total        += ( $revenue_total / $nights ) * $nights_in_month;
		}

		return round( $total, 2 );
	}

	/**
	 * "Reservierung Umsatz": Summe des Umsatzes (ohne Kurtaxe) aller Reservierungen, deren
	 * Reserviert-Datum (created_at) in den Bereich faellt -- unabhaengig vom Anreisedatum.
	 */
	public static function revenue_for_created_range( $range_start, $range_end ) {
		$total = 0.0;
		foreach ( Sodastma_Reservation::for_created_range( $range_start, $range_end ) as $reservation ) {
			$total += self::revenue_breakdown_for( $reservation )['revenue_total'];
		}
		return round( $total, 2 );
	}

	/**
	 * "Auszahlungen (nur offene)": Summe der noch offenen Gast-Zahlungen (inkl. Kurtaxe/
	 * durchlaufender Posten -- der tatsaechlich zu erwartende Ueberweisungsbetrag) fuer
	 * Reservierungen mit Anreise im angegebenen Bereich.
	 */
	public static function open_revenue_for_arrival_range( $range_start, $range_end ) {
		$total = 0.0;
		foreach ( Sodastma_Reservation::for_arrival_range( $range_start, $range_end ) as $reservation ) {
			// Bewusst der rohe Brutto-Offen-Betrag (inkl. Kurtaxe/durchlaufender Posten), nicht
			// revenue_breakdown_for()['outstanding'] -- das ist der tatsächlich vom Gast noch zu
			// überweisende Betrag und deckt sich damit mit der Preis-/Bezahlt-Anzeige der
			// Reservierungsliste (siehe Sodastma_Reservation::payment_display_info()).
			$total += max( 0.0, (float) $reservation->total_price - (float) $reservation->paid_amount );
		}
		return round( $total, 2 );
	}

	/**
	 * "Naechste Faelligkeit": genau EIN Betrag, nicht summiert. Prioritaet 1 -- die zeitlich
	 * naechste Restzahlung einer Reservierung mit Anreise in den naechsten 7 Tagen. Prioritaet 2
	 * (nur falls nichts gefunden) -- die juengste offene Anzahlung einer in den letzten 7 Tagen
	 * neu angelegten Reservierung (Anzahlungs-Prozentsatz wie im Rechnungsmodul, siehe
	 * Sodastma_Invoice::sodastma_invoice_deposit_percentage).
	 *
	 * @return array{amount: float, type: string, reservation_id: int, date: string}|null
	 */
	public static function next_due_amount() {
		$today     = current_time( 'Y-m-d' );
		$in_7_days = gmdate( 'Y-m-d', strtotime( "{$today} +7 days" ) );

		foreach ( Sodastma_Reservation::for_arrival_range( $today, $in_7_days ) as $reservation ) {
			// Brutto-Offen-Betrag (inkl. Kurtaxe) -- das ist der tatsächlich zu erwartende
			// Überweisungsbetrag, siehe open_revenue_for_arrival_range().
			$outstanding = max( 0.0, (float) $reservation->total_price - (float) $reservation->paid_amount );
			if ( $outstanding > 0 ) {
				return array(
					'amount'         => $outstanding,
					'type'           => 'balance',
					'reservation_id' => (int) $reservation->id,
					'date'           => substr( $reservation->arrival, 0, 10 ),
				);
			}
		}

		$deposit_percentage = (int) get_option( 'sodastma_invoice_deposit_percentage', 20 );
		if ( $deposit_percentage > 0 ) {
			$last_7_days = gmdate( 'Y-m-d', strtotime( "{$today} -7 days" ) );

			foreach ( Sodastma_Reservation::for_created_range( $last_7_days, $today, 'DESC' ) as $reservation ) {
				// Anzahlung ist nur vor Reiseantritt fällig -- wenn der Gast bereits
				// angereist oder abgereist ist, kann keine Anzahlung mehr fällig sein.
				$arrival_date = ! empty( $reservation->arrival ) ? substr( $reservation->arrival, 0, 10 ) : '';
				if ( '' !== $arrival_date && $arrival_date <= $today ) {
					continue;
				}
				$departure_date = ! empty( $reservation->departure ) ? substr( $reservation->departure, 0, 10 ) : '';
				if ( '' !== $departure_date && $departure_date <= $today ) {
					continue;
				}

				// Wenn bereits vollständig bezahlt, ist nichts mehr fällig.
				if ( (float) $reservation->paid_amount >= (float) $reservation->total_price - 0.005 ) {
					continue;
				}

				$deposit_due = round( (float) $reservation->total_price * $deposit_percentage / 100, 2 );
				$open        = max( 0.0, $deposit_due - (float) $reservation->paid_amount );
				if ( $open > 0.005 ) {
					return array(
						'amount'         => $open,
						'type'           => 'deposit',
						'reservation_id' => (int) $reservation->id,
						'date'           => substr( $reservation->created_at, 0, 10 ),
					);
				}
			}
		}

		return null;
	}

	/**
	 * Höchstens eine Zahlung pro Reservierung darf includes_pass_through tragen (siehe
	 * tax_breakdown_snapshot()) -- sonst würde die Kurtaxe doppelt als "eingesammelt" gezählt.
	 * $exclude_id=0 bei create() (die neue Zeile existiert noch nicht, es gibt also nichts, das
	 * fälschlich mit sich selbst verglichen würde).
	 */
	private static function clear_other_pass_through_flags( $reservation_id, $exclude_id ) {
		global $wpdb;
		$table = self::table();
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET includes_pass_through = 0 WHERE reservation_id = %d AND id != %d",
				$reservation_id,
				$exclude_id
			)
		);
	}

	private static function prepare_fields( $data, $existing = null ) {
		$reservation_id = array_key_exists( 'reservation_id', $data ) ? (int) $data['reservation_id'] : (int) $existing->reservation_id;
		$method         = in_array( $data['method'] ?? '', self::allowed_methods(), true ) ? $data['method'] : ( $existing->method ?? self::METHOD_BANK_TRANSFER );
		$invoice_id     = array_key_exists( 'invoice_id', $data ) && ! empty( $data['invoice_id'] ) ? (int) $data['invoice_id'] : null;
		$amount         = array_key_exists( 'amount', $data ) ? (float) $data['amount'] : (float) $existing->amount;
		$received_at    = array_key_exists( 'received_at', $data ) ? ( '' !== $data['received_at'] ? $data['received_at'] : null ) : ( $existing->received_at ?? null );
		// Wie 'estimated': immer frisch aus $data abgeleitet, nie auf $existing zurückfallen -- die
		// Checkbox ist im Formular immer vorhanden, wenn sie überhaupt relevant ist (siehe
		// reservation-detail.php), ein Fehlen im POST bedeutet also "jetzt bewusst abgewählt", nicht
		// "Feld unverändert lassen". Sonst ließe sich das Flag nie wieder von einer Zahlung entfernen.
		// Virtuelle Zahlungen / nicht erhalten enthalten niemals durchlaufende Posten (Kurtaxe).
		$includes_pass_through = ( ! in_array( $method, array( self::METHOD_NOT_RECEIVED, 'virtual' ), true ) ) && ! empty( $data['includes_pass_through'] );

		// Zahlungen mit Status nicht erhalten (z. B. No-Show) weisen keine Steuern/Netto aus
		$tax_breakdown = in_array( $method, array( self::METHOD_NOT_RECEIVED, 'virtual' ), true )
			? wp_json_encode( array() )
			: wp_json_encode( self::tax_breakdown_snapshot( $reservation_id, $invoice_id, $amount, $includes_pass_through ) );

		$fields = array(
			'reservation_id'        => $reservation_id,
			'invoice_id'            => $invoice_id,
			'amount'                => round( $amount, 2 ),
			'method'                => $method,
			'received_at'           => $received_at,
			'note'                  => array_key_exists( 'note', $data ) ? sanitize_text_field( $data['note'] ) : ( $existing->note ?? null ),
			'estimated'             => ! empty( $data['estimated'] ) ? 1 : 0,
			'includes_pass_through' => $includes_pass_through ? 1 : 0,
			'tax_breakdown'         => $tax_breakdown,
		);

		return $fields;
	}

	/**
	 * Reine Netto/Steuer-Aufteilung einer Liste von Posten (je Posten ->amount/->tax_rate),
	 * gruppiert nach tatsächlich verwendetem Steuersatz. Ursprünglich auf Sodastma_Invoice definiert
	 * (aus render_price_table_html() extrahiert, siehe Projekthandbuch.md, Entscheidungslog
	 * 2026-10-31 "Zahlungseingang/Statistik-Modul"), beim SSM Core/Addon-Split (Schritt 5) hierher
	 * verschoben: reine Mathematik ohne jeden Rechnungs-Tabellenzugriff, aber Pflicht-Baustein für
	 * tax_breakdown_snapshot() unten -- darf nicht von Sodastma_Invoice (nur mit Pro vorhanden) abhängen.
	 * Sodastma_Invoice::render_price_table_html() und Sodastma_Zugferd rufen diese Methode jetzt hier ab.
	 * `null`-Steuersatz (Kleinunternehmerregelung/tax_mode='none') und ein expliziter 0,00-%-Satz
	 * (z. B. Kurtaxe) bleiben als getrennte by_rate-Buckets unterscheidbar, auch wenn beide für die
	 * reine Rechnungsanzeige gleich behandelt werden.
	 *
	 * @return array{net_total:float,tax_total:float,gross_total:float,by_rate:array,per_item:array}
	 */
	public static function tax_breakdown_for_items( array $items, $tax_mode ) {
		$net_total = 0.0;
		$tax_total = 0.0;
		$by_rate   = array();
		$per_item  = array();

		foreach ( $items as $index => $item ) {
			$amount   = (float) $item->amount;
			$has_rate = ( null !== $item->tax_rate && '' !== $item->tax_rate );
			$rate     = $has_rate ? round( (float) $item->tax_rate, 2 ) : 0.0;

			if ( 'exclusive' === $tax_mode ) {
				// Preise exklusive Steuern: der gespeicherte Betrag ist bereits netto, die Steuer
				// kommt für die Gesamtsumme noch obendrauf.
				$net = $amount;
				$tax = round( $amount * $rate / 100, 2 );
			} else {
				// Preise inklusive Steuern (Standardfall): der gespeicherte Betrag enthält die
				// Steuer bereits, hier wird sie nur zur Anzeige herausgerechnet.
				$net = $rate > 0 ? round( $amount / ( 1 + $rate / 100 ), 2 ) : $amount;
				$tax = round( $amount - $net, 2 );
			}

			$net_total += $net;
			$tax_total += $tax;

			$bucket_key = $has_rate ? number_format( $rate, 2, '.', '' ) : 'null';
			if ( ! isset( $by_rate[ $bucket_key ] ) ) {
				$by_rate[ $bucket_key ] = array( 'net' => 0.0, 'tax' => 0.0 );
			}
			$by_rate[ $bucket_key ]['net'] += $net;
			$by_rate[ $bucket_key ]['tax'] += $tax;

			$per_item[ $index ] = array( 'net' => $net, 'tax' => $tax );
		}

		return array(
			'net_total'   => round( $net_total, 2 ),
			'tax_total'   => round( $tax_total, 2 ),
			// net+tax ist in beiden tax_mode-Varianten der korrekte Bruttobetrag: bei 'inclusive'
			// ergibt die Summe wieder den gespeicherten Betrag (Steuer wurde nur herausgerechnet),
			// bei 'exclusive' ist es der gespeicherte Nettobetrag zzgl. der obendrauf addierten Steuer.
			'gross_total' => round( $net_total + $tax_total, 2 ),
			'by_rate'     => $by_rate,
			'per_item'    => $per_item,
		);
	}

	/**
	 * Berechnet die eingefrorene Netto/Steuer-Aufschlüsselung für eine Zahlung: anteilig aus den
	 * Rechnungspositionen, wenn die Zahlung einer konkreten (ausgestellten) Rechnung zugeordnet
	 * ist, sonst anteilig aus den eigenen Preiszeilen der Reservierung. $amount <= 0 (z. B. eine
	 * Rückerstattung) oder eine Bezugsgröße von 0 ergeben einen einzelnen "null"-Steuersatz-Bucket
	 * über den vollen Betrag, statt durch Null zu teilen.
	 *
	 * Durchlaufende Posten (is_pass_through, z. B. Kurtaxe -- siehe Projekthandbuch.md,
	 * Entscheidungslog 2026-11-05) tragen nicht zum Umsatz bei: sie werden VOR der Aufteilung aus
	 * Bezugsgröße und Positionsliste herausgerechnet. $includes_pass_through markiert die eine
	 * Zahlung (Schlusszahlung), die den vollen durchlaufenden Betrag abdeckt -- sie bekommt dafür
	 * einen eigenen 'pass_through'-Bucket (kein Steuersatz, wird 1:1 durchgereicht), alle anderen
	 * Zahlungen derselben Reservierung tragen gar nichts davon.
	 */
	public static function tax_breakdown_snapshot( $reservation_id, $invoice_id, $amount, $includes_pass_through = false ) {
		$tax_mode = get_option( 'sodastma_tax_mode', 'inclusive' );
		list( $items, $base ) = self::resolve_base_items( $reservation_id, $invoice_id );

		$pass_through_total = 0.0;
		$revenue_items      = array();
		foreach ( $items as $item ) {
			if ( self::is_pass_through_item( $item ) ) {
				$pass_through_total += (float) $item->amount;
			} else {
				$revenue_items[] = $item;
			}
		}
		$revenue_base = $base - $pass_through_total;

		// min() als Absicherung gegen eine zu klein geflaggte Zahlung -- die eigentliche Prüfung
		// (Betrag deckt die Kurtaxe vollständig) läuft bereits vorher im save_payment-Handler.
		$pass_through_amount = $includes_pass_through ? min( $pass_through_total, max( 0.0, $amount ) ) : 0.0;
		$revenue_amount      = $amount - $pass_through_amount;

		if ( empty( $revenue_items ) || $revenue_base <= 0.0 ) {
			$snapshot = array( 'null' => array( 'net' => round( $revenue_amount, 2 ), 'tax' => 0.0 ) );
		} else {
			$breakdown = self::tax_breakdown_for_items( $revenue_items, $tax_mode );
			$fraction  = $revenue_amount / $revenue_base;

			$snapshot = array();
			foreach ( $breakdown['by_rate'] as $rate_key => $bucket ) {
				$snapshot[ $rate_key ] = array(
					'net' => round( $bucket['net'] * $fraction, 2 ),
					'tax' => round( $bucket['tax'] * $fraction, 2 ),
				);
			}
		}

		if ( $pass_through_amount > 0.0 ) {
			$snapshot['pass_through'] = array( 'net' => round( $pass_through_amount, 2 ), 'tax' => 0.0 );
		}

		return $snapshot;
	}

	/**
	 * Netto+Steuer-Summe (= "Brutto", Kurtaxe ausgenommen) aller erfassten Zahlungseingänge in
	 * einem beliebigen Datumsbereich -- für "Umsatz letzten/diesen Monat" auf der Statistik-Seite,
	 * die (anders als stats_for_year()) nicht an ein Kalenderjahr gebunden sein dürfen (der
	 * Vormonat von Januar liegt im Vorjahr).
	 *
	 * Dekodiert bewusst denselben eingefrorenen tax_breakdown-Snapshot wie stats_for_year() (nicht
	 * live über pass_through_total_for() neu berechnet) -- eine spätere Preisänderung an der
	 * Reservierung darf eine bereits erfasste Zahlung nicht rückwirkend anders aufteilen.
	 *
	 * LEFT JOIN statt INNER JOIN gegen sodastma_reservations (wie auch in stats_for_year()/
	 * first_payment_year()): eine verwaiste Zahlung ohne passende Reservierung -- sollte nicht
	 * vorkommen, aber zur Sicherheit -- soll nicht stillschweigend aus der Summe verschwinden,
	 * COALESCE behandelt eine fehlende Zuordnung als "nicht ausgeschlossen".
	 */
	public static function gross_total_for_range( $range_start, $range_end ) {
		global $wpdb;
		$reservations_table = Sodastma_Reservation::table();
		$pay_table          = self::table();
		$rows               = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.tax_breakdown FROM {$pay_table} p
				LEFT JOIN {$reservations_table} r ON r.id = p.reservation_id
				WHERE p.received_at IS NOT NULL AND p.received_at BETWEEN %s AND %s AND COALESCE(r.exclude_from_revenue, 0) = 0 AND p.method NOT IN (%s, 'virtual')",
				$range_start,
				$range_end,
				self::METHOD_NOT_RECEIVED
			)
		);

		$gross_total = 0.0;
		foreach ( $rows as $row ) {
			$breakdown = json_decode( (string) $row->tax_breakdown, true );
			if ( ! is_array( $breakdown ) ) {
				continue;
			}
			foreach ( $breakdown as $rate_key => $bucket ) {
				if ( 'pass_through' === $rate_key ) {
					continue;
				}
				$gross_total += (float) ( $bucket['net'] ?? 0 ) + (float) ( $bucket['tax'] ?? 0 );
			}
		}
		return round( $gross_total, 2 );
	}

	/**
	 * Erstes Kalenderjahr mit mindestens einer datierten Zahlung -- für die Start-Jahr-Grenze der
	 * Jahresübersicht-Tabelle auf der Statistik-Seite. Null, wenn noch keine einzige Zahlung mit
	 * bekanntem Datum existiert.
	 */
	public static function first_payment_year() {
		global $wpdb;
		$reservations_table = Sodastma_Reservation::table();
		$pay_table          = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names safely prefixed.
		$year = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MIN(YEAR(p.received_at)) FROM {$pay_table} p
				LEFT JOIN {$reservations_table} r ON r.id = p.reservation_id
				WHERE p.received_at IS NOT NULL AND COALESCE(r.exclude_from_revenue, 0) = 0 AND p.method NOT IN (%s, 'virtual')",
				self::METHOD_NOT_RECEIVED
			)
		);
		return null !== $year ? (int) $year : null;
	}

	/**
	 * Aggregiert alle Zahlungen eines Kalenderjahres für das Statistik-Modul: Quartal ×
	 * Steuersatz (Netto/Steuer), Zahlungsart-Summen und Alt-Zahlungen mit geschätztem Datum, die
	 * ins Jahr fallen. Reine PHP-Aggregation über die eingefrorenen tax_breakdown-Snapshots --
	 * bei diesem Datenvolumen unnötig, das in SQL/JSON-Funktionen nachzubilden. Schließt als Umsatz
	 * ausgeschlossene Reservierungen aus (exclude_from_revenue) -- betrifft net_total/gross_total/
	 * quarters/by_method/estimated_rows/unknown_date_total gleichermaßen, da alle aus derselben
	 * gefilterten Zeilenmenge gebildet werden. Nicht erhaltene Zahlungen (METHOD_NOT_RECEIVED) werden ebenfalls
	 * ausgeschlossen, da sie nicht als erhaltener Umsatz zählen.
	 */
	public static function stats_for_year( $year ) {
		global $wpdb;
		$table               = self::table();
		$reservations_table  = Sodastma_Reservation::table();
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.* FROM {$table} p
				LEFT JOIN {$reservations_table} r ON r.id = p.reservation_id
				WHERE p.received_at IS NOT NULL AND YEAR(p.received_at) = %d AND COALESCE(r.exclude_from_revenue, 0) = 0 AND p.method NOT IN (%s, 'virtual')
				ORDER BY p.received_at ASC",
				$year,
				self::METHOD_NOT_RECEIVED
			)
		);

		$quarters = array(
			1 => array( 'net' => 0.0, 'tax' => 0.0, 'pass_through' => 0.0, 'by_rate' => array() ),
			2 => array( 'net' => 0.0, 'tax' => 0.0, 'pass_through' => 0.0, 'by_rate' => array() ),
			3 => array( 'net' => 0.0, 'tax' => 0.0, 'pass_through' => 0.0, 'by_rate' => array() ),
			4 => array( 'net' => 0.0, 'tax' => 0.0, 'pass_through' => 0.0, 'by_rate' => array() ),
		);
		$by_method   = array();
		$net_total   = 0.0;
		$gross_total = 0.0;
		$pass_through_total = 0.0;
		$estimated_rows = array();

		foreach ( $rows as $row ) {
			$quarter   = (int) ceil( ( (int) gmdate( 'n', strtotime( $row->received_at ) ) ) / 3 );
			$breakdown = json_decode( (string) $row->tax_breakdown, true );
			if ( ! is_array( $breakdown ) ) {
				$breakdown = array();
			}

			foreach ( $breakdown as $rate_key => $bucket ) {
				$net = (float) ( $bucket['net'] ?? 0 );
				$tax = (float) ( $bucket['tax'] ?? 0 );

				// Durchlaufende Posten (Kurtaxe) zählen nicht zum Umsatz/zur Kleinunternehmergrenze --
				// eigener Bucket, getrennt von quarters/net_total/gross_total aufsummiert (zusätzlich
				// auch pro Quartal, für die "Umlaufende Einnahmen"-Spalte der Quartalsaufstellung).
				if ( 'pass_through' === $rate_key ) {
					$pass_through_total += $net;
					$quarters[ $quarter ]['pass_through'] += $net;
					continue;
				}

				$quarters[ $quarter ]['net'] += $net;
				$quarters[ $quarter ]['tax'] += $tax;
				if ( ! isset( $quarters[ $quarter ]['by_rate'][ $rate_key ] ) ) {
					$quarters[ $quarter ]['by_rate'][ $rate_key ] = array( 'net' => 0.0, 'tax' => 0.0 );
				}
				$quarters[ $quarter ]['by_rate'][ $rate_key ]['net'] += $net;
				$quarters[ $quarter ]['by_rate'][ $rate_key ]['tax'] += $tax;

				$net_total   += $net;
				$gross_total += $net + $tax;
			}

			$by_method[ $row->method ] = ( $by_method[ $row->method ] ?? 0.0 ) + (float) $row->amount;

			if ( ! empty( $row->estimated ) ) {
				$estimated_rows[] = $row;
			}
		}

		$unknown_date_total = (float) $wpdb->get_var(
			"SELECT COALESCE(SUM(p.amount),0) FROM {$table} p
			LEFT JOIN {$reservations_table} r ON r.id = p.reservation_id
			WHERE p.received_at IS NULL AND COALESCE(r.exclude_from_revenue, 0) = 0"
		);

		return array(
			'net_total'          => round( $net_total, 2 ),
			'gross_total'        => round( $gross_total, 2 ),
			'pass_through_total' => round( $pass_through_total, 2 ),
			'quarters'           => $quarters,
			'by_method'          => $by_method,
			'estimated_rows'     => $estimated_rows,
			'unknown_date_total' => round( $unknown_date_total, 2 ),
		);
	}
}
