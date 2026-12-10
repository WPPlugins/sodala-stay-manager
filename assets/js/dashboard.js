/**
 * Dashboard-Interaktionen: Mehrfachauswahl, Export/Import-Modal, Schnellaktionen.
 *
 * @package Sodastma
 */
document.addEventListener( 'DOMContentLoaded', function () {
	var modal              = document.getElementById( 'sodastma-modal-export-import' );
	var selectAllCb        = document.getElementById( 'sodastma-select-all-reservations' );
	var rowCheckboxes      = document.querySelectorAll( '.sodastma-reservation-cb' );
	var selectedIdsInput   = document.getElementById( 'sodastma-export-selected-ids-input' );
	var scopeSelectedRadio = document.getElementById( 'sodastma-scope-selected-radio' );
	var scopeSelectedHint  = document.getElementById( 'sodastma-scope-selected-hint' );
	var deleteAfterCb      = document.getElementById( 'sodastma-delete-after-export' );
	var exportSubmitBtn    = document.getElementById( 'sodastma-btn-submit-export' );
	var exportForm         = document.getElementById( 'sodastma-export-reservations-form' );
	var paginationInfo     = document.querySelector( '.sodastma-pagination-footer .pagination-info' );
	var bulkSelectionBar   = document.getElementById( 'sodastma-bulk-selection-bar' );
	var bulkSelectionCount = document.getElementById( 'sodastma-bulk-selection-count' );
	var bulkRemoveBtn      = document.getElementById( 'sodastma-btn-bulk-remove' );

	var l10n = window.SodastmaDashboardL10n || {};
	var sodastmaBulkSelectedOne     = l10n.bulkSelectedOne || '%d Eintrag ausgewählt';
	var sodastmaBulkSelectedMany    = l10n.bulkSelectedMany || '%d Einträge ausgewählt';
	var sodastmaBulkConfirmOne      = l10n.bulkConfirmOne || 'Diesen Aufenthalt wirklich entfernen?';
	var sodastmaBulkConfirmMany     = l10n.bulkConfirmMany || 'Diese %d Aufenthalte wirklich entfernen?';
	var sodastmaBulkConnectionError = l10n.bulkConnectionError || 'Verbindungsfehler beim Entfernen.';
	var ajaxUrl = ( window.SodastmaAdmin && SodastmaAdmin.ajaxUrl ) || ( window.ajaxurl || '' );
	var nonce   = ( window.SodastmaAdmin && SodastmaAdmin.nonce ) || '';

	function getSelectedIds() {
		var ids = [];
		rowCheckboxes.forEach( function ( cb ) {
			if ( cb.checked ) {
				ids.push( cb.value );
			}
		} );
		return ids;
	}

	function updateSelectionUI() {
		var ids   = getSelectedIds();
		var count = ids.length;

		if ( selectedIdsInput ) {
			selectedIdsInput.value = ids.join( ',' );
		}

		if ( scopeSelectedHint ) {
			var hintText = l10n.selectedScopeHint || 'Aufenthalt(e) in der Tabelle ausgewählt';
			scopeSelectedHint.textContent = count + ' ' + hintText;
		}

		// Zeilen-Hintergrund aktualisieren
		rowCheckboxes.forEach( function ( cb ) {
			var row = cb.closest( '.row' );
			if ( row ) {
				if ( cb.checked ) {
					row.classList.add( 'is-selected' );
				} else {
					row.classList.remove( 'is-selected' );
				}
			}
		} );

		if ( selectAllCb && rowCheckboxes.length > 0 ) {
			selectAllCb.checked       = ( count === rowCheckboxes.length );
			selectAllCb.indeterminate = ( count > 0 && count < rowCheckboxes.length );
		}

		// "Einträge X-Y von Z" durch "N ausgewählt" + Mülleimer-Symbol ersetzen
		if ( bulkSelectionBar && paginationInfo ) {
			if ( count > 0 ) {
				bulkSelectionCount.textContent = ( 1 === count ? sodastmaBulkSelectedOne : sodastmaBulkSelectedMany ).replace( '%d', count );
				paginationInfo.style.display   = 'none';
				bulkSelectionBar.style.display = 'flex';
			} else {
				paginationInfo.style.display   = '';
				bulkSelectionBar.style.display = 'none';
			}
		}
	}

	// Alle auswählen
	if ( selectAllCb ) {
		selectAllCb.addEventListener( 'change', function () {
			var isChecked = selectAllCb.checked;
			rowCheckboxes.forEach( function ( cb ) {
				cb.checked = isChecked;
			} );
			updateSelectionUI();
		} );
	}

	// Einzelne Checkboxen
	rowCheckboxes.forEach( function ( cb ) {
		cb.addEventListener( 'change', updateSelectionUI );
	} );

	// Mülleimer-Symbol neben "N ausgewählt"
	if ( bulkRemoveBtn ) {
		bulkRemoveBtn.addEventListener( 'click', function () {
			var ids = getSelectedIds();
			if ( 0 === ids.length ) {
				return;
			}

			var confirmMsg = 1 === ids.length ? sodastmaBulkConfirmOne : sodastmaBulkConfirmMany.replace( '%d', ids.length );
			if ( ! confirm( confirmMsg ) ) {
				return;
			}

			bulkRemoveBtn.disabled = true;

			Promise.all( ids.map( function ( id ) {
				var data = new FormData();
				data.append( 'action', 'sodastma_update_reservation_status' );
				data.append( 'nonce', nonce );
				data.append( 'id', id );
				data.append( 'status', 'cancelled' );

				return fetch( ajaxUrl, {
					method: 'POST',
					body: data
				} ).then( function ( r ) { return r.json(); } );
			} ) ).then( function () {
				window.location.reload();
			} ).catch( function () {
				alert( sodastmaBulkConnectionError );
				bulkRemoveBtn.disabled = false;
			} );
		} );
	}

	// Star toggle handler
	document.querySelectorAll( '.sodastma-star-toggle' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			e.stopPropagation();

			var resId     = btn.getAttribute( 'data-id' );
			var isStarred = btn.classList.toggle( 'is-starred' );
			btn.setAttribute( 'title', isStarred ? ( l10n.removeStar || 'Stern entfernen' ) : ( l10n.addStar || 'Mit Stern markieren' ) );

			var data = new FormData();
			data.append( 'action', 'sodastma_toggle_starred' );
			data.append( 'id', resId );
			data.append( 'security', nonce );
			data.append( 'nonce', nonce );

			fetch( ajaxUrl, {
				method: 'POST',
				body: data
			} )
			.then( function ( res ) { return res.json(); } )
			.then( function ( response ) {
				if ( response.success && typeof response.data.count !== 'undefined' ) {
					var starCountEl = document.querySelector( '.sodastma-pill-star-count' );
					if ( starCountEl ) {
						starCountEl.textContent = '(' + response.data.count + ')';
					}
					var starPillEl = document.querySelector( '.sodastma-pillbar .pill-starred' );
					if ( starPillEl ) {
						if ( response.data.count <= 0 && ! starPillEl.classList.contains( 'active' ) ) {
							starPillEl.style.display = 'none';
						} else {
							starPillEl.style.display = '';
						}
					}
				}
			} )
			.catch( function ( err ) {
				console.error( 'Error toggling star:', err );
			} );
		} );
	} );

	// Modal öffnen / schließen
	function openModal( preferredScope ) {
		if ( ! modal ) return;
		updateSelectionUI();
		var ids = getSelectedIds();

		if ( preferredScope === 'selected' || ( ids.length > 0 && ! preferredScope ) ) {
			if ( scopeSelectedRadio ) {
				scopeSelectedRadio.checked = true;
				updateRadioCardStyles();
			}
		}

		modal.classList.add( 'is-active' );
	}

	function closeModal() {
		if ( modal ) {
			modal.classList.remove( 'is-active' );
		}
	}

	document.querySelectorAll( '.sodastma-open-export-modal-btn' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			openModal();
		} );
	} );

	document.querySelectorAll( '.sodastma-close-export-modal' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			closeModal();
		} );
	} );

	if ( modal ) {
		modal.addEventListener( 'click', function ( e ) {
			if ( e.target === modal ) {
				closeModal();
			}
		} );
	}

	// Modal Tabs
	document.querySelectorAll( '.sodastma-modal-tab' ).forEach( function ( tabBtn ) {
		tabBtn.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			var tab = tabBtn.getAttribute( 'data-tab' );
			document.querySelectorAll( '.sodastma-modal-tab' ).forEach( function ( b ) { b.classList.remove( 'is-active' ); } );
			tabBtn.classList.add( 'is-active' );

			var exportBody = document.getElementById( 'sodastma-tab-content-export' );
			var importBody = document.getElementById( 'sodastma-tab-content-import' );
			if ( 'export' === tab ) {
				if ( exportBody ) exportBody.style.display = 'block';
				if ( importBody ) importBody.style.display = 'none';
			} else {
				if ( exportBody ) exportBody.style.display = 'none';
				if ( importBody ) importBody.style.display = 'block';
			}
		} );
	} );

	// Radio Card Styling
	function updateRadioCardStyles() {
		document.querySelectorAll( '.sodastma-radio-card' ).forEach( function ( card ) {
			var radio = card.querySelector( 'input[type="radio"]' );
			if ( radio && radio.checked ) {
				card.classList.add( 'is-selected' );
			} else {
				card.classList.remove( 'is-selected' );
			}
		} );
	}

	document.querySelectorAll( '.sodastma-radio-card input[type="radio"]' ).forEach( function ( r ) {
		r.addEventListener( 'change', updateRadioCardStyles );
	} );

	// "Exportieren & Entfernen" Button-Styling
	if ( deleteAfterCb && exportSubmitBtn ) {
		deleteAfterCb.addEventListener( 'change', function () {
			if ( deleteAfterCb.checked ) {
				exportSubmitBtn.textContent       = '⚠️ ' + ( l10n.exportAndRemove || 'Exportieren & Entfernen' );
				exportSubmitBtn.style.background  = 'var(--danger)';
				exportSubmitBtn.style.borderColor = 'var(--danger)';
			} else {
				exportSubmitBtn.textContent       = l10n.exportStays || 'Aufenthalte exportieren';
				exportSubmitBtn.style.background  = '';
				exportSubmitBtn.style.borderColor = '';
			}
		} );
	}

	// Form-Submit Guard bei "Exportieren & Entfernen"
	if ( exportForm ) {
		exportForm.addEventListener( 'submit', function ( e ) {
			updateSelectionUI();
			var isDelete = deleteAfterCb && deleteAfterCb.checked;
			if ( isDelete ) {
				var deleteMsg = l10n.confirmExportDelete || 'Achtung: Die exportierten Aufenthalte werden nach dem Download unwiderruflich aus der Datenbank entfernt.\n\nMöchtest du fortfahren?';
				var confirmed = confirm( deleteMsg );
				if ( ! confirmed ) {
					e.preventDefault();
					return false;
				}
				setTimeout( function () {
					window.location.reload();
				}, 1200 );
			} else {
				setTimeout( function () {
					closeModal();
				}, 600 );
			}
		} );
	}
} );
