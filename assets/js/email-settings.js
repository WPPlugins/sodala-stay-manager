(function () {
	var root = document.querySelector('.sodastma-email-settings-page');
	if (!root) {
		return;
	}

	var templatesState = {};
	try {
		templatesState = JSON.parse(root.dataset.templates || '{}');
	} catch (e) {
		templatesState = {};
	}
	var defaultTemplates = {};
	try {
		defaultTemplates = JSON.parse(root.dataset.defaultTemplates || '{}');
	} catch (e) {
		defaultTemplates = {};
	}
	var textModules = {};
	try {
		textModules = JSON.parse(root.dataset.textModules || '{}');
	} catch (e) {
		textModules = {};
	}
	var currentType = root.dataset.currentType || '';
	var currentLang = 'de'; // 'de' oder 'en'
	var previewVisible = false;

	var typeSelect = document.getElementById('sodastma-email-type-select');
	var activeToggle = document.getElementById('sodastma-email-active-toggle');
	var formatHtmlRadio = document.getElementById('sodastma-email-format-html');
	var formatPlainRadio = document.getElementById('sodastma-email-format-plain');
	var subjectInput = document.getElementById('sodastma-email-subject-input');
	var bodyEditor = document.getElementById('sodastma-email-body-editor');
	var recipientBadge = document.getElementById('sodastma-email-recipient-badge');
	var typeDesc = document.getElementById('sodastma-email-type-desc');
	var currentTypeInput = document.getElementById('sodastma-current-email-type');
	// Container mit den abzuschickenden Feldern templates[<typ>][<feld>] (siehe email-settings.php).
	var templatesFields = document.getElementById('sodastma-email-templates-fields');
	var TEMPLATE_FIELDS = ['enabled', 'is_html', 'subject', 'body', 'subject_en', 'body_en'];
	var customBadge = document.getElementById('sodastma-email-custom-badge');
	var deleteCustomBtn = document.getElementById('sodastma-btn-delete-custom-template');
	var newTemplateBtn = document.getElementById('sodastma-btn-new-email-template');
	var newTemplateModal = document.getElementById('sodastma-modal-new-template');
	var newTemplateCategorySelect = document.getElementById('sodastma-new-template-category');
	var newTemplateCloneFromSelect = document.getElementById('sodastma-new-template-clone-from');

	var tabLangDe = document.getElementById('sodastma-tab-lang-de');
	var tabLangEn = document.getElementById('sodastma-tab-lang-en');
	var langHint = document.getElementById('sodastma-lang-hint');
	var autoLangToggle = document.getElementById('sodastma-email-auto-lang-toggle');
	var countriesWrap = document.getElementById('sodastma-email-countries-wrap');
	var countriesInput = document.getElementById('sodastma-email-auto-lang-countries');
	var countriesText = document.getElementById('sodastma-auto-lang-countries-text');
	var countriesChips = document.getElementById('sodastma-countries-chips');
	var countriesValidationMsg = document.getElementById('sodastma-countries-validation-msg');

	var knownCountries = {};
	try {
		knownCountries = JSON.parse(root.dataset.knownCountries || '{}');
	} catch (e) {
		knownCountries = {};
	}
	var customFieldsMeta = [];
	try {
		customFieldsMeta = JSON.parse(root.dataset.customFields || '[]');
	} catch (e) {
		customFieldsMeta = [];
	}

	var baseLangFlag = root.dataset.baseLangFlag || '';
	var baseLangName = root.dataset.baseLangName || 'Deutsch';
	var saveNonce = root.dataset.saveNonce || '';

	var countryAliases = {
		'DEUTSCHLAND': 'DE', 'GERMANY': 'DE', 'D': 'DE',
		'ÖSTERREICH': 'AT', 'OESTERREICH': 'AT', 'AUSTRIA': 'AT', 'A': 'AT',
		'SCHWEIZ': 'CH', 'SWITZERLAND': 'CH', 'SUISSE': 'CH', 'SVIZZERA': 'CH',
		'ITALIEN': 'IT', 'ITALY': 'IT', 'ITALIA': 'IT',
		'FRANKREICH': 'FR', 'FRANCE': 'FR',
		'SPANIEN': 'ES', 'SPAIN': 'ES', 'ESPAÑA': 'ES',
		'NIEDERLANDE': 'NL', 'NETHERLANDS': 'NL', 'HOLLAND': 'NL',
		'GROSSBRITANNIEN': 'GB', 'UNITED KINGDOM': 'GB', 'UK': 'GB',
		'USA': 'US', 'VEREINIGTE STAATEN': 'US', 'UNITED STATES': 'US'
	};

	function escapeHtml(str) {
		return String(str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#039;');
	}

	function validateAndRenderCountries() {
		if (!countriesInput) return { valid: [], invalid: [] };
		var val = countriesInput.value.trim();
		if (!val) {
			if (countriesChips) {
				countriesChips.innerHTML = '<span class="caption" style="color: var(--warning); font-weight: 500;">⚠️ Keine Länder angegeben. Mindestens ein Ländercode (z. B. DE, AT, CH) erforderlich.</span>';
			}
			if (countriesValidationMsg) {
				countriesValidationMsg.style.display = 'none';
			}
			countriesInput.style.borderColor = 'var(--warning)';
			countriesInput.style.boxShadow = '';
			return { valid: [], invalid: [] };
		}

		var parts = val.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
		var valid = [];
		var invalid = [];
		var seen = {};

		parts.forEach(function (part) {
			var upper = part.toUpperCase();
			var code = countryAliases[upper] || upper;
			if (knownCountries && knownCountries[code]) {
				if (!seen[code]) {
					seen[code] = true;
					valid.push({
						code: code,
						name: knownCountries[code].name,
						flag: knownCountries[code].flag
					});
				}
			} else {
				invalid.push(part);
			}
		});

		// Chips rendern
		if (countriesChips) {
			var html = '';
			valid.forEach(function (c) {
				html += '<span class="sodastma-country-chip is-valid" style="display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: var(--radius-sm); border: 1px solid var(--border); background: var(--surface-200); color: var(--ink); font-size: 12px; font-weight: 500;">'
					+ '<span style="font-size: 15px; line-height: 1;">' + c.flag + '</span>'
					+ '<strong>' + c.code + '</strong>'
					+ '<span style="color: var(--ink-muted);">(' + c.name + ')</span>'
					+ '</span>';
			});

			invalid.forEach(function (code) {
				html += '<span class="sodastma-country-chip is-invalid" style="display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: var(--radius-sm); border: 1px solid var(--danger); background: #fef2f2; color: var(--danger); font-size: 12px; font-weight: 600;">'
					+ '<span>⚠️</span>'
					+ '<strong>' + escapeHtml(code.toUpperCase()) + '</strong>'
					+ '<span>(Nicht erkannt)</span>'
					+ '</span>';
			});
			countriesChips.innerHTML = html;
		}

		// Validierungs-Meldung & Input-Styling
		if (invalid.length > 0) {
			countriesInput.style.borderColor = 'var(--danger)';
			countriesInput.style.boxShadow = '0 0 0 1px var(--danger)';
			if (countriesValidationMsg) {
				countriesValidationMsg.style.display = 'block';
				var errCodes = invalid.map(function (c) { return '"' + escapeHtml(c.toUpperCase()) + '"'; }).join(', ');
				var errText = invalid.length === 1
					? 'Das Länderkürzel ' + errCodes + ' wurde nicht erkannt. Bitte verwende standardisierte 2-stellige ISO-Ländercodes (z. B. DE, AT, CH, IT, FR usw.).'
					: 'Die Länderkürzel ' + errCodes + ' wurden nicht erkannt. Bitte verwende standardisierte 2-stellige ISO-Ländercodes.';
				countriesValidationMsg.innerHTML = '<span style="color: var(--danger); font-weight: 600; display: inline-flex; align-items: center; gap: 4px;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg> ' + errText + '</span>';
			}
		} else {
			countriesInput.style.borderColor = '';
			countriesInput.style.boxShadow = '';
			if (countriesValidationMsg) {
				countriesValidationMsg.style.display = 'block';
				countriesValidationMsg.innerHTML = '<span style="color: var(--success); font-size: 12px; font-weight: 500; display: inline-flex; align-items: center; gap: 4px;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg> Alle ' + valid.length + ' Ländercodes erfolgreich erkannt.</span>';
			}
		}

		return { valid: valid, invalid: invalid };
	}

	function updateLangHint() {
		var isAuto = autoLangToggle ? autoLangToggle.checked : false;
		if (countriesWrap) {
			countriesWrap.style.display = isAuto ? '' : 'none';
		}
		var parsed = validateAndRenderCountries();
		var validCodes = parsed.valid.map(function (c) { return c.code; });
		var listStr = validCodes.length > 0 ? validCodes.join(', ') : 'DE, AT, CH';
		if (countriesText) {
			countriesText.textContent = listStr;
		}
		if (!langHint) {
			return;
		}
		if (!isAuto) {
			langHint.style.display = 'none';
			return;
		}
		langHint.style.display = '';
		if ('de' === currentLang) {
			var hintStr = (baseLangFlag ? baseLangFlag + ' ' : '') + baseLangName + ': Standardvorlage für Gäste aus ' + listStr + ' sowie Admin-E-Mails.';
			if (parsed.invalid.length > 0) {
				hintStr += ' (⚠️ Ungültig: ' + parsed.invalid.map(function (s) { return s.toUpperCase(); }).join(', ') + ')';
			}
			langHint.textContent = hintStr;
		} else {
			langHint.textContent = '🇬🇧 Englisch: Optional. Wird für alle anderen Länder gesendet (sonst Fallback auf ' + baseLangName + ').';
		}
	}

	var previewContainer = document.getElementById('sodastma-email-preview-container');
	var previewToolbar = document.getElementById('sodastma-email-preview-toolbar');
	var togglePreviewBtn = document.getElementById('sodastma-btn-toggle-email-preview');
	var previewBtnLabel = document.getElementById('sodastma-preview-btn-label');
	var previewSubject = document.getElementById('sodastma-preview-subject');
	var previewBody = document.getElementById('sodastma-preview-body');
	var previewTo = document.getElementById('sodastma-preview-to');
	var previewLocalePill = document.getElementById('sodastma-preview-locale-pill');

	var validatorBox = document.getElementById('sodastma-email-validator');
	var validatorIndicator = document.getElementById('sodastma-validator-indicator');
	var validatorTitle = document.getElementById('sodastma-validator-title');
	var validatorTagCount = document.getElementById('sodastma-validator-tag-count');

	function syncCurrentToState() {
		if (!templatesState[currentType]) {
			templatesState[currentType] = {};
		}
		var t = templatesState[currentType];
		t.enabled = activeToggle.checked ? 1 : 0;
		t.is_html = formatHtmlRadio.checked ? 1 : 0;

		if ('de' === currentLang) {
			t.subject = subjectInput.value;
			t.body = bodyEditor.value;
		} else {
			t.subject_en = subjectInput.value;
			t.body_en = bodyEditor.value;
		}

		syncTemplateFields(currentType);
	}

	/**
	 * Spiegelt den Zustand EINER Vorlage in die abzuschickenden Felder. Alle sechs Felder werden
	 * geschrieben, nicht nur die der angezeigten Sprache: applyFormatSwitch() verändert z. B.
	 * body_en direkt im Zustand, ohne dass es im Editor sichtbar wäre. Andere Vorlagen bleiben
	 * unberührt -- sie wurden beim Wechsel des Typs bereits synchronisiert (siehe typeSelect).
	 */
	function syncTemplateFields(type) {
		if (!templatesFields || !templatesState[type]) {
			return;
		}
		var t = templatesState[type];
		TEMPLATE_FIELDS.forEach(function (field) {
			var name = 'templates[' + type + '][' + field + ']';
			var el = templatesFields.querySelector('[name="' + name + '"]');
			if (!el) {
				el = document.createElement('textarea');
				el.name = name;
				templatesFields.appendChild(el);
			}
			var value = t[field];
			if ('enabled' === field || 'is_html' === field) {
				// Wie im Rest dieser Datei: 1 == value deckt 1, '1' und true ab, false wird zu 0
				// (String(false) wäre 'false' und serverseitig "nicht leer").
				el.value = (1 == value || true === value) ? '1' : '0';
			} else {
				el.value = (undefined === value || null === value) ? '' : String(value);
			}
		});
	}

	function loadStateToInputs() {
		var t = templatesState[currentType] || {};
		activeToggle.checked = (1 == t.enabled);
		if (1 == t.is_html) {
			formatHtmlRadio.checked = true;
		} else {
			formatPlainRadio.checked = true;
		}
		updateFormatLayout();

		if ('de' === currentLang) {
			subjectInput.value = t.subject || '';
			bodyEditor.value = t.body || '';
			tabLangDe.style.borderBottomColor = 'var(--accent)';
			tabLangDe.style.color = 'var(--ink)';
			tabLangEn.style.borderBottomColor = 'transparent';
			tabLangEn.style.color = 'var(--ink-muted)';
		} else {
			subjectInput.value = t.subject_en || '';
			bodyEditor.value = t.body_en || '';
			tabLangEn.style.borderBottomColor = 'var(--accent)';
			tabLangEn.style.color = 'var(--ink)';
			tabLangDe.style.borderBottomColor = 'transparent';
			tabLangDe.style.color = 'var(--ink-muted)';
		}
		updateLangHint();

		var opt = typeSelect.querySelector('option[value="' + currentType + '"]');
		if (opt) {
			recipientBadge.textContent = 'Empfänger: ' + (opt.dataset.recipientLabel || '');
			typeDesc.textContent = opt.dataset.desc || '';
			if ('1' === opt.dataset.custom) {
				customBadge.textContent = 'Eigene Vorlage (' + (opt.dataset.categoryLabel || 'Alternative') + ')';
				customBadge.style.display = 'inline-block';
				deleteCustomBtn.style.display = 'inline-block';
			} else {
				customBadge.style.display = 'none';
				deleteCustomBtn.style.display = 'none';
			}
		}

		if (currentTypeInput) {
			currentTypeInput.value = currentType;
		}
		validateCurrent();
		if (previewVisible) {
			renderPreview();
		}
	}

	function validateCurrent() {
		var subject = subjectInput.value.trim();
		var body = bodyEditor.value.trim();
		var isHtml = formatHtmlRadio.checked;

		var errors = [];
		var warnings = [];

		if (!subject) {
			errors.push('Betreff darf nicht leer sein');
		}
		if (!body) {
			errors.push('E-Mail-Inhalt darf nicht leer sein');
		}

		if (isHtml && body) {
			['table', 'tr', 'td', 'div', 'p', 'html', 'body'].forEach(function (tag) {
				var openMatches = body.match(new RegExp('<' + tag + '(\\s+[^>]*)?>', 'gi')) || [];
				var closeMatches = body.match(new RegExp('</' + tag + '>', 'gi')) || [];
				if (openMatches.length !== closeMatches.length) {
					warnings.push('Ungleiche Anzahl an <' + tag + '>-Tags (' + openMatches.length + ' geöffnet, ' + closeMatches.length + ' geschlossen)');
				}
			});
		}

		var tagMatches = ((subject + ' ' + body).match(/\[[a-zA-Z0-9_\-\s="]+\]/g)) || [];
		var uniqueTags = Array.from(new Set(tagMatches));

		if (errors.length > 0) {
			validatorIndicator.style.background = 'var(--danger)';
			validatorTitle.style.color = 'var(--danger)';
			validatorTitle.textContent = 'Achtung: ' + errors.join(' · ');
			validatorBox.className = 'sodastma-validator-box is-invalid';
		} else if (warnings.length > 0) {
			validatorIndicator.style.background = 'var(--danger)';
			validatorTitle.style.color = 'var(--danger)';
			validatorTitle.textContent = 'Hinweis: ' + warnings.join(' · ');
			validatorBox.className = 'sodastma-validator-box is-warning';
		} else {
			validatorIndicator.style.background = 'var(--success)';
			validatorTitle.style.color = '';
			validatorTitle.textContent = 'E-Mail-Vorlage ist gültig und einsatzbereit (' + (isHtml ? 'HTML' : 'Nur Text') + ')';
			validatorBox.className = 'sodastma-validator-box is-valid';
		}

		validatorTagCount.textContent = uniqueTags.length > 0
			? 'Verwendete Variablen (' + uniqueTags.length + '): ' + uniqueTags.join(', ')
			: 'Keine Variablen verwendet';
	}

	function renderPreview() {
		var subject = subjectInput.value;
		var body = bodyEditor.value;
		var isHtml = formatHtmlRadio.checked;

		var isEn = ('en' === currentLang);
		var rep = {
			'\\[ID\\]': '1042',
			'\\[id\\]': '1042',
			'\\[res-id\\]': '1042',
			'\\[thename\\]': isEn ? 'John Doe' : 'Max Mustermann',
			'\\[thefirstname\\]': isEn ? 'John' : 'Max',
			'\\[firstname\\]': isEn ? 'John' : 'Max',
			'\\[first_name\\]': isEn ? 'John' : 'Max',
			'\\[vorname\\]': isEn ? 'John' : 'Max',
			'\\[thelastname\\]': isEn ? 'Doe' : 'Mustermann',
			'\\[lastname\\]': isEn ? 'Doe' : 'Mustermann',
			'\\[last_name\\]': isEn ? 'Doe' : 'Mustermann',
			'\\[nachname\\]': isEn ? 'Doe' : 'Mustermann',
			'\\[name\\]': isEn ? 'John Doe' : 'Max Mustermann',
			'\\[email\\]': isEn ? 'john.doe@example.com' : 'max.mustermann@example.com',
			'\\[arrival\\]': isEn ? '10/15/2026' : '15.10.2026',
			'\\[departure\\]': isEn ? '10/22/2026' : '22.10.2026',
			'\\[adults\\]': '2',
			'\\[adults_text\\]': isEn ? '2 Adults' : '2 Erwachsene',
			'\\[children\\]': '1',
			'\\[children_text\\]': isEn ? '1 Child' : '1 Kind',
			'\\[persons\\]': '3',
			'\\[nights\\]': '7',
			'\\[status\\]': isEn ? 'Approved' : 'Angenommen',
			'\\[price\\]': '560,00 €',
			'\\[paid\\]': '100,00 €',
			'\\[due\\]': '460,00 €',
			'\\[duedate\\]': isEn ? '10/25/2026' : '25.10.2026',
			'\\[due-date\\]': isEn ? '10/25/2026' : '25.10.2026',
			'\\[due_date\\]': isEn ? '10/25/2026' : '25.10.2026',
			'\\[balance_duedate\\]': isEn ? '10/11/2026' : '11.10.2026',
			'\\[balance-duedate\\]': isEn ? '10/11/2026' : '11.10.2026',
			'\\[resource\\]': isEn ? 'Seaview Apartment' : 'Ferienwohnung Seeblick',
			'\\[resource-space\\]': 'DG links',
			'\\[unit\\]': 'DG links',
			'\\[street\\]': isEn ? '123 Ocean Drive' : 'Musterstraße 12',
			'\\[zip\\]': isEn ? '90210' : '87730',
			'\\[city\\]': isEn ? 'Los Angeles' : 'Bad Grönenbach',
			'\\[country\\]': isEn ? 'United States' : 'Deutschland',
			'\\[notes\\]': isEn ? 'We will arrive by car.' : 'Wir reisen mit dem PKW an.',
			'\\[adminmessage\\]': isEn ? 'Looking forward to your arrival!' : 'Wir freuen uns sehr auf deinen Besuch!',
			'\\[invoicenumber\\]': 'RE-2026-0042',
			'\\[site_name\\]': 'Ferienwohnung Musterberg',
			'\\[blogname\\]': 'Ferienwohnung Musterberg',
			'\\[date\\]': isEn ? '10/11/2026' : '11.10.2026',
			'\\[editlink\\]': '#',
			'\\[pwalink\\]': '#',
			'\\[custom id="1"\\]': isEn ? 'Yes' : 'Ja',
			'\\[custom_text id="1"\\]': isEn ? 'WiFi' : 'WLAN',
			'\\[custom id="18"\\]': isEn ? 'Crib' : 'Kinderbett',
			'\\[custom_text id="18"\\]': isEn ? 'Crib' : 'Kinderbett',
			'\\[custom id="19"\\]': isEn ? 'Linen incl.' : 'Bettwäsche vorhanden',
			'\\[custom_text id="19"\\]': isEn ? 'Linen incl.' : 'Bettwäsche vorhanden'
		};

		if (Array.isArray(customFieldsMeta)) {
			customFieldsMeta.forEach(function (cf) {
				var label = isEn ? (cf.label_en || cf.label) : cf.label;
				if ('checkbox' === cf.field_type) {
					rep['\\[custom id="' + cf.id + '"\\]'] = isEn ? 'Yes' : 'Ja';
					rep['\\[custom_text id="' + cf.id + '"\\]'] = label;
				} else {
					rep['\\[custom id="' + cf.id + '"\\]'] = label;
					rep['\\[custom_text id="' + cf.id + '"\\]'] = label;
				}
			});
		}

		var pSubject = subject;
		var pBody = body;
		for (var k in rep) {
			var regex = new RegExp(k, 'g');
			pSubject = pSubject.replace(regex, rep[k]);
			pBody = pBody.replace(regex, rep[k]);
		}

		previewSubject.textContent = pSubject || '– Kein Betreff –';
		previewLocalePill.textContent = ('en' === currentLang) ? '🇬🇧 Englisch' : ((baseLangFlag ? baseLangFlag + ' ' : '') + baseLangName);

		var opt = typeSelect.querySelector('option[value="' + currentType + '"]');
		var adminRecipientInput = document.getElementById('sodastma-admin-recipient');
		if (opt && 'admin' === opt.dataset.recipient) {
			var adminEmail = adminRecipientInput ? adminRecipientInput.value : '';
			previewTo.textContent = 'Admin <' + adminEmail + '>';
		} else {
			previewTo.textContent = (isEn ? 'John Doe <john.doe@example.com>' : 'Max Mustermann <max.mustermann@example.com>');
		}

		if (isHtml) {
			previewBody.innerHTML = pBody;
		} else {
			previewBody.innerHTML = '<pre style="white-space: pre-wrap; font-family: inherit; margin: 0;">' + pBody.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;') + '</pre>';
		}
	}

	function insertAtCursor(field, textToInsert) {
		field.focus();
		if (document.selection) {
			var sel = document.selection.createRange();
			sel.text = textToInsert;
		} else if (field.selectionStart || field.selectionStart === 0) {
			var startPos = field.selectionStart;
			var endPos = field.selectionEnd;
			field.value = field.value.substring(0, startPos) + textToInsert + field.value.substring(endPos, field.value.length);
			field.selectionStart = startPos + textToInsert.length;
			field.selectionEnd = startPos + textToInsert.length;
		} else {
			field.value += textToInsert;
		}
		field.dispatchEvent(new Event('input', { bubbles: true }));
	}

	function updateFormatLayout() {
		var isHtml = formatHtmlRadio.checked;
		validatorBox.style.display = isHtml ? '' : 'none';
		previewToolbar.style.display = isHtml ? '' : 'none';
		if (!isHtml) {
			previewContainer.style.display = 'none';
		} else if (previewVisible) {
			previewContainer.style.display = 'block';
		}
	}

	function stripHtmlToText(html) {
		var text = html || '';
		text = text.replace(/<style[^>]*>[\s\S]*?<\/style>/gi, '');
		text = text.replace(/<br\s*\/?>/gi, '\n');
		text = text.replace(/<\/(p|div|tr|table|h1|h2|h3|h4|h5|h6|li)>/gi, '\n');
		text = text.replace(/<[^>]+>/g, '');
		var entities = { '&amp;': '&', '&lt;': '<', '&gt;': '>', '&quot;': '"', '&#039;': '\'', '&nbsp;': ' ' };
		text = text.replace(/&amp;|&lt;|&gt;|&quot;|&#039;|&nbsp;/g, function (m) { return entities[m]; });
		text = text.split('\n').map(function (line) { return line.trim(); }).join('\n');
		return text.replace(/\n{3,}/g, '\n\n').trim();
	}

	function applyFormatSwitch(toHtml) {
		var t = templatesState[currentType];
		if (t) {
			if (toHtml) {
				if (t._htmlBackup) {
					t.body = t._htmlBackup.body;
					t.body_en = t._htmlBackup.body_en;
					delete t._htmlBackup;
				}
			} else {
				t._htmlBackup = { body: t.body || '', body_en: t.body_en || '' };
				t.body = stripHtmlToText(t.body);
				t.body_en = stripHtmlToText(t.body_en);
			}
		}
		loadStateToInputs();
	}

	if (typeSelect) {
		typeSelect.addEventListener('change', function () {
			syncCurrentToState();
			currentType = typeSelect.value;
			loadStateToInputs();
		});
	}

	if (activeToggle) {
		activeToggle.addEventListener('change', syncCurrentToState);
	}
	if (formatHtmlRadio) {
		formatHtmlRadio.addEventListener('change', function () {
			syncCurrentToState();
			applyFormatSwitch(true);
		});
	}
	if (formatPlainRadio) {
		formatPlainRadio.addEventListener('change', function () {
			syncCurrentToState();
			applyFormatSwitch(false);
		});
	}

	if (subjectInput) {
		subjectInput.addEventListener('input', function () {
			syncCurrentToState();
			validateCurrent();
			if (previewVisible) renderPreview();
		});
	}

	if (bodyEditor) {
		bodyEditor.addEventListener('input', function () {
			syncCurrentToState();
			validateCurrent();
			if (previewVisible) renderPreview();
		});
	}

	if (tabLangDe) {
		tabLangDe.addEventListener('click', function () {
			syncCurrentToState();
			currentLang = 'de';
			loadStateToInputs();
		});
	}

	if (tabLangEn) {
		tabLangEn.addEventListener('click', function () {
			syncCurrentToState();
			currentLang = 'en';
			loadStateToInputs();
		});
	}

	if (autoLangToggle) {
		autoLangToggle.addEventListener('change', updateLangHint);
	}
	if (countriesInput) {
		countriesInput.addEventListener('input', updateLangHint);
	}

	document.querySelectorAll('.sodastma-insert-tag-btn').forEach(function (btn) {
		btn.addEventListener('click', function (e) {
			e.preventDefault();
			var tag = btn.dataset.tag;
			var targetField = (document.activeElement === subjectInput) ? subjectInput : bodyEditor;
			insertAtCursor(targetField, tag);
		});
	});

	var textModuleSelect = document.getElementById('sodastma-text-module-select');
	if (textModuleSelect) {
		textModuleSelect.addEventListener('change', function () {
			var modKey = textModuleSelect.value;
			if (modKey && textModules[modKey]) {
				insertAtCursor(bodyEditor, "\n" + textModules[modKey].content + "\n");
				textModuleSelect.value = '';
			}
		});
	}

	if (togglePreviewBtn) {
		togglePreviewBtn.addEventListener('click', function (e) {
			e.preventDefault();
			previewVisible = !previewVisible;
			previewContainer.style.display = previewVisible ? 'block' : 'none';
			previewBtnLabel.textContent = previewVisible ? 'Live-Vorschau ausblenden' : 'Live-Vorschau anzeigen';
			if (previewVisible) {
				renderPreview();
			}
		});
	}

	var resetBtn = document.getElementById('sodastma-btn-reset-email-templates');
	if (resetBtn) {
		resetBtn.addEventListener('click', function (e) {
			e.preventDefault();
			if (confirm('Möchtest du wirklich alle E-Mail-Vorlagen auf die Standardeinstellungen zurücksetzen? Alle individuellen Texte gehen dabei verloren.')) {
				var resetInput = document.getElementById('sodastma-reset-email-templates-input');
				if (resetInput) {
					resetInput.value = '1';
				}
				var emailForm = document.getElementById('sodastma-email-settings-form');
				if (emailForm) {
					emailForm.submit();
				}
			}
		});
	}

	if (deleteCustomBtn) {
		deleteCustomBtn.addEventListener('click', function (e) {
			e.preventDefault();
			var opt = typeSelect.querySelector('option[value="' + currentType + '"]');
			var name = opt ? opt.textContent.trim() : 'diese Vorlage';
			if (confirm('Möchtest du die Vorlage "' + name + '" wirklich unwiderruflich löschen?')) {
				var form = document.createElement('form');
				form.method = 'POST';
				form.style.display = 'none';
				form.innerHTML = '<input type="hidden" name="_wpnonce" value="' + escapeHtml(saveNonce) + '" />' +
					'<input type="hidden" name="sodastma_action" value="delete_custom_email_template" />' +
					'<input type="hidden" name="delete_template_id" value="' + escapeHtml(currentType) + '" />';
				document.body.appendChild(form);
				form.submit();
			}
		});
	}

	if (newTemplateBtn && newTemplateModal) {
		newTemplateBtn.addEventListener('click', function (e) {
			e.preventDefault();
			newTemplateModal.classList.add('is-active');
			var nameInput = document.getElementById('sodastma-new-template-name');
			if (nameInput) {
				nameInput.value = '';
				nameInput.focus();
			}
		});

		document.querySelectorAll('[data-close-modal="sodastma-modal-new-template"]').forEach(function (el) {
			el.addEventListener('click', function (e) {
				e.preventDefault();
				newTemplateModal.classList.remove('is-active');
			});
		});

		if (newTemplateCategorySelect && newTemplateCloneFromSelect) {
			newTemplateCategorySelect.addEventListener('change', function () {
				var opt = newTemplateCategorySelect.options[newTemplateCategorySelect.selectedIndex];
				var defTpl = opt ? opt.dataset.defaultTpl : '';
				if (defTpl) {
					newTemplateCloneFromSelect.value = defTpl;
				}
			});
		}
	}

	var emailForm = document.getElementById('sodastma-email-settings-form');
	if (emailForm) {
		emailForm.addEventListener('submit', function (e) {
			var resetInput = document.getElementById('sodastma-reset-email-templates-input');
			if (resetInput && resetInput.value === '1') {
				return;
			}
			syncCurrentToState();
			if (autoLangToggle && autoLangToggle.checked) {
				var parsed = validateAndRenderCountries();
				if (parsed.invalid.length > 0) {
					e.preventDefault();
					alert('Bitte korrigiere die ungültigen Ländercodes (' + parsed.invalid.map(function (s) { return s.toUpperCase(); }).join(', ') + ') vor dem Speichern.');
					if (countriesInput) {
						countriesInput.focus();
					}
					return false;
				}
			}
		});
	}

	loadStateToInputs();
})();
