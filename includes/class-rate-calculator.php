<?php
/**
 * Preisberechnung für eine Buchungsanfrage: Grundpreis + Kinderpreis + Preisregeln
 * (sodastma_rate_rules vom Typ "price"). Verfügbarkeitssperren und Anforderungen
 * (Typ "unavail"/"req") werden an anderer Stelle durchgesetzt, siehe
 * Sodastma_Reservation::booked_units_by_day() und Sodastma_Ajax::validate_dates().
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sodastma_Rate_Calculator {

	/**
	 * @return array{nights:int, base_price:float, total_price:float, items:array}
	 */
	public static function calculate( $resource, $arrival, $departure, $adults, $children, $email = '', $exclude_id = 0 ) {
		// Naechte zaehlen ausschliesslich Kalendertage -- Ankunfts-/Abreisezeit (siehe
		// sodastma_show_arrival_time/sodastma_show_departure_time) duerfen den Preis nicht
		// verfaelschen, z. B. Ankunft 15 Uhr bis Abreise 11 Uhr waere sonst eine Nacht zu wenig.
		$arrival_date   = new DateTime( substr( $arrival, 0, 10 ) );
		$departure_date = new DateTime( substr( $departure, 0, 10 ) );
		$nights         = max( 0, $departure_date->diff( $arrival_date )->days );

		$items = array();
		$total = 0.0;

		if ( 0 === $nights ) {
			return array(
				'nights'      => 0,
				'base_price'  => 0,
				'total_price' => 0,
				'items'       => array(),
			);
		}

		$tax_mode       = get_option( 'sodastma_tax_mode', 'inclusive' );
		$small_business = '1' === get_option( 'sodastma_small_business', '0' );
		$taxes_enabled  = ! $small_business && 'none' !== $tax_mode;
		$default_vat    = (float) get_option( 'sodastma_vat_rate', '7' );

		$base_tax_rate = null;
		if ( $taxes_enabled ) {
			$base_tax_rate = ( isset( $resource->tax_rate ) && '' !== $resource->tax_rate && null !== $resource->tax_rate )
				? (float) $resource->tax_rate
				: $default_vat;
		}

		$rules = Sodastma_Rate_Rule::all_for_resource( $resource->id, Sodastma_Rate_Rule::TYPE_PRICE );

		// Alle Nächte des Aufenthalts erfassen (Anreise bis vor Abreise)
		$night_dates = array();
		for ( $i = 0; $i < $nights; $i++ ) {
			$c = clone $arrival_date;
			$c->modify( "+{$i} days" );
			$night_dates[] = $c->format( 'Y-m-d' );
		}

		// 1. "Grundpreis ändern"-Regeln: buchungsweite Bedingungen einmalig vorab prüfen, danach je Nacht nur noch Zeitfenster
		$applicable_replace_rules = array();
		foreach ( $rules as $rule ) {
			if ( 'replace' === $rule->effect && Sodastma_Rate_Rule::booking_condition_met( $rule, $nights, $arrival, $departure, $adults, $children, $email, $exclude_id ) ) {
				$applicable_replace_rules[] = $rule;
			}
		}

		$night_base_prices = array();
		$night_base_rules  = array();

		foreach ( $night_dates as $date_str ) {
			$effective_night_price = (float) $resource->base_price;
			$applied_rule          = null;

			foreach ( $applicable_replace_rules as $rule ) {
				if ( ! Sodastma_Rate_Rule::blocks_day( $rule, $date_str ) ) {
					continue;
				}
				$effective_night_price = (float) $rule->amount;
				$applied_rule          = $rule;
			}

			$night_base_prices[ $date_str ] = $effective_night_price;
			$night_base_rules[ $date_str ]  = $applied_rule;
		}

		// Grundpreise nach Regel und Preis gruppieren
		$base_groups = array();
		foreach ( $night_dates as $date_str ) {
			$rule  = $night_base_rules[ $date_str ];
			$price = $night_base_prices[ $date_str ];
			$key   = ( $rule ? $rule->id : 0 ) . '_' . number_format( $price, 2, '.', '' );

			if ( ! isset( $base_groups[ $key ] ) ) {
				$base_groups[ $key ] = array(
					'rule'   => $rule,
					'price'  => $price,
					'nights' => 0,
				);
			}
			$base_groups[ $key ]['nights']++;
		}

		$is_multi_base = count( $base_groups ) > 1;
		$base_subtotal = 0.0;

		foreach ( $base_groups as $grp ) {
			$grp_rule   = $grp['rule'];
			$grp_price  = $grp['price'];
			$grp_nights = $grp['nights'];
			$grp_amount = $grp_nights * $grp_price;
			$base_subtotal += $grp_amount;

			$grp_tax_rate = $base_tax_rate;
			if ( $grp_rule && $taxes_enabled && isset( $grp_rule->tax_rate ) && '' !== $grp_rule->tax_rate && null !== $grp_rule->tax_rate ) {
				$grp_tax_rate = (float) $grp_rule->tax_rate;
			}

			$nights_str = sprintf(
				/* translators: %d: Anzahl Nächte */
				_n( '%d Nacht', '%d Nächte', $grp_nights, 'sodala-stay-manager' ),
				$grp_nights
			);

			if ( $is_multi_base ) {
				if ( $grp_rule ) {
					$rule_name = Sodastma_Translation::get( 'rate_rule', $grp_rule->id, 'name', get_locale(), $grp_rule->name );
					/* translators: 1: Name der Preisregel, 2: Anzahl Nächte (z. B. '2 Nächte'), 3: Preis pro Nacht */
					$label = sprintf( __( '%1$s (%2$s à %3$s)', 'sodala-stay-manager' ), $rule_name, $nights_str, Sodastma_Ajax::format_price( $grp_price ) );
				} else {
					/* translators: 1: Anzahl Nächte (z. B. '2 Nächte'), 2: Preis pro Nacht */
					$label = sprintf( __( 'Grundpreis (%1$s à %2$s)', 'sodala-stay-manager' ), $nights_str, Sodastma_Ajax::format_price( $grp_price ) );
				}
			} else {
				if ( $grp_rule ) {
					$rule_name = Sodastma_Translation::get( 'rate_rule', $grp_rule->id, 'name', get_locale(), $grp_rule->name );
					/* translators: %s: Name der Preisregel */
					$label = sprintf( __( 'Grundpreis (%s)', 'sodala-stay-manager' ), $rule_name );
				} else {
					$label = __( 'Grundpreis', 'sodala-stay-manager' );
				}
			}

			$items[] = array(
				'label'            => $label,
				'amount'           => $grp_amount,
				'tax_rate'         => $grp_tax_rate,
				'rule_id'          => $grp_rule ? $grp_rule->id : null,
				'calculation_mode' => 'base',
				'nights'           => $grp_nights,
			);
			$total += $grp_amount;
		}

		if ( $children > 0 && (float) $resource->child_price > 0 ) {
			$children_total = $nights * $children * (float) $resource->child_price;
			$items[]        = array(
				'label'            => __( 'Kinderpreis', 'sodala-stay-manager' ),
				'amount'           => $children_total,
				'tax_rate'         => $base_tax_rate,
				'rule_id'          => null,
				// Eigener Wert statt 'base', damit Grundpreis und Kinderpreis am Rechnungsposten
				// unterscheidbar bleiben (siehe Sodastma_Invoice::resolve_item_explanation()).
				'calculation_mode' => 'child_price',
				'nights'           => $nights,
			);
			$total += $children_total;
		}

		// 2. Zuschläge und Nachlässe, in der hinterlegten Priorität (sort_order).
		foreach ( $rules as $rule ) {
			if ( 'replace' === $rule->effect ) {
				continue;
			}
			if ( ! Sodastma_Rate_Rule::validity_overlaps( $rule, $arrival, $departure ) ) {
				continue;
			}

			// "Pro weiterer Person ab der 2." (per_extra_person): fällt nur an, wenn mehr als
			// 1 Erwachsener anreist. Bei nur 1 Erwachsenen gibt es keine weiteren Personen (Zuschlag 0 €),
			// der Posten soll weder in der Preisauflistung noch auf der Rechnung erscheinen.
			if ( 'per_extra_person' === $rule->calculation_mode && (int) $adults <= 1 ) {
				continue;
			}

			$mode              = $rule->calculation_mode;
			$applicable_nights = 0;

			if ( in_array( $mode, array( 'per_night', 'per_person', 'per_extra_person' ), true ) ) {
				foreach ( $night_dates as $date_str ) {
					if ( Sodastma_Rate_Rule::applies_to_night( $rule, $date_str, $nights, $arrival, $departure, $adults, $children, $email, $exclude_id ) ) {
						$applicable_nights++;
					}
				}
				if ( 0 === $applicable_nights ) {
					continue;
				}
			} else {
				if ( ! Sodastma_Rate_Rule::condition_met( $rule, $nights, $arrival, $departure, $adults, $children, $email, $exclude_id ) ) {
					continue;
				}
				$applicable_nights = $nights;
			}

			$amount = self::rule_amount( $rule, $applicable_nights, $adults, $total );
			if ( 'discount' === $rule->effect ) {
				$amount = -abs( $amount );
			}

			$rule_tax_rate = null;
			if ( $taxes_enabled && isset( $rule->tax_rate ) && '' !== $rule->tax_rate && null !== $rule->tax_rate ) {
				$rule_tax_rate = (float) $rule->tax_rate;
			}

			$label = Sodastma_Translation::get( 'rate_rule', $rule->id, 'name', get_locale(), $rule->name );
			if ( in_array( $mode, array( 'per_night', 'per_person', 'per_extra_person' ), true ) && $applicable_nights < $nights ) {
				$nights_str = sprintf(
					/* translators: %d: Anzahl Nächte */
					_n( '%d Nacht', '%d Nächte', $applicable_nights, 'sodala-stay-manager' ),
					$applicable_nights
				);
				/* translators: 1: Name der Preisregel, 2: Anzahl Nächte (z. B. '2 Nächte') */
				$label = sprintf( __( '%1$s (%2$s)', 'sodala-stay-manager' ), $label, $nights_str );
			}

			$items[] = array(
				'label'            => $label,
				'amount'           => round( $amount, 2 ),
				'tax_rate'         => $rule_tax_rate,
				'rule_id'          => $rule->id,
				'calculation_mode' => $rule->calculation_mode,
				'nights'           => ( in_array( $mode, array( 'per_night', 'per_person', 'per_extra_person' ), true ) ) ? $applicable_nights : $nights,
				'is_pass_through'  => ! empty( $rule->is_pass_through ),
				'sort_order'       => (int) $rule->sort_order,
			);
			$total += $amount;
		}

		$effective_nightly_price = $nights > 0 ? round( $base_subtotal / $nights, 2 ) : 0.0;

		return array(
			'nights'      => $nights,
			'base_price'  => $effective_nightly_price,
			'total_price' => round( max( 0, $total ), 2 ),
			'items'       => $items,
		);
	}

	/**
	 * Fügt die per `process_submission()`/händisch gebauten Benutzerdefinierte-Felder-Posten in
	 * die Preisaufstellung ein (siehe Projekthandbuch.md, Entscheidungslog 2026-10-28 "Reihenfolge
	 * der Benutzerdefinierten Felder"). Grundpreis/Kinderpreis bleiben IMMER zuerst (wie bei der
	 * reinen Regel-Reihenfolge bereits etabliert -- u. a. verlässt sich die Gesamtpreis-Überschreibung
	 * in Sodastma_Reservation::update() auf Posten 0 = Grundpreis). Alles andere -- Regel-Posten UND
	 * Zusatzfeld-Posten -- landet in EINEM gemeinsamen Topf und wird nach `sort_order` sortiert, damit
	 * ein Zusatzfeld z. B. vor der Kurtaxe erscheinen kann statt immer zwingend ganz unten.
	 * usort() ist seit PHP 8.0 stabil: bei Gleichstand bleibt die bisherige relative Reihenfolge
	 * (Regel-Posten vor Zusatzfeld-Posten, jeweils in ihrer eigenen bisherigen Reihenfolge) erhalten.
	 */
	public static function combine_with_custom_items( $calc_items, $custom_items ) {
		$base_items = array();
		$rest       = array();
		foreach ( $calc_items as $item ) {
			if ( in_array( $item['calculation_mode'] ?? '', array( 'base', 'child_price' ), true ) ) {
				$base_items[] = $item;
			} else {
				$rest[] = $item;
			}
		}
		foreach ( $custom_items as $item ) {
			$rest[] = $item;
		}
		usort(
			$rest,
			function ( $a, $b ) {
				return ( $a['sort_order'] ?? 0 ) <=> ( $b['sort_order'] ?? 0 );
			}
		);
		return array_merge( $base_items, $rest );
	}

	private static function rule_amount( $rule, $nights, $adults, $running_total ) {
		switch ( $rule->calculation_mode ) {
			case 'per_night':
				return (float) $rule->amount * $nights;
			case 'per_person':
				return (float) $rule->amount * $adults * $nights;
			case 'per_extra_person':
				// Nur Erwachsene ÜBER dem ersten zählen -- z. B. "5€ Aufpreis je weiterer
				// Erwachsener" kombiniert mit einer separaten Kurtaxe (per_person, alle Erwachsenen).
				// Name bewusst <=20 Zeichen (calculation_mode ist VARCHAR(20), siehe class-install.php).
				return (float) $rule->amount * max( 0, $adults - 1 ) * $nights;
			case 'percentage':
				return $running_total * ( (float) $rule->amount / 100 );
			case 'fixed':
			default:
				return (float) $rule->amount;
		}
	}
}
