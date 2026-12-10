/**
 * Buchungsformular: übernimmt die Kalenderauswahl, holt den Live-Preis per AJAX,
 * validiert Filter- und Kapazitätsregeln in Echtzeit und sendet die Reservierung ab.
 */
(function () {
	// Mehrere Ressourcen auf einer Reservierungsseite (resource_ids-Attribut, siehe README.md
	// "Mehrere Ressourcen auf einer Reservierungsseite"): liefert die Kalenderkarte der aktuell
	// aktiven Ressource (abgeglichen über das versteckte resource_id-Feld), nicht einfach die erste
	// im DOM -- bei nur einer Ressource ist das ohnehin dieselbe Karte, also unverändertes Verhalten.
	function activeCalendarCard( container ) {
		var form     = container.querySelector( '.sodastma-booking-form' );
		var hidden   = form ? form.querySelector( 'input[name="resource_id"]' ) : null;
		var activeId = hidden ? hidden.value : '';
		return container.querySelector( '.sodastma-cal-card[data-mode="selectable"][data-resource-id="' + activeId + '"]' )
			|| container.querySelector( '.sodastma-cal-card[data-mode="selectable"]' );
	}

	/**
	 * Wechselt, für welche Ressource Formular und Preis gerade gelten -- ausgelöst durch Tab-Klick
	 * ODER automatisch durch eine Kalenderauswahl (siehe die vier ssm:*-Listener weiter unten).
	 * Ein No-op, wenn die Ressource schon aktiv ist (insbesondere: immer bei nur einer Ressource).
	 */
	function switchActiveResource( container, resourceId ) {
		resourceId = String( resourceId );
		var form   = container.querySelector( '.sodastma-booking-form' );
		var hidden = form ? form.querySelector( 'input[name="resource_id"]' ) : null;
		if ( ! hidden || hidden.value === resourceId ) {
			return;
		}
		hidden.value = resourceId;

		var cards      = Array.prototype.slice.call( container.querySelectorAll( '.sodastma-cal-card[data-mode="selectable"]' ) );
		var activeCard = cards.filter( function ( c ) { return c.dataset.resourceId === resourceId; } )[ 0 ];
		if ( activeCard && form ) {
			form.dataset.minPersons = activeCard.dataset.minPersons || '';
			form.dataset.maxPersons = activeCard.dataset.maxPersons || '';
			form.dataset.maxAdults  = activeCard.dataset.maxAdults || '';
			form.dataset.minNights  = activeCard.dataset.minNights || '';
			form.dataset.maxNights  = activeCard.dataset.maxNights || '';
		}

		Array.prototype.slice.call( container.querySelectorAll( '[data-resource-tab]' ) ).forEach( function ( tab ) {
			tab.classList.toggle( 'active', tab.dataset.resourceTab === resourceId );
		} );

		// Tabs-Layout: nur den Kalender der aktiven Ressource zeigen; side-by-side bleibt unverändert
		// vollständig sichtbar (dort ist der Tab nur eine Anzeige/ein manueller Fokus-Umschalter).
		if ( 'tabs' === container.dataset.layout ) {
			cards.forEach( function ( c ) {
				var wrap = c.closest( '.sodastma-resource-calendar' );
				if ( wrap ) {
					wrap.classList.toggle( 'is-hidden', c.dataset.resourceId !== resourceId );
				}
			} );
		}

		// Eine Auswahl in einer anderen Ressource ergibt keinen Sinn mehr, sobald wir gewechselt
		// haben (andere Verfügbarkeit/Preise/Bedingungen) -- die neu aktive Karte wird nie geleert,
		// da sie entweder noch keine Auswahl hat (manueller Tab-Klick) oder gerade erst eine gültige
		// bekommen hat (automatischer Wechsel durch Kalenderklick).
		cards.forEach( function ( c ) {
			if ( c.dataset.resourceId !== resourceId && c.sodastmaCalendar ) {
				c.sodastmaCalendar.clear();
			}
		} );
	}

	function formatDateDisplay( iso ) {
		var parts = iso.split( '-' );
		return parts[ 2 ] + '.' + parts[ 1 ] + '.' + parts[ 0 ];
	}

	// Gegenstück zu formatDateDisplay(): TT.MM.JJJJ (auch mit "/" oder "-" und ein-/zweistelligen
	// Tag-/Monatswerten) -> ISO. Gibt null bei unparsbarem Text oder einem Kalendertag zurück, den
	// es nicht gibt (z. B. 31.02.), damit der Aufrufer eine gezielte Fehlermeldung zeigen kann.
	function parseDisplayDate( text ) {
		var m = String( text ).trim().match( /^(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{4})$/ );
		if ( ! m ) {
			return null;
		}
		var day   = parseInt( m[ 1 ], 10 );
		var month = parseInt( m[ 2 ], 10 );
		var year  = parseInt( m[ 3 ], 10 );
		var d = new Date( year, month - 1, day );
		if ( d.getFullYear() !== year || d.getMonth() !== month - 1 || d.getDate() !== day ) {
			return null;
		}
		return year + '-' + String( month ).padStart( 2, '0' ) + '-' + String( day ).padStart( 2, '0' );
	}

	function formatPrice( amount ) {
		var cfg = ( window.SodastmaFrontend && window.SodastmaFrontend.currency ) ? window.SodastmaFrontend.currency : null;
		var val = parseFloat( amount ) || 0;
		if ( ! cfg ) {
			return val.toLocaleString( 'de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 } ) + ' €';
		}
		var isNegative = val < 0;
		var absVal = Math.abs( val );
		var parts = absVal.toFixed( cfg.decimals ).split( '.' );
		parts[0] = parts[0].replace( /\B(?=(\d{3})+(?!\d))/g, cfg.thousands );
		var numStr = parts.join( cfg.decimal );
		var sp = cfg.space ? ' ' : '';
		var sign = isNegative ? '−' : '';
		return sign + ( ( cfg.position === 'before' ) ? ( cfg.symbol + sp + numStr ) : ( numStr + sp + cfg.symbol ) );
	}

	function escapeHtml( text ) {
		var div = document.createElement( 'div' );
		div.textContent = String( text );
		return div.innerHTML;
	}

	// Preisaufschlüsselung (Grundpreis, Kurtaxe, Zuschläge, Rabatte, ...) -- rendert dieselben
	// Posten wahlweise inline ([price]) oder im "Details"-Overlay ([price details="0"]), beide
	// Varianten teilen sich den Container [data-field="price-breakdown"].
	function renderPriceBreakdown( container, items ) {
		var target = container.querySelector( '[data-field="price-breakdown"]' );
		if ( ! target ) {
			return;
		}
		if ( ! items || ! items.length ) {
			target.innerHTML = '';
			return;
		}
		var rows  = '';
		var total = 0;
		items.forEach( function ( item ) {
			var amt = parseFloat( item.amount ) || 0;
			total += amt;
			var rowClass = 'sodastma-price-row' + ( amt < 0 ? ' discount' : '' );
			rows  += '<div class="' + rowClass + '"><span class="sodastma-price-row-label label">' + escapeHtml( item.label ) + '</span><span class="sodastma-price-row-amount amount">' + formatPrice( item.amount ) + '</span></div>';
		} );
		rows += '<div class="sodastma-price-row total"><span class="sodastma-price-row-label label">' + escapeHtml( SodastmaFrontend.i18n.priceTotal ) + '</span><span class="sodastma-price-row-amount amount">' + formatPrice( total ) + '</span></div>';
		target.innerHTML = rows;
	}

	// "Details"-Link (nur vorhanden bei [price details="0"]) öffnet/schließt das Overlay mit
	// derselben Preisaufschlüsselung, die bei eingeschalteter Inline-Liste direkt sichtbar wäre.
	document.addEventListener( 'click', function ( e ) {
		var link = e.target.closest( '[data-field="price-details-link"]' );
		if ( link ) {
			var openContainer = link.closest( '.sodastma-booking' );
			var modal         = openContainer ? openContainer.querySelector( '[data-field="price-modal"]' ) : null;
			if ( modal ) {
				modal.hidden = false;
			}
			return;
		}

		if ( e.target.closest( '[data-field="price-modal-close"]' ) || e.target.closest( '[data-field="price-modal-backdrop"]' ) ) {
			var modalToClose = e.target.closest( '[data-field="price-modal"]' );
			if ( modalToClose ) {
				modalToClose.hidden = true;
			}
		}
	} );

	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' === e.key ) {
			document.querySelectorAll( '[data-field="price-modal"]:not([hidden])' ).forEach( function ( m ) {
				m.hidden = true;
			} );
		}
	} );

	// Tag +/- Stepper neben Anreise-/Abreise-Feldern: analog zur Admin-Stepper-Ergänzung, aber
	// hier über die Kalenderkarte selbst (card.sodastmaCalendar), damit Verfügbarkeitsprüfung,
	// Hervorhebung und Preisabfrage exakt wie bei einem echten Kalenderklick ablaufen.
	document.addEventListener( 'click', function ( e ) {
		var stepBtn = e.target.closest( '.sodastma-date-step' );
		if ( ! stepBtn ) {
			return;
		}
		e.preventDefault();

		var container = stepBtn.closest( '.sodastma-booking' );
		var card      = container ? activeCalendarCard( container ) : null;
		if ( ! card || ! card.sodastmaCalendar ) {
			return;
		}

		var target = stepBtn.dataset.target; // 'arrival' oder 'departure'
		var hidden = container.querySelector( '[data-field="' + target + '"]' );
		var current = hidden ? hidden.value : '';
		if ( ! current ) {
			return;
		}

		var base = new Date( current + 'T00:00:00' );
		base.setDate( base.getDate() + parseInt( stepBtn.dataset.step, 10 ) );
		var y = base.getFullYear();
		var m = String( base.getMonth() + 1 ).padStart( 2, '0' );
		var d = String( base.getDate() ).padStart( 2, '0' );
		var newDate = y + '-' + m + '-' + d;

		if ( 'departure' === target ) {
			card.sodastmaCalendar.setDeparture( newDate );
		} else {
			card.sodastmaCalendar.setArrival( newDate );
		}
	} );

	document.addEventListener( 'DOMContentLoaded', function () {
		document.querySelectorAll( '.sodastma-booking' ).forEach( function ( container ) {
			var form        = container.querySelector( '.sodastma-booking-form' );
			var priceField  = container.querySelector( '[data-field="total-price"]' );
			var nightsLabel = container.querySelector( '[data-field="nights-label"]' );
			var errorEl     = container.querySelector( '.sodastma-form-error' );
			var submitBtn   = form ? form.querySelector( 'button[type="submit"]' ) : null;
			var detailsLink = container.querySelector( '[data-field="price-details-link"]' );
			// Mit mehreren Ressourcen gibt es Tab-Leiste + Kalender-Wrapper statt einer einzelnen
			// .sodastma-cal-card direkt -- beide zusammen aus-/einblenden (siehe switchActiveResource()).
			var calElements = Array.prototype.slice.call( container.querySelectorAll( '.sodastma-resource-tabs, .sodastma-resource-calendars' ) );
			if ( ! calElements.length ) {
				var singleCard = container.querySelector( '.sodastma-cal-card' );
				if ( singleCard ) {
					calElements = [ singleCard ];
				}
			}
			var bookingCard  = container.querySelector( '.sodastma-booking-card' );
			var successPanel = container.querySelector( '[data-field="booking-success-panel"]' );
			var anotherBtn   = container.querySelector( '[data-field="booking-another-btn"]' );
			var resourceTabs = Array.prototype.slice.call( container.querySelectorAll( '[data-resource-tab]' ) );
			var validationErrorMsg = '';

			// Nach erfolgreicher Anfrage: Kalender + Formular ausblenden, nur noch Dank-Text samt
			// "Noch eine Buchung"-Button zeigen. Die Formularfelder bleiben dabei unverändert im DOM
			// stehen (kein form.reset()) -- ein Klick auf den Button räumt gezielt nur das Datum,
			// alle anderen Angaben (Name, Adresse, Personenzahl, Zusatzmerkmale, ...) bleiben erhalten.
			function showSuccessPanel() {
				calElements.forEach( function ( el ) {
					el.style.display = 'none';
				} );
				if ( bookingCard ) {
					bookingCard.style.display = 'none';
				}
				if ( successPanel ) {
					successPanel.style.display = 'flex';
					if ( typeof successPanel.scrollIntoView === 'function' ) {
						successPanel.scrollIntoView( { behavior: 'smooth', block: 'center' } );
					}
				}
			}

			function hideSuccessPanel() {
				if ( successPanel ) {
					successPanel.style.display = 'none';
				}
				calElements.forEach( function ( el ) {
					el.style.display = '';
				} );
				if ( bookingCard ) {
					bookingCard.style.display = '';
				}
			}

			if ( anotherBtn ) {
				anotherBtn.addEventListener( 'click', function () {
					hideSuccessPanel();
					var card = activeCalendarCard( container );
					if ( card && card.sodastmaCalendar ) {
						card.sodastmaCalendar.clear();
					}
					if ( priceField ) {
						priceField.textContent = '--,-- €';
					}
					if ( nightsLabel ) {
						nightsLabel.textContent = '';
					}
					renderPriceBreakdown( container, [] );
					if ( detailsLink ) {
						detailsLink.style.display = 'none';
					}
				} );
			}

			function setValidationError( msg ) {
				validationErrorMsg = msg || '';
				var activeCard = activeCalendarCard( container );
				var calError   = activeCard ? activeCard.querySelector( '.selection-error' ) : document.querySelector( '.sodastma-cal-card .selection-error' );
				if ( calError ) {
					calError.textContent = msg || '';
					calError.style.display = msg ? 'block' : 'none';
				}
				if ( msg ) {
					if ( errorEl ) {
						errorEl.textContent = msg;
						errorEl.style.display = 'block';
					}
					if ( priceField ) {
						priceField.textContent = '--,-- €';
					}
					if ( submitBtn ) {
						submitBtn.classList.add( 'disabled' );
					}
				} else {
					if ( errorEl ) {
						errorEl.style.display = 'none';
						errorEl.textContent = '';
					}
					if ( submitBtn ) {
						submitBtn.classList.remove( 'disabled' );
					}
				}
			}

			// Manueller Ressourcen-Wechsel über die Tab-Leiste (nur gerendert bei mehreren Ressourcen,
			// siehe README.md). Eine evtl. bereits berechnete Auswahl/Preis galt für die vorige
			// Ressource und wird daher verworfen -- der Gast wählt im neuen Kalender erneut.
			resourceTabs.forEach( function ( tab ) {
				tab.addEventListener( 'click', function () {
					switchActiveResource( container, tab.dataset.resourceTab );
					if ( form.querySelector( '[data-field="arrival"]' ) ) {
						form.querySelector( '[data-field="arrival"]' ).value = '';
					}
					if ( form.querySelector( '[data-field="departure"]' ) ) {
						form.querySelector( '[data-field="departure"]' ).value = '';
					}
					if ( form.querySelector( '[data-field="arrival-display"]' ) ) {
						form.querySelector( '[data-field="arrival-display"]' ).value = '';
					}
					if ( form.querySelector( '[data-field="departure-display"]' ) ) {
						form.querySelector( '[data-field="departure-display"]' ).value = '';
					}
					setValidationError( '' );
					if ( priceField ) {
						priceField.textContent = '--,-- €';
					}
					if ( nightsLabel ) {
						nightsLabel.textContent = '';
					}
					renderPriceBreakdown( container, [] );
					if ( detailsLink ) {
						detailsLink.style.display = 'none';
					}
				} );
			} );

			function checkPersonsCapacity() {
				if ( ! form ) {
					return true;
				}
				var adultsSelect = form.querySelector( '[data-field="adults"], select[name="adults"]' );
				var childSelect  = form.querySelector( '[data-field="children"], select[name="children"]' );
				var adults       = adultsSelect ? ( parseInt( adultsSelect.value, 10 ) || 1 ) : 1;
				var children     = childSelect ? ( parseInt( childSelect.value, 10 ) || 0 ) : 0;
				var total        = adults + children;

				var maxAdults = parseInt( form.dataset.maxAdults, 10 );
				var maxPers   = parseInt( form.dataset.maxPersons, 10 );
				var minPers   = parseInt( form.dataset.minPersons, 10 );

				if ( maxAdults > 0 && adults > maxAdults ) {
					var msgMaxAdults = 'Die maximale Anzahl an Erwachsenen für diese Unterkunft beträgt ' + maxAdults + ' (' + adults + ' Erwachsene gewählt).';
					setValidationError( msgMaxAdults );
					return false;
				}

				if ( maxPers > 0 && total > maxPers ) {
					var msgMax = 'Die maximale Kapazität dieser Unterkunft beträgt ' + maxPers + ' Personen (' + total + ' Personen gewählt).';
					setValidationError( msgMax );
					return false;
				}

				if ( minPers > 0 && total < minPers ) {
					var msgMin = 'Die Mindestbelegung dieser Unterkunft beträgt ' + minPers + ' Personen.';
					setValidationError( msgMin );
					return false;
				}

				return true;
			}

			function fetchPrice() {
				if ( ! form ) {
					return;
				}

				if ( container.dataset.showPrice === '0' || container.dataset.showPrice === 'false' ) {
					return;
				}

				if ( ! checkPersonsCapacity() ) {
					return;
				}

				var data = new FormData( form );
				data.append( 'action', 'sodastma_get_price' );
				data.append( 'nonce', form.dataset.nonce );

				fetch( SodastmaFrontend.ajaxUrl, { method: 'POST', body: data } )
					.then( function ( r ) {
						return r.json();
					} )
					.then( function ( res ) {
						if ( ! res.success ) {
							var msg = res.data && res.data.message ? res.data.message : SodastmaFrontend.i18n.genericError;
							setValidationError( msg );
							if ( nightsLabel ) {
								nightsLabel.textContent = res.data && res.data.nights_label ? res.data.nights_label : '';
							}
							renderPriceBreakdown( container, [] );
							if ( detailsLink ) {
								detailsLink.style.display = 'none';
							}
							return;
						}

						// Gültig: Fehler ausblenden, Preis anzeigen, Submit freigeben
						setValidationError( '' );
						if ( priceField ) {
							priceField.textContent = res.data.total_price_text;
						}
						if ( nightsLabel ) {
							nightsLabel.textContent = res.data.nights_label || '';
						}
						renderPriceBreakdown( container, res.data.items );
						if ( detailsLink ) {
							detailsLink.style.display = ( res.data.items && res.data.items.length ) ? 'inline' : 'none';
						}
					} );
			}

			container.addEventListener( 'sodastma:arrivalSelected', function ( e ) {
				// Auswahl in einer anderen als der aktuell aktiven Ressource: automatisch umschalten
				// (siehe README.md "Mehrere Ressourcen auf einer Reservierungsseite"). No-op bei nur
				// einer Ressource oder wenn e.target bereits die aktive Karte ist.
				switchActiveResource( container, e.target.dataset.resourceId );

				var arrival = e.detail && e.detail.arrival ? e.detail.arrival : '';
				if ( form.querySelector( '[data-field="arrival"]' ) ) {
					form.querySelector( '[data-field="arrival"]' ).value = arrival;
				}
				if ( form.querySelector( '[data-field="departure"]' ) ) {
					form.querySelector( '[data-field="departure"]' ).value = '';
				}
				if ( form.querySelector( '[data-field="arrival-display"]' ) ) {
					form.querySelector( '[data-field="arrival-display"]' ).value = formatDateDisplay( arrival );
				}
				if ( form.querySelector( '[data-field="departure-display"]' ) ) {
					form.querySelector( '[data-field="departure-display"]' ).value = '';
				}
				// Neue Anreise gewählt: Vorherige Fehlermeldung aufheben und Formular wieder entsperren
				if ( checkPersonsCapacity() ) {
					setValidationError( '' );
				}
				if ( priceField ) {
					priceField.textContent = '--,-- €';
				}
				if ( nightsLabel ) {
					nightsLabel.textContent = '';
				}
				renderPriceBreakdown( container, [] );
				if ( detailsLink ) {
					detailsLink.style.display = 'none';
				}
			} );

			container.addEventListener( 'sodastma:rangeSelected', function ( e ) {
				switchActiveResource( container, e.target.dataset.resourceId );

				var arrival   = e.detail.arrival;
				var departure = e.detail.departure;
				if ( form.querySelector( '[data-field="arrival"]' ) ) {
					form.querySelector( '[data-field="arrival"]' ).value = arrival;
				}
				if ( form.querySelector( '[data-field="departure"]' ) ) {
					form.querySelector( '[data-field="departure"]' ).value = departure;
				}
				if ( form.querySelector( '[data-field="arrival-display"]' ) ) {
					form.querySelector( '[data-field="arrival-display"]' ).value = formatDateDisplay( arrival );
				}
				if ( form.querySelector( '[data-field="departure-display"]' ) ) {
					form.querySelector( '[data-field="departure-display"]' ).value = formatDateDisplay( departure );
				}
				fetchPrice();
			} );

			container.addEventListener( 'sodastma:selectionError', function ( e ) {
				var msg = e.detail && e.detail.message ? e.detail.message : '';
				// Nur bei einer echten Ablehnung (Klick auf belegten Tag) umschalten, NICHT beim
				// leeren "message: ''"-Event, das switchActiveResource() selbst beim Leeren der
				// jeweils inaktiven Kalender auslöst -- sonst würde das den gerade erst gesetzten
				// Wechsel wieder rückgängig machen (Ping-Pong zwischen zwei Ressourcen).
				if ( msg ) {
					switchActiveResource( container, e.target.dataset.resourceId );
				}
				if ( form.querySelector( '[data-field="arrival"]' ) ) {
					form.querySelector( '[data-field="arrival"]' ).value = '';
				}
				if ( form.querySelector( '[data-field="departure"]' ) ) {
					form.querySelector( '[data-field="departure"]' ).value = '';
				}
				if ( form.querySelector( '[data-field="arrival-display"]' ) ) {
					form.querySelector( '[data-field="arrival-display"]' ).value = '';
				}
				if ( form.querySelector( '[data-field="departure-display"]' ) ) {
					form.querySelector( '[data-field="departure-display"]' ).value = '';
				}
				if ( msg ) {
					setValidationError( msg );
				}
				renderPriceBreakdown( container, [] );
				if ( detailsLink ) {
					detailsLink.style.display = 'none';
				}
			} );

			// Abgelehnter Korrekturversuch über Stepper/manuelle Eingabe (z. B. belegter Nachbartag):
			// nur die Fehlermeldung anzeigen, OHNE die weiterhin gültige Anreise/Abreise zu leeren --
			// das harte Zurücksetzen ist calendar.js' Klick-Handler ("sodastma:selectionError") vorbehalten.
			container.addEventListener( 'sodastma:selectionWarning', function ( e ) {
				switchActiveResource( container, e.target.dataset.resourceId );

				var msg = e.detail && e.detail.message ? e.detail.message : '';
				var activeCard = activeCalendarCard( container );
				var calError   = activeCard ? activeCard.querySelector( '.selection-error' ) : null;
				if ( calError ) {
					calError.textContent = msg;
					calError.style.display = msg ? 'block' : 'none';
				}
				if ( errorEl ) {
					errorEl.textContent = msg;
					errorEl.style.display = msg ? 'block' : 'none';
				}
			} );

			// Manuelle Texteingabe (TT.MM.JJJJ) in den Anreise-/Abreise-Feldern: wie der Tag-Stepper
			// über card.sodastmaCalendar geführt, damit dieselbe Verfügbarkeitsprüfung greift. Nur
			// ein wirklich unparsbarer Text wird hier selbst abgefangen (setValidationError) --
			// alles andere (belegt, außerhalb des Kalenders, Abreise vor Anreise, ...) meldet
			// calendar.js über das bestehende "sodastma:selectionError"-Event oben.
			[ 'arrival', 'departure' ].forEach( function ( target ) {
				var displayField = form.querySelector( '[data-field="' + target + '-display"]' );
				if ( ! displayField ) {
					return;
				}
				displayField.addEventListener( 'change', function () {
					var card = activeCalendarCard( container );
					if ( ! card || ! card.sodastmaCalendar ) {
						return;
					}
					var raw = displayField.value.trim();
					if ( '' === raw ) {
						card.sodastmaCalendar.clear();
						return;
					}
					var iso = parseDisplayDate( raw );
					if ( ! iso ) {
						setValidationError( SodastmaFrontend.i18n.invalidDateFormat );
						var hidden = form.querySelector( '[data-field="' + target + '"]' );
						displayField.value = hidden && hidden.value ? formatDateDisplay( hidden.value ) : '';
						return;
					}
					if ( 'departure' === target ) {
						card.sodastmaCalendar.setDeparture( iso );
					} else {
						card.sodastmaCalendar.setArrival( iso );
					}

					// Abgelehnt (z. B. belegter Tag): die interne Auswahl bleibt unverändert, das
					// Eingabefeld zeigt aber noch den abgelehnten Versuch -- auf den tatsächlich
					// gültigen Wert zurücksetzen.
					var currentArrival   = card.sodastmaCalendar.getArrival();
					var currentDeparture = card.sodastmaCalendar.getDeparture();
					var actual = 'departure' === target ? currentDeparture : currentArrival;
					if ( actual !== iso ) {
						displayField.value = actual ? formatDateDisplay( actual ) : '';
					}
				} );
			} );

			var triggerSelector = '[data-field="adults"], [data-field="children"], [data-field="custom-price-trigger"], select[name="adults"], select[name="children"], input[name^="custom"], select[name^="custom"]';
			form.querySelectorAll( triggerSelector ).forEach( function ( el ) {
				el.addEventListener( 'change', function () {
					if ( form.querySelector( '[data-field="arrival"]' ) && form.querySelector( '[data-field="arrival"]' ).value ) {
						fetchPrice();
					} else {
						if ( checkPersonsCapacity() ) {
							setValidationError( '' );
						}
					}
				} );
			} );

			var emailInput = form.querySelector( 'input[name="guest_email"], input[type="email"], [data-field="email"]' );
			if ( emailInput ) {
				var emailDebounceTimer = null;
				var lastEvaluatedEmail = emailInput.value.trim();
				var triggerEmailPriceUpdate = function () {
					var currentVal = emailInput.value.trim();
					if ( currentVal === lastEvaluatedEmail ) {
						return;
					}
					lastEvaluatedEmail = currentVal;
					if ( form.querySelector( '[data-field="arrival"]' ) && form.querySelector( '[data-field="arrival"]' ).value ) {
						fetchPrice();
					}
				};

				emailInput.addEventListener( 'input', function () {
					clearTimeout( emailDebounceTimer );
					emailDebounceTimer = setTimeout( function () {
						triggerEmailPriceUpdate();
					}, 400 );
				} );

				emailInput.addEventListener( 'change', function () {
					clearTimeout( emailDebounceTimer );
					triggerEmailPriceUpdate();
				} );

				emailInput.addEventListener( 'blur', function () {
					clearTimeout( emailDebounceTimer );
					triggerEmailPriceUpdate();
				} );
			}

			form.addEventListener( 'submit', function ( e ) {
				e.preventDefault();

				if ( ! checkPersonsCapacity() ) {
					return;
				}

				if ( validationErrorMsg ) {
					setValidationError( validationErrorMsg );
					return;
				}

				setValidationError( '' );

				var data = new FormData( form );
				data.append( 'action', 'sodastma_create_reservation' );
				data.append( 'nonce', form.dataset.nonce );
				// Grundlage für Weiterleitung/Rücksprung bei externer Zahlung (z. B. Bezahl-Addon)
				data.append( 'page_url', window.location.href );

				fetch( SodastmaFrontend.ajaxUrl, { method: 'POST', body: data } )
					.then( function ( r ) {
						return r.json();
					} )
					.then( function ( res ) {
						if ( ! res.success ) {
							var msg = res.data && res.data.message ? res.data.message : SodastmaFrontend.i18n.genericError;
							setValidationError( msg );
							return;
						}
						if ( res.data && res.data.redirect_url ) {
							window.location.href = res.data.redirect_url;
							return;
						}
						setValidationError( '' );
						showSuccessPanel();
					} );
			} );

			// Rücksprung von externer Zahlung: URL bereinigen und Status anzeigen.
			var paymentReturn = new URLSearchParams( window.location.search ).get( 'sodastma_payment' ) || new URLSearchParams( window.location.search ).get( 'sodastma_stripe' );
			if ( 'success' === paymentReturn ) {
				showSuccessPanel();
				var cleanUrl = new URL( window.location.href );
				cleanUrl.searchParams.delete( 'sodastma_payment' );
				cleanUrl.searchParams.delete( 'sodastma_stripe' );
				cleanUrl.searchParams.delete( 'sodastma_session' );
				window.history.replaceState( {}, '', cleanUrl.toString() );
			} else if ( 'cancel' === paymentReturn ) {
				setValidationError( SodastmaFrontend.i18n.paymentCancelled );
				var cleanCancelUrl = new URL( window.location.href );
				cleanCancelUrl.searchParams.delete( 'sodastma_payment' );
				cleanCancelUrl.searchParams.delete( 'sodastma_stripe' );
				window.history.replaceState( {}, '', cleanCancelUrl.toString() );
			}
		} );
	} );
})();
