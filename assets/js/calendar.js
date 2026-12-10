/**
 * AvailabilityCalendar: Klick-Logik für den selectable-Modus.
 * Erster Klick setzt die Anreise, zweiter Klick die Abreise.
 * Feuert "sodastma:rangeSelected" { arrival, departure } auf der Karte, wenn ein gültiger Zeitraum steht.
 *
 * Anreise-/Abreisetag können diagonal geteilt sein (siehe README der AvailabilityCalendar-Komponente):
 * Anreise, wenn der Tag vormittags noch vollständig fremdbelegt ist (data-split-before="unavail")
 * -> split-u-s; Abreise immer, mit der regulären Verfügbarkeit danach als untere Hälfte -> split-s-*.
 *
 * Exponiert card.sodastmaCalendar = { setArrival, setDeparture, clear, getArrival, getDeparture }
 * -- genutzt vom Tag +/- Stepper UND von der manuellen Texteingabe (beide in booking-form.js).
 * Bewusst getrennt vom Klick-Handler: ein Klick auf einen dritten Tag setzt die Auswahl immer
 * komplett zurück und feuert "sodastma:selectionError" (bestehendes, getestetes Verhalten).
 * setArrival/setDeparture dagegen lehnen einen ungültigen Korrekturversuch nur ab, ohne die
 * bereits gültige Gegenseite zu verwerfen -- Fehler laufen über das separate Event
 * "sodastma:selectionWarning", das booking-form.js NICHT zum Leeren der Felder nutzt (wichtig,
 * damit ein Stepper-Klick auf einen belegten Nachbartag die bestehende gültige Auswahl nicht
 * zunichtemacht; das harte Zurücksetzen ist nur bei einem echten Kalenderklick sinnvoll).
 */
(function () {
	var ALL_SPLIT_CLASSES = [
		'split-u-p', 'split-u-f', 'split-p-f',
		'split-f-u', 'split-f-p', 'split-p-u',
		'split-today', 'split-today-f', 'split-today-p', 'split-today-s',
		'split-u-s', 'split-f-s', 'split-p-s',
		'split-s-p', 'split-s-f', 'split-s-u'
	];

	function beforeStateSplitClass( btn ) {
		var before = btn.dataset.splitBefore || btn.dataset.state;
		if ( 'past' === before ) {
			return 'split-today-s';
		}
		if ( 'unavail' === before ) {
			return 'split-u-s';
		}
		if ( 'partial' === before ) {
			return 'split-p-s';
		}
		return 'split-f-s';
	}

	function afterStateSplitClass( state ) {
		if ( 'full' === state ) {
			return 'split-s-f';
		}
		if ( 'unavail' === state ) {
			return 'split-s-u';
		}
		return 'split-s-p';
	}

	// Merkt serverseitig gerenderte Split-Klassen (Checkout-Übergänge, Heute) als data-server-split,
	// damit clearSelection()/resetToServerState() sie nach einem Auswahl-Reset wiederherstellen kann.
	// Top-level statt in initCard() verschachtelt, weil sowohl initCard() beim initialen Rendern als
	// auch initNav() nach jedem per AJAX nachgeladenen Monat darauf zugreifen muss (siehe unten).
	function markServerSplits( scope ) {
		Array.prototype.slice.call( scope.querySelectorAll( 'button.day' ) ).forEach( function ( b ) {
			var existing = ALL_SPLIT_CLASSES.filter( function ( c ) {
				return b.classList.contains( c );
			} );
			if ( existing.length ) {
				b.dataset.serverSplit = existing[ 0 ];
			}
		} );
	}

	function initCard( card ) {
		var arrival = null;
		var departure = null;

		function dayButtons() {
			return Array.prototype.slice.call( card.querySelectorAll( 'button.day' ) );
		}

		function allDays() {
			return Array.prototype.slice.call( card.querySelectorAll( '.day[data-date]' ) );
		}

		function findButton( date ) {
			return card.querySelector( '.day[data-date="' + date + '"]' );
		}

		function clearClasses( b ) {
			b.classList.remove( 'selected' );
			ALL_SPLIT_CLASSES.forEach( function ( c ) {
				b.classList.remove( c );
			} );
		}

		function resetToServerState( b ) {
			clearClasses( b );
			// Serverseitig gerenderte Splits (Checkout-Übergänge, Heute) wiederherstellen --
			// dataset.serverSplit wurde beim Rendern der Karte einmalig gesichert.
			if ( b.dataset.serverSplit ) {
				b.classList.add( b.dataset.serverSplit );
			}
		}

		function clearSelection() {
			dayButtons().forEach( resetToServerState );
		}

		function markRange( a, d ) {
			dayButtons().forEach( function ( b ) {
				var date = b.dataset.date;
				if ( date <= a || date >= d ) {
					return;
				}
				clearClasses( b );
				b.classList.add( 'selected' );
			} );
		}

		function markArrival( btn ) {
			clearClasses( btn );
			btn.classList.add( beforeStateSplitClass( btn ) );
		}

		function markDeparture( btn ) {
			clearClasses( btn );
			btn.classList.add( afterStateSplitClass( btn.dataset.state ) );
		}

		function showError( msg ) {
			var el = card.querySelector( '.selection-error' );
			if ( ! el ) {
				return;
			}
			el.textContent = msg || '';
			el.style.display = msg ? 'block' : 'none';
		}

		function dayUnavailableMsg() {
			return window.SodastmaCalendar && SodastmaCalendar.i18n.dayUnavailable ? SodastmaCalendar.i18n.dayUnavailable : 'Dieser Tag ist belegt.';
		}

		function rangeUnavailableMsg() {
			return window.SodastmaCalendar && SodastmaCalendar.i18n.rangeUnavailable ? SodastmaCalendar.i18n.rangeUnavailable : 'Im gewählten Zeitraum ist mindestens ein Tag nicht verfügbar.';
		}

		function outOfRangeMsg() {
			return window.SodastmaCalendar && SodastmaCalendar.i18n.dateOutOfRange ? SodastmaCalendar.i18n.dateOutOfRange : 'Dieses Datum liegt außerhalb des angezeigten Zeitraums.';
		}

		function arrivalRequiredMsg() {
			return window.SodastmaCalendar && SodastmaCalendar.i18n.arrivalRequiredFirst ? SodastmaCalendar.i18n.arrivalRequiredFirst : 'Bitte zuerst eine Anreise wählen.';
		}

		function departureBeforeArrivalMsg() {
			return window.SodastmaCalendar && SodastmaCalendar.i18n.departureBeforeArrival ? SodastmaCalendar.i18n.departureBeforeArrival : 'Die Abreise muss nach der Anreise liegen.';
		}

		function isBlockedBetween( a, d ) {
			return allDays().some( function ( b ) {
				var date = b.dataset.date;
				return date > a && date < d && ( b.dataset.state === 'unavail' || b.dataset.state === 'past' || b.classList.contains( 'unavail' ) || b.classList.contains( 'past' ) );
			} );
		}

		function failSelection( msg ) {
			showError( msg );
			arrival = null;
			departure = null;
			clearSelection();
			card.dispatchEvent(
				new CustomEvent( 'sodastma:selectionError', {
					detail: { message: msg },
					bubbles: true,
				} )
			);
		}

		/**
		 * Wie failSelection(), aber ohne die Auswahl zu verwerfen -- genutzt von setArrival/
		 * setDeparture (Stepper, manuelle Eingabe): ein abgelehnter Korrekturversuch soll die
		 * bereits gültige Anreise/Abreise nicht zunichtemachen. Das harte Zurücksetzen bleibt dem
		 * Klick-Handler vorbehalten, wo ein dritter Klick ohnehin eine neue Auswahl beginnt.
		 */
		function softFail( msg ) {
			showError( msg );
			card.dispatchEvent(
				new CustomEvent( 'sodastma:selectionWarning', {
					detail: { message: msg },
					bubbles: true,
				} )
			);
		}

		// Redraw anhand des aktuellen arrival/departure-Zustands -- ausschließlich vom Stepper
		// genutzt (setArrival/setDeparture unten), der Klick-Handler zeichnet weiterhin lokal.
		function redraw() {
			clearSelection();
			if ( arrival && departure ) {
				markRange( arrival, departure );
			}
			if ( arrival ) {
				var aBtn = findButton( arrival );
				if ( aBtn ) {
					markArrival( aBtn );
				}
			}
			if ( departure ) {
				var dBtn = findButton( departure );
				if ( dBtn ) {
					markDeparture( dBtn );
				}
			}
		}

		// Serverseitig gesetzte Split-Klassen einmalig beim Rendern merken (siehe markServerSplits() oben).
		markServerSplits( card );

		card.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest( 'button.day' );
			if ( ! btn ) {
				var unavailCell = e.target.closest( '.day.unavail, .day.past' );
				if ( unavailCell ) {
					failSelection( dayUnavailableMsg() );
				}
				return;
			}

			var date = btn.dataset.date;

			if ( ! arrival || departure || date <= arrival ) {
				// Ein Tag mit belegter Nacht kann nicht als Anreisetag gewählt werden (auch wenn der Vormittag frei war).
				if ( btn.dataset.state === 'unavail' ) {
					failSelection( dayUnavailableMsg() );
					return;
				}

				arrival = date;
				departure = null;
				clearSelection();
				showError( '' );
				markArrival( btn );
				card.dispatchEvent(
					new CustomEvent( 'sodastma:arrivalSelected', {
						detail: { arrival: arrival },
						bubbles: true,
					} )
				);
				return;
			}

			// Abreise-Tag gewählt: falls die Nacht belegt ist, muss der Vormittag frei sein (Check-in-Split).
			if ( btn.dataset.state === 'unavail' && btn.dataset.splitBefore !== 'full' && btn.dataset.splitBefore !== 'partial' ) {
				failSelection( dayUnavailableMsg() );
				return;
			}

			if ( isBlockedBetween( arrival, date ) ) {
				failSelection( rangeUnavailableMsg() );
				return;
			}

			departure = date;
			showError( '' );
			markRange( arrival, departure );
			markDeparture( btn );

			card.dispatchEvent(
				new CustomEvent( 'sodastma:rangeSelected', {
					detail: { arrival: arrival, departure: departure },
					bubbles: true,
				} )
			);
		} );

		/**
		 * Vom Tag +/- Stepper und von der manuellen Texteingabe genutzt: setzt die Anreise auf date,
		 * sofern verfügbar. Eine bereits gewählte Abreise bleibt erhalten, solange sie mit der neuen
		 * Anreise weiterhin einen gültigen, unbelegten Zeitraum ergibt -- andernfalls wird nur die
		 * Abreise verworfen. Jede Ablehnung zeigt eine Fehlermeldung (wichtig bei Tippfehlern).
		 */
		function setArrival( date ) {
			var btn = findButton( date );
			if ( ! btn ) {
				softFail( outOfRangeMsg() );
				return;
			}
			if ( btn.dataset.state === 'unavail' ) {
				softFail( dayUnavailableMsg() );
				return;
			}

			arrival = date;
			if ( departure && ( departure <= arrival || isBlockedBetween( arrival, departure ) ) ) {
				departure = null;
			}
			showError( '' );
			redraw();

			if ( departure ) {
				card.dispatchEvent(
					new CustomEvent( 'sodastma:rangeSelected', {
						detail: { arrival: arrival, departure: departure },
						bubbles: true,
					} )
				);
			} else {
				card.dispatchEvent(
					new CustomEvent( 'sodastma:arrivalSelected', {
						detail: { arrival: arrival },
						bubbles: true,
					} )
				);
			}
		}

		/**
		 * Vom Tag +/- Stepper und von der manuellen Texteingabe genutzt: setzt die Abreise auf date.
		 * Jede Ablehnung (keine Anreise, Abreise vor/auf Anreise, außerhalb des Kalenders, belegt)
		 * zeigt eine Fehlermeldung -- wichtig bei Tippfehlern in der manuellen Eingabe.
		 */
		function setDeparture( date ) {
			if ( ! arrival ) {
				softFail( arrivalRequiredMsg() );
				return;
			}
			if ( date <= arrival ) {
				softFail( departureBeforeArrivalMsg() );
				return;
			}
			var btn = findButton( date );
			if ( ! btn ) {
				softFail( outOfRangeMsg() );
				return;
			}

			if ( btn.dataset.state === 'unavail' && btn.dataset.splitBefore !== 'full' && btn.dataset.splitBefore !== 'partial' ) {
				softFail( dayUnavailableMsg() );
				return;
			}

			if ( isBlockedBetween( arrival, date ) ) {
				softFail( rangeUnavailableMsg() );
				return;
			}

			departure = date;
			showError( '' );
			redraw();

			card.dispatchEvent(
				new CustomEvent( 'sodastma:rangeSelected', {
					detail: { arrival: arrival, departure: departure },
					bubbles: true,
				} )
			);
		}

		/**
		 * Vom manuellen Leeren eines Eingabefelds genutzt: setzt die Auswahl komplett zurück, ohne
		 * eine Fehlermeldung zu zeigen (im Unterschied zu failSelection, das echte Ablehnungen meldet).
		 */
		function clearSelectionState() {
			arrival = null;
			departure = null;
			clearSelection();
			showError( '' );
			card.dispatchEvent(
				new CustomEvent( 'sodastma:selectionError', {
					detail: { message: '' },
					bubbles: true,
				} )
			);
		}

		card.sodastmaCalendar = {
			setArrival: setArrival,
			setDeparture: setDeparture,
			clear: clearSelectionState,
			getArrival: function () {
				return arrival;
			},
			getDeparture: function () {
				return departure;
			},
		};
	}

	/**
	 * Vor/Zurück-Navigation zwischen Monaten -- für beide Modi (readonly UND selectable), per AJAX
	 * nachgeladen statt Seiten-Reload (siehe availability-calendar.php: ein Reload auf der
	 * Buchungsseite würde bereits ausgefüllte Formularfelder verwerfen). Fehlende Monate werden
	 * einmalig nachgeladen und bleiben danach unsichtbar (display:none) im DOM -- wichtig, damit
	 * eine Anreise/Abreise-Auswahl, die über mehrere beim Blättern bereits geladene Monate hinweg
	 * reicht, in calendar.js weiterhin korrekt auf belegte Tage dazwischen prüfen kann.
	 */
	function initNav( card ) {
		var offset      = parseInt( card.dataset.offset || '0', 10 );
		var monthsCount = parseInt( card.dataset.monthsCount || '2', 10 );
		var resourceId  = card.dataset.resourceId;
		var mode        = card.dataset.mode;
		var nonce       = card.dataset.nonce;
		var months      = card.querySelector( '.sodastma-cal-months' );
		var prevBtn     = card.querySelector( '[data-cal-nav="prev"]' );
		var nextBtn     = card.querySelector( '[data-cal-nav="next"]' );
		var loading     = false;

		function ajaxUrl() {
			return window.SodastmaCalendar && SodastmaCalendar.ajaxUrl ? SodastmaCalendar.ajaxUrl : '';
		}

		function showWindow() {
			Array.prototype.slice.call( months.querySelectorAll( '.sodastma-cal-month' ) ).forEach( function ( el ) {
				var o = parseInt( el.dataset.monthOffset, 10 );
				el.style.display = ( o >= offset && o < offset + monthsCount ) ? '' : 'none';
			} );
			if ( prevBtn ) {
				prevBtn.disabled = offset <= 0;
			}
		}

		function ensureMonthLoaded( targetOffset, done ) {
			if ( months.querySelector( '.sodastma-cal-month[data-month-offset="' + targetOffset + '"]' ) ) {
				done();
				return;
			}
			var data = new FormData();
			data.append( 'action', 'sodastma_get_calendar_month' );
			data.append( 'nonce', nonce );
			data.append( 'resource_id', resourceId );
			data.append( 'mode', mode );
			data.append( 'offset', targetOffset );

			fetch( ajaxUrl(), { method: 'POST', body: data } )
				.then( function ( r ) {
					return r.json();
				} )
				.then( function ( res ) {
					if ( ! res.success ) {
						return;
					}
					var wrapper = document.createElement( 'div' );
					wrapper.innerHTML = res.data.html;
					var node = wrapper.firstElementChild;
					if ( ! node ) {
						return;
					}
					node.style.display = 'none';
					months.appendChild( node );
					markServerSplits( node );
					done();
				} );
		}

		function navigate( direction ) {
			if ( loading ) {
				return;
			}
			var newOffset = direction < 0 ? Math.max( 0, offset - 1 ) : offset + 1;
			if ( newOffset === offset ) {
				return;
			}
			var targetOffset = direction < 0 ? newOffset : newOffset + monthsCount - 1;

			loading = true;
			if ( prevBtn ) {
				prevBtn.disabled = true;
			}
			if ( nextBtn ) {
				nextBtn.disabled = true;
			}
			ensureMonthLoaded( targetOffset, function () {
				offset = newOffset;
				card.dataset.offset = String( offset );
				loading = false;
				if ( nextBtn ) {
					nextBtn.disabled = false;
				}
				showWindow();
			} );
		}

		if ( prevBtn ) {
			prevBtn.addEventListener( 'click', function () {
				navigate( -1 );
			} );
		}
		if ( nextBtn ) {
			nextBtn.addEventListener( 'click', function () {
				navigate( 1 );
			} );
		}
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		document.querySelectorAll( '.sodastma-cal-card[data-mode="selectable"]' ).forEach( initCard );
		document.querySelectorAll( '.sodastma-cal-card' ).forEach( initNav );
	} );
})();
