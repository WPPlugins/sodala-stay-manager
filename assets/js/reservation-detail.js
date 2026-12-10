/**
 * Reservierungsdetail: Status-Aktionsmodal (Annehmen, Ablehnen, Rechnung per E-Mail)
 * und Formularinteraktionen (Umsatzausschluss, Zahlungs-E-Mail).
 *
 * @package Sodastma
 */
( function () {
	// Status-Aktionsmodal
	( function () {
		var modal = document.getElementById( 'sodastma-status-action-modal' );
		if ( ! modal ) return;

		var l10n = window.SodastmaReservationL10n || {};
		var resId = modal.dataset.reservationId || '';
		var resGuestName = modal.dataset.guestName || '';
		var resGuestEmail = modal.dataset.guestEmail || '';
		var resGuestLocale = modal.dataset.guestLocale || 'de_DE';
		var resEmailsEnabled = ( modal.dataset.emailsEnabled === '1' );
		var emailNonce = modal.dataset.emailNonce || '';
		var invoiceNonce = modal.dataset.invoiceNonce || '';
		var redirectUrl = modal.dataset.redirectUrl || '';

		var templatesData = {};
		var actionTemplatesMap = {};
		var invoicesData = {};
		try {
			templatesData = JSON.parse( modal.dataset.templates || '{}' );
			actionTemplatesMap = JSON.parse( modal.dataset.actionTemplates || '{}' );
			invoicesData = JSON.parse( modal.dataset.invoices || '{}' );
		} catch ( err ) {}

		var currentAction = 'approved';
		var currentInvoiceId = null;
		var modalTitle = document.getElementById( 'sodastma-action-modal-title' );
		var modalSubtitle = document.getElementById( 'sodastma-action-modal-subtitle' );
		var metaDetails = document.getElementById( 'sodastma-action-modal-meta-details' );
		var recipientName = document.getElementById( 'sodastma-action-modal-recipient-name' );
		var emailToInput = document.getElementById( 'sodastma-action-modal-email-to' );
		var refBadge = document.getElementById( 'sodastma-action-modal-ref-badge' );
		var attachmentInfo = document.getElementById( 'sodastma-action-modal-attachment-info' );
		var attachmentName = document.getElementById( 'sodastma-action-modal-attachment-name' );
		var templateSelect = document.getElementById( 'sodastma-action-modal-template' );
		var localeSelect = document.getElementById( 'sodastma-action-modal-locale' );
		var subjectWrap = document.getElementById( 'sodastma-action-modal-subject-wrap' );
		var subjectInput = document.getElementById( 'sodastma-action-modal-subject' );
		var adminMessageInput = document.getElementById( 'sodastma-action-modal-admin-message' );
		var adminMessageHelp = document.getElementById( 'sodastma-action-modal-admin-message-help' );
		var bodyInput = document.getElementById( 'sodastma-action-modal-body' );
		var emailFields = document.getElementById( 'sodastma-action-email-fields' );
		var noEmailInfo = document.getElementById( 'sodastma-action-no-email-info' );
		var submitBtn = document.getElementById( 'sodastma-action-modal-submit-btn' );
		var previewBtn = document.getElementById( 'sodastma-action-modal-toggle-preview' );
		var previewBox = document.getElementById( 'sodastma-action-modal-preview-box' );
		var previewDetails = document.getElementById( 'sodastma-action-modal-preview-details' );
		var htmlDetails = document.getElementById( 'sodastma-action-modal-html-details' );

		function syncAdminMessageAvailability() {
			if ( ! adminMessageInput ) return;
			var hasPlaceholder = bodyInput && bodyInput.value.indexOf( '[adminmessage]' ) !== -1;
			adminMessageInput.disabled = ! hasPlaceholder;
			adminMessageInput.style.opacity = hasPlaceholder ? '' : '0.55';
			adminMessageInput.style.cursor = hasPlaceholder ? '' : 'not-allowed';
			adminMessageInput.style.background = hasPlaceholder ? '' : 'var(--surface-200)';
			if ( adminMessageHelp ) {
				var defaultHelp = adminMessageHelp.dataset.defaultHelp || '';
				var missingHelp = adminMessageHelp.dataset.missingHelp || '';
				adminMessageHelp.textContent = hasPlaceholder ? defaultHelp : missingHelp;
				adminMessageHelp.style.color = hasPlaceholder ? '' : 'var(--ink-muted)';
			}
		}

		function formatAdminMessage( raw ) {
			if ( ! raw ) return '';
			var div = document.createElement( 'div' );
			div.textContent = raw;
			return div.innerHTML.replace( /\r\n|\r|\n/g, '<br>' );
		}

		function renderModalPreview() {
			if ( ! previewBox ) return;
			var lang = ( localeSelect.value === 'en_US' ) ? 'en' : 'de';
			var rawAdminMsg = adminMessageInput ? adminMessageInput.value.trim() : '';
			var formattedAdminMsg = formatAdminMessage( adminMessageInput ? adminMessageInput.value : '' );
			var renderedBody = bodyInput ? bodyInput.value : '';

			if ( renderedBody.indexOf( '[adminmessage]' ) !== -1 ) {
				if ( rawAdminMsg.length > 0 ) {
					renderedBody = renderedBody.replace( /\[adminmessage\]/g, formattedAdminMsg );
				} else {
					var hintText = ( lang === 'en' )
						? ( ( window.SodastmaAdmin && SodastmaAdmin.i18n && SodastmaAdmin.i18n.messagePlaceholderHintEn ) || 'Your message will be inserted here...' )
						: ( ( window.SodastmaAdmin && SodastmaAdmin.i18n && SodastmaAdmin.i18n.messagePlaceholderHint ) || 'Ihre Nachricht wird an dieser Stelle eingefügt...' );
					var placeholderSpan = '<span class="sodastma-preview-placeholder-msg" style="display:inline-block; padding:4px 10px; background:#f1f5f9; border:1px dashed #94a3b8; border-radius:4px; color:#64748b; font-style:italic; font-size:13px;">💬 ' + hintText + '</span>';
					renderedBody = renderedBody.replace( /\[adminmessage\]/g, placeholderSpan );
				}
			} else if ( rawAdminMsg.length > 0 ) {
				if ( /<\/p>/i.test( renderedBody ) ) {
					renderedBody = renderedBody.replace( /<\/p>/i, '</p>\n<p>' + formattedAdminMsg + '</p>' );
				} else {
					renderedBody = '<p>' + formattedAdminMsg + '</p>\n' + renderedBody;
				}
			}

			previewBox.innerHTML = renderedBody;
		}

		function updateModalSubtitle() {
			if ( ! modalSubtitle ) return;
			if ( templateSelect.value === 'none' ) {
				modalSubtitle.textContent = l10n.noEmailOption || 'Keine E-Mail an den Gast senden';
				return;
			}
			var rawLoc = localeSelect.options[ localeSelect.selectedIndex ] ? localeSelect.options[ localeSelect.selectedIndex ].textContent.trim() : '';
			var langName = rawLoc.replace( /^[\uD83C-\uDBFF\uDC00-\uDFFF]+\s*/, '' ).trim() || rawLoc;
			var addr = ( emailToInput && emailToInput.value ? emailToInput.value.trim() : '' ) || '—';
			var tplStr = 'Annehmen E-Mail an %1$s in %2$s';
			if ( currentAction === 'rejected' ) {
				tplStr = l10n.rejectSummaryMail || 'Ablehnen E-Mail an %1$s in %2$s';
			} else if ( currentAction === 'invoice' ) {
				tplStr = l10n.invoiceSummaryMail || 'Rechnung per E-Mail an %1$s in %2$s';
			} else if ( currentAction === 'email' ) {
				tplStr = l10n.emailSummaryMail || 'E-Mail an %1$s in %2$s';
			} else {
				tplStr = l10n.approveSummaryMail || 'Annehmen E-Mail an %1$s in %2$s';
			}
			modalSubtitle.textContent = tplStr.replace( '%1$s', addr ).replace( '%2$s', langName );
		}

		function updateModalEmailContent() {
			var tplId = templateSelect.value;
			var lang = ( localeSelect.value === 'en_US' ) ? 'en' : 'de';

			if ( tplId === 'none' ) {
				emailFields.style.display = 'none';
				if ( subjectWrap ) subjectWrap.style.display = 'none';
				noEmailInfo.style.display = 'block';
				submitBtn.textContent = ( currentAction === 'approved' )
					? ( l10n.confirmNoEmail || 'Bestätigen ohne E-Mail' )
					: ( l10n.rejectNoEmail || 'Ablehnen ohne E-Mail' );
				updateModalSubtitle();
				return;
			}

			emailFields.style.display = 'block';
			if ( subjectWrap ) subjectWrap.style.display = '';
			noEmailInfo.style.display = 'none';

			if ( currentAction === 'approved' ) {
				submitBtn.textContent = l10n.confirmSendEmail || 'Bestätigen & E-Mail senden';
			} else if ( currentAction === 'rejected' ) {
				submitBtn.textContent = l10n.rejectSendEmail || 'Ablehnen & E-Mail senden';
			} else if ( currentAction === 'invoice' ) {
				submitBtn.textContent = l10n.sendInvoiceNow || 'Rechnung jetzt versenden';
			} else if ( currentAction === 'email' ) {
				submitBtn.textContent = l10n.sendEmailNow || 'E-Mail jetzt senden';
			}

			if ( currentAction === 'invoice' && currentInvoiceId && invoicesData[ currentInvoiceId ] && invoicesData[ currentInvoiceId ].templates && invoicesData[ currentInvoiceId ].templates[ tplId ] ) {
				var invTpl = invoicesData[ currentInvoiceId ].templates[ tplId ][ lang ];
				if ( invTpl ) {
					subjectInput.value = invTpl.subject || '';
					bodyInput.value = invTpl.body || '';
				}
			} else if ( templatesData[ tplId ] && templatesData[ tplId ][ lang ] ) {
				subjectInput.value = templatesData[ tplId ][ lang ].subject || '';
				bodyInput.value = templatesData[ tplId ][ lang ].body || '';
			}
			updateModalSubtitle();
			syncAdminMessageAvailability();
			renderModalPreview();
		}

		function openModalForAction( action, invoiceId ) {
			currentAction = action;
			currentInvoiceId = invoiceId || null;
			modal.classList.add( 'is-active' );
			if ( adminMessageInput ) adminMessageInput.value = '';
			if ( metaDetails ) metaDetails.open = false;
			if ( previewDetails ) previewDetails.open = false;
			if ( htmlDetails ) htmlDetails.open = false;

			submitBtn.className = 'btn body-strong ' + ( action === 'rejected' ? 'btn-danger' : 'btn-primary' );

			if ( action === 'approved' ) {
				var titleTpl = l10n.confirmTitle || 'Aufenthalt #%d bestätigen (Annehmen)';
				modalTitle.textContent = titleTpl.replace( '%d', resId );
				if ( recipientName ) recipientName.textContent = resGuestName;
				if ( emailToInput ) emailToInput.value = resGuestEmail;
				if ( refBadge ) refBadge.textContent = '#' + resId;
				if ( localeSelect ) localeSelect.value = resGuestLocale;
				if ( attachmentInfo ) attachmentInfo.style.display = 'none';
			} else if ( action === 'rejected' ) {
				var titleTplReject = l10n.rejectTitle || 'Aufenthalt #%d ablehnen';
				modalTitle.textContent = titleTplReject.replace( '%d', resId );
				if ( recipientName ) recipientName.textContent = resGuestName;
				if ( emailToInput ) emailToInput.value = resGuestEmail;
				if ( refBadge ) refBadge.textContent = '#' + resId;
				if ( localeSelect ) localeSelect.value = resGuestLocale;
				if ( attachmentInfo ) attachmentInfo.style.display = 'none';
			} else if ( action === 'email' ) {
				modalTitle.textContent = l10n.emailModalTitle || 'Nachricht an Gast senden';
				if ( recipientName ) recipientName.textContent = resGuestName;
				if ( emailToInput ) emailToInput.value = resGuestEmail;
				if ( refBadge ) refBadge.textContent = '#' + resId;
				if ( localeSelect ) localeSelect.value = resGuestLocale;
				if ( attachmentInfo ) attachmentInfo.style.display = 'none';
			} else if ( action === 'invoice' ) {
				var inv = ( currentInvoiceId && invoicesData[ currentInvoiceId ] ) ? invoicesData[ currentInvoiceId ] : null;
				if ( inv ) {
					modalTitle.textContent = ( l10n.invoiceTitle || 'Rechnung' ) + ( inv.invoice_number ? ' ' + inv.invoice_number : '' ) + ' ' + ( l10n.sendByEmail || 'per E-Mail versenden' );
					if ( recipientName ) recipientName.textContent = inv.guest_name;
					if ( emailToInput ) emailToInput.value = inv.guest_email || '';
					if ( refBadge ) refBadge.textContent = inv.invoice_number ? inv.invoice_number : ( '#' + inv.id );
					if ( localeSelect ) localeSelect.value = inv.locale || 'de_DE';
					if ( attachmentInfo ) attachmentInfo.style.display = 'flex';
					if ( attachmentName ) attachmentName.textContent = ( inv.invoice_number || 'Rechnung' ) + '.pdf';
				} else {
					var titleTplInv = l10n.invoiceForTitle || 'Rechnung für #%d per E-Mail versenden';
					modalTitle.textContent = titleTplInv.replace( '%d', resId );
					if ( recipientName ) recipientName.textContent = resGuestName;
					if ( emailToInput ) emailToInput.value = resGuestEmail;
					if ( refBadge ) refBadge.textContent = '#' + resId;
					if ( localeSelect ) localeSelect.value = resGuestLocale;
					if ( attachmentInfo ) attachmentInfo.style.display = 'flex';
					if ( attachmentName ) attachmentName.textContent = 'Rechnung.pdf';
				}
			}

			var tpls = actionTemplatesMap[ action ] || {};
			templateSelect.innerHTML = '';
			var firstKey = '';

			for ( var tKey in tpls ) {
				if ( ! firstKey ) firstKey = tKey;
				var tInfo = tpls[ tKey ];
				var opt = document.createElement( 'option' );
				opt.value = tKey;
				opt.textContent = tInfo.name + ( tInfo.is_default ? ' (Standard)' : ' (Alternative)' );
				templateSelect.appendChild( opt );
			}

			if ( action !== 'invoice' && action !== 'email' ) {
				var optNone = document.createElement( 'option' );
				optNone.value = 'none';
				optNone.textContent = '— ' + ( l10n.noEmailOption || 'Keine E-Mail an den Gast senden' ) + ' —';
				templateSelect.appendChild( optNone );
			}

			if ( ! resEmailsEnabled && action !== 'invoice' && action !== 'email' ) {
				templateSelect.value = 'none';
			} else if ( action === 'email' && tpls.guest_dashboard_message ) {
				templateSelect.value = 'guest_dashboard_message';
			} else if ( firstKey ) {
				templateSelect.value = firstKey;
			}
			submitBtn.disabled = ( ( action === 'email' || action === 'invoice' ) && ! resEmailsEnabled );
			updateModalEmailContent();
		}

		document.addEventListener( 'click', function ( e ) {
			var statusLink = e.target.closest( '.sodastma-status-action' );
			if ( statusLink && ( statusLink.dataset.status === 'approved' || statusLink.dataset.status === 'rejected' ) ) {
				e.preventDefault();
				openModalForAction( statusLink.dataset.status );
				return;
			}

			var invoiceBtn = e.target.closest( '.sodastma-open-action-modal' );
			if ( invoiceBtn ) {
				e.preventDefault();
				openModalForAction( invoiceBtn.dataset.actionType || 'invoice', invoiceBtn.dataset.invoiceId || null );
				return;
			}

			if ( e.target.closest( '[data-close-modal="sodastma-status-action-modal"]' ) ) {
				e.preventDefault();
				modal.classList.remove( 'is-active' );
			}
		} );

		templateSelect.addEventListener( 'change', updateModalEmailContent );
		localeSelect.addEventListener( 'change', updateModalEmailContent );
		if ( emailToInput ) {
			emailToInput.addEventListener( 'input', updateModalSubtitle );
		}
		if ( adminMessageInput ) {
			adminMessageInput.addEventListener( 'input', renderModalPreview );
		}
		if ( bodyInput ) {
			bodyInput.addEventListener( 'input', function () {
				syncAdminMessageAvailability();
				renderModalPreview();
			} );
		}

		if ( previewBtn && previewBox ) {
			previewBtn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				var isHidden = ( previewBox.style.display === 'none' );
				previewBox.style.display = isHidden ? 'block' : 'none';
				if ( isHidden ) {
					previewBox.innerHTML = bodyInput.value;
				}
			} );
		}

		submitBtn.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			submitBtn.disabled = true;
			submitBtn.textContent = l10n.pleaseWait || 'Bitte warten...';

			if ( currentAction === 'invoice' || currentAction === 'email' ) {
				var form = document.createElement( 'form' );
				form.method = 'POST';
				form.style.display = 'none';

				function addField( name, val, isTextarea ) {
					var field = document.createElement( isTextarea ? 'textarea' : 'input' );
					if ( ! isTextarea ) {
						field.type = 'hidden';
					}
					field.name = name;
					field.value = val;
					form.appendChild( field );
				}

				if ( currentAction === 'invoice' ) {
					addField( '_wpnonce', invoiceNonce );
					addField( 'sodastma_action', 'send_invoice_email' );
					if ( currentInvoiceId ) {
						addField( 'invoice_id', currentInvoiceId );
					}
				} else {
					addField( '_wpnonce', emailNonce );
					addField( 'sodastma_action', 'send_reservation_email' );
					var tplObj = templatesData[ templateSelect.value ];
					addField( 'email_is_html', tplObj && tplObj.is_html ? '1' : '0' );
				}
				addField( 'reservation_id', resId );
				if ( emailToInput && emailToInput.value ) {
					addField( 'email_to', emailToInput.value );
				}
				addField( 'email_template_type', templateSelect.value );
				addField( 'email_locale', localeSelect.value );
				addField( 'email_subject', subjectInput.value );
				if ( adminMessageInput && adminMessageInput.value ) {
					addField( 'email_admin_message', adminMessageInput.value, true );
				}
				addField( 'email_message', bodyInput.value, true );

				document.body.appendChild( form );
				form.submit();
				return;
			}

			var fd = new FormData();
			fd.append( 'action', 'sodastma_update_reservation_status' );
			fd.append( 'nonce', ( window.SodastmaAdmin && SodastmaAdmin.nonce ) || '' );
			fd.append( 'id', resId );
			fd.append( 'status', currentAction );
			fd.append( 'template_id', templateSelect.value );
			fd.append( 'locale', localeSelect.value );
			fd.append( 'subject', subjectInput.value );
			fd.append( 'adminmessage', adminMessageInput ? adminMessageInput.value : '' );
			fd.append( 'body', bodyInput.value );

			var ajaxEndpoint = ( window.SodastmaAdmin && SodastmaAdmin.ajaxUrl ) || ( window.ajaxurl || '' );
			fetch( ajaxEndpoint, { method: 'POST', body: fd } )
				.then( function ( r ) { return r.json(); } )
				.then( function ( res ) {
					if ( res.success ) {
						window.location.href = redirectUrl;
					} else {
						alert( res.data && res.data.message ? res.data.message : ( l10n.updateError || 'Fehler beim Aktualisieren' ) );
						submitBtn.disabled = false;
					}
				} )
				.catch( function () {
					alert( l10n.connectionError || 'Verbindungsfehler' );
					submitBtn.disabled = false;
				} );
		} );
	} )();

	// Formular-Interaktionen: Umsatzausschluss & Zahlungs-E-Mail
	( function () {
		var excludeCheckbox = document.getElementById( 'sodastma-exclude-from-revenue' );
		var editCheckbox = document.getElementById( 'sodastma-send-guest-edit-email' );
		var editTplWrap = document.getElementById( 'sodastma-edit-email-template-wrapper' );
		if ( editCheckbox && editTplWrap ) {
			editCheckbox.addEventListener( 'change', function () {
				editTplWrap.style.display = editCheckbox.checked ? 'block' : 'none';
			} );
		}
		if ( excludeCheckbox && editCheckbox ) {
			excludeCheckbox.addEventListener( 'change', function () {
				editCheckbox.checked = ! excludeCheckbox.checked;
				if ( editTplWrap ) {
					editTplWrap.style.display = editCheckbox.checked ? 'block' : 'none';
				}
			} );
		}
	} )();

	( function () {
		var paymentCheckbox   = document.getElementById( 'sodastma-send-payment-email' );
		var paymentTplWrap    = document.getElementById( 'sodastma-payment-email-template-wrapper' );
		var paymentEmailLabel = document.querySelector( '.sodastma-payment-email-label' );
		var paymentForm       = document.querySelector( 'form.sodastma-payment-form' );
		var ptCheckboxWrap    = paymentForm ? ( paymentForm.querySelector( 'label input[name="includes_pass_through"]' ) ? paymentForm.querySelector( 'label input[name="includes_pass_through"]' ).closest( 'label' ) : null ) : null;
		var methodSelect      = paymentForm ? paymentForm.querySelector( 'select[name="method"]' ) : null;
		var amountInput       = paymentForm ? paymentForm.querySelector( 'input[name="amount"]' ) : null;

		if ( paymentForm ) {
			var isSubmittingPayment = false;
			paymentForm.addEventListener( 'submit', function ( e ) {
				if ( isSubmittingPayment ) {
					e.preventDefault();
					return;
				}
				isSubmittingPayment = true;
				var submitBtn = paymentForm.querySelector( 'button[type="submit"]' );
				if ( submitBtn ) {
					submitBtn.disabled = true;
				}
			} );
		}

		if ( paymentCheckbox && paymentTplWrap ) {
			paymentCheckbox.addEventListener( 'change', function () {
				paymentTplWrap.style.display = paymentCheckbox.checked ? '' : 'none';
			} );
		}

		if ( methodSelect ) {
			var wasInitiallyChecked = paymentCheckbox ? paymentCheckbox.checked : false;
			var updateMethodUi = function () {
				if ( methodSelect.value === 'not_received' || methodSelect.value === 'virtual' ) {
					if ( paymentCheckbox ) {
						paymentCheckbox.checked = false;
					}
					if ( paymentEmailLabel ) {
						paymentEmailLabel.style.display = 'none';
					}
					if ( paymentTplWrap ) {
						paymentTplWrap.style.display = 'none';
					}
					if ( ptCheckboxWrap ) {
						ptCheckboxWrap.style.display = 'none';
						var ptInput = ptCheckboxWrap.querySelector( 'input' );
						if ( ptInput ) { ptInput.checked = false; }
					}
					// Offenen Restbetrag automatisch vorschlagen, falls Betragsfeld leer ist
					if ( amountInput && ( ! amountInput.value || parseFloat( amountInput.value ) <= 0 ) ) {
						var remOpen = paymentForm ? parseFloat( paymentForm.getAttribute( 'data-remaining-open' ) || '0' ) : 0;
						if ( remOpen > 0 ) {
							amountInput.value = remOpen.toFixed( 2 );
						}
					}
				} else {
					if ( paymentEmailLabel ) {
						paymentEmailLabel.style.display = '';
					}
					if ( ptCheckboxWrap ) {
						ptCheckboxWrap.style.display = '';
					}
					if ( methodSelect.value === 'fee' ) {
						if ( paymentCheckbox ) {
							paymentCheckbox.checked = false;
						}
						if ( paymentTplWrap ) {
							paymentTplWrap.style.display = 'none';
						}
					} else if ( wasInitiallyChecked && paymentCheckbox ) {
						paymentCheckbox.checked = true;
						if ( paymentTplWrap ) {
							paymentTplWrap.style.display = '';
						}
					}
				}
			};

			methodSelect.addEventListener( 'change', updateMethodUi );
			if ( methodSelect.value === 'not_received' || methodSelect.value === 'virtual' ) {
				updateMethodUi();
			}
		}
	} )();
} )();
