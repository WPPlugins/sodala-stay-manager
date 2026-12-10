/**
 * Admin-Interaktionen: Reservierungsstatus per AJAX annehmen/ablehnen,
 * Betreffvorschlag im Gast-E-Mail-Formular an die gewählte Sprache anpassen,
 * Bild-Auswahl im Ressourcen-Editor über die WordPress-Medienbibliothek.
 */
(function () {
	// Bild-Auswahl über die Standard-WordPress-Medienbibliothek, wie sie aus der
	// "Beitragsbild"-Metabox bekannt ist -- erfordert wp_enqueue_media() (siehe class-admin.php).
	// Generisch gehalten, da sowohl das Ressourcen-Bild als auch das Rechnungs-Logo denselben
	// Picker/Vorschau/Entfernen-Mechanismus brauchen, nur mit anderen Element-IDs und Maßen.
	function initMediaPicker( opts ) {
		var pickBtn = document.getElementById( opts.pickId );
		if ( ! pickBtn || ! window.wp || ! window.wp.media ) {
			return;
		}
		var removeBtn = document.getElementById( opts.removeId );
		var hiddenId  = document.getElementById( opts.hiddenId );
		var preview   = document.getElementById( opts.previewId );
		var frame     = null;

		pickBtn.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			if ( ! frame ) {
				var i18n = ( window.SodastmaAdmin && SodastmaAdmin.i18n ) || {};
				frame = wp.media( {
					title: i18n.mediaTitle || 'Bild auswählen',
					button: { text: i18n.mediaButton || 'Übernehmen' },
					multiple: false,
					library: { type: 'image' },
				} );
				frame.on( 'select', function () {
					var attachment = frame.state().get( 'selection' ).first().toJSON();
					hiddenId.value = attachment.id;
					var imgUrl = ( attachment.sizes && attachment.sizes.medium ) ? attachment.sizes.medium.url : attachment.url;
					preview.innerHTML = '<img src="' + imgUrl + '" alt="" style="' + opts.previewStyle + '" />';
					if ( removeBtn ) {
						removeBtn.style.display = '';
					}
				} );
			}
			frame.open();
		} );

		if ( removeBtn ) {
			removeBtn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				hiddenId.value = '';
				preview.innerHTML = '';
				removeBtn.style.display = 'none';
			} );
		}
	}

	initMediaPicker( {
		pickId: 'sodastma-resource-thumbnail-pick',
		removeId: 'sodastma-resource-thumbnail-remove',
		hiddenId: 'sodastma-resource-thumbnail-id',
		previewId: 'sodastma-resource-thumbnail-preview',
		previewStyle: 'max-width: 240px; border-radius: var(--radius-lg); display:block;',
	} );

	initMediaPicker( {
		pickId: 'sodastma-invoice-logo-pick',
		removeId: 'sodastma-invoice-logo-remove',
		hiddenId: 'sodastma-invoice-logo-id',
		previewId: 'sodastma-invoice-logo-preview',
		previewStyle: 'max-width: 160px; max-height: 80px; border-radius: var(--radius-md); display:block;',
	} );

	var emailBlock = document.getElementById( 'sodastma-email-block' );
	if ( emailBlock ) {
		var localeSelect       = document.getElementById( 'sodastma-email-locale' );
		var templateSelect     = document.getElementById( 'sodastma-email-template-type' );
		var subjectField       = document.getElementById( 'sodastma-email-subject' );
		var adminMessageField  = document.getElementById( 'sodastma-email-admin-message' );
		var messageField       = document.getElementById( 'sodastma-email-message' );
		var isHtmlHidden       = document.getElementById( 'sodastma-email-is-html-hidden' );
		var htmlToggleBtn      = document.getElementById( 'sodastma-btn-toggle-html-editor' );
		var htmlResetBtn       = document.getElementById( 'sodastma-btn-reset-html-template' );
		var htmlEditorWrap     = document.getElementById( 'sodastma-html-editor-container' );
		var previewBox         = document.getElementById( 'sodastma-detail-preview-container' );
		var previewSubject     = document.getElementById( 'sodastma-detail-preview-subject-view' );
		var previewBody        = document.getElementById( 'sodastma-detail-preview-body-view' );
		var previewLangBadge   = document.getElementById( 'sodastma-detail-preview-lang-badge' );

		var templatesData = {};
		try {
			templatesData = JSON.parse( emailBlock.dataset.templates || '{}' );
		} catch ( err ) {}

		var isHtmlManuallyEdited = false;

		var formatAdminMessage = function ( raw ) {
			if ( ! raw ) return '';
			var div = document.createElement( 'div' );
			div.textContent = raw;
			var escaped = div.innerHTML;
			return escaped.replace( /\r\n|\r|\n/g, '<br>' );
		};

		var updateEmailFields = function () {
			var type = templateSelect ? templateSelect.value : 'guest_dashboard_message';
			var lang = ( localeSelect && 'en_US' === localeSelect.value ) ? 'en' : 'de';

			if ( previewLangBadge ) {
				previewLangBadge.textContent = ( 'en' === lang ) ? 'EN' : 'DE';
			}

			if ( templatesData[ type ] && templatesData[ type ][ lang ] ) {
				if ( subjectField ) {
					subjectField.value = templatesData[ type ][ lang ].subject;
				}
				if ( messageField && ! isHtmlManuallyEdited ) {
					messageField.value = templatesData[ type ][ lang ].body;
				}
				if ( isHtmlHidden ) {
					isHtmlHidden.value = templatesData[ type ].is_html ? '1' : '0';
				}
			}
			updateDetailPreview();
		};

		var updateDetailPreview = function () {
			if ( ! previewBox ) return;

			if ( previewSubject && subjectField ) {
				previewSubject.textContent = subjectField.value;
			}

			if ( previewBody ) {
				var type = templateSelect ? templateSelect.value : 'guest_dashboard_message';
				var lang = ( localeSelect && 'en_US' === localeSelect.value ) ? 'en' : 'de';
				var baseBody = '';

				if ( isHtmlManuallyEdited && messageField ) {
					baseBody = messageField.value;
				} else if ( templatesData[ type ] && templatesData[ type ][ lang ] ) {
					baseBody = templatesData[ type ][ lang ].body;
				} else if ( messageField ) {
					baseBody = messageField.value;
				}

				var rawAdminMsg = adminMessageField ? adminMessageField.value.trim() : '';
				var formattedAdminMsg = formatAdminMessage( adminMessageField ? adminMessageField.value : '' );
				var renderedBody = baseBody;

				if ( renderedBody.indexOf( '[adminmessage]' ) !== -1 ) {
					if ( rawAdminMsg.length > 0 ) {
						renderedBody = renderedBody.replace( /\[adminmessage\]/g, formattedAdminMsg );
					} else {
						var hintText = ( 'en' === lang )
							? ( ( window.SodastmaAdmin && SodastmaAdmin.i18n && SodastmaAdmin.i18n.messagePlaceholderHintEn ) || 'Your message will be inserted here...' )
							: ( ( window.SodastmaAdmin && SodastmaAdmin.i18n && SodastmaAdmin.i18n.messagePlaceholderHint ) || 'Ihre Nachricht wird an dieser Stelle eingefügt...' );
						var placeholderSpan = '<span class="sodastma-preview-placeholder-msg" style="display:inline-block; padding:4px 10px; background:#f1f5f9; border:1px dashed #94a3b8; border-radius:4px; color:#64748b; font-style:italic; font-size:13px;">💬 ' + hintText + '</span>';
						renderedBody = renderedBody.replace( /\[adminmessage\]/g, placeholderSpan );
					}
				} else if ( rawAdminMsg.length > 0 ) {
					// Fallback: Wenn Vorlage kein [adminmessage] hat, nach erstem Absatz einfügen
					if ( /<\/p>/i.test( renderedBody ) ) {
						renderedBody = renderedBody.replace( /<\/p>/i, '</p>\n<p>' + formattedAdminMsg + '</p>' );
					} else {
						renderedBody = '<p>' + formattedAdminMsg + '</p>\n' + renderedBody;
					}
				}

				var isHtml = ! isHtmlHidden || '1' === isHtmlHidden.value || /<(html|table|div|p)/i.test( renderedBody );
				if ( isHtml ) {
					previewBody.innerHTML = renderedBody;
				} else {
					previewBody.innerHTML = '<pre style="white-space:pre-wrap; font-family:inherit; margin:0;">' +
						renderedBody.replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' ) +
						'</pre>';
				}
			}
		};

		if ( templateSelect ) {
			templateSelect.addEventListener( 'change', function () {
				isHtmlManuallyEdited = false;
				if ( htmlResetBtn ) {
					htmlResetBtn.style.display = 'none';
				}
				updateEmailFields();
			} );
		}
		if ( localeSelect ) {
			localeSelect.addEventListener( 'change', function () {
				isHtmlManuallyEdited = false;
				if ( htmlResetBtn ) {
					htmlResetBtn.style.display = 'none';
				}
				updateEmailFields();
			} );
		}
		if ( subjectField ) {
			subjectField.addEventListener( 'input', updateDetailPreview );
		}
		if ( adminMessageField ) {
			adminMessageField.addEventListener( 'input', updateDetailPreview );
		}
		if ( messageField ) {
			messageField.addEventListener( 'input', function () {
				isHtmlManuallyEdited = true;
				if ( htmlResetBtn ) {
					htmlResetBtn.style.display = 'inline-block';
				}
				updateDetailPreview();
			} );
		}
		if ( htmlToggleBtn && htmlEditorWrap ) {
			htmlToggleBtn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				var isHidden = ( 'none' === htmlEditorWrap.style.display || '' === htmlEditorWrap.style.display );
				htmlEditorWrap.style.display = isHidden ? 'block' : 'none';
				var labelSpan = htmlToggleBtn.querySelector( 'span' );
				if ( labelSpan ) {
					labelSpan.textContent = isHidden
						? ( ( window.SodastmaAdmin && SodastmaAdmin.i18n && SodastmaAdmin.i18n.hideHtmlEditor ) || 'HTML-Quellcode verbergen' )
						: ( ( window.SodastmaAdmin && SodastmaAdmin.i18n && SodastmaAdmin.i18n.showHtmlEditor ) || 'HTML-Quellcode bearbeiten (optional)' );
				}
			} );
		}
		if ( htmlResetBtn ) {
			htmlResetBtn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				isHtmlManuallyEdited = false;
				htmlResetBtn.style.display = 'none';
				var type = templateSelect ? templateSelect.value : 'guest_dashboard_message';
				var lang = ( localeSelect && 'en_US' === localeSelect.value ) ? 'en' : 'de';
				if ( templatesData[ type ] && templatesData[ type ][ lang ] && messageField ) {
					messageField.value = templatesData[ type ][ lang ].body;
				}
				updateDetailPreview();
			} );
		}

		// Initialer Aufruf
		updateDetailPreview();

		// Aufklapper / Collapsible Steuerung für den E-Mail-Bereich
		var emailHeader  = document.getElementById( 'sodastma-email-block-header' );
		var emailHint    = document.getElementById( 'sodastma-email-collapsible-hint' );
		var emailTopLink = document.querySelector( '.sodastma-detail-card .links a[href="#sodastma-email-block"]' );

		var toggleEmailBlock = function ( forceOpen ) {
			var isOpen = emailBlock.classList.contains( 'is-open' );
			var shouldOpen = ( typeof forceOpen === 'boolean' ) ? forceOpen : ! isOpen;

			if ( shouldOpen ) {
				emailBlock.classList.add( 'is-open' );
				if ( emailHeader ) {
					emailHeader.setAttribute( 'aria-expanded', 'true' );
				}
				if ( emailHint ) {
					emailHint.textContent = ( window.SodastmaAdmin && SodastmaAdmin.i18n && SodastmaAdmin.i18n.collapse ) || 'Zuklappen';
				}
			} else {
				emailBlock.classList.remove( 'is-open' );
				if ( emailHeader ) {
					emailHeader.setAttribute( 'aria-expanded', 'false' );
				}
				if ( emailHint ) {
					emailHint.textContent = ( window.SodastmaAdmin && SodastmaAdmin.i18n && SodastmaAdmin.i18n.expand ) || 'Aufklappen';
				}
			}
			return shouldOpen;
		};

		if ( emailHeader ) {
			emailHeader.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				toggleEmailBlock();
			} );
			emailHeader.addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Enter' || e.key === ' ' ) {
					e.preventDefault();
					toggleEmailBlock();
				}
			} );
		}

		if ( emailTopLink ) {
			emailTopLink.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				toggleEmailBlock( true );
				emailBlock.scrollIntoView( { behavior: 'smooth', block: 'start' } );
				if ( adminMessageField ) {
					setTimeout( function () {
						adminMessageField.focus();
					}, 250 );
				}
			} );
		}

		if ( window.location.hash === '#sodastma-email-block' ) {
			toggleEmailBlock( true );
		}
	}

	// Tag +/- Stepper neben Anreise-/Abreise-Feldern: natives <input type="date"> lässt sich nur
	// ueber winzige Tag-/Monats-/Jahres-Segmente bedienen, was bei Admins oft wie "nicht änderbar"
	// wirkt -- die Pfeile bieten eine zusätzliche, robuste Ein-Klick-Alternative.
	document.addEventListener( 'click', function ( e ) {
		var stepBtn = e.target.closest( '.sodastma-date-step' );
		if ( ! stepBtn ) {
			return;
		}
		e.preventDefault();

		var wrap  = stepBtn.closest( '.sodastma-date-field' );
		var input = wrap ? wrap.querySelector( 'input[type="date"]' ) : null;
		if ( ! input ) {
			return;
		}

		var base = input.value ? new Date( input.value + 'T00:00:00' ) : new Date();
		base.setDate( base.getDate() + parseInt( stepBtn.dataset.step, 10 ) );

		var y = base.getFullYear();
		var m = String( base.getMonth() + 1 ).padStart( 2, '0' );
		var d = String( base.getDate() ).padStart( 2, '0' );
		input.value = y + '-' + m + '-' + d;
		input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	} );

	document.addEventListener( 'click', function ( e ) {
		var link = e.target.closest( '.sodastma-status-action' );
		if ( ! link ) {
			return;
		}

		var card   = link.closest( '.sodastma-detail-card' );
		var id     = card ? card.dataset.reservationId : null;
		var status = link.dataset.status;

		// Wenn das Status-Aktions-Modal auf der Seite vorhanden ist, übernimmt dieses für approved/rejected
		if ( 'cancelled' !== status && document.getElementById( 'sodastma-status-action-modal' ) ) {
			return;
		}

		e.preventDefault();

		var data = new FormData();
		data.append( 'action', 'sodastma_update_reservation_status' );
		data.append( 'nonce', SodastmaAdmin.nonce );
		data.append( 'id', id );
		data.append( 'status', status );

		fetch( SodastmaAdmin.ajaxUrl, { method: 'POST', body: data } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( res ) {
				if ( res.success ) {
					window.location.reload();
				}
			} );
	} );

	/**
	 * FilterRuleBuilder: blendet je nach gewählter "Art" (Preis/Gesperrt/Voraussetzung),
	 * "Bedingung" (WAS geprüft wird) und "Gültigkeit" (WANN die Regel aktiv ist) nur die jeweils
	 * sinnvollen Feldgruppen ein -- Bedingung und Gültigkeit sind unabhängige Konzepte (eine
	 * "Standard"-Gültigkeit kann z. B. mit einer Mindestaufenthalt-Bedingung kombiniert werden).
	 * Reine Anzeige-Logik, das Datenmodell bleibt unverändert (siehe Projekthandbuch.md
	 * Entscheidungslog "FilterRuleBuilder-Neuordnung").
	 */
	// #sodastma-rule-editor gezielt statt der Klasse .sodastma-filter-editor -- die "Kurze
	// Lücken"-Karte im Filtern-Tab trägt dieselbe Klasse mit eigenem <form>, ein generisches
	// querySelector(".sodastma-filter-editor form") träfe sonst (je nach DOM-Reihenfolge) das
	// falsche Formular und die gesamte Sichtbarkeits-Logik liefe ins Leere.
	var ruleForm = document.querySelector( '#sodastma-rule-editor form' );
	if ( ruleForm ) {
		var typeSelect      = ruleForm.querySelector( '[data-rule-type]' );
		var conditionSelect = ruleForm.querySelector( '[data-rule-condition]' );
		var validityRadios  = ruleForm.querySelectorAll( '[data-rule-validity]' );

		var getValidityMode = function () {
			var checked = ruleForm.querySelector( '[data-rule-validity]:checked' );
			return checked ? checked.value : 'default';
		};

		var updateConditionFields = function () {
			var cond = conditionSelect ? conditionSelect.value : 'always';
			ruleForm.querySelectorAll( '[data-cond]' ).forEach( function ( el ) {
				var conds = el.dataset.cond.split( ' ' );
				el.style.display = conds.indexOf( cond ) !== -1 ? '' : 'none';
			} );
		};

		var updateValidityState = function () {
			var mode = getValidityMode();
			ruleForm.querySelectorAll( '[data-hide-if-default]' ).forEach( function ( el ) {
				el.style.display = 'default' === mode ? 'none' : '';
			} );
			ruleForm.querySelectorAll( '[data-validity]' ).forEach( function ( el ) {
				el.style.display = el.dataset.validity === mode ? '' : 'none';
			} );
		};

		var updateTypeSections = function () {
			var type = typeSelect ? typeSelect.value : 'price';
			ruleForm.querySelectorAll( '[data-show-for]' ).forEach( function ( el ) {
				var types = el.dataset.showFor.split( ' ' );
				el.style.display = types.indexOf( type ) !== -1 ? '' : 'none';
			} );
			if ( conditionSelect ) {
				var firstVisible = null;
				Array.prototype.forEach.call( conditionSelect.options, function ( opt ) {
					var types = ( opt.dataset.types || '' ).split( ' ' );
					opt.hidden = types.indexOf( type ) === -1;
					if ( ! opt.hidden && ! firstVisible ) {
						firstVisible = opt.value;
					}
				} );
				if ( conditionSelect.selectedOptions[ 0 ] && conditionSelect.selectedOptions[ 0 ].hidden && firstVisible ) {
					conditionSelect.value = firstVisible;
				}
			}
			updateConditionFields();
			updateValidityState();
		};

		if ( typeSelect ) {
			typeSelect.addEventListener( 'change', updateTypeSections );
		}
		if ( conditionSelect ) {
			conditionSelect.addEventListener( 'change', updateConditionFields );
		}
		validityRadios.forEach( function ( radio ) {
			radio.addEventListener( 'change', updateValidityState );
		} );

		ruleForm.querySelectorAll( '.sodastma-tax-preset-chip' ).forEach( function ( chip ) {
			chip.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				var rate = chip.dataset.rate;
				var taxInput = ruleForm.querySelector( 'input[name="tax_rate"]' );
				if ( taxInput ) {
					taxInput.value = rate;
					taxInput.focus();
				}
			} );
		} );

		// Auto-Vorschlag für die Positionserklärung (Beschreibung/Berechnung) -- füllt das Feld nur,
		// wenn es noch leer ist, überschreibt nie bestehenden Text (siehe Projekthandbuch.md,
		// Entscheidungslog 2026-10-28 "Positionserklärungen"). Kein Vorschlag für das Englisch-Feld,
		// gleiches Verhalten wie beim "Label (Englisch)"-Feld -- rein manuell.
		var descriptionField = ruleForm.querySelector( '#sodastma-rule-description' );
		var effectSelect     = ruleForm.querySelector( 'select[name="effect"]' );
		var modeSelect       = ruleForm.querySelector( 'select[name="calculation_mode"]' );
		var amountInput      = ruleForm.querySelector( 'input[name="amount"]' );
		var replaceNotice    = document.getElementById( 'sodastma-rule-replace-notice' );

		// [basic_price] löst bereits auf den vollständig formatierten Betrag inkl. Währungssymbol auf
		// (Sodastma_Ajax::format_price(), z. B. "5,00 €") -- kein zusätzliches "Euro" im Text anhängen.
		var SUGGESTION_BY_MODE = {
			fixed:            { addon: 'Einmaliger Zuschlag von [basic_price]', discount: 'Einmaliger Nachlass von [basic_price]' },
			per_night:        { addon: 'Zuschlag von [basic_price] pro Übernachtung', discount: 'Nachlass von [basic_price] pro Übernachtung' },
			per_person:       { addon: 'Zuschlag von [basic_price] pro Person und Übernachtung', discount: 'Nachlass von [basic_price] pro Person und Übernachtung' },
			per_extra_person: { addon: 'Zuschlag von [basic_price] ab der 2. Person, pro Übernachtung', discount: 'Nachlass von [basic_price] ab der 2. Person, pro Übernachtung' }
		};

		// "Leer ODER noch unverändert von uns selbst gesetzt" -- ein bloßes "ist das Feld leer"
		// reicht nicht: der erste change (z. B. "Wirkung" anklicken, noch bevor die gewünschte
		// Berechnungsart gewählt ist) würde sonst einen Vorschlag auf Basis des noch nicht final
		// gewählten calculation_mode einfrieren, den ein späterer change am selben Feld wegen des
		// "nie überschreiben"-Schutzes nicht mehr korrigieren könnte. data-auto-filled unterscheidet
		// daher "von uns generiert" (darf weiter aktualisiert werden) von "Admin hat getippt" (nie
		// anfassen) -- programmatisches Setzen von .value löst keine eigenen input-Events aus.
		var updateSuggestion = function () {
			if ( ! descriptionField ) {
				return;
			}
			var isEmpty      = '' === descriptionField.value.trim();
			var isAutoFilled = '1' === descriptionField.dataset.autoFilled;
			if ( ! isEmpty && ! isAutoFilled ) {
				return;
			}

			var effect     = effectSelect ? effectSelect.value : 'addon';
			var mode       = modeSelect ? modeSelect.value : 'per_night';
			var suggestion = '';

			if ( 'replace' === effect ) {
				// calculation_mode ist für "Grundpreis ersetzen" ohne Wirkung (class-rate-calculator.php
				// nutzt dort immer direkt den Betrag) -- ein Fall für alle Berechnungsarten.
				suggestion = 'Abweichender Grundpreis: [basic_price] pro Übernachtung';
			} else if ( 'percentage' === mode ) {
				// Der Prozentsatz ist hier bereits bekannt (Admin tippt ihn gerade ein) -- direkt als
				// Zahl statt als Platzhalter einsetzen, da es keinen [percentage]-Platzhalter gibt.
				var amount = amountInput ? ( parseFloat( amountInput.value ) || 0 ) : 0;
				suggestion = ( 'discount' === effect ? 'Nachlass' : 'Zuschlag' ) + ' von ' + amount + '% auf den Zwischenbetrag';
			} else if ( SUGGESTION_BY_MODE[ mode ] ) {
				suggestion = SUGGESTION_BY_MODE[ mode ][ 'discount' === effect ? 'discount' : 'addon' ];
			}

			if ( suggestion ) {
				descriptionField.value = suggestion;
				descriptionField.dataset.autoFilled = '1';
			}
		};

		var updateReplaceNotice = function () {
			if ( ! replaceNotice ) {
				return;
			}
			replaceNotice.style.display = ( effectSelect && 'replace' === effectSelect.value ) ? '' : 'none';
		};

		if ( descriptionField ) {
			descriptionField.addEventListener( 'input', function () {
				descriptionField.dataset.autoFilled = '0';
			} );
			[ effectSelect, modeSelect, amountInput ].forEach( function ( el ) {
				if ( el ) {
					el.addEventListener( 'change', updateSuggestion );
				}
			} );
		}
		if ( effectSelect ) {
			effectSelect.addEventListener( 'change', updateReplaceNotice );
		}

		updateTypeSections();
	}

	/**
	 * Form Template Editor & Live Validation:
	 * Tag-Katalog Klick-Einfügen, Echtzeit-Prüfung von Pflichtfeldern und Syntax,
	 * Standard-Vorlage wiederherstellen und Live-Vorschau.
	 */
	var editor = document.getElementById( 'sodastma-form-template-editor' );
	if ( editor ) {
		var validatorBox      = document.getElementById( 'sodastma-form-validator' );
		var validatorTitle    = validatorBox ? validatorBox.querySelector( '.validator-title' ) : null;
		var validatorMessages = document.getElementById( 'sodastma-validator-messages' );
		var resetBtn          = document.getElementById( 'sodastma-btn-reset-template' );
		var previewBtn        = document.getElementById( 'sodastma-btn-toggle-preview' );
		var previewBox        = document.getElementById( 'sodastma-form-preview-box' );
		var previewRender     = document.getElementById( 'sodastma-form-preview-render' );

		function insertAtCursor( textarea, textToInsert ) {
			var start = textarea.selectionStart;
			var end   = textarea.selectionEnd;
			var text  = textarea.value;

			textarea.value = text.substring( 0, start ) + textToInsert + text.substring( end );
			textarea.selectionStart = textarea.selectionEnd = start + textToInsert.length;
			textarea.focus();
			validate();
		}

		document.querySelectorAll( '.tag-insert-btn' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var tag = btn.dataset.insert;
				if ( tag ) {
					insertAtCursor( editor, tag );
				}
			} );
		} );

		function validate() {
			if ( ! validatorBox ) {
				return;
			}
			var val = editor.value;

			var hasArrival   = /\[(arrival|date-from)\b/i.test( val );
			var hasDeparture = /\[(departure|date-to)\b/i.test( val );
			var hasName      = /\[(name|thename)\b/i.test( val ) || val.indexOf( 'name="guest_name"' ) !== -1;
			var hasEmail     = /\[email\b/i.test( val ) || val.indexOf( 'name="guest_email"' ) !== -1;
			var hasSubmit    = /\[submit\b/i.test( val ) || val.indexOf( 'type="submit"' ) !== -1;
			var hasPrice     = /\[(price|show_price)\b/i.test( val );

			function setPill( name, ok, isWarning ) {
				var pill = validatorBox.querySelector( '.check-pill[data-field="' + name + '"]' );
				if ( ! pill ) return;
				pill.classList.remove( 'checked', 'missing', 'warning' );
				var icon = pill.querySelector( '.icon' );
				if ( ok ) {
					pill.classList.add( 'checked' );
					if ( icon ) icon.textContent = '✓';
				} else if ( isWarning ) {
					pill.classList.add( 'warning' );
					if ( icon ) icon.textContent = '!';
				} else {
					pill.classList.add( 'missing' );
					if ( icon ) icon.textContent = '✕';
				}
			}

			setPill( 'arrival', hasArrival, false );
			setPill( 'departure', hasDeparture, false );
			setPill( 'name', hasName, false );
			setPill( 'email', hasEmail, false );
			setPill( 'submit', hasSubmit, false );
			setPill( 'price', hasPrice, true );

			var i18n = ( window.SodastmaAdmin && SodastmaAdmin.i18n ) || {};
			var errors   = [];
			var warnings = [];

			if ( ! hasArrival ) errors.push( i18n.missingArrival || 'Anreise-Feld ([arrival]) fehlt im Formular.' );
			if ( ! hasDeparture ) errors.push( i18n.missingDeparture || 'Abreise-Feld ([departure]) fehlt im Formular.' );
			if ( ! hasName ) errors.push( i18n.missingName || 'Name-Feld ([name]) fehlt im Formular.' );
			if ( ! hasEmail ) errors.push( i18n.missingEmail || 'E-Mail-Feld ([email]) fehlt im Formular.' );
			if ( ! hasSubmit ) errors.push( i18n.missingSubmit || 'Absende-Button ([submit]) fehlt im Formular.' );
			if ( ! hasPrice ) warnings.push( i18n.missingPrice || 'Live-Preisanzeige ([price]) ist nicht eingebunden.' );

			var rowsOpen = ( val.match( /\[row\]/gi ) || [] ).length;
			var rowsClose = ( val.match( /\[\/row\]/gi ) || [] ).length;
			if ( rowsOpen !== rowsClose ) {
				errors.push( 'Ungleiche Anzahl von [row] (' + rowsOpen + ') und [/row] (' + rowsClose + ').' );
			}

			var colsOpen = ( val.match( /\[col\b[^\]]*\]/gi ) || [] ).length;
			var colsClose = ( val.match( /\[\/col\]/gi ) || [] ).length;
			if ( colsOpen !== colsClose ) {
				errors.push( 'Ungleiche Anzahl von [col] (' + colsOpen + ') und [/col] (' + colsClose + ').' );
			}

			var isValid = errors.length === 0;
			validatorBox.classList.remove( 'is-valid', 'is-invalid' );
			validatorBox.classList.add( isValid ? 'is-valid' : 'is-invalid' );

			if ( validatorTitle ) {
				validatorTitle.textContent = isValid
					? ( i18n.formValid || 'Formular ist gültig und einsatzbereit' )
					: ( i18n.formInvalid || 'Achtung: Erforderliche Pflichtfelder oder Tags fehlen' );
			}

			if ( validatorMessages ) {
				var msgHtml = '';
				errors.forEach( function ( err ) {
					msgHtml += '<p class="msg-error">• ' + err + '</p>';
				} );
				warnings.forEach( function ( warn ) {
					msgHtml += '<p class="msg-warning">• ' + warn + '</p>';
				} );
				validatorMessages.innerHTML = msgHtml;
			}

			if ( previewBox && previewBox.style.display !== 'none' ) {
				renderPreview();
			}
		}

		editor.addEventListener( 'input', validate );

		if ( resetBtn ) {
			resetBtn.addEventListener( 'click', function () {
				var confirmMsg = ( window.SodastmaAdmin && SodastmaAdmin.i18n && SodastmaAdmin.i18n.confirmResetTemplate ) || 'Standard-Vorlage wirklich laden? Aktuelle Änderungen im Editor werden überschrieben.';
				if ( confirm( confirmMsg ) ) {
					editor.value = editor.dataset.default || '';
					validate();
				}
			} );
		}

		function escapeHtml( str ) {
			if ( ! str ) return '';
			var d = document.createElement( 'div' );
			d.textContent = str;
			return d.innerHTML;
		}

		function renderCustomFieldPreview( field ) {
			var i18n = ( window.SodastmaAdmin && SodastmaAdmin.i18n ) || {};
			var label = field.label || ( ( i18n.customField || 'Benutzerdefiniertes Feld' ) + ' #' + field.id );
			var reqStar = field.required ? ' <span style="color:var(--danger);font-weight:bold;">*</span>' : '';
			var addonBadge = '';
			if ( field.price_addon && parseFloat( field.price_addon ) > 0 ) {
				var formattedPrice = parseFloat( field.price_addon ).toFixed( 2 ).replace( '.', ',' ) + ' €';
				addonBadge = ' <span style="font-size:12px;color:var(--ink-muted);font-weight:normal;">(+' + formattedPrice + ')</span>';
			}
			var help = field.help_text ? '<span style="font-size:12px;color:var(--ink-muted);display:block;margin-top:2px;">' + escapeHtml( field.help_text ) + '</span>' : '';

			if ( field.field_type === 'checkbox' ) {
				return '<div style="display:flex;align-items:flex-start;gap:8px;padding:4px 0;margin-bottom:6px;">' +
					'<input type="checkbox" style="margin-top:3px;"/>' +
					'<label style="font-size:13px;font-weight:500;">' + escapeHtml( label ) + reqStar + addonBadge + help + '</label>' +
				'</div>';
			} else if ( field.field_type === 'select' ) {
				var optsHtml = '<option value="">–</option>';
				if ( field.options && field.options.length ) {
					field.options.forEach( function ( opt ) {
						var optAddon = ( opt.price_addon && parseFloat( opt.price_addon ) > 0 )
							? ' (+' + parseFloat( opt.price_addon ).toFixed( 2 ).replace( '.', ',' ) + ' €)'
							: '';
						optsHtml += '<option>' + escapeHtml( opt.label + optAddon ) + '</option>';
					} );
				}
				return '<div style="display:flex;flex-direction:column;gap:4px;margin-bottom:10px;">' +
					'<label style="font-weight:500;font-size:13px;">' + escapeHtml( label ) + reqStar + addonBadge + '</label>' +
					'<select style="height:36px;border:1px solid var(--border);border-radius:4px;padding:0 8px;">' + optsHtml + '</select>' +
					help +
				'</div>';
			} else {
				return '<div style="display:flex;flex-direction:column;gap:4px;margin-bottom:10px;">' +
					'<label style="font-weight:500;font-size:13px;">' + escapeHtml( label ) + reqStar + addonBadge + '</label>' +
					'<input type="text" readonly style="height:36px;border:1px solid var(--border);border-radius:4px;padding:0 8px;background:var(--surface-100);" placeholder="' + escapeHtml( label ) + '"/>' +
					help +
				'</div>';
			}
		}

		function renderPreview() {
			if ( ! previewRender ) return;
			var i18n = ( window.SodastmaAdmin && SodastmaAdmin.i18n ) || {};
			var lblArrival = i18n.arrival || 'Anreise';
			var lblDeparture = i18n.departure || 'Abreise';
			var lblAdults = i18n.adults || 'Erwachsene';
			var lblChildren = i18n.children || 'Kinder';
			var lblName = i18n.name || 'Name';
			var lblNights = i18n.nightsSample || '(4 Nächte)';
			var customFieldsList = ( window.SodastmaAdmin && SodastmaAdmin.customFields ) || [];
			var customFieldsMap = {};
			customFieldsList.forEach( function ( cf ) {
				customFieldsMap[ String( cf.id ) ] = cf;
			} );

			var content = editor.value;
			var sim = content
				.replace( /\[row\]/gi, '<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">' )
				.replace( /\[\/row\]/gi, '</div>' )
				.replace( /\[col\s+span="2"\]/gi, '<div style="grid-column:span 2;">' )
				.replace( /\[col\]/gi, '<div>' )
				.replace( /\[\/col\]/gi, '</div>' )
				.replace( /\[(price|show_price\b[^\]]*)\]/gi, '<div style="font-size:20px;font-weight:bold;color:var(--brand);text-align:right;border-bottom:1px solid var(--border);padding-bottom:6px;margin-bottom:12px;">266,00 € <span style="font-size:13px;color:var(--ink-muted);font-weight:normal;">' + lblNights + '</span></div>' )
				.replace( /\[(arrival|date-from\b[^\]]*)\]/gi, '<div style="display:flex;flex-direction:column;gap:4px;"><label style="font-weight:500;font-size:13px;">' + lblArrival + ' <span style="color:var(--danger);font-weight:bold;">*</span></label><input type="text" value="02.02.2027" readonly style="height:36px;border:1px solid var(--border);border-radius:4px;padding:0 8px;background:var(--surface-100);"/></div>' )
				.replace( /\[(departure|date-to\b[^\]]*)\]/gi, '<div style="display:flex;flex-direction:column;gap:4px;"><label style="font-weight:500;font-size:13px;">' + lblDeparture + ' <span style="color:var(--danger);font-weight:bold;">*</span></label><input type="text" value="06.02.2027" readonly style="height:36px;border:1px solid var(--border);border-radius:4px;padding:0 8px;background:var(--surface-100);"/></div>' )
				.replace( /\[(adults\b[^\]]*|persons\b[^\]]*)\]/gi, '<div style="display:flex;flex-direction:column;gap:4px;"><label style="font-weight:500;font-size:13px;">' + lblAdults + ' <span style="color:var(--danger);font-weight:bold;">*</span></label><select style="height:36px;border:1px solid var(--border);border-radius:4px;padding:0 8px;"><option>2</option></select></div>' )
				.replace( /\[(children\b[^\]]*|childs\b[^\]]*)\]/gi, '<div style="display:flex;flex-direction:column;gap:4px;"><label style="font-weight:500;font-size:13px;">' + lblChildren + '</label><select style="height:36px;border:1px solid var(--border);border-radius:4px;padding:0 8px;"><option>0</option></select></div>' )
				.replace( /\[(name|thename)\b[^\]]*\]/gi, '<div style="display:flex;flex-direction:column;gap:4px;"><label style="font-weight:500;font-size:13px;">' + lblName + ' <span style="color:var(--danger);font-weight:bold;">*</span></label><input type="text" placeholder="Max Mustermann" style="height:36px;border:1px solid var(--border);border-radius:4px;padding:0 8px;"/></div>' )
				.replace( /\[email\b[^\]]*\]/gi, '<div style="display:flex;flex-direction:column;gap:4px;"><label style="font-weight:500;font-size:13px;">E-Mail <span style="color:var(--danger);font-weight:bold;">*</span></label><input type="email" placeholder="max@example.de" style="height:36px;border:1px solid var(--border);border-radius:4px;padding:0 8px;"/></div>' )
				.replace( /\[(street|address)\b[^\]]*\]/gi, '<div style="display:flex;flex-direction:column;gap:4px;"><label style="font-weight:500;font-size:13px;">Straße und Hausnummer</label><input type="text" placeholder="Musterstr. 12" style="height:36px;border:1px solid var(--border);border-radius:4px;padding:0 8px;"/></div>' )
				.replace( /\[(zip|postcode)\b[^\]]*\]/gi, '<div style="display:flex;flex-direction:column;gap:4px;"><label style="font-weight:500;font-size:13px;">Postleitzahl</label><input type="text" placeholder="87724" style="height:36px;border:1px solid var(--border);border-radius:4px;padding:0 8px;"/></div>' )
				.replace( /\[city\b[^\]]*\]/gi, '<div style="display:flex;flex-direction:column;gap:4px;"><label style="font-weight:500;font-size:13px;">Stadt</label><input type="text" placeholder="Ottobeuren" style="height:36px;border:1px solid var(--border);border-radius:4px;padding:0 8px;"/></div>' )
				.replace( /\[country\b[^\]]*\]/gi, '<div style="display:flex;flex-direction:column;gap:4px;"><label style="font-weight:500;font-size:13px;">Land</label><select style="height:36px;border:1px solid var(--border);border-radius:4px;padding:0 8px;"><option>Deutschland</option></select></div>' )
				.replace( /\[message\b[^\]]*\]/gi, '<div style="display:flex;flex-direction:column;gap:4px;"><label style="font-weight:500;font-size:13px;">Nachricht / Anmerkungen</label><textarea rows="2" style="border:1px solid var(--border);border-radius:4px;padding:6px 8px;"></textarea></div>' )
				.replace( /\[section\s+title="([^"]+)"\]/gi, '<div style="border-top:1px solid var(--border);margin:16px 0 10px;padding-top:10px;"><strong style="font-size:12px;text-transform:uppercase;color:var(--ink-muted);">$1</strong></div>' )
				.replace( /\[(?:custom|custom_field)\s+id=["']?(\d+)["']?[^\]]*\]/gi, function ( match, id ) {
					var cf = customFieldsMap[ id ];
					if ( cf ) {
						return renderCustomFieldPreview( cf );
					}
					return '<div style="display:flex;align-items:center;gap:8px;padding:4px 0;"><input type="checkbox"/> <span style="font-size:13px;font-weight:500;">' + ( i18n.customField || 'Benutzerdefiniertes Feld' ) + ' #' + id + '</span></div>';
				} )
				.replace( /\[custom_fields\b[^\]]*\]/gi, function () {
					if ( customFieldsList.length > 0 ) {
						var allHtml = '';
						customFieldsList.forEach( function ( cf ) {
							allHtml += renderCustomFieldPreview( cf );
						} );
						return allHtml;
					}
					return '<div style="padding:6px 0;color:var(--ink-muted);font-style:italic;font-size:13px;">[' + ( i18n.noCustomFieldsPreview || 'Keine benutzerdefinierten Felder definiert' ) + ']</div>';
				} )
				.replace( /\[submit(?:\s+label="([^"]+)"|\s+([^\]]+))?\]/gi, '<div style="display:flex;justify-content:space-between;align-items:center;margin-top:16px;flex-wrap:wrap;gap:8px;"><span style="font-size:12px;color:var(--ink-muted);"><span style="color:var(--danger);font-weight:bold;">*</span> Pflichtfelder</span><button type="button" class="btn btn-primary" style="height:38px;padding:0 16px;">$1$2</button></div>' );

			previewRender.innerHTML = sim;
		}

		if ( previewBtn && previewBox ) {
			previewBtn.addEventListener( 'click', function () {
				var isHidden = previewBox.style.display === 'none';
				previewBox.style.display = isHidden ? 'block' : 'none';
				previewBtn.textContent = isHidden ? 'Live-Vorschau ausblenden' : 'Live-Vorschau anzeigen';
				if ( isHidden ) {
					renderPreview();
				}
			} );
		}
	}

	/**
	 * Reservierung bearbeiten: Zusatzfelder dynamisch hinzufügen und entfernen.
	 */
	var editForm = document.querySelector( '.sodastma-edit-form' );
	if ( editForm ) {
		var addBtn       = document.getElementById( 'sodastma-add-field-btn' );
		var selectField  = document.getElementById( 'sodastma-add-field-select' );
		var activeList   = document.getElementById( 'sodastma-active-fields-list' );
		var pool         = document.getElementById( 'sodastma-custom-fields-pool' );
		var emptyHint    = document.getElementById( 'sodastma-no-custom-fields-hint' );
		var badgeCounter = document.getElementById( 'sodastma-active-fields-count' );

		function updateState() {
			var visibleRows = activeList ? activeList.querySelectorAll( '.sodastma-custom-field-row' ) : [];
			if ( badgeCounter ) {
				badgeCounter.textContent = visibleRows.length;
			}
			if ( emptyHint ) {
				emptyHint.style.display = visibleRows.length === 0 ? 'block' : 'none';
			}
			if ( selectField && addBtn ) {
				var availableOptions = selectField.querySelectorAll( 'option:not([data-placeholder])' );
				if ( availableOptions.length === 0 ) {
					addBtn.disabled = true;
					selectField.disabled = true;
					if ( ! selectField.querySelector( 'option[data-placeholder]' ) ) {
						var ph = document.createElement( 'option' );
						ph.value = '';
						ph.disabled = true;
						ph.selected = true;
						ph.dataset.placeholder = '1';
						ph.textContent = 'Alle verfügbaren Felder bereits hinzugefügt';
						selectField.appendChild( ph );
					}
				} else {
					var ph = selectField.querySelector( 'option[data-placeholder]' );
					if ( ph ) {
						ph.remove();
					}
					addBtn.disabled = false;
					selectField.disabled = false;
				}
			}
		}

		if ( addBtn && selectField && activeList ) {
			addBtn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				var fieldId = selectField.value;
				if ( ! fieldId ) return;

				var poolRow = pool ? pool.querySelector( '[data-field-id="' + fieldId + '"]' ) : null;
				if ( poolRow ) {
					// In die aktive Liste verschieben
					activeList.appendChild( poolRow );
					poolRow.style.display = 'flex';

					// Alle Inputs enablen
					var inputs = poolRow.querySelectorAll( 'input, select, textarea' );
					inputs.forEach( function ( input ) {
						input.disabled = false;
						if ( 'checkbox' === input.type ) {
							input.checked = true;
						}
					} );

					// Option aus dem Dropdown entfernen
					var opt = selectField.querySelector( 'option[value="' + fieldId + '"]' );
					if ( opt ) {
						opt.remove();
					}

					updateState();
				}
			} );
		}

		if ( activeList ) {
			activeList.addEventListener( 'click', function ( e ) {
				var removeBtn = e.target.closest( '.sodastma-remove-field-btn' );
				if ( ! removeBtn ) return;
				e.preventDefault();

				var row = removeBtn.closest( '.sodastma-custom-field-row' );
				if ( ! row ) return;

				var fieldId    = row.dataset.fieldId;
				var fieldLabel = row.dataset.fieldLabel || ( 'Feld #' + fieldId );

				// Zurück in den Pool verschieben
				if ( pool ) {
					pool.appendChild( row );
				}
				row.style.display = 'none';

				// Inputs disablen und leeren
				var inputs = row.querySelectorAll( 'input, select, textarea' );
				inputs.forEach( function ( input ) {
					input.disabled = true;
					if ( 'checkbox' === input.type ) {
						input.checked = false;
					} else {
						input.value = '';
					}
				} );

				// Option im Dropdown wiederherstellen
				if ( selectField ) {
					var newOpt = document.createElement( 'option' );
					newOpt.value = fieldId;
					newOpt.textContent = fieldLabel;
					selectField.appendChild( newOpt );
				}

				updateState();
			} );
		}

		updateState();
	}

	/**
	 * Dashboard Reservierungsliste: Sticky Horizontal-Scrollbar
	 * Wenn das Dashboard schmal ist und die Liste überläuft, synchronisiert eine
	 * sticky am unteren Bildschirmrand fixierte Scrollbar den horizontalen Scrollzustand.
	 */
	(function () {
		var wrapper = document.querySelector( '.sodastma-list-scroll-wrapper' );
		var list    = document.querySelector( '.sodastma-list' );
		var sticky  = document.querySelector( '.sodastma-list-sticky-scroll' );
		if ( ! list || ! sticky ) {
			return;
		}
		var content = sticky.querySelector( '.sodastma-list-sticky-scroll-content' );

		var isSyncing = false;
		sticky.addEventListener( 'scroll', function () {
			if ( ! isSyncing ) {
				isSyncing = true;
				list.scrollLeft = sticky.scrollLeft;
				isSyncing = false;
			}
		} );

		list.addEventListener( 'scroll', function () {
			if ( ! isSyncing ) {
				isSyncing = true;
				sticky.scrollLeft = list.scrollLeft;
				isSyncing = false;
			}
		} );

		function updateScrollbar() {
			var hasOverflow = list.scrollWidth > list.clientWidth + 2;
			sticky.style.display = hasOverflow ? 'block' : 'none';
			if ( wrapper ) {
				if ( hasOverflow ) {
					wrapper.classList.add( 'has-sticky-scroll' );
				} else {
					wrapper.classList.remove( 'has-sticky-scroll' );
				}
			}
			if ( content ) {
				content.style.width = list.scrollWidth + 'px';
			}
			sticky.scrollLeft = list.scrollLeft;
		}

		updateScrollbar();
		window.addEventListener( 'resize', updateScrollbar );
		if ( 'ResizeObserver' in window ) {
			new ResizeObserver( updateScrollbar ).observe( list );
		}
	})();

	/**
	 * BookingTimeline: 2-Klick Buchungs-Auswahl (Startdatum bis Enddatum) mit blauer Buchungsvorschau.
	 * Übernimmt die Datumswerte und die ausgewählte Einheit in "Neue Buchung".
	 */
	(function () {
		var timelines = document.querySelectorAll( '.sodastma-timeline' );
		if ( ! timelines.length ) {
			return;
		}

		timelines.forEach( function ( timeline ) {
			var state = null;
			var checkinFraction  = parseFloat( timeline.dataset.checkinFraction ) || 0;
			var checkoutFraction = parseFloat( timeline.dataset.checkoutFraction ) || 0;

			function clearPreview() {
				if ( state && state.previewBar ) {
					state.previewBar.remove();
				}
				timeline.querySelectorAll( '.sodastma-timeline-slot.is-selected' ).forEach( function ( el ) {
					el.classList.remove( 'is-selected' );
				} );
				state = null;
			}

			// colEnd entspricht hier der Gridspalte des Abreisetags selbst (wie bei den PHP-
			// gerenderten Buchungsbalken) -- die Spanne wird um 1 erweitert, damit der Abreisetag
			// als volle Spalte mitgezeichnet und dann per clip-path auf den Anteil bis Check-out
			// zurückgeschnitten wird (statt ihn wie bisher komplett auszusparen).
			function ensurePreviewBar( row, colStart, colEnd, labelText ) {
				if ( ! state.previewBar ) {
					var bar = document.createElement( 'div' );
					bar.className = 'sodastma-timeline-bar b-selection caption-strong';
					timeline.appendChild( bar );
					state.previewBar = bar;
				}
				var endLine  = colEnd + 1;
				var spanCols = Math.max( 1, endLine - colStart );
				var leftInsetPct  = Math.round( ( checkinFraction / spanCols ) * 10000 ) / 100;
				var rightInsetPct = Math.round( ( ( 1 - checkoutFraction ) / spanCols ) * 10000 ) / 100;

				state.previewBar.style.gridRow = row;
				state.previewBar.style.gridColumn = colStart + ' / ' + endLine;
				state.previewBar.style.clipPath = 'inset(0 ' + rightInsetPct + '% 0 ' + leftInsetPct + '% round var(--radius-sm))';
				state.previewBar.style.paddingLeft = 'calc(10px + ' + leftInsetPct + '%)';
				state.previewBar.style.paddingRight = 'calc(10px + ' + rightInsetPct + '%)';
				state.previewBar.textContent = labelText;
			}

			timeline.addEventListener( 'click', function ( e ) {
				var slot = e.target.closest( '.sodastma-timeline-slot' );
				if ( ! slot ) {
					return;
				}

				var resId    = slot.dataset.resourceId;
				var unitId   = slot.dataset.unitId;
				var date     = slot.dataset.date;
				var dateFmt  = slot.dataset.dateFormatted || date;
				var col      = parseInt( slot.dataset.col, 10 );
				var row      = slot.dataset.row;

				// Klick 1: Startdatum (oder Wechsel der Einheit/Ressource)
				if ( ! state || state.unitId !== unitId || state.resourceId !== resId ) {
					clearPreview();
					state = {
						resourceId: resId,
						unitId: unitId,
						unitLabel: slot.dataset.unitLabel,
						row: row,
						startCol: col,
						startDate: date,
						startDateFormatted: dateFmt,
						previewBar: null
					};
					slot.classList.add( 'is-selected' );
					var newStayLabel = ( window.SodastmaAdmin && window.SodastmaAdmin.i18n && window.SodastmaAdmin.i18n.newStay ) || '+ Neuer Aufenthalt';
					ensurePreviewBar( row, col, col + 1, newStayLabel + ' (' + dateFmt + ')' );
					return;
				}

				// Klick 2: Enddatum in derselben Einheit!
				var arrivalDate   = state.startDate;
				var departureDate = date;
				var colA          = state.startCol;
				var colB          = col;

				if ( arrivalDate > departureDate ) {
					var tmpDate   = arrivalDate;
					arrivalDate   = departureDate;
					departureDate = tmpDate;
					var tmpCol    = colA;
					colA          = colB;
					colB          = tmpCol;
				} else if ( arrivalDate === departureDate ) {
					var dObj = new Date( arrivalDate );
					dObj.setDate( dObj.getDate() + 1 );
					departureDate = dObj.toISOString().slice( 0, 10 );
					colB = colA + 1;
				}

				// Vorschau-Balken anzeigen
				var newStayLabel2 = ( window.SodastmaAdmin && window.SodastmaAdmin.i18n && window.SodastmaAdmin.i18n.newStay ) || '+ Neuer Aufenthalt';
				ensurePreviewBar( row, colA, Math.max( colA + 1, colB ), newStayLabel2 + ' (' + arrivalDate + ' – ' + departureDate + ')' );

				// Weiterleitung nach "Neuer Aufenthalt" mit übernommenen Werten
				var targetUrl = 'admin.php?page=sodastma-reservation-new' +
					'&resource_id=' + encodeURIComponent( resId ) +
					'&arrival=' + encodeURIComponent( arrivalDate ) +
					'&departure=' + encodeURIComponent( departureDate );

				if ( unitId ) {
					targetUrl += '&unit_id=' + encodeURIComponent( unitId );
				}

				setTimeout( function () {
					window.location.href = targetUrl;
				}, 120 );
			} );

			// Dynamische Vorschau beim Bewegen der Maus über Tage der gleichen Zeile
			timeline.addEventListener( 'mouseover', function ( e ) {
				if ( ! state ) {
					return;
				}
				var slot = e.target.closest( '.sodastma-timeline-slot' );
				if ( ! slot || slot.dataset.unitId !== state.unitId || slot.dataset.resourceId !== state.resourceId ) {
					return;
				}

				var hoverCol     = parseInt( slot.dataset.col, 10 );
				var hoverDate    = slot.dataset.date;
				var hoverDateFmt = slot.dataset.dateFormatted || hoverDate;

				var colStart = Math.min( state.startCol, hoverCol );
				var colEnd   = Math.max( state.startCol, hoverCol );
				if ( colStart === colEnd ) {
					colEnd = colStart + 1;
				}

				var dateA = state.startDate <= hoverDate ? state.startDateFormatted : hoverDateFmt;
				var dateB = state.startDate <= hoverDate ? hoverDateFmt : state.startDateFormatted;

				var newStayLabelHover = ( window.SodastmaAdmin && window.SodastmaAdmin.i18n && window.SodastmaAdmin.i18n.newStay ) || '+ Neuer Aufenthalt';
				ensurePreviewBar( state.row, colStart, colEnd, newStayLabelHover + ' (' + dateA + ' – ' + dateB + ')' );
			} );

			// Escape bricht die Auswahl ab
			document.addEventListener( 'keydown', function ( e ) {
				if ( 'Escape' === e.key && state ) {
					clearPreview();
				}
			} );
		} );
	})();

	/**
	 * Shortcode-Generator (Einstellungen → Shortcodes, siehe shortcode-helper.php): baut den
	 * [sodastma_booking]/[sodastma_availability]-Shortcode live aus den gewählten Optionen zusammen.
	 * Rein clientseitig -- liest die Ressourcenliste direkt aus den bereits vom Server gerenderten
	 * Checkboxen aus, keine Ajax-Anfrage nötig.
	 */
	(function () {
		var builder = document.getElementById( 'sodastma-shortcode-builder' );
		if ( ! builder ) {
			return;
		}

		var resourceChecks  = Array.prototype.slice.call( builder.querySelectorAll( '.sodastma-sc-resource' ) );
		var layoutField      = document.getElementById( 'sodastma-sc-layout-field' );
		var descriptionField = document.getElementById( 'sodastma-sc-description-field' );
		var monthsField      = document.getElementById( 'sodastma-sc-months-field' );
		var priceField       = document.getElementById( 'sodastma-sc-price-field' );
		var showDescription  = document.getElementById( 'sodastma-sc-show-description' );
		var hidePriceCheck   = document.getElementById( 'sodastma-sc-hide-price' );
		var monthsInput      = document.getElementById( 'sodastma-sc-months' );
		var themeSelect      = document.getElementById( 'sodastma-sc-theme' );
		var widthSelect      = document.getElementById( 'sodastma-sc-width' );
		var langSwitch       = document.getElementById( 'sodastma-sc-lang-switch' );
		var output           = document.getElementById( 'sodastma-sc-output' );
		var copyBtn          = document.getElementById( 'sodastma-sc-copy' );
		var copiedNote       = document.getElementById( 'sodastma-sc-copied' );

		// Merkt die Anklick-Reihenfolge der Ressourcen-Checkboxen -- die erste angehakte Ressource
		// ist die initial aktive (erste ID in resource_ids), nicht zwangsläufig die erste im DOM.
		var selectedOrder = resourceChecks.filter( function ( c ) { return c.checked; } ).map( function ( c ) { return c.value; } );

		function currentType() {
			return builder.querySelector( 'input[name="sc_type"]:checked' ).value;
		}

		function updateVisibility() {
			var type  = currentType();
			var multi = 'booking' === type && selectedOrder.length > 1;
			layoutField.style.display = multi ? '' : 'none';
			descriptionField.style.display = multi ? '' : 'none';
			monthsField.style.display = '';
			if ( priceField ) {
				priceField.style.display = 'booking' === type ? '' : 'none';
			}
		}

		function buildShortcode() {
			var type = currentType();
			var attrs = [];

			if ( 'booking' === type ) {
				if ( 1 === selectedOrder.length ) {
					attrs.push( 'resource_id="' + selectedOrder[ 0 ] + '"' );
				} else if ( selectedOrder.length > 1 ) {
					attrs.push( 'resource_ids="' + selectedOrder.join( ',' ) + '"' );
					var layout = builder.querySelector( 'input[name="sc_layout"]:checked' ).value;
					if ( 'tabs' !== layout ) {
						attrs.push( 'layout="' + layout + '"' );
					}
					if ( showDescription.checked ) {
						attrs.push( 'show_description="1"' );
					}
				}
				if ( hidePriceCheck && hidePriceCheck.checked ) {
					attrs.push( 'show_price="0"' );
				}
				if ( monthsInput.value.trim() ) {
					attrs.push( 'months="' + monthsInput.value.trim() + '"' );
				}
			} else if ( selectedOrder.length ) {
				attrs.push( 'resource_id="' + selectedOrder[ 0 ] + '"' );
				if ( monthsInput.value.trim() ) {
					attrs.push( 'months="' + monthsInput.value.trim() + '"' );
				}
			}

			if ( themeSelect.value ) {
				attrs.push( 'theme="' + themeSelect.value + '"' );
			}
			if ( widthSelect && widthSelect.value ) {
				attrs.push( 'width="' + widthSelect.value + '"' );
			}
			if ( langSwitch.checked ) {
				attrs.push( 'lang_switch="1"' );
			}

			var tag = 'booking' === type ? 'sodastma_booking' : 'sodastma_availability';
			return '[' + tag + ( attrs.length ? ' ' + attrs.join( ' ' ) : '' ) + ']';
		}

		function refresh() {
			updateVisibility();
			output.value = buildShortcode();
			if ( copiedNote ) {
				copiedNote.style.display = 'none';
			}
		}

		if ( hidePriceCheck ) {
			hidePriceCheck.addEventListener( 'change', refresh );
		}

		resourceChecks.forEach( function ( check ) {
			check.addEventListener( 'change', function () {
				// Nur-Kalender zeigt immer genau eine Ressource -- eine neue Auswahl ersetzt die
				// vorherige, statt sich zu addieren (wie bei Radiobuttons, aber mit abwählbarem Klick).
				if ( 'availability' === currentType() && check.checked ) {
					resourceChecks.forEach( function ( other ) {
						if ( other !== check ) {
							other.checked = false;
						}
					} );
					selectedOrder = [ check.value ];
				} else if ( check.checked ) {
					selectedOrder.push( check.value );
				} else {
					selectedOrder = selectedOrder.filter( function ( id ) { return id !== check.value; } );
				}
				refresh();
			} );
		} );

		builder.querySelectorAll( 'input[name="sc_type"]' ).forEach( function ( radio ) {
			radio.addEventListener( 'change', function () {
				// Beim Wechsel zu "Nur Kalender" auf die zuerst gewählte Ressource reduzieren.
				if ( 'availability' === radio.value && selectedOrder.length > 1 ) {
					var keep = selectedOrder[ 0 ];
					resourceChecks.forEach( function ( c ) {
						c.checked = ( c.value === keep );
					} );
					selectedOrder = [ keep ];
				}
				refresh();
			} );
		} );

		[ layoutField, descriptionField, monthsField ].forEach( function ( field ) {
			field.querySelectorAll( 'input, select' ).forEach( function ( el ) {
				el.addEventListener( 'input', refresh );
				el.addEventListener( 'change', refresh );
			} );
		} );
		themeSelect.addEventListener( 'change', refresh );
		if ( widthSelect ) {
			widthSelect.addEventListener( 'change', refresh );
		}
		langSwitch.addEventListener( 'change', refresh );

		if ( copyBtn ) {
			copyBtn.addEventListener( 'click', function () {
				var showCopied = function () {
					if ( copiedNote ) {
						copiedNote.style.display = '';
					}
				};
				// Fallback auf execCommand('copy'), falls die Clipboard-API fehlt ODER die
				// Berechtigung verweigert wird (z. B. unsicherer Kontext, Browser-Policy) --
				// writeText() kann ablehnen, ohne dass das Kopieren insgesamt scheitern muss.
				var fallbackCopy = function () {
					output.select();
					document.execCommand( 'copy' );
					showCopied();
				};
				if ( navigator.clipboard && navigator.clipboard.writeText ) {
					navigator.clipboard.writeText( output.value ).then( showCopied, fallbackCopy );
				} else {
					fallbackCopy();
				}
			} );
		}

		refresh();
	})();

	// Dashboard-Reservierungsliste: Serverseitige Suche über die gesamte Datenbank (alle Seiten)
	(function () {
		var searchInput = document.getElementById( 'sodastma-search-name' );
		if ( ! searchInput ) {
			return;
		}

		// Fokus und Cursorposition nach Neuladen wiederherstellen, falls im Suchfeld getippt wurde
		try {
			if ( '1' === sessionStorage.getItem( 'sodastma_search_focused' ) ) {
				sessionStorage.removeItem( 'sodastma_search_focused' );
				searchInput.focus();
				var valLen = searchInput.value.length;
				searchInput.setSelectionRange( valLen, valLen );
			}
		} catch ( e ) {}

		var debounceTimer = null;

		function performSearch() {
			var query = searchInput.value.trim();
			var url = new URL( window.location.href );
			var currentS = ( url.searchParams.get( 's' ) || '' ).trim();

			if ( query === currentS ) {
				return;
			}

			try {
				sessionStorage.setItem( 'sodastma_search_focused', '1' );
			} catch ( e ) {}

			if ( query ) {
				url.searchParams.set( 's', query );
			} else {
				url.searchParams.delete( 's' );
			}
			url.searchParams.delete( 'paged' );
			window.location.href = url.toString();
		}

		searchInput.addEventListener( 'input', function () {
			clearTimeout( debounceTimer );
			debounceTimer = setTimeout( performSearch, 1000 );
		} );

		// Sofortige Ausführung bei Klick auf den nativen Löschen-Button (type="search")
		searchInput.addEventListener( 'search', function () {
			if ( '' === this.value.trim() ) {
				clearTimeout( debounceTimer );
				performSearch();
			}
		} );

		if ( searchInput.form ) {
			searchInput.form.addEventListener( 'submit', function () {
				clearTimeout( debounceTimer );
				try {
					sessionStorage.setItem( 'sodastma_search_focused', '1' );
				} catch ( err ) {}
			} );
		}

		searchInput.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key ) {
				clearTimeout( debounceTimer );
				try {
					sessionStorage.setItem( 'sodastma_search_focused', '1' );
				} catch ( err ) {}
			} else if ( 'Escape' === e.key ) {
				clearTimeout( debounceTimer );
				if ( this.value !== '' ) {
					this.value = '';
					var url = new URL( window.location.href );
					if ( url.searchParams.has( 's' ) ) {
						url.searchParams.delete( 's' );
						url.searchParams.delete( 'paged' );
						window.location.href = url.toString();
					}
				}
			}
		} );
	})();

	// Vollständige Sicherung herunterladen & Datenbereinigung freischalten
	( function () {
		var downloadBtn = document.getElementById( 'sodastma-download-full-backup' );
		var wipeBtn      = document.getElementById( 'sodastma-wipe-all-btn' );
		var statusOk     = document.getElementById( 'sodastma-full-backup-status' );
		var statusError  = document.getElementById( 'sodastma-full-backup-error' );
		if ( ! downloadBtn || ! wipeBtn ) {
			return;
		}

		var originalLabel = downloadBtn.textContent;

		downloadBtn.addEventListener( 'click', function () {
			var backupUrl = downloadBtn.getAttribute( 'data-backup-url' );
			if ( ! backupUrl ) {
				return;
			}

			downloadBtn.disabled      = true;
			if ( statusOk ) statusOk.style.display    = 'none';
			if ( statusError ) statusError.style.display = 'none';
			downloadBtn.textContent   = downloadBtn.getAttribute( 'data-busy-label' ) || 'Wird erstellt …';

			fetch( backupUrl )
				.then( function ( response ) {
					if ( ! response.ok ) {
						throw new Error( 'full backup request failed' );
					}
					return response.blob();
				} )
				.then( function ( blob ) {
					var url = URL.createObjectURL( blob );
					var a   = document.createElement( 'a' );
					a.href     = url;
					a.download = 'sodastma-vollsicherung.zip';
					document.body.appendChild( a );
					a.click();
					a.remove();
					URL.revokeObjectURL( url );

					wipeBtn.disabled = false;
					if ( statusOk ) statusOk.style.display = 'block';
				} )
				.catch( function () {
					if ( statusError ) statusError.style.display = 'block';
				} )
				.finally( function () {
					downloadBtn.disabled    = false;
					downloadBtn.textContent = originalLabel;
				} );
		} );
	} )();

	// Allgemeine Einstellungen: Währungsvorschau & Akzentfarben-Picker
	( function () {
		var presetSelect  = document.getElementById( 'sodastma-currency-preset' );
		var symbolInput   = document.getElementById( 'sodastma-currency-symbol' );
		var posSelect     = document.getElementById( 'sodastma-currency-position' );
		var spaceCheckbox = document.getElementById( 'sodastma-currency-space' );
		var thouSelect    = document.getElementById( 'sodastma-thousand-sep' );
		var decSelect     = document.getElementById( 'sodastma-decimal-sep' );
		var placesSelect  = document.getElementById( 'sodastma-decimal-places' );
		var previewEl     = document.getElementById( 'sodastma-currency-preview' );

		function updateCurrencyPreview() {
			if ( ! previewEl ) return;

			var symbol   = symbolInput ? symbolInput.value : '€';
			var pos      = posSelect ? posSelect.value : 'after';
			var hasSpace = spaceCheckbox ? spaceCheckbox.checked : true;
			var thou     = thouSelect ? thouSelect.value : '.';
			var dec      = decSelect ? decSelect.value : ',';
			var places   = placesSelect ? parseInt( placesSelect.value, 10 ) : 2;

			var decPart      = places > 0 ? ( dec + '99' ) : '';
			var formattedInt = '54' + thou + '847';
			var fullNum      = formattedInt + decPart;

			var space  = hasSpace ? ' ' : '';
			var result = ( pos === 'before' ) ? ( symbol + space + fullNum ) : ( fullNum + space + symbol );
			previewEl.textContent = result;
		}

		if ( presetSelect && symbolInput ) {
			presetSelect.addEventListener( 'change', function () {
				var opt = presetSelect.options[ presetSelect.selectedIndex ];
				var symbol = opt ? opt.getAttribute( 'data-symbol' ) : null;
				if ( symbol && presetSelect.value !== 'CUSTOM' ) {
					symbolInput.value = symbol;
				}
				updateCurrencyPreview();
			} );
		}

		[ symbolInput, posSelect, spaceCheckbox, thouSelect, decSelect, placesSelect ].forEach( function ( el ) {
			if ( el ) {
				el.addEventListener( 'input', updateCurrencyPreview );
				el.addEventListener( 'change', updateCurrencyPreview );
			}
		} );

		if ( previewEl ) {
			updateCurrencyPreview();
		}

		// Akzentfarben-Picker & Presets synchronisieren
		var colorPicker   = document.getElementById( 'sodastma-primary-color-picker' );
		var colorInput    = document.getElementById( 'sodastma-primary-color' );
		var resetColorBtn = document.getElementById( 'sodastma-reset-primary-color' );
		var colorSwatches = document.querySelectorAll( '.sodastma-color-swatch' );

		if ( colorPicker && colorInput ) {
			colorPicker.addEventListener( 'input', function () {
				colorInput.value = colorPicker.value.toLowerCase();
			} );
			colorInput.addEventListener( 'input', function () {
				if ( /^#[0-9a-fA-F]{6}$/.test( colorInput.value ) ) {
					colorPicker.value = colorInput.value;
				}
			} );
			if ( resetColorBtn ) {
				resetColorBtn.addEventListener( 'click', function () {
					colorInput.value  = '#27476b';
					colorPicker.value = '#27476b';
				} );
			}
			colorSwatches.forEach( function ( sw ) {
				sw.addEventListener( 'click', function () {
					var c = sw.getAttribute( 'data-color' );
					if ( c ) {
						colorInput.value  = c;
						colorPicker.value = c;
					}
				} );
			} );
		}
	} )();

	// Steuereinstellungen: Sichtbarkeiten für Steuersatz, Land und Kleinunternehmer
	( function () {
		var taxCountrySelect     = document.getElementById( 'sodastma-tax-country' );
		var taxModeSelect        = document.getElementById( 'sodastma-tax-mode' );
		var vatRateGroup         = document.getElementById( 'sodastma-vat-rate-group' );
		var smallBusinessSection = document.getElementById( 'sodastma-small-business-section' );
		var smallBusinessCheck   = document.getElementById( 'sodastma-small-business' );
		var passageBox           = document.getElementById( 'sodastma-small-business-passage-box' );

		if ( ! taxCountrySelect && ! taxModeSelect && ! smallBusinessCheck ) {
			return;
		}

		function updateTaxVisibility() {
			if ( ! taxModeSelect || ! vatRateGroup ) return;
			vatRateGroup.style.display = ( taxModeSelect.value === 'none' ) ? 'none' : '';
		}

		function updateCountryVisibility() {
			if ( ! taxCountrySelect || ! smallBusinessSection ) return;
			if ( taxCountrySelect.value === 'DE' ) {
				smallBusinessSection.style.display = '';
			} else {
				smallBusinessSection.style.display = 'none';
				if ( smallBusinessCheck && smallBusinessCheck.checked ) {
					smallBusinessCheck.checked = false;
					if ( passageBox ) passageBox.style.display = 'none';
					if ( taxModeSelect && taxModeSelect.value === 'none' ) {
						taxModeSelect.value = 'inclusive';
						updateTaxVisibility();
					}
				}
			}
		}

		if ( taxCountrySelect ) {
			taxCountrySelect.addEventListener( 'change', updateCountryVisibility );
		}

		if ( taxModeSelect ) {
			taxModeSelect.addEventListener( 'change', function () {
				updateTaxVisibility();
				if ( taxModeSelect.value !== 'none' && smallBusinessCheck && smallBusinessCheck.checked ) {
					smallBusinessCheck.checked = false;
					if ( passageBox ) passageBox.style.display = 'none';
				}
			} );
		}

		if ( smallBusinessCheck ) {
			smallBusinessCheck.addEventListener( 'change', function () {
				if ( smallBusinessCheck.checked ) {
					if ( taxModeSelect ) taxModeSelect.value = 'none';
					if ( passageBox ) passageBox.style.display = '';
				} else {
					if ( passageBox ) passageBox.style.display = 'none';
					if ( taxModeSelect && taxModeSelect.value === 'none' ) {
						taxModeSelect.value = 'inclusive';
					}
				}
				updateTaxVisibility();
			} );
		}

		updateTaxVisibility();
		updateCountryVisibility();
	} )();

	// Ressourcen-Editor: Einheiten-Farbvorschau
	( function () {
		function updateUnitColorPreview( selectEl ) {
			var preview = selectEl.parentNode ? selectEl.parentNode.querySelector( '.sodastma-unit-color-preview' ) : null;
			if ( preview ) {
				var opt = selectEl.options[ selectEl.selectedIndex ];
				var style = opt ? ( opt.getAttribute( 'data-style' ) || '' ) : '';
				preview.style.cssText = 'display:inline-block; width:22px; height:22px; border-radius:var(--radius-sm); border:1px solid var(--border); ' + style;
			}
		}

		document.addEventListener( 'change', function ( e ) {
			if ( e.target && e.target.classList.contains( 'sodastma-unit-color-select' ) ) {
				updateUnitColorPreview( e.target );
			}
		} );
	} )();
})();

